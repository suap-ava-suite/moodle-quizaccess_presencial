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
 * Validates the configured period in which in-person releases can be granted.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class authorization_period {
    /**
     * Distinguish a new period from a correction to an ongoing period's start.
     *
     * @param \stdClass $previous Previous configuration.
     * @param \stdClass $current Proposed configuration.
     * @param int $now Current timestamp.
     * @return bool Whether the transition ends the previous requests and invitation.
     */
    public static function starts_new_period(\stdClass $previous, \stdClass $current, int $now): bool {
        return (int) $previous->timeopen !== (int) $current->timeopen &&
            ((int) $current->timeopen > $now || self::has_ended($previous, $now));
    }

    /**
     * Check whether the enabled configuration currently permits operational decisions.
     *
     * @param \stdClass|null $configuration Current quiz configuration.
     * @param int $now Current Unix time.
     * @return bool Whether the authorization period is active.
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

    /**
     * Validate a proposed authorization period against quiz availability.
     *
     * @param bool $enabled Whether the rule is enabled.
     * @param int $start Proposed authorization period start.
     * @param int $end Proposed authorization period end.
     * @param int $quizstart Native quiz availability start.
     * @param int $quizend Native quiz availability end.
     * @param int $now Current time.
     * @param bool $requirefuture Whether the period must end in the future.
     * @return array Validation errors indexed by form field.
     */
    public static function validate(
        bool $enabled,
        int $start,
        int $end,
        int $quizstart,
        int $quizend,
        int $now,
        bool $requirefuture,
    ): array {
        if (!$enabled) {
            return [];
        }

        $errors = [];
        if (!$start) {
            $errors['presencial_timeopen'] = 'authorizationperiodstartrequired';
        }
        if ($errors) {
            return $errors;
        }
        if ($end && $end <= $start) {
            $errors['presencial_timeclose'] = 'authorizationperiodordered';
        }
        if ($requirefuture && $end && $end <= $now) {
            $errors['presencial_timeclose'] = 'authorizationperiodfuture';
        }
        if (($quizstart && $start < $quizstart) || ($quizend && (!$end || $end > $quizend))) {
            $errors['presencial_timeclose'] = 'authorizationperiodavailability';
        }
        return $errors;
    }
}
