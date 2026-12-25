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
 * Fields of a glossary.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class glossary extends base {
    /** @var string Module name. */
    const MODNAME = 'glossary';

    /**
     * Fields of this type.
     *
     * @param bool $create
     * @return array
     */
    protected function own_fields($create) {
        return [
            'displayformat' => self::value(PARAM_ALPHANUMEXT, 'Display format, such as dictionary, continuous or fullwithauthor'),
            'entbypage' => self::value(PARAM_INT, 'Entries shown per page'),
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
        if (isset($params['entbypage']) && $params['entbypage'] < 1) {
            throw api_exception::field('entbypage', 'must be 1 or more');
        }
        return $params;
    }
}
