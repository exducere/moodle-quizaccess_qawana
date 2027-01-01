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
 * Starting an exam in the Qawana app.
 *
 * 1. create(): the student clicks "Open in Qawana". A row is stored with a random
 *    launch_ref and the service is asked for the qawana:// link and the QW code.
 * 2. verify_entry(): the app sends enter.php a "moodle_entry" token signed by the
 *    service. It is only accepted if this site created the launch_ref for that same
 *    user and quiz, it has not expired and the jti was not used before.
 * 3. issue_ws_token(): in exchange, the app receives a token for the
 *    quizaccess_qawana_app web service, restricted to the course and with an expiry,
 *    and renders the questions with the Moodle web service API.
 * 4. ws_request_allowed(): the access rule only allows attempting the quiz
 *    with that token. A browser never can.
 * 5. renew(): during an open attempt the app asks for more time before the access expires.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class launcher {
    /** Lifetime of the launch row: allows re-entering if the webview crashes. */
    const LAUNCH_TTL = 6 * HOURSECS;

    /** Longest life of a launch, counted from its creation, however many times it is renewed. */
    const LAUNCH_MAX = 12 * HOURSECS;

    /** Launches table. */
    const TABLE_LAUNCH = 'quizaccess_qawana_launch';

    /** Table of used jti values (replay protection for the entry token). */
    const TABLE_JTI = 'quizaccess_qawana_jti';

    /** Web service of the app (db/services.php). */
    const SERVICE = 'quizaccess_qawana_app';

    /**
     * Does the quiz require Qawana?
     *
     * @param int $quizid
     * @return bool
     */
    public static function quiz_requires_qawana(int $quizid): bool {
        global $DB;
        return $DB->record_exists('quizaccess_qawana', ['quizid' => $quizid, 'required' => 1]);
    }

    /**
     * Creates a launch for the current user in the given quiz, which must require Qawana: nothing
     * about any other quiz is sent to the service.
     *
     * @param \cm_info|\stdClass $cm Quiz course module.
     * @param int $userid
     * @param api_client|null $client For tests.
     * @return \stdClass launch_url, code, token_expires_at, code_expires_at, session_id
     * @throws \moodle_exception qawananotenabled if the quiz does not require Qawana
     */
    public static function create($cm, int $userid, ?api_client $client = null): \stdClass {
        global $DB;
        if (!self::quiz_requires_qawana((int) $cm->instance)) {
            throw new \moodle_exception('qawananotenabled', 'quizaccess_qawana');
        }
        $now = time();
        $policy = self::policy_for_quiz((int) $cm->instance);
        $record = (object) [
            'userid' => $userid,
            'cmid' => (int) $cm->id,
            'quizid' => (int) $cm->instance,
            'launchref' => bin2hex(random_bytes(16)),
            'sessionid' => '',
            'wstokenid' => 0,
            // Proctoring configuration in force when the exam is opened (kept with the attempt).
            'policy' => json_encode($policy),
            'timecreated' => $now,
            'timeexpires' => $now + self::LAUNCH_TTL,
        ];
        $record->id = $DB->insert_record(self::TABLE_LAUNCH, $record);

        $attempturl = (new \moodle_url('/mod/quiz/view.php', ['id' => $cm->id]))->out(false);
        $preview = self::is_preview(\context_module::instance($cm->id), $userid);
        $send = directory::enabled();
        $result = ($client ?? new api_client())->create_launch(
            $userid,
            (int) $cm->instance,
            (int) $cm->id,
            $record->launchref,
            $attempturl,
            $preview,
            !empty($policy['space_photos']),
            $send ? directory::user($userid) : null,
            $send ? directory::quiz((int) $cm->instance) : null,
            policy::uses_camera($policy),
            policy::asks_liveness($policy)
        );
        $result->preview = $preview;
        $result->launchid = (int) $record->id;

        $DB->set_field(self::TABLE_LAUNCH, 'sessionid', (string) $result->session_id, ['id' => $record->id]);
        return $result;
    }

    /**
     * Preview: teachers, administrators and other roles with `mod/quiz:preview`. This is Moodle's
     * own rule: their attempts are previews and do not count for grades, and the service marks the
     * session so it is left out of reports and analytics.
     *
     * @param \context $context quiz context
     * @param int $userid
     * @return bool
     */
    public static function is_preview(\context $context, int $userid): bool {
        return has_capability('mod/quiz:preview', $context, $userid);
    }

    /**
     * Can open the exam in Qawana: attempt it or preview it.
     *
     * @param \context $context quiz context
     * @param int $userid
     * @return bool
     */
    public static function can_launch(\context $context, int $userid): bool {
        return has_capability('mod/quiz:attempt', $context, $userid) || self::is_preview($context, $userid);
    }

    /**
     * Validates an entry token and returns the user and the launch.
     *
     * It does not log in: enter.php does that, so this logic can be tested.
     *
     * @param string $tokenstr
     * @param int|null $now
     * @return array [\stdClass $user, \stdClass $launch]
     * @throws \moodle_exception invalidentry if anything does not match (deliberately without details).
     */
    public static function verify_entry(string $tokenstr, ?int $now = null): array {
        global $CFG, $DB;
        $now = $now ?? time();
        $fail = function (string $why) {
            debugging('Qawana: entry rejected: ' . $why, DEBUG_DEVELOPER);
            throw new \moodle_exception('invalidentry', 'quizaccess_qawana');
        };

        $claims = token::verify($tokenstr, 'moodle_entry', $now);
        if ($claims === null) {
            $fail('signature, type or validity');
        }
        if (rtrim((string) ($claims->aud ?? ''), '/') !== rtrim($CFG->wwwroot, '/')) {
            $fail('audience');
        }
        if ((string) ($claims->site_id ?? '') !== (string) get_config('quizaccess_qawana', 'siteid')) {
            $fail('site');
        }

        $launch = $DB->get_record(self::TABLE_LAUNCH, ['launchref' => (string) ($claims->launch_ref ?? '')]);
        if (
            !$launch
                || (int) $launch->userid !== (int) ($claims->moodle_user_id ?? 0)
                || (int) $launch->cmid !== (int) ($claims->cmid ?? 0)
                || $launch->sessionid !== (string) ($claims->session_id ?? '')
                || (int) $launch->timeexpires <= $now
        ) {
            $fail('launch');
        }

        $user = \core_user::get_user($launch->userid);
        if (
            !$user || $user->deleted || $user->suspended || isguestuser($user) || is_siteadmin($user)
                || $user->auth === 'nologin' || !is_enabled_auth($user->auth)
        ) {
            $fail('user not allowed');
        }

        // Single use per token: the unique index on jti does the work.
        $jti = (string) ($claims->jti ?? '');
        if ($jti === '' || strlen($jti) > 64 || $DB->record_exists(self::TABLE_JTI, ['jti' => $jti])) {
            $fail('repeated jti');
        }
        try {
            $DB->insert_record(self::TABLE_JTI, (object) ['jti' => $jti, 'timeexpires' => (int) $claims->exp]);
        } catch (\dml_write_exception $e) {
            $fail('repeated jti (race)');
        }
        return [$user, $launch];
    }

    /**
     * Gives the app a web service token for that launch.
     *
     * Restricted to the quiz course context, it expires with the launch and
     * replaces the previous token of the same launch.
     *
     * @param \stdClass $user
     * @param \stdClass $launch Row from quizaccess_qawana_launch.
     * @return array wstoken, wsurl, userid, courseid, cmid, quizid, validuntil
     * @throws \moodle_exception webservicesdisabled if the site does not allow them.
     */
    public static function issue_ws_token(\stdClass $user, \stdClass $launch): array {
        global $CFG, $DB;
        $protocols = explode(',', (string) ($CFG->webserviceprotocols ?? ''));
        $service = $DB->get_record('external_services', ['shortname' => self::SERVICE, 'enabled' => 1]);
        if (empty($CFG->enablewebservices) || !in_array('rest', $protocols, true) || !$service) {
            throw new \moodle_exception('webservicesdisabled', 'quizaccess_qawana');
        }
        $cm = get_coursemodule_from_id('quiz', $launch->cmid, 0, false, MUST_EXIST);
        $context = \context_course::instance($cm->course);
        // Same as the Moodle app: the student needs webservice/rest:use
        // (granted to "Authenticated user" when mobile services are enabled).
        if (!has_capability('webservice/rest:use', $context, $user)) {
            throw new \moodle_exception('webservicesdisabled', 'quizaccess_qawana');
        }

        if (!empty($launch->wstokenid)) {
            $DB->delete_records('external_tokens', ['id' => $launch->wstokenid]);
        }
        $token = compat::generate_token(
            EXTERNAL_TOKEN_PERMANENT,
            $service,
            (int) $user->id,
            $context,
            (int) $launch->timeexpires,
            'Qawana'
        );
        $tokenid = $DB->get_field('external_tokens', 'id', ['token' => $token], MUST_EXIST);
        $DB->set_field(self::TABLE_LAUNCH, 'wstokenid', $tokenid, ['id' => $launch->id]);

        return [
            'wstoken' => $token,
            'wsurl' => $CFG->wwwroot . '/webservice/rest/server.php',
            'userid' => (int) $user->id,
            'courseid' => (int) $cm->course,
            'cmid' => (int) $cm->id,
            'quizid' => (int) $cm->instance,
            'validuntil' => (int) $launch->timeexpires,
        ];
    }

    /**
     * Gives more time to the access of the app, so a long exam does not lose it halfway.
     *
     * Only the current token of a launch that has not expired, for its own user and quiz, and while the
     * attempt is open, not annulled and in time. It only changes when the access ends: the time limit,
     * the closing date and every other rule of the quiz are still checked by Moodle in each request.
     *
     * @param string $token Web service token of the app.
     * @param int $userid
     * @param int|null $now
     * @return \stdClass launch row with the new timeexpires
     * @throws \moodle_exception invalidentry, renew_noattempt, renew_timeover or renew_max
     */
    public static function renew(string $token, int $userid, ?int $now = null): \stdClass {
        global $DB;
        $now = $now ?? time();
        $launch = self::launch_for_token($token, $userid, $now);
        if (!$launch) {
            throw new \moodle_exception('invalidentry', 'quizaccess_qawana');
        }
        $attempts = $DB->get_records_select(
            'quiz_attempts',
            "quiz = ? AND userid = ? AND state IN ('inprogress', 'overdue')",
            [$launch->quizid, $userid],
            'attempt DESC',
            'id',
            0,
            1
        );
        $attempt = reset($attempts);
        if (!$attempt || annulment::active((int) $attempt->id)) {
            throw new \moodle_exception('renew_noattempt', 'quizaccess_qawana');
        }
        if (self::attempt_time_over((int) $attempt->id, $now)) {
            throw new \moodle_exception('renew_timeover', 'quizaccess_qawana');
        }
        $expires = min($now + self::LAUNCH_TTL, (int) $launch->timecreated + self::LAUNCH_MAX);
        if ($expires <= (int) $launch->timeexpires) {
            throw new \moodle_exception('renew_max', 'quizaccess_qawana');
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->set_field('external_tokens', 'validuntil', $expires, ['id' => $launch->wstokenid]);
        $DB->set_field(self::TABLE_LAUNCH, 'timeexpires', $expires, ['id' => $launch->id]);
        $transaction->allow_commit();
        $launch->timeexpires = $expires;
        return $launch;
    }

    /**
     * Is the time of an open attempt over (time limit, closing date and grace period, with overrides)?
     *
     * @param int $attemptid
     * @param int $now
     * @return bool
     */
    private static function attempt_time_over(int $attemptid, int $now): bool {
        global $CFG;
        compat::aliases();
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $attempt = \mod_quiz\quiz_attempt::create($attemptid);
        $due = $attempt->get_due_date();
        if ($due === false) {
            return false;
        }
        $quiz = $attempt->get_quiz();
        if ($attempt->get_state() === \mod_quiz\quiz_attempt::IN_PROGRESS && $quiz->overduehandling === 'graceperiod') {
            $due += (int) $quiz->graceperiod;
        }
        return $now >= $due;
    }

    /**
     * Current launch of this web service token and user.
     *
     * @param string $token
     * @param int $userid
     * @param int $now
     * @return \stdClass|null
     */
    public static function launch_for_token(string $token, int $userid, int $now): ?\stdClass {
        global $DB;
        $tok = $token === '' ? false : $DB->get_record('external_tokens', ['token' => $token, 'userid' => $userid], 'id');
        return ($tok ? $DB->get_record_select(
            self::TABLE_LAUNCH,
            'wstokenid = ? AND userid = ? AND timeexpires > ?',
            [$tok->id, $userid, $now],
            '*',
            IGNORE_MULTIPLE
        ) : null) ?: null;
    }

    /**
     * Is the current request from the Qawana app, with the token of this launch?
     *
     * @param int $userid
     * @param int $cmid
     * @return bool
     */
    public static function ws_request_allowed(int $userid, int $cmid): bool {
        if (!defined('WS_SERVER') || !WS_SERVER) {
            return false;
        }
        return self::token_allows(optional_param('wstoken', '', PARAM_ALPHANUM), $userid, $cmid);
    }

    /**
     * Is this web service token the one issued for a current launch of this user
     * in this quiz?
     *
     * @param string $token
     * @param int $userid
     * @param int $cmid
     * @param int|null $now
     * @return bool
     */
    public static function token_allows(string $token, int $userid, int $cmid, ?int $now = null): bool {
        global $DB;
        if ($token === '') {
            return false;
        }
        $tok = $DB->get_record('external_tokens', ['token' => $token], 'id, userid');
        if (!$tok || (int) $tok->userid !== $userid) {
            return false;
        }
        return $DB->record_exists_select(
            self::TABLE_LAUNCH,
            'wstokenid = ? AND userid = ? AND cmid = ? AND timeexpires > ?',
            [$tok->id, $userid, $cmid, $now ?? time()]
        );
    }

    /**
     * Qawana quizzes in the course of the launch of this token, for the "My exams"
     * list of the app.
     *
     * Only the launched quiz (`launched`) can be attempted; the others are listed
     * so the student can open them from Moodle.
     *
     * @param string $token Web service token of the app.
     * @param int $userid
     * @param int|null $now
     * @return array[]
     */
    public static function exams_for_token(string $token, int $userid, ?int $now = null): array {
        global $DB;
        $launch = self::launch_for_token($token, $userid, $now ?? time());
        if (!$launch) {
            throw new \moodle_exception('invalidentry', 'quizaccess_qawana');
        }
        $cm = get_coursemodule_from_id('quiz', $launch->cmid, 0, false, MUST_EXIST);
        $course = get_course($cm->course);
        $modinfo = get_fast_modinfo($course, $userid);
        $required = $DB->get_records('quizaccess_qawana', ['required' => 1], '', 'quizid, required, policy');

        $out = [];
        foreach ($modinfo->get_instances_of('quiz') as $qcm) {
            // The launched quiz is listed even if no longer available, to say why.
            $launched = (int) $qcm->id === (int) $launch->cmid;
            if ((!$qcm->uservisible && !$launched) || empty($required[$qcm->instance])) {
                continue;
            }
            $qctx = \context_module::instance($qcm->id);
            // Effective settings (user and group overrides) and Moodle access rules:
            // the app shows and enforces these, never the raw quiz values.
            $status = access::status($qcm, $userid, $now);
            $out[] = [
                'cmid' => (int) $qcm->id,
                'quizid' => (int) $qcm->instance,
                'name' => format_string($qcm->name, true, ['context' => $qctx]),
                'courseid' => (int) $course->id,
                'coursename' => format_string($course->fullname),
                'launched' => $launched,
                // How long the student has to come back if the app stops with the attempt open.
                'resumeminutes' => abandoned::RESUME_MINUTES,
                // Resolved proctoring configuration (profile, teacher and institution).
                'policy' => json_encode(policy::effective($required[$qcm->instance]->policy ?? null)),
            ] + $status;
        }
        return $out;
    }

    /**
     * Proctoring configuration that applies to a quiz now.
     *
     * @param int $quizid
     * @return array
     */
    public static function policy_for_quiz(int $quizid): array {
        global $DB;
        return policy::effective($DB->get_field('quizaccess_qawana', 'policy', ['quizid' => $quizid]) ?: null);
    }

    /**
     * Status of a launch for the code page (the page asks for it every few seconds): `used` once
     * the app has entered Moodle with it (the web service token was issued) and `finished` when
     * the student finished an attempt of that quiz after it was created. In either case the page
     * goes back to the quiz start, so nobody tries a code that no longer works.
     *
     * @param int $launchid quizaccess_qawana_launch.id
     * @param int $userid launch owner (any other user gets everything false)
     * @return array{used: bool, finished: bool}
     */
    public static function launch_state(int $launchid, int $userid): array {
        global $DB;
        $launch = $DB->get_record(self::TABLE_LAUNCH, ['id' => $launchid, 'userid' => $userid]);
        if (!$launch) {
            return ['used' => false, 'finished' => false];
        }
        $finished = $DB->record_exists_select(
            'quiz_attempts',
            "quiz = ? AND userid = ? AND state IN ('finished', 'abandoned') AND timefinish >= ?",
            [$launch->quizid, $userid, $launch->timecreated]
        );
        return ['used' => !empty($launch->wstokenid), 'finished' => $finished];
    }

    /**
     * Deletes expired launches and jti values.
     *
     * @param int|null $now
     */
    public static function cleanup(?int $now = null): void {
        global $DB;
        $now = $now ?? time();
        $DB->delete_records_select(
            'external_tokens',
            'id IN (SELECT wstokenid FROM {' . self::TABLE_LAUNCH . '} WHERE timeexpires < ? AND wstokenid > 0)',
            [$now]
        );
        $DB->delete_records_select(self::TABLE_LAUNCH, 'timeexpires < ?', [$now]);
        $DB->delete_records_select(self::TABLE_JTI, 'timeexpires < ?', [$now - HOURSECS]);
    }
}
