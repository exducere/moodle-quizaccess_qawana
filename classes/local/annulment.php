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

use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;

/**
 * Anulación de intentos desde el reporte de Qawana.
 *
 * Anular pone al intento la nota que elige el docente (0 por omisión) y la
 * pasa al libro de calificaciones; reversar devuelve la nota que el intento
 * tenía antes de anularlo. Cada cambio queda en quizaccess_qawana_annul con
 * quién, cuándo y el motivo (obligatorio), y como evento en los registros.
 *
 * La nota se guarda en quiz_attempts.sumgrades (escala de puntos del
 * cuestionario); si Moodle recalifica el intento, la anulación vigente se
 * vuelve a aplicar.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class annulment {

    /** @var string Tabla del historial. */
    const TABLE = 'quizaccess_qawana_annul';

    /** @var string Acción: anular. */
    const ANNUL = 'annul';

    /** @var string Acción: reversar la anulación. */
    const REVERT = 'revert';

    /** @var int Largo mínimo del detalle (obligatorio) al anular o reversar. */
    const MIN_REASON = 5;

    /**
     * Historial de un intento, del más antiguo al más nuevo.
     *
     * @param int $attemptid
     * @return \stdClass[]
     */
    public static function history(int $attemptid): array {
        global $DB;
        return array_values($DB->get_records(self::TABLE, ['attemptid' => $attemptid], 'timecreated ASC, id ASC'));
    }

    /**
     * Anulación vigente de cada intento del cuestionario (la última acción fue anular).
     *
     * @param int $quizid
     * @return \stdClass[] fila del historial por attemptid
     */
    public static function active_for_quiz(int $quizid): array {
        global $DB;
        $last = [];
        foreach ($DB->get_records(self::TABLE, ['quizid' => $quizid], 'timecreated ASC, id ASC') as $row) {
            $last[$row->attemptid] = $row;
        }
        return array_filter($last, fn($r) => $r->action === self::ANNUL);
    }

    /**
     * La anulación vigente de un intento, o null.
     *
     * @param int $attemptid
     * @return \stdClass|null
     */
    public static function active(int $attemptid): ?\stdClass {
        $history = self::history($attemptid);
        $last = end($history);
        return ($last && $last->action === self::ANNUL) ? $last : null;
    }

    /**
     * Anula un intento terminado y le pone la nota indicada.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt fila de quiz_attempts
     * @param float $grade nota en la escala del cuestionario (0 … nota máxima)
     * @param string $reason detalle obligatorio
     * @return \stdClass fila del historial
     */
    public static function annul(quiz_settings $quizobj, \stdClass $attempt, float $grade, string $reason): \stdClass {
        global $DB, $USER;
        $quiz = $quizobj->get_quiz();
        $reason = trim($reason);
        if (\core_text::strlen($reason) < self::MIN_REASON) {
            throw new \moodle_exception('reasonrequired', 'quizaccess_qawana');
        }
        if ($attempt->state !== quiz_attempt::FINISHED || $attempt->preview) {
            throw new \moodle_exception('annulnotfinished', 'quizaccess_qawana');
        }
        if (self::active((int) $attempt->id)) {
            throw new \moodle_exception('alreadyannulled', 'quizaccess_qawana');
        }
        $max = (float) $quiz->grade;
        if (!is_finite($grade) || $grade < 0 || $grade > $max) {
            throw new \moodle_exception('gradeoutofrange', 'quizaccess_qawana', '', format_float($max, 2));
        }

        $row = (object) [
            'quizid' => $quiz->id,
            'attemptid' => $attempt->id,
            'userid' => $attempt->userid,
            'action' => self::ANNUL,
            'reason' => $reason,
            'grade' => $grade,
            'oldsumgrades' => $attempt->sumgrades,
            'newsumgrades' => self::to_sumgrades($quiz, $grade),
            'actorid' => $USER->id,
            'timecreated' => time(),
        ];
        $transaction = $DB->start_delegated_transaction();
        $row->id = $DB->insert_record(self::TABLE, $row);
        self::set_sumgrades($quizobj, $attempt, $row->newsumgrades);
        $transaction->allow_commit();

        \quizaccess_qawana\event\attempt_annulled::create_from_row($quizobj, $row)->trigger();
        return $row;
    }

    /**
     * Reversa la anulación vigente: el intento vuelve a la nota que tenía.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt fila de quiz_attempts
     * @param string $reason detalle obligatorio
     * @return \stdClass fila del historial
     */
    public static function revert(quiz_settings $quizobj, \stdClass $attempt, string $reason): \stdClass {
        global $DB, $USER;
        $reason = trim($reason);
        if (\core_text::strlen($reason) < self::MIN_REASON) {
            throw new \moodle_exception('reasonrequired', 'quizaccess_qawana');
        }
        $active = self::active((int) $attempt->id);
        if (!$active) {
            throw new \moodle_exception('notannulled', 'quizaccess_qawana');
        }
        $original = $active->oldsumgrades === null ? null : (float) $active->oldsumgrades;
        $row = (object) [
            'quizid' => $attempt->quiz,
            'attemptid' => $attempt->id,
            'userid' => $attempt->userid,
            'action' => self::REVERT,
            'reason' => $reason,
            'grade' => $original === null ? null : self::to_grade($quizobj->get_quiz(), $original),
            'oldsumgrades' => $attempt->sumgrades,
            'newsumgrades' => $original,
            'actorid' => $USER->id,
            'timecreated' => time(),
        ];
        $transaction = $DB->start_delegated_transaction();
        $row->id = $DB->insert_record(self::TABLE, $row);
        self::set_sumgrades($quizobj, $attempt, $original);
        $transaction->allow_commit();

        \quizaccess_qawana\event\annulment_reverted::create_from_row($quizobj, $row)->trigger();
        return $row;
    }

    /**
     * Si Moodle recalificó un intento anulado, vuelve a poner la nota de la anulación.
     *
     * @param \mod_quiz\event\attempt_regraded $event
     */
    public static function on_attempt_regraded(\mod_quiz\event\attempt_regraded $event): void {
        global $DB;
        $active = self::active((int) $event->objectid);
        if (!$active) {
            return;
        }
        $attempt = $DB->get_record('quiz_attempts', ['id' => $event->objectid]);
        if ($attempt) {
            self::reapply(quiz_settings::create((int) $attempt->quiz), $attempt, $active);
        }
    }

    /**
     * Comprueba los intentos anulados del cuestionario y corrige los que perdieron su nota
     * (p. ej. tras «Recalcular calificaciones» al cambiar la puntuación de las preguntas).
     *
     * @param quiz_settings $quizobj
     * @param \stdClass[] $attempts filas de quiz_attempts por id
     * @param \stdClass[] $active anulaciones vigentes por attemptid
     */
    public static function reapply_all(quiz_settings $quizobj, array $attempts, array $active): void {
        foreach ($active as $attemptid => $row) {
            if (isset($attempts[$attemptid])) {
                self::reapply($quizobj, $attempts[$attemptid], $row);
            }
        }
    }

    /**
     * Pone la nota de la anulación si el intento ya no la tiene.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt
     * @param \stdClass $active
     */
    private static function reapply(quiz_settings $quizobj, \stdClass $attempt, \stdClass $active): void {
        $want = self::to_sumgrades($quizobj->get_quiz(), (float) $active->grade);
        if ($attempt->sumgrades === null || abs((float) $attempt->sumgrades - $want) > 0.000005) {
            self::set_sumgrades($quizobj, $attempt, $want);
            $attempt->sumgrades = $want;
        }
    }

    /**
     * Nota del cuestionario (0 … grade) → puntos del intento (0 … sumgrades).
     *
     * @param \stdClass $quiz
     * @param float $grade
     * @return float
     */
    public static function to_sumgrades(\stdClass $quiz, float $grade): float {
        if ((float) $quiz->grade <= 0) {
            return 0.0;
        }
        return round($grade * (float) $quiz->sumgrades / (float) $quiz->grade, 5);
    }

    /**
     * Puntos del intento → nota del cuestionario.
     *
     * @param \stdClass $quiz
     * @param float|null $sumgrades
     * @return float|null
     */
    public static function to_grade(\stdClass $quiz, ?float $sumgrades): ?float {
        if ($sumgrades === null) {
            return null;
        }
        if ((float) $quiz->sumgrades <= 0) {
            return 0.0;
        }
        return round($sumgrades * (float) $quiz->grade / (float) $quiz->sumgrades, 5);
    }

    /**
     * Guarda los puntos del intento y recalcula la nota final del estudiante y el libro de calificaciones.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt
     * @param float|null $sumgrades
     */
    private static function set_sumgrades(quiz_settings $quizobj, \stdClass $attempt, ?float $sumgrades): void {
        global $DB;
        $DB->update_record('quiz_attempts', (object) [
            'id' => $attempt->id,
            'sumgrades' => $sumgrades,
            'timemodified' => time(),
        ]);
        $attempt->sumgrades = $sumgrades;
        $quizobj->get_grade_calculator()->recompute_final_grade((int) $attempt->userid);
    }
}
