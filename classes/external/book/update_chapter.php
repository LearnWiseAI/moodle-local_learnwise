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
 * Update a book chapter. Only the fields sent are changed.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_chapter extends content_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'chapterid' => base::value(PARAM_INT, 'Chapter id', true),
            'title' => base::value(PARAM_TEXT, 'Chapter title'),
            'content' => base::value(PARAM_RAW, 'Chapter content, HTML'),
            'pagenum' => base::value(PARAM_INT, 'Move the chapter to this position, 1 for the first'),
            'subchapter' => base::value(PARAM_BOOL, 'Make it a subchapter of the chapter before it'),
        ]);
    }

    /**
     * Update the chapter.
     *
     * @param array $params
     * @return array
     */
    protected static function run(array $params) {
        global $DB;
        $chapter = $DB->get_record('book_chapters', ['id' => $params['chapterid']]);
        if (!$chapter) {
            throw new \moodle_exception('invalidrecord', 'error', '', 'book_chapters');
        }
        $book = $DB->get_record('book', ['id' => $chapter->bookid], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('book', $book->id, $book->course, false, MUST_EXIST);
        self::module_context($cm->id);
        return book_chapters::update($chapter, base::sent(array_diff_key($params, ['chapterid' => 1])));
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
