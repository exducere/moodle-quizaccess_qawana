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

defined('MOODLE_INTERNAL') || die();

// Moodle 4.1: declares the 4.2+ class names used below.
\quizaccess_qawana\local\compat::aliases();

/**
 * The plugin decides like Moodle does: overrides and access rules.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\access
 */
final class access_test extends \advanced_testcase {
    /**
     * Quiz with one question, the given settings and Qawana enabled.
     *
     * @param \stdClass $course
     * @param array $settings
     * @return \stdClass course module
     */
    private function quiz(\stdClass $course, array $settings): \stdClass {
        global $DB;
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id] + $settings);
        $qgen = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $qgen->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        $q = $qgen->create_question('truefalse', null, ['category' => $cat->id]);
        quiz_add_quiz_question($q->id, $quiz);
        \quizaccess_qawana\local\compat::recompute_quiz_sumgrades(\mod_quiz\quiz_settings::create($quiz->id));
        $DB->insert_record('quizaccess_qawana', (object) ['quizid' => $quiz->id, 'required' => 1, 'incidentpolicy' => 1]);
        return get_coursemodule_from_instance('quiz', $quiz->id);
    }

    public function test_closed_with_user_override(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $withoverride = $gen->create_and_enrol($course, 'student');
        $withoutoverride = $gen->create_and_enrol($course, 'student');
        $now = time();
        $cm = $this->quiz($course, ['timeopen' => $now - 2 * DAYSECS, 'timeclose' => $now - DAYSECS, 'timelimit' => 600]);
        $DB->insert_record('quiz_overrides', (object) ['quiz' => $cm->instance, 'userid' => $withoverride->id,
            'timeclose' => $now + DAYSECS, 'timelimit' => 1200, 'attempts' => 2]);

        $this->setUser($withoutoverride);
        $s = access::status($cm, (int) $withoutoverride->id, $now);
        $this->assertFalse($s['canstart']);
        $this->assertNotEmpty($s['blockedreasons']);
        $this->assertSame($now - DAYSECS, $s['timeclose']);
        $this->assertFalse($s['overridden']);

        $this->setUser($withoverride);
        $s = access::status($cm, (int) $withoverride->id, $now);
        $this->assertTrue($s['canstart']);
        $this->assertSame([], $s['blockedreasons']);
        $this->assertSame($now + DAYSECS, $s['timeclose']);
        $this->assertSame(1200, $s['timelimit']);
        $this->assertSame(2, $s['attemptsallowed']);
        $this->assertTrue($s['overridden']);
    }

    public function test_password_network_and_attempts(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student');
        $this->setUser($student);

        // Moodle 4.5 takes the password from the form field quizpassword; 5.x from password.
        $cm = $this->quiz($course, ['password' => 'secret123', 'quizpassword' => 'secret123']);
        $s = access::status($cm, (int) $student->id);
        $this->assertTrue($s['canstart']);
        $this->assertTrue($s['requirespassword']);

        $cm = $this->quiz($course, ['subnet' => '10.255.255.0/24']);
        $s = access::status($cm, (int) $student->id);
        $this->assertFalse($s['canstart']);

        $cm = $this->quiz($course, ['attempts' => 1]);
        $quizobj = \mod_quiz\quiz_settings::create((int) $cm->instance, (int) $student->id);
        $attempt = quiz_prepare_and_start_new_attempt($quizobj, 1, null);
        $attemptobj = \mod_quiz\quiz_attempt::create($attempt->id);
        if (method_exists($attemptobj, 'process_submit')) {
            // Moodle 5.0+: submit, then grade.
            $attemptobj->process_submit(time(), false);
            $attemptobj->process_grade_submission(time());
        } else {
            $attemptobj->process_finish(time(), false);
        }
        $s = access::status($cm, (int) $student->id);
        $this->assertFalse($s['canstart']);
        $this->assertSame(1, $s['attemptsused']);
    }
}
