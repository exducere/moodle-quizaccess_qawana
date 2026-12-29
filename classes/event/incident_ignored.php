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

/**
 * A teacher ignored a Qawana incident of an attempt, giving a reason.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class incident_ignored extends \core\event\base {
    /**
     * Static event data.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventincidentignored', 'quizaccess_qawana');
    }

    /**
     * Description for the logs.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' ignored a '{$this->other['type']}' incident of the Qawana session " .
            "'{$this->other['sessionid']}' of the user with id '$this->relateduserid' " .
            "(quiz with course module id '$this->contextinstanceid').";
    }

    /**
     * Link to the attempt detail in the Qawana report.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url(
            '/mod/quiz/accessrule/qawana/attempt.php',
            ['cmid' => $this->contextinstanceid, 'session' => $this->other['sessionid']]
        );
    }

    /**
     * Data validation.
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->relateduserid)) {
            throw new \coding_exception('The \'relateduserid\' must be set.');
        }
        foreach (['quizid', 'sessionid', 'type'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '{$key}' value must be set in other.");
            }
        }
    }

    /**
     * Mapping of other ids when restoring backups.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return [
            'quizid' => ['db' => 'quiz', 'restore' => 'quiz'],
            'attemptid' => ['db' => 'quiz_attempts', 'restore' => 'quiz_attempt'],
        ];
    }
}
