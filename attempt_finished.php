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
 * Neutral confirmation page shown to a student whose attempt has been finished.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_quiz\quiz_attempt;

require_once(__DIR__ . '/../../../../config.php');

require_login(null, false);
$attemptid = required_param('attemptid', PARAM_INT);
$attempt = $DB->get_record('quiz_attempts', [
    'id' => $attemptid,
    'userid' => (int) $USER->id,
    'preview' => 0,
], 'id, quiz, userid, state', MUST_EXIST);

$cm = get_coursemodule_from_instance('quiz', $attempt->quiz, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$quiz = $DB->get_record('quiz', ['id' => $attempt->quiz], '*', MUST_EXIST);

require_login($course, false, $cm);

if (in_array($attempt->state, [quiz_attempt::IN_PROGRESS, quiz_attempt::OVERDUE], true)) {
    redirect(new moodle_url('/mod/quiz/attempt.php', ['attempt' => $attempt->id, 'cmid' => $cm->id]));
}

$context = context_module::instance($cm->id);
$url = new moodle_url('/mod/quiz/accessrule/presencial/attempt_finished.php', ['attemptid' => $attempt->id]);
$quizurl = new moodle_url('/mod/quiz/view.php', ['id' => $cm->id]);

$PAGE->set_url($url);
$PAGE->set_cm($cm, $course);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_cacheable(false);
$PAGE->set_title(get_string('attemptclosedtitle', 'quizaccess_presencial'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => context_course::instance($course->id)]));
$PAGE->navbar->add(get_string('attemptclosedtitle', 'quizaccess_presencial'));

echo $OUTPUT->header();
echo $OUTPUT->heading(format_string($quiz->name, true, ['context' => $context]), 2);
echo html_writer::div(
    get_string('attemptclosedmessage', 'quizaccess_presencial'),
    'alert alert-info',
    ['role' => 'status'],
);
echo html_writer::div(
    html_writer::link($quizurl, get_string('backtoquiz', 'quizaccess_presencial'), ['class' => 'btn btn-primary']),
    'mt-3',
);
echo $OUTPUT->footer();
