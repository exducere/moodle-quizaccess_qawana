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
 * What the Qawana service said about this site on the last licence renewal (plugin updates and
 * free trial), and the notices built from it for administrators and teachers.
 *
 * The data travels next to the signed licence, not inside it: it only drives notices, never
 * access decisions (those use the verified licence).
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class service_status {
    /** Default Qawana API URL (used to prefill the setting). */
    const DEFAULT_API_URL = 'https://dashboard.qawana.app';

    /**
     * Stores the plugin and trial data of a licence response.
     *
     * @param \stdClass $response Response of GET /v1/sites/me/license.
     */
    public static function save(\stdClass $response): void {
        $info = [
            'plugin' => isset($response->plugin) && is_object($response->plugin) ? $response->plugin : null,
            'trial' => isset($response->trial) && is_object($response->trial) ? $response->trial : null,
            'plan' => isset($response->plan) && is_object($response->plan) ? $response->plan : null,
            // Since 0.9.6: data stored by 0.9.4 or older has no plan; it must be asked again.
            'planchecked' => true,
            'checkedat' => time(),
        ];
        set_config('serviceinfo', json_encode($info), 'quizaccess_qawana');
    }

    /**
     * Last stored data.
     *
     * @return \stdClass plugin (or null), trial (or null), checkedat
     */
    public static function info(): \stdClass {
        $info = json_decode((string) get_config('quizaccess_qawana', 'serviceinfo'));
        if (!is_object($info)) {
            $info = new \stdClass();
        }
        $info->plugin = isset($info->plugin) && is_object($info->plugin) ? $info->plugin : null;
        $info->trial = isset($info->trial) && is_object($info->trial) ? $info->trial : null;
        $info->plan = isset($info->plan) && is_object($info->plan) ? $info->plan : null;
        return $info;
    }

    /**
     * Seconds before the plan of this site is checked again with Qawana, blocked or not: a plan
     * assigned or removed in the dashboard shows up in Moodle within this time.
     */
    const PLAN_RECHECK_SECS = 120;

    /** Plan errors of the service that stop exams on this whole site. */
    const PLAN_BLOCKS = ['site_without_plan' => 'sitewithoutplan', 'plan_expired' => 'planexpired'];

    /**
     * Is this Moodle site blocked because it has no Qawana plan assigned, or its plan expired?
     *
     * In Qawana a site and a plan are separate: each site needs one current plan assigned in the
     * dashboard. The stored answer is checked again every couple of minutes (at most one request
     * for the whole site), so assigning or removing a plan shows up soon.
     *
     * @param bool $recheck Ask Qawana again if the stored answer is a couple of minutes old.
     * @return string|null Language string of the reason, or null if exams can start.
     */
    public static function plan_blocked(bool $recheck = true): ?string {
        $info = self::info();
        $code = $info->plan->blocked ?? null;
        $blocked = is_string($code) && isset(self::PLAN_BLOCKS[$code]);
        // Stored before 0.9.6 (no plan data yet): ask Qawana now instead of waiting up to an hour.
        $unknown = empty($info->planchecked);
        $stale = $unknown || time() - (int) ($info->checkedat ?? 0) > self::PLAN_RECHECK_SECS;
        // Only when Qawana is in use (not in the free trial, which has no site plan).
        $trial = !empty($info->trial) && empty($info->plan);
        if ($recheck && $stale && !$trial && self::linked()) {
            try {
                license::refresh();
            } catch (\Throwable $e) {
                // Qawana not reachable: keep the stored answer, but do not ask on every page view.
                $info->checkedat = time();
                $info->planchecked = true;
                set_config('serviceinfo', json_encode($info), 'quizaccess_qawana');
            }
            return self::plan_blocked(false);
        }
        return $blocked ? self::PLAN_BLOCKS[$code] : null;
    }

    /**
     * Why students cannot use Qawana on this site right now (not linked, licence not active, free
     * trial over, no current plan), or null if they can. Used to hide the Qawana buttons and the
     * early identity registration, and to show the reason in a visible box.
     *
     * @return string|null Language string of the reason.
     */
    public static function student_block(): ?string {
        if (!self::linked() || self::trial_expired() || !license::current_allows_exams()) {
            return 'licenseinactive';
        }
        return self::plan_blocked();
    }

    /**
     * Stores the plan block that the service just returned when creating a launch.
     *
     * @param string $code Error code of the service (site_without_plan, plan_expired).
     */
    public static function save_plan_block(string $code): void {
        if (!isset(self::PLAN_BLOCKS[$code])) {
            return;
        }
        $info = self::info();
        $info->plan = (object) ['status' => $code, 'blocked' => $code];
        $info->planchecked = true;
        $info->checkedat = time();
        set_config('serviceinfo', json_encode($info), 'quizaccess_qawana');
    }

    /**
     * Is this site linked to an institution in Qawana?
     *
     * @return bool
     */
    public static function linked(): bool {
        return (string) get_config('quizaccess_qawana', 'siteid') !== ''
            && (string) get_config('quizaccess_qawana', 'sitesecret') !== '';
    }

    /**
     * End of the free trial if the institution is still on it (null otherwise).
     *
     * @return int|null
     */
    public static function trial_ends_at(): ?int {
        $trial = self::info()->trial;
        return $trial && !empty($trial->ends_at) ? (int) $trial->ends_at : null;
    }

    /**
     * Did the free trial end without a plan?
     *
     * @param int|null $now
     * @return bool
     */
    public static function trial_expired(?int $now = null): bool {
        $end = self::trial_ends_at();
        return $end !== null && $end <= ($now ?? time());
    }

    /**
     * Address of a page of the Qawana dashboard (same host as the API).
     *
     * @param string $path e.g. /pagos
     * @return string
     */
    public static function dashboard_url(string $path = ''): string {
        $base = rtrim((string) get_config('quizaccess_qawana', 'apiurl'), '/');
        return ($base !== '' ? $base : self::DEFAULT_API_URL) . $path;
    }

    /**
     * Release of this plugin (e.g. 0.9.2).
     *
     * @return string
     */
    public static function plugin_release(): string {
        $info = \core_plugin_manager::instance()->get_plugin_info('quizaccess_qawana');
        return (string) ($info->release ?? '');
    }

    /**
     * Notices for a user, most important first.
     *
     * @param bool $admin Site administrator (sees links to the dashboard and plugin updates).
     * @return array[] each with type (error|warning|info) and html
     */
    public static function notices(bool $admin): array {
        $out = [];
        if (!self::linked()) {
            $out[] = ['type' => 'warning', 'html' => $admin
                ? get_string('notice_notlinked_admin', 'quizaccess_qawana', (object) [
                    'settings' => (new \moodle_url('/admin/settings.php', ['section' => 'modsettingsquizcatqawana']))->out(false),
                ])
                : get_string('notice_notlinked_teacher', 'quizaccess_qawana')];
            return $out;
        }
        if (self::trial_expired()) {
            $a = userdate((int) self::trial_ends_at(), get_string('strftimedate', 'langconfig'));
            $html = get_string('notice_trialexpired', 'quizaccess_qawana', $a);
            if ($admin) {
                $html .= ' ' . \html_writer::link(
                    self::dashboard_url('/pagos'),
                    get_string('notice_chooseplan', 'quizaccess_qawana'),
                    ['target' => '_blank', 'rel' => 'noopener']
                );
            } else {
                $html .= ' ' . get_string('notice_askadmin', 'quizaccess_qawana');
            }
            $out[] = ['type' => 'error', 'html' => $html];
        } else if (!license::current_allows_exams()) {
            $out[] = ['type' => 'error', 'html' => get_string('licenseinactive', 'quizaccess_qawana')];
        } else if (self::plan_blocked() !== null) {
            $reason = self::plan_blocked(false);
            $html = get_string('notice_' . $reason, 'quizaccess_qawana');
            if ($admin) {
                $html .= ' ' . \html_writer::link(
                    self::dashboard_url('/plataformas'),
                    get_string('notice_assignplan', 'quizaccess_qawana'),
                    ['target' => '_blank', 'rel' => 'noopener']
                );
            } else {
                $html .= ' ' . get_string('notice_askadmin', 'quizaccess_qawana');
            }
            $out[] = ['type' => 'error', 'html' => $html];
        }
        if ($admin) {
            $plugin = self::info()->plugin;
            if ($plugin && !empty($plugin->below_minimum)) {
                $out[] = ['type' => 'warning', 'html' => get_string('notice_belowminimum', 'quizaccess_qawana', (object) [
                    'minimum' => s($plugin->minimum ?? ''),
                    'url' => s($plugin->download_url ?? ''),
                ])];
            } else if ($plugin && !empty($plugin->update_available)) {
                $out[] = ['type' => 'info', 'html' => get_string('notice_update', 'quizaccess_qawana', (object) [
                    'latest' => s($plugin->latest ?? ''),
                    'current' => s(self::plugin_release()),
                    'url' => s($plugin->download_url ?? ''),
                ])];
            }
        }
        return $out;
    }

    /**
     * Notices as Bootstrap alerts.
     *
     * @param bool $admin
     * @return string HTML
     */
    public static function render_notices(bool $admin): string {
        $html = '';
        foreach (self::notices($admin) as $n) {
            $class = ['error' => 'alert-danger', 'warning' => 'alert-warning', 'info' => 'alert-info'][$n['type']];
            $html .= \html_writer::div($n['html'], 'alert ' . $class . ' qawana-notice', ['role' => 'alert']);
        }
        return $html;
    }
}
