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

namespace local_learnwise\external;

use local_learnwise\content_testcase;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/learnwise/tests/fixtures/content_testcase.php');

/**
 * Tests for creating and updating assignments, forums and quizzes.
 *
 * @covers     \local_learnwise\external\assign\create
 * @covers     \local_learnwise\external\assign\update
 * @covers     \local_learnwise\external\forum\create
 * @covers     \local_learnwise\external\forum\update
 * @covers     \local_learnwise\external\quiz\create
 * @covers     \local_learnwise\external\quiz\update
 * @covers     \local_learnwise\local\activity\assign
 * @covers     \local_learnwise\local\activity\forum
 * @covers     \local_learnwise\local\activity\quiz
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class graded_activities_test extends content_testcase {
    /**
     * Settings of the submission plugins of an assignment, by plugin and name.
     *
     * @param int $assignid
     * @return array
     */
    private function plugin_config($assignid) {
        global $DB;
        $config = [];
        foreach ($DB->get_records('assign_plugin_config', ['assignment' => $assignid]) as $row) {
            $config["{$row->subtype}_{$row->plugin}_{$row->name}"] = $row->value;
        }
        ksort($config);
        return $config;
    }

    /**
     * An assignment is created with non-default settings.
     */
    public function test_create_assign(): void {
        global $DB;
        $result = $this->create('assign', [
            'name' => 'Essay',
            'intro' => '<p>Write an essay</p>',
            'allowsubmissionsfromdate' => 1893456000,
            'duedate' => 1893542400,
            'cutoffdate' => 1893628800,
            'submissiontypes' => 'onlinetext',
            'wordlimit' => 500,
            'grade' => 40,
            'gradepass' => 20,
            'maxattempts' => 3,
            'attemptreopenmethod' => 'manual',
            'teamsubmission' => true,
            'blindmarking' => true,
            'markingworkflow' => true,
        ]);
        $assign = $DB->get_record('assign', ['id' => $result['instanceid']], '*', MUST_EXIST);
        $this->assertEquals(1893456000, $assign->allowsubmissionsfromdate);
        $this->assertEquals(1893542400, $assign->duedate);
        $this->assertEquals(1893628800, $assign->cutoffdate);
        $this->assertEquals(40, $assign->grade);
        $this->assertEquals(3, $assign->maxattempts);
        $this->assertSame('manual', $assign->attemptreopenmethod);
        $this->assertEquals(1, $assign->teamsubmission);
        $this->assertEquals(1, $assign->blindmarking);
        $this->assertEquals(1, $assign->markingworkflow);
        $config = $this->plugin_config($assign->id);
        $this->assertEquals(1, $config['assignsubmission_onlinetext_enabled']);
        $this->assertEquals(0, $config['assignsubmission_file_enabled']);
        $this->assertEquals(500, $config['assignsubmission_onlinetext_wordlimit']);
        $this->assertEquals(1, $config['assignsubmission_onlinetext_wordlimitenabled']);
        $item = $DB->get_record('grade_items', ['itemmodule' => 'assign', 'iteminstance' => $assign->id]);
        $this->assertEquals(20, $item->gradepass);
        $this->assertEquals(40, $item->grademax);
    }

    /**
     * Without a due date the form default applies, 7 days ahead; 0 turns it off.
     */
    public function test_create_assign_due_date(): void {
        global $DB;
        $result = $this->create('assign', ['name' => 'A']);
        $this->assertGreaterThan(time() + 6 * DAYSECS, $DB->get_field('assign', 'duedate', ['id' => $result['instanceid']]));
        $result = $this->create('assign', ['name' => 'B', 'duedate' => 0]);
        $this->assertEquals(0, $DB->get_field('assign', 'duedate', ['id' => $result['instanceid']]));
    }

    /**
     * Changing the description keeps submission types and every other setting.
     */
    public function test_update_assign_description_only(): void {
        $result = $this->create('assign', ['name' => 'Essay', 'submissiontypes' => 'onlinetext,file', 'maxfiles' => 3,
            'filetypes' => '.pdf', 'wordlimit' => 200, 'grade' => 30, 'duedate' => 1893542400]);
        $before = $this->snapshot($result['cmid']);
        $configbefore = $this->plugin_config($result['instanceid']);

        $this->call('local_learnwise_update_assign', ['cmid' => $result['cmid'], 'intro' => '<p>New instructions</p>']);

        $this->assert_only_changed($before, $this->snapshot($result['cmid']), ['assign' => ['intro' => '<p>New instructions</p>']]);
        $this->assertEquals($configbefore, $this->plugin_config($result['instanceid']));
    }

    /**
     * Submission types and the word limit change; others stay.
     */
    public function test_update_assign_submission_settings(): void {
        $result = $this->create('assign', ['name' => 'Essay', 'submissiontypes' => 'onlinetext,file', 'wordlimit' => 200]);
        $this->call(
            'local_learnwise_update_assign',
            ['cmid' => $result['cmid'], 'wordlimit' => 0, 'maxfiles' => 2]
        );
        $config = $this->plugin_config($result['instanceid']);
        $this->assertEquals(1, $config['assignsubmission_onlinetext_enabled']);
        $this->assertEquals(2, $config['assignsubmission_file_maxfilesubmissions']);
        $this->assertEquals(0, $config['assignsubmission_onlinetext_wordlimitenabled']);

        $this->call('local_learnwise_update_assign', ['cmid' => $result['cmid'], 'submissiontypes' => 'file']);
        $config = $this->plugin_config($result['instanceid']);
        $this->assertEquals(0, $config['assignsubmission_onlinetext_enabled']);
        $this->assertEquals(1, $config['assignsubmission_file_enabled']);
        $this->assertEquals(2, $config['assignsubmission_file_maxfilesubmissions']);
    }

    /**
     * Wrong dates return the form's message, naming the field, and nothing is saved.
     */
    public function test_update_assign_wrong_dates(): void {
        global $DB;
        $result = $this->create('assign', ['name' => 'Essay', 'allowsubmissionsfromdate' => 1893456000, 'duedate' => 0]);
        try {
            $this->call(
                'local_learnwise_update_assign',
                ['cmid' => $result['cmid'], 'name' => 'Changed', 'duedate' => 1800000000]
            );
            $this->fail('Expected an exception');
        } catch (\local_learnwise\api_exception $e) {
            $this->assertStringStartsWith('duedate: ', $e->getMessage());
        }
        $this->assertSame('Essay', $DB->get_field('assign', 'name', ['id' => $result['instanceid']]));
    }

    /**
     * Unknown values are refused with the field name.
     */
    public function test_assign_unknown_values(): void {
        $result = $this->create('assign', ['name' => 'Essay']);
        foreach (['submissiontypes' => 'video', 'attemptreopenmethod' => 'sometimes', 'maxattempts' => 99] as $field => $value) {
            try {
                $this->call('local_learnwise_update_assign', ['cmid' => $result['cmid'], $field => $value]);
                $this->fail("Expected an exception for {$field}");
            } catch (\local_learnwise\api_exception $e) {
                $this->assertStringStartsWith("{$field}: ", $e->getMessage());
            }
        }
    }

    /**
     * A scale is stored as a negative grade.
     */
    public function test_assign_scale(): void {
        global $DB;
        $scale = $this->getDataGenerator()->create_scale(['courseid' => $this->course->id, 'scale' => 'Bad,Good']);
        $result = $this->create('assign', ['name' => 'Essay', 'scaleid' => $scale->id]);
        $this->assertEquals(-$scale->id, $DB->get_field('assign', 'grade', ['id' => $result['instanceid']]));
    }

    /**
     * Activity instructions exist from Moodle 4.0.
     */
    public function test_assign_activity(): void {
        global $DB;
        $result = $this->create('assign', ['name' => 'Essay']);
        if (!$DB->get_manager()->field_exists('assign', 'activity')) {
            $this->expect_field_error('activity');
        }
        $this->call('local_learnwise_update_assign', ['cmid' => $result['cmid'], 'activity' => '<p>Do this</p>']);
        $this->assertSame('<p>Do this</p>', $DB->get_field('assign', 'activity', ['id' => $result['instanceid']]));
    }

    /**
     * A forum is created and updated; its type must be one Moodle offers.
     */
    public function test_forum(): void {
        global $DB;
        $result = $this->create('forum', ['name' => 'Q and A', 'type' => 'qanda', 'maxattachments' => 2, 'forcesubscribe' => 1]);
        $forum = $DB->get_record('forum', ['id' => $result['instanceid']]);
        $this->assertSame('qanda', $forum->type);
        $this->assertEquals(2, $forum->maxattachments);
        $this->assertEquals(1, $forum->forcesubscribe);

        $before = $this->snapshot($result['cmid']);
        $this->call('local_learnwise_update_forum', ['cmid' => $result['cmid'], 'intro' => '<p>Ask here</p>']);
        $this->assert_only_changed($before, $this->snapshot($result['cmid']), ['forum' => ['intro' => '<p>Ask here</p>']]);

        $this->expect_field_error('type');
        $this->call('local_learnwise_update_forum', ['cmid' => $result['cmid'], 'type' => 'chat']);
    }

    /**
     * Forum due dates exist from Moodle 3.8.
     */
    public function test_forum_duedate(): void {
        global $DB;
        $result = $this->create('forum', ['name' => 'F']);
        if (!$DB->get_manager()->field_exists('forum', 'duedate')) {
            $this->expect_field_error('duedate');
        }
        $this->call('local_learnwise_update_forum', ['cmid' => $result['cmid'], 'duedate' => 1893456000]);
        $this->assertEquals(1893456000, $DB->get_field('forum', 'duedate', ['id' => $result['instanceid']]));
    }

    /**
     * A quiz is created with non-default settings.
     */
    public function test_create_quiz(): void {
        global $DB;
        $result = $this->create('quiz', [
            'name' => 'Test',
            'timeopen' => 1893456000,
            'timeclose' => 1893542400,
            'timelimit' => 1800,
            'grade' => 20,
            'attempts' => 2,
            'grademethod' => 4,
            'questionsperpage' => 2,
            'shuffleanswers' => false,
            'navmethod' => 'sequential',
            'preferredbehaviour' => 'immediatefeedback',
            'password' => 'secret',
            'review' => ['marksimmediately' => false, 'rightansweropen' => true],
        ]);
        $quiz = $DB->get_record('quiz', ['id' => $result['instanceid']], '*', MUST_EXIST);
        $this->assertEquals(1893456000, $quiz->timeopen);
        $this->assertEquals(1800, $quiz->timelimit);
        $this->assertEquals(20, $quiz->grade);
        $this->assertEquals(2, $quiz->attempts);
        $this->assertEquals(4, $quiz->grademethod);
        $this->assertEquals(2, $quiz->questionsperpage);
        $this->assertEquals(0, $quiz->shuffleanswers);
        $this->assertSame('sequential', $quiz->navmethod);
        $this->assertSame('immediatefeedback', $quiz->preferredbehaviour);
        $this->assertSame('secret', $quiz->password);
        $this->assertEquals(0, $quiz->reviewmarks & self::review_moment('IMMEDIATELY_AFTER'));
        $this->assertNotEquals(0, $quiz->reviewrightanswer & self::review_moment('LATER_WHILE_OPEN'));
    }

    /**
     * Changing the description of a quiz keeps all other settings and its feedback.
     */
    public function test_update_quiz_description_only(): void {
        global $DB;
        $result = $this->create('quiz', ['name' => 'Test', 'password' => 'secret', 'timelimit' => 600]);
        $before = $this->snapshot($result['cmid'], ['quiz_feedback' => 'quizid']);
        $this->call('local_learnwise_update_quiz', ['cmid' => $result['cmid'], 'intro' => '<p>Good luck</p>']);
        $after = $this->snapshot($result['cmid'], ['quiz_feedback' => 'quizid']);
        // Quiz_update_instance() deletes and inserts the feedback rows again.
        foreach ([&$before, &$after] as &$rows) {
            foreach ($rows['quiz_feedback'] as $row) {
                unset($row->id);
            }
        }
        unset($rows);
        $this->assert_only_changed($before, $after, ['quiz' => ['intro' => '<p>Good luck</p>']]);
        $this->assertSame('secret', $DB->get_field('quiz', 'password', ['id' => $result['instanceid']]));
    }

    /**
     * The maximum grade changes through the grade functions of the quiz.
     */
    public function test_update_quiz_grade(): void {
        global $DB;
        $result = $this->create('quiz', ['name' => 'Test', 'grade' => 10]);
        $this->call('local_learnwise_update_quiz', ['cmid' => $result['cmid'], 'grade' => 25]);
        $this->assertEquals(25, $DB->get_field('quiz', 'grade', ['id' => $result['instanceid']]));
        $this->assertEquals(25, $DB->get_field(
            'grade_items',
            'grademax',
            ['itemmodule' => 'quiz', 'iteminstance' => $result['instanceid']]
        ));
    }

    /**
     * Review options turn off and on.
     */
    public function test_update_quiz_review_options(): void {
        global $DB;
        $result = $this->create('quiz', ['name' => 'Test']);
        $this->call('local_learnwise_update_quiz', ['cmid' => $result['cmid'],
            'review' => ['attemptclosed' => false, 'marksduring' => true]]);
        $quiz = $DB->get_record('quiz', ['id' => $result['instanceid']]);
        $this->assertEquals(0, $quiz->reviewattempt & self::review_moment('AFTER_CLOSE'));
        $this->assertNotEquals(0, $quiz->reviewmarks & self::review_moment('DURING'));
        // Others are kept.
        $this->assertNotEquals(0, $quiz->reviewattempt & self::review_moment('IMMEDIATELY_AFTER'));
    }

    /**
     * A quiz with an uploaded Safe Exam Browser file is refused.
     */
    public function test_update_quiz_with_seb_upload(): void {
        global $DB;
        if (!$DB->get_manager()->table_exists('quizaccess_seb_quizsettings')) {
            $this->markTestSkipped('No Safe Exam Browser before Moodle 3.9');
        }
        $result = $this->create('quiz', ['name' => 'Test']);
        $DB->insert_record('quizaccess_seb_quizsettings', (object) [
            'quizid' => $result['instanceid'], 'cmid' => $result['cmid'], 'templateid' => 0,
            'requiresafeexambrowser' => 3, 'usermodified' => 2, 'timecreated' => 0, 'timemodified' => 0,
        ]);
        $this->expect_field_error('cmid');
        $this->call('local_learnwise_update_quiz', ['cmid' => $result['cmid'], 'name' => 'X']);
    }

    /**
     * A constant of the quiz display options, whose class moved in Moodle 4.2.
     *
     * @param string $name Constant name, such as DURING.
     * @return int
     */
    private static function review_moment($name) {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $class = class_exists('mod_quiz\question\display_options')
            ? 'mod_quiz\question\display_options' : 'mod_quiz_display_options';
        return constant("{$class}::{$name}");
    }
}
