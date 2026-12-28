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

namespace local_learnwise\external\book;

use core_external\external_function_parameters;
use local_learnwise\external\content_api;
use local_learnwise\local\activity\base;
use local_learnwise\local\book_chapters;

/**
 * Add a chapter to a book.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_chapter extends content_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'cmid' => base::value(PARAM_INT, 'Course module id of the book', true),
            'title' => base::value(PARAM_TEXT, 'Chapter title', true),
            'content' => base::value(PARAM_RAW, 'Chapter content, HTML', true),
            'pagenum' => base::value(PARAM_INT, 'Position, 1 for the first; empty for the end'),
            'subchapter' => base::value(PARAM_BOOL, 'Make it a subchapter of the chapter before it'),
        ]);
    }

    /**
     * Add the chapter.
     *
     * @param array $params
     * @return array
     */
    protected static function run(array $params) {
        self::module_context($params['cmid']);
        $cm = get_coursemodule_from_id('book', $params['cmid']);
        if (!$cm) {
            throw new \moodle_exception('invalidcoursemodule');
        }
        return book_chapters::create($cm, $params);
    }

    /**
     * The response.
     *
     * @return \core_external\external_single_structure
     */
    public static function execute_returns() {
        return book_chapters::response_structure();
    }
}
