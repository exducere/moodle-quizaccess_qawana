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

$string['accept'] = 'Accept';
$string['actorsystem'] = 'Qawana (automatic)';
$string['alreadyannulled'] = 'This attempt is already annulled. Revert the annulment before annulling it again.';
$string['annulbutton'] = 'Annul exam';
$string['annulgrade'] = 'Grade for the attempt (0 to {$a})';
$string['annulhelp'] = 'Annulling sets the grade you choose (0 by default) on the attempt and sends it to the gradebook. Who, when and why are recorded, and it can be reverted.';
$string['annulintro'] = 'The attempt by {$a} will be annulled with the grade below.';
$string['annulled'] = 'Attempt annulled. The new grade is in the gradebook.';
$string['annulledbadge'] = 'Annulled';
$string['annulledstate'] = 'Attempt annulled on {$a->date} with grade {$a->grade}.';
$string['annulnotfinished'] = 'Only finished attempts can be annulled (not previews or attempts in progress).';
$string['annulreason'] = 'Annulment details';
$string['annulreasonplaceholder'] = 'Describe why the exam is annulled (at least 5 characters)';
$string['annulsection'] = 'Annulment';
$string['annultitle'] = 'Annul exam';
$string['apierror'] = 'The Qawana service returned an error: {$a}';
$string['apiurl'] = 'Qawana API URL';
$string['apiurl_desc'] = 'Base URL of the Qawana service.';
$string['apiurlmissing'] = 'The Qawana API URL is not configured.';
$string['appearance'] = 'Student page';
$string['appearance_desc'] = 'Settings for the page where students start the exam in Qawana.';
$string['applyfilters'] = 'Apply filters';
$string['attemptdetail'] = 'Attempt details';
$string['attemptheading'] = 'Attempt details: {$a}';
$string['attemptnotfound'] = 'That attempt was not found in the Qawana report.';
$string['attemptnumber'] = 'Attempt #{$a}';
$string['autoannul_flagged'] = 'Annulled automatically: Qawana detected {$a} incidents during the exam. The teacher can review them and revert the annulment.';
$string['autohold_checking'] = 'Grade held while Qawana checks the exam incidents.';
$string['autohold_flagged'] = 'Grade held: Qawana detected {$a} incidents. Review them and release the grade or annul the exam.';
$string['autohold_nosession'] = 'The Qawana session for this attempt was not found. Review it before releasing the grade.';
$string['autorelease_clean'] = 'No incidents: grade released automatically.';
$string['backtoquiz'] = 'Back to the quiz';
$string['backtoreport'] = 'Back to the report';
$string['cachedef_sessionreport'] = 'Qawana session reports (incidents and evidence)';
$string['clearfilters'] = 'Clear';
$string['codecopied'] = 'Code copied';
$string['colactions'] = 'Actions';
$string['colattempt'] = 'Attempt';
$string['coldate'] = 'Date';
$string['colgrade'] = 'Grade';
$string['colincidents'] = 'Incidents';
$string['colstudent'] = 'Student';
$string['connection'] = 'Connection to Qawana';
$string['connection_desc'] = 'Register your institution in the Qawana panel, then paste the registration code here to link this site.';
$string['copycode'] = 'Copy code';
$string['download'] = 'Download Qawana';
$string['downloadurl'] = 'Download URL';
$string['downloadurl_desc'] = 'Address of the Qawana installer shown to students in step 2. Change it if your institution distributes Qawana from its own repository. Default: https://download.qawana.app/. Leave it empty to hide the download button.';
$string['environmentnotfound'] = 'The exam space photo is not available (it was not taken or its retention period ended).';
$string['eventannulmentreverted'] = 'Attempt annulment reverted (Qawana)';
$string['eventattemptannulled'] = 'Attempt annulled (Qawana)';
$string['eventgradeheld'] = 'Grade held for Qawana incidents';
$string['eventgradereleased'] = 'Grade released after reviewing Qawana incidents';
$string['evidencecamera'] = 'Camera photo of incident {$a}';
$string['evidencemissing'] = 'The capture could not be taken on the student\'s computer.';
$string['evidencenone'] = 'No capture.';
$string['evidencenotfound'] = 'Evidence capture not found.';
$string['evidencepending'] = 'The capture has not arrived from the student\'s computer yet (it is uploaded when the connection returns).';
$string['evidencesaved'] = 'A photo was saved as evidence.';
$string['evidencescreen'] = 'Screenshot of incident {$a}';
$string['evidencestored'] = 'Photos stored in Moodle';
$string['evidencestoredcount'] = '{$a->stored} of {$a->total}';
$string['filteralltypes'] = '— All types —';
$string['filterattempt'] = 'Attempt no.';
$string['filterfrom'] = 'From date';
$string['filtermin'] = 'Min. incidents';
$string['filteronly'] = 'Only attempts with incidents';
$string['filters'] = 'Filters';
$string['filtersearch'] = 'Search student';
$string['filtersearchplaceholder'] = 'First name, last name, username or email…';
$string['filterstatus'] = 'Status';
$string['filterstatusall'] = 'All';
$string['filterstatusannulled'] = 'Annulled';
$string['filterstatusheld'] = 'To review (grade held)';
$string['filterstatusvalid'] = 'Not annulled';
$string['filterto'] = 'To date';
$string['filtertype'] = 'Incident type';
$string['finished'] = 'Finished';
$string['generatecode'] = 'Generate code';
$string['gradeoutofrange'] = 'The grade must be between 0 and {$a}.';
$string['hardwarehelp'] = 'Technical details of the computer used for this attempt. Qawana does not store serial numbers, MAC addresses or device names.';
$string['hardwaresection'] = 'Student computer';
$string['heldbadge'] = 'To review';
$string['heldgrade'] = 'Held (scored {$a})';
$string['heldstate'] = 'Grade held since {$a}. The student does not see the grade until you release it or annul the exam.';
$string['history'] = 'History';
$string['history_annul'] = 'Annulment';
$string['history_hold'] = 'Hold';
$string['history_release'] = 'Release';
$string['history_revert'] = 'Reversal';
$string['hw_battery'] = 'Battery at start';
$string['hw_batteryac'] = 'plugged in';
$string['hw_batteryonly'] = 'on battery';
$string['hw_cores'] = '{$a} cores';
$string['hw_cpu'] = 'Processor';
$string['hw_desktop'] = 'Desktop';
$string['hw_display'] = 'Display';
$string['hw_displays'] = 'Displays';
$string['hw_displayscount'] = '{$a} connected';
$string['hw_laptop'] = 'Laptop';
$string['hw_network'] = 'Internet';
$string['hw_os'] = 'System';
$string['hw_ram'] = 'RAM';
$string['hw_type'] = 'Computer type';
$string['hw_unknown'] = 'Unknown';
$string['incident_camera_blocked'] = 'Camera blocked';
$string['incident_clock_skew'] = 'Wrong computer date';
$string['incident_connection_lost'] = 'Offline for more than 60 s';
$string['incident_face_covered'] = 'Face covered';
$string['incident_face_missing'] = 'Face not visible';
$string['incident_face_not_centered'] = 'Face out of frame';
$string['incident_forbidden_object'] = 'Forbidden object';
$string['incident_gaze_away'] = 'Looking away from the screen';
$string['incident_identity_mismatch'] = 'Identity mismatch';
$string['incident_liveness_challenge'] = 'Liveness check failed';
$string['incident_loud_audio'] = 'Voice or loud noise';
$string['incident_multiple_faces'] = 'More than one person';
$string['incident_scene_change'] = 'Change in the frame';
$string['incident_talking'] = 'Talking during the exam';
$string['incident_multiple_displays'] = 'More than one display connected';
$string['incidentdesc_camera_blocked'] = 'The camera was covered or the image went black.';
$string['incidentdesc_clock_skew'] = 'The computer date and time did not match internet time: the computer showed {$a->computer} and the real time was {$a->reference} ({$a->offset}). Qawana used the LMS date and time for the whole exam and the student was warned before starting.';
$string['incidentdesc_clock_skew_changed'] = 'The computer date and time were changed during the exam ({$a->offset}). Qawana kept using the LMS date and time.';
$string['incidentdesc_clock_skew_lms'] = 'The Moodle server time differs from internet time ({$a->offset}). This is not the student\'s fault: check the server clock.';
$string['incidentdesc_connection_lost'] = 'The computer was offline for more than 60 seconds and the app closed; the attempt stayed open to continue.';
$string['incidentdesc_face_covered'] = 'The student covered their face (hand, hair, clothing or an object): eyes or mouth were not visible.';
$string['incidentdesc_face_missing'] = 'The student\'s face was not visible to the camera.';
$string['incidentdesc_face_not_centered'] = 'The student\'s face was cut off by the edge of the camera or left the centre.';
$string['incidentdesc_forbidden_object'] = 'A forbidden object was detected in front of the camera.';
$string['incidentdesc_forbidden_object_named'] = 'Detected in front of the camera: {$a}.';
$string['incidentdesc_gaze_away'] = 'The student looked away from the screen for several seconds.';
$string['incidentdesc_generic'] = 'Incident recorded by Qawana: {$a}.';
$string['incidentdesc_identity_mismatch'] = 'The person in front of the camera does not match the biometric enrolment.';
$string['incidentdesc_liveness_challenge'] = 'Qawana asked for a liveness gesture and it was not done in time.';
$string['incidentdesc_loud_audio'] = 'A voice or loud noise was detected near the computer.';
$string['incidentdesc_multiple_faces'] = 'More than one person was detected in front of the camera.';
$string['incidentdesc_scene_change'] = 'Something new appeared in front of the camera or the background changed.';
$string['incidentdesc_talking'] = 'The student was detected talking or murmuring during the exam.';
$string['incidentdesc_multiple_displays'] = 'The student had {$a->count} displays connected {$a->when}{$a->mirrored}. Qawana blocked the extra displays and did not let the student continue until only one was left.';
$string['incidentdesc_multiple_displays_before'] = 'before starting the exam';
$string['incidentdesc_multiple_displays_during'] = 'during the exam';
$string['incidentdesc_multiple_displays_mirrored'] = ' (one mirrored the other)';
$string['incidentduration'] = 'It lasted about {$a} s.';
$string['incidentpolicy'] = 'If the attempt has incidents';
$string['incidentpolicy_annul'] = 'Annul the exam (grade 0) automatically';
$string['incidentpolicy_help'] = 'What happens to the grade when Qawana detects incidents in the attempt. When the attempt ends, the grade is held for a few minutes while Qawana confirms the incidents; if there are none, it is released automatically.

* **Hold the grade until reviewed** (recommended): the attempt stays ungraded until the teacher reviews the incidents in the Qawana report and releases the grade or annuls the exam.
* **Annul the exam**: the attempt gets grade 0; the teacher can revert the annulment after reviewing.
* **No automatic action**: the grade is released as usual and the teacher decides from the report.';
$string['incidentpolicy_hold'] = 'Hold the grade until the incidents are reviewed';
$string['incidentpolicy_none'] = 'No automatic action (the teacher decides)';
$string['incidentscount'] = 'Incidents ({$a})';
$string['inprogress'] = 'In progress';
$string['invalidentry'] = 'This Qawana link is not valid or has already been used. Go back to the quiz in your browser and press Open in Qawana again.';
$string['launchagain'] = 'The code expired or did not work? Generate a new one';
$string['launchcode'] = 'Qawana code';
$string['launchcodeexpires'] = 'Valid until {$a}, for one use only.';
$string['launchintro'] = 'Follow these three steps. The exam opens inside the Qawana app, which supervises it.';
$string['launchtitle'] = 'Start your exam in Qawana';
$string['licenseinactive'] = 'Your institution\'s Qawana licence is not active. Please contact your administrator.';
$string['licenseinvalid'] = 'The Qawana licence could not be verified.';
$string['noattempt'] = 'No Moodle attempt';
$string['nodownloadurl'] = 'Ask your institution for the Qawana installer.';
$string['noincidents'] = 'Qawana recorded no incidents in this attempt.';
$string['norows'] = 'No Qawana-supervised attempts match these filters.';
$string['notannulled'] = 'This attempt is not annulled.';
$string['notheld'] = 'This attempt\'s grade is not held.';
$string['notregistered'] = 'This site is not linked to Qawana yet.';
$string['openapp'] = 'Open Qawana';
$string['openinapp'] = 'Open in Qawana';
$string['pluginname'] = 'Qawana proctoring';
$string['previewbadge'] = 'Preview';
$string['previewbutton'] = 'Preview with Qawana';
$string['previewbutton_help'] = 'Preview for teachers and administrators: take the exam in the Qawana app exactly as a student would. It does not count in grades, reports or analytics.';
$string['previewgenerate'] = 'Get preview code';
$string['previewnotice'] = 'Teacher preview mode: the app works as it does for a student, but skips the biometric enrolment and room photos, and the attempt is a Moodle preview. Its incidents appear in the report marked «Preview» and do not count in totals or analytics.';
$string['privacy:metadata:annul'] = 'History of attempt annulments made from the Qawana report.';
$string['privacy:metadata:annul:actorid'] = 'The teacher who annulled the attempt or reverted the annulment.';
$string['privacy:metadata:annul:attemptid'] = 'The annulled attempt.';
$string['privacy:metadata:annul:grade'] = 'The grade set on the attempt.';
$string['privacy:metadata:annul:reason'] = 'The details written by the teacher.';
$string['privacy:metadata:annul:timecreated'] = 'When the change was made.';
$string['privacy:metadata:annul:userid'] = 'The student who owns the attempt.';
$string['privacy:metadata:check'] = 'Automatic check of each attempt with Qawana (incidents and copied photos).';
$string['privacy:metadata:check:attemptid'] = 'The attempt checked.';
$string['privacy:metadata:check:incidents'] = 'How many incidents the attempt had.';
$string['privacy:metadata:check:userid'] = 'The student who owns the attempt.';
$string['privacy:metadata:evidencefiles'] = 'Camera and screen photos taken by the Qawana app at each incident, copied into Moodle next to the attempt.';
$string['privacy:metadata:launch'] = 'Records when a user starts a quiz in the Qawana app, so the app can sign in to this site without a password.';
$string['privacy:metadata:launch:cmid'] = 'The quiz that was started.';
$string['privacy:metadata:launch:sessionid'] = 'The ID of the exam session in the Qawana service.';
$string['privacy:metadata:launch:timecreated'] = 'When the quiz was started in Qawana.';
$string['privacy:metadata:launch:userid'] = 'The ID of the user who started the quiz in Qawana.';
$string['privacy:metadata:launch:wstokenid'] = 'The web service token given to the Qawana app for this exam.';
$string['privacy:metadata:qawana'] = 'To supervise an exam, the quiz attempt is linked to a session in the external Qawana service.';
$string['privacy:metadata:qawana:hardware'] = 'Technical details of the computer used for the exam (processor, memory, displays, computer type, internet speed and battery at start), for analytics. No serial number, MAC address or device name is sent.';
$string['privacy:metadata:qawana:quizid'] = 'The ID of the quiz being attempted.';
$string['privacy:metadata:qawana:userid'] = 'The ID of the user attempting the quiz. No name or email is sent.';
$string['qawana:annulattempts'] = 'Annul attempts and revert annulments from the Qawana report';
$string['qawana:viewreports'] = 'View the Qawana report (incidents and captures)';
$string['qawanaheader'] = 'Qawana Proctoring';
$string['qawanaheader_intro'] = 'Exam supervision with the Qawana desktop app: kiosk mode, on-device AI and evidence photos for every incident.';
$string['qawananotenabled'] = 'Qawana supervision is not enabled for this quiz.';
$string['qawanarequired'] = 'Require Qawana desktop app';
$string['qawanarequired_help'] = 'If enabled, students can only attempt this quiz inside the Qawana desktop app, which locks the computer and records incidents.';
$string['qawanasitesettings'] = 'Site-wide Qawana settings';
$string['reasonrequired'] = 'The details are required (at least 5 characters).';
$string['registeredas'] = 'Linked to Qawana as site {$a}.';
$string['registrationcode'] = 'Registration code';
$string['registrationcode_desc'] = 'One-time code from the Qawana panel. It is cleared after use.';
$string['registrationstatus'] = 'Status';
$string['releasebutton'] = 'Release grade';
$string['released'] = 'Grade released. It is now in the gradebook.';
$string['releaseintro'] = 'The attempt will get the grade it scored: {$a}.';
$string['releasereason'] = 'Review outcome';
$string['releasereasonplaceholder'] = 'Describe what you reviewed and why you release the grade (at least 5 characters)';
$string['releasetitle'] = 'Release grade';
$string['reportbutton'] = 'Qawana report';
$string['reportheading'] = 'Qawana report: {$a}';
$string['reporttitle'] = 'Qawana report';
$string['reportunavailable'] = 'The report could not be fetched from the Qawana service.';
$string['requiresapp'] = 'This quiz must be taken in the Qawana desktop app.';
$string['revertbutton'] = 'Revert annulment';
$string['reverted'] = 'Annulment reverted. The attempt is back to its original grade.';
$string['revertintro'] = 'The attempt will go back to the grade it obtained: {$a}.';
$string['revertreason'] = 'Reason for the reversal';
$string['revertreasonplaceholder'] = 'Describe why the annulment is reverted (at least 5 characters)';
$string['reverttitle'] = 'Revert annulment';
$string['risk'] = 'Risk';
$string['ruledescription'] = 'This quiz is supervised by Qawana and must be taken in the Qawana desktop app.';
$string['severity_critical'] = 'Critical';
$string['severity_high'] = 'Serious';
$string['severity_medium'] = 'Minor';
$string['shownattempts'] = 'Attempts shown: {$a}';
$string['space_back'] = 'Behind';
$string['space_front'] = 'Front';
$string['space_left'] = 'Left';
$string['space_right'] = 'Right';
$string['spacehelp'] = 'Photos the student took with their phone before this attempt ({$a}). Each exam has its own photos.';
$string['spacenone'] = 'No exam space photos for this attempt.';
$string['spacesection'] = 'Exam space';
$string['started'] = 'Started';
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
$string['studentinfo'] = 'Student information';
$string['taskcleanuplaunches'] = 'Clean up expired Qawana launches';
$string['taskprocessattempts'] = 'Check attempts with Qawana (release or hold grades and copy evidence photos)';
$string['taskrefreshlicense'] = 'Refresh Qawana licence';
$string['totalannulled'] = 'Annulled attempts';
$string['totalheld'] = 'To review';
$string['totalincidents'] = 'Total incidents detected';
$string['totalmonitored'] = 'Total supervised attempts';
$string['totalwithincidents'] = 'Attempts with incidents';
$string['unknownuser'] = 'User {$a}';
$string['viewattempt'] = 'Review attempt';
$string['viewincidents'] = 'Incidents';
$string['viewscreenshot'] = 'View screenshot';
$string['webservicesdisabled'] = 'Qawana needs web services and the REST protocol enabled on this site, and students need the capability webservice/rest:use (the same setup as the Moodle mobile app). Ask your administrator to enable them.';
$string['identitytitle'] = 'Identity registration';
$string['identitylink'] = 'Register your identity (face and ID) now with your phone';
$string['identityheading'] = 'Continue on your phone';
$string['identityintro'] = 'Register your face and your ID card once, before your first exam, so you do not have to do it when the exam starts. The exam space photos are still taken in each exam.';
$string['identityqr'] = 'Scan this QR code with your phone camera';
$string['identityorcode'] = 'Or open this address in your phone browser and type the access code:';
$string['identitywaiting'] = 'Waiting for your phone…';
$string['identityexpired'] = 'The code expired. Click here to get a new one.';
$string['identitystep_consent'] = 'Phone connected: reading the consent…';
$string['identitystep_face'] = 'Phone connected: taking your face photo…';
$string['identitystep_document'] = 'Phone connected: photographing your ID…';
$string['identitystep_uploading'] = 'Sending the photos…';
$string['identitydone'] = 'Your identity is registered';
$string['identitydone_help'] = 'You do not need to do it again. Before each exam you will only photograph your exam space.';
$string['identitypending'] = 'Your institution may still review your registration; this does not block your exams.';
$string['identityback'] = 'Back to the quiz';
$string['launchblocked'] = 'Moodle does not allow you to take this quiz right now';
$string['nopermissiontoattempt'] = 'You do not have permission to attempt this quiz.';
$string['notavailable'] = 'This quiz is not available to you.';
$string['sebincompatible'] = 'This quiz requires Safe Exam Browser, which cannot be used together with Qawana. Ask your teacher to turn off Safe Exam Browser for this quiz.';
