<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace quizaccess_qawana\local;

use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;

defined('MOODLE_INTERNAL') || die();

// Moodle 4.1: declares the 4.2+ class names used below.
\quizaccess_qawana\local\compat::aliases();

/**
 * Annulment and holding of attempt grades from the Qawana report.
 *
 * Annulling gives the attempt the grade chosen by the teacher (0 by default) and
 * pushes it to the gradebook; reverting restores the grade the attempt earned.
 * Holding leaves the attempt ungraded (like "requires grading") until the teacher
 * reviews the incidents and releases the grade or annuls the attempt. Every change
 * is stored in quizaccess_qawana_annul with who, when and the (required) reason,
 * and logged as an event. Automatic Qawana actions are stored with actorid 0.
 *
 * The grade is stored in quiz_attempts.sumgrades (quiz marks scale) and the final
 * grade is then recomputed with the quiz grade calculator; if Moodle regrades the
 * attempt or a question is graded manually, the current state is applied again.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class annulment {
    /** @var string History table. */
    const TABLE = 'quizaccess_qawana_annul';

    /** @var string Action: annul. */
    const ANNUL = 'annul';

    /** @var string Action: revert the annulment. */
    const REVERT = 'revert';

    /** @var string Action: hold the grade until the incidents are reviewed. */
    const HOLD = 'hold';

    /** @var string Action: release the held grade. */
    const RELEASE = 'release';

    /**
     * @var int actorid left when the data of the teacher who acted is deleted (Privacy API). It is not 0,
     *     because the action must not look automatic: Qawana may change its own actions, never a teacher's.
     */
    const ANONYMOUS = -1;

    /** @var int actorid of automatic Qawana actions. */
    const SYSTEM = 0;

    /** @var int Minimum length of the (required) details when annulling, reverting or releasing. */
    const MIN_REASON = 5;

    /**
     * History of an attempt, oldest first.
     *
     * @param int $attemptid
     * @return \stdClass[]
     */
    public static function history(int $attemptid): array {
        global $DB;
        return array_values($DB->get_records(self::TABLE, ['attemptid' => $attemptid], 'timecreated ASC, id ASC'));
    }

    /**
     * Current state (annulled or held) of each attempt in the quiz.
     *
     * @param int $quizid
     * @return \stdClass[] latest history row per attemptid, only if it is annul or hold
     */
    public static function active_for_quiz(int $quizid): array {
        global $DB;
        $last = [];
        foreach ($DB->get_records(self::TABLE, ['quizid' => $quizid], 'timecreated ASC, id ASC') as $row) {
            $last[$row->attemptid] = $row;
        }
        return array_filter($last, fn($r) => $r->action === self::ANNUL || $r->action === self::HOLD);
    }

    /**
     * Latest action in the attempt history, or null.
     *
     * @param int $attemptid
     * @return \stdClass|null
     */
    public static function last(int $attemptid): ?\stdClass {
        $history = self::history($attemptid);
        return $history ? end($history) : null;
    }

    /**
     * Current annulment of an attempt, or null.
     *
     * @param int $attemptid
     * @return \stdClass|null
     */
    public static function active(int $attemptid): ?\stdClass {
        $last = self::last($attemptid);
        return ($last && $last->action === self::ANNUL) ? $last : null;
    }

    /**
     * Current hold of an attempt, or null.
     *
     * @param int $attemptid
     * @return \stdClass|null
     */
    public static function held(int $attemptid): ?\stdClass {
        $last = self::last($attemptid);
        return ($last && $last->action === self::HOLD) ? $last : null;
    }

    /**
     * Annuls a finished attempt and sets the given grade (also if it was held).
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt row from quiz_attempts
     * @param float $grade grade in the quiz scale (0 ... maximum grade)
     * @param string $reason required details
     * @param int|null $actorid who annuls (null: current user; 0: Qawana)
     * @return \stdClass history row
     */
    public static function annul(
        quiz_settings $quizobj,
        \stdClass $attempt,
        float $grade,
        string $reason,
        ?int $actorid = null
    ): \stdClass {
        $quiz = $quizobj->get_quiz();
        self::check_reason($reason);
        self::check_finished($attempt);
        if (self::active((int) $attempt->id)) {
            throw new \moodle_exception('alreadyannulled', 'quizaccess_qawana');
        }
        $max = (float) $quiz->grade;
        if (!is_finite($grade) || $grade < 0 || $grade > $max) {
            throw new \moodle_exception('gradeoutofrange', 'quizaccess_qawana', '', format_float($max, 2));
        }
        $row = self::record($quizobj, $attempt, self::ANNUL, $reason, $grade, self::to_sumgrades($quiz, $grade), $actorid);
        \quizaccess_qawana\event\attempt_annulled::create_from_row($quizobj, $row)->trigger();
        return $row;
    }

    /**
     * Reverts the current annulment: the attempt gets back the grade it earned.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt row from quiz_attempts
     * @param string $reason required details
     * @param int|null $actorid
     * @return \stdClass history row
     */
    public static function revert(quiz_settings $quizobj, \stdClass $attempt, string $reason, ?int $actorid = null): \stdClass {
        self::check_reason($reason);
        if (!self::active((int) $attempt->id)) {
            throw new \moodle_exception('notannulled', 'quizaccess_qawana');
        }
        $earned = self::earned($attempt);
        $row = self::record(
            $quizobj,
            $attempt,
            self::REVERT,
            $reason,
            self::to_grade($quizobj->get_quiz(), $earned),
            $earned,
            $actorid
        );
        \quizaccess_qawana\event\annulment_reverted::create_from_row($quizobj, $row)->trigger();
        return $row;
    }

    /**
     * Holds the grade of a finished attempt: it stays ungraded until reviewed.
     *
     * Does nothing if the attempt is already annulled or held.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt
     * @param string $reason
     * @param int|null $actorid defaults to Qawana (automatic)
     * @return \stdClass|null history row, or null if nothing changed
     */
    public static function hold(
        quiz_settings $quizobj,
        \stdClass $attempt,
        string $reason,
        ?int $actorid = self::SYSTEM
    ): ?\stdClass {
        $last = self::last((int) $attempt->id);
        if ($last && ($last->action === self::ANNUL || $last->action === self::HOLD)) {
            return null;
        }
        self::check_finished($attempt);
        $row = self::record($quizobj, $attempt, self::HOLD, trim($reason), null, null, $actorid);
        \quizaccess_qawana\event\grade_held::create_from_row($quizobj, $row)->trigger();
        return $row;
    }

    /**
     * Adds a note to the history of a held attempt (e.g. "3 incidents to review") without changing its state.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt
     * @param string $reason
     * @return \stdClass|null
     */
    public static function note_hold(quiz_settings $quizobj, \stdClass $attempt, string $reason): ?\stdClass {
        if (!self::held((int) $attempt->id)) {
            return null;
        }
        return self::record($quizobj, $attempt, self::HOLD, trim($reason), null, null, self::SYSTEM);
    }

    /**
     * Releases the held grade: the attempt gets the grade it earned.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt
     * @param string $reason required details
     * @param int|null $actorid null: current user; 0: Qawana
     * @return \stdClass history row
     */
    public static function release(quiz_settings $quizobj, \stdClass $attempt, string $reason, ?int $actorid = null): \stdClass {
        self::check_reason($reason);
        if (!self::held((int) $attempt->id)) {
            throw new \moodle_exception('notheld', 'quizaccess_qawana');
        }
        $earned = self::earned($attempt);
        $row = self::record(
            $quizobj,
            $attempt,
            self::RELEASE,
            $reason,
            self::to_grade($quizobj->get_quiz(), $earned),
            $earned,
            $actorid
        );
        \quizaccess_qawana\event\grade_released::create_from_row($quizobj, $row)->trigger();
        return $row;
    }

    /**
     * If Moodle regraded an annulled or held attempt, applies its state again.
     *
     * @param \core\event\base $event attempt_regraded (objectid = attempt) or question_manually_graded (other.attemptid)
     */
    public static function on_attempt_regraded(\core\event\base $event): void {
        global $DB;
        $attemptid = (int) ($event->other['attemptid'] ?? $event->objectid);
        $last = self::last($attemptid);
        if (!$last || ($last->action !== self::ANNUL && $last->action !== self::HOLD)) {
            return;
        }
        $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid]);
        if ($attempt) {
            self::reapply(quiz_settings::create((int) $attempt->quiz), $attempt, $last);
        }
    }

    /**
     * Checks the annulled or held attempts of the quiz and fixes those that lost their state
     * (e.g. after "Regrade" when question marks change).
     *
     * @param quiz_settings $quizobj
     * @param \stdClass[] $attempts rows from quiz_attempts by id
     * @param \stdClass[] $active current state by attemptid (active_for_quiz)
     */
    public static function reapply_all(quiz_settings $quizobj, array $attempts, array $active): void {
        foreach ($active as $attemptid => $row) {
            if (isset($attempts[$attemptid])) {
                self::reapply($quizobj, $attempts[$attemptid], $row);
            }
        }
    }

    /**
     * Sets the annulment grade (or clears it if held) when the attempt no longer has it.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt
     * @param \stdClass $active
     */
    private static function reapply(quiz_settings $quizobj, \stdClass $attempt, \stdClass $active): void {
        if ($active->action === self::HOLD) {
            if ($attempt->sumgrades !== null) {
                self::set_sumgrades($quizobj, $attempt, null);
            }
            return;
        }
        $want = self::to_sumgrades($quizobj->get_quiz(), (float) $active->grade);
        if ($attempt->sumgrades === null || abs((float) $attempt->sumgrades - $want) > 0.000005) {
            self::set_sumgrades($quizobj, $attempt, $want);
        }
    }

    /**
     * Marks the attempt earned according to Moodle (null if questions still need manual grading).
     *
     * @param \stdClass $attempt
     * @return float|null
     */
    public static function earned(\stdClass $attempt): ?float {
        $quba = \question_engine::load_questions_usage_by_activity($attempt->uniqueid);
        $mark = $quba->get_total_mark();
        return $mark === null ? null : round((float) $mark, 5);
    }

    /**
     * Stores the action in the history and changes the attempt marks, in a transaction.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt
     * @param string $action
     * @param string $reason
     * @param float|null $grade
     * @param float|null $sumgrades
     * @param int|null $actorid
     * @return \stdClass
     */
    private static function record(
        quiz_settings $quizobj,
        \stdClass $attempt,
        string $action,
        string $reason,
        ?float $grade,
        ?float $sumgrades,
        ?int $actorid
    ): \stdClass {
        global $DB, $USER;
        $row = (object) [
            'quizid' => $attempt->quiz,
            'attemptid' => $attempt->id,
            'userid' => $attempt->userid,
            'action' => $action,
            'reason' => trim($reason),
            'grade' => $grade,
            'oldsumgrades' => $attempt->sumgrades,
            'newsumgrades' => $sumgrades,
            'actorid' => $actorid ?? (int) $USER->id,
            'timecreated' => time(),
        ];
        $transaction = $DB->start_delegated_transaction();
        $row->id = $DB->insert_record(self::TABLE, $row);
        $current = $attempt->sumgrades === null ? null : (float) $attempt->sumgrades;
        if ($current !== $sumgrades) {
            self::set_sumgrades($quizobj, $attempt, $sumgrades);
        }
        $transaction->allow_commit();
        return $row;
    }

    /**
     * The details are required.
     *
     * @param string $reason
     */
    private static function check_reason(string $reason): void {
        if (\core_text::strlen(trim($reason)) < self::MIN_REASON) {
            throw new \moodle_exception('reasonrequired', 'quizaccess_qawana');
        }
    }

    /**
     * Only finished attempts that are not previews.
     *
     * @param \stdClass $attempt
     */
    private static function check_finished(\stdClass $attempt): void {
        if ($attempt->state !== quiz_attempt::FINISHED || $attempt->preview) {
            throw new \moodle_exception('annulnotfinished', 'quizaccess_qawana');
        }
    }

    /**
     * Quiz grade (0 ... grade) -> attempt marks (0 ... sumgrades).
     *
     * @param \stdClass $quiz
     * @param float $grade
     * @return float
     */
    public static function to_sumgrades(\stdClass $quiz, float $grade): float {
        if ((float) $quiz->grade <= 0) {
            return 0.0;
        }
        return round($grade * (float) $quiz->sumgrades / (float) $quiz->grade, 5);
    }

    /**
     * Attempt marks -> quiz grade.
     *
     * @param \stdClass $quiz
     * @param float|null $sumgrades
     * @return float|null
     */
    public static function to_grade(\stdClass $quiz, ?float $sumgrades): ?float {
        if ($sumgrades === null) {
            return null;
        }
        if ((float) $quiz->sumgrades <= 0) {
            return 0.0;
        }
        return round($sumgrades * (float) $quiz->grade / (float) $quiz->sumgrades, 5);
    }

    /**
     * Stores the attempt marks and recomputes the student's final grade and the gradebook.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt
     * @param float|null $sumgrades
     */
    private static function set_sumgrades(quiz_settings $quizobj, \stdClass $attempt, ?float $sumgrades): void {
        global $DB;
        $DB->update_record('quiz_attempts', (object) [
            'id' => $attempt->id,
            'sumgrades' => $sumgrades,
            'timemodified' => time(),
        ]);
        $attempt->sumgrades = $sumgrades;
        compat::recompute_final_grade($quizobj, (int) $attempt->userid);
    }
}
