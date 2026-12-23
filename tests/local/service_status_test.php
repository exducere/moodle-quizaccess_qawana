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
 * Tests of the service status notices and of the errors the user can act on.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\service_status
 * @covers     \quizaccess_qawana\local\api_client
 */
final class service_status_test extends \advanced_testcase {
    /**
     * Not linked: administrators get a link to the settings, teachers a plain notice.
     */
    public function test_not_linked(): void {
        $this->resetAfterTest();
        $this->assertFalse(service_status::linked());
        $admin = service_status::notices(true);
        $this->assertCount(1, $admin);
        $this->assertStringContainsString('modsettingsquizcatqawana', $admin[0]['html']);
        $teacher = service_status::notices(false);
        $this->assertSame(get_string('notice_notlinked_teacher', 'quizaccess_qawana'), $teacher[0]['html']);
    }

    /**
     * Free trial and plugin update data from the licence response.
     */
    public function test_trial_and_update(): void {
        $this->resetAfterTest();
        set_config('siteid', 'site_x', 'quizaccess_qawana');
        set_config('sitesecret', 'secret', 'quizaccess_qawana');
        set_config('apiurl', 'https://api.example.test/', 'quizaccess_qawana');
        service_status::save((object) [
            'license_token' => 'x',
            'plugin' => (object) ['latest' => '9.9.9', 'update_available' => true, 'below_minimum' => false,
                'download_url' => 'https://download.example.test/moodle'],
            'trial' => (object) ['ends_at' => time() + 3 * DAYSECS, 'exams_used' => 4, 'max_exams_per_site' => 30],
        ]);
        $this->assertFalse(service_status::trial_expired());
        $this->assertTrue(service_status::trial_expired(time() + 4 * DAYSECS));
        $html = implode(' ', array_column(service_status::notices(true), 'html'));
        $this->assertStringContainsString('9.9.9', $html);
        $this->assertStringNotContainsString('9.9.9', implode(' ', array_column(service_status::notices(false), 'html')));

        // Trial over: error notice with the status only, without links to buy a plan.
        service_status::save((object) ['trial' => (object) ['ends_at' => time() - DAYSECS]]);
        $this->assertTrue(service_status::trial_expired());
        $admin = service_status::notices(true);
        $this->assertSame('error', $admin[0]['type']);
        $this->assertStringNotContainsString('<a ', $admin[0]['html']);
        $this->assertStringNotContainsString('http', $admin[0]['html']);
        $teacher = service_status::notices(false)[0]['html'];
        $this->assertStringContainsString(get_string('notice_askadmin', 'quizaccess_qawana'), $teacher);
    }

    /**
     * The service's trial limit errors become clear messages.
     */
    public function test_trial_limit_errors(): void {
        $this->assertSame('trialexamlimit', api_client::known_error('trial_exam_limit'));
        $this->assertSame('trialsitelimit', api_client::known_error('trial_site_limit'));
        $this->assertSame('licenseinactive', api_client::known_error('license_inactive'));
        $this->assertNull(api_client::known_error('invalid_credentials'));
        foreach (['trialexamlimit', 'trialsitelimit'] as $id) {
            $this->assertTrue(get_string_manager()->string_exists($id, 'quizaccess_qawana'));
        }
    }

    /**
     * A site without a current Qawana plan (or with an expired one) is blocked; an exhausted plan is
     * left to the service, which knows whether the student is already covered.
     */
    public function test_plan_blocked(): void {
        $this->resetAfterTest();
        $this->assertNull(service_status::plan_blocked(false));
        // Data stored by an older version (no plan yet) without a link: nothing to ask, not blocked.
        set_config('serviceinfo', json_encode(['checkedat' => time()]), 'quizaccess_qawana');
        $this->assertNull(service_status::plan_blocked());
        service_status::save((object) ['plan' => (object) ['status' => 'site_without_plan', 'blocked' => 'site_without_plan']]);
        $this->assertSame('sitewithoutplan', service_status::plan_blocked(false));
        service_status::save((object) ['plan' => (object) ['status' => 'plan_exhausted', 'blocked' => null]]);
        $this->assertNull(service_status::plan_blocked(false));
        service_status::save_plan_block('plan_expired');
        $this->assertSame('planexpired', service_status::plan_blocked(false));
        service_status::save((object) ['plan' => null]);
        $this->assertNull(service_status::plan_blocked(false));

        $this->assertSame('sitewithoutplan', api_client::known_error('site_without_plan'));
        $this->assertSame('planexpired', api_client::known_error('plan_expired'));
        $this->assertSame('planexhausted', api_client::known_error('plan_exhausted'));
        // Students: not linked means Qawana is not available (no buttons, no identity registration).
        $this->assertSame('licenseinactive', service_status::student_block());

        $ids = ['sitewithoutplan', 'planexpired', 'planexhausted', 'notice_sitewithoutplan', 'notice_planexpired',
            'notice_assignplan', 'quizpanel_unavailable'];
        foreach ($ids as $id) {
            $this->assertTrue(get_string_manager()->string_exists($id, 'quizaccess_qawana'));
        }
    }
}
