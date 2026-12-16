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

use quizaccess_presencial\local\applications;
use quizaccess_presencial\local\delegation_manager;
use quizaccess_presencial\local\operational_queue;
use quizaccess_presencial\local\qr_authorization;
use quizaccess_presencial\local\quiz_availability;
use quizaccess_presencial\local\release_request;
use quizaccess_presencial\local\release_request_service;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/accessrule/presencial/rule.php');
require_once($CFG->dirroot . '/mod/quiz/lib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(release_request_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(applications::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(operational_queue::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(qr_authorization::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(quiz_availability::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(delegation_manager::class)]
/**
 * Effective student availability through release and application-panel operations.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_presencial\local\release_request_service
 * @covers     \quizaccess_presencial\local\applications
 * @covers     \quizaccess_presencial\local\operational_queue
 * @covers     \quizaccess_presencial\local\qr_authorization
 * @covers     \quizaccess_presencial\local\quiz_availability
 * @covers     \quizaccess_presencial\local\delegation_manager
 */
final class effective_availability_test extends \advanced_testcase {
    /**
     * Student exceptions permit decisions before opening and after closing.
     *
     * @dataProvider extended_availability_provider
     * @param string $scope Individual or group override.
     * @param string $boundary Earlier opening or later closing.
     * @param string $actor Professor or delegated applicator.
     * @param bool $qr Whether the decision uses a QR code.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('extended_availability_provider')]
    public function test_exception_allows_operational_decisions(string $scope, string $boundary, string $actor, bool $qr): void {
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student, $teacher, $applicator] = $this->create_application($scope, $boundary);
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        if ($boundary === 'opening') {
            $ordinary = self::getDataGenerator()->create_user();
            $service->ensure_pending($quiz->id, $ordinary->id, 1);
        }
        $this->assertSame(1_800_000_120, $request->expiresat);
        $decisionactor = $actor === 'teacher' ? $teacher : $applicator;
        $this->setUser($decisionactor);
        $this->assertTrue(applications::get_application($quiz->cmid)['canoperate']);
        $queue = operational_queue::get_page($quiz->cmid);
        $this->assertSame([$request->id], array_column($queue['items'], 'id'));
        $this->assertSame(1, applications::get_page()['items'][0]['pendingcount']);
        if ($actor === 'applicator') {
            $this->assertTrue(applications::has_delegations());
            $this->assertFalse(is_enrolled(\context_module::instance($quiz->cmid), $applicator->id));
        }
        if ($qr) {
            $this->setUser($student);
            $token = qr_authorization::issue($request->id);
            $this->setUser($decisionactor);
            $authorized = qr_authorization::authorize($request->id, $token);
        } else {
            $authorized = $service->authorize($request->id);
        }
        $this->assertSame(release_request::STATE_AUTHORIZED, $authorized->state);
        $this->assertSame(1_800_000_120, $authorized->expiresat);
        $this->assertSame((int) $decisionactor->id, (int) $GLOBALS['USER']->id);
    }

    /**
     * Closed quizzes expose only actionable identities and disappear when that queue empties.
     *
     * @dataProvider revisable_state_provider
     * @param string $state State kept in the queue until the effective closing.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('revisable_state_provider')]
    public function test_queue_visibility_and_expiration_follow_the_student_closing(string $state): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_799_999_990);
        [$quiz, $student, , $applicator] = $this->create_application();
        $ordinary = self::getDataGenerator()->create_user(['firstname' => 'Ordinary', 'lastname' => 'Student']);
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $other = $service->ensure_pending($quiz->id, $ordinary->id, 1);
        $invitation = \quizaccess_presencial\local\invitation::generate($quiz->cmid, 0);
        $clock->bump(10);
        $this->setUser($applicator);
        if ($state === 'authorized') {
            $service->authorize($request->id);
        } else if ($state === 'rejected') {
            $service->reject($request->id, 'Check identity.');
        }
        $this->assertSame(1, $service->expire_due());
        $this->assertSame(release_request::STATE_EXPIRED, $service->get($other->id)->state);
        $this->assertSame($state, $service->read_status($request->id, $student->id)->state);
        $this->assertFalse(\quizaccess_presencial\local\invitation::validate($quiz->cmid, $invitation['token']));
        $this->assertTrue(applications::has_delegations());
        $page = operational_queue::get_page($quiz->cmid, 0, 1);
        $this->assertSame(1, $page['total']);
        $this->assertSame([$request->id], array_column($page['items'], 'id'));
        $this->assertArrayNotHasKey('email', $page['items'][0]);
        $this->assertArrayNotHasKey('userid', $page['items'][0]);
        $this->assertArrayNotHasKey('profileurl', $page['items'][0]);
        $clock->bump(120);
        $this->assertFalse(applications::has_delegations());
        $this->assertSame(['total' => 0, 'items' => []], applications::get_page());
        $this->assertSame(1, $service->expire_due());
        $this->assertSame(0, $service->expire_due());
        $this->assertSame(release_request::STATE_EXPIRED, $service->read_status($request->id, $student->id)->state);
        $this->expectExceptionMessage(get_string('applicationaccessdenied', 'quizaccess_presencial'));
        operational_queue::get_page($quiz->cmid);
    }

    /**
     * A newly shortened exception caps an existing request or decision on its next read.
     *
     * @dataProvider revisable_state_provider
     * @param string $state Current operational state.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('revisable_state_provider')]
    public function test_shortened_individual_exception_limits_existing_group_request(string $state): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_application('group');
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        if ($state === 'authorized') {
            $service->authorize($request->id);
        } else if ($state === 'rejected') {
            $service->reject($request->id, 'Check identity.');
        }
        self::getDataGenerator()->get_plugin_generator('mod_quiz')->create_override([
            'quiz' => $quiz->id, 'userid' => $student->id, 'timeclose' => 1_800_000_030,
        ]);
        $this->assertSame(1_800_000_030, $service->read_status($request->id, $student->id)->expiresat);
        $clock->bump(30);
        $this->assertSame(release_request::STATE_EXPIRED, $service->read_status($request->id, $student->id)->state);
        $this->assertFalse($service->begin_authorized_attempt($quiz->id, $student->id, 1));
    }

    /**
     * Supply every revisable decision, including rejection without an administrative timeout.
     *
     * @return array Request states visible in the operational queue.
     */
    public static function revisable_state_provider(): array {
        return [['pending'], ['authorized'], ['rejected']];
    }

    /**
     * A restrictive individual exception takes precedence over a group extension immediately.
     *
     * @dataProvider unavailable_decision_provider
     * @param string $boundary Effective boundary that excludes the current instant.
     * @param string $actor Decision actor.
     * @param string $decision Panel authorization, rejection or QR authorization.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unavailable_decision_provider')]
    public function test_no_decision_outside_current_student_availability(string $boundary, string $actor, string $decision): void {
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student, $teacher, $applicator] = $this->create_application('group');
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $this->setUser($student);
        $token = qr_authorization::issue($request->id);
        self::getDataGenerator()->get_plugin_generator('mod_quiz')->create_override([
            'quiz' => $quiz->id, 'userid' => $student->id,
            'timeopen' => $boundary === 'opening' ? 1_800_000_030 : 1_799_999_940,
            'timeclose' => $boundary === 'closing' ? 1_800_000_000 : 1_800_000_120,
        ]);
        $this->setUser($actor === 'teacher' ? $teacher : $applicator);
        try {
            if ($decision === 'qr') {
                qr_authorization::authorize($request->id, $token);
            } else {
                $service->$decision($request->id);
            }
            $this->fail('Decisions must respect the current effective availability.');
        } catch (\moodle_exception $exception) {
            $this->assertContains($exception->errorcode, ['nopermissions', 'authorizationperiodinactive']);
        }
        $this->assertNotSame(release_request::STATE_AUTHORIZED, $service->get($request->id)->state);
        $this->setUser($applicator);
        $this->assertFalse(applications::has_delegations());
        $this->assertFalse($service->begin_authorized_attempt($quiz->id, $student->id, 1));
    }

    /**
     * A postponed individual opening retires existing requests on polling or expiration.
     *
     * @dataProvider revisable_state_provider
     * @param string $state Current operational state.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('revisable_state_provider')]
    public function test_postponed_opening_expires_existing_requests(string $state): void {
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_application('group');
        $service = new release_request_service();
        $polled = $service->ensure_pending($quiz->id, $student->id, 1);
        $scheduled = $service->ensure_pending($quiz->id, $student->id, 2);
        foreach ([$polled, $scheduled] as $request) {
            if ($state === 'authorized') {
                $service->authorize($request->id);
            } else if ($state === 'rejected') {
                $service->reject($request->id, 'Check identity.');
            }
        }
        self::getDataGenerator()->get_plugin_generator('mod_quiz')->create_override([
            'quiz' => $quiz->id, 'userid' => $student->id, 'timeopen' => 1_800_000_030,
        ]);
        $this->assertSame(release_request::STATE_EXPIRED, $service->read_status($polled->id, $student->id)->state);
        $this->assertSame(1, $service->expire_due());
        $this->assertSame(release_request::STATE_EXPIRED, $service->get($scheduled->id)->state);
        $this->assertSame(0, $service->expire_due());
    }

    /**
     * Bulk availability preserves individual precedence, unbounded group dates and the operator's session.
     */
    public function test_group_dates_are_combined_per_student_without_changing_the_operator(): void {
        global $USER;

        $this->resetAfterTest();
        $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student, , $applicator] = $this->create_application('group');
        $generator = self::getDataGenerator();
        $other = $generator->create_user();
        $generator->enrol_user($other->id, $quiz->course, 'student');
        $ordinary = $generator->create_user();
        $group = $generator->create_group(['courseid' => $quiz->course, 'visibility' => GROUPS_VISIBILITY_MEMBERS]);
        foreach ([$student, $other] as $member) {
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $member->id]);
        }
        $generator->get_plugin_generator('mod_quiz')->create_override([
            'quiz' => $quiz->id, 'groupid' => $group->id, 'timeopen' => 0, 'timeclose' => 0,
        ]);
        $generator->get_plugin_generator('mod_quiz')->create_override([
            'quiz' => $quiz->id, 'userid' => $student->id, 'timeclose' => 1_800_000_060,
        ]);
        $this->setUser($applicator);
        has_capability('mod/quiz:manage', \context_module::instance($quiz->cmid));
        $operator = $USER;
        $access = $USER->access;
        $availability = quiz_availability::for_students($quiz->id, [$student->id, $other->id, $ordinary->id]);

        $this->assertSame(0, $availability[$student->id]->timeopen);
        $this->assertSame(1_800_000_060, $availability[$student->id]->timeclose);
        $this->assertSame(0, $availability[$other->id]->timeopen);
        $this->assertSame(0, $availability[$other->id]->timeclose);
        $this->assertSame(1_799_996_400, $availability[$ordinary->id]->timeopen);
        $this->assertSame(1_799_999_999, $availability[$ordinary->id]->timeclose);
        $this->assertSame($operator, $USER);
        $this->assertSame($access, $USER->access);
    }

    /**
     * Fully hidden group exceptions follow the student's capability, independently of the operator.
     *
     * @dataProvider hidden_group_provider
     * @param bool $viewhidden Whether the student can see fully hidden groups.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('hidden_group_provider')]
    public function test_hidden_group_dates_follow_student_permissions(bool $viewhidden): void {
        $this->resetAfterTest();
        [$quiz, , , $applicator] = $this->create_application('group');
        $generator = self::getDataGenerator();
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $quiz->course, 'student');
        $group = $generator->create_group(['courseid' => $quiz->course, 'visibility' => GROUPS_VISIBILITY_NONE]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
        $generator->get_plugin_generator('mod_quiz')->create_override([
            'quiz' => $quiz->id, 'groupid' => $group->id, 'timeopen' => 0, 'timeclose' => 0,
        ]);
        if ($viewhidden) {
            $roleid = create_role('Hidden groups', 'hiddengroups', '');
            $context = \context_course::instance($quiz->course);
            assign_capability('moodle/course:viewhiddengroups', CAP_ALLOW, $roleid, $context);
            role_assign($roleid, $student->id, $context);
        }
        $this->setUser($student);
        $native = quiz_update_effective_access(clone $quiz, $student->id);
        $this->setUser($applicator);
        $effective = quiz_availability::for_student($quiz->id, $student->id);
        $this->assertSame((int) $native->timeopen, $effective->timeopen);
        $this->assertSame((int) $native->timeclose, $effective->timeclose);
        $this->assertSame($viewhidden ? 0 : 1_799_999_999, $effective->timeclose);
    }

    /**
     * Supply both student permissions for fully hidden groups.
     *
     * @return array Capability states.
     */
    public static function hidden_group_provider(): array {
        return [[false], [true]];
    }

    /**
     * Supply every decision path outside either effective boundary.
     *
     * @return array Boundary, actor and decision combinations.
     */
    public static function unavailable_decision_provider(): array {
        $cases = [];
        foreach (['opening', 'closing'] as $boundary) {
            foreach (['teacher', 'applicator'] as $actor) {
                foreach (['authorize', 'reject', 'qr'] as $decision) {
                    $cases["$boundary $actor $decision"] = [$boundary, $actor, $decision];
                }
            }
        }
        return $cases;
    }

    /**
     * Supply both override scopes and all authorized decision paths.
     *
     * @return array Scopes, boundaries and authorized decision paths.
     */
    public static function extended_availability_provider(): array {
        $cases = [];
        foreach (['user', 'group'] as $scope) {
            foreach (['opening', 'closing'] as $boundary) {
                foreach (['teacher', 'applicator'] as $actor) {
                    foreach ([false, true] as $qr) {
                        $cases["$scope $boundary $actor " . ($qr ? 'qr' : 'panel')] = [$scope, $boundary, $actor, $qr];
                    }
                }
            }
        }
        return $cases;
    }

    /**
     * Create a quiz outside general availability with one currently available student.
     *
     * @param string $scope Override scope.
     * @param string $boundary General boundary outside the current instant.
     * @return array Quiz, student, professor and unenrolled applicator.
     */
    private function create_application(string $scope = 'user', string $boundary = 'closing'): array {
        $this->setAdminUser();
        $generator = self::getDataGenerator();
        $course = $generator->create_course();
        $quiz = $generator->create_module('quiz', [
            'course' => $course->id, 'presencial_enabled' => 1,
            'timeopen' => $boundary === 'opening' ? 1_800_000_600 : 1_799_996_400,
            'timeclose' => $boundary === 'opening' ? 1_800_003_600 : 1_799_999_999,
        ]);
        $student = $generator->create_user();
        $teacher = $generator->create_user();
        $applicator = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        delegation_manager::include_users($quiz->id, [$applicator->id], get_admin()->id);
        $override = ['quiz' => $quiz->id, 'timeopen' => 1_799_999_940, 'timeclose' => 1_800_000_120];
        if ($scope === 'group') {
            $group = $generator->create_group([
                'courseid' => $course->id, 'visibility' => GROUPS_VISIBILITY_MEMBERS,
            ]);
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
            $override['groupid'] = $group->id;
        } else {
            $override['userid'] = $student->id;
        }
        $generator->get_plugin_generator('mod_quiz')->create_override($override);
        return [$quiz, $student, $teacher, $applicator];
    }
}
