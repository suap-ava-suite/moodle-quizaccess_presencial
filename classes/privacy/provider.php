<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// This program is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Privacy provider for the Presencial quiz access rule.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_presencial\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use quizaccess_presencial\local\invitation;
use quizaccess_presencial\local\quiz_lock;

/**
 * Describe, export, and remove persisted personal data stored by the plugin.
 *
 * This includes delegations, invitation lifecycle data, and student release requests.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe personal data stored for delegations, invitations, and release requests.
     *
     * @param collection $collection Metadata collection.
     * @return collection Metadata collection.
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            'quizaccess_presencial_delegation',
            [
                'quizid' => 'privacy:metadata:delegation:quizid',
                'userid' => 'privacy:metadata:delegation:userid',
                'origin' => 'privacy:metadata:delegation:origin',
                'timecreated' => 'privacy:metadata:delegation:timecreated',
                'timemodified' => 'privacy:metadata:delegation:timemodified',
                'timerevoked' => 'privacy:metadata:delegation:timerevoked',
                'revokedby' => 'privacy:metadata:delegation:revokedby',
            ],
            'privacy:metadata:delegation',
        );
        $collection->add_database_table('quizaccess_presencial_invite', [
            'quizid' => 'privacy:metadata:invite:quizid',
            'createdby' => 'privacy:metadata:invite:createdby',
            'generation' => 'privacy:metadata:invite:generation',
            'state' => 'privacy:metadata:invite:state',
            'tokenhash' => 'privacy:metadata:invite:tokenhash',
            'tokenencrypted' => 'privacy:metadata:invite:tokenencrypted',
            'timecreated' => 'privacy:metadata:invite:timecreated',
            'timemodified' => 'privacy:metadata:invite:timemodified',
            'timeexpires' => 'privacy:metadata:invite:timeexpires',
        ], 'privacy:metadata:invite');
        $collection->add_database_table('quizaccess_presencial_req', [
            'preauthorizationid' => 'privacy:metadata:request:preauthorizationid',
            'active' => 'privacy:metadata:request:active',
            'userid' => 'privacy:metadata:request:userid',
            'quizid' => 'privacy:metadata:request:quizid',
            'attemptnumber' => 'privacy:metadata:request:attemptnumber',
            'state' => 'privacy:metadata:request:state',
            'rejectionreason' => 'privacy:metadata:request:rejectionreason',
            'qrtokenhash' => 'privacy:metadata:request:qrtokenhash',
            'qrexpiresat' => 'privacy:metadata:request:qrexpiresat',
            'timecreated' => 'privacy:metadata:request:timecreated',
            'expiresat' => 'privacy:metadata:request:expiresat',
            'timemodified' => 'privacy:metadata:request:timemodified',
        ], 'privacy:metadata:request');
        $collection->add_database_table('quizaccess_presencial_preauth', [
            'quizid' => 'privacy:metadata:preauthorization:quizid',
            'userid' => 'privacy:metadata:preauthorization:userid',
            'createdby' => 'privacy:metadata:preauthorization:createdby',
            'revokedby' => 'privacy:metadata:preauthorization:revokedby',
            'timecreated' => 'privacy:metadata:preauthorization:timecreated',
            'timemodified' => 'privacy:metadata:preauthorization:timemodified',
            'timerevoked' => 'privacy:metadata:preauthorization:timerevoked',
        ], 'privacy:metadata:preauthorization');
        $collection->add_database_table('quizaccess_presencial_incident', [
            'quizid' => 'privacy:metadata:incident:quizid',
            'attemptid' => 'privacy:metadata:incident:attemptid',
            'userid' => 'privacy:metadata:incident:userid',
            'attemptnumber' => 'privacy:metadata:incident:attemptnumber',
            'description' => 'privacy:metadata:incident:description',
            'action' => 'privacy:metadata:incident:action',
            'noteid' => 'privacy:metadata:incident:noteid',
            'createdby' => 'privacy:metadata:incident:createdby',
            'timecreated' => 'privacy:metadata:incident:timecreated',
        ], 'privacy:metadata:incident');
        $collection->add_subsystem_link('core_notes', [], 'privacy:metadata:notes');
        $collection->add_subsystem_link('tool_log', [], 'privacy:metadata:log');
        return $collection;
    }

    /**
     * Find quiz contexts containing a user's delegations, invitation, or release requests.
     *
     * @param int $userid User id.
     * @return contextlist Contexts containing data.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        if ($userid <= 0) {
            return $contextlist;
        }
        $contextlist->add_from_sql(
            self::context_sql('d.userid = :userid OR d.revokedby = :userid2'),
            [
                'userid' => $userid,
                'userid2' => $userid,
                'modulename' => 'quiz',
                'contextlevel' => CONTEXT_MODULE,
            ],
        );
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid
                  JOIN {modules} m ON m.id = cm.module
                  JOIN {quizaccess_presencial_invite} i ON i.quizid = cm.instance
                 WHERE ctx.contextlevel = :contextlevel
                   AND m.name = :modname AND i.createdby = :userid";
        $contextlist->add_from_sql($sql, [
            'contextlevel' => CONTEXT_MODULE,
            'modname' => 'quiz',
            'userid' => $userid,
        ]);
        $contextlist->add_from_sql(
            "SELECT ctx.id
               FROM {context} ctx
               JOIN {course_modules} cm ON cm.id = ctx.instanceid
               JOIN {modules} m ON m.id = cm.module AND m.name = :modname
               JOIN {quizaccess_presencial_req} r ON r.quizid = cm.instance
              WHERE ctx.contextlevel = :contextlevel AND r.userid = :userid",
            [
                'contextlevel' => CONTEXT_MODULE,
                'modname' => 'quiz',
                'userid' => $userid,
            ],
        );
        $contextlist->add_from_sql(
            "SELECT ctx.id
               FROM {context} ctx
               JOIN {course_modules} cm ON cm.id = ctx.instanceid
               JOIN {modules} m ON m.id = cm.module AND m.name = :modname
               JOIN {quizaccess_presencial_preauth} p ON p.quizid = cm.instance
              WHERE ctx.contextlevel = :contextlevel
                AND (p.userid = :student OR p.createdby = :creator OR p.revokedby = :revoker)",
            ['contextlevel' => CONTEXT_MODULE, 'modname' => 'quiz',
                'student' => $userid, 'creator' => $userid, 'revoker' => $userid],
        );
        $contextlist->add_from_sql(
            "SELECT ctx.id
               FROM {context} ctx
               JOIN {course_modules} cm ON cm.id = ctx.instanceid
               JOIN {modules} m ON m.id = cm.module AND m.name = :modname
               JOIN {quizaccess_presencial_incident} inc ON inc.quizid = cm.instance
              WHERE ctx.contextlevel = :contextlevel
                AND (inc.userid = :userid OR inc.createdby = :userid2)",
            [
                'contextlevel' => CONTEXT_MODULE,
                'modname' => 'quiz',
                'userid' => $userid,
                'userid2' => $userid,
            ],
        );
        return $contextlist;
    }

    /**
     * List users with delegation data or the current invitation in a quiz module context.
     *
     * @param userlist $userlist User list.
     */
    public static function get_users_in_context(userlist $userlist): void {
        $quizid = self::quizid_for_context($userlist->get_context());
        if (!$quizid) {
            return;
        }
        $userlist->add_from_sql(
            'userid',
            'SELECT userid FROM {quizaccess_presencial_delegation} WHERE quizid = :quizid',
            ['quizid' => $quizid],
        );
        $userlist->add_from_sql(
            'revokedby',
            'SELECT revokedby FROM {quizaccess_presencial_delegation}
              WHERE quizid = :quizid AND revokedby <> 0',
            ['quizid' => $quizid],
        );
        $userlist->add_from_sql(
            'createdby',
            'SELECT createdby FROM {quizaccess_presencial_invite} WHERE quizid = :quizid AND createdby > 0',
            ['quizid' => $quizid],
        );
        $userlist->add_from_sql(
            'userid',
            'SELECT userid FROM {quizaccess_presencial_req} WHERE quizid = :quizid',
            ['quizid' => $quizid],
        );
        foreach (['userid', 'createdby', 'revokedby'] as $field) {
            $userlist->add_from_sql(
                $field,
                "SELECT {$field} FROM {quizaccess_presencial_preauth} WHERE quizid = :quizid AND {$field} > 0",
                ['quizid' => $quizid]
            );
        }
        $userlist->add_from_sql(
            'userid',
            'SELECT userid FROM {quizaccess_presencial_incident} WHERE quizid = :quizid',
            ['quizid' => $quizid],
        );
        $userlist->add_from_sql(
            'createdby',
            'SELECT createdby FROM {quizaccess_presencial_incident}
              WHERE quizid = :quizid AND createdby > 0',
            ['quizid' => $quizid],
        );
    }

    /**
     * Export a user's delegation data and the lifecycle data of the user's invitation, never its secret.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        $userid = (int) $contextlist->get_user()->id;
        if ($userid <= 0) {
            return;
        }
        foreach ($contextlist->get_contexts() as $context) {
            $quizid = self::quizid_for_context($context);
            if (!$quizid) {
                continue;
            }
            $records = $DB->get_recordset_select(
                'quizaccess_presencial_delegation',
                'quizid = :quizid AND (userid = :userid OR revokedby = :userid2)',
                ['quizid' => $quizid, 'userid' => $userid, 'userid2' => $userid],
                'id ASC',
            );
            $index = 0;
            try {
                foreach ($records as $record) {
                    $index++;
                    writer::with_context($context)->export_data(
                        [
                            get_string('pluginname', 'quizaccess_presencial'),
                            get_string('privacy:exportpath:delegation', 'quizaccess_presencial'),
                            $index,
                        ],
                        (object) [
                            'quizid' => $record->quizid,
                            'userid' => $record->userid,
                            'origin' => $record->origin,
                            'timecreated' => transform::datetime($record->timecreated),
                            'timemodified' => transform::datetime($record->timemodified),
                            'timerevoked' => $record->timerevoked ? transform::datetime($record->timerevoked) : null,
                            'revokedby' => $record->revokedby,
                        ],
                    );
                }
            } finally {
                $records->close();
            }

            $grants = $DB->get_records_select(
                'quizaccess_presencial_preauth',
                'quizid = :quizid AND (userid = :student OR createdby = :creator OR revokedby = :revoker)',
                ['quizid' => $quizid, 'student' => $userid, 'creator' => $userid, 'revoker' => $userid],
                'id ASC'
            );
            $index = 0;
            foreach ($grants as $grant) {
                writer::with_context($context)->export_data([
                    get_string('pluginname', 'quizaccess_presencial'),
                    get_string('privacy:exportpath:preauthorization', 'quizaccess_presencial'), ++$index,
                ], (object) [
                    'id' => (int) $grant->id,
                    'quizid' => (int) $grant->quizid,
                    'userid' => (int) $grant->userid,
                    'createdby' => (int) $grant->createdby,
                    'revokedby' => (int) $grant->revokedby,
                    'timecreated' => transform::datetime($grant->timecreated),
                    'timemodified' => transform::datetime($grant->timemodified),
                    'timerevoked' => $grant->timerevoked ? transform::datetime($grant->timerevoked) : null,
                ]);
            }

            $record = $DB->get_record('quizaccess_presencial_invite', [
                'quizid' => $quizid, 'createdby' => $userid,
            ], 'state,generation,timecreated,timemodified,timeexpires');
            if ($record) {
                $data = (object) [
                    'state' => $record->state,
                    'generation' => (int) $record->generation,
                    'timecreated' => transform::datetime($record->timecreated),
                    'timemodified' => transform::datetime($record->timemodified),
                    'timeexpires' => $record->timeexpires ? transform::datetime($record->timeexpires) : null,
                ];
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'quizaccess_presencial')],
                    $data,
                );
            }
            $requests = $DB->get_recordset('quizaccess_presencial_req', [
                'quizid' => $quizid,
                'userid' => $userid,
            ], 'timecreated ASC');
            $index = 0;
            try {
                foreach ($requests as $request) {
                    $index++;
                    writer::with_context($context)->export_data(
                        [
                            get_string('pluginname', 'quizaccess_presencial'),
                            get_string('privacy:exportpath:request', 'quizaccess_presencial'),
                            $index,
                        ],
                        (object) [
                            'quizid' => (int) $request->quizid,
                            'preauthorizationid' => isset($request->preauthorizationid) ? (int) $request->preauthorizationid : null,
                            'origin' => empty($request->preauthorizationid) ? 'inperson' : 'preauthorization',
                            'attemptnumber' => (int) $request->attemptnumber,
                            'active' => transform::yesno(!empty($request->active)),
                            'state' => $request->state,
                            'rejectionreason' => (string) ($request->rejectionreason ?? ''),
                            'timecreated' => transform::datetime($request->timecreated),
                            'expiresat' => transform::datetime($request->expiresat),
                            'qrexpiresat' => empty($request->qrexpiresat) ? null : transform::datetime($request->qrexpiresat),
                            'timemodified' => transform::datetime($request->timemodified),
                        ],
                    );
                }
            } finally {
                $requests->close();
            }
            $incidents = $DB->get_recordset_select(
                'quizaccess_presencial_incident',
                'quizid = :quizid AND (userid = :userid OR createdby = :userid2)',
                ['quizid' => $quizid, 'userid' => $userid, 'userid2' => $userid],
                'timecreated ASC, id ASC',
            );
            $index = 0;
            try {
                foreach ($incidents as $incident) {
                    $index++;
                    writer::with_context($context)->export_data(
                        [
                            get_string('pluginname', 'quizaccess_presencial'),
                            get_string('privacy:exportpath:incident', 'quizaccess_presencial'),
                            $index,
                        ],
                        (object) [
                            'quizid' => (int) $incident->quizid,
                            'attemptid' => (int) $incident->attemptid,
                            'userid' => (int) $incident->userid,
                            'attemptnumber' => (int) $incident->attemptnumber,
                            'description' => (string) $incident->description,
                            'action' => (string) $incident->action,
                            'noteid' => $incident->noteid !== null ? (int) $incident->noteid : null,
                            'createdby' => (int) $incident->createdby,
                            'timecreated' => transform::datetime($incident->timecreated),
                        ],
                    );
                }
            } finally {
                $incidents->close();
            }
        }
    }

    /**
     * Delete all plugin data in a quiz module context and anonymize invitation data.
     *
     * @param \context $context Module context.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;

        $quizid = self::quizid_for_context($context);
        if (!$quizid) {
            return;
        }
        quiz_lock::execute($quizid, function () use ($DB, $quizid, $context): void {
            $DB->delete_records('quizaccess_presencial_incident', ['quizid' => $quizid]);
            $DB->delete_records('quizaccess_presencial_delegation', ['quizid' => $quizid]);
            $DB->delete_records('quizaccess_presencial_req', ['quizid' => $quizid]);
            $DB->delete_records('quizaccess_presencial_preauth', ['quizid' => $quizid]);
            invitation::erase_user_data($context->instanceid);
        });
    }

    /**
     * Delete one user's delegation data and anonymize the user's invitation in approved quiz contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;

        $userid = (int) $contextlist->get_user()->id;
        if ($userid <= 0) {
            return;
        }
        foreach ($contextlist->get_contexts() as $context) {
            $quizid = self::quizid_for_context($context);
            if (!$quizid) {
                continue;
            }
            quiz_lock::execute($quizid, function () use ($DB, $quizid, $userid, $context): void {
                $DB->delete_records('quizaccess_presencial_delegation', ['quizid' => $quizid, 'userid' => $userid]);
                $DB->set_field_select(
                    'quizaccess_presencial_delegation',
                    'revokedby',
                    0,
                    'quizid = :quizid AND revokedby = :userid',
                    ['quizid' => $quizid, 'userid' => $userid],
                );
                $DB->delete_records('quizaccess_presencial_req', ['quizid' => $quizid, 'userid' => $userid]);
                $DB->delete_records('quizaccess_presencial_incident', ['quizid' => $quizid, 'userid' => $userid]);
                $DB->set_field_select(
                    'quizaccess_presencial_incident',
                    'createdby',
                    0,
                    'quizid = :quizid AND createdby = :userid',
                    ['quizid' => $quizid, 'userid' => $userid],
                );
                self::erase_preauthorizations($quizid, [$userid]);
                invitation::erase_user_data($context->instanceid, [$userid]);
            });
        }
    }

    /**
     * Delete multiple users' plugin data and anonymize their invitation in one quiz context.
     *
     * Invitation data is erased only if the current invitation still belongs to an approved user.
     *
     * @param approved_userlist $userlist Approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;

        $context = $userlist->get_context();
        $userids = array_map('intval', $userlist->get_userids());
        $quizid = self::quizid_for_context($context);
        if (!$userids || !$quizid) {
            return;
        }
        quiz_lock::execute($quizid, function () use ($DB, $quizid, $userids, $context): void {
            [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'userid');
            $params['quizid'] = $quizid;
            $DB->delete_records_select(
                'quizaccess_presencial_delegation',
                "quizid = :quizid AND userid {$insql}",
                $params,
            );
            $DB->set_field_select(
                'quizaccess_presencial_delegation',
                'revokedby',
                0,
                "quizid = :quizid AND revokedby {$insql}",
                $params,
            );
            $DB->delete_records_select(
                'quizaccess_presencial_req',
                "quizid = :quizid AND userid {$insql}",
                $params,
            );
            $DB->delete_records_select(
                'quizaccess_presencial_incident',
                "quizid = :quizid AND userid {$insql}",
                $params,
            );
            $DB->set_field_select(
                'quizaccess_presencial_incident',
                'createdby',
                0,
                "quizid = :quizid AND createdby {$insql}",
                $params,
            );
            self::erase_preauthorizations($quizid, $userids);
            invitation::erase_user_data($context->instanceid, $userids);
        });
    }

    /**
     * Delete student grants and anonymize the selected managers' actions.
     *
     * @param int $quizid Quiz id, already locked.
     * @param int[] $userids Approved users.
     */
    private static function erase_preauthorizations(int $quizid, array $userids): void {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'preauthuser');
        $params['quizid'] = $quizid;
        $DB->delete_records_select('quizaccess_presencial_preauth', "quizid = :quizid AND userid {$insql}", $params);
        foreach (['createdby', 'revokedby'] as $field) {
            $DB->set_field_select(
                'quizaccess_presencial_preauth',
                $field,
                0,
                "quizid = :quizid AND {$field} {$insql}",
                $params
            );
        }
    }

    /**
     * Build the delegation context query shared by privacy lookups.
     *
     * @param string $condition User data condition.
     * @return string SQL query.
     */
    private static function context_sql(string $condition): string {
        return "SELECT c.id
                  FROM {quizaccess_presencial_delegation} d
                  JOIN {quiz} q ON q.id = d.quizid
                  JOIN {course_modules} cm ON cm.instance = q.id
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
                  JOIN {context} c ON c.instanceid = cm.id AND c.contextlevel = :contextlevel
                 WHERE {$condition}";
    }

    /**
     * Resolve only module contexts belonging to an actual quiz.
     *
     * @param \context $context Requested context.
     * @return int Quiz ID, or zero for another context.
     */
    private static function quizid_for_context(\context $context): int {
        global $DB;

        if ($context->contextlevel !== CONTEXT_MODULE) {
            return 0;
        }
        $sql = "SELECT cm.instance
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module
                 WHERE cm.id = :cmid AND m.name = :modname";
        return (int) $DB->get_field_sql($sql, ['cmid' => $context->instanceid, 'modname' => 'quiz']);
    }
}
