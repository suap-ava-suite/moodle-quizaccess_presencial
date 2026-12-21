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

namespace quizaccess_presencial\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Select multiple students with the quiz attempt capability.
 *
 * @package quizaccess_presencial
 * @copyright 2026 SUAP AVA Suite
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class preauthorization extends \moodleform {
    /**
     * Define the accessible native Moodle form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $context = $this->_customdata['context'];
        require_capability('mod/quiz:manage', $context);
        $users = get_users_by_capability(
            $context,
            'mod/quiz:attempt',
            'u.*',
            'u.lastname, u.firstname, u.id'
        );
        $options = [];
        foreach ($users as $user) {
            $options[$user->id] = fullname($user);
        }
        $mform->addElement('hidden', 'cmid', $context->instanceid);
        $mform->setType('cmid', PARAM_INT);
        $mform->addElement(
            'select',
            'students',
            get_string('eligiblestudents', 'quizaccess_presencial'),
            $options,
            ['multiple' => 'multiple', 'size' => 10, 'class' => 'quizaccess-presencial-students']
        );
        $mform->setType('students', PARAM_INT);
        $mform->addRule('students', get_string('required'), 'required', null, 'client');
        $this->add_action_buttons(false, get_string('grantpreauthorization', 'quizaccess_presencial'));
    }
}
