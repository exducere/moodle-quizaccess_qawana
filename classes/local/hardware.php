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
 * Equipo con que se rindió el intento (campo `hardware` del reporte de la sesión en el SaaS).
 *
 * Sólo datos técnicos: procesador, memoria, pantallas, tipo de equipo, internet y batería al
 * empezar. El SaaS no guarda número de serie, MAC ni nombre del equipo.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hardware {

    /**
     * Filas etiqueta/valor para la plantilla.
     *
     * @param \stdClass|null $h Campo `hardware` del reporte (o null).
     * @return array<int,array{label:string,value:string}>
     */
    public static function rows(?\stdClass $h): array {
        if (!$h) {
            return [];
        }
        $str = fn(string $k, $a = null) => get_string('hw_' . $k, 'quizaccess_qawana', $a);
        $num = fn($v) => str_replace('.', ',', (string) $v);
        $join = fn(array $parts) => implode(' · ', array_filter($parts, fn($p) => $p !== null && $p !== '' && $p !== false));
        $rows = [];
        $add = function (string $k, string $value) use (&$rows, $str) {
            if ($value !== '') {
                $rows[] = ['label' => $str($k), 'value' => $value];
            }
        };

        $form = in_array($h->form_factor ?? '', ['laptop', 'desktop'], true) ? $h->form_factor : 'unknown';
        $add('type', $join([$str($form), $h->model ?? null]));
        $os = $h->os ?? new \stdClass();
        $add('os', trim(implode(' ', array_filter([$os->name ?? null, $os->version ?? null, $os->arch ?? null]))));
        $cpu = $h->cpu ?? new \stdClass();
        $add('cpu', $join([$cpu->brand ?? null, !empty($cpu->cores_logical) ? $str('cores', (int) $cpu->cores_logical) : null]));
        $add('ram', !empty($h->ram_gb) ? ((int) $h->ram_gb) . ' GB' : '');

        $displays = is_array($h->displays ?? null) ? $h->displays : [];
        $main = null;
        foreach ($displays as $d) {
            if (!empty($d->main)) {
                $main = $d;
                break;
            }
        }
        $main = $main ?? ($displays[0] ?? null);
        if ($main) {
            $add('display', $join([
                !empty($main->diagonal_in) ? $num($main->diagonal_in) . '″' : null,
                !empty($main->width_px) ? ((int) $main->width_px) . '×' . ((int) ($main->height_px ?? 0)) : null,
                !empty($main->ppi) ? ((int) $main->ppi) . ' ppp' : null,
            ]));
        }
        if (count($displays) > 1) {
            $add('displays', $str('displayscount', count($displays)));
        }

        $net = $h->network ?? null;
        if ($net && isset($net->download_mbps)) {
            $add('network', $join([
                '↓ ' . $num($net->download_mbps) . ' Mbps',
                isset($net->upload_mbps) ? '↑ ' . $num($net->upload_mbps) . ' Mbps' : null,
                isset($net->latency_ms) ? $num($net->latency_ms) . ' ms' : null,
            ]));
        }
        if ($form === 'laptop' && isset($h->battery_start_percent)) {
            $ac = $h->on_ac_start ?? null;
            $add('battery', $join([
                ((int) $h->battery_start_percent) . ' %',
                $ac === true ? $str('batteryac') : ($ac === false ? $str('batteryonly') : null),
            ]));
        }
        return $rows;
    }
}
