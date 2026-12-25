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
 * Tests of the settings every activity shares: groups, visibility, ID number, restrictions and completion.
 *
 * @covers     \local_learnwise\local\activity\base
 * @covers     \local_learnwise\local\module_writer
 * @covers     \local_learnwise\external\course_module\update_settings
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class activity_settings_test extends content_testcase {
    /** @var int A date in 2030. */
    const DATE = 1893456000;

    /**
     * The group mode and grouping are set on create, and each changes alone on update.
     */
    public function test_group_mode_and_grouping(): void {
        global $DB;
        $grouping = $this->getDataGenerator()->create_grouping(['courseid' => $this->course->id]);
        $result = $this->create('forum', ['name' => 'F', 'groupmode' => SEPARATEGROUPS, 'groupingid' => $grouping->id]);
        $cm = $DB->get_record('course_modules', ['id' => $result['cmid']]);
        $this->assertEquals(SEPARATEGROUPS, $cm->groupmode);
        $this->assertEquals($grouping->id, $cm->groupingid);

        $before = $this->snapshot($result['cmid']);
        $this->call('local_learnwise_update_forum', ['cmid' => $result['cmid'], 'groupmode' => VISIBLEGROUPS]);
        $after = $this->snapshot($result['cmid']);
        $this->assert_only_changed($before, $after, ['course_modules' => ['groupmode' => VISIBLEGROUPS]]);

        $this->call('local_learnwise_update_forum', ['cmid' => $result['cmid'], 'groupingid' => 0]);
        $this->assert_only_changed($after, $this->snapshot($result['cmid']), ['course_modules' => ['groupingid' => 0]]);
    }

    /**
     * A grouping of another course is refused, and nothing changes.
     */
    public function test_grouping_of_another_course(): void {
        global $DB;
        $other = $this->getDataGenerator()->create_course();
        $grouping = $this->getDataGenerator()->create_grouping(['courseid' => $other->id]);
        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $this->course->id]);
        $this->assert_refused('groupingid: no such grouping in this course', function () use ($forum, $grouping) {
            $this->call('local_learnwise_update_forum', ['cmid' => $forum->cmid, 'name' => 'X', 'groupingid' => $grouping->id]);
        });
        $this->assertEquals(0, $DB->get_field('course_modules', 'groupingid', ['id' => $forum->cmid]));
        $this->assertSame($forum->name, $DB->get_field('forum', 'name', ['id' => $forum->id]));
    }

    /**
     * Only the three group modes exist.
     */
    public function test_group_mode_out_of_range(): void {
        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $this->course->id]);
        $this->assert_refused('groupmode: must be 0, 1 or 2', function () use ($forum) {
            $this->call('local_learnwise_update_forum', ['cmid' => $forum->cmid, 'groupmode' => 3]);
        });
    }

    /**
     * Hiding and showing change the visibility only.
     */
    public function test_visibility(): void {
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $before = $this->snapshot($page->cmid);
        $this->call('local_learnwise_update_page', ['cmid' => $page->cmid, 'visible' => false]);
        $hidden = $this->snapshot($page->cmid);
        $this->assert_only_changed($before, $hidden, ['course_modules' => ['visible' => 0, 'visibleold' => 0]]);

        $this->call('local_learnwise_update_page', ['cmid' => $page->cmid, 'visible' => true]);
        $shown = $this->snapshot($page->cmid);
        $this->assert_only_changed($hidden, $shown, ['course_modules' => ['visible' => 1, 'visibleold' => 1]]);
    }

    /**
     * The description is shown on the course page only when asked.
     */
    public function test_show_description(): void {
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $before = $this->snapshot($page->cmid);
        $this->call('local_learnwise_update_page', ['cmid' => $page->cmid, 'showdescription' => true]);
        $this->assert_only_changed($before, $this->snapshot($page->cmid), ['course_modules' => ['showdescription' => 1]]);
    }

    /**
     * The ID number is set and cleared; on a graded activity the grade item takes it too.
     */
    public function test_idnumber(): void {
        global $DB;
        $result = $this->create('assign', ['name' => 'A', 'idnumber' => 'A1']);
        $this->assertSame('A1', $DB->get_field('course_modules', 'idnumber', ['id' => $result['cmid']]));
        $item = ['itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $result['instanceid']];
        $this->assertSame('A1', $DB->get_field('grade_items', 'idnumber', $item));

        $this->call('local_learnwise_update_assign', ['cmid' => $result['cmid'], 'idnumber' => '']);
        $this->assertSame('', $DB->get_field('course_modules', 'idnumber', ['id' => $result['cmid']]));
        $this->assertSame('', (string) $DB->get_field('grade_items', 'idnumber', $item));
    }

    /**
     * Restrictions are set on create, and refused when the site has turned them off.
     */
    public function test_availability(): void {
        global $CFG, $DB;
        $json = '{"op":"&","c":[{"type":"date","d":">=","t":' . self::DATE . '}],"showc":[true]}';
        $result = $this->create('page', ['name' => 'P', 'content' => 'x', 'availability' => $json]);
        $this->assertSame($json, $DB->get_field('course_modules', 'availability', ['id' => $result['cmid']]));

        $CFG->enableavailability = 0;
        $this->assert_refused('availability: restrict access is disabled on this site', function () use ($result) {
            $this->call('local_learnwise_update_page', ['cmid' => $result['cmid'], 'availability' => '']);
        });
        $this->assertSame($json, $DB->get_field('course_modules', 'availability', ['id' => $result['cmid']]));
    }

    /**
     * Restrictions that are not valid JSON are refused.
     */
    public function test_availability_not_json(): void {
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $this->assert_refused('availability: not valid JSON', function () use ($page) {
            $this->call('local_learnwise_update_page', ['cmid' => $page->cmid, 'availability' => 'yes']);
        });
    }

    /**
     * Completion on create: the rule, and the expected date with its calendar event.
     */
    public function test_completion_on_create(): void {
        global $DB;
        $result = $this->create('page', ['name' => 'P', 'content' => 'x',
            'completion' => ['tracking' => COMPLETION_TRACKING_AUTOMATIC, 'view' => true, 'expected' => self::DATE]]);
        $cm = $DB->get_record('course_modules', ['id' => $result['cmid']]);
        $this->assertEquals(COMPLETION_TRACKING_AUTOMATIC, $cm->completion);
        $this->assertEquals(1, $cm->completionview);
        $this->assertEquals(self::DATE, $cm->completionexpected);
        $this->assertSame(['expectcompletionon' => self::DATE], $this->events('page', $result['instanceid']));

        // Clearing the date removes the event.
        $this->call('local_learnwise_update_page', ['cmid' => $result['cmid'], 'completion' => ['expected' => 0]]);
        $this->assertEquals(0, $DB->get_field('course_modules', 'completionexpected', ['id' => $result['cmid']]));
        $this->assertSame([], $this->events('page', $result['instanceid']));
    }

    /**
     * Manual completion needs no rule, also for a label.
     */
    public function test_manual_completion(): void {
        global $DB;
        $result = $this->create('label', ['intro' => 'Hello', 'completion' => ['tracking' => COMPLETION_TRACKING_MANUAL]]);
        $this->assertEquals(COMPLETION_TRACKING_MANUAL, $DB->get_field('course_modules', 'completion', ['id' => $result['cmid']]));
        $this->call('local_learnwise_update_label', ['cmid' => $result['cmid'],
            'completion' => ['tracking' => COMPLETION_TRACKING_NONE]]);
        $this->assertEquals(COMPLETION_TRACKING_NONE, $DB->get_field('course_modules', 'completion', ['id' => $result['cmid']]));
    }

    /**
     * Completion on a grade sets the grade item number; turning it off clears it.
     */
    public function test_completion_on_grade(): void {
        global $DB;
        $result = $this->create('assign', ['name' => 'A', 'grade' => 10,
            'completion' => ['tracking' => COMPLETION_TRACKING_AUTOMATIC, 'usegrade' => true]]);
        $cm = $DB->get_record('course_modules', ['id' => $result['cmid']]);
        $this->assertEquals(COMPLETION_TRACKING_AUTOMATIC, $cm->completion);
        $this->assertSame('0', (string) $cm->completiongradeitemnumber);

        $this->call('local_learnwise_update_assign', ['cmid' => $result['cmid'],
            'completion' => ['usegrade' => false, 'view' => true]]);
        $cm = $DB->get_record('course_modules', ['id' => $result['cmid']]);
        $this->assertNull($cm->completiongradeitemnumber);
        $this->assertEquals(1, $cm->completionview);
    }

    /**
     * Completion on a passing grade exists from Moodle 4.0, and needs a grade to pass.
     */
    public function test_completion_on_passing_grade(): void {
        global $DB;
        $fields = ['name' => 'A', 'grade' => 10, 'gradepass' => 5,
            'completion' => ['tracking' => COMPLETION_TRACKING_AUTOMATIC, 'usegrade' => true, 'passgrade' => true]];
        if (!$DB->get_manager()->field_exists('course_modules', 'completionpassgrade')) {
            $this->assert_refused('completion.passgrade: needs Moodle 4.0 or later', function () use ($fields) {
                $this->create('assign', $fields);
            });
            $this->assertSame(0, $DB->count_records('assign'));
            return;
        }
        $result = $this->create('assign', $fields);
        $this->assertEquals(1, $DB->get_field('course_modules', 'completionpassgrade', ['id' => $result['cmid']]));
        $this->assertEquals(5, $DB->get_field('grade_items', 'gradepass', ['itemtype' => 'mod', 'itemmodule' => 'assign',
            'iteminstance' => $result['instanceid']]));

        // Without a grade to pass the form refuses it.
        $fields['gradepass'] = 0;
        $this->expect_field_error('completionpassgrade');
        $this->create('assign', $fields);
    }

    /**
     * Completion is refused in a course that does not track it, and an unknown tracking value is refused.
     */
    public function test_completion_errors(): void {
        global $DB;
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $this->assert_refused('completion.tracking: must be 0, 1 or 2', function () use ($page) {
            $this->call('local_learnwise_update_page', ['cmid' => $page->cmid, 'completion' => ['tracking' => 3]]);
        });
        $DB->set_field('course', 'enablecompletion', 0, ['id' => $this->course->id]);
        $this->assert_refused('completion: completion tracking is disabled in this course', function () use ($page) {
            $this->call('local_learnwise_update_page', ['cmid' => $page->cmid, 'completion' => ['tracking' => 1]]);
        });
        $this->assertEquals(0, $DB->get_field('course_modules', 'completion', ['id' => $page->cmid]));
    }

    /**
     * Update_module_settings takes the features a graded type supports, and reports one update event.
     */
    public function test_update_settings_on_graded_activity(): void {
        global $DB;
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id]);
        $sink = $this->redirectEvents();
        $this->call('local_learnwise_update_module_settings', ['cmid' => $assign->cmid, 'groupmode' => VISIBLEGROUPS,
            'completion' => ['tracking' => COMPLETION_TRACKING_AUTOMATIC, 'usegrade' => true]]);
        $events = array_filter($sink->get_events(), function ($event) {
            return $event instanceof \core\event\course_module_updated;
        });
        $sink->close();
        $this->assertCount(1, $events);
        $cm = $DB->get_record('course_modules', ['id' => $assign->cmid]);
        $this->assertEquals(VISIBLEGROUPS, $cm->groupmode);
        $this->assertEquals(COMPLETION_TRACKING_AUTOMATIC, $cm->completion);
        $this->assertSame('0', (string) $cm->completiongradeitemnumber);
    }

    /**
     * Update_module_settings moves the expected date event with the date.
     */
    public function test_update_settings_expected_date(): void {
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'completion' => 1]);
        $this->call('local_learnwise_update_module_settings', ['cmid' => $page->cmid,
            'completion' => ['expected' => self::DATE]]);
        $this->assertSame(['expectcompletionon' => self::DATE], $this->events('page', $page->id));
        $this->call('local_learnwise_update_module_settings', ['cmid' => $page->cmid, 'completion' => ['expected' => 0]]);
        $this->assertSame([], $this->events('page', $page->id));
    }

    /**
     * Update_module_settings gives a graded activity's grade item the new ID number, as the edit form does.
     */
    public function test_update_settings_idnumber_of_graded_activity(): void {
        global $DB;
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id]);
        $this->call('local_learnwise_update_module_settings', ['cmid' => $assign->cmid, 'idnumber' => 'A9']);
        $this->assertSame('A9', $DB->get_field('course_modules', 'idnumber', ['id' => $assign->cmid]));
        $this->assertSame('A9', $DB->get_field('grade_items', 'idnumber', ['itemtype' => 'mod', 'itemmodule' => 'assign',
            'iteminstance' => $assign->id]));
    }
}
