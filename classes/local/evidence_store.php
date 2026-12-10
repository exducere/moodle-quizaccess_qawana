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
 * Moodle copy of the Qawana evidence photos.
 *
 * Each photo uploaded to the service is also stored in the Moodle file storage
 * (component quizaccess_qawana, area "evidence", quiz context, itemid = attempt id),
 * so the institution keeps the evidence next to the attempt even if the service
 * deletes it or is unavailable.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class evidence_store {
    /** @var string File component. */
    const COMPONENT = 'quizaccess_qawana';

    /** @var string File area. */
    const AREA = 'evidence';

    /**
     * File name of an evidence photo.
     *
     * @param string $evidenceid
     * @return string
     */
    public static function filename(string $evidenceid): string {
        return clean_param($evidenceid, PARAM_ALPHANUMEXT) . '.jpg';
    }

    /**
     * The photo stored in Moodle, or null.
     *
     * @param \context $context quiz context
     * @param int $attemptid
     * @param string $evidenceid
     * @return \stored_file|null
     */
    public static function get(\context $context, int $attemptid, string $evidenceid): ?\stored_file {
        $file = get_file_storage()->get_file(
            $context->id,
            self::COMPONENT,
            self::AREA,
            $attemptid,
            '/',
            self::filename($evidenceid)
        );
        return $file ?: null;
    }

    /**
     * The photo stored in Moodle; if it is not there yet, downloads it from the service and stores it.
     *
     * @param \context $context
     * @param \stdClass $attempt row from quiz_attempts
     * @param string $evidenceid
     * @param api_client $client
     * @return \stored_file
     */
    public static function fetch(\context $context, \stdClass $attempt, string $evidenceid, api_client $client): \stored_file {
        $file = self::get($context, (int) $attempt->id, $evidenceid);
        if ($file) {
            return $file;
        }
        $bytes = $client->get_evidence($evidenceid);
        try {
            return get_file_storage()->create_file_from_string([
                'contextid' => $context->id,
                'component' => self::COMPONENT,
                'filearea' => self::AREA,
                'itemid' => (int) $attempt->id,
                'filepath' => '/',
                'filename' => self::filename($evidenceid),
                'userid' => (int) $attempt->userid,
                'mimetype' => 'image/jpeg',
            ], $bytes);
        } catch (\stored_file_creation_exception $e) {
            // Another request stored it at the same time.
            $file = self::get($context, (int) $attempt->id, $evidenceid);
            if (!$file) {
                throw $e;
            }
            return $file;
        }
    }

    /**
     * How many photos of the attempt are stored in Moodle.
     *
     * @param \context $context
     * @param int $attemptid
     * @return int
     */
    public static function count(\context $context, int $attemptid): int {
        return count(get_file_storage()->get_area_files(
            $context->id,
            self::COMPONENT,
            self::AREA,
            $attemptid,
            'filename',
            false
        ));
    }

    /**
     * Deletes the photos of an attempt.
     *
     * @param \context $context
     * @param int $attemptid
     */
    public static function delete_attempt(\context $context, int $attemptid): void {
        get_file_storage()->delete_area_files($context->id, self::COMPONENT, self::AREA, $attemptid);
    }
}
