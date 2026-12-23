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
 * Separate groups in the Qawana report: which students a teacher may see and act on.
 *
 * Same rule as Moodle: in separate groups mode (of the quiz or forced by the course), a user without
 * moodle/site:accessallgroups only has access to the members of their own groups, within the grouping of
 * the quiz. In any other mode there is no restriction. Every page that lists students, shows their
 * captures or recordings, or changes their grade goes through this class. The scheduled task that
 * reviews attempts does not: it works for the whole quiz.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class group_access {
    /**
     * Is the current user limited to their own groups in this quiz?
     *
     * @param \stdClass|\cm_info $cm course module of the quiz
     * @return bool
     */
    public static function restricted($cm): bool {
        return (int) groups_get_activity_groupmode($cm) === SEPARATEGROUPS
            && !has_capability('moodle/site:accessallgroups', \context_module::instance($cm->id));
    }

    /**
     * Users the current user may see in this quiz: the members of their groups and themself (their
     * own previews).
     *
     * @param \stdClass|\cm_info $cm course module of the quiz
     * @return array<int, bool>|null userid => true, or null if there is no restriction
     */
    public static function visible_users($cm): ?array {
        global $DB, $USER;
        if (!self::restricted($cm)) {
            return null;
        }
        $visible = [(int) $USER->id => true];
        $groups = groups_get_activity_allowed_groups($cm);
        if ($groups) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($groups));
            foreach ($DB->get_fieldset_select('groups_members', 'userid', "groupid $insql", $params) as $userid) {
                $visible[(int) $userid] = true;
            }
        }
        return $visible;
    }

    /**
     * Is the current user limited to their own groups without belonging to any?
     *
     * @param \stdClass|\cm_info $cm course module of the quiz
     * @return bool
     */
    public static function without_groups($cm): bool {
        return self::restricted($cm) && !groups_get_activity_allowed_groups($cm);
    }

    /**
     * May the current user see the data of that student in this quiz?
     *
     * @param \stdClass|\cm_info $cm course module of the quiz
     * @param int $userid student (0 = unknown: only without restriction)
     * @return bool
     */
    public static function can_access($cm, int $userid): bool {
        $visible = self::visible_users($cm);
        return $visible === null || isset($visible[$userid]);
    }

    /**
     * Stops the request if the current user may not see the data of that student.
     *
     * @param \stdClass|\cm_info $cm course module of the quiz
     * @param int $userid student (0 = unknown: only without restriction)
     * @throws \required_capability_exception
     */
    public static function require_access($cm, int $userid): void {
        if (!self::can_access($cm, $userid)) {
            throw new \required_capability_exception(
                \context_module::instance($cm->id),
                'moodle/site:accessallgroups',
                'nopermissions',
                ''
            );
        }
    }
}
