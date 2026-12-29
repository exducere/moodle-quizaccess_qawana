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
 * Template data of the attempt timeline (templates/timeline.mustache), as in the Qawana dashboard.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class timeline_view {
    /** @var string[] SVG paths (24x24, line) of the timeline: milestones, steps and what each check reviews. */
    const PATHS = [
        'start' => 'M8 5.5v13l10.5-6.5z',
        'done' => 'M5 12.5 10 17l9-10',
        'return' => 'M9 5 4.5 9.5 9 14M5 9.5h9a5 5 0 0 1 0 10h-3',
        'alert' => 'M12 5v8.5M12 18.5v.1',
        'liveness' => 'M12 11.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM5 19.5a7 7 0 0 1 14 0',
        'event' => 'M12 12v.1',
        'qawana' => 'M12 19.5a7.5 7.5 0 1 0 0-15 7.5 7.5 0 0 0 0 15zM14.5 14.5l5 5',
        'video' => 'M3 5h18v14H3zM10 9l5 3-5 3z',
        'cards' => 'M8 4h12v12H8zM4 8v12h12M11 8h6M11 12h4',
        'phone' => 'M7 2h10v20H7zM11 18h2',
        'photos' => 'M3 8h4l2-3h6l2 3h4v11H3zM12 16.5a3.3 3.3 0 1 0 0-6.6 3.3 3.3 0 0 0 0 6.6z',
        'equipment' => 'M4 5h16v10H4zM2 19h20',
        'glasses' => 'M6.5 16.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM17.5 16.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM10 12.3c1.2-1 '
            . '2.8-1 4 0',
        'noglasses' => 'M6.5 16.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM17.5 16.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM10 12.3c1.2'
            . '-1 2.8-1 4 0M4 21 20 4',
        'identity' => 'M10 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM3 20a7 7 0 0 1 10.5-6M14.5 18l2.5 2.5 4.5-5',
        'details' => 'M6 4.5h12V21H6zM9.5 3h5v3h-5zM9 13.5l2.2 2.2L15 11.5',
        'exit' => 'M13 4H5v16h8M10 12h11M17 8l4 4-4 4',
        'microphone' => 'M12 14a3 3 0 0 0 3-3V6a3 3 0 0 0-6 0v5a3 3 0 0 0 3 3zM6 11a6 6 0 0 0 12 0M12 17v4',
        'speakers' => 'M4 9v6h4l5 4V5L8 9zM16.5 9a4 4 0 0 1 0 6M19 6.5a8 8 0 0 1 0 11',
        'camera' => 'M22 8l-6 4 6 4zM2 6h14v12H2z',
        'network' => 'M2 9a15 15 0 0 1 20 0M5.5 13a10 10 0 0 1 13 0M9 16.8a5 5 0 0 1 6 0M12 20v.1',
        'battery' => 'M3 8h15v8H3zM21 11v2M6.5 11v2',
        'apps' => 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z',
        'performance' => 'M4 18a9.5 9.5 0 1 1 16 0M12 14l4-5',
        'displays' => 'M3 4h18v12H3zM8 21h8M12 16v5',
        'input_permission' => 'M2 7h20v11H2zM6 11h.1M10 11h.1M14 11h.1M18 11h.1M8 14.5h8',
        'environment' => 'M4 4h16v7H4zM4 13h16v7H4zM7.5 7.5h.1M7.5 16.5h.1',
        'continue' => 'M5 12.5 10 17l9-10',
        'framing' => 'M4 8V4h4M16 4h4v4M20 16v4h-4M8 20H4v-4',
        'front' => 'M12 11.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM5 19.5a7 7 0 0 1 14 0',
        'light' => 'M12 17a5 5 0 1 0 0-10 5 5 0 0 0 0 10zM12 1.5v2M12 20.5v2M1.5 12h2M20.5 12h2M4.6 4.6 6 6M18 18l1.4 1.4M4.6 19.4 '
            . '6 18M18 6l1.4-1.4',
        'clothes' => 'M8.5 4 3 7l2 4 2-1v10h10V10l2 1 2-4-5.5-3a3.6 3.6 0 0 1-7 0z',
        'background' => 'M3 5h18v14H3zM3 16l5-5 4 4 3-3 6 5',
    ];

    /** @var string[] Icon of each event before the exam that is not an incident. */
    const STEP_ICONS = [
        'biometric_enrollment' => 'phone', 'biometric_review' => 'identity', 'environment_photos' => 'photos',
        'exam_info_confirmed' => 'details', 'student_exit' => 'exit', 'exam_abandoned' => 'exit',
        'exam_inactive' => 'exit', 'exam_terminated' => 'exit',
    ];

    /** @var array Keys of a branch that may be missing: the template would take them from the question. */
    const BRANCH = ['title' => false, 'status' => false, 'lines' => [], 'haslines' => false, 'event' => false];

    /** @var array An event without the "Ignore incident" button. */
    const NOT_IGNORABLE = ['anchor' => false, 'ignorable' => false, 'ignored' => false];

    /** @var int */
    private int $cmid;

    /** @var int */
    private int $attemptid;

    /** @var bool */
    private bool $canviewrecording;

    /** @var bool */
    private bool $canignore;

    /**
     * Constructor.
     *
     * @param int $cmid
     * @param int $attemptid 0 if the session has no attempt
     * @param bool $canviewrecording link each incident to its minute in the exam recording
     * @param bool $canignore show "Ignore incident" in each incident
     */
    public function __construct(int $cmid, int $attemptid, bool $canviewrecording, bool $canignore = false) {
        $this->cmid = $cmid;
        $this->attemptid = $attemptid;
        $this->canviewrecording = $canviewrecording;
        $this->canignore = $canignore;
    }

    /**
     * Template data.
     *
     * @param \stdClass[] $events rows from report::timeline()
     * @param int|null $openedat when Qawana was opened
     * @return array items, hasquestions, canfilter, filterlabel
     */
    public function export(array $events, ?int $openedat): array {
        if (!$events) {
            return ['items' => [], 'hasquestions' => false, 'canfilter' => false];
        }
        $groups = timeline::group($events);
        $items = [$this->milestone($openedat ?? $events[0]->occurred_at, 'qawana', self::str('timelineopened'))];
        if ($groups->before) {
            $items[] = ['steps' => ['branches' => array_map([$this, 'step'], timeline::steps($groups->before))]];
        }
        if ($groups->start) {
            $items[] = $this->milestone(
                $groups->start->time,
                'start',
                self::str('timelineexamstarted'),
                $groups->start->recording ? '(' . self::str('event_recording_started') . ')' : null
            );
        }
        foreach ($groups->loose as $e) {
            $items[] = ['row' => $this->event($e)];
        }
        $flagged = 0;
        foreach ($groups->questions as $q) {
            $data = $this->question($q);
            $flagged += $data['hasincidents'] ? 1 : 0;
            $items[] = ['question' => $data];
        }
        foreach ($groups->end as $e) {
            if ($e->type === 'attempt_submitted') {
                $items[] = $this->milestone($e->occurred_at, 'done', ui::event_name($e), null, $this->event($e));
            } else {
                $items[] = ['row' => $this->event($e)];
            }
        }
        return [
            'items' => $items,
            'hasquestions' => !empty($groups->questions),
            'canfilter' => $flagged > 0 && $flagged < count($groups->questions),
            'filterlabel' => self::str('timelinefilterincidents', $flagged),
        ];
    }

    /**
     * Plugin string.
     *
     * @param string $key
     * @param mixed $a
     * @return string
     */
    private static function str(string $key, $a = null): string {
        return get_string($key, 'quizaccess_qawana', $a);
    }

    /**
     * Inline SVG icon (decorative).
     *
     * @param string $name
     * @return string
     */
    public static function icon(string $name): string {
        $name = isset(self::PATHS[$name]) ? $name : 'event';
        $width = $name === 'event' ? 7 : 2.4;
        return '<svg viewBox="0 0 24 24" fill="' . ($name === 'start' ? 'currentColor' : 'none') . '" stroke="currentColor" '
            . 'stroke-width="' . $width . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
            . '<path d="' . self::PATHS[$name] . '"/></svg>';
    }

    /**
     * Hour and full date of a moment.
     *
     * @param int $time
     * @return array time, fulltime
     */
    private static function times(int $time): array {
        return [
            'time' => userdate($time, get_string('strftimetime24', 'core_langconfig')),
            'fulltime' => userdate($time, get_string('strftimedatetimeaccurate', 'core_langconfig')),
        ];
    }

    /**
     * Main milestone: Qawana started, exam started, exam submitted.
     *
     * @param int $time
     * @param string $icon
     * @param string $title
     * @param string|null $extra
     * @param array|null $event event data, for its notes and photos
     * @return array
     */
    private function milestone(int $time, string $icon, string $title, ?string $extra = null, ?array $event = null): array {
        $data = ['icon' => self::icon($icon), 'title' => $title, 'extra' => $extra ?? false, 'event' => false] + self::times($time);
        if ($event) {
            $event['name'] = false;
            $data['event'] = $event;
        }
        return ['milestone' => $data];
    }

    /**
     * Link to a capture.
     *
     * @param string $sessionid
     * @param string $evidenceid
     * @return string
     */
    private function evidence_url(string $sessionid, string $evidenceid): string {
        return (new \moodle_url('/mod/quiz/accessrule/qawana/evidence.php', ['cmid' => $this->cmid,
            'session' => $sessionid, 'id' => $evidenceid, 'attemptid' => $this->attemptid]))->out(false);
    }

    /**
     * "Ignore incident" button of an incident or, if it was already ignored, who did it and why.
     *
     * @param \stdClass $ev
     * @return array anchor, ignorable and ignored (data for the template, or false)
     */
    private function ignoring(\stdClass $ev): array {
        $ignored = ignored::describe($ev->resolved ?? null);
        $ignorable = $this->canignore && $ev->incident;
        if (!$ignored && !$ignorable) {
            return self::NOT_IGNORABLE;
        }
        $id = [$ev->session_id, $ev->type, $ev->occurred_at, $ev->ordinal ?? 0];
        return [
            'anchor' => 'qawana-event-' . substr(md5(implode(':', $id)), 0, 12),
            'ignorable' => $ignorable ? [
                'session' => $id[0],
                'type' => $id[1],
                'occurredat' => $id[2],
                'ordinal' => $id[3],
                'label' => ui::event_name($ev) . ' · ' . self::times($ev->occurred_at)['time'],
            ] : false,
            'ignored' => $ignored ?? false,
        ];
    }

    /**
     * Name, notes and photos of an event.
     *
     * @param \stdClass $ev
     * @param bool $inquestion already under its question: the number is not repeated
     * @return array
     */
    private function event(\stdClass $ev, bool $inquestion = false): array {
        $d = $ev->details;
        // Computer lab profile: recorded without interrupting the student (orange, not counted).
        $lab = !empty($d->lab);
        $level = $lab ? 'lab' : ui::event_level($ev->severity);
        if (ignored::describe($ev->resolved ?? null)) {
            $level = 'quiet';
        }
        $photos = [];
        if ($ev->camera) {
            $photos[] = ['url' => $this->evidence_url($ev->session_id, $ev->camera), 'label' => self::str('timelinecamera')];
        }
        if ($ev->screen) {
            $photos[] = ['url' => $this->evidence_url($ev->session_id, $ev->screen), 'label' => self::str('timelinescreen')];
        }
        if ($ev->highlight) {
            $marks = self::marks($d);
            $photos[] = ['url' => $this->evidence_url($ev->session_id, $ev->highlight),
                'label' => self::str('timelinehighlight') . ($marks === '' ? '' : ': ' . $marks)];
        }
        if ($ev->type === 'environment_photos') {
            foreach (['front', 'back', 'left', 'right'] as $side) {
                $photos[] = [
                    'label' => self::str('space_' . $side),
                    'url' => (new \moodle_url(
                        '/mod/quiz/accessrule/qawana/environment.php',
                        ['cmid' => $this->cmid, 'session' => $ev->session_id, 'side' => $side]
                    ))->out(false),
                    'space' => true,
                ];
            }
        }

        $notes = [];
        $context = $d->context ?? null;
        if (isset($context->question)) {
            $notes[] = implode(' · ', array_filter([
                $inquestion ? null : self::str('incidentquestion', (int) $context->question),
                ($context->app_focused ?? null) === false ? self::str('timelinenotfocused') : null,
            ]));
        }
        if ($ev->type === 'student_exit' && !empty($d->student_reason) && is_string($d->student_reason)) {
            // What the student wrote when leaving because the camera did not come back (escaped by the template).
            $notes[] = self::str('timelinestudentreason', $d->student_reason);
        } else if ($ev->note !== null) {
            $notes[] = $ev->note;
        } else if ($ev->type === 'incident_acknowledged' && !empty($d->label)) {
            $notes[] = (string) $d->label;
        }
        if ($ev->type === 'attempt_submitted' && !empty($d->unanswered) && is_array($d->unanswered)) {
            $notes[] = self::str('timelineunansweredlist', implode(', ', array_map('intval', $d->unanswered)));
        }
        if ($ev->type === 'exam_info_confirmed' && !empty($d->small_screen->width)) {
            $notes[] = self::str(
                'timelinesmallscreen',
                (int) $d->small_screen->width . '×' . (int) ($d->small_screen->height ?? 0)
            );
        }
        if ($ev->type === 'equipment_pending') {
            $notes = array_merge($notes, array_column(self::pending($ev), 'text'));
        }
        if ($lab) {
            $notes[] = self::str('timelinelab');
        } else if ($ev->incident && ($d->policy_action ?? null) === 'log') {
            $notes[] = self::str('policy_loggedonly');
        }

        // The app only sends it when the exam video is uploaded (Lab, Monitor only).
        $videoat = $videourl = false;
        if (isset($d->video_offset_ms) && is_numeric($d->video_offset_ms)) {
            $secs = max(0, (int) floor($d->video_offset_ms / 1000));
            $videoat = self::str('timelinevideoat', sprintf('%d:%02d', intdiv($secs, 60), $secs % 60));
            if ($this->canviewrecording && $this->attemptid) {
                $videourl = (new \moodle_url('/mod/quiz/accessrule/qawana/recording.php', [
                    'cmid' => $this->cmid, 'attemptid' => $this->attemptid, 'action' => 'view', 'source' => 'desktop',
                    'at' => $secs, 'sesskey' => sesskey(),
                ]))->out(false);
            }
        }
        if (($ev->incident || $lab || !empty($ev->resolved)) && $ev->pending) {
            $notes[] = self::str('evidencepending');
        }
        return self::times($ev->occurred_at) + [
            'name' => ui::event_name($ev),
            'level' => $level,
            'serious' => $level === 'serious',
            'notes' => array_values(array_filter($notes, fn($n) => $n !== '')),
            'videoat' => $videoat,
            'videourl' => $videourl,
            'photos' => $photos,
            'hasphotos' => !empty($photos),
        ] + $this->ignoring($ev) + $this->captures([$ev]);
    }

    /**
     * What the AI marked in the highlighted photo, e.g. "phone 0.62".
     *
     * @param \stdClass $d details of the event
     * @return string
     */
    private static function marks(\stdClass $d): string {
        $out = [];
        foreach ((array) ($d->highlight->boxes ?? []) as $box) {
            $kind = clean_param($box->kind ?? '', PARAM_ALPHANUMEXT);
            if (!empty($box->name) && is_string($box->name)) {
                $out[] = $box->name . (is_numeric($box->score ?? null) ? ' ' . format_float($box->score, 2) : '');
            } else if (get_string_manager()->string_exists('timelinemark_' . $kind, 'quizaccess_qawana')) {
                $out[] = self::str('timelinemark_' . $kind);
            }
        }
        return implode(', ', array_unique($out));
    }

    /**
     * Captures of what the student answered: the last one, and the previous ones to be opened.
     *
     * @param \stdClass[] $events answer_snapshot events
     * @return array capture (or false), earlier, earlierlabel, hasearlier
     */
    private function captures(array $events): array {
        $all = [];
        foreach ($events as $e) {
            $reason = (string) ($e->details->reason ?? '');
            $reason = in_array($reason, ['answer', 'leave', 'submit'], true) ? $reason : 'answer';
            foreach ($e->captures as $id) {
                $all[] = [
                    // Server time: it does not depend on the student's computer.
                    'caption' => self::str('backupreason_' . $reason) . ' · '
                        . userdate($e->received_at, get_string('strftimedatetimeaccurate', 'core_langconfig')),
                    'url' => $id ? $this->evidence_url($e->session_id, $id) : false,
                ];
            }
        }
        $last = array_pop($all);
        $n = count($all);
        return [
            'capture' => $last ?? false,
            'earlier' => $all,
            'hasearlier' => $n > 0,
            'earlierlabel' => $n === 1 ? self::str('timelineearlierone') : self::str('timelineearlier', $n),
        ];
    }

    /**
     * Step before the exam, with the warnings that held it back.
     *
     * @param \stdClass $step from timeline::steps()
     * @return array
     */
    private function step(\stdClass $step): array {
        if (!$step->step) {
            $e = $step->event;
            $data = $this->event($e);
            if ($e->incident) {
                $icon = 'alert';
            } else if ($e->type === 'instructions_accepted') {
                $video = ($e->details->format ?? '') === 'video';
                $icon = $video ? 'video' : 'cards';
                array_unshift($data['notes'], self::str($video ? 'timelinevideo' : 'timelinecards'));
            } else if ($e->type === 'glasses_declared') {
                $icon = ($e->details->glasses ?? true) ? 'glasses' : 'noglasses';
            } else {
                $icon = self::STEP_ICONS[$e->type] ?? 'event';
            }
            return ['icon' => self::icon($icon), 'tone' => $data['level'], 'event' => $data]
                + self::times($e->occurred_at) + self::BRANCH;
        }
        $lines = [];
        $nomatch = false;
        foreach ($step->warnings as $e) {
            $time = self::times($e->occurred_at)['time'];
            if ($e->type !== 'equipment_pending') {
                // Once ignored it no longer marks the step.
                $nomatch = $nomatch || empty($e->resolved);
                $lines[] = ['icon' => self::icon('alert'), 'text' => self::str('incident_identity_mismatch'), 'time' => $time]
                    + $this->ignoring($e);
                continue;
            }
            if (($e->details->phase ?? '') === 'exit') {
                $lines[] = ['icon' => self::icon('exit'), 'text' => ui::event_name($e), 'time' => $time]
                    + self::NOT_IGNORABLE;
            }
            foreach (self::pending($e) as $p) {
                $lines[] = ['icon' => self::icon($p['card']), 'text' => $p['text'], 'time' => $time] + self::NOT_IGNORABLE;
            }
        }
        $nomatch = $nomatch && !$step->done;
        $status = false;
        if ($step->step === 'equipment' && $step->done) {
            $status = ['class' => 'ok', 'text' => self::str('timelinecompleted')];
        } else if ($step->step === 'identity' && !empty($step->done->matched)) {
            $status = ['class' => 'ok', 'text' => self::str('timelineverified')];
        } else if ($nomatch) {
            $status = ['class' => 'bad', 'text' => self::str('timelinenomatch')];
        }
        return [
            'icon' => self::icon($step->step),
            'tone' => $nomatch ? 'serious' : 'info',
            'title' => self::str($step->step === 'equipment' ? 'event_equipment_check' : 'event_biometric_check'),
            'status' => $status,
            'lines' => $lines,
            'haslines' => !empty($lines),
        ] + self::times($step->time) + self::BRANCH;
    }

    /**
     * What held back the equipment check or the verification photo, with what was measured.
     *
     * @param \stdClass $event equipment_pending
     * @return array[] card, text
     */
    private static function pending(\stdClass $event): array {
        $d = $event->details;
        $things = !empty($d->pending) && is_array($d->pending) ? $d->pending
            : (!empty($d->card) ? [(object) ['card' => $d->card, 'reason' => $d->reason ?? '']] : []);
        $sm = get_string_manager();
        $name = fn(string $prefix, string $key) => $sm->string_exists($prefix . $key, 'quizaccess_qawana')
            ? self::str($prefix . $key) : str_replace('_', ' ', $key);
        $out = [];
        foreach ($things as $t) {
            $card = clean_param($t->card ?? '', PARAM_ALPHANUMEXT);
            $value = self::measured($card, $d);
            $reason = $name('pendingreason_', clean_param($t->reason ?? '', PARAM_ALPHANUMEXT));
            $out[] = ['card' => $card, 'text' => $name('pendingcard_', $card) . ': '
                . $reason . ($value === '' ? '' : ' (' . $value . ')')];
        }
        return $out;
    }

    /**
     * What was measured in a card of the equipment check.
     *
     * @param string $card
     * @param \stdClass $d details of the event
     * @return string empty if nothing was measured
     */
    private static function measured(string $card, \stdClass $d): string {
        $number = fn($n) => is_numeric($n) ? (string) (0 + $n) : '-';
        switch ($card) {
            case 'camera':
            case 'microphone':
                return is_string($d->$card->error ?? null) ? $d->$card->error : '';
            case 'network':
                return empty($d->network) ? '' : self::str('pendingnetwork', (object) [
                    'down' => $number($d->network->download_mbps ?? null),
                    'up' => $number($d->network->upload_mbps ?? null),
                    'latency' => $number($d->network->latency_ms ?? null),
                    'jitter' => $number($d->network->jitter_ms ?? null),
                    'mindown' => $number($d->minimum->download_mbps ?? null),
                    'minup' => $number($d->minimum->upload_mbps ?? null),
                ]);
            case 'battery':
                return isset($d->battery->percent) ? $number($d->battery->percent) . ' %' : '';
            case 'apps':
                if (!empty($d->apps->remote) && is_array($d->apps->remote)) {
                    return implode(', ', array_filter($d->apps->remote, 'is_string'));
                }
                return empty($d->apps) ? '' : (string) ((int) ($d->apps->open ?? 0) + (int) ($d->apps->background ?? 0));
            case 'displays':
                return isset($d->displays->count) ? $number($d->displays->count) : '';
            default:
                return '';
        }
    }

    /**
     * A question with everything that happened in it.
     *
     * @param \stdClass $q from timeline::group()
     * @return array
     */
    private function question(\stdClass $q): array {
        $branches = [];
        $incidents = 0;
        $liveness = false;
        foreach ($q->items as $item) {
            if ($item->kind === 'return') {
                $branches[] = ['icon' => self::icon('return'), 'tone' => 'quiet', 'title' => self::str('timelinereturned')]
                    + self::times($item->time) + self::BRANCH;
            } else if ($item->kind === 'answer') {
                $saved = $item->synced && $item->answered !== false;
                // Synced with Moodle or, if not known yet, only the capture.
                $title = !$item->synced ? 'timelineanswercapture' : ($saved ? 'timelineanswersaved' : 'timelineanswerblank');
                $branches[] = ['icon' => self::icon('done'), 'tone' => $saved ? 'ok' : 'quiet', 'title' => self::str($title),
                    'event' => $this->captures($item->captures)] + self::times($item->time) + self::BRANCH;
            } else {
                $e = $item->event;
                $data = $this->event($e, true);
                $incidents += $e->incident ? 1 : 0;
                $liveness = $liveness || $e->type === 'liveness_challenge';
                $icon = $e->type === 'liveness_challenge' ? 'liveness' : ($e->incident ? 'alert' : 'event');
                $branches[] = ['icon' => self::icon($icon), 'tone' => $data['level'], 'event' => $data]
                    + self::times($e->occurred_at) + self::BRANCH;
            }
        }
        $status = false;
        if ($q->answered !== null) {
            $status = ['class' => $q->answered ? 'ok' : 'quiet', 'text' => self::str(($q->answered ? 'timelineanswered'
                : 'timelineunanswered') . ($q->flagged ? 'flagged' : ''))];
        } else if ($q->flagged) {
            $status = ['class' => 'quiet', 'text' => self::str('timelineflagged')];
        }
        $times = self::times($q->since);
        $count = $incidents === 1 ? self::str('timelineincidentone') : self::str('timelineincidents', $incidents);
        return [
            'number' => $q->n,
            'title' => self::str('incidentquestion', $q->n),
            'status' => $status,
            'hasincidents' => $incidents > 0,
            'summary' => implode(' · ', array_filter([
                $incidents ? $count : null,
                $liveness ? self::str('timelineliveness') : null,
                $times['time'],
            ])),
            'branches' => $branches,
        ];
    }
}
