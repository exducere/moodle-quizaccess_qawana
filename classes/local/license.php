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
 * Verification of the signed licence (Ed25519) issued by the service.
 *
 * Format and verification: see token.php.
 * The licence is stored in the configuration and verified offline, so an outage of the
 * service does not block exams while the licence is still valid.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class license {
    /** Statuses that allow starting exams. */
    const ALLOWED_STATUSES = ['trial', 'active', 'past_due'];

    /**
     * Downloads a new licence and stores it.
     */
    public static function refresh(): void {
        $response = (new api_client())->fetch_license();
        $token = (string) ($response->license_token ?? '');
        if (self::verify($token) === null) {
            throw new \moodle_exception('licenseinvalid', 'quizaccess_qawana');
        }
        set_config('licensetoken', $token, 'quizaccess_qawana');
        service_status::save($response);
    }

    /**
     * Is the stored licence valid and does it allow exams on this site?
     *
     * @return bool
     */
    public static function current_allows_exams(): bool {
        global $CFG;
        $claims = self::verify((string) get_config('quizaccess_qawana', 'licensetoken'));
        return $claims !== null
            && in_array($claims->status, self::ALLOWED_STATUSES, true)
            && rtrim($claims->site_url, '/') === rtrim($CFG->wwwroot, '/');
    }

    /**
     * Verifies signature, type and validity of a licence token.
     *
     * @param string $token
     * @param int|null $now
     * @return \stdClass|null Claims, or null if invalid.
     */
    public static function verify(string $token, ?int $now = null): ?\stdClass {
        return token::verify($token, 'license', $now);
    }
}
