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

namespace quizaccess_qawana\external;

use core_external\external_api;
use quizaccess_qawana\local\api_client;
use quizaccess_qawana\local\launcher;

defined('MOODLE_INTERNAL') || die();

// Moodle 4.1: declares the 4.2+ class names used below.
\quizaccess_qawana\local\compat::aliases();

/**
 * Tests for the web service functions of the plugin.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\external\get_exams
 * @covers     \quizaccess_qawana\external\get_identity_status
 * @covers     \quizaccess_qawana\external\get_launch_status
 * @covers     \quizaccess_qawana\external\renew_access
 */
final class external_test extends \advanced_testcase {
    /**
     * Student with a current launch in a quiz with Qawana.
     *
     * @return array [student, launch row]
     */
    private function launch(): array {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student');
        $quiz = $gen->create_module('quiz', ['course' => $course->id, 'qawanarequired' => 1]);
        $launch = (object) ['userid' => $student->id, 'cmid' => $quiz->cmid, 'quizid' => $quiz->id, 'launchref' => 'ref',
            'sessionid' => 'exs_1', 'timecreated' => time() - 10, 'timeexpires' => time() + HOURSECS];
        $launch->id = $DB->insert_record('quizaccess_qawana_launch', $launch);
        return [$student, $launch];
    }

    /**
     * Calls a function as the browser does and returns its answer.
     *
     * @param string $function
     * @param array $args
     * @return array
     */
    private function ajax(string $function, array $args): array {
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function($function, $args, true);
    }

    public function test_launch_status(): void {
        global $DB;
        [$student, $launch] = $this->launch();
        $this->setUser($student);
        $function = 'quizaccess_qawana_get_launch_status';
        $answer = $this->ajax($function, ['launchid' => $launch->id]);
        $this->assertFalse($answer['error']);
        $this->assertSame(['used' => false, 'finished' => false], $answer['data']);
        $DB->set_field('quizaccess_qawana_launch', 'wstokenid', 7, ['id' => $launch->id]);
        $this->assertTrue($this->ajax($function, ['launchid' => $launch->id])['data']['used']);

        // Someone else's launch tells nothing.
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertSame(['used' => false, 'finished' => false], $this->ajax($function, ['launchid' => $launch->id])['data']);
    }

    public function test_identity_status_only_for_own_registration(): void {
        global $SESSION;
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $SESSION->quizaccess_qawana_checkins = ['chk_mine'];
        $answer = $this->ajax('quizaccess_qawana_get_identity_status', ['checkinid' => 'chk_other']);
        $this->assertTrue($answer['error']);
        $this->assertSame('invalidaccess', $answer['exception']->errorcode);
    }

    public function test_identity_status_format(): void {
        $client = $this->createMock(api_client::class);
        $client->method('get_enrollment_checkin')->willReturnOnConsecutiveCalls(
            (object) ['state' => 'connected', 'step' => 'face', 'expires_at' => 1],
            (object) ['state' => 'waiting', 'step' => null]
        );
        $this->assertSame(['state' => 'connected', 'step' => 'face'], get_identity_status::status($client, 'c'));
        $this->assertSame(['state' => 'waiting', 'step' => ''], get_identity_status::status($client, 'c'));
    }

    public function test_exams_respect_the_identity_setting(): void {
        global $CFG;
        [$student, $launch] = $this->launch();
        $CFG->enablewebservices = 1;
        $CFG->webserviceprotocols = 'rest';
        assign_capability('webservice/rest:use', CAP_ALLOW, $CFG->defaultuserroleid, \context_system::instance()->id, true);
        $access = launcher::issue_ws_token($student, $launch);
        $this->setUser($student);
        $_GET['wstoken'] = $access['wstoken'];
        $answer = external_api::clean_returnvalue(get_exams::execute_returns(), get_exams::execute());
        $this->assertSame($student->email, $answer['student']['email']);
        set_config('sendidentity', 0, 'quizaccess_qawana');
        $answer = external_api::clean_returnvalue(get_exams::execute_returns(), get_exams::execute());
        $this->assertSame('', $answer['student']['email']);
        $this->assertSame($student->firstname, $answer['student']['firstname']);
        $this->assertCount(1, $answer['exams']);
        unset($_GET['wstoken']);
    }

    public function test_renew_access_from_the_app(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/question/engine/lib.php');
        [$student, $launch] = $this->launch();
        $CFG->enablewebservices = 1;
        $CFG->webserviceprotocols = 'rest';
        assign_capability('webservice/rest:use', CAP_ALLOW, $CFG->defaultuserroleid, \context_system::instance()->id, true);
        // The app can call it: it is in its service.
        $service = $DB->get_field('external_services', 'id', ['shortname' => launcher::SERVICE], MUST_EXIST);
        $this->assertTrue($DB->record_exists('external_services_functions', ['externalserviceid' => $service,
            'functionname' => 'quizaccess_qawana_renew_access']));

        $usage = \question_engine::make_questions_usage_by_activity('mod_quiz', \context_module::instance($launch->cmid));
        $usage->set_preferred_behaviour('deferredfeedback');
        \question_engine::save_questions_usage_by_activity($usage);
        $DB->insert_record('quiz_attempts', (object) [
            'quiz' => $launch->quizid, 'userid' => $student->id, 'attempt' => 1, 'uniqueid' => $usage->get_id(), 'layout' => '',
            'currentpage' => 0, 'preview' => 0, 'state' => 'inprogress', 'timestart' => time(), 'timefinish' => 0,
            'timemodified' => time(), 'timecheckstate' => null,
        ]);
        $_GET['wstoken'] = launcher::issue_ws_token($student, $launch)['wstoken'];
        $this->setUser($student);
        $answer = external_api::clean_returnvalue(renew_access::execute_returns(), renew_access::execute());
        $this->assertEqualsWithDelta(6 * HOURSECS, $answer['secondsleft'], 5);
        $expires = $DB->get_field('quizaccess_qawana_launch', 'timeexpires', ['id' => $launch->id]);
        $this->assertEquals($answer['validuntil'], $expires);

        // A hidden quiz is as closed for this as for the rest of Moodle.
        set_coursemodule_visible($launch->cmid, 0);
        \course_modinfo::clear_instance_cache();
        try {
            renew_access::execute();
            $this->fail('should have been rejected');
        } catch (\moodle_exception $e) {
            $this->assertNotSame('renew_max', $e->errorcode);
        }
        set_coursemodule_visible($launch->cmid, 1);
        // Neither can someone else with that token.
        $this->setUser($this->getDataGenerator()->create_user());
        try {
            renew_access::execute();
            $this->fail('should have been rejected');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidentry', $e->errorcode);
        }
        unset($_GET['wstoken']);
    }
}
