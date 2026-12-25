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
 * Fields of an external tool.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lti extends base {
    /** @var string Module name. */
    const MODNAME = 'lti';

    /**
     * Fields of an external tool.
     *
     * @param bool $create
     * @return array
     */
    protected function own_fields($create) {
        return [
            'typeid' => self::value(PARAM_INT, 'Id of a preconfigured tool offered in this course'),
            'toolurl' => self::value(PARAM_URL, 'Tool URL, for a tool that is not preconfigured'),
            'grade' => self::value(PARAM_FLOAT, 'Maximum grade; needs instructorchoiceacceptgrades'),
            'instructorchoiceacceptgrades' => self::value(PARAM_BOOL, 'Accept grades from the tool'),
            'instructorcustomparameters' => self::value(PARAM_RAW, 'Custom parameters, one name=value per line'),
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
        if ($create && empty($params['typeid']) && empty($params['toolurl'])) {
            throw api_exception::field('typeid', 'send typeid or toolurl');
        }
        $accept = isset($params['instructorchoiceacceptgrades']) ? $params['instructorchoiceacceptgrades']
            : !empty($data->instructorchoiceacceptgrades);
        if (isset($params['grade']) && !$accept) {
            // Lti_add_instance() and lti_update_instance() would save it as 0.
            throw api_exception::field('grade', 'needs instructorchoiceacceptgrades=true');
        }
        if (!isset($params['typeid'])) {
            // The form exports an empty string, which lti_add_instance() would look up as an id.
            $params['typeid'] = empty($data->typeid) ? 0 : (int) $data->typeid;
        }
        // Lti_add_instance() takes this hidden field as the type when typeid is empty.
        $params['urlmatchedtypeid'] = empty($data->urlmatchedtypeid) ? 0 : (int) $data->urlmatchedtypeid;
        $changes = assign::grade_changes(array_intersect_key($params, ['grade' => 1]), $data->course);
        return $changes + array_diff_key($params, ['grade' => 1]);
    }
}
