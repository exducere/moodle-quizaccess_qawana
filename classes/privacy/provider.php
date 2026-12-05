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

namespace quizaccess_qawana\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacidad: el id de usuario sale hacia Qawana, y se guardan lanzamientos
 * (quién abrió qué cuestionario en la app) durante unas horas.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
        \core_privacy\local\metadata\provider,
        \core_privacy\local\request\core_userlist_provider,
        \core_privacy\local\request\plugin\provider {

    /**
     * Describe los datos personales.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_external_location_link('qawana', [
            'userid' => 'privacy:metadata:qawana:userid',
            'quizid' => 'privacy:metadata:qawana:quizid',
        ], 'privacy:metadata:qawana');
        $collection->add_database_table('quizaccess_qawana_launch', [
            'userid' => 'privacy:metadata:launch:userid',
            'cmid' => 'privacy:metadata:launch:cmid',
            'sessionid' => 'privacy:metadata:launch:sessionid',
            'wstokenid' => 'privacy:metadata:launch:wstokenid',
            'timecreated' => 'privacy:metadata:launch:timecreated',
        ], 'privacy:metadata:launch');
        return $collection;
    }

    /**
     * Contextos (módulos de cuestionario) con lanzamientos del usuario.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $sql = "SELECT ctx.id
                  FROM {quizaccess_qawana_launch} l
                  JOIN {context} ctx ON ctx.instanceid = l.cmid AND ctx.contextlevel = :level
                 WHERE l.userid = :userid";
        $list = new contextlist();
        $list->add_from_sql($sql, ['level' => CONTEXT_MODULE, 'userid' => $userid]);
        return $list;
    }

    /**
     * Usuarios con lanzamientos en un contexto.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if ($context->contextlevel != CONTEXT_MODULE) {
            return;
        }
        $userlist->add_from_sql('userid',
            'SELECT userid FROM {quizaccess_qawana_launch} WHERE cmid = :cmid', ['cmid' => $context->instanceid]);
    }

    /**
     * Exporta los lanzamientos del usuario.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist as $context) {
            if ($context->contextlevel != CONTEXT_MODULE) {
                continue;
            }
            $launches = $DB->get_records('quizaccess_qawana_launch',
                ['userid' => $userid, 'cmid' => $context->instanceid], 'timecreated');
            if (!$launches) {
                continue;
            }
            $data = array_map(fn($l) => [
                'sessionid' => $l->sessionid,
                'timecreated' => transform::datetime($l->timecreated),
            ], array_values($launches));
            writer::with_context($context)->export_data(
                [get_string('pluginname', 'quizaccess_qawana')], (object) ['launches' => $data]);
        }
    }

    /**
     * Borra todos los lanzamientos de un contexto.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context->contextlevel == CONTEXT_MODULE) {
            $DB->delete_records('quizaccess_qawana_launch', ['cmid' => $context->instanceid]);
        }
    }

    /**
     * Borra los lanzamientos del usuario en los contextos aprobados.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist as $context) {
            if ($context->contextlevel == CONTEXT_MODULE) {
                $DB->delete_records('quizaccess_qawana_launch', ['userid' => $userid, 'cmid' => $context->instanceid]);
            }
        }
    }

    /**
     * Borra los lanzamientos de varios usuarios en un contexto.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $context = $userlist->get_context();
        if ($context->contextlevel != CONTEXT_MODULE || !$userlist->get_userids()) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
        $params['cmid'] = $context->instanceid;
        $DB->delete_records_select('quizaccess_qawana_launch', "cmid = :cmid AND userid $insql", $params);
    }
}
