<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace quizaccess_presencial\local;

/**
 * Native quiz availability for in-person release operations.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class quiz_availability {
    /**
     * Load the enable switch together with the current native quiz availability.
     *
     * @param int $quizid Quiz identifier.
     * @param bool $lock Whether the caller needs a row lock inside a transaction.
     * @return \stdClass|null Configuration with the native opening and closing.
     */
    public static function get_configuration(int $quizid, bool $lock = false): ?\stdClass {
        global $DB;
        return $DB->get_record_sql(
            'SELECT p.*, q.timeopen, q.timeclose
               FROM {quizaccess_presencial} p
               JOIN {quiz} q ON q.id = p.quizid
              WHERE p.quizid = :quizid' . ($lock ? ' FOR UPDATE' : ''),
            ['quizid' => $quizid],
        ) ?: null;
    }

    /**
     * Resolve current student dates using Moodle's individual and group override rules.
     *
     * @param int $quizid Quiz identifier.
     * @param int $userid Student identifier.
     * @param \stdClass|null $configuration Already loaded configuration, optionally locked.
     * @return \stdClass|null Enabled configuration with the student's effective dates.
     */
    public static function for_student(int $quizid, int $userid, ?\stdClass $configuration = null): ?\stdClass {
        return self::for_students($quizid, [$userid], $configuration)[$userid] ?? null;
    }

    /**
     * Resolve dates in bulk without changing the authenticated user or loading user profiles.
     *
     * Individual non-null values take precedence over group values, as in
     * quiz_update_effective_access(). Group opening uses the minimum; closing uses
     * the maximum, with zero meaning no bound. Membership is independent of the operator.
     *
     * @param int $quizid Quiz identifier.
     * @param int[] $userids Student identifiers.
     * @param \stdClass|null $configuration Already loaded general configuration.
     * @return \stdClass[] Configurations keyed by student id.
     */
    public static function for_students(int $quizid, array $userids, ?\stdClass $configuration = null): array {
        global $DB;

        $configuration ??= self::get_configuration($quizid);
        if (!$configuration || !$userids) {
            return [];
        }
        $userids = array_unique($userids);
        [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'overrideuser');
        [$membersql, $memberparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'overridemember');
        $records = $DB->get_recordset_sql(
            "SELECT o.userid, gm.userid AS memberid, o.timeopen, o.timeclose, g.visibility, g.courseid
               FROM {quiz_overrides} o
          LEFT JOIN {groups} g ON g.id = o.groupid
          LEFT JOIN {groups_members} gm ON gm.groupid = o.groupid AND gm.userid {$membersql}
              WHERE o.quiz = :quizid AND (o.userid {$usersql} OR gm.id IS NOT NULL)",
            array_merge(['quizid' => $quizid], $userparams, $memberparams),
        );
        $individual = [];
        $groups = [];
        $viewhidden = [];
        try {
            foreach ($records as $record) {
                if ($record->userid) {
                    $individual[$record->userid] = $record;
                    continue;
                }
                // Members see their own MEMBERS/OWN groups. Fully hidden groups still
                // require the student's capability, as in Moodle's group membership API.
                if ((int) $record->visibility === GROUPS_VISIBILITY_NONE) {
                    $viewhidden[$record->memberid] ??= has_capability(
                        'moodle/course:viewhiddengroups',
                        \context_course::instance($record->courseid),
                        $record->memberid,
                    );
                    if (!$viewhidden[$record->memberid]) {
                        continue;
                    }
                }
                foreach (['timeopen', 'timeclose'] as $field) {
                    if ($record->$field === null) {
                        continue;
                    }
                    $value = (int) $record->$field;
                    $previous = $groups[$record->memberid][$field] ?? $value;
                    $groups[$record->memberid][$field] = $field === 'timeopen'
                        ? min($previous, $value)
                        : ($previous === 0 || $value === 0 ? 0 : max($previous, $value));
                }
            }
        } finally {
            $records->close();
        }
        $effective = [];
        foreach ($userids as $userid) {
            $effective[$userid] = clone $configuration;
            foreach (['timeopen', 'timeclose'] as $field) {
                $effective[$userid]->$field = (int) ($individual[$userid]->$field
                    ?? $groups[$userid][$field] ?? $configuration->$field);
            }
        }
        return $effective;
    }

    /**
     * Check whether the enabled configuration currently permits operational decisions.
     *
     * @param \stdClass|null $configuration Current quiz configuration.
     * @param int $now Current Unix time.
     * @return bool Whether the quiz availability is active.
     */
    public static function is_active(?\stdClass $configuration, int $now): bool {
        return $configuration && !empty($configuration->enabled) &&
            (int) $configuration->timeopen <= $now &&
            !self::has_ended($configuration, $now);
    }

    /**
     * Whether a configured closing exists and has been reached.
     *
     * @param \stdClass|null $configuration Current configuration.
     * @param int $now Current timestamp.
     * @return bool Whether the period has ended.
     */
    public static function has_ended(?\stdClass $configuration, int $now): bool {
        return $configuration && (int) $configuration->timeclose > 0 && (int) $configuration->timeclose <= $now;
    }

    /**
     * Choose the earlier finite deadline, treating zero as the absence of a bound.
     *
     * @param int $deadline Existing deadline, or zero for none.
     * @param int $end Configured upper bound, or zero for none.
     * @return int Limited deadline, or zero if neither bound exists.
     */
    public static function limit_deadline(int $deadline, int $end): int {
        if (!$deadline) {
            return $end;
        }
        return $end ? min($deadline, $end) : $deadline;
    }
}
