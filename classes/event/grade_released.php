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

namespace quizaccess_qawana\event;

use mod_quiz\quiz_settings;

defined('MOODLE_INTERNAL') || die();

// Moodle 4.1: declares the 4.2+ class names used below.
\quizaccess_qawana\local\compat::aliases();

/**
 * The held grade of an attempt was released after reviewing its Qawana incidents.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grade_released extends \core\event\base {
    /**
     * Creates the event from the history row.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $row row from quizaccess_qawana_annul
     * @return self
     */
    public static function create_from_row(quiz_settings $quizobj, \stdClass $row): self {
        return self::create(($row->actorid ? [] : ['userid' => 0]) + [
            'context' => $quizobj->get_context(),
            'objectid' => $row->attemptid,
            'relateduserid' => $row->userid,
            'other' => [
                'quizid' => (int) $row->quizid,
                'historyid' => (int) $row->id,
                'grade' => $row->grade === null ? null : (float) $row->grade,
            ],
        ]);
    }

    /**
     * Static event data.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'quiz_attempts';
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventgradereleased', 'quizaccess_qawana');
    }

    /**
     * Description for the logs.
     *
     * @return string
     */
    public function get_description() {
        $grade = $this->other['grade'] === null ? '-' : format_float($this->other['grade'], 2);
        $who = $this->userid ? "The user with id '$this->userid'" : 'Qawana (automatic)';
        return "{$who} released the grade {$grade} of the attempt with id '$this->objectid' " .
            "of the user with id '$this->relateduserid' (quiz with course module id '$this->contextinstanceid').";
    }

    /**
     * Link to the attempt detail in the Qawana report.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url(
            '/mod/quiz/accessrule/qawana/attempt.php',
            ['cmid' => $this->contextinstanceid, 'attemptid' => $this->objectid]
        );
    }

    /**
     * Data validation.
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->relateduserid)) {
            throw new \coding_exception('Falta relateduserid.');
        }
        if (!isset($this->other['quizid'])) {
            throw new \coding_exception('Falta other[quizid].');
        }
    }

    /**
     * Id mapping when restoring backups.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'quiz_attempts', 'restore' => 'quiz_attempt'];
    }

    /**
     * Mapping of other ids.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return ['quizid' => ['db' => 'quiz', 'restore' => 'quiz'], 'historyid' => \core\event\base::NOT_MAPPED];
    }
}
