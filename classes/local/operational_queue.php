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
 * Authorized, server-paginated operational requests for a single quiz.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class operational_queue {
    /**
     * Select actionable requests using each student's current Moodle availability.
     *
     * This selection contains no profile fields. Callers must check application authority
     * before exposing identities, and paginate this result before loading those fields.
     *
     * @param int $quizid Quiz identifier.
     * @param int $now Current timestamp shared with application discovery.
     * @return \stdClass[] Ordered requests that still admit decisions.
     */
    public static function get_actionable_requests(int $quizid, int $now): array {
        return self::select_requests($quizid, $now)['items'];
    }

    /**
     * Select queue metadata and optionally a page, before reading student identities.
     *
     * Quizzes without overrides use SQL counts and pagination. Overrides are resolved
     * for the selected students in bulk, then filtered before applying pagination.
     *
     * @param int $quizid Quiz identifier.
     * @param int $now Current timestamp.
     * @param int|null $page Zero-based page, or null for the complete selection.
     * @param int $pagesize Page size.
     * @return array Total, pending count and ordered request records.
     */
    public static function select_requests(int $quizid, int $now, ?int $page = null, int $pagesize = 20): array {
        global $DB;

        $empty = ['total' => 0, 'pendingcount' => 0, 'items' => []];
        $configuration = quiz_availability::get_configuration($quizid);
        if (!$configuration || !$configuration->enabled) {
            return $empty;
        }
        $hasoverrides = $DB->record_exists('quiz_overrides', ['quiz' => $quizid]);
        if (!$hasoverrides && !quiz_availability::is_active($configuration, $now)) {
            return $empty;
        }
        $from = "FROM {quizaccess_presencial_req} r
                 JOIN {user} u ON u.id = r.userid
                WHERE r.quizid = :quizid AND r.active = 1
                  AND r.preauthorizationid IS NULL
                  AND (r.state = :rejected OR (r.state IN (:pending, :authorized) AND r.expiresat > :now))
                  AND NOT EXISTS (SELECT 1 FROM {quiz_attempts} a
                       WHERE a.quiz = r.quizid AND a.userid = r.userid AND a.attempt = r.attemptnumber AND a.preview = 0)";
        $params = ['quizid' => $quizid, 'now' => $now,
            'pending' => release_request::STATE_PENDING, 'authorized' => release_request::STATE_AUTHORIZED,
            'rejected' => release_request::STATE_REJECTED];
        $offset = 0;
        $limit = 0;
        if (!$hasoverrides && $page !== null) {
            $counts = $DB->get_record_sql(
                "SELECT COUNT(1) AS total, SUM(CASE WHEN r.state = 'pending' THEN 1 ELSE 0 END) AS pendingcount {$from}",
                $params,
            );
            if (!$counts->total) {
                return $empty;
            }
            $offset = max(0, $page) * $pagesize;
            $limit = $pagesize;
        }
        $records = $DB->get_records_sql(
            "SELECT r.id, r.quizid, r.userid, r.state, r.rejectionreason, r.timecreated, r.timemodified, r.expiresat {$from}
             ORDER BY CASE WHEN r.state = 'pending' THEN 0 ELSE 1 END ASC,
                      CASE WHEN r.state = 'pending' THEN r.timecreated ELSE 0 END ASC,
                      CASE WHEN r.state = 'pending' THEN 0 ELSE r.timemodified END DESC, r.id ASC",
            $params,
            $offset,
            $limit,
        );
        if ($hasoverrides) {
            $availability = quiz_availability::for_students($quizid, array_column($records, 'userid'), $configuration);
            $records = array_filter($records, static fn($record): bool =>
                quiz_availability::is_active($availability[$record->userid], $now));
        }
        if ($hasoverrides || $page === null) {
            $counts = (object) [
                'total' => count($records),
                'pendingcount' => count(array_filter($records, static fn($record): bool =>
                    $record->state === release_request::STATE_PENDING)),
            ];
            if ($page !== null) {
                $records = array_slice($records, max(0, $page) * $pagesize, $pagesize);
            }
        }
        return ['total' => (int) $counts->total, 'pendingcount' => (int) $counts->pendingcount, 'items' => $records];
    }

    /**
     * Read actionable requests and only the permitted operational identity.
     *
     * @param int $cmid Quiz course-module id.
     * @param int $page Zero-based page.
     * @param int $pagesize Page size, at most 100.
     * @return array Total and ordered items. Only students currently within effective availability appear.
     */
    public static function get_page(int $cmid, int $page = 0, int $pagesize = 20): array {
        return self::get_panel($cmid, $page, $pagesize)['queue'];
    }

    /**
     * Read application metadata and its queue with a single authorized selection.
     *
     * @param int $cmid Quiz course-module id.
     * @param int $page Zero-based page.
     * @param int $pagesize Page size, at most 100.
     * @return array Application metadata and paginated operational identities.
     */
    public static function get_panel(int $cmid, int $page = 0, int $pagesize = 20): array {
        global $DB, $PAGE;

        $panel = applications::get_panel($cmid, max(0, $page), max(1, min(100, $pagesize)));
        $application = $panel['application'];
        $selection = $panel['requests'];
        // Selection is already paginated before loading any identity fields.
        $records = $selection['items'];
        $context = \context_module::instance($cmid);
        $fields = \core_user\fields::for_identity($context)->with_name()->with_userpic()->get_sql('u', true);
        $identityfields = \core_user\fields::get_identity_fields($context);
        $items = [];
        foreach ($records as $record) {
            $user = $DB->get_record_sql(
                "SELECT u.id {$fields->selects}
                FROM {user} u {$fields->joins} WHERE u.id = :studentid",
                array_merge($fields->params, ['studentid' => $record->userid]),
                MUST_EXIST
            );
            $identity = [];
            foreach ($identityfields as $field) {
                if (isset($user->$field) && $user->$field !== '') {
                    $labelkey = 'identityfield_' . $field;
                    $label = get_string_manager()->string_exists($labelkey, 'quizaccess_presencial')
                        ? get_string($labelkey, 'quizaccess_presencial')
                        : \core_user\fields::get_display_name($field);
                    $identity[] = ['label' => $label, 'value' => $user->$field];
                }
            }
            $picture = new \user_picture($user);
            $items[] = [
                'id' => (int) $record->id,
                'fullname' => fullname($user),
                'pictureurl' => $picture->get_url($PAGE)->out(false),
                'identity' => $identity,
                'state' => $record->state,
                'rejectionreason' => (string) ($record->rejectionreason ?? ''),
                'timecreated' => (int) $record->timecreated,
                'expiresat' => (int) $record->expiresat,
            ];
        }
        return ['application' => $application, 'queue' => ['total' => $selection['total'], 'items' => $items]];
    }
}
