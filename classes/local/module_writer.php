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

use local_learnwise\api_exception;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Creates and updates activities with the settings the module's own edit form would have saved.
 *
 * Core update_moduleinfo() expects the full data of the edit form. get_moduleinfo_data() alone
 * misses every setting that the form unpacks or stores outside the module table, so saving it
 * would switch off assignment submission types, clear URL parameters, and so on. This class builds
 * the edit form on the server, takes the missing settings from it, and runs its validation.
 *
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class module_writer {
    /**
     * Create an activity.
     *
     * @param \stdClass $course The course.
     * @param string $modname Module name, such as assign.
     * @param int $sectionid Id of the course section.
     * @param array|callable $changes The properties to set, or a function that gets the form data and returns them.
     * @param int $beforecmid Course module to insert the activity before, 0 for the end of the section.
     * @param callable|null $aftersave Called with the saved module info, in the same transaction.
     * @return \stdClass The saved module info, with coursemodule and instance.
     */
    public static function create($course, $modname, $sectionid, $changes, $beforecmid = 0, $aftersave = null) {
        global $DB;
        $section = $DB->get_record('course_sections', ['id' => $sectionid, 'course' => $course->id]);
        if (!$section) {
            throw new api_exception('invalidfields', 'local_learnwise', '', 'sectionid: no such section in this course');
        }
        if ($beforecmid) {
            $before = $DB->get_record('course_modules', ['id' => $beforecmid, 'course' => $course->id]);
            if (!$before || $before->section != $section->id) {
                throw new api_exception('invalidfields', 'local_learnwise', '', 'beforecmid: not an activity of this section');
            }
        }
        // Checks moodle/course:manageactivities and mod/<type>:addinstance.
        [, , , , $data] = prepare_new_moduleinfo_data($course, $modname, $section->section);
        $form = self::fill_from_form($modname, $data, $section->section, null, $course);
        self::apply($form, $data, $changes, $modname, \context_course::instance($course->id));
        return self::save(function () use ($data, $course, $modname, $section, $beforecmid, $aftersave, $form) {
            global $DB;
            // Page_add_instance() reads the content editor, and saves its draft files, only when it gets the form.
            $saved = add_moduleinfo($data, $course, $modname === 'page' ? $form : null);
            if ($beforecmid) {
                // Add_moduleinfo() ignores beforemod before 4.2, so move the activity afterwards.
                // Not before Moodle 5.2; phpstan.neon ignores the version-dependent errors.
                if (method_exists('\\core_courseformat\\local\\cmactions', 'move_before')) {
                    // Newer Moodle versions replace moveto_module() with the course format actions.
                    \core_courseformat\formatactions::cm($course)->move_before($saved->coursemodule, $beforecmid);
                } else {
                    $cm = get_coursemodule_from_id($modname, $saved->coursemodule, $course->id, false, MUST_EXIST);
                    $section = $DB->get_record('course_sections', ['id' => $section->id], '*', MUST_EXIST);
                    $before = $DB->get_record('course_modules', ['id' => $beforecmid], '*', MUST_EXIST);
                    moveto_module($cm, $section, $before);
                }
            }
            if ($aftersave) {
                $aftersave($saved);
            }
            return $saved;
        });
    }

    /**
     * Update an activity. Settings that are not in $changes keep their values.
     *
     * @param int $cmid Course module id.
     * @param string $modname Module name, such as assign.
     * @param array|callable $changes The properties to set, or a function that gets the form data and returns them.
     * @param callable|null $aftersave Called with the saved module info, in the same transaction.
     * @return \stdClass The saved module info, with coursemodule and instance.
     */
    public static function update($cmid, $modname, $changes, $aftersave = null) {
        $cm = get_coursemodule_from_id($modname, $cmid, 0, false, MUST_EXIST);
        $course = get_course($cm->course);
        // Checks moodle/course:manageactivities.
        [$cm, $context, $module, $data, $section] = get_moduleinfo_data($cm, $course);
        $form = self::fill_from_form($module->name, $data, $section->section, $cm, $course);
        self::apply($form, $data, $changes, $module->name, $context);
        return self::save(function () use ($cm, $data, $course, $aftersave) {
            $saved = update_moduleinfo($cm, $data, $course)[1];
            if ($aftersave) {
                $aftersave($saved);
            }
            return $saved;
        });
    }

    /**
     * Adds every setting that $data does not hold yet, as the edit form would show it.
     *
     * @param string $modname Module name.
     * @param \stdClass $data Module info from prepare_new_moduleinfo_data() or get_moduleinfo_data().
     * @param int $sectionnum Section number.
     * @param \stdClass|null $cm Course module, null on create.
     * @param \stdClass $course The course.
     * @return \moodleform_mod The edit form.
     */
    private static function fill_from_form($modname, $data, $sectionnum, $cm, $course) {
        global $CFG;
        require_once($CFG->dirroot . "/mod/{$modname}/mod_form.php");
        $class = "mod_{$modname}_mod_form";
        $form = new $class($data, $sectionnum, $cm, $course);
        $stored = (array) $data;
        $form->data_preprocessing($stored);
        $form->set_data($data);

        foreach (self::quickform($form)->exportValues() + $stored as $name => $value) {
            // Stored values win: date selectors round to the minute.
            if (property_exists($data, $name) || preg_match('/^(sesskey$|_qf__|mform_|submitbutton)/', $name)) {
                continue;
            }
            $data->$name = self::fill_empty_editors($value);
        }
        // A file manager holds a draft item id, which the instance functions save to the module.
        // When a module table column has the same name (lesson mediafile), use the draft that
        // data_preprocessing() prepared from the stored files; an empty one exports nothing.
        foreach (self::quickform($form)->_elements as $element) {
            $name = $element->getName();
            if ($element->getType() !== 'filemanager' || (isset($data->$name) && self::is_id($data->$name))) {
                continue;
            }
            $data->$name = isset($stored[$name]) && self::is_id($stored[$name]) ? $stored[$name] : 0;
        }
        if (!$cm && $modname === 'feedback') {
            $data->page_after_submit = ''; // The column has no default.
        }
        $data->cmidnumber = isset($data->cmidnumber) ? $data->cmidnumber : '';
        $data->completionunlocked = 0;
        return $form;
    }

    /**
     * Whether a value is a positive whole number, such as a draft item id.
     *
     * @param mixed $value
     * @return bool
     */
    private static function is_id($value) {
        return is_scalar($value) && ctype_digit((string) $value) && $value > 0;
    }

    /**
     * The QuickForm object inside a Moodle form.
     *
     * @param \moodleform $form
     * @return \MoodleQuickForm
     */
    public static function quickform($form) {
        $property = new \ReflectionProperty('moodleform', '_form');
        /* @phpstan-ignore smaller.alwaysFalse (Moodle before 4.4 runs on older PHP) */
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true);
        }
        return $property->getValue($form);
    }

    /**
     * An untouched editor exports null text and format; the database columns do not accept null.
     *
     * @param mixed $value
     * @return mixed
     */
    private static function fill_empty_editors($value) {
        if (!is_array($value)) {
            return $value;
        }
        if (array_key_exists('text', $value)) {
            $value['text'] = (string) $value['text'];
            $value['format'] = isset($value['format']) ? $value['format'] : FORMAT_HTML;
            return $value;
        }
        return array_map([self::class, 'fill_empty_editors'], $value);
    }

    /**
     * Apply the changes to the module info and run the form validation.
     *
     * @param \moodleform_mod $form The edit form.
     * @param \stdClass $data Module info.
     * @param array|callable $changes Properties to set.
     * @param string $modname Module name.
     * @param \context $context Module context, or course context on create.
     */
    private static function apply($form, $data, $changes, $modname, $context) {
        if (is_callable($changes)) {
            $changes = $changes($data, $form);
        }
        $mform = self::quickform($form);
        $editors = []; // Editor element => field, of the editors that were sent.
        foreach ($changes as $name => $value) {
            if ($name === 'intro') {
                $data->introeditor['text'] = self::restore_file_links($value, $context, $modname, 'intro');
                $data->introeditor['format'] = FORMAT_HTML;
                $editors['introeditor'] = 'intro';
            } else if ($modname === 'page' && $name === 'content') {
                // The page module reads the editor field, not the content column.
                $data->page['text'] = self::restore_file_links($value, $context, 'page', 'content');
                $data->page['format'] = FORMAT_HTML;
                $editors['page'] = 'content';
            } else {
                self::check_option($mform, $name, $value);
                $data->$name = $value;
                $iseditor = $mform->elementExists($name) && $mform->getElement($name)->getType() === 'editor';
                if ($iseditor && is_array($value) && isset($value['text'])) {
                    $editors[$name] = preg_replace('/editor$/', '', $name); // Such as activityeditor: activity.
                }
            }
        }
        foreach ($editors as $name => $field) {
            // Data URIs become files of the draft area of the editor, which the module saves with the form.
            $editor = $data->$name;
            if (empty($editor['itemid'])) {
                $editor['itemid'] = file_get_unused_draft_itemid();
            }
            $options = editor_files::element_options($mform, $name);
            $editor['text'] = editor_files::store_data_uris($editor['text'], $editor['itemid'], $options, $field);
            // The form prepared the draft area with the stored files; those the new text does not link go.
            editor_files::remove_unused_files($editor['text'], $editor['itemid']);
            $data->$name = $editor;
        }
        $check = (array) $data;
        $check['instance'] = (int) $check['instance']; // Empty string on create; the form posts 0.
        $check['coursemodule'] = (int) $check['coursemodule'];
        $check['availabilityconditionsjson'] = (string) (isset($check['availabilityconditionsjson'])
            ? $check['availabilityconditionsjson'] : '');
        // The required rules run before validation() in a browser submission; on Moodle 3.9 nothing else checks them.
        $errors = self::required_errors($mform, $data) + ($form->validation($check, []) ?: []);
        if ($errors) {
            $messages = [];
            foreach ($errors as $name => $message) {
                $messages[] = "{$name}: {$message}";
            }
            throw new api_exception('invalidfields', 'local_learnwise', '', implode('; ', $messages));
        }
    }

    /**
     * The elements the form marks required that are empty, checked with the rule of the form.
     *
     * @param \MoodleQuickForm $mform
     * @param \stdClass $data Module info, with the changes.
     * @return string[] Element name => message.
     */
    private static function required_errors($mform, $data) {
        $rule = new \MoodleQuickForm_Rule_Required();
        $errors = [];
        foreach ($mform->_required as $name) {
            if (!$mform->elementExists($name) || $mform->isElementFrozen($name)) {
                continue;
            }
            $value = self::form_value($data, $name);
            if (!$rule->validate($value)) {
                // As MoodleQuickForm::_setDefaultRuleMessages(): a rule without a message shows err_required.
                $errors[$name] = get_string('err_required', 'form');
                foreach ($mform->_rules[$name] ?? [] as $registered) {
                    if ($registered['type'] === 'required' && (string) $registered['message'] !== '') {
                        $errors[$name] = $registered['message']; // Such as "at least one option" of a choice.
                    }
                }
            }
        }
        return $errors;
    }

    /**
     * The value of a form element in the module info; option[0] is $data->option[0].
     *
     * @param \stdClass $data Module info.
     * @param string $name Element name.
     * @return mixed Null when there is none.
     */
    private static function form_value($data, $name) {
        $path = explode('[', str_replace(']', '', $name));
        $value = $data;
        foreach ($path as $key) {
            if (is_object($value) && isset($value->$key)) {
                $value = $value->$key;
            } else if (is_array($value) && isset($value[$key])) {
                $value = $value[$key];
            } else {
                return null;
            }
        }
        return $value;
    }

    /**
     * A value for a drop-down of the form must be one of its options; the form validation does not check that.
     *
     * @param \MoodleQuickForm $mform
     * @param string $name Element name.
     * @param mixed $value
     */
    private static function check_option($mform, $name, $value) {
        if (!is_scalar($value) || !$mform->elementExists($name)) {
            return;
        }
        $element = $mform->getElement($name);
        if ($element->getType() !== 'select' || $element->getMultiple()) {
            return;
        }
        $allowed = [];
        foreach ($element->_options as $option) {
            $allowed[] = (string) $option['attr']['value'];
        }
        if (!in_array((string) $value, $allowed, true)) {
            throw new api_exception(
                'invalidfields',
                'local_learnwise',
                '',
                "{$name}: must be one of " . implode(', ', $allowed)
            );
        }
    }

    /**
     * Turns file URLs that a read endpoint returned back into @@PLUGINFILE@@.
     *
     * @param string $html
     * @param \context $context The context the files belong to.
     * @param string $modname Module name, or course for course sections.
     * @param string $filearea
     * @return string
     */
    public static function restore_file_links($html, $context, $modname, $filearea) {
        global $CFG;
        $component = $modname === 'course' ? 'course' : "mod_{$modname}";
        $base = preg_quote($CFG->wwwroot, '~') . '/(?:local/learnwise/api/file|webservice/pluginfile|pluginfile)\.php';
        $component = preg_quote($component, '~');
        $filearea = preg_quote($filearea, '~');
        return preg_replace("~{$base}/{$context->id}/{$component}/{$filearea}/(?:\\d+/)?~", '@@PLUGINFILE@@/', $html);
    }

    /**
     * Run a write in a transaction and discard what it prints.
     *
     * Core update_moduleinfo() has no transaction, and some modules echo HTML, which would break the JSON.
     *
     * @param callable $write
     * @return mixed What $write returns.
     */
    public static function save(callable $write) {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        ob_start();
        try {
            $result = $write();
            $transaction->allow_commit();
            return $result;
        } catch (\Throwable $e) {
            if (!$transaction->is_disposed()) {
                $transaction->rollback($e);
            }
            throw $e;
        } finally {
            ob_end_clean();
        }
    }
}
