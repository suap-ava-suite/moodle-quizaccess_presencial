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

namespace quizaccess_presencial\local;

/**
 * Manage individual preauthorizations independently of quiz dates and rule enablement.
 *
 * @package quizaccess_presencial
 * @copyright 2026 SUAP AVA Suite
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class preauthorization_manager {
    /**
     * Grant once to each eligible student, preserving all revoked grants.
     *
     * @param int $quizid Quiz id.
     * @param int[] $userids Students.
     * @param int $actorid Manager.
     * @return \stdClass[] Grants keyed by student id.
     */
    public static function grant_users(int $quizid, array $userids, int $actorid): array {
        global $DB;

        $context = self::context($quizid);
        require_capability('mod/quiz:manage', $context, $actorid);
        $result = quiz_lock::execute($quizid, function () use ($quizid, $userids, $actorid, $context, $DB) {
            if (!management_authority::recheck($context, $actorid)) {
                return new \required_capability_exception($context, 'mod/quiz:manage', 'nopermissions', '');
            }
            $userids = array_unique(array_map('intval', $userids));
            foreach ($userids as $userid) {
                if (
                    !$DB->record_exists('user', ['id' => $userid, 'deleted' => 0]) ||
                        !has_capability('mod/quiz:attempt', $context, $userid)
                ) {
                    return new \moodle_exception('ineligiblestudent', 'quizaccess_presencial');
                }
            }
            sort($userids, SORT_NUMERIC);
            $result = [];
            $now = \core\di::get(\core\clock::class)->time();
            foreach ($userids as $userid) {
                $grant = self::find_for_student($quizid, $userid);
                if (!$grant) {
                    $grant = (object) [
                        'quizid' => $quizid,
                        'userid' => $userid,
                        'createdby' => $actorid,
                        'timecreated' => $now,
                        'timemodified' => $now,
                        'timerevoked' => 0,
                        'revokedby' => 0,
                    ];
                    $grant->id = $DB->insert_record('quizaccess_presencial_preauth', $grant);
                    self::trigger_event($grant, $actorid, false);
                }
                (new release_request_service())->authorize_pending_for_student($quizid, $userid);
                $result[$userid] = $grant;
            }
            return $result;
        });
        if ($result instanceof \moodle_exception) {
            throw $result;
        }
        return $result;
    }

    /**
     * Revoke a grant without removing its history.
     *
     * @param int $quizid Quiz id.
     * @param int $id Grant id.
     * @param int $actorid Manager.
     * @return bool Whether the grant changed.
     */
    public static function revoke(int $quizid, int $id, int $actorid): bool {
        global $DB;

        $context = self::context($quizid);
        require_capability('mod/quiz:manage', $context, $actorid);
        $result = quiz_lock::execute($quizid, function () use ($quizid, $id, $actorid, $context, $DB) {
            if (!management_authority::recheck($context, $actorid)) {
                return new \required_capability_exception($context, 'mod/quiz:manage', 'nopermissions', '');
            }
            $grant = $DB->get_record('quizaccess_presencial_preauth', ['id' => $id, 'quizid' => $quizid]);
            if (!$grant) {
                return new \moodle_exception('preauthorizationnotfound', 'quizaccess_presencial');
            }
            if ($grant->timerevoked) {
                return false;
            }
            $grant->timerevoked = \core\di::get(\core\clock::class)->time();
            $grant->timemodified = $grant->timerevoked;
            $grant->revokedby = $actorid;
            $DB->update_record('quizaccess_presencial_preauth', $grant);
            (new release_request_service())->expire_for_preauthorization($quizid, $id);
            self::trigger_event($grant, $actorid, true);
            return true;
        });
        if ($result instanceof \moodle_exception) {
            throw $result;
        }
        return $result;
    }

    /**
     * List non-revoked grants, including while the quiz is closed or the rule disabled.
     *
     * @param int $quizid Quiz id.
     * @return \stdClass[] Current grants.
     */
    public static function list_current(int $quizid): array {
        global $DB;

        require_capability('mod/quiz:manage', self::context($quizid));
        return $DB->get_records('quizaccess_presencial_preauth', [
            'quizid' => $quizid, 'timerevoked' => 0,
        ], 'timecreated ASC, id ASC');
    }

    /**
     * Find a student's grant; callers apply native access and effective availability.
     *
     * @param int $quizid Quiz id.
     * @param int $userid Student id.
     * @return \stdClass|null Current grant.
     */
    public static function find_for_student(int $quizid, int $userid): ?\stdClass {
        global $DB;

        return $DB->get_record('quizaccess_presencial_preauth', [
            'quizid' => $quizid, 'userid' => $userid, 'timerevoked' => 0,
        ]) ?: null;
    }

    /**
     * Resolve the quiz context.
     *
     * @param int $quizid Quiz id.
     * @return \context_module Context.
     */
    private static function context(int $quizid): \context_module {
        $cm = get_coursemodule_from_instance('quiz', $quizid, 0, false, MUST_EXIST);
        return \context_module::instance($cm->id);
    }

    /**
     * Audit a grant or revocation without sensitive free text.
     *
     * @param \stdClass $grant Grant.
     * @param int $actorid Manager.
     * @param bool $revoked Whether this is a revocation.
     */
    private static function trigger_event(\stdClass $grant, int $actorid, bool $revoked): void {
        $class = $revoked ? \quizaccess_presencial\event\preauthorization_revoked::class
            : \quizaccess_presencial\event\preauthorization_granted::class;
        $class::create([
            'context' => self::context((int) $grant->quizid),
            'objectid' => $grant->id,
            'userid' => $actorid,
            'relateduserid' => $grant->userid,
            'other' => ['target' => 'student'],
        ])->trigger();
    }
}
