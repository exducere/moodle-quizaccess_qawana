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
        // Each question name appears once: the branches do not take it from their question.
        $this->assertSame(1, substr_count($text, get_string('incidentquestion', 'quizaccess_qawana', 1)));
    }

    public function test_view_without_events(): void {
        $this->assertSame([], (new timeline_view(5, 0, false))->export([], null)['items']);
    }
}
