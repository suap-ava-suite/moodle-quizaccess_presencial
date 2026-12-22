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
use quizaccess_presencial\local\quiz_lock;
use quizaccess_presencial\local\release_request;
use quizaccess_presencial\local\release_request_service;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/accessrule/presencial/rule.php');

#[\PHPUnit\Framework\Attributes\CoversClass(preauthorization_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(release_request_service::class)]
/**
 * Preauthorization transitions serialize with real Moodle operations on separate connections.
 *
 * @package quizaccess_presencial
 * @copyright 2026 SUAP AVA Suite
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \quizaccess_presencial\local\preauthorization_manager
 * @covers \quizaccess_presencial\local\release_request_service
 */
final class preauthorization_concurrency_test extends \advanced_testcase {
    /**
     * The first committed operation determines whether a real attempt may be created.
     *
     * @dataProvider first_operation_provider
     * @param bool $startfirst Whether attempt creation commits before revocation.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('first_operation_provider')]
    public function test_revocation_and_attempt_creation_are_serialized(bool $startfirst): void {
        [$quiz, $student, $teacher] = $this->prepare_quiz();
        $grant = preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id];
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $sink = $this->redirectEvents();
        $response = $this->run_race($quiz, [
            'operation' => $startfirst ? 'revoke' : 'confirm',
            'actorid' => $startfirst ? $teacher->id : $student->id,
            'grantid' => $grant->id, 'requestid' => $request->id,
        ], function () use ($startfirst, $quiz, $student, $teacher, $grant, $service, $request): void {
            if ($startfirst) {
                $this->setUser($student);
                $this->assertNotNull($service->start_authorized_attempt($request->id));
            } else {
                preauthorization_manager::revoke($quiz->id, $grant->id, $teacher->id);
            }
        });
        $this->assertSame($startfirst ? ['revoked' => true] : ['attemptid' => null], $response['result']);
        $this->assertNull(preauthorization_manager::find_for_student($quiz->id, $student->id));
        $this->assertSame(
            $startfirst ? release_request::STATE_CONSUMED : release_request::STATE_EXPIRED,
            $service->get($request->id)->state,
        );
        $this->setUser($student);
        $attempt = $service->find_attempt($quiz->id, $student->id, 1);
        if ($startfirst) {
            $this->assertNotFalse($attempt);
            $this->assertEquals($attempt->id, $service->start_authorized_attempt($request->id)->id);
            $rule = new \quizaccess_presencial(\mod_quiz\quiz_settings::create($quiz->id, $student->id), 1_800_000_000);
            $this->assertFalse($rule->is_preflight_check_required($attempt->id));
        } else {
            $this->assertFalse($attempt);
            $next = $service->ensure_pending($quiz->id, $student->id, 1);
            $this->assertNotSame($request->id, $next->id);
            $this->assertSame(release_request::STATE_PENDING, $next->state);
        }
        $events = array_values(array_filter($sink->get_events(), static fn($event) =>
            $event instanceof \quizaccess_presencial\event\request_expired ||
            $event instanceof \quizaccess_presencial\event\request_consumed));
        $this->assertCount(1, $events);
        $this->assertEquals($request->id, $events[0]->objectid);
        $this->assertSame('preauthorization', $events[0]->other['origin']);
        $this->assertEquals($grant->id, $events[0]->other['preauthorizationid']);
    }

    /**
     * Granting and rejecting a pending request follow their commit order.
     *
     * @dataProvider first_operation_provider
     * @param bool $grantfirst Whether the grant commits before the rejection.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('first_operation_provider')]
    public function test_grant_and_presential_decision_are_serialized(bool $grantfirst): void {
        [$quiz, $student, $teacher] = $this->prepare_quiz();
        $service = new release_request_service();
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $response = $this->run_race($quiz, [
            'operation' => $grantfirst ? 'reject' : 'grant', 'actorid' => $teacher->id,
            'studentid' => $student->id, 'requestid' => $request->id,
        ], static function () use ($grantfirst, $quiz, $student, $teacher, $service, $request): void {
            if ($grantfirst) {
                preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id);
            } else {
                $service->reject($request->id, 'Identity not confirmed');
            }
        });
        $status = $service->read_status($request->id, $student->id);
        if ($grantfirst) {
            $this->assertSame(['error' => 'requestnotrevisable'], $response['result']);
            $this->assertSame(release_request::STATE_AUTHORIZED, $status->state);
            $this->assertNotNull($status->preauthorizationid);
        } else {
            $this->assertArrayHasKey('grantid', $response['result']);
            $this->assertSame(release_request::STATE_REJECTED, $status->state);
            $this->assertNull($status->preauthorizationid);
            $this->assertSame('Identity not confirmed', $status->rejectionreason);
        }
    }

    /**
     * Management operations recheck authority after actually waiting for the quiz lock.
     *
     * @dataProvider authority_provider
     * @param string $operation Management operation.
     * @param bool $withdraw Whether management authority is withdrawn during the wait.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('authority_provider')]
    public function test_management_authority_is_rechecked_after_wait(string $operation, bool $withdraw): void {
        global $DB;

        [$quiz, $student, $teacher] = $this->prepare_quiz();
        $service = new release_request_service();
        $grant = $operation === 'revoke'
            ? preauthorization_manager::grant_users($quiz->id, [$student->id], $teacher->id)[$student->id] : null;
        $request = $service->ensure_pending($quiz->id, $student->id, 1);
        $response = $this->run_race($quiz, [
            'operation' => $operation, 'actorid' => $teacher->id, 'studentid' => $student->id,
            'grantid' => $grant ? $grant->id : null,
        ], static function () use ($quiz): void {
            quiz_lock::execute($quiz->id, static function (): void {
            });
        }, static function () use ($withdraw, $quiz, $DB): void {
            if ($withdraw) {
                $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
                assign_capability('mod/quiz:manage', CAP_PROHIBIT, $roleid, \context_module::instance($quiz->cmid)->id, true);
            }
        });
        if ($withdraw) {
            $this->assertSame(['error' => 'nopermissions'], $response['result']);
            $this->assertEmpty($response['events']);
            $this->assertSame(
                $grant ? release_request::STATE_AUTHORIZED : release_request::STATE_PENDING,
                $service->get($request->id)->state,
            );
            $this->assertEquals($grant, preauthorization_manager::find_for_student($quiz->id, $student->id));
        } else {
            $this->assertArrayNotHasKey('error', $response['result']);
            $this->assertSame(
                $grant ? release_request::STATE_EXPIRED : release_request::STATE_AUTHORIZED,
                $service->get($request->id)->state,
            );
        }
    }

    /**
     * Exercise both orders of each concurrent transition.
     *
     * @return array Commit order scenarios.
     */
    public static function first_operation_provider(): array {
        return ['first operation wins' => [true], 'competing operation wins' => [false]];
    }

    /**
     * Exercise both management operations with retained and withdrawn authority.
     *
     * @return array Authority scenarios.
     */
    public static function authority_provider(): array {
        return [['grant', true], ['grant', false], ['revoke', true], ['revoke', false]];
    }

    /**
     * Create committed quiz fixtures for independent PostgreSQL connections.
     *
     * @return array Quiz, student and teacher.
     */
    private function prepare_quiz(): array {
        global $DB;

        $this->resetAfterTest();
        if (!function_exists('proc_open') || $DB->get_dbfamily() !== 'postgres') {
            $this->markTestSkipped('This test requires processes and PostgreSQL lock monitoring.');
        }
        $this->preventResetByRollback();
        $this->mock_clock_with_frozen(1_800_000_000);
        $this->setAdminUser();
        $generator = self::getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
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

    /**
     * Hold the first operation's transaction until the worker really waits for its lock.
     *
     * @param \stdClass $quiz Quiz.
     * @param array $params Worker operation parameters.
     * @param callable $first First public operation inside the outer transaction.
     * @param callable|null $beforecommit Optional authority change while the worker waits.
     * @return array Worker's public result and audited events.
     */
    private function run_race(\stdClass $quiz, array $params, callable $first, ?callable $beforecommit = null): array {
        global $CFG, $DB;

        $bootstrap = <<<'PHP'
        $autoload = $argv[1] . '/vendor/autoload.php';
        if (!file_exists($autoload)) {
            $autoload = dirname($argv[1]) . '/vendor/autoload.php';
        }
        require($autoload);
        define('PHPUNIT_UTIL', true);
        require($argv[1] . '/lib/phpunit/bootstrap.php');
        require($argv[1] . '/mod/quiz/accessrule/presencial/tests/fixtures/preauthorization_worker.php');
        PHP;
        $process = proc_open(
            [PHP_BINARY, '-d', 'max_input_vars=5000', '-r', $bootstrap, $CFG->dirroot],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $this->assertIsResource($process);
        $transaction = null;
        $trackingcomplete = false;
        try {
            stream_set_timeout($pipes[1], 30);
            stream_set_timeout($pipes[2], 30);
            $transaction = $DB->start_delegated_transaction();
            $first();
            $params += ['quizid' => (int) $quiz->id, 'cmid' => (int) $quiz->cmid];
            fwrite($pipes[0], json_encode($params, JSON_THROW_ON_ERROR) . "\n");
            fflush($pipes[0]);
            $connection = $this->read_response($pipes);
            $deadline = microtime(true) + 10;
            do {
                // Observe PostgreSQL only to synchronize public operations, never to assert their implementation.
                $waiting = $DB->get_field_sql(
                    'SELECT 1 WHERE pg_backend_pid() = ANY(pg_blocking_pids(:connectionid))',
                    ['connectionid' => $connection['connectionid']],
                );
                if ($waiting) {
                    break;
                }
                usleep(10000);
            } while (microtime(true) < $deadline);
            $this->assertNotFalse($waiting, 'The competing operation must actually wait for the quiz lock.');
            if ($beforecommit) {
                $beforecommit();
            }
            $transaction->allow_commit();
            $transaction = null;
            $response = $this->read_response($pipes);
            foreach ($response['modifiedtables'] as $table) {
                \phpunit_util::$tableupdated[$table] = true;
            }
            $trackingcomplete = true;
            $this->assertSame('', stream_get_contents($pipes[2]));
            return $response;
        } finally {
            if ($transaction) {
                try {
                    $transaction->rollback(new \Exception('Concurrent preauthorization test cleanup.'));
                } catch (\Exception $ignored) {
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
            if (!$trackingcomplete) {
                foreach ($DB->get_tables() as $table) {
                    \phpunit_util::$tableupdated[$table] = true;
                }
            }
        }
    }

    /**
     * Read a worker response with diagnostics on timeout or process failure.
     *
     * @param array $pipes Worker pipes.
     * @return array Decoded response.
     */
    private function read_response(array $pipes): array {
        $line = fgets($pipes[1]);
        if ($line === false) {
            stream_set_blocking($pipes[2], false);
            $this->fail('Missing worker response. STDERR: ' . stream_get_contents($pipes[2]));
        }
        return json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    }
}
