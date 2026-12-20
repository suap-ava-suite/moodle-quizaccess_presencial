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

namespace quizaccess_presencial\event;

/**
 * Event emitted when an operator records an incident and immediately finishes the attempt.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class attempt_finished_by_incident extends \core\event\base {
    /**
     * Initialise event data.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'quizaccess_presencial_incident';
    }

    /**
     * Get the localized event name.
     *
     * @return string Event name.
     */
    public static function get_name() {
        return get_string('eventattemptfinishedbyincident', 'quizaccess_presencial');
    }

    /**
     * Get the event description.
     *
     * @return string Event description.
     */
    public function get_description() {
        return get_string('eventattemptfinishedbyincidentdesc', 'quizaccess_presencial', (object) [
            'incidentid' => $this->objectid,
            'attemptid' => $this->other['attemptid'] ?? 0,
            'attemptnumber' => $this->other['attemptnumber'] ?? 0,
            'studentid' => $this->relateduserid,
            'actorid' => $this->userid,
        ]);
    }

    /**
     * Get the quiz incidents page URL for the event.
     *
     * @return \moodle_url Event URL.
     */
    public function get_url() {
        return new \moodle_url('/mod/quiz/accessrule/presencial/incidents.php', ['cmid' => $this->context->instanceid]);
    }
}
