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

use mod_quiz\quiz_settings;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/accessrule/presencial/rule.php');
require_once($CFG->dirroot . '/mod/quiz/lib.php');
require_once($CFG->dirroot . '/mod/quiz/mod_form.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\quizaccess_presencial::class)]
/**
 * Tests for the Presencial access rule.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_presencial
 */
final class rule_test extends \advanced_testcase {
    /**
     * The settings section only exposes the enable switch and its help.
     */
    public function test_settings_form_only_exposes_enable_switch(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $form = $this->createMock(\mod_quiz_mod_form::class);
        $form->method('get_context')->willReturn(\context_module::instance($quiz->cmid));
        $mform = new \MoodleQuickForm('quizsettings', 'post', '');

        \quizaccess_presencial::add_settings_form_fields($form, $mform);

        $this->assertTrue($mform->elementExists('presencial_enabled'));
        $this->assertFalse($mform->elementExists('presencial_timeopen'));
        $this->assertFalse($mform->elementExists('presencial_timeclose'));
        $this->assertStringContainsString(
            get_string('enable_help', 'quizaccess_presencial'),
            $mform->toHtml(),
        );
    }

    /**
     * Native quiz dates are never rejected by the access rule.
     */
    public function test_validation_preserves_native_errors_without_restricting_dates(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $form = $this->createMock(\mod_quiz_mod_form::class);
        $form->method('get_context')->willReturn(\context_module::instance($quiz->cmid));
        $form->method('get_instance')->willReturn($quiz->id);
        foreach ([[0, 0], [0, 1], [1, 0], [1, 2], [200, 100]] as [$start, $end]) {
            $this->assertSame(['name' => 'Existing error'], \quizaccess_presencial::validate_settings_form_fields(
                ['name' => 'Existing error'],
                ['presencial_enabled' => 1, 'timeopen' => $start, 'timeclose' => $end],
                [],
                $form,
            ));
        }
    }

    /**
     * Only enablement is persisted and changes are audited.
     */
    public function test_enable_disable_and_reenable_are_audited(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $this->assertEmpty(quiz_settings::create($quiz->id)->get_quiz()->presencial_enabled);
        $sink = $this->redirectEvents();
        foreach ([1 => 'enabled', 0 => 'disabled'] as $enabled => $action) {
            $quiz->presencial_enabled = $enabled;
            \quizaccess_presencial::save_settings($quiz);
            $this->assertEquals($enabled, quiz_settings::create($quiz->id)->get_quiz()->presencial_enabled);
            $event = $sink->get_events()[0];
            $this->assertInstanceOf(\quizaccess_presencial\event\configuration_updated::class, $event);
            $this->assertSame($action, $event->other['action']);
            $this->assertSame(['enabled' => (bool) $enabled], $event->other['current']);
            $sink->clear();
            \quizaccess_presencial::save_settings($quiz);
            $this->assertEmpty($sink->get_events());
        }
        $quiz->presencial_enabled = 1;
        \quizaccess_presencial::save_settings($quiz);
        $this->assertEquals(1, quiz_settings::create($quiz->id)->get_quiz()->presencial_enabled);
    }

    /**
     * A closed quiz can enable the rule and reopening restores its effect.
     */
    public function test_closed_quiz_can_be_enabled_and_reopened(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->mock_clock_with_frozen(1_800_000_000);
        $quiz = $this->create_quiz(1_799_990_000, 1_799_999_000);
        $quiz->presencial_enabled = 1;
        \quizaccess_presencial::save_settings($quiz);
        $user = self::getDataGenerator()->create_user();
        \quizaccess_presencial\local\delegation_manager::include_users($quiz->id, [$user->id], $USER->id);
        $this->assertEquals(1, quiz_settings::create($quiz->id)->get_quiz()->presencial_enabled);
        $this->assertFalse(\quizaccess_presencial\local\delegation_manager::is_active_applicator($quiz->id, $user->id));
        $quiz->timeclose = 1_800_003_600;
        $quiz->instance = $quiz->id;
        $quiz->quizpassword = $quiz->password;
        \quiz_update_instance($quiz, null);
        $this->assertTrue(\quizaccess_presencial\local\delegation_manager::is_active_applicator($quiz->id, $user->id));
    }

    /**
     * A user without quiz management cannot change the enable switch.
     */
    public function test_user_without_management_cannot_change_configuration(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $quiz = $this->create_quiz();
        $quiz->presencial_enabled = 1;
        \quizaccess_presencial::save_settings($quiz);
        $this->setUser(self::getDataGenerator()->create_user());
        $quiz->presencial_enabled = 0;
        \quizaccess_presencial::save_settings($quiz);
        $this->assertEquals(1, quiz_settings::create($quiz->id)->get_quiz()->presencial_enabled);
    }

    /**
     * Create a quiz through Moodle's generator.
     * @param int $start Native opening, or zero for none.
     * @param int $end Native closing, or zero for none.
     * @return \stdClass Quiz record.
     */
    private function create_quiz(int $start = 0, int $end = 0): \stdClass {
        $course = self::getDataGenerator()->create_course();
        $quiz = self::getDataGenerator()->create_module('quiz', [
            'course' => $course->id, 'timeopen' => $start, 'timeclose' => $end,
        ]);
        $quiz->coursemodule = $quiz->cmid;
        return $quiz;
    }
}
