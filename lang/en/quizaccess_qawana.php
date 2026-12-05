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
 * English strings for quizaccess_qawana.
 *
 * Other languages are contributed through AMOS (lang.moodle.org).
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['apierror'] = 'The Qawana service returned an error: {$a}';
$string['apiurl'] = 'Qawana API URL';
$string['apiurl_desc'] = 'Base URL of the Qawana service.';
$string['apiurlmissing'] = 'The Qawana API URL is not configured.';
$string['appearance'] = 'Student page';
$string['appearance_desc'] = 'Settings for the page where students start the exam in Qawana.';
$string['codecopied'] = 'Code copied';
$string['connection'] = 'Connection to Qawana';
$string['connection_desc'] = 'Register your institution in the Qawana panel, then paste the registration code here to link this site.';
$string['copycode'] = 'Copy code';
$string['download'] = 'Download Qawana';
$string['downloadurl'] = 'Download URL';
$string['downloadurl_desc'] = 'Address of the Qawana installer shown to students in step 2. Change it if your institution distributes Qawana from its own repository. Default: https://kawana.app/. Leave it empty to hide the download button.';
$string['generatecode'] = 'Generate code';
$string['invalidentry'] = 'This Qawana link is not valid or has already been used. Go back to the quiz in your browser and press Open in Qawana again.';
$string['launchagain'] = 'The code expired or did not work? Generate a new one';
$string['launchcode'] = 'Qawana code';
$string['launchcodeexpires'] = 'Valid until {$a}, for one use only.';
$string['launchintro'] = 'Follow these three steps. The exam opens inside the Qawana app, which supervises it.';
$string['launchtitle'] = 'Start your exam in Qawana';
$string['licenseinactive'] = 'Your institution\'s Qawana licence is not active. Please contact your administrator.';
$string['licenseinvalid'] = 'The Qawana licence could not be verified.';
$string['nodownloadurl'] = 'Ask your institution for the Qawana installer.';
$string['notregistered'] = 'This site is not linked to Qawana yet.';
$string['openapp'] = 'Open Qawana';
$string['openinapp'] = 'Open in Qawana';
$string['pluginname'] = 'Qawana proctoring';
$string['privacy:metadata:launch'] = 'Records when a user starts a quiz in the Qawana app, so the app can sign in to this site without a password.';
$string['privacy:metadata:launch:cmid'] = 'The quiz that was started.';
$string['privacy:metadata:launch:sessionid'] = 'The ID of the exam session in the Qawana service.';
$string['privacy:metadata:launch:timecreated'] = 'When the quiz was started in Qawana.';
$string['privacy:metadata:launch:userid'] = 'The ID of the user who started the quiz in Qawana.';
$string['privacy:metadata:launch:wstokenid'] = 'The web service token given to the Qawana app for this exam.';
$string['privacy:metadata:qawana'] = 'To supervise an exam, the quiz attempt is linked to a session in the external Qawana service.';
$string['privacy:metadata:qawana:quizid'] = 'The ID of the quiz being attempted.';
$string['privacy:metadata:qawana:userid'] = 'The ID of the user attempting the quiz. No name or email is sent.';
$string['qawanarequired'] = 'Require Qawana desktop app';
$string['qawanarequired_help'] = 'If enabled, students can only attempt this quiz inside the Qawana desktop app, which locks the computer and records incidents.';
$string['registeredas'] = 'Linked to Qawana as site {$a}.';
$string['registrationcode'] = 'Registration code';
$string['registrationcode_desc'] = 'One-time code from the Qawana panel. It is cleared after use.';
$string['registrationstatus'] = 'Status';
$string['requiresapp'] = 'This quiz must be taken in the Qawana desktop app.';
$string['ruledescription'] = 'This quiz is supervised by Qawana and must be taken in the Qawana desktop app.';
$string['startinstructions'] = 'These quizzes must be taken in the Qawana app. Press Open in Qawana on the one you want to start.';
$string['startnoquizzes'] = 'You have no quizzes that require the Qawana app right now.';
$string['startpage'] = 'Start an exam in Qawana';
$string['step1generate'] = 'Press the button to get your access code for this exam.';
$string['step1text'] = 'Press Copy code. This code lets Qawana open this exam for you.';
$string['step1title'] = 'Copy access code';
$string['step2mac'] = 'On Mac, the first time you open Qawana allow the camera, microphone and screen recording in System Settings › Privacy & Security.';
$string['step2text'] = 'If Qawana is not installed yet, press Download and install it.';
$string['step2title'] = 'Download Qawana';
$string['step3manual'] = 'It did not open? Open Qawana from your Applications folder and paste the code.';
$string['step3pending'] = 'Once you have the code, you can open Qawana from here.';
$string['step3text'] = 'Press Open Qawana. If your browser asks, allow it to open the app.';
$string['step3title'] = 'Run Qawana';
$string['taskcleanuplaunches'] = 'Clean up expired Qawana launches';
$string['taskrefreshlicense'] = 'Refresh Qawana licence';
$string['webservicesdisabled'] = 'Qawana needs web services and the REST protocol enabled on this site, and students need the capability webservice/rest:use (the same setup as the Moodle mobile app). Ask your administrator to enable them.';
