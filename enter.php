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
 * Exchange from the Qawana app: entry token -> web service token.
 *
 * Security model. This endpoint runs without a Moodle session (NO_MOODLE_COOKIES):
 *  - The app POSTs the "moodle_entry" token it received from the Qawana service. The
 *    token is signed with Ed25519 and verified offline against the public keys stored
 *    when the site was registered; it lives 60 seconds.
 *  - Its jti is stored in quizaccess_qawana_jti, so each token is accepted once.
 *  - It is only valid for a launch that this site created when the student
 *    clicked "Open in Qawana" while logged in (launcher::verify_entry).
 * In exchange the app receives a token for the quizaccess_qawana_app web service,
 * restricted to the quiz course and expiring with the launch. With it the app renders
 * the questions through the standard Moodle web service API.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);
define('NO_MOODLE_COOKIES', true);

require(__DIR__ . '/../../../../config.php');

use quizaccess_qawana\local\launcher;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!data_submitted()) {
    http_response_code(405);
    echo json_encode(['error' => 'method_not_allowed']);
    exit;
}

try {
    [$user, $launch] = launcher::verify_entry(required_param('token', PARAM_RAW_TRIMMED));
    echo json_encode(launcher::issue_ws_token($user, $launch));
} catch (moodle_exception $e) {
    http_response_code($e->errorcode === 'webservicesdisabled' ? 503 : 401);
    echo json_encode(['error' => $e->errorcode, 'message' => $e->getMessage()]);
}
