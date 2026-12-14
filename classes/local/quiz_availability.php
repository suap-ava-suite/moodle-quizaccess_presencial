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
        global $CFG, $DB, $USER;

        require_once($CFG->dirroot . '/mod/quiz/lib.php');
        $configuration ??= self::get_configuration($quizid);
        if (!$configuration) {
            return null;
        }
        $quiz = $DB->get_record('quiz', ['id' => $quizid], '*', MUST_EXIST);
        $actor = $USER;
        try {
            // Moodle filters group membership by the viewer. Resolve the student's own
            // availability even when the operator cannot see their groups or course.
            if ((int) $USER->id !== $userid) {
                $USER = \core_user::get_user($userid, '*', MUST_EXIST);
            }
            $quiz = quiz_update_effective_access($quiz, $userid);
        } finally {
            $USER = $actor;
        }
        $effective = clone $configuration;
        $effective->timeopen = (int) $quiz->timeopen;
        $effective->timeclose = (int) $quiz->timeclose;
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
