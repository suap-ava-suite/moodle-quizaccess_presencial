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

namespace quizaccess_presencial\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use quizaccess_presencial\local\incident_service;

/**
 * AJAX endpoint returning the current state of a student's own quiz attempt.
 *
 * Allows the student's open attempt page to detect immediately when an operator
 * finishes the attempt due to an incident.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class read_attempt_status extends external_api {
    /**
     * Describe parameters for reading an attempt's live state.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'attemptid' => new external_value(PARAM_INT, 'Quiz attempt id'),
        ]);
    }

    /**
     * Read the current Moodle state of the logged-in student's attempt.
     *
     * @param int $attemptid Quiz attempt id.
     * @return array Current state and quiz view redirect URL.
     */
    public static function execute(int $attemptid): array {
        global $DB, $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'attemptid' => $attemptid,
        ]);
        $attempt = $DB->get_record('quiz_attempts', [
            'id' => $params['attemptid'],
            'userid' => (int) $USER->id,
            'preview' => 0,
        ], 'id, quiz, userid, state', MUST_EXIST);
        $cm = get_coursemodule_from_instance('quiz', $attempt->quiz, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);

        $finishedbyincident = $DB->record_exists('quizaccess_presencial_incident', [
            'quizid' => (int) $attempt->quiz,
            'attemptid' => (int) $attempt->id,
            'action' => incident_service::ACTION_FINISH,
        ]);

        $redirecturl = new \moodle_url('/mod/quiz/accessrule/presencial/attempt_finished.php', [
            'attemptid' => (int) $attempt->id,
        ]);
        return [
            'state' => (string) $attempt->state,
            'finishedbyincident' => $finishedbyincident,
            'redirecturl' => $redirecturl->out(false),
        ];
    }

    /**
     * Describe the return value for the attempt status check.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'state' => new external_value(PARAM_ALPHANUMEXT, 'Current Moodle quiz attempt state'),
            'finishedbyincident' => new external_value(PARAM_BOOL, 'Whether the attempt was finished by an incident'),
            'redirecturl' => new external_value(PARAM_RAW, 'Redirect URL used when an incident finishes the attempt'),
        ]);
    }
}
