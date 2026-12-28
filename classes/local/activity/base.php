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

use core_external\external_description;
use core_external\external_single_structure;
use core_external\external_value;
use local_learnwise\api_exception;
use local_learnwise\local\module_writer;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/local/learnwise/classes/compatibility.php');
require_once($CFG->libdir . '/completionlib.php');

/**
 * One activity type for the create_<type> and update_<type> functions.
 *
 * The fields every activity has (name, description, visibility, restrictions, completion) are
 * handled here. A subclass adds the fields of its own type.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base {
    /** @var string Module name, such as assign. */
    const MODNAME = '';

    /** @var string[] Fields of the types that have grades. */
    const GRADE_FIELDS = ['grade', 'scaleid', 'gradepass', 'gradecategoryid'];

    /**
     * The definition of an activity type.
     *
     * @param string $modname Module name.
     * @return base
     */
    public static function instance($modname) {
        $class = __NAMESPACE__ . '\\' . $modname;
        return new $class();
    }

    /**
     * The fields of this type only.
     *
     * @param bool $create True for create_<type>, false for update_<type>.
     * @return external_description[]
     */
    abstract protected function own_fields($create);

    /**
     * The module info properties for the fields of this type that were sent.
     *
     * @param array $params The fields of this type that were sent, without nulls.
     * @param \stdClass $data The module info, with every setting the edit form holds.
     * @param bool $create True on create.
     * @param \context $context Module context, or course context on create.
     * @return array Property => value.
     */
    protected function own_changes(array $params, \stdClass $data, $create, $context) {
        return $params;
    }

    /**
     * Whether the type has a name field. A label builds its name from its text.
     *
     * @return bool
     */
    protected function has_name() {
        return true;
    }

    /**
     * Refuse an update that would lose data.
     *
     * @param \stdClass $cm Course module.
     * @param array $params The fields that were sent, without nulls.
     */
    public function check_update($cm, array $params) {
    }

    /**
     * Work done after the module is saved, in the same transaction.
     *
     * @param \stdClass $saved The saved module info.
     * @param array $params The fields that were sent, without nulls.
     * @param bool $create True on create.
     * @return string[] Warnings.
     */
    public function after_save(\stdClass $saved, array $params, $create) {
        return [];
    }

    /**
     * An optional value; null or absent means "not sent".
     *
     * @param string $type PARAM_* type.
     * @param string $desc Description.
     * @param bool $required Whether the value is required.
     * @return external_value
     */
    public static function value($type, $desc, $required = false) {
        if ($required) {
            return new external_value($type, $desc);
        }
        return new external_value($type, $desc, VALUE_DEFAULT, null, NULL_ALLOWED);
    }

    /**
     * The features of a module type, as moodleform_mod::init_features() reads them.
     *
     * @param string $modname Module name.
     * @return \stdClass
     */
    public static function features($modname) {
        global $CFG;
        $features = new \stdClass();
        $features->groups = (bool) plugin_supports('mod', $modname, FEATURE_GROUPS, false);
        $features->groupings = (bool) plugin_supports('mod', $modname, FEATURE_GROUPINGS, false);
        $features->idnumber = (bool) plugin_supports('mod', $modname, FEATURE_IDNUMBER, true);
        $features->introeditor = (bool) plugin_supports('mod', $modname, FEATURE_MOD_INTRO, true);
        $features->showdescription = (bool) plugin_supports('mod', $modname, FEATURE_SHOW_DESCRIPTION, false);
        $features->hasgrades = (bool) plugin_supports('mod', $modname, FEATURE_GRADE_HAS_GRADE, false);
        $features->outcomes = !empty($CFG->enableoutcomes)
            && plugin_supports('mod', $modname, FEATURE_GRADE_OUTCOMES, true);
        $features->gradecat = $features->outcomes || $features->hasgrades;
        $features->tracksviews = (bool) plugin_supports('mod', $modname, FEATURE_COMPLETION_TRACKS_VIEWS, false);
        $features->completionrules = (bool) plugin_supports('mod', $modname, FEATURE_COMPLETION_HAS_RULES, false);
        return $features;
    }

    /**
     * Parameters of create_<type>, or update_<type>. Fields of features the type does not
     * support are left out, as its edit form leaves out their elements.
     *
     * @param bool $create True for create_<type>.
     * @return external_description[]
     */
    public function parameters($create) {
        $features = self::features(static::MODNAME);
        $fields = [];
        if ($create) {
            $fields['courseid'] = self::value(PARAM_INT, 'Course id', true);
            $fields['sectionid'] = self::value(PARAM_INT, 'Section id (course_sections.id), not the section number', true);
            $fields['beforecmid'] = self::value(PARAM_INT, 'Insert before this course module of the section; empty for the end');
        } else {
            $fields['cmid'] = self::value(PARAM_INT, 'Course module id', true);
        }
        if ($this->has_name()) {
            $fields['name'] = self::value(PARAM_TEXT, 'Name', $create);
        }
        if ($features->introeditor) {
            $fields['intro'] = self::value(PARAM_RAW, 'Description, HTML', $create && !$this->has_name());
        }
        if ($features->showdescription) {
            $fields['showdescription'] = self::value(PARAM_BOOL, 'Show the description on the course page');
        }
        $fields['visible'] = self::value(PARAM_BOOL, 'Visible to students; on create the default follows the section');
        if ($features->idnumber) {
            $fields['idnumber'] = self::value(PARAM_RAW, 'ID number, "" clears it');
        }
        if ($features->groups) {
            $fields['groupmode'] = self::value(PARAM_INT, 'Group mode: 0 no groups, 1 separate, 2 visible');
            if ($features->groupings) {
                // The form removes the grouping without a group mode.
                $fields['groupingid'] = self::value(PARAM_INT, 'Grouping id, 0 for none');
            }
        }
        $fields['availability'] = self::value(PARAM_RAW, 'Access restrictions as availability JSON, "" clears them');
        $fields['completion'] = self::completion_structure($features);
        if (!$create) {
            $fields['resetcompletion'] = new external_value(
                PARAM_BOOL,
                'Allow a completion change that wipes the completion data of students',
                VALUE_DEFAULT,
                false
            );
        }
        $own = $this->own_fields($create);
        if (!$features->hasgrades) {
            $own = array_diff_key($own, array_flip(self::GRADE_FIELDS));
        } else if (!$features->gradecat) {
            unset($own['gradecategoryid']);
        }
        return $fields + $own;
    }

    /**
     * The completion parameter, shared with course_module\update_settings.
     *
     * @param \stdClass|null $features Features of the type, to leave out the rules it lacks; null for every rule.
     * @return external_single_structure
     */
    public static function completion_structure($features = null) {
        $keys = ['tracking' => new external_value(PARAM_INT, '0 none, 1 manual, 2 automatic', VALUE_OPTIONAL)];
        if (!$features || $features->tracksviews) {
            $keys['view'] = new external_value(PARAM_BOOL, 'Complete when viewed', VALUE_OPTIONAL);
        }
        if (!$features || $features->hasgrades) {
            $keys['usegrade'] = new external_value(PARAM_BOOL, 'Complete when graded', VALUE_OPTIONAL);
            $keys['passgrade'] = new external_value(
                PARAM_BOOL,
                'Complete on a passing grade, Moodle 4.0 and later',
                VALUE_OPTIONAL
            );
        }
        $keys['expected'] = new external_value(PARAM_INT, 'Expected completion date, Unix time, 0 = none', VALUE_OPTIONAL);
        return new external_single_structure($keys, 'Completion; send only the keys to change', VALUE_DEFAULT, []);
    }

    /**
     * Refuse the fields of features a module type does not support. For functions that take any
     * type, whose parameters cannot leave them out.
     *
     * @param array $sent The fields that were sent.
     * @param string $modname Module name.
     */
    public static function check_features(array $sent, $modname) {
        $features = self::features($modname);
        $unsupported = [
            'idnumber' => !$features->idnumber,
            'groupmode' => !$features->groups,
            'groupingid' => !$features->groups || !$features->groupings,
            'completion.view' => !$features->tracksviews,
            'completion.usegrade' => !$features->hasgrades,
            'completion.passgrade' => !$features->hasgrades,
        ];
        $completion = isset($sent['completion']) ? $sent['completion'] : [];
        foreach ($unsupported as $field => $refused) {
            $parts = explode('.', $field);
            $isset = count($parts) === 1 ? isset($sent[$field]) : isset($completion[$parts[1]]);
            if ($refused && $isset) {
                throw api_exception::field($field, "not supported by {$modname}");
            }
        }
        $automatic = isset($completion['tracking']) && $completion['tracking'] == COMPLETION_TRACKING_AUTOMATIC;
        if ($automatic && !$features->tracksviews && !$features->hasgrades && !$features->completionrules) {
            // The form offers automatic completion only when some rule can complete the activity.
            throw api_exception::field('completion.tracking', "{$modname} has no automatic completion rules");
        }
    }

    /**
     * Create the activity.
     *
     * @param array $params Validated parameters of create_<type>.
     * @return array The response.
     */
    public function create(array $params) {
        $course = get_course($params['courseid']);
        $sent = self::sent($params);
        $warnings = [];
        $saved = module_writer::create(
            $course,
            static::MODNAME,
            $params['sectionid'],
            function ($data) use ($sent, $course) {
                return $this->changes($sent, $data, true, \context_course::instance($course->id));
            },
            empty($params['beforecmid']) ? 0 : $params['beforecmid'],
            function ($saved) use ($sent, &$warnings) {
                $warnings = $this->after_save($saved, $sent, true);
            }
        );
        return self::response($saved, static::MODNAME, $warnings);
    }

    /**
     * Update the activity. Fields that were not sent keep their values.
     *
     * @param array $params Validated parameters of update_<type>.
     * @return array The response.
     */
    public function update(array $params) {
        $cm = get_coursemodule_from_id(static::MODNAME, $params['cmid']);
        if (!$cm) {
            throw new \moodle_exception('invalidcoursemodule');
        }
        $sent = self::sent($params);
        $this->check_update($cm, $sent);
        $context = \context_module::instance($cm->id);
        $warnings = [];
        $saved = module_writer::update(
            $cm->id,
            static::MODNAME,
            function ($data) use ($sent, $cm, $context) {
                $changes = $this->changes($sent, $data, false, $context);
                if (!empty($sent['completion'])) {
                    $changes += self::unlock_completion($cm, $sent['completion'], !empty($sent['resetcompletion']));
                }
                return $changes;
            },
            function ($saved) use ($sent, &$warnings) {
                $warnings = $this->after_save($saved, $sent, false);
            }
        );
        return self::response($saved, static::MODNAME, $warnings);
    }

    /**
     * The parameters that were sent: without nulls and without an empty completion.
     *
     * @param array $params
     * @return array
     */
    public static function sent(array $params) {
        return array_filter($params, function ($value) {
            return $value !== null && $value !== [];
        });
    }

    /**
     * Module info properties for every field that was sent.
     *
     * @param array $sent The fields that were sent.
     * @param \stdClass $data Module info.
     * @param bool $create True on create.
     * @param \context $context Module context, or course context on create.
     * @return array
     */
    protected function changes(array $sent, \stdClass $data, $create, $context) {
        $common = ['courseid', 'sectionid', 'beforecmid', 'cmid', 'name', 'intro', 'showdescription', 'visible',
            'idnumber', 'groupmode', 'groupingid', 'availability', 'completion', 'resetcompletion'];
        $own = array_diff_key($sent, array_flip($common));
        $changes = [];
        if (!$this->has_name()) {
            $changes['name'] = '';
        }
        foreach (['name', 'intro'] as $name) {
            if (isset($sent[$name])) {
                $changes[$name] = $sent[$name];
            }
        }
        foreach (['showdescription', 'visible'] as $name) {
            if (isset($sent[$name])) {
                $changes[$name] = (int) $sent[$name];
            }
        }
        if (isset($sent['idnumber'])) {
            $changes['cmidnumber'] = $sent['idnumber'];
        }
        if (isset($sent['groupmode'])) {
            if (!in_array($sent['groupmode'], [NOGROUPS, SEPARATEGROUPS, VISIBLEGROUPS], true)) {
                throw api_exception::field('groupmode', 'must be 0, 1 or 2');
            }
            $changes['groupmode'] = $sent['groupmode'];
        }
        if (isset($sent['groupingid'])) {
            $changes['groupingid'] = self::check_grouping($sent['groupingid'], $data->course);
        }
        if (isset($sent['availability'])) {
            $changes['availabilityconditionsjson'] = self::check_availability($sent['availability']);
        }
        if (!empty($sent['completion'])) {
            $changes += self::completion_changes($sent['completion'], $data->course);
            if ($create) {
                // As in a new form: the form validation checks completion rules only when unlocked.
                $changes['completionunlocked'] = 1;
            }
        }
        foreach ($this->own_changes($own, $data, $create, $context) as $name => $value) {
            // A false would reach the database as "", which an integer column refuses.
            $changes[$name] = is_bool($value) ? (int) $value : $value;
        }
        return $changes;
    }

    /**
     * Check a grouping id.
     *
     * @param int $groupingid
     * @param int $courseid
     * @return int
     */
    public static function check_grouping($groupingid, $courseid) {
        global $DB;
        if ($groupingid && !$DB->record_exists('groupings', ['id' => $groupingid, 'courseid' => $courseid])) {
            throw api_exception::field('groupingid', 'no such grouping in this course');
        }
        return $groupingid;
    }

    /**
     * Check availability JSON. The form would throw a coding_exception with no useful message.
     *
     * @param string $json Availability JSON, or "" to clear.
     * @param string $field The field name for the error.
     * @return string
     */
    public static function check_availability($json, $field = 'availability') {
        global $CFG;
        if (empty($CFG->enableavailability)) {
            throw api_exception::field($field, 'restrict access is disabled on this site');
        }
        if ($json === '') {
            return '';
        }
        $decoded = json_decode($json);
        if (!is_object($decoded)) {
            throw api_exception::field($field, 'not valid JSON');
        }
        try {
            new \core_availability\tree($decoded);
        } catch (\coding_exception $e) {
            throw api_exception::field($field, $e->getMessage());
        }
        return $json;
    }

    /**
     * Module info properties for the completion fields that were sent.
     *
     * @param array $completion The completion structure.
     * @param int $courseid
     * @return array
     */
    public static function completion_changes(array $completion, $courseid) {
        global $DB;
        $info = new \completion_info(get_course($courseid));
        if (!$info->is_enabled()) {
            throw api_exception::field('completion', 'completion tracking is disabled in this course');
        }
        $changes = [];
        if (isset($completion['tracking'])) {
            $tracking = $completion['tracking'];
            if (!in_array($tracking, [COMPLETION_TRACKING_NONE, COMPLETION_TRACKING_MANUAL, COMPLETION_TRACKING_AUTOMATIC], true)) {
                throw api_exception::field('completion.tracking', 'must be 0, 1 or 2');
            }
            $changes['completion'] = $tracking;
        }
        if (isset($completion['view'])) {
            $changes['completionview'] = (int) $completion['view'];
        }
        if (isset($completion['usegrade'])) {
            $changes['completionusegrade'] = (int) $completion['usegrade'];
            if (!$completion['usegrade']) {
                // Otherwise the old rule stays.
                $changes['completiongradeitemnumber'] = null;
            }
        }
        if (isset($completion['passgrade'])) {
            if (!$DB->get_manager()->field_exists('course_modules', 'completionpassgrade')) {
                throw api_exception::field('completion.passgrade', 'needs Moodle 4.0 or later');
            }
            $changes['completionpassgrade'] = (int) $completion['passgrade'];
        }
        if (isset($completion['expected'])) {
            $changes['completionexpected'] = $completion['expected'];
        }
        return $changes;
    }

    /**
     * Update_moduleinfo() ignores completion changes unless they are unlocked, which wipes the
     * completion data of students. Unlock only when there is none, or when the caller asked.
     *
     * @param \stdClass $cm Course module.
     * @param array $completion The completion structure.
     * @param bool $reset The caller allows wiping completion data.
     * @return array
     */
    public static function unlock_completion($cm, array $completion, $reset) {
        if (array_keys($completion) === ['expected']) {
            return []; // The expected date can change without a reset.
        }
        if (!$reset && self::has_completion_data($cm)) {
            throw api_exception::field(
                'completion',
                'students already have completion data; send resetcompletion=true to wipe it'
            );
        }
        return ['completionunlocked' => 1];
    }

    /**
     * Whether students have completion data for the activity.
     *
     * @param \stdClass $cm
     * @return bool
     */
    public static function has_completion_data($cm) {
        $info = new \completion_info(get_course($cm->course));
        return $info->count_user_data(get_fast_modinfo($cm->course)->get_cm($cm->id)) > 0;
    }

    /**
     * The response of create_<type> and update_<type>.
     *
     * @param \stdClass $saved Module info.
     * @param string $modname Module name.
     * @param string[]|null $warnings
     * @return array
     */
    public static function response($saved, $modname, $warnings = []) {
        return [
            'cmid' => (int) $saved->coursemodule,
            'instanceid' => (int) $saved->instance,
            'url' => (new \moodle_url("/mod/{$modname}/view.php", ['id' => $saved->coursemodule]))->out(false),
            'warnings' => $warnings ?: [],
        ];
    }

    /**
     * The structure of response().
     *
     * @return external_single_structure
     */
    public static function response_structure() {
        return new external_single_structure([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'instanceid' => new external_value(PARAM_INT, 'Id in the module table'),
            'url' => new external_value(PARAM_URL, 'Activity page'),
            'warnings' => new \core_external\external_multiple_structure(new external_value(PARAM_TEXT, 'Warning')),
        ]);
    }
}
