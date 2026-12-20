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
use quizaccess_presencial\external\get_panel_state;
use quizaccess_presencial\local\application_panel;
use quizaccess_presencial\local\applications;
use quizaccess_presencial\local\delegation_manager;
use quizaccess_presencial\local\incident_service;
use quizaccess_presencial\local\release_request_service;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/accessrule/presencial/rule.php');
require_once($CFG->dirroot . '/mod/quiz/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(application_panel::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(get_panel_state::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(applications::class)]
/**
 * Tests for the three-column Application panel snapshot, visibility after closing, identity isolation, and pre-auth badge.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_presencial\local\application_panel
 * @covers     \quizaccess_presencial\external\get_panel_state
 * @covers     \quizaccess_presencial\local\applications
 */
final class application_panel_test extends \advanced_testcase {
    /**
     * The panel separates requested, in-progress, and completed attempts with operational identity only.
     */
    public function test_three_column_state_exposes_only_operational_identity_and_excludes_previews(): void {
        global $CFG;

        require_once($CFG->dirroot . '/user/lib.php');
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(time());
        [$quiz, $teacher, $operator] = $this->create_quiz_fixture($clock);

        $generator = self::getDataGenerator();
        $studentreq = $generator->create_user(['firstname' => 'Req', 'lastname' => 'Student']);
        $studentauth = $generator->create_user(['firstname' => 'Auth', 'lastname' => 'Student']);
        $studentrej = $generator->create_user(['firstname' => 'Rej', 'lastname' => 'Student']);
        $studentinprog = $generator->create_user(['firstname' => 'Prog', 'lastname' => 'Student']);
        $studentdone = $generator->create_user(['firstname' => 'Done', 'lastname' => 'Student']);
        foreach ([$studentreq, $studentauth, $studentrej, $studentinprog, $studentdone] as $student) {
            $generator->enrol_user($student->id, $quiz->course, 'student');
        }
        user_update_user((object) ['id' => $studentinprog->id, 'idnumber' => 'MAT-2026', 'phone1' => '999999']);
        $CFG->showuseridentity = 'idnumber,phone1';
        $CFG->hiddenuserfields = 'phone1';
        $roleid = create_role('Identity reader', 'panelidentityreader', '');
        assign_capability('moodle/site:viewuseridentity', CAP_ALLOW, $roleid, \context_system::instance());
        role_assign($roleid, $operator->id, \context_system::instance());

        $reqservice = new release_request_service($clock);
        $incservice = new incident_service($clock);

        // Student 1: pending request in Requested column.
        $this->setUser($studentreq);
        $pending = $reqservice->ensure_pending($quiz->id, $studentreq->id, 1);

        // Student 1b: authorized request (not yet started) in Authorized column.
        $this->setUser($studentauth);
        $authorized = $reqservice->ensure_pending($quiz->id, $studentauth->id, 1);
        $this->setUser($operator);
        $reqservice->authorize($authorized->id);

        // Student 1c: rejected request moved to Completed column.
        $this->setUser($studentrej);
        $rejected = $reqservice->ensure_pending($quiz->id, $studentrej->id, 1);
        $this->setUser($operator);
        $reqservice->reject($rejected->id, 'Missing ID');

        // Student 2: attempt in progress with 1 recorded incident.
        $attemptinprog = $this->start_attempt($quiz, $studentinprog, $operator, $clock);
        $inprogstart = (int) $attemptinprog->timestart;
        $clock->set_to($inprogstart + 125);
        $this->setUser($operator);
        $incservice->record($quiz->cmid, (int) $attemptinprog->id, 'Checked seat.', false);

        // Student 3: attempt finished by incident.
        $attemptdone = $this->start_attempt($quiz, $studentdone, $operator, $clock);
        $donestart = (int) $attemptdone->timestart;
        $clock->set_to(max($inprogstart + 190, $donestart + 65));
        $expectedinprog = $clock->time() - $inprogstart;
        $expecteddone = $clock->time() - $donestart;
        $this->setUser($operator);
        $incservice->record($quiz->cmid, (int) $attemptdone->id, 'Unauthorized device.', true);

        // Teacher preview attempt must never appear in the panel.
        $this->setUser($teacher);
        $quizobj = quiz_settings::create($quiz->id, $teacher->id);
        quiz_prepare_and_start_new_attempt($quizobj, 1, null, false, [], [], $teacher->id);

        $this->setUser($operator);
        $state = get_panel_state::execute($quiz->cmid);

        $this->assertTrue($state['canoperate']);
        $this->assertSame(1, $state['requestedtotal']);
        $this->assertSame([$pending->id], array_column($state['requested'], 'id'));
        $this->assertSame([$authorized->id], array_column($state['authorized'], 'id'));
        $this->assertSame([$rejected->id], array_column($state['rejected'], 'id'));

        $this->assertCount(1, $state['inprogress']);
        $inprogcard = $state['inprogress'][0];
        $this->assertSame((int) $attemptinprog->id, $inprogcard['attemptid']);
        $this->assertSame(1, $inprogcard['attemptnumber']);
        $this->assertSame('Prog Student', $inprogcard['fullname']);
        $this->assertSame(['MAT-2026'], array_column($inprogcard['identity'], 'value'));
        $this->assertSame($expectedinprog, $inprogcard['durationseconds']);
        $this->assertSame(application_panel::format_duration($expectedinprog), $inprogcard['durationformatted']);
        $this->assertFalse($inprogcard['preauthorized']);
        $this->assertFalse($inprogcard['finishedbyincident']);
        $this->assertSame(1, $inprogcard['incidentcount']);
        $this->assertArrayNotHasKey('email', $inprogcard);
        $this->assertArrayNotHasKey('userid', $inprogcard);
        $this->assertArrayNotHasKey('sumgrades', $inprogcard);

        $this->assertCount(1, $state['completed']);
        $donecard = $state['completed'][0];
        $this->assertSame((int) $attemptdone->id, $donecard['attemptid']);
        $this->assertSame('Done Student', $donecard['fullname']);
        $this->assertTrue($donecard['finishedbyincident']);
        $this->assertSame(1, $donecard['incidentcount']);
        $this->assertSame($expecteddone, $donecard['durationseconds']);
        $this->assertSame(application_panel::format_duration($expecteddone), $donecard['durationformatted']);
    }

    /**
     * After general closing, a quiz remains visible while real attempts are in progress and hides once all finish.
     */
    public function test_quiz_remains_visible_after_closing_while_attempts_are_in_progress(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(time());
        [$quiz, $teacher, $operator] = $this->create_quiz_fixture($clock);
        $student = self::getDataGenerator()->create_user();
        self::getDataGenerator()->enrol_user($student->id, $quiz->course, 'student');
        self::getDataGenerator()->get_plugin_generator('mod_quiz')->create_override([
            'quiz' => $quiz->id,
            'userid' => $student->id,
            'timeclose' => $quiz->timeclose + 3600,
        ]);

        // Start a real attempt and a teacher preview attempt before closing.
        $attempt = $this->start_attempt($quiz, $student, $operator, $clock);
        $this->setUser($teacher);
        quiz_prepare_and_start_new_attempt(quiz_settings::create($quiz->id, $teacher->id), 1, null, false, [], [], $teacher->id);

        // Cross the general quiz closing while the student's attempt is still in progress.
        $clock->set_to((int) $quiz->timeclose + 10);
        $this->setUser($operator);
        $this->assertTrue(applications::has_delegations());
        $this->assertSame(1, applications::get_page()['total']);
        $panel = application_panel::get_state($quiz->cmid);
        $this->assertTrue($panel['application']['canoperate']);
        $this->assertCount(1, $panel['inprogress']);

        // Finish the student's attempt: preview attempt alone must not keep the quiz visible.
        $this->setUser($student);
        quiz_attempt::create((int) $attempt->id)->process_finish($clock->time(), false, $clock->time(), true);

        $this->setUser($operator);
        $this->assertFalse(applications::has_delegations());
        $this->assertSame(['total' => 0, 'items' => []], applications::get_page());
        $this->expectExceptionMessage(get_string('applicationaccessdenied', 'quizaccess_presencial'));
        application_panel::get_state($quiz->cmid);
    }

    /**
     * Pre-authorized attempts are flagged when preauthorizationid is present and degrade gracefully otherwise.
     */
    public function test_preauthorized_badge_detection_and_graceful_degradation(): void {
        global $DB;

        $this->resetAfterTest();
        $this->preventResetByRollback();
        $clock = $this->mock_clock_with_frozen(time());
        [$quiz, , $operator] = $this->create_quiz_fixture($clock);
        $student1 = self::getDataGenerator()->create_user();
        $student2 = self::getDataGenerator()->create_user();
        self::getDataGenerator()->enrol_user($student1->id, $quiz->course, 'student');
        self::getDataGenerator()->enrol_user($student2->id, $quiz->course, 'student');
        $attempt1 = $this->start_attempt($quiz, $student1, $operator, $clock);
        $attempt2 = $this->start_attempt($quiz, $student2, $operator, $clock);

        // Graceful degradation when preauthorizationid column is absent.
        $this->setUser($operator);
        $state = application_panel::get_state($quiz->cmid);
        $this->assertSame([false, false], array_column($state['inprogress'], 'preauthorized'));

        // Simulate #60/#62 schema column on quizaccess_presencial_req and clean it up reliably.
        $dbman = $DB->get_manager();
        $table = new \xmldb_table('quizaccess_presencial_req');
        $field = new \xmldb_field('preauthorizationid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'userid');
        $added = false;
        try {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
                $added = true;
            }
            $DB->set_field('quizaccess_presencial_req', 'preauthorizationid', 42, [
                'quizid' => $quiz->id,
                'userid' => $student1->id,
                'attemptnumber' => 1,
            ]);
            $state = application_panel::get_state($quiz->cmid);
            $byattempt = array_column($state['inprogress'], 'preauthorized', 'attemptid');
            $this->assertTrue($byattempt[(int) $attempt1->id]);
            $this->assertFalse($byattempt[(int) $attempt2->id]);
        } finally {
            if ($added && $dbman->field_exists($table, $field)) {
                $dbman->drop_field($table, $field);
            }
        }
    }

    /**
     * All pending requests are returned without truncation in the panel Requested column.
     */
    public function test_requested_column_returns_all_pending_requests_without_pagination(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(time());
        [$quiz, , $operator] = $this->create_quiz_fixture($clock);
        $generator = self::getDataGenerator();
        $reqservice = new release_request_service($clock);

        $expectedids = [];
        for ($i = 1; $i <= 25; $i++) {
            $student = $generator->create_user(['firstname' => 'Queue', 'lastname' => sprintf('Student %02d', $i)]);
            $generator->enrol_user($student->id, $quiz->course, 'student');
            $this->setUser($student);
            $clock->set_to($clock->time() + 1);
            $expectedids[] = (int) $reqservice->ensure_pending($quiz->id, $student->id, 1)->id;
        }

        $this->setUser($operator);
        $state = get_panel_state::execute($quiz->cmid);
        $this->assertSame(25, $state['requestedtotal']);
        $this->assertCount(25, $state['requested']);
        $this->assertSame($expectedids, array_column($state['requested'], 'id'));
    }

    /**
     * Create a configured quiz, teacher, and unenrolled applicator.
     *
     * @param \core\clock $clock Frozen clock.
     * @return array Quiz, teacher, applicator.
     */
    private function create_quiz_fixture(\core\clock $clock): array {
        $this->setAdminUser();
        $generator = self::getDataGenerator();
        $course = $generator->create_course();
        $quizobj = $generator->get_plugin_generator('mod_quiz')->create_test_quiz(
            [['Question 1', 1, 'truefalse']],
            ['course' => $course->id],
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

        $teacher = $generator->create_user();
        $operator = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        delegation_manager::include_users($quiz->id, [$operator->id], get_admin()->id, 'direct', $clock->time());
        return [$quiz, $teacher, $operator];
    }

    /**
     * Authorize and start a student's attempt.
     *
     * @param \stdClass $quiz Quiz record.
     * @param \stdClass $student Student user.
     * @param \stdClass $operator Operator user.
     * @param \core\clock $clock Frozen clock.
     * @return \stdClass Attempt record.
     */
    private function start_attempt(\stdClass $quiz, \stdClass $student, \stdClass $operator, \core\clock $clock): \stdClass {
        $reqservice = new release_request_service($clock);
        $this->setUser($student);
        $request = $reqservice->ensure_pending($quiz->id, $student->id, 1);
        $this->setUser($operator);
        $reqservice->authorize($request->id);
        $this->setUser($student);
        $attempt = $reqservice->start_authorized_attempt($request->id);
        $this->assertNotNull($attempt);
        return $attempt;
    }
}
