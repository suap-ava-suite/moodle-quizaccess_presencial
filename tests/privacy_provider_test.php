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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace quizaccess_presencial;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use quizaccess_presencial\local\delegation_manager;
use quizaccess_presencial\local\incident_service;
use quizaccess_presencial\local\release_request_service;
use quizaccess_presencial\privacy\provider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/accessrule/presencial/rule.php');
require_once($CFG->dirroot . '/mod/quiz/lib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\quizaccess_presencial\privacy\provider::class)]
/**
 * Privacy API boundary tests for delegations, invitations, and release requests.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_presencial\privacy\provider
 */
final class privacy_provider_test extends \advanced_testcase {
    /**
     * Privacy callbacks ignore contexts for activities other than a Quiz.
     */
    public function test_non_quiz_module_context_is_ignored(): void {
        $this->resetAfterTest();
        $course = self::getDataGenerator()->create_course();
        $forum = self::getDataGenerator()->get_plugin_generator('mod_forum')->create_instance([
            'course' => $course->id,
        ]);
        $context = \context_module::instance($forum->cmid);
        $userlist = new userlist($context, 'quizaccess_presencial');

        provider::get_users_in_context($userlist);

        $this->assertEmpty($userlist->get_userids());
    }

    /**
     * Privacy discovery returns the Quiz context containing the user's delegation.
     */
    public function test_user_delegation_context_is_discovered(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = self::getDataGenerator()->create_course();
        $quiz = self::getDataGenerator()->get_plugin_generator('mod_quiz')->create_instance([
            'course' => $course->id,
            'timeopen' => time() - HOURSECS,
            'timeclose' => time() + (4 * HOURSECS),
        ]);
        $quiz->coursemodule = $quiz->cmid;
        $quiz->presencial_enabled = 1;
        $quiz->timeopen = time() - HOURSECS;
        $quiz->timeclose = time() + (2 * HOURSECS);
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $user = self::getDataGenerator()->create_user();
        delegation_manager::include_users($quiz->id, [$user->id], $GLOBALS['USER']->id);

        $contextlist = provider::get_contexts_for_userid($user->id);

        $this->assertEquals([(int) \context_module::instance($quiz->cmid)->id], $contextlist->get_contextids());
    }

    /**
     * Deleting privacy data in a Quiz context removes its current delegations.
     */
    public function test_delete_all_users_in_quiz_context_removes_delegations(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = self::getDataGenerator()->create_course();
        $quiz = self::getDataGenerator()->get_plugin_generator('mod_quiz')->create_instance([
            'course' => $course->id,
            'timeopen' => time() - HOURSECS,
            'timeclose' => time() + (4 * HOURSECS),
        ]);
        $quiz->coursemodule = $quiz->cmid;
        $quiz->presencial_enabled = 1;
        $quiz->timeopen = time() - HOURSECS;
        $quiz->timeclose = time() + (2 * HOURSECS);
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $user = self::getDataGenerator()->create_user();
        delegation_manager::include_users($quiz->id, [$user->id], $GLOBALS['USER']->id);
        $context = \context_module::instance($quiz->cmid);

        provider::delete_data_for_all_users_in_context($context);

        $this->assertEmpty(delegation_manager::list_current($quiz->id));
    }

    /**
     * Deleting a Quiz removes its delegation data before the module context disappears.
     */
    public function test_deleting_quiz_removes_delegation_data(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = self::getDataGenerator()->create_course();
        $quiz = self::getDataGenerator()->get_plugin_generator('mod_quiz')->create_instance([
            'course' => $course->id,
            'timeopen' => time() - HOURSECS,
            'timeclose' => time() + (4 * HOURSECS),
        ]);
        $quiz->coursemodule = $quiz->cmid;
        $quiz->presencial_enabled = 1;
        $quiz->timeopen = time() - HOURSECS;
        $quiz->timeclose = time() + (2 * HOURSECS);
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $user = self::getDataGenerator()->create_user();
        delegation_manager::include_users($quiz->id, [$user->id], $GLOBALS['USER']->id);

        course_delete_module($quiz->cmid);

        $this->assertFalse($DB->record_exists('quiz', ['id' => $quiz->id]));
        $this->assertFalse($DB->record_exists('quizaccess_presencial', ['quizid' => $quiz->id]));
        $this->assertFalse($DB->record_exists('quizaccess_presencial_delegation', ['quizid' => $quiz->id]));
    }

    /**
     * Context discovery, export, and deletion expose and remove the request data.
     */
    public function test_context_export_and_deletion(): void {
        global $DB;
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $course = self::getDataGenerator()->create_course();
        $quiz = self::getDataGenerator()->get_plugin_generator('mod_quiz')->create_test_quiz(
            [['First question', 1, 'truefalse']],
            ['course' => $course->id],
        )->get_quiz();
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, $course->id);
        $quiz->coursemodule = $cm->id;
        $quiz->presencial_enabled = 1;
        $quiz->timeopen = 1_799_999_000;
        $quiz->timeclose = 1_800_010_000;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $student = self::getDataGenerator()->create_user();
        $request = (new release_request_service($clock))->ensure_pending($quiz->id, $student->id, 1);
        (new release_request_service($clock))->reject($request->id, 'Complete rejection explanation.');
        $context = \context_module::instance($cm->id);

        $contexts = provider::get_contexts_for_userid($student->id);
        $contextids = array_map('intval', $contexts->get_contextids());
        $this->assertSame([(int) $context->id], $contextids);
        $approvedcontexts = new approved_contextlist($student, 'quizaccess_presencial', [$context->id]);
        writer::reset();
        $writer = writer::with_context($context);
        $this->assertFalse($writer->has_any_data());

        provider::export_user_data($approvedcontexts);

        $export = $writer->get_data([
            get_string('pluginname', 'quizaccess_presencial'),
            get_string('privacy:exportpath:request', 'quizaccess_presencial'),
            '1',
        ]);
        $this->assertNotEmpty($export);
        $this->assertSame((int) $quiz->id, $export->quizid);
        $this->assertSame(1, $export->attemptnumber);
        $this->assertSame('rejected', $export->state);
        $this->assertSame(get_string('yes'), $export->active);
        $this->assertSame('Complete rejection explanation.', $export->rejectionreason);
        $this->assertSame(userdate($request->timecreated), $export->timecreated);

        $clock->bump(1);
        (new release_request_service($clock))->ensure_pending($quiz->id, $student->id, 1);
        writer::reset();
        provider::export_user_data($approvedcontexts);
        $path = [get_string('pluginname', 'quizaccess_presencial'),
            get_string('privacy:exportpath:request', 'quizaccess_presencial')];
        $this->assertSame(get_string('no'), writer::with_context($context)->get_data([...$path, 1])->active);
        $this->assertSame(get_string('yes'), writer::with_context($context)->get_data([...$path, 2])->active);

        provider::delete_data_for_user($approvedcontexts);
        $this->assertFalse($DB->record_exists('quizaccess_presencial_req', ['id' => $request->id]));

        $secondstudent = self::getDataGenerator()->create_user();
        $secondrequest = (new release_request_service($clock))->ensure_pending($quiz->id, $secondstudent->id, 1);
        provider::delete_data_for_all_users_in_context($context);
        $this->assertFalse($DB->record_exists('quizaccess_presencial_req', ['id' => $secondrequest->id]));
    }

    /**
     * Incident privacy covers student and responsible operator discovery, export, individual, batch, and context erasure.
     */
    public function test_incidents_privacy_discovery_export_and_erasure(): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $generator = self::getDataGenerator();
        $course = $generator->create_course();
        $quizobj = $generator->get_plugin_generator('mod_quiz')->create_test_quiz(
            [['First question', 1, 'truefalse']],
            ['course' => $course->id],
        );
        $quiz = $quizobj->get_quiz();
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, $course->id);
        $quiz->coursemodule = $cm->id;
        $quiz->presencial_enabled = 1;
        $quiz->timeopen = 1_799_999_000;
        $quiz->timeclose = 1_800_010_000;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);

        $student1 = $generator->create_user();
        $student2 = $generator->create_user();
        $operator = $generator->create_user();
        $generator->enrol_user($student1->id, $course->id, 'student');
        $generator->enrol_user($student2->id, $course->id, 'student');
        delegation_manager::include_users($quiz->id, [$operator->id], get_admin()->id);

        $reqservice = new release_request_service($clock);
        $incservice = new incident_service($clock);
        $attempts = [];
        foreach ([$student1, $student2] as $student) {
            $req = $reqservice->ensure_pending($quiz->id, $student->id, 1);
            $this->setUser($operator);
            $reqservice->authorize($req->id);
            $this->setUser($student);
            $attempts[$student->id] = $reqservice->start_authorized_attempt($req->id);
        }

        $this->setUser($operator);
        $first = $incservice->record($cm->id, (int) $attempts[$student1->id]->id, 'Unauthorized notes found.', false);
        $second = $incservice->record($cm->id, (int) $attempts[$student2->id]->id, 'Phone used during exam.', true);

        $context = \context_module::instance($cm->id);
        $this->assertEquals([$context->id], provider::get_contexts_for_userid($student1->id)->get_contextids());
        $this->assertEquals([$context->id], provider::get_contexts_for_userid($operator->id)->get_contextids());

        $userlist = new userlist($context, 'quizaccess_presencial');
        provider::get_users_in_context($userlist);
        $this->assertContains((int) $student1->id, $userlist->get_userids());
        $this->assertContains((int) $student2->id, $userlist->get_userids());
        $this->assertContains((int) $operator->id, $userlist->get_userids());

        // Export for student1 and responsible operator.
        writer::reset();
        provider::export_user_data(new approved_contextlist($student1, 'quizaccess_presencial', [$context->id]));
        $studentdata = writer::with_context($context)->get_data([
            get_string('pluginname', 'quizaccess_presencial'),
            get_string('privacy:exportpath:incident', 'quizaccess_presencial'),
            1,
        ]);
        $this->assertSame('Unauthorized notes found.', $studentdata->description);
        $this->assertSame(incident_service::ACTION_RECORD, $studentdata->action);

        writer::reset();
        provider::export_user_data(new approved_contextlist($operator, 'quizaccess_presencial', [$context->id]));
        $opfirst = writer::with_context($context)->get_data([
            get_string('pluginname', 'quizaccess_presencial'),
            get_string('privacy:exportpath:incident', 'quizaccess_presencial'),
            1,
        ]);
        $opsecond = writer::with_context($context)->get_data([
            get_string('pluginname', 'quizaccess_presencial'),
            get_string('privacy:exportpath:incident', 'quizaccess_presencial'),
            2,
        ]);
        $this->assertSame('Unauthorized notes found.', $opfirst->description);
        $this->assertSame('Phone used during exam.', $opsecond->description);

        // Erasing the operator anonymizes createdby while keeping the student incident records.
        provider::delete_data_for_user(new approved_contextlist($operator, 'quizaccess_presencial', [$context->id]));
        $firstauthor = $DB->get_field('quizaccess_presencial_incident', 'createdby', ['id' => $first['incident']['id']]);
        $secondauthor = $DB->get_field('quizaccess_presencial_incident', 'createdby', ['id' => $second['incident']['id']]);
        $this->assertSame(0, (int) $firstauthor);
        $this->assertSame(0, (int) $secondauthor);
        $this->assertEmpty(provider::get_contexts_for_userid($operator->id)->get_contextids());

        // Erasing student1 deletes only student1's incidents.
        provider::delete_data_for_user(new approved_contextlist($student1, 'quizaccess_presencial', [$context->id]));
        $this->assertFalse($DB->record_exists('quizaccess_presencial_incident', ['id' => $first['incident']['id']]));
        $this->assertTrue($DB->record_exists('quizaccess_presencial_incident', ['id' => $second['incident']['id']]));

        // Batch erasure removes student2's incident.
        provider::delete_data_for_users(new approved_userlist($context, 'quizaccess_presencial', [$student2->id]));
        $this->assertFalse($DB->record_exists('quizaccess_presencial_incident', ['id' => $second['incident']['id']]));

        // Context erasure deletes all remaining incidents in the quiz context.
        $this->setAdminUser();
        $third = $incservice->record($cm->id, (int) $attempts[$student2->id]->id, 'Post-submission check.', false);
        provider::delete_data_for_all_users_in_context($context);
        $this->assertFalse($DB->record_exists('quizaccess_presencial_incident', ['id' => $third['incident']['id']]));
    }
}
