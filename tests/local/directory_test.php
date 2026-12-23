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
 * Tests for sending names to the Qawana dashboard.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\directory
 * @covers     \quizaccess_qawana\task\deliver_support_replies
 */
final class directory_test extends \advanced_testcase {
    public function test_sync_sends_only_what_is_missing(): void {
        $this->resetAfterTest();
        set_config('apiurl', 'https://qawana.test', 'quizaccess_qawana');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Calculus I']);
        $quiz = $gen->create_module('quiz', ['course' => $course->id, 'name' => 'Midterm 1', 'qawanarequired' => 1]);
        $user = $gen->create_user(['username' => 'ana.perez', 'email' => 'ana@uni.test']);
        self::attempt((int) $quiz->id, (int) $user->id);
        // The service also asks for a user and a quiz that never used Qawana.
        $outsider = $gen->create_user();
        $plainquiz = $gen->create_module('quiz', ['course' => $course->id]);
        self::attempt((int) $plainquiz->id, (int) $outsider->id);

        $client = new class ([$user->id, $outsider->id, 999999], [$quiz->id, $plainquiz->id]) extends api_client {
            /** @var array requests received */
            public array $sent = [];
            /** @var array[] */
            private array $ids;
            /**
             * Keeps the ids the fake service reports as missing.
             *
             * @param int[] $userids
             * @param int[] $quizids
             */
            public function __construct(array $userids, array $quizids) {
                $this->ids = [$userids, $quizids];
            }
            /**
             * Missing ids, including a user that does not exist.
             *
             * @return \stdClass
             */
            public function get_missing_directory(): \stdClass {
                return (object) ['missing_user_ids' => $this->ids[0], 'missing_quiz_ids' => $this->ids[1]];
            }
            /**
             * Records what is sent.
             *
             * @param array $users
             * @param array $quizzes
             * @return \stdClass
             */
            public function send_directory(array $users, array $quizzes): \stdClass {
                $this->sent[] = [$users, $quizzes];
                return (object) ['users' => count($users), 'quizzes' => count($quizzes)];
            }
        };

        $this->assertSame([1, 1], directory::sync($client));
        [$users, $quizzes] = $client->sent[0];
        $this->assertSame([['moodle_user_id' => (int) $user->id, 'username' => 'ana.perez', 'email' => 'ana@uni.test']], $users);
        $this->assertSame('Midterm 1', $quizzes[0]['name']);
        $this->assertSame('Calculus I', $quizzes[0]['course_name']);
        $this->assertSame((int) $course->id, $quizzes[0]['course_id']);

        // Turned off by the administrator: nothing is sent.
        set_config('sendidentity', 0, 'quizaccess_qawana');
        $this->assertSame([0, 0], directory::sync($client));
        $this->assertCount(1, $client->sent);
    }

    /**
     * Unfinished attempt, without questions.
     *
     * @param int $quizid
     * @param int $userid
     */
    private static function attempt(int $quizid, int $userid): void {
        global $DB;
        static $usage = 900000;
        $DB->insert_record('quiz_attempts', (object) ['quiz' => $quizid, 'userid' => $userid, 'attempt' => 1,
            'uniqueid' => $usage++, 'layout' => '', 'currentpage' => 0, 'preview' => 0, 'state' => 'inprogress',
            'timestart' => 1000, 'timefinish' => 0, 'timemodified' => 1000]);
    }

    public function test_who_used_qawana(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $quiz = $gen->create_module('quiz', ['course' => $course->id]);
        [$launched, $reviewed, $annulled, $other] = [$gen->create_user(), $gen->create_user(), $gen->create_user(),
            $gen->create_user()];
        $this->assertSame([], directory::qawana_quizzes([(int) $quiz->id]));
        $DB->insert_record('quizaccess_qawana_launch', (object) ['userid' => $launched->id, 'cmid' => $quiz->cmid,
            'quizid' => $quiz->id, 'launchref' => 'r', 'sessionid' => 's', 'timecreated' => 1, 'timeexpires' => 2]);
        $DB->insert_record('quizaccess_qawana_check', (object) ['userid' => $reviewed->id, 'quizid' => $quiz->id,
            'attemptid' => 1, 'timecreated' => 1, 'timemodified' => 1]);
        $DB->insert_record('quizaccess_qawana_annul', (object) ['userid' => $annulled->id, 'quizid' => $quiz->id,
            'attemptid' => 2, 'action' => 'annul', 'reason' => 'x', 'actorid' => $other->id, 'timecreated' => 1]);
        $found = directory::qawana_users(array_column([$launched, $reviewed, $annulled, $other], 'id'));
        $this->assertEqualsCanonicalizing([(int) $launched->id, (int) $reviewed->id, (int) $annulled->id], $found);
        // It no longer requires Qawana, but it was used in it.
        $this->assertSame([(int) $quiz->id], directory::qawana_quizzes([(int) $quiz->id]));
        $this->assertSame([], directory::qawana_users([]));
        $this->assertSame([], directory::qawana_quizzes([]));
    }

    public function test_support_replies_only_to_qawana_users(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $sink = $this->redirectMessages();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $gen->create_module('quiz', ['course' => $course->id, 'qawanarequired' => 1]);
        $plaincourse = $gen->create_course();
        $gen->create_module('quiz', ['course' => $plaincourse->id]);
        // Asked for help before being able to start: enrolled in a course with Qawana, no attempts.
        $student = $gen->create_and_enrol($course, 'student');
        $outsider = $gen->create_and_enrol($plaincourse, 'student');
        $admin = get_admin();
        $notice = fn($user) => (object) ['id' => 1, 'moodle_user_id' => $user->id, 'numero' => 'S-1',
            'respuesta' => 'Try again', 'estado' => 'open'];
        foreach ([$student, $outsider, $admin] as $user) {
            // Those left out are confirmed too, so the service does not send them again.
            $this->assertTrue(\quizaccess_qawana\task\deliver_support_replies::deliver($notice($user)));
        }
        $this->assertSame([(int) $student->id], array_map(fn($m) => (int) $m->useridto, $sink->get_messages()));
    }
}
