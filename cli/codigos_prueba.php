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
 * Códigos de prueba del registro biométrico adelantado (mobile.qawana.app), uno por
 * estudiante ficticio. Sirven para probar la parte móvil y su diseño sin crear exámenes.
 * Cada código vale 15 minutos y se abre una sola vez; los registros quedan pendientes
 * en el panel de biométricos como "Estudiante #<id>".
 *
 *   sudo -u apache php public/mod/quiz/accessrule/qawana/cli/codigos_prueba.php --cantidad=10 --desde=90001
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use quizaccess_qawana\local\api_client;

[$options, $unrecognized] = cli_get_params(
    ['cantidad' => 10, 'desde' => 90001, 'help' => false],
    ['n' => 'cantidad', 'd' => 'desde', 'h' => 'help']
);
if ($options['help'] || $unrecognized) {
    cli_writeln("Códigos de prueba del registro biométrico.\n\n" .
        "  --cantidad=N   cuántos códigos (1-50, por defecto 10)\n" .
        "  --desde=ID     primer id de estudiante ficticio (por defecto 90001)\n");
    exit($unrecognized ? 1 : 0);
}
$n = max(1, min(50, (int) $options['cantidad']));
$from = max(1, (int) $options['desde']);
$client = new api_client();

cli_writeln(sprintf("%-10s  %-10s  %-8s  %s", 'Estudiante', 'Código', 'Vence', 'Enlace directo (QR)'));
for ($id = $from; $id < $from + $n; $id++) {
    try {
        $c = $client->create_enrollment_checkin($id);
    } catch (moodle_exception $e) {
        cli_writeln(sprintf("%-10s  error: %s", '#' . $id, $e->getMessage()));
        continue;
    }
    if (empty($c->required)) {
        cli_writeln(sprintf("%-10s  ya tiene registro", '#' . $id));
        continue;
    }
    cli_writeln(sprintf("%-10s  %-10s  %-8s  %s", '#' . $id, $c->code, userdate($c->expires_at, '%H:%M'), $c->url));
}
cli_writeln("\nAbre https://" . ($c->short_url ?? 'mobile.qawana.app') . " en el teléfono y escribe el código, o abre el enlace.");
