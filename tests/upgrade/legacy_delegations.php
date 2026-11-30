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
    umask(0077);
    file_put_contents($statefile, json_encode([
        'quiz' => $quiz,
        'expired' => $first[$expired->id],
        'replaced' => $second[$replaced->id],
        'superseded' => [$first[$replaced->id]->id, $first[$revoked->id]->id],
        'revoked' => $second[$revoked->id],
    ], JSON_THROW_ON_ERROR));
    echo "Legacy expired, superseded and revoked delegations created.\n";
} else if ($argv[1] === 'verify') {
    if ($version < 2026113000 || !is_file($statefile)) {
        throw new RuntimeException('Expected the updated plugin and the legacy state file.');
    }
    $state = json_decode(file_get_contents($statefile), false, 512, JSON_THROW_ON_ERROR);
    $quiz = $state->quiz;
    $team = $manager::list_current($quiz->id);
    $expectedids = [(int) $state->expired->id, (int) $state->replaced->id];
    $actualids = array_map('intval', array_keys($team));
    sort($expectedids);
    sort($actualids);
    if ($expectedids !== $actualids) {
        throw new RuntimeException('The upgrade did not preserve exactly the latest unrevoked grants.');
    }
    $quiz->presencial_enabled = 1;
    $quiz->presencial_timeopen = $clock->time() - HOURSECS;
    $quiz->presencial_timeclose = $clock->time() + HOURSECS;
    \quizaccess_presencial::save_settings($quiz);
    foreach ([$state->expired, $state->replaced] as $delegation) {
        if (!$manager::is_active_applicator($quiz->id, $delegation->userid)) {
            throw new RuntimeException('Reenabling should recover the migrated grant.');
        }
        $again = $manager::include_users($quiz->id, [$delegation->userid], $USER->id);
        if ($again[$delegation->userid]->id != $delegation->id) {
            throw new RuntimeException('Direct inclusion should reuse the migrated delegation.');
        }
    }
    if ($manager::is_active_applicator($quiz->id, $state->revoked->userid)) {
        throw new RuntimeException('The upgrade restored an account whose latest grant was revoked.');
    }
    foreach ([...$state->superseded, $state->revoked->id] as $id) {
        if ($manager::revoke($quiz->id, $id, $USER->id)) {
            throw new RuntimeException('A superseded or revoked historical grant was restored.');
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
