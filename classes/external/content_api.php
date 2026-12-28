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

use core_external\external_api;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/local/learnwise/classes/compatibility.php');

/**
 * Base of the functions that create, edit and read course content for AI Ops.
 *
 * These extend external_api, not baseapi: baseapi rewrites pluginfile.php links in string
 * parameters, and in a write that rewritten HTML would be saved.
 *
 * Moodle passes the parameters by position, in the order of execute_parameters(). execute()
 * takes them all and names them again, so a subclass only declares its parameters and handles
 * them in run().
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class content_api extends external_api {
    /**
     * Run the function with validated parameters.
     *
     * @param array $params Parameter name => value.
     * @return array The response.
     */
    abstract protected static function run(array $params);

    /**
     * Describe the parameters.
     *
     * @return \core_external\external_function_parameters
     */
    abstract public static function execute_parameters();

    /**
     * Run the function.
     *
     * @param mixed ...$args The parameters, in the order of execute_parameters().
     * @return array
     */
    public static function execute(...$args) {
        $names = array_slice(array_keys(static::execute_parameters()->keys), 0, count($args));
        $params = self::validate_parameters(static::execute_parameters(), array_combine($names, $args));
        return static::run($params);
    }

    /**
     * Validate a module context and set up $PAGE and $COURSE, which the edit forms rely on.
     *
     * @param int $cmid Course module id.
     * @return \context_module
     */
    protected static function module_context($cmid) {
        global $DB;
        if (!$DB->record_exists('course_modules', ['id' => $cmid])) {
            throw new \moodle_exception('invalidcoursemodule');
        }
        $context = \context_module::instance($cmid);
        self::validate_context($context);
        return $context;
    }

    /**
     * Validate a course context.
     *
     * @param int $courseid
     * @return \context_course
     */
    protected static function course_context($courseid) {
        global $DB;
        if (!$DB->record_exists('course', ['id' => $courseid])) {
            throw new \moodle_exception('invalidcourseid');
        }
        $context = \context_course::instance($courseid);
        self::validate_context($context);
        return $context;
    }
}
