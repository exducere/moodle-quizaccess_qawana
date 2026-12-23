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

defined('MOODLE_INTERNAL') || die();

// Moodle 4.1: declares the 4.2+ class names used below.
\quizaccess_qawana\local\compat::aliases();

/**
 * Tests for separate groups in the report, its captures and recordings, and the annulment.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\group_access
 * @covers     \quizaccess_qawana\local\report
 */
final class group_access_test extends \advanced_testcase {
    /**
     * Course with groups A and B, one student in each and one in none, and a quiz with Qawana.
     *
     * @param int $groupmode of the quiz
     * @param array $course extra course settings
     * @return \stdClass course, quiz, quizobj, cm, groupa, groupb, a, b, none
     */
    private function scenario(int $groupmode, array $course = []): \stdClass {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $s = new \stdClass();
        $s->course = $gen->create_course($course);
        $s->quiz = $gen->create_module('quiz', ['course' => $s->course->id, 'qawanarequired' => 1, 'groupmode' => $groupmode]);
        $s->groupa = $gen->create_group(['courseid' => $s->course->id]);
        $s->groupb = $gen->create_group(['courseid' => $s->course->id]);
        foreach (['a', 'b', 'none'] as $who) {
            $s->$who = $gen->create_and_enrol($s->course, 'student');
        }
        $gen->create_group_member(['groupid' => $s->groupa->id, 'userid' => $s->a->id]);
        $gen->create_group_member(['groupid' => $s->groupb->id, 'userid' => $s->b->id]);
        $s->quizobj = quiz_settings::create($s->quiz->id);
        $s->cm = $s->quizobj->get_cm();
        return $s;
    }

    /**
     * Logs in a new user of the course, optionally in a group.
     *
     * @param \stdClass $s scenario
     * @param string $role
     * @param \stdClass|null $group
     * @return \stdClass
     */
    private function login(\stdClass $s, string $role, ?\stdClass $group = null): \stdClass {
        $user = $this->getDataGenerator()->create_and_enrol($s->course, $role);
        if ($group) {
            $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
        }
        $this->setUser($user);
        return $user;
    }

    /**
     * Report whose service has one session per student, without attempts.
     *
     * @param \stdClass $s scenario
     * @return report
     */
    private function report(\stdClass $s): report {
        $client = new class extends api_client {
            /** @var array session id => Moodle user id */
            public array $owners = [];
            /** @var int */
            public int $quizid = 0;
            /**
             * Test double without HTTP configuration.
             */
            public function __construct() {
            }
            /**
             * One session per student.
             *
             * @param int $quizid
             * @return array
             */
            public function get_quiz_sessions(int $quizid): array {
                $out = [];
                foreach ($this->owners as $id => $userid) {
                    $out[] = (object) ['session_id' => $id, 'moodle_user_id' => $userid, 'attempt_id' => null,
                        'incident_count' => 1, 'serious' => 1, 'minor' => 0, 'created_at' => 1000];
                }
                return $out;
            }
            /**
             * Report of a session.
             *
             * @param string $sessionid
             * @return \stdClass
             */
            public function get_report(string $sessionid): \stdClass {
                $data = (object) ['session_id' => $sessionid, 'quiz_id' => $this->quizid, 'events' => [], 'evidence' => []];
                if ($this->owners[$sessionid]) {
                    $data->moodle_user_id = $this->owners[$sessionid];
                }
                return $data;
            }
        };
        $client->owners = ['exs_a' => (int) $s->a->id, 'exs_b' => (int) $s->b->id, 'exs_none' => (int) $s->none->id];
        $client->quizid = (int) $s->quiz->id;
        return new report($s->quizobj, $client);
    }

    /**
     * Students in the rows the current user sees.
     *
     * @param report $report
     * @return int[]
     */
    private function seen(report $report): array {
        $ids = array_map(fn($r) => (int) $r->userid, $report->visible_rows());
        sort($ids);
        return $ids;
    }

    /**
     * All the students of the scenario, in order.
     *
     * @param \stdClass $s
     * @return int[]
     */
    private function everyone(\stdClass $s): array {
        $ids = [(int) $s->a->id, (int) $s->b->id, (int) $s->none->id];
        sort($ids);
        return $ids;
    }

    public function test_teacher_only_sees_own_group(): void {
        $s = $this->scenario(SEPARATEGROUPS);
        $this->login($s, 'teacher', $s->groupa);
        $report = $this->report($s);
        $this->assertSame([(int) $s->a->id], $this->seen($report));
        $totals = report::totals($report->visible_rows());
        $this->assertSame(1, $totals['monitored']);
        $this->assertSame(1, $totals['incidents']);
        $this->assertTrue(group_access::can_access($s->cm, (int) $s->a->id));
        $this->assertFalse(group_access::can_access($s->cm, (int) $s->b->id));
        $this->assertFalse(group_access::can_access($s->cm, (int) $s->none->id));
        $this->assertFalse(group_access::can_access($s->cm, 0));
        // The scheduled task still reviews every student.
        $this->assertCount(3, $report->rows());
    }

    public function test_teacher_without_groups_sees_nobody(): void {
        $s = $this->scenario(SEPARATEGROUPS);
        $this->login($s, 'teacher');
        $this->assertSame([], $this->seen($this->report($s)));
        $this->assertTrue(group_access::without_groups($s->cm));
    }

    public function test_teacher_in_two_groups(): void {
        $s = $this->scenario(SEPARATEGROUPS);
        $user = $this->login($s, 'teacher', $s->groupa);
        $this->getDataGenerator()->create_group_member(['groupid' => $s->groupb->id, 'userid' => $user->id]);
        $expected = [(int) $s->a->id, (int) $s->b->id];
        sort($expected);
        $this->assertSame($expected, $this->seen($this->report($s)));
    }

    public function test_access_all_groups(): void {
        $s = $this->scenario(SEPARATEGROUPS);
        // Editing teachers have moodle/site:accessallgroups by default.
        $this->login($s, 'editingteacher', $s->groupa);
        $this->assertSame($this->everyone($s), $this->seen($this->report($s)));
        $this->assertFalse(group_access::without_groups($s->cm));
    }

    public function test_editing_teacher_without_the_capability(): void {
        global $DB;
        $s = $this->scenario(SEPARATEGROUPS);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability(
            'moodle/site:accessallgroups',
            CAP_PROHIBIT,
            $roleid,
            \context_course::instance($s->course->id)->id,
            true
        );
        $this->login($s, 'editingteacher', $s->groupb);
        $this->assertSame([(int) $s->b->id], $this->seen($this->report($s)));
        group_access::require_access($s->cm, (int) $s->b->id);
        $this->expectException(\required_capability_exception::class);
        group_access::require_access($s->cm, (int) $s->a->id);
    }

    public function test_other_group_modes_are_not_restricted(): void {
        foreach ([NOGROUPS, VISIBLEGROUPS] as $mode) {
            $s = $this->scenario($mode);
            $this->login($s, 'teacher', $s->groupa);
            $this->assertSame($this->everyone($s), $this->seen($this->report($s)));
        }
    }

    public function test_group_mode_forced_by_the_course(): void {
        $s = $this->scenario(NOGROUPS, ['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $this->login($s, 'teacher', $s->groupa);
        $this->assertSame([(int) $s->a->id], $this->seen($this->report($s)));
    }

    public function test_only_groups_of_the_quiz_grouping(): void {
        global $DB;
        $s = $this->scenario(SEPARATEGROUPS);
        $gen = $this->getDataGenerator();
        $grouping = $gen->create_grouping(['courseid' => $s->course->id]);
        $gen->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $s->groupb->id]);
        $DB->set_field('course_modules', 'groupingid', $grouping->id, ['id' => $s->cm->id]);
        rebuild_course_cache($s->course->id, true);
        $user = $this->login($s, 'teacher', $s->groupa);
        $cm = get_coursemodule_from_id('quiz', $s->cm->id, 0, false, MUST_EXIST);
        // Group A is outside the grouping, so it gives no access.
        $this->assertSame([(int) $user->id => true], group_access::visible_users($cm));
        $gen->create_group_member(['groupid' => $s->groupb->id, 'userid' => $user->id]);
        $this->assertTrue(group_access::can_access($cm, (int) $s->b->id));
        $this->assertFalse(group_access::can_access($cm, (int) $s->a->id));
    }

    public function test_session_of_another_group(): void {
        $s = $this->scenario(SEPARATEGROUPS);
        $this->login($s, 'teacher', $s->groupa);
        $report = $this->report($s);
        $this->assertSame('exs_a', $report->visible_session_report('exs_a')->session_id);
        // Also when the report of that session is already cached.
        $report->session_report('exs_b');
        $this->expectException(\required_capability_exception::class);
        $report->visible_session_report('exs_b');
    }

    public function test_session_without_known_student(): void {
        $s = $this->scenario(SEPARATEGROUPS);
        $report = $this->report($s);
        $report->client()->owners['exs_x'] = 0;
        $this->login($s, 'editingteacher');
        $this->assertSame('exs_x', $report->visible_session_report('exs_x')->session_id);
        $this->login($s, 'teacher', $s->groupa);
        $this->expectException(\required_capability_exception::class);
        $report->visible_session_report('exs_x');
    }
}
