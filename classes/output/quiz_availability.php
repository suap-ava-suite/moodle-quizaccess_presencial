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

namespace quizaccess_presencial\output;

/**
 * Shared presentation of the quiz availability.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class quiz_availability {
    /**
     * Format an opening date or the absence of an opening bound.
     *
     * @param int $timeopen Opening timestamp, or zero for no opening.
     * @return string Localized opening date or label.
     */
    public static function format_opening(int $timeopen): string {
        return $timeopen ? userdate($timeopen) : get_string('applicationnoopening', 'quizaccess_presencial');
    }

    /**
     * Format a closing date or the absence of a closing bound.
     *
     * @param int $timeclose Closing timestamp, or zero for no closing.
     * @return string Localized closing date or label.
     */
    public static function format_closing(int $timeclose): string {
        return $timeclose ? userdate($timeclose) : get_string('applicationnoclosing', 'quizaccess_presencial');
    }
}
