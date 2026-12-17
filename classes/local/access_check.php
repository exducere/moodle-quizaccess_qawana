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

use mod_quiz\access_manager;
use mod_quiz\quiz_settings;

defined('MOODLE_INTERNAL') || die();

// Moodle 4.1: declares the 4.2+ class names used below.
\quizaccess_qawana\local\compat::aliases();

/**
 * Moodle's access rule manager, with every rule of the quiz
 * (dates with overrides, attempts, password, network, delay between attempts...)
 * except two:
 *
 * - Qawana's own rule, which only requires the app (this avoids recursion);
 * - Safe Exam Browser's rule, whose prevent_access() changes the page layout and
 *   may redirect. It is evaluated separately, without side effects, in {@see access::status()}.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access_check extends access_manager {
    /** @var bool Safe Exam Browser was enabled in the quiz. */
    public $sebactive = false;

    /**
     * Builds the manager without the Qawana and Safe Exam Browser rules.
     *
     * @param quiz_settings $quizobj quiz with the user's overrides already applied
     * @param int $timenow
     * @param bool $canignoretimelimits
     */
    public function __construct(quiz_settings $quizobj, int $timenow, bool $canignoretimelimits) {
        parent::__construct($quizobj, $timenow, $canignoretimelimits);
        $this->sebactive = isset($this->rules['quizaccess_seb']);
        unset($this->rules['quizaccess_qawana'], $this->rules['quizaccess_seb']);
    }
}
