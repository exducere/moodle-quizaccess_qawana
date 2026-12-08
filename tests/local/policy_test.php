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
 * Pruebas de la configuración de la supervisión por cuestionario (perfil, docente e institución).
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\policy
 */
final class policy_test extends \advanced_testcase {

    public function test_sin_configuracion_es_estandar(): void {
        $this->resetAfterTest();
        $e = policy::effective(null);
        $this->assertSame('standard', $e['profile']);
        $this->assertSame('warn', $e['multiple_faces']);
        $this->assertSame(60, $e['offline_tolerance_s']);
        $this->assertFalse($e['customized']);
    }

    public function test_docente_e_institucion(): void {
        $this->resetAfterTest();
        $json = policy::encode('flexible', ['multiple_faces' => 'warn', 'gaze_after_s' => '5',
            'allowed_objects' => ['book', 'cell phone'], 'voice' => 'gritar']);
        $e = policy::effective($json);
        $this->assertSame('flexible', $e['profile']);
        $this->assertSame('warn', $e['multiple_faces']);
        $this->assertSame('log', $e['voice']);
        $this->assertSame(5, $e['gaze_after_s']);
        $this->assertSame(['book'], $e['allowed_objects']);
        $this->assertTrue($e['customized']);

        // Lo fijado por la institución gana sobre el perfil y el docente.
        set_config('policy_multiple_faces', 'off', 'quizaccess_qawana');
        set_config('policy_multiple_faces_locked', 1, 'quizaccess_qawana');
        set_config('policy_saver_mode', 0, 'quizaccess_qawana');
        set_config('policy_saver_mode_locked', 1, 'quizaccess_qawana');
        $e = policy::effective($json);
        $this->assertSame('off', $e['multiple_faces']);
        $this->assertFalse($e['saver_mode']);
    }

    public function test_perfil_por_omision_del_sitio(): void {
        $this->resetAfterTest();
        set_config('policy_profile', 'strict', 'quizaccess_qawana');
        $this->assertSame('strict', policy::effective(null)['profile']);
        $this->assertSame(80, policy::effective(null)['battery_min']);
    }

    public function test_resumen_para_el_reporte(): void {
        $this->resetAfterTest();
        $rows = array_column(array_map(fn($r) => ['l' => $r[0], 'v' => $r[1]], policy::summary(policy::effective(
            policy::encode('open_book', [])))), 'v', 'l');
        $this->assertSame(get_string('policy_profile_open_book', 'quizaccess_qawana'),
            $rows[get_string('policy_profile', 'quizaccess_qawana')]);
        $this->assertSame(get_string('policy_object_book', 'quizaccess_qawana'),
            $rows[get_string('policy_allowed_objects', 'quizaccess_qawana')]);
    }
}
