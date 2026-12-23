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
 * Tests for the side recording: "Qawana reviewer" role, capabilities and which attempts have one.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\recordings
 */
final class recordings_test extends \advanced_testcase {
    public function test_reviewer_role(): void {
        global $DB;
        $this->resetAfterTest();
        $roleid = recordings::ensure_reviewer_role();
        $this->assertSame($roleid, recordings::ensure_reviewer_role(), 'not duplicated');
        $system = \context_system::instance();
        $caps = $DB->get_records_menu(
            'role_capabilities',
            ['roleid' => $roleid, 'contextid' => $system->id],
            '',
            'capability, permission'
        );
        $this->assertEquals(CAP_ALLOW, $caps['quizaccess/qawana:viewrecordings'] ?? null);
        $this->assertEquals(CAP_ALLOW, $caps['quizaccess/qawana:viewreports'] ?? null);
        $this->assertArrayNotHasKey('quizaccess/qawana:downloadrecordings', $caps);
        $this->assertArrayNotHasKey('quizaccess/qawana:annulattempts', $caps);
    }

    public function test_default_capabilities(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $context = \context_module::instance($quiz->cmid);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $editor = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->assertTrue(has_capability(recordings::capability('view'), $context, $teacher));
        $this->assertFalse(has_capability(recordings::capability('download'), $context, $teacher));
        $this->assertTrue(has_capability(recordings::capability('download'), $context, $editor));
        $this->assertFalse(has_capability(recordings::capability('view'), $context, $student));
    }

    public function test_attempts_with_recording(): void {
        global $DB;
        $this->resetAfterTest();
        $on = json_encode(['second_camera' => 'required']);
        $off = json_encode(['second_camera' => 'off']);
        foreach (['exs_a' => $on, 'exs_b' => $off, 'exs_c' => null] as $sid => $policy) {
            $DB->insert_record('quizaccess_qawana_launch', (object) ['userid' => 2, 'cmid' => 1, 'quizid' => 1,
                'launchref' => 'ref_' . $sid, 'sessionid' => $sid, 'timecreated' => time(), 'timeexpires' => time() + 60,
                'policy' => $policy]);
        }
        $rows = [
            (object) ['attemptid' => 10, 'sessions' => [(object) ['session_id' => 'exs_a']]],
            (object) ['attemptid' => 11, 'sessions' => [(object) ['session_id' => 'exs_b']]],
            (object) ['attemptid' => 12, 'sessions' => [(object) ['session_id' => 'exs_c']]],
            (object) ['attemptid' => null, 'sessions' => [(object) ['session_id' => 'exs_a']]],
        ];
        // Without a configuration stored in the launch, the quiz's applies.
        $this->assertSame([10 => true], recordings::attempts_with_recording($rows, null));
        $this->assertSame([10 => true, 12 => true], recordings::attempts_with_recording(
            $rows,
            policy::encode('standard', ['second_camera' => 'recommended'])
        ));
    }

    public function test_attempts_with_exam_recording(): void {
        global $DB;
        $this->resetAfterTest();
        $lab = json_encode(policy::effective(policy::encode('lab', [])));
        $standard = json_encode(policy::effective(policy::encode('standard', [])));
        foreach (['exs_l' => $lab, 'exs_s' => $standard, 'exs_n' => null] as $sid => $json) {
            $DB->insert_record('quizaccess_qawana_launch', (object) ['userid' => 2, 'cmid' => 1, 'quizid' => 1,
                'launchref' => 'ref_' . $sid, 'sessionid' => $sid, 'timecreated' => time(), 'timeexpires' => time() + 60,
                'policy' => $json]);
        }
        $rows = [
            (object) ['attemptid' => 20, 'sessions' => [(object) ['session_id' => 'exs_l']]],
            (object) ['attemptid' => 21, 'sessions' => [(object) ['session_id' => 'exs_s']]],
            (object) ['attemptid' => 22, 'sessions' => [(object) ['session_id' => 'exs_n']]],
        ];
        $this->assertTrue(recordings::enabled_in($lab, 'desktop'));
        $this->assertFalse(recordings::enabled_in($lab, 'phone'));
        $this->assertFalse(recordings::enabled_in($standard, 'desktop'));
        // Monitor only: the exam screen is recorded and uploaded.
        $this->assertTrue(recordings::enabled_in(json_encode(policy::effective(policy::encode('monitor', []))), 'desktop'));
        // The Lab profile records the computer, not the phone.
        $this->assertSame([20 => true], recordings::attempts_with_recording($rows, null, 'desktop'));
        $this->assertSame([], recordings::attempts_with_recording($rows, null));
        // Without a configuration in the launch, the quiz's current one applies.
        $this->assertSame([20 => true, 22 => true], recordings::attempts_with_recording(
            $rows,
            policy::encode('lab', []),
            'desktop'
        ));
    }
}
