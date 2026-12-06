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
 * Pruebas de la anulación de intentos y su reversión.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\annulment
 */
final class annulment_test extends \advanced_testcase {

    /**
     * Cuestionario de 4 preguntas sobre 60 puntos con un intento terminado (3 de 4 correctas = 45).
     *
     * @param int $policy qué hacer con la nota si hay incidencias (por omisión, nada: estas pruebas son de la anulación manual)
     * @return array [quiz_settings, intento, estudiante, docente]
     */
    private function quiz_with_attempt(int $policy = review::POLICY_NONE): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student');
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $quiz = $gen->get_plugin_generator('mod_quiz')->create_instance(['course' => $course->id, 'grade' => 60,
            'sumgrades' => 4, 'qawanarequired' => 1, 'qawanaincidentpolicy' => $policy]);
        $qgen = $gen->get_plugin_generator('core_question');
        $cat = $qgen->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        for ($i = 1; $i <= 4; $i++) {
            quiz_add_quiz_question($qgen->create_question('truefalse', null, ['category' => $cat->id])->id, $quiz, 0, 1);
        }
        $quizobj = quiz_settings::create($quiz->id);
        $quizobj->get_grade_calculator()->recompute_quiz_sumgrades();
        $quizobj = quiz_settings::create($quiz->id);

        $now = time();
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
        $attempt = quiz_create_attempt($quizobj, 1, false, $now, false, $student->id);
        quiz_start_new_attempt($quizobj, $quba, $attempt, 1, $now);
        quiz_attempt_save_started($quizobj, $quba, $attempt);
        $attemptobj = quiz_attempt::create($attempt->id);
        $attemptobj->process_submitted_actions($now, false,
            [1 => ['answer' => 1], 2 => ['answer' => 1], 3 => ['answer' => 1], 4 => ['answer' => 0]]);
        $attemptobj->process_submit($now, false);
        $attemptobj->process_grade_submission($now);
        return [$quizobj, $this->attempt($attempt->id), $student, $teacher];
    }

    /**
     * Fila actual del intento.
     *
     * @param int $id
     * @return \stdClass
     */
    private function attempt(int $id): \stdClass {
        global $DB;
        return $DB->get_record('quiz_attempts', ['id' => $id]);
    }

    /**
     * Nota final del estudiante en el cuestionario.
     *
     * @param quiz_settings $quizobj
     * @param int $userid
     * @return float
     */
    private function final_grade(quiz_settings $quizobj, int $userid): float {
        global $DB;
        return (float) $DB->get_field('quiz_grades', 'grade', ['quiz' => $quizobj->get_quizid(), 'userid' => $userid]);
    }

    public function test_annul_and_revert_restores_original_grade(): void {
        $this->resetAfterTest();
        [$quizobj, $attempt, $student, $teacher] = $this->quiz_with_attempt();
        $this->setUser($teacher);
        $this->assertEqualsWithDelta(45.0, $this->final_grade($quizobj, $student->id), 0.001);

        $sink = $this->redirectEvents();
        $row = annulment::annul($quizobj, $attempt, 0, 'Uso de teléfono celular');
        $this->assertEquals(0.0, (float) $this->attempt($attempt->id)->sumgrades);
        $this->assertEqualsWithDelta(0.0, $this->final_grade($quizobj, $student->id), 0.001);
        $this->assertEquals($teacher->id, $row->actorid);
        $this->assertNotNull(annulment::active($attempt->id));
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof \quizaccess_qawana\event\attempt_annulled);
        $this->assertCount(1, $events);

        annulment::revert($quizobj, $this->attempt($attempt->id), 'Era una calculadora autorizada');
        $this->assertEqualsWithDelta(3.0, (float) $this->attempt($attempt->id)->sumgrades, 0.00001);
        $this->assertEqualsWithDelta(45.0, $this->final_grade($quizobj, $student->id), 0.001);
        $this->assertNull(annulment::active($attempt->id));

        $history = annulment::history($attempt->id);
        $this->assertCount(2, $history);
        $this->assertSame([annulment::ANNUL, annulment::REVERT], array_column($history, 'action'));
        $this->assertEqualsWithDelta(45.0, (float) $history[1]->grade, 0.001);
    }

    public function test_annul_with_custom_grade(): void {
        $this->resetAfterTest();
        [$quizobj, $attempt, $student, $teacher] = $this->quiz_with_attempt();
        $this->setUser($teacher);
        annulment::annul($quizobj, $attempt, 15, 'Copia parcial comprobada');
        $this->assertEqualsWithDelta(1.0, (float) $this->attempt($attempt->id)->sumgrades, 0.00001);
        $this->assertEqualsWithDelta(15.0, $this->final_grade($quizobj, $student->id), 0.001);
    }

    public function test_reason_is_required(): void {
        $this->resetAfterTest();
        [$quizobj, $attempt, , $teacher] = $this->quiz_with_attempt();
        $this->setUser($teacher);
        try {
            annulment::annul($quizobj, $attempt, 0, '   ');
            $this->fail('Se anuló sin detalle');
        } catch (\moodle_exception $e) {
            $this->assertSame('reasonrequired', $e->errorcode);
        }
        annulment::annul($quizobj, $attempt, 0, 'Motivo válido');
        $this->expectExceptionMessage(get_string('reasonrequired', 'quizaccess_qawana'));
        annulment::revert($quizobj, $this->attempt($attempt->id), '');
    }

    public function test_grade_out_of_range_and_double_annul(): void {
        $this->resetAfterTest();
        [$quizobj, $attempt, , $teacher] = $this->quiz_with_attempt();
        $this->setUser($teacher);
        foreach ([-1, 61] as $bad) {
            try {
                annulment::annul($quizobj, $attempt, $bad, 'Motivo válido');
                $this->fail("Aceptó la nota $bad");
            } catch (\moodle_exception $e) {
                $this->assertSame('gradeoutofrange', $e->errorcode);
            }
        }
        annulment::annul($quizobj, $attempt, 0, 'Motivo válido');
        $this->expectExceptionMessage(get_string('alreadyannulled', 'quizaccess_qawana'));
        annulment::annul($quizobj, $this->attempt($attempt->id), 0, 'Otra vez');
    }

    public function test_regrade_keeps_annulment(): void {
        $this->resetAfterTest();
        [$quizobj, $attempt, $student, $teacher] = $this->quiz_with_attempt();
        $this->setUser($teacher);
        annulment::annul($quizobj, $attempt, 0, 'Motivo válido');

        // «Recalcular» de Moodle vuelve a sumar las preguntas; el evento de recalificación reaplica la anulación.
        $quizobj->get_grade_calculator()->recompute_all_attempt_sumgrades();
        $this->assertEqualsWithDelta(3.0, (float) $this->attempt($attempt->id)->sumgrades, 0.00001);
        \mod_quiz\event\attempt_regraded::create(['context' => $quizobj->get_context(), 'objectid' => $attempt->id,
            'relateduserid' => $student->id, 'other' => ['quizid' => $quizobj->get_quizid()]])->trigger();
        $this->assertEquals(0.0, (float) $this->attempt($attempt->id)->sumgrades);
        $this->assertEqualsWithDelta(0.0, $this->final_grade($quizobj, $student->id), 0.001);
    }
}
