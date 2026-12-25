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

namespace local_learnwise\local\activity;

use local_learnwise\api_exception;

/**
 * Fields of a feedback.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class feedback extends base {
    /** @var string Module name. */
    const MODNAME = 'feedback';

    /**
     * Fields of this type.
     *
     * @param bool $create
     * @return array
     */
    protected function own_fields($create) {
        return [
            'anonymous' => self::value(PARAM_INT, 'Record user names: 1 anonymous, 2 with names'),
            'timeopen' => self::value(PARAM_INT, 'Opens, Unix time, 0 = off'),
            'timeclose' => self::value(PARAM_INT, 'Closes, Unix time, 0 = off'),
            'multiple_submit' => self::value(PARAM_BOOL, 'Allow multiple submissions'),
        ];
    }

    /**
     * Map the fields to the form properties.
     *
     * @param array $params
     * @param \stdClass $data
     * @param bool $create
     * @param \context $context
     * @return array
     */
    protected function own_changes(array $params, \stdClass $data, $create, $context) {
        global $DB;
        if (
            !$create && isset($params['multiple_submit']) && (int) $params['multiple_submit'] != $data->multiple_submit
                && $DB->record_exists('feedback_completed', ['feedback' => $data->instance])
        ) {
            // The edit form freezes it once there are responses.
            throw api_exception::field('multiple_submit', 'cannot change once the feedback has responses');
        }
        return $params;
    }
}
