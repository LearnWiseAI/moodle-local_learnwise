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
 * Fields of a book.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class book extends base {
    /** @var string Module name. */
    const MODNAME = 'book';

    /**
     * Fields of this type.
     *
     * @param bool $create
     * @return array
     */
    protected function own_fields($create) {
        return [
            'numbering' => self::value(PARAM_INT, 'Chapter formatting: 0 none, 1 numbers, 2 bullets, 3 indented'),
            'customtitles' => self::value(PARAM_BOOL, 'Custom titles: the chapter title is not shown above its content'),
        ];
    }
}
