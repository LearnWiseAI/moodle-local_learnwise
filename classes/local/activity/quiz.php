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

use core_external\external_single_structure;
use core_external\external_value;
use local_learnwise\api_exception;

/**
 * Fields of a quiz.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz extends base {
    /** @var string Module name. */
    const MODNAME = 'quiz';

    /** @var string[] Review options; maxmarks exists from Moodle 4.3. */
    const REVIEW_OPTIONS = ['attempt', 'correctness', 'maxmarks', 'marks', 'specificfeedback', 'generalfeedback',
        'rightanswer', 'overallfeedback'];

    /** @var string[] When the review options apply. */
    const REVIEW_MOMENTS = ['during', 'immediately', 'open', 'closed'];

    /** @var int settings_provider::USE_SEB_UPLOAD_CONFIG of quizaccess_seb. */
    const SEB_UPLOAD_CONFIG = 3;

    /**
     * Fields of a quiz.
     *
     * @param bool $create
     * @return array
     */
    protected function own_fields($create) {
        $review = [];
        foreach (self::REVIEW_OPTIONS as $option) {
            foreach (self::REVIEW_MOMENTS as $moment) {
                $review[$option . $moment] = new external_value(PARAM_BOOL, "Show {$option} {$moment}", VALUE_OPTIONAL);
            }
        }
        return [
            'timeopen' => self::value(PARAM_INT, 'Opens, Unix time, 0 = off'),
            'timeclose' => self::value(PARAM_INT, 'Closes, Unix time, 0 = off'),
            'timelimit' => self::value(PARAM_INT, 'Time limit in seconds, 0 = none'),
            'grade' => self::value(PARAM_FLOAT, 'Maximum grade'),
            'gradepass' => self::value(PARAM_FLOAT, 'Grade to pass'),
            'gradecategoryid' => self::value(PARAM_INT, 'Grade category id'),
            'attempts' => self::value(PARAM_INT, 'Attempts allowed, 0 = unlimited'),
            'grademethod' => self::value(PARAM_INT, '1 highest, 2 average, 3 first, 4 last'),
            'questionsperpage' => self::value(PARAM_INT, 'Questions per page for new questions, 0 = all on one page'),
            'shuffleanswers' => self::value(PARAM_BOOL, 'Shuffle answers within questions'),
            'navmethod' => self::value(PARAM_ALPHA, 'free or sequential'),
            'preferredbehaviour' => self::value(PARAM_PLUGIN, 'Question behaviour, such as deferredfeedback'),
            'password' => self::value(PARAM_RAW, 'Password to start an attempt, "" for none'),
            'review' => new external_single_structure(
                $review,
                'Review options, named option + moment, such as marksimmediately. Send only those to change',
                VALUE_DEFAULT,
                []
            ),
        ];
    }

    /**
     * Refuse quizzes whose Safe Exam Browser file could be lost on update.
     *
     * Core reads the draft id of an uploaded Safe Exam Browser configuration from the HTTP request.
     *
     * @param \stdClass $cm
     * @param array $params
     */
    public function check_update($cm, array $params) {
        global $DB;
        $dbman = $DB->get_manager();
        if (
            $dbman->table_exists('quizaccess_seb_quizsettings') && $DB->record_exists(
                'quizaccess_seb_quizsettings',
                ['quizid' => $cm->instance, 'requiresafeexambrowser' => self::SEB_UPLOAD_CONFIG]
            )
        ) {
            throw api_exception::field('cmid', 'the quiz uses an uploaded Safe Exam Browser configuration, '
                . 'which this function cannot keep; edit it in Moodle');
        }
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
        global $DB;
        $changes = [];
        $names = ['timeopen', 'timeclose', 'timelimit', 'attempts', 'grademethod', 'questionsperpage', 'navmethod',
            'preferredbehaviour'];
        foreach ($names as $name) {
            if (isset($params[$name])) {
                $changes[$name] = $params[$name];
            }
        }
        if (isset($params['shuffleanswers'])) {
            $changes['shuffleanswers'] = (int) $params['shuffleanswers'];
        }
        if (isset($params['password'])) {
            $changes['quizpassword'] = $params['password']; // The form field, read by quiz_process_options().
        }
        // On update, quiz_update_instance() keeps the stored grade: after_save() changes it.
        $grades = $create ? $params : array_diff_key($params, ['grade' => 1]);
        $changes += assign::grade_changes($grades, $data->course);
        if (!empty($params['review'])) {
            $hasmaxmarks = $DB->get_manager()->field_exists('quiz', 'reviewmaxmarks');
            foreach ($params['review'] as $name => $on) {
                if (!$hasmaxmarks && strpos($name, 'maxmarks') === 0) {
                    throw api_exception::field("review.{$name}", 'needs Moodle 4.3 or later');
                }
                if ($on) {
                    $changes[$name] = 1;
                } else {
                    // Moodle 3.4 tests isset(), so 0 would still count as on.
                    unset($data->$name);
                }
            }
        }
        return $changes;
    }

    /**
     * Change the maximum grade, which quiz_update_instance() does not do.
     *
     * @param \stdClass $saved
     * @param array $params
     * @param bool $create
     * @return array
     */
    public function after_save(\stdClass $saved, array $params, $create) {
        global $CFG, $DB;
        if ($create || !isset($params['grade'])) {
            return [];
        }
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $quiz = $DB->get_record('quiz', ['id' => $saved->instance], '*', MUST_EXIST);
        if (class_exists('mod_quiz\quiz_settings')) {
            \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->update_quiz_maximum_grade($params['grade']);
        } else {
            $quiz->instance = $quiz->id; // Quiz_set_grade() reads both.
            $quiz->cmidnumber = $saved->cmidnumber;
            // Removed in Moodle 5.2; phpstan.neon ignores the version-dependent error.
            quiz_set_grade($params['grade'], $quiz);
        }
        return [];
    }
}
