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

require_once(__DIR__ . '/../fixtures/token_test_signer.php');

/**
 * Tests for the entry from the app (enter.php -> launcher::verify_entry).
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\launcher
 */
final class launcher_test extends \advanced_testcase {
    /** @var string Sodium secret key of the test "service". */
    private string $secret;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /** @var \stdClass Quiz course module. */
    private \stdClass $cm;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $pair = sodium_crypto_sign_seed_keypair(str_repeat("\x02", 32));
        $this->secret = sodium_crypto_sign_secretkey($pair);
        set_config('publickeys', json_encode([[
            'kid' => 'test', 'alg' => 'Ed25519',
            'public_key' => token::b64url_encode(sodium_crypto_sign_publickey($pair)),
        ]]), 'quizaccess_qawana');
        set_config('siteid', 'site_test', 'quizaccess_qawana');

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $this->student = $gen->create_and_enrol($course, 'student');
        $quiz = $gen->create_module('quiz', ['course' => $course->id]);
        $this->cm = get_coursemodule_from_instance('quiz', $quiz->id);
    }

    /**
     * Configuration Qawana requires to grant API access (like the Moodle app).
     */
    private function enable_webservices(): void {
        global $CFG;
        $CFG->enablewebservices = 1;
        $CFG->webserviceprotocols = 'rest';
        assign_capability('webservice/rest:use', CAP_ALLOW, $CFG->defaultuserroleid, \context_system::instance()->id, true);
        accesslib_clear_all_caches_for_unit_testing();
    }

    /**
     * Launch row as created by launcher::create().
     *
     * @param int $userid
     * @param int $expires
     * @return \stdClass
     */
    private function launch_row(int $userid, int $expires = 0): \stdClass {
        global $DB;
        $row = (object) [
            'userid' => $userid, 'cmid' => $this->cm->id, 'quizid' => $this->cm->instance,
            'launchref' => bin2hex(random_bytes(16)), 'sessionid' => 'exs_1', 'wstokenid' => 0,
            'timecreated' => time(), 'timeexpires' => $expires ?: time() + HOURSECS,
        ];
        $row->id = $DB->insert_record(launcher::TABLE_LAUNCH, $row);
        return $row;
    }

    /**
     * Entry token signed by the "service".
     *
     * @param \stdClass $launch
     * @param array $override
     * @return string
     */
    private function entry_token(\stdClass $launch, array $override = []): string {
        global $CFG;
        $claims = array_merge([
            'typ' => 'moodle_entry', 'kid' => 'test', 'jti' => 'ent_' . bin2hex(random_bytes(8)),
            'aud' => $CFG->wwwroot, 'site_id' => 'site_test', 'session_id' => $launch->sessionid,
            'launch_ref' => $launch->launchref, 'moodle_user_id' => (int) $launch->userid,
            'cmid' => (int) $launch->cmid, 'quiz_id' => (int) $launch->quizid,
            'iat' => time(), 'exp' => time() + 60,
        ], $override);
        return token_test_signer::sign($claims, $this->secret);
    }

    /**
     * Expects the entry to be rejected, for the given reason.
     *
     * @param string $token
     * @param string $why Reason logged by launcher::verify_entry() in debugging.
     */
    private function assert_rejected(string $token, string $why): void {
        try {
            launcher::verify_entry($token);
            $this->fail('should have been rejected: ' . $why);
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidentry', $e->errorcode);
        }
        $this->assertDebuggingCalled('Qawana: entry rejected: ' . $why, DEBUG_DEVELOPER);
    }

    public function test_valid_entry_without_replay(): void {
        $launch = $this->launch_row($this->student->id);
        $token = $this->entry_token($launch);
        [$user, $got] = launcher::verify_entry($token);
        $this->assertEquals($this->student->id, $user->id);
        $this->assertEquals($launch->id, $got->id);

        // The same token cannot be used twice.
        $this->assert_rejected($token, 'repeated jti');
        // Another token of the same launch can (re-entry if the webview crashes).
        [$user] = launcher::verify_entry($this->entry_token($launch));
        $this->assertEquals($this->student->id, $user->id);
    }

    public function test_rejects_token_for_other_site(): void {
        $launch = $this->launch_row($this->student->id);
        $this->assert_rejected($this->entry_token($launch, ['aud' => 'https://other-moodle.example.org']), 'audience');
        $this->assert_rejected($this->entry_token($launch, ['site_id' => 'site_other']), 'site');
        $this->assert_rejected($this->entry_token($launch, ['typ' => 'launch']), 'signature, type or validity');
        $this->assert_rejected($this->entry_token($launch, ['exp' => time() - 1]), 'signature, type or validity');
    }

    public function test_rejects_mismatched_launch(): void {
        $launch = $this->launch_row($this->student->id);
        $other = $this->getDataGenerator()->create_user();
        // The service cannot pick another user for someone else's launch.
        $this->assert_rejected($this->entry_token($launch, ['moodle_user_id' => (int) $other->id]), 'launch');
        $this->assert_rejected($this->entry_token($launch, ['cmid' => (int) $launch->cmid + 1]), 'launch');
        $this->assert_rejected($this->entry_token($launch, ['session_id' => 'exs_other']), 'launch');
        $this->assert_rejected($this->entry_token($launch, ['launch_ref' => str_repeat('0', 32)]), 'launch');
        $expired = $this->launch_row($this->student->id, time() - 1);
        $this->assert_rejected($this->entry_token($expired), 'launch');
    }

    public function test_rejects_admins_and_suspended(): void {
        global $DB;
        $this->assert_rejected($this->entry_token($this->launch_row(get_admin()->id)), 'user not allowed');
        $DB->set_field('user', 'suspended', 1, ['id' => $this->student->id]);
        $this->assert_rejected($this->entry_token($this->launch_row($this->student->id)), 'user not allowed');
    }

    public function test_web_service_token_for_app(): void {
        global $CFG, $DB;
        $this->enable_webservices();
        $launch = $this->launch_row($this->student->id);
        [$user, $launch] = launcher::verify_entry($this->entry_token($launch));

        $access = launcher::issue_ws_token($user, $launch);
        $this->assertSame($CFG->wwwroot . '/webservice/rest/server.php', $access['wsurl']);
        $this->assertSame((int) $this->cm->id, $access['cmid']);
        $tok = $DB->get_record('external_tokens', ['token' => $access['wstoken']], '*', MUST_EXIST);
        $service = $DB->get_record('external_services', ['id' => $tok->externalserviceid]);
        $this->assertSame(launcher::SERVICE, $service->shortname);
        $this->assertEquals($this->student->id, $tok->userid);
        $this->assertEquals(\context_course::instance($this->cm->course)->id, $tok->contextid, 'restricted to the course');
        $this->assertEquals($launch->timeexpires, $tok->validuntil);

        // Only that token, of that user and in that quiz, opens the exam.
        $this->assertTrue(launcher::token_allows($access['wstoken'], (int) $this->student->id, (int) $this->cm->id));
        $this->assertFalse(launcher::token_allows($access['wstoken'], (int) $this->student->id, (int) $this->cm->id + 1));
        $this->assertFalse(launcher::token_allows($access['wstoken'], (int) get_admin()->id, (int) $this->cm->id));
        $this->assertFalse(launcher::token_allows('', (int) $this->student->id, (int) $this->cm->id));
        $this->assertFalse(launcher::token_allows(
            $access['wstoken'],
            (int) $this->student->id,
            (int) $this->cm->id,
            (int) $launch->timeexpires
        ));
        // Never outside the web service server (browser).
        $this->assertFalse(launcher::ws_request_allowed((int) $this->student->id, (int) $this->cm->id));

        // Re-entering replaces the previous token.
        $launch = $DB->get_record(launcher::TABLE_LAUNCH, ['id' => $launch->id]);
        $again = launcher::issue_ws_token($user, $launch);
        $this->assertFalse($DB->record_exists('external_tokens', ['token' => $access['wstoken']]));
        $this->assertTrue(launcher::token_allows($again['wstoken'], (int) $this->student->id, (int) $this->cm->id));
    }

    public function test_no_web_services_no_token(): void {
        global $CFG;
        $CFG->enablewebservices = 0;
        $launch = $this->launch_row($this->student->id);
        $this->expectExceptionMessage(get_string('webservicesdisabled', 'quizaccess_qawana'));
        launcher::issue_ws_token($this->student, $launch);
    }

    public function test_no_rest_capability_no_token(): void {
        global $DB;
        $this->enable_webservices();
        $student = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('webservice/rest:use', CAP_PROHIBIT, $student, \context_course::instance($this->cm->course)->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $launch = $this->launch_row($this->student->id);
        $this->expectExceptionMessage(get_string('webservicesdisabled', 'quizaccess_qawana'));
        launcher::issue_ws_token($this->student, $launch);
    }

    public function test_cleanup(): void {
        global $DB;
        $this->enable_webservices();
        $old = $this->launch_row($this->student->id, time() + 10);
        $access = launcher::issue_ws_token($this->student, $old);
        $this->launch_row($this->student->id);
        launcher::cleanup(time() + 20);
        $this->assertEquals(1, $DB->count_records(launcher::TABLE_LAUNCH));
        $this->assertFalse($DB->record_exists('external_tokens', ['token' => $access['wstoken']]));
    }

    public function test_exam_list_of_token(): void {
        global $DB;
        $this->enable_webservices();
        $course = get_course($this->cm->course);
        $gen = $this->getDataGenerator();
        $otherquiz = $gen->create_module('quiz', ['course' => $course->id, 'name' => 'Midterm 2']);
        $withoutqawana = $gen->create_module('quiz', ['course' => $course->id, 'name' => 'Free practice']);
        foreach ([$this->cm->instance, $otherquiz->id] as $quizid) {
            $DB->insert_record('quizaccess_qawana', (object) ['quizid' => $quizid, 'required' => 1]);
        }
        $launch = $this->launch_row($this->student->id);
        $access = launcher::issue_ws_token($this->student, $launch);

        $exams = launcher::exams_for_token($access['wstoken'], (int) $this->student->id);
        $this->assertCount(2, $exams);
        $bycm = array_column($exams, null, 'cmid');
        $this->assertTrue($bycm[$this->cm->id]['launched']);
        $this->assertFalse($bycm[$otherquiz->cmid]['launched']);
        $this->assertArrayNotHasKey($withoutqawana->cmid, $bycm);
        // Resolved proctoring configuration (no settings: Standard).
        $policy = json_decode($bycm[$this->cm->id]['policy'], true);
        $this->assertSame('standard', $policy['profile']);
        $this->assertSame(policy::VERSION, $policy['version']);

        // With someone else's token, or an expired one, there is no list.
        $other = $gen->create_and_enrol($course, 'student');
        $cases = [
            [$access['wstoken'], $other->id, null],
            [$access['wstoken'], $this->student->id, time() + 2 * HOURSECS],
        ];
        foreach ($cases as [$t, $u, $now]) {
            try {
                launcher::exams_for_token($t, (int) $u, $now);
                $this->fail('should have been rejected');
            } catch (\moodle_exception $e) {
                $this->assertSame('invalidentry', $e->errorcode);
            }
        }
    }

    public function test_code_state_to_return_to_quiz(): void {
        global $DB;
        $this->enable_webservices();
        $launch = $this->launch_row($this->student->id);
        $this->assertSame(
            ['used' => false, 'finished' => false],
            launcher::launch_state((int) $launch->id, (int) $this->student->id)
        );
        // Another user sees nothing.
        $other = $this->getDataGenerator()->create_user();
        $this->assertSame(['used' => false, 'finished' => false], launcher::launch_state((int) $launch->id, (int) $other->id));

        // The app entered Moodle with the code: the page goes back to the start.
        [$user, $launch] = launcher::verify_entry($this->entry_token($launch));
        launcher::issue_ws_token($user, $launch);
        $this->assertTrue(launcher::launch_state((int) $launch->id, (int) $this->student->id)['used']);

        // An attempt finished after the code was created.
        $DB->insert_record('quiz_attempts', (object) [
            'quiz' => $this->cm->instance, 'userid' => $this->student->id, 'attempt' => 1, 'uniqueid' => 987654,
            'layout' => '', 'currentpage' => 0, 'preview' => 0, 'state' => 'finished',
            'timestart' => time(), 'timefinish' => time() + 5, 'timemodified' => time(), 'timecheckstate' => null,
        ]);
        $this->assertTrue(launcher::launch_state((int) $launch->id, (int) $this->student->id)['finished']);
    }

    public function test_teacher_launches_preview(): void {
        global $DB;
        set_config('apiurl', 'https://saas.test', 'quizaccess_qawana');
        $course = get_course($this->cm->course);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $context = \context_module::instance($this->cm->id);
        $DB->insert_record('quizaccess_qawana', (object) ['quizid' => $this->cm->instance, 'required' => 1]);

        $this->assertTrue(launcher::is_preview($context, (int) $teacher->id));
        $this->assertTrue(launcher::can_launch($context, (int) $teacher->id));
        $this->assertFalse(launcher::is_preview($context, (int) $this->student->id));
        $this->assertTrue(launcher::can_launch($context, (int) $this->student->id));

        $client = new class extends api_client {
            /** @var array[] calls received */
            public array $calls = [];
            /** @var bool[] whether each launch verifies the identity */
            public array $biometric = [];
            /** @var array[] names received (student, quiz) */
            public array $names = [];
            /**
             * Records the call and returns a fake launch.
             *
             * @param int $userid
             * @param int $quizid
             * @param int $cmid
             * @param string $launchref
             * @param string $attempturl
             * @param bool $preview
             * @param bool $spacephotos
             * @param array|null $student
             * @param array|null $quiz
             * @param bool $biometric
             * @return \stdClass
             */
            public function create_launch(
                int $userid,
                int $quizid,
                int $cmid,
                string $launchref,
                string $attempturl,
                bool $preview = false,
                bool $spacephotos = true,
                ?array $student = null,
                ?array $quiz = null,
                bool $biometric = true
            ): \stdClass {
                $this->biometric[] = $biometric;
                $this->calls[] = [$userid, $preview, $spacephotos];
                $this->names[] = [$student, $quiz];
                return (object) ['session_id' => 'exs_' . count($this->calls), 'code' => 'QW-AAAA-BBBB'];
            }
        };
        $this->assertTrue(launcher::create($this->cm, (int) $teacher->id, $client)->preview);
        $this->assertFalse(launcher::create($this->cm, (int) $this->student->id, $client)->preview);
        $this->assertSame([[(int) $teacher->id, true, true], [(int) $this->student->id, false, true]], $client->calls);

        // A quiz that does not require Qawana: refused, and nothing is sent.
        $DB->set_field('quizaccess_qawana', 'required', 0, ['quizid' => $this->cm->instance]);
        try {
            launcher::create($this->cm, (int) $this->student->id, $client);
            $this->fail('the quiz does not require Qawana');
        } catch (\moodle_exception $e) {
            $this->assertSame('qawananotenabled', $e->errorcode);
        }
        $this->assertCount(2, $client->calls);
        $DB->set_field('quizaccess_qawana', 'required', 1, ['quizid' => $this->cm->instance]);

        // The "Environment" section: the quiz does not ask for room photos.
        $DB->set_field(
            'quizaccess_qawana',
            'policy',
            policy::encode('standard', ['space_photos' => false]),
            ['quizid' => $this->cm->instance]
        );
        launcher::create($this->cm, (int) $this->student->id, $client);
        $this->assertSame([(int) $this->student->id, false, false], end($client->calls));
        $this->assertTrue(end($client->biometric));

        // Monitor only: neither room photos nor identity check.
        $DB->set_field('quizaccess_qawana', 'policy', policy::encode('monitor', []), ['quizid' => $this->cm->instance]);
        launcher::create($this->cm, (int) $this->student->id, $client);
        $this->assertSame([(int) $this->student->id, false, false], end($client->calls));
        $this->assertFalse(end($client->biometric));

        // Names for the dashboard (0.8.0): user, email, quiz and course; nothing if turned off.
        [$student, $quiz] = end($client->names);
        $this->assertSame($this->student->username, $student['username']);
        $this->assertSame($this->student->email, $student['email']);
        $this->assertSame((int) $this->cm->course, $quiz['course_id']);
        set_config('sendidentity', 0, 'quizaccess_qawana');
        launcher::create($this->cm, (int) $this->student->id, $client);
        $this->assertSame([null, null], end($client->names));
        set_config('sendidentity', 1, 'quizaccess_qawana');

        // The app's exam list says it is a preview.
        $this->enable_webservices();
        $launch = $this->launch_row($teacher->id);
        $access = launcher::issue_ws_token($teacher, $launch);
        $exams = launcher::exams_for_token($access['wstoken'], (int) $teacher->id);
        $this->assertTrue($exams[0]['preview']);
    }
}
