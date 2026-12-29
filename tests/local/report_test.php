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
 * Tests for joining Qawana sessions with attempts and for the report filters.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\report
 */
final class report_test extends \advanced_testcase {
    public function test_match_attempt_by_id_then_by_time(): void {
        $a1 = (object) ['id' => 10, 'timestart' => 1000, 'timefinish' => 2000];
        $a2 = (object) ['id' => 11, 'timestart' => 5000, 'timefinish' => 6000];
        $this->assertSame($a2, report::match_attempt((object) ['attempt_id' => 11, 'created_at' => 1], [$a1, $a2]));
        $this->assertSame($a1, report::match_attempt((object) ['attempt_id' => null, 'created_at' => 900,
            'first_event_at' => 1100, 'last_event_at' => 1900], [$a1, $a2]));
        $this->assertSame($a2, report::match_attempt((object) ['created_at' => 4800, 'first_event_at' => 5050,
            'last_event_at' => 5900], [$a1, $a2]));
        // It names an attempt that does not exist: never matched by time to another one.
        $this->assertNull(report::match_attempt((object) ['attempt_id' => 99, 'created_at' => 900,
            'first_event_at' => 1100, 'last_event_at' => 1900], [$a1, $a2]));
        $this->assertNull(report::match_attempt((object) ['created_at' => 9000, 'first_event_at' => 9000,
            'last_event_at' => 9500], [$a1, $a2]));
    }

    public function test_incident_rule(): void {
        $this->assertTrue(report::is_incident((object) ['type' => 'face_missing', 'severity' => 'high']));
        $this->assertTrue(report::is_incident((object) ['type' => 'gaze_away', 'severity' => 'medium']));
        $this->assertFalse(report::is_incident((object) ['type' => 'connection_interrupted', 'severity' => 'low']));
        $this->assertFalse(report::is_incident((object) ['type' => 'answer_snapshot', 'severity' => 'medium']));
        $this->assertFalse(report::is_incident((object) ['type' => 'equipment_pending', 'severity' => 'medium']));
        $this->assertFalse(report::is_incident((object) ['type' => 'incident_acknowledged', 'severity' => 'high']));
    }

    public function test_timeline_names_and_levels(): void {
        $ev = fn($type, $details = []) => (object) ['type' => $type, 'details' => (object) $details];
        $this->assertSame(get_string('event_recording_started', 'quizaccess_qawana'), ui::event_name($ev('recording_started')));
        $this->assertSame(get_string('event_equipment_pending', 'quizaccess_qawana'), ui::event_name($ev('equipment_pending')));
        $this->assertSame(get_string('incident_face_covered', 'quizaccess_qawana'), ui::event_name($ev('face_covered')));
        $this->assertStringContainsString('cell phone', ui::event_name($ev(
            'forbidden_object',
            ['objects' => [(object) ['name' => 'cell phone']]]
        )));
        $label = 'Three or more keyboards';
        $this->assertSame($label, ui::event_name($ev('multiple_input_devices', ['label' => $label])));
        $this->assertSame(
            get_string('event_student_exit_media', 'quizaccess_qawana'),
            ui::event_name($ev('student_exit', ['cause' => 'media_lost', 'student_reason' => 'It did not come back']))
        );
        $this->assertSame(get_string('incident_student_exit', 'quizaccess_qawana'), ui::event_name($ev('student_exit')));
        $this->assertSame('serious', ui::event_level('high'));
        $this->assertSame('serious', ui::event_level('critical'));
        $this->assertSame('minor', ui::event_level('medium'));
        $this->assertSame('info', ui::event_level('low'));
    }

    public function test_filters_and_totals(): void {
        $this->resetAfterTest();
        $u1 = $this->getDataGenerator()->create_user(['firstname' => 'Erick', 'lastname' => 'Pinta', 'username' => 'epinta']);
        $u2 = $this->getDataGenerator()->create_user(['firstname' => 'Jahir', 'lastname' => 'Guzman', 'username' => 'jguzman']);
        $rows = [
            (object) ['user' => $u1, 'incident_count' => 5, 'types' => ['face_not_centered' => 3, 'gaze_away' => 2],
                'time' => 1000, 'attempt' => (object) ['attempt' => 1], 'annul' => (object) ['id' => 1, 'action' => 'annul']],
            (object) ['user' => $u2, 'incident_count' => 0, 'types' => [], 'time' => 2000,
                'attempt' => (object) ['attempt' => 2], 'annul' => null],
            (object) ['user' => $u2, 'incident_count' => 2, 'types' => ['phone_detected' => 2], 'time' => 3000,
                'attempt' => (object) ['attempt' => 3], 'annul' => (object) ['id' => 2, 'action' => 'hold']],
        ];
        $this->assertCount(2, report::filter($rows, ['q' => 'guzm']));
        $this->assertCount(2, report::filter($rows, ['only' => 1]));
        $this->assertCount(1, report::filter($rows, ['type' => 'gaze_away']));
        $this->assertCount(0, report::filter($rows, ['min' => 6]));
        $this->assertCount(1, report::filter($rows, ['attempt' => 2]));
        $this->assertCount(1, report::filter($rows, ['status' => 'annulled']));
        $this->assertCount(1, report::filter($rows, ['status' => 'held']));
        $this->assertCount(1, report::filter($rows, ['status' => 'valid']));
        $this->assertSame($u2, report::filter($rows, [])[0]->user);
        $this->assertSame($u1, report::filter($rows, ['sort' => 'asc'])[0]->user);
        $this->assertSame(
            ['monitored' => 3, 'incidents' => 7, 'withincidents' => 2, 'annulled' => 1, 'held' => 1],
            report::totals($rows)
        );
    }
}
