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

use quizaccess_presencial\event\request_created;
use quizaccess_presencial\event\request_authorized;
use quizaccess_presencial\event\request_consumed;
use quizaccess_presencial\event\request_expired;
use quizaccess_presencial\external\authorize_request;
use quizaccess_presencial\local\release_request;
use quizaccess_presencial\local\release_request_service;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/accessrule/presencial/rule.php');
require_once($CFG->dirroot . '/mod/quiz/lib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\quizaccess_presencial\local\release_request_service::class)]
/**
 * Tests for the release request application boundary.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_presencial\local\release_request_service
 */
final class release_request_service_test extends \advanced_testcase {
    /**
     * A request is created with the configured absolute expiration time.
     */
    public function test_ensure_pending_creates_request_with_default_expiration(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $sink = $this->redirectEvents();

        $request = (new release_request_service($clock))->ensure_pending($quiz->id, $student->id, 1);

        $this->assertSame((int) $quiz->id, $request->quizid);
        $this->assertSame((int) $student->id, $request->userid);
        $this->assertSame(1, $request->attemptnumber);
        $this->assertSame(release_request::STATE_PENDING, $request->state);
        $this->assertSame(1_800_000_000, $request->timecreated);
        $this->assertSame(1_800_000_900, $request->expiresat);
        $this->assertSame(0, $this->count_attempts($quiz->id, $student->id));
        $events = array_values(array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof request_created,
        ));
        $this->assertCount(1, $events);
        $this->assertSame($request->id, $events[0]->objectid);
    }

    /**
     * Repeated calls return the same request without extending its lifetime.
     */
    public function test_ensure_pending_is_idempotent_for_the_same_next_attempt(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $service = new release_request_service($clock);
        $first = $service->ensure_pending($quiz->id, $student->id, 1);
        $clock->bump(300);
        $sink = $this->redirectEvents();

        $repeated = $service->ensure_pending($quiz->id, $student->id, 1);

        $this->assertSame($first->id, $repeated->id);
        $this->assertSame($first->timecreated, $repeated->timecreated);
        $this->assertSame($first->expiresat, $repeated->expiresat);
        $this->assertEmpty(array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof request_created,
        ));
    }

    /**
     * Concurrent requests return one pending request and emit one creation event.
     */
    public function test_concurrent_ensure_pending_calls_share_one_request(): void {
        global $CFG;

        $this->resetAfterTest();
        if (!function_exists('proc_open')) {
            $this->markTestSkipped('This PHP runtime cannot start competing processes.');
        }

        // The fixtures must be committed so both child processes can see them on PostgreSQL.
        $this->preventResetByRollback();
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        // Moodle tracks writes per process; include child-created requests in resetAfterTest().
        \phpunit_util::$tableupdated['quizaccess_presencial_req'] = true;

        $bootstrap = var_export($CFG->dirroot . '/lib/phpunit/bootstrap.php', true);
        // Moodle 5.1+ keeps Composer dependencies above the public dirroot.
        $autoloadpath = $CFG->dirroot . '/vendor/autoload.php';
        if (!is_readable($autoloadpath)) {
            $autoloadpath = dirname($CFG->dirroot) . '/vendor/autoload.php';
        }
        $autoload = var_export($autoloadpath, true);
        $childcode = 'require_once(' . $autoload . ');'
            . 'define("PHPUNIT_UTIL", true);'
            . 'require_once(' . $bootstrap . ');'
            . 'fwrite(STDOUT, "READY\n");'
            . 'fflush(STDOUT);'
            . 'if (trim(fgets(STDIN)) !== "GO") { exit(2); }'
            . '$sink = \phpunit_util::start_event_redirection();'
            . '$request = (new \quizaccess_presencial\local\release_request_service())'
            . '->ensure_pending((int) $argv[1], (int) $argv[2], 1);'
            . '$events = array_filter($sink->get_events(), static function ($event) {'
            . 'return $event instanceof \quizaccess_presencial\event\request_created;'
            . '});'
            . 'fwrite(STDOUT, "RESULT " . $request->id . " " . count($events) . "\n");';
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $children = [];
        try {
            for ($i = 0; $i < 2; $i++) {
                $process = proc_open(
                    [PHP_BINARY, '-r', $childcode, (string) $quiz->id, (string) $student->id],
                    $descriptors,
                    $pipes,
                    $CFG->dirroot,
                );
                $this->assertIsResource($process, 'Could not start a competing PHP process.');
                $children[] = ['process' => $process, 'pipes' => $pipes];
                stream_set_timeout($pipes[1], 20);
                stream_set_timeout($pipes[2], 20);
            }

            foreach ($children as $child) {
                $this->assertSame("READY\n", fgets($child['pipes'][1]), 'A child did not reach the start barrier.');
            }
            foreach ($children as $child) {
                fwrite($child['pipes'][0], "GO\n");
                fflush($child['pipes'][0]);
            }

            $ids = [];
            $createdevents = 0;
            foreach ($children as &$child) {
                $result = fgets($child['pipes'][1]);
                $erroroutput = stream_get_contents($child['pipes'][2]);
                $this->assertMatchesRegularExpression(
                    '/^RESULT ([0-9]+) ([0-9]+)\n$/',
                    $result ?: '',
                    'Child failed to create or recover the request. Stderr: ' . $erroroutput,
                );
                preg_match('/^RESULT ([0-9]+) ([0-9]+)\n$/', $result, $matches);
                $ids[] = (int) $matches[1];
                $createdevents += (int) $matches[2];
                foreach ($child['pipes'] as $pipe) {
                    fclose($pipe);
                }
                $exitcode = proc_close($child['process']);
                $child['process'] = false;
                $this->assertSame(0, $exitcode, 'Competing PHP process failed. Stderr: ' . $erroroutput);
            }
            unset($child);

            $this->assertSame($ids[0], $ids[1]);
            $this->assertSame(1, $createdevents);
            $service = new release_request_service();
            $this->assertSame(release_request::STATE_PENDING, $service->get($ids[0])->state);
            $this->assertSame($ids[0], $service->ensure_pending($quiz->id, $student->id, 1)->id);
            $this->assertSame(0, $this->count_attempts($quiz->id, $student->id));
        } finally {
            foreach ($children as $child) {
                if (is_resource($child['process'])) {
                    foreach ($child['pipes'] as $pipe) {
                        if (is_resource($pipe)) {
                            fclose($pipe);
                        }
                    }
                    if (proc_get_status($child['process'])['running']) {
                        proc_terminate($child['process']);
                    }
                    proc_close($child['process']);
                }
            }
        }
    }

    /**
     * The active identity includes the student, quiz and next attempt number.
     */
    public function test_active_request_identity_uses_student_quiz_and_attempt_number(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $firststudent] = $this->create_enabled_quiz_and_student();
        $secondstudent = self::getDataGenerator()->create_user();
        $secondquiz = $this->create_enabled_quiz();
        $service = new release_request_service($clock);

        $first = $service->ensure_pending($quiz->id, $firststudent->id, 1);
        $otherstudent = $service->ensure_pending($quiz->id, $secondstudent->id, 1);
        $otherquiz = $service->ensure_pending($secondquiz->id, $firststudent->id, 1);
        $otherattempt = $service->ensure_pending($quiz->id, $firststudent->id, 2);

        $this->assertCount(4, array_unique([
            $first->id,
            $otherstudent->id,
            $otherquiz->id,
            $otherattempt->id,
        ]));
    }

    /**
     * Reading a due request expires it once and emits one transition event.
     */
    public function test_read_status_expires_due_request_idempotently(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $service = new release_request_service($clock);
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $clock->bump(901);
        $sink = $this->redirectEvents();

        $expired = $service->read_status($request->id, $student->id);
        $repeated = $service->read_status($request->id, $student->id);

        $this->assertSame(release_request::STATE_EXPIRED, $expired->state);
        $this->assertSame(release_request::STATE_EXPIRED, $repeated->state);
        $events = array_values(array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof request_expired,
        ));
        $this->assertCount(1, $events);
        $this->assertSame($request->id, $events[0]->objectid);
    }

    /**
     * A new request can replace an expired request for the same next attempt.
     */
    public function test_new_request_can_be_created_after_expiration(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $service = new release_request_service($clock);
        $first = $service->ensure_pending($quiz->id, $student->id, 1);
        $clock->bump(901);

        $replacement = $service->ensure_pending($quiz->id, $student->id, 1);

        $this->assertNotSame($first->id, $replacement->id);
        $this->assertSame(1_800_000_901, $replacement->timecreated);
        $this->assertSame(1_800_001_801, $replacement->expiresat);
        $this->assertSame(
            release_request::STATE_EXPIRED,
            $service->get($first->id)->state,
        );
    }

    /**
     * Scheduled expiration changes each due request once.
     */
    public function test_expire_due_is_idempotent(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $service = new release_request_service($clock);
        $service->ensure_pending($quiz->id, $student->id, 1);
        $clock->bump(901);
        $sink = $this->redirectEvents();

        $this->assertSame(1, $service->expire_due());
        $this->assertSame(0, $service->expire_due());

        $events = array_values(array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof request_expired,
        ));
        $this->assertCount(1, $events);
    }

    /**
     * The configured global policy controls the absolute deadline.
     */
    public function test_configured_request_validity_is_stored_as_absolute_deadline(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        set_config('requestvalidity', 20, 'quizaccess_presencial');
        [$quiz, $student] = $this->create_enabled_quiz_and_student();

        $request = (new release_request_service($clock))->ensure_pending($quiz->id, $student->id, 1);

        $this->assertSame(1_800_001_200, $request->expiresat);
    }

    /**
     * Authorization changes state once and can only happen before expiration.
     */
    public function test_authorization_is_idempotent_and_expired_requests_cannot_be_authorized(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $service = new release_request_service($clock);
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $sink = $this->redirectEvents();

        $authorized = $service->authorize($request->id);
        $repeated = $service->authorize($request->id);

        $this->assertSame(release_request::STATE_AUTHORIZED, $authorized->state);
        $this->assertSame(release_request::STATE_AUTHORIZED, $repeated->state);
        $this->assertSame(1_800_000_300, $authorized->expiresat);
        $this->assertTrue($service->is_authorized($quiz->id, $student->id, 1));
        $authorizedevents = array_values(array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof request_authorized,
        ));
        $this->assertCount(1, $authorizedevents);
        $this->assertSame(get_admin()->id, $authorizedevents[0]->userid);

        $second = $service->ensure_pending($quiz->id, $student->id, 2);
        $clock->bump(901);
        $expired = $service->authorize($second->id);
        $this->assertSame(release_request::STATE_EXPIRED, $expired->state);
    }

    /**
     * An unused authorization expires at its persisted deadline and emits one event.
     */
    public function test_unused_authorization_expires_idempotently(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $service = new release_request_service($clock);
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $authorized = $service->authorize($request->id);
        $clock->bump(301);
        $sink = $this->redirectEvents();
        $task = new \quizaccess_presencial\task\expire_requests();
        $task->execute();
        $task->execute();

        $expired = $service->read_status($authorized->id, $student->id);
        $repeated = $service->read_status($authorized->id, $student->id);

        $this->assertSame(release_request::STATE_EXPIRED, $expired->state);
        $this->assertSame(release_request::STATE_EXPIRED, $repeated->state);
        $this->assertFalse($service->is_authorized($quiz->id, $student->id, 1));
        $this->assertCount(1, array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof request_expired,
        ));
    }

    /**
     * A claimed attempt remains protected from expiry until Moodle creates it.
     */
    public function test_inflight_attempt_start_is_not_expired_by_poll_or_task(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $service = new release_request_service($clock);
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $service->authorize($request->id);
        $this->assertTrue($service->begin_authorized_attempt($quiz->id, $student->id, 1));

        $clock->bump(181);

        $status = $service->read_status($request->id, $student->id);
        $expiredcount = $service->expire_due();

        $this->assertSame(release_request::STATE_STARTING, $status->state);
        $this->assertSame(0, $expiredcount);

        $this->setUser($student);
        self::getDataGenerator()->get_plugin_generator('mod_quiz')->create_attempt($quiz->id, $student->id);
        $this->assertSame(release_request::STATE_CONSUMED, $service->get($request->id)->state);
    }

    /**
     * The registered Moodle external operation authorizes for quiz managers only.
     */
    public function test_external_authorization_operation_checks_capability_and_updates_status(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $service = new release_request_service($clock);
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        self::getDataGenerator()->enrol_user($student->id, $quiz->course, 'student');

        $this->setUser($student);
        try {
            authorize_request::execute($request->id);
            $this->fail('A student without quiz management capability authorized a request.');
        } catch (\required_capability_exception $exception) {
            $this->assertSame(release_request::STATE_PENDING, $service->get($request->id)->state);
        }

        $this->setAdminUser();
        $result = authorize_request::execute($request->id);

        $this->assertSame(release_request::STATE_AUTHORIZED, $result['state']);
        $this->assertGreaterThan($clock->time(), $result['expiresat']);
    }

    /**
     * The public Quiz external start API cannot bypass the pending release gate.
     */
    public function test_quiz_external_start_api_does_not_create_an_attempt_while_pending(): void {
        global $DB;
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $this->remove_core_quiz_time_gates($quiz);
        self::getDataGenerator()->enrol_user($student->id, $quiz->course, 'student');
        $this->setUser($student);

        // Core's external API invokes the same access-rule callback before its
        // quiz_prepare_and_start_new_attempt() call. The plugin stops it by raising
        // the normal pending response (or redirect in a non-WS test context).
        $exception = null;
        try {
            \mod_quiz_external::start_attempt($quiz->id);
        } catch (\moodle_exception $caught) {
            // The endpoint is expected to stop before returning an attempt.
            $exception = $caught;
        }
        $this->assertInstanceOf(\moodle_exception::class, $exception);

        $request = $DB->get_record('quizaccess_presencial_req', [
            'quizid' => $quiz->id,
            'userid' => $student->id,
            'attemptnumber' => 1,
            'active' => 1,
        ], '*', MUST_EXIST);
        $this->assertSame(release_request::STATE_PENDING, $request->state);
        $this->assertSame(0, $this->count_attempts($quiz->id, $student->id));
    }

    /**
     * A native Quiz password check runs before the plugin can create a request.
     */
    public function test_native_quiz_preflight_must_pass_before_external_api_creates_request(): void {
        global $DB, $SESSION;
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        $quiz = $this->create_enabled_quiz(['quizpassword' => 'door-code']);
        $this->assertSame('door-code', $quiz->password, 'The test must exercise the native Quiz password rule.');
        $this->remove_core_quiz_time_gates($quiz);
        $student = self::getDataGenerator()->create_user();
        self::getDataGenerator()->enrol_user($student->id, $quiz->course, 'student');
        $this->setUser($student);
        unset($SESSION->passwordcheckedquizzes[$quiz->id]);

        $exception = null;
        try {
            \mod_quiz_external::start_attempt($quiz->id, [
                ['name' => 'quizpassword', 'value' => 'incorrect-password'],
            ]);
        } catch (\moodle_exception $caught) {
            // The core rejects the request at its failed password preflight.
            $exception = $caught;
        }
        $this->assertInstanceOf(\moodle_exception::class, $exception);
        $this->assertSame(get_string('passworderror', 'quizaccess_password'), $exception->errorcode);

        $this->assertFalse($DB->record_exists('quizaccess_presencial_req', [
            'quizid' => $quiz->id,
            'userid' => $student->id,
            'attemptnumber' => 1,
        ]));
        $this->assertSame(0, $this->count_attempts($quiz->id, $student->id));
    }

    /**
     * Authorization is limited to quiz managers and the configured quiz availability.
     */
    public function test_authorization_checks_operator_capability_and_period(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $service = new release_request_service($clock);
        $request = $service->ensure_pending($quiz->id, $student->id, 1);

        $this->setUser($student);
        try {
            $service->authorize($request->id);
            $this->fail('A student without quiz management capability authorized a request.');
        } catch (\required_capability_exception $exception) {
            $this->assertSame(release_request::STATE_PENDING, $service->get($request->id)->state);
        }

        $this->setAdminUser();
        $clock->bump(10_001);
        try {
            $service->authorize($request->id);
            $this->fail('A request was authorized outside the configured period.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('authorizationperiodinactive', $exception->errorcode);
        }
    }

    /**
     * The student's confirmation creates one attempt and consumes the grant together.
     */
    public function test_confirming_authorization_starts_exactly_one_attempt(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $this->remove_core_quiz_time_gates($quiz);
        self::getDataGenerator()->enrol_user($student->id, $quiz->course, 'student');
        $service = new release_request_service($clock);
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $service->authorize($request->id);
        $this->setUser($student);

        $attempt = $service->start_authorized_attempt($request->id);
        $repeated = $service->start_authorized_attempt($request->id);

        $this->assertEquals($attempt->id, $repeated->id);
        $this->assertCount(1, quiz_get_user_attempts($quiz->id, $student->id, 'all'));
        $this->assertSame(release_request::STATE_CONSUMED, $service->get($request->id)->state);
        $this->assertFalse($service->is_authorized($quiz->id, $student->id, 2));

        $attemptobj = \mod_quiz\quiz_attempt::create($attempt->id);
        if (method_exists($attemptobj, 'process_submit')) {
            $attemptobj->process_submit(time(), false);
            $attemptobj->process_grade_submission(time());
        } else {
            // Moodle 4.5 combines submission and grading in this public method.
            $attemptobj->process_finish(time(), false);
        }
        $finished = $service->start_authorized_attempt($request->id);
        $this->assertEquals($attempt->id, $finished->id);
        $this->assertSame(\mod_quiz\quiz_attempt::FINISHED, $finished->state);
        $next = $service->ensure_pending($quiz->id, $student->id, 2);
        $this->assertNull($service->start_authorized_attempt($next->id));
        $this->assertCount(1, quiz_get_user_attempts($quiz->id, $student->id, 'all'));
    }

    /**
     * Rolling back confirmation rolls back both the attempt and authorization consumption.
     */
    public function test_confirmation_and_consumption_share_the_moodle_transaction(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $this->remove_core_quiz_time_gates($quiz);
        self::getDataGenerator()->enrol_user($student->id, $quiz->course, 'student');
        $service = new release_request_service($clock);
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $service->authorize($request->id);
        $this->setUser($student);
        $transaction = $DB->start_delegated_transaction();
        $service->start_authorized_attempt($request->id);
        $this->assertSame(release_request::STATE_CONSUMED, $service->get($request->id)->state);

        $failure = new \moodle_exception('invalidrequest');
        try {
            $transaction->rollback($failure);
        } catch (\moodle_exception $exception) {
            $this->assertSame($failure, $exception);
        }

        $this->assertSame(release_request::STATE_AUTHORIZED, $service->get($request->id)->state);
        $this->assertEmpty(quiz_get_user_attempts($quiz->id, $student->id, 'all'));
        $this->assertNotNull($service->start_authorized_attempt($request->id));
    }

    /**
     * Confirmation at the deadline requires a new request and a new operator decision.
     */
    public function test_expired_confirmation_requires_a_new_request_and_decision(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $this->remove_core_quiz_time_gates($quiz);
        self::getDataGenerator()->enrol_user($student->id, $quiz->course, 'student');
        $service = new release_request_service($clock);
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        set_config('authorisationvalidity', 2, 'quizaccess_presencial');
        $authorized = $service->authorize($request->id);
        $this->assertSame(1_800_000_120, $authorized->expiresat);
        $clock->bump(120);
        $this->setUser($student);
        $sink = $this->redirectEvents();

        $this->assertNull($service->start_authorized_attempt($request->id));
        $task = new \quizaccess_presencial\task\expire_requests();
        $task->execute();
        $task->execute();
        $this->assertSame(release_request::STATE_EXPIRED, $service->get($request->id)->state);
        $this->assertCount(1, array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof request_expired,
        ));
        $newrequest = $service->ensure_pending($quiz->id, $student->id, 1);
        $this->assertNotSame($request->id, $newrequest->id);
        $this->assertNull($service->start_authorized_attempt($newrequest->id));
        $this->assertEmpty(quiz_get_user_attempts($quiz->id, $student->id, 'all'));

        $this->setAdminUser();
        $service->authorize($newrequest->id);
        $this->setUser($student);
        $this->assertNull($service->start_authorized_attempt($request->id));
        $attempt = $service->start_authorized_attempt($newrequest->id);
        $this->assertNotNull($attempt);
        $this->assertSame(release_request::STATE_CONSUMED, $service->get($newrequest->id)->state);
        $this->assertCount(1, array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof request_consumed,
        ));
    }

    /**
     * A question-engine failure leaves the grant available and no attempt behind.
     */
    public function test_failed_moodle_creation_does_not_consume_authorization(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        $quiz = $this->create_enabled_quiz(['preferredbehaviour' => 'informationitem']);
        $student = self::getDataGenerator()->create_user();
        $this->remove_core_quiz_time_gates($quiz);
        self::getDataGenerator()->enrol_user($student->id, $quiz->course, 'student');
        $service = new release_request_service($clock);
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $service->authorize($request->id);
        $this->setUser($student);

        try {
            $service->start_authorized_attempt($request->id);
            $this->fail('An unsuitable question behaviour must prevent attempt creation.');
        } catch (\coding_exception $exception) {
            $this->assertStringContainsString('not actually an archetypal one', $exception->getMessage());
        }

        $this->assertSame(release_request::STATE_AUTHORIZED, $service->get($request->id)->state);
        $this->assertEmpty(quiz_get_user_attempts($quiz->id, $student->id, 'all'));
    }

    /**
     * A competing confirmation waits for the first transaction and resumes its attempt.
     */
    public function test_competing_confirmations_return_the_same_attempt(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        if (!function_exists('proc_open')) {
            $this->markTestSkipped('This runtime cannot start competing connections.');
        }
        if ($DB->get_dbfamily() !== 'postgres') {
            $this->markTestSkipped('This test uses PostgreSQL lock monitoring to synchronize connections.');
        }
        $this->preventResetByRollback();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $this->remove_core_quiz_time_gates($quiz);
        self::getDataGenerator()->enrol_user($student->id, $quiz->course, 'student');
        $service = new release_request_service($clock);
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $service->authorize($request->id);
        $bootstrap = <<<'PHP'
        $autoload = $argv[1] . '/vendor/autoload.php';
        if (!is_readable($autoload)) {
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
            $this->setUser($student);
            $attempt = $service->start_authorized_attempt($request->id);
            fwrite($pipes[0], json_encode([
                'operation' => 'confirm',
                'reportconnection' => true,
                'requestid' => $request->id,
                'actorid' => (int) $student->id,
            ], JSON_THROW_ON_ERROR) . "\n");
            fflush($pipes[0]);
            $connection = json_decode(fgets($pipes[1]), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame("ATTEMPTING\n", fgets($pipes[1]));
            $deadline = microtime(true) + 10;
            do {
                // Observe database lock ownership only to synchronize the public operations.
                $waiting = $DB->get_field_sql(
                    'SELECT 1 WHERE pg_backend_pid() = ANY(pg_blocking_pids(:connectionid))',
                    ['connectionid' => $connection['connectionid']],
                );
                if ($waiting) {
                    break;
                }
                usleep(10000);
            } while (microtime(true) < $deadline);
            $this->assertNotFalse($waiting, 'The second confirmation must be blocked by the first transaction.');
            $transaction->allow_commit();
            $transaction = null;
            $result = json_decode(fgets($pipes[1]), true, 512, JSON_THROW_ON_ERROR);

            $this->assertSame(['attemptid' => (int) $attempt->id], $result);
            $this->assertCount(1, quiz_get_user_attempts($quiz->id, $student->id, 'all'));
            $this->assertSame(release_request::STATE_CONSUMED, $service->get($request->id)->state);
            $this->assertSame('', stream_get_contents($pipes[2]));
        } finally {
            if ($transaction) {
                try {
                    $transaction->rollback(new \Exception('Concurrent confirmation test cleanup.'));
                } catch (\Exception $ignored) {
                    // Keep the original failure while releasing the transaction.
                    $transaction = null;
                }
            }
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            if (proc_get_status($process)['running']) {
                proc_terminate($process);
            }
            proc_close($process);
        }
    }

    /**
     * Decisions and real Moodle attempt creation serialize until the outer transaction commits.
     *
     * @dataProvider decision_races_provider
     * @param string $first First operation, held in an outer transaction.
     * @param string $second Competing operation on an independent connection.
     * @param string $expectedstate Final request state.
     * @param int $decisioncount Number of confirmed changes, excluding the initial grant.
     * @param string $firstreason First rejection explanation.
     * @param string $secondreason Competing rejection explanation.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('decision_races_provider')]
    public function test_concurrent_decisions_and_attempt_creation(
        string $first,
        string $second,
        string $expectedstate,
        int $decisioncount,
        string $firstreason = '',
        string $secondreason = '',
    ): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        if (!function_exists('proc_open') || $DB->get_dbfamily() !== 'postgres') {
            $this->markTestSkipped('This test synchronizes independent connections using PostgreSQL lock monitoring.');
        }
        $this->preventResetByRollback();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $this->remove_core_quiz_time_gates($quiz);
        self::getDataGenerator()->enrol_user($student->id, $quiz->course, 'student');
        $service = new release_request_service($clock);
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        if ($first === 'confirm' || $second === 'confirm') {
            $service->authorize($request->id);
        }
        $bootstrap = <<<'WORKER'
        $autoload = $argv[1] . '/vendor/autoload.php';
        if (!is_readable($autoload)) {
            $autoload = dirname($argv[1]) . '/vendor/autoload.php';
        }
        require($autoload);
        define('PHPUNIT_UTIL', true);
        require($argv[1] . '/lib/phpunit/bootstrap.php');
        require($argv[1] . '/mod/quiz/accessrule/presencial/tests/fixtures/decision_worker.php');
        WORKER;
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
            $sink = $this->redirectEvents();
            $transaction = $DB->start_delegated_transaction();
            $attempt = null;
            if ($first === 'confirm') {
                $this->setUser($student);
                $attempt = $service->start_authorized_attempt($request->id);
                $this->assertNotNull($attempt);
            } else if ($first === 'reject') {
                $service->reject($request->id, $firstreason);
            } else {
                $service->authorize($request->id);
            }
            fwrite($pipes[0], json_encode([
                'operation' => $second,
                'requestid' => $request->id,
                'actorid' => $second === 'confirm' ? (int) $student->id : (int) get_admin()->id,
                'reportconnection' => true,
                'reportevents' => true,
                'reason' => $secondreason,
            ], JSON_THROW_ON_ERROR) . "\n");
            fflush($pipes[0]);
            $connection = json_decode(fgets($pipes[1]), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame("ATTEMPTING\n", fgets($pipes[1]));
            $deadline = microtime(true) + 10;
            do {
                // Monitor lock ownership only to synchronize the competing public operations.
                $waiting = $DB->get_field_sql(
                    'SELECT 1 WHERE pg_backend_pid() = ANY(pg_blocking_pids(:connectionid))',
                    ['connectionid' => $connection['connectionid']],
                );
                if ($waiting) {
                    break;
                }
                usleep(10000);
            } while (microtime(true) < $deadline);
            $this->assertNotFalse($waiting, 'The competing operation must wait for the outer transaction.');
            $transaction->allow_commit();
            $transaction = null;
            $line = fgets($pipes[1]);
            $this->assertNotFalse($line, 'The competing operation did not finish within 30 seconds.');
            $result = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            $expectedresult = match (true) {
                $second === 'confirm' => ['attemptid' => null],
                $first === 'confirm' => ['error' => 'requestnotrevisable'],
                default => ['state' => $expectedstate],
            };
            $this->assertSame($expectedresult, $result['result']);
            $current = $service->get($request->id);
            $this->assertSame($expectedstate, $current->state);
            $expectedreason = $expectedstate === 'rejected'
                ? ($second === 'reject' ? $secondreason : $firstreason)
                : '';
            $this->assertSame($expectedreason, $current->rejectionreason);
            $decisions = array_values(array_filter($sink->get_events(), static fn($event): bool =>
                $event instanceof \quizaccess_presencial\event\request_authorized ||
                $event instanceof \quizaccess_presencial\event\request_rejected));
            $this->assertCount($decisioncount, array_merge($decisions, $result['decisions']));
            foreach ($result['decisions'] as $decision) {
                $this->assertSame($request->id, $decision['requestid']);
            }
            $attempts = quiz_get_user_attempts($quiz->id, $student->id, 'all');
            $this->assertCount($attempt ? 1 : 0, $attempts);
            if ($attempt) {
                $this->assertSame((int) $attempt->id, (int) reset($attempts)->id);
                $this->assertSame((int) $attempt->id, (int) $service->start_authorized_attempt($request->id)->id);
            }
            $this->setAdminUser();
            if ($attempt) {
                foreach (['authorize', 'reject'] as $operation) {
                    try {
                        $service->$operation($request->id);
                        $this->fail('A consumed request must refuse every later decision.');
                    } catch (\moodle_exception $exception) {
                        $this->assertSame('requestnotrevisable', $exception->errorcode);
                    }
                }
                $this->assertSame(release_request::STATE_CONSUMED, $service->get($request->id)->state);
            }
            $cm = get_coursemodule_from_instance('quiz', $quiz->id, $quiz->course);
            $queue = \quizaccess_presencial\local\operational_queue::get_page($cm->id);
            $this->assertSame($attempt ? 0 : 1, $queue['total']);
            if (!$attempt) {
                $this->assertSame($request->id, $queue['items'][0]['id']);
                $this->assertSame($expectedstate, $queue['items'][0]['state']);
            }
            $this->assertSame('', stream_get_contents($pipes[2]));
        } finally {
            if ($transaction) {
                try {
                    $transaction->rollback(new \Exception('Concurrent decision test cleanup.'));
                } catch (\Exception $ignored) {
                    // Preserve the original test failure after releasing the transaction.
                    $transaction = null;
                }
            }
            if (proc_get_status($process)['running']) {
                proc_terminate($process);
            }
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            proc_close($process);
        }
    }

    /**
     * Both commit orders and idempotent decision replays on independent connections.
     *
     * @return array Named concurrency cases.
     */
    public static function decision_races_provider(): array {
        return [
            'rejection wins over real attempt creation' => ['reject', 'confirm', 'rejected', 1],
            'real attempt creation wins over rejection' => ['confirm', 'reject', 'consumed', 0],
            'approval replaces concurrent rejection' => ['reject', 'authorize', 'authorized', 2],
            'rejection replaces concurrent approval' => ['authorize', 'reject', 'rejected', 2],
            'identical approvals are idempotent' => ['authorize', 'authorize', 'authorized', 1],
            'identical rejections are idempotent' => ['reject', 'reject', 'rejected', 1],
            'latest rejection reason replaces the previous one' => [
                'reject', 'reject', 'rejected', 2, 'Check identity.', 'Bring an identity document.',
            ],
        ];
    }

    /**
     * Confirmation respects native restrictions changed while it waits for the quiz lock.
     *
     * @dataProvider confirmation_restrictions_provider
     * @param string $setting Native quiz setting changed by the competing connection.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('confirmation_restrictions_provider')]
    public function test_confirmation_rechecks_settings_after_waiting(string $setting): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        if (!function_exists('proc_open')) {
            $this->markTestSkipped('This runtime cannot start competing connections.');
        }
        if ($DB->get_dbfamily() !== 'postgres') {
            $this->markTestSkipped('This test uses PostgreSQL lock monitoring to synchronize connections.');
        }
        $this->preventResetByRollback();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $this->remove_core_quiz_time_gates($quiz);
        self::getDataGenerator()->enrol_user($student->id, $quiz->course, 'student');
        $service = new release_request_service($clock);
        $firstrequest = $service->ensure_pending($quiz->id, $student->id, 1);
        $service->authorize($firstrequest->id);
        $this->setUser($student);
        $firstattempt = $service->start_authorized_attempt($firstrequest->id);
        $attemptobj = \mod_quiz\quiz_attempt::create($firstattempt->id);
        if (method_exists($attemptobj, 'process_submit')) {
            $attemptobj->process_submit(time(), false);
            $attemptobj->process_grade_submission(time());
        } else {
            // Moodle 4.5 combines submission and grading in this public method.
            $attemptobj->process_finish(time(), false);
        }
        $request = $service->ensure_pending($quiz->id, $student->id, 2);
        $this->setAdminUser();
        $service->authorize($request->id);
        $bootstrap = <<<'PHP'
        $autoload = $argv[1] . '/vendor/autoload.php';
        if (!is_readable($autoload)) {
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
            \quizaccess_presencial\local\quiz_lock::execute($quiz->id, static function (): void {
                // Keep the quiz locked until the outer transaction commits its new settings.
            });
            fwrite($pipes[0], json_encode([
                'operation' => 'confirm',
                'reportconnection' => true,
                'requestid' => $request->id,
                'actorid' => (int) $student->id,
            ], JSON_THROW_ON_ERROR) . "\n");
            fflush($pipes[0]);
            $connection = json_decode(fgets($pipes[1]), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame("ATTEMPTING\n", fgets($pipes[1]));
            $deadline = microtime(true) + 10;
            do {
                // Observe database lock ownership only to synchronize the public operations.
                $waiting = $DB->get_field_sql(
                    'SELECT 1 WHERE pg_backend_pid() = ANY(pg_blocking_pids(:connectionid))',
                    ['connectionid' => $connection['connectionid']],
                );
                if ($waiting) {
                    break;
                }
                usleep(10000);
            } while (microtime(true) < $deadline);
            $this->assertNotFalse($waiting, 'Confirmation must reach the configuration lock before it changes.');
            $DB->set_field('quiz', $setting, $setting === 'timeclose' ? time() - 60 : 1, ['id' => $quiz->id]);
            $transaction->allow_commit();
            $transaction = null;
            $line = fgets($pipes[1]);
            $this->assertNotFalse($line, 'The competing confirmation did not finish within 30 seconds.');
            $result = json_decode($line, true, 512, JSON_THROW_ON_ERROR);

            $this->assertSame($setting === 'timeclose' ? ['attemptid' => null] : ['error' => 'attempterror'], $result);
            $this->assertCount(1, quiz_get_user_attempts($quiz->id, $student->id, 'all'));
            $this->assertSame(
                $setting === 'timeclose' ? release_request::STATE_EXPIRED : release_request::STATE_AUTHORIZED,
                $service->get($request->id)->state,
            );
            $this->assertSame('', stream_get_contents($pipes[2]));
        } finally {
            if ($transaction) {
                try {
                    $transaction->rollback(new \Exception('Concurrent configuration test cleanup.'));
                } catch (\Exception $ignored) {
                    // Keep the original failure while releasing the transaction.
                    $transaction = null;
                }
            }
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            if (proc_get_status($process)['running']) {
                proc_terminate($process);
            }
            proc_close($process);
        }
    }

    /**
     * Native restrictions that can invalidate a previously authorized next attempt.
     *
     * @return array Named test cases.
     */
    public static function confirmation_restrictions_provider(): array {
        return [
            'quiz closed' => ['timeclose'],
            'attempt limit reduced' => ['attempts'],
        ];
    }

    /**
     * A newly created Moodle attempt consumes its authorization once.
     */
    public function test_attempt_creation_consumes_authorization(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $service = new release_request_service($clock);
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $service->authorize($request->id);
        $this->assertTrue($service->begin_authorized_attempt($quiz->id, $student->id, 1));
        $this->assertFalse($service->begin_authorized_attempt($quiz->id, $student->id, 1));
        $this->setUser($student);

        $attempt = self::getDataGenerator()->get_plugin_generator('mod_quiz')->create_attempt(
            $quiz->id,
            $student->id,
        );

        $this->assertSame(release_request::STATE_CONSUMED, $service->get($request->id)->state);
        $this->assertFalse($service->is_authorized($quiz->id, $student->id, 1));
        $this->assertSame(1, $attempt->attempt);
    }

    /**
     * Consuming an authorization emits one event for a real state transition.
     */
    public function test_consumption_emits_one_event_for_one_transition(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $service = new release_request_service($clock);
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $service->authorize($request->id);
        $service->begin_authorized_attempt($quiz->id, $student->id, 1);
        $this->setUser($student);
        $sink = $this->redirectEvents();
        $attempt = self::getDataGenerator()->get_plugin_generator('mod_quiz')->create_attempt(
            $quiz->id,
            $student->id,
        );

        // Redirected Moodle events are collected for assertions but not dispatched
        // to observers, so consume the request through the public service boundary.
        $this->assertTrue($service->consume_for_attempt((int) $attempt->id));
        $this->assertFalse($service->consume_for_attempt((int) $attempt->id));
        $this->assertSame(release_request::STATE_CONSUMED, $service->get($request->id)->state);
        $events = array_values(array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof request_consumed,
        ));
        $this->assertCount(1, $events);
        $this->assertSame($request->id, $events[0]->objectid);
        $this->assertSame($attempt->attempt, $events[0]->other['attemptnumber']);
        $this->assertSame($student->id, $events[0]->userid);
    }

    /**
     * A user cannot expire another student's request by guessing its id.
     */
    public function test_read_status_checks_owner_before_synchronous_expiration(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $otherstudent = self::getDataGenerator()->create_user();
        $service = new release_request_service($clock);
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $clock->bump(901);

        try {
            $service->read_status($request->id, $otherstudent->id);
            $this->fail('A student read another student\'s request.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('requestnotfound', $exception->errorcode);
        }
        $this->assertSame(release_request::STATE_PENDING, $service->get($request->id)->state);
    }

    /**
     * Disabling the rule closes every pending request without reviving it later.
     */
    public function test_disabling_quiz_rule_expires_pending_requests(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $service = new release_request_service($clock);
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $sink = $this->redirectEvents();

        $quiz->presencial_enabled = 0;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);

        $this->assertSame(release_request::STATE_EXPIRED, $service->get($request->id)->state);
        $events = array_values(array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof request_expired,
        ));
        $this->assertCount(1, $events);
    }

    /**
     * Disabling the rule does not interrupt a creation that already passed authorization.
     */
    public function test_disabling_rule_during_attempt_start_lets_inflight_attempt_finish(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $service = new release_request_service($clock);
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $service->authorize($request->id);
        $this->assertTrue($service->begin_authorized_attempt($quiz->id, $student->id, 1));

        $quiz->presencial_enabled = 0;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $this->assertSame(release_request::STATE_STARTING, $service->get($request->id)->state);

        $this->setUser($student);
        self::getDataGenerator()->get_plugin_generator('mod_quiz')->create_attempt($quiz->id, $student->id);

        $this->assertSame(release_request::STATE_CONSUMED, $service->get($request->id)->state);
    }

    /**
     * A Moodle attempt created before the request wins the race.
     */
    public function test_existing_attempt_prevents_request_for_the_same_attempt_number(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1_800_000_000);
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $this->setUser($student);
        self::getDataGenerator()->get_plugin_generator('mod_quiz')->create_attempt($quiz->id, $student->id);
        $service = new release_request_service($clock);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('requestattemptalreadyexists', 'quizaccess_presencial'));
        $service->ensure_pending($quiz->id, $student->id, 1);
    }

    /**
     * The public Moodle access-rule hook bypasses release for a resumable attempt.
     */
    public function test_resumable_attempt_does_not_create_or_require_a_request(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$quiz, $student] = $this->create_enabled_quiz_and_student();
        $this->setUser($student);
        $attempt = self::getDataGenerator()->get_plugin_generator('mod_quiz')->create_attempt(
            $quiz->id,
            $student->id,
        );
        $quizobj = \mod_quiz\quiz_settings::create($quiz->id, $student->id);
        $rule = new \quizaccess_presencial($quizobj, time());

        $this->assertFalse($rule->is_preflight_check_required((int) $attempt->id));
        $this->assertSame(2, (new release_request_service())->next_attempt_number($quiz->id, $student->id));
        $this->assertFalse($DB->record_exists('quizaccess_presencial_req', [
            'quizid' => $quiz->id,
            'userid' => $student->id,
        ]));
    }

    /**
     * Create a configured quiz and student.
     *
     * @return array{0: \stdClass, 1: \stdClass}
     */
    private function create_enabled_quiz_and_student(): array {
        return [$this->create_enabled_quiz(), self::getDataGenerator()->create_user()];
    }

    /**
     * Create a quiz with the access rule enabled through its public lifecycle hook.
     *
     * @param array $quizsettings Additional quiz settings.
     * @return \stdClass Quiz record.
     */
    private function create_enabled_quiz(array $quizsettings = []): \stdClass {
        $this->setAdminUser();
        $course = self::getDataGenerator()->create_course();
        $quiz = self::getDataGenerator()->get_plugin_generator('mod_quiz')->create_test_quiz(
            [['First question', 1, 'truefalse']],
            array_merge([
                'course' => $course->id,
                'timeopen' => 1_799_999_000,
                'timeclose' => 1_800_010_000,
            ], $quizsettings),
        )->get_quiz();
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, $course->id);
        $quiz->coursemodule = $cm->id;
        $quiz->presencial_enabled = 1;
        $quiz->timeopen = 1_799_999_000;
        $quiz->timeclose = 1_800_010_000;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        return $quiz;
    }

    /**
     * Count a user's non-preview Moodle attempts for a quiz.
     *
     * @param int $quizid Quiz id.
     * @param int $userid User id.
     * @return int Attempt count.
     */
    private function count_attempts(int $quizid, int $userid): int {
        global $DB;
        return $DB->count_records('quiz_attempts', ['quiz' => $quizid, 'userid' => $userid, 'preview' => 0]);
    }

    /**
     * Keep native availability from interfering with tests of plugin preflight.
     *
     * @param \stdClass $quiz Quiz record.
     */
    private function remove_core_quiz_time_gates(\stdClass $quiz): void {
        global $DB;
        $DB->set_field('quiz', 'timeopen', 0, ['id' => $quiz->id]);
        $DB->set_field('quiz', 'timeclose', 0, ['id' => $quiz->id]);
    }
}
