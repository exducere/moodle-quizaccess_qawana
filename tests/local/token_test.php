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
 * Tests de la verificación de tokens qw1.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\token
 */
final class token_test extends \basic_testcase {

    /** Clave pública de la semilla de prueba [7; 32] (ver crates/qawana-license, módulo fixture_php). */
    const RUST_PUBLIC_KEY = '6kpsY-KcUgq-9VB7Ey7F-ZVHdq6-vnuSQh7qaRRG0iw';

    /** kid de esa clave. */
    const RUST_KID = 'ea4a6c63e29c520a';

    /** Token moodle_entry firmado en Rust; vence en 2100. */
    const RUST_TOKEN = 'qw1.eyJ0eXAiOiJtb29kbGVfZW50cnkiLCJraWQiOiJlYTRhNmM2M2UyOWM1MjBhIiwianRpIjoiZW50X2ZpeHR1cmUiLCJhdWQiOiJodHRwczovL3d3dy5leGFtcGxlLmNvbS9tb29kbGUiLCJzaXRlX2lkIjoic2l0ZV9maXh0dXJlIiwic2Vzc2lvbl9pZCI6ImV4c19maXh0dXJlIiwibGF1bmNoX3JlZiI6IjAxMjM0NTY3ODlhYmNkZWYwMTIzNDU2Nzg5YWJjZGVmIiwibW9vZGxlX3VzZXJfaWQiOjQyLCJjbWlkIjozMSwicXVpel9pZCI6NywiaWF0IjoxNzY0NTkwMDAwLCJleHAiOjQxMDI0NDQ4MDB9.N-gcSxvQE-AswTu8JuvZz9mVjC6oJ5h53glV1Gb6DGLT7TiIoXoOBQnkLKwKb5CEWgEZK623EUDcdbw8sVebCQ';

    /**
     * Claves como las guarda el plugin (respuesta de GET /v1/keys).
     *
     * @param string $kid
     * @param string $publickey base64url
     * @return array
     */
    private static function keys(string $kid, string $publickey): array {
        return [(object) ['kid' => $kid, 'alg' => 'Ed25519', 'public_key' => $publickey]];
    }

    /**
     * Firma claims como el SaaS (qw1 + Ed25519).
     *
     * @param array $claims
     * @param string $secretkey Clave secreta sodium de 64 bytes.
     * @return string
     */
    public static function sign(array $claims, string $secretkey): string {
        $msg = 'qw1.' . token::b64url_encode(json_encode($claims));
        return $msg . '.' . token::b64url_encode(sodium_crypto_sign_detached($msg, $secretkey));
    }

    /**
     * Lo que firma Rust lo verifica PHP.
     */
    public function test_verifica_token_firmado_en_rust(): void {
        $keys = self::keys(self::RUST_KID, self::RUST_PUBLIC_KEY);
        $claims = token::verify_with_keys(self::RUST_TOKEN, 'moodle_entry', $keys, 1764590000);
        $this->assertNotNull($claims);
        $this->assertSame('https://www.example.com/moodle', $claims->aud);
        $this->assertSame(42, $claims->moodle_user_id);
        $this->assertSame('0123456789abcdef0123456789abcdef', $claims->launch_ref);
    }

    /**
     * Tipo, vigencia, firma, kid e iat del futuro.
     */
    public function test_rechazos(): void {
        $keys = self::keys(self::RUST_KID, self::RUST_PUBLIC_KEY);
        $now = 1764590000;
        $this->assertNull(token::verify_with_keys(self::RUST_TOKEN, 'license', $keys, $now), 'otro typ');
        $this->assertNull(token::verify_with_keys(self::RUST_TOKEN, 'moodle_entry', $keys, 4102444800), 'vencido');
        $this->assertNull(token::verify_with_keys(self::RUST_TOKEN, 'moodle_entry', $keys, $now - 61), 'iat futuro');
        $this->assertNotNull(token::verify_with_keys(self::RUST_TOKEN, 'moodle_entry', $keys, $now - 60), 'dentro de la tolerancia');
        $this->assertNull(token::verify_with_keys(self::RUST_TOKEN, 'moodle_entry', self::keys('otro', self::RUST_PUBLIC_KEY), $now), 'kid');
        $this->assertNull(token::verify_with_keys(self::RUST_TOKEN, 'moodle_entry', [], $now), 'sin claves');

        // Payload alterado con la firma original.
        [$p, $payload, $sig] = explode('.', self::RUST_TOKEN);
        $claims = json_decode(token::b64url_decode($payload));
        $claims->moodle_user_id = 2;
        $forged = $p . '.' . token::b64url_encode(json_encode($claims)) . '.' . $sig;
        $this->assertNull(token::verify_with_keys($forged, 'moodle_entry', $keys, $now), 'alterado');

        foreach (['', 'qw1', 'qw1.a.b', 'qw2.' . $payload . '.' . $sig, self::RUST_TOKEN . '.x', 'qw1.@@.' . $sig] as $bad) {
            $this->assertNull(token::verify_with_keys($bad, 'moodle_entry', $keys, $now), $bad);
        }
    }

    /**
     * Firma propia con sodium (como la usan los demás tests).
     */
    public function test_firma_propia(): void {
        $pair = sodium_crypto_sign_seed_keypair(str_repeat("\x01", 32));
        $keys = self::keys('k1', token::b64url_encode(sodium_crypto_sign_publickey($pair)));
        $t = self::sign(['typ' => 'license', 'kid' => 'k1', 'iat' => 1, 'exp' => 100], sodium_crypto_sign_secretkey($pair));
        $this->assertNotNull(token::verify_with_keys($t, 'license', $keys, 50));
        $this->assertNull(token::verify_with_keys($t, 'license', $keys, 100));
    }
}
