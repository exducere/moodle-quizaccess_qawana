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
 * Cliente HTTP del SaaS de Qawana (contrato: contracts/openapi.yaml).
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api_client {

    /** @var string URL base de la API, sin barra final. */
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
     * Vincula este sitio con la institución dueña del código de registro.
     *
     * @param string $code Código de un solo uso que da el panel del SaaS.
     */
    public function register_site(string $code): void {
        global $CFG;
        $site = $this->request('POST', '/v1/sites/register', [
            'registration_code' => $code,
            'site_url' => $CFG->wwwroot,
            'moodle_release' => $CFG->release,
            'plugin_version' => (string) get_config('quizaccess_qawana', 'version'),
        ], false);
        set_config('siteid', $site->site_id, 'quizaccess_qawana');
        set_config('sitesecret', $site->site_secret, 'quizaccess_qawana');

        $keys = $this->request('GET', '/v1/keys', null, false);
        set_config('publickeys', json_encode($keys->keys), 'quizaccess_qawana');
    }

    /**
     * Pide la licencia firmada vigente del sitio.
     *
     * @return string Token de licencia.
     */
    public function fetch_license_token(): string {
        return $this->request('GET', '/v1/sites/me/license')->license_token;
    }

    /**
     * Crea un lanzamiento de un solo uso (enlace qawana:// y código QW).
     *
     * Sólo se envía el id numérico del usuario, nunca nombre ni correo.
     *
     * @param int $userid
     * @param int $quizid
     * @param int $cmid
     * @param string $launchref Id aleatorio de la fila local; vuelve en el token de entrada.
     * @param string $attempturl
     * @param bool $preview vista previa de un docente (no cuenta en reportes del SaaS)
     * @return \stdClass session_id, launch_id, launch_token, launch_url, token_expires_at, code, code_expires_at
     */
    public function create_launch(int $userid, int $quizid, int $cmid, string $launchref, string $attempturl,
            bool $preview = false): \stdClass {
        return $this->request('POST', '/v1/launches', [
            'moodle_user_id' => $userid,
            'quiz_id' => $quizid,
            'cmid' => $cmid,
            'launch_ref' => $launchref,
            'attempt_url' => $attempturl,
            'preview' => $preview,
        ]);
    }

    /**
     * Crea una sesión de examen (obsoleto: usar create_launch()).
     *
     * @deprecated desde 0.2.0: ponía el token de sesión en la URL.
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
     * Reporte de incidencias de una sesión.
     *
     * @param string $sessionid
     * @return \stdClass
     */
    public function get_report(string $sessionid): \stdClass {
        return $this->request('GET', '/v1/exam-sessions/' . rawurlencode($sessionid) . '/report');
    }

    /**
     * Sesiones de Qawana de un cuestionario, con sus incidencias contadas.
     *
     * @param int $quizid
     * @return \stdClass[] session_id, moodle_user_id, attempt_id, status, first_event_at, last_event_at,
     *     incident_count, serious, minor, risk, incident_types, evidence_count
     */
    public function get_quiz_sessions(int $quizid): array {
        return $this->request('GET', '/v1/sites/me/quizzes/' . $quizid . '/sessions')->sessions ?? [];
    }

    /**
     * Imagen de evidencia (JPEG) guardada en el SaaS.
     *
     * @param string $evidenceid
     * @return string bytes del JPEG
     */
    public function get_evidence(string $evidenceid): string {
        [$status, $raw] = $this->send('GET', '/v1/evidence/' . rawurlencode($evidenceid), null, true, 30);
        if ($status !== 200 || strncmp($raw, "\xFF\xD8", 2) !== 0) {
            throw new \moodle_exception('evidencenotfound', 'quizaccess_qawana');
        }
        return $raw;
    }

    /**
     * Foto del espacio del examen de una sesión (frente, atrás, izquierda o derecha).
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
     * Registro biométrico adelantado (sin examen): QR y código para que el estudiante registre
     * su rostro y su cédula con el teléfono en mobile.qawana.app.
     *
     * @param int $userid Usuario de Moodle.
     * @return \stdClass required (false si ya tiene registro), checkin_id, url, short_url, code, qr_svg, expires_at
     */
    public function create_enrollment_checkin(int $userid): \stdClass {
        return $this->request('POST', '/v1/sites/me/enrollment-checkins', ['moodle_user_id' => $userid]);
    }

    /**
     * Estado del registro adelantado.
     *
     * @param string $checkinid
     * @return \stdClass state (waiting|connected|completed|expired), step, enrollment_done, expires_at
     */
    public function get_enrollment_checkin(string $checkinid): \stdClass {
        return $this->request('GET', '/v1/sites/me/enrollment-checkins/' . rawurlencode($checkinid));
    }

    /**
     * Petición JSON al SaaS.
     *
     * @param string $method
     * @param string $path
     * @param array|null $body
     * @param bool $auth Añadir las credenciales del sitio.
     * @return \stdClass
     */
    private function request(string $method, string $path, ?array $body = null, bool $auth = true): \stdClass {
        [$status, $raw, $errno] = $this->send($method, $path, $body, $auth);
        $data = json_decode((string) $raw);
        if ($errno || $status < 200 || $status >= 300 || !is_object($data)) {
            $detail = is_object($data) && isset($data->detail) ? $data->detail : ('HTTP ' . $status);
            throw new \moodle_exception('apierror', 'quizaccess_qawana', '', s($detail));
        }
        return $data;
    }

    /**
     * Petición HTTP al SaaS.
     *
     * @param string $method
     * @param string $path
     * @param array|null $body
     * @param bool $auth Añadir las credenciales del sitio.
     * @param int $timeout segundos
     * @return array [código HTTP, cuerpo, errno de curl]
     */
    private function send(string $method, string $path, ?array $body, bool $auth, int $timeout = 15): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $headers = ['Accept: application/json', 'Content-Type: application/json'];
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
