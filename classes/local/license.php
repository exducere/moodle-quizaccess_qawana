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
 * Verificación de la licencia firmada (Ed25519) emitida por el SaaS.
 *
 * Formato y verificación: ver token.php y crates/qawana-license.
 * La licencia se guarda en la configuración y se verifica sin conexión, así un
 * corte del SaaS no bloquea exámenes mientras la licencia siga vigente.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class license {

    /** Estados que permiten iniciar exámenes. */
    const ALLOWED_STATUSES = ['trial', 'active', 'past_due'];

    /**
     * Descarga una licencia nueva y la guarda.
     */
    public static function refresh(): void {
        $token = (new api_client())->fetch_license_token();
        if (self::verify($token) === null) {
            throw new \moodle_exception('licenseinvalid', 'quizaccess_qawana');
        }
        set_config('licensetoken', $token, 'quizaccess_qawana');
    }

    /**
     * ¿La licencia guardada es válida y permite exámenes en este sitio?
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
     * Verifica firma, tipo y vigencia de un token de licencia.
     *
     * @param string $token
     * @param int|null $now
     * @return \stdClass|null Claims, o null si no es válido.
     */
    public static function verify(string $token, ?int $now = null): ?\stdClass {
        return token::verify($token, 'license', $now);
    }
}
