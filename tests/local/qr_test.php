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
 * Tests for the QR code of the early biometric registration.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_qawana\local\qr
 */
final class qr_test extends \advanced_testcase {
    public function test_svg_with_symbol(): void {
        $svg = qr::svg('https://mobile.qawana.app/#t=QNowuTLiTR5j8TseSCBhTMtd_YazQZLOsHYpnvvIO2s');
        $xml = simplexml_load_string($svg);
        $this->assertNotFalse($xml);
        $this->assertSame('svg', $xml->getName());
        $this->assertCount(1, $xml->image);
        $this->assertStringStartsWith('data:image/png;base64,', (string) $xml->image['href']);
        $this->assertStringStartsWith('M4 4h1v1h-1z', (string) $xml->path['d']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', qr::data_uri('https://mobile.qawana.app/#t=abc'));
    }

    public function test_the_address_is_never_markup(): void {
        $this->assertStringNotContainsString('script', qr::svg('https://mobile.qawana.app/?a=script'));
        foreach (['', '<svg onload="alert(1)"></svg>', 'javascript:alert(1)', 'http://mobile.qawana.app/'] as $url) {
            $this->assertSame('', qr::svg($url), $url);
            $this->assertSame('', qr::data_uri($url), $url);
        }
    }
}
