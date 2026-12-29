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
 * Splits the events of an attempt for the timeline, as in the Qawana dashboard: the steps before the
 * exam, one group per question with everything that happened in it, and the submission.
 *
 * It only orders the events; it does not decide whether they are incidents.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class timeline {
    /** @var string[] They close the exam: they go at the end even if sent with the question that was on screen. */
    const CLOSING = ['attempt_submitted', 'exam_abandoned', 'exam_terminated', 'exam_inactive', 'student_exit'];

    /** @var string[] Sent by the service or the phone, not by the exam: they never belong to a question. */
    const FOREIGN = ['admin_review', 'biometric_review', 'biometric_enrollment', 'environment_photos'];

    /**
     * Positive integer or null.
     *
     * @param mixed $n
     * @return int|null
     */
    private static function number($n): ?int {
        return is_int($n) && $n > 0 ? $n : null;
    }

    /**
     * Question that was on screen when the event happened, if the app said so.
     *
     * @param \stdClass $event
     * @return int|null
     */
    public static function on_screen(\stdClass $event): ?int {
        return self::number($event->details->context->question ?? null) ?? self::number($event->details->question ?? null);
    }

    /**
     * Shown number of each slot. Older apps only send slots when syncing, which is not the shown number
     * when the quiz has description items: it is corrected with what the other events say.
     *
     * @param \stdClass[] $events
     * @return int[] slot => question number
     */
    private static function numbers_by_slot(array $events): array {
        $out = [];
        foreach ($events as $e) {
            $all = is_array($e->details->questions ?? null) ? $e->details->questions : [];
            foreach (array_merge([$e->details], $all) as $q) {
                if (self::number($q->slot ?? null) && self::number($q->question ?? null)) {
                    $out[$q->slot] = $q->question;
                }
            }
        }
        return $out;
    }

    /**
     * Questions of an answers_synced event.
     *
     * @param \stdClass $event
     * @param int[] $byslot
     * @return \stdClass[] question, answered and flagged (if known)
     */
    private static function synced(\stdClass $event, array $byslot): array {
        $d = $event->details;
        if (is_array($d->questions ?? null)) {
            $questions = $d->questions;
        } else {
            $slots = (array) ($d->slots ?? []);
            sort($slots);
            $questions = array_map(fn($slot) => (object) ['question' => $byslot[$slot] ?? $slot], $slots);
        }
        return array_values(array_filter($questions, fn($q) => self::number($q->question ?? null) !== null));
    }

    /**
     * Splits the events, already in time order.
     *
     * Each item of a question is an object with kind "event" (event), "return" (time) or "answer" (time,
     * captures, synced, answered): one answer per visit to the question, at the time of the last change.
     *
     * @param \stdClass[] $events rows from report::timeline()
     * @return \stdClass before (events), start (time and recording, or null if the questions were never reached),
     *     loose (events after the start and before the first known question), questions (n, since, items,
     *     answered, flagged) in the order they were seen, end (events)
     */
    public static function group(array $events): \stdClass {
        $byslot = self::numbers_by_slot($events);
        $recording = $first = null;
        foreach ($events as $e) {
            if (!$recording && $e->type === 'recording_started') {
                $recording = $e;
            }
            if (
                !$first && !in_array($e->type, self::CLOSING, true) && !in_array($e->type, self::FOREIGN, true)
                    && (self::on_screen($e) || in_array($e->type, ['answers_synced', 'answer_snapshot'], true))
            ) {
                $first = $e;
            }
        }
        // Without internet the recording may start late: the first thing that happened in the exam rules.
        if ($recording && $first && $recording->occurred_at > $first->occurred_at) {
            $recording = null;
        }
        $begin = $recording ?? $first;

        $out = (object) [
            'before' => [],
            'start' => $begin ? (object) ['time' => $begin->occurred_at, 'recording' => $recording !== null] : null,
            'loose' => [],
            'questions' => [],
            'end' => [],
        ];
        $current = null;
        $started = $closed = false;

        $question = function (int $n, int $time) use ($out): \stdClass {
            return $out->questions[$n] ??= (object) ['n' => $n, 'since' => $time, 'items' => [], 'answered' => null,
                'flagged' => false, 'answer' => null];
        };
        // The student is in question n: if they came from another one and had been here, they returned.
        $visit = function (int $n, int $time) use ($out, $question, &$current): \stdClass {
            $new = !isset($out->questions[$n]);
            $q = $question($n, $time);
            if ($current !== $n) {
                if (!$new && $current !== null) {
                    $q->items[] = (object) ['kind' => 'return', 'time' => $time];
                    $q->answer = null;
                }
                $current = $n;
            }
            return $q;
        };
        $answer = function (\stdClass $q, int $time): \stdClass {
            if ($q->answer) {
                $q->items = array_values(array_filter($q->items, fn($i) => $i !== $q->answer));
            } else {
                $q->answer = (object) ['kind' => 'answer', 'time' => $time, 'captures' => [], 'synced' => false,
                    'answered' => null];
            }
            $q->answer->time = $time;
            $q->items[] = $q->answer;
            return $q->answer;
        };
        $incurrent = function (\stdClass $e) use ($out, &$current): void {
            if ($current !== null && isset($out->questions[$current])) {
                $out->questions[$current]->items[] = (object) ['kind' => 'event', 'event' => $e];
            } else {
                $out->loose[] = $e;
            }
        };

        foreach ($events as $e) {
            $time = $e->occurred_at;
            if ($e === $recording || $e === $first) {
                $started = true;
            }
            if ($e === $recording) {
                continue;
            }
            $closing = in_array($e->type, self::CLOSING, true);
            if ($closing || in_array($e->type, self::FOREIGN, true)) {
                if ($started) {
                    $out->end[] = $e;
                    $closed = $closed || $closing;
                } else {
                    $out->before[] = $e;
                }
                continue;
            }
            if ($e->type === 'answers_synced') {
                $synced = self::synced($e, $byslot);
                // It may arrive when the student is already in another question: it does not change the current one.
                if ($current === null && $synced) {
                    $current = $synced[0]->question;
                }
                foreach ($synced as $s) {
                    $q = $question($s->question, $time);
                    $a = $answer($q, $time);
                    $a->synced = true;
                    if (isset($s->answered)) {
                        $q->answered = $a->answered = (bool) $s->answered;
                    }
                    $q->flagged = !empty($s->flagged);
                }
                if (!$synced) {
                    $incurrent($e);
                }
                continue;
            }
            $n = self::on_screen($e);
            if ($e->type === 'answer_snapshot') {
                // The one taken on submit shows the summary of the attempt, not a question.
                if (($e->details->reason ?? '') === 'submit' || !$n) {
                    $out->end[] = $e;
                } else {
                    $answer($visit($n, $time), $time)->captures[] = $e;
                }
                continue;
            }
            if ($n) {
                $visit($n, $time)->items[] = (object) ['kind' => 'event', 'event' => $e];
            } else if (!$started) {
                $out->before[] = $e;
            } else if ($closed) {
                $out->end[] = $e;
            } else {
                $incurrent($e);
            }
        }

        // The submission says which ones were left unanswered: it is worth more than the last sync.
        $unanswered = null;
        foreach ($events as $e) {
            if ($e->type === 'attempt_submitted' && is_array($e->details->unanswered ?? null)) {
                $unanswered = $e->details->unanswered;
            }
        }
        foreach ($out->questions as $q) {
            unset($q->answer);
            if ($unanswered === null) {
                continue;
            }
            if (in_array($q->n, $unanswered)) {
                $q->answered = false;
            } else if ($q->answered === null && array_filter($q->items, fn($i) => $i->kind === 'answer')) {
                $q->answered = true;
            }
        }
        $out->questions = array_values($out->questions);
        return $out;
    }

    /**
     * Step before the exam an event belongs to: equipment, identity or none.
     *
     * @param \stdClass $event
     * @return string|null
     */
    private static function step_of(\stdClass $event): ?string {
        if ($event->type === 'equipment_check') {
            return 'equipment';
        }
        if ($event->type === 'equipment_pending') {
            return ($event->details->step ?? '') === 'photo' ? 'identity' : 'equipment';
        }
        return in_array($event->type, ['biometric_check', 'biometric_verification'], true) ? 'identity' : null;
    }

    /**
     * Steps before the exam, each one only once with its warnings inside: the app sends a "pending" event
     * for everything that holds back the equipment check or the verification photo, and another when done.
     * If it is repeated after being completed (the equipment changed, for example), it is a new step.
     *
     * The Qawana profile goes under the confirmation of the exam details, and again only if it changed.
     *
     * @param \stdClass[] $events the "before" events of {@see group()}
     * @param \stdClass[] $all every event of the attempt, to find the profile if the confirmation does not have it
     * @return \stdClass[] event (other events), step, time, warnings (events) and done (event or null), or
     *     step "profile", time and profile
     */
    public static function steps(array $events, array $all = []): array {
        $out = $open = [];
        $profile = null;
        $addprofile = function (\stdClass $e) use (&$out, &$profile): void {
            $new = $e->details->policy->profile ?? null;
            if (is_string($new) && $new !== $profile) {
                $profile = $new;
                $out[] = (object) ['step' => 'profile', 'time' => $e->occurred_at, 'profile' => $new];
            }
        };
        foreach ($events as $e) {
            $step = self::step_of($e);
            if ($step === null) {
                $out[] = (object) ['step' => null, 'event' => $e];
                if ($e->type === 'exam_info_confirmed') {
                    $addprofile($e);
                }
                continue;
            }
            if (empty($open[$step])) {
                $open[$step] = (object) ['step' => $step, 'time' => $e->occurred_at, 'warnings' => [], 'done' => null];
                $out[] = $open[$step];
            }
            if ($e->type !== 'equipment_pending' && ($e->matched ?? true) !== false) {
                $open[$step]->done = $e;
                $open[$step] = null;
            } else {
                $open[$step]->warnings[] = $e;
            }
        }
        foreach ($all as $e) {
            if ($profile !== null) {
                break;
            }
            $addprofile($e);
        }
        return $out;
    }
}
