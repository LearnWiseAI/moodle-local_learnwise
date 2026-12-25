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

namespace local_learnwise\external\lesson;

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_learnwise\api_exception;
use local_learnwise\external\content_api;
use local_learnwise\local\activity\base;
use local_learnwise\local\module_writer;

/**
 * Add a page to a lesson. It builds the data the page editor of the lesson would submit and
 * saves it with lesson_page::create().
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_page extends content_api {
    /** @var string[] Page types, by the name this function takes, to the name of their constant. */
    const TYPES = [
        'content' => 'BRANCHTABLE',
        'essay' => 'ESSAY',
        'multichoice' => 'MULTICHOICE',
        'truefalse' => 'TRUEFALSE',
        'shortanswer' => 'SHORTANSWER',
        'numerical' => 'NUMERICAL',
    ];

    /** @var int[] Jumps that are not a page id. */
    const SPECIAL_JUMPS = [0, -1, -9, -40, -50, -60, -70, -80];

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'cmid' => base::value(PARAM_INT, 'Course module id of the lesson', true),
            'type' => base::value(PARAM_ALPHA, 'content, essay, multichoice, truefalse, shortanswer or numerical', true),
            'title' => base::value(PARAM_TEXT, 'Page title', true),
            'contents' => base::value(PARAM_RAW, 'Page contents or question, HTML', true),
            'answers' => new external_multiple_structure(new external_single_structure([
                'text' => new external_value(PARAM_RAW, 'Answer; for a content page the button label. '
                    . 'Multichoice and truefalse take HTML, the others plain text', VALUE_DEFAULT, ''),
                'response' => new external_value(PARAM_RAW, 'Feedback shown for this answer, HTML', VALUE_DEFAULT, ''),
                'jumpto' => new external_value(
                    PARAM_INT,
                    'Page id to go to, or 0 this page, -1 next page, -9 end of lesson, '
                    . '-40 previous page; default: next page for the first answer, this page for the others',
                    VALUE_OPTIONAL
                ),
                'score' => new external_value(PARAM_INT, 'Score, when the lesson uses custom scoring; default 1 for the '
                    . 'first answer, 0 for the others', VALUE_OPTIONAL),
            ]), 'Answers. The first is the correct one; truefalse takes two: true, then false. '
                . 'For an essay only jumpto and score of the first count', VALUE_DEFAULT, []),
            'afterpageid' => base::value(PARAM_INT, 'Insert after this page; 0 for the first page; empty for the end'),
            'qoption' => base::value(PARAM_BOOL, 'multichoice: several answers are correct; shortanswer: case-sensitive'),
            'horizontal' => base::value(PARAM_BOOL, 'content: show the buttons side by side'),
            'inmenu' => base::value(PARAM_BOOL, 'content: show the page in the lesson menu'),
        ]);
    }

    /**
     * Add the page.
     *
     * @param array $params
     * @return array
     */
    protected static function run(array $params) {
        global $CFG, $DB, $PAGE;
        require_once($CFG->dirroot . '/mod/lesson/locallib.php');
        $context = self::module_context($params['cmid']);
        $cm = get_coursemodule_from_id('lesson', $params['cmid']);
        if (!$cm) {
            throw new \moodle_exception('invalidcoursemodule');
        }
        require_capability('mod/lesson:edit', $context);
        $lesson = new \lesson($DB->get_record('lesson', ['id' => $cm->instance], '*', MUST_EXIST), $cm);
        \lesson_page_type_manager::get($lesson); // Loads the page types and their constants.

        if (!isset(self::TYPES[$params['type']])) {
            throw api_exception::field('type', 'must be one of ' . implode(', ', array_keys(self::TYPES)));
        }
        $type = $params['type'];
        if (trim($params['title']) === '') {
            throw api_exception::field('title', 'required');
        }
        $properties = (object) [
            'title' => $params['title'],
            'contents_editor' => ['text' => $params['contents'], 'format' => FORMAT_HTML, 'itemid' => 0],
            'qtype' => constant('LESSON_PAGE_' . self::TYPES[$type]),
            'pageid' => self::previous_page($lesson, $params['afterpageid']),
            'answer_editor' => [],
            'response_editor' => [],
            'jumpto' => [],
            'score' => [],
        ];
        // Lesson_page::create() tests isset(), so only set the options that are on.
        if (!empty($params['qoption']) && in_array($type, ['multichoice', 'shortanswer'], true)) {
            $properties->qoption = 1;
        }
        if (!empty($params['horizontal']) && $type === 'content') {
            $properties->layout = 1;
        }
        if (!empty($params['inmenu']) && $type === 'content') {
            $properties->display = 1;
        }
        self::add_answers($properties, $lesson, $type, $params['answers']);

        $pageid = module_writer::save(function () use ($properties, $lesson, $context, $PAGE) {
            return \lesson_page::create($properties, $lesson, $context, $PAGE->course->maxbytes)->id;
        });
        return [
            'cmid' => (int) $cm->id,
            'pageid' => (int) $pageid,
            'url' => (new \moodle_url('/mod/lesson/edit.php', ['id' => $cm->id]))->out(false),
            'warnings' => [],
        ];
    }

    /**
     * The page to insert after: lesson_page::create() takes its id, or 0 for the first page.
     *
     * @param \lesson $lesson
     * @param int|null $afterpageid Null for the end.
     * @return int
     */
    private static function previous_page($lesson, $afterpageid) {
        global $DB;
        if ($afterpageid === null) {
            $last = $DB->get_field('lesson_pages', 'id', ['lessonid' => $lesson->id, 'nextpageid' => 0]);
            return $last ? (int) $last : 0;
        }
        if ($afterpageid && !$DB->record_exists('lesson_pages', ['id' => $afterpageid, 'lessonid' => $lesson->id])) {
            throw api_exception::field('afterpageid', 'no such page in this lesson');
        }
        return $afterpageid;
    }

    /**
     * Fill the answer fields of the page editor.
     *
     * @param \stdClass $properties
     * @param \lesson $lesson
     * @param string $type
     * @param array $answers
     */
    private static function add_answers($properties, $lesson, $type, array $answers) {
        global $DB;
        $answers = array_values($answers);
        if ($type === 'essay') {
            // An essay has one answer record that holds only the jump and score.
            $answers = [isset($answers[0]) ? $answers[0] : []];
        } else if ($type === 'truefalse' && count($answers) !== 2) {
            throw api_exception::field('answers', 'truefalse takes two answers: true, then false');
        } else if ($type !== 'content' && !$answers) {
            throw api_exception::field('answers', 'send at least one answer');
        }
        if (count($answers) > $lesson->maxanswers) {
            throw api_exception::field('answers', "the lesson allows {$lesson->maxanswers} answers; "
                . 'raise its maxanswers setting first');
        }
        $editor = in_array($type, ['multichoice', 'truefalse'], true);
        foreach ($answers as $i => $answer) {
            $text = isset($answer['text']) ? trim($answer['text']) : '';
            if ($type !== 'essay' && $text === '') {
                throw api_exception::field("answers[{$i}].text", 'required');
            }
            $properties->answer_editor[$i] = $editor ? ['text' => $text, 'format' => FORMAT_HTML] : $text;
            if (isset($answer['response']) && $answer['response'] !== '') {
                $properties->response_editor[$i] = ['text' => $answer['response'], 'format' => FORMAT_HTML];
            }
            $default = ($i === 0 || $type === 'content') ? LESSON_NEXTPAGE : LESSON_THISPAGE;
            $jumpto = isset($answer['jumpto']) ? $answer['jumpto'] : $default;
            if (
                !in_array($jumpto, self::SPECIAL_JUMPS, true)
                    && !$DB->record_exists('lesson_pages', ['id' => $jumpto, 'lessonid' => $lesson->id])
            ) {
                throw api_exception::field("answers[{$i}].jumpto", 'no such page in this lesson');
            }
            $properties->jumpto[$i] = $jumpto;
            $properties->score[$i] = isset($answer['score']) ? $answer['score'] : ($i === 0 ? 1 : 0);
        }
        if ($type === 'essay') {
            // Lesson_page_type_essay::create_answers() reads only these.
            $properties->answer_editor = [];
        }
    }

    /**
     * The response.
     *
     * @return external_single_structure
     */
    public static function execute_returns() {
        return new external_single_structure([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'pageid' => new external_value(PARAM_INT, 'Lesson page id'),
            'url' => new external_value(PARAM_URL, 'Lesson edit page'),
            'warnings' => new external_multiple_structure(new external_value(PARAM_TEXT, 'Warning')),
        ]);
    }
}
