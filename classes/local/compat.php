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
 * Compatibility with Moodle 4.1 LTS.
 *
 * The plugin is written against the class names of Moodle 4.2 and later (mod_quiz\quiz_settings,
 * mod_quiz\quiz_attempt, mod_quiz\access_manager, mod_quiz\local\access_rule_base and
 * core_external\*). Moodle 4.1 has the same classes under their old global names (quiz,
 * quiz_attempt, quiz_access_manager, quiz_access_rule_base, external_api...): {@see self::aliases()}
 * declares the new names for them. On Moodle 4.2+ it does nothing.
 *
 * The few calls whose API changed (grade calculator, web service tokens, Safe Exam Browser) go
 * through the static helpers of this class.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class compat {
    /** @var bool aliases already checked in this request */
    private static $done = false;

    /**
     * Declares the Moodle 4.2+ class names on Moodle 4.1. Safe to call many times.
     */
    public static function aliases(): void {
        global $CFG;
        if (self::$done) {
            return;
        }
        self::$done = true;

        if (!class_exists('mod_quiz\quiz_settings')) {
            // Moodle 4.1: the quiz classes live in mod/quiz/*.php under global names.
            require_once($CFG->dirroot . '/mod/quiz/locallib.php');
            require_once($CFG->dirroot . '/mod/quiz/attemptlib.php');
            require_once($CFG->dirroot . '/mod/quiz/accessmanager.php');
            require_once($CFG->dirroot . '/mod/quiz/accessrule/accessrulebase.php');
            class_alias(\quiz::class, 'mod_quiz\quiz_settings');
            class_alias(\quiz_attempt::class, 'mod_quiz\quiz_attempt');
            class_alias(\quiz_access_manager::class, 'mod_quiz\access_manager');
            class_alias(\quiz_access_rule_base::class, 'mod_quiz\local\access_rule_base');
        }

        if (!class_exists('core_external\external_api')) {
            // Moodle 4.1: the web service classes live in lib/externallib.php.
            require_once($CFG->libdir . '/externallib.php');
            $names = ['external_api', 'external_function_parameters', 'external_value', 'external_single_structure',
                'external_multiple_structure'];
            foreach ($names as $name) {
                class_alias($name, 'core_external\\' . $name);
            }
        }
    }

    /**
     * Recomputes the student's final quiz grade and pushes it to the gradebook.
     *
     * @param \mod_quiz\quiz_settings $quizobj
     * @param int $userid
     */
    public static function recompute_final_grade($quizobj, int $userid): void {
        global $CFG;
        if (method_exists($quizobj, 'get_grade_calculator')) {
            $quizobj->get_grade_calculator()->recompute_final_grade($userid);
            return;
        }
        // Moodle 4.1.
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $quiz = $quizobj->get_quiz();
        quiz_save_best_grade($quiz, $userid);
    }

    /**
     * Recomputes the total marks of the quiz (sum of its slots).
     *
     * @param \mod_quiz\quiz_settings $quizobj
     */
    public static function recompute_quiz_sumgrades($quizobj): void {
        global $CFG;
        if (method_exists($quizobj, 'get_grade_calculator')) {
            $quizobj->get_grade_calculator()->recompute_quiz_sumgrades();
            return;
        }
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        quiz_update_sumgrades($quizobj->get_quiz());
    }

    /**
     * Recomputes the marks of every attempt of the quiz (a Moodle regrade does this).
     *
     * @param \mod_quiz\quiz_settings $quizobj
     */
    public static function recompute_all_attempt_sumgrades($quizobj): void {
        global $CFG;
        if (method_exists($quizobj, 'get_grade_calculator')) {
            $quizobj->get_grade_calculator()->recompute_all_attempt_sumgrades();
            return;
        }
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        quiz_update_all_attempt_sumgrades($quizobj->get_quiz());
    }

    /**
     * Creates a web service token (core_external\util::generate_token on 4.2+).
     *
     * @param int $tokentype EXTERNAL_TOKEN_PERMANENT or EXTERNAL_TOKEN_EMBEDDED
     * @param \stdClass $service row of external_services
     * @param int $userid
     * @param \context $context
     * @param int $validuntil
     * @param string $name token name (shown to the user on 4.2+; ignored on 4.1)
     * @return string the token
     */
    public static function generate_token(
        int $tokentype,
        \stdClass $service,
        int $userid,
        \context $context,
        int $validuntil,
        string $name
    ): string {
        global $CFG;
        if (class_exists('core_external\util')) {
            return \core_external\util::generate_token($tokentype, $service, $userid, $context, $validuntil, '', $name);
        }
        require_once($CFG->libdir . '/externallib.php');
        return external_generate_token($tokentype, $service, $userid, $context, $validuntil, '');
    }

    /**
     * Finishes and grades an attempt with the answers already saved.
     *
     * @param \mod_quiz\quiz_attempt $attempt
     * @param int $now
     */
    public static function finish_attempt($attempt, int $now): void {
        if (method_exists($attempt, 'process_grade_submission')) {
            // Moodle 5.0+: process_finish() is deprecated.
            $attempt->process_submit($now, false);
            $attempt->process_grade_submission($now);
            return;
        }
        $attempt->process_finish($now, false);
    }

    /**
     * Can the current user skip Safe Exam Browser's own check in this quiz?
     *
     * @param \mod_quiz\quiz_settings $quizobj
     * @return bool
     */
    public static function seb_can_bypass($quizobj): bool {
        if (class_exists('quizaccess_seb\seb_access_manager')) {
            $seb = new \quizaccess_seb\seb_access_manager($quizobj);
        } else {
            // Moodle 4.1 name.
            $seb = new \quizaccess_seb\access_manager($quizobj);
        }
        return $seb->can_bypass_seb();
    }
}
