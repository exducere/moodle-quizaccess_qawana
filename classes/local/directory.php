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

/**
 * Names sent to the Qawana dashboard so reports do not show only ids: the student's username
 * and email, and the quiz and course names (since 0.8.0).
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class directory {
    /** Maximum users and quizzes per request (the same limit the service accepts). */
    const BATCH = 500;

    /**
     * The administrator can turn sending off (setting "sendidentity", on by default).
     *
     * @return bool
     */
    public static function enabled(): bool {
        $value = get_config('quizaccess_qawana', 'sendidentity');
        return $value === false || (bool) $value;
    }

    /**
     * Username and email of a student.
     *
     * @param int $userid
     * @return array|null username, email (null if the user does not exist)
     */
    public static function user(int $userid): ?array {
        global $DB;
        $user = $DB->get_record('user', ['id' => $userid], 'id, username, email');
        return $user ? self::user_row($user) : null;
    }

    /**
     * Quiz and course name.
     *
     * @param int $quizid
     * @return array|null name, course_id, course_name (null if it does not exist)
     */
    public static function quiz(int $quizid): ?array {
        global $DB;
        $quiz = $DB->get_record_sql(
            'SELECT q.id, q.name, c.id AS courseid, c.fullname
               FROM {quiz} q JOIN {course} c ON c.id = q.course
              WHERE q.id = ?',
            [$quizid]
        );
        return $quiz ? self::quiz_row($quiz) : null;
    }

    /**
     * Of these quizzes, the ones that use or have used Qawana on this site. The service only gets
     * data about them, whatever ids it asks for.
     *
     * @param int[] $quizids
     * @return int[]
     */
    public static function qawana_quizzes(array $quizids): array {
        global $DB;
        if (!$quizids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($quizids);
        return array_map('intval', $DB->get_fieldset_sql(
            "SELECT quizid FROM {quizaccess_qawana} WHERE required = 1 AND quizid $insql
              UNION
             SELECT quizid FROM {quizaccess_qawana_launch} WHERE quizid $insql
              UNION
             SELECT quizid FROM {quizaccess_qawana_check} WHERE quizid $insql
              UNION
             SELECT quizid FROM {quizaccess_qawana_annul} WHERE quizid $insql",
            array_merge($params, $params, $params, $params)
        ));
    }

    /**
     * Of these users, the ones who have used Qawana on this site: they opened it, or have an attempt
     * in a quiz that requires it or that Qawana reviewed.
     *
     * @param int[] $userids
     * @return int[]
     */
    public static function qawana_users(array $userids): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids);
        return array_map('intval', $DB->get_fieldset_sql(
            "SELECT userid FROM {quizaccess_qawana_launch} WHERE userid $insql
              UNION
             SELECT userid FROM {quizaccess_qawana_check} WHERE userid $insql
              UNION
             SELECT userid FROM {quizaccess_qawana_annul} WHERE userid $insql
              UNION
             SELECT qa.userid
               FROM {quiz_attempts} qa
               JOIN {quizaccess_qawana} q ON q.quizid = qa.quiz AND q.required = 1
              WHERE qa.userid $insql",
            array_merge($params, $params, $params, $params)
        ));
    }

    /**
     * May Qawana support write to this user? Those who have used Qawana, and those enrolled in a
     * course with a quiz that requires it: a student may ask for help before being able to start,
     * and launches are only kept for a few hours.
     *
     * @param int $userid
     * @return bool
     */
    public static function can_receive_support(int $userid): bool {
        global $DB;
        if (self::qawana_users([$userid])) {
            return true;
        }
        $courses = enrol_get_users_courses($userid, true, 'id');
        if (!$courses) {
            return false;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($courses));
        return $DB->record_exists_sql(
            "SELECT 1
               FROM {quiz} q
               JOIN {quizaccess_qawana} qq ON qq.quizid = q.id AND qq.required = 1
              WHERE q.course $insql",
            $params
        );
    }

    /**
     * Fills in the names the service is missing (exams from before 0.8.0), only for users and
     * quizzes that have used Qawana on this site.
     *
     * @param api_client|null $client For tests.
     * @return array [users sent, quizzes sent]
     */
    public static function sync(?api_client $client = null): array {
        global $DB;
        if (!self::enabled()) {
            return [0, 0];
        }
        $client = $client ?? new api_client();
        $missing = $client->get_missing_directory();
        $userids = array_slice(array_map('intval', (array) ($missing->missing_user_ids ?? [])), 0, self::BATCH);
        $quizids = array_slice(array_map('intval', (array) ($missing->missing_quiz_ids ?? [])), 0, self::BATCH);
        // The ids come from outside: never send data about anyone or anything unrelated to Qawana.
        $userids = self::qawana_users($userids);
        $quizids = self::qawana_quizzes($quizids);

        $users = [];
        if ($userids) {
            foreach ($DB->get_records_list('user', 'id', $userids, '', 'id, username, email') as $user) {
                $users[] = ['moodle_user_id' => (int) $user->id] + self::user_row($user);
            }
        }
        $quizzes = [];
        if ($quizids) {
            [$insql, $params] = $DB->get_in_or_equal($quizids);
            $rows = $DB->get_records_sql(
                "SELECT q.id, q.name, c.id AS courseid, c.fullname
                   FROM {quiz} q JOIN {course} c ON c.id = q.course
                  WHERE q.id $insql",
                $params
            );
            foreach ($rows as $quiz) {
                $quizzes[] = ['quiz_id' => (int) $quiz->id] + self::quiz_row($quiz);
            }
        }
        if (!$users && !$quizzes) {
            return [0, 0];
        }
        $client->send_directory($users, $quizzes);
        return [count($users), count($quizzes)];
    }

    /**
     * Directory row of a user.
     *
     * @param \stdClass $user id, username, email
     * @return array
     */
    private static function user_row(\stdClass $user): array {
        return ['username' => (string) $user->username, 'email' => (string) $user->email];
    }

    /**
     * Directory row of a quiz.
     *
     * @param \stdClass $quiz id, name, courseid, fullname
     * @return array
     */
    private static function quiz_row(\stdClass $quiz): array {
        $context = \context_course::instance((int) $quiz->courseid, IGNORE_MISSING);
        $options = $context ? ['context' => $context] : [];
        return [
            'name' => format_string($quiz->name, true, $options),
            'course_id' => (int) $quiz->courseid,
            'course_name' => format_string($quiz->fullname, true, $options),
        ];
    }
}
