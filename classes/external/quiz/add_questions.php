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

namespace local_learnwise\external\quiz;

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_learnwise\api_exception;
use local_learnwise\external\content_api;
use local_learnwise\local\activity\base;

/**
 * Import questions in GIFT or Moodle XML format into a quiz.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_questions extends content_api {
    /** @var string[] Accepted formats and their question format plugin. */
    const FORMATS = ['gift' => 'gift', 'xml' => 'xml'];

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'cmid' => base::value(PARAM_INT, 'Course module id of the quiz', true),
            'format' => base::value(PARAM_ALPHA, 'gift or xml', true),
            'data' => base::value(PARAM_RAW, 'The questions as text', true),
            'maxmark' => base::value(PARAM_FLOAT, 'Mark for each question; default: the mark in the data'),
        ]);
    }

    /**
     * Import the questions into the question bank of the quiz and add them at the end of the quiz.
     *
     * @param array $params
     * @return array
     */
    protected static function run(array $params) {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        require_once($CFG->libdir . '/questionlib.php');
        require_once($CFG->dirroot . '/question/format.php');

        $context = self::module_context($params['cmid']);
        $cm = get_coursemodule_from_id('quiz', $params['cmid']);
        if (!$cm) {
            throw new \moodle_exception('invalidcoursemodule');
        }
        require_capability('mod/quiz:manage', $context);
        require_capability('moodle/question:add', $context);
        if (!isset(self::FORMATS[$params['format']])) {
            throw api_exception::field('format', 'must be gift or xml');
        }
        $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
        $quiz->cmid = $cm->id;
        if (quiz_has_attempts($quiz->id)) {
            throw api_exception::field('cmid', 'the quiz already has attempts');
        }
        if (isset($params['maxmark']) && $params['maxmark'] < 0) {
            throw api_exception::field('maxmark', 'must be 0 or more');
        }
        $course = get_course($cm->course);

        $format = self::FORMATS[$params['format']];
        require_once($CFG->dirroot . "/question/format/{$format}/format.php");
        $path = make_request_directory() . "/questions.{$format}";
        file_put_contents($path, $params['data']);

        $transaction = $DB->start_delegated_transaction();
        ob_start();
        try {
            // Question_make_default_categories() is deprecated in 5.0, when question_get_default_category()
            // gets its second parameter; phpstan.neon ignores the argument count before 5.0.
            $category = $CFG->branch >= 500
                ? question_get_default_category($context->id, true)
                : question_make_default_categories([$context]);
            $class = "qformat_{$format}";
            $importer = new $class();
            $importer->setCategory($category);
            $importer->setContexts([$context]);
            $importer->setCourse($course);
            $importer->setFilename($path);
            $importer->setRealfilename("questions.{$format}");
            $importer->setMatchgrades('error');
            $importer->setCatfromfile(false);
            $importer->setContextfromfile(false);
            $importer->setStoponerror(true);
            /* @phpstan-ignore function.alreadyNarrowedType (not before Moodle 4.0) */
            if (method_exists($importer, 'set_display_progress')) {
                $importer->set_display_progress(false);
            }
            $ok = $importer->importpreprocess() && $importer->importprocess() && $importer->importpostprocess();
            $output = trim(html_to_text(ob_get_contents(), 0, false));
            if (!$ok || empty($importer->questionids)) {
                // Moodle 3.9 returns true even when parsing failed.
                throw api_exception::field('data', $output !== '' ? $output : 'no questions found');
            }
            foreach ($importer->questionids as $questionid) {
                quiz_add_quiz_question($questionid, $quiz, 0, isset($params['maxmark']) ? $params['maxmark'] : null);
            }
            if (class_exists('mod_quiz\quiz_settings')) {
                \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
            } else {
                // Removed in Moodle 5.2; phpstan.neon ignores the version-dependent error.
                quiz_update_sumgrades($quiz);
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            if (!$transaction->is_disposed()) {
                $transaction->rollback($e);
            }
            throw $e;
        } finally {
            ob_end_clean();
        }

        $questions = [];
        [$insql, $inparams] = $DB->get_in_or_equal($importer->questionids);
        $records = $DB->get_records_select('question', "id {$insql}", $inparams, '', 'id, name, qtype');
        foreach (get_questions::slots($quiz, $context) as $slot) {
            if (isset($slot->questionid) && isset($records[$slot->questionid])) {
                $record = $records[$slot->questionid];
                $questions[] = ['slot' => (int) $slot->slot, 'id' => (int) $record->id, 'name' => $record->name,
                    'qtype' => $record->qtype];
            }
        }
        return ['cmid' => (int) $cm->id, 'questions' => $questions];
    }

    /**
     * The response.
     *
     * @return external_single_structure
     */
    public static function execute_returns() {
        return new external_single_structure([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'questions' => new external_multiple_structure(new external_single_structure([
                'slot' => new external_value(PARAM_INT, 'Slot in the quiz'),
                'id' => new external_value(PARAM_INT, 'Question id'),
                'name' => new external_value(PARAM_TEXT, 'Question name'),
                'qtype' => new external_value(PARAM_PLUGIN, 'Question type'),
            ]), 'The questions added'),
        ]);
    }
}
