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

namespace quizaccess_presencial;

use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use quizaccess_presencial\event\attempt_finished_by_incident;
use quizaccess_presencial\event\incident_recorded;
use quizaccess_presencial\external\read_attempt_status;
use quizaccess_presencial\external\record_incident;
use quizaccess_presencial\local\delegation_manager;
use quizaccess_presencial\local\incident_service;
use quizaccess_presencial\local\release_request_service;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/accessrule/presencial/rule.php');
require_once($CFG->dirroot . '/mod/quiz/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/notes/lib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(incident_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(record_incident::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(read_attempt_status::class)]
/**
 * Domain and integration tests for incident recording, attempt finishing, Moodle Notes, and Professor history.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_presencial\local\incident_service
 * @covers     \quizaccess_presencial\external\record_incident
 * @covers     \quizaccess_presencial\external\read_attempt_status
 */
final class incident_service_test extends \advanced_testcase {
    /**
     * Blank or whitespace-only descriptions are rejected.
     */
    public function test_blank_description_is_rejected(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student, , $operator] = $this->create_fixture($clock);
        $attempt = $this->start_attempt($quiz, $student, $operator, $clock);
        $service = new incident_service($clock);
        $this->setUser($operator);

        foreach (['', '   ', "\r\n\t "] as $blank) {
            try {
                $service->record($quiz->cmid, (int) $attempt->id, $blank, false);
                $this->fail('Blank incident description must be rejected.');
            } catch (\moodle_exception $exception) {
                $this->assertSame('incidentdescriptionrequired', $exception->errorcode);
            }
        }
    }

    /**
     * Recording an incident without finishing keeps the attempt open, mirrors to course Notes, and audits.
     */
    public function test_record_without_finish_persists_mirrors_to_notes_and_emits_event(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        $CFG->enablenotes = 1;
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student, , $operator] = $this->create_fixture($clock);
        $attempt = $this->start_attempt($quiz, $student, $operator, $clock);
        $service = new incident_service($clock);

        $this->setUser($operator);
        $this->assertFalse(is_enrolled(\context_course::instance($quiz->course), $operator));
        $sink = $this->redirectEvents();
        $description = "Student spoke with neighbour.\nVerbal warning given.";
        $result = $service->record($quiz->cmid, (int) $attempt->id, $description, false);

        $this->assertSame(incident_service::ACTION_RECORD, $result['incident']['action']);
        $this->assertSame($description, $result['incident']['description']);
        $this->assertSame(quiz_attempt::IN_PROGRESS, $result['attemptstate']);
        $this->assertFalse($result['alreadyfinished']);
        $this->assertFalse($result['finishedbyincident']);
        $this->assertNotNull($result['incident']['noteid']);

        // Attempt remains open in Moodle.
        $this->assertSame(
            quiz_attempt::IN_PROGRESS,
            $DB->get_field('quiz_attempts', 'state', ['id' => $attempt->id], MUST_EXIST),
        );

        // Course-scoped Moodle Note was created with the unenrolled applicator as author.
        $note = note_load($result['incident']['noteid']);
        $this->assertNotFalse($note);
        $this->assertSame(NOTES_STATE_PUBLIC, $note->publishstate);
        $this->assertSame((int) $quiz->course, (int) $note->courseid);
        $this->assertSame((int) $student->id, (int) $note->userid);
        $this->assertSame((int) $operator->id, (int) $note->usermodified);
        $this->assertStringContainsString($quiz->name, $note->content);
        $this->assertStringContainsString($description, $note->content);

        // Dedicated audit event emitted.
        $events = array_values(array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof incident_recorded,
        ));
        $this->assertCount(1, $events);
        $this->assertSame($result['incident']['id'], $events[0]->objectid);
        $this->assertSame((int) $operator->id, (int) $events[0]->userid);
        $this->assertSame((int) $student->id, (int) $events[0]->relateduserid);
        $this->assertSame((int) $attempt->id, $events[0]->other['attemptid']);
    }

    /**
     * Recording an incident with Notes disabled succeeds without creating a note.
     */
    public function test_record_works_normally_when_notes_are_disabled(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        $CFG->enablenotes = 0;
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student, , $operator] = $this->create_fixture($clock);
        $attempt = $this->start_attempt($quiz, $student, $operator, $clock);
        $service = new incident_service($clock);
        $this->setUser($operator);

        $beforenotes = $DB->count_records('post', ['module' => 'notes']);
        $result = $service->record($quiz->cmid, (int) $attempt->id, 'Calculator on desk.', false);

        $this->assertNull($result['incident']['noteid']);
        $this->assertSame($beforenotes, $DB->count_records('post', ['module' => 'notes']));
        $this->assertTrue($DB->record_exists('quizaccess_presencial_incident', ['id' => $result['incident']['id']]));
    }

    /**
     * Recording with finish immediately finishes the attempt in mod_quiz, emits event, and allows subsequent attempts.
     */
    public function test_record_and_finish_submits_attempt_without_blocking_multiple_attempts(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        $CFG->enablenotes = 1;
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student, , $operator] = $this->create_fixture($clock, 2);
        $attempt = $this->start_attempt($quiz, $student, $operator, $clock);
        $service = new incident_service($clock);
        $this->setUser($operator);

        $sink = $this->redirectEvents();
        $result = $service->record($quiz->cmid, (int) $attempt->id, 'Confirmed unauthorized smartphone use.', true);

        $this->assertSame(incident_service::ACTION_FINISH, $result['incident']['action']);
        $this->assertSame(quiz_attempt::FINISHED, $result['attemptstate']);
        $this->assertFalse($result['alreadyfinished']);
        $this->assertTrue($result['finishedbyincident']);
        $this->assertSame(
            quiz_attempt::FINISHED,
            $DB->get_field('quiz_attempts', 'state', ['id' => $attempt->id], MUST_EXIST),
        );

        $events = array_values(array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof attempt_finished_by_incident,
        ));
        $this->assertCount(1, $events);
        $this->assertSame($result['incident']['id'], $events[0]->objectid);
        $this->assertSame(incident_service::ACTION_FINISH, $events[0]->other['action']);

        // Quiz allows 2 attempts: finishing attempt 1 does not block creating attempt 2.
        $reqservice = new release_request_service($clock);
        $this->setUser($student);
        $secondrequest = $reqservice->ensure_pending($quiz->id, $student->id, 2);
        $this->setUser($operator);
        $reqservice->authorize($secondrequest->id);
        $this->setUser($student);
        $secondattempt = $reqservice->start_authorized_attempt($secondrequest->id);
        $this->assertNotNull($secondattempt);
        $this->assertSame(2, (int) $secondattempt->attempt);
    }

    /**
     * Finishing concurrently after the student already submitted records without failing or re-finishing.
     */
    public function test_concurrent_finish_on_already_completed_attempt_records_safely(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student, , $operator] = $this->create_fixture($clock);
        $attempt = $this->start_attempt($quiz, $student, $operator, $clock);

        // Student finishes the attempt before the operator confirms finish.
        $this->setUser($student);
        quiz_attempt::create((int) $attempt->id)->process_finish($clock->time(), false, $clock->time(), true);

        $this->setUser($operator);
        $sink = $this->redirectEvents();
        $result = record_incident::execute($quiz->cmid, (int) $attempt->id, 'Attempted cheat sheet.', true);

        $this->assertTrue($result['alreadyfinished']);
        $this->assertFalse($result['finishedbyincident']);
        $this->assertSame(incident_service::ACTION_RECORD, $result['incident']['action']);
        $this->assertSame(quiz_attempt::FINISHED, $result['attemptstate']);
        $this->assertSame(get_string('incidentalreadyfinished', 'quizaccess_presencial'), $result['message']);
        $this->assertCount(1, array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof incident_recorded,
        ));
    }

    /**
     * Scope mismatches, preview attempts, and invalid states are rejected.
     */
    public function test_invalid_scope_preview_and_state_are_rejected(): void {
        global $DB;

        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz1, $student1, $teacher, $operator] = $this->create_fixture($clock);
        [$quiz2, $student2, , $operator2] = $this->create_fixture($clock);
        $attempt2 = $this->start_attempt($quiz2, $student2, $operator2, $clock);
        $service = new incident_service($clock);

        // Wrong quiz scope.
        $this->setUser($operator);
        try {
            $service->record($quiz1->cmid, (int) $attempt2->id, 'Cross-quiz attempt.', false);
            $this->fail('Attempt from another quiz must be rejected.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('incidentinvalidattempt', $exception->errorcode);
        }

        // Preview attempt (preview = 1) must be rejected.
        $this->setUser($teacher);
        $quizobj = quiz_settings::create($quiz1->id, $teacher->id);
        $preview = quiz_prepare_and_start_new_attempt($quizobj, 1, null, false, [], [], $teacher->id);
        $this->assertSame(1, (int) $preview->preview);
        $this->setUser($operator);
        try {
            $service->record($quiz1->cmid, (int) $preview->id, 'Preview attempt.', false);
            $this->fail('Preview attempts must be rejected.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('incidentinvalidattempt', $exception->errorcode);
        }

        // Unknown / invalid attempt state must be rejected.
        $attempt1 = $this->start_attempt($quiz1, $student1, $operator, $clock);
        $DB->set_field('quiz_attempts', 'state', 'notstarted', ['id' => $attempt1->id]);
        $this->setUser($operator);
        try {
            $service->record($quiz1->cmid, (int) $attempt1->id, 'Invalid state.', false);
            $this->fail('Invalid attempt state must be rejected.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('incidentinvalidattemptstate', $exception->errorcode);
        }
    }

    /**
     * Authority loss (revocation, suspension, rule disabled, unrelated user) immediately denies recording.
     *
     * @dataProvider authority_loss_provider
     * @param string $scenario Authority revocation scenario.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('authority_loss_provider')]
    public function test_authority_revalidation_denies_incident_recording(string $scenario): void {
        global $CFG;

        require_once($CFG->dirroot . '/user/lib.php');
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student, , $operator] = $this->create_fixture($clock);
        $attempt = $this->start_attempt($quiz, $student, $operator, $clock);
        $service = new incident_service($clock);

        if ($scenario === 'revoked') {
            $this->setAdminUser();
            $delegation = array_values(delegation_manager::list_current($quiz->id))[0];
            delegation_manager::revoke($quiz->id, $delegation->id, get_admin()->id, $clock->time());
            $this->setUser($operator);
        } else if ($scenario === 'suspended') {
            user_update_user((object) ['id' => $operator->id, 'suspended' => 1]);
            $this->setUser($operator);
        } else if ($scenario === 'disabled') {
            $this->setAdminUser();
            $quiz->presencial_enabled = 0;
            $quiz->instance = $quiz->id;
            $quiz->quizpassword = $quiz->password;
            \quiz_update_instance($quiz, null);
            $this->setUser($operator);
        } else if ($scenario === 'outsider') {
            $this->setUser(self::getDataGenerator()->create_user());
        }

        $this->expectException(\moodle_exception::class);
        $service->record($quiz->cmid, (int) $attempt->id, 'Should not be permitted.', false);
    }

    /**
     * Authority loss scenarios for incident recording.
     *
     * @return array
     */
    public static function authority_loss_provider(): array {
        return [
            'revoked delegation' => ['revoked'],
            'suspended account' => ['suspended'],
            'rule disabled' => ['disabled'],
            'unrelated user' => ['outsider'],
        ];
    }

    /**
     * Professor history listing works after quiz closing, supports filters, and rejects non-managers.
     */
    public function test_professor_history_listing_filters_and_access_control(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student1, $teacher, $operator] = $this->create_fixture($clock);
        $student2 = self::getDataGenerator()->create_user(['firstname' => 'Maria', 'lastname' => 'Silva']);
        self::getDataGenerator()->enrol_user($student2->id, $quiz->course, 'student');
        $attempt1 = $this->start_attempt($quiz, $student1, $operator, $clock);
        $attempt2 = $this->start_attempt($quiz, $student2, $operator, $clock);

        $service = new incident_service($clock);
        $this->setUser($operator);
        $first = $service->record($quiz->cmid, (int) $attempt1->id, 'First warning.', false);
        $clock->bump(60);
        $second = $service->record($quiz->cmid, (int) $attempt2->id, 'Severe violation.', true);

        // Move past quiz closing and finish remaining attempt.
        $this->setUser($student1);
        quiz_attempt::create((int) $attempt1->id)->process_finish($clock->time(), false, $clock->time(), true);
        $clock->set_to((int) $quiz->timeclose + 3600);

        // Professor can still consult full history after closing, newest first.
        $this->setUser($teacher);
        $all = $service->list_for_quiz($quiz->cmid);
        $this->assertSame(2, $all['total']);
        $this->assertSame([$second['incident']['id'], $first['incident']['id']], array_column($all['items'], 'id'));

        // Filter by action.
        $finishedonly = $service->list_for_quiz($quiz->cmid, 0, 20, '', incident_service::ACTION_FINISH);
        $this->assertSame(1, $finishedonly['total']);
        $this->assertSame($second['incident']['id'], $finishedonly['items'][0]['id']);

        // Filter by student name.
        $filtered = $service->list_for_quiz($quiz->cmid, 0, 20, 'Maria');
        $this->assertSame(1, $filtered['total']);
        $this->assertSame('Maria Silva', $filtered['items'][0]['studentname']);

        // Delegated applicator without mod/quiz:manage cannot read the Professor history page.
        $this->setUser($operator);
        $this->expectException(\required_capability_exception::class);
        $service->list_for_quiz($quiz->cmid);
    }

    /**
     * Student attempt status endpoint reflects remote incident finishing and blocks other students.
     */
    public function test_read_attempt_status_reflects_remote_finish_and_enforces_ownership(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(time());
        [$quiz, $student, , $operator] = $this->create_fixture($clock);
        $otherstudent = self::getDataGenerator()->create_user();
        self::getDataGenerator()->enrol_user($otherstudent->id, $quiz->course, 'student');
        $attempt = $this->start_attempt($quiz, $student, $operator, $clock);

        $this->setUser($student);
        $before = read_attempt_status::execute((int) $attempt->id);
        $this->assertSame(quiz_attempt::IN_PROGRESS, $before['state']);
        $this->assertFalse($before['finishedbyincident']);
        $this->assertStringContainsString('attempt_finished.php?attemptid=' . $attempt->id, $before['redirecturl']);

        // A normally finished attempt must not report finishedbyincident.
        $normalattempt = $this->start_attempt($quiz, $otherstudent, $operator, $clock);
        $this->setUser($otherstudent);
        quiz_attempt::create((int) $normalattempt->id)->process_finish($clock->time(), false, $clock->time(), true);
        $normalstatus = read_attempt_status::execute((int) $normalattempt->id);
        $this->assertSame(quiz_attempt::FINISHED, $normalstatus['state']);
        $this->assertFalse($normalstatus['finishedbyincident']);

        $this->setUser($operator);
        (new incident_service($clock))->record($quiz->cmid, (int) $attempt->id, 'Closed remotely.', true);

        $this->setUser($student);
        $after = read_attempt_status::execute((int) $attempt->id);
        $this->assertSame(quiz_attempt::FINISHED, $after['state']);
        $this->assertTrue($after['finishedbyincident']);

        $this->setUser($otherstudent);
        $this->expectException(\dml_missing_record_exception::class);
        read_attempt_status::execute((int) $attempt->id);
    }

    /**
     * Create a configured quiz with one question, student, teacher, and unenrolled applicator.
     *
     * @param \core\clock $clock Frozen test clock.
     * @param int $attempts Allowed attempts.
     * @return array Quiz, student, teacher, applicator.
     */
    private function create_fixture(\core\clock $clock, int $attempts = 1): array {
        $this->setAdminUser();
        $generator = self::getDataGenerator();
        $course = $generator->create_course();
        $quizobj = $generator->get_plugin_generator('mod_quiz')->create_test_quiz(
            [['Question 1', 1, 'truefalse']],
            ['course' => $course->id, 'attempts' => $attempts],
        );
        $quiz = $quizobj->get_quiz();
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, $course->id, false, MUST_EXIST);
        $quiz->cmid = $cm->id;
        $quiz->coursemodule = $cm->id;
        $quiz->presencial_enabled = 1;
        $quiz->timeopen = $clock->time() - 1000;
        $quiz->timeclose = $clock->time() + 10_000;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);

        $student = $generator->create_user(['firstname' => 'Ana', 'lastname' => 'Souza']);
        $teacher = $generator->create_user(['firstname' => 'Prof', 'lastname' => 'Docente']);
        $operator = $generator->create_user(['firstname' => 'Carlos', 'lastname' => 'Aplicador']);
        $generator->enrol_user($student->id, $course->id, 'student');
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        delegation_manager::include_users($quiz->id, [$operator->id], get_admin()->id, 'direct', $clock->time());
        return [$quiz, $student, $teacher, $operator];
    }

    /**
     * Authorize and start one real attempt for a student.
     *
     * @param \stdClass $quiz Quiz record.
     * @param \stdClass $student Student user.
     * @param \stdClass $operator Operator user.
     * @param \core\clock $clock Frozen clock.
     * @return \stdClass Created attempt record.
     */
    private function start_attempt(\stdClass $quiz, \stdClass $student, \stdClass $operator, \core\clock $clock): \stdClass {
        $reqservice = new release_request_service($clock);
        $this->setUser($student);
        $request = $reqservice->ensure_pending($quiz->id, $student->id, $reqservice->next_attempt_number($quiz->id, $student->id));
        $this->setUser($operator);
        $reqservice->authorize($request->id);
        $this->setUser($student);
        $attempt = $reqservice->start_authorized_attempt($request->id);
        $this->assertNotNull($attempt);
        return $attempt;
    }
}
