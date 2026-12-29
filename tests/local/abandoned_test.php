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
 * Tests for attempts left open when the app stops.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\abandoned
 * @covers     \quizaccess_qawana\local\compat
 */
final class abandoned_test extends \advanced_testcase {
    /** @var int Start of the attempt. */
    private int $start;

    /**
     * Open attempt with one of two answers saved, and the launch the app used.
     *
     * @param array $quizdata extra quiz settings
     * @return \stdClass row of quiz_attempts
     */
    private function open_attempt(array $quizdata = []): \stdClass {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $this->resetAfterTest();
        $this->start = time();
        set_config('abandonfrom', $this->start - 10, 'quizaccess_qawana');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student');
        $quiz = $gen->get_plugin_generator('mod_quiz')->create_instance($quizdata + ['course' => $course->id, 'grade' => 10,
            'sumgrades' => 2, 'qawanarequired' => 1, 'qawanaincidentpolicy' => review::POLICY_NONE]);
        $qgen = $gen->get_plugin_generator('core_question');
        $cat = $qgen->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        for ($i = 1; $i <= 2; $i++) {
            quiz_add_quiz_question($qgen->create_question('truefalse', null, ['category' => $cat->id])->id, $quiz, 0, 1);
        }
        compat::recompute_quiz_sumgrades(quiz_settings::create($quiz->id));
        $quizobj = quiz_settings::create($quiz->id, $student->id);
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
        $attempt = quiz_create_attempt($quizobj, 1, false, $this->start, false, $student->id);
        quiz_start_new_attempt($quizobj, $quba, $attempt, 1, $this->start);
        quiz_attempt_save_started($quizobj, $quba, $attempt);
        // Moodle 5.x writes the real time here, which may already be the next second.
        $DB->set_field('quiz_attempts', 'timestart', $this->start, ['id' => $attempt->id]);
        quiz_attempt::create($attempt->id)->process_submitted_actions($this->start, false, [1 => ['answer' => 1]]);
        $this->launch($attempt, 'exs_1', $this->start - 60);
        return $this->attempt($attempt->id);
    }

    /**
     * Launch used by the app to enter Moodle.
     *
     * @param \stdClass $attempt
     * @param string $sessionid
     * @param int $time
     */
    private function launch(\stdClass $attempt, string $sessionid, int $time): void {
        global $DB;
        $DB->insert_record(launcher::TABLE_LAUNCH, (object) [
            'userid' => $attempt->userid, 'cmid' => 1, 'quizid' => $attempt->quiz, 'launchref' => $sessionid,
            'sessionid' => $sessionid, 'wstokenid' => 7, 'timecreated' => $time, 'timeexpires' => $time + 6 * HOURSECS,
        ]);
    }

    /**
     * Current row of the attempt.
     *
     * @param int $id
     * @return \stdClass
     */
    private function attempt(int $id): \stdClass {
        global $DB;
        return $DB->get_record('quiz_attempts', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Service that answers how long each session has been silent.
     *
     * @param array $idle session id => seconds or null
     * @param string $status
     * @return api_client
     */
    private function service(array $idle, string $status = 'in_progress'): api_client {
        $client = $this->createMock(api_client::class);
        $sessions = [];
        foreach ($idle as $id => $secs) {
            $sessions[] = (object) ['session_id' => $id, 'status' => $status, 'idle_secs' => $secs];
        }
        $client->method('get_session_activity')->willReturn($sessions);
        return $client;
    }

    /**
     * The site has been hearing the service every minute until the given time.
     *
     * @param int $until
     */
    private function listening(int $until): void {
        set_config('abandonsince', $this->start - 60, 'quizaccess_qawana');
        set_config('abandonlastok', $until - 60, 'quizaccess_qawana');
    }

    public function test_finishes_after_fifteen_minutes_with_the_saved_answers(): void {
        global $DB;
        $attempt = $this->open_attempt();
        $now = $this->start + 20 * MINSECS;

        // 14 minutes and 59 seconds: still open.
        $this->listening($now);
        $this->assertSame(0, abandoned::run($this->service(['exs_1' => 899]), $now));
        $this->assertSame(quiz_attempt::IN_PROGRESS, $this->attempt($attempt->id)->state);

        $client = $this->service(['exs_1' => 900]);
        $client->expects($this->once())->method('session_abandoned')->with('exs_1', (int) $attempt->id, 900, []);
        $this->assertSame(1, abandoned::run($client, $now));
        $done = $this->attempt($attempt->id);
        $this->assertSame(quiz_attempt::FINISHED, $done->state);
        $this->assertEquals($now, $done->timefinish);
        $this->assertEqualsWithDelta(1.0, (float) $done->sumgrades, 0.001);
        $this->assertEqualsWithDelta(
            5.0,
            (float) $DB->get_field('quiz_grades', 'grade', ['quiz' => $attempt->quiz, 'userid' => $attempt->userid]),
            0.001
        );

        // Nothing left to do.
        $this->assertSame(0, abandoned::run($this->service(['exs_1' => 960]), $now + 60));
    }

    public function test_coming_back_keeps_the_attempt_open(): void {
        $attempt = $this->open_attempt();
        $now = $this->start + 30 * MINSECS;
        $this->listening($now);
        // Reopened from Moodle with another session: its app reports, or it has just entered.
        $this->launch($attempt, 'exs_2', $this->start + 16 * MINSECS);
        $this->assertSame(0, abandoned::run($this->service(['exs_1' => 1500, 'exs_2' => 5]), $now));
        $this->assertSame(0, abandoned::run($this->service(['exs_1' => 1500, 'exs_2' => null]), $now));

        // It stopped again: the note goes to the session heard last and the other is closed too.
        $now += 10 * MINSECS;
        $this->listening($now);
        $client = $this->service(['exs_1' => 2100, 'exs_2' => 1000]);
        $client->expects($this->once())->method('session_abandoned')->with('exs_2', (int) $attempt->id, 1000, ['exs_1']);
        $this->assertSame(1, abandoned::run($client, $now));
    }

    public function test_an_outage_starts_the_time_again(): void {
        $attempt = $this->open_attempt();
        $down = $this->createMock(api_client::class);
        $down->method('get_session_activity')->willThrowException(new \moodle_exception('apierror', 'quizaccess_qawana'));
        $now = $this->start + 20 * MINSECS;
        $this->listening($this->start + 5 * MINSECS);
        try {
            abandoned::run($down, $now);
            $this->fail('the error of the service must get out');
        } catch (\moodle_exception $e) {
            $this->assertSame('apierror', $e->errorcode);
        }
        // The service comes back and nobody has been able to report for 16 minutes.
        for ($minute = 0; $minute < 15; $minute++) {
            $idle = 16 * MINSECS + $minute * MINSECS;
            $this->assertSame(0, abandoned::run($this->service(['exs_1' => $idle]), $now + $minute * MINSECS));
        }
        $this->assertSame(quiz_attempt::IN_PROGRESS, $this->attempt($attempt->id)->state);
        $this->assertSame(1, abandoned::run($this->service(['exs_1' => 31 * MINSECS]), $now + 15 * MINSECS));
    }

    public function test_only_its_own_attempts(): void {
        global $DB;
        $attempt = $this->open_attempt();
        $now = $this->start + HOURSECS;
        $silent = ['exs_1' => HOURSECS];

        // The service does not know the session: nothing can be said about the student.
        $this->listening($now);
        $this->assertSame(0, abandoned::run($this->service([]), $now));

        // Started before this feature was installed.
        set_config('abandonfrom', $this->start + 1, 'quizaccess_qawana');
        $this->assertSame(0, abandoned::run($this->service($silent), $now));
        set_config('abandonfrom', $this->start, 'quizaccess_qawana');

        // Teacher preview.
        $DB->set_field('quiz_attempts', 'preview', 1, ['id' => $attempt->id]);
        $this->assertSame(0, abandoned::run($this->service($silent), $now));
        $DB->set_field('quiz_attempts', 'preview', 0, ['id' => $attempt->id]);

        // The quiz no longer requires Qawana.
        $DB->set_field('quizaccess_qawana', 'required', 0, ['quizid' => $attempt->quiz]);
        $this->assertSame(0, abandoned::run($this->service($silent), $now));
        $DB->set_field('quizaccess_qawana', 'required', 1, ['quizid' => $attempt->quiz]);

        // The app never entered Moodle with a launch.
        $DB->set_field(launcher::TABLE_LAUNCH, 'wstokenid', 0, ['quizid' => $attempt->quiz]);
        $this->assertSame(0, abandoned::run($this->service($silent), $now));
        $DB->set_field(launcher::TABLE_LAUNCH, 'wstokenid', 7, ['quizid' => $attempt->quiz]);

        $this->assertSame(1, abandoned::run($this->service($silent), $now));
    }

    public function test_an_expired_quiz_follows_its_own_setting(): void {
        $attempt = $this->open_attempt(['timelimit' => 600, 'overduehandling' => 'autoabandon']);
        $now = $this->start + HOURSECS;
        $this->listening($now);
        $this->assertSame(0, abandoned::run($this->service(['exs_1' => HOURSECS]), $now));
        $this->assertSame(quiz_attempt::ABANDONED, $this->attempt($attempt->id)->state);
    }

    public function test_a_failed_notice_does_not_reopen_the_attempt(): void {
        $attempt = $this->open_attempt();
        $now = $this->start + 20 * MINSECS;
        $this->listening($now);
        $client = $this->service(['exs_1' => 1000]);
        $client->method('session_abandoned')->willThrowException(new \moodle_exception('apierror', 'quizaccess_qawana'));
        $this->expectOutputRegex('/attempt ' . $attempt->id . '/');
        $this->assertSame(1, abandoned::run($client, $now));
        $this->assertSame(quiz_attempt::FINISHED, $this->attempt($attempt->id)->state);
    }
}
