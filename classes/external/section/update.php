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
 * Update a course section. Only the fields sent are changed.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update extends content_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'sectionid' => base::value(PARAM_INT, 'Section id (course_sections.id)', true),
        ] + section_writer::fields());
    }

    /**
     * Update the section.
     *
     * @param array $params
     * @return array
     */
    protected static function run(array $params) {
        global $DB;
        $section = $DB->get_record('course_sections', ['id' => $params['sectionid']]);
        if (!$section) {
            throw new \moodle_exception('sectionnotexist');
        }
        self::course_context($section->course);
        return section_writer::update($section, base::sent(array_diff_key($params, ['sectionid' => 1])));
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
