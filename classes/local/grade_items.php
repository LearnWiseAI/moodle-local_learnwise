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

require_once($CFG->libdir . '/gradelib.php');

/**
 * Creates and updates manual grade items, as grade/edit/tree/item.php does.
 *
 * Moodle's own form runs through core_form_dynamic_form in recent versions, which needs a
 * browser session key and fails with a token.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grade_items {
    /**
     * The fields both functions take.
     *
     * @param bool $create
     * @return external_value[]
     */
    public static function fields($create) {
        return [
            'itemname' => base::value(PARAM_TEXT, 'Name', $create),
            'gradecategoryid' => base::value(PARAM_INT, 'Grade category id; default: the course category'),
            'grademax' => base::value(PARAM_FLOAT, 'Maximum grade, for point grades; default 100'),
            'grademin' => base::value(PARAM_FLOAT, 'Minimum grade, for point grades; default 0'),
            'gradepass' => base::value(PARAM_FLOAT, 'Grade to pass'),
            'scaleid' => base::value(PARAM_INT, 'Grade with this scale instead of points; 0 for points'),
            'hidden' => base::value(PARAM_BOOL, 'Hidden from students'),
        ];
    }

    /**
     * Create a manual grade item.
     *
     * @param \stdClass $course
     * @param array $fields The fields that were sent.
     * @return array The response.
     */
    public static function create($course, array $fields) {
        require_capability('moodle/grade:manage', \context_course::instance($course->id));
        $item = new \grade_item(['courseid' => $course->id, 'itemtype' => 'manual'], false);
        $item->gradetype = GRADE_TYPE_VALUE;
        $item->grademax = 100;
        $item->grademin = 0;
        $item->gradepass = 0;
        self::apply($item, $fields);
        $id = module_writer::save(function () use ($item, $fields) {
            $item->insert();
            if (isset($fields['gradecategoryid'])) {
                $item->set_parent($fields['gradecategoryid'], false);
            }
            if (isset($fields['hidden'])) {
                $item->set_hidden((int) $fields['hidden'], false);
            }
            return $item->id;
        });
        return self::response($course, $id);
    }

    /**
     * Update a manual grade item. Fields that were not sent keep their values.
     *
     * @param \grade_item $item
     * @param array $fields The fields that were sent.
     * @return array The response.
     */
    public static function update(\grade_item $item, array $fields) {
        require_capability('moodle/grade:manage', \context_course::instance($item->courseid));
        if ($item->itemtype !== 'manual') {
            throw api_exception::field('itemid', 'only manual grade items can be changed here; '
                . 'activity grades follow their activity');
        }
        self::apply($item, $fields);
        module_writer::save(function () use ($item, $fields) {
            $item->update();
            if (isset($fields['gradecategoryid']) && $fields['gradecategoryid'] != $item->categoryid) {
                $item->set_parent($fields['gradecategoryid'], false);
            }
            if (isset($fields['hidden'])) {
                $item->set_hidden((int) $fields['hidden'], false);
            }
        });
        return self::response(get_course($item->courseid), $item->id);
    }

    /**
     * Check the fields and set them on the item.
     *
     * @param \grade_item $item
     * @param array $fields
     */
    private static function apply(\grade_item $item, array $fields) {
        global $DB;
        if (isset($fields['itemname'])) {
            $name = trim($fields['itemname']);
            if ($name === '' || \core_text::strlen($name) > 255) {
                throw api_exception::field('itemname', 'required, 255 characters at most');
            }
            $item->itemname = $name;
        }
        if (
            isset($fields['gradecategoryid'])
                && !$DB->record_exists('grade_categories', ['id' => $fields['gradecategoryid'], 'courseid' => $item->courseid])
        ) {
            throw api_exception::field('gradecategoryid', 'no such grade category in this course');
        }
        if (isset($fields['scaleid'])) {
            if ($fields['scaleid']) {
                $scale = \grade_scale::fetch(['id' => $fields['scaleid']]);
                if (!$scale || ($scale->courseid && $scale->courseid != $item->courseid)) {
                    throw api_exception::field('scaleid', 'no such scale in this course');
                }
                $scale->load_items();
                $item->gradetype = GRADE_TYPE_SCALE;
                $item->scaleid = $scale->id;
                $item->grademin = 1;
                $item->grademax = count($scale->scale_items);
            } else {
                $item->gradetype = GRADE_TYPE_VALUE;
                /* @phpstan-ignore assign.propertyType (the column is nullable, as core sets it) */
                $item->scaleid = null;
            }
        }
        if ($item->gradetype == GRADE_TYPE_SCALE && (isset($fields['grademax']) || isset($fields['grademin']))) {
            throw api_exception::field('grademax', 'a scale sets the grade range');
        }
        foreach (['grademax', 'grademin', 'gradepass'] as $name) {
            if (isset($fields[$name])) {
                $item->$name = $fields[$name];
            }
        }
        if ($item->grademax <= $item->grademin) {
            throw api_exception::field('grademax', 'must be more than grademin');
        }
        if (!isset($fields['gradepass']) && ($item->gradepass < $item->grademin || $item->gradepass > $item->grademax)) {
            $item->gradepass = 0; // The range changed; the old grade to pass no longer fits.
        }
        if ($item->gradepass && ($item->gradepass < $item->grademin || $item->gradepass > $item->grademax)) {
            throw api_exception::field('gradepass', 'must be between grademin and grademax');
        }
    }

    /**
     * The response of both functions.
     *
     * @param \stdClass $course
     * @param int $itemid
     * @return array
     */
    private static function response($course, $itemid) {
        $item = \grade_item::fetch(['id' => $itemid]);
        return [
            'itemid' => (int) $item->id,
            'courseid' => (int) $course->id,
            'gradecategoryid' => (int) $item->categoryid,
            'url' => (new \moodle_url('/grade/edit/tree/index.php', ['id' => $course->id]))->out(false),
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
            'itemid' => new external_value(PARAM_INT, 'Grade item id'),
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'gradecategoryid' => new external_value(PARAM_INT, 'Grade category id'),
            'url' => new external_value(PARAM_URL, 'Gradebook setup page'),
            'warnings' => new \core_external\external_multiple_structure(new external_value(PARAM_TEXT, 'Warning')),
        ]);
    }
}
