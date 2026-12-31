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

defined('MOODLE_INTERNAL') || die();

// Moodle 4.1: declares the 4.2+ class names used below.
\quizaccess_qawana\local\compat::aliases();

/**
 * Tests for grades held because of incidents and for the automatic review with Qawana.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\review
 * @covers     \quizaccess_qawana\local\evidence_store
 */
final class review_test extends \advanced_testcase {
    /**
     * Quiz with 4 questions worth 60 marks and a finished attempt (3 of 4 correct = 45).
     *
     * @param int $policy what to do with the grade when there are incidents
     *     (default: nothing; these tests are about manual annulment)
     * @return array [quiz_settings, attempt, student, teacher]
     */
    private function quiz_with_attempt(int $policy = review::POLICY_HOLD): array {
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
        \quizaccess_qawana\local\compat::recompute_quiz_sumgrades($quizobj);
        $quizobj = quiz_settings::create($quiz->id);

        $now = time();
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
        $attempt = quiz_create_attempt($quizobj, 1, false, $now, false, $student->id);
        quiz_start_new_attempt($quizobj, $quba, $attempt, 1, $now);
        quiz_attempt_save_started($quizobj, $quba, $attempt);
        $attemptobj = quiz_attempt::create($attempt->id);
        $attemptobj->process_submitted_actions(
            $now,
            false,
            [1 => ['answer' => 1], 2 => ['answer' => 1], 3 => ['answer' => 1], 4 => ['answer' => 0]]
        );
        if (method_exists($attemptobj, 'process_submit')) {
            // Moodle 5.0+: submit, then grade.
            $attemptobj->process_submit($now, false);
            $attemptobj->process_grade_submission($now);
        } else {
            // Moodle 4.5: finishing the attempt also grades it.
            $attemptobj->process_finish($now, false);
        }
        return [$quizobj, $this->attempt($attempt->id), $student, $teacher];
    }

    /**
     * Current row of the attempt.
     *
     * @param int $id
     * @return \stdClass
     */
    private function attempt(int $id): \stdClass {
        global $DB;
        return $DB->get_record('quiz_attempts', ['id' => $id]);
    }

    /**
     * Student's final grade in the quiz.
     *
     * @param quiz_settings $quizobj
     * @param int $userid
     * @return float
     */
    private function final_grade(quiz_settings $quizobj, int $userid): float {
        global $DB;
        return (float) $DB->get_field('quiz_grades', 'grade', ['quiz' => $quizobj->get_quizid(), 'userid' => $userid]);
    }

    /**
     * Fake report: one Qawana session for the attempt, with the given incidents and photos.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt
     * @param int $incidents
     * @param array $evidence [evidence_id => uploaded]
     * @return report
     */
    private function fake_report(quiz_settings $quizobj, \stdClass $attempt, int $incidents, array $evidence = []): report {
        $client = new class extends api_client {
            /** @var int Photos requested from the service. */
            public int $downloads = 0;
            /**
             * Test double without HTTP configuration.
             */
            public function __construct() {
            }
            /**
             * Returns a fake JPEG (or MP4 audio) and counts the download.
             *
             * @param string $evidenceid
             * @return string
             */
            public function get_evidence(string $evidenceid): string {
                $this->downloads++;
                return (strpos($evidenceid, 'audio') === 0 ? "\0\0\0\x1Cftypiso5" : "\xFF\xD8\xFF\xE0fake-jpeg-") . $evidenceid;
            }
        };
        $session = (object) ['session_id' => 's1', 'moodle_user_id' => $attempt->userid, 'attempt_id' => $attempt->id,
            'status' => 'finished', 'incident_count' => $incidents, 'serious' => $incidents, 'minor' => 0,
            'incident_types' => $incidents ? ['phone_detected' => $incidents] : [], 'evidence_count' => count($evidence),
            'created_at' => $attempt->timestart];
        $rep = (object) ['session_id' => 's1', 'moodle_user_id' => $attempt->userid, 'quiz_id' => $quizobj->get_quizid(),
            'events' => [], 'evidence' => array_map(fn($id, $up) => (object) ['evidence_id' => $id, 'kind' => 'webcam_frame',
                'sha256' => $id, 'uploaded' => $up], array_keys($evidence), array_values($evidence))];
        return new class ($quizobj, $client, $attempt, $session, $rep) extends report {
            /** @var array */
            private array $fake;
            /**
             * Keeps the fake attempt, session and report.
             *
             * @param quiz_settings $q
             * @param api_client $c
             * @param \stdClass $a
             * @param \stdClass $s
             * @param \stdClass $r
             */
            public function __construct(quiz_settings $q, api_client $c, \stdClass $a, \stdClass $s, \stdClass $r) {
                parent::__construct($q, $c);
                $this->fake = [$a, $s, $r];
            }
            /**
             * One row for the fake attempt.
             *
             * @return array
             */
            public function rows(): array {
                [$a, $s] = $this->fake;
                return [(object) ['attemptid' => $a->id, 'attempt' => $a, 'userid' => $a->userid, 'sessions' => [$s],
                    'incident_count' => $s->incident_count, 'serious' => $s->serious, 'minor' => 0, 'types' => [],
                    'evidence_count' => $s->evidence_count, 'time' => $a->timestart, 'annul' => null, 'user' => null,
                    'risk' => 0]];
            }
            /**
             * The fake session report.
             *
             * @param string $sessionid
             * @param bool $fresh
             * @return \stdClass
             */
            public function session_report(string $sessionid, bool $fresh = false): \stdClass {
                return $this->fake[2];
            }
            /**
             * No incidents.
             *
             * @param array $sessions
             * @return array
             */
            public function incidents(array $sessions): array {
                return [];
            }
        };
    }

    /**
     * Runs the attempt review as the scheduled task would.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $attempt
     * @param report $report
     * @return \stdClass row from quizaccess_qawana_check
     */
    private function run_check(quiz_settings $quizobj, \stdClass $attempt, report $report): \stdClass {
        global $DB;
        $check = $DB->get_record(review::TABLE, ['attemptid' => $attempt->id], '*', MUST_EXIST);
        review::process_quiz($quizobj, [$check], time() + 3600, $report);
        return $DB->get_record(review::TABLE, ['attemptid' => $attempt->id]);
    }

    /**
     * Does the student have a grade in the quiz?
     *
     * @param quiz_settings $quizobj
     * @param int $userid
     * @return float|null
     */
    private function final_grade_or_null(quiz_settings $quizobj, int $userid): ?float {
        global $DB;
        $g = $DB->get_field('quiz_grades', 'grade', ['quiz' => $quizobj->get_quizid(), 'userid' => $userid]);
        return $g === false ? null : (float) $g;
    }

    public function test_grade_is_held_when_attempt_finishes(): void {
        global $DB;
        $this->resetAfterTest();
        [$quizobj, $attempt, $student] = $this->quiz_with_attempt();
        $this->assertNull($attempt->sumgrades);
        $this->assertNull($this->final_grade_or_null($quizobj, $student->id));
        $this->assertNotNull(annulment::held($attempt->id));
        $this->assertSame('0', (string) annulment::held($attempt->id)->actorid);
        $this->assertEquals(1, $DB->count_records(review::TABLE, ['attemptid' => $attempt->id, 'status' => 'pending']));
        // Moodle knows the marks (45/60), they are just not released.
        $this->assertEqualsWithDelta(3.0, annulment::earned($attempt), 0.00001);
    }

    public function test_clean_attempt_is_released_automatically_and_photos_are_copied(): void {
        $this->resetAfterTest();
        [$quizobj, $attempt, $student] = $this->quiz_with_attempt();
        $report = $this->fake_report($quizobj, $attempt, 0, ['e1' => true, 'e2' => true]);
        $check = $this->run_check($quizobj, $attempt, $report);
        $this->assertSame('done', $check->status);
        $this->assertSame('clean', $check->decision);
        $this->assertEqualsWithDelta(45.0, $this->final_grade_or_null($quizobj, $student->id), 0.001);
        $this->assertNull(annulment::held($attempt->id));
        $this->assertEquals(2, $check->evidencestored);
        $file = evidence_store::get($quizobj->get_context(), (int) $attempt->id, 'e1');
        $this->assertNotNull($file);
        $this->assertStringStartsWith("\xFF\xD8", $file->get_content());
        // A second pass does not download again.
        $this->assertSame(2, $report->client()->downloads);
        evidence_store::fetch($quizobj->get_context(), $attempt, 'e1', $report->client());
        $this->assertSame(2, $report->client()->downloads);
    }

    public function test_waits_while_a_voice_warning_is_being_transcribed(): void {
        $this->resetAfterTest();
        [$quizobj, $attempt, $student] = $this->quiz_with_attempt();
        $report = $this->fake_report($quizobj, $attempt, 0);
        $session = $report->rows()[0]->sessions[0];
        $session->voice_pending = 1;
        $check = $this->run_check($quizobj, $attempt, $report);
        $this->assertSame('pending', $check->status);
        $this->assertNull($check->decision);
        $this->assertNull($this->final_grade_or_null($quizobj, $student->id));
        // Its audio had words: now it is an incident.
        $session->voice_pending = 0;
        $session->incident_count = 1;
        $this->assertSame('flagged', $this->run_check($quizobj, $attempt, $report)->decision);
    }

    public function test_audio_is_copied_but_not_counted_as_photos(): void {
        $this->resetAfterTest();
        [$quizobj, $attempt] = $this->quiz_with_attempt();
        $report = $this->fake_report($quizobj, $attempt, 1, ['e1' => true]);
        $clip = ['question' => 2, 'part' => null, 'duration_ms' => 45000, 'incidents' => []];
        $report->session_report('s1')->audio = [
            (object) ($clip + ['evidence_id' => 'audio1', 'uploaded' => true]),
            (object) ($clip + ['evidence_id' => null, 'uploaded' => false]),
        ];
        global $DB;
        $check = $DB->get_record(review::TABLE, ['attemptid' => $attempt->id]);
        review::process_quiz($quizobj, [$check], (int) $attempt->timefinish + 120, $report);
        $check = $DB->get_record(review::TABLE, ['attemptid' => $attempt->id]);
        // The one that has not arrived is waited for, as with the photos.
        $this->assertSame('pending', $check->status);
        $this->assertEquals(1, $check->evidencestored);
        $this->assertEquals(1, $check->evidencetotal);
        $context = $quizobj->get_context();
        $file = evidence_store::get($context, (int) $attempt->id, 'audio1');
        $this->assertSame('audio1.m4a', $file->get_filename());
        $this->assertSame('audio/mp4', $file->get_mimetype());
        evidence_store::delete_attempt($context, (int) $attempt->id);
        $this->assertNull(evidence_store::get($context, (int) $attempt->id, 'audio1'));
    }

    public function test_evidence_formats(): void {
        $this->assertSame('jpg', evidence_store::extension("\xFF\xD8\xFF\xE0"));
        $this->assertSame('m4a', evidence_store::extension("\0\0\0\x1Cftypiso5"));
        $this->assertSame('webm', evidence_store::extension("\x1A\x45\xDF\xA3\x9F"));
        $this->assertNull(evidence_store::extension('<html>'));
        $this->assertNull(evidence_store::extension(''));
    }

    public function test_attempt_with_incidents_stays_held_until_teacher_releases(): void {
        $this->resetAfterTest();
        [$quizobj, $attempt, $student, $teacher] = $this->quiz_with_attempt();
        $check = $this->run_check($quizobj, $attempt, $this->fake_report($quizobj, $attempt, 3));
        $this->assertSame('flagged', $check->decision);
        $this->assertEquals(3, $check->incidents);
        $this->assertNull($this->final_grade_or_null($quizobj, $student->id));
        $this->assertNotNull(annulment::held($attempt->id));
        $this->assertStringContainsString('3', annulment::last($attempt->id)->reason);

        $this->setUser($teacher);
        try {
            annulment::release($quizobj, $this->attempt($attempt->id), '');
            $this->fail('Released without details');
        } catch (\moodle_exception $e) {
            $this->assertSame('reasonrequired', $e->errorcode);
        }
        annulment::release($quizobj, $this->attempt($attempt->id), 'Checked the photos: it was their brother walking by');
        $this->assertEqualsWithDelta(45.0, $this->final_grade_or_null($quizobj, $student->id), 0.001);
        $this->assertSame(annulment::RELEASE, annulment::last($attempt->id)->action);
        $this->assertEquals($teacher->id, annulment::last($attempt->id)->actorid);
    }

    public function test_teacher_can_annul_a_held_attempt_and_revert_to_earned_grade(): void {
        $this->resetAfterTest();
        [$quizobj, $attempt, $student, $teacher] = $this->quiz_with_attempt();
        $this->setUser($teacher);
        annulment::annul($quizobj, $attempt, 0, 'Phone use confirmed in the photos');
        $this->assertEqualsWithDelta(0.0, $this->final_grade_or_null($quizobj, $student->id), 0.001);
        // The automatic review no longer changes the teacher's decision.
        $this->run_check($quizobj, $attempt, $this->fake_report($quizobj, $attempt, 0));
        $this->assertNotNull(annulment::active($attempt->id));
        annulment::revert($quizobj, $this->attempt($attempt->id), 'Appeal accepted');
        $this->assertEqualsWithDelta(45.0, $this->final_grade_or_null($quizobj, $student->id), 0.001);
    }

    public function test_policy_annul_sets_zero_automatically(): void {
        $this->resetAfterTest();
        [$quizobj, $attempt, $student] = $this->quiz_with_attempt(review::POLICY_ANNUL);
        $this->run_check($quizobj, $attempt, $this->fake_report($quizobj, $attempt, 2));
        $active = annulment::active($attempt->id);
        $this->assertNotNull($active);
        $this->assertSame('0', (string) $active->actorid);
        $this->assertEqualsWithDelta(0.0, $this->final_grade_or_null($quizobj, $student->id), 0.001);
    }

    public function test_policy_none_does_not_hold(): void {
        global $DB;
        $this->resetAfterTest();
        [$quizobj, $attempt, $student] = $this->quiz_with_attempt(review::POLICY_NONE);
        $this->assertEqualsWithDelta(45.0, $this->final_grade_or_null($quizobj, $student->id), 0.001);
        $this->assertNull(annulment::last($attempt->id));
        // It is still reviewed to copy the photos into Moodle.
        $this->assertEquals(1, $DB->count_records(review::TABLE, ['attemptid' => $attempt->id]));
        $check = $this->run_check($quizobj, $attempt, $this->fake_report($quizobj, $attempt, 4, ['e9' => true]));
        $this->assertEquals(1, $check->evidencestored);
        $this->assertEqualsWithDelta(45.0, $this->final_grade_or_null($quizobj, $student->id), 0.001);
    }

    public function test_pending_photos_are_retried_later(): void {
        $this->resetAfterTest();
        [$quizobj, $attempt] = $this->quiz_with_attempt();
        global $DB;
        $check = $DB->get_record(review::TABLE, ['attemptid' => $attempt->id]);
        $now = (int) $attempt->timefinish + 120;
        review::process_quiz($quizobj, [$check], $now, $this->fake_report($quizobj, $attempt, 0, ['a' => true, 'b' => false]));
        $check = $DB->get_record(review::TABLE, ['attemptid' => $attempt->id]);
        $this->assertSame('pending', $check->status);
        $this->assertEquals(1, $check->evidencestored);
        $this->assertGreaterThan($now, (int) $check->timenextcheck);
    }

    public function test_manual_regrade_keeps_grade_held(): void {
        $this->resetAfterTest();
        [$quizobj, $attempt] = $this->quiz_with_attempt();
        \quizaccess_qawana\local\compat::recompute_all_attempt_sumgrades($quizobj);
        $event = \mod_quiz\event\attempt_regraded::create(['context' => $quizobj->get_context(), 'objectid' => $attempt->id,
            'relateduserid' => $attempt->userid, 'other' => ['quizid' => $quizobj->get_quizid()]]);
        $event->trigger();
        $this->assertNull($this->attempt($attempt->id)->sumgrades);
    }
}
