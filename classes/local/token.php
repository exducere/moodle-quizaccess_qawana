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
 * Verification of tokens signed by the Qawana service (Ed25519).
 *
 * Format: qw1.<base64url(JSON)>.<base64url(signature)>.
 * The signature covers "qw1.<base64url(JSON)>". Each use requires its own "typ"
 * ("license", "moodle_entry"...), so a token cannot be used where another is expected.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class token {
    /** Tolerance, in seconds, for Moodle clocks running ahead of the service (only for iat). */
    const IAT_LEEWAY = 60;

    /**
     * Verifies with the public keys stored when the site was registered.
     *
     * @param string $token
     * @param string $typ Required type.
     * @param int|null $now
     * @return \stdClass|null Claims, or null if invalid.
     */
    public static function verify(string $token, string $typ, ?int $now = null): ?\stdClass {
        $keys = json_decode((string) get_config('quizaccess_qawana', 'publickeys'));
        return self::verify_with_keys($token, $typ, is_array($keys) ? $keys : [], $now ?? time());
    }

    /**
     * Verifies signature, type and validity with a given set of keys.
     *
     * It does not depend on Moodle, so it can be tested in isolation.
     *
     * @param string $token
     * @param string $typ Required type.
     * @param array $keys List of {kid, alg, public_key} objects as returned by GET /v1/keys.
     * @param int $now Unix seconds.
     * @return \stdClass|null Claims, or null if invalid.
     */
    public static function verify_with_keys(string $token, string $typ, array $keys, int $now): ?\stdClass {
        if (strlen($token) > 4096) {
            return null;
        }
        $parts = explode('.', $token);
        if (count($parts) !== 3 || $parts[0] !== 'qw1') {
            return null;
        }
        $json = self::b64url_decode($parts[1]);
        $sig = self::b64url_decode($parts[2]);
        $claims = $json === null ? null : json_decode($json);
        if (!is_object($claims) || $sig === null || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return null;
        }
        $publickey = self::find_key($keys, (string) ($claims->kid ?? ''));
        if (
            $publickey === null
                || !sodium_crypto_sign_verify_detached($sig, $parts[0] . '.' . $parts[1], $publickey)
        ) {
            return null;
        }
        if (($claims->typ ?? '') !== $typ) {
            return null;
        }
        if ($now >= (int) ($claims->exp ?? 0)) {
            return null;
        }
        if (isset($claims->iat) && (int) $claims->iat > $now + self::IAT_LEEWAY) {
            return null;
        }
        return $claims;
    }

    /**
     * Ed25519 public key by kid.
     *
     * @param array $keys
     * @param string $kid
     * @return string|null 32 bytes, or null.
     */
    private static function find_key(array $keys, string $kid): ?string {
        foreach ($keys as $key) {
            if (is_object($key) && ($key->kid ?? null) === $kid && ($key->alg ?? null) === 'Ed25519') {
                $raw = self::b64url_decode((string) ($key->public_key ?? ''));
                return ($raw !== null && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) ? $raw : null;
            }
        }
        return null;
    }

    /**
     * Decodes unpadded base64url.
     *
     * @param string $s
     * @return string|null
     */
    public static function b64url_decode(string $s): ?string {
        if ($s === '' || preg_match('/[^A-Za-z0-9_-]/', $s)) {
            return null;
        }
        $out = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
        return $out === false ? null : $out;
    }

    /**
     * Encodes as unpadded base64url.
     *
     * @param string $s
     * @return string
     */
    public static function b64url_encode(string $s): string {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }
}
