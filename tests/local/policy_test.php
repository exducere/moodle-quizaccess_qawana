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

    public function test_background_by_profile(): void {
        $this->resetAfterTest();
        // Lab: computers and classmates are behind the student, so it is not checked.
        $this->assertSame('off', policy::profile_values('lab')['background']);
        $this->assertSame('plain', policy::profile_values('strict')['background']);
        foreach (['standard', 'flexible', 'open_book'] as $p) {
            $this->assertSame('architectural', policy::profile_values($p)['background'], $p);
        }
        $this->assertSame('plain', policy::clean_value('background', 'plain'));
        $this->assertNull(policy::clean_value('background', 'smooth'));
        $q = policy::effective(policy::encode('lab', ['background' => 'architectural']), []);
        $this->assertSame('architectural', $q['background']);
    }

    public function test_apps_during_by_profile(): void {
        $this->resetAfterTest();
        // The kiosk blocks by default in every profile (2026-12-23).
        foreach (policy::PROFILES as $profile) {
            $this->assertSame('block', policy::effective(policy::encode($profile, []), [])['apps_during'], $profile);
        }
        $this->assertNull(policy::clean_value('apps_during', 'warn'));
        // The teacher can change it and the institution can lock it.
        $json = policy::encode('strict', ['apps_during' => 'log']);
        $this->assertSame('log', policy::effective($json, [])['apps_during']);
        $this->assertSame('block', policy::effective($json, ['apps_during' => 'block'])['apps_during']);
    }

    public function test_vm_remote_by_profile(): void {
        $this->resetAfterTest();
        // The kiosk blocks by default in every profile (2026-12-23).
        foreach (policy::PROFILES as $profile) {
            $this->assertSame('block', policy::effective(policy::encode($profile, []), [])['vm_remote'], $profile);
        }
        $this->assertNull(policy::clean_value('vm_remote', 'warn'));
        $json = policy::encode('monitor', ['vm_remote' => 'off']);
        $this->assertSame('off', policy::effective($json, [])['vm_remote']);
        $this->assertSame('block', policy::effective($json, ['vm_remote' => 'block'])['vm_remote']);
    }

    public function test_lab_profile(): void {
        $this->resetAfterTest();
        $lab = policy::effective(policy::encode('lab', []), []);
        $this->assertSame('lab', $lab['profile']);
        $this->assertFalse($lab['customized']);
        // Nothing interrupts the student but detections are recorded; the whole exam is uploaded.
        $this->assertSame('none', $lab['incidents']);
        foreach (['multiple_faces', 'voice', 'gaze', 'scene_change', 'low_light'] as $key) {
            $this->assertSame('log', $lab[$key], $key);
        }
        $this->assertSame('off', $lab['liveness_during']);
        $this->assertFalse($lab['voice_alerts']);
        $this->assertFalse($lab['space_photos']);
        $this->assertSame('cloud', $lab['recording']);
        $this->assertSame('off', $lab['second_camera']);
        // Every other profile flags incidents and does not upload.
        foreach (array_diff(policy::PROFILES, ['lab']) as $p) {
            $v = policy::profile_values($p);
            $this->assertSame('flag', $v['incidents'], $p);
            $this->assertNotSame('cloud', $v['recording'], $p);
        }
        // The upload can be chosen in another profile, and the institution can lock it.
        $std = policy::effective(policy::encode('standard', ['recording' => 'cloud']), []);
        $this->assertSame('cloud', $std['recording']);
        $locked = policy::effective(policy::encode('lab', []), ['recording' => 'video']);
        $this->assertSame('video', $locked['recording']);
        $this->assertTrue($locked['customized']);
        // Labels exist for the report.
        $rows = policy::summary($lab);
        $this->assertSame(get_string('policy_profile_lab', 'quizaccess_qawana'), $rows[0][1]);
        $this->assertContains(get_string('policy_incidents_none', 'quizaccess_qawana'), array_column($rows, 1));
        $this->assertContains(get_string('policy_recording_cloud', 'quizaccess_qawana'), array_column($rows, 1));
    }

    public function test_monitor_profile(): void {
        $this->resetAfterTest();
        $monitor = policy::effective(policy::encode('monitor', []), []);
        $this->assertFalse($monitor['customized']);
        $this->assertFalse(policy::uses_camera($monitor));
        $this->assertTrue(policy::uses_camera(policy::effective(null, [])));
        foreach (policy::MONITOR_FIXED as $key => $value) {
            $this->assertSame($value, $monitor[$key], $key);
        }
        $this->assertSame(['desk', 'recording'], $monitor['instructions']);
        $this->assertSame('flag', $monitor['incidents']);
        // Neither the teacher nor the institution can turn on what needs a camera.
        $forced = policy::effective(
            policy::encode('monitor', ['voice' => 'warn', 'recording' => 'video', 'battery_min' => 80,
                'instructions' => ['lighting', 'recording']]),
            ['space_photos' => true, 'second_camera' => 'required', 'multiple_faces' => 'warn', 'network' => 'reduced']
        );
        foreach (policy::MONITOR_FIXED as $key => $value) {
            $this->assertSame($value, $forced[$key], $key);
        }
        $this->assertSame(['recording'], $forced['instructions']);
        $this->assertSame(80, $forced['battery_min']);
        $this->assertSame('reduced', $forced['network']);
        $this->assertTrue($forced['customized']);
        // Recording the screen instead of the camera cannot be chosen in other profiles.
        $this->assertSame('video', policy::effective(policy::encode('standard', ['recording' => 'screen']), [])['recording']);
        // The report only lists what applies.
        $rows = policy::summary($monitor);
        $this->assertSame(get_string('policy_profile_monitor', 'quizaccess_qawana'), $rows[0][1]);
        $this->assertContains(get_string('policy_recording_screen', 'quizaccess_qawana'), array_column($rows, 1));
        $this->assertNotContains(get_string('policy_voice', 'quizaccess_qawana'), array_column($rows, 0));
    }

    public function test_instructions(): void {
        $this->resetAfterTest();
        foreach (array_diff(policy::PROFILES, ['monitor']) as $p) {
            $this->assertSame(policy::INSTRUCTIONS, policy::effective(policy::encode($p, []), [])['instructions'], $p);
        }
        // The order is always the one of the app, unknown ones are dropped and none is a valid choice.
        $json = policy::encode('standard', ['instructions' => ['recording', 'other', 'lighting']]);
        $this->assertSame(['lighting', 'recording'], policy::effective($json, [])['instructions']);
        $none = policy::effective(policy::encode('standard', ['instructions' => []]), []);
        $this->assertSame([], $none['instructions']);
        $this->assertTrue($none['customized']);
        // Locked by the institution (stored by Moodle as text).
        set_config('policy_instructions', 'desk,recording', 'quizaccess_qawana');
        $this->assertSame(['lighting', 'recording'], policy::effective($json)['instructions']);
        set_config('policy_instructions_locked', 1, 'quizaccess_qawana');
        $this->assertSame(['desk', 'recording'], policy::effective($json)['instructions']);
        $labels = policy::value_label('instructions', ['desk']);
        $this->assertSame(get_string('policy_instruction_desk', 'quizaccess_qawana'), $labels);
    }
}
