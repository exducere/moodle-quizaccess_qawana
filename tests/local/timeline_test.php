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
 * Tests for the attempt timeline: steps before the exam and one group per question.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\timeline
 * @covers     \quizaccess_qawana\local\timeline_view
 */
final class timeline_test extends \advanced_testcase {
    /**
     * Row like those of report::timeline().
     *
     * @param string $type
     * @param int $time
     * @param array $details
     * @param array $extra
     * @return \stdClass
     */
    private function ev(string $type, int $time, array $details = [], array $extra = []): \stdClass {
        return (object) ($extra + ['session_id' => 'exs_1', 'type' => $type, 'severity' => 'low', 'occurred_at' => $time,
            'received_at' => $time, 'details' => json_decode(json_encode((object) $details)), 'status' => null, 'matched' => null,
            'note' => null, 'incident' => false, 'camera' => null, 'screen' => null, 'highlight' => null, 'captures' => [],
            'pending' => false, 'missing' => false]);
    }

    /**
     * Pending card of the equipment check or the verification photo.
     *
     * @param int $time
     * @param string $card
     * @param string $step
     * @param string $reason
     * @return \stdClass
     */
    private function pending(int $time, string $card, string $step = 'media', string $reason = 'not_confirmed'): \stdClass {
        return $this->ev('equipment_pending', $time, ['step' => $step, 'card' => $card, 'reason' => $reason]);
    }

    /**
     * The timeline shows the warning window the student saw, or says why there is no image.
     */
    public function test_warning_window(): void {
        $this->resetAfterTest();
        $inc = ['incident' => true, 'severity' => 'medium', 'camera' => 'evd_c'];
        $q = ['question' => 1];
        $view = new timeline_view(5, 9, true);
        $text = json_encode($view->export([
            $this->ev('gaze_away', 100, $q + ['warning' => ['shown' => true]], $inc + ['warning' => 'evd_w']),
            $this->ev('gaze_away', 200, $q + ['warning' => ['shown' => false, 'reason' => 'repeat']], $inc),
            $this->ev('gaze_away', 300, $q + ['warning' => ['shown' => true], 'evidence_missing' => ['warning' => 'x']], $inc),
            $this->ev('gaze_away', 400, $q + ['warning' => ['shown' => false, 'reason' => 'closed']], $inc),
            $this->ev('gaze_away', 500, $q, $inc),
        ], 90));
        $this->assertStringContainsString('evd_w', $text);
        foreach (['', 'repeat', 'missing', 'closed'] as $key) {
            $this->assertSame(1, substr_count($text, json_encode(get_string('timelinewarning' . $key, 'quizaccess_qawana'))), $key);
        }
    }

    public function test_group_by_question(): void {
        $face = $this->ev('face_covered', 125, ['context' => ['question' => 2]], ['incident' => true, 'severity' => 'high']);
        $g = timeline::group([
            $this->ev('instructions_accepted', 90),
            $this->ev('recording_started', 100),
            $this->ev('answer_snapshot', 110, ['question' => 1, 'reason' => 'answer'], ['captures' => ['a']]),
            $this->ev('answer_snapshot', 112, ['question' => 1, 'reason' => 'leave'], ['captures' => ['b']]),
            $this->ev('answers_synced', 115, ['questions' => [['question' => 1, 'answered' => true]]]),
            $face,
            $this->ev('talking', 127),
            $this->ev('answer_snapshot', 130, ['question' => 1, 'reason' => 'answer'], ['captures' => ['c']]),
            $this->ev('answer_snapshot', 140, ['question' => 1, 'reason' => 'submit'], ['captures' => ['d']]),
            $this->ev('attempt_submitted', 141, ['unanswered' => [2]]),
            $this->ev('admin_review', 200),
        ]);
        $this->assertSame(['instructions_accepted'], array_column($g->before, 'type'));
        $this->assertSame(100, $g->start->time);
        $this->assertTrue($g->start->recording);
        $this->assertSame([1, 2], array_column($g->questions, 'n'));
        // One answer per visit, with its captures, and the return in between.
        $this->assertSame(['answer', 'return', 'answer'], array_column($g->questions[0]->items, 'kind'));
        $this->assertCount(2, $g->questions[0]->items[0]->captures);
        $this->assertSame(115, $g->questions[0]->items[0]->time);
        $this->assertTrue($g->questions[0]->answered);
        // An event without a question goes to the one on screen; the submission says it was left unanswered.
        $this->assertSame(['face_covered', 'talking'], array_map(fn($i) => $i->event->type, $g->questions[1]->items));
        $this->assertFalse($g->questions[1]->answered);
        $this->assertSame(['answer_snapshot', 'attempt_submitted', 'admin_review'], array_column($g->end, 'type'));
    }

    public function test_group_edge_cases(): void {
        $this->assertNull(timeline::group([$this->ev('equipment_check', 1), $this->ev('student_exit', 2)])->start);
        // Older apps: only slots, corrected with the number that another event shows for the same slot.
        $g = timeline::group([
            $this->ev('answers_synced', 10, ['slots' => [3, 2]]),
            $this->ev('answer_snapshot', 11, ['slot' => 3, 'question' => 2]),
        ]);
        $this->assertFalse($g->start->recording);
        $this->assertSame([2], array_column($g->questions, 'n'));
    }

    public function test_steps(): void {
        $steps = timeline::steps([
            $this->pending(1, 'speakers'),
            $this->pending(2, 'camera'),
            $this->ev('equipment_check', 3),
            $this->pending(4, 'background', 'photo', 'objects'),
            $this->ev('biometric_check', 5, [], ['matched' => false]),
            $this->ev('biometric_check', 6, [], ['matched' => true]),
            $this->ev('equipment_changed', 7),
            $this->pending(8, 'camera'),
        ]);
        $this->assertSame(['equipment', 'identity', null, 'equipment'], array_column($steps, 'step'));
        $this->assertCount(2, $steps[0]->warnings);
        $this->assertNotNull($steps[0]->done);
        $this->assertCount(2, $steps[1]->warnings);
        $this->assertNull($steps[3]->done);
    }

    public function test_profile_step(): void {
        $confirmed = fn(int $time, array $details = []) => $this->ev('exam_info_confirmed', $time, $details);
        $names = fn(array $steps) => array_map(fn($s) => $s->profile ?? $s->event->type, $steps);
        // Under the confirmation, and again only if it changed.
        $lab = ['policy' => ['profile' => 'lab']];
        $steps = timeline::steps([$confirmed(1, $lab), $confirmed(2, $lab), $confirmed(3, ['policy' => ['profile' => 'strict']])]);
        $this->assertSame(
            ['exam_info_confirmed', 'lab', 'exam_info_confirmed', 'exam_info_confirmed', 'strict'],
            $names($steps)
        );
        // Without it in the confirmation, the one in the recording; older apps send none.
        $recording = $this->ev('recording_started', 5, ['policy' => ['profile' => 'monitor']]);
        $steps = timeline::steps([$confirmed(1)], [$confirmed(1), $recording]);
        $this->assertSame(['exam_info_confirmed', 'monitor'], $names($steps));
        $this->assertSame(['exam_info_confirmed'], $names(timeline::steps([$confirmed(1)], [$confirmed(1)])));
        // A profile this version does not know is left out.
        $view = new timeline_view(5, 9, false);
        $data = $view->export([$confirmed(1, ['policy' => ['profile' => 'other']])], null);
        $this->assertCount(1, $data['items'][1]['steps']['branches']);
    }

    public function test_review_of_the_dashboard(): void {
        global $OUTPUT, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/');
        $event = fn($review) => $this->ev(
            'scene_change',
            1110,
            ['question' => 7],
            ['incident' => true, 'severity' => 'medium', 'camera' => 'evd_c', 'review' => json_decode(json_encode($review))]
        );
        $html = fn($review) => $OUTPUT->render_from_template(
            'quizaccess_qawana/timeline',
            (new timeline_view(5, 9, false))->export([$event($review)], null)
        );
        $marks = [['kind' => 'person', 'box' => [0.8, 0.8, 0.1, 0.2]], ['kind' => 'phone', 'box' => null], ['kind' => 'x']];
        $out = $html(['verdict' => 'correct', 'marks' => $marks, 'note' => '**Somebody** <behind>', 'at' => 2000]);
        $this->assertStringContainsString('style="left:80.0%;top:80.0%;width:10.0%;height:20.0%"', $out);
        $this->assertStringContainsString('Somebody &lt;behind&gt;', $out);
        $this->assertStringContainsString('another person, phone', $out);
        $this->assertSame(1, substr_count($out, 'qawana-timeline-markedphoto'));
        // Without boxes there is no second photo, and an unknown verdict is left out.
        $this->assertStringNotContainsString('markedphoto', $html(['verdict' => 'other', 'marks' => [], 'note' => 'x', 'at' => 1]));
        $this->assertStringNotContainsString('qawana-timeline-review', $html(['verdict' => 'new']));
        $this->assertStringNotContainsString('qawana-timeline-review', $html(null));
    }

    public function test_view(): void {
        global $OUTPUT, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/');
        $boxes = [['kind' => 'object', 'name' => 'cell phone', 'score' => 0.62]];
        $data = (new timeline_view(5, 9, true))->export([
            $this->ev('instructions_accepted', 1000, ['format' => 'video']),
            $this->pending(1010, 'camera'),
            $this->ev('equipment_check', 1020),
            $this->ev('glasses_declared', 1030, ['glasses' => false, 'label' => 'Text sent by the app']),
            $this->ev('exam_info_confirmed', 1040, ['policy' => ['profile' => 'open_book']]),
            $this->ev('recording_started', 1100),
            $this->ev(
                'forbidden_object',
                1110,
                ['question' => 1, 'highlight' => ['boxes' => $boxes]],
                ['incident' => true, 'severity' => 'high', 'camera' => 'evd_c', 'highlight' => 'evd_h']
            ),
            $this->ev('answer_snapshot', 1120, ['question' => 2, 'reason' => 'answer'], ['captures' => ['evd_1']]),
            $this->ev('answer_snapshot', 1121, ['question' => 2, 'reason' => 'leave'], ['captures' => ['evd_2']]),
            $this->ev('attempt_submitted', 1130),
        ], 900);
        $this->assertTrue($data['canfilter']);
        $this->assertSame(userdate(900, get_string('strftimetime24', 'core_langconfig')), $data['items'][0]['milestone']['time']);

        $html = $OUTPUT->render_from_template('quizaccess_qawana/timeline', $data);
        $text = preg_replace('/\s+/', ' ', strip_tags($html));
        foreach (
            ['timelineopened', 'timelinevideo', 'timelinecompleted', 'event_glasses_no', 'timelineexamstarted',
                'timelineearlierone', 'event_attempt_submitted'] as $key
        ) {
            $this->assertStringContainsString(get_string($key, 'quizaccess_qawana'), $text, $key);
        }
        $this->assertStringContainsString('Camera: ' . get_string('pendingreason_not_confirmed', 'quizaccess_qawana'), $text);
        $this->assertStringContainsString(get_string('timelinehighlight', 'quizaccess_qawana') . ': cell phone 0.62', $text);
        $this->assertStringContainsString('id=evd_h', $html);
        $profile = get_string('timelineprofile', 'quizaccess_qawana', get_string('policy_profile_open_book', 'quizaccess_qawana'));
        $this->assertStringContainsString($profile, $text);
        // Each question name appears once: the branches do not take it from their question.
        $this->assertSame(1, substr_count($text, get_string('incidentquestion', 'quizaccess_qawana', 1)));
    }

    public function test_minute_only_with_the_video_kept(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $quizobj = \mod_quiz\quiz_settings::create($quiz->id);
        $kept = function (array $reps) use ($quizobj): bool {
            \cache::make('quizaccess_qawana', 'sessionreport')->purge();
            $client = $this->createMock(api_client::class);
            $client->method('get_report')->willReturnCallback(fn($id) => json_decode(json_encode(
                $reps[$id] + ['session_id' => $id, 'quiz_id' => $quizobj->get_quizid(), 'evidence' => []]
            )));
            $sessions = array_map(fn($id) => (object) ['session_id' => $id], array_keys($reps));
            return (new report($quizobj, $client))->exam_recording($sessions);
        };
        $started = fn(int $time, array $details) => ['events' => [
            ['type' => 'recording_started', 'severity' => 'low', 'occurred_at' => $time, 'details' => $details],
        ]];
        $cloud = ['cloud' => true, 'recording_id' => 'r1'];
        // The service says it, for any session of the attempt.
        $this->assertTrue($kept(['s1' => ['exam_recording' => false], 's2' => ['exam_recording' => true]]));
        $this->assertFalse($kept(['s1' => $started(time(), $cloud) + ['exam_recording' => false]]));
        // An older service does not: what the app said, within the days it is kept.
        $this->assertTrue($kept(['s1' => $started(time() - DAYSECS, $cloud)]));
        $this->assertFalse($kept(['s1' => $started(time() - 31 * DAYSECS, $cloud)]));
        $this->assertFalse($kept(['s1' => $started(time(), ['attempt_id' => 3])]));

        $events = [
            $this->ev('recording_started', 100),
            $this->ev('liveness_challenge', 120, ['question' => 1, 'video_offset_ms' => 61000]),
        ];
        $minute = get_string('timelinevideoat', 'quizaccess_qawana', '1:01');
        $with = json_encode((new timeline_view(5, 9, true, false, true))->export($events, null), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString($minute, $with);
        $this->assertStringContainsString('recording.php', $with);
        $without = json_encode((new timeline_view(5, 9, true))->export($events, null), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString($minute, $without);
        $this->assertStringNotContainsString('recording.php', $without);
    }

    public function test_audio_of_an_incident(): void {
        global $OUTPUT, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/');
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $quizobj = \mod_quiz\quiz_settings::create($quiz->id);
        $talking = ['type' => 'talking', 'severity' => 'medium', 'details' => ['context' => ['question' => 2]]];
        $heard = fn(int $time, int $offset) => ['type' => 'talking', 'occurred_at' => $time, 'offset_ms' => $offset];
        $rep = json_decode(json_encode(['session_id' => 's1', 'quiz_id' => $quizobj->get_quizid(), 'evidence' => [], 'events' => [
            ['type' => 'recording_started', 'severity' => 'low', 'occurred_at' => 100],
            $talking + ['occurred_at' => 130, 'transcript' => ['text' => 'Dime la <b>cinco</b>', 'confidence' => -0.2]],
            $talking + ['occurred_at' => 160],
            $talking + ['occurred_at' => 200],
        ], 'audio' => [
            ['evidence_id' => 'evd_a', 'uploaded' => true, 'question' => 2, 'part' => null, 'duration_ms' => 65400,
                'incidents' => [$heard(130, 20900), $heard(160, 3000)],
                'notices' => [['offset_ms' => 40000, 'duration_ms' => 0], ['offset_ms' => 21200, 'duration_ms' => 3000]]],
            ['evidence_id' => null, 'uploaded' => false, 'question' => 2, 'part' => 2, 'duration_ms' => 9000,
                'incidents' => [$heard(160, 1000)]],
        ]]));
        $client = $this->createMock(api_client::class);
        $client->method('get_report')->willReturn($rep);
        $events = (new report($quizobj, $client))->timeline([(object) ['session_id' => 's1']]);
        $this->assertSame([0, 1, 2, 0], array_map(fn($e) => count($e->audio), $events));

        $data = (new timeline_view(5, 9, false))->export($events, null);
        $branches = end($data['items'])['question']['branches'];
        [$one] = $branches[0]['event']['audios'];
        $this->assertSame(
            ['1:05 · ' . get_string('timelineaudioat', 'quizaccess_qawana', '0:20'), 15, true],
            [$one['detail'], $one['from'], $one['whole']]
        );
        [$near, $part] = $branches[1]['event']['audios'];
        $this->assertSame([0, true], [$near['from'], $near['whole']]);
        $this->assertFalse($part['url']);
        // Listening stops before the voice notice of Qawana, which is shown apart.
        $this->assertSame([21200, 21200, false], [$one['until'], $near['until'], $part['until']]);
        $this->assertSame(get_string('timelineaudionotice', 'quizaccess_qawana', '0:21–0:24'), $one['notices']['label']);
        $this->assertSame([['left:32.4%;width:4.6%'], 'left:32.0%'], [$one['notices']['marks'], $one['notices']['at']]);
        $this->assertFalse($part['notices']);

        $html = $OUTPUT->render_from_template('quizaccess_qawana/timeline', $data);
        $this->assertSame(2, substr_count($html, 'id=evd_a'));
        // What was heard, escaped, only where the service sent it.
        $this->assertSame(1, substr_count($html, 'Dime la &lt;b&gt;cinco&lt;/b&gt;'));
        $this->assertSame(1, substr_count($html, 'qawana-timeline-transcript'));
        $this->assertSame(1, substr_count($html, get_string('timelineaudiopending', 'quizaccess_qawana')));
        $this->assertSame(2, substr_count($html, get_string('timelineaudiostart', 'quizaccess_qawana')));
        $this->assertSame(2, substr_count($html, 'data-qawana-until="21200"'));
        $this->assertStringNotContainsString('ignorable', $html); // The example of the template stays out of the page.
    }

    public function test_view_without_events(): void {
        $this->assertSame([], (new timeline_view(5, 0, false))->export([], null)['items']);
    }
}
