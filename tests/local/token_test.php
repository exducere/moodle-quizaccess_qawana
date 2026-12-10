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
 * Tests for qw1 token verification.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\token
 */
final class token_test extends \basic_testcase {
    /** Public key of the test seed [7; 32]. */
    const RUST_PUBLIC_KEY = '6kpsY-KcUgq-9VB7Ey7F-ZVHdq6-vnuSQh7qaRRG0iw';

    /** kid of that key. */
    const RUST_KID = 'ea4a6c63e29c520a';

    /** moodle_entry token signed by the reference implementation; expires in 2100. */
    const RUST_TOKEN = 'qw1.eyJ0eXAiOiJtb29kbGVfZW50cnkiLCJraWQiOiJlYTRhNmM2M2UyOWM1MjBhIiwianRpIjoiZW50X2ZpeHR1cmUiLCJhdWQi' .
        'OiJodHRwczovL3d3dy5leGFtcGxlLmNvbS9tb29kbGUiLCJzaXRlX2lkIjoic2l0ZV9maXh0dXJlIiwic2Vzc2lvbl9pZCI6ImV4' .
        'c19maXh0dXJlIiwibGF1bmNoX3JlZiI6IjAxMjM0NTY3ODlhYmNkZWYwMTIzNDU2Nzg5YWJjZGVmIiwibW9vZGxlX3VzZXJfaWQi' .
        'OjQyLCJjbWlkIjozMSwicXVpel9pZCI6NywiaWF0IjoxNzY0NTkwMDAwLCJleHAiOjQxMDI0NDQ4MDB9.N-gcSxvQE-AswTu8Juv' .
        'Zz9mVjC6oJ5h53glV1Gb6DGLT7TiIoXoOBQnkLKwKb5CEWgEZK623EUDcdbw8sVebCQ';

    /**
     * Keys as stored by the plugin (response of GET /v1/keys).
     *
     * @param string $kid
     * @param string $publickey base64url
     * @return array
     */
    private static function keys(string $kid, string $publickey): array {
        return [(object) ['kid' => $kid, 'alg' => 'Ed25519', 'public_key' => $publickey]];
    }

    /**
     * Signs claims like the service (qw1 + Ed25519).
     *
     * @param array $claims
     * @param string $secretkey 64-byte sodium secret key.
     * @return string
     */
    public static function sign(array $claims, string $secretkey): string {
        $msg = 'qw1.' . token::b64url_encode(json_encode($claims));
        return $msg . '.' . token::b64url_encode(sodium_crypto_sign_detached($msg, $secretkey));
    }

    /**
     * What the reference implementation signs, PHP verifies.
     */
    public function test_verifies_reference_signed_token(): void {
        $keys = self::keys(self::RUST_KID, self::RUST_PUBLIC_KEY);
        $claims = token::verify_with_keys(self::RUST_TOKEN, 'moodle_entry', $keys, 1764590000);
        $this->assertNotNull($claims);
        $this->assertSame('https://www.example.com/moodle', $claims->aud);
        $this->assertSame(42, $claims->moodle_user_id);
        $this->assertSame('0123456789abcdef0123456789abcdef', $claims->launch_ref);
    }

    /**
     * Type, validity, signature, kid and iat in the future.
     */
    public function test_rejections(): void {
        $keys = self::keys(self::RUST_KID, self::RUST_PUBLIC_KEY);
        $now = 1764590000;
        $this->assertNull(token::verify_with_keys(self::RUST_TOKEN, 'license', $keys, $now), 'other typ');
        $this->assertNull(token::verify_with_keys(self::RUST_TOKEN, 'moodle_entry', $keys, 4102444800), 'expired');
        $this->assertNull(token::verify_with_keys(self::RUST_TOKEN, 'moodle_entry', $keys, $now - 61), 'iat in the future');
        $this->assertNotNull(token::verify_with_keys(self::RUST_TOKEN, 'moodle_entry', $keys, $now - 60), 'within tolerance');
        $otherkid = self::keys('other', self::RUST_PUBLIC_KEY);
        $this->assertNull(token::verify_with_keys(self::RUST_TOKEN, 'moodle_entry', $otherkid, $now), 'kid');
        $this->assertNull(token::verify_with_keys(self::RUST_TOKEN, 'moodle_entry', [], $now), 'no keys');

        // Payload altered with the original signature.
        [$p, $payload, $sig] = explode('.', self::RUST_TOKEN);
        $claims = json_decode(token::b64url_decode($payload));
        $claims->moodle_user_id = 2;
        $forged = $p . '.' . token::b64url_encode(json_encode($claims)) . '.' . $sig;
        $this->assertNull(token::verify_with_keys($forged, 'moodle_entry', $keys, $now), 'altered');

        foreach (['', 'qw1', 'qw1.a.b', 'qw2.' . $payload . '.' . $sig, self::RUST_TOKEN . '.x', 'qw1.@@.' . $sig] as $bad) {
            $this->assertNull(token::verify_with_keys($bad, 'moodle_entry', $keys, $now), $bad);
        }
    }

    /**
     * Own signature with sodium (as used by the other tests).
     */
    public function test_own_signature(): void {
        $pair = sodium_crypto_sign_seed_keypair(str_repeat("\x01", 32));
        $keys = self::keys('k1', token::b64url_encode(sodium_crypto_sign_publickey($pair)));
        $t = self::sign(['typ' => 'license', 'kid' => 'k1', 'iat' => 1, 'exp' => 100], sodium_crypto_sign_secretkey($pair));
        $this->assertNotNull(token::verify_with_keys($t, 'license', $keys, 50));
        $this->assertNull(token::verify_with_keys($t, 'license', $keys, 100));
    }
}
