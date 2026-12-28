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

namespace local_learnwise\local;

use core_external\external_single_structure;
use core_external\external_value;
use local_learnwise\api_exception;
use local_learnwise\local\activity\base;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/lib.php');

/**
 * Creates and updates course sections.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class section_writer {
    /**
     * The fields both functions take.
     *
     * @return external_value[]
     */
    public static function fields() {
        return [
            'name' => base::value(PARAM_TEXT, 'Section name, 255 characters at most; "" for the default name'),
            'summary' => base::value(PARAM_RAW, 'Summary, HTML'),
            'availability' => base::value(PARAM_RAW, 'Access restrictions as availability JSON, "" clears them'),
            'visible' => base::value(PARAM_BOOL, 'Visible; hides or shows the activities in it too'),
        ];
    }

    /**
     * Add a section to a course.
     *
     * @param \stdClass $course
     * @param int $position Section number; 0 for the end.
     * @param array $changes The fields that were sent.
     * @return array The response.
     */
    public static function create($course, $position, array $changes) {
        global $CFG, $DB;
        $context = \context_course::instance($course->id);
        require_capability('moodle/course:update', $context);
        $format = course_get_format($course);
        $last = $format->get_last_section_number();
        // Moodle 5.1 removed the maximum number of sections.
        if ($CFG->branch < 501 && $last >= $format->get_max_sections()) {
            throw api_exception::field('courseid', 'the course already has the maximum number of sections, '
                . $format->get_max_sections());
        }
        if ($position < 0 || $position > $last + 1) {
            throw api_exception::field('position', 'must be between 1 and ' . ($last + 1) . ', or 0 for the end');
        }
        if ($position && $position <= $last) {
            require_capability('moodle/course:movesections', $context);
        }
        $data = self::changes($course, null, $changes);
        $section = module_writer::save(function () use ($course, $position, $data) {
            global $DB;
            // Course_create_section() checks no capability itself.
            $section = course_create_section($course, $position);
            $section = $DB->get_record('course_sections', ['id' => $section->id], '*', MUST_EXIST);
            $data = self::save_summary_files($course, $section, $data);
            if ($data) {
                course_update_section($course, $section, $data);
            }
            return $section;
        });
        return self::response($course, $DB->get_record('course_sections', ['id' => $section->id], '*', MUST_EXIST));
    }

    /**
     * Update a section. Fields that were not sent keep their values.
     *
     * @param \stdClass $section
     * @param array $changes The fields that were sent.
     * @return array The response.
     */
    public static function update($section, array $changes) {
        global $DB;
        $course = get_course($section->course);
        require_capability('moodle/course:update', \context_course::instance($course->id));
        $data = self::changes($course, $section, $changes);
        module_writer::save(function () use ($course, $section, $data) {
            course_update_section($course, $section, self::save_summary_files($course, $section, $data));
        });
        return self::response($course, $DB->get_record('course_sections', ['id' => $section->id], '*', MUST_EXIST));
    }

    /**
     * Store the data URIs of the summary as files of the section, with the editor options of course/editsection.php.
     *
     * @param \stdClass $course
     * @param \stdClass $section
     * @param array $data The course_sections properties to save.
     * @return array
     */
    private static function save_summary_files($course, $section, array $data) {
        global $CFG;
        if (isset($data['summary'])) {
            $context = \context_course::instance($course->id);
            $options = ['context' => $context, 'maxfiles' => EDITOR_UNLIMITED_FILES, 'maxbytes' => $CFG->maxbytes,
                'trusttext' => false, 'noclean' => true, 'subdirs' => true];
            $data['summary'] = editor_files::save_to_area(
                $data['summary'],
                $context,
                'course',
                'section',
                $section->id,
                $options,
                'summary'
            );
        }
        return $data;
    }

    /**
     * The course_sections properties for the fields that were sent.
     *
     * @param \stdClass $course
     * @param \stdClass|null $section Null on create.
     * @param array $changes
     * @return array
     */
    private static function changes($course, $section, array $changes) {
        $context = \context_course::instance($course->id);
        $data = [];
        if (isset($changes['name'])) {
            if (\core_text::strlen($changes['name']) > 255) {
                throw api_exception::field('name', 'longer than 255 characters');
            }
            // An empty name means the default name, which is stored as null.
            $data['name'] = $changes['name'] === '' ? null : $changes['name'];
        }
        if (isset($changes['summary'])) {
            $data['summary'] = module_writer::restore_file_links($changes['summary'], $context, 'course', 'section');
            $data['summaryformat'] = FORMAT_HTML;
        }
        if (isset($changes['availability'])) {
            $json = base::check_availability($changes['availability']);
            $data['availability'] = $json === '' ? null : $json;
        }
        if (isset($changes['visible'])) {
            if ($section && $section->section == 0 && !$changes['visible']) {
                throw api_exception::field('visible', 'the general section cannot be hidden');
            }
            require_capability('moodle/course:sectionvisibility', $context);
            $data['visible'] = (int) $changes['visible'];
        }
        return $data;
    }

    /**
     * The response of both functions.
     *
     * @param \stdClass $course
     * @param \stdClass $section
     * @return array
     */
    private static function response($course, $section) {
        return [
            'sectionid' => (int) $section->id,
            'section' => (int) $section->section,
            'url' => course_get_url($course, $section->section)->out(false),
            'warnings' => [],
        ];
    }

    /**
     * The structure of the response.
     *
     * @return external_single_structure
     */
    public static function response_structure() {
        return new external_single_structure([
            'sectionid' => new external_value(PARAM_INT, 'Section id'),
            'section' => new external_value(PARAM_INT, 'Section number'),
            'url' => new external_value(PARAM_URL, 'Section page'),
            'warnings' => new \core_external\external_multiple_structure(new external_value(PARAM_TEXT, 'Warning')),
        ]);
    }
}
