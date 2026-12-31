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
 * Automatic review of attempts finished with Qawana.
 *
 * When an attempt finishes, depending on the quiz setting, its grade is held
 * (not graded) while Qawana confirms whether there were incidents.
 * A scheduled task queries the service every few minutes:
 *  - no incidents: the grade is released automatically;
 *  - incidents: the grade stays held until the teacher reviews it
 *    (or the attempt is annulled with grade 0 if configured so).
 * The same task copies the attempt's evidence (photos and audio) into Moodle.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class review {
    /** @var int Nothing automatic: the teacher decides from the report. */
    const POLICY_NONE = 0;

    /** @var int Hold the grade until the teacher reviews the incidents (default). */
    const POLICY_HOLD = 1;

    /** @var int Annul the attempt (grade 0) if it has incidents. */
    const POLICY_ANNUL = 2;

    /** @var int[] Valid values. */
    const POLICIES = [self::POLICY_NONE, self::POLICY_HOLD, self::POLICY_ANNUL];

    /** @var string Reviews table. */
    const TABLE = 'quizaccess_qawana_check';

    /** @var int Wait (s) after the attempt finishes before the first query. */
    const FIRST_DELAY = 45;

    /** @var int Maximum wait (s) for the Qawana session to appear or finish. */
    const SESSION_WAIT = 1800;

    /** @var int Maximum wait (s) for the app to finish uploading the photos. */
    const EVIDENCE_WAIT = 7200;

    /** @var int After this time (s) with errors, retries stop. */
    const GIVE_UP = 2 * DAYSECS;

    /**
     * Quiz setting.
     *
     * @param \stdClass $quiz with qawanaincidentpolicy (get_settings_sql)
     * @return int
     */
    public static function policy(\stdClass $quiz): int {
        if (!isset($quiz->qawanaincidentpolicy) || $quiz->qawanaincidentpolicy === '') {
            return self::POLICY_HOLD;
        }
        $p = (int) $quiz->qawanaincidentpolicy;
        return in_array($p, self::POLICIES, true) ? $p : self::POLICY_HOLD;
    }

    /**
     * Observer for attempt_submitted and attempt_graded: records the review and holds the grade.
     *
     * @param \core\event\base $event
     */
    public static function on_attempt_finished(\core\event\base $event): void {
        global $DB;
        try {
            $attempt = $DB->get_record('quiz_attempts', ['id' => $event->objectid]);
            if (!$attempt || !empty($attempt->preview)) {
                return;
            }
            $quizobj = quiz_settings::create((int) $attempt->quiz);
            if (empty($quizobj->get_quiz()->qawanarequired)) {
                return;
            }
            self::start($quizobj, $attempt, time());
        } catch (\Throwable $e) {
            // Never stop the student from submitting; the scheduled task retries.
            debugging(
                'Qawana: could not record the review of attempt ' . $event->objectid . ': ' . $e->getMessage(),
                DEBUG_DEVELOPER
            );
        }
    }

    /**
     * Records the review of the attempt and, if needed, holds its grade.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt
     * @param int $now
     */
    public static function start(quiz_settings $quizobj, \stdClass $attempt, int $now): void {
        global $DB;
        $check = $DB->get_record(self::TABLE, ['attemptid' => $attempt->id]);
        if (!$check) {
            $DB->insert_record(self::TABLE, (object) [
                'quizid' => $attempt->quiz,
                'attemptid' => $attempt->id,
                'userid' => $attempt->userid,
                'status' => 'pending',
                'policy' => self::attempt_policy($attempt),
                'timenextcheck' => $now + self::FIRST_DELAY,
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
        }
        if (
            $attempt->state === quiz_attempt::FINISHED && self::policy($quizobj->get_quiz()) !== self::POLICY_NONE
                && (!$check || $check->decision === null) && !annulment::last((int) $attempt->id)
        ) {
            annulment::hold($quizobj, $attempt, ui::auto_reason('autohold_checking'));
        }
    }

    /**
     * Proctoring configuration used for the attempt: the one from the student's last launch
     * for that quiz before the attempt started; if it is gone (launches expire), the quiz's
     * current one.
     *
     * @param \stdClass $attempt
     * @return string JSON
     */
    public static function attempt_policy(\stdClass $attempt): string {
        global $DB;
        $launches = $DB->get_records_select(
            launcher::TABLE_LAUNCH,
            'quizid = ? AND userid = ? AND timecreated <= ?',
            [$attempt->quiz, $attempt->userid, (int) $attempt->timestart + 60],
            'timecreated DESC',
            'id, policy',
            0,
            1
        );
        $launch = reset($launches);
        if ($launch && !empty($launch->policy)) {
            return $launch->policy;
        }
        return json_encode(launcher::policy_for_quiz((int) $attempt->quiz));
    }

    /**
     * Processes the pending reviews that are due (scheduled task).
     *
     * @param int $now
     * @param int $limit
     * @return int reviews processed
     */
    public static function process_due(int $now, int $limit = 300): int {
        global $DB;
        $due = $DB->get_records_select(
            self::TABLE,
            'status = ? AND timenextcheck <= ?',
            ['pending', $now],
            'timenextcheck ASC',
            '*',
            0,
            $limit
        );
        $byquiz = [];
        foreach ($due as $c) {
            $byquiz[$c->quizid][] = $c;
        }
        $done = 0;
        foreach ($byquiz as $quizid => $checks) {
            try {
                $quizobj = quiz_settings::create((int) $quizid);
            } catch (\dml_missing_record_exception $e) {
                $DB->delete_records_list(self::TABLE, 'id', array_column($checks, 'id'));
                continue;
            }
            try {
                self::process_quiz($quizobj, $checks, $now, new report($quizobj));
            } catch (\moodle_exception $e) {
                foreach ($checks as $c) {
                    self::failed($c, $now, $e->getMessage());
                }
            }
            $done += count($checks);
        }
        return $done;
    }

    /**
     * Reviews the attempts of a quiz with a single sessions query to the service.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass[] $checks rows from quizaccess_qawana_check
     * @param int $now
     * @param report $report
     */
    public static function process_quiz(quiz_settings $quizobj, array $checks, int $now, report $report): void {
        global $DB;
        $rows = [];
        foreach ($report->rows() as $r) {
            if ($r->attemptid) {
                $rows[$r->attemptid] = $r;
            }
        }
        foreach ($checks as $check) {
            $attempt = $DB->get_record('quiz_attempts', ['id' => $check->attemptid]);
            if (!$attempt) {
                $DB->delete_records(self::TABLE, ['id' => $check->id]);
                continue;
            }
            try {
                self::process_attempt($quizobj, $check, $attempt, $rows[$attempt->id] ?? null, $now, $report);
            } catch (\moodle_exception $e) {
                self::failed($check, $now, $e->getMessage());
            }
        }
    }

    /**
     * Reviews an attempt: applies the quiz setting once and copies its photos into Moodle.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $check
     * @param \stdClass $attempt
     * @param \stdClass|null $row report row (Qawana sessions of the attempt)
     * @param int $now
     * @param report $report
     */
    private static function process_attempt(
        quiz_settings $quizobj,
        \stdClass $check,
        \stdClass $attempt,
        ?\stdClass $row,
        int $now,
        report $report
    ): void {
        global $DB;
        $since = $now - (int) ($attempt->timefinish ?: $check->timecreated);
        if ($attempt->state !== quiz_attempt::FINISHED) {
            // Moodle 5: submitted but not graded yet; wait for grading.
            self::later($check, $now + 60);
            return;
        }
        if (!$row) {
            if ($since < self::SESSION_WAIT) {
                self::later($check, $now + 120);
                return;
            }
            if ($check->decision === null) {
                annulment::note_hold($quizobj, $attempt, ui::auto_reason('autohold_nosession'));
                $check->decision = 'nosession';
            }
            self::finish($check, $now);
            return;
        }
        $running = array_filter($row->sessions, fn($s) => ($s->status ?? '') !== 'finished');
        if ($running && $since < 600) {
            // The app may still be sending the last events.
            self::later($check, $now + 60);
            return;
        }

        // A voice warning only counts once its audio is turned into words: until then, clean is not known.
        if (array_sum(array_map(fn($s) => (int) ($s->voice_pending ?? 0), $row->sessions)) && $since < self::EVIDENCE_WAIT) {
            self::later($check, $now + 60);
            return;
        }

        if ($check->decision === null) {
            $check->incidents = (int) $row->incident_count;
            $check->decision = $check->incidents > 0 ? 'flagged' : 'clean';
            self::decide($quizobj, $attempt, $check->incidents);
        }

        // Copy the photos and the audio into Moodle.
        $client = $report->client();
        $context = $quizobj->get_context();
        $total = 0;
        $pending = 0;
        $audio = [];
        foreach ($row->sessions as $s) {
            $rep = $report->session_report($s->session_id, true);
            foreach ($rep->evidence ?? [] as $ev) {
                if (empty($ev->uploaded)) {
                    $pending++;
                    continue;
                }
                $total++;
                evidence_store::fetch($context, $attempt, (string) $ev->evidence_id, $client);
            }
            // Audio of the questions with voice or noise: also copied, but not counted as photos.
            foreach ($rep->audio ?? [] as $clip) {
                if (empty($clip->uploaded)) {
                    $pending++;
                } else {
                    $audio[] = (string) $clip->evidence_id;
                }
            }
        }
        foreach ($audio as $id) {
            evidence_store::fetch($context, $attempt, $id, $client);
        }
        foreach ($report->incidents($row->sessions) as $inc) {
            if ($inc->pending) {
                $pending++;
            }
        }
        $check->evidencetotal = $total;
        $check->evidencestored = evidence_store::count($context, (int) $attempt->id);
        $check->lasterror = null;
        if ($pending > 0 && $since < self::EVIDENCE_WAIT) {
            self::later($check, $now + 300);
            return;
        }
        self::finish($check, $now);
    }

    /**
     * Applies the quiz setting, only if the grade is still held by Qawana
     * (if the teacher already released or annulled it, their decision stands).
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt
     * @param int $incidents
     */
    public static function decide(quiz_settings $quizobj, \stdClass $attempt, int $incidents): void {
        $last = annulment::last((int) $attempt->id);
        if (!$last || $last->action !== annulment::HOLD || (int) $last->actorid !== annulment::SYSTEM) {
            return;
        }
        if ($incidents === 0) {
            annulment::release($quizobj, $attempt, ui::auto_reason('autorelease_clean'), annulment::SYSTEM);
        } else if (self::policy($quizobj->get_quiz()) === self::POLICY_ANNUL) {
            annulment::annul(
                $quizobj,
                $attempt,
                0.0,
                ui::auto_reason('autoannul_flagged', $incidents),
                annulment::SYSTEM
            );
        } else {
            annulment::note_hold($quizobj, $attempt, ui::auto_reason('autohold_flagged', $incidents));
        }
    }

    /**
     * Queries again later.
     *
     * @param \stdClass $check
     * @param int $when
     */
    private static function later(\stdClass $check, int $when): void {
        global $DB;
        $check->timenextcheck = $when;
        $check->timemodified = time();
        $DB->update_record(self::TABLE, $check);
    }

    /**
     * Review finished.
     *
     * @param \stdClass $check
     * @param int $now
     */
    private static function finish(\stdClass $check, int $now): void {
        global $DB;
        $check->status = 'done';
        $check->timemodified = $now;
        $DB->update_record(self::TABLE, $check);
    }

    /**
     * The query failed (service down, no network...): retries with increasing intervals.
     *
     * @param \stdClass $check
     * @param int $now
     * @param string $error
     */
    private static function failed(\stdClass $check, int $now, string $error): void {
        global $DB;
        $check->tries = (int) $check->tries + 1;
        $check->lasterror = \core_text::substr($error, 0, 250);
        $check->timenextcheck = $now + min(HOURSECS, 60 * (2 ** min($check->tries, 6)));
        if ($now - (int) $check->timecreated > self::GIVE_UP) {
            $check->status = 'done';
        }
        $check->timemodified = $now;
        $DB->update_record(self::TABLE, $check);
    }

    /**
     * Observer for attempt_deleted: deletes the review and the copied photos of the attempt.
     *
     * @param \mod_quiz\event\attempt_deleted $event
     */
    public static function on_attempt_deleted(\mod_quiz\event\attempt_deleted $event): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['attemptid' => $event->objectid]);
        evidence_store::delete_attempt($event->get_context(), (int) $event->objectid);
    }
}
