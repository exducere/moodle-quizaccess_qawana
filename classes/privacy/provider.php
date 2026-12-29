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
use quizaccess_qawana\local\annulment;
use quizaccess_qawana\local\evidence_store;

/**
 * Privacy provider: data sent to the external Qawana service, launches kept for a few hours,
 * attempt reviews, annulment history and evidence photos copied into Moodle.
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
     * Describes the personal data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_external_location_link('qawana', [
            'userid' => 'privacy:metadata:qawana:userid',
            'username' => 'privacy:metadata:qawana:username',
            'email' => 'privacy:metadata:qawana:email',
            'quizid' => 'privacy:metadata:qawana:quizid',
            'fullname' => 'privacy:metadata:qawana:fullname',
            'attemptid' => 'privacy:metadata:qawana:attemptid',
            'events' => 'privacy:metadata:qawana:events',
            'evidence' => 'privacy:metadata:qawana:evidence',
            'roomphotos' => 'privacy:metadata:qawana:roomphotos',
            'biometrics' => 'privacy:metadata:qawana:biometrics',
            'hardware' => 'privacy:metadata:qawana:hardware',
            'supportreports' => 'privacy:metadata:qawana:supportreports',
            'ignoredby' => 'privacy:metadata:qawana:ignoredby',
        ], 'privacy:metadata:qawana');
        $collection->add_external_location_link('qawana_recordings', [
            'userid' => 'privacy:metadata:qawana_recordings:userid',
            'attemptid' => 'privacy:metadata:qawana_recordings:attemptid',
            'video' => 'privacy:metadata:qawana_recordings:video',
        ], 'privacy:metadata:qawana_recordings');
        $collection->add_database_table('quizaccess_qawana_launch', [
            'userid' => 'privacy:metadata:launch:userid',
            'cmid' => 'privacy:metadata:launch:cmid',
            'sessionid' => 'privacy:metadata:launch:sessionid',
            'wstokenid' => 'privacy:metadata:launch:wstokenid',
            'timecreated' => 'privacy:metadata:launch:timecreated',
        ], 'privacy:metadata:launch');
        $collection->add_database_table('quizaccess_qawana_annul', [
            'userid' => 'privacy:metadata:annul:userid',
            'attemptid' => 'privacy:metadata:annul:attemptid',
            'reason' => 'privacy:metadata:annul:reason',
            'grade' => 'privacy:metadata:annul:grade',
            'actorid' => 'privacy:metadata:annul:actorid',
            'timecreated' => 'privacy:metadata:annul:timecreated',
        ], 'privacy:metadata:annul');
        $collection->add_database_table('quizaccess_qawana_check', [
            'userid' => 'privacy:metadata:check:userid',
            'attemptid' => 'privacy:metadata:check:attemptid',
            'incidents' => 'privacy:metadata:check:incidents',
        ], 'privacy:metadata:check');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:evidencefiles');
        return $collection;
    }

    /**
     * Contexts (quiz modules) with data of the user.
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
        $sql = "SELECT ctx.id
                  FROM {quizaccess_qawana_annul} a
                  JOIN {course_modules} cm ON cm.instance = a.quizid
                  JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
                  JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :level
                 WHERE a.userid = :userid OR a.actorid = :actorid";
        $list->add_from_sql($sql, ['level' => CONTEXT_MODULE, 'userid' => $userid, 'actorid' => $userid]);
        $sql = "SELECT ctx.id
                  FROM {quizaccess_qawana_check} c
                  JOIN {course_modules} cm ON cm.instance = c.quizid
                  JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
                  JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :level
                 WHERE c.userid = :userid";
        $list->add_from_sql($sql, ['level' => CONTEXT_MODULE, 'userid' => $userid]);
        // Evidence photos, also without an automatic review.
        $sql = "SELECT f.contextid
                  FROM {files} f
                 WHERE f.component = :component AND f.filearea = :filearea AND f.userid = :userid";
        $list->add_from_sql($sql, ['component' => evidence_store::COMPONENT, 'filearea' => evidence_store::AREA,
            'userid' => $userid]);
        return $list;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if ($context->contextlevel != CONTEXT_MODULE) {
            return;
        }
        $userlist->add_from_sql(
            'userid',
            'SELECT userid FROM {quizaccess_qawana_launch} WHERE cmid = :cmid',
            ['cmid' => $context->instanceid]
        );
        $quizid = self::quizid($context);
        if ($quizid) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {quizaccess_qawana_annul} WHERE quizid = :quizid',
                ['quizid' => $quizid]
            );
            $userlist->add_from_sql(
                'actorid',
                'SELECT actorid FROM {quizaccess_qawana_annul} WHERE quizid = :quizid AND actorid > 0',
                ['quizid' => $quizid]
            );
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {quizaccess_qawana_check} WHERE quizid = :quizid',
                ['quizid' => $quizid]
            );
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {files} WHERE contextid = :contextid AND component = :component
                    AND filearea = :filearea AND userid > 0',
                ['contextid' => $context->id, 'component' => evidence_store::COMPONENT, 'filearea' => evidence_store::AREA]
            );
        }
    }

    /**
     * Quiz id of a module context (or 0).
     *
     * @param \context $context
     * @return int
     */
    private static function quizid(\context $context): int {
        global $DB;
        if ($context->contextlevel != CONTEXT_MODULE) {
            return 0;
        }
        return (int) $DB->get_field_sql("SELECT cm.instance FROM {course_modules} cm
                JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz' WHERE cm.id = ?", [$context->instanceid]);
    }

    /**
     * Attempts of these users with evidence photos stored in a context. The owner is taken from the
     * photos and from the attempts, so photos of an attempt that no longer exists are included.
     *
     * @param \context $context
     * @param int[] $userids
     * @return int[] attempt ids
     */
    private static function evidence_attempts(\context $context, array $userids): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        [$filesql, $fileparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'f');
        [$attemptsql, $attemptparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'a');
        return array_map('intval', $DB->get_fieldset_sql(
            "SELECT DISTINCT f.itemid
               FROM {files} f
          LEFT JOIN {quiz_attempts} qa ON qa.id = f.itemid
              WHERE f.contextid = :contextid AND f.component = :component AND f.filearea = :filearea
                AND f.filename <> '.' AND (f.userid $filesql OR qa.userid $attemptsql)",
            ['contextid' => $context->id, 'component' => evidence_store::COMPONENT, 'filearea' => evidence_store::AREA]
                + $fileparams + $attemptparams
        ));
    }

    /**
     * Exports the user's data.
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
            $launches = $DB->get_records(
                'quizaccess_qawana_launch',
                ['userid' => $userid, 'cmid' => $context->instanceid],
                'timecreated'
            );
            $annuls = $DB->get_records_select(
                'quizaccess_qawana_annul',
                'quizid = ? AND (userid = ? OR actorid = ?)',
                [self::quizid($context), $userid, $userid],
                'timecreated'
            );
            $checks = $DB->get_records('quizaccess_qawana_check', ['quizid' => self::quizid($context), 'userid' => $userid]);
            $withphotos = self::evidence_attempts($context, [$userid]);
            if (!$launches && !$annuls && !$checks && !$withphotos) {
                continue;
            }
            foreach ($withphotos as $attemptid) {
                writer::with_context($context)->export_area_files(
                    [get_string('pluginname', 'quizaccess_qawana'), 'evidence', $attemptid],
                    evidence_store::COMPONENT,
                    evidence_store::AREA,
                    $attemptid
                );
            }
            $data = array_map(fn($l) => [
                'sessionid' => $l->sessionid,
                'timecreated' => transform::datetime($l->timecreated),
            ], array_values($launches));
            $history = array_map(fn($a) => [
                'attemptid' => $a->attemptid,
                'action' => $a->action,
                'reason' => $a->reason,
                'grade' => $a->grade,
                'byme' => transform::yesno($a->actorid == $userid),
                'timecreated' => transform::datetime($a->timecreated),
            ], array_values($annuls));
            writer::with_context($context)->export_data(
                [get_string('pluginname', 'quizaccess_qawana')],
                (object) ['launches' => $data, 'annulments' => $history,
                    'checks' => array_map(
                        fn($c) => ['attemptid' => $c->attemptid, 'incidents' => $c->incidents,
                        'decision' => $c->decision],
                        array_values($checks)
                    )]
            );
        }
    }

    /**
     * Deletes all data in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context->contextlevel == CONTEXT_MODULE) {
            $DB->delete_records('quizaccess_qawana_launch', ['cmid' => $context->instanceid]);
            $DB->delete_records('quizaccess_qawana_annul', ['quizid' => self::quizid($context)]);
            $DB->delete_records('quizaccess_qawana_check', ['quizid' => self::quizid($context)]);
            get_file_storage()->delete_area_files($context->id, 'quizaccess_qawana', 'evidence');
        }
    }

    /**
     * Deletes the reviews and copied photos of some users' attempts in a quiz.
     *
     * @param \context $context
     * @param int[] $userids
     */
    private static function delete_checks(\context $context, array $userids): void {
        global $DB;
        $quizid = self::quizid($context);
        if (!$quizid || !$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['quizid'] = $quizid;
        foreach (self::evidence_attempts($context, $userids) as $attemptid) {
            evidence_store::delete_attempt($context, $attemptid);
        }
        $DB->delete_records_select('quizaccess_qawana_check', "quizid = :quizid AND userid $insql", $params);
    }

    /**
     * Removes who annulled, reverted or released attempts of other students. The history stays,
     * because it is part of the student's record and explains their grade.
     *
     * @param int $quizid
     * @param int[] $userids teachers
     */
    private static function anonymise_actors(int $quizid, array $userids): void {
        global $DB;
        if (!$quizid || !$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $DB->set_field_select(
            'quizaccess_qawana_annul',
            'actorid',
            annulment::ANONYMOUS,
            "quizid = :quizid AND actorid $insql",
            $params + ['quizid' => $quizid]
        );
    }

    /**
     * Deletes the user's data in the approved contexts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist as $context) {
            if ($context->contextlevel == CONTEXT_MODULE) {
                $DB->delete_records('quizaccess_qawana_launch', ['userid' => $userid, 'cmid' => $context->instanceid]);
                $DB->delete_records('quizaccess_qawana_annul', ['userid' => $userid, 'quizid' => self::quizid($context)]);
                self::anonymise_actors(self::quizid($context), [$userid]);
                self::delete_checks($context, [$userid]);
            }
        }
    }

    /**
     * Deletes the data of several users in a context.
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
        unset($params['cmid']);
        $params['quizid'] = self::quizid($context);
        $DB->delete_records_select('quizaccess_qawana_annul', "quizid = :quizid AND userid $insql", $params);
        self::anonymise_actors($params['quizid'], $userlist->get_userids());
        self::delete_checks($context, $userlist->get_userids());
    }
}
