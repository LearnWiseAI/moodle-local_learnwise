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

namespace local_learnwise\external\section;

use core_external\external_function_parameters;
use local_learnwise\external\content_api;
use local_learnwise\local\activity\base;
use local_learnwise\local\section_writer;

/**
 * Add a section to a course.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create extends content_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'courseid' => base::value(PARAM_INT, 'Course id', true),
            'position' => base::value(PARAM_INT, 'Section number to insert at; 0 or empty for the end'),
        ] + section_writer::fields());
    }

    /**
     * Add the section.
     *
     * @param array $params
     * @return array
     */
    protected static function run(array $params) {
        self::course_context($params['courseid']);
        $course = get_course($params['courseid']);
        $position = empty($params['position']) ? 0 : $params['position'];
        return section_writer::create($course, $position, base::sent(array_diff_key($params, ['courseid' => 1, 'position' => 1])));
    }

    /**
     * The response.
     *
     * @return \core_external\external_single_structure
     */
    public static function execute_returns() {
        return section_writer::response_structure();
    }
}
