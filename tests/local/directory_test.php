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
 */
final class directory_test extends \advanced_testcase {
    public function test_sync_sends_only_what_is_missing(): void {
        $this->resetAfterTest();
        set_config('apiurl', 'https://qawana.test', 'quizaccess_qawana');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Calculus I']);
        $quiz = $gen->create_module('quiz', ['course' => $course->id, 'name' => 'Midterm 1']);
        $user = $gen->create_user(['username' => 'ana.perez', 'email' => 'ana@uni.test']);

        $client = new class ($user->id, $quiz->id) extends api_client {
            /** @var array requests received */
            public array $sent = [];
            /** @var int[] */
            private array $ids;
            /**
             * Keeps the ids the fake service reports as missing.
             *
             * @param int $userid
             * @param int $quizid
             */
            public function __construct(int $userid, int $quizid) {
                $this->ids = [$userid, $quizid];
            }
            /**
             * Missing ids, including a user that does not exist.
             *
             * @return \stdClass
             */
            public function get_missing_directory(): \stdClass {
                return (object) ['missing_user_ids' => [$this->ids[0], 999999], 'missing_quiz_ids' => [$this->ids[1]]];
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
}
