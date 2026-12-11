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

/**
 * Two-phase delegation migration test for a disposable Moodle installation.
 *
 * @package    quizaccess_presencial
 * @category   test
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// This standalone CLI script loads config.php from the explicitly supplied disposable site below.
// phpcs:ignore moodle.Files.MoodleInternal.MoodleInternalGlobalState
if (PHP_SAPI !== 'cli' || getenv('PRESENCIAL_DISPOSABLE_SITE') !== 'yes' || $argc !== 3) {
    throw new RuntimeException('Use only on a disposable site: legacy_delegations.php create|verify state-file');
}
$root = getenv('MOODLE_DIR');
if (!$root || !is_file($root . '/config.php')) {
    throw new RuntimeException('MOODLE_DIR must identify the disposable Moodle installation.');
}
define('CLI_SCRIPT', true);
require($root . '/config.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/presencial/rule.php');
require_once($CFG->dirroot . '/mod/quiz/lib.php');
require_once($CFG->libdir . '/testing/classes/frozen_clock.php');
\core\session\manager::set_user(get_admin());
$version = (int) get_config('quizaccess_presencial', 'version');
$statefile = $argv[2];
$clock = new frozen_clock(time());
\core\di::set(\core\clock::class, $clock);
$manager = \quizaccess_presencial\local\delegation_manager::class;
if ($argv[1] === 'create') {
    if ($version !== 2026112602 || file_exists($statefile)) {
        throw new RuntimeException('Expected version 2026112602 and a new state file.');
    }
    require_once($CFG->dirroot . '/lib/testing/generator/lib.php');
    $generator = new testing_data_generator();
    $course = $generator->create_course();
    $quiz = $generator->create_module('quiz', ['course' => $course->id]);
    $quiz->coursemodule = $quiz->cmid;
    $quiz->presencial_enabled = 1;
    $quiz->presencial_timeopen = $clock->time() - HOURSECS;
    $quiz->presencial_timeclose = $clock->time() + 120;
    \quizaccess_presencial::save_settings($quiz);
    $expired = $generator->create_user();
    $replaced = $generator->create_user();
    $revoked = $generator->create_user();
    $first = $manager::include_users($quiz->id, [$expired->id, $replaced->id, $revoked->id], $USER->id);
    $clock->bump(120);
    foreach ([$expired, $replaced, $revoked] as $user) {
        if ($manager::is_active_applicator($quiz->id, $user->id)) {
            throw new RuntimeException('The legacy grant should have expired.');
        }
    }
    $quiz->presencial_timeclose = $clock->time() + HOURSECS;
    \quizaccess_presencial::save_settings($quiz);
    $second = $manager::include_users($quiz->id, [$replaced->id, $revoked->id], $USER->id);
    $manager::revoke($quiz->id, $second[$revoked->id]->id, $USER->id);
    $quiz->presencial_enabled = 0;
    \quizaccess_presencial::save_settings($quiz);
    $closedquizzes = [];
    foreach (['unchanged', 'newopening'] as $scenario) {
        $closedquiz = $generator->create_module('quiz', ['course' => $course->id]);
        $closedquiz->coursemodule = $closedquiz->cmid;
        $closedquiz->presencial_enabled = 1;
        $closedquiz->presencial_timeopen = $clock->time() - HOURSECS;
        $closedquiz->presencial_timeclose = $clock->time() + 120;
        \quizaccess_presencial::save_settings($closedquiz);
        $closeduser = $generator->create_user();
        $grant = $manager::include_users($closedquiz->id, [$closeduser->id], $USER->id)[$closeduser->id];
        $clock->bump(120);
        if ($manager::is_active_applicator($closedquiz->id, $closeduser->id)) {
            throw new RuntimeException('The closed application should no longer authorize its applicator.');
        }
        if ($scenario === 'newopening') {
            // Changing only the opening must not restore an already expired legacy grant.
            $closedquiz->presencial_timeopen -= 60;
        }
        $closedquiz->presencial_enabled = 0;
        \quizaccess_presencial::save_settings($closedquiz);
        $closedquizzes[$scenario] = (object) ['quiz' => $closedquiz, 'delegation' => $grant];
    }
    // Imported grants may lack timestamps. Seed that legacy state, then verify through the public API.
    $undateduser = $generator->create_user();
    $undated = (object) ['quizid' => $quiz->id, 'userid' => $undateduser->id];
    $undatedprevious = $DB->insert_record('quizaccess_presencial_delegation', $undated);
    $undated->id = $DB->insert_record('quizaccess_presencial_delegation', $undated);
    umask(0077);
    file_put_contents($statefile, json_encode([
        'quiz' => $quiz,
        'expired' => $first[$expired->id],
        'replaced' => $second[$replaced->id],
        'superseded' => [$first[$replaced->id]->id, $first[$revoked->id]->id, $undatedprevious],
        'revoked' => $second[$revoked->id],
        'undated' => $undated,
        'closedquizzes' => $closedquizzes,
    ], JSON_THROW_ON_ERROR));
    echo "Legacy expired, superseded and revoked delegations created.\n";
} else if ($argv[1] === 'verify') {
    if ($version < 2026113000 || !is_file($statefile)) {
        throw new RuntimeException('Expected the updated plugin and the legacy state file.');
    }
    $state = json_decode(file_get_contents($statefile), false, 512, JSON_THROW_ON_ERROR);
    $quiz = $state->quiz;
    $team = $manager::list_current($quiz->id);
    $expectedids = [(int) $state->replaced->id, (int) $state->undated->id];
    $actualids = array_map('intval', array_keys($team));
    sort($expectedids);
    sort($actualids);
    if ($expectedids !== $actualids) {
        throw new RuntimeException('The upgrade did not preserve exactly the latest unrevoked grants.');
    }
    $quiz->presencial_enabled = 1;
    $quiz->timeopen = $clock->time() - HOURSECS;
    $quiz->timeclose = $clock->time() + HOURSECS;
    $quiz->instance = $quiz->id;
    $quiz->quizpassword = $quiz->password;
    quiz_update_instance($quiz, null);
    foreach ([$state->replaced, $state->undated] as $delegation) {
        if (!$manager::is_active_applicator($quiz->id, $delegation->userid)) {
            throw new RuntimeException('Reenabling should recover the migrated grant.');
        }
        $again = $manager::include_users($quiz->id, [$delegation->userid], $USER->id);
        if ($again[$delegation->userid]->id != $delegation->id) {
            throw new RuntimeException('Direct inclusion should reuse the migrated delegation.');
        }
    }
    foreach ([$state->revoked, $state->expired] as $delegation) {
        if ($manager::is_active_applicator($quiz->id, $delegation->userid)) {
            throw new RuntimeException('The upgrade restored a revoked grant or an expired grant from a replaced period.');
        }
    }
    foreach ([...$state->superseded, $state->revoked->id, $state->expired->id] as $id) {
        if ($manager::revoke($quiz->id, $id, $USER->id)) {
            throw new RuntimeException('A superseded or revoked historical grant was restored.');
        }
    }
    foreach ($state->closedquizzes as $scenario => $application) {
        $restored = $scenario === 'unchanged';
        $team = $manager::list_current($application->quiz->id);
        $ids = array_map('intval', array_keys($team));
        if ($ids !== ($restored ? [(int) $application->delegation->id] : [])) {
            throw new RuntimeException('Only an expired grant from the unchanged period should survive the upgrade.');
        }
        $application->quiz->presencial_enabled = 1;
        $application->quiz->timeopen = $clock->time() - HOURSECS;
        $application->quiz->timeclose = $clock->time() + HOURSECS;
        $application->quiz->instance = $application->quiz->id;
        $application->quiz->quizpassword = $application->quiz->password;
        quiz_update_instance($application->quiz, null);
        if ($manager::is_active_applicator($application->quiz->id, $application->delegation->userid) !== $restored) {
            throw new RuntimeException('Reopening should recover only the team preserved by the migration.');
        }
        if (!$restored) {
            $replacement = $manager::include_users(
                $application->quiz->id,
                [$application->delegation->userid],
                $USER->id,
            );
            if ($replacement[$application->delegation->userid]->id == $application->delegation->id) {
                throw new RuntimeException('Reincluding a retired legacy applicator must create a new grant.');
            }
        }
    }
    if (\core\task\manager::get_scheduled_task('quizaccess_presencial\\task\\expire_delegations')) {
        throw new RuntimeException('The obsolete delegation expiration task remains registered.');
    }
    unlink($statefile);
    echo "Migrated grants preserved; superseded and revoked history remains ended.\n";
} else {
    throw new RuntimeException('Expected create or verify.');
}
