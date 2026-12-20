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

use mod_quiz\quiz_attempt;

/**
 * Authorized three-column operational snapshot for the Application panel.
 *
 * Exposes only operational student identities, attempt lifecycle metadata,
 * pre-authorization badges, and recorded incidents.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class application_panel {
    /**
     * Read the complete four-column panel state for one quiz.
     *
     * @param int $cmid Quiz course-module id.
     * @param int $page Zero-based page for the requested column.
     * @param int $pagesize Page size for the requested column (up to 100).
     * @return array Application metadata, timestamp, requested, authorized, in-progress, and completed entries.
     */
    public static function get_state(int $cmid, int $page = 0, int $pagesize = 20): array {
        global $DB, $PAGE;

        $page = max(0, $page);
        $pagesize = max(1, min(100, $pagesize));
        $panel = applications::get_panel($cmid, 0, 1);
        $application = $panel['application'];
        $now = \core\di::get(\core\clock::class)->time();

        if (empty($application['canoperate'])) {
            return [
                'now' => $now,
                'application' => $application,
                'requested' => ['total' => 0, 'items' => []],
                'authorized' => [],
                'rejected' => [],
                'inprogress' => [],
                'completed' => [],
            ];
        }

        $quizid = (int) $application['quizid'];
        $context = \context_module::instance($cmid);

        $allrequests = operational_queue::select_requests($quizid, $now, null)['items'];
        $requestedrecords = [];
        $authorizedrecords = [];
        $rejectedrecords = [];
        foreach ($allrequests as $record) {
            if ($record->state === release_request::STATE_AUTHORIZED) {
                $authorizedrecords[] = $record;
            } else if ($record->state === release_request::STATE_REJECTED) {
                $rejectedrecords[] = $record;
            } else {
                $requestedrecords[] = $record;
            }
        }
        $requestedtotal = count($requestedrecords);
        $pagedrequested = array_slice($requestedrecords, $page * $pagesize, $pagesize);

        $attempts = $DB->get_records_select(
            'quiz_attempts',
            'quiz = :quizid AND preview = 0 AND state IN (:inprogress, :overdue, :finished, :abandoned)',
            [
                'quizid' => $quizid,
                'inprogress' => quiz_attempt::IN_PROGRESS,
                'overdue' => quiz_attempt::OVERDUE,
                'finished' => quiz_attempt::FINISHED,
                'abandoned' => quiz_attempt::ABANDONED,
            ],
            'id ASC',
            'id, quiz, userid, attempt, state, timestart, timefinish, timemodified',
        );

        $userids = array_merge(
            array_map('intval', array_column($pagedrequested, 'userid')),
            array_map('intval', array_column($authorizedrecords, 'userid')),
            array_map('intval', array_column($rejectedrecords, 'userid')),
            array_map('intval', array_column($attempts, 'userid')),
        );
        $identities = self::load_operational_identities($userids, $context, $PAGE);

        $formatrequest = static function (\stdClass $record) use ($identities): ?array {
            $identity = $identities[(int) $record->userid] ?? null;
            if (!$identity) {
                return null;
            }
            return [
                'id' => (int) $record->id,
                'fullname' => $identity['fullname'],
                'pictureurl' => $identity['pictureurl'],
                'identity' => $identity['identity'],
                'state' => (string) $record->state,
                'rejectionreason' => (string) ($record->rejectionreason ?? ''),
                'timecreated' => (int) $record->timecreated,
                'timecreatedformatted' => userdate((int) $record->timecreated),
                'expiresat' => (int) $record->expiresat,
                'expiresatformatted' => (int) $record->expiresat > 0 ? userdate((int) $record->expiresat) : '',
            ];
        };

        $requesteditems = array_values(array_filter(array_map($formatrequest, $pagedrequested)));
        $authorizeditems = array_values(array_filter(array_map($formatrequest, $authorizedrecords)));
        $rejecteditems = array_values(array_filter(array_map($formatrequest, $rejectedrecords)));

        if (!$attempts) {
            return [
                'now' => $now,
                'application' => $application,
                'requested' => ['total' => $requestedtotal, 'items' => $requesteditems],
                'authorized' => $authorizeditems,
                'rejected' => $rejecteditems,
                'inprogress' => [],
                'completed' => [],
            ];
        }

        $preauthorized = self::load_preauthorized_attempts($quizid);
        $incidentsbyattempt = (new incident_service())->list_for_attempts(
            $quizid,
            array_map('intval', array_keys($attempts)),
        );

        $inprogress = [];
        $completed = [];
        foreach ($attempts as $attempt) {
            $userid = (int) $attempt->userid;
            $attemptid = (int) $attempt->id;
            $attemptnumber = (int) $attempt->attempt;
            $identity = $identities[$userid] ?? null;
            if (!$identity) {
                continue;
            }
            $incidents = $incidentsbyattempt[$attemptid] ?? [];
            $finishedbyincident = false;
            foreach ($incidents as $incident) {
                if ($incident['action'] === incident_service::ACTION_FINISH) {
                    $finishedbyincident = true;
                    break;
                }
            }
            $isinprogress = in_array($attempt->state, [quiz_attempt::IN_PROGRESS, quiz_attempt::OVERDUE], true);
            $timestart = (int) $attempt->timestart;
            $timefinish = $isinprogress ? 0 : (int) ($attempt->timefinish ?: $attempt->timemodified);
            $durationseconds = $isinprogress
                ? max(0, $now - $timestart)
                : max(0, $timefinish - $timestart);

            $card = [
                'attemptid' => $attemptid,
                'attemptnumber' => $attemptnumber,
                'fullname' => $identity['fullname'],
                'pictureurl' => $identity['pictureurl'],
                'identity' => $identity['identity'],
                'state' => (string) $attempt->state,
                'timestart' => $timestart,
                'timestartformatted' => $timestart ? userdate($timestart) : '',
                'timefinish' => $timefinish,
                'timefinishformatted' => $timefinish ? userdate($timefinish) : '',
                'durationseconds' => $durationseconds,
                'durationformatted' => self::format_duration($durationseconds),
                'preauthorized' => isset($preauthorized[$userid . ':' . $attemptnumber]),
                'finishedbyincident' => $finishedbyincident,
                'incidentcount' => count($incidents),
                'incidents' => $incidents,
            ];

            if ($isinprogress) {
                $inprogress[] = $card;
            } else {
                $completed[] = $card;
            }
        }

        usort($inprogress, static fn(array $a, array $b): int =>
            ($a['timestart'] <=> $b['timestart']) ?: ($a['attemptid'] <=> $b['attemptid']));
        usort($completed, static fn(array $a, array $b): int =>
            ($b['timefinish'] <=> $a['timefinish']) ?: ($b['attemptid'] <=> $a['attemptid']));

        return [
            'now' => $now,
            'application' => $application,
            'requested' => ['total' => $requestedtotal, 'items' => $requesteditems],
            'authorized' => $authorizeditems,
            'rejected' => $rejecteditems,
            'inprogress' => $inprogress,
            'completed' => $completed,
        ];
    }

    /**
     * Format an elapsed duration in HH:MM:SS.
     *
     * @param int $seconds Non-negative duration in seconds.
     * @return string Formatted duration.
     */
    public static function format_duration(int $seconds): string {
        $seconds = max(0, $seconds);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $secs = $seconds % 60;
        return sprintf('%02d:%02d:%02d', $hours, $minutes, $secs);
    }

    /**
     * Load only permitted operational identity fields for a set of students in one query.
     *
     * @param int[] $userids Student user ids.
     * @param \context_module $context Quiz module context.
     * @param \moodle_page $page Page used to build profile picture URLs.
     * @return array<int, array<string, mixed>> Map of userid => operational identity data.
     */
    private static function load_operational_identities(array $userids, \context_module $context, \moodle_page $page): array {
        global $DB;

        $userids = array_values(array_unique(array_filter($userids)));
        if (!$userids) {
            return [];
        }
        $fields = \core_user\fields::for_identity($context)->with_name()->with_userpic()->get_sql('u', true);
        $identityfields = \core_user\fields::get_identity_fields($context);
        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'paneluser');
        $users = $DB->get_records_sql(
            "SELECT u.id {$fields->selects} FROM {user} u {$fields->joins} WHERE u.id {$insql}",
            array_merge($fields->params, $inparams),
        );
        $identities = [];
        foreach ($users as $user) {
            $identity = [];
            foreach ($identityfields as $field) {
                if (isset($user->$field) && $user->$field !== '') {
                    $labelkey = 'identityfield_' . $field;
                    $label = get_string_manager()->string_exists($labelkey, 'quizaccess_presencial')
                        ? get_string($labelkey, 'quizaccess_presencial')
                        : \core_user\fields::get_display_name($field);
                    $identity[] = [
                        'label' => $label,
                        'value' => (string) $user->$field,
                    ];
                }
            }
            $picture = new \user_picture($user);
            $identities[(int) $user->id] = [
                'fullname' => fullname($user),
                'pictureurl' => $picture->get_url($page)->out(false),
                'identity' => $identity,
            ];
        }
        return $identities;
    }

    /**
     * Detect attempts initiated from a pre-authorized release request when that schema column exists.
     *
     * Gracefully degrades to an empty map before pre-authorization support (#60/#62) is installed.
     *
     * @param int $quizid Quiz id.
     * @return array<string, bool> Lookup keyed by "<userid>:<attemptnumber>".
     */
    private static function load_preauthorized_attempts(int $quizid): array {
        global $DB;

        $columns = $DB->get_columns('quizaccess_presencial_req');
        if (!isset($columns['preauthorizationid'])) {
            return [];
        }
        $records = $DB->get_records_select(
            'quizaccess_presencial_req',
            'quizid = :quizid AND preauthorizationid IS NOT NULL AND preauthorizationid > 0',
            ['quizid' => $quizid],
            '',
            'id, userid, attemptnumber',
        );
        $map = [];
        foreach ($records as $record) {
            $map[(int) $record->userid . ':' . (int) $record->attemptnumber] = true;
        }
        return $map;
    }
}
