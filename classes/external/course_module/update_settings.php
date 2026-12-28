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

namespace local_learnwise\external\course_module;

use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_learnwise\api_exception;
use local_learnwise\external\content_api;
use local_learnwise\local\activity\base;
use local_learnwise\local\module_writer;

/**
 * Change the course module settings of any activity type: visibility, ID number, group mode,
 * restrictions and completion.
 *
 * It is for the types that have no update_<type> function, such as SCORM and H5P. Their edit
 * forms refuse to validate without the uploaded package, so this writes to course_modules
 * directly instead of going through update_moduleinfo(). Settings of features the type does not
 * support, such as a group mode for a page, are refused as its edit form has no field for them.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_settings extends content_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'cmid' => base::value(PARAM_INT, 'Course module id', true),
            'visible' => base::value(PARAM_BOOL, 'Visible to students'),
            'idnumber' => base::value(PARAM_RAW, 'ID number, "" clears it'),
            'groupmode' => base::value(PARAM_INT, 'Group mode: 0 no groups, 1 separate, 2 visible'),
            'availability' => base::value(PARAM_RAW, 'Access restrictions as availability JSON, "" clears them'),
            'completion' => base::completion_structure(),
            'resetcompletion' => new external_value(
                PARAM_BOOL,
                'Allow a completion change that wipes the completion data of students',
                VALUE_DEFAULT,
                false
            ),
        ]);
    }

    /**
     * Change the settings that were sent.
     *
     * @param array $params
     * @return array
     */
    protected static function run(array $params) {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->libdir . '/gradelib.php');

        $context = self::module_context($params['cmid']);
        require_capability('moodle/course:manageactivities', $context);
        $cm = get_coursemodule_from_id('', $params['cmid'], 0, false, MUST_EXIST);
        $course = get_course($cm->course);
        $sent = base::sent($params);

        // Check every field before changing anything.
        base::check_features($sent, $cm->modname);
        if (isset($sent['visible'])) {
            require_capability('moodle/course:activityvisibility', $context);
        }
        if (isset($sent['groupmode']) && !in_array($sent['groupmode'], [NOGROUPS, SEPARATEGROUPS, VISIBLEGROUPS], true)) {
            throw api_exception::field('groupmode', 'must be 0, 1 or 2');
        }
        if (isset($sent['idnumber']) && !grade_verify_idnumber($sent['idnumber'], $course->id, null, $cm)) {
            throw api_exception::field('idnumber', get_string('idnumbertaken'));
        }
        $availability = isset($sent['availability']) ? base::check_availability($sent['availability']) : null;
        $completion = null;
        if (!empty($sent['completion'])) {
            $completion = base::completion_changes($sent['completion'], $course->id);
            if (
                array_keys($sent['completion']) !== ['expected'] && empty($sent['resetcompletion'])
                    && base::has_completion_data($cm)
            ) {
                // Applying completion wipes the completion data of students.
                throw api_exception::field(
                    'completion',
                    'students already have completion data; send resetcompletion=true to wipe it'
                );
            }
        }

        module_writer::save(function () use ($DB, $cm, $course, $sent, $availability, $completion) {
            if ($availability !== null) {
                $DB->set_field(
                    'course_modules',
                    'availability',
                    $availability === '' ? null : $availability,
                    ['id' => $cm->id]
                );
            }
            if (isset($sent['visible'])) {
                set_coursemodule_visible($cm->id, (int) $sent['visible']);
            }
            if (isset($sent['idnumber'])) {
                set_coursemodule_idnumber($cm->id, $sent['idnumber']);
                // As edit_module_post_actions() does: the first grade item takes the ID number of the activity.
                $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => $cm->modname,
                    'iteminstance' => $cm->instance, 'itemnumber' => 0, 'courseid' => $course->id]);
                if ($item && $item->idnumber != $sent['idnumber']) {
                    $item->idnumber = $sent['idnumber'];
                    $item->update();
                }
            }
            if (isset($sent['groupmode'])) {
                // Not before Moodle 5.2; phpstan.neon ignores the version-dependent errors.
                if (method_exists('\\core_courseformat\\local\\cmactions', 'set_groupmode')) {
                    \core_courseformat\formatactions::cm($course)->set_groupmode($cm->id, $sent['groupmode']);
                } else {
                    set_coursemodule_groupmode($cm->id, $sent['groupmode']);
                }
            }
            rebuild_course_cache($course->id, true);

            if ($completion !== null) {
                self::apply_completion($cm, $course, $completion);
            } else {
                $cminfo = get_fast_modinfo($course->id)->get_cm($cm->id);
                \core\event\course_module_updated::create_from_cm($cminfo, $cminfo->context)->trigger();
            }
        });

        $saved = (object) ['coursemodule' => $cm->id, 'instance' => $cm->instance];
        return base::response($saved, $cm->modname);
    }

    /**
     * Apply completion settings, filling the ones not sent from the course module.
     *
     * @param \stdClass $cm
     * @param \stdClass $course
     * @param array $changes Completion properties from base::completion_changes().
     */
    private static function apply_completion($cm, $course, array $changes) {
        global $DB;
        $row = $DB->get_record('course_modules', ['id' => $cm->id], '*', MUST_EXIST);
        unset($changes['completiongradeitemnumber']); // Apply_completion() derives it from completionusegrade.
        $data = $changes + [
            'completion' => $row->completion,
            'completionview' => $row->completionview,
            'completionusegrade' => $row->completiongradeitemnumber === null ? 0 : 1,
            // Always send it: apply_completion() reads it unconditionally.
            'completionexpected' => $row->completionexpected,
        ];
        if (property_exists($row, 'completionpassgrade')) {
            $data += ['completionpassgrade' => $row->completionpassgrade];
        }
        if (array_keys($changes) === ['completionexpected']) {
            // Only the expected date: no reset is needed.
            $DB->set_field('course_modules', 'completionexpected', $changes['completionexpected'], ['id' => $cm->id]);
            \core_completion\api::update_completion_date_event(
                $cm->id,
                $cm->modname,
                $cm->instance,
                $changes['completionexpected'] ?: null
            );
            rebuild_course_cache($course->id, true);
            $cminfo = get_fast_modinfo($course->id)->get_cm($cm->id);
            \core\event\course_module_updated::create_from_cm($cminfo, $cminfo->context)->trigger();
            return;
        }
        $data['cmid'] = [$cm->id];
        $manager = new \core_completion\manager($course->id);
        // It triggers course_module_updated itself.
        $manager->apply_completion((object) $data, false);
    }

    /**
     * The response.
     *
     * @return external_single_structure
     */
    public static function execute_returns() {
        return base::response_structure();
    }
}
