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

namespace local_learnwise\external;

use core_external\external_function_parameters;
use local_learnwise\local\activity\base;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/local/learnwise/classes/compatibility.php');

/**
 * Base of the update_<type> functions. Only the fields sent are changed.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class activity_update extends content_api {
    /** @var string Module name, such as assign. */
    const MODNAME = '';

    /**
     * Parameters: the fields of every activity, then those of the type.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters(base::instance(static::MODNAME)->parameters(false));
    }

    /**
     * Update the activity.
     *
     * @param array $params
     * @return array
     */
    protected static function run(array $params) {
        self::module_context($params['cmid']);
        return base::instance(static::MODNAME)->update($params);
    }

    /**
     * The response.
     *
     * @return \core_external\external_single_structure
     */
    public static function execute_returns() {
        return base::response_structure();
    }
}
