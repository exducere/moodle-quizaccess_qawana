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
 * QR code of the early biometric registration, drawn in Moodle.
 *
 * Only the address comes from the Qawana service: the image is generated here with Moodle's own QR
 * library, with the Qawana symbol of this plugin in the centre. High error correction (about 30 %)
 * keeps the code readable under the symbol.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qr {
    /** Quiet zone around the code, in modules (the QR standard asks for 4). */
    const MARGIN = 4;

    /** Side of the symbol, as a fraction of the image. */
    const LOGO = 0.22;

    /** Colour of the modules. */
    const COLOR = '#2b2f4b';

    /**
     * The code as a data URI for the src of an image: a browser never runs scripts in it.
     *
     * @param string $url https address (http only on a local development setup)
     * @return string empty if the address is not valid
     */
    public static function data_uri(string $url): string {
        $svg = self::svg($url);
        return $svg === '' ? '' : 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * The code as SVG.
     *
     * @param string $url
     * @return string empty if the address is not valid
     */
    public static function svg(string $url): string {
        global $CFG;
        if (!preg_match('@^(https://|http://(localhost|127\.0\.0\.1)[:/])@', $url) || clean_param($url, PARAM_URL) === '') {
            return '';
        }
        // The core_qrcode constructor always uses low error correction; "H" needs setting it again.
        $code = new \core_qrcode($url);
        $code->setBarcode($url, 'QRCODE,H');
        $matrix = $code->getBarcodeArray();
        if (empty($matrix['bcode'])) {
            return '';
        }
        $path = '';
        foreach ($matrix['bcode'] as $y => $cells) {
            foreach ($cells as $x => $dark) {
                if ((int) $dark === 1) {
                    $path .= 'M' . ($x + self::MARGIN) . ' ' . ($y + self::MARGIN) . 'h1v1h-1z';
                }
            }
        }
        $side = (int) $matrix['num_cols'] + 2 * self::MARGIN;
        $logo = $side * self::LOGO;
        $pad = $logo * 0.08;
        $frame = sprintf('%.2F', $logo + 2 * $pad);
        $png = base64_encode(file_get_contents($CFG->dirroot . '/mod/quiz/accessrule/qawana/pix/qrlogo.png'));
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $side . ' ' . $side . '" width="480" height="480"'
            . ' shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#ffffff"/>'
            . '<path fill="' . self::COLOR . '" d="' . $path . '"/>'
            . sprintf(
                '<rect x="%1$.2F" y="%1$.2F" width="%2$s" height="%2$s" rx="%3$.2F" fill="#ffffff"/>',
                ($side - $logo) / 2 - $pad,
                $frame,
                $pad * 1.5
            )
            . sprintf(
                '<image x="%1$.2F" y="%1$.2F" width="%2$.2F" height="%2$.2F" href="data:image/png;base64,%3$s"/></svg>',
                ($side - $logo) / 2,
                $logo,
                $png
            );
    }
}
