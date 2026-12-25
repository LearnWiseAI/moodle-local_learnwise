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
use local_learnwise\external\content_api;
use local_learnwise\local\activity\base;

/**
 * The questions of a quiz, with their answers, for the teachers who manage it.
 *
 * Core returns question text only inside a student's attempt.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_questions extends content_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'cmid' => base::value(PARAM_INT, 'Course module id of the quiz', true),
        ]);
    }

    /**
     * The slots of a quiz: slot, page, maxmark, questionid and qtype ("random" for a random slot).
     *
     * @param \stdClass $quiz
     * @param \context_module $context
     * @return \stdClass[]
     */
    public static function slots($quiz, $context) {
        global $DB;
        if (class_exists('mod_quiz\question\bank\qbank_helper')) {
            // Moodle 4.0 and later: questions are linked to slots through question_references.
            $slots = [];
            foreach (\mod_quiz\question\bank\qbank_helper::get_question_structure($quiz->id, $context) as $slot) {
                $slots[] = (object) [
                    'slot' => $slot->slot,
                    'page' => $slot->page,
                    'maxmark' => $slot->maxmark,
                    'questionid' => $slot->qtype === 'random' ? null : $slot->questionid,
                    'qtype' => $slot->qtype,
                ];
            }
            return $slots;
        }
        return array_values($DB->get_records_sql(
            'SELECT s.slot, s.page, s.maxmark, q.id AS questionid, q.qtype
               FROM {quiz_slots} s
               JOIN {question} q ON q.id = s.questionid
              WHERE s.quizid = ?
           ORDER BY s.slot',
            [$quiz->id]
        ));
    }

    /**
     * Return the questions.
     *
     * @param array $params
     * @return array
     */
    protected static function run(array $params) {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');
        $context = self::module_context($params['cmid']);
        $cm = get_coursemodule_from_id('quiz', $params['cmid']);
        if (!$cm) {
            throw new \moodle_exception('invalidcoursemodule');
        }
        // The response contains the correct answers.
        require_capability('mod/quiz:manage', $context);
        $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);

        $questions = [];
        foreach (self::slots($quiz, $context) as $slot) {
            $question = [
                'slot' => (int) $slot->slot,
                'page' => (int) $slot->page,
                'maxmark' => (float) $slot->maxmark,
                'qtype' => $slot->qtype,
            ];
            if ($slot->qtype !== 'random' && $slot->questionid) {
                // Random slots have no fixed question.
                $data = \question_bank::load_question_data($slot->questionid);
                $answers = [];
                if (!empty($data->options->answers)) {
                    foreach ($data->options->answers as $answer) {
                        $answers[] = [
                            'text' => $answer->answer,
                            'fraction' => (float) $answer->fraction,
                            'feedback' => (string) $answer->feedback,
                        ];
                    }
                }
                $question += [
                    'questionid' => (int) $data->id,
                    'name' => $data->name,
                    'questiontext' => $data->questiontext,
                    'generalfeedback' => (string) $data->generalfeedback,
                    'answers' => $answers,
                ];
            }
            $questions[] = $question;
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
                'slot' => new external_value(PARAM_INT, 'Slot number'),
                'page' => new external_value(PARAM_INT, 'Page number'),
                'maxmark' => new external_value(PARAM_FLOAT, 'Mark of the slot'),
                'qtype' => new external_value(PARAM_PLUGIN, 'Question type, "random" for a random question'),
                'questionid' => new external_value(PARAM_INT, 'Question id; not for random slots', VALUE_OPTIONAL),
                'name' => new external_value(PARAM_TEXT, 'Question name', VALUE_OPTIONAL),
                'questiontext' => new external_value(PARAM_RAW, 'Question text, HTML as stored', VALUE_OPTIONAL),
                'generalfeedback' => new external_value(PARAM_RAW, 'General feedback, HTML as stored', VALUE_OPTIONAL),
                'answers' => new external_multiple_structure(new external_single_structure([
                    'text' => new external_value(PARAM_RAW, 'Answer'),
                    'fraction' => new external_value(PARAM_FLOAT, 'Fraction of the mark, 1 = correct'),
                    'feedback' => new external_value(PARAM_RAW, 'Feedback for this answer'),
                ]), 'Answers, for the types that have them', VALUE_OPTIONAL),
            ])),
        ]);
    }
}
