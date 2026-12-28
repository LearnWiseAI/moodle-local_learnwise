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
 * Fields of a forum.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forum extends base {
    /** @var string Module name. */
    const MODNAME = 'forum';

    /**
     * Fields of a forum.
     *
     * @param bool $create
     * @return array
     */
    protected function own_fields($create) {
        return [
            'type' => self::value(PARAM_ALPHA, 'general, single, qanda, eachuser or blog'),
            'duedate' => self::value(PARAM_INT, 'Unix time, 0 = off; Moodle 3.8 and later'),
            'cutoffdate' => self::value(PARAM_INT, 'Unix time, 0 = off; Moodle 3.8 and later'),
            'maxattachments' => self::value(PARAM_INT, 'Maximum number of attachments per post'),
            'forcesubscribe' => self::value(PARAM_INT, '0 optional, 1 forced, 2 automatic, 3 disabled'),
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
        foreach (['duedate', 'cutoffdate'] as $name) {
            if (isset($params[$name]) && !$DB->get_manager()->field_exists('forum', $name)) {
                throw api_exception::field($name, 'needs Moodle 3.8 or later');
            }
        }
        return $params;
    }
}
