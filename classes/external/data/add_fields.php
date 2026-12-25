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

namespace local_learnwise\external\data;

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_learnwise\api_exception;
use local_learnwise\external\content_api;
use local_learnwise\local\activity\base;
use local_learnwise\local\module_writer;

/**
 * Add fields to a database activity, as mod/data/field.php does.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_fields extends content_api {
    /** @var string[] Field types whose options are the choices. */
    const CHOICE_TYPES = ['menu', 'multimenu', 'radiobutton', 'checkbox'];

    /** @var array Settings the field page fills in by default, by type. */
    const DEFAULTS = [
        'textarea' => ['param2' => 60, 'param3' => 35, 'param4' => FORMAT_HTML],
    ];

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'cmid' => base::value(PARAM_INT, 'Course module id of the database', true),
            'fields' => new external_multiple_structure(new external_single_structure([
                'type' => new external_value(PARAM_PLUGIN, 'Field type, such as text, textarea, number, date, url, menu, '
                    . 'multimenu, radiobutton, checkbox, file, picture or latlong'),
                'name' => new external_value(PARAM_TEXT, 'Field name, unique in the database'),
                'description' => new external_value(PARAM_TEXT, 'Description', VALUE_DEFAULT, ''),
                'required' => new external_value(PARAM_BOOL, 'Required', VALUE_DEFAULT, false),
                'options' => new external_multiple_structure(
                    new external_value(PARAM_TEXT, 'Choice'),
                    'The choices of menu, multimenu, radiobutton and checkbox fields',
                    VALUE_DEFAULT,
                    []
                ),
            ]), 'The fields, added in this order'),
        ]);
    }

    /**
     * Add the fields.
     *
     * @param array $params
     * @return array
     */
    protected static function run(array $params) {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/data/lib.php');
        $context = self::module_context($params['cmid']);
        $cm = get_coursemodule_from_id('data', $params['cmid']);
        if (!$cm) {
            throw new \moodle_exception('invalidcoursemodule');
        }
        require_capability('mod/data:managetemplates', $context);
        if (empty($params['fields'])) {
            throw api_exception::field('fields', 'send at least one field');
        }
        $data = $DB->get_record('data', ['id' => $cm->instance], '*', MUST_EXIST);
        $types = array_keys(\core_component::get_plugin_list('datafield'));

        // Check every field first, so a wrong field saves nothing.
        $inputs = [];
        $names = [];
        foreach ($params['fields'] as $i => $field) {
            $name = trim($field['name']);
            if (!in_array($field['type'], $types, true)) {
                throw api_exception::field("fields[{$i}].type", 'must be one of ' . implode(', ', $types));
            }
            if ($name === '' || data_fieldname_exists($name, $data->id) || isset($names[$name])) {
                throw api_exception::field("fields[{$i}].name", get_string('invalidfieldname', 'data'));
            }
            $names[$name] = true;
            $input = (object) ([
                'name' => $name,
                'description' => $field['description'],
                'required' => (int) $field['required'],
            ] + (isset(self::DEFAULTS[$field['type']]) ? self::DEFAULTS[$field['type']] : []));
            if (in_array($field['type'], self::CHOICE_TYPES, true)) {
                $choices = array_filter(array_map('trim', $field['options']), function ($choice) {
                    return $choice !== '';
                });
                if (!$choices) {
                    throw api_exception::field("fields[{$i}].options", 'send at least one choice');
                }
                $input->param1 = implode("\n", $choices);
            }
            $instance = data_get_field_new($field['type'], $data);
            if (method_exists($instance, 'validate') && ($errors = $instance->validate($input))) {
                // Moodle 4.1 and later.
                throw api_exception::field("fields[{$i}]", implode('; ', $errors));
            }
            $inputs[] = [$field['type'], $input];
        }

        $ids = module_writer::save(function () use ($data, $inputs) {
            $ids = [];
            foreach ($inputs as $item) {
                [$type, $input] = $item;
                $field = data_get_field_new($type, $data);
                $field->define_field($input);
                $field->insert_field();
                data_append_new_field_to_templates($data, $input->name);
                $ids[] = $field->field->id;
            }
            return $ids;
        });

        $fields = [];
        foreach ($ids as $id) {
            $record = $DB->get_record('data_fields', ['id' => $id], 'id, type, name', MUST_EXIST);
            $fields[] = ['id' => (int) $record->id, 'type' => $record->type, 'name' => $record->name];
        }
        return ['cmid' => (int) $cm->id, 'fields' => $fields];
    }

    /**
     * The response.
     *
     * @return external_single_structure
     */
    public static function execute_returns() {
        return new external_single_structure([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'fields' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Field id'),
                'type' => new external_value(PARAM_PLUGIN, 'Field type'),
                'name' => new external_value(PARAM_TEXT, 'Field name'),
            ]), 'The fields added'),
        ]);
    }
}
