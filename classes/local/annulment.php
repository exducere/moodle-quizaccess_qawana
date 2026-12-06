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
 * Anulación y retención de la nota de intentos desde el reporte de Qawana.
 *
 * Anular pone al intento la nota que elige el docente (0 por omisión) y la
 * pasa al libro de calificaciones; reversar devuelve la nota que el intento
 * sacó. Retener deja el intento sin calificación (como «pendiente de
 * calificar») hasta que el docente revisa las incidencias y la publica o anula
 * el examen. Cada cambio queda en quizaccess_qawana_annul con quién, cuándo y
 * el motivo (obligatorio), y como evento en los registros. Las acciones
 * automáticas de Qawana se guardan con actorid 0.
 *
 * La nota se guarda en quiz_attempts.sumgrades (escala de puntos del
 * cuestionario); si Moodle recalifica el intento o se califica una pregunta a
 * mano, el estado vigente se vuelve a aplicar.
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

    /** @var string Acción: retener la nota hasta revisar las incidencias. */
    const HOLD = 'hold';

    /** @var string Acción: publicar la nota retenida. */
    const RELEASE = 'release';

    /** @var int actorid de las acciones automáticas de Qawana. */
    const SYSTEM = 0;

    /** @var int Largo mínimo del detalle (obligatorio) al anular, reversar o publicar. */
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
     * Estado vigente (anulado o retenido) de cada intento del cuestionario.
     *
     * @param int $quizid
     * @return \stdClass[] última fila del historial por attemptid, sólo si es annul u hold
     */
    public static function active_for_quiz(int $quizid): array {
        global $DB;
        $last = [];
        foreach ($DB->get_records(self::TABLE, ['quizid' => $quizid], 'timecreated ASC, id ASC') as $row) {
            $last[$row->attemptid] = $row;
        }
        return array_filter($last, fn($r) => $r->action === self::ANNUL || $r->action === self::HOLD);
    }

    /**
     * Última acción del historial del intento, o null.
     *
     * @param int $attemptid
     * @return \stdClass|null
     */
    public static function last(int $attemptid): ?\stdClass {
        $history = self::history($attemptid);
        return $history ? end($history) : null;
    }

    /**
     * La anulación vigente de un intento, o null.
     *
     * @param int $attemptid
     * @return \stdClass|null
     */
    public static function active(int $attemptid): ?\stdClass {
        $last = self::last($attemptid);
        return ($last && $last->action === self::ANNUL) ? $last : null;
    }

    /**
     * La retención vigente de un intento, o null.
     *
     * @param int $attemptid
     * @return \stdClass|null
     */
    public static function held(int $attemptid): ?\stdClass {
        $last = self::last($attemptid);
        return ($last && $last->action === self::HOLD) ? $last : null;
    }

    /**
     * Anula un intento terminado y le pone la nota indicada (también si estaba retenido).
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt fila de quiz_attempts
     * @param float $grade nota en la escala del cuestionario (0 … nota máxima)
     * @param string $reason detalle obligatorio
     * @param int|null $actorid quién anula (null: el usuario actual; 0: Qawana)
     * @return \stdClass fila del historial
     */
    public static function annul(quiz_settings $quizobj, \stdClass $attempt, float $grade, string $reason,
            ?int $actorid = null): \stdClass {
        $quiz = $quizobj->get_quiz();
        self::check_reason($reason);
        self::check_finished($attempt);
        if (self::active((int) $attempt->id)) {
            throw new \moodle_exception('alreadyannulled', 'quizaccess_qawana');
        }
        $max = (float) $quiz->grade;
        if (!is_finite($grade) || $grade < 0 || $grade > $max) {
            throw new \moodle_exception('gradeoutofrange', 'quizaccess_qawana', '', format_float($max, 2));
        }
        $row = self::record($quizobj, $attempt, self::ANNUL, $reason, $grade, self::to_sumgrades($quiz, $grade), $actorid);
        \quizaccess_qawana\event\attempt_annulled::create_from_row($quizobj, $row)->trigger();
        return $row;
    }

    /**
     * Reversa la anulación vigente: el intento vuelve a la nota que sacó.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt fila de quiz_attempts
     * @param string $reason detalle obligatorio
     * @param int|null $actorid
     * @return \stdClass fila del historial
     */
    public static function revert(quiz_settings $quizobj, \stdClass $attempt, string $reason, ?int $actorid = null): \stdClass {
        self::check_reason($reason);
        if (!self::active((int) $attempt->id)) {
            throw new \moodle_exception('notannulled', 'quizaccess_qawana');
        }
        $earned = self::earned($attempt);
        $row = self::record($quizobj, $attempt, self::REVERT, $reason,
            self::to_grade($quizobj->get_quiz(), $earned), $earned, $actorid);
        \quizaccess_qawana\event\annulment_reverted::create_from_row($quizobj, $row)->trigger();
        return $row;
    }

    /**
     * Retiene la nota de un intento terminado: queda sin calificación hasta que se revise.
     *
     * No hace nada si el intento ya está anulado o retenido.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt
     * @param string $reason
     * @param int|null $actorid por omisión Qawana (automático)
     * @return \stdClass|null fila del historial, o null si no cambió nada
     */
    public static function hold(quiz_settings $quizobj, \stdClass $attempt, string $reason,
            ?int $actorid = self::SYSTEM): ?\stdClass {
        $last = self::last((int) $attempt->id);
        if ($last && ($last->action === self::ANNUL || $last->action === self::HOLD)) {
            return null;
        }
        self::check_finished($attempt);
        $row = self::record($quizobj, $attempt, self::HOLD, trim($reason), null, null, $actorid);
        \quizaccess_qawana\event\grade_held::create_from_row($quizobj, $row)->trigger();
        return $row;
    }

    /**
     * Agrega una nota al historial de un intento retenido (p. ej. «3 incidencias por revisar»), sin cambiar su estado.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt
     * @param string $reason
     * @return \stdClass|null
     */
    public static function note_hold(quiz_settings $quizobj, \stdClass $attempt, string $reason): ?\stdClass {
        if (!self::held((int) $attempt->id)) {
            return null;
        }
        return self::record($quizobj, $attempt, self::HOLD, trim($reason), null, null, self::SYSTEM);
    }

    /**
     * Publica la nota retenida: el intento recibe la nota que sacó.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt
     * @param string $reason detalle obligatorio
     * @param int|null $actorid null: el usuario actual; 0: Qawana
     * @return \stdClass fila del historial
     */
    public static function release(quiz_settings $quizobj, \stdClass $attempt, string $reason, ?int $actorid = null): \stdClass {
        self::check_reason($reason);
        if (!self::held((int) $attempt->id)) {
            throw new \moodle_exception('notheld', 'quizaccess_qawana');
        }
        $earned = self::earned($attempt);
        $row = self::record($quizobj, $attempt, self::RELEASE, $reason,
            self::to_grade($quizobj->get_quiz(), $earned), $earned, $actorid);
        \quizaccess_qawana\event\grade_released::create_from_row($quizobj, $row)->trigger();
        return $row;
    }

    /**
     * Si Moodle recalificó un intento anulado o retenido, vuelve a aplicar su estado.
     *
     * @param \core\event\base $event attempt_regraded (objectid = intento) o question_manually_graded (other.attemptid)
     */
    public static function on_attempt_regraded(\core\event\base $event): void {
        global $DB;
        $attemptid = (int) ($event->other['attemptid'] ?? $event->objectid);
        $last = self::last($attemptid);
        if (!$last || ($last->action !== self::ANNUL && $last->action !== self::HOLD)) {
            return;
        }
        $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid]);
        if ($attempt) {
            self::reapply(quiz_settings::create((int) $attempt->quiz), $attempt, $last);
        }
    }

    /**
     * Comprueba los intentos anulados o retenidos del cuestionario y corrige los que perdieron su estado
     * (p. ej. tras «Recalcular calificaciones» al cambiar la puntuación de las preguntas).
     *
     * @param quiz_settings $quizobj
     * @param \stdClass[] $attempts filas de quiz_attempts por id
     * @param \stdClass[] $active estado vigente por attemptid (active_for_quiz)
     */
    public static function reapply_all(quiz_settings $quizobj, array $attempts, array $active): void {
        foreach ($active as $attemptid => $row) {
            if (isset($attempts[$attemptid])) {
                self::reapply($quizobj, $attempts[$attemptid], $row);
            }
        }
    }

    /**
     * Pone la nota de la anulación (o la quita si está retenido) si el intento ya no la tiene.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt
     * @param \stdClass $active
     */
    private static function reapply(quiz_settings $quizobj, \stdClass $attempt, \stdClass $active): void {
        if ($active->action === self::HOLD) {
            if ($attempt->sumgrades !== null) {
                self::set_sumgrades($quizobj, $attempt, null);
            }
            return;
        }
        $want = self::to_sumgrades($quizobj->get_quiz(), (float) $active->grade);
        if ($attempt->sumgrades === null || abs((float) $attempt->sumgrades - $want) > 0.000005) {
            self::set_sumgrades($quizobj, $attempt, $want);
        }
    }

    /**
     * Los puntos que el intento sacó según Moodle (null si falta calificar preguntas a mano).
     *
     * @param \stdClass $attempt
     * @return float|null
     */
    public static function earned(\stdClass $attempt): ?float {
        $quba = \question_engine::load_questions_usage_by_activity($attempt->uniqueid);
        $mark = $quba->get_total_mark();
        return $mark === null ? null : round((float) $mark, 5);
    }

    /**
     * Guarda la acción en el historial y cambia los puntos del intento, en una transacción.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt
     * @param string $action
     * @param string $reason
     * @param float|null $grade
     * @param float|null $sumgrades
     * @param int|null $actorid
     * @return \stdClass
     */
    private static function record(quiz_settings $quizobj, \stdClass $attempt, string $action, string $reason,
            ?float $grade, ?float $sumgrades, ?int $actorid): \stdClass {
        global $DB, $USER;
        $row = (object) [
            'quizid' => $attempt->quiz,
            'attemptid' => $attempt->id,
            'userid' => $attempt->userid,
            'action' => $action,
            'reason' => trim($reason),
            'grade' => $grade,
            'oldsumgrades' => $attempt->sumgrades,
            'newsumgrades' => $sumgrades,
            'actorid' => $actorid ?? (int) $USER->id,
            'timecreated' => time(),
        ];
        $transaction = $DB->start_delegated_transaction();
        $row->id = $DB->insert_record(self::TABLE, $row);
        $current = $attempt->sumgrades === null ? null : (float) $attempt->sumgrades;
        if ($current !== $sumgrades) {
            self::set_sumgrades($quizobj, $attempt, $sumgrades);
        }
        $transaction->allow_commit();
        return $row;
    }

    /**
     * El detalle es obligatorio.
     *
     * @param string $reason
     */
    private static function check_reason(string $reason): void {
        if (\core_text::strlen(trim($reason)) < self::MIN_REASON) {
            throw new \moodle_exception('reasonrequired', 'quizaccess_qawana');
        }
    }

    /**
     * Sólo intentos terminados que no son vistas previas.
     *
     * @param \stdClass $attempt
     */
    private static function check_finished(\stdClass $attempt): void {
        if ($attempt->state !== quiz_attempt::FINISHED || $attempt->preview) {
            throw new \moodle_exception('annulnotfinished', 'quizaccess_qawana');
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
