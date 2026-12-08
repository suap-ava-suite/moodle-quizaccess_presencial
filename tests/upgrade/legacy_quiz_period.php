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
 * Verify removal of obsolete quiz release dates in a disposable Moodle site.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// This standalone CLI script loads config.php from the explicitly supplied disposable site below.
// phpcs:ignore moodle.Files.MoodleInternal.MoodleInternalGlobalState
if (PHP_SAPI !== 'cli' || getenv('PRESENCIAL_DISPOSABLE_SITE') !== 'yes' || $argc !== 3) {
    throw new RuntimeException('Use create or verify with a state file on a disposable site.');
}
$root = getenv('MOODLE_DIR');
if (!$root || !is_file($root . '/config.php')) {
    throw new RuntimeException('MOODLE_DIR must identify the disposable Moodle site.');
}
define('CLI_SCRIPT', true);
require($root . '/config.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/presencial/rule.php');
\core\session\manager::set_user(get_admin());
$version = (int) get_config('quizaccess_presencial', 'version');
$statefile = $argv[2];
if ($argv[1] === 'create') {
    if ($version !== 2026113000 || file_exists($statefile)) {
        throw new RuntimeException('Expected legacy version 2026113000 and a new state file.');
    }
    require_once($CFG->dirroot . '/lib/testing/generator/lib.php');
    $generator = new testing_data_generator();
    $course = $generator->create_course();
    $quiz = $generator->create_module('quiz', [
        'course' => $course->id, 'timeopen' => time() - HOURSECS, 'timeclose' => time() + DAYSECS,
    ]);
    $quiz->coursemodule = $quiz->cmid;
    $quiz->presencial_enabled = 1;
    $quiz->presencial_timeopen = time() - 60;
    $quiz->presencial_timeclose = time() + HOURSECS;
    \quizaccess_presencial::save_settings($quiz);
    umask(0077);
    file_put_contents($statefile, json_encode([
        'quizid' => $quiz->id, 'timeopen' => $quiz->timeopen, 'timeclose' => $quiz->timeclose,
    ], JSON_THROW_ON_ERROR));
    echo "Legacy release dates created with different native quiz dates.\n";
} else if ($argv[1] === 'verify') {
    if ($version < 2026120400 || !is_file($statefile)) {
        throw new RuntimeException('Expected the updated plugin and legacy state file.');
    }
    $state = json_decode(file_get_contents($statefile), false, 512, JSON_THROW_ON_ERROR);
    $quiz = \mod_quiz\quiz_settings::create($state->quizid)->get_quiz();
    if (!$quiz->presencial_enabled || $quiz->timeopen != $state->timeopen || $quiz->timeclose != $state->timeclose) {
        throw new RuntimeException('The update changed native quiz availability or enablement.');
    }
    $table = new xmldb_table('quizaccess_presencial');
    foreach (['timeopen', 'timeclose'] as $name) {
        if ($DB->get_manager()->field_exists($table, new xmldb_field($name))) {
            throw new RuntimeException('An obsolete configuration date remains after the update.');
        }
    }
    unlink($statefile);
    echo "Obsolete dates removed; native quiz availability and enablement preserved.\n";
} else {
    throw new RuntimeException('Expected create or verify.');
}
