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
 * Signs qw1 tokens for the tests (Moodle does not autoload test classes).
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class token_test_signer {
    /**
     * Signs claims like the service does.
     *
     * @param array $claims
     * @param string $secretkey
     * @return string
     */
    public static function sign(array $claims, string $secretkey): string {
        $msg = 'qw1.' . token::b64url_encode(json_encode($claims));
        return $msg . '.' . token::b64url_encode(sodium_crypto_sign_detached($msg, $secretkey));
    }
}
