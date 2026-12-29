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

use mod_quiz\quiz_settings;

/**
 * Tests for "Ignore incident" in the report.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\ignored
 * @covers     \quizaccess_qawana\local\timeline_view
 */
final class ignored_test extends \advanced_testcase {
    /**
     * Quiz, student, service that answers with two equal incidents, and report.
     *
     * @return array quizobj, course, client, report
     */
    private function scenario(): array {
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $event = ['type' => 'face_covered', 'severity' => 'high', 'occurred_at' => 1000, 'details' => []];
        $client = $this->getMockBuilder(api_client::class)->disableOriginalConstructor()
            ->onlyMethods(['get_report', 'ignore_incident'])->getMock();
        $client->method('get_report')->willReturn(json_decode(json_encode([
            'session_id' => 'exs_1', 'moodle_user_id' => $student->id, 'quiz_id' => $quiz->id, 'attempt_id' => 77,
            'events' => [$event, $event, ['severity' => 'low', 'resolved' => ['source' => 'dashboard', 'note' => 'x']] + $event],
        ])));
        $quizobj = quiz_settings::create((int) $quiz->id);
        return [$quizobj, $course, $client, new report($quizobj, $client)];
    }

    public function test_who_can_ignore(): void {
        $this->resetAfterTest();
        [$quizobj, $course] = $this->scenario();
        foreach (['editingteacher' => true, 'manager' => true, 'teacher' => false, 'student' => false] as $role => $can) {
            $user = $this->getDataGenerator()->create_and_enrol($course, $role);
            $this->assertSame($can, has_capability(ignored::CAPABILITY, $quizobj->get_context(), $user), $role);
        }
    }

    public function test_ignore(): void {
        $this->resetAfterTest();
        [$quizobj, $course, $client, $report] = $this->scenario();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $client->expects($this->exactly(2))->method('ignore_incident')
            ->with('exs_1', 'face_covered', 1000, 1, "They fixed\ntheir hair", (int) $teacher->id, fullname($teacher))
            ->willReturnOnConsecutiveCalls(true, false);
        $sink = $this->redirectEvents();
        $ignore = fn($reason) => ignored::ignore($quizobj, $report, 'exs_1', 'face_covered', 1000, 1, $reason);
        $this->assertTrue($ignore(" They fixed\r\ntheir hair "));
        // The next report is requested again from the service.
        $this->assertFalse(\cache::make('quizaccess_qawana', 'sessionreport')->get(report::cache_key('exs_1')));
        $this->assertFalse($ignore("They fixed\ntheir hair"));
        $events = $sink->get_events();
        $this->assertCount(1, $events, 'only logged once');
        $this->assertInstanceOf(\quizaccess_qawana\event\incident_ignored::class, $events[0]);
        $this->assertSame(77, $events[0]->other['attemptid']);
        $this->assertStringContainsString('face_covered', $events[0]->get_description());
        foreach (['  abc ' => 'reasonrequired', str_repeat('a', 1001) => 'reasontoolong'] as $reason => $code) {
            try {
                $ignore($reason);
                $this->fail($code);
            } catch (\moodle_exception $e) {
                $this->assertSame($code, $e->errorcode);
            }
        }
    }

    public function test_name_is_not_sent_if_turned_off(): void {
        $this->resetAfterTest();
        set_config('sendidentity', 0, 'quizaccess_qawana');
        [$quizobj, , $client, $report] = $this->scenario();
        $this->setAdminUser();
        $client->expects($this->once())->method('ignore_incident')
            ->with('exs_1', 'face_covered', 1000, 0, 'No fault', (int) get_admin()->id, null)->willReturn(true);
        ignored::ignore($quizobj, $report, 'exs_1', 'face_covered', 1000, 0, 'No fault');
    }

    public function test_groups_are_respected(): void {
        global $DB;
        $this->resetAfterTest();
        [$quizobj, $course, $client] = $this->scenario();
        $cm = get_coursemodule_from_instance('quiz', $quizobj->get_quizid());
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $cm->id]);
        rebuild_course_cache($course->id, true);
        $quizobj = quiz_settings::create((int) $quizobj->get_quizid());
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $this->editing_role(), $quizobj->get_context()->id, true);
        $this->setUser($teacher);
        $client->expects($this->never())->method('ignore_incident');
        $this->expectException(\moodle_exception::class);
        ignored::ignore($quizobj, new report($quizobj, $client), 'exs_1', 'face_covered', 1000, 0, 'No fault');
    }

    /**
     * Id of the editing teacher role.
     *
     * @return int
     */
    private function editing_role(): int {
        global $DB;
        return (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
    }

    public function test_timeline_button_and_reason(): void {
        global $OUTPUT, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/');
        [, $course, , $report] = $this->scenario();
        $events = $report->timeline([(object) ['session_id' => 'exs_1']]);
        $this->assertSame([0, 1, 2], array_column($events, 'ordinal'));
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $events[1]->severity = 'low';
        $events[1]->incident = false;
        $events[1]->resolved = (object) ['source' => 'moodle', 'moodle_user_id' => $teacher->id, 'at' => 2000,
            'note' => '<b>Hair</b>'];
        $html = fn($can) => $OUTPUT->render_from_template(
            'quizaccess_qawana/timeline',
            (new timeline_view(5, 77, false, $can))->export($events, null)
        );
        $with = $html(true);
        // Only the first one can still be ignored; the one dismissed in the dashboard shows its reason.
        $this->assertSame(1, substr_count($with, 'data-qawana-ignore'));
        $this->assertStringContainsString('data-ordinal="0"', $with);
        $this->assertSame(2, substr_count($with, 'qawana-timeline-ignored'));
        $this->assertStringContainsString(get_string('reviewdismissedbadge', 'quizaccess_qawana'), $with);
        $this->assertStringContainsString(fullname($teacher), $with);
        $this->assertStringContainsString('&lt;b&gt;Hair&lt;/b&gt;', $with);
        // Without the capability there is no button, but who ignored it is still shown.
        $without = $html(false);
        $this->assertStringNotContainsString('data-qawana-ignore', $without);
        $this->assertStringContainsString(fullname($teacher), $without);
    }
}
