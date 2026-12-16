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

use quizaccess_presencial\local\applications;
use quizaccess_presencial\local\delegation_manager;
use quizaccess_presencial\local\invitation;
use quizaccess_presencial\local\operational_queue;
use quizaccess_presencial\local\release_request;
use quizaccess_presencial\local\release_request_service;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/accessrule/presencial/rule.php');
require_once($CFG->dirroot . '/mod/quiz/lib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\quizaccess_presencial::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(delegation_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(release_request_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(operational_queue::class)]
/**
 * Configuration transitions through the public Moodle integration boundaries.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_presencial
 * @covers     \quizaccess_presencial\local\delegation_manager
 * @covers     \quizaccess_presencial\local\release_request_service
 * @covers     \quizaccess_presencial\local\operational_queue
 */
final class configuration_lifecycle_test extends \advanced_testcase {
    /**
     * A period without closing permits decisions and attempts while administrative deadlines still apply.
     *
     * @dataProvider opening_bounds
     * @param int $opening Native opening, or zero for none.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('opening_bounds')]
    public function test_period_without_closing_remains_operational(int $opening): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $quiz->timeopen = $opening;
        $quiz->timeclose = 0;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $student = self::getDataGenerator()->create_user();
        self::getDataGenerator()->enrol_user($student->id, $quiz->course, 'student');
        $applicator = self::getDataGenerator()->create_user();
        delegation_manager::include_users($quiz->id, [$applicator->id], $GLOBALS['USER']->id);
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $this->assertSame(1_800_000_900, $request->expiresat);
        $this->assertSame(release_request::STATE_PENDING, $service->read_status($request->id, $student->id)->state);
        // Saving the unbounded period again must not retire a pending request.
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $this->setUser($applicator);
        $authorized = $service->authorize($request->id);
        $this->assertSame(1_800_000_300, $authorized->expiresat);
        $this->assertSame(0, $service->expire_due());
        $this->assertSame(release_request::STATE_AUTHORIZED, $service->read_status($request->id, $student->id)->state);
        $this->setUser($student);
        $attempt = $service->start_authorized_attempt($request->id);
        $this->assertNotNull($attempt);
        $this->assertSame(release_request::STATE_CONSUMED, $service->get($request->id)->state);
        $this->setAdminUser();
        $other = self::getDataGenerator()->create_user();
        $pending = $service->ensure_pending($quiz->id, $other->id, 1);
        $unusedstudent = self::getDataGenerator()->create_user();
        $unused = $service->ensure_pending($quiz->id, $unusedstudent->id, 1);
        $service->authorize($unused->id);
        $clock->bump(300);
        $this->assertSame(1, $service->expire_due());
        $this->assertSame(release_request::STATE_EXPIRED, $service->get($unused->id)->state);
        $clock->bump(600);
        $this->assertSame(1, $service->expire_due());
        $this->assertSame(release_request::STATE_EXPIRED, $service->get($pending->id)->state);
        $this->assertTrue(delegation_manager::is_active_applicator($quiz->id, $applicator->id));
    }

    /**
     * Native opening configurations for a quiz without closing.
     * @return array Opening bounds.
     */
    public static function opening_bounds(): array {
        return ['no opening' => [0], 'with opening' => [1_799_999_000]];
    }

    /**
     * A link without closing stays valid until a finite closing ends it irreversibly.
     */
    public function test_unbounded_invitation_survives_cron_and_ends_at_a_later_closing(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $quiz->timeclose = 0;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $issued = invitation::generate($quiz->cmid, 0);
        $clock->bump(DAYSECS);
        (new \quizaccess_presencial\task\expire_invitations())->execute();
        $this->assertTrue(invitation::validate($quiz->cmid, $issued['token']));
        $user = self::getDataGenerator()->create_user();
        $this->setUser($user);
        $accepted = invitation::accept($quiz->cmid, $issued['token']);
        $this->assertTrue(delegation_manager::is_active_applicator($quiz->id, $user->id));
        $this->setAdminUser();
        // Correcting an ongoing opening must preserve the unbounded link.
        $quiz->timeopen -= HOURSECS;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $this->assertTrue(invitation::validate($quiz->cmid, $issued['token']));
        $quiz->timeclose = $clock->time() + 120;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $clock->bump(120);
        $quiz->timeclose = 0;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $this->assertFalse(invitation::validate($quiz->cmid, $issued['token']));
        $this->assertTrue(delegation_manager::is_active_applicator($quiz->id, $user->id));
        $current = delegation_manager::list_current($quiz->id);
        $this->assertEquals($accepted['delegation']->id, reset($current)->id);
    }

    /**
     * Date changes preserve direct and accepted grants, while panel access follows the current period.
     *
     * @dataProvider period_changes
     * @param int $elapsed Seconds since the initial grant.
     * @param int $start New opening relative to the initial clock.
     * @param int $end New closing relative to the initial clock, or zero for no closing.
     * @param bool $visible Whether the application can be discovered.
     * @param bool $canoperate Whether the applicator can operate immediately.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('period_changes')]
    public function test_date_changes_preserve_the_team_and_update_panel_access(
        int $elapsed,
        int $start,
        int $end,
        bool $visible,
        bool $canoperate,
    ): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $direct = self::getDataGenerator()->create_user();
        $invited = self::getDataGenerator()->create_user();
        $revoked = self::getDataGenerator()->create_user();
        $included = delegation_manager::include_users($quiz->id, [$direct->id, $revoked->id], $GLOBALS['USER']->id);
        delegation_manager::revoke($quiz->id, $included[$revoked->id]->id, $GLOBALS['USER']->id);
        $issued = invitation::generate($quiz->cmid, 0);
        $this->setUser($invited);
        $accepted = invitation::accept($quiz->cmid, $issued['token']);
        $this->setAdminUser();
        $clock->bump($elapsed);
        $quiz->timeopen = 1_800_000_000 + $start;
        $quiz->timeclose = $end ? 1_800_000_000 + $end : 0;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $team = array_column(delegation_manager::list_current($quiz->id), null, 'userid');
        $this->assertCount(2, $team);
        $this->assertEquals($included[$direct->id], $team[$direct->id]);
        $this->assertEquals($accepted['delegation'], $team[$invited->id]);
        $this->assertFalse(delegation_manager::is_active_applicator($quiz->id, $revoked->id));
        foreach ([$direct, $invited] as $user) {
            $this->assertSame($canoperate, delegation_manager::is_active_applicator($quiz->id, $user->id));
            $this->setUser($user);
            $this->assertSame($visible, applications::has_delegations());
            $this->assertSame($visible ? 1 : 0, applications::get_page()['total']);
            if ($visible) {
                $application = applications::get_application($quiz->cmid);
                $this->assertSame($canoperate, $application['canoperate']);
                $this->assertEquals($quiz->timeopen, $application['timeopen']);
                $this->assertEquals($quiz->timeclose, $application['timeclose']);
            } else {
                $this->assert_refused(fn() => applications::get_application($quiz->cmid), 'applicationaccessdenied');
            }
        }
    }

    /**
     * Date changes relative to the initial frozen clock.
     * @return array Transitions and expected visibility and authority.
     */
    public static function period_changes(): array {
        return [
            'postponed opening' => [0, 600, 3600, true, false],
            'earlier opening' => [0, -2000, 3600, true, true],
            'extended closing' => [0, -1000, 7200, true, true],
            'shortened closing' => [0, -1000, 120, true, true],
            'immediate closing' => [0, -1000, -1, false, false],
            'reopened after closing' => [3600, -1000, 7200, true, true],
            'new future application after closing' => [3600, 4200, 7200, true, false],
            'removed closing' => [3600, -1000, 0, true, true],
        ];
    }

    /**
     * Closing immediately denies access to student data even before scheduled expiration runs.
     */
    public function test_closing_denies_access_to_the_operational_queue(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $quiz->timeclose = $clock->time() + 120;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $student = self::getDataGenerator()->create_user();
        $applicator = self::getDataGenerator()->create_user();
        delegation_manager::include_users($quiz->id, [$applicator->id], $GLOBALS['USER']->id);
        $request = (new release_request_service())->ensure_pending($quiz->id, $student->id, 1);
        $this->setUser($applicator);
        $queue = operational_queue::get_page($quiz->cmid);
        $this->assertSame(1, $queue['total']);
        $this->assertSame($request->id, $queue['items'][0]['id']);
        $clock->bump(120);
        $this->assert_refused(fn() => operational_queue::get_page($quiz->cmid), 'applicationaccessdenied');
    }

    /**
     * Direct inclusion stays idempotent while disabled, ended or not yet configured.
     *
     * @dataProvider inclusion_states
     * @param bool|null $enabled Whether the rule is enabled, or null before first configuration.
     * @param bool $ended Whether the configured period has ended.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('inclusion_states')]
    public function test_direct_inclusion_is_available_at_any_time(?bool $enabled, bool $ended): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        if ($enabled === null) {
            $course = self::getDataGenerator()->create_course();
            $quiz = self::getDataGenerator()->create_module('quiz', ['course' => $course->id]);
            $quiz->coursemodule = $quiz->cmid;
        } else {
            $quiz = $this->create_quiz();
            $quiz->presencial_enabled = (int) $enabled;
            $quiz->instance = $quiz->id;
            $quiz->quizpassword = $quiz->password;
            \quiz_update_instance($quiz, null);
        }
        if ($ended) {
            $clock->bump(3600);
        }
        $user = self::getDataGenerator()->create_user();
        $actorid = $GLOBALS['USER']->id;
        $first = delegation_manager::include_users($quiz->id, [$user->id], $actorid);
        $this->assertEquals($first, delegation_manager::include_users($quiz->id, [$user->id], $actorid));
        $this->assertCount(1, delegation_manager::list_current($quiz->id));
        $this->assertSame($enabled === true && !$ended, delegation_manager::is_active_applicator($quiz->id, $user->id));
        $quiz->presencial_enabled = 1;
        $quiz->timeopen = $clock->time() - HOURSECS;
        $quiz->timeclose = $clock->time() + HOURSECS;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $this->assertTrue(delegation_manager::is_active_applicator($quiz->id, $user->id));
        delegation_manager::revoke($quiz->id, $first[$user->id]->id, $actorid);
        $replacement = delegation_manager::include_users($quiz->id, [$user->id], $actorid);
        $this->assertNotEquals($first[$user->id]->id, $replacement[$user->id]->id);
        $this->assertCount(1, delegation_manager::list_current($quiz->id));
    }

    /**
     * Supply direct inclusion outside the current configured period.
     * @return array Configuration and elapsed-period states.
     */
    public static function inclusion_states(): array {
        return [
            'current' => [true, false],
            'disabled' => [false, false],
            'ended' => [true, true],
            'disabled and ended' => [false, true],
            'before first configuration' => [null, false],
        ];
    }

    /**
     * A shortened period suspends access at its end and reopening restores the same grant.
     */
    public function test_shortening_preserves_access_until_the_new_end(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $user = self::getDataGenerator()->create_user();
        $original = delegation_manager::include_users($quiz->id, [$user->id], $GLOBALS['USER']->id);
        $quiz->timeclose = 1_800_000_120;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);

        $this->assertTrue(delegation_manager::is_active_applicator($quiz->id, $user->id));
        $this->setUser($user);
        $this->assertTrue(applications::get_application($quiz->cmid)['canoperate']);
        $this->setAdminUser();
        $current = delegation_manager::list_current($quiz->id);
        $this->assertEquals($original[$user->id]->id, reset($current)->id);
        $clock->bump(120);
        $this->assertFalse(delegation_manager::is_active_applicator($quiz->id, $user->id));
        $quiz->timeclose = 1_800_003_600;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $current = delegation_manager::list_current($quiz->id);
        $this->assertEquals($original[$user->id]->id, reset($current)->id);
        $this->setUser($user);
        $this->assertTrue(applications::has_delegations());
        $this->assertTrue(applications::get_application($quiz->cmid)['canoperate']);
    }

    /**
     * Disablement preserves every non-revoked delegation, including after the period ends.
     *
     * @dataProvider delegation_states
     * @param bool $future Whether the period has not started.
     * @param bool $revoked Whether the delegation was revoked before disablement.
     * @param bool $elapsed Whether its deadline passes while disabled.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('delegation_states')]
    public function test_reenable_preserves_every_non_revoked_delegation(bool $future, bool $revoked, bool $elapsed): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        if ($future) {
            $quiz->timeopen = 1_800_000_600;
            $quiz->instance = $quiz->id;
            $quiz->quizpassword = $quiz->password;
            \quiz_update_instance($quiz, null);
        }
        $user = self::getDataGenerator()->create_user();
        $delegations = delegation_manager::include_users($quiz->id, [$user->id], $GLOBALS['USER']->id);
        $id = $delegations[$user->id]->id;
        if ($revoked) {
            delegation_manager::revoke($quiz->id, $id, $GLOBALS['USER']->id);
        }
        $sink = $this->redirectEvents();
        $quiz->presencial_enabled = 0;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $this->assertCount($revoked ? 0 : 1, delegation_manager::list_current($quiz->id));
        $this->assertFalse(delegation_manager::is_active_applicator($quiz->id, $user->id));
        $this->setUser($user);
        $this->assertFalse(applications::has_delegations());
        $this->assertEmpty(applications::get_page()['items']);
        $this->setAdminUser();
        if ($elapsed) {
            $clock->bump(3600);
        }
        $quiz->presencial_enabled = 1;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $current = delegation_manager::list_current($quiz->id);
        $valid = !$revoked && !$elapsed;
        $this->assertCount($revoked ? 0 : 1, $current);
        if (!$revoked) {
            $this->assertEquals($id, reset($current)->id);
        }
        $this->setUser($user);
        $this->assertSame($valid, applications::has_delegations());
        $this->assertSame($valid && !$future, delegation_manager::is_active_applicator($quiz->id, $user->id));
        $suspended = $this->delegation_events($sink->get_events(), 'suspended');
        $resumed = $this->delegation_events($sink->get_events(), 'resumed');
        $this->assertCount($revoked ? 0 : 1, $suspended);
        $this->assertCount($revoked ? 0 : 1, $resumed);
        if ($elapsed && !$revoked) {
            $this->setAdminUser();
            $quiz->timeclose = $clock->time() + HOURSECS;
            $quiz->instance = $quiz->id;
            $quiz->quizpassword = $quiz->password;
            \quiz_update_instance($quiz, null);
            $this->assertTrue(delegation_manager::is_active_applicator($quiz->id, $user->id));
            $this->setUser($user);
            $this->assertTrue(applications::has_delegations());
        }
    }

    /**
     * Supply every combination of delegation validity and suspension.
     *
     * @return array All combinations of delegation validity and configuration suspension.
     */
    public static function delegation_states(): array {
        $cases = [];
        foreach ([false, true] as $future) {
            foreach ([false, true] as $revoked) {
                foreach ([false, true] as $elapsed) {
                    $cases[] = [$future, $revoked, $elapsed];
                }
            }
        }
        return $cases;
    }

    /**
     * Postponement preserves the team and invitation while ending previous requests.
     */
    public function test_postponement_preserves_delegations_and_invitation_but_ends_requests(): void {
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $user = self::getDataGenerator()->create_user();
        $issued = invitation::generate($quiz->cmid, 0);
        $this->setUser($user);
        $original = invitation::accept($quiz->cmid, $issued['token']);
        $this->setAdminUser();
        $student = self::getDataGenerator()->create_user();
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $quiz->timeopen = 1_800_000_600;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $this->assertCount(1, delegation_manager::list_current($quiz->id));
        $this->assertTrue(invitation::validate($quiz->cmid, $issued['token']));
        $this->assertSame(release_request::STATE_EXPIRED, $service->get($request->id)->state);
        $quiz->timeopen = 1_799_999_000;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $this->assertCount(1, delegation_manager::list_current($quiz->id));
        $replacement = delegation_manager::include_users($quiz->id, [$user->id], $GLOBALS['USER']->id);
        $this->assertEquals($original['delegation']->id, $replacement[$user->id]->id);
    }

    /**
     * Access probes after the end do not expire the delegation or emit an expiration event.
     */
    public function test_period_end_preserves_the_delegation_without_expiration(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $user = self::getDataGenerator()->create_user();
        $original = delegation_manager::include_users($quiz->id, [$user->id], $GLOBALS['USER']->id);
        $sink = $this->redirectEvents();
        $clock->bump(3600);
        $this->assertFalse(delegation_manager::is_active_applicator($quiz->id, $user->id));
        $this->assertFalse(delegation_manager::is_active_applicator($quiz->id, $user->id));
        $this->assertEquals($original, array_column(delegation_manager::list_current($quiz->id), null, 'userid'));
        $this->assertEmpty($this->delegation_events($sink->get_events(), 'expired'));
        $quiz->timeclose = $clock->time() + HOURSECS;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $this->assertTrue(delegation_manager::is_active_applicator($quiz->id, $user->id));
    }

    /**
     * Disablement irreversibly ends each revisable request state and blocks every mutation.
     *
     * @dataProvider revisable_states
     * @param string $state Decision before disablement.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('revisable_states')]
    public function test_disablement_ends_requests_and_blocks_new_operations(string $state): void {
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $user = self::getDataGenerator()->create_user();
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $user->id, 1);
        if ($state === 'authorized') {
            $service->authorize($request->id);
        } else if ($state === 'rejected') {
            $service->reject($request->id, 'Identity not confirmed.');
        }
        $issued = invitation::generate($quiz->cmid, 0);
        $sink = $this->redirectEvents();
        $quiz->presencial_enabled = 0;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $this->assertSame(release_request::STATE_EXPIRED, $service->read_status($request->id, $user->id)->state);
        $this->assertFalse($service->begin_authorized_attempt($quiz->id, $user->id, 1));
        $this->assertFalse($service->is_authorized($quiz->id, $user->id, 1));
        $this->assert_refused(fn() => $service->ensure_pending($quiz->id, $user->id, 1), 'ruleisdisabled');
        $this->assert_refused(fn() => $service->authorize($request->id), 'authorizationperiodinactive');
        $this->assert_refused(fn() => $service->reject($request->id), 'authorizationperiodinactive');
        $this->assert_refused(fn() => invitation::accept($quiz->cmid, $issued['token']), 'invitationinvalid');
        $quiz->presencial_enabled = 1;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $this->assertFalse(invitation::validate($quiz->cmid, $issued['token']));
        $this->assertSame(release_request::STATE_EXPIRED, $service->read_status($request->id, $user->id)->state);
        $replacement = $service->ensure_pending($quiz->id, $user->id, 1);
        $this->assertNotSame($request->id, $replacement->id);
        (new \quizaccess_presencial\task\expire_requests())->execute();
        $events = array_filter($sink->get_events(), fn($event) =>
            $event instanceof \quizaccess_presencial\event\request_expired && $event->objectid == $request->id);
        $this->assertCount(1, $events);
    }

    /**
     * Supply all decisions that can still be revised.
     *
     * @return array All decisions still revisable before disablement.
     */
    public static function revisable_states(): array {
        return [['pending'], ['authorized'], ['rejected']];
    }

    /**
     * Ending a shortened period expires requests before their administrative deadline.
     *
     * @dataProvider revisable_states
     * @param string $state Decision before the period ends.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('revisable_states')]
    public function test_period_end_expires_requests_before_extension(string $state): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $user = self::getDataGenerator()->create_user();
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $user->id, 1);
        if ($state === 'authorized') {
            $service->authorize($request->id);
        } else if ($state === 'rejected') {
            $service->reject($request->id);
        }
        $quiz->timeclose = 1_800_000_120;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $clock->bump(120);
        $this->assertSame(release_request::STATE_EXPIRED, $service->read_status($request->id, $user->id)->state);
        $quiz->timeclose = 1_800_003_600;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $this->assertSame(release_request::STATE_EXPIRED, $service->get($request->id)->state);
    }

    /**
     * A period-end refusal expires only the student's own release and audits it once.
     */
    public function test_ended_period_refusal_materializes_request_expiration(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $quiz->timeclose = 1_800_000_120;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $pendingstudent = self::getDataGenerator()->create_user();
        $authorizedstudent = self::getDataGenerator()->create_user();
        $newstudent = self::getDataGenerator()->create_user();
        $service = new release_request_service();
        $pending = $service->ensure_pending($quiz->id, $pendingstudent->id, 1);
        $authorized = $service->ensure_pending($quiz->id, $authorizedstudent->id, 1);
        $service->authorize($authorized->id);
        $this->assertSame(release_request::STATE_PENDING, $service->get($pending->id)->state);
        $this->assertSame(release_request::STATE_AUTHORIZED, $service->get($authorized->id)->state);
        $this->assertEquals(1_800_000_120, $quiz->timeclose);
        $sink = $this->redirectEvents();

        $clock->bump(120);
        $this->assert_refused(fn() => $service->ensure_pending($quiz->id, $newstudent->id, 1), 'authorizationperiodinactive');
        $this->assertSame(release_request::STATE_PENDING, $service->get($pending->id)->state);
        $this->assertSame(release_request::STATE_AUTHORIZED, $service->get($authorized->id)->state);
        $this->assertCount(0, $sink->get_events());

        $this->assert_refused(fn() => $service->ensure_pending($quiz->id, $pendingstudent->id, 1), 'authorizationperiodinactive');
        $this->assertSame(release_request::STATE_EXPIRED, $service->get($pending->id)->state);
        $this->assertSame(release_request::STATE_AUTHORIZED, $service->get($authorized->id)->state);
        $this->assertFalse($service->begin_authorized_attempt($quiz->id, $authorizedstudent->id, 1));
        // Check persisted state before polling or the scheduled task can expire anything.
        foreach ([$pending, $authorized] as $request) {
            $this->assertSame(release_request::STATE_EXPIRED, $service->get($request->id)->state);
            $this->assertCount(1, array_filter($sink->get_events(), fn($event) =>
                $event instanceof \quizaccess_presencial\event\request_expired && $event->objectid == $request->id));
        }

        $task = new \quizaccess_presencial\task\expire_requests();
        foreach ([$pending, $authorized] as $request) {
            $this->assertSame(release_request::STATE_EXPIRED, $service->read_status($request->id, $request->userid)->state);
            $this->assert_refused(fn() => $service->ensure_pending($quiz->id, $request->userid, 1), 'authorizationperiodinactive');
        }
        $task->execute();
        $task->execute();
        $quiz->timeclose = 1_800_003_600;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        foreach ([$pending, $authorized] as $request) {
            $this->assertSame(release_request::STATE_EXPIRED, $service->get($request->id)->state);
            $this->assertNotSame($request->id, $service->ensure_pending($quiz->id, $request->userid, 1)->id);
        }
        $this->assertCount(2, array_filter($sink->get_events(), fn($event) =>
            $event instanceof \quizaccess_presencial\event\request_expired));
    }

    /**
     * Period-end refusal protects claimed authorizations and keeps created attempts resumable.
     */
    public function test_ended_period_refusal_preserves_attempt_creation_and_resumption(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $quiz->timeclose = 1_800_000_120;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $student = self::getDataGenerator()->create_user();
        $claimant = self::getDataGenerator()->create_user();
        foreach ([$student, $claimant] as $user) {
            self::getDataGenerator()->enrol_user($user->id, $quiz->course, 'student');
        }
        $service = new release_request_service();
        $created = $service->ensure_pending($quiz->id, $student->id, 1);
        $service->authorize($created->id);
        $this->setUser($student);
        $attempt = $service->start_authorized_attempt($created->id);
        $this->assertNotNull($attempt);
        $this->setAdminUser();
        $claimed = $service->ensure_pending($quiz->id, $claimant->id, 1);
        $service->authorize($claimed->id);
        $this->assertTrue($service->begin_authorized_attempt($quiz->id, $claimant->id, 1));
        $sink = $this->redirectEvents();

        $clock->bump(181);
        $this->assert_refused(fn() => $service->ensure_pending($quiz->id, $student->id, 2), 'authorizationperiodinactive');
        (new \quizaccess_presencial\task\expire_requests())->execute();
        $this->assertSame(release_request::STATE_STARTING, $service->read_status($claimed->id, $claimant->id)->state);
        $this->setUser($claimant);
        $claimedattempt = self::getDataGenerator()->get_plugin_generator('mod_quiz')->create_attempt($quiz->id, $claimant->id);
        $service->consume_for_attempt($claimedattempt->id);
        $this->assertSame(release_request::STATE_CONSUMED, $service->get($claimed->id)->state);
        $this->setUser($student);
        $quizobj = \mod_quiz\quiz_settings::create($quiz->id, $student->id);
        $rule = new \quizaccess_presencial($quizobj, $clock->time());
        $this->assertFalse($rule->is_preflight_check_required($attempt->id));
        $this->assertEquals($attempt->id, $service->start_authorized_attempt($created->id)->id);
        $this->assertSame(release_request::STATE_CONSUMED, $service->get($created->id)->state);
        $this->assertEmpty(array_filter($sink->get_events(), fn($event) =>
            $event instanceof \quizaccess_presencial\event\request_expired));
    }

    /**
     * Changing rule settings or period never adds a release gate to an existing attempt.
     */
    public function test_created_attempt_remains_resumable_after_all_configuration_transitions(): void {
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $student = self::getDataGenerator()->create_user();
        self::getDataGenerator()->enrol_user($student->id, $quiz->course, 'student');
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $service->authorize($request->id);
        $this->setUser($student);
        $attempt = $service->start_authorized_attempt($request->id);
        $this->assertNotNull($attempt);
        foreach ([0, 1] as $enabled) {
            $this->setAdminUser();
            $quiz->presencial_enabled = $enabled;
            $quiz->timeopen = 1_800_000_600;
            $quiz->timeclose = 1_800_001_200;
            $quiz->instance = $quiz->id;
            $quiz->quizpassword = $quiz->password;
            \quiz_update_instance($quiz, null);
            $this->setUser($student);
            $quizobj = \mod_quiz\quiz_settings::create($quiz->id, $student->id);
            $rule = new \quizaccess_presencial($quizobj, time());
            $this->assertFalse($rule->is_preflight_check_required($attempt->id));
            $this->assertEquals($attempt->id, $service->start_authorized_attempt($request->id)->id);
            $this->assertSame(release_request::STATE_CONSUMED, $service->get($request->id)->state);
        }
    }

    /**
     * Cron expires every revisable state at the configured end, exactly once.
     *
     * @dataProvider revisable_states
     * @param string $state Decision before the shortened period ends.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('revisable_states')]
    public function test_request_task_materializes_the_period_end(string $state): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $user = self::getDataGenerator()->create_user();
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $user->id, 1);
        if ($state === 'authorized') {
            $service->authorize($request->id);
        } else if ($state === 'rejected') {
            $service->reject($request->id);
        }
        $quiz->timeclose = 1_800_000_120;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $sink = $this->redirectEvents();
        $clock->bump(120);
        $task = new \quizaccess_presencial\task\expire_requests();
        $task->execute();
        $task->execute();
        $this->assertSame(release_request::STATE_EXPIRED, $service->get($request->id)->state);
        $this->assertCount(1, array_filter($sink->get_events(), fn($event) =>
            $event instanceof \quizaccess_presencial\event\request_expired));
    }

    /**
     * Extending an ended period restores its team, while requests and invitations stay expired.
     */
    public function test_extension_before_cron_preserves_the_team_only(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $user = self::getDataGenerator()->create_user();
        delegation_manager::include_users($quiz->id, [$user->id], $GLOBALS['USER']->id);
        $issued = invitation::generate($quiz->cmid, 0);
        $quiz->timeclose = 1_800_000_120;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $user->id, 1);
        $service->reject($request->id);
        $clock->bump(120);
        $sink = $this->redirectEvents();
        $quiz->timeclose = 1_800_003_600;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $this->assertCount(1, delegation_manager::list_current($quiz->id));
        $this->assertTrue(delegation_manager::is_active_applicator($quiz->id, $user->id));
        $this->assertFalse(invitation::validate($quiz->cmid, $issued['token']));
        $this->assertSame(release_request::STATE_EXPIRED, $service->get($request->id)->state);
        $this->assertEmpty($this->delegation_events($sink->get_events(), 'expired'));
    }

    /**
     * Invitation limits are audited without removing an accepted delegation early.
     */
    public function test_shortened_invitation_does_not_remove_accepted_delegation(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $user = self::getDataGenerator()->create_user();
        $issued = invitation::generate($quiz->cmid, 0);
        $this->setUser($user);
        $accepted = invitation::accept($quiz->cmid, $issued['token']);
        $this->setAdminUser();
        $sink = $this->redirectEvents();
        $quiz->timeclose = 1_800_000_120;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $this->assertTrue(delegation_manager::is_active_applicator($quiz->id, $user->id));
        $this->assertTrue(invitation::validate($quiz->cmid, $issued['token']));
        $this->assertEmpty($this->delegation_events($sink->get_events(), 'shortened'));
        $this->assertCount(1, array_filter($sink->get_events(), fn($event) =>
            $event instanceof \quizaccess_presencial\event\invitation_updated && $event->other['action'] === 'shortened'));
        invitation::disable($quiz->cmid, $issued['generation']);
        $this->assertTrue(delegation_manager::is_active_applicator($quiz->id, $user->id));
        $current = delegation_manager::list_current($quiz->id);
        $this->assertEquals($accepted['delegation']->id, reset($current)->id);
        $clock->bump(120);
        $this->assertFalse(delegation_manager::is_active_applicator($quiz->id, $user->id));
    }

    /**
     * Correcting an ongoing start preserves the current team, requests and invitation.
     */
    public function test_correcting_an_ongoing_start_preserves_existing_releases(): void {
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $user = self::getDataGenerator()->create_user();
        $delegated = delegation_manager::include_users($quiz->id, [$user->id], $GLOBALS['USER']->id);
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $user->id, 1);
        $issued = invitation::generate($quiz->cmid, 0);
        foreach ([1_799_998_000, 1_799_999_900] as $start) {
            $quiz->timeopen = $start;
            $quiz->instance = $quiz->id;
            $quiz->quizpassword = $quiz->password;
            \quiz_update_instance($quiz, null);
            $this->assertTrue(delegation_manager::is_active_applicator($quiz->id, $user->id));
            $current = delegation_manager::list_current($quiz->id);
            $this->assertEquals($delegated[$user->id]->id, reset($current)->id);
            $this->assertTrue(invitation::validate($quiz->cmid, $issued['token']));
            $this->assertSame(release_request::STATE_PENDING, $service->read_status($request->id, $user->id)->state);
        }
    }

    /**
     * The public applicator check evaluates the deadline after waiting for a settings save.
     */
    public function test_access_check_rechecks_the_clock_after_a_lock_wait(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $user = self::getDataGenerator()->create_user();
        delegation_manager::include_users($quiz->id, [$user->id], $GLOBALS['USER']->id);
        $clockfile = tempnam(sys_get_temp_dir(), 'presencial-clock-');
        file_put_contents($clockfile, '1800000000');
        $bootstrap = <<<'PHP'
        $autoload = $argv[1] . '/vendor/autoload.php';
        if (!file_exists($autoload)) {
            $autoload = dirname($argv[1]) . '/vendor/autoload.php';
        }
        require($autoload);
        define('PHPUNIT_UTIL', true);
        require($argv[1] . '/lib/phpunit/bootstrap.php');
        require($argv[1] . '/mod/quiz/accessrule/presencial/tests/fixtures/decision_worker.php');
        PHP;
        $process = proc_open(
            [PHP_BINARY, '-r', $bootstrap, $CFG->dirroot],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $this->assertIsResource($process);
        $transaction = null;
        try {
            stream_set_timeout($pipes[1], 30);
            stream_set_timeout($pipes[2], 30);
            $this->assertSame("READY\n", fgets($pipes[1]));
            $transaction = $DB->start_delegated_transaction();
            $quiz->instance = $quiz->id;
            $quiz->quizpassword = $quiz->password;
            \quiz_update_instance($quiz, null);
            fwrite($pipes[0], json_encode([
                'operation' => 'active', 'quizid' => (int) $quiz->id,
                'actorid' => (int) $user->id, 'requestid' => 0, 'clockfile' => $clockfile,
            ], JSON_THROW_ON_ERROR) . "\n");
            fflush($pipes[0]);
            $this->assertSame("ATTEMPTING\n", fgets($pipes[1]));
            $read = [$pipes[1]];
            $write = $except = [];
            $this->assertSame(0, stream_select($read, $write, $except, 1));
            file_put_contents($clockfile, '1800003600');
            $transaction->allow_commit();
            $transaction = null;
            $result = json_decode(fgets($pipes[1]), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(['active' => false], $result);
            $this->assertSame('', stream_get_contents($pipes[2]));
        } catch (\Throwable $exception) {
            if ($transaction !== null) {
                $transaction->rollback($exception);
            }
            throw $exception;
        } finally {
            proc_terminate($process);
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            proc_close($process);
            unlink($clockfile);
        }
    }

    /**
     * Select delegation transitions from Moodle's redirected events.
     * @param array $events Captured events.
     * @param string $action Transition to select.
     * @return array Matching events.
     */
    private function delegation_events(array $events, string $action): array {
        return array_filter($events, fn($event) =>
            $event instanceof \quizaccess_presencial\event\delegation_updated && $event->other['action'] === $action);
    }

    /**
     * Assert a public operation refuses its expected business condition.
     * @param callable $operation Public operation.
     * @param string $code Moodle exception error code.
     */
    private function assert_refused(callable $operation, string $code): void {
        try {
            $operation();
            $this->fail('The operation should have been refused.');
        } catch (\moodle_exception $exception) {
            $this->assertSame($code, $exception->errorcode);
        }
    }

    /**
     * Create a quiz with an active finite period through Moodle's settings hook.
     */
    private function create_quiz(): \stdClass {
        $course = self::getDataGenerator()->create_course();
        $quiz = self::getDataGenerator()->get_plugin_generator('mod_quiz')->create_test_quiz(
            [['Question 1', 1, 'truefalse']],
            ['course' => $course->id],
        )->get_quiz();
        $quiz->cmid = get_coursemodule_from_instance('quiz', $quiz->id)->id;
        $quiz->coursemodule = $quiz->cmid;
        $quiz->presencial_enabled = 1;
        $quiz->timeopen = 1_799_999_000;
        $quiz->timeclose = 1_800_003_600;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        return $quiz;
    }
}
