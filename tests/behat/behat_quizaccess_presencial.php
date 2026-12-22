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
 * Behat steps for Liberação Presencial.
 *
 * @package    quizaccess_presencial
 * @category   test
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Behat loads step definitions before Moodle's config.php.
require_once(__DIR__ . '/../../../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;
use quizaccess_presencial\external\authorize_request as authorize_request_endpoint;

/**
 * Steps for application-team management, invitations, and release requests.
 */
class behat_quizaccess_presencial extends behat_base {
    /**
     * Remember the URL represented by the student's QR without a physical camera.
     *
     * @When I remember the authorization QR URL
     */
    public function remember_authorization_qr_url(): void {
        self::require_javascript_in_session($this->getSession());
        $script = "(() => { const img = document.querySelector('[data-region=\"request-qr-image\"]');" .
            "if (!img || !img.src.startsWith('data:image/svg+xml;base64,')) return '';" .
            "return new DOMParser().parseFromString(atob(img.src.split(',')[1]), 'image/svg+xml')" .
            ".querySelector('desc').textContent; })()";
        for ($i = 0; $i < 20; $i++) {
            $url = $this->evaluate_script($script);
            if ($url) {
                $this->previouslink = $url;
                return;
            }
            usleep(250000);
        }
        throw new ExpectationException('The authorization QR was not displayed.', $this->getSession());
    }

    /**
     * Open the remembered QR as the current operator.
     *
     * @When I open the remembered authorization QR URL
     */
    public function open_authorization_qr_url(): void {
        if (!$this->previouslink) {
            throw new ExpectationException('No authorization QR URL was remembered.', $this->getSession());
        }
        $this->getSession()->visit($this->previouslink);
    }

    /**
     * Follow the remembered QR URL as a link in Moodle content.
     *
     * @When I follow the remembered QR URL from Moodle content
     */
    public function follow_authorization_qr_from_moodle(): void {
        self::require_javascript_in_session($this->getSession());
        if (!$this->previouslink) {
            throw new ExpectationException('No authorization QR URL was remembered.', $this->getSession());
        }
        $url = json_encode($this->previouslink, JSON_THROW_ON_ERROR);
        $previousurl = $this->getSession()->getCurrentUrl();
        $this->execute_script("const link = document.createElement('a'); link.id = 'test-qr-link'; " .
            "link.href = {$url}; link.textContent = 'QR'; " .
            "link.style.cssText = 'position:fixed;top:10px;left:50px;z-index:99999;background:white'; " .
            "document.body.appendChild(link);");
        try {
            $this->getSession()->getPage()->find('css', '#test-qr-link')->click();
        } catch (\Exception $exception) {
            if (!str_contains($exception->getMessage(), get_string('qrinvalid', 'quizaccess_presencial'))) {
                throw $exception;
            }
        }
        $this->getSession()->wait(3000, "document.body.innerText.includes('The request was authorized')");
        $error = $this->getSession()->getPage()->find('css', '[data-rel="fatalerror"]');
        if ($error) {
            if (!str_contains($error->getText(), get_string('qrinvalid', 'quizaccess_presencial'))) {
                throw new ExpectationException('Unexpected error opening the QR link.', $this->getSession());
            }
            // Leave the expected error page before Moodle checks for unexpected exceptions.
            $this->getSession()->visit($previousurl);
        }
    }

    /** @var string|null A link observed in the browser, retained only by this test. */
    private ?string $previouslink = null;

    /**
     * Prepare valid delegations through the public domain operation.
     *
     * @Given application account :username is delegated to the quizzes in course :shortname
     * @param string $username Applicator username.
     * @param string $shortname Course short name.
     */
    public function the_account_is_delegated_to_course_quizzes(string $username, string $shortname): void {
        global $DB, $USER;

        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $courseid = $DB->get_field('course', 'id', ['shortname' => $shortname], MUST_EXIST);
        $quizzes = $DB->get_records('quiz', ['course' => $courseid], 'id ASC', 'id');
        $previoususer = $USER;
        try {
            \core\session\manager::set_user(get_admin());
            foreach ($quizzes as $quiz) {
                \quizaccess_presencial\local\delegation_manager::include_users($quiz->id, [$userid], $USER->id);
            }
        } finally {
            \core\session\manager::set_user($previoususer);
        }
    }

    /**
     * Reach an element with Tab or menu arrow keys, without calling focus() or clicking it.
     *
     * @When I reach :element :selectortype using only the keyboard
     * @param string $element Element identifier.
     * @param string $selectortype Moodle selector type.
     */
    public function i_reach_using_only_the_keyboard(string $element, string $selectortype): void {
        self::require_javascript_in_session($this->getSession());
        $node = $this->get_selected_node($selectortype, $element);
        $key = $node->getAttribute('role') === 'menuitem' ? behat_keys::ARROW_DOWN : behat_keys::TAB;
        $xpath = json_encode($node->getXpath());
        $script = "return document.activeElement === document.evaluate({$xpath}, document,
            null, XPathResult.FIRST_ORDERED_NODE_TYPE, null).singleNodeValue;";
        for ($attempt = 0; $attempt < 100; $attempt++) {
            if ($this->evaluate_script($script)) {
                return;
            }
            self::type_keys($this->getSession(), [$key]);
        }
        throw new ExpectationException("Cannot reach {$element} using the keyboard.", $this->getSession());
    }

    /**
     * Check the next Tab stop without wrapping around the page.
     *
     * @Then the next focused element should be :element :selectortype
     * @param string $element Element identifier.
     * @param string $selectortype Moodle selector type.
     */
    public function next_focused_element_should_be(string $element, string $selectortype): void {
        self::require_javascript_in_session($this->getSession());
        $node = $this->get_selected_node($selectortype, $element);
        $xpath = json_encode($node->getXpath());
        self::type_keys($this->getSession(), [behat_keys::TAB]);
        $script = "return document.activeElement === document.evaluate({$xpath}, document,
            null, XPathResult.FIRST_ORDERED_NODE_TYPE, null).singleNodeValue;";
        if (!$this->evaluate_script($script)) {
            throw new ExpectationException("Next focus is not {$element}.", $this->getSession());
        }
    }

    /**
     * Verify the native course and quiz routes still demand enrolment.
     *
     * @Then academic access to :quizname should still require enrolment
     * @param string $quizname Quiz name.
     */
    public function academic_access_should_still_require_enrolment(string $quizname): void {
        global $DB;

        $quiz = $DB->get_record('quiz', ['name' => $quizname], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, 0, false, MUST_EXIST);
        $previousurl = $this->getSession()->getCurrentUrl();
        $urls = [
            new moodle_url('/course/view.php', ['id' => $quiz->course]),
            new moodle_url('/mod/quiz/view.php', ['id' => $cm->id]),
        ];
        try {
            foreach ($urls as $url) {
                $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));
                $path = parse_url($this->getSession()->getCurrentUrl(), PHP_URL_PATH);
                if (
                    !str_ends_with($path, '/enrol/index.php') ||
                    !str_contains($this->getSession()->getPage()->getText(), get_string('enrolmentoptions', 'enrol'))
                ) {
                    throw new ExpectationException('Academic access must still require enrolment.', $this->getSession());
                }
            }
        } finally {
            $this->getSession()->visit($previousurl);
        }
    }

    /**
     * Suspend an account through Moodle without logging out the browser session.
     *
     * @When the application account :username is suspended
     * @param string $username Applicator username.
     */
    public function the_application_account_is_suspended(string $username): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/user/lib.php');
        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        user_update_user((object) ['id' => $userid, 'suspended' => 1]);
    }

    /**
     * Revoke through the public delegation boundary while the browser session remains open.
     *
     * @When the application delegation of :username for :quizname is revoked
     * @param string $username Applicator username.
     * @param string $quizname Quiz name.
     */
    public function the_application_delegation_is_revoked(string $username, string $quizname): void {
        global $DB, $USER;

        $quizid = $DB->get_field('quiz', 'id', ['name' => $quizname], MUST_EXIST);
        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $previoususer = $USER;
        try {
            \core\session\manager::set_user(get_admin());
            $delegations = \quizaccess_presencial\local\delegation_manager::list_current($quizid);
            foreach ($delegations as $delegation) {
                if ((int) $delegation->userid === (int) $userid) {
                    \quizaccess_presencial\local\delegation_manager::revoke($quizid, $delegation->id, $USER->id);
                    return;
                }
            }
            throw new coding_exception('The applicator must have a current delegation to revoke.');
        } finally {
            \core\session\manager::set_user($previoususer);
        }
    }

    /**
     * A direct application URL must deny access before revealing application metadata.
     *
     * @Then accessing the application panel for :quizname should be denied
     * @param string $quizname Quiz name.
     */
    public function application_panel_access_should_be_denied(string $quizname): void {
        global $DB;

        $quiz = $DB->get_record('quiz', ['name' => $quizname], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, 0, false, MUST_EXIST);
        $url = new moodle_url('/mod/quiz/accessrule/presencial/application.php', ['cmid' => $cm->id]);
        try {
            $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));
            $page = $this->getSession()->getPage();
            $error = $page->find('css', '[data-rel="fatalerror"]');
            if (
                !$error ||
                !str_contains($error->getText(), get_string('applicationaccessdenied', 'quizaccess_presencial')) ||
                str_contains($page->getText(), $quizname)
            ) {
                throw new ExpectationException('Expected access denial without application metadata.', $this->getSession());
            }
        } finally {
            // Leave the expected error page before Moodle's after-step exception check.
            $this->getSession()->visit($this->locate_path('/'));
        }
    }

    /**
     * Resolve the management page, which hosts the invitation, for the named quiz.
     *
     * @param string $type Page type.
     * @param string $identifier Quiz name.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        global $DB;

        $normalized = strtolower($type);
        $quiz = $DB->get_record('quiz', ['name' => $identifier], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, $quiz->course, false, MUST_EXIST);
        if ($normalized === 'invitation') {
            return new moodle_url('/mod/quiz/accessrule/presencial/manage.php', ['cmid' => $cm->id]);
        }
        if ($normalized === 'incidents') {
            return new moodle_url('/mod/quiz/accessrule/presencial/incidents.php', ['cmid' => $cm->id]);
        }
        throw new coding_exception('Unknown page type: ' . $type);
    }

    /**
     * Verifies that direct access to the application-team management page is denied.
     *
     * @When I try to open the application-team management page for :quizidnumber without permission
     * @param string $quizidnumber Quiz activity idnumber.
     */
    public function i_try_to_open_the_application_team_management_page_for_without_permission(string $quizidnumber): void {
        $this->assert_management_access_denied($quizidnumber, 'manage.php');
    }

    /**
     * Verify that direct access to the preauthorized students page is denied.
     *
     * @When I try to open the preauthorized students page for :quizidnumber without permission
     * @param string $quizidnumber Quiz activity idnumber.
     */
    public function open_preauthorized_students_without_permission(string $quizidnumber): void {
        $this->assert_management_access_denied($quizidnumber, 'preauthorize.php');
    }

    /**
     * Check direct access independently of menu visibility.
     *
     * @param string $quizidnumber Quiz activity idnumber.
     * @param string $page Management script name.
     */
    private function assert_management_access_denied(string $quizidnumber, string $page): void {
        $cm = $this->get_cm_by_activity_name('quiz', $quizidnumber);
        $url = new moodle_url('/mod/quiz/accessrule/presencial/' . $page, ['cmid' => $cm->id]);
        $previousurl = $this->getSession()->getCurrentUrl();
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));

        $error = $this->getSession()->getPage()->find('css', '[data-rel="fatalerror"]');
        if (!$error || !str_contains($error->getText(), 'Sorry, but you do not currently have permissions to do that')) {
            throw new \Exception('Direct access to the management page was not denied.');
        }

        // Leave the expected error page before Moodle's automatic exception check runs.
        $this->getSession()->visit($previousurl);
    }

    /**
     * Tries to include the account selected in the management form with a GET request.
     *
     * @When I request inclusion of the selected application accounts with GET
     */
    public function i_request_inclusion_of_the_selected_application_accounts_with_get(): void {
        $page = $this->getSession()->getPage();
        $form = null;
        $selectedaccount = null;
        // The management page also hosts the invitation form, so locate the form owning the account selector.
        foreach ($page->findAll('css', 'form[action*="manage.php"]') as $candidate) {
            $selectedaccount = $candidate->find('css', 'select[name^="applicators"]');
            if ($selectedaccount) {
                $form = $candidate;
                break;
            }
        }
        $sesskeyinput = $form ? $form->find('css', 'input[name="sesskey"]') : null;
        if (!$form || !$sesskeyinput || !$selectedaccount) {
            throw new \coding_exception('The management form must expose its selected account and session token.');
        }

        $params = [
            'addapplicators' => 1,
            'sesskey' => $sesskeyinput->getValue(),
        ];
        foreach ($selectedaccount->getValue() as $index => $userid) {
            $params['applicators[' . $index . ']'] = $userid;
        }
        $url = new moodle_url($form->getAttribute('action'), $params);
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));
    }

    /**
     * Tries to revoke the displayed current delegation with a GET request.
     *
     * @When I request revocation of the current application delegation with GET
     */
    public function i_request_revocation_of_the_current_application_delegation_with_get(): void {
        $page = $this->getSession()->getPage();
        $form = null;
        $sesskeyinput = null;
        $revokeinput = null;
        foreach ($page->findAll('css', 'form[action*="manage.php"]') as $candidate) {
            $revokeinput = $candidate->find('css', 'input[name="revoke"]');
            if ($revokeinput) {
                $form = $candidate;
                $sesskeyinput = $candidate->find('css', 'input[name="sesskey"]');
                break;
            }
        }
        if (!$form || !$sesskeyinput || !$revokeinput) {
            throw new \coding_exception('The management form must expose its revocation and session token.');
        }

        $url = new moodle_url($form->getAttribute('action'), [
            'revoke' => $revokeinput->getValue(),
            'sesskey' => $sesskeyinput->getValue(),
        ]);
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));
    }

    /**
     * Retain the link presented by the browser for comparison after regeneration.
     *
     * @Given /^I remember the generated invitation link$/
     */
    public function i_remember_the_generated_invitation_link(): void {
        $this->previouslink = $this->find('css', '#presencial-invitation-link')->getAttribute('value');
    }

    /**
     * Check that the current link is the previously observed invitation.
     *
     * @Then the invitation link should match the remembered link
     */
    public function the_invitation_link_should_match_the_remembered_link(): void {
        $currentlink = $this->find('css', '#presencial-invitation-link')->getAttribute('value');
        if (!$this->previouslink || $currentlink !== $this->previouslink) {
            throw new ExpectationException('The invitation link changed.', $this->getSession());
        }
    }

    /**
     * Open the invitation previously observed in the generated-link response.
     *
     * @When /^I open the remembered invitation link$/
     */
    public function i_open_the_remembered_invitation_link(): void {
        if (!$this->previouslink) {
            throw new \coding_exception('No generated invitation link has been remembered.');
        }
        $this->getSession()->visit($this->locate_path($this->previouslink));
    }

    /**
     * Arrange a current or future period through the public quiz settings boundary.
     *
     * @Given the quiz availability for :quizname starts :period
     * @param string $quizname Quiz name.
     * @param string $period Whether authorization starts now or later.
     */
    public function the_quiz_availability_starts(string $quizname, string $period): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/mod/quiz/accessrule/presencial/rule.php');
        require_once($CFG->dirroot . '/mod/quiz/lib.php');
        $quizid = $DB->get_field('quiz', 'id', ['name' => $quizname], MUST_EXIST);
        $quiz = \mod_quiz\quiz_settings::create($quizid)->get_quiz();
        $cm = get_coursemodule_from_instance('quiz', $quizid, $quiz->course, false, MUST_EXIST);
        $quiz->coursemodule = $cm->id;
        $quiz->timeopen = time() + ($period === 'later' ? HOURSECS : -HOURSECS);
        $quiz->timeclose = time() + (2 * HOURSECS);
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
    }

    /**
     * Close general availability without changing any existing student override.
     *
     * @Given the general availability of :quizname has ended
     * @param string $quizname Quiz name.
     */
    public function the_general_availability_has_ended(string $quizname): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/mod/quiz/lib.php');
        $quizid = $DB->get_field('quiz', 'id', ['name' => $quizname], MUST_EXIST);
        $quiz = \mod_quiz\quiz_settings::create($quizid)->get_quiz();
        $quiz->coursemodule = get_coursemodule_from_instance('quiz', $quizid)->id;
        // Native quiz pages still use system time; keep both clocks after the general closing.
        $now = min(time(), \core\di::get(\core\clock::class)->time());
        $quiz->timeopen = $now - HOURSECS;
        $quiz->timeclose = $now - 1;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        quiz_update_instance($quiz, null);
    }

    /**
     * Start from either a logged-out browser or Moodle's visitor account.
     *
     * @Given I start the invitation journey with :session
     * @param string $session Initial authentication state.
     */
    public function i_start_the_invitation_journey_with(string $session): void {
        if ($session === 'guest') {
            $this->execute('behat_general::i_visit', ['/login/index.php']);
            $this->execute('behat_forms::press_button', ['loginguestbtn']);
        } else if ($session !== 'no session') {
            throw new \coding_exception('Unknown invitation authentication state: ' . $session);
        }
    }

    /**
     * Check the real login returned to the original URL, including its validation parameters.
     *
     * @Then I should be on the remembered invitation page
     */
    public function i_should_be_on_the_remembered_invitation_page(): void {
        if ($this->getSession()->getCurrentUrl() !== $this->previouslink) {
            throw new ExpectationException('Login did not return to the original invitation.', $this->getSession());
        }
    }

    /**
     * Verify the browser's acceptance form exposes the CSRF-protected POST boundary.
     *
     * @Then the invitation acceptance form should require POST and a session key
     */
    public function the_invitation_acceptance_form_should_require_post_and_a_session_key(): void {
        $form = $this->getSession()->getPage()->find('css', 'form[action*="invite.php"]');
        $sesskey = $form ? $form->find('css', 'input[type="hidden"][name="sesskey"]') : null;
        if (!$form || strtolower($form->getAttribute('method')) !== 'post' || !$sesskey || !$sesskey->getValue()) {
            throw new ExpectationException('Invitation acceptance must use POST with a session key.', $this->getSession());
        }
    }

    /**
     * Try to accept via GET using the browser's valid session key.
     *
     * @When I request invitation acceptance with GET
     */
    public function i_request_invitation_acceptance_with_get(): void {
        $sesskey = $this->getSession()->getPage()->find('css', 'input[name="sesskey"]');
        if (!$this->previouslink || !$sesskey) {
            throw new \coding_exception('An invitation acceptance form must be open.');
        }
        $url = new moodle_url($this->previouslink, ['accept' => 1, 'sesskey' => $sesskey->getValue()]);
        $this->getSession()->visit($this->locate_path($url->out(false)));
    }

    /**
     * Check the complete response for academic details and navigation, even when hidden by CSS.
     *
     * @Then the invitation page should not expose restricted academic information
     */
    public function the_invitation_page_should_not_expose_restricted_academic_information(): void {
        $page = $this->getSession()->getPage();
        $html = $page->getContent();
        $restrictedcontent = [
            'Student One', 'Secret questions', 'Private question', 'Secret question text',
            'Private material', 'Secret course content', 'Secret quiz introduction', 'Secret course summary',
            'Private grade', 'Secret grading feedback', '73.25',
        ];
        foreach ($restrictedcontent as $restricted) {
            if (str_contains($html, $restricted)) {
                throw new ExpectationException('The invitation exposed: ' . $restricted, $this->getSession());
            }
        }
        $restrictedpaths = [
            '/question/', '/grade/', '/user/index.php', '/mod/quiz/view.php',
            '/mod/quiz/report.php', '/mod/quiz/edit.php', '/course/view.php',
        ];
        foreach ($restrictedpaths as $restrictedpath) {
            foreach ($page->findAll('css', 'a[href]') as $link) {
                if (str_contains($link->getAttribute('href'), $restrictedpath)) {
                    throw new ExpectationException('The invitation exposed academic navigation.', $this->getSession());
                }
            }
        }
    }

    /**
     * Compare the regenerated link through the public output field.
     *
     * @Then /^the generated invitation link should differ from the previous link$/
     */
    public function the_generated_invitation_link_should_differ(): void {
        $currentlink = $this->find('css', '#presencial-invitation-link')->getAttribute('value');
        if ($this->previouslink === null || !$currentlink || $currentlink === $this->previouslink) {
            throw new ExpectationException('The regenerated invitation must have a different link.', $this->getSession());
        }
    }

    /**
     * Require the expected Moodle permission error and no invitation management controls.
     *
     * @Then /^accessing invitation management for "([^"]+)" should be denied$/
     * @param string $quizname Quiz name.
     */
    public function invitation_management_should_be_denied(string $quizname): void {
        $denied = false;
        try {
            $this->execute('behat_navigation::i_am_on_page_instance', [$quizname, 'quizaccess_presencial > Invitation']);
        } catch (\Exception $exception) {
            if (!preg_match('/(?:^|\n)Error code: nopermissions(?:\n|$)/', $exception->getMessage())) {
                throw $exception;
            }
            $page = $this->getSession()->getPage();
            $error = $page->find('css', '[data-rel="fatalerror"]');
            if (
                !$error ||
                !str_contains($error->getText(), 'Sorry, but you do not currently have permissions to do that') ||
                $page->findButton('Generate invitation') ||
                $page->findButton('Regenerate invitation') ||
                $page->findButton('Disable invitation') ||
                $page->findField('Invitation link')
            ) {
                throw new ExpectationException('Expected a permission error without invitation controls.', $this->getSession());
            }
            $denied = true;
        } finally {
            // Leave the verified error response before Moodle checks the next step for unexpected exceptions.
            $this->execute('behat_navigation::i_am_on_page_instance', [$quizname, 'mod_quiz > View']);
        }
        if (!$denied) {
            throw new ExpectationException('Invitation management allowed an unauthorised user.', $this->getSession());
        }
    }

    /**
     * Arrange elapsed time through Moodle's clock and public expiry task, without editing invitation storage.
     *
     * @Given /^the generated invitation for "([^"]+)" has expired$/
     * @param string $quizname Quiz name.
     */
    public function the_generated_invitation_has_expired(string $quizname): void {
        global $CFG, $DB;

        $quizid = $DB->get_field('quiz', 'id', ['name' => $quizname], MUST_EXIST);
        $quiz = \mod_quiz\quiz_settings::create($quizid)->get_quiz();
        require_once($CFG->libdir . '/testing/classes/frozen_clock.php');
        $clock = \core\di::get(\core\clock::class);
        try {
            \core\di::set(\core\clock::class, new \frozen_clock((int) $quiz->timeclose));
            (new \quizaccess_presencial\task\expire_invitations())->execute();
        } finally {
            \core\di::set(\core\clock::class, $clock);
        }
    }

    /**
     * Change the quiz opening so it conflicts with the in-person release period.
     *
     * @Given the opening of :quizname is postponed
     * @param string $quizname Quiz name.
     */
    public function the_quiz_opening_is_postponed(string $quizname): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/mod/quiz/lib.php');
        $quizid = $DB->get_field('quiz', 'id', ['name' => $quizname], MUST_EXIST);
        $quiz = \mod_quiz\quiz_settings::create($quizid)->get_quiz();
        $quiz->instance = $quizid;
        $quiz->coursemodule = get_coursemodule_from_instance('quiz', $quizid, 0, false, MUST_EXIST)->id;
        $quiz->quizpassword = $quiz->password;
        $quiz->timeopen = $quiz->timeopen + HOURSECS;
        quiz_update_instance($quiz, null);
    }

    /**
     * Erase invitation creator data through the Moodle Privacy API.
     *
     * @Given the invitation data for :quizname has been erased
     * @param string $quizname Quiz name.
     */
    public function the_invitation_data_has_been_erased(string $quizname): void {
        global $DB;

        $quizid = $DB->get_field('quiz', 'id', ['name' => $quizname], MUST_EXIST);
        $cm = get_coursemodule_from_instance('quiz', $quizid, 0, false, MUST_EXIST);
        \quizaccess_presencial\privacy\provider::delete_data_for_all_users_in_context(
            \context_module::instance($cm->id)
        );
    }

    /**
     * Check the complete localized expiration message using the quiz authorization deadline.
     *
     * @Then /^the invitation for "([^"]+)" should display its expiration date and time(?: for "([^"]+)")?$/
     * @param string $quizname Quiz name.
     * @param string $username Optional user whose language and timezone are used.
     */
    public function the_invitation_displays_its_expiration_date_and_time(string $quizname, string $username = ''): void {
        global $DB;

        $quizid = $DB->get_field('quiz', 'id', ['name' => $quizname], MUST_EXIST);
        $quiz = \mod_quiz\quiz_settings::create($quizid)->get_quiz();
        $language = current_language();
        $timezone = 99;
        if ($username !== '') {
            $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);
            force_current_language($user->lang);
            $timezone = $user->timezone;
        }
        try {
            $date = userdate((int) $quiz->timeclose, '', $timezone);
            $expected = get_string('invitationexpiredat', 'quizaccess_presencial', $date);
        } finally {
            force_current_language($language);
        }
        $page = $this->getSession()->getPage()->getText();
        if (substr_count($page, $expected) !== 1) {
            throw new ExpectationException(
                'Expected the invitation expiration message exactly once: ' . $expected,
                $this->getSession()
            );
        }
    }

    /**
     * Assert that the logged-in student has not received an attempt prematurely.
     *
     * @Then /^there should be no attempt for "([^"]*)" as "([^"]*)"$/
     * @param string $quizname Quiz name.
     * @param string $username Student username.
     */
    public function assert_no_attempt_for_quiz(string $quizname, string $username): void {
        global $DB;
        $quiz = $DB->get_record('quiz', ['name' => $quizname], '*', MUST_EXIST);
        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);
        $count = $DB->count_records('quiz_attempts', [
            'quiz' => $quiz->id,
            'userid' => $user->id,
            'preview' => 0,
        ]);
        if ($count) {
            throw new ExpectationException('A quiz attempt was created before release.', $this->getSession());
        }
    }

    /**
     * Assert that a student's next attempt has one pending release request.
     *
     * @Then /^the release request for "([^"]*)" for "([^"]*)" should be pending$/
     * @param string $quizname Quiz name.
     * @param string $username Student username.
     */
    public function assert_request_is_pending(string $quizname, string $username): void {
        global $DB;
        $quiz = $DB->get_record('quiz', ['name' => $quizname], '*', MUST_EXIST);
        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);
        $request = $DB->get_record('quizaccess_presencial_req', [
            'quizid' => $quiz->id,
            'userid' => $user->id,
            'attemptnumber' => 1,
            'active' => 1,
        ], '*', MUST_EXIST);
        if ($request->state !== 'pending') {
            throw new ExpectationException('The release request is not pending.', $this->getSession());
        }
    }

    /**
     * Assert that pending users have no manual polling control.
     *
     * @Then /^the waiting page should not contain a manual check button$/
     */
    public function assert_no_manual_check_button(): void {
        $buttons = $this->getSession()->getPage()->findAll('css', '.quizaccess-presencial-waiting button');
        foreach ($buttons as $button) {
            if ($button->isVisible()) {
                throw new ExpectationException('The pending page contains a manual check button.', $this->getSession());
            }
        }
    }

    /**
     * Authorize the current student's request in the fixture for the UI transition test.
     *
     * @When /^I authorize the release request for "([^"]*)" for "([^"]*)"$/
     * @param string $quizname Quiz name.
     * @param string $username Student username.
     */
    public function authorize_request(string $quizname, string $username): void {
        global $DB, $USER;
        $quiz = $DB->get_record('quiz', ['name' => $quizname], '*', MUST_EXIST);
        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);
        $request = $DB->get_record('quizaccess_presencial_req', [
            'quizid' => $quiz->id,
            'userid' => $user->id,
            'attemptnumber' => 1,
            'state' => 'pending',
        ], '*', MUST_EXIST);
        $student = $USER;
        \core\session\manager::set_user(get_admin());
        try {
            authorize_request_endpoint::execute((int) $request->id);
        } finally {
            \core\session\manager::set_user($student);
        }
    }

    /**
     * Move the expiry into the past so the browser's next normal poll processes it.
     *
     * @When /^I make the release request for "([^"]*)" for "([^"]*)" due$/
     * @param string $quizname Quiz name.
     * @param string $username Student username.
     */
    public function make_request_due(string $quizname, string $username): void {
        global $DB;
        $quiz = $DB->get_record('quiz', ['name' => $quizname], '*', MUST_EXIST);
        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);
        $request = $DB->get_record('quizaccess_presencial_req', [
            'quizid' => $quiz->id,
            'userid' => $user->id,
            'attemptnumber' => 1,
            'active' => 1,
        ], '*', MUST_EXIST);
        $now = \core\di::get(\core\clock::class)->time();
        $DB->set_field('quizaccess_presencial_req', 'expiresat', $now - 1, ['id' => $request->id]);
    }

    /**
     * Wait for the scheduled browser poll to present a state change.
     *
     * @When /^I wait for the release request poll "([^"]*)"$/
     * @param string $state Expected state rendered after the poll.
     */
    public function wait_for_request_poll(string $state): void {
        $success = $this->getSession()->wait(
            10000,
            "document.querySelector('[data-request-id]')?.getAttribute('data-state') === '" . $state . "'",
        );
        if (!$success) {
            throw new ExpectationException(
                'The automatic release request poll did not show ' . $state . '.',
                $this->getSession(),
            );
        }
    }

    /**
     * Assert that no request exists for the given next attempt number.
     *
     * @Then /^there should be no release request for attempt (\d+) of "([^"]*)" for "([^"]*)"$/
     * @param int $attemptnumber Attempt number.
     * @param string $quizname Quiz name.
     * @param string $username Student username.
     */
    public function assert_no_request_for_attempt(int $attemptnumber, string $quizname, string $username): void {
        global $DB;
        $quiz = $DB->get_record('quiz', ['name' => $quizname], '*', MUST_EXIST);
        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);
        if (
            $DB->record_exists('quizaccess_presencial_req', [
                'quizid' => $quiz->id,
                'userid' => $user->id,
                'attemptnumber' => $attemptnumber,
            ])
        ) {
            throw new ExpectationException(
                'An unexpected release request exists for attempt ' . $attemptnumber . '.',
                $this->getSession(),
            );
        }
    }

    /**
     * Assert that the newly created attempt consumed its release authorization.
     *
     * @Then /^the release request for attempt (\d+) of "([^"]*)" for "([^"]*)" should be consumed$/
     * @param int $attemptnumber Attempt number.
     * @param string $quizname Quiz name.
     * @param string $username Student username.
     */
    public function assert_request_consumed(int $attemptnumber, string $quizname, string $username): void {
        global $DB;
        $quiz = $DB->get_record('quiz', ['name' => $quizname], '*', MUST_EXIST);
        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);
        $requests = $DB->get_records('quizaccess_presencial_req', [
            'quizid' => $quiz->id,
            'userid' => $user->id,
            'attemptnumber' => $attemptnumber,
        ], 'id DESC', '*', 0, 1);
        $request = reset($requests);
        if (!$request || $request->state !== 'consumed') {
            throw new ExpectationException('The attempt did not consume its release request.', $this->getSession());
        }
    }
    /**
     * Inspect all rendered operational identities for profile links.
     *
     * @Then the operational identity should not link to student profiles
     */
    public function operational_identity_has_no_profile_links(): void {
        $links = $this->getSession()->getPage()->findAll(
            'css',
            '.presencial-panel a[href*="/user/"], .presencial-queue a[href*="/user/"]',
        );
        if ($links) {
            throw new ExpectationException('Operational identities must not link to profiles.', $this->getSession());
        }
    }

    /**
     * Return to the student's most recent request without creating another request.
     *
     * @When I open the latest release request for :quizname for :username
     * @param string $quizname Quiz name.
     * @param string $username Student username.
     */
    public function open_latest_release_request(string $quizname, string $username): void {
        global $DB;
        $quizid = $DB->get_field('quiz', 'id', ['name' => $quizname], MUST_EXIST);
        $studentid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $requests = $DB->get_records(
            'quizaccess_presencial_req',
            ['quizid' => $quizid, 'userid' => $studentid],
            'id DESC',
            'id',
            0,
            1
        );
        $request = reset($requests);
        $url = new moodle_url('/mod/quiz/accessrule/presencial/wait.php', ['requestid' => $request->id]);
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));
    }

    /**
     * Simulate a second tab requesting the same attempt after a teacher grants preauthorization.
     *
     * @When teacher :teacher preauthorizes :student who requests :quizname again in another tab
     * @param string $teacher Teacher username.
     * @param string $student Student username.
     * @param string $quizname Quiz name.
     */
    public function request_again_after_preauthorization(string $teacher, string $student, string $quizname): void {
        global $DB, $USER;
        $quizid = $DB->get_field('quiz', 'id', ['name' => $quizname], MUST_EXIST);
        $manager = $DB->get_record('user', ['username' => $teacher], '*', MUST_EXIST);
        $user = $DB->get_record('user', ['username' => $student], '*', MUST_EXIST);
        $previoususer = $USER;
        try {
            \core\session\manager::set_user($manager);
            \quizaccess_presencial\local\preauthorization_manager::grant_users($quizid, [$user->id], $manager->id);
            \core\session\manager::set_user($user);
            $service = new \quizaccess_presencial\local\release_request_service();
            $service->ensure_pending($quizid, $user->id, $service->next_attempt_number($quizid, $user->id));
        } finally {
            \core\session\manager::set_user($previoususer);
        }
    }

    /**
     * An authenticated applicator changes a decision while the student's browser waits.
     *
     * @When applicator :operator rejects the request for :quizname for :username with :reason
     * @When applicator :operator authorizes the request for :quizname for :username
     * @param string $operator Applicator username.
     * @param string $quizname Quiz name.
     * @param string $username Student username.
     * @param string|null $reason Explanation, or null to authorize.
     */
    public function applicator_decides_request(string $operator, string $quizname, string $username, ?string $reason = null): void {
        global $DB, $USER;
        $quizid = $DB->get_field('quiz', 'id', ['name' => $quizname], MUST_EXIST);
        $studentid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $applicator = $DB->get_record('user', ['username' => $operator], '*', MUST_EXIST);
        $requests = $DB->get_records(
            'quizaccess_presencial_req',
            ['quizid' => $quizid, 'userid' => $studentid],
            'id DESC',
            'id',
            0,
            1
        );
        $request = reset($requests);
        $previoususer = $USER;
        try {
            \core\session\manager::set_user($applicator);
            $service = new \quizaccess_presencial\local\release_request_service();
            if ($reason === null) {
                $service->authorize($request->id);
            } else {
                $service->reject($request->id, $reason);
            }
        } finally {
            \core\session\manager::set_user($previoususer);
        }
    }

    /**
     * Submit a decision through the panel in an independent authenticated HTTP session.
     *
     * @When applicator :operator authorizes :quizname in another session
     * @When applicator :operator rejects :quizname with :reason in another session
     * @param string $operator Applicator username.
     * @param string $quizname Quiz name.
     * @param string|null $reason Rejection explanation, or null to authorize.
     */
    public function applicator_decides_in_another_session(string $operator, string $quizname, ?string $reason = null): void {
        $student = $this->getSession();
        $requestid = $student->getPage()->find('css', '[data-request-id]')->getAttribute('data-request-id');
        $cm = $this->get_cm_by_activity_name('quiz', $quizname);
        $panelurl = new moodle_url('/mod/quiz/accessrule/presencial/application.php', ['cmid' => $cm->id]);
        $loginurl = new moodle_url('/auth/tests/behat/login.php', [
            'username' => $operator,
            'wantsurl' => $panelurl->out_as_local_url(false),
        ]);
        $client = new \Symfony\Component\BrowserKit\HttpBrowser();
        $client->followRedirects(true);
        $client->request('GET', $this->locate_path($loginurl->out_as_local_url(false)));
        $form = $client->getCrawler()->filter('form.presencial-queue-actions')->reduce(
            fn($node) => $node->filter('input[name="requestid"]')->attr('value') === $requestid,
        );
        if ($form->count() !== 1) {
            throw new ExpectationException('The request was not available in the applicator session.', $student);
        }
        $decision = $reason === null ? 'authorize' : 'reject';
        $button = $form->filter('button[value="' . $decision . '"]');
        $client->submit($button->form($reason === null ? [] : ['reason' => $reason]));
        $columnselector = $reason === null ? '.presencial-column-authorized' : '.presencial-column-completed';
        $card = $client->getCrawler()->filter($columnselector . ' input[name="requestid"]')->reduce(
            fn($node) => $node->attr('value') === $requestid,
        )->closest('.presencial-request-card');
        if ($card->count() !== 1) {
            throw new ExpectationException('The applicator session did not confirm the decision.', $student);
        }
    }

    /**
     * Wait for a revised explanation without changing the student's focus.
     *
     * @When I wait for the release request explanation :reason
     * @param string $reason Expected plain-text explanation.
     */
    public function wait_for_request_explanation(string $reason): void {
        $expected = json_encode($reason, JSON_THROW_ON_ERROR);
        $script = "document.querySelector('[data-region=\"request-reason\"]')?.textContent === {$expected}";
        if (!$this->getSession()->wait(10000, $script)) {
            throw new ExpectationException('The revised rejection explanation was not presented.', $this->getSession());
        }
    }

    /**
     * Inspect the live announcement without moving focus or reading hidden layout text.
     *
     * @Then the release announcement should be :message
     * @param string $message Expected announcement, or an empty string when focus announces the change.
     */
    public function assert_release_announcement(string $message): void {
        $actual = $this->evaluate_script('document.querySelector(\'[data-region="request-announcement"]\').textContent');
        if ($actual !== $message) {
            throw new ExpectationException('The release announcement did not match the decision.', $this->getSession());
        }
    }

    /**
     * Check that an unchanged poll does not repeat a live announcement.
     *
     * @Then the release announcement should remain unchanged across the next poll
     */
    public function release_announcement_remains_unchanged(): void {
        $this->execute_script(<<<'JS'
            window.presencialAnnouncementChanges = 0;
            window.presencialAnnouncementPollFinished = false;
            window.presencialAnnouncementObserver = new MutationObserver(() => window.presencialAnnouncementChanges++);
            window.presencialAnnouncementObserver.observe(document.querySelector('[data-region="request-announcement"]'), {
                childList: true, characterData: true, subtree: true
            });
            window.setTimeout(() => { window.presencialAnnouncementPollFinished = true; }, 6000);
            JS);
        $finished = $this->getSession()->wait(8000, 'window.presencialAnnouncementPollFinished === true');
        if (!$finished) {
            throw new ExpectationException('The waiting page reloaded during the next poll.', $this->getSession());
        }
        $this->execute_script('window.presencialAnnouncementObserver.disconnect();');
        if ($this->evaluate_script('window.presencialAnnouncementChanges') !== 0) {
            throw new ExpectationException('An unchanged poll repeated the live announcement.', $this->getSession());
        }
    }

    /**
     * Send a realistic multiline textarea explanation, including markup as plain text.
     *
     * @When applicator :operator rejects the request for :quizname for :username with a multiline explanation
     * @param string $operator Applicator username.
     * @param string $quizname Quiz name.
     * @param string $username Student username.
     */
    public function applicator_rejects_with_multiline_explanation(string $operator, string $quizname, string $username): void {
        $this->applicator_decides_request(
            $operator,
            $quizname,
            $username,
            "First line.\r\nSecond line.\r\n<script>alert('unsafe')</script>"
        );
    }

    /**
     * A status poll without a decision change must leave the current document intact.
     *
     * @Then the waiting page should remain stable across the next status poll
     */
    public function waiting_page_remains_stable(): void {
        $this->getSession()->executeScript('window.setTimeout(() => { window.presencialStablePoll = true; }, 6000);');
        if (!$this->getSession()->wait(8000, 'window.presencialStablePoll === true')) {
            throw new ExpectationException('The waiting page reloaded without a decision change.', $this->getSession());
        }
    }
    /**
     * Change quiz settings as a professor while preserving the browser's user session.
     *
     * @When the in-person release rule for :quizname becomes :state
     * @param string $quizname Quiz name.
     * @param string $state Disabled, enabled, future, ended or reopened.
     */
    public function change_release_configuration(string $quizname, string $state): void {
        global $CFG, $DB, $USER;

        require_once($CFG->dirroot . '/mod/quiz/accessrule/presencial/rule.php');
        require_once($CFG->dirroot . '/mod/quiz/lib.php');
        $quizid = $DB->get_field('quiz', 'id', ['name' => $quizname], MUST_EXIST);
        $previoususer = $USER;
        try {
            \core\session\manager::set_user(get_admin());
            $quiz = \mod_quiz\quiz_settings::create($quizid)->get_quiz();
            $quiz->coursemodule = get_coursemodule_from_instance('quiz', $quizid)->id;
            $quiz->presencial_enabled = $state === 'disabled' ? 0 : 1;
            $now = \core\di::get(\core\clock::class)->time();
            if ($state === 'future') {
                $quiz->timeopen = $now + HOURSECS;
                $quiz->timeclose = $now + 2 * HOURSECS;
            } else if ($state === 'reopened') {
                $quiz->timeopen = $now - HOURSECS;
                $quiz->timeclose = $now + HOURSECS;
            } else if ($state === 'ended') {
                $quiz->timeopen = $now - HOURSECS;
                $quiz->timeclose = $now - 1;
            } else if (!in_array($state, ['disabled', 'enabled'], true)) {
                throw new coding_exception('Unknown release configuration state: ' . $state);
            }
            $quiz->instance = $quiz->id;
            $quiz->quizpassword = $quiz->password;
            \quiz_update_instance($quiz, null);
        } finally {
            \core\session\manager::set_user($previoususer);
        }
    }

    /**
     * Exercise a real student-only outage while another authenticated browser makes the decision.
     *
     * @When the student loses connection while :operator authorizes :quizname in another browser
     * @param string $operator Applicator username.
     * @param string $quizname Quiz name.
     */
    public function student_recovers_connection(string $operator, string $quizname): void {
        $student = $this->getSession();
        $applicator = new \Behat\Mink\Session(new \Behat\Mink\Driver\BrowserKitDriver(
            new \Symfony\Component\BrowserKit\HttpBrowser()
        ));
        $requestid = $student->getPage()->find('css', '[data-request-id]')->getAttribute('data-request-id');
        $waitingurl = $student->getCurrentUrl();
        $cm = $this->get_cm_by_activity_name('quiz', $quizname);
        $applicationurl = new moodle_url('/mod/quiz/accessrule/presencial/application.php', ['cmid' => $cm->id]);
        $loginurl = new moodle_url('/auth/tests/behat/login.php', [
            'username' => $operator,
            'wantsurl' => $applicationurl->out_as_local_url(false),
        ]);
        try {
            $applicator->visit($this->locate_path($loginurl->out_as_local_url(false)));
            $this->set_student_network(true);
            $warning = "document.querySelector('[data-region=\"request-connection\"]')";
            if (!$student->wait(15000, $warning . "?.textContent.includes('Unable to update your release request')")) {
                throw new ExpectationException('The student received no connection warning.', $student);
            }
            // A successful poll must also clear the warning when the decision is unchanged.
            $this->set_student_network(false);
            if (!$student->wait(15000, $warning . "?.textContent === ''")) {
                throw new ExpectationException('The connection warning did not clear after recovery.', $student);
            }
            if (!$student->getPage()->find('css', '[data-region="request-polling"]')->isVisible()) {
                throw new ExpectationException('The automatic update message did not return.', $student);
            }
            $this->set_student_network(true);
            if (!$student->wait(15000, $warning . "?.textContent.includes('Unable to update your release request')")) {
                throw new ExpectationException('A subsequent outage did not show the connection warning.', $student);
            }
            $student->executeScript("window.presencialWarningChanges = 0;" .
                "new MutationObserver(() => window.presencialWarningChanges++).observe(" . $warning .
                ", {subtree: true, childList: true, characterData: true, attributes: true});");
            // Cover several retries, without repeated live-region announcements or a page reload.
            $student->executeScript('window.setTimeout(() => { window.presencialRetriesElapsed = true; }, 31000);');
            $student->wait(33000, 'window.presencialRetriesElapsed === true');
            if ($student->evaluateScript('window.presencialWarningChanges') !== 0) {
                throw new ExpectationException('Repeated retries changed the connection announcement.', $student);
            }
            $alert = $student->getPage()->find('css', '[data-region="request-connection"]');
            if ($alert->getAttribute('role') !== 'status' || $alert->getAttribute('aria-live') !== 'polite') {
                throw new ExpectationException('The connection warning is not an accessible live region.', $student);
            }
            $applicator->getPage()->find('css', 'button[value="authorize"]')->press();
            if (!str_contains($applicator->getPage()->getText(), 'Authorized')) {
                throw new ExpectationException('The connected applicator could not authorize the request.', $applicator);
            }
            if (
                $student->getCurrentUrl() !== $waitingurl ||
                    $student->getPage()->find('css', '.quizaccess-presencial-waiting')->getAttribute('data-state') !== 'pending'
            ) {
                throw new ExpectationException('The offline waiting page unexpectedly changed.', $student);
            }
            $this->set_student_network(false);
            $this->wait_for_request_poll('authorized');
            if ($student->getPage()->find('css', '[data-request-id]')->getAttribute('data-request-id') !== $requestid) {
                throw new ExpectationException('Recovery created a different release request.', $student);
            }
        } finally {
            $this->set_student_network(false);
            $applicator->stop();
        }
    }

    /**
     * Change only the student's Chrome network through its WebDriver session.
     *
     * @param bool $offline Whether to interrupt the network.
     */
    private function set_student_network(bool $offline): void {
        $devtools = new \Facebook\WebDriver\Chrome\ChromeDevToolsDriver($this->getSession()->getDriver()->getWebDriver());
        $devtools->execute('Network.enable');
        $devtools->execute('Network.emulateNetworkConditions', [
            'offline' => $offline,
            'latency' => 0,
            'downloadThroughput' => -1,
            'uploadThroughput' => -1,
        ]);
    }

    /**
     * Open the incident modal from a student's attempt card inside the specified panel column.
     *
     * @When I open the incident modal for :studentname in the :column column
     * @param string $studentname Student full name.
     * @param string $column Column key: inprogress or completed.
     */
    public function open_incident_modal_for_student(string $studentname, string $column): void {
        $cards = $this->getSession()->getPage()->findAll('css', '.presencial-column-' . $column . ' .presencial-attempt-card');
        foreach ($cards as $card) {
            if (str_contains($card->getText(), $studentname)) {
                $button = $card->find('css', '[data-action="open-incident-modal"]');
                if ($button) {
                    $button->click();
                    return;
                }
            }
        }
        throw new ExpectationException(
            "Could not find incident button for {$studentname} in {$column} column.",
            $this->getSession(),
        );
    }

    /**
     * Verify direct access to the Professor's incidents page is denied for users without mod/quiz:manage.
     *
     * @Then accessing the incidents page for :quizname should be denied
     * @param string $quizname Quiz name.
     */
    public function accessing_incidents_page_should_be_denied(string $quizname): void {
        global $DB;

        $quiz = $DB->get_record('quiz', ['name' => $quizname], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, 0, false, MUST_EXIST);
        $url = new moodle_url('/mod/quiz/accessrule/presencial/incidents.php', ['cmid' => $cm->id]);
        try {
            $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));
            $page = $this->getSession()->getPage();
            $error = $page->find('css', '[data-rel="fatalerror"]');
            $path = parse_url($this->getSession()->getCurrentUrl(), PHP_URL_PATH);
            $enrolblocked = str_ends_with((string) $path, '/enrol/index.php');
            $denied = $error && str_contains($error->getText(), 'Sorry, but you do not currently have permissions');
            if (!$enrolblocked && !$denied) {
                throw new ExpectationException('Incidents page did not deny unauthorized access.', $this->getSession());
            }
        } finally {
            $this->getSession()->visit($this->locate_path('/'));
        }
    }
}
