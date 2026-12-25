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

/**
 * External functions and service declaration for Learnwise
 *
 * Documentation: {@link https://moodledev.io/docs/apis/subsystems/external/description}
 *
 * @package    local_learnwise
 * @category   webservice
 * @copyright  2025 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_learnwise_assign_get_submission' => [
        'classname'     => 'local_learnwise\external\assign\get_status',
        'methodname'    => 'execute',
        'classpath'     => 'mod/assign/externallib.php',
        'description'   => 'Returns information about an assignment submission status',
        'type'          => 'read',
        'capabilities'  => 'mod/assign:view, mod/assign:grade',
        'ajax'          => true,
    ],
    'local_learnwise_get_books' => [
        'classname'     => 'local_learnwise\external\books',
        'methodname'    => 'execute',
        'description'   => 'Returns information about an book',
        'type'          => 'read',
        'capabilities'  => 'mod/book:read',
    ],
    'local_learnwise_plugininfo' => [
        'classname'     => 'local_learnwise\external\plugininfo',
        'methodname'    => 'execute',
        'description'   => 'Returns information about a plugin setup',
        'type'          => 'read',
        'capabilities'  => 'local/learnwise:plugininfo',
    ],

    'local_learnwise_upsertlti' => [
        'classname' => 'local_learnwise\external\upsertlti',
        'methodname'    => 'execute',
        'description' => 'Add or update lti configuration',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'moodle/site:config',
    ],

    'local_learnwise_deletelti' => [
        'classname' => 'local_learnwise\external\deletelti',
        'methodname' => 'execute',
        'description' => 'Delete lti configuration',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'moodle/site:config',
    ],

    // Creating and editing course content. Not part of learnwise_service: the service token only reads.
    'local_learnwise_create_page' => [
        'classname'    => 'local_learnwise\external\page\create',
        'methodname'   => 'execute',
        'description'  => 'Create a page.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/page:addinstance',
    ],
    'local_learnwise_update_page' => [
        'classname'    => 'local_learnwise\external\page\update',
        'methodname'   => 'execute',
        'description'  => 'Update a page. Only the fields sent are changed.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities',
    ],
    'local_learnwise_create_label' => [
        'classname'    => 'local_learnwise\external\label\create',
        'methodname'   => 'execute',
        'description'  => 'Create a text and media area.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/label:addinstance',
    ],
    'local_learnwise_update_label' => [
        'classname'    => 'local_learnwise\external\label\update',
        'methodname'   => 'execute',
        'description'  => 'Update a text and media area. Only the fields sent are changed.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities',
    ],
    'local_learnwise_create_url' => [
        'classname'    => 'local_learnwise\external\url\create',
        'methodname'   => 'execute',
        'description'  => 'Create a URL.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/url:addinstance',
    ],
    'local_learnwise_update_url' => [
        'classname'    => 'local_learnwise\external\url\update',
        'methodname'   => 'execute',
        'description'  => 'Update a URL. Only the fields sent are changed.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities',
    ],
    'local_learnwise_create_assign' => [
        'classname'    => 'local_learnwise\external\assign\create',
        'methodname'   => 'execute',
        'description'  => 'Create a assignment.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/assign:addinstance',
    ],
    'local_learnwise_update_assign' => [
        'classname'    => 'local_learnwise\external\assign\update',
        'methodname'   => 'execute',
        'description'  => 'Update a assignment. Only the fields sent are changed.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities',
    ],
    'local_learnwise_create_forum' => [
        'classname'    => 'local_learnwise\external\forum\create',
        'methodname'   => 'execute',
        'description'  => 'Create a forum.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/forum:addinstance',
    ],
    'local_learnwise_update_forum' => [
        'classname'    => 'local_learnwise\external\forum\update',
        'methodname'   => 'execute',
        'description'  => 'Update a forum. Only the fields sent are changed.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities',
    ],
    'local_learnwise_create_quiz' => [
        'classname'    => 'local_learnwise\external\quiz\create',
        'methodname'   => 'execute',
        'description'  => 'Create a quiz.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/quiz:addinstance',
    ],
    'local_learnwise_update_quiz' => [
        'classname'    => 'local_learnwise\external\quiz\update',
        'methodname'   => 'execute',
        'description'  => 'Update a quiz. Only the fields sent are changed.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities',
    ],
    'local_learnwise_create_book' => [
        'classname'    => 'local_learnwise\external\book\create',
        'methodname'   => 'execute',
        'description'  => 'Create a book.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/book:addinstance',
    ],
    'local_learnwise_update_book' => [
        'classname'    => 'local_learnwise\external\book\update',
        'methodname'   => 'execute',
        'description'  => 'Update a book. Only the fields sent are changed.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities',
    ],
    'local_learnwise_create_choice' => [
        'classname'    => 'local_learnwise\external\choice\create',
        'methodname'   => 'execute',
        'description'  => 'Create a choice.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/choice:addinstance',
    ],
    'local_learnwise_update_choice' => [
        'classname'    => 'local_learnwise\external\choice\update',
        'methodname'   => 'execute',
        'description'  => 'Update a choice. Only the fields sent are changed.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities',
    ],
    'local_learnwise_create_feedback' => [
        'classname'    => 'local_learnwise\external\feedback\create',
        'methodname'   => 'execute',
        'description'  => 'Create a feedback.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/feedback:addinstance',
    ],
    'local_learnwise_update_feedback' => [
        'classname'    => 'local_learnwise\external\feedback\update',
        'methodname'   => 'execute',
        'description'  => 'Update a feedback. Only the fields sent are changed.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities',
    ],
    'local_learnwise_create_lti' => [
        'classname'    => 'local_learnwise\external\lti\create',
        'methodname'   => 'execute',
        'description'  => 'Create a external tool.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/lti:addinstance',
    ],
    'local_learnwise_update_lti' => [
        'classname'    => 'local_learnwise\external\lti\update',
        'methodname'   => 'execute',
        'description'  => 'Update a external tool. Only the fields sent are changed.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities',
    ],
    'local_learnwise_create_glossary' => [
        'classname'    => 'local_learnwise\external\glossary\create',
        'methodname'   => 'execute',
        'description'  => 'Create a glossary.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/glossary:addinstance',
    ],
    'local_learnwise_update_glossary' => [
        'classname'    => 'local_learnwise\external\glossary\update',
        'methodname'   => 'execute',
        'description'  => 'Update a glossary. Only the fields sent are changed.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities',
    ],
    'local_learnwise_create_wiki' => [
        'classname'    => 'local_learnwise\external\wiki\create',
        'methodname'   => 'execute',
        'description'  => 'Create a wiki.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/wiki:addinstance',
    ],
    'local_learnwise_update_wiki' => [
        'classname'    => 'local_learnwise\external\wiki\update',
        'methodname'   => 'execute',
        'description'  => 'Update a wiki. Only the fields sent are changed.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities',
    ],
    'local_learnwise_create_data' => [
        'classname'    => 'local_learnwise\external\data\create',
        'methodname'   => 'execute',
        'description'  => 'Create a database.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/data:addinstance',
    ],
    'local_learnwise_update_data' => [
        'classname'    => 'local_learnwise\external\data\update',
        'methodname'   => 'execute',
        'description'  => 'Update a database. Only the fields sent are changed.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities',
    ],
    'local_learnwise_create_lesson' => [
        'classname'    => 'local_learnwise\external\lesson\create',
        'methodname'   => 'execute',
        'description'  => 'Create a lesson.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities, mod/lesson:addinstance',
    ],
    'local_learnwise_update_lesson' => [
        'classname'    => 'local_learnwise\external\lesson\update',
        'methodname'   => 'execute',
        'description'  => 'Update a lesson. Only the fields sent are changed.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities',
    ],
    'local_learnwise_add_quiz_questions' => [
        'classname'    => 'local_learnwise\external\quiz\add_questions',
        'methodname'   => 'execute',
        'description'  => 'Import questions in GIFT or Moodle XML format into a quiz, at the end.',
        'type'         => 'write',
        'capabilities' => 'mod/quiz:manage, moodle/question:add',
    ],
    'local_learnwise_get_quiz_questions' => [
        'classname'    => 'local_learnwise\external\quiz\get_questions',
        'methodname'   => 'execute',
        'description'  => 'Return the questions of a quiz with their answers, for teachers who manage it.',
        'type'         => 'read',
        'capabilities' => 'mod/quiz:manage',
    ],
    'local_learnwise_create_section' => [
        'classname'    => 'local_learnwise\external\section\create',
        'methodname'   => 'execute',
        'description'  => 'Add a section to a course.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:update',
    ],
    'local_learnwise_update_section' => [
        'classname'    => 'local_learnwise\external\section\update',
        'methodname'   => 'execute',
        'description'  => 'Update a course section. Only the fields sent are changed.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:update',
    ],
    'local_learnwise_update_module_settings' => [
        'classname'    => 'local_learnwise\external\course_module\update_settings',
        'methodname'   => 'execute',
        'description'  => 'Change visibility, ID number, group mode, restrictions or completion of any activity.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:manageactivities',
    ],
    'local_learnwise_create_book_chapter' => [
        'classname'    => 'local_learnwise\external\book\create_chapter',
        'methodname'   => 'execute',
        'description'  => 'Add a chapter to a book.',
        'type'         => 'write',
        'capabilities' => 'mod/book:edit',
    ],
    'local_learnwise_update_book_chapter' => [
        'classname'    => 'local_learnwise\external\book\update_chapter',
        'methodname'   => 'execute',
        'description'  => 'Update a book chapter. Only the fields sent are changed.',
        'type'         => 'write',
        'capabilities' => 'mod/book:edit',
    ],
    'local_learnwise_create_grade_item' => [
        'classname'    => 'local_learnwise\external\grade_item\create',
        'methodname'   => 'execute',
        'description'  => 'Add a manual grade item to a course gradebook.',
        'type'         => 'write',
        'capabilities' => 'moodle/grade:manage',
    ],
    'local_learnwise_update_grade_item' => [
        'classname'    => 'local_learnwise\external\grade_item\update',
        'methodname'   => 'execute',
        'description'  => 'Update a manual grade item. Only the fields sent are changed.',
        'type'         => 'write',
        'capabilities' => 'moodle/grade:manage',
    ],
    'local_learnwise_add_feedback_items' => [
        'classname'    => 'local_learnwise\external\feedback\add_items',
        'methodname'   => 'execute',
        'description'  => 'Add questions and other items to a feedback, at the end.',
        'type'         => 'write',
        'capabilities' => 'mod/feedback:edititems',
    ],
    'local_learnwise_add_data_fields' => [
        'classname'    => 'local_learnwise\external\data\add_fields',
        'methodname'   => 'execute',
        'description'  => 'Add fields to a database activity.',
        'type'         => 'write',
        'capabilities' => 'mod/data:managetemplates',
    ],
    'local_learnwise_add_lesson_page' => [
        'classname'    => 'local_learnwise\external\lesson\add_page',
        'methodname'   => 'execute',
        'description'  => 'Add a content or question page to a lesson.',
        'type'         => 'write',
        'capabilities' => 'mod/lesson:edit',
    ],
];

$services = [
    'learnwise_service' => [
        'name' => 'Learnwise Service',
        'functions' => [
            'core_webservice_get_site_info',
            'core_course_get_courses',
            'core_course_get_contents',
            'core_course_get_course_module',
            'core_files_get_files',
            'core_enrol_get_users_courses',
            'mod_page_get_pages_by_courses',
            'mod_forum_get_forums_by_courses',
            'mod_forum_get_forum_discussions',
            'mod_resource_get_resources_by_courses',
            'mod_assign_get_assignments',
            'mod_assign_get_submissions',
            'mod_scorm_get_scorms_by_courses',
            'local_learnwise_get_books',
            'local_learnwise_plugininfo',
            'core_course_search_courses',
            'mod_h5pactivity_get_h5pactivities_by_courses',
        ],
        'enabled' => 1,
        'restrictedusers' => 1,
        'shortname' => 'local_learnwise',
        'downloadfiles' => 1,
        'uploadfiles' => 0,
    ],
];
