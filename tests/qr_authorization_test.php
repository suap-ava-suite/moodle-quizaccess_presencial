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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/accessrule/presencial/rule.php');
require_once($CFG->dirroot . '/mod/quiz/lib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\quizaccess_presencial\local\qr_authorization::class)]
/**
 * QR authorization through the public request operations.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_presencial\local\qr_authorization
 */
final class qr_authorization_test extends \advanced_testcase {
    /**
     * Every valid use is auditable, including an unchanged authorization.
     */
    public function test_each_valid_qr_use_emits_a_scoped_event_without_the_secret(): void {
        [$request, $student, $operator, , $quiz] = $this->request_fixture();
        $sink = $this->redirectEvents();
        for ($i = 0; $i < 2; $i++) {
            $this->setUser($student);
            $token = \quizaccess_presencial\local\qr_authorization::issue($request->id);
            $this->setUser($operator);
            \quizaccess_presencial\local\qr_authorization::authorize($request->id, $token);
            $events = array_values(array_filter(
                $sink->get_events(),
                fn($event) => $event instanceof \quizaccess_presencial\event\qr_authorized,
            ));
            $this->assertCount($i + 1, $events);
            $data = $events[$i]->get_data();
            $this->assertSame(\context_module::instance($quiz->cmid)->id, (int) $data['contextid']);
            $this->assertSame($request->id, (int) $data['objectid']);
            $this->assertSame((int) $student->id, (int) $data['relateduserid']);
            $this->assertSame((int) $operator->id, (int) $data['userid']);
            $serialized = json_encode($data, JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString($token, $serialized);
            $this->assertStringNotContainsString(hash('sha256', 'quizaccess_presencial:qr:' . $token), $serialized);
        }
        $sink->close();
    }

    /**
     * Invalid codes with a known request are visible in the activity log.
     */
    public function test_expired_qr_use_emits_a_scoped_event_without_changing_the_request(): void {
        [$request, $student, $operator, $requests, $quiz] = $this->request_fixture();
        $this->setUser($student);
        $token = \quizaccess_presencial\local\qr_authorization::issue($request->id);
        \core\di::get(\core\clock::class)->bump(60);
        $this->setUser($operator);
        $sink = $this->redirectEvents();
        try {
            \quizaccess_presencial\local\qr_authorization::authorize($request->id, $token);
            $this->fail('Expired QR must be rejected.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('qrinvalid', $exception->errorcode);
        }
        $events = array_values(array_filter(
            $sink->get_events(),
            fn($event) => $event instanceof \quizaccess_presencial\event\qr_invalid,
        ));
        $this->assertCount(1, $events);
        $data = $events[0]->get_data();
        $this->assertSame(\context_module::instance($quiz->cmid)->id, (int) $data['contextid']);
        $this->assertSame($request->id, (int) $data['objectid']);
        $this->assertSame((int) $student->id, (int) $data['relateduserid']);
        $this->assertSame((int) $operator->id, (int) $data['userid']);
        $serialized = json_encode($data, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($token, $serialized);
        $this->assertStringNotContainsString(hash('sha256', 'quizaccess_presencial:qr:' . $token), $serialized);
        $this->assertSame('pending', $requests->get($request->id)->state);
        $sink->close();
    }

    /**
     * Unknown requests are logged without assuming an activity context.
     */
    public function test_unknown_request_emits_a_system_scoped_invalid_event(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $sink = $this->redirectEvents();
        try {
            \quizaccess_presencial\local\qr_authorization::authorize(99999999, 'q1_invalid');
            $this->fail('An unknown request must be rejected.');
        } catch (\moodle_exception $exception) {
            $events = array_values(array_filter(
                $sink->get_events(),
                fn($event) => $event instanceof \quizaccess_presencial\event\qr_invalid,
            ));
            $this->assertCount(1, $events);
            $this->assertSame(\context_system::instance()->id, (int) $events[0]->contextid);
        }
        $sink->close();
    }

    public function test_qr_is_single_use_and_authorizes_the_request(): void {
        [$request, $student, $operator, $requests] = $this->request_fixture();
        $this->setUser($student);
        $token = \quizaccess_presencial\local\qr_authorization::issue($request->id);
        $this->setUser($operator);
        \quizaccess_presencial\local\qr_authorization::authorize($request->id, $token);
        $this->assertSame('authorized', $requests->get($request->id)->state);
        $this->expectException(\moodle_exception::class);
        \quizaccess_presencial\local\qr_authorization::authorize($request->id, $token);
    }

    public function test_replaced_and_expired_codes_cannot_authorize(): void {
        [$request, $student, $operator, $requests] = $this->request_fixture();
        $this->setUser($student);
        $old = \quizaccess_presencial\local\qr_authorization::issue($request->id);
        $current = \quizaccess_presencial\local\qr_authorization::issue($request->id);
        $this->setUser($operator);
        try {
            \quizaccess_presencial\local\qr_authorization::authorize($request->id, $old);
            $this->fail('A replaced QR code must not authorize.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('qrinvalid', $exception->errorcode);
        }
        $this->assertSame('pending', $requests->get($request->id)->state);
        \core\di::get(\core\clock::class)->bump(60);
        try {
            \quizaccess_presencial\local\qr_authorization::authorize($request->id, $current);
            $this->fail('A QR code must expire after 60 seconds.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('qrinvalid', $exception->errorcode);
        }
        $this->assertSame('pending', $requests->get($request->id)->state);
    }

    public function test_an_unprivileged_user_cannot_consume_the_code(): void {
        [$request, $student, $operator, $requests] = $this->request_fixture();
        $this->setUser($student);
        $token = \quizaccess_presencial\local\qr_authorization::issue($request->id);
        $this->setUser(self::getDataGenerator()->create_user());
        try {
            \quizaccess_presencial\local\qr_authorization::authorize($request->id, $token);
            $this->fail('An unprivileged user must not authorize.');
        } catch (\required_capability_exception $exception) {
            $this->assertSame('pending', $requests->get($request->id)->state);
        }
        $this->setUser($operator);
        \quizaccess_presencial\local\qr_authorization::authorize($request->id, $token);
        $this->assertSame('authorized', $requests->get($request->id)->state);
    }

    public function test_code_is_valid_at_59_seconds_and_cannot_be_used_for_another_request(): void {
        [$request, $student, $operator, $requests] = $this->request_fixture();
        $other = self::getDataGenerator()->create_user();
        $otherrequest = $requests->ensure_pending($request->quizid, $other->id, 1);
        $this->setUser($student);
        $token = \quizaccess_presencial\local\qr_authorization::issue($request->id);
        \core\di::get(\core\clock::class)->bump(59);
        $this->setUser($operator);
        try {
            \quizaccess_presencial\local\qr_authorization::authorize($otherrequest->id, $token);
            $this->fail('The QR must not authorize a different request.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('qrinvalid', $exception->errorcode);
        }
        \quizaccess_presencial\local\qr_authorization::authorize($request->id, $token);
        $this->assertSame('authorized', $requests->get($request->id)->state);
        $this->assertSame('pending', $requests->get($otherrequest->id)->state);
    }

    /**
     * Concurrent student clicks neither deadlock nor extend QR validity.
     *
     * @dataProvider concurrent_request_provider
     * @param int $elapsed Time elapsed while authorization waits.
     * @param bool $reuse Whether the student reuses the request before committing.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('concurrent_request_provider')]
    public function test_qr_authorization_waits_safely_for_concurrent_requests(int $elapsed, bool $reuse): void {
        global $CFG, $DB;

        if (!function_exists('proc_open')) {
            $this->markTestSkipped('This runtime cannot start competing connections.');
        }
        $this->preventResetByRollback();
        [$request, $student, $operator, $requests] = $this->request_fixture();
        $this->setUser($student);
        $token = \quizaccess_presencial\local\qr_authorization::issue($request->id);
        $clockfile = tempnam($CFG->dataroot, 'qr-clock-');
        file_put_contents($clockfile, '1800000000');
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
            // Match request creation's quiz/configuration order before pausing ahead of its request lock.
            $DB->get_record_sql(
                'SELECT id FROM {quiz} WHERE id = :quizid FOR UPDATE',
                ['quizid' => $request->quizid],
                MUST_EXIST,
            );
            $DB->get_record_sql(
                'SELECT id FROM {quizaccess_presencial} WHERE quizid = :quizid FOR UPDATE',
                ['quizid' => $request->quizid],
                MUST_EXIST,
            );
            fwrite($pipes[0], json_encode([
                'operation' => 'authorizeqr',
                'requestid' => $request->id,
                'actorid' => (int) $operator->id,
                'token' => $token,
                'clockfile' => $clockfile,
            ], JSON_THROW_ON_ERROR) . "\n");
            fflush($pipes[0]);
            $this->assertSame("ATTEMPTING\n", fgets($pipes[1]));
            $read = [$pipes[1]];
            $write = $except = [];
            $completedearly = stream_select($read, $write, $except, 0, 200000);
            if ($reuse) {
                $reused = $requests->ensure_pending($request->quizid, $student->id, 1);
                $this->assertSame($request->id, $reused->id);
            }
            file_put_contents($clockfile, (string) (1_800_000_000 + $elapsed));
            $transaction->allow_commit();
            $transaction = null;
            $result = json_decode(fgets($pipes[1]), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(0, $completedearly, 'Authorization must wait for request creation.');
            $this->assertSame($elapsed >= 60 ? ['error' => 'qrinvalid'] : ['state' => 'authorized'], $result);
            $this->assertSame($elapsed >= 60 ? 'pending' : 'authorized', $requests->get($request->id)->state);
            $this->assertSame('', stream_get_contents($pipes[2]));
        } finally {
            if ($transaction) {
                try {
                    $transaction->rollback(new \Exception('Concurrent test cleanup.'));
                } catch (\Exception $ignored) {
                    // Preserve the original failure while releasing the transaction.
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
            unlink($clockfile);
        }
    }

    /**
     * Expiration and request reuse must both be serialized with authorization.
     *
     * @return array Scenarios exercising the public request and QR operations.
     */
    public static function concurrent_request_provider(): array {
        return [
            'code expires while waiting' => [61, false],
            'student reuses the pending request' => [0, true],
        ];
    }

    /**
     * A still-pending request must not offer new codes once its quiz availability ends.
     */
    public function test_qr_issuance_stops_at_the_end_of_the_quiz_availability(): void {
        [$request, $student, , $requests, $quiz] = $this->request_fixture();
        $quiz->timeclose = 1_800_000_010;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $this->setUser($student);
        \quizaccess_presencial\local\qr_authorization::issue($request->id);
        \core\di::get(\core\clock::class)->bump(10);
        try {
            \quizaccess_presencial\local\qr_authorization::issue($request->id);
            $this->fail('A closed quiz availability must not issue another code.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('authorizationperiodinactive', $exception->errorcode);
        }
        $this->assertSame('pending', $requests->get($request->id)->state);
    }

    /**
     * Reading a valid code checks request validity and authority before quiz availability.
     *
     * @dataProvider inactive_availability_provider
     * @param string $period Availability transition after code issuance.
     * @param string $actor Account presenting the code.
     * @param string $expectederror Expected refusal code.
     * @param string $expectedstate Expected request state after refusal.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('inactive_availability_provider')]
    public function test_qr_authorization_requires_active_quiz_availability(
        string $period,
        string $actor,
        string $expectederror,
        string $expectedstate,
    ): void {
        [$request, $token, $operator, $requests, $quiz] = $this->request_outside_availability_fixture($period);
        if ($actor !== 'applicator') {
            $operator = self::getDataGenerator()->create_user();
            if ($actor === 'teacher') {
                self::getDataGenerator()->enrol_user($operator->id, $quiz->course, 'editingteacher');
            }
        }
        $this->setUser($operator);
        try {
            \quizaccess_presencial\local\qr_authorization::authorize($request->id, $token);
            $this->fail('A QR code must not authorize outside quiz availability.');
        } catch (\moodle_exception $exception) {
            $this->assertSame($expectederror, $exception->errorcode);
            if ($expectederror === 'nopermissions') {
                $this->assertInstanceOf(\required_capability_exception::class, $exception);
            }
        }
        $this->assertSame($expectedstate, $requests->get($request->id)->state);
    }

    /**
     * Native closing caps request validity; unsynchronized changes reach the authority check.
     *
     * @return array Inactive availability scenarios.
     */
    public static function inactive_availability_provider(): array {
        return [
            'teacher before opening' => ['future', 'teacher', 'authorizationperiodinactive', 'pending'],
            'applicator before opening' => ['future', 'applicator', 'nopermissions', 'pending'],
            'unprivileged account before opening' => ['future', 'unprivileged', 'nopermissions', 'pending'],
            'teacher at closing' => ['closed', 'teacher', 'qrinvalid', 'pending'],
            'applicator at closing' => ['closed', 'applicator', 'qrinvalid', 'pending'],
            'unprivileged account at closing' => ['closed', 'unprivileged', 'qrinvalid', 'pending'],
            'teacher after a closing shift' => ['shifted', 'teacher', 'authorizationperiodinactive', 'expired'],
            'applicator after a closing shift' => ['shifted', 'applicator', 'nopermissions', 'pending'],
            'unprivileged account after a closing shift' => ['shifted', 'unprivileged', 'nopermissions', 'pending'],
        ];
    }

    /**
     * An invalid secret must not disclose availability to an unrelated authenticated account.
     *
     * @dataProvider invalid_token_outside_availability_provider
     * @param string $period Availability transition after code issuance.
     * @param string $token Invalid token presented by the unrelated account.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_token_outside_availability_provider')]
    public function test_invalid_token_does_not_disclose_quiz_availability(string $period, string $token): void {
        [$request, , , $requests] = $this->request_outside_availability_fixture($period);
        $this->setUser(self::getDataGenerator()->create_user());

        try {
            \quizaccess_presencial\local\qr_authorization::authorize($request->id, $token);
            $this->fail('An invalid QR token must be refused before revealing quiz availability.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('qrinvalid', $exception->errorcode);
        }
        $this->assertSame('pending', $requests->get($request->id)->state);
    }

    /**
     * Malformed and well-formed forged tokens must receive the same refusal outside availability.
     *
     * @return array Invalid tokens and inactive availability transitions.
     */
    public static function invalid_token_outside_availability_provider(): array {
        return [
            'malformed before opening' => ['future', 'invalid'],
            'forged before opening' => ['future', 'q1_' . str_repeat('0', 64)],
            'malformed at closing' => ['closed', 'invalid'],
            'forged at closing' => ['closed', 'q1_' . str_repeat('0', 64)],
            'malformed after a closing shift' => ['shifted', 'invalid'],
            'forged after a closing shift' => ['shifted', 'q1_' . str_repeat('0', 64)],
        ];
    }

    /**
     * Issue a real code and move native availability without expiring the code's own lifetime.
     *
     * @param string $period Availability transition after code issuance.
     * @return array Request, QR token, applicator, request service and quiz.
     */
    private function request_outside_availability_fixture(string $period): array {
        [$request, $student, $operator, $requests, $quiz] = $this->request_fixture();
        $clock = \core\di::get(\core\clock::class);
        if ($period === 'closed') {
            $quiz->timeclose = $clock->time() + 10;
            $quiz->quizpassword = $quiz->password;
            \quiz_update_instance($quiz, null);
        }
        $this->setUser($student);
        $token = \quizaccess_presencial\local\qr_authorization::issue($request->id);
        $this->setAdminUser();
        if ($period === 'future') {
            \shift_course_mod_dates('quiz', ['timeopen'], $clock->time() + 10 - $quiz->timeopen, $quiz->course, $quiz->id);
        } else {
            if ($period === 'shifted') {
                \shift_course_mod_dates('quiz', ['timeclose'], $clock->time() + 10 - $quiz->timeclose, $quiz->course, $quiz->id);
            }
            $clock->bump(10);
        }
        return [$request, $token, $operator, $requests, $quiz];
    }

    /**
     * Create a request and delegated operator in an active quiz availability.
     *
     * @return array Request, student, operator, request service and quiz.
     */
    private function request_fixture(): array {
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $generator = self::getDataGenerator();
        $course = $generator->create_course();
        $quiz = $generator->create_module('quiz', ['course' => $course->id]);
        $quiz->coursemodule = $quiz->cmid;
        $quiz->presencial_enabled = 1;
        $quiz->timeopen = 1_799_999_000;
        $quiz->timeclose = 1_800_010_000;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $student = $generator->create_user();
        $operator = $generator->create_user();
        \quizaccess_presencial\local\delegation_manager::include_users(
            $quiz->id,
            [$operator->id],
            get_admin()->id,
            'direct',
            1_800_000_000
        );
        $requests = new \quizaccess_presencial\local\release_request_service();
        $request = $requests->ensure_pending($quiz->id, $student->id, 1);
        return [$request, $student, $operator, $requests, $quiz];
    }
}
