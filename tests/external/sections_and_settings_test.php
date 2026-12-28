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
 * Tests for course sections and the course module settings of any activity.
 *
 * @covers     \local_learnwise\external\section\create
 * @covers     \local_learnwise\external\section\update
 * @covers     \local_learnwise\external\course_module\update_settings
 * @covers     \local_learnwise\local\section_writer
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class sections_and_settings_test extends content_testcase {
    /**
     * A section is added at the end, with its fields.
     */
    public function test_create_section_at_end(): void {
        global $DB;
        $result = $this->call('local_learnwise_create_section', ['courseid' => $this->course->id, 'name' => 'Extra',
            'summary' => '<p>More</p>', 'visible' => false]);
        $section = $DB->get_record('course_sections', ['id' => $result['sectionid']]);
        $this->assertEquals(4, $section->section);
        $this->assertSame(4, $result['section']);
        $this->assertSame('Extra', $section->name);
        $this->assertSame('<p>More</p>', $section->summary);
        $this->assertEquals(FORMAT_HTML, $section->summaryformat);
        $this->assertEquals(0, $section->visible);
        $this->assertStringContainsString('/course/view.php?id=' . $this->course->id, $result['url']);
    }

    /**
     * A section is inserted at a position, moving the later ones down.
     */
    public function test_create_section_at_position(): void {
        global $DB;
        $old = $this->section_id(2);
        $result = $this->call('local_learnwise_create_section', ['courseid' => $this->course->id, 'position' => 2]);
        $this->assertEquals(2, $DB->get_field('course_sections', 'section', ['id' => $result['sectionid']]));
        $this->assertEquals(3, $DB->get_field('course_sections', 'section', ['id' => $old]));
    }

    /**
     * Positions past the end are refused, and so are courses at the maximum before Moodle 5.1.
     */
    public function test_create_section_limits(): void {
        global $CFG;
        try {
            $this->call('local_learnwise_create_section', ['courseid' => $this->course->id, 'position' => 9]);
            $this->fail('Expected an exception');
        } catch (\local_learnwise\api_exception $e) {
            $this->assertStringStartsWith('position: ', $e->getMessage());
        }
        set_config('maxsections', 3, 'moodlecourse');
        if ($CFG->branch >= 501) {
            // Moodle 5.1 removed the limit.
            $result = $this->call('local_learnwise_create_section', ['courseid' => $this->course->id]);
            $this->assertSame(4, $result['section']);
            return;
        }
        $this->expect_field_error('courseid');
        $this->call('local_learnwise_create_section', ['courseid' => $this->course->id]);
    }

    /**
     * A student cannot add sections.
     */
    public function test_student_cannot_create_section(): void {
        $this->setUser($this->student);
        $this->expectException(\required_capability_exception::class);
        $this->call('local_learnwise_create_section', ['courseid' => $this->course->id]);
    }

    /**
     * Only the fields sent change; hiding a section hides its activities.
     */
    public function test_update_section(): void {
        global $DB;
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'section' => 1]);
        $sectionid = $this->section_id(1);
        $this->call('local_learnwise_update_section', ['sectionid' => $sectionid, 'name' => 'Intro']);
        $this->call('local_learnwise_update_section', ['sectionid' => $sectionid, 'visible' => false]);
        $section = $DB->get_record('course_sections', ['id' => $sectionid]);
        $this->assertSame('Intro', $section->name);
        $this->assertEquals(0, $section->visible);
        $this->assertEquals(0, $DB->get_field('course_modules', 'visible', ['id' => $page->cmid]));

        $json = '{"op":"&","c":[{"type":"date","d":">=","t":1893456000}],"showc":[true]}';
        $this->call('local_learnwise_update_section', ['sectionid' => $sectionid, 'availability' => $json, 'name' => '']);
        $section = $DB->get_record('course_sections', ['id' => $sectionid]);
        $this->assertSame($json, $section->availability);
        $this->assertNull($section->name);

        $this->expect_field_error('name');
        $this->call('local_learnwise_update_section', ['sectionid' => $sectionid, 'name' => str_repeat('x', 256)]);
    }

    /**
     * The general section cannot be hidden.
     */
    public function test_update_section_zero_visible(): void {
        $this->expect_field_error('visible');
        $this->call('local_learnwise_update_section', ['sectionid' => $this->section_id(0), 'visible' => false]);
    }

    /**
     * Settings of an activity without an update function change, and the package files stay.
     */
    public function test_update_module_settings(): void {
        global $DB;
        $scorm = $this->getDataGenerator()->create_module('scorm', ['course' => $this->course->id]);
        $before = $DB->get_record('scorm', ['id' => $scorm->id]);
        $json = '{"op":"&","c":[{"type":"date","d":">=","t":1893456000}],"showc":[true]}';
        $result = $this->call('local_learnwise_update_module_settings', ['cmid' => $scorm->cmid, 'visible' => false,
            'idnumber' => 'S1', 'groupmode' => SEPARATEGROUPS, 'availability' => $json,
            'completion' => ['tracking' => COMPLETION_TRACKING_AUTOMATIC, 'view' => true, 'expected' => 1893456000]]);
        $this->assertSame($scorm->cmid, $result['cmid']);
        $cm = $DB->get_record('course_modules', ['id' => $scorm->cmid]);
        $this->assertEquals(0, $cm->visible);
        $this->assertSame('S1', $cm->idnumber);
        $this->assertEquals(SEPARATEGROUPS, $cm->groupmode);
        $this->assertSame($json, $cm->availability);
        $this->assertEquals(COMPLETION_TRACKING_AUTOMATIC, $cm->completion);
        $this->assertEquals(1, $cm->completionview);
        $this->assertEquals(1893456000, $cm->completionexpected);
        $after = $DB->get_record('scorm', ['id' => $scorm->id]);
        unset($before->timemodified, $after->timemodified);
        $this->assertEquals($before, $after);

        $this->call('local_learnwise_update_module_settings', ['cmid' => $scorm->cmid, 'availability' => '']);
        $this->assertNull($DB->get_field('course_modules', 'availability', ['id' => $scorm->cmid]));
    }

    /**
     * Completion changes need a reset once students have completion data; the expected date does not.
     */
    public function test_update_module_settings_completion_reset(): void {
        global $DB;
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'completion' => 1]);
        $cminfo = get_fast_modinfo($this->course)->get_cm($page->cmid);
        $completion = new \completion_info($this->course);
        $completion->update_state($cminfo, COMPLETION_COMPLETE, $this->student->id);
        $this->assertEquals(1, $completion->count_user_data($cminfo));

        $this->call('local_learnwise_update_module_settings', ['cmid' => $page->cmid, 'completion' => ['expected' => 1893456000]]);
        $this->assertEquals(1893456000, $DB->get_field('course_modules', 'completionexpected', ['id' => $page->cmid]));
        $this->assertEquals(1, $completion->count_user_data($cminfo));

        try {
            $this->call('local_learnwise_update_module_settings', ['cmid' => $page->cmid,
                'completion' => ['tracking' => 2, 'view' => true]]);
            $this->fail('Expected an exception');
        } catch (\local_learnwise\api_exception $e) {
            $this->assertStringStartsWith('completion: ', $e->getMessage());
        }
        $this->call('local_learnwise_update_module_settings', ['cmid' => $page->cmid,
            'completion' => ['tracking' => 2, 'view' => true], 'resetcompletion' => true]);
        $this->assertEquals(2, $DB->get_field('course_modules', 'completion', ['id' => $page->cmid]));
        $this->assertEquals(0, $completion->count_user_data($cminfo));
    }

    /**
     * A taken ID number and a wrong group mode are refused, and nothing changes.
     */
    public function test_update_module_settings_errors(): void {
        global $DB;
        $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'idnumber' => 'TAKEN']);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        foreach (['idnumber' => 'TAKEN', 'groupmode' => 7] as $field => $value) {
            try {
                $this->call(
                    'local_learnwise_update_module_settings',
                    ['cmid' => $page->cmid, 'visible' => false, $field => $value]
                );
                $this->fail("Expected an exception for {$field}");
            } catch (\local_learnwise\api_exception $e) {
                $this->assertStringStartsWith("{$field}: ", $e->getMessage());
            }
        }
        $this->assertEquals(1, $DB->get_field('course_modules', 'visible', ['id' => $page->cmid]));
    }

    /**
     * Settings of features the type lacks are refused, as its edit form has no field for them.
     */
    public function test_update_module_settings_unsupported_features(): void {
        global $DB;
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $label = $this->getDataGenerator()->create_module('label', ['course' => $this->course->id]);
        $cases = [
            'groupmode' => [$page, ['groupmode' => SEPARATEGROUPS]],
            'completion.usegrade' => [$page, ['completion' => ['usegrade' => true]]],
            'completion.view' => [$label, ['completion' => ['view' => true]]],
            'completion.tracking' => [$label, ['completion' => ['tracking' => COMPLETION_TRACKING_AUTOMATIC]]],
        ];
        foreach ($cases as $field => $case) {
            [$module, $fields] = $case;
            try {
                $this->call('local_learnwise_update_module_settings', ['cmid' => $module->cmid, 'visible' => false] + $fields);
                $this->fail("Expected an exception for {$field}");
            } catch (\local_learnwise\api_exception $e) {
                $this->assertStringStartsWith("{$field}: ", $e->getMessage());
            }
            $this->assertEquals(1, $DB->get_field('course_modules', 'visible', ['id' => $module->cmid]));
        }
        // Manual completion needs no rule.
        $this->call('local_learnwise_update_module_settings', ['cmid' => $label->cmid,
            'completion' => ['tracking' => COMPLETION_TRACKING_MANUAL]]);
        $this->assertEquals(COMPLETION_TRACKING_MANUAL, $DB->get_field('course_modules', 'completion', ['id' => $label->cmid]));
    }
}
