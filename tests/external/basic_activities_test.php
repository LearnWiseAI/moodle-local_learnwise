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
 * Tests for creating and updating pages, labels and URLs.
 *
 * @covers     \local_learnwise\external\page\create
 * @covers     \local_learnwise\external\page\update
 * @covers     \local_learnwise\external\label\create
 * @covers     \local_learnwise\external\label\update
 * @covers     \local_learnwise\external\url\create
 * @covers     \local_learnwise\external\url\update
 * @covers     \local_learnwise\local\activity\base
 * @covers     \local_learnwise\local\module_writer
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class basic_activities_test extends content_testcase {
    /**
     * A page is created with its content and the common settings.
     */
    public function test_create_page(): void {
        global $DB;
        $result = $this->create('page', [
            'name' => 'Week 1 reading',
            'intro' => '<p>Read this</p>',
            'content' => '<p>Chapter one</p>',
            'visible' => false,
            'idnumber' => 'P1',
            'showdescription' => true,
        ]);
        $page = $DB->get_record('page', ['id' => $result['instanceid']], '*', MUST_EXIST);
        $cm = $DB->get_record('course_modules', ['id' => $result['cmid']], '*', MUST_EXIST);
        $this->assertSame('Week 1 reading', $page->name);
        $this->assertSame('<p>Chapter one</p>', $page->content);
        $this->assertEquals(FORMAT_HTML, $page->contentformat);
        $this->assertSame('<p>Read this</p>', $page->intro);
        $this->assertEquals(0, $cm->visible);
        $this->assertSame('P1', $cm->idnumber);
        $this->assertEquals(1, $cm->showdescription);
        $this->assertEquals($this->section_id(1), $cm->section);
        $this->assertStringContainsString('/mod/page/view.php?id=' . $cm->id, $result['url']);
        $this->assertSame([], $result['warnings']);
    }

    /**
     * Changing the content of a page leaves every other setting as it was.
     */
    public function test_update_page_content_only(): void {
        $page = $this->getDataGenerator()->create_module('page', [
            'course' => $this->course->id, 'display' => RESOURCELIB_DISPLAY_POPUP, 'popupwidth' => 700, 'popupheight' => 500,
            'printintro' => 0, 'printlastmodified' => 0,
        ]);
        $before = $this->snapshot($page->cmid);
        $this->call('local_learnwise_update_page', ['cmid' => $page->cmid, 'content' => '<p>New</p>']);
        $after = $this->snapshot($page->cmid);
        $this->assert_only_changed($before, $after, ['page' => ['content' => '<p>New</p>', 'contentformat' => FORMAT_HTML]]);
    }

    /**
     * Links that a read endpoint returned become @@PLUGINFILE@@ again.
     */
    public function test_update_page_restores_file_links(): void {
        global $CFG, $DB;
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $context = \context_module::instance($page->cmid);
        $html = '<img src="' . $CFG->wwwroot . '/local/learnwise/api/file.php/' . $context->id . '/mod_page/content/3/a.png">'
            . '<img src="' . $CFG->wwwroot . '/pluginfile.php/' . $context->id . '/mod_page/intro/b.png">';
        $this->call('local_learnwise_update_page', ['cmid' => $page->cmid, 'content' => $html, 'intro' => $html]);
        $record = $DB->get_record('page', ['id' => $page->id]);
        $this->assertStringContainsString('src="@@PLUGINFILE@@/a.png"', $record->content);
        $this->assertStringContainsString('/mod_page/intro/b.png', $record->content);
        $this->assertStringContainsString('src="@@PLUGINFILE@@/b.png"', $record->intro);
    }

    /**
     * A student may not update.
     */
    public function test_student_cannot_update(): void {
        global $DB;
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'name' => 'Old']);
        $this->setUser($this->student);
        try {
            $this->call('local_learnwise_update_page', ['cmid' => $page->cmid, 'name' => 'New']);
            $this->fail('Expected an exception');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        $this->assertSame('Old', $DB->get_field('page', 'name', ['id' => $page->id]));
    }

    /**
     * A student may not create.
     */
    public function test_student_cannot_create(): void {
        global $DB;
        $this->setUser($this->student);
        try {
            $this->create('page', ['name' => 'X', 'content' => 'Y']);
            $this->fail('Expected an exception');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('page'));
    }

    /**
     * An activity of another type is refused.
     */
    public function test_update_wrong_type(): void {
        $url = $this->getDataGenerator()->create_module('url', ['course' => $this->course->id]);
        $this->expectException(\moodle_exception::class);
        $this->call('local_learnwise_update_page', ['cmid' => $url->cmid, 'name' => 'X']);
    }

    /**
     * The activity is inserted before another one of the section.
     */
    public function test_create_before_another_activity(): void {
        global $DB;
        $first = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'section' => 1]);
        $second = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'section' => 1]);
        $result = $this->create('page', ['name' => 'Inserted', 'content' => 'x', 'beforecmid' => $second->cmid]);
        $sequence = $DB->get_field('course_sections', 'sequence', ['id' => $this->section_id(1)]);
        $this->assertSame(implode(',', [$first->cmid, $result['cmid'], $second->cmid]), $sequence);
    }

    /**
     * Before must be an activity of the same section.
     */
    public function test_create_before_activity_of_another_section(): void {
        $other = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'section' => 2]);
        $this->expect_field_error('beforecmid');
        $this->create('page', ['name' => 'X', 'content' => 'x', 'beforecmid' => $other->cmid]);
    }

    /**
     * A section of another course is refused.
     */
    public function test_create_in_section_of_another_course(): void {
        $other = $this->getDataGenerator()->create_course();
        $sectionid = (int) \course_get_format($other)->get_section(0)->id;
        $this->expect_field_error('sectionid');
        $this->call(
            'local_learnwise_create_page',
            ['courseid' => $this->course->id, 'sectionid' => $sectionid, 'name' => 'X', 'content' => 'x']
        );
    }

    /**
     * Restrictions are checked, set and cleared.
     */
    public function test_availability(): void {
        global $DB;
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $json = '{"op":"&","c":[{"type":"date","d":">=","t":1893456000}],"showc":[true]}';
        $this->call('local_learnwise_update_page', ['cmid' => $page->cmid, 'availability' => $json]);
        $this->assertSame($json, $DB->get_field('course_modules', 'availability', ['id' => $page->cmid]));

        $this->call('local_learnwise_update_page', ['cmid' => $page->cmid, 'availability' => '']);
        $this->assertNull($DB->get_field('course_modules', 'availability', ['id' => $page->cmid]));

        try {
            $this->call('local_learnwise_update_page', ['cmid' => $page->cmid, 'availability' => '{"op":"?"}']);
            $this->fail('Expected an exception');
        } catch (\local_learnwise\api_exception $e) {
            $this->assertStringStartsWith('availability: ', $e->getMessage());
        }
    }

    /**
     * A wrong value saves nothing, and the message names the field.
     */
    public function test_invalid_idnumber_saves_nothing(): void {
        global $DB;
        $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'idnumber' => 'TAKEN']);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'name' => 'Old']);
        try {
            $this->call('local_learnwise_update_page', ['cmid' => $page->cmid, 'name' => 'New', 'idnumber' => 'TAKEN']);
            $this->fail('Expected an exception');
        } catch (\local_learnwise\api_exception $e) {
            $this->assertStringStartsWith('cmidnumber: ', $e->getMessage());
        }
        $this->assertSame('Old', $DB->get_field('page', 'name', ['id' => $page->id]));
    }

    /**
     * Completion can be set when no student has completion data, and needs a reset afterwards.
     */
    public function test_completion_with_and_without_reset(): void {
        global $DB;
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'completion' => 1]);
        $result = $this->call('local_learnwise_update_page', ['cmid' => $page->cmid,
            'completion' => ['tracking' => COMPLETION_TRACKING_AUTOMATIC, 'view' => true]]);
        $cm = $DB->get_record('course_modules', ['id' => $result['cmid']]);
        $this->assertEquals(COMPLETION_TRACKING_AUTOMATIC, $cm->completion);
        $this->assertEquals(1, $cm->completionview);

        // A student completes it.
        $cminfo = get_fast_modinfo($this->course)->get_cm($page->cmid);
        $completion = new \completion_info($this->course);
        $completion->set_module_viewed($cminfo, $this->student->id);
        $this->assertEquals(1, $completion->count_user_data($cminfo));

        // The expected date can change without a reset.
        $this->call('local_learnwise_update_page', ['cmid' => $page->cmid, 'completion' => ['expected' => 1893456000]]);
        $this->assertEquals(1893456000, $DB->get_field('course_modules', 'completionexpected', ['id' => $page->cmid]));

        try {
            $this->call('local_learnwise_update_page', ['cmid' => $page->cmid, 'completion' => ['tracking' => 1]]);
            $this->fail('Expected an exception');
        } catch (\local_learnwise\api_exception $e) {
            $this->assertStringStartsWith('completion: students already have completion data', $e->getMessage());
        }
        // The refused update changed nothing, and the student keeps their completion.
        $this->assertEquals(COMPLETION_TRACKING_AUTOMATIC, $DB->get_field('course_modules', 'completion', ['id' => $page->cmid]));
        $this->assertEquals(1, $completion->count_user_data($cminfo));
        $this->call(
            'local_learnwise_update_page',
            ['cmid' => $page->cmid, 'completion' => ['tracking' => 1], 'resetcompletion' => true]
        );
        $this->assertEquals(1, $DB->get_field('course_modules', 'completion', ['id' => $page->cmid]));
        $this->assertEquals(0, $completion->count_user_data($cminfo));
    }

    /**
     * Automatic completion needs a rule; the form validation says so.
     */
    public function test_create_automatic_completion_without_rule(): void {
        $this->expect_field_error('completion');
        $this->create('page', ['name' => 'X', 'content' => 'x', 'completion' => ['tracking' => 2, 'view' => false]]);
    }

    /**
     * A label takes its name from the text, also after an update.
     */
    public function test_label(): void {
        global $DB;
        $result = $this->create('label', ['intro' => '<p>Welcome to week one</p>']);
        $this->assertSame('Welcome to week one', $DB->get_field('label', 'name', ['id' => $result['instanceid']]));

        $this->call('local_learnwise_update_label', ['cmid' => $result['cmid'], 'intro' => '<p>Week two</p>']);
        $label = $DB->get_record('label', ['id' => $result['instanceid']]);
        $this->assertSame('Week two', $label->name);
        $this->assertSame('<p>Week two</p>', $label->intro);
    }

    /**
     * A label has no name parameter.
     */
    public function test_label_has_no_name(): void {
        $this->assertArrayNotHasKey('name', label\create::execute_parameters()->keys);
        $this->assertSame(VALUE_REQUIRED, label\create::execute_parameters()->keys['intro']->required);
        $this->assertSame(VALUE_DEFAULT, label\update::execute_parameters()->keys['intro']->required);
    }

    /**
     * A URL keeps its parameters and popup size when only the description changes.
     */
    public function test_update_url_keeps_parameters(): void {
        $url = $this->getDataGenerator()->create_module('url', [
            'course' => $this->course->id, 'externalurl' => 'https://example.com/',
            'display' => RESOURCELIB_DISPLAY_POPUP, 'popupwidth' => 640, 'popupheight' => 480,
            'parameters' => serialize(['course' => 'courseid']),
        ]);
        global $DB;
        $DB->set_field('url', 'displayoptions', serialize(['popupwidth' => 640, 'popupheight' => 480]), ['id' => $url->id]);
        $before = $this->snapshot($url->cmid);
        $this->call('local_learnwise_update_url', ['cmid' => $url->cmid, 'intro' => '<p>New</p>']);
        $after = $this->snapshot($url->cmid);
        $this->assert_only_changed($before, $after, ['url' => ['intro' => '<p>New</p>', 'introformat' => FORMAT_HTML]]);
    }

    /**
     * A URL is created; a display mode the site does not offer is refused.
     */
    public function test_create_url(): void {
        global $DB;
        $result = $this->create('url', ['name' => 'Moodle', 'externalurl' => 'https://moodle.org/',
            'display' => RESOURCELIB_DISPLAY_POPUP, 'popupwidth' => 500, 'popupheight' => 400]);
        $url = $DB->get_record('url', ['id' => $result['instanceid']]);
        $this->assertSame('https://moodle.org/', $url->externalurl);
        $this->assertEquals(RESOURCELIB_DISPLAY_POPUP, $url->display);
        $this->assertSame(serialize(['popupwidth' => 500, 'popupheight' => 400]), $url->displayoptions);

        $this->expect_field_error('display');
        $this->create('url', ['name' => 'Moodle', 'externalurl' => 'https://moodle.org/', 'display' => 99]);
    }

    /**
     * Required fields are required on create only.
     */
    public function test_required_fields(): void {
        $keys = page\create::execute_parameters()->keys;
        $this->assertSame(VALUE_REQUIRED, $keys['name']->required);
        $this->assertSame(VALUE_REQUIRED, $keys['content']->required);
        $keys = page\update::execute_parameters()->keys;
        $this->assertSame(VALUE_DEFAULT, $keys['name']->required);
        $this->assertSame(VALUE_DEFAULT, $keys['content']->required);
        $this->assertArrayNotHasKey('courseid', $keys);
    }

    /**
     * Every type offers the common fields of the features it supports, and only those.
     */
    public function test_parameters_follow_features(): void {
        global $CFG;
        $types = ['page', 'label', 'url', 'assign', 'forum', 'quiz', 'book', 'choice', 'feedback', 'lti', 'glossary', 'wiki',
            'data', 'lesson'];
        foreach ($types as $modname) {
            $supports = function ($feature, $default) use ($modname) {
                return (bool) plugin_supports('mod', $modname, $feature, $default);
            };
            $groups = $supports(FEATURE_GROUPS, false);
            $grades = $supports(FEATURE_GRADE_HAS_GRADE, false);
            $outcomes = !empty($CFG->enableoutcomes) && $supports(FEATURE_GRADE_OUTCOMES, true);
            $expected = [
                'intro' => $supports(FEATURE_MOD_INTRO, true),
                'showdescription' => $supports(FEATURE_SHOW_DESCRIPTION, false),
                'idnumber' => $supports(FEATURE_IDNUMBER, true),
                'groupmode' => $groups,
                'groupingid' => $groups && $supports(FEATURE_GROUPINGS, false),
                'completion.view' => $supports(FEATURE_COMPLETION_TRACKS_VIEWS, false),
                'completion.usegrade' => $grades,
                'completion.passgrade' => $grades,
            ];
            foreach ([true, false] as $create) {
                $class = "local_learnwise\\external\\{$modname}\\" . ($create ? 'create' : 'update');
                $keys = $class::execute_parameters()->keys;
                $completion = $keys['completion']->keys;
                foreach ($expected as $field => $offered) {
                    $parts = explode('.', $field);
                    $has = count($parts) === 1 ? isset($keys[$field]) : isset($completion[$parts[1]]);
                    $this->assertSame($offered, $has, "{$class} {$field}");
                }
                if (!$grades) {
                    $this->assertEmpty(array_intersect_key($keys, array_flip(['grade', 'scaleid', 'gradepass'])), $class);
                }
                if (!$grades && !$outcomes) {
                    $this->assertArrayNotHasKey('gradecategoryid', $keys, $class);
                }
            }
        }
        // The fields of graded types stay.
        $keys = assign\create::execute_parameters()->keys;
        foreach (['grade', 'scaleid', 'gradepass', 'gradecategoryid', 'groupmode', 'groupingid'] as $field) {
            $this->assertArrayHasKey($field, $keys);
        }
    }

    /**
     * A field of a feature the type lacks is refused like any unknown parameter.
     */
    public function test_unsupported_field_refused(): void {
        $this->expectException(\invalid_parameter_exception::class);
        $this->create('page', ['name' => 'P', 'content' => 'x', 'groupmode' => SEPARATEGROUPS]);
    }

    /**
     * A completion rule the type lacks is refused.
     */
    public function test_unsupported_completion_rule_refused(): void {
        $this->expectException(\invalid_parameter_exception::class);
        $this->create('page', ['name' => 'P', 'content' => 'x', 'completion' => ['tracking' => 2, 'usegrade' => true]]);
    }

    /**
     * Files of a page and of a lesson are kept when only the description changes.
     */
    public function test_update_keeps_files(): void {
        global $DB;
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id,
            'content' => '<img src="@@PLUGINFILE@@/a.png">']);
        $lesson = $this->getDataGenerator()->create_module('lesson', ['course' => $this->course->id]);
        $fs = get_file_storage();
        $pagecontext = \context_module::instance($page->cmid);
        $lessoncontext = \context_module::instance($lesson->cmid);
        $fs->create_file_from_string(['contextid' => $pagecontext->id, 'component' => 'mod_page', 'filearea' => 'content',
            'itemid' => 0, 'filepath' => '/', 'filename' => 'a.png'], 'image');
        $fs->create_file_from_string(['contextid' => $lessoncontext->id, 'component' => 'mod_lesson',
            'filearea' => 'mediafile', 'itemid' => 0, 'filepath' => '/', 'filename' => 'm.mp4'], 'video');
        $DB->set_field('lesson', 'mediafile', '/m.mp4', ['id' => $lesson->id]);

        $this->call('local_learnwise_update_page', ['cmid' => $page->cmid, 'intro' => '<p>New</p>']);
        $this->call('local_learnwise_update_lesson', ['cmid' => $lesson->cmid, 'intro' => '<p>New</p>']);

        $this->assertTrue($fs->file_exists($pagecontext->id, 'mod_page', 'content', 0, '/', 'a.png'));
        $this->assertSame('<img src="@@PLUGINFILE@@/a.png">', $DB->get_field('page', 'content', ['id' => $page->id]));
        $this->assertTrue($fs->file_exists($lessoncontext->id, 'mod_lesson', 'mediafile', 0, '/', 'm.mp4'));
        $this->assertSame('/m.mp4', $DB->get_field('lesson', 'mediafile', ['id' => $lesson->id]));
    }

    /**
     * What is saved reads back through the core functions.
     */
    public function test_read_back_through_core(): void {
        $result = $this->create('page', ['name' => 'Read me', 'content' => '<p>Body</p>']);
        $this->call('local_learnwise_update_page', ['cmid' => $result['cmid'], 'name' => 'Read me too']);
        $pages = $this->call('mod_page_get_pages_by_courses', ['courseids' => [$this->course->id]]);
        $this->assertCount(1, $pages['pages']);
        $this->assertSame('Read me too', $pages['pages'][0]['name']);
        $this->assertStringContainsString('Body', $pages['pages'][0]['content']);
        $this->assertEquals($result['cmid'], $pages['pages'][0]['coursemodule']);
    }
}
