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

use quizaccess_presencial\local\preauthorization_manager;
use quizaccess_presencial\local\release_request;
use quizaccess_presencial\local\release_request_service;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/accessrule/presencial/rule.php');

#[\PHPUnit\Framework\Attributes\CoversClass(preauthorization_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(release_request_service::class)]
/**
 * Individual preauthorization through public application boundaries.
 *
 * @package quizaccess_presencial
 * @copyright 2026 SUAP AVA Suite
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \quizaccess_presencial\local\preauthorization_manager
 * @covers \quizaccess_presencial\local\release_request_service
 */
final class preauthorization_test extends \advanced_testcase {
    /**
     * Granting twice is idempotent; granting after revocation preserves the previous grant.
     */
    public function test_grant_revoke_and_grant_again(): void {
        $this->resetAfterTest();
        [$quiz, $student, $teacher] = $this->create_quiz();
        $sink = $this->redirectEvents();
        $first = preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id];
        $again = preauthorization_manager::grant_users($quiz->id, [$student->id, $student->id], $teacher->id);
        $this->assertEquals($first, $again[$student->id]);
        $this->assertCount(1, preauthorization_manager::list_current($quiz->id));
        $this->assertTrue(preauthorization_manager::revoke($quiz->id, $first->id, $teacher->id));
        $this->assertFalse(preauthorization_manager::revoke($quiz->id, $first->id, $teacher->id));
        $this->assertEmpty(preauthorization_manager::list_current($quiz->id));
        $second = preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id];
        $this->assertNotEquals($first->id, $second->id);
        $events = array_values(array_filter($sink->get_events(), static fn($e) =>
            $e instanceof \quizaccess_presencial\event\preauthorization_granted ||
            $e instanceof \quizaccess_presencial\event\preauthorization_revoked));
        $this->assertCount(3, $events);
        foreach ($events as $event) {
            $this->assertEquals($student->id, $event->relateduserid);
            $this->assertEquals($teacher->id, $event->userid);
            $this->assertSame('student', $event->other['target']);
            $this->assertArrayNotHasKey('reason', $event->other);
        }
    }

    /**
     * A grant releases the existing wait on the next status poll, without a new student click.
     */
    public function test_grant_authorizes_pending_request_immediately(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student, $teacher] = $this->create_quiz();
        $service = new release_request_service();
        $pending = $service->ensure_pending($quiz->id, $student->id, 1);
        $clock->bump(60);
        $sink = $this->redirectEvents();
        $grant = preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id];
        $this->setUser($student);
        $status = \quizaccess_presencial\external\read_request_status::execute($pending->id);
        $this->assertSame(release_request::STATE_AUTHORIZED, $status['state']);
        $this->assertSame(1_800_000_360, $status['expiresat']);
        $this->assertEquals($grant->id, $service->get($pending->id)->preauthorizationid);
        $events = array_values(array_filter($sink->get_events(), static fn($event) =>
            $event instanceof \quizaccess_presencial\event\request_authorized));
        $this->assertCount(1, $events);
        $this->assertEquals($pending->id, $events[0]->objectid);
        $this->assertSame('preauthorization', $events[0]->other['origin']);
        $this->assertEquals($grant->id, $events[0]->other['preauthorizationid']);
        $this->assertNotNull($service->start_authorized_attempt($pending->id));
    }

    /**
     * A rejected request keeps its decision until the student explicitly requests again.
     */
    public function test_grant_preserves_rejection_until_next_click(): void {
        $this->resetAfterTest();
        [$quiz, $student, $teacher] = $this->create_quiz();
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $service->reject($request->id, 'Identity not confirmed');
        $grant = preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id];
        $status = $service->read_status($request->id, $student->id);
        $this->assertSame(release_request::STATE_REJECTED, $status->state);
        $this->assertSame('Identity not confirmed', $status->rejectionreason);
        $this->assertNull($status->preauthorizationid);
        $this->setUser($student);
        $next = $service->ensure_pending($quiz->id, $student->id, 1);
        $this->assertNotSame($request->id, $next->id);
        $this->assertSame(release_request::STATE_AUTHORIZED, $next->state);
        $this->assertEquals($grant->id, $next->preauthorizationid);
    }

    /**
     * Revocation retires only unused authorizations from that grant, exactly once.
     */
    public function test_revoke_expires_unused_authorization_immediately(): void {
        $this->resetAfterTest();
        [$quiz, $student, $teacher] = $this->create_quiz();
        $other = self::getDataGenerator()->create_and_enrol((object) ['id' => $quiz->course], 'student');
        $grants = preauthorization_manager::grant_users($quiz->id, [$student->id, $other->id], $teacher->id);
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $unrelated = $service->ensure_pending($quiz->id, $other->id, 1);
        $sink = $this->redirectEvents();
        preauthorization_manager::revoke($quiz->id, $grants[$student->id]->id, $teacher->id);
        $this->assertSame(release_request::STATE_EXPIRED, $service->get($request->id)->state);
        $this->assertFalse(preauthorization_manager::revoke($quiz->id, $grants[$student->id]->id, $teacher->id));
        $this->assertSame(release_request::STATE_AUTHORIZED, $service->get($unrelated->id)->state);
        $this->setUser($student);
        $this->assertNull($service->start_authorized_attempt($request->id));
        $this->assertFalse($service->begin_authorized_attempt($quiz->id, $student->id, 1));
        $events = array_values(array_filter($sink->get_events(), static fn($event) =>
            $event instanceof \quizaccess_presencial\event\request_expired));
        $this->assertCount(1, $events);
        $this->assertEquals($request->id, $events[0]->objectid);
        $this->assertSame('preauthorization', $events[0]->other['origin']);
        $this->assertEquals($grants[$student->id]->id, $events[0]->other['preauthorizationid']);
    }

    /**
     * Revocation preserves a claimed start and an already created attempt.
     */
    public function test_revoke_preserves_claimed_start_and_resumption(): void {
        $this->resetAfterTest();
        [$quiz, $student, $teacher] = $this->create_quiz();
        $grant = preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id];
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $this->setUser($student);
        $this->assertTrue($service->begin_authorized_attempt($quiz->id, $student->id, 1));
        try {
            preauthorization_manager::revoke($quiz->id, $grant->id, $teacher->id);
            $this->assertSame(release_request::STATE_STARTING, $service->get($request->id)->state);
            $quizobj = \mod_quiz\quiz_settings::create($quiz->id, $student->id);
            $attempt = quiz_prepare_and_start_new_attempt($quizobj, 1, null);
            $service->consume_for_attempt($attempt->id);
            $this->assertSame(release_request::STATE_CONSUMED, $service->get($request->id)->state);
            $rule = new \quizaccess_presencial($quizobj, time());
            $this->assertFalse($rule->is_preflight_check_required($attempt->id));
            $this->assertEquals($attempt->id, $service->start_authorized_attempt($request->id)->id);
        } finally {
            \quizaccess_presencial\local\attempt_start_guard::release($request->id);
        }
    }

    /**
     * An expired pending request cannot be revived by a later grant.
     */
    public function test_grant_does_not_revive_expired_pending_request(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student, $teacher] = $this->create_quiz();
        $service = new release_request_service();
        $pending = $service->ensure_pending($quiz->id, $student->id, 1);
        $clock->bump(900);
        $grant = preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id];
        $this->assertSame(release_request::STATE_EXPIRED, $service->get($pending->id)->state);
        $next = $service->ensure_pending($quiz->id, $student->id, 1);
        $this->assertNotSame($pending->id, $next->id);
        $this->assertSame(release_request::STATE_AUTHORIZED, $next->state);
        $this->assertEquals($grant->id, $next->preauthorizationid);
    }

    /**
     * A current replacement grant issues a fresh authorization after revocation.
     */
    public function test_next_click_uses_current_grant_after_revocation(): void {
        $this->resetAfterTest();
        [$quiz, $student, $teacher] = $this->create_quiz();
        $first = preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id];
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        preauthorization_manager::revoke($quiz->id, $first->id, $teacher->id);
        $current = preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id];
        $this->setUser($student);
        $next = $service->ensure_pending($quiz->id, $student->id, 1);
        $this->assertNotSame($request->id, $next->id);
        $this->assertNotEquals($first->id, $current->id);
        $this->assertEquals($current->id, $next->preauthorizationid);
        $this->assertSame(release_request::STATE_AUTHORIZED, $next->state);
        $this->assertSame(release_request::STATE_EXPIRED, $service->get($request->id)->state);
        $this->assertNotNull($service->start_authorized_attempt($next->id));
    }

    /**
     * Grant-time authorization respects effective dates, including a pending wait before opening.
     *
     * @dataProvider grant_availability_provider
     * @param bool $open Whether the student's effective availability includes now.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('grant_availability_provider')]
    public function test_grant_respects_pending_students_effective_availability(bool $open): void {
        global $DB;

        $this->resetAfterTest();
        $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student, $teacher] = $this->create_quiz();
        $DB->set_field('quiz', 'timeopen', 1_800_000_060, ['id' => $quiz->id]);
        $DB->insert_record('quiz_overrides', [
            'quiz' => $quiz->id, 'userid' => $student->id,
            'timeopen' => $open ? 1_799_999_900 : 1_800_000_060, 'timeclose' => 1_800_000_120,
        ]);
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id);
        $status = $service->get($request->id);
        $this->assertSame($open ? release_request::STATE_AUTHORIZED : release_request::STATE_PENDING, $status->state);
        $this->assertSame(1_800_000_120, $status->expiresat);
    }

    /**
     * Supply current and future effective availability.
     *
     * @return array Availability scenarios.
     */
    public static function grant_availability_provider(): array {
        return [[true], [false]];
    }

    /**
     * Grant or revocation rollback restores both the grant and its request.
     *
     * @dataProvider preauthorization_operation_provider
     * @param bool $revoke Whether to roll back revocation instead of granting.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('preauthorization_operation_provider')]
    public function test_management_and_request_transition_share_transaction(bool $revoke): void {
        global $DB;

        $this->resetAfterTest();
        $this->preventResetByRollback();
        [$quiz, $student, $teacher] = $this->create_quiz();
        $grant = $revoke
            ? preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id] : null;
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $transaction = $DB->start_delegated_transaction();
        if ($revoke) {
            preauthorization_manager::revoke($quiz->id, $grant->id, $teacher->id);
        } else {
            preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id);
        }
        $this->assertSame(
            $revoke ? release_request::STATE_EXPIRED : release_request::STATE_AUTHORIZED,
            $service->get($request->id)->state,
        );
        $failure = new \moodle_exception('invalidrequest');
        try {
            $transaction->rollback($failure);
        } catch (\moodle_exception $exception) {
            $this->assertSame($failure, $exception);
        }
        $this->assertSame($request->state, $service->get($request->id)->state);
        $this->assertEquals($grant, preauthorization_manager::find_for_student($quiz->id, $student->id));
    }

    /**
     * Supply grant and revocation transitions.
     *
     * @return array Management operations.
     */
    public static function preauthorization_operation_provider(): array {
        return [[false], [true]];
    }

    /**
     * Preauthorization creates one grant per attempt and keeps native resumption intact.
     */
    public function test_multiple_attempts_and_resumption(): void {
        $this->resetAfterTest();
        [$quiz, $student, $teacher] = $this->create_quiz();
        $grant = preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id];
        $this->setUser($student);
        $service = new release_request_service();
        $sink = $this->redirectEvents();
        $first = $service->ensure_pending($quiz->id, $student->id, 1);
        $this->assertSame(release_request::STATE_AUTHORIZED, $first->state);
        $this->assertEquals($grant->id, $first->preauthorizationid);
        $this->assertSame($first->id, $service->ensure_pending($quiz->id, $student->id, 1)->id);
        $attempt = $service->start_authorized_attempt($first->id);
        $this->assertNotNull($attempt);
        $this->assertSame(release_request::STATE_CONSUMED, $service->get($first->id)->state);
        $rule = new \quizaccess_presencial(\mod_quiz\quiz_settings::create($quiz->id, $student->id), time());
        $this->assertFalse($rule->is_preflight_check_required($attempt->id));
        $this->assertEquals($attempt->id, $service->start_authorized_attempt($first->id)->id);
        \mod_quiz\quiz_attempt::create($attempt->id)->process_abandon(time(), false);
        $second = $service->ensure_pending($quiz->id, $student->id, 2);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(release_request::STATE_AUTHORIZED, $second->state);
        $this->assertNotNull($service->start_authorized_attempt($second->id));
        $this->assertSame(release_request::STATE_CONSUMED, $service->get($second->id)->state);
        $events = array_filter($sink->get_events(), static fn($e) =>
            $e instanceof \quizaccess_presencial\event\request_created ||
            $e instanceof \quizaccess_presencial\event\request_authorized ||
            $e instanceof \quizaccess_presencial\event\request_consumed);
        $this->assertCount(6, $events);
        foreach ($events as $event) {
            $this->assertSame('preauthorization', $event->other['origin']);
            $this->assertEquals($grant->id, $event->other['preauthorizationid']);
            $this->assertArrayNotHasKey('rejectionreason', $event->other);
        }
    }

    /**
     * A revoked student returns to the ordinary pending-request flow on their next attempt.
     */
    public function test_revocation_returns_new_requests_to_waiting(): void {
        $this->resetAfterTest();
        [$quiz, $student, $teacher] = $this->create_quiz();
        $grant = preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id];
        preauthorization_manager::revoke($quiz->id, $grant->id, $teacher->id);
        $this->setUser($student);
        $request = (new release_request_service())->ensure_pending($quiz->id, $student->id, 1);
        $this->assertSame(release_request::STATE_PENDING, $request->state);
        $this->assertNull($request->preauthorizationid);
    }

    /**
     * A new student click uses current preauthorization even when a request already exists.
     */
    public function test_new_click_rechecks_preauthorization_on_an_existing_request(): void {
        $this->resetAfterTest();
        [$quiz, $student, $teacher] = $this->create_quiz();
        $service = new release_request_service();
        $pending = $service->ensure_pending($quiz->id, $student->id, 1);
        $grant = preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id];
        $authorized = $service->ensure_pending($quiz->id, $student->id, 1);
        $this->assertSame($pending->id, $authorized->id);
        $this->assertSame(release_request::STATE_AUTHORIZED, $authorized->state);
        $this->assertEquals($grant->id, $authorized->preauthorizationid);
        preauthorization_manager::revoke($quiz->id, $grant->id, $teacher->id);
        $next = $service->ensure_pending($quiz->id, $student->id, 1);
        $this->assertNotSame($authorized->id, $next->id);
        $this->assertSame(release_request::STATE_PENDING, $next->state);
        $this->assertNull($next->preauthorizationid);
        $this->assertSame(release_request::STATE_EXPIRED, $service->get($authorized->id)->state);
    }

    /**
     * A new click applies preauthorization even after an in-person authorization.
     */
    public function test_new_click_preauthorizes_an_inperson_authorized_request(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student, $teacher] = $this->create_quiz();
        $service = new release_request_service();
        $sink = $this->redirectEvents();
        $pending = $service->ensure_pending($quiz->id, $student->id, 1);
        $inperson = $service->authorize($pending->id);
        $this->assertNull($inperson->preauthorizationid);
        $grant = preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id];

        $this->setUser($student);
        $clock->bump(60);
        $authorized = $service->ensure_pending($quiz->id, $student->id, 1);
        $this->assertSame($pending->id, $authorized->id);
        $this->assertSame(release_request::STATE_AUTHORIZED, $authorized->state);
        $this->assertEquals($grant->id, $authorized->preauthorizationid);
        $this->assertSame(1_800_000_360, $authorized->expiresat);
        $clock->bump(10);
        $repeated = $service->ensure_pending($quiz->id, $student->id, 1);
        $this->assertSame($authorized->id, $repeated->id);
        $this->assertSame($authorized->expiresat, $repeated->expiresat);

        $events = array_values(array_filter($sink->get_events(), static fn($event) =>
            $event instanceof \quizaccess_presencial\event\request_authorized));
        $this->assertCount(2, $events);
        $this->assertSame('inperson', $events[0]->other['origin']);
        $this->assertNull($events[0]->other['preauthorizationid']);
        $this->assertSame('preauthorization', $events[1]->other['origin']);
        $this->assertEquals($grant->id, $events[1]->other['preauthorizationid']);

        $this->assertNotNull($service->start_authorized_attempt($authorized->id));
        $this->assertSame(release_request::STATE_CONSUMED, $service->get($authorized->id)->state);
    }

    /**
     * Capability boundaries protect grants, listing, and revocations.
     */
    public function test_student_cannot_manage_preauthorizations(): void {
        $this->resetAfterTest();
        [$quiz, $student, $teacher] = $this->create_quiz();
        $grant = preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id];
        $this->setUser($student);
        foreach (['grant', 'list', 'revoke'] as $operation) {
            try {
                match ($operation) {
                    'grant' => preauthorization_manager::grant_users($quiz->id, [$student->id], $student->id),
                    'list' => preauthorization_manager::list_current($quiz->id),
                    'revoke' => preauthorization_manager::revoke($quiz->id, $grant->id, $student->id),
                };
                $this->fail('Student managed preauthorizations.');
            } catch (\required_capability_exception $exception) {
                $this->assertSame('nopermissions', $exception->errorcode);
            }
        }
    }

    /**
     * An invalid target rejects the whole batch without breaking an external transaction.
     */
    public function test_ineligible_student_rejects_batch_atomically(): void {
        global $DB;
        $this->resetAfterTest();
        [$quiz, $student, $teacher] = $this->create_quiz();
        $outsider = self::getDataGenerator()->create_user();
        $tx = $DB->start_delegated_transaction();
        try {
            preauthorization_manager::grant_users($quiz->id, [$student->id, $outsider->id], $teacher->id);
            $this->fail('An ineligible account was preauthorized.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('ineligiblestudent', $exception->errorcode);
        }
        $tx->allow_commit();
        $this->assertEmpty(preauthorization_manager::list_current($quiz->id));
    }

    /**
     * Rule suspension and quiz rescheduling preserve the same grant.
     */
    public function test_disabled_closed_and_reopened_quiz_preserves_grant(): void {
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student, $teacher] = $this->create_quiz();
        $quiz->presencial_enabled = 0;
        $quiz->timeclose = 1_799_999_999;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $grant = preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id];
        $this->assertCount(1, preauthorization_manager::list_current($quiz->id));
        $quiz->presencial_enabled = 1;
        $quiz->timeclose = 1_800_001_000;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $this->assertEquals($grant->id, $request->preauthorizationid);
        $quiz->presencial_enabled = 0;
        \quizaccess_presencial::save_settings($quiz);
        $this->assertSame(release_request::STATE_EXPIRED, $service->get($request->id)->state);
        $quiz->presencial_enabled = 1;
        \quizaccess_presencial::save_settings($quiz);
        $this->assertEquals($grant->id, $service->ensure_pending($quiz->id, $student->id, 1)->preauthorizationid);
    }

    /**
     * Individual and group date overrides both extend and restrict preauthorization.
     *
     * @dataProvider availability_provider
     * @param bool $group Whether to use a group override.
     * @param bool $open Whether the effective period includes now.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('availability_provider')]
    public function test_effective_availability(bool $group, bool $open): void {
        global $DB;
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student, $teacher] = $this->create_quiz();
        preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id);
        $DB->set_field('quiz', 'timeopen', $open ? 1_800_000_060 : 0, ['id' => $quiz->id]);
        $DB->set_field('quiz', 'timeclose', $open ? 1_799_999_999 : 1_800_000_300, ['id' => $quiz->id]);
        $override = ['quiz' => $quiz->id, 'timeopen' => $open ? 1_799_999_900 : 1_800_000_060,
            'timeclose' => 1_800_000_120];
        if ($group) {
            $target = self::getDataGenerator()->create_group(['courseid' => $quiz->course]);
            self::getDataGenerator()->create_group_member(['groupid' => $target->id, 'userid' => $student->id]);
            $override['groupid'] = $target->id;
        } else {
            $override['userid'] = $student->id;
        }
        $DB->insert_record('quiz_overrides', $override);
        $request = (new release_request_service())->ensure_pending($quiz->id, $student->id, 1);
        $this->assertSame($open ? release_request::STATE_AUTHORIZED : release_request::STATE_PENDING, $request->state);
        $this->assertSame(1_800_000_120, $request->expiresat);
    }

    /**
     * Return the test scenarios.
     *
     * @return array Availability scenarios.
     */
    public static function availability_provider(): array {
        return [[false, true], [true, true], [false, false], [true, false]];
    }

    /**
     * Administrative expiry retains the grant reference in the audit event.
     */
    public function test_expiration_event_identifies_preauthorization(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student, $teacher] = $this->create_quiz();
        $grant = preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id];
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $this->assertSame(1_800_000_300, $request->expiresat);
        $sink = $this->redirectEvents();
        $clock->bump(300);
        $this->assertSame(release_request::STATE_EXPIRED, $service->read_status($request->id, $student->id)->state);
        $events = array_values(array_filter($sink->get_events(), static fn($e) =>
            $e instanceof \quizaccess_presencial\event\request_expired));
        $this->assertCount(1, $events);
        $this->assertSame('preauthorization', $events[0]->other['origin']);
        $this->assertEquals($grant->id, $events[0]->other['preauthorizationid']);
    }

    /**
     * Privacy discovers students and responsible managers and removes only approved data.
     *
     * @dataProvider privacy_deletion_provider
     * @param bool $batch Whether deletion is in batch.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('privacy_deletion_provider')]
    public function test_privacy_export_and_deletion(bool $batch): void {
        $this->resetAfterTest();
        [$quiz, $student, $teacher] = $this->create_quiz();
        $revoker = self::getDataGenerator()->create_and_enrol((object) ['id' => $quiz->course], 'editingteacher');
        $grant = preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id];
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        preauthorization_manager::revoke($quiz->id, $grant->id, $revoker->id);
        $context = \context_module::instance($quiz->cmid);
        $users = new \core_privacy\local\request\userlist($context, 'quizaccess_presencial');
        \quizaccess_presencial\privacy\provider::get_users_in_context($users);
        $this->assertEqualsCanonicalizing([$student->id, $teacher->id, $revoker->id], $users->get_userids());
        $path = [get_string('pluginname', 'quizaccess_presencial'),
            get_string('privacy:exportpath:preauthorization', 'quizaccess_presencial'), 1];
        foreach ([$student, $teacher, $revoker] as $user) {
            $this->assertEquals(
                [$context->id],
                \quizaccess_presencial\privacy\provider::get_contexts_for_userid($user->id)->get_contextids()
            );
            \core_privacy\local\request\writer::reset();
            \quizaccess_presencial\privacy\provider::export_user_data(
                new \core_privacy\local\request\approved_contextlist($user, 'quizaccess_presencial', [$context->id])
            );
            $data = \core_privacy\local\request\writer::with_context($context)->get_data($path);
            $this->assertEquals($grant->id, $data->id);
            $this->assertEquals($student->id, $data->userid);
            $this->assertEquals($teacher->id, $data->createdby);
            $this->assertEquals($revoker->id, $data->revokedby);
        }
        foreach ([$teacher, $revoker] as $user) {
            if ($batch) {
                \quizaccess_presencial\privacy\provider::delete_data_for_users(
                    new \core_privacy\local\request\approved_userlist($context, 'quizaccess_presencial', [$user->id])
                );
            } else {
                \quizaccess_presencial\privacy\provider::delete_data_for_user(
                    new \core_privacy\local\request\approved_contextlist($user, 'quizaccess_presencial', [$context->id])
                );
            }
            $this->assertEmpty(\quizaccess_presencial\privacy\provider::get_contexts_for_userid($user->id)->get_contextids());
        }
        \core_privacy\local\request\writer::reset();
        \quizaccess_presencial\privacy\provider::export_user_data(
            new \core_privacy\local\request\approved_contextlist($student, 'quizaccess_presencial', [$context->id])
        );
        $writer = \core_privacy\local\request\writer::with_context($context);
        $this->assertEquals(0, $writer->get_data($path)->createdby);
        $this->assertEquals(0, $writer->get_data($path)->revokedby);
        $requestdata = $writer->get_data([get_string('pluginname', 'quizaccess_presencial'),
            get_string('privacy:exportpath:request', 'quizaccess_presencial'), 1]);
        $this->assertEquals($grant->id, $requestdata->preauthorizationid);
        if ($batch) {
            \quizaccess_presencial\privacy\provider::delete_data_for_users(
                new \core_privacy\local\request\approved_userlist($context, 'quizaccess_presencial', [$student->id])
            );
        } else {
            \quizaccess_presencial\privacy\provider::delete_data_for_user(
                new \core_privacy\local\request\approved_contextlist($student, 'quizaccess_presencial', [$context->id])
            );
        }
        $this->assertEmpty(\quizaccess_presencial\privacy\provider::get_contexts_for_userid($student->id)->get_contextids());
        $this->setUser($teacher);
        $this->assertEmpty(preauthorization_manager::list_current($quiz->id));
    }

    /**
     * Return the test scenarios.
     *
     * @return array Individual and batch privacy operations.
     */
    public static function privacy_deletion_provider(): array {
        return [[false], [true]];
    }

    /**
     * Context erasure and quiz deletion leave no personal preauthorization data.
     */
    public function test_context_and_quiz_deletion(): void {
        $this->resetAfterTest();
        [$quiz, $student, $teacher] = $this->create_quiz();
        preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id);
        (new release_request_service())->ensure_pending($quiz->id, $student->id, 1);
        $context = \context_module::instance($quiz->cmid);
        \quizaccess_presencial\privacy\provider::delete_data_for_all_users_in_context($context);
        $this->assertEmpty(\quizaccess_presencial\privacy\provider::get_contexts_for_userid($student->id)->get_contextids());
        $this->assertEmpty(preauthorization_manager::list_current($quiz->id));
        preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id);
        quiz_delete_instance($quiz->id);
        $this->assertNull(preauthorization_manager::find_for_student($quiz->id, $student->id));
    }

    /**
     * Create an enabled quiz with an eligible student and a manager.
     */
    private function create_quiz(): array {
        $generator = self::getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $this->setAdminUser();
        $quiz = $generator->get_plugin_generator('mod_quiz')->create_test_quiz(
            [['First question', 1, 'truefalse']],
            ['course' => $course->id, 'presencial_enabled' => 1, 'attempts' => 0],
        )->get_quiz();
        $quiz->cmid = get_coursemodule_from_instance('quiz', $quiz->id)->id;
        $quiz->coursemodule = $quiz->cmid;
        $quiz->presencial_enabled = 1;
        \quizaccess_presencial::save_settings($quiz);
        $this->setUser($teacher);
        return [$quiz, $student, $teacher];
    }
}
