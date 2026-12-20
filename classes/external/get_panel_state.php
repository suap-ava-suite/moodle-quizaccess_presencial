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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use quizaccess_presencial\local\application_panel;

/**
 * AJAX endpoint returning the current three-column Application panel state.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_panel_state extends external_api {
    /**
     * Describe parameters for reading the application panel snapshot.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Quiz course-module id'),
            'page' => new external_value(PARAM_INT, 'Zero-based page for the requested column', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Read the authorized three-column operational snapshot for polling.
     *
     * @param int $cmid Quiz course-module id.
     * @param int $page Zero-based queue page.
     * @return array Panel snapshot.
     */
    public static function execute(int $cmid, int $page = 0): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'page' => $page,
        ]);
        // Delegated applicators are not enrolled in the course; application_panel validates quiz authority.
        self::validate_context(\context_system::instance());
        $state = application_panel::get_state($params['cmid'], max(0, $params['page']));
        return [
            'now' => $state['now'],
            'canoperate' => (bool) $state['application']['canoperate'],
            'requestedtotal' => (int) $state['requested']['total'],
            'requested' => $state['requested']['items'],
            'authorized' => $state['authorized'],
            'rejected' => $state['rejected'],
            'inprogress' => $state['inprogress'],
            'completed' => $state['completed'],
        ];
    }

    /**
     * Describe the return structure for the panel snapshot.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        $identitystructure = new external_multiple_structure(
            new external_single_structure([
                'label' => new external_value(PARAM_TEXT, 'Identity field display label'),
                'value' => new external_value(PARAM_RAW, 'Identity field value'),
            ]),
        );
        $incidentstructure = new external_multiple_structure(
            new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Incident id'),
                'attemptid' => new external_value(PARAM_INT, 'Quiz attempt id'),
                'attemptnumber' => new external_value(PARAM_INT, 'Attempt number'),
                'description' => new external_value(PARAM_RAW, 'Incident description'),
                'action' => new external_value(PARAM_ALPHANUMEXT, 'Action performed (record or finish)'),
                'noteid' => new external_value(PARAM_INT, 'Linked Moodle Note id, if any', VALUE_OPTIONAL),
                'authorname' => new external_value(PARAM_TEXT, 'Responsible operator name'),
                'timecreated' => new external_value(PARAM_INT, 'Unix timestamp when recorded'),
                'timecreatedformatted' => new external_value(PARAM_TEXT, 'Formatted timestamp when recorded'),
            ]),
        );
        $attemptcardstructure = new external_multiple_structure(
            new external_single_structure([
                'attemptid' => new external_value(PARAM_INT, 'Quiz attempt id'),
                'attemptnumber' => new external_value(PARAM_INT, 'Attempt number'),
                'fullname' => new external_value(PARAM_TEXT, 'Student full name'),
                'pictureurl' => new external_value(PARAM_RAW, 'Student profile picture URL'),
                'identity' => $identitystructure,
                'state' => new external_value(PARAM_ALPHANUMEXT, 'Moodle quiz attempt state'),
                'timestart' => new external_value(PARAM_INT, 'Attempt start timestamp'),
                'timestartformatted' => new external_value(PARAM_TEXT, 'Formatted start time'),
                'timefinish' => new external_value(PARAM_INT, 'Attempt finish timestamp or 0'),
                'timefinishformatted' => new external_value(PARAM_TEXT, 'Formatted finish time'),
                'durationseconds' => new external_value(PARAM_INT, 'Elapsed or total duration in seconds'),
                'durationformatted' => new external_value(PARAM_TEXT, 'Formatted duration'),
                'preauthorized' => new external_value(PARAM_BOOL, 'Whether the attempt was pre-authorized'),
                'finishedbyincident' => new external_value(PARAM_BOOL, 'Whether finished by an incident'),
                'incidentcount' => new external_value(PARAM_INT, 'Number of incidents recorded on this attempt'),
                'incidents' => $incidentstructure,
            ]),
        );

        $requestcardstructure = new external_multiple_structure(
            new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Release request id'),
                'fullname' => new external_value(PARAM_TEXT, 'Student full name'),
                'pictureurl' => new external_value(PARAM_RAW, 'Student profile picture URL'),
                'identity' => $identitystructure,
                'state' => new external_value(PARAM_ALPHANUMEXT, 'Current request state'),
                'rejectionreason' => new external_value(PARAM_RAW, 'Current rejection reason'),
                'timecreated' => new external_value(PARAM_INT, 'Request creation timestamp'),
                'timecreatedformatted' => new external_value(PARAM_TEXT, 'Formatted creation timestamp'),
                'expiresat' => new external_value(PARAM_INT, 'Request expiry timestamp'),
                'expiresatformatted' => new external_value(PARAM_TEXT, 'Formatted expiry timestamp'),
            ]),
        );

        return new external_single_structure([
            'now' => new external_value(PARAM_INT, 'Server timestamp'),
            'canoperate' => new external_value(PARAM_BOOL, 'Whether operational actions are currently available'),
            'requestedtotal' => new external_value(PARAM_INT, 'Total pending requests across pages'),
            'requested' => $requestcardstructure,
            'authorized' => $requestcardstructure,
            'rejected' => $requestcardstructure,
            'inprogress' => $attemptcardstructure,
            'completed' => $attemptcardstructure,
        ]);
    }
}
