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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * External function declarations for the plugin.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'quizaccess_presencial_issue_qr' => [
        'classname' => '\\quizaccess_presencial\\external\\issue_qr',
        'methodname' => 'execute',
        'description' => 'Issue a QR code for the current student.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'quizaccess_presencial_read_request' => [
        'classname' => '\\quizaccess_presencial\\external\\read_request_status',
        'methodname' => 'execute',
        'description' => 'Read and refresh the current user\'s release request state.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'quizaccess_presencial_authorize_request' => [
        'classname' => '\\quizaccess_presencial\\external\\authorize_request',
        'methodname' => 'execute',
        'description' => 'Authorize a student release request during the Quiz authorization period.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'quizaccess_presencial_get_panel_state' => [
        'classname' => '\\quizaccess_presencial\\external\\get_panel_state',
        'methodname' => 'execute',
        'description' => 'Read the current three-column operational state of the Application panel.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'quizaccess_presencial_record_incident' => [
        'classname' => '\\quizaccess_presencial\\external\\record_incident',
        'methodname' => 'execute',
        'description' => 'Record an operational incident for a quiz attempt and optionally finish it.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'quizaccess_presencial_read_attempt_status' => [
        'classname' => '\\quizaccess_presencial\\external\\read_attempt_status',
        'methodname' => 'execute',
        'description' => 'Read the current state of the logged-in student\'s quiz attempt.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
];
