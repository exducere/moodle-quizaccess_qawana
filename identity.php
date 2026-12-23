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

/**
 * Early biometric registration: the student registers their face and ID document with their
 * phone (mobile.qawana.app) before the first exam, so it is not done right when it starts.
 * Only for the user themself. Room photos are still taken in every exam.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use quizaccess_qawana\local\api_client;
use quizaccess_qawana\local\qr;

$returnurl = optional_param('returnurl', '', PARAM_LOCALURL);

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('');
}
$client = new api_client();

$url = new moodle_url('/mod/quiz/accessrule/qawana/identity.php', array_filter(['returnurl' => $returnurl]));
$PAGE->set_url($url);
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('identitytitle', 'quizaccess_qawana'));
$PAGE->set_heading(get_string('identitytitle', 'quizaccess_qawana'));

$error = null;
$c = null;
// Qawana cannot be used on this site now (no plan, licence not active...): no registration either.
$blocked = \quizaccess_qawana\local\service_status::student_block();
if ($blocked !== null) {
    $error = get_string($blocked, 'quizaccess_qawana');
} else {
    try {
        $c = $client->create_enrollment_checkin((int) $USER->id);
        if (!empty($c->checkin_id)) {
            // Only the user who requested it can query its status.
            $SESSION->quizaccess_qawana_checkins = array_slice(array_merge(
                $SESSION->quizaccess_qawana_checkins ?? [],
                [$c->checkin_id]
            ), -5);
        }
    } catch (moodle_exception $e) {
        $error = $e->getMessage();
    }
}

$data = [
    'error' => $error,
    'done' => $c && empty($c->required),
    'pending' => $c && empty($c->required) && ($c->review_status ?? '') === 'pending',
    'required' => $c && !empty($c->required),
    // Drawn here: nothing the service sends is printed as HTML.
    'qr' => $c && !empty($c->required) ? qr::data_uri((string) ($c->url ?? '')) : '',
    'shorturl' => $c->short_url ?? '',
    'code' => $c->code ?? '',
    'returnurl' => $returnurl ? (new moodle_url($returnurl))->out(false) : null,
];

if ($data['required'] && !empty($c->checkin_id)) {
    $PAGE->requires->js_call_amd('quizaccess_qawana/identity', 'init', [(string) $c->checkin_id, $url->out(false)]);
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('quizaccess_qawana/identity', $data);
echo $OUTPUT->footer();
