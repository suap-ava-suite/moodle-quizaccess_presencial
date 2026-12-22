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
 * Permanent quiz incidents history page for Professors (mod/quiz:manage).
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_presencial\local\incident_service;

require_once(__DIR__ . '/../../../../config.php');

$cmid = required_param('cmid', PARAM_INT);
$page = max(0, optional_param('page', 0, PARAM_INT));
$search = trim(optional_param('search', '', PARAM_TEXT));
$action = optional_param('action', '', PARAM_ALPHA);
if (!in_array($action, ['', incident_service::ACTION_RECORD, incident_service::ACTION_FINISH], true)) {
    $action = '';
}
$pagesize = 20;

$cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
$context = context_module::instance($cm->id);

$baseurl = new moodle_url('/mod/quiz/accessrule/presencial/incidents.php', ['cmid' => $cm->id]);
$filterparams = ['cmid' => $cm->id];
if ($search !== '') {
    $filterparams['search'] = $search;
}
if ($action !== '') {
    $filterparams['action'] = $action;
}
$currenturl = new moodle_url('/mod/quiz/accessrule/presencial/incidents.php', $filterparams);

$PAGE->set_url($currenturl);
$PAGE->set_cacheable(false);
require_login($course, false, $cm);
require_capability('mod/quiz:manage', $context);

$PAGE->set_cm($cm, $course);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('incidentspage', 'quizaccess_presencial'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => context_course::instance($course->id)]));
$PAGE->navbar->add(get_string('incidentspage', 'quizaccess_presencial'));

$service = new incident_service();
$result = $service->list_for_quiz($cm->id, $page, $pagesize, $search, $action);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('incidentspage', 'quizaccess_presencial'));

echo html_writer::start_tag('form', [
    'method' => 'get',
    'action' => $baseurl->out_omit_querystring(),
    'class' => 'presencial-incidents-filter mb-3',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'cmid', 'value' => $cm->id]);

echo html_writer::start_div('presencial-incidents-filter-field');
echo html_writer::tag('label', get_string('incidentsfilterstudent', 'quizaccess_presencial'), [
    'for' => 'presencial-incidents-search',
]);
echo html_writer::empty_tag('input', [
    'type' => 'search',
    'id' => 'presencial-incidents-search',
    'name' => 'search',
    'value' => $search,
    'class' => 'form-control',
    'placeholder' => get_string('panelsearchplaceholder', 'quizaccess_presencial'),
]);
echo html_writer::end_div();

echo html_writer::start_div('presencial-incidents-filter-field');
echo html_writer::tag('label', get_string('incidentsfilteraction', 'quizaccess_presencial'), [
    'for' => 'presencial-incidents-action',
]);
$options = [
    '' => get_string('incidentsactionall', 'quizaccess_presencial'),
    incident_service::ACTION_RECORD => get_string('incidentaction_record', 'quizaccess_presencial'),
    incident_service::ACTION_FINISH => get_string('incidentaction_finish', 'quizaccess_presencial'),
];
echo html_writer::select($options, 'action', $action, false, [
    'id' => 'presencial-incidents-action',
    'class' => 'custom-select form-select',
]);
echo html_writer::end_div();

echo html_writer::start_div('presencial-incidents-filter-actions');
echo html_writer::tag('button', get_string('filter'), [
    'type' => 'submit',
    'class' => 'btn btn-primary',
]);
if ($search !== '' || $action !== '') {
    echo html_writer::link($baseurl, get_string('reset'), ['class' => 'btn btn-secondary']);
}
echo html_writer::end_div();
echo html_writer::end_tag('form');

if (!$result['total']) {
    echo html_writer::tag('p', get_string('incidentsempty', 'quizaccess_presencial'));
} else {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable table-bordered w-100 presencial-incidents-table';
    $table->head = [
        get_string('queuestudent', 'quizaccess_presencial'),
        get_string('incidentattemptnumber', 'quizaccess_presencial'),
        get_string('incidentrecordedat', 'quizaccess_presencial'),
        get_string('incidentresponsible', 'quizaccess_presencial'),
        get_string('incidentaction', 'quizaccess_presencial'),
        get_string('incidentdescription', 'quizaccess_presencial'),
    ];
    foreach ($result['items'] as $item) {
        $studentcell = html_writer::tag('div', s($item['studentname']), ['class' => 'font-weight-bold fw-bold']);
        foreach ($item['studentidentity'] as $field) {
            $studentcell .= html_writer::tag(
                'div',
                s($field['label']) . ': ' . s($field['value']),
                ['class' => 'small text-muted'],
            );
        }
        $actionclass = $item['action'] === incident_service::ACTION_FINISH
            ? 'badge badge-danger bg-danger text-white'
            : 'badge badge-secondary bg-secondary text-white';
        $actionbadge = html_writer::tag(
            'span',
            get_string('incidentaction_' . $item['action'], 'quizaccess_presencial'),
            ['class' => $actionclass],
        );
        $table->data[] = [
            $studentcell,
            $item['attemptnumber'],
            s($item['timecreatedformatted']),
            s($item['authorname']),
            $actionbadge,
            html_writer::tag('div', s($item['description']), ['class' => 'presencial-incident-description']),
        ];
    }
    echo html_writer::div(html_writer::table($table), 'table-responsive');
    echo $OUTPUT->paging_bar($result['total'], $page, $pagesize, $currenturl);
}

echo $OUTPUT->footer();
