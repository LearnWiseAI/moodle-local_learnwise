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

/**
 * Fields of a lesson.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lesson extends base {
    /** @var string Module name. */
    const MODNAME = 'lesson';

    /**
     * Fields of this type.
     *
     * @param bool $create
     * @return array
     */
    protected function own_fields($create) {
        return [
            'grade' => self::value(PARAM_FLOAT, 'Maximum grade in points, 0 = no grade'),
            'maxattempts' => self::value(PARAM_INT, 'Maximum attempts per question, 0 = unlimited'),
            'timelimit' => self::value(PARAM_INT, 'Time limit in seconds, 0 = none'),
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
        $changes = assign::grade_changes(array_intersect_key($params, ['grade' => 1]), $data->course);
        return $changes + array_diff_key($params, ['grade' => 1]);
    }
}
