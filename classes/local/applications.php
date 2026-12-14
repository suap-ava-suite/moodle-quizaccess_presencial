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
 * Current user's standalone application-panel module.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class applications {
    /**
     * Whether the current user's menu should expose My applications.
     *
     * Professors without a delegation enter through the quiz's own menu instead.
     *
     * @return bool Whether an eligible account has a delegation to a discoverable application.
     */
    public static function has_delegations(): bool {
        return self::find(0, 1, null, true)['total'] > 0;
    }

    /**
     * Find authorized applications within general availability or with actionable requests.
     *
     * @param int $page Zero-based page number.
     * @param int $pagesize Items per page, limited to 100.
     * @return array Total and application items, ordered by general quiz opening and quiz id.
     *     Each item includes state (current, future or teacher), canoperate and pendingcount.
     */
    public static function get_page(int $page = 0, int $pagesize = 20): array {
        return self::find(max(0, $page), max(1, min(100, $pagesize)));
    }

    /**
     * Share effective delegation and available-application conditions across discovery paths.
     *
     * @param int $userid Current user id.
     * @return array Query source, effective delegation expression and named parameters.
     */
    private static function query(int $userid): array {
        $delegated = "EXISTS (
                        SELECT 1 FROM {quizaccess_presencial_delegation} d
                         WHERE d.quizid = q.id AND d.userid = :userid AND d.timerevoked = 0
                    )";
        $from = "FROM {quizaccess_presencial} p
               JOIN {quiz} q ON q.id = p.quizid
               JOIN {course} c ON c.id = q.course
               JOIN {course_modules} cm ON cm.instance = q.id AND cm.course = c.id
               JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
               JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :contextlevel
              WHERE p.enabled = 1 AND cm.deletioninprogress = 0";
        return [$from, $delegated, [
            'modulename' => 'quiz',
            'contextlevel' => CONTEXT_MODULE,
            'userid' => $userid,
        ]];
    }

    /**
     * Resolve application authority without requiring academic access.
     *
     * @param \stdClass $application Quiz module and effective delegation from discovery.
     * @return bool Whether delegation or contextual management authorizes access.
     */
    private static function can_access(\stdClass $application): bool {
        return $application->delegated || has_capability('mod/quiz:manage', \context_module::instance($application->cmid));
    }

    /**
     * Resolve authorized quiz ids before applying database pagination.
     *
     * @param int $page Zero-based page.
     * @param int $pagesize Items per page.
     * @param int|null $cmid Restrict to one application when opening its page.
     * @param bool $delegatedonly Restrict navigation discovery to delegated applications.
     * @return array Total and paginated items.
     */
    private static function find(int $page, int $pagesize, ?int $cmid = null, bool $delegatedonly = false): array {
        global $DB, $USER;

        if (!applicator_eligibility::is_eligible_user((int) $USER->id)) {
            return ['total' => 0, 'items' => []];
        }
        $now = \core\di::get(\core\clock::class)->time();
        [$from, $delegated, $params] = self::query((int) $USER->id);
        if ($cmid !== null) {
            $from .= ' AND cm.id = :cmid';
            $params['cmid'] = $cmid;
        }
        if ($delegatedonly) {
            $from .= " AND " . str_replace(':userid', ':navigationuserid', $delegated);
            $params['navigationuserid'] = (int) $USER->id;
        }
        $contextcolumns = \context_helper::get_preload_record_columns_sql('ctx');
        $candidates = $DB->get_recordset_sql(
            "SELECT q.id AS quizid, cm.id AS cmid, q.timeopen, q.timeclose, CASE WHEN {$delegated} THEN 1 ELSE 0 END AS delegated,
                    {$contextcolumns} {$from}",
            $params,
        );
        $quizids = [];
        $queues = [];
        try {
            foreach ($candidates as $candidate) {
                \context_helper::preload_from_record($candidate);
                if (self::can_access($candidate)) {
                    $requests = operational_queue::get_actionable_requests((int) $candidate->quizid, $now);
                    if (quiz_availability::has_ended($candidate, $now) && !$requests) {
                        continue;
                    }
                    $queues[$candidate->quizid] = $requests;
                    $quizids[] = (int) $candidate->quizid;
                }
            }
        } finally {
            $candidates->close();
        }
        if (!$quizids) {
            return ['total' => 0, 'items' => []];
        }
        [$insql, $inparams] = $DB->get_in_or_equal($quizids, SQL_PARAMS_NAMED, 'applicationquiz');
        $records = $DB->get_records_sql(
            "SELECT q.id AS quizid, cm.id AS cmid, c.id AS courseid,
                    c.fullname AS coursename, q.name AS quizname, q.timeopen, q.timeclose,
                    CASE WHEN {$delegated} THEN 1 ELSE 0 END AS delegated {$from} AND q.id {$insql}
           ORDER BY q.timeopen ASC, q.id ASC",
            array_merge($params, $inparams),
            $page * $pagesize,
            $pagesize,
        );
        $items = [];
        foreach ($records as $record) {
            // Recheck authority on the selected records, not just the earlier candidate ids.
            if (!self::can_access($record)) {
                continue;
            }
            $item = (array) $record;
            $requests = $queues[$record->quizid];
            $item['canoperate'] = (int) $record->timeopen <= $now || !empty($requests);
            $item['pendingcount'] = count(array_filter(
                $requests,
                static fn($request): bool => $request->state === release_request::STATE_PENDING,
            ));
            $item['state'] = $record->delegated ? ($item['canoperate'] ? 'current' : 'future') : 'teacher';
            unset($item['delegated']);
            $items[] = $item;
        }
        return ['total' => count($quizids), 'items' => $items];
    }

    /**
     * Open a discoverable application with fresh authorization and queue checks.
     *
     * @param int $cmid Quiz course-module id.
     * @return array Same metadata as get_page; actionable student exceptions permit operation outside the general period.
     * @throws \moodle_exception When the current user has no operational access.
     */
    public static function get_application(int $cmid): array {
        $items = self::find(0, 1, $cmid)['items'];
        if ($items) {
            return $items[0];
        }
        throw new \moodle_exception('applicationaccessdenied', 'quizaccess_presencial');
    }
}
