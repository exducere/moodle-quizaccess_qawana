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

namespace quizaccess_qawana\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use quizaccess_qawana\local\annulment;
use quizaccess_qawana\local\evidence_store;

/**
 * Tests for the privacy provider: teachers in the annulment history and evidence photos.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass Quiz. */
    private \stdClass $quiz;

    /** @var \context_module Quiz context. */
    private \context_module $context;

    /** @var \stdClass Student with an attempt annulled by the teacher. */
    private \stdClass $student;

    /** @var \stdClass Teacher who annulled it. */
    private \stdClass $teacher;

    /** @var int Attempt. */
    private int $attemptid;

    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $this->quiz = $gen->create_module('quiz', ['course' => $course->id, 'qawanarequired' => 1]);
        $this->context = \context_module::instance($this->quiz->cmid);
        $this->student = $gen->create_and_enrol($course, 'student');
        $this->teacher = $gen->create_and_enrol($course, 'editingteacher');
        $this->attemptid = $DB->insert_record('quiz_attempts', (object) ['quiz' => $this->quiz->id,
            'userid' => $this->student->id, 'attempt' => 1, 'uniqueid' => 900000, 'layout' => '', 'currentpage' => 0,
            'preview' => 0, 'state' => 'finished', 'timestart' => 1000, 'timefinish' => 2000, 'timemodified' => 2000]);
    }

    /**
     * Row of the annulment history.
     *
     * @param int $actorid
     * @return int id
     */
    private function annul(int $actorid): int {
        global $DB;
        return $DB->insert_record('quizaccess_qawana_annul', (object) ['quizid' => $this->quiz->id,
            'attemptid' => $this->attemptid, 'userid' => $this->student->id, 'action' => annulment::ANNUL,
            'reason' => 'Phone', 'grade' => 0, 'actorid' => $actorid, 'timecreated' => 3000]);
    }

    /**
     * Stores an evidence photo of an attempt of the student.
     *
     * @param int $attemptid
     * @param string $id
     */
    private function photo(int $attemptid, string $id): void {
        get_file_storage()->create_file_from_string(['contextid' => $this->context->id,
            'component' => evidence_store::COMPONENT, 'filearea' => evidence_store::AREA, 'itemid' => $attemptid,
            'filepath' => '/', 'filename' => evidence_store::filename($id), 'userid' => $this->student->id], 'jpeg');
    }

    public function test_deleting_a_teacher_keeps_the_history_without_them(): void {
        global $DB;
        $mine = $this->annul((int) $this->teacher->id);
        $automatic = $this->annul(annulment::SYSTEM);
        $colleague = $this->annul(2);
        provider::delete_data_for_user(new approved_contextlist($this->teacher, 'quizaccess_qawana', [$this->context->id]));
        $actor = fn($id) => (int) $DB->get_field('quizaccess_qawana_annul', 'actorid', ['id' => $id]);
        $this->assertSame(annulment::ANONYMOUS, $actor($mine));
        $this->assertSame(annulment::SYSTEM, $actor($automatic));
        $this->assertSame(2, $actor($colleague));
        $this->assertNotSame(annulment::SYSTEM, annulment::ANONYMOUS);

        // The teacher no longer appears in the quiz; the student still does.
        $userlist = new userlist($this->context, 'quizaccess_qawana');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([(int) $this->student->id, 2], array_map('intval', $userlist->get_userids()));
        $this->assertEmpty(provider::get_contexts_for_userid((int) $this->teacher->id)->get_contextids());
    }

    public function test_deleting_several_users(): void {
        global $DB;
        $id = $this->annul((int) $this->teacher->id);
        provider::delete_data_for_users(new approved_userlist($this->context, 'quizaccess_qawana', [$this->teacher->id]));
        $this->assertEquals(annulment::ANONYMOUS, $DB->get_field('quizaccess_qawana_annul', 'actorid', ['id' => $id]));
        provider::delete_data_for_users(new approved_userlist($this->context, 'quizaccess_qawana', [$this->student->id]));
        $this->assertFalse($DB->record_exists('quizaccess_qawana_annul', ['id' => $id]));
    }

    public function test_photos_without_an_automatic_review(): void {
        global $DB;
        $deleted = $this->attemptid + 1000;
        $this->photo($this->attemptid, 'ev1');
        $this->photo($deleted, 'ev2');
        $this->assertFalse($DB->record_exists('quizaccess_qawana_check', []));
        $this->assertEquals(
            [$this->context->id],
            provider::get_contexts_for_userid((int) $this->student->id)->get_contextids()
        );
        $userlist = new userlist($this->context, 'quizaccess_qawana');
        provider::get_users_in_context($userlist);
        $this->assertEquals([$this->student->id], $userlist->get_userids());

        $contexts = new approved_contextlist($this->student, 'quizaccess_qawana', [$this->context->id]);
        provider::export_user_data($contexts);
        $path = [get_string('pluginname', 'quizaccess_qawana'), 'evidence'];
        $writer = writer::with_context($this->context);
        $this->assertCount(1, $writer->get_files(array_merge($path, [$this->attemptid])));
        $this->assertCount(1, $writer->get_files(array_merge($path, [$deleted])));

        // Another user's deletion does not touch them; the student's does.
        provider::delete_data_for_user(new approved_contextlist($this->teacher, 'quizaccess_qawana', [$this->context->id]));
        $this->assertSame(1, evidence_store::count($this->context, $this->attemptid));
        provider::delete_data_for_user($contexts);
        $this->assertSame(0, evidence_store::count($this->context, $this->attemptid));
        $this->assertSame(0, evidence_store::count($this->context, $deleted));
    }
}
