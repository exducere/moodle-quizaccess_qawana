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
 * Tests de la entrada desde la app (enter.php → launcher::verify_entry).
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\launcher
 */
final class launcher_test extends \advanced_testcase {

    /** @var string Clave secreta sodium del "SaaS" de prueba. */
    private string $secret;

    /** @var \stdClass Estudiante. */
    private \stdClass $student;

    /** @var \stdClass Módulo del cuestionario. */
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
     * Configuración que exige Qawana para dar acceso a la API (como la app Moodle).
     */
    private function enable_webservices(): void {
        global $CFG;
        $CFG->enablewebservices = 1;
        $CFG->webserviceprotocols = 'rest';
        assign_capability('webservice/rest:use', CAP_ALLOW, $CFG->defaultuserroleid, \context_system::instance()->id, true);
        accesslib_clear_all_caches_for_unit_testing();
    }

    /**
     * Fila de lanzamiento como la crea launcher::create().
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
     * Token de entrada firmado por el "SaaS".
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
     * Espera que la entrada se rechace, y por el motivo indicado.
     *
     * @param string $token
     * @param string $why Motivo que registra launcher::verify_entry() en debugging.
     */
    private function assert_rejected(string $token, string $why): void {
        try {
            launcher::verify_entry($token);
            $this->fail('debía rechazarse: ' . $why);
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidentry', $e->errorcode);
        }
        $this->assertDebuggingCalled('Qawana: entrada rechazada: ' . $why, DEBUG_DEVELOPER);
    }

    public function test_entrada_valida_y_sin_replay(): void {
        $launch = $this->launch_row($this->student->id);
        $token = $this->entry_token($launch);
        [$user, $got] = launcher::verify_entry($token);
        $this->assertEquals($this->student->id, $user->id);
        $this->assertEquals($launch->id, $got->id);

        // El mismo token no se puede usar dos veces.
        $this->assert_rejected($token, 'jti repetido');
        // Otro token del mismo lanzamiento sí (reentrada si el webview se cae).
        [$user] = launcher::verify_entry($this->entry_token($launch));
        $this->assertEquals($this->student->id, $user->id);
    }

    public function test_rechaza_token_para_otro_moodle_o_sitio(): void {
        $launch = $this->launch_row($this->student->id);
        $this->assert_rejected($this->entry_token($launch, ['aud' => 'https://otro-moodle.example.org']), 'audiencia');
        $this->assert_rejected($this->entry_token($launch, ['site_id' => 'site_otro']), 'sitio');
        $this->assert_rejected($this->entry_token($launch, ['typ' => 'launch']), 'firma, tipo o vigencia');
        $this->assert_rejected($this->entry_token($launch, ['exp' => time() - 1]), 'firma, tipo o vigencia');
    }

    public function test_rechaza_si_el_lanzamiento_no_cuadra(): void {
        $launch = $this->launch_row($this->student->id);
        $other = $this->getDataGenerator()->create_user();
        // El SaaS no puede elegir a otro usuario para un lanzamiento ajeno.
        $this->assert_rejected($this->entry_token($launch, ['moodle_user_id' => (int) $other->id]), 'lanzamiento');
        $this->assert_rejected($this->entry_token($launch, ['cmid' => (int) $launch->cmid + 1]), 'lanzamiento');
        $this->assert_rejected($this->entry_token($launch, ['session_id' => 'exs_otra']), 'lanzamiento');
        $this->assert_rejected($this->entry_token($launch, ['launch_ref' => str_repeat('0', 32)]), 'lanzamiento');
        $vencido = $this->launch_row($this->student->id, time() - 1);
        $this->assert_rejected($this->entry_token($vencido), 'lanzamiento');
    }

    public function test_rechaza_administradores_y_suspendidos(): void {
        global $DB;
        $this->assert_rejected($this->entry_token($this->launch_row(get_admin()->id)), 'usuario no permitido');
        $DB->set_field('user', 'suspended', 1, ['id' => $this->student->id]);
        $this->assert_rejected($this->entry_token($this->launch_row($this->student->id)), 'usuario no permitido');
    }

    public function test_token_de_servicio_web_para_la_app(): void {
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
        $this->assertEquals(\context_course::instance($this->cm->course)->id, $tok->contextid, 'restringido al curso');
        $this->assertEquals($launch->timeexpires, $tok->validuntil);

        // Sólo ese token, de ese usuario y en ese cuestionario, abre el examen.
        $this->assertTrue(launcher::token_allows($access['wstoken'], (int) $this->student->id, (int) $this->cm->id));
        $this->assertFalse(launcher::token_allows($access['wstoken'], (int) $this->student->id, (int) $this->cm->id + 1));
        $this->assertFalse(launcher::token_allows($access['wstoken'], (int) get_admin()->id, (int) $this->cm->id));
        $this->assertFalse(launcher::token_allows('', (int) $this->student->id, (int) $this->cm->id));
        $this->assertFalse(launcher::token_allows($access['wstoken'], (int) $this->student->id, (int) $this->cm->id,
            (int) $launch->timeexpires));
        // Fuera del servidor de servicios web (navegador) nunca.
        $this->assertFalse(launcher::ws_request_allowed((int) $this->student->id, (int) $this->cm->id));

        // Reentrar reemplaza el token anterior.
        $launch = $DB->get_record(launcher::TABLE_LAUNCH, ['id' => $launch->id]);
        $again = launcher::issue_ws_token($user, $launch);
        $this->assertFalse($DB->record_exists('external_tokens', ['token' => $access['wstoken']]));
        $this->assertTrue(launcher::token_allows($again['wstoken'], (int) $this->student->id, (int) $this->cm->id));
    }

    public function test_sin_servicios_web_no_hay_token(): void {
        global $CFG;
        $CFG->enablewebservices = 0;
        $launch = $this->launch_row($this->student->id);
        $this->expectExceptionMessage(get_string('webservicesdisabled', 'quizaccess_qawana'));
        launcher::issue_ws_token($this->student, $launch);
    }

    public function test_sin_capacidad_rest_no_hay_token(): void {
        global $DB;
        $this->enable_webservices();
        $student = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('webservice/rest:use', CAP_PROHIBIT, $student, \context_course::instance($this->cm->course)->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $launch = $this->launch_row($this->student->id);
        $this->expectExceptionMessage(get_string('webservicesdisabled', 'quizaccess_qawana'));
        launcher::issue_ws_token($this->student, $launch);
    }

    public function test_limpieza(): void {
        global $DB;
        $this->enable_webservices();
        $vieja = $this->launch_row($this->student->id, time() + 10);
        $access = launcher::issue_ws_token($this->student, $vieja);
        $this->launch_row($this->student->id);
        launcher::cleanup(time() + 20);
        $this->assertEquals(1, $DB->count_records(launcher::TABLE_LAUNCH));
        $this->assertFalse($DB->record_exists('external_tokens', ['token' => $access['wstoken']]));
    }

    public function test_lista_de_examenes_del_token(): void {
        global $DB;
        $this->enable_webservices();
        $course = get_course($this->cm->course);
        $gen = $this->getDataGenerator();
        $otro = $gen->create_module('quiz', ['course' => $course->id, 'name' => 'Parcial 2']);
        $sinqawana = $gen->create_module('quiz', ['course' => $course->id, 'name' => 'Práctica libre']);
        foreach ([$this->cm->instance, $otro->id] as $quizid) {
            $DB->insert_record('quizaccess_qawana', (object) ['quizid' => $quizid, 'required' => 1]);
        }
        $launch = $this->launch_row($this->student->id);
        $access = launcher::issue_ws_token($this->student, $launch);

        $exams = launcher::exams_for_token($access['wstoken'], (int) $this->student->id);
        $this->assertCount(2, $exams);
        $bycm = array_column($exams, null, 'cmid');
        $this->assertTrue($bycm[$this->cm->id]['launched']);
        $this->assertFalse($bycm[$otro->cmid]['launched']);
        $this->assertArrayNotHasKey($sinqawana->cmid, $bycm);
        // Configuración de la supervisión ya resuelta (sin ajustes: Estándar).
        $policy = json_decode($bycm[$this->cm->id]['policy'], true);
        $this->assertSame('standard', $policy['profile']);
        $this->assertSame(policy::VERSION, $policy['version']);

        // Con el token de otra persona, o vencido, no hay lista.
        $other = $gen->create_and_enrol($course, 'student');
        foreach ([[$access['wstoken'], $other->id, null], [$access['wstoken'], $this->student->id, time() + 2 * HOURSECS]] as [$t, $u, $now]) {
            try {
                launcher::exams_for_token($t, (int) $u, $now);
                $this->fail('debía rechazarse');
            } catch (\moodle_exception $e) {
                $this->assertSame('invalidentry', $e->errorcode);
            }
        }
    }

    public function test_docente_lanza_vista_previa(): void {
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
            /** @var array[] llamadas recibidas */
            public array $calls = [];
            public function create_launch(int $userid, int $quizid, int $cmid, string $launchref, string $attempturl,
                    bool $preview = false): \stdClass {
                $this->calls[] = [$userid, $preview];
                return (object) ['session_id' => 'exs_' . count($this->calls), 'code' => 'QW-AAAA-BBBB'];
            }
        };
        $this->assertTrue(launcher::create($this->cm, (int) $teacher->id, $client)->preview);
        $this->assertFalse(launcher::create($this->cm, (int) $this->student->id, $client)->preview);
        $this->assertSame([[(int) $teacher->id, true], [(int) $this->student->id, false]], $client->calls);

        // La lista de exámenes de la app dice que es vista previa.
        $this->enable_webservices();
        $launch = $this->launch_row($teacher->id);
        $access = launcher::issue_ws_token($teacher, $launch);
        $exams = launcher::exams_for_token($access['wstoken'], (int) $teacher->id);
        $this->assertTrue($exams[0]['preview']);
    }
}

/**
 * Firma tokens qw1 para los tests (Moodle no autocarga clases de tests).
 */
final class token_test_signer {
    /**
     * Firma claims como el SaaS.
     *
     * @param array $claims
     * @param string $secretkey
     * @return string
     */
    public static function sign(array $claims, string $secretkey): string {
        $msg = 'qw1.' . token::b64url_encode(json_encode($claims));
        return $msg . '.' . token::b64url_encode(sodium_crypto_sign_detached($msg, $secretkey));
    }
}
