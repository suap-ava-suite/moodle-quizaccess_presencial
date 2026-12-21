<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// This program is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace quizaccess_presencial\event;

/**
 * An individual preauthorization was granted by a quiz manager.
 *
 * @package quizaccess_presencial
 * @copyright 2026 SUAP AVA Suite
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class preauthorization_granted extends \core\event\base {
    /**
     * Initialise event metadata.
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'quizaccess_presencial_preauth';
    }

    /**
     * Return the translated name.
     * @return string Event name.
     */
    public static function get_name() {
        return get_string('eventpreauthorizationgranted', 'quizaccess_presencial');
    }

    /**
     * Describe the action without any reason or health data.
     * @return string Description.
     */
    public function get_description() {
        return get_string('eventpreauthorizationgranteddesc', 'quizaccess_presencial', (object) [
            'actorid' => $this->userid, 'studentid' => $this->relateduserid, 'id' => $this->objectid,
        ]);
    }

    /**
     * Link to quiz management.
     * @return \moodle_url URL.
     */
    public function get_url() {
        return new \moodle_url('/mod/quiz/accessrule/presencial/preauthorize.php', ['cmid' => $this->contextinstanceid]);
    }
}
