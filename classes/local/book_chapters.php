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

namespace local_learnwise\local;

use core_external\external_single_structure;
use core_external\external_value;
use local_learnwise\api_exception;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/book/locallib.php');

/**
 * Creates and updates book chapters as mod/book/edit.php does; core has no function for it.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class book_chapters {
    /**
     * Add a chapter.
     *
     * @param \stdClass $cm Course module of the book.
     * @param array $fields title, content, pagenum, subchapter; title and content are required.
     * @return array The response.
     */
    public static function create($cm, array $fields) {
        global $DB;
        $context = \context_module::instance($cm->id);
        require_capability('mod/book:edit', $context);
        $book = $DB->get_record('book', ['id' => $cm->instance], '*', MUST_EXIST);
        $count = $DB->count_records('book_chapters', ['bookid' => $book->id]);
        $pagenum = empty($fields['pagenum']) ? $count + 1 : $fields['pagenum'];
        if ($pagenum < 1 || $pagenum > $count + 1) {
            throw api_exception::field('pagenum', 'must be between 1 and ' . ($count + 1));
        }
        $title = self::check_title($fields['title']);

        $chapterid = module_writer::save(function () use ($DB, $book, $context, $fields, $pagenum, $title) {
            // Make room for the new chapter.
            $DB->execute(
                'UPDATE {book_chapters} SET pagenum = pagenum + 1 WHERE bookid = ? AND pagenum >= ?',
                [$book->id, $pagenum]
            );
            $now = time();
            $chapter = (object) [
                'bookid' => $book->id,
                'pagenum' => $pagenum,
                'subchapter' => empty($fields['subchapter']) ? 0 : 1,
                'title' => $title,
                'content' => module_writer::restore_file_links($fields['content'], $context, 'book', 'chapter'),
                'contentformat' => FORMAT_HTML,
                'hidden' => 0,
                'timecreated' => $now,
                'timemodified' => $now,
                'importsrc' => '',
            ];
            $chapter->id = $DB->insert_record('book_chapters', $chapter);
            $content = self::save_files($chapter->content, $context, $chapter->id);
            if ($content !== $chapter->content) {
                $DB->set_field('book_chapters', 'content', $content, ['id' => $chapter->id]);
            }
            $DB->set_field('book', 'revision', $book->revision + 1, ['id' => $book->id]);
            $chapter = $DB->get_record('book_chapters', ['id' => $chapter->id]);
            \mod_book\event\chapter_created::create_from_chapter($book, $context, $chapter)->trigger();
            book_preload_chapters($book); // Fix the structure, such as a first chapter marked as subchapter.
            return $chapter->id;
        });
        return self::response($cm, $chapterid);
    }

    /**
     * Store the data URIs of chapter content as files of the chapter, with the editor options of mod/book/edit.php.
     *
     * @param string $content
     * @param \context $context
     * @param int $chapterid
     * @return string
     */
    private static function save_files($content, $context, $chapterid) {
        $options = ['noclean' => true, 'subdirs' => true, 'maxfiles' => -1, 'maxbytes' => 0, 'context' => $context];
        return editor_files::save_to_area($content, $context, 'mod_book', 'chapter', $chapterid, $options, 'content');
    }

    /**
     * Update a chapter. Fields that were not sent keep their values.
     *
     * @param \stdClass $chapter
     * @param array $fields The fields that were sent: title, content, pagenum, subchapter.
     * @return array The response.
     */
    public static function update($chapter, array $fields) {
        global $DB;
        $book = $DB->get_record('book', ['id' => $chapter->bookid], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('book', $book->id, $book->course, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        require_capability('mod/book:edit', $context);

        $update = ['id' => $chapter->id];
        if (isset($fields['title'])) {
            $update['title'] = self::check_title($fields['title']);
        }
        if (isset($fields['content'])) {
            $update['content'] = module_writer::restore_file_links($fields['content'], $context, 'book', 'chapter');
            $update['contentformat'] = FORMAT_HTML;
        }
        if (isset($fields['subchapter'])) {
            $update['subchapter'] = (int) $fields['subchapter'];
        }
        $chapters = $DB->get_records('book_chapters', ['bookid' => $book->id], 'pagenum', 'id, pagenum');
        if (isset($fields['pagenum']) && ($fields['pagenum'] < 1 || $fields['pagenum'] > count($chapters))) {
            throw api_exception::field('pagenum', 'must be between 1 and ' . count($chapters));
        }

        module_writer::save(function () use ($DB, $book, $context, $chapter, $chapters, $fields, $update) {
            if (isset($fields['pagenum']) && $fields['pagenum'] != $chapter->pagenum) {
                // Move the chapter: number all chapters again in their new order.
                $order = array_keys($chapters);
                array_splice($order, array_search($chapter->id, $order), 1);
                array_splice($order, $fields['pagenum'] - 1, 0, [$chapter->id]);
                foreach ($order as $i => $id) {
                    $DB->set_field('book_chapters', 'pagenum', $i + 1, ['id' => $id]);
                }
            }
            if (isset($update['content'])) {
                $update['content'] = self::save_files($update['content'], $context, $chapter->id);
            }
            $update['timemodified'] = time();
            $DB->update_record('book_chapters', (object) $update);
            $DB->set_field('book', 'revision', $book->revision + 1, ['id' => $book->id]);
            $saved = $DB->get_record('book_chapters', ['id' => $chapter->id]);
            \mod_book\event\chapter_updated::create_from_chapter($book, $context, $saved)->trigger();
            book_preload_chapters($book);
        });
        return self::response($cm, $chapter->id);
    }

    /**
     * A chapter title is required and at most 255 characters.
     *
     * @param string $title
     * @return string
     */
    private static function check_title($title) {
        $title = trim($title);
        if ($title === '') {
            throw api_exception::field('title', 'required');
        }
        if (\core_text::strlen($title) > 255) {
            throw api_exception::field('title', 'longer than 255 characters');
        }
        return $title;
    }

    /**
     * The response of both functions.
     *
     * @param \stdClass $cm
     * @param int $chapterid
     * @return array
     */
    private static function response($cm, $chapterid) {
        global $DB;
        $chapter = $DB->get_record('book_chapters', ['id' => $chapterid], '*', MUST_EXIST);
        return [
            'cmid' => (int) $cm->id,
            'chapterid' => (int) $chapter->id,
            'pagenum' => (int) $chapter->pagenum,
            'subchapter' => (bool) $chapter->subchapter,
            'url' => (new \moodle_url('/mod/book/view.php', ['id' => $cm->id, 'chapterid' => $chapter->id]))->out(false),
            'warnings' => [],
        ];
    }

    /**
     * The structure of the response.
     *
     * @return external_single_structure
     */
    public static function response_structure() {
        return new external_single_structure([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the book'),
            'chapterid' => new external_value(PARAM_INT, 'Chapter id'),
            'pagenum' => new external_value(PARAM_INT, 'Position of the chapter'),
            'subchapter' => new external_value(PARAM_BOOL, 'Whether it is a subchapter'),
            'url' => new external_value(PARAM_URL, 'Chapter page'),
            'warnings' => new \core_external\external_multiple_structure(new external_value(PARAM_TEXT, 'Warning')),
        ]);
    }
}
