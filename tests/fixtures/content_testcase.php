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

namespace local_learnwise;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/learnwise/classes/compatibility.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->libdir . '/completionlib.php');

/**
 * Shared setup for the tests of the functions that create and edit course content.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class content_testcase extends \advanced_testcase {
    /** @var \stdClass Course with completion enabled. */
    protected $course;

    /** @var \stdClass Editing teacher of the course. */
    protected $teacher;

    /** @var \stdClass Student of the course. */
    protected $student;

    /**
     * A course, an editing teacher and a student; the teacher is logged in.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $CFG->enablecompletion = 1;
        $CFG->enableavailability = 1;
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1, 'numsections' => 3]);
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($this->teacher);
    }

    /**
     * Call a web service function as the web service server does: validate the parameters,
     * pass them by position, clean the response. Exceptions are not caught.
     *
     * @param string $function Function name, such as local_learnwise_create_page.
     * @param array $args Parameters by name.
     * @return mixed The cleaned response.
     */
    protected function call($function, array $args) {
        $info = \core_external\external_api::external_function_info($function);
        $params = \core_external\external_api::validate_parameters($info->parameters_desc, $args);
        $result = call_user_func_array([$info->classname, $info->methodname], array_values($params));
        return \core_external\external_api::clean_returnvalue($info->returns_desc, $result);
    }

    /**
     * Expect an api_exception whose message names a field.
     *
     * @param string $field The field the message must start with.
     */
    protected function expect_field_error($field) {
        $this->expectException(api_exception::class);
        $pattern = '/^' . preg_quote($field, '/') . ': /';
        if (method_exists($this, 'expectExceptionMessageMatches')) {
            $this->expectExceptionMessageMatches($pattern);
        } else {
            // PHPUnit 7, Moodle 3.9.
            $this->expectExceptionMessageRegExp($pattern);
        }
    }

    /**
     * Assert that a call is refused with exactly this message, and return nothing else to check.
     *
     * @param string $message The whole message, such as "grade: must be 0 or more".
     * @param callable $call The call that must fail.
     */
    protected function assert_refused($message, callable $call) {
        try {
            $call();
            $this->fail("Expected the error \"{$message}\"");
        } catch (api_exception $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }

    /**
     * Calendar events of an activity, as event type => start time.
     *
     * @param string $modname
     * @param int $instance
     * @return array
     */
    protected function events($modname, $instance) {
        global $DB;
        $events = $DB->get_records_menu(
            'event',
            ['modulename' => $modname, 'instance' => $instance],
            'eventtype',
            'eventtype, timestart'
        );
        return array_map('intval', $events);
    }

    /**
     * Id of a section of the course.
     *
     * @param int $number Section number.
     * @return int
     */
    protected function section_id($number = 1) {
        global $DB;
        return (int) $DB->get_field('course_sections', 'id', ['course' => $this->course->id, 'section' => $number]);
    }

    /**
     * Create an activity through the function and return the response.
     *
     * @param string $modname
     * @param array $fields Fields besides courseid and sectionid.
     * @param int $section Section number.
     * @return array
     */
    protected function create($modname, array $fields, $section = 1) {
        return $this->call(
            "local_learnwise_create_{$modname}",
            ['courseid' => $this->course->id, 'sectionid' => $this->section_id($section)] + $fields
        );
    }

    /**
     * Rows that describe an activity, to compare before and after an update.
     *
     * @param int $cmid
     * @param string[] $tables Other tables, each searched by the instance id in a column named in $column.
     * @return array
     */
    protected function snapshot($cmid, array $tables = []) {
        global $DB;
        $cm = $DB->get_record('course_modules', ['id' => $cmid], '*', MUST_EXIST);
        $modname = $DB->get_field('modules', 'name', ['id' => $cm->module]);
        $rows = [
            'course_modules' => $cm,
            $modname => $DB->get_record($modname, ['id' => $cm->instance]),
            'grade_items' => array_values($DB->get_records(
                'grade_items',
                ['itemtype' => 'mod', 'itemmodule' => $modname, 'iteminstance' => $cm->instance],
                'itemnumber'
            )),
        ];
        foreach ($tables as $table => $column) {
            $rows[$table] = array_values($DB->get_records($table, [$column => $cm->instance], 'id'));
        }
        return $rows;
    }

    /**
     * Assert that only the listed properties changed between two snapshots.
     *
     * @param array $before
     * @param array $after
     * @param array $changed Table => property => expected new value.
     */
    protected function assert_only_changed(array $before, array $after, array $changed) {
        foreach ($changed as $table => $properties) {
            foreach ($properties as $name => $value) {
                $this->assertEquals($value, $after[$table]->$name, "{$table}.{$name}");
                $before[$table]->$name = $after[$table]->$name;
            }
        }
        // Timestamps and the revision counter move on every save.
        foreach (['timemodified', 'revision'] as $name) {
            foreach ($before as $table => $row) {
                if (is_object($row) && property_exists($row, $name)) {
                    $before[$table]->$name = $after[$table]->$name;
                }
            }
        }
        // Rows of child tables, such as grade items and choice options, are stamped on every save too.
        foreach ($before as $table => $rows) {
            if (is_array($rows)) {
                foreach ($rows as $i => $row) {
                    if (isset($after[$table][$i]) && property_exists($row, 'timemodified')) {
                        $row->timemodified = $after[$table][$i]->timemodified;
                    }
                }
            }
        }
        $this->assertEquals($before, $after);
    }
}
