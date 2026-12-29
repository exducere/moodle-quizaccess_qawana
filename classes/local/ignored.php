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
use quizaccess_qawana\event\incident_ignored;

defined('MOODLE_INTERNAL') || die();

// Moodle 4.1: declares the 4.2+ class names used below.
\quizaccess_qawana\local\compat::aliases();

/**
 * "Ignore incident": the teacher explains why an incident does not count.
 *
 * The incident, its photos and the reason are kept by the Qawana service, which stops counting it
 * and shows who ignored it and why in the dashboard. The grade is not changed.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ignored {
    /** @var string Capability required. */
    const CAPABILITY = 'quizaccess/qawana:ignoreincidents';

    /** @var int Shortest reason accepted (characters). */
    const REASON_MIN = 5;

    /** @var int Longest reason accepted (characters; same limit as the service). */
    const REASON_MAX = 1000;

    /**
     * Ignores one incident on behalf of the current user, who must already have the capability.
     *
     * @param quiz_settings $quizobj
     * @param report $report
     * @param string $sessionid
     * @param string $type event type
     * @param int $occurredat event time
     * @param int $ordinal position among the events of the session with the same type and time
     * @param string $reason
     * @return bool false if somebody had already ignored it (their reason stays)
     */
    public static function ignore(
        quiz_settings $quizobj,
        report $report,
        string $sessionid,
        string $type,
        int $occurredat,
        int $ordinal,
        string $reason
    ): bool {
        global $USER;
        $reason = trim(str_replace("\r\n", "\n", $reason));
        $length = \core_text::strlen($reason);
        if ($length < self::REASON_MIN) {
            throw new \moodle_exception('reasonrequired', 'quizaccess_qawana');
        }
        if ($length > self::REASON_MAX) {
            throw new \moodle_exception('reasontoolong', 'quizaccess_qawana', '', self::REASON_MAX);
        }
        // The session must belong to this quiz and to a student the user can see.
        $data = $report->visible_session_report($sessionid);
        $created = $report->client()->ignore_incident(
            $sessionid,
            $type,
            $occurredat,
            $ordinal,
            $reason,
            (int) $USER->id,
            // The administrator can turn off sending names to Qawana.
            directory::enabled() ? fullname($USER) : null
        );
        \cache::make('quizaccess_qawana', 'sessionreport')->delete(report::cache_key($sessionid));
        if ($created) {
            incident_ignored::create([
                'context' => $quizobj->get_context(),
                'relateduserid' => (int) $data->moodle_user_id,
                'other' => [
                    'quizid' => (int) $quizobj->get_quizid(),
                    'sessionid' => $sessionid,
                    'type' => $type,
                    'occurredat' => $occurredat,
                    'attemptid' => (int) ($data->attempt_id ?? 0),
                ],
            ])->trigger();
        }
        return $created;
    }

    /**
     * Why an incident no longer counts: ignored from Moodle, or dismissed by who reviewed it in the Qawana
     * dashboard (the service does not send their name); null if it still counts.
     *
     * @param \stdClass|null $resolved "resolved" of the event, as sent by the service
     * @return array|null badge, who, reason (plain text)
     */
    public static function describe(?\stdClass $resolved): ?array {
        $source = $resolved->source ?? '';
        if ($source === 'dashboard') {
            $date = userdate((int) ($resolved->at ?? 0), get_string('strftimedatetimeshort', 'core_langconfig'));
            return [
                'badge' => get_string('reviewdismissedbadge', 'quizaccess_qawana'),
                'who' => get_string('reviewdismissed', 'quizaccess_qawana', $date),
                // The dashboard allows bold and italics, marked with asterisks.
                'reason' => str_replace('*', '', (string) ($resolved->note ?? '')),
            ];
        }
        if ($source !== 'moodle') {
            return null;
        }
        $user = \core_user::get_user((int) ($resolved->moodle_user_id ?? 0));
        return [
            'badge' => get_string('ignoredbadge', 'quizaccess_qawana'),
            'who' => get_string('ignoredby', 'quizaccess_qawana', (object) [
                'name' => $user ? fullname($user) : '-',
                'date' => userdate((int) ($resolved->at ?? 0), get_string('strftimedatetimeshort', 'core_langconfig')),
            ]),
            'reason' => (string) ($resolved->note ?? ''),
        ];
    }
}
