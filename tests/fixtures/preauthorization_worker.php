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

/**
 * Independent Moodle connection for preauthorization races.
 *
 * @package quizaccess_presencial
 * @category test
 * @copyright 2026 SUAP AVA Suite
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if (PHP_SAPI !== 'cli') {
    die;
}

stream_set_timeout(STDIN, 30);
$params = json_decode(fgets(STDIN), true, 512, JSON_THROW_ON_ERROR);
\advanced_testcase::setUser($params['actorid']);
require_once($CFG->dirroot . '/lib/testing/classes/frozen_clock.php');
\core\di::set(\core\clock::class, new \frozen_clock(1_800_000_000));
has_capability('mod/quiz:manage', \context_module::instance($params['cmid']));
$sink = \phpunit_util::start_event_redirection();
echo json_encode(['connectionid' => (int) $DB->get_field_sql('SELECT pg_backend_pid()')]) . "\n";
fflush(STDOUT);
$service = new \quizaccess_presencial\local\release_request_service();
try {
    switch ($params['operation']) {
        case 'grant':
            $grants = \quizaccess_presencial\local\preauthorization_manager::grant_users(
                $params['quizid'],
                [$params['studentid']],
                $params['actorid'],
            );
            $result = ['grantid' => (int) $grants[$params['studentid']]->id];
            break;
        case 'revoke':
            $result = ['revoked' => \quizaccess_presencial\local\preauthorization_manager::revoke(
                $params['quizid'],
                $params['grantid'],
                $params['actorid'],
            )];
            break;
        case 'reject':
            $result = ['state' => $service->reject($params['requestid'], 'Identity not confirmed')->state];
            break;
        case 'confirm':
            $attempt = $service->start_authorized_attempt($params['requestid']);
            $result = ['attemptid' => $attempt ? (int) $attempt->id : null];
            break;
        default:
            throw new \coding_exception('Unknown preauthorization race operation.');
    }
} catch (\moodle_exception $exception) {
    $result = ['error' => $exception->errorcode];
}
$events = array_map(static fn($event) => [
    'name' => $event->eventname, 'objectid' => $event->objectid, 'other' => $event->other,
], $sink->get_events());
get_log_manager()->dispose();
echo json_encode([
    'result' => $result,
    'events' => $events,
    'modifiedtables' => array_keys(\phpunit_util::$tableupdated),
], JSON_THROW_ON_ERROR) . "\n";
fflush(STDOUT);
