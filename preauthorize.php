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
 * Manage individual student preauthorizations for a quiz.
 *
 * @package quizaccess_presencial
 * @copyright 2026 SUAP AVA Suite
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_presencial\form\preauthorization;
use quizaccess_presencial\local\preauthorization_manager;

require_once(__DIR__ . '/../../../../config.php');

$cmid = required_param('cmid', PARAM_INT);
$cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/quiz:manage', $context);
$url = new moodle_url('/mod/quiz/accessrule/presencial/preauthorize.php', ['cmid' => $cmid]);
$PAGE->set_url($url);
$PAGE->set_cm($cm, $course);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_cacheable(false);
$PAGE->set_title(get_string('preauthorizedstudents', 'quizaccess_presencial'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->navbar->add(get_string('preauthorizedstudents', 'quizaccess_presencial'));

$submitted = data_submitted();
if ($submitted && !empty($submitted->revoke)) {
    require_sesskey();
    preauthorization_manager::revoke((int) $cm->instance, clean_param($submitted->revoke, PARAM_INT), (int) $USER->id);
    redirect($url, get_string('preauthorizationrevoked', 'quizaccess_presencial'));
}
$form = new preauthorization($url, ['context' => $context]);
if ($data = $form->get_data()) {
    require_sesskey();
    preauthorization_manager::grant_users((int) $cm->instance, $data->students, (int) $USER->id);
    redirect($url, get_string('preauthorizationgranted', 'quizaccess_presencial'));
}

$grants = [];
foreach (preauthorization_manager::list_current((int) $cm->instance) as $grant) {
    $student = \core_user::get_user($grant->userid, '*', MUST_EXIST);
    $grants[] = ['id' => $grant->id, 'name' => fullname($student)];
}
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('preauthorizedstudents', 'quizaccess_presencial'));
echo $OUTPUT->render_from_template('quizaccess_presencial/preauthorizations', [
    'grants' => $grants, 'url' => $url->out(false), 'sesskey' => sesskey(), 'cmid' => $cmid,
]);
$form->display();
echo $OUTPUT->footer();
