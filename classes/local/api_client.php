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
 * HTTP client for the Qawana service.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api_client {
    /** @var string Base URL of the API, without a trailing slash. */
    private string $baseurl;

    /**
     * Constructor.
     */
    public function __construct() {
        $this->baseurl = rtrim((string) get_config('quizaccess_qawana', 'apiurl'), '/');
        if ($this->baseurl === '') {
            throw new \moodle_exception('apiurlmissing', 'quizaccess_qawana');
        }
    }

    /**
     * Links this site with the institution that owns the registration code.
     *
     * @param string $code Single-use code given by the Qawana dashboard.
     */
    public function register_site(string $code): void {
        global $CFG;
        $site = $this->request('POST', '/v1/sites/register', [
            'registration_code' => $code,
            'site_url' => $CFG->wwwroot,
            'moodle_release' => $CFG->release,
            'plugin_version' => service_status::plugin_release(),
        ], false);
        set_config('siteid', $site->site_id, 'quizaccess_qawana');
        set_config('sitesecret', $site->site_secret, 'quizaccess_qawana');

        $keys = $this->request('GET', '/v1/keys', null, false);
        set_config('publickeys', json_encode($keys->keys), 'quizaccess_qawana');
    }

    /**
     * Requests the site's current signed licence.
     *
     * @return string Licence token.
     */
    public function fetch_license_token(): string {
        return $this->fetch_license()->license_token;
    }

    /**
     * Requests the site's current licence, with the plugin and free trial data sent next to it.
     *
     * @return \stdClass license_token, plugin (or null), trial (or null)
     */
    public function fetch_license(): \stdClass {
        return $this->request('GET', '/v1/sites/me/license');
    }

    /**
     * Creates a single-use launch (qawana:// link and QW code).
     *
     * Since 0.8.0 the student's username and email, and the quiz and course names, are also
     * sent unless the administrator turns this off (setting "sendidentity").
     *
     * @param int $userid
     * @param int $quizid
     * @param int $cmid
     * @param string $launchref Random id of the local row; it comes back in the entry token.
     * @param string $attempturl
     * @param bool $preview Teacher preview (not counted in the service reports).
     * @param bool $spacephotos Whether the quiz asks for room photos.
     * @param array|null $student username and email (null: not sent)
     * @param array|null $quiz name, course_id and course_name (null: not sent)
     * @param bool $biometric Whether the exam verifies the student's identity (not with "Monitor only").
     * @param bool $liveness Whether the exam asks for the liveness check (not with "Computer lab").
     * @return \stdClass session_id, launch_id, launch_token, launch_url, token_expires_at, code, code_expires_at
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
        bool $biometric = true,
        bool $liveness = true
    ): \stdClass {
        $body = [
            'moodle_user_id' => $userid,
            'quiz_id' => $quizid,
            'cmid' => $cmid,
            'launch_ref' => $launchref,
            'attempt_url' => $attempturl,
            'preview' => $preview,
            // Exam room photos ("Environment" section of the quiz settings; the service also checks
            // whether they are enabled for the institution).
            'space_photos' => $spacephotos,
            // Without a camera there is no face to register or compare.
            'biometric' => $biometric,
            // The service only accepts an exam without the liveness check if the quiz says so.
            'liveness' => $liveness,
        ];
        if ($student !== null) {
            $body['student'] = ['moodle_user_id' => $userid] + $student;
        }
        if ($quiz !== null) {
            $body['quiz'] = ['quiz_id' => $quizid] + $quiz;
        }
        return $this->request('POST', '/v1/launches', $body);
    }

    /**
     * Ids of users and quizzes with Qawana exams whose names have not been sent yet.
     *
     * @return \stdClass missing_user_ids, missing_quiz_ids
     */
    public function get_missing_directory(): \stdClass {
        return $this->request('GET', '/v1/sites/me/directory');
    }

    /**
     * Sends user and quiz names (at most 500 of each).
     *
     * @param array[] $users moodle_user_id, username, email
     * @param array[] $quizzes quiz_id, name, course_id, course_name
     * @return \stdClass users, quizzes (stored)
     */
    public function send_directory(array $users, array $quizzes): \stdClass {
        return $this->request('POST', '/v1/sites/me/directory', ['users' => $users, 'quizzes' => $quizzes]);
    }

    /**
     * Creates an exam session (obsolete: use create_launch()).
     *
     * @deprecated since 0.2.0: it put the session token in the URL.
     *
     * @param int $userid
     * @param int $quizid
     * @param string $attempturl
     * @return \stdClass session_id, launch_token, launch_url, expires_at
     */
    public function create_exam_session(int $userid, int $quizid, string $attempturl): \stdClass {
        return $this->request('POST', '/v1/exam-sessions', [
            'moodle_user_id' => $userid,
            'quiz_id' => $quizid,
            'attempt_url' => $attempturl,
        ]);
    }

    /**
     * Incident report of a session.
     *
     * @param string $sessionid
     * @return \stdClass
     */
    public function get_report(string $sessionid): \stdClass {
        return $this->request('GET', '/v1/exam-sessions/' . rawurlencode($sessionid) . '/report');
    }

    /**
     * Qawana sessions of a quiz, with their incident counts.
     *
     * @param int $quizid
     * @return \stdClass[] session_id, moodle_user_id, attempt_id, status, first_event_at, last_event_at,
     *     incident_count, serious, minor, risk, incident_types, evidence_count,
     *     voice_pending (voice warnings still being transcribed)
     */
    public function get_quiz_sessions(int $quizid): array {
        return $this->request('GET', '/v1/sites/me/quizzes/' . $quizid . '/sessions')->sessions ?? [];
    }

    /**
     * Single-use token (60 s) to watch or download a recording of an attempt: the side recording
     * (phone) or the exam recording of the computer (desktop).
     * The caller has already checked the capability in Moodle; the recordings service logs who
     * watched or downloaded it ($viewerid).
     *
     * @param int $attemptid quiz_attempts.id
     * @param int $viewerid Moodle user who watches or downloads
     * @param string $action view or download
     * @param string $source phone (side recording) or desktop (exam recording)
     * @return \stdClass token, url (player or download), expires_at
     */
    public function create_recording_access(
        int $attemptid,
        int $viewerid,
        string $action,
        string $source = 'phone'
    ): \stdClass {
        $body = [
            'attempt_id' => $attemptid,
            'moodle_user_id' => $viewerid,
            'action' => $action,
        ];
        if ($source === 'desktop') {
            // Exam recording of the computer (Lab profile); without it, the side recording.
            $body['source'] = 'desktop';
        }
        return $this->request('POST', '/v1/recordings/access-tokens', $body);
    }

    /**
     * Evidence stored by the service: a photo (JPEG) or the audio of a question (MP4 or WebM).
     *
     * @param string $evidenceid
     * @return string bytes of the file
     */
    public function get_evidence(string $evidenceid): string {
        [$status, $raw] = $this->send('GET', '/v1/evidence/' . rawurlencode($evidenceid), null, true, 30);
        if ($status !== 200 || evidence_store::extension($raw) === null) {
            throw new \moodle_exception('evidencenotfound', 'quizaccess_qawana');
        }
        return $raw;
    }

    /**
     * Exam room photo of a session (front, back, left or right).
     *
     * @param string $sessionid
     * @param string $side
     * @return string JPEG
     */
    public function get_environment(string $sessionid, string $side): string {
        [$status, $raw] = $this->send('GET', '/v1/exam-sessions/' . rawurlencode($sessionid) . '/environment/'
            . rawurlencode($side), null, true, 30);
        if ($status !== 200 || strncmp($raw, "\xFF\xD8", 2) !== 0) {
            throw new \moodle_exception('environmentnotfound', 'quizaccess_qawana');
        }
        return $raw;
    }

    /**
     * Early biometric registration (without an exam): QR and code so the student registers
     * their face and ID document with their phone at mobile.qawana.app.
     *
     * @param int $userid Moodle user.
     * @return \stdClass required (false if already registered), checkin_id, url, short_url, code, qr_svg, expires_at
     */
    public function create_enrollment_checkin(int $userid): \stdClass {
        return $this->request('POST', '/v1/sites/me/enrollment-checkins', ['moodle_user_id' => $userid]);
    }

    /**
     * Status of the early registration.
     *
     * @param string $checkinid
     * @return \stdClass state (waiting|connected|completed|expired), step, enrollment_done, expires_at
     */
    public function get_enrollment_checkin(string $checkinid): \stdClass {
        return $this->request('GET', '/v1/sites/me/enrollment-checkins/' . rawurlencode($checkinid));
    }

    /**
     * Qawana support replies waiting to be delivered to students of this site.
     *
     * @return \stdClass[] id, moodle_user_id, numero, respuesta, estado, lang
     */
    public function get_support_notices(): array {
        return array_values((array) ($this->request('GET', '/v1/sites/me/support-notices')->notices ?? []));
    }

    /**
     * Confirms which support replies were delivered.
     *
     * @param int[] $ids
     * @return \stdClass delivered
     */
    public function ack_support_notices(array $ids): \stdClass {
        return $this->request('POST', '/v1/sites/me/support-notices/ack', ['ids' => array_values($ids)]);
    }

    /**
     * How long the app of each session has been silent.
     *
     * @param string[] $sessionids at most 500
     * @return \stdClass[] session_id, status, idle_secs (null if the app never reported)
     */
    public function get_session_activity(array $sessionids): array {
        $answer = $this->request('POST', '/v1/sites/me/sessions/activity', ['session_ids' => $sessionids]);
        if (!isset($answer->sessions) || !is_array($answer->sessions)) {
            throw new \moodle_exception('apierror', 'quizaccess_qawana', '', 'sessions');
        }
        return $answer->sessions;
    }

    /**
     * Tells the service that Moodle finished an attempt because the app did not come back.
     *
     * @param string $sessionid
     * @param int $attemptid quiz_attempts.id
     * @param int $silent seconds without any sign of the student
     * @param string[] $others other sessions of the same student and quiz, to be closed too
     */
    public function session_abandoned(string $sessionid, int $attemptid, int $silent, array $others): void {
        $this->request('POST', '/v1/sites/me/sessions/' . rawurlencode($sessionid) . '/abandoned', [
            'attempt_id' => $attemptid,
            'silent_secs' => $silent,
            'other_session_ids' => array_slice($others, 0, 500),
        ]);
    }

    /**
     * Ignores an incident: it stops counting, and the dashboard shows who ignored it and why.
     *
     * @param string $sessionid
     * @param string $type event type
     * @param int $occurredat event time
     * @param int $ordinal position among the events of the session with the same type and time
     * @param string $reason
     * @param int $userid Moodle user who ignores it
     * @param string|null $name their full name (null: not sent)
     * @return bool false if it was already ignored
     */
    public function ignore_incident(
        string $sessionid,
        string $type,
        int $occurredat,
        int $ordinal,
        string $reason,
        int $userid,
        ?string $name
    ): bool {
        $actor = ['moodle_user_id' => $userid] + ($name === null ? [] : ['name' => $name]);
        return !empty($this->request('POST', '/v1/exam-sessions/' . rawurlencode($sessionid) . '/incidents/ignore', [
            'type' => $type,
            'occurred_at' => $occurredat,
            'ordinal' => $ordinal,
            'reason' => $reason,
            'actor' => $actor,
        ])->created);
    }

    /**
     * Language string of a service error the user can act on (free trial limits, licence not active).
     *
     * @param string $title Error code sent by the service (problem "title").
     * @return string|null String identifier, or null for any other error.
     */
    public static function known_error(string $title): ?string {
        $known = [
            'trial_exam_limit' => 'trialexamlimit',
            'trial_site_limit' => 'trialsitelimit',
            'license_inactive' => 'licenseinactive',
            'site_without_plan' => 'sitewithoutplan',
            'plan_expired' => 'planexpired',
            'plan_exhausted' => 'planexhausted',
        ];
        return $known[$title] ?? null;
    }

    /**
     * JSON request to the service.
     *
     * @param string $method
     * @param string $path
     * @param array|null $body
     * @param bool $auth Add the site credentials.
     * @return \stdClass
     */
    private function request(string $method, string $path, ?array $body = null, bool $auth = true): \stdClass {
        [$status, $raw, $errno] = $this->send($method, $path, $body, $auth);
        $data = json_decode((string) $raw);
        if ($errno || $status < 200 || $status >= 300 || !is_object($data)) {
            // Errors the user can act on get their own message.
            $known = self::known_error(is_object($data) && isset($data->title) && is_string($data->title) ? $data->title : '');
            if ($known !== null) {
                throw new \moodle_exception($known, 'quizaccess_qawana');
            }
            $detail = is_object($data) && isset($data->detail) ? $data->detail : ('HTTP ' . $status);
            throw new \moodle_exception('apierror', 'quizaccess_qawana', '', s($detail));
        }
        return $data;
    }

    /**
     * HTTP request to the service.
     *
     * @param string $method
     * @param string $path
     * @param array|null $body
     * @param bool $auth Add the site credentials.
     * @param int $timeout seconds
     * @return array [HTTP status, body, curl errno]
     */
    private function send(string $method, string $path, ?array $body, bool $auth, int $timeout = 15): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $headers = ['Accept: application/json', 'Content-Type: application/json'];
        // Since 0.9.2: the dashboard knows which plugin and Moodle versions each site runs.
        $headers[] = 'X-Qawana-Plugin-Version: ' . service_status::plugin_release();
        $headers[] = 'X-Moodle-Release: ' . preg_replace('/[^\x20-\x7e]/', '', (string) $CFG->release);
        if ($auth) {
            $siteid = (string) get_config('quizaccess_qawana', 'siteid');
            $secret = (string) get_config('quizaccess_qawana', 'sitesecret');
            if ($siteid === '' || $secret === '') {
                throw new \moodle_exception('notregistered', 'quizaccess_qawana');
            }
            $headers[] = 'X-Qawana-Site: ' . $siteid;
            $headers[] = 'Authorization: Bearer ' . $secret;
        }

        $curl = new \curl();
        $curl->setHeader($headers);
        $options = ['CURLOPT_TIMEOUT' => $timeout, 'CURLOPT_CONNECTTIMEOUT' => 5];
        $url = $this->baseurl . $path;
        $raw = $method === 'POST'
            ? $curl->post($url, json_encode($body ?? new \stdClass()), $options)
            : $curl->get($url, [], $options);

        return [(int) ($curl->get_info()['http_code'] ?? 0), (string) $raw, (int) $curl->get_errno()];
    }
}
