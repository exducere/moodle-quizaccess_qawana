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

use mod_quiz\quiz_settings;

defined('MOODLE_INTERNAL') || die();

// Moodle 4.1: declares the 4.2+ class names used below.
\quizaccess_qawana\local\compat::aliases();

/**
 * Data for the Qawana report of a quiz.
 *
 * The service stores exam sessions only with the student's Moodle id; here they are
 * joined with the users and attempts of the quiz.
 * A session is linked to its attempt by the attempt_id sent by the app; if it is
 * missing (old app versions), by user and time.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report {
    /** @var string[] Events that are not incidents (same rules as the Qawana dashboard). */
    const BOOKKEEPING = ['biometric_enrollment', 'biometric_review', 'environment_photos', 'admin_review',
        'recording_started', 'attempt_submitted', 'incident_acknowledged', 'instructions_accepted',
        'exam_info_confirmed', 'equipment_check', 'answers_synced', 'glasses_declared',
        // Backup capture of each question, also in exams without incidents.
        'answer_snapshot'];

    /** @var string[] Severities that count as an incident. */
    const SEVERITIES = ['critical', 'high', 'medium'];

    /** @var int Margin (s) when matching a session to an attempt by time. */
    const MATCH_MARGIN = 300;

    /** @var quiz_settings */
    private quiz_settings $quizobj;

    /** @var api_client|null */
    private ?api_client $client;

    /**
     * Constructor.
     *
     * @param quiz_settings $quizobj
     * @param api_client|null $client
     */
    public function __construct(quiz_settings $quizobj, ?api_client $client = null) {
        $this->quizobj = $quizobj;
        $this->client = $client;
    }

    /**
     * Service client (created on first use).
     *
     * @return api_client
     */
    public function client(): api_client {
        return $this->client ??= new api_client();
    }

    /**
     * Is the event an incident?
     *
     * @param \stdClass $event
     * @return bool
     */
    public static function is_incident(\stdClass $event): bool {
        return !in_array($event->type ?? '', self::BOOKKEEPING, true)
            && in_array($event->severity ?? '', self::SEVERITIES, true);
    }

    /**
     * One row per attempt with a Qawana session (and one per session without an attempt).
     *
     * @return \stdClass[] attemptid, attempt, user, sessions, incident_count, serious, minor, types,
     *     evidence_count, risk, time, annul
     */
    public function rows(): array {
        global $DB;
        $quiz = $this->quizobj->get_quiz();
        $sessions = $this->client()->get_quiz_sessions((int) $quiz->id);

        $attempts = $DB->get_records('quiz_attempts', ['quiz' => $quiz->id], 'userid, attempt');
        $active = annulment::active_for_quiz((int) $quiz->id);
        annulment::reapply_all($this->quizobj, $attempts, $active);
        $byuser = [];
        foreach ($attempts as $a) {
            $byuser[$a->userid][] = $a;
        }

        $rows = [];
        foreach ($sessions as $s) {
            $attempt = self::match_attempt($s, $byuser[$s->moodle_user_id] ?? []);
            $key = $attempt ? 'a' . $attempt->id : 's' . $s->session_id;
            if (!isset($rows[$key])) {
                $rows[$key] = (object) [
                    'attemptid' => $attempt->id ?? null,
                    'attempt' => $attempt,
                    'userid' => (int) $s->moodle_user_id,
                    'sessions' => [],
                    'incident_count' => 0,
                    'serious' => 0,
                    'minor' => 0,
                    'types' => [],
                    'evidence_count' => 0,
                    'time' => $attempt ? (int) $attempt->timestart : (int) ($s->first_event_at ?? $s->created_at),
                    'annul' => $attempt ? ($active[$attempt->id] ?? null) : null,
                    // Teacher preview: shown, but not counted in totals and cannot be annulled.
                    'preview' => !empty($s->preview) || !empty($attempt->preview),
                ];
            }
            $row = $rows[$key];
            $row->preview = $row->preview || !empty($s->preview);
            $row->sessions[] = $s;
            $row->incident_count += (int) $s->incident_count;
            $row->serious += (int) $s->serious;
            $row->minor += (int) $s->minor;
            $row->evidence_count += (int) ($s->evidence_count ?? 0);
            foreach ((array) ($s->incident_types ?? []) as $type => $n) {
                $row->types[$type] = ($row->types[$type] ?? 0) + (int) $n;
            }
        }

        $users = $rows ? $DB->get_records_list(
            'user',
            'id',
            array_unique(array_column($rows, 'userid')),
            '',
            'id, username, email, idnumber, ' . implode(', ', \core_user\fields::get_name_fields())
        ) : [];
        foreach ($rows as $row) {
            $row->user = $users[$row->userid] ?? null;
            $row->risk = min(100, 15 * $row->serious + 5 * $row->minor);
            arsort($row->types);
        }
        return array_values($rows);
    }

    /**
     * The rows of {@see rows()} the current user may see: in separate groups mode, only those of
     * the students of their groups. The report pages use this; the scheduled task uses rows().
     *
     * @return \stdClass[]
     */
    public function visible_rows(): array {
        $visible = group_access::visible_users($this->quizobj->get_cm());
        $rows = $this->rows();
        if ($visible === null) {
            return $rows;
        }
        return array_values(array_filter($rows, fn($r) => isset($visible[(int) $r->userid])));
    }

    /**
     * The attempt a session belongs to: the one it names or, only if it names none, by time.
     *
     * @param \stdClass $session
     * @param \stdClass[] $attempts attempts of the same user in this quiz
     * @return \stdClass|null
     */
    public static function match_attempt(\stdClass $session, array $attempts): ?\stdClass {
        if (!empty($session->attempt_id)) {
            foreach ($attempts as $a) {
                if ((int) $a->id === (int) $session->attempt_id) {
                    return $a;
                }
            }
            // It names an attempt that is not here (deleted, for example): giving its incidents to
            // another attempt could hold or annul the wrong grade.
            return null;
        }
        $from = (int) ($session->first_event_at ?? $session->created_at);
        $to = (int) ($session->last_event_at ?? $from);
        $best = null;
        $bestgap = PHP_INT_MAX;
        foreach ($attempts as $a) {
            $end = (int) $a->timefinish ?: PHP_INT_MAX;
            if ((int) $a->timestart > $to + self::MATCH_MARGIN || $end < $from - self::MATCH_MARGIN) {
                continue;
            }
            $gap = abs((int) $a->timestart - $from);
            if ($gap < $bestgap) {
                $best = $a;
                $bestgap = $gap;
            }
        }
        return $best;
    }

    /**
     * Filters and sorts the rows.
     *
     * @param \stdClass[] $rows
     * @param array $f q, type, min, only, from, to, attempt, status ('', 'annulled', 'held', 'valid'), sort ('desc'|'asc')
     * @return \stdClass[]
     */
    public static function filter(array $rows, array $f): array {
        $q = \core_text::strtolower(trim((string) ($f['q'] ?? '')));
        $rows = array_filter($rows, function ($r) use ($f, $q) {
            if ($q !== '') {
                $u = $r->user;
                $haystack = $u ? \core_text::strtolower(
                    fullname($u) . ' ' . $u->username . ' ' . $u->email . ' ' . $u->idnumber
                ) : '';
                if (strpos($haystack, $q) === false) {
                    return false;
                }
            }
            if (!empty($f['type']) && empty($r->types[$f['type']])) {
                return false;
            }
            if (!empty($f['min']) && $r->incident_count < (int) $f['min']) {
                return false;
            }
            if (!empty($f['only']) && $r->incident_count === 0) {
                return false;
            }
            if (!empty($f['from']) && $r->time < (int) $f['from']) {
                return false;
            }
            if (!empty($f['to']) && $r->time >= (int) $f['to'] + DAYSECS) {
                return false;
            }
            if (!empty($f['attempt']) && (!$r->attempt || (int) $r->attempt->attempt !== (int) $f['attempt'])) {
                return false;
            }
            $state = $r->annul->action ?? '';
            if (($f['status'] ?? '') === 'annulled' && $state !== annulment::ANNUL) {
                return false;
            }
            if (($f['status'] ?? '') === 'held' && $state !== annulment::HOLD) {
                return false;
            }
            if (($f['status'] ?? '') === 'valid' && $state !== '') {
                return false;
            }
            return true;
        });
        $asc = ($f['sort'] ?? 'desc') === 'asc';
        usort($rows, fn($a, $b) => $asc ? $a->time <=> $b->time : $b->time <=> $a->time);
        return array_values($rows);
    }

    /**
     * Quiz totals (without filters).
     *
     * @param \stdClass[] $rows
     * @return array monitored, incidents, withincidents, annulled, held (excluding previews)
     */
    public static function totals(array $rows): array {
        $rows = array_filter($rows, fn($r) => empty($r->preview));
        return [
            'monitored' => count($rows),
            'incidents' => array_sum(array_column($rows, 'incident_count')),
            'withincidents' => count(array_filter($rows, fn($r) => $r->incident_count > 0)),
            'annulled' => count(array_filter($rows, fn($r) => ($r->annul->action ?? '') === annulment::ANNUL)),
            'held' => count(array_filter($rows, fn($r) => ($r->annul->action ?? '') === annulment::HOLD)),
        ];
    }

    /**
     * Report of a session (events and evidence), with a short cache.
     *
     * @param string $sessionid
     * @param bool $fresh request it from the service even if cached
     * @return \stdClass
     */
    public function session_report(string $sessionid, bool $fresh = false): \stdClass {
        $cache = \cache::make('quizaccess_qawana', 'sessionreport');
        $key = preg_replace('/[^a-zA-Z0-9_]/', '_', $sessionid);
        $data = $fresh ? false : $cache->get($key);
        if ($data === false) {
            $data = $this->client()->get_report($sessionid);
            $cache->set($key, $data);
        }
        if ((int) ($data->quiz_id ?? 0) !== (int) $this->quizobj->get_quizid()) {
            throw new \moodle_exception('evidencenotfound', 'quizaccess_qawana');
        }
        return $data;
    }

    /**
     * Same as {@see session_report()}, for a session id that comes from the browser: the student who
     * took it must also be visible to the current user (separate groups).
     *
     * @param string $sessionid
     * @return \stdClass
     */
    public function visible_session_report(string $sessionid): \stdClass {
        $data = $this->session_report($sessionid);
        group_access::require_access($this->quizobj->get_cm(), (int) ($data->moodle_user_id ?? 0));
        return $data;
    }

    /**
     * Incidents of the sessions of a row, in order, with their uploaded evidence.
     *
     * @param \stdClass[] $sessions
     * @return \stdClass[] session_id, type, severity, occurred_at, details, camera, screen (evidence_id or null),
     *     missing (text if the capture failed on the computer)
     */
    public function incidents(array $sessions): array {
        $out = [];
        foreach ($sessions as $s) {
            $rep = $this->session_report($s->session_id);
            $uploaded = [];
            foreach ($rep->evidence ?? [] as $ev) {
                if (!empty($ev->uploaded)) {
                    $uploaded[$ev->kind . ':' . $ev->sha256] = $ev->evidence_id;
                }
            }
            foreach ($rep->events ?? [] as $e) {
                if (!self::is_incident($e)) {
                    continue;
                }
                $camera = $screen = null;
                $pending = false;
                foreach ($e->details->evidence ?? [] as $ev) {
                    $id = $uploaded[($ev->kind ?? '') . ':' . ($ev->sha256 ?? '')] ?? null;
                    if ($id === null) {
                        $pending = true;
                    } else if ($ev->kind === 'webcam_frame') {
                        $camera = $id;
                    } else if ($ev->kind === 'screenshot') {
                        $screen = $id;
                    }
                }
                $out[] = (object) [
                    'session_id' => $s->session_id,
                    'type' => (string) $e->type,
                    'severity' => (string) $e->severity,
                    'occurred_at' => (int) $e->occurred_at,
                    'details' => $e->details ?? new \stdClass(),
                    'camera' => $camera,
                    'screen' => $screen,
                    'pending' => $pending && !$camera && !$screen,
                    'missing' => !empty($e->details->evidence_missing),
                ];
            }
        }
        usort($out, fn($a, $b) => $a->occurred_at <=> $b->occurred_at);
        return $out;
    }

    /**
     * Timeline of the sessions of a row, as in the Qawana dashboard: every event in order
     * (except the backup captures, which have their own section), each with its camera and
     * screen photo if uploaded.
     *
     * @param \stdClass[] $sessions
     * @return \stdClass[] session_id, type, severity, occurred_at, details, incident (bool), camera, screen,
     *     pending, missing
     */
    public function timeline(array $sessions): array {
        $out = [];
        foreach ($sessions as $s) {
            $rep = $this->session_report($s->session_id);
            $uploaded = [];
            foreach ($rep->evidence ?? [] as $ev) {
                if (!empty($ev->uploaded)) {
                    $uploaded[$ev->kind . ':' . $ev->sha256] = $ev->evidence_id;
                }
            }
            foreach ($rep->events ?? [] as $e) {
                if (($e->type ?? '') === 'answer_snapshot') {
                    continue;
                }
                $camera = $screen = null;
                $pending = false;
                foreach ($e->details->evidence ?? [] as $ev) {
                    $id = $uploaded[($ev->kind ?? '') . ':' . ($ev->sha256 ?? '')] ?? null;
                    if ($id === null) {
                        $pending = true;
                    } else if (($ev->kind ?? '') === 'webcam_frame') {
                        $camera = $id;
                    } else if (($ev->kind ?? '') === 'screenshot') {
                        $screen = $id;
                    }
                }
                $out[] = (object) [
                    'session_id' => $s->session_id,
                    'type' => (string) ($e->type ?? ''),
                    'severity' => (string) ($e->severity ?? ''),
                    'occurred_at' => (int) ($e->occurred_at ?? 0),
                    'details' => $e->details ?? new \stdClass(),
                    'note' => isset($e->note) ? (string) $e->note : null,
                    'incident' => self::is_incident($e),
                    'camera' => $camera,
                    'screen' => $screen,
                    'pending' => $pending && !$camera && !$screen,
                    'missing' => !empty($e->details->evidence_missing),
                ];
            }
        }
        usort($out, fn($a, $b) => $a->occurred_at <=> $b->occurred_at);
        return $out;
    }

    /**
     * Backup captures of each question (in case the student claims a different answer), grouped
     * by question number and in order.
     *
     * @param \stdClass[] $sessions
     * @return array [question => \stdClass[] session_id, evidence_id (or null if not uploaded yet), reason,
     *     page, time (server time)]
     */
    public function snapshots(array $sessions): array {
        $out = [];
        foreach ($sessions as $s) {
            $rep = $this->session_report($s->session_id);
            $uploaded = [];
            foreach ($rep->evidence ?? [] as $ev) {
                if (!empty($ev->uploaded)) {
                    $uploaded[$ev->kind . ':' . $ev->sha256] = $ev->evidence_id;
                }
            }
            foreach ($rep->events ?? [] as $e) {
                if (($e->type ?? '') !== 'answer_snapshot') {
                    continue;
                }
                $d = $e->details ?? new \stdClass();
                foreach ($d->evidence ?? [] as $ev) {
                    $out[(int) ($d->question ?? 0)][] = (object) [
                        'session_id' => $s->session_id,
                        'evidence_id' => $uploaded[($ev->kind ?? '') . ':' . ($ev->sha256 ?? '')] ?? null,
                        'reason' => (string) ($d->reason ?? ''),
                        'page' => isset($d->page) ? (int) $d->page : null,
                        'time' => (int) ($e->received_at ?? $e->occurred_at ?? 0),
                    ];
                }
            }
        }
        ksort($out);
        foreach ($out as &$list) {
            usort($list, fn($a, $b) => $a->time <=> $b->time);
        }
        return $out;
    }
}
