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
 * Inicio de un examen en la app Qawana (ver docs/diseno-inicio-examen.md).
 *
 * 1. create(): el estudiante pulsa "Open in Qawana". Se guarda una fila con un
 *    launch_ref aleatorio y se pide al SaaS el enlace qawana:// y el código QW.
 * 2. verify_entry(): la app envía a enter.php un token "moodle_entry" firmado
 *    por el SaaS. Sólo se acepta si el launch_ref lo creó este Moodle para ese
 *    mismo usuario y cuestionario, no ha vencido y el jti no se usó antes.
 * 3. issue_ws_token(): a cambio, la app recibe un token del servicio web
 *    quizaccess_qawana_app restringido al curso y con vencimiento, y dibuja
 *    las preguntas con la API de Moodle.
 * 4. ws_request_allowed(): la regla de acceso sólo deja rendir el cuestionario
 *    con ese token. Un navegador nunca puede.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class launcher {

    /** Vida de la fila de lanzamiento: permite reentrar si el webview se cae. */
    const LAUNCH_TTL = 6 * HOURSECS;

    /** Tabla de lanzamientos. */
    const TABLE_LAUNCH = 'quizaccess_qawana_launch';

    /** Tabla de jti ya usados (anti-replay del token de entrada). */
    const TABLE_JTI = 'quizaccess_qawana_jti';

    /** Servicio web de la app (db/services.php). */
    const SERVICE = 'quizaccess_qawana_app';

    /**
     * Crea un lanzamiento para el usuario actual en el cuestionario dado.
     *
     * @param \cm_info|\stdClass $cm Módulo del cuestionario.
     * @param int $userid
     * @param api_client|null $client Para tests.
     * @return \stdClass launch_url, code, token_expires_at, code_expires_at, session_id
     */
    public static function create($cm, int $userid, ?api_client $client = null): \stdClass {
        global $DB;
        $now = time();
        $record = (object) [
            'userid' => $userid,
            'cmid' => (int) $cm->id,
            'quizid' => (int) $cm->instance,
            'launchref' => bin2hex(random_bytes(16)),
            'sessionid' => '',
            'wstokenid' => 0,
            // Configuración de la supervisión vigente al abrir el examen (queda con el intento).
            'policy' => json_encode(self::policy_for_quiz((int) $cm->instance)),
            'timecreated' => $now,
            'timeexpires' => $now + self::LAUNCH_TTL,
        ];
        $record->id = $DB->insert_record(self::TABLE_LAUNCH, $record);

        $attempturl = (new \moodle_url('/mod/quiz/view.php', ['id' => $cm->id]))->out(false);
        $preview = self::is_preview(\context_module::instance($cm->id), $userid);
        $result = ($client ?? new api_client())->create_launch(
            $userid, (int) $cm->instance, (int) $cm->id, $record->launchref, $attempturl, $preview);
        $result->preview = $preview;

        $DB->set_field(self::TABLE_LAUNCH, 'sessionid', (string) $result->session_id, ['id' => $record->id]);
        return $result;
    }

    /**
     * Vista previa: docentes, administradores y demás roles con `mod/quiz:preview`. Es el mismo
     * criterio de Moodle: sus intentos son de vista previa, no cuentan en calificaciones, y en el
     * SaaS la sesión queda marcada para no contar en reportes ni analítica.
     *
     * @param \context $context contexto del cuestionario
     * @param int $userid
     * @return bool
     */
    public static function is_preview(\context $context, int $userid): bool {
        return has_capability('mod/quiz:preview', $context, $userid);
    }

    /**
     * Puede abrir el examen en Qawana: rendirlo o previsualizarlo.
     *
     * @param \context $context contexto del cuestionario
     * @param int $userid
     * @return bool
     */
    public static function can_launch(\context $context, int $userid): bool {
        return has_capability('mod/quiz:attempt', $context, $userid) || self::is_preview($context, $userid);
    }

    /**
     * Valida un token de entrada y devuelve el usuario y el lanzamiento.
     *
     * No inicia sesión: eso lo hace enter.php, para que esta lógica se pueda probar.
     *
     * @param string $tokenstr
     * @param int|null $now
     * @return array [\stdClass $user, \stdClass $launch]
     * @throws \moodle_exception invalidentry si algo no cuadra (sin detallar qué, a propósito).
     */
    public static function verify_entry(string $tokenstr, ?int $now = null): array {
        global $CFG, $DB;
        $now = $now ?? time();
        $fail = function (string $why) {
            debugging('Qawana: entrada rechazada: ' . $why, DEBUG_DEVELOPER);
            throw new \moodle_exception('invalidentry', 'quizaccess_qawana');
        };

        $claims = token::verify($tokenstr, 'moodle_entry', $now);
        if ($claims === null) {
            $fail('firma, tipo o vigencia');
        }
        if (rtrim((string) ($claims->aud ?? ''), '/') !== rtrim($CFG->wwwroot, '/')) {
            $fail('audiencia');
        }
        if ((string) ($claims->site_id ?? '') !== (string) get_config('quizaccess_qawana', 'siteid')) {
            $fail('sitio');
        }

        $launch = $DB->get_record(self::TABLE_LAUNCH, ['launchref' => (string) ($claims->launch_ref ?? '')]);
        if (!$launch
                || (int) $launch->userid !== (int) ($claims->moodle_user_id ?? 0)
                || (int) $launch->cmid !== (int) ($claims->cmid ?? 0)
                || $launch->sessionid !== (string) ($claims->session_id ?? '')
                || (int) $launch->timeexpires <= $now) {
            $fail('lanzamiento');
        }

        $user = \core_user::get_user($launch->userid);
        if (!$user || $user->deleted || $user->suspended || isguestuser($user) || is_siteadmin($user)
                || $user->auth === 'nologin' || !is_enabled_auth($user->auth)) {
            $fail('usuario no permitido');
        }

        // Un solo uso por token: el índice único sobre jti hace el trabajo.
        $jti = (string) ($claims->jti ?? '');
        if ($jti === '' || strlen($jti) > 64 || $DB->record_exists(self::TABLE_JTI, ['jti' => $jti])) {
            $fail('jti repetido');
        }
        try {
            $DB->insert_record(self::TABLE_JTI, (object) ['jti' => $jti, 'timeexpires' => (int) $claims->exp]);
        } catch (\dml_write_exception $e) {
            $fail('jti repetido (carrera)');
        }
        return [$user, $launch];
    }

    /**
     * Entrega a la app un token de servicio web para ese lanzamiento.
     *
     * Restringido al contexto del curso del cuestionario, vence con el
     * lanzamiento y sustituye al token anterior del mismo lanzamiento.
     *
     * @param \stdClass $user
     * @param \stdClass $launch Fila de quizaccess_qawana_launch.
     * @return array wstoken, wsurl, userid, courseid, cmid, quizid, validuntil
     * @throws \moodle_exception webservicesdisabled si el sitio no los permite.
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
        // Igual que la app Moodle: el estudiante necesita webservice/rest:use
        // (se concede al rol "Usuario autenticado" al activar los servicios móviles).
        if (!has_capability('webservice/rest:use', $context, $user)) {
            throw new \moodle_exception('webservicesdisabled', 'quizaccess_qawana');
        }

        if (!empty($launch->wstokenid)) {
            $DB->delete_records('external_tokens', ['id' => $launch->wstokenid]);
        }
        $token = \core_external\util::generate_token(EXTERNAL_TOKEN_PERMANENT, $service, (int) $user->id,
            $context, (int) $launch->timeexpires, '', 'Qawana');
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
     * ¿La petición actual es de la app Qawana, con el token de este lanzamiento?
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
     * ¿Ese token de servicio web es el que se entregó para un lanzamiento vigente
     * de ese usuario en ese cuestionario?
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
        return $DB->record_exists_select(self::TABLE_LAUNCH,
            'wstokenid = ? AND userid = ? AND cmid = ? AND timeexpires > ?',
            [$tok->id, $userid, $cmid, $now ?? time()]);
    }

    /**
     * Cuestionarios con Qawana del curso del lanzamiento de ese token, para la
     * lista "Mis exámenes" de la app.
     *
     * Sólo se puede rendir el del lanzamiento (`launched`); los demás se
     * muestran para que el estudiante los abra desde Moodle.
     *
     * @param string $token Token de servicio web de la app.
     * @param int $userid
     * @param int|null $now
     * @return array[]
     */
    public static function exams_for_token(string $token, int $userid, ?int $now = null): array {
        global $DB;
        $tok = $token === '' ? false : $DB->get_record('external_tokens', ['token' => $token, 'userid' => $userid], 'id');
        $launch = $tok ? $DB->get_record_select(self::TABLE_LAUNCH, 'wstokenid = ? AND userid = ? AND timeexpires > ?',
            [$tok->id, $userid, $now ?? time()], '*', IGNORE_MULTIPLE) : false;
        if (!$launch) {
            throw new \moodle_exception('invalidentry', 'quizaccess_qawana');
        }
        $cm = get_coursemodule_from_id('quiz', $launch->cmid, 0, false, MUST_EXIST);
        $course = get_course($cm->course);
        $modinfo = get_fast_modinfo($course, $userid);
        $required = $DB->get_records('quizaccess_qawana', ['required' => 1], '', 'quizid, required, policy');

        $out = [];
        foreach ($modinfo->get_instances_of('quiz') as $qcm) {
            // El del lanzamiento se lista aunque ya no esté disponible, para decir por qué.
            $launched = (int) $qcm->id === (int) $launch->cmid;
            if ((!$qcm->uservisible && !$launched) || empty($required[$qcm->instance])) {
                continue;
            }
            $qctx = \context_module::instance($qcm->id);
            // Configuración efectiva (excepciones de usuario y grupo) y reglas de acceso de
            // Moodle: la app muestra y respeta esto, nunca los valores crudos del cuestionario.
            $status = access::status($qcm, $userid, $now);
            $out[] = [
                'cmid' => (int) $qcm->id,
                'quizid' => (int) $qcm->instance,
                'name' => format_string($qcm->name, true, ['context' => $qctx]),
                'courseid' => (int) $course->id,
                'coursename' => format_string($course->fullname),
                'launched' => $launched,
                // Configuración de la supervisión ya resuelta (perfil, docente e institución).
                'policy' => json_encode(policy::effective($required[$qcm->instance]->policy ?? null)),
            ] + $status;
        }
        return $out;
    }

    /**
     * Configuración de la supervisión que se aplica hoy a un cuestionario.
     *
     * @param int $quizid
     * @return array
     */
    public static function policy_for_quiz(int $quizid): array {
        global $DB;
        return policy::effective($DB->get_field('quizaccess_qawana', 'policy', ['quizid' => $quizid]) ?: null);
    }

    /**
     * Borra lanzamientos y jti vencidos.
     *
     * @param int|null $now
     */
    public static function cleanup(?int $now = null): void {
        global $DB;
        $now = $now ?? time();
        $DB->delete_records_select('external_tokens',
            'id IN (SELECT wstokenid FROM {' . self::TABLE_LAUNCH . '} WHERE timeexpires < ? AND wstokenid > 0)', [$now]);
        $DB->delete_records_select(self::TABLE_LAUNCH, 'timeexpires < ?', [$now]);
        $DB->delete_records_select(self::TABLE_JTI, 'timeexpires < ?', [$now - HOURSECS]);
    }
}
