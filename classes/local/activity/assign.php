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

use local_learnwise\api_exception;
use local_learnwise\local\module_writer;

/**
 * Fields of an assignment.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assign extends base {
    /** @var string Module name. */
    const MODNAME = 'assign';

    /**
     * Fields of an assignment.
     *
     * @param bool $create
     * @return array
     */
    protected function own_fields($create) {
        return [
            'activity' => self::value(PARAM_RAW, 'Activity instructions, HTML; Moodle 4.0 and later'),
            'allowsubmissionsfromdate' => self::value(PARAM_INT, 'Unix time, 0 = off'),
            'duedate' => self::value(PARAM_INT, 'Unix time, 0 = off. On create the default is 7 days ahead'),
            'cutoffdate' => self::value(PARAM_INT, 'Unix time, 0 = off'),
            'gradingduedate' => self::value(PARAM_INT, 'Unix time, 0 = off'),
            'submissiontypes' => self::value(
                PARAM_TEXT,
                'Comma-separated submission types: onlinetext, file. "" turns both off'
            ),
            'maxfiles' => self::value(PARAM_INT, 'Maximum number of uploaded files'),
            'maxsizebytes' => self::value(PARAM_INT, 'Maximum submission size in bytes, 0 = site limit'),
            'filetypes' => self::value(PARAM_TEXT, 'Accepted file types, such as ".pdf,.docx"; "" for all'),
            'wordlimit' => self::value(PARAM_INT, 'Word limit of online text, 0 = none'),
            'grade' => self::value(PARAM_FLOAT, 'Maximum grade in points, 0 = no grade'),
            'scaleid' => self::value(PARAM_INT, 'Grade with this scale instead of points'),
            'gradepass' => self::value(PARAM_FLOAT, 'Grade to pass'),
            'gradecategoryid' => self::value(PARAM_INT, 'Grade category id'),
            'maxattempts' => self::value(PARAM_INT, 'Maximum attempts, -1 = unlimited'),
            'attemptreopenmethod' => self::value(PARAM_ALPHA, 'none, manual, untilpass, or automatic (Moodle 4.5 and later)'),
            'teamsubmission' => self::value(PARAM_BOOL, 'Students submit in groups'),
            'blindmarking' => self::value(PARAM_BOOL, 'Anonymous submissions'),
            'markingworkflow' => self::value(PARAM_BOOL, 'Use marking workflow'),
        ];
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
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $changes = [];
        foreach (['allowsubmissionsfromdate', 'duedate', 'cutoffdate', 'gradingduedate', 'gradepass', 'maxattempts'] as $name) {
            if (isset($params[$name])) {
                $changes[$name] = $params[$name];
            }
        }
        foreach (['teamsubmission', 'blindmarking', 'markingworkflow'] as $name) {
            if (isset($params[$name])) {
                $changes[$name] = (int) $params[$name];
            }
        }
        if ($create && !isset($params['gradingduedate']) && !empty($data->gradingduedate)) {
            // The form default is 7 days after the default due date. Keep it after the dates that were sent.
            $due = isset($changes['duedate']) ? $changes['duedate'] : $data->duedate;
            $from = isset($changes['allowsubmissionsfromdate']) ? $changes['allowsubmissionsfromdate']
                : $data->allowsubmissionsfromdate;
            $after = max((int) $due, (int) $from);
            if ($after && $data->gradingduedate < $after) {
                $changes['gradingduedate'] = $after + 7 * DAYSECS;
            }
        }
        if (isset($params['activity'])) {
            if (!$DB->get_manager()->field_exists('assign', 'activity')) {
                throw api_exception::field('activity', 'needs Moodle 4.0 or later');
            }
            // Keep the draft item id of the editor, so its files are kept.
            $editor = isset($data->activityeditor) ? $data->activityeditor : ['itemid' => 0];
            // The editor keeps its files in the area of the activity attachments (ASSIGN_ACTIVITYATTACHMENT_FILEAREA).
            $editor['text'] = module_writer::restore_file_links($params['activity'], $context, 'assign', 'activityattachment');
            $editor['format'] = FORMAT_HTML;
            $changes['activityeditor'] = $editor;
        }
        if (isset($params['submissiontypes'])) {
            $types = array_filter(array_map('trim', explode(',', $params['submissiontypes'])));
            if ($unknown = array_diff($types, ['onlinetext', 'file'])) {
                throw api_exception::field('submissiontypes', 'unknown type ' . implode(', ', $unknown));
            }
            $changes['assignsubmission_onlinetext_enabled'] = (int) in_array('onlinetext', $types);
            $changes['assignsubmission_file_enabled'] = (int) in_array('file', $types);
        }
        $file = ['maxfiles' => 'maxfiles', 'maxsizebytes' => 'maxsizebytes', 'filetypes' => 'filetypes'];
        foreach ($file as $name => $setting) {
            if (isset($params[$name])) {
                $changes["assignsubmission_file_{$setting}"] = $params[$name];
            }
        }
        if (isset($params['wordlimit'])) {
            if ($params['wordlimit'] < 0) {
                throw api_exception::field('wordlimit', 'must be 0 or more');
            }
            // Without the enabled flag the limit is saved as 0.
            $changes['assignsubmission_onlinetext_wordlimit'] = $params['wordlimit'];
            $changes['assignsubmission_onlinetext_wordlimit_enabled'] = (int) ($params['wordlimit'] > 0);
        }
        $changes += self::grade_changes($params, $data->course);
        if (isset($params['attemptreopenmethod'])) {
            $methods = [];
            foreach (['NONE', 'MANUAL', 'AUTOMATIC', 'UNTILPASS'] as $method) {
                if (defined("ASSIGN_ATTEMPT_REOPEN_METHOD_{$method}")) {
                    $methods[] = constant("ASSIGN_ATTEMPT_REOPEN_METHOD_{$method}");
                }
            }
            if (!in_array($params['attemptreopenmethod'], $methods, true)) {
                throw api_exception::field('attemptreopenmethod', 'must be one of ' . implode(', ', $methods));
            }
            $changes['attemptreopenmethod'] = $params['attemptreopenmethod'];
        }
        if (empty($data->markingallocation)) {
            // The form disables the multiple marking fields without marking allocation, so a browser leaves them out.
            unset($data->markercount, $data->optionalmarkercount, $data->multimarkmethod, $data->multimarkrounding);
        }
        return $changes;
    }

    /**
     * The grade, grade category and scale fields shared by graded activity types.
     *
     * @param array $params
     * @param int $courseid
     * @return array
     */
    public static function grade_changes(array $params, $courseid) {
        global $DB;
        $changes = [];
        if (isset($params['grade']) && isset($params['scaleid'])) {
            throw api_exception::field('scaleid', 'send grade or scaleid, not both');
        }
        if (isset($params['grade'])) {
            if ($params['grade'] < 0) {
                throw api_exception::field('grade', 'must be 0 or more');
            }
            $changes['grade'] = $params['grade'];
        }
        if (isset($params['scaleid'])) {
            $scale = $DB->get_record('scale', ['id' => $params['scaleid']]);
            if (!$scale || ($scale->courseid && $scale->courseid != $courseid)) {
                throw api_exception::field('scaleid', 'no such scale in this course');
            }
            $changes['grade'] = -$scale->id; // A scale is stored as a negative grade.
        }
        if (isset($params['gradecategoryid'])) {
            if (!$DB->record_exists('grade_categories', ['id' => $params['gradecategoryid'], 'courseid' => $courseid])) {
                throw api_exception::field('gradecategoryid', 'no such grade category in this course');
            }
            $changes['gradecat'] = $params['gradecategoryid'];
        }
        if (isset($params['gradepass'])) {
            $changes['gradepass'] = $params['gradepass'];
        }
        return $changes;
    }
}
