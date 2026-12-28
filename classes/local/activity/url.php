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
 * Fields of a URL.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class url extends base {
    /** @var string Module name. */
    const MODNAME = 'url';

    /**
     * Fields of a URL.
     *
     * @param bool $create
     * @return array
     */
    protected function own_fields($create) {
        return [
            'externalurl' => self::value(PARAM_RAW_TRIMMED, 'The URL', $create),
            'display' => self::value(
                PARAM_INT,
                '0 automatic, 1 embed, 3 new window, 5 open, 6 popup; the site decides which are allowed'
            ),
            'popupwidth' => self::value(PARAM_INT, 'Popup width in pixels, for display 6'),
            'popupheight' => self::value(PARAM_INT, 'Popup height in pixels, for display 6'),
        ];
    }
}
