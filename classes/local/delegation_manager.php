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

use quizaccess_presencial\event\delegation_created;
use quizaccess_presencial\event\delegation_idempotent;
use quizaccess_presencial\event\delegation_updated;

/**
 * Application boundary for creating and revoking quiz delegations.
 *
 * All mutations acquire the quiz row lock before reading the configuration or delegations.
 * The database retains that lock until the outermost transaction ends, including nested calls
 * from invitation acceptance on the same connection.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class delegation_manager {
    /**
     * Include eligible users regardless of the quiz authorization period.
     *
     * Repeating an inclusion for a current delegation leaves that record
     * unchanged and emits an idempotent event. Revoked records are never reused.
     *
     * @param int $quizid Quiz id.
     * @param int[] $userids Users to include.
     * @param int $actorid User performing the operation.
     * @param string $origin Origin recorded on the delegation.
     * @param int|null $now Current timestamp, for deterministic tests.
     * @return array Delegation records created or already current, keyed by user id.
     */
    public static function include_users(
        int $quizid,
        array $userids,
        int $actorid,
        string $origin = 'direct',
        ?int $now = null,
    ): array {
        $context = self::quiz_context($quizid);
        require_capability('mod/quiz:manage', $context, $actorid);

        $result = quiz_lock::execute($quizid, function () use ($quizid, $userids, $actorid, $origin, $now, $context) {
            if (!management_authority::recheck($context, $actorid)) {
                return new \required_capability_exception($context, 'mod/quiz:manage', 'nopermissions', '');
            }
            $now ??= \core\di::get(\core\clock::class)->time();

            $userids = array_values(array_unique(array_filter(array_map('intval', $userids))));
            foreach ($userids as $userid) {
                if (!self::is_eligible_user($userid)) {
                    return new \moodle_exception('ineligibleuser', 'quizaccess_presencial');
                }
            }

            sort($userids, SORT_NUMERIC);
            $result = [];
            foreach ($userids as $userid) {
                $included = self::create_or_find($quizid, $userid, $actorid, $origin, $now);
                $result[$userid] = $included['delegation'];
            }
            return $result;
        });
        if ($result instanceof \moodle_exception) {
            throw $result;
        }
        return $result;
    }

    /**
     * Create or find the delegation resulting from a validated invitation.
     *
     * Invitation validation is deliberately owned by the invitation boundary;
     * this method only applies its resulting delegation with the same lifecycle
     * and audit semantics as a direct inclusion.
     *
     * @param int $quizid Quiz id.
     * @param int $userid Authenticated account accepting the invitation.
     * @param int|null $now Current timestamp, for deterministic tests.
     * @return array Delegation record and whether it was created.
     */
    public static function accept_invitation(int $quizid, int $userid, ?int $now = null): array {
        $result = quiz_lock::execute($quizid, function () use ($quizid, $userid, $now) {
            $now ??= \core\di::get(\core\clock::class)->time();
            if (!self::is_eligible_user($userid)) {
                return new \moodle_exception('ineligibleuser', 'quizaccess_presencial');
            }
            $configuration = quiz_availability::get_configuration((int) $quizid);
            if (!$configuration || !$configuration->enabled || quiz_availability::has_ended($configuration, $now)) {
                return new \moodle_exception('delegationperiodclosed', 'quizaccess_presencial');
            }

            return self::create_or_find($quizid, $userid, $userid, 'invite', $now);
        });
        if ($result instanceof \moodle_exception) {
            throw $result;
        }
        return $result;
    }

    /**
     * Revoke a delegation immediately.
     *
     * @param int $quizid Quiz owning the delegation.
     * @param int $delegationid Delegation id.
     * @param int $actorid User performing the operation.
     * @param int|null $now Current timestamp, for deterministic tests.
     * @return bool Whether a current delegation was revoked.
     */
    public static function revoke(int $quizid, int $delegationid, int $actorid, ?int $now = null): bool {
        global $DB;

        $context = self::quiz_context($quizid);
        require_capability('mod/quiz:manage', $context, $actorid);
        $result = quiz_lock::execute($quizid, function () use ($quizid, $delegationid, $actorid, $now, $DB) {
            $now ??= \core\di::get(\core\clock::class)->time();
            $delegation = $DB->get_record('quizaccess_presencial_delegation', [
                'id' => $delegationid,
                'quizid' => $quizid,
            ]);
            if (!$delegation) {
                return new \moodle_exception('delegationnotfound', 'quizaccess_presencial');
            }
            if ($delegation->timerevoked) {
                return false;
            }

            $delegation->timerevoked = $now;
            $delegation->revokedby = $actorid;
            $delegation->timemodified = $now;
            $DB->update_record('quizaccess_presencial_delegation', $delegation);
            self::trigger_event($delegation, $actorid, 'revoked', $delegation->origin);
            return true;
        });
        if ($result instanceof \moodle_exception) {
            throw $result;
        }
        return $result;
    }

    /**
     * Return all non-revoked delegations, including while the rule is disabled or closed.
     *
     * @param int $quizid Quiz id.
     * @return array Delegations keyed by id.
     */
    public static function list_current(int $quizid): array {
        global $DB;

        $context = self::quiz_context($quizid);
        require_capability('mod/quiz:manage', $context);
        return $DB->get_records('quizaccess_presencial_delegation', [
            'quizid' => $quizid,
            'timerevoked' => 0,
        ], 'timecreated ASC, id ASC');
    }

    /**
     * Check whether an account can currently operate as an applicator for a quiz.
     *
     * @param int $quizid Quiz id.
     * @param int $userid User id.
     * @param int|null $now Current timestamp.
     * @param int|null $studentid Student whose effective availability governs a decision.
     * @return bool Whether a non-revoked delegation produces effect during the applicable period.
     */
    public static function is_active_applicator(
        int $quizid,
        int $userid,
        ?int $now = null,
        ?int $studentid = null,
    ): bool {
        global $DB;

        return quiz_lock::execute($quizid, function () use ($quizid, $userid, $now, $studentid, $DB): bool {
            $now ??= \core\di::get(\core\clock::class)->time();
            if (!self::is_eligible_user($userid)) {
                return false;
            }
            $configuration = quiz_availability::get_configuration((int) $quizid) ?: null;
            if ($studentid !== null) {
                $configuration = quiz_availability::for_student($quizid, $studentid, $configuration);
            }
            return quiz_availability::is_active($configuration, $now) && $DB->record_exists(
                'quizaccess_presencial_delegation',
                ['quizid' => $quizid, 'userid' => $userid, 'timerevoked' => 0],
            );
        });
    }

    /**
     * Audit suspension and resumption without ending delegations.
     *
     * @param int $quizid Quiz id.
     * @param \stdClass|null $previous Previous configuration when saving settings.
     * @param int|null $now Current timestamp.
     */
    public static function synchronize_configuration(int $quizid, ?\stdClass $previous = null, ?int $now = null): void {
        global $DB, $USER;

        if (!$previous) {
            return;
        }
        quiz_lock::execute($quizid, function () use ($quizid, $previous, $now, $DB, $USER): void {
            $configuration = quiz_availability::get_configuration((int) $quizid);
            if (!$configuration || (bool) $previous->enabled === (bool) $configuration->enabled) {
                return;
            }
            $now ??= \core\di::get(\core\clock::class)->time();
            $delegations = $DB->get_records('quizaccess_presencial_delegation', [
                'quizid' => $quizid, 'timerevoked' => 0,
            ]);
            if (!$delegations) {
                return;
            }
            $context = self::quiz_context($quizid);
            $DB->set_field('quizaccess_presencial_delegation', 'timemodified', $now, [
                'quizid' => $quizid, 'timerevoked' => 0,
            ]);
            foreach ($delegations as $delegation) {
                $delegation->timemodified = $now;
                self::trigger_event(
                    $delegation,
                    (int) $USER->id,
                    $configuration->enabled ? 'resumed' : 'suspended',
                    $delegation->origin,
                    $context,
                );
            }
        });
    }

    /**
     * Check whether a Moodle account can receive a delegation.
     *
     * @param int $userid User id.
     * @return bool Whether the account is eligible.
     */
    public static function is_eligible_user(int $userid): bool {
        return applicator_eligibility::is_eligible_user($userid);
    }

    /**
     * Get the module context for a quiz.
     *
     * @param int $quizid Quiz id.
     * @return \context_module Module context.
     */
    private static function quiz_context(int $quizid): \context_module {
        $cm = get_coursemodule_from_instance('quiz', $quizid, 0, false, MUST_EXIST);
        return \context_module::instance($cm->id);
    }

    /**
     * Create a delegation or return its current equivalent inside the caller's transaction.
     *
     * @param int $quizid Quiz id.
     * @param int $userid Delegated account.
     * @param int $actorid User performing the operation.
     * @param string $origin Delegation origin.
     * @param int $now Current timestamp.
     * @return array Delegation record and whether it was created.
     */
    private static function create_or_find(
        int $quizid,
        int $userid,
        int $actorid,
        string $origin,
        int $now,
    ): array {
        global $DB;

        $current = $DB->get_record('quizaccess_presencial_delegation', [
            'quizid' => $quizid,
            'userid' => $userid,
            'timerevoked' => 0,
        ]);
        if ($current) {
            self::trigger_event($current, $actorid, 'idempotent', $origin);
            return ['delegation' => $current, 'created' => false];
        }
        $delegation = (object) [
            'quizid' => $quizid,
            'userid' => $userid,
            'origin' => $origin,
            'timecreated' => $now,
            'timemodified' => $now,
            'timerevoked' => 0,
            'revokedby' => 0,
        ];
        $delegation->id = $DB->insert_record('quizaccess_presencial_delegation', $delegation);
        self::trigger_event($delegation, $actorid, 'created', $origin);
        return ['delegation' => $delegation, 'created' => true];
    }

    /**
     * Trigger the common delegation event.
     *
     * @param \stdClass $delegation Delegation record.
     * @param int $actorid Acting user.
     * @param string $action Event action.
     * @param string $origin Origin of the operation.
     * @param \context_module|null $context Module context, if already resolved by the caller.
     */
    private static function trigger_event(
        \stdClass $delegation,
        int $actorid,
        string $action,
        string $origin,
        ?\context_module $context = null,
    ): void {
        $eventclass = match ($action) {
            'created' => delegation_created::class,
            'idempotent' => delegation_idempotent::class,
            default => delegation_updated::class,
        };
        $event = $eventclass::create([
            'context' => $context ?? self::quiz_context((int) $delegation->quizid),
            'objectid' => $delegation->id,
            'userid' => $actorid,
            'relateduserid' => $delegation->userid,
            'other' => ['action' => $action, 'origin' => $origin],
        ]);
        $event->trigger();
    }
}
