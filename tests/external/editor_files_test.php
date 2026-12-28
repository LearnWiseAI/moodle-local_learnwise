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

namespace local_learnwise\external;

use local_learnwise\content_testcase;
use local_learnwise\local\editor_files;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/learnwise/tests/fixtures/content_testcase.php');
require_once($CFG->dirroot . '/repository/lib.php');

/**
 * Tests of the HTML editor fields: data URIs become files of the field, links that a read
 * endpoint returned become @@PLUGINFILE@@ again, and the files of the field are kept.
 *
 * @covers     \local_learnwise\local\editor_files
 * @covers     \local_learnwise\local\module_writer
 * @covers     \local_learnwise\local\section_writer
 * @covers     \local_learnwise\local\book_chapters
 * @covers     \local_learnwise\external\feedback\add_items
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class editor_files_test extends content_testcase {
    /** @var string A PNG image of one pixel. */
    const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /** @var string Editor options that take any number of files of any size. */
    const UNLIMITED = ['maxfiles' => -1, 'maxbytes' => 0];

    /**
     * An image tag with the PNG as data URI.
     *
     * @param string $alt Alt attribute, or null for none.
     * @return string
     */
    private static function img($alt = null) {
        $attribute = $alt === null ? '' : ' alt="' . s($alt) . '"';
        return '<img src="data:image/png;base64,' . self::PNG . '"' . $attribute . '>';
    }

    /**
     * Files of a draft area, as file name => content.
     *
     * @param int $draftitemid
     * @return string[]
     */
    private function draft_files($draftitemid) {
        global $USER;
        return $this->area_files(\context_user::instance($USER->id)->id, 'user', 'draft', $draftitemid);
    }

    /**
     * Files of a file area, as file name => content.
     *
     * @param int $contextid
     * @param string $component
     * @param string $filearea
     * @param int $itemid
     * @return string[]
     */
    private function area_files($contextid, $component, $filearea, $itemid) {
        $files = [];
        foreach (get_file_storage()->get_area_files($contextid, $component, $filearea, $itemid, 'filename', false) as $file) {
            $files[$file->get_filename()] = $file->get_content();
        }
        return $files;
    }

    /**
     * The draft file URL of a file name.
     *
     * @param int $draftitemid
     * @param string $filename
     * @return string
     */
    private static function draft_url($draftitemid, $filename) {
        return \moodle_url::make_draftfile_url($draftitemid, '/', $filename)->out(false);
    }

    /**
     * A data URI becomes a draft file named after the alt text, and the tag links it.
     */
    public function test_named_after_alt_text(): void {
        $draft = file_get_unused_draft_itemid();
        $html = editor_files::store_data_uris('<p>' . self::img('Logo') . '</p>', $draft, self::UNLIMITED, 'intro');
        $this->assertSame('<p><img src="' . self::draft_url($draft, 'Logo.png') . '" alt="Logo"></p>', $html);
        $this->assertSame(['Logo.png' => base64_decode(self::PNG)], $this->draft_files($draft));
    }

    /**
     * Without an alt text the file is named after the SHA-1 hash of its content.
     */
    public function test_named_after_hash(): void {
        $draft = file_get_unused_draft_itemid();
        $html = editor_files::store_data_uris(self::img(), $draft, self::UNLIMITED, 'intro');
        $name = sha1(base64_decode(self::PNG)) . '.png';
        $this->assertSame('<img src="' . self::draft_url($draft, $name) . '">', $html);
        $this->assertSame([$name], array_keys($this->draft_files($draft)));
    }

    /**
     * The alt text is cleaned to a file name, and keeps one extension of the type.
     */
    public function test_name_cleaned(): void {
        $draft = file_get_unused_draft_itemid();
        editor_files::store_data_uris(self::img('Photo.PNG') . self::img('a/b: c?'), $draft, self::UNLIMITED, 'intro');
        $expected = ['Photo.png', clean_param('a/b: c?', PARAM_FILE) . '.png'];
        $names = array_keys($this->draft_files($draft));
        sort($expected);
        sort($names);
        $this->assertSame($expected, $names);
    }

    /**
     * The extension follows the media type, also for data that is not base64.
     */
    public function test_media_types(): void {
        $draft = file_get_unused_draft_itemid();
        $html = '<a href="data:text/html,%3Cb%3EHi%3C%2Fb%3E">x</a>'
            . '<img alt="photo" src="data:image/jpeg;base64,' . base64_encode('jpeg bytes') . '">';
        editor_files::store_data_uris($html, $draft, self::UNLIMITED, 'intro');
        $this->assertSame(
            [sha1('<b>Hi</b>') . '.html' => '<b>Hi</b>', 'photo.jpeg' => 'jpeg bytes'],
            $this->draft_files($draft)
        );
    }

    /**
     * The same file is stored once; another file of the same name gets a free name.
     */
    public function test_same_name(): void {
        $draft = file_get_unused_draft_itemid();
        $other = '<img alt="Logo" src="data:image/png;base64,' . base64_encode('other') . '">';
        $html = editor_files::store_data_uris(self::img('Logo') . self::img('Logo') . $other, $draft, self::UNLIMITED, 'x');
        $this->assertSame(['Logo (1).png' => 'other', 'Logo.png' => base64_decode(self::PNG)], $this->draft_files($draft));
        $this->assertSame(2, substr_count($html, self::draft_url($draft, 'Logo.png')));
        $this->assertStringContainsString(self::draft_url($draft, 'Logo (1).png'), $html);
    }

    /**
     * Text without data URIs in src, href or poster is not changed.
     */
    public function test_other_text_unchanged(): void {
        $draft = file_get_unused_draft_itemid();
        $html = '<p>Use data:image/png;base64,abc in text</p><img src="https://example.com/a.png" data-x="data:,x">';
        $this->assertSame($html, editor_files::store_data_uris($html, $draft, self::UNLIMITED, 'intro'));
        $this->assertSame([], $this->draft_files($draft));
    }

    /**
     * Data URIs that are not valid, and types Moodle does not know, are refused.
     */
    public function test_invalid_data_uris(): void {
        $cases = [
            'intro: a data URI is not valid base64' => '<img src="data:image/png;base64,%%%">',
            'intro: a data URI has the type application/x-nothing, which Moodle does not know' =>
                '<img src="data:application/x-nothing;base64,' . base64_encode('x') . '">',
            'intro: not a valid data URI' => '<img src="data:image/png">',
        ];
        foreach ($cases as $message => $html) {
            $this->assert_refused($message, function () use ($html) {
                editor_files::store_data_uris($html, file_get_unused_draft_itemid(), self::UNLIMITED, 'intro');
            });
        }
    }

    /**
     * The limits of the editor: files allowed, number of files, file size, and size of the area.
     */
    public function test_limits(): void {
        global $USER;
        $png = strlen(base64_decode(self::PNG));
        // Message, editor options, and whether the area already holds a file of 10 bytes.
        $cases = [
            ['intro: files are not allowed in this field', ['maxfiles' => 0], false],
            ['intro: files are not allowed in this field', ['maxfiles' => -1, 'return_types' => FILE_EXTERNAL], false],
            ['intro: at most 1 files are allowed in this field', ['maxfiles' => 1], true],
            ['intro: the file Logo.png is larger than the limit of ' . display_size(10), ['maxfiles' => -1, 'maxbytes' => 10],
                false],
            ['intro: the files are larger than the limit of this field, ' . display_size($png + 5),
                ['maxfiles' => -1, 'areamaxbytes' => $png + 5], true],
        ];
        foreach ($cases as $case) {
            [$message, $options, $existing] = $case;
            $draft = file_get_unused_draft_itemid();
            if ($existing) {
                get_file_storage()->create_file_from_string(['contextid' => \context_user::instance($USER->id)->id,
                    'component' => 'user', 'filearea' => 'draft', 'itemid' => $draft, 'filepath' => '/',
                    'filename' => 'old.txt'], '0123456789');
            }
            $this->assert_refused($message, function () use ($draft, $options) {
                editor_files::store_data_uris(self::img('Logo'), $draft, $options, 'intro');
            });
            $this->assertArrayNotHasKey('Logo.png', $this->draft_files($draft), $message);
        }
        // Within the limits.
        $draft = file_get_unused_draft_itemid();
        $options = ['maxfiles' => 1, 'maxbytes' => $png, 'areamaxbytes' => $png];
        editor_files::store_data_uris(self::img('Logo'), $draft, $options, 'x');
        $this->assertSame(['Logo.png'], array_keys($this->draft_files($draft)));
    }

    /**
     * The page content and description on create: data URIs become files of the page, links stay links.
     */
    public function test_page_create(): void {
        global $DB;
        $result = $this->create('page', ['name' => 'P', 'content' => '<p>' . self::img('Diagram') . '</p>',
            'intro' => self::img()]);
        $context = \context_module::instance($result['cmid']);
        $page = $DB->get_record('page', ['id' => $result['instanceid']]);
        $this->assertSame('<p><img src="@@PLUGINFILE@@/Diagram.png" alt="Diagram"></p>', $page->content);
        $this->assertSame(['Diagram.png' => base64_decode(self::PNG)], $this->area_files($context->id, 'mod_page', 'content', 0));
        $name = sha1(base64_decode(self::PNG)) . '.png';
        $this->assertSame('<img src="@@PLUGINFILE@@/' . $name . '">', $page->intro);
        $this->assertSame([$name], array_keys($this->area_files($context->id, 'mod_page', 'intro', 0)));
    }

    /**
     * On update the files of the field are kept, links of a read endpoint are restored, and new
     * data URIs are added.
     */
    public function test_page_update(): void {
        global $CFG, $DB;
        $result = $this->create('page', ['name' => 'P', 'content' => self::img('Old')]);
        $context = \context_module::instance($result['cmid']);
        $read = $CFG->wwwroot . '/local/learnwise/api/file.php/' . $context->id . '/mod_page/content/0/Old.png';
        $html = '<img src="' . $read . '" alt="Old"><img alt="New" src="data:image/png;base64,' . base64_encode('new') . '">';
        $this->call('local_learnwise_update_page', ['cmid' => $result['cmid'], 'content' => $html]);
        $this->assertSame(
            '<img src="@@PLUGINFILE@@/Old.png" alt="Old"><img alt="New" src="@@PLUGINFILE@@/New.png">',
            $DB->get_field('page', 'content', ['id' => $result['instanceid']])
        );
        $this->assertSame(
            ['New.png' => 'new', 'Old.png' => base64_decode(self::PNG)],
            $this->area_files($context->id, 'mod_page', 'content', 0)
        );

        // Changing another setting keeps the files.
        $this->call('local_learnwise_update_page', ['cmid' => $result['cmid'], 'name' => 'Renamed']);
        $this->assertSame(['New.png', 'Old.png'], array_keys($this->area_files($context->id, 'mod_page', 'content', 0)));
    }

    /**
     * A file over the limit of the description saves nothing.
     */
    public function test_limit_saves_nothing(): void {
        global $CFG, $DB;
        $CFG->maxbytes = 10;
        $this->assert_refused('intro: the file Logo.png is larger than the limit of ' . display_size(10), function () {
            $this->create('url', ['name' => 'U', 'externalurl' => 'https://moodle.org/', 'intro' => self::img('Logo')]);
        });
        $this->assertSame(0, $DB->count_records('url'));
    }

    /**
     * A label takes data URIs in its text, and its name from the text.
     */
    public function test_label(): void {
        global $DB;
        $result = $this->create('label', ['intro' => '<p>Welcome</p>' . self::img('Banner')]);
        $context = \context_module::instance($result['cmid']);
        $label = $DB->get_record('label', ['id' => $result['instanceid']]);
        $this->assertSame('<p>Welcome</p><img src="@@PLUGINFILE@@/Banner.png" alt="Banner">', $label->intro);
        $this->assertSame('Welcome', $label->name);
        $this->assertSame(['Banner.png'], array_keys($this->area_files($context->id, 'mod_label', 'intro', 0)));
    }

    /**
     * The activity instructions of an assignment, from Moodle 4.0: files of the activity attachments,
     * where the assignment keeps them, and read links restored.
     */
    public function test_assign_activity(): void {
        global $CFG, $DB;
        $result = $this->create('assign', ['name' => 'A']);
        if (!$DB->get_manager()->field_exists('assign', 'activity')) {
            $this->expect_field_error('activity');
        }
        $this->call('local_learnwise_update_assign', ['cmid' => $result['cmid'], 'activity' => self::img('Task')]);
        $context = \context_module::instance($result['cmid']);
        $this->assertSame(
            '<img src="@@PLUGINFILE@@/Task.png" alt="Task">',
            $DB->get_field('assign', 'activity', ['id' => $result['instanceid']])
        );
        $this->assertSame(['Task.png'], array_keys($this->area_files($context->id, 'mod_assign', 'activityattachment', 0)));

        $read = $CFG->wwwroot . '/local/learnwise/api/file.php/' . $context->id . '/mod_assign/activityattachment/0/Task.png';
        $this->call('local_learnwise_update_assign', ['cmid' => $result['cmid'], 'activity' => '<p><img src="' . $read . '"></p>']);
        $this->assertSame(
            '<p><img src="@@PLUGINFILE@@/Task.png"></p>',
            $DB->get_field('assign', 'activity', ['id' => $result['instanceid']])
        );
        $this->assertSame(['Task.png'], array_keys($this->area_files($context->id, 'mod_assign', 'activityattachment', 0)));
    }

    /**
     * The section summary, on create and update: files of the section, kept on update.
     */
    public function test_section_summary(): void {
        global $CFG, $DB;
        $context = \context_course::instance($this->course->id);
        $result = $this->call('local_learnwise_create_section', ['courseid' => $this->course->id,
            'summary' => self::img('Map')]);
        $this->assertSame(
            '<img src="@@PLUGINFILE@@/Map.png" alt="Map">',
            $DB->get_field('course_sections', 'summary', ['id' => $result['sectionid']])
        );
        $this->assertSame(['Map.png'], array_keys($this->area_files($context->id, 'course', 'section', $result['sectionid'])));

        $read = $CFG->wwwroot . '/pluginfile.php/' . $context->id . '/course/section/' . $result['sectionid'] . '/Map.png';
        $this->call('local_learnwise_update_section', ['sectionid' => $result['sectionid'],
            'summary' => '<img src="' . $read . '">' . self::img('Key')]);
        $this->assertSame(
            '<img src="@@PLUGINFILE@@/Map.png"><img src="@@PLUGINFILE@@/Key.png" alt="Key">',
            $DB->get_field('course_sections', 'summary', ['id' => $result['sectionid']])
        );
        $this->assertSame(
            ['Key.png', 'Map.png'],
            array_keys($this->area_files($context->id, 'course', 'section', $result['sectionid']))
        );
    }

    /**
     * Chapter content, on create and update: files of the chapter, kept on update.
     */
    public function test_book_chapter(): void {
        global $CFG, $DB;
        $book = $this->getDataGenerator()->create_module('book', ['course' => $this->course->id]);
        $context = \context_module::instance($book->cmid);
        $result = $this->call('local_learnwise_create_book_chapter', ['cmid' => $book->cmid, 'title' => 'One',
            'content' => self::img('Figure')]);
        $this->assertSame(
            '<img src="@@PLUGINFILE@@/Figure.png" alt="Figure">',
            $DB->get_field('book_chapters', 'content', ['id' => $result['chapterid']])
        );
        $this->assertSame(['Figure.png'], array_keys($this->area_files($context->id, 'mod_book', 'chapter', $result['chapterid'])));

        $read = $CFG->wwwroot . '/local/learnwise/api/file.php/' . $context->id . '/mod_book/chapter/' . $result['chapterid']
            . '/Figure.png';
        $this->call('local_learnwise_update_book_chapter', ['chapterid' => $result['chapterid'],
            'content' => '<img src="' . $read . '"><a href="data:text/html,x">Notes</a>']);
        $this->assertSame(
            '<img src="@@PLUGINFILE@@/Figure.png"><a href="@@PLUGINFILE@@/' . sha1('x') . '.html">Notes</a>',
            $DB->get_field('book_chapters', 'content', ['id' => $result['chapterid']])
        );
        $this->assertSame(
            [sha1('x') . '.html', 'Figure.png'],
            array_keys($this->area_files($context->id, 'mod_book', 'chapter', $result['chapterid']))
        );

        // A title change keeps the files.
        $this->call('local_learnwise_update_book_chapter', ['chapterid' => $result['chapterid'], 'title' => 'First']);
        $this->assertCount(2, $this->area_files($context->id, 'mod_book', 'chapter', $result['chapterid']));
    }

    /**
     * A feedback label item: files of the item.
     */
    public function test_feedback_label(): void {
        global $DB;
        $feedback = $this->getDataGenerator()->create_module('feedback', ['course' => $this->course->id]);
        $context = \context_module::instance($feedback->cmid);
        $result = $this->call('local_learnwise_add_feedback_items', ['cmid' => $feedback->cmid, 'items' => [
            ['type' => 'label', 'name' => '<p>Intro</p>' . self::img('Chart')],
        ]]);
        $itemid = $result['items'][0]['id'];
        $this->assertSame(
            '<p>Intro</p><img src="@@PLUGINFILE@@/Chart.png" alt="Chart">',
            $DB->get_field('feedback_item', 'presentation', ['id' => $itemid])
        );
        $this->assertSame(['Chart.png'], array_keys($this->area_files($context->id, 'mod_feedback', 'item', $itemid)));
    }

    /**
     * A wrong data URI in one feedback item saves no item.
     */
    public function test_feedback_label_error(): void {
        global $DB;
        // The test runs in a transaction of its own otherwise, which keeps the rows of the rolled back one.
        $this->preventResetByRollback();
        $feedback = $this->getDataGenerator()->create_module('feedback', ['course' => $this->course->id]);
        $this->assert_refused('items[1].name: a data URI is not valid base64', function () use ($feedback) {
            $this->call('local_learnwise_add_feedback_items', ['cmid' => $feedback->cmid, 'items' => [
                ['type' => 'label', 'name' => self::img('Chart')],
                ['type' => 'label', 'name' => '<img src="data:image/png;base64,%%%">'],
            ]]);
        });
        $this->assertSame(0, $DB->count_records('feedback_item', ['feedback' => $feedback->id]));
    }

    /**
     * Draft files the HTML does not link are removed; links by @@PLUGINFILE@@ or draft URL, plain or encoded, keep theirs.
     */
    public function test_remove_unused_files(): void {
        global $USER;
        $draft = file_get_unused_draft_itemid();
        $usercontextid = \context_user::instance($USER->id)->id;
        $fs = get_file_storage();
        $paths = ['/a.png', '/a.png.bak', '/b.png', '/Logo (1).png', '/my file.png', '/plus+sign.png', '/sub/x.png',
            '/sub/y.png', '/d (2).png', '/e.png'];
        foreach ($paths as $path) {
            $fs->create_file_from_string(['contextid' => $usercontextid, 'component' => 'user', 'filearea' => 'draft',
                'itemid' => $draft, 'filepath' => dirname($path) === '/' ? '/' : dirname($path) . '/',
                'filename' => basename($path)], $path);
        }
        $html = '<img src="@@PLUGINFILE@@/a.png?time=1">'
            . '<img src="' . self::draft_url($draft, 'Logo (1).png') . '">'
            . '<a href="@@PLUGINFILE@@/my%20file.png">x</a>'
            . '<a href="@@PLUGINFILE@@/plus%2Bsign.png">x</a>'
            . '<p style="background: url(@@PLUGINFILE@@/sub/x.png)">x</p>'
            . '<img src="@@PLUGINFILE@@/d (2).png">'
            . '<img src="' . str_replace('draft/' . $draft, 'draft/' . ($draft + 1), self::draft_url($draft, 'e.png')) . '">'
            . '<img src="@@PLUGINFILE@@/b.pn">';
        editor_files::remove_unused_files($html, $draft);
        $kept = [];
        foreach ($fs->get_area_files($usercontextid, 'user', 'draft', $draft, 'id', false) as $file) {
            $kept[] = $file->get_filepath() . $file->get_filename();
        }
        sort($kept);
        $this->assertSame(['/Logo (1).png', '/a.png', '/d (2).png', '/my file.png', '/plus+sign.png', '/sub/x.png'], $kept);

        // Text without links empties the area.
        editor_files::remove_unused_files('<p>No files</p>', $draft);
        $this->assertSame([], $this->draft_files($draft));
    }

    /**
     * An update of a description removes the files the new description does not link; other updates keep them.
     */
    public function test_intro_update_removes_files(): void {
        global $CFG, $DB;
        $result = $this->create('url', ['name' => 'U', 'externalurl' => 'https://example.com',
            'intro' => self::img('One') . self::img('Two')]);
        $context = \context_module::instance($result['cmid']);
        $this->assertSame(['One.png', 'Two.png'], array_keys($this->area_files($context->id, 'mod_url', 'intro', 0)));

        $this->call('local_learnwise_update_url', ['cmid' => $result['cmid'], 'name' => 'Renamed']);
        $this->assertSame(['One.png', 'Two.png'], array_keys($this->area_files($context->id, 'mod_url', 'intro', 0)));

        $read = $CFG->wwwroot . '/local/learnwise/api/file.php/' . $context->id . '/mod_url/intro/0/Two.png';
        $this->call('local_learnwise_update_url', ['cmid' => $result['cmid'],
            'intro' => '<img src="' . $read . '">' . self::img('Three')]);
        $this->assertSame(
            '<img src="@@PLUGINFILE@@/Two.png"><img src="@@PLUGINFILE@@/Three.png" alt="Three">',
            $DB->get_field('url', 'intro', ['id' => $result['instanceid']])
        );
        $this->assertSame(['Three.png', 'Two.png'], array_keys($this->area_files($context->id, 'mod_url', 'intro', 0)));

        $this->call('local_learnwise_update_module_settings', ['cmid' => $result['cmid'], 'visible' => false]);
        $this->assertCount(2, $this->area_files($context->id, 'mod_url', 'intro', 0));

        $this->call('local_learnwise_update_url', ['cmid' => $result['cmid'], 'intro' => '<p>Text only</p>']);
        $this->assertSame([], $this->area_files($context->id, 'mod_url', 'intro', 0));
    }

    /**
     * An update of page content removes the files the new content does not link, and keeps the description files.
     */
    public function test_page_update_removes_files(): void {
        global $CFG;
        $result = $this->create('page', ['name' => 'P', 'intro' => self::img('Intro'),
            'content' => self::img('Old') . self::img('Kept')]);
        $context = \context_module::instance($result['cmid']);
        $read = $CFG->wwwroot . '/pluginfile.php/' . $context->id . '/mod_page/content/0/Kept.png';
        $this->call('local_learnwise_update_page', ['cmid' => $result['cmid'], 'content' => '<img src="' . $read . '">']);
        $this->assertSame(['Kept.png'], array_keys($this->area_files($context->id, 'mod_page', 'content', 0)));
        $this->assertSame(['Intro.png'], array_keys($this->area_files($context->id, 'mod_page', 'intro', 0)));
    }

    /**
     * An update of assignment activity instructions removes the files the new text does not link.
     */
    public function test_assign_activity_update_removes_files(): void {
        global $DB;
        $result = $this->create('assign', ['name' => 'A']);
        if (!$DB->get_manager()->field_exists('assign', 'activity')) {
            $this->markTestSkipped('Activity instructions exist from Moodle 4.0.');
        }
        $context = \context_module::instance($result['cmid']);
        $this->call('local_learnwise_update_assign', ['cmid' => $result['cmid'], 'activity' => self::img('Task')]);
        $this->assertSame(['Task.png'], array_keys($this->area_files($context->id, 'mod_assign', 'activityattachment', 0)));
        $this->call('local_learnwise_update_assign', ['cmid' => $result['cmid'], 'activity' => '<p>Read the brief</p>']);
        $this->assertSame([], $this->area_files($context->id, 'mod_assign', 'activityattachment', 0));
    }

    /**
     * An update of a section summary removes the files the new summary does not link; a name change keeps them.
     */
    public function test_section_summary_update_removes_files(): void {
        global $CFG;
        $context = \context_course::instance($this->course->id);
        $result = $this->call('local_learnwise_create_section', ['courseid' => $this->course->id,
            'summary' => self::img('Map') . self::img('Old')]);
        $sectionid = $result['sectionid'];
        $this->call('local_learnwise_update_section', ['sectionid' => $sectionid, 'name' => 'Week']);
        $this->assertSame(['Map.png', 'Old.png'], array_keys($this->area_files($context->id, 'course', 'section', $sectionid)));

        $read = $CFG->wwwroot . '/pluginfile.php/' . $context->id . '/course/section/' . $sectionid . '/Map.png';
        $this->call('local_learnwise_update_section', ['sectionid' => $sectionid, 'summary' => '<img src="' . $read . '">']);
        $this->assertSame(['Map.png'], array_keys($this->area_files($context->id, 'course', 'section', $sectionid)));

        $this->call('local_learnwise_update_section', ['sectionid' => $sectionid, 'summary' => '']);
        $this->assertSame([], $this->area_files($context->id, 'course', 'section', $sectionid));
    }

    /**
     * An update of book chapter content removes the files the new content does not link.
     */
    public function test_book_chapter_update_removes_files(): void {
        $book = $this->getDataGenerator()->create_module('book', ['course' => $this->course->id]);
        $context = \context_module::instance($book->cmid);
        $result = $this->call('local_learnwise_create_book_chapter', ['cmid' => $book->cmid, 'title' => 'One',
            'content' => self::img('Figure') . self::img('Chart')]);
        $chapterid = $result['chapterid'];
        $this->call('local_learnwise_update_book_chapter', ['chapterid' => $chapterid,
            'content' => '<p><img src="@@PLUGINFILE@@/Chart.png"></p>']);
        $this->assertSame(['Chart.png'], array_keys($this->area_files($context->id, 'mod_book', 'chapter', $chapterid)));
    }
}
