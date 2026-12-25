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
 * Fields of a wiki. Mode and first page title can only be set on create.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class wiki extends base {
    /** @var string Module name. */
    const MODNAME = 'wiki';

    /**
     * Mode and first page title can only be set on create: the edit form disables them afterwards.
     *
     * @param bool $create
     * @return array
     */
    protected function own_fields($create) {
        if (!$create) {
            return [];
        }
        return [
            'wikimode' => self::value(PARAM_ALPHA, 'collaborative or individual'),
            'firstpagetitle' => self::value(PARAM_TEXT, 'Title of the first page', true),
        ];
    }
}
