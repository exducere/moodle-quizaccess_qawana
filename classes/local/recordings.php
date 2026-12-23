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
 * Recordings kept by the Qawana recordings service:
 *  - "phone": side recording (second camera), the student's phone records the exam from the side;
 *  - "desktop": exam recording, the Qawana app records the whole exam and uploads it (Lab profile
 *    or recording "cloud"); it is kept 30 days.
 *
 * Moodle stores neither the video nor its URL. To watch it, the teacher clicks "Watch" or
 * "Download" in the report; recording.php checks the capability, asks the service for a
 * single-use 60 s token (POST /v1/recordings/access-tokens) and redirects to the player or
 * the download.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recordings {
    /** Short name of the role that only reviews recordings (and the report). */
    const REVIEWER_ROLE = 'qawanareviewer';

    /** Actions accepted by the service. */
    const ACTIONS = ['view', 'download'];

    /** Recording sources: the phone (second camera) or the computer (Lab and Monitor only profiles). */
    const SOURCES = ['phone', 'desktop'];

    /** Days the service keeps the exam recording of the computer. */
    const DESKTOP_RETENTION_DAYS = 30;

    /**
     * Capability required by each action.
     *
     * @param string $action view or download
     * @return string
     */
    public static function capability(string $action): string {
        return $action === 'download' ? 'quizaccess/qawana:downloadrecordings' : 'quizaccess/qawana:viewrecordings';
    }

    /**
     * Whether a recording of that source was on in a resolved configuration (JSON of a launch, of
     * a reviewed attempt or of the quiz): the second camera for "phone", recording "cloud"
     * (camera) or "screen" (Monitor only) for "desktop".
     *
     * @param string|null $json
     * @param string $source phone or desktop
     * @return bool
     */
    public static function enabled_in(?string $json, string $source = 'phone'): bool {
        $data = $json ? json_decode($json, true) : null;
        return is_array($data) && self::enabled_values($data, $source);
    }

    /**
     * Same as {@see enabled_in()} for an already decoded configuration.
     *
     * @param array $values
     * @param string $source
     * @return bool
     */
    private static function enabled_values(array $values, string $source): bool {
        if ($source === 'desktop') {
            return in_array($values['recording'] ?? 'video', ['cloud', 'screen'], true);
        }
        return in_array($values['second_camera'] ?? 'off', ['recommended', 'required'], true);
    }

    /**
     * Which report attempts may have a side recording: those with a session opened with the
     * second camera requested. If the launch did not store its configuration, the quiz's current
     * one applies.
     *
     * @param \stdClass[] $rows rows from {@see report::rows()}
     * @param string|null $quizpolicy stored JSON of the quiz (quizaccess_qawana.policy)
     * @param string $source phone (second camera) or desktop (exam recording)
     * @return array<int, bool> attemptid => true
     */
    public static function attempts_with_recording(array $rows, ?string $quizpolicy, string $source = 'phone'): array {
        global $DB;
        $sessionids = [];
        foreach ($rows as $r) {
            if (!empty($r->attemptid)) {
                foreach ($r->sessions as $s) {
                    $sessionids[] = (string) $s->session_id;
                }
            }
        }
        if (!$sessionids) {
            return [];
        }
        $policies = $DB->get_records_list(
            'quizaccess_qawana_launch',
            'sessionid',
            array_unique($sessionids),
            '',
            'id, sessionid, policy'
        );
        $bysession = [];
        foreach ($policies as $p) {
            if ($p->policy !== null && $p->policy !== '') {
                $bysession[$p->sessionid] = self::enabled_in($p->policy, $source);
            }
        }
        $current = self::enabled_values(policy::effective($quizpolicy), $source);
        $out = [];
        foreach ($rows as $r) {
            if (empty($r->attemptid)) {
                continue;
            }
            foreach ($r->sessions as $s) {
                if ($bysession[(string) $s->session_id] ?? $current) {
                    $out[(int) $r->attemptid] = true;
                    break;
                }
            }
        }
        return $out;
    }

    /**
     * Creates (if missing) the "Qawana reviewer" role, allowed to view the report and recordings.
     * Called on install and upgrade; it first registers the plugin capabilities, which Moodle
     * installs after install.php and upgrade.php.
     *
     * @return int role id
     */
    public static function ensure_reviewer_role(): int {
        global $DB;
        update_capabilities('quizaccess_qawana');
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => self::REVIEWER_ROLE]);
        if (!$roleid) {
            $roleid = create_role(
                get_string('reviewerrole', 'quizaccess_qawana'),
                self::REVIEWER_ROLE,
                get_string('reviewerrole_desc', 'quizaccess_qawana')
            );
            set_role_contextlevels($roleid, [CONTEXT_SYSTEM, CONTEXT_COURSECAT, CONTEXT_COURSE, CONTEXT_MODULE]);
            $system = \context_system::instance();
            foreach (['quizaccess/qawana:viewreports', 'quizaccess/qawana:viewrecordings'] as $cap) {
                assign_capability($cap, CAP_ALLOW, $roleid, $system->id);
            }
            $system->mark_dirty();
        }
        return $roleid;
    }
}
