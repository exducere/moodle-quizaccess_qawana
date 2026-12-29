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

defined('MOODLE_INTERNAL') || die();

// Moodle 4.1: declares the 4.2+ class names used below.
\quizaccess_qawana\local\compat::aliases();

require_once($CFG->dirroot . '/mod/quiz/locallib.php');

/**
 * Attempts left open because the Qawana app stopped (computer turned off, app closed): when the
 * student does not come back in time, the attempt is finished with the answers already saved.
 *
 * The app reports to the Qawana service every few seconds during the exam. Silence only counts
 * while this site can hear the service: if the service, the network or cron were down, the time
 * starts again, so an outage never finishes an attempt.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class abandoned {
    /** @var int Minutes the student has to reopen the exam in Qawana. */
    const RESUME_MINUTES = 15;

    /** @var int Longest gap between two good answers of the service without starting again (seconds). */
    const MAX_GAP = 300;

    /** @var int Sessions asked for in each request. */
    const BATCH = 500;

    /**
     * Finishes the attempts whose app has been silent for too long.
     *
     * @param api_client|null $client For tests.
     * @param int|null $now
     * @return int How many attempts were finished.
     * @throws \moodle_exception if the service does not answer (nothing is finished)
     */
    public static function run(?api_client $client = null, ?int $now = null): int {
        $now = $now ?? time();
        $attempts = self::open_attempts();
        if (!$attempts) {
            return 0;
        }
        $launches = [];
        $ids = [];
        foreach ($attempts as $attempt) {
            $launches[$attempt->id] = self::launches($attempt);
            foreach ($launches[$attempt->id] as $launch) {
                $ids[$launch->sessionid] = true;
            }
        }
        if (!$ids) {
            return 0;
        }
        $client = $client ?? new api_client();
        $activity = [];
        foreach (array_chunk(array_map('strval', array_keys($ids)), self::BATCH) as $chunk) {
            foreach ($client->get_session_activity($chunk) as $session) {
                $activity[$session->session_id] = $session;
            }
        }
        $since = self::listening_since($now);

        $finished = 0;
        foreach ($attempts as $attempt) {
            if (!$launches[$attempt->id]) {
                continue;
            }
            $last = self::last_sign($attempt, $launches[$attempt->id], $activity, $now);
            if ($last === null) {
                continue;
            }
            $silent = $now - max($last, $since);
            if ($silent < self::RESUME_MINUTES * MINSECS) {
                continue;
            }
            try {
                if (!self::finish((int) $attempt->id, $now)) {
                    continue;
                }
                $finished++;
                self::notify($client, $attempt, $launches[$attempt->id], $activity, $now - $last);
            } catch (\Throwable $e) {
                // One attempt that fails must not stop the others.
                mtrace('Qawana: attempt ' . $attempt->id . ': ' . $e->getMessage());
            }
        }
        return $finished;
    }

    /**
     * Open attempts of quizzes that require Qawana, started since this feature was installed.
     *
     * @return \stdClass[] id, quiz, userid, timestart, timemodified
     */
    private static function open_attempts(): array {
        global $DB;
        $from = (int) get_config('quizaccess_qawana', 'abandonfrom');
        if (!$from) {
            return [];
        }
        return $DB->get_records_sql(
            "SELECT qa.id, qa.quiz, qa.userid, qa.timestart, qa.timemodified
               FROM {quiz_attempts} qa
               JOIN {quizaccess_qawana} q ON q.quizid = qa.quiz AND q.required = 1
              WHERE qa.state IN ('inprogress', 'overdue') AND qa.preview = 0 AND qa.timestart >= ?
           ORDER BY qa.id",
            [$from]
        );
    }

    /**
     * Launches with which the app entered Moodle for this quiz, newest first.
     *
     * @param \stdClass $attempt
     * @return \stdClass[] id, sessionid, timecreated
     */
    private static function launches(\stdClass $attempt): array {
        global $DB;
        return array_values($DB->get_records_select(
            launcher::TABLE_LAUNCH,
            "quizid = ? AND userid = ? AND wstokenid > 0 AND sessionid <> ''",
            [$attempt->quiz, $attempt->userid],
            'timecreated DESC, id DESC',
            'id, sessionid, timecreated'
        ));
    }

    /**
     * Since when this site has been hearing the service without long gaps. Call it after a good answer.
     *
     * @param int $now
     * @return int
     */
    private static function listening_since(int $now): int {
        $lastok = (int) get_config('quizaccess_qawana', 'abandonlastok');
        $since = (int) get_config('quizaccess_qawana', 'abandonsince');
        if (!$since || $lastok > $now || $now - $lastok > self::MAX_GAP) {
            $since = $now;
            set_config('abandonsince', $since, 'quizaccess_qawana');
        }
        set_config('abandonlastok', $now, 'quizaccess_qawana');
        return $since;
    }

    /**
     * Last time the student gave any sign: the app, a saved answer or a new entry from Qawana.
     *
     * @param \stdClass $attempt
     * @param \stdClass[] $launches newest first
     * @param \stdClass[] $activity answer of the service, by session
     * @param int $now
     * @return int|null null if the service does not know the current session, so nothing can be said
     */
    private static function last_sign(\stdClass $attempt, array $launches, array $activity, int $now): ?int {
        if (!isset($activity[$launches[0]->sessionid])) {
            return null;
        }
        $last = max((int) $attempt->timestart, (int) $attempt->timemodified, (int) $launches[0]->timecreated);
        foreach ($launches as $launch) {
            $idle = $activity[$launch->sessionid]->idle_secs ?? null;
            if ($idle !== null) {
                $last = max($last, $now - (int) $idle);
            }
        }
        return $last;
    }

    /**
     * Finishes an attempt with the answers already saved.
     *
     * @param int $attemptid
     * @param int $now
     * @return bool false if it was no longer open (or Moodle closed it because its time was over)
     */
    private static function finish(int $attemptid, int $now): bool {
        $open = [quiz_attempt::IN_PROGRESS, quiz_attempt::OVERDUE];
        // Read again: the student may have submitted it while the service was answering.
        $attempt = quiz_attempt::create($attemptid);
        if (!in_array($attempt->get_state(), $open, true)) {
            return false;
        }
        // If the time of the quiz is over, what the quiz says about it goes first.
        $attempt->handle_if_time_expired($now, false);
        $attempt = quiz_attempt::create($attemptid);
        if (!in_array($attempt->get_state(), $open, true)) {
            return false;
        }
        compat::finish_attempt($attempt, $now);
        return true;
    }

    /**
     * Tells the service, which closes the session and leaves a note in the report. If it fails the
     * attempt stays finished.
     *
     * @param api_client $client
     * @param \stdClass $attempt
     * @param \stdClass[] $launches newest first
     * @param \stdClass[] $activity answer of the service, by session
     * @param int $silent seconds without signs
     */
    private static function notify(
        api_client $client,
        \stdClass $attempt,
        array $launches,
        array $activity,
        int $silent
    ): void {
        // The note goes to the open session heard last; without any, to the newest.
        $main = $launches[0]->sessionid;
        $least = null;
        foreach ($launches as $launch) {
            $session = $activity[$launch->sessionid] ?? null;
            if (!$session || $session->status === 'finished' || !isset($session->idle_secs)) {
                continue;
            }
            if ($least === null || $session->idle_secs < $least) {
                $least = $session->idle_secs;
                $main = $launch->sessionid;
            }
        }
        $others = array_values(array_diff(array_column($launches, 'sessionid'), [$main]));
        $client->session_abandoned($main, (int) $attempt->id, $silent, $others);
    }
}
