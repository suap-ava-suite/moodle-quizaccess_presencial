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
 * AJAX endpoint for recording an operational incident and optionally finishing an attempt.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class record_incident extends external_api {
    /**
     * Describe parameters for recording an incident.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Quiz course-module id'),
            'attemptid' => new external_value(PARAM_INT, 'Quiz attempt id'),
            'description' => new external_value(PARAM_RAW, 'Incident description'),
            'finishattempt' => new external_value(PARAM_BOOL, 'Whether to finish the attempt immediately', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Record an incident and optionally finish the in-progress attempt.
     *
     * @param int $cmid Quiz course-module id.
     * @param int $attemptid Attempt id.
     * @param string $description Incident description.
     * @param bool $finishattempt Whether to finish the attempt.
     * @return array Saved incident and resulting attempt status.
     */
    public static function execute(int $cmid, int $attemptid, string $description, bool $finishattempt = false): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'attemptid' => $attemptid,
            'description' => $description,
            'finishattempt' => $finishattempt,
        ]);
        // Delegated applicators are not enrolled in the course; incident_service validates quiz authority.
        self::validate_context(\context_system::instance());
        $service = new incident_service();
        $result = $service->record(
            $params['cmid'],
            $params['attemptid'],
            $params['description'],
            (bool) $params['finishattempt'],
        );
        if ($result['alreadyfinished']) {
            $message = get_string('incidentalreadyfinished', 'quizaccess_presencial');
        } else if ($result['finishedbyincident']) {
            $message = get_string('incidentrecordedandfinished', 'quizaccess_presencial');
        } else {
            $message = get_string('incidentrecorded', 'quizaccess_presencial');
        }
        $result['message'] = $message;
        return $result;
    }

    /**
     * Describe the return value for incident recording.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'incident' => new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Incident id'),
                'attemptid' => new external_value(PARAM_INT, 'Quiz attempt id'),
                'attemptnumber' => new external_value(PARAM_INT, 'Attempt number'),
                'description' => new external_value(PARAM_RAW, 'Incident description'),
                'action' => new external_value(PARAM_ALPHANUMEXT, 'Action performed (record or finish)'),
                'noteid' => new external_value(PARAM_INT, 'Linked Moodle Note id, if any', VALUE_OPTIONAL),
                'createdby' => new external_value(PARAM_INT, 'Responsible operator user id'),
                'authorname' => new external_value(PARAM_TEXT, 'Responsible operator full name'),
                'timecreated' => new external_value(PARAM_INT, 'Unix timestamp when recorded'),
                'timecreatedformatted' => new external_value(PARAM_TEXT, 'Formatted timestamp when recorded'),
            ]),
            'attemptstate' => new external_value(PARAM_ALPHANUMEXT, 'Current Moodle quiz attempt state'),
            'alreadyfinished' => new external_value(PARAM_BOOL, 'Whether the attempt was already finished concurrently'),
            'finishedbyincident' => new external_value(PARAM_BOOL, 'Whether this incident finished the attempt'),
            'message' => new external_value(PARAM_TEXT, 'User-facing status message'),
        ]);
    }
}
