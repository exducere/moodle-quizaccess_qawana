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
 * Tests for the per-quiz proctoring configuration (profile, teacher and institution).
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\policy
 */
final class policy_test extends \advanced_testcase {
    public function test_no_configuration_is_standard(): void {
        $this->resetAfterTest();
        $e = policy::effective(null);
        $this->assertSame('standard', $e['profile']);
        $this->assertSame('warn', $e['multiple_faces']);
        $this->assertSame(60, $e['offline_tolerance_s']);
        $this->assertFalse($e['customized']);
    }

    public function test_teacher_and_institution(): void {
        $this->resetAfterTest();
        $json = policy::encode('flexible', ['multiple_faces' => 'warn', 'gaze_after_s' => '5',
            'allowed_objects' => ['book', 'cell phone'], 'voice' => 'shout']);
        $e = policy::effective($json);
        $this->assertSame('flexible', $e['profile']);
        $this->assertSame('warn', $e['multiple_faces']);
        $this->assertSame('log', $e['voice']);
        $this->assertSame(5, $e['gaze_after_s']);
        $this->assertSame(['book'], $e['allowed_objects']);
        $this->assertTrue($e['customized']);

        // What the institution locked wins over the profile and the teacher.
        set_config('policy_multiple_faces', 'off', 'quizaccess_qawana');
        set_config('policy_multiple_faces_locked', 1, 'quizaccess_qawana');
        set_config('policy_saver_mode', 0, 'quizaccess_qawana');
        set_config('policy_saver_mode_locked', 1, 'quizaccess_qawana');
        $e = policy::effective($json);
        $this->assertSame('off', $e['multiple_faces']);
        $this->assertFalse($e['saver_mode']);
    }

    public function test_site_default_profile(): void {
        $this->resetAfterTest();
        set_config('policy_profile', 'strict', 'quizaccess_qawana');
        $this->assertSame('strict', policy::effective(null)['profile']);
        $this->assertSame(80, policy::effective(null)['battery_min']);
    }

    public function test_summary_for_report(): void {
        $this->resetAfterTest();
        $rows = array_column(array_map(fn($r) => ['l' => $r[0], 'v' => $r[1]], policy::summary(policy::effective(
            policy::encode('open_book', [])
        ))), 'v', 'l');
        $this->assertSame(
            get_string('policy_profile_open_book', 'quizaccess_qawana'),
            $rows[get_string('policy_profile', 'quizaccess_qawana')]
        );
        $this->assertSame(
            get_string('policy_object_book', 'quizaccess_qawana'),
            $rows[get_string('policy_allowed_objects', 'quizaccess_qawana')]
        );
    }

    public function test_second_camera(): void {
        $this->resetAfterTest();
        // Off in every profile; the teacher enables it by hand.
        foreach (policy::PROFILES as $p) {
            $this->assertSame('off', policy::effective(policy::encode($p, []))['second_camera']);
        }
        $json = policy::encode('standard', ['second_camera' => 'required']);
        $this->assertSame('required', policy::effective($json)['second_camera']);
        $this->assertSame('off', policy::effective(policy::encode('standard', ['second_camera' => 'si']))['second_camera']);
        // The institution can lock it like the other controls.
        set_config('policy_second_camera', 'recommended', 'quizaccess_qawana');
        set_config('policy_second_camera_locked', 1, 'quizaccess_qawana');
        $json = policy::encode('standard', ['second_camera' => 'off']);
        $this->assertSame('recommended', policy::effective($json)['second_camera']);
        $this->assertTrue(recordings::enabled_in(json_encode(policy::effective(null))));
        $this->assertFalse(recordings::enabled_in(null));
        $this->assertFalse(recordings::enabled_in('{"second_camera":"off"}'));
    }
}
