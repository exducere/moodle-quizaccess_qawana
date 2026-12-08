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
 * Piezas de presentación del reporte: iconos, nombres de incidencias y formato de notas.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ui {

    /** @var array<string,string> Trazos SVG (24×24, línea) de los iconos. */
    const ICONS = [
        'shield' => '<path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6l7-3z"/><path d="M9 12l2 2 4-4"/>',
        'filter' => '<path d="M4 5h16l-6 7v6l-4 2v-8L4 5z"/>',
        'search' => '<circle cx="11" cy="11" r="6"/><path d="M20 20l-4.5-4.5"/>',
        'alert' => '<path d="M12 4l9 16H3L12 4z"/><path d="M12 10v4"/><path d="M12 17h.01"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6 8-6s8 2 8 6"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        'back' => '<path d="M15 6l-6 6 6 6"/>',
        'doc' => '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5"/>',
        'ban' => '<circle cx="12" cy="12" r="9"/><path d="M6 6l12 12"/>',
        'undo' => '<path d="M9 7L4 12l5 5"/><path d="M4 12h10a6 6 0 010 12h-2"/>',
        'camera' => '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>',
        'screen' => '<rect x="3" y="4" width="18" height="12" rx="1"/><path d="M8 20h8"/><path d="M12 16v4"/>',
        'x' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'sort' => '<path d="M8 4v16M4 16l4 4 4-4"/><path d="M14 6h6M14 11h4M14 16h2"/>',
    ];

    /**
     * Icono SVG en línea (decorativo).
     *
     * @param string $name
     * @return string
     */
    public static function icon(string $name): string {
        return '<svg class="qawana-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" '
            . 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
            . (self::ICONS[$name] ?? '') . '</svg>';
    }

    /**
     * Nombre de un tipo de incidencia.
     *
     * @param string $type
     * @param \stdClass|null $details detalles del evento (label de la app como respaldo)
     * @return string
     */
    public static function incident_name(string $type, ?\stdClass $details = null): string {
        $sm = get_string_manager();
        if ($sm->string_exists('incident_' . $type, 'quizaccess_qawana')) {
            return get_string('incident_' . $type, 'quizaccess_qawana');
        }
        return s($details->label ?? str_replace('_', ' ', $type));
    }

    /**
     * Fecha del computador incorrecta (app 2026-12-06): cuánto y en qué sentido.
     *
     * @param \stdClass $d detalles del evento clock_skew
     * @return string
     */
    private static function clock_skew_description(\stdClass $d): string {
        $span = function(int $ms): string {
            $s = (int) round(abs($ms) / 1000);
            return $s >= 60 ? format_time($s) : $s . ' s';
        };
        $time = fn($iso) => $iso ? userdate(strtotime($iso), get_string('strftimedatetimeshort', 'core_langconfig')) : '-';
        if (!empty($d->lms_only)) {
            return get_string('incidentdesc_clock_skew_lms', 'quizaccess_qawana',
                (object) ['offset' => $span((int) ($d->moodle_vs_saas_ms ?? 0))]);
        }
        $ms = (int) (($d->phase ?? '') === 'changed' ? ($d->changed_by_ms ?? $d->offset_ms) : $d->offset_ms);
        $offset = ($ms > 0 ? '+' : '-') . $span($ms);
        if (($d->phase ?? '') === 'changed') {
            return get_string('incidentdesc_clock_skew_changed', 'quizaccess_qawana', (object) ['offset' => $offset]);
        }
        return get_string('incidentdesc_clock_skew', 'quizaccess_qawana', (object) [
            'computer' => $time($d->computer_time ?? null),
            'reference' => $time($d->reference_time ?? null),
            'offset' => $offset,
        ]);
    }

    /**
     * Descripción de una incidencia para el docente.
     *
     * @param \stdClass $incident fila de report::incidents()
     * @return string
     */
    public static function incident_description(\stdClass $incident): string {
        $d = $incident->details;
        $sm = get_string_manager();
        if ($incident->type === 'forbidden_object' && !empty($d->objects)) {
            $names = array_map(fn($o) => s($o->name ?? ''), (array) $d->objects);
            $text = get_string('incidentdesc_forbidden_object_named', 'quizaccess_qawana', implode(', ', $names));
        } else if ($incident->type === 'clock_skew' && isset($d->offset_ms)) {
            $text = self::clock_skew_description($d);
        } else if ($incident->type === 'multiple_displays' && !empty($d->count)) {
            // Una sola pantalla (app, 2026-12-07): cuántas y cuándo.
            $text = get_string('incidentdesc_multiple_displays', 'quizaccess_qawana', (object) [
                'count' => (int) $d->count,
                'when' => get_string(($d->phase ?? '') === 'during_exam' ? 'incidentdesc_multiple_displays_during'
                    : 'incidentdesc_multiple_displays_before', 'quizaccess_qawana'),
                'mirrored' => !empty($d->mirrored) ? get_string('incidentdesc_multiple_displays_mirrored', 'quizaccess_qawana') : '',
            ]);
        } else if ($incident->type === 'liveness_challenge' && !empty($d->gesture)) {
            $text = get_string('incidentdesc_liveness_challenge', 'quizaccess_qawana');
        } else if ($sm->string_exists('incidentdesc_' . $incident->type, 'quizaccess_qawana')) {
            $text = get_string('incidentdesc_' . $incident->type, 'quizaccess_qawana');
        } else {
            $text = get_string('incidentdesc_generic', 'quizaccess_qawana', self::incident_name($incident->type, $d));
        }
        $ms = $d->duration_ms ?? $d->offline_ms ?? null;
        if ($ms) {
            $text .= ' ' . get_string('incidentduration', 'quizaccess_qawana', format_float($ms / 1000, 0));
        }
        if ($incident->camera || $incident->screen) {
            $text .= ' ' . get_string('evidencesaved', 'quizaccess_qawana');
        }
        return $text;
    }

    /**
     * Clase CSS por gravedad.
     *
     * @param string $severity
     * @return string
     */
    public static function severity_class(string $severity): string {
        return in_array($severity, ['critical', 'high'], true) ? 'serious' : 'minor';
    }

    /**
     * Nota de un intento en la escala del cuestionario, p. ej. «48,50 / 60,00».
     *
     * @param \stdClass $quiz
     * @param float|null $grade
     * @return string
     */
    public static function grade(\stdClass $quiz, ?float $grade): string {
        if ($grade === null) {
            return get_string('notyetgraded', 'quiz');
        }
        return quiz_format_grade($quiz, $grade) . ' / ' . quiz_format_grade($quiz, $quiz->grade);
    }

    /**
     * Motivo de una acción automática, guardado sin traducir: [[clave]] o [[clave:número]].
     *
     * @param string $key cadena de quizaccess_qawana
     * @param int|null $n
     * @return string
     */
    public static function auto_reason(string $key, ?int $n = null): string {
        return '[[' . $key . ($n === null ? '' : ':' . $n) . ']]';
    }

    /**
     * Texto de un motivo del historial, en el idioma de quien lo lee.
     *
     * @param string $reason
     * @return string HTML
     */
    public static function reason(string $reason): string {
        if (preg_match('/^\[\[([a-z_]+)(?::(\d+))?\]\]$/', $reason, $m)
                && get_string_manager()->string_exists($m[1], 'quizaccess_qawana')) {
            return s(get_string($m[1], 'quizaccess_qawana', isset($m[2]) ? (int) $m[2] : null));
        }
        return format_text($reason, FORMAT_PLAIN);
    }
}
