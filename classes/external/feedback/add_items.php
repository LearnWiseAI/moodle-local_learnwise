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

namespace local_learnwise\external\feedback;

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_learnwise\api_exception;
use local_learnwise\external\content_api;
use local_learnwise\local\activity\base;
use local_learnwise\local\editor_files;
use local_learnwise\local\module_writer;

/**
 * Add questions and other items to a feedback, at the end.
 *
 * The presentation of each item is built as the edit form of its type builds it. The item
 * classes of mod/feedback/item/ give whether it has a value; feedback_create_item() is gone in 4.5.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_items extends content_api {
    /** @var string[] The item types this function adds. */
    const TYPES = ['textfield', 'textarea', 'numeric', 'multichoice', 'multichoicerated', 'info', 'label', 'pagebreak'];

    /** @var int[] Info item modes. */
    const INFO_MODES = ['responsetime' => 1, 'course' => 2, 'category' => 3];

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'cmid' => base::value(PARAM_INT, 'Course module id of the feedback', true),
            'items' => new external_multiple_structure(new external_single_structure([
                'type' => new external_value(PARAM_ALPHA, implode(', ', self::TYPES)),
                'name' => new external_value(PARAM_RAW, 'Question text; for a label its HTML content', VALUE_DEFAULT, ''),
                'label' => new external_value(PARAM_TEXT, 'Short label used in reports and exports', VALUE_DEFAULT, ''),
                'required' => new external_value(PARAM_BOOL, 'An answer is required', VALUE_DEFAULT, false),
                'options' => new external_multiple_structure(
                    new external_value(PARAM_RAW, 'Option'),
                    'multichoice: the choices; multichoicerated: "value/choice" per choice; textfield: [size, maxlength]; '
                    . 'textarea: [width, height]; numeric: [from, to]; info: [responsetime|course|category]',
                    VALUE_DEFAULT,
                    []
                ),
                'subtype' => new external_value(PARAM_ALPHA, 'For multichoice types: r radio, c checkboxes (multichoice only), '
                    . 'd drop-down', VALUE_DEFAULT, 'r'),
            ]), 'The items, added in this order'),
        ]);
    }

    /**
     * Add the items.
     *
     * @param array $params
     * @return array
     */
    protected static function run(array $params) {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/feedback/lib.php');
        $context = self::module_context($params['cmid']);
        $cm = get_coursemodule_from_id('feedback', $params['cmid']);
        if (!$cm) {
            throw new \moodle_exception('invalidcoursemodule');
        }
        require_capability('mod/feedback:edititems', $context);
        if (empty($params['items'])) {
            throw api_exception::field('items', 'send at least one item');
        }
        $feedback = $DB->get_record('feedback', ['id' => $cm->instance], '*', MUST_EXIST);

        // Build every record first, so a wrong item saves nothing.
        $records = [];
        foreach ($params['items'] as $i => $item) {
            $records[] = self::record($feedback, $item, "items[{$i}]", $context);
        }
        $ids = module_writer::save(function () use ($DB, $feedback, $records, $context) {
            $position = (int) $DB->get_field('feedback_item', 'MAX(position)', ['feedback' => $feedback->id]);
            $ids = [];
            foreach ($records as $i => $record) {
                $record->position = ++$position;
                $ids[] = $id = $DB->insert_record('feedback_item', $record);
                if ($record->typ === 'label') {
                    // With the editor options of the label item; its files belong to the item.
                    $options = ['maxfiles' => EDITOR_UNLIMITED_FILES, 'trusttext' => true, 'context' => $context];
                    $html = editor_files::save_to_area(
                        $record->presentation,
                        $context,
                        'mod_feedback',
                        'item',
                        $id,
                        $options,
                        "items[{$i}].name"
                    );
                    if ($html !== $record->presentation) {
                        $DB->set_field('feedback_item', 'presentation', $html, ['id' => $id]);
                    }
                }
            }
            return $ids;
        });

        $items = [];
        foreach ($ids as $id) {
            $record = $DB->get_record('feedback_item', ['id' => $id], 'id, typ, position', MUST_EXIST);
            $items[] = ['id' => (int) $record->id, 'type' => $record->typ, 'position' => (int) $record->position];
        }
        return ['cmid' => (int) $cm->id, 'items' => $items];
    }

    /**
     * The feedback_item record of one item.
     *
     * @param \stdClass $feedback
     * @param array $item
     * @param string $field Name of the item in error messages.
     * @param \context $context
     * @return \stdClass
     */
    private static function record($feedback, array $item, $field, $context) {
        $type = $item['type'];
        if (!in_array($type, self::TYPES, true)) {
            throw api_exception::field("{$field}.type", 'must be one of ' . implode(', ', self::TYPES));
        }
        $itemclass = feedback_get_item_class($type);
        $options = array_values($item['options']);
        $name = trim($item['name']);
        if ($name === '' && !in_array($type, ['label', 'pagebreak'], true)) {
            throw api_exception::field("{$field}.name", 'required');
        }
        $record = (object) [
            'feedback' => $feedback->id,
            'template' => 0,
            'name' => $name,
            'label' => $item['label'],
            'presentation' => '',
            'typ' => $type,
            'hasvalue' => $itemclass->get_hasvalue(),
            'required' => $itemclass->can_switch_require() ? (int) $item['required'] : 0,
            'dependitem' => 0,
            'dependvalue' => '',
            'options' => '',
        ];
        switch ($type) {
            case 'textfield':
                $record->presentation = self::numbers($options, [30, 255], "{$field}.options", 1);
                break;
            case 'textarea':
                $record->presentation = self::numbers($options, [40, 5], "{$field}.options", 1);
                break;
            case 'numeric':
                // Empty is no limit, stored as "-".
                $range = [];
                foreach ([0, 1] as $index) {
                    $value = isset($options[$index]) ? trim($options[$index]) : '';
                    if ($value !== '' && !is_numeric($value)) {
                        throw api_exception::field("{$field}.options", 'from and to must be numbers or empty');
                    }
                    $range[] = $value === '' ? '-' : (float) $value;
                }
                if ($range[0] !== '-' && $range[1] !== '-' && $range[0] > $range[1]) {
                    $range = [$range[1], $range[0]];
                }
                $record->presentation = implode('|', $range);
                break;
            case 'multichoice':
            case 'multichoicerated':
                $choices = array_filter(array_map('trim', $options), function ($choice) {
                    return $choice !== '';
                });
                if (!$choices) {
                    throw api_exception::field("{$field}.options", 'send at least one choice');
                }
                $subtypes = $type === 'multichoice' ? ['r', 'c', 'd'] : ['r', 'd'];
                if (!in_array($item['subtype'], $subtypes, true)) {
                    throw api_exception::field("{$field}.subtype", 'must be one of ' . implode(', ', $subtypes));
                }
                if ($type === 'multichoice') {
                    $values = implode(FEEDBACK_MULTICHOICE_LINE_SEP, $choices);
                    $record->presentation = $item['subtype'] . FEEDBACK_MULTICHOICE_TYPE_SEP . $values;
                    $record->options = FEEDBACK_MULTICHOICE_HIDENOSELECT;
                } else {
                    /** @var \feedback_item_multichoicerated $rated */
                    $rated = $itemclass;
                    $values = $rated->prepare_presentation_values_save(
                        implode("\n", $choices),
                        FEEDBACK_MULTICHOICERATED_VALUE_SEP2,
                        FEEDBACK_MULTICHOICERATED_VALUE_SEP
                    );
                    $record->presentation = $item['subtype'] . FEEDBACK_MULTICHOICERATED_TYPE_SEP . $values;
                    $record->options = FEEDBACK_MULTICHOICERATED_HIDENOSELECT;
                }
                break;
            case 'info':
                $mode = isset($options[0]) ? $options[0] : 'course';
                if (!isset(self::INFO_MODES[$mode])) {
                    throw api_exception::field("{$field}.options", 'must be responsetime, course or category');
                }
                $record->presentation = self::INFO_MODES[$mode];
                break;
            case 'label':
                $record->presentation = module_writer::restore_file_links($name, $context, 'feedback', 'item');
                $record->name = '';
                break;
            case 'pagebreak':
                $record->name = '';
                break;
        }
        return $record;
    }

    /**
     * Two positive whole numbers joined by "|", with defaults.
     *
     * @param array $options
     * @param int[] $defaults
     * @param string $field
     * @param int $min
     * @return string
     */
    private static function numbers(array $options, array $defaults, $field, $min) {
        $values = [];
        foreach ($defaults as $index => $default) {
            $value = isset($options[$index]) && trim($options[$index]) !== '' ? trim($options[$index]) : $default;
            if (!ctype_digit((string) $value) || $value < $min) {
                throw api_exception::field($field, "must be whole numbers of {$min} or more");
            }
            $values[] = (int) $value;
        }
        return implode('|', $values);
    }

    /**
     * The response.
     *
     * @return external_single_structure
     */
    public static function execute_returns() {
        return new external_single_structure([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'items' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Item id'),
                'type' => new external_value(PARAM_ALPHA, 'Item type'),
                'position' => new external_value(PARAM_INT, 'Position in the feedback'),
            ]), 'The items added'),
        ]);
    }
}
