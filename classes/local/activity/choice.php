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

use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_learnwise\api_exception;

/**
 * Fields of a choice.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class choice extends base {
    /** @var string Module name. */
    const MODNAME = 'choice';

    /**
     * Fields of a choice.
     *
     * @param bool $create
     * @return array
     */
    protected function own_fields($create) {
        return [
            'options' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Option id, to change an existing option', VALUE_OPTIONAL),
                'text' => new external_value(PARAM_TEXT, 'Option text; "" deletes the option and its answers'),
                'limit' => new external_value(PARAM_INT, 'Maximum answers, with limitanswers', VALUE_OPTIONAL),
            ]), 'Options. Without an id an option is added; options not listed stay as they are', VALUE_DEFAULT, []),
            'allowmultiple' => self::value(PARAM_BOOL, 'Students may choose more than one option'),
            'allowupdate' => self::value(PARAM_BOOL, 'Students may change their choice'),
            'limitanswers' => self::value(PARAM_BOOL, 'Limit the number of answers per option'),
            'timeopen' => self::value(PARAM_INT, 'Opens, Unix time, 0 = off'),
            'timeclose' => self::value(PARAM_INT, 'Closes, Unix time, 0 = off'),
        ];
    }

    /**
     * Turn the options into the parallel arrays option[], limit[] and optionid[] of the form.
     *
     * @param array $params
     * @param \stdClass $data
     * @param bool $create
     * @param \context $context
     * @return array
     */
    protected function own_changes(array $params, \stdClass $data, $create, $context) {
        global $DB;
        if (empty($params['options'])) {
            if ($create) {
                throw api_exception::field('options', 'a choice needs at least one option');
            }
            return $params;
        }
        // Start from the stored options, in the order the form shows them.
        $options = [];
        if (!$create) {
            $records = $DB->get_records('choice_options', ['choiceid' => $data->instance], 'id');
            foreach ($records as $record) {
                $options[$record->id] = ['text' => $record->text, 'limit' => (int) $record->maxanswers, 'id' => $record->id];
            }
        }
        $new = [];
        foreach ($params['options'] as $i => $option) {
            $limit = isset($option['limit']) ? $option['limit'] : null;
            if ($limit !== null && $limit < 0) {
                throw api_exception::field("options[{$i}].limit", 'must be 0 or more');
            }
            if (!empty($option['id'])) {
                if (!isset($options[$option['id']])) {
                    throw api_exception::field("options[{$i}].id", 'no such option in this choice');
                }
                $options[$option['id']]['text'] = $option['text'];
                if ($limit !== null) {
                    $options[$option['id']]['limit'] = $limit;
                }
            } else if (trim($option['text']) !== '') {
                $new[] = ['text' => $option['text'], 'limit' => (int) $limit, 'id' => 0];
            }
        }
        $all = array_merge(array_values($options), $new);
        if (
            !array_filter($all, function ($option) {
                return trim($option['text']) !== '';
            })
        ) {
            throw api_exception::field('options', 'a choice needs at least one option');
        }
        // Deleted options, with an empty text, go last: the form requires the first option, and
        // choice_update_instance() deletes by option id whatever the order.
        usort($all, function ($a, $b) {
            return (int) (trim($a['text']) === '') - (int) (trim($b['text']) === '');
        });
        unset($params['options']);
        $params['option'] = array_column($all, 'text');
        $params['limit'] = array_column($all, 'limit');
        $params['optionid'] = array_column($all, 'id');
        return $params;
    }
}
