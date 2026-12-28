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
 * Tests of the settings of each activity type: one setting at a time, grades, dates and their
 * calendar events, and the checks of the edit forms.
 *
 * @covers     \local_learnwise\local\activity\assign
 * @covers     \local_learnwise\local\activity\book
 * @covers     \local_learnwise\local\activity\choice
 * @covers     \local_learnwise\local\activity\data
 * @covers     \local_learnwise\local\activity\feedback
 * @covers     \local_learnwise\local\activity\forum
 * @covers     \local_learnwise\local\activity\glossary
 * @covers     \local_learnwise\local\activity\lesson
 * @covers     \local_learnwise\local\activity\lti
 * @covers     \local_learnwise\local\activity\page
 * @covers     \local_learnwise\local\activity\quiz
 * @covers     \local_learnwise\local\activity\url
 * @covers     \local_learnwise\local\activity\wiki
 * @covers     \local_learnwise\local\module_writer
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class activity_options_test extends content_testcase {
    /** @var int A date in 2030. */
    const OPEN = 1893456000;

    /** @var int A day later. */
    const CLOSE = 1893542400;

    /** @var array Fields each type needs on create. */
    const REQUIRED = [
        'page' => ['content' => '<p>x</p>'],
        'url' => ['externalurl' => 'https://moodle.org/'],
        'choice' => ['options' => [['text' => 'Yes'], ['text' => 'No']]],
        'lti' => ['toolurl' => 'https://tool.example.com/launch'],
        'wiki' => ['firstpagetitle' => 'Start'],
    ];

    /**
     * Create an activity with the fields it needs.
     *
     * @param string $modname
     * @param array $fields
     * @return array The response.
     */
    private function create_with($modname, array $fields = []) {
        $required = isset(self::REQUIRED[$modname]) ? self::REQUIRED[$modname] : [];
        return $this->create($modname, ['name' => 'Original'] + $fields + $required);
    }

    /**
     * One setting per case: the type, fields to create it with, the update, and what must change.
     *
     * @return array
     */
    public static function setting_provider(): array {
        return [
            'assign cutoffdate' => ['assign', ['duedate' => self::OPEN], ['cutoffdate' => self::CLOSE],
                ['assign' => ['cutoffdate' => self::CLOSE]]],
            'assign maxattempts' => ['assign', ['attemptreopenmethod' => 'manual'], ['maxattempts' => 4],
                ['assign' => ['maxattempts' => 4]]],
            'assign teamsubmission' => ['assign', [], ['teamsubmission' => true], ['assign' => ['teamsubmission' => 1]]],
            'assign blindmarking' => ['assign', [], ['blindmarking' => true], ['assign' => ['blindmarking' => 1]]],
            'assign markingworkflow' => ['assign', [], ['markingworkflow' => true], ['assign' => ['markingworkflow' => 1]]],
            'forum maxattachments' => ['forum', ['maxattachments' => 1], ['maxattachments' => 5],
                ['forum' => ['maxattachments' => 5]]],
            'forum forcesubscribe' => ['forum', [], ['forcesubscribe' => 3], ['forum' => ['forcesubscribe' => 3]]],
            'quiz timelimit' => ['quiz', ['timelimit' => 600], ['timelimit' => 900], ['quiz' => ['timelimit' => 900]]],
            'quiz attempts' => ['quiz', [], ['attempts' => 3], ['quiz' => ['attempts' => 3]]],
            'quiz grademethod' => ['quiz', [], ['grademethod' => 4], ['quiz' => ['grademethod' => 4]]],
            'quiz navmethod' => ['quiz', [], ['navmethod' => 'sequential'], ['quiz' => ['navmethod' => 'sequential']]],
            'quiz shuffleanswers' => ['quiz', ['shuffleanswers' => true], ['shuffleanswers' => false],
                ['quiz' => ['shuffleanswers' => 0]]],
            'quiz preferredbehaviour' => ['quiz', [], ['preferredbehaviour' => 'interactive'],
                ['quiz' => ['preferredbehaviour' => 'interactive']]],
            'quiz password cleared' => ['quiz', ['password' => 'secret'], ['password' => ''], ['quiz' => ['password' => '']]],
            'book numbering' => ['book', ['numbering' => 1], ['numbering' => 0], ['book' => ['numbering' => 0]]],
            'book customtitles' => ['book', [], ['customtitles' => true], ['book' => ['customtitles' => 1]]],
            'choice allowupdate' => ['choice', [], ['allowupdate' => true], ['choice' => ['allowupdate' => 1]]],
            'choice allowmultiple' => ['choice', [], ['allowmultiple' => true], ['choice' => ['allowmultiple' => 1]]],
            'choice limitanswers' => ['choice', [], ['limitanswers' => true], ['choice' => ['limitanswers' => 1]]],
            'feedback anonymous' => ['feedback', ['anonymous' => 1], ['anonymous' => 2], ['feedback' => ['anonymous' => 2]]],
            'feedback multiple_submit' => ['feedback', [], ['multiple_submit' => true], ['feedback' => ['multiple_submit' => 1]]],
            'glossary entbypage' => ['glossary', ['entbypage' => 25], ['entbypage' => 5], ['glossary' => ['entbypage' => 5]]],
            'glossary displayformat' => ['glossary', ['displayformat' => 'continuous'], ['displayformat' => 'dictionary'],
                ['glossary' => ['displayformat' => 'dictionary']]],
            'data maxentries' => ['data', [], ['maxentries' => 3], ['data' => ['maxentries' => 3]]],
            'data requiredentries' => ['data', [], ['requiredentries' => 2], ['data' => ['requiredentries' => 2]]],
            'data approval off' => ['data', ['approval' => true], ['approval' => false], ['data' => ['approval' => 0]]],
            'lesson timelimit' => ['lesson', [], ['timelimit' => 600], ['lesson' => ['timelimit' => 600]]],
            'lesson maxattempts' => ['lesson', ['maxattempts' => 5], ['maxattempts' => 2], ['lesson' => ['maxattempts' => 2]]],
            'lti custom parameters' => ['lti', ['instructorchoiceacceptgrades' => false, 'instructorcustomparameters' => 'a=1'],
                ['instructorcustomparameters' => 'b=2'], ['lti' => ['instructorcustomparameters' => 'b=2']]],
            'url externalurl' => ['url', [], ['externalurl' => 'https://example.org/page'],
                ['url' => ['externalurl' => 'https://example.org/page']]],
            'url display open' => ['url', [], ['display' => 5],
                // Url_update_instance() keeps the print intro option only for the modes that show the page.
                ['url' => ['display' => 5, 'displayoptions' => serialize([])]]],
            'page name' => ['page', [], ['name' => 'Renamed'], ['page' => ['name' => 'Renamed']]],
            'wiki name' => ['wiki', ['wikimode' => 'individual'], ['name' => 'Renamed'], ['wiki' => ['name' => 'Renamed']]],
        ];
    }

    /**
     * Changing one setting changes that setting only.
     *
     * @dataProvider setting_provider
     * @param string $modname
     * @param array $create Fields to create the activity with.
     * @param array $update Fields to update.
     * @param array $changed Table => property => expected value.
     */
    public function test_one_setting($modname, array $create, array $update, array $changed): void {
        $result = $this->create_with($modname, $create);
        $tables = $modname === 'choice' ? ['choice_options' => 'choiceid'] : [];
        $before = $this->snapshot($result['cmid'], $tables);
        $this->call("local_learnwise_update_{$modname}", ['cmid' => $result['cmid']] + $update);
        $this->assert_only_changed($before, $this->snapshot($result['cmid'], $tables), $changed);
    }

    /**
     * Each date type: fields to create it with, the date field to move, and the events that must exist.
     *
     * @return array
     */
    public static function dates_provider(): array {
        return [
            'assign' => ['assign', ['duedate' => self::OPEN, 'gradingduedate' => self::CLOSE], 'gradingduedate',
                ['due' => self::OPEN, 'gradingdue' => self::CLOSE]],
            'quiz' => ['quiz', ['timeopen' => self::OPEN, 'timeclose' => self::CLOSE], 'timeclose',
                ['close' => self::CLOSE, 'open' => self::OPEN]],
            'choice' => ['choice', ['timeopen' => self::OPEN, 'timeclose' => self::CLOSE], 'timeclose',
                ['close' => self::CLOSE, 'open' => self::OPEN]],
            'feedback' => ['feedback', ['timeopen' => self::OPEN, 'timeclose' => self::CLOSE], 'timeclose',
                ['close' => self::CLOSE, 'open' => self::OPEN]],
            'forum' => ['forum', ['duedate' => self::OPEN, 'cutoffdate' => self::CLOSE], 'duedate', ['due' => self::OPEN]],
        ];
    }

    /**
     * Dates create their calendar events, which follow the date and go when it is turned off.
     *
     * @dataProvider dates_provider
     * @param string $modname
     * @param array $create Fields to create the activity with.
     * @param string $field The date field to move.
     * @param array $events Event type => start time.
     */
    public function test_dates_and_calendar_events($modname, array $create, $field, array $events): void {
        global $DB;
        if ($modname === 'forum' && !$DB->get_manager()->field_exists('forum', 'duedate')) {
            $this->markTestSkipped('Forum dates exist from Moodle 3.8');
        }
        $result = $this->create_with($modname, $create);
        ksort($events);
        $this->assertSame($events, $this->events($modname, $result['instanceid']));
        $this->assertEquals($create[$field], $DB->get_field($modname, $field, ['id' => $result['instanceid']]));

        // The event whose date moved, and the other events, which stay.
        $type = array_search($create[$field], $events);
        $this->call("local_learnwise_update_{$modname}", ['cmid' => $result['cmid'], $field => $create[$field] + DAYSECS]);
        $moved = $events;
        $moved[$type] = $create[$field] + DAYSECS;
        $this->assertSame($moved, $this->events($modname, $result['instanceid']));

        $this->call("local_learnwise_update_{$modname}", ['cmid' => $result['cmid'], $field => 0]);
        unset($moved[$type]);
        $this->assertSame($moved, $this->events($modname, $result['instanceid']));
        $this->assertEquals(0, $DB->get_field($modname, $field, ['id' => $result['instanceid']]));
    }

    /**
     * A close date before the open date is refused by the form, and nothing is created.
     */
    public function test_close_before_open(): void {
        global $DB;
        foreach (['quiz', 'choice', 'feedback'] as $modname) {
            try {
                $this->create_with($modname, ['timeopen' => self::CLOSE, 'timeclose' => self::OPEN]);
                $this->fail("Expected an error for {$modname}");
            } catch (\local_learnwise\api_exception $e) {
                $this->assertStringStartsWith('timeclose: ', $e->getMessage(), $modname);
            }
            $this->assertSame(0, $DB->count_records($modname), $modname);
        }
    }

    /**
     * Values a drop-down of the form does not offer are refused, naming the field.
     */
    public function test_values_not_offered(): void {
        $cases = [
            ['book', 'numbering', 99],
            ['forum', 'forcesubscribe', 9],
            ['forum', 'type', 'chat'],
            ['quiz', 'grademethod', 9],
            ['quiz', 'navmethod', 'random'],
            ['quiz', 'preferredbehaviour', 'nosuchbehaviour'],
            ['feedback', 'anonymous', 7],
            ['lesson', 'maxattempts', 99],
            ['glossary', 'displayformat', 'nosuchformat'],
            ['url', 'display', 99],
        ];
        foreach ($cases as $case) {
            [$modname, $field, $value] = $case;
            $result = $this->create_with($modname);
            try {
                $this->call("local_learnwise_update_{$modname}", ['cmid' => $result['cmid'], $field => $value]);
                $this->fail("Expected an error for {$modname} {$field}");
            } catch (\local_learnwise\api_exception $e) {
                $this->assertStringStartsWith("{$field}: must be one of ", $e->getMessage(), "{$modname} {$field}");
            }
        }
    }

    /**
     * Empty required fields: the function, its fields, the form element, and the message of its form: the
     * page and wiki forms give their content and first page one, the others have none, so the form shows err_required.
     *
     * @return array
     */
    public static function required_provider(): array {
        return [
            'url without address' => ['url', ['name' => 'U', 'externalurl' => ''], 'externalurl', ['err_required', 'form']],
            'page without name' => ['page', ['name' => '', 'content' => '<p>x</p>'], 'name', ['err_required', 'form']],
            'page without content' => ['page', ['name' => 'P', 'content' => ''], 'page', ['required', 'moodle']],
            'wiki without first page' => ['wiki', ['name' => 'W', 'firstpagetitle' => ''], 'firstpagetitle',
                ['required', 'moodle']],
            'assign without name' => ['assign', ['name' => ''], 'name', ['err_required', 'form']],
        ];
    }

    /**
     * A required field of the edit form may not be empty on create, and nothing is created.
     *
     * @dataProvider required_provider
     * @param string $modname
     * @param array $fields
     * @param string $element
     * @param array $string Identifier and component of the message.
     */
    public function test_required_on_create($modname, array $fields, $element, array $string): void {
        global $DB;
        $this->assert_refused("{$element}: " . get_string(...$string), function () use ($modname, $fields) {
            $this->create($modname, $fields);
        });
        $this->assertSame(0, $DB->count_records($modname));
        $this->assertSame(0, $DB->count_records('course_modules', ['course' => $this->course->id]));
    }

    /**
     * A required field may not be emptied on update, and nothing changes.
     */
    public function test_required_on_update(): void {
        $cases = [
            ['url', ['externalurl' => ''], 'externalurl', get_string('err_required', 'form')],
            ['url', ['name' => ''], 'name', get_string('err_required', 'form')],
            ['page', ['content' => ''], 'page', get_string('required')],
            ['quiz', ['name' => '', 'timelimit' => 60], 'name', get_string('err_required', 'form')],
        ];
        foreach ($cases as $case) {
            [$modname, $fields, $element, $message] = $case;
            $result = $this->create_with($modname);
            $before = $this->snapshot($result['cmid']);
            $this->assert_refused("{$element}: {$message}", function () use ($modname, $result, $fields) {
                $this->call("local_learnwise_update_{$modname}", ['cmid' => $result['cmid']] + $fields);
            });
            $this->assertEquals($before, $this->snapshot($result['cmid']), $modname);
        }
    }

    /**
     * An address of spaces only is refused by the parameter type, before the form.
     */
    public function test_url_of_spaces(): void {
        $this->expectException(\invalid_parameter_exception::class);
        $this->create('url', ['name' => 'U', 'externalurl' => '   ']);
    }

    /**
     * The first option of a choice can be deleted: the others move up, as the form requires a first option.
     */
    public function test_choice_delete_first_option(): void {
        global $DB;
        $result = $this->create('choice', ['name' => 'C', 'options' => [['text' => 'A'], ['text' => 'B']]]);
        $ids = array_keys($DB->get_records('choice_options', ['choiceid' => $result['instanceid']], 'id'));
        $this->call('local_learnwise_update_choice', ['cmid' => $result['cmid'], 'options' => [['id' => $ids[0], 'text' => '']]]);
        $options = $DB->get_records('choice_options', ['choiceid' => $result['instanceid']], 'id');
        $this->assertSame([$ids[1]], array_keys($options));
        $this->assertSame('B', $options[$ids[1]]->text);
    }

    /**
     * A new grade reaches the activity and its grade item.
     */
    public function test_grade_changes_reach_the_gradebook(): void {
        global $DB;
        $cases = [
            'assign' => ['grade' => 40],
            'lesson' => ['grade' => 50],
            'lti' => ['grade' => 30, 'instructorchoiceacceptgrades' => true],
            'quiz' => ['grade' => 10],
        ];
        foreach ($cases as $modname => $create) {
            $result = $this->create_with($modname, $create);
            $item = ['itemtype' => 'mod', 'itemmodule' => $modname, 'iteminstance' => $result['instanceid'], 'itemnumber' => 0];
            $this->assertEquals($create['grade'], $DB->get_field('grade_items', 'grademax', $item), $modname);

            // The tool keeps accepting grades, as stored.
            $this->call("local_learnwise_update_{$modname}", ['cmid' => $result['cmid'], 'grade' => 25]);
            $this->assertEquals(25, $DB->get_field($modname, 'grade', ['id' => $result['instanceid']]), $modname);
            $this->assertEquals(25, $DB->get_field('grade_items', 'grademax', $item), $modname);
        }
    }

    /**
     * A scale grades an assignment instead of points.
     */
    public function test_scale(): void {
        global $DB;
        $scale = $this->getDataGenerator()->create_scale(['courseid' => $this->course->id, 'scale' => 'Bad,Good']);
        $result = $this->create('assign', ['name' => 'A', 'scaleid' => $scale->id]);
        $item = $DB->get_record('grade_items', ['itemtype' => 'mod', 'itemmodule' => 'assign',
            'iteminstance' => $result['instanceid']]);
        $this->assertEquals(GRADE_TYPE_SCALE, $item->gradetype);
        $this->assertEquals($scale->id, $item->scaleid);

        // Back to points.
        $this->call('local_learnwise_update_assign', ['cmid' => $result['cmid'], 'grade' => 20]);
        $item = $DB->get_record('grade_items', ['id' => $item->id]);
        $this->assertEquals(GRADE_TYPE_VALUE, $item->gradetype);
        $this->assertEquals(20, $item->grademax);
    }

    /**
     * Wrong grades are refused, and nothing is created.
     */
    public function test_grade_errors(): void {
        global $DB;
        $other = $this->getDataGenerator()->create_course();
        $scale = $this->getDataGenerator()->create_scale(['courseid' => $other->id]);
        $category = $this->getDataGenerator()->create_grade_category(['courseid' => $other->id]);
        $cases = [
            'scaleid: send grade or scaleid, not both' => ['assign', ['grade' => 10, 'scaleid' => $scale->id]],
            'scaleid: no such scale in this course' => ['assign', ['scaleid' => $scale->id]],
            'grade: must be 0 or more' => ['lesson', ['grade' => -5]],
            'gradecategoryid: no such grade category in this course' => ['quiz', ['gradecategoryid' => $category->id]],
        ];
        foreach ($cases as $message => $case) {
            [$modname, $fields] = $case;
            $this->assert_refused($message, function () use ($modname, $fields) {
                $this->create_with($modname, $fields);
            });
            $this->assertSame(0, $DB->count_records($modname), $message);
        }
    }

    /**
     * The grade category and the grade to pass go to the grade item.
     */
    public function test_grade_category_and_grade_to_pass(): void {
        global $DB;
        $category = $this->getDataGenerator()->create_grade_category(['courseid' => $this->course->id]);
        $result = $this->create('quiz', ['name' => 'Q', 'grade' => 10, 'gradecategoryid' => $category->id]);
        $item = ['itemtype' => 'mod', 'itemmodule' => 'quiz', 'iteminstance' => $result['instanceid']];
        $this->assertEquals($category->id, $DB->get_field('grade_items', 'categoryid', $item));

        $this->call('local_learnwise_update_quiz', ['cmid' => $result['cmid'], 'gradepass' => 6]);
        $this->assertEquals(6, $DB->get_field('grade_items', 'gradepass', $item));
        $this->assertEquals(10, $DB->get_field('quiz', 'grade', ['id' => $result['instanceid']]));
        $this->assertEquals($category->id, $DB->get_field('grade_items', 'categoryid', $item));
    }

    /**
     * File submission settings reach the submission plugin; no submission type turns both off.
     */
    public function test_assign_file_settings(): void {
        global $DB;
        $result = $this->create('assign', ['name' => 'A', 'submissiontypes' => 'file', 'maxfiles' => 2,
            'maxsizebytes' => 1048576, 'filetypes' => '.pdf']);
        $config = $DB->get_records_menu('assign_plugin_config', ['assignment' => $result['instanceid'], 'plugin' => 'file',
            'subtype' => 'assignsubmission'], '', 'name, value');
        $this->assertEquals(1, $config['enabled']);
        $this->assertEquals(2, $config['maxfilesubmissions']);
        $this->assertEquals(1048576, $config['maxsubmissionsizebytes']);
        $this->assertSame('.pdf', $config['filetypeslist']);

        $this->call('local_learnwise_update_assign', ['cmid' => $result['cmid'], 'submissiontypes' => '']);
        $enabled = $DB->get_records_menu('assign_plugin_config', ['assignment' => $result['instanceid'],
            'subtype' => 'assignsubmission', 'name' => 'enabled'], '', 'plugin, value');
        $this->assertEquals(0, $enabled['file']);
        $this->assertEquals(0, $enabled['onlinetext']);
    }

    /**
     * Assignment values the API checks itself.
     */
    public function test_assign_errors(): void {
        $result = $this->create('assign', ['name' => 'A']);
        $cases = [
            'wordlimit: must be 0 or more' => ['wordlimit' => -1],
            'submissiontypes: unknown type video' => ['submissiontypes' => 'file,video'],
            'grade: must be 0 or more' => ['grade' => -1],
        ];
        foreach ($cases as $message => $fields) {
            $this->assert_refused($message, function () use ($result, $fields) {
                $this->call('local_learnwise_update_assign', ['cmid' => $result['cmid']] + $fields);
            });
        }
    }

    /**
     * On create, the default grading due date moves after a later due date.
     */
    public function test_assign_grading_due_date_follows_due_date(): void {
        global $DB;
        $result = $this->create('assign', ['name' => 'A', 'duedate' => self::CLOSE]);
        $assign = $DB->get_record('assign', ['id' => $result['instanceid']]);
        if (!get_config('assign', 'gradingduedate_enabled')) {
            $this->assertEquals(0, $assign->gradingduedate);
            return;
        }
        $this->assertEquals(self::CLOSE + 7 * DAYSECS, $assign->gradingduedate);
    }

    /**
     * The review option of the maximum marks exists from Moodle 4.3.
     */
    public function test_quiz_review_max_marks(): void {
        global $DB;
        $result = $this->create('quiz', ['name' => 'Q']);
        $args = ['cmid' => $result['cmid'], 'review' => ['maxmarksduring' => false]];
        if (!$DB->get_manager()->field_exists('quiz', 'reviewmaxmarks')) {
            $this->assert_refused('review.maxmarksduring: needs Moodle 4.3 or later', function () use ($args) {
                $this->call('local_learnwise_update_quiz', $args);
            });
            return;
        }
        $before = $DB->get_field('quiz', 'reviewmaxmarks', ['id' => $result['instanceid']]);
        $this->call('local_learnwise_update_quiz', $args);
        $after = $DB->get_field('quiz', 'reviewmaxmarks', ['id' => $result['instanceid']]);
        $this->assertNotEquals($before, $after);
        $this->assertEquals(0, $after & \mod_quiz\question\display_options::DURING);
    }

    /**
     * Choice values the API checks itself.
     */
    public function test_choice_errors(): void {
        global $DB;
        $result = $this->create_with('choice');
        $ids = array_keys($DB->get_records('choice_options', ['choiceid' => $result['instanceid']], 'id'));
        $cases = [
            'options[0].limit: must be 0 or more' => [['text' => 'More', 'limit' => -1]],
            'options: a choice needs at least one option' => [['id' => $ids[0], 'text' => ''], ['id' => $ids[1], 'text' => '']],
        ];
        foreach ($cases as $message => $options) {
            $this->assert_refused($message, function () use ($result, $options) {
                $this->call('local_learnwise_update_choice', ['cmid' => $result['cmid'], 'options' => $options]);
            });
        }
        $this->assertSame(2, $DB->count_records('choice_options', ['choiceid' => $result['instanceid']]));
    }

    /**
     * Option limits are saved with the options.
     */
    public function test_choice_limits(): void {
        global $DB;
        $result = $this->create('choice', ['name' => 'C', 'limitanswers' => true,
            'options' => [['text' => 'A', 'limit' => 2], ['text' => 'B', 'limit' => 0]]]);
        $limits = $DB->get_records_menu('choice_options', ['choiceid' => $result['instanceid']], 'id', 'text, maxanswers');
        $this->assertEquals(['A' => 2, 'B' => 0], $limits);
    }

    /**
     * With responses, sending the multiple-submit value it already has is not a change.
     */
    public function test_feedback_multiple_submit_unchanged(): void {
        global $DB;
        $result = $this->create('feedback', ['name' => 'F', 'multiple_submit' => true]);
        $DB->insert_record('feedback_completed', (object) ['feedback' => $result['instanceid'], 'userid' => $this->student->id,
            'timemodified' => time(), 'random_response' => 0, 'anonymous_response' => 2, 'courseid' => $this->course->id]);
        $this->call('local_learnwise_update_feedback', ['cmid' => $result['cmid'], 'multiple_submit' => true,
            'name' => 'Renamed']);
        $this->assertSame('Renamed', $DB->get_field('feedback', 'name', ['id' => $result['instanceid']]));
        $this->assertEquals(1, $DB->get_field('feedback', 'multiple_submit', ['id' => $result['instanceid']]));
    }

    /**
     * A glossary shows at least one entry per page.
     */
    public function test_glossary_entries_per_page(): void {
        $result = $this->create('glossary', ['name' => 'G']);
        $this->assert_refused('entbypage: must be 1 or more', function () use ($result) {
            $this->call('local_learnwise_update_glossary', ['cmid' => $result['cmid'], 'entbypage' => 0]);
        });
    }

    /**
     * A tool that accepts grades keeps doing so when the grade changes; a URL must be a URL.
     */
    public function test_lti_and_url_checks(): void {
        global $DB;
        $result = $this->create_with('lti', ['instructorchoiceacceptgrades' => true, 'grade' => 10]);
        $this->call('local_learnwise_update_lti', ['cmid' => $result['cmid'], 'grade' => 20]);
        $lti = $DB->get_record('lti', ['id' => $result['instanceid']]);
        $this->assertEquals(1, $lti->instructorchoiceacceptgrades);
        $this->assertEquals(20, $lti->grade);

        $url = $this->create_with('url');
        $this->expect_field_error('externalurl');
        $this->call('local_learnwise_update_url', ['cmid' => $url['cmid'], 'externalurl' => 'not a url']);
    }

    /**
     * A wiki keeps the mode and first page it was created with.
     */
    public function test_wiki_mode(): void {
        global $DB;
        $result = $this->create('wiki', ['name' => 'W', 'firstpagetitle' => 'Home']);
        $wiki = $DB->get_record('wiki', ['id' => $result['instanceid']]);
        $this->assertSame('collaborative', $wiki->wikimode);
        $this->assertSame('Home', $wiki->firstpagetitle);
        $this->expectException(\invalid_parameter_exception::class);
        $this->call('local_learnwise_update_wiki', ['cmid' => $result['cmid'], 'wikimode' => 'individual']);
    }
}
