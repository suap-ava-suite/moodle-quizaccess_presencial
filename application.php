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
 * Protected standalone three-column Application panel for one quiz.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_presencial\local\application_panel;
use quizaccess_presencial\local\release_request_service;
use quizaccess_presencial\output\quiz_availability;

require_once(__DIR__ . '/../../../../config.php');

require_login(null, false);
$cmid = required_param('cmid', PARAM_INT);
$page = max(0, optional_param('page', 0, PARAM_INT));
$url = new moodle_url('/mod/quiz/accessrule/presencial/application.php', ['cmid' => $cmid]);
$listurl = new moodle_url('/mod/quiz/accessrule/presencial/applications.php');
$PAGE->set_url($url);
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$PAGE->set_cacheable(false);
$PAGE->set_title(get_string('applicationpanel', 'quizaccess_presencial'));
$PAGE->set_heading(get_string('applicationpanel', 'quizaccess_presencial'));

$panel = application_panel::get_state($cmid, $page);
$application = $panel['application'];
$error = null;
$submittedid = 0;
$submittedreason = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_sesskey();
    $submittedid = required_param('requestid', PARAM_INT);
    $decision = required_param('decision', PARAM_ALPHA);
    $submittedreason = optional_param('reason', '', PARAM_RAW);
    $service = new release_request_service();
    if ($service->get($submittedid)->quizid !== (int) $application['quizid']) {
        throw new moodle_exception('requestnotfound', 'quizaccess_presencial');
    }
    try {
        if ($decision === 'authorize') {
            $service->authorize($submittedid);
        } else if ($decision === 'reject') {
            $service->reject($submittedid, $submittedreason);
        } else {
            throw new invalid_parameter_exception('Unknown decision.');
        }
        redirect(new moodle_url($url, ['page' => $page]));
    } catch (moodle_exception $exception) {
        if (!in_array($exception->errorcode, ['rejectionreasonrequired', 'requestnotrevisable'], true)) {
            throw $exception;
        }
        $error = $exception->getMessage();
        $panel = application_panel::get_state($cmid, $page);
        $application = $panel['application'];
    }
}

$PAGE->navbar->add(get_string('myapplications', 'quizaccess_presencial'), $listurl);
$PAGE->navbar->add(get_string('applicationpanel', 'quizaccess_presencial'));

if (!empty($application['canoperate'])) {
    $strings = [
        'attemptnumber' => get_string('attemptnumber', 'quizaccess_presencial', '{$a}'),
        'attemptstarted' => get_string('attemptstarted', 'quizaccess_presencial'),
        'attemptfinished' => get_string('attemptfinished', 'quizaccess_presencial'),
        'attemptduration' => get_string('attemptduration', 'quizaccess_presencial'),
        'attemptpreauthorized' => get_string('attemptpreauthorized', 'quizaccess_presencial'),
        'attemptfinishedbyincident' => get_string('attemptfinishedbyincident', 'quizaccess_presencial'),
        'attemptstate_inprogress' => get_string('attemptstate_inprogress', 'quizaccess_presencial'),
        'attemptstate_overdue' => get_string('attemptstate_overdue', 'quizaccess_presencial'),
        'attemptstate_finished' => get_string('attemptstate_finished', 'quizaccess_presencial'),
        'attemptstate_abandoned' => get_string('attemptstate_abandoned', 'quizaccess_presencial'),
        'queuerequested' => get_string('queuerequested', 'quizaccess_presencial'),
        'queueexpiresat' => get_string('queueexpiresat', 'quizaccess_presencial'),
        'queuestatepending' => get_string('queuestatepending', 'quizaccess_presencial'),
        'queuestateauthorized' => get_string('queuestateauthorized', 'quizaccess_presencial'),
        'queuestaterejected' => get_string('queuestaterejected', 'quizaccess_presencial'),
        'queueauthorize' => get_string('queueauthorize', 'quizaccess_presencial'),
        'queuereject' => get_string('queuereject', 'quizaccess_presencial'),
        'queuerejectconfirm' => get_string('queuerejectconfirm', 'quizaccess_presencial'),
        'rejectionreason' => get_string('rejectionreason', 'quizaccess_presencial'),
        'incidentrecord' => get_string('incidentrecord', 'quizaccess_presencial'),
        'incidentcount' => get_string('incidentcount', 'quizaccess_presencial', '{$a}'),
        'incidentdescriptionrequired' => get_string('incidentdescriptionrequired', 'quizaccess_presencial'),
        'incidenthistoryempty' => get_string('incidenthistoryempty', 'quizaccess_presencial'),
        'incidentaction_record' => get_string('incidentaction_record', 'quizaccess_presencial'),
        'incidentaction_finish' => get_string('incidentaction_finish', 'quizaccess_presencial'),
    ];
    $initialpayload = [
        'now' => $panel['now'],
        'requestedtotal' => (int) $panel['requested']['total'],
        'requested' => $panel['requested']['items'],
        'authorized' => $panel['authorized'],
        'rejected' => $panel['rejected'],
        'inprogress' => $panel['inprogress'],
        'completed' => $panel['completed'],
    ];
    $PAGE->requires->js_call_amd('quizaccess_presencial/application_panel', 'init', [$cmid, $page]);
}

echo $OUTPUT->header();
echo html_writer::tag('p', format_string(
    $application['coursename'],
    true,
    ['context' => context_course::instance($application['courseid'])],
));
echo $OUTPUT->heading(format_string(
    $application['quizname'],
    true,
    ['context' => context_module::instance($cmid)],
), 2);
echo html_writer::tag('p', get_string('applicationperiod', 'quizaccess_presencial', (object) [
    'start' => quiz_availability::format_opening((int) $application['timeopen']),
    'end' => quiz_availability::format_closing((int) $application['timeclose']),
]));

if (!$application['canoperate']) {
    echo html_writer::tag('p', get_string('applicationnotstarted', 'quizaccess_presencial'));
} else {
    if ($error !== null) {
        echo $OUTPUT->notification($error, 'notifyproblem');
    }

    $buildsearch = static function (string $fullname, array $identity): string {
        $parts = [$fullname];
        foreach ($identity as $field) {
            $parts[] = $field['value'];
        }
        return core_text::strtolower(implode(' ', $parts));
    };

    $formatrequestcard = static function (array $item, bool $hideauthorize) use (
        $url,
        $cmid,
        $page,
        $submittedid,
        $submittedreason,
        $error,
        $buildsearch
    ): array {
        $showstatebadge = $item['state'] === 'rejected';
        $reason = $submittedid === $item['id'] ? $submittedreason : $item['rejectionreason'];
        return [
            'id' => $item['id'],
            'requestid' => $item['id'],
            'actionurl' => $url->out(false),
            'cmid' => $cmid,
            'page' => $page,
            'sesskey' => sesskey(),
            'reason' => $reason,
            'showreason' => $error !== null && $submittedid === $item['id'],
            'hideauthorize' => $hideauthorize,
            'fullname' => $item['fullname'],
            'pictureurl' => $item['pictureurl'],
            'identity' => $item['identity'],
            'showstatebadge' => $showstatebadge,
            'statelabel' => $showstatebadge ? get_string('queuestate' . $item['state'], 'quizaccess_presencial') : '',
            'stateclass' => $showstatebadge ? 'badge-danger bg-danger text-white' : '',
            'timecreatedformatted' => $item['timecreatedformatted'],
            'expiresatformatted' => $item['expiresatformatted'] ?? '',
            'searchtext' => $buildsearch($item['fullname'], $item['identity']),
        ];
    };

    $requestedcards = array_map(
        static fn(array $item): array => $formatrequestcard($item, false),
        $panel['requested']['items'],
    );
    $authorizedcards = array_map(
        static fn(array $item): array => $formatrequestcard($item, true),
        $panel['authorized'],
    );
    $rejectedcards = array_map(
        static fn(array $item): array => $formatrequestcard($item, false),
        $panel['rejected'],
    );

    $formatattempt = static function (array $card, bool $isinprogress) use ($buildsearch): array {
        $showstatebadge = ($isinprogress && $card['state'] === 'overdue') ||
            (!$isinprogress && $card['state'] === 'abandoned' && empty($card['finishedbyincident']));
        $statelabel = $showstatebadge ? get_string('attemptstate_' . $card['state'], 'quizaccess_presencial') : '';
        $stateclass = $card['state'] === 'overdue'
            ? 'badge-warning bg-warning text-dark'
            : 'badge-secondary bg-secondary text-white';
        return [
            'attemptid' => $card['attemptid'],
            'attemptnumberlabel' => get_string('attemptnumber', 'quizaccess_presencial', $card['attemptnumber']),
            'fullname' => $card['fullname'],
            'pictureurl' => $card['pictureurl'],
            'identity' => $card['identity'],
            'showstatebadge' => $showstatebadge,
            'statelabel' => $statelabel,
            'stateclass' => $stateclass,
            'timestart' => $card['timestart'],
            'timestartformatted' => $card['timestartformatted'],
            'timefinishformatted' => $card['timefinishformatted'],
            'durationformatted' => $card['durationformatted'],
            'preauthorized' => !empty($card['preauthorized']),
            'finishedbyincident' => !empty($card['finishedbyincident']),
            'hasincidents' => $card['incidentcount'] > 0,
            'incidentcountlabel' => get_string('incidentcount', 'quizaccess_presencial', $card['incidentcount']),
            'searchtext' => $buildsearch($card['fullname'], $card['identity']),
        ];
    };

    $inprogresscards = array_map(
        static fn(array $card): array => $formatattempt($card, true),
        $panel['inprogress'],
    );
    $completedcards = array_map(
        static fn(array $card): array => $formatattempt($card, false),
        $panel['completed'],
    );

    $pagingbar = $panel['requested']['total'] > 20
        ? $OUTPUT->paging_bar($panel['requested']['total'], $page, 20, $url)
        : '';

    echo $OUTPUT->render_from_template('quizaccess_presencial/application_panel', [
        'cmid' => $cmid,
        'page' => $page,
        'actionurl' => $url->out(false),
        'sesskey' => sesskey(),
        'now' => $panel['now'],
        'initialstatejson' => json_encode($initialpayload, JSON_THROW_ON_ERROR),
        'stringsjson' => json_encode($strings, JSON_THROW_ON_ERROR),
        'requestedtotal' => (int) $panel['requested']['total'],
        'requestedcount' => count($requestedcards),
        'authorizedcount' => count($authorizedcards),
        'inprogresscount' => count($inprogresscards),
        'completedcount' => count($completedcards) + count($rejectedcards),
        'hasrequested' => !empty($requestedcards),
        'hasauthorized' => !empty($authorizedcards),
        'hasinprogress' => !empty($inprogresscards),
        'hascompleted' => !empty($completedcards) || !empty($rejectedcards),
        'requested' => $requestedcards,
        'authorized' => $authorizedcards,
        'rejected' => $rejectedcards,
        'inprogress' => $inprogresscards,
        'completed' => $completedcards,
        'pagingbar' => $pagingbar,
    ]);
}

echo $OUTPUT->footer();
