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
 * Pruebas del bloque «Equipo del estudiante» del detalle del intento.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\hardware
 */
final class hardware_test extends \advanced_testcase {

    public function test_portatil_completo(): void {
        $h = json_decode('{"form_factor":"laptop","model":"Mac14,2","os":{"name":"macOS","version":"15.2","arch":"arm64"},
            "cpu":{"brand":"Apple M2","cores_logical":8},"ram_gb":16,
            "displays":[{"main":false,"width_px":1920,"height_px":1080},
                        {"main":true,"diagonal_in":13.6,"width_px":2560,"height_px":1664,"ppi":224}],
            "network":{"download_mbps":54.2,"upload_mbps":9.1,"latency_ms":22},
            "battery_start_percent":83,"on_ac_start":false}');
        $rows = array_column(hardware::rows($h), 'value', 'label');
        $this->assertSame('16 GB', $rows[get_string('hw_ram', 'quizaccess_qawana')]);
        $this->assertSame('13,6″ · 2560×1664 · 224 ppp', $rows[get_string('hw_display', 'quizaccess_qawana')]);
        $this->assertStringStartsWith('83 %', $rows[get_string('hw_battery', 'quizaccess_qawana')]);
        $this->assertArrayHasKey(get_string('hw_displays', 'quizaccess_qawana'), $rows);
    }

    public function test_escritorio_sin_bateria_ni_red(): void {
        $rows = hardware::rows(json_decode('{"form_factor":"desktop","displays":[],"network":null,"battery_start_percent":90}'));
        $this->assertCount(1, $rows);
        $this->assertSame(get_string('hw_desktop', 'quizaccess_qawana'), $rows[0]['value']);
        $this->assertSame([], hardware::rows(null));
    }
}
