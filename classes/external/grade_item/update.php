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

namespace local_learnwise\external\grade_item;

use core_external\external_function_parameters;
use local_learnwise\external\content_api;
use local_learnwise\local\activity\base;
use local_learnwise\local\grade_items;

/**
 * Update a manual grade item. Only the fields sent are changed.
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
            'itemid' => base::value(PARAM_INT, 'Grade item id', true),
        ] + grade_items::fields(false));
    }

    /**
     * Update the grade item.
     *
     * @param array $params
     * @return array
     */
    protected static function run(array $params) {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $item = \grade_item::fetch(['id' => $params['itemid']]);
        if (!$item) {
            throw new \moodle_exception('invalidrecord', 'error', '', 'grade_items');
        }
        self::course_context($item->courseid);
        return grade_items::update($item, base::sent(array_diff_key($params, ['itemid' => 1])));
    }

    /**
     * The response.
     *
     * @return \core_external\external_single_structure
     */
    public static function execute_returns() {
        return grade_items::response_structure();
    }
}
