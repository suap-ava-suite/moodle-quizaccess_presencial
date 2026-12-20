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

use core\clock;
use mod_quiz\quiz_attempt;
use quizaccess_presencial\event\attempt_finished_by_incident;
use quizaccess_presencial\event\incident_recorded;

/**
 * Immutable incident recording, optional attempt finishing, Moodle Notes mirroring, and quiz history queries.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class incident_service {
    /** @var string Action when an incident is recorded without finishing the attempt. */
    public const ACTION_RECORD = 'record';

    /** @var string Action when an incident is recorded and finishes the attempt immediately. */
    public const ACTION_FINISH = 'finish';

    /** @var clock */
    private clock $clock;

    /**
     * Create the service with Moodle's clock or an injected test clock.
     *
     * @param clock|null $clock Moodle clock.
     */
    public function __construct(?clock $clock = null) {
        $this->clock = $clock ?? \core\di::get(clock::class);
    }

    /**
     * Record an immutable operational incident for a real quiz attempt, optionally finishing it immediately.
     *
     * @param int $cmid Quiz course-module id.
     * @param int $attemptid Quiz attempt id.
     * @param string $description Non-blank plain-text incident description.
     * @param bool $finishattempt Whether to immediately finish an in-progress attempt.
     * @return array Structured result with incident, attemptstate, alreadyfinished and finishedbyincident.
     */
    public function record(int $cmid, int $attemptid, string $description, bool $finishattempt = false): array {
        global $CFG, $DB, $USER;

        if (trim($description) === '') {
            throw new \moodle_exception('incidentdescriptionrequired', 'quizaccess_presencial');
        }
        $cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
        $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
        $quizid = (int) $quiz->id;
        $context = \context_module::instance($cm->id);

        $result = quiz_lock::execute($quizid, function () use (
            $CFG,
            $DB,
            $USER,
            $quiz,
            $quizid,
            $context,
            $attemptid,
            $description,
            $finishattempt
        ) {
            if (!applicator_eligibility::is_eligible_user((int) $USER->id)) {
                return new \moodle_exception('applicationaccessdenied', 'quizaccess_presencial');
            }
            $configuration = quiz_availability::get_configuration($quizid, true);
            if (!$configuration || empty($configuration->enabled)) {
                return new \moodle_exception('ruleisdisabled', 'quizaccess_presencial');
            }
            $delegated = $DB->record_exists('quizaccess_presencial_delegation', [
                'quizid' => $quizid,
                'userid' => (int) $USER->id,
                'timerevoked' => 0,
            ]);
            $canmanage = management_authority::recheck($context, (int) $USER->id);
            if (!$delegated && !$canmanage) {
                return new \required_capability_exception($context, 'mod/quiz:manage', 'nopermissions', '');
            }

            $now = $this->clock->time();
            $attempt = $DB->get_record_sql(
                'SELECT * FROM {quiz_attempts} WHERE id = :id FOR UPDATE',
                ['id' => $attemptid],
            );
            if (!$attempt || (int) $attempt->quiz !== $quizid || !empty($attempt->preview)) {
                return new \moodle_exception('incidentinvalidattempt', 'quizaccess_presencial');
            }

            $hasinprogress = $DB->record_exists_sql(
                "SELECT 1 FROM {quiz_attempts}
                  WHERE quiz = :quizid AND preview = 0 AND state IN ('inprogress', 'overdue')",
                ['quizid' => $quizid],
            );
            $hasqueue = operational_queue::select_requests($quizid, $now, 0, 1)['total'] > 0;
            if (quiz_availability::has_ended($configuration, $now) && !$hasinprogress && !$hasqueue) {
                return new \moodle_exception('applicationaccessdenied', 'quizaccess_presencial');
            }
            if ((int) $configuration->timeopen > $now && !$hasinprogress && !$hasqueue) {
                return new \moodle_exception('applicationaccessdenied', 'quizaccess_presencial');
            }

            $isinprogress = in_array($attempt->state, [quiz_attempt::IN_PROGRESS, quiz_attempt::OVERDUE], true);
            $iscompleted = in_array($attempt->state, [quiz_attempt::FINISHED, quiz_attempt::ABANDONED], true);
            if (!$isinprogress && !$iscompleted) {
                return new \moodle_exception('incidentinvalidattemptstate', 'quizaccess_presencial');
            }

            $effectiveaction = self::ACTION_RECORD;
            $alreadyfinished = false;
            $finalstate = (string) $attempt->state;
            if ($finishattempt) {
                if ($isinprogress) {
                    require_once($CFG->dirroot . '/mod/quiz/locallib.php');
                    $attemptobj = quiz_attempt::create((int) $attempt->id);
                    $attemptobj->process_finish($now, false, $now, false);
                    $effectiveaction = self::ACTION_FINISH;
                    $finalstate = quiz_attempt::FINISHED;
                } else {
                    $alreadyfinished = true;
                }
            }

            $noteid = $this->create_course_note($quiz, $attempt, $effectiveaction, $description);

            $record = (object) [
                'quizid' => $quizid,
                'attemptid' => (int) $attempt->id,
                'userid' => (int) $attempt->userid,
                'attemptnumber' => (int) $attempt->attempt,
                'description' => $description,
                'action' => $effectiveaction,
                'noteid' => $noteid,
                'createdby' => (int) $USER->id,
                'timecreated' => $now,
            ];
            $record->id = (int) $DB->insert_record('quizaccess_presencial_incident', $record);

            $eventclass = $effectiveaction === self::ACTION_FINISH
                ? attempt_finished_by_incident::class
                : incident_recorded::class;
            $event = $eventclass::create([
                'context' => $context,
                'objectid' => $record->id,
                'relateduserid' => (int) $attempt->userid,
                'other' => [
                    'quizid' => $quizid,
                    'attemptid' => (int) $attempt->id,
                    'attemptnumber' => (int) $attempt->attempt,
                    'action' => $effectiveaction,
                    'noteid' => $noteid,
                ],
            ]);
            $event->trigger();

            return [
                'incident' => [
                    'id' => $record->id,
                    'attemptid' => $record->attemptid,
                    'attemptnumber' => $record->attemptnumber,
                    'description' => $record->description,
                    'action' => $record->action,
                    'noteid' => $record->noteid,
                    'createdby' => $record->createdby,
                    'authorname' => fullname($USER),
                    'timecreated' => $record->timecreated,
                    'timecreatedformatted' => userdate($record->timecreated),
                ],
                'attemptstate' => $finalstate,
                'alreadyfinished' => $alreadyfinished,
                'finishedbyincident' => $effectiveaction === self::ACTION_FINISH,
            ];
        });
        if ($result instanceof \moodle_exception) {
            throw $result;
        }
        return $result;
    }

    /**
     * List incidents for a set of attempts belonging to one quiz, grouped by attempt id.
     *
     * Callers must authorize quiz access before calling this method.
     *
     * @param int $quizid Quiz id.
     * @param int[] $attemptids Attempt ids.
     * @return array<int, array<int, array<string, mixed>>> Map of attemptid => ordered incident arrays (newest first).
     */
    public function list_for_attempts(int $quizid, array $attemptids): array {
        global $DB;

        $attemptids = array_values(array_unique(array_filter(array_map('intval', $attemptids))));
        if (!$attemptids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($attemptids, SQL_PARAMS_NAMED, 'incattempt');
        $params['quizid'] = $quizid;
        $records = $DB->get_records_select(
            'quizaccess_presencial_incident',
            "quizid = :quizid AND attemptid {$insql}",
            $params,
            'timecreated DESC, id DESC',
        );
        if (!$records) {
            return [];
        }
        $authors = self::load_author_names(array_column($records, 'createdby'));
        $grouped = [];
        foreach ($records as $record) {
            $grouped[(int) $record->attemptid][] = [
                'id' => (int) $record->id,
                'attemptid' => (int) $record->attemptid,
                'attemptnumber' => (int) $record->attemptnumber,
                'description' => (string) $record->description,
                'action' => (string) $record->action,
                'noteid' => $record->noteid !== null ? (int) $record->noteid : null,
                'authorname' => $authors[(int) $record->createdby]
                    ?? get_string('incidentauthorunknown', 'quizaccess_presencial'),
                'timecreated' => (int) $record->timecreated,
                'timecreatedformatted' => userdate((int) $record->timecreated),
            ];
        }
        return $grouped;
    }

    /**
     * List all incidents recorded for a quiz for a Professor with mod/quiz:manage.
     *
     * Remains accessible after quiz closing and even when the access rule is disabled.
     *
     * @param int $cmid Quiz course-module id.
     * @param int $page Zero-based page number.
     * @param int $pagesize Page size, limited to 100.
     * @param string $search Optional student search term (matches fullname or operational identity fields).
     * @param string $action Optional action filter ('', 'record', or 'finish').
     * @return array Total count and paginated incident entries ordered newest first.
     */
    public function list_for_quiz(
        int $cmid,
        int $page = 0,
        int $pagesize = 20,
        string $search = '',
        string $action = '',
    ): array {
        global $DB;

        $cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        require_capability('mod/quiz:manage', $context);

        $quizid = (int) $cm->instance;
        $page = max(0, $page);
        $pagesize = max(1, min(100, $pagesize));
        $search = trim($search);
        $where = 'quizid = :quizid';
        $params = ['quizid' => $quizid];
        if (in_array($action, [self::ACTION_RECORD, self::ACTION_FINISH], true)) {
            $where .= ' AND action = :action';
            $params['action'] = $action;
        }

        if ($search === '') {
            $total = $DB->count_records_select('quizaccess_presencial_incident', $where, $params);
            if (!$total) {
                return ['total' => 0, 'items' => []];
            }
            $records = $DB->get_records_select(
                'quizaccess_presencial_incident',
                $where,
                $params,
                'timecreated DESC, id DESC',
                '*',
                $page * $pagesize,
                $pagesize,
            );
            return [
                'total' => (int) $total,
                'items' => $this->hydrate_quiz_incidents($records, $context),
            ];
        }

        $records = $DB->get_records_select(
            'quizaccess_presencial_incident',
            $where,
            $params,
            'timecreated DESC, id DESC',
        );
        if (!$records) {
            return ['total' => 0, 'items' => []];
        }
        $hydrated = $this->hydrate_quiz_incidents($records, $context);
        $needle = \core_text::strtolower($search);
        $filtered = array_values(array_filter($hydrated, static function (array $item) use ($needle): bool {
            if (str_contains(\core_text::strtolower($item['studentname']), $needle)) {
                return true;
            }
            foreach ($item['studentidentity'] as $field) {
                if (str_contains(\core_text::strtolower($field['value']), $needle)) {
                    return true;
                }
            }
            return false;
        }));
        return [
            'total' => count($filtered),
            'items' => array_slice($filtered, $page * $pagesize, $pagesize),
        ];
    }

    /**
     * Hydrate incident rows with student and author details for the Professor's history view.
     *
     * @param \stdClass[] $records Incident database rows.
     * @param \context_module $context Quiz module context.
     * @return array[] Formatted incident rows.
     */
    private function hydrate_quiz_incidents(array $records, \context_module $context): array {
        global $DB;

        if (!$records) {
            return [];
        }
        $studentids = array_values(array_unique(array_map('intval', array_column($records, 'userid'))));
        $fields = \core_user\fields::for_identity($context)->with_name()->get_sql('u', true);
        $identityfields = \core_user\fields::get_identity_fields($context);
        [$insql, $inparams] = $DB->get_in_or_equal($studentids, SQL_PARAMS_NAMED, 'incstudent');
        $students = $DB->get_records_sql(
            "SELECT u.id {$fields->selects} FROM {user} u {$fields->joins} WHERE u.id {$insql}",
            array_merge($fields->params, $inparams),
        );
        $authors = self::load_author_names(array_column($records, 'createdby'));

        $items = [];
        foreach ($records as $record) {
            $student = $students[$record->userid] ?? null;
            $identity = [];
            if ($student) {
                foreach ($identityfields as $field) {
                    if (isset($student->$field) && $student->$field !== '') {
                        $labelkey = 'identityfield_' . $field;
                        $label = get_string_manager()->string_exists($labelkey, 'quizaccess_presencial')
                            ? get_string($labelkey, 'quizaccess_presencial')
                            : \core_user\fields::get_display_name($field);
                        $identity[] = [
                            'label' => $label,
                            'value' => (string) $student->$field,
                        ];
                    }
                }
            }
            $items[] = [
                'id' => (int) $record->id,
                'attemptid' => (int) $record->attemptid,
                'attemptnumber' => (int) $record->attemptnumber,
                'userid' => (int) $record->userid,
                'studentname' => $student ? fullname($student) : get_string('incidentauthorunknown', 'quizaccess_presencial'),
                'studentidentity' => $identity,
                'description' => (string) $record->description,
                'action' => (string) $record->action,
                'noteid' => $record->noteid !== null ? (int) $record->noteid : null,
                'createdby' => (int) $record->createdby,
                'authorname' => $authors[(int) $record->createdby]
                    ?? get_string('incidentauthorunknown', 'quizaccess_presencial'),
                'timecreated' => (int) $record->timecreated,
                'timecreatedformatted' => userdate((int) $record->timecreated),
            ];
        }
        return $items;
    }

    /**
     * Load formatted full names for incident authors in one query.
     *
     * @param array $authorids Author user ids.
     * @return array<int, string> Map of userid => fullname.
     */
    private static function load_author_names(array $authorids): array {
        global $DB;

        $authorids = array_values(array_unique(array_filter(array_map('intval', $authorids))));
        if (!$authorids) {
            return [];
        }
        $namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        [$insql, $params] = $DB->get_in_or_equal($authorids, SQL_PARAMS_NAMED, 'incauthor');
        $users = $DB->get_records_sql("SELECT u.id, {$namefields} FROM {user} u WHERE u.id {$insql}", $params);
        $names = [];
        foreach ($users as $user) {
            $names[(int) $user->id] = fullname($user);
        }
        return $names;
    }

    /**
     * Mirror an incident to Moodle course-scoped Notes when Notes are enabled on the site.
     *
     * @param \stdClass $quiz Quiz record.
     * @param \stdClass $attempt Attempt record.
     * @param string $action Effective incident action.
     * @param string $description Incident description.
     * @return int|null Created note id, or null when Notes are disabled.
     */
    private function create_course_note(\stdClass $quiz, \stdClass $attempt, string $action, string $description): ?int {
        global $CFG;

        if (empty($CFG->enablenotes)) {
            return null;
        }
        require_once($CFG->dirroot . '/notes/lib.php');
        $content = get_string('incidentnotecontent', 'quizaccess_presencial', (object) [
            'quizname' => $quiz->name,
            'attemptnumber' => (int) $attempt->attempt,
            'action' => get_string('incidentaction_' . $action, 'quizaccess_presencial'),
            'description' => $description,
        ]);
        $note = (object) [
            'courseid' => (int) $quiz->course,
            'userid' => (int) $attempt->userid,
            'content' => $content,
            'format' => FORMAT_PLAIN,
            'publishstate' => NOTES_STATE_PUBLIC,
        ];
        if (note_save($note) && !empty($note->id)) {
            return (int) $note->id;
        }
        return null;
    }
}
