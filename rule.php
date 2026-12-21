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

use mod_quiz\local\access_rule_base;
use mod_quiz\form\preflight_check_form;
use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use quizaccess_presencial\event\configuration_updated;
use quizaccess_presencial\local\delegation_manager;
use quizaccess_presencial\local\invitation;
use quizaccess_presencial\local\quiz_lock;
use quizaccess_presencial\local\attempt_start_controller;
use quizaccess_presencial\local\preauthorization_manager;
use quizaccess_presencial\local\release_request;
use quizaccess_presencial\local\release_request_service;

/**
 * Presencial quiz access rule.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizaccess_presencial extends access_rule_base {
    /**
     * Require the Quiz preflight boundary before any new attempt can be created.
     *
     * This hook is read-only: no request is created while Moodle renders pages or
     * probes access. Existing attempts always bypass the release workflow.
     *
     * @param int|null $attemptid Existing attempt id, if resuming.
     * @return bool Whether Moodle must run the preflight boundary.
     */
    public function is_preflight_check_required($attemptid): bool {
        if ($attemptid || $this->quizobj->is_preview_user() || !empty($GLOBALS['QUIZACCESS_PRESENCIAL_REQUEST_FLOW'])) {
            return false;
        }
        // The view page's normal button is redirected by our JS enhancement. The
        // core startattempt and external API boundaries still require preflight.
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        if (substr($script, -strlen('/mod/quiz/view.php')) === '/mod/quiz/view.php') {
            return false;
        }
        return true;
    }

    /**
     * Create or reuse the pending request after Moodle's native access checks.
     * Web requests are sent to the waiting page. External calls are rejected before
     * core creates a quiz_attempt, while recording the same idempotent request.
     *
     * @param int|null $attemptid Existing attempt id, if resuming.
     */
    public function notify_preflight_check_passed($attemptid): void {
        global $USER;
        if ($attemptid || $this->quizobj->is_preview_user() || !empty($GLOBALS['QUIZACCESS_PRESENCIAL_REQUEST_FLOW'])) {
            return;
        }

        $service = new release_request_service();
        $attemptnumber = $service->next_attempt_number((int) $this->quiz->id, (int) $USER->id);
        try {
            $request = $service->ensure_pending(
                (int) $this->quiz->id,
                (int) $USER->id,
                $attemptnumber,
            );
        } catch (\moodle_exception $exception) {
            if ($exception->errorcode !== 'requestattemptalreadyexists') {
                throw $exception;
            }
            $attempt = $service->find_attempt((int) $this->quiz->id, (int) $USER->id, $attemptnumber);
            if ($attempt) {
                redirect($this->quizobj->attempt_url($attempt->id));
            }
            throw $exception;
        }

        if (defined('WS_SERVER') && WS_SERVER) {
            throw new \moodle_exception('requestpending', 'quizaccess_presencial', $this->quizobj->view_url());
        }
        if ($request->preauthorizationid && $request->state === release_request::STATE_AUTHORIZED) {
            $attempt = $service->start_authorized_attempt($request->id);
            if ($attempt) {
                redirect($this->quizobj->attempt_url($attempt->id));
            }
        }
        redirect(new \moodle_url('/mod/quiz/accessrule/presencial/wait.php', ['requestid' => $request->id]));
    }

    /**
     * Monitor the active attempt page so the student is redirected promptly if an operator finishes it.
     *
     * @param \moodle_page $page Attempt or summary page.
     */
    public function setup_attempt_page($page): void {
        global $DB, $USER;

        if ($this->quizobj->is_preview_user() || isguestuser()) {
            return;
        }
        $attemptid = optional_param('attempt', 0, PARAM_INT);
        if ($attemptid <= 0 && $page->has_set_url()) {
            $attemptid = (int) $page->url->get_param('attempt');
        }
        if ($attemptid <= 0) {
            return;
        }
        $state = $DB->get_field('quiz_attempts', 'state', [
            'id' => $attemptid,
            'quiz' => (int) $this->quiz->id,
            'userid' => (int) $USER->id,
            'preview' => 0,
        ]);
        if (in_array($state, [quiz_attempt::IN_PROGRESS, quiz_attempt::OVERDUE], true)) {
            $page->requires->js_call_amd('quizaccess_presencial/attempt_monitor', 'init', [$attemptid]);
        }
    }

    /**
     * Explain the pending release process and enhance Moodle's relevant pages.
     *
     * @return string Student-facing explanation.
     */
    public function description(): string {
        global $PAGE, $USER;
        if ($this->quizobj->is_preview_user()) {
            return '';
        }
        $preauthorized = (bool) preauthorization_manager::find_for_student((int) $this->quiz->id, (int) $USER->id);
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        if (substr($script, -strlen('/mod/quiz/view.php')) === '/mod/quiz/view.php') {
            if (!isguestuser()) {
                $PAGE->requires->js_call_amd(
                    'quizaccess_presencial/start_request',
                    'init',
                    [(new \moodle_url('/mod/quiz/accessrule/presencial/request.php', [
                        'cmid' => $this->quizobj->get_cmid(),
                        'sesskey' => sesskey(),
                    ]))->out(false),
                        $preauthorized,
                    ],
                );
            }
        }
        if ($preauthorized) {
            return get_string('preauthorizeddescription', 'quizaccess_presencial');
        }
        return get_string('requestdescription', 'quizaccess_presencial');
    }

    /**
     * Let Moodle run an empty/valid preflight form through its standard callback.
     *
     * @param preflight_check_form $quizform The Moodle preflight form.
     * @param \MoodleQuickForm $mform The wrapped form instance.
     * @param int|null $attemptid Existing attempt id, if resuming.
     */
    public function add_preflight_check_form_fields(
        preflight_check_form $quizform,
        \MoodleQuickForm $mform,
        $attemptid,
    ): void {
        global $PAGE;
        if ($attemptid || $this->quizobj->is_preview_user()) {
            return;
        }
        // Core reaches this callback after login, sesskey and native access validation,
        // but before processing Cancel. Use our shared continuation so cancelling native
        // preflight also returns a preauthorized student to their authorized request.
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        if (
            empty($GLOBALS['QUIZACCESS_PRESENCIAL_REQUEST_FLOW']) &&
                !(defined('WS_SERVER') && WS_SERVER) &&
                ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' &&
                str_ends_with($script, '/mod/quiz/startattempt.php')
        ) {
            global $USER;
            $quizid = (int) $this->quiz->id;
            if (preauthorization_manager::find_for_student($quizid, (int) $USER->id)) {
                $service = new release_request_service();
                $request = $service->ensure_pending(
                    $quizid,
                    (int) $USER->id,
                    $service->next_attempt_number($quizid, (int) $USER->id)
                );
                if (
                    $request->preauthorizationid &&
                        $request->state === release_request::STATE_AUTHORIZED
                ) {
                    attempt_start_controller::run($request->id);
                    exit;
                }
            }
        }
        // Secure-window and native-preflight flows stay inside Moodle's route. Auto-submit
        // only when all native preflight fields are already valid/empty.
        $PAGE->requires->js_call_amd('quizaccess_presencial/start_request', 'continuePreflight');
    }

    /**
     * Create the rule when Presencial release is configured for the quiz.
     *
     * The rule is instantiated only when the quiz explicitly enables Presencial release.
     *
     * @param quiz_settings $quizobj Quiz settings.
     * @param int $timenow Current time.
     * @param bool $canignoretimelimits Whether the current user can ignore time limits.
     * @return self|null The active rule, or null when it does not apply.
     */
    public static function make(quiz_settings $quizobj, $timenow, $canignoretimelimits) {
        if (empty($quizobj->get_quiz()->presencial_enabled)) {
            return null;
        }

        return new self($quizobj, $timenow);
    }

    /**
     * Add the in-person release fields to the quiz settings form.
     *
     * @param \mod_quiz_mod_form $quizform Quiz settings form.
     * @param \MoodleQuickForm $mform Wrapped MoodleQuickForm.
     */
    public static function add_settings_form_fields(\mod_quiz_mod_form $quizform, \MoodleQuickForm $mform): void {
        if (!has_capability('mod/quiz:manage', $quizform->get_context())) {
            return;
        }

        $mform->addElement('header', 'presencialsettings', get_string('pluginname', 'quizaccess_presencial'));
        $mform->addElement('selectyesno', 'presencial_enabled', get_string('enable', 'quizaccess_presencial'));
        $mform->setDefault('presencial_enabled', 0);
        $mform->addHelpButton('presencial_enabled', 'enable', 'quizaccess_presencial');
    }

    /**
     * Save the in-person release settings or suspend the rule.
     *
     * @param \stdClass $quiz Quiz record and submitted settings.
     */
    public static function save_settings($quiz): void {
        $context = \context_module::instance($quiz->coursemodule);
        if (!has_capability('mod/quiz:manage', $context)) {
            return;
        }

        quiz_lock::execute($quiz->id, function () use ($quiz): void {
            self::save_locked_settings($quiz);
        });
    }

    /**
     * Save settings atomically with irreversible invitation transitions.
     *
     * @param \stdClass $quiz Quiz record and submitted settings.
     * @return void
     */
    private static function save_locked_settings(\stdClass $quiz): void {
        global $DB;

        $existing = $DB->get_record('quizaccess_presencial', ['quizid' => $quiz->id]) ?: null;
        $enabled = !empty($quiz->presencial_enabled);
        if (!$existing && !$enabled) {
            return;
        }
        $now = \core\di::get(\core\clock::class)->time();
        $previous = ['enabled' => (bool) ($existing->enabled ?? false)];
        $current = ['enabled' => $enabled];
        if ($previous !== $current) {
            $record = (object) [
                'quizid' => $quiz->id,
                'enabled' => (int) $enabled,
                'timemodified' => $now,
            ];
            if ($existing) {
                $record->id = $existing->id;
                $DB->update_record('quizaccess_presencial', $record);
            } else {
                $record->timecreated = $now;
                $DB->insert_record('quizaccess_presencial', $record);
            }
            self::trigger_configuration_event($quiz, $enabled ? 'enabled' : 'disabled', $previous, $current);
            delegation_manager::synchronize_configuration((int) $quiz->id, $existing);
        }

        // Reconcile even when only Moodle's native availability changed.
        invitation::synchronize_configuration($quiz->coursemodule);
        (new release_request_service())->synchronize_quiz_availability((int) $quiz->id);
    }

    /**
     * Remove settings when the quiz is deleted.
     *
     * @param \stdClass $quiz Quiz record.
     */
    public static function delete_settings($quiz): void {
        global $DB;
        quiz_lock::execute($quiz->id, function () use ($quiz, $DB): void {
            $DB->delete_records('quizaccess_presencial_incident', ['quizid' => $quiz->id]);
            $DB->delete_records('quizaccess_presencial_invite', ['quizid' => $quiz->id]);
            $DB->delete_records('quizaccess_presencial_delegation', ['quizid' => $quiz->id]);
            $DB->delete_records('quizaccess_presencial_req', ['quizid' => $quiz->id]);
            $DB->delete_records('quizaccess_presencial_preauth', ['quizid' => $quiz->id]);
            $DB->delete_records('quizaccess_presencial', ['quizid' => $quiz->id]);
        });
    }

    /**
     * Include this rule's fields when loading quiz settings.
     *
     * @param int $quizid Quiz identifier.
     * @return array SQL fields, joins, and parameters.
     */
    public static function get_settings_sql($quizid): array {
        return [
            'COALESCE(presencial.enabled, 0) AS presencial_enabled',
            'LEFT JOIN {quizaccess_presencial} presencial ON presencial.quizid = quiz.id',
            [],
        ];
    }

    /**
     * Trigger the Moodle event for a configuration transition.
     *
     * @param \stdClass $quiz Quiz record.
     * @param string $action Transition action.
     * @param array $previous Configuration state before the transition.
     * @param array $current Configuration state after the transition.
     */
    private static function trigger_configuration_event($quiz, string $action, array $previous, array $current): void {
        $event = configuration_updated::create([
            'context' => \context_module::instance($quiz->coursemodule),
            'objectid' => $quiz->id,
            'other' => ['action' => $action, 'previous' => $previous, 'current' => $current],
        ]);
        $event->trigger();
    }
}
