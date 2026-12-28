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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/learnwise/tests/fixtures/content_testcase.php');

/**
 * Tests for the parts inside activities: book chapters, feedback items, database fields and
 * lesson pages; and manual grade items.
 *
 * @covers     \local_learnwise\external\book\create_chapter
 * @covers     \local_learnwise\external\book\update_chapter
 * @covers     \local_learnwise\external\grade_item\create
 * @covers     \local_learnwise\external\grade_item\update
 * @covers     \local_learnwise\external\feedback\add_items
 * @covers     \local_learnwise\external\data\add_fields
 * @covers     \local_learnwise\external\lesson\add_page
 * @covers     \local_learnwise\local\book_chapters
 * @covers     \local_learnwise\local\grade_items
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class activity_content_test extends content_testcase {
    /**
     * Chapters are added at a position, moved, and changed.
     */
    public function test_book_chapters(): void {
        global $DB;
        $book = $this->getDataGenerator()->create_module('book', ['course' => $this->course->id]);
        $first = $this->call(
            'local_learnwise_create_book_chapter',
            ['cmid' => $book->cmid, 'title' => 'One', 'content' => '<p>1</p>']
        );
        $second = $this->call(
            'local_learnwise_create_book_chapter',
            ['cmid' => $book->cmid, 'title' => 'Two', 'content' => '<p>2</p>']
        );
        $zero = $this->call(
            'local_learnwise_create_book_chapter',
            ['cmid' => $book->cmid, 'title' => 'Zero', 'content' => '<p>0</p>', 'pagenum' => 1]
        );
        $this->assertSame(1, $zero['pagenum']);
        $order = $DB->get_fieldset_select('book_chapters', 'title', 'bookid = ? ORDER BY pagenum', [$book->id]);
        $this->assertSame(['Zero', 'One', 'Two'], $order);
        $this->assertEquals(3, $DB->get_field('book', 'revision', ['id' => $book->id]));

        $result = $this->call(
            'local_learnwise_update_book_chapter',
            ['chapterid' => $second['chapterid'], 'pagenum' => 1, 'content' => '<p>two</p>']
        );
        $this->assertSame(1, $result['pagenum']);
        $order = $DB->get_fieldset_select('book_chapters', 'title', 'bookid = ? ORDER BY pagenum', [$book->id]);
        $this->assertSame(['Two', 'Zero', 'One'], $order);
        $chapter = $DB->get_record('book_chapters', ['id' => $second['chapterid']]);
        $this->assertSame('<p>two</p>', $chapter->content);
        $this->assertSame('Two', $chapter->title);

        $this->call('local_learnwise_update_book_chapter', ['chapterid' => $first['chapterid'], 'subchapter' => true]);
        $this->assertEquals(1, $DB->get_field('book_chapters', 'subchapter', ['id' => $first['chapterid']]));

        $this->expect_field_error('pagenum');
        $this->call(
            'local_learnwise_create_book_chapter',
            ['cmid' => $book->cmid, 'title' => 'Far', 'content' => 'x', 'pagenum' => 9]
        );
    }

    /**
     * A student cannot add chapters.
     */
    public function test_book_chapter_student(): void {
        $book = $this->getDataGenerator()->create_module('book', ['course' => $this->course->id]);
        $this->setUser($this->student);
        $this->expectException(\required_capability_exception::class);
        $this->call('local_learnwise_create_book_chapter', ['cmid' => $book->cmid, 'title' => 'One', 'content' => 'x']);
    }

    /**
     * Manual grade items are created, moved to a category and changed; activity items are refused.
     */
    public function test_grade_items(): void {
        global $DB;
        $category = $this->getDataGenerator()->create_grade_category(['courseid' => $this->course->id]);
        $result = $this->call('local_learnwise_create_grade_item', ['courseid' => $this->course->id, 'itemname' => 'Oral',
            'grademax' => 20, 'gradepass' => 10, 'gradecategoryid' => $category->id, 'hidden' => true]);
        $item = $DB->get_record('grade_items', ['id' => $result['itemid']]);
        $this->assertSame('manual', $item->itemtype);
        $this->assertSame('Oral', $item->itemname);
        $this->assertEquals(20, $item->grademax);
        $this->assertEquals(10, $item->gradepass);
        $this->assertEquals($category->id, $item->categoryid);
        $this->assertEquals(1, $item->hidden);

        $scale = $this->getDataGenerator()->create_scale(['courseid' => $this->course->id, 'scale' => 'Low,Mid,High']);
        $this->call('local_learnwise_update_grade_item', ['itemid' => $item->id, 'scaleid' => $scale->id, 'hidden' => false]);
        $item = $DB->get_record('grade_items', ['id' => $item->id]);
        $this->assertEquals(GRADE_TYPE_SCALE, $item->gradetype);
        $this->assertEquals(3, $item->grademax);
        $this->assertEquals(0, $item->hidden);
        $this->assertSame('Oral', $item->itemname);

        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id]);
        $assignitem = $DB->get_record('grade_items', ['itemmodule' => 'assign', 'iteminstance' => $assign->id]);
        $this->expect_field_error('itemid');
        $this->call('local_learnwise_update_grade_item', ['itemid' => $assignitem->id, 'itemname' => 'X']);
    }

    /**
     * A wrong grade range is refused.
     */
    public function test_grade_item_range(): void {
        $this->expect_field_error('grademax');
        $this->call('local_learnwise_create_grade_item', ['courseid' => $this->course->id, 'itemname' => 'X',
            'grademax' => 5, 'grademin' => 10]);
    }

    /**
     * Feedback items are added at the end with the presentation their forms would store.
     */
    public function test_feedback_items(): void {
        global $CFG, $DB;
        $feedback = $this->getDataGenerator()->create_module('feedback', ['course' => $this->course->id]);
        $result = $this->call('local_learnwise_add_feedback_items', ['cmid' => $feedback->cmid, 'items' => [
            ['type' => 'label', 'name' => '<p>Welcome</p>'],
            ['type' => 'textfield', 'name' => 'Your name', 'required' => true],
            ['type' => 'multichoice', 'name' => 'Pick', 'options' => ['Red', 'Blue'], 'subtype' => 'c'],
            ['type' => 'multichoicerated', 'name' => 'Rate', 'options' => ['0/Bad', '5/Good']],
            ['type' => 'numeric', 'name' => 'Age', 'options' => ['18', '']],
            ['type' => 'pagebreak'],
            ['type' => 'textarea', 'name' => 'Comments', 'options' => ['60', '4']],
            ['type' => 'info', 'name' => 'Course', 'options' => ['course']],
        ]]);
        $this->assertCount(8, $result['items']);
        $this->assertSame(range(1, 8), array_column($result['items'], 'position'));
        $items = array_values($DB->get_records('feedback_item', ['feedback' => $feedback->id], 'position'));
        $this->assertSame('<p>Welcome</p>', $items[0]->presentation);
        $this->assertEquals(0, $items[0]->hasvalue);
        $this->assertSame('30|255', $items[1]->presentation);
        $this->assertEquals(1, $items[1]->required);
        $this->assertSame('c>>>>>Red|Blue', $items[2]->presentation);
        $this->assertSame('r>>>>>0####Bad|5####Good', $items[3]->presentation);
        $this->assertSame('18|-', $items[4]->presentation);
        $this->assertSame('pagebreak', $items[5]->typ);
        $this->assertSame('60|4', $items[6]->presentation);
        $this->assertEquals(2, $items[7]->presentation);

        // The feedback renders its items.
        require_once($CFG->dirroot . '/mod/feedback/lib.php');
        $structure = new \mod_feedback_structure(
            $DB->get_record('feedback', ['id' => $feedback->id]),
            get_fast_modinfo($this->course)->get_cm($feedback->cmid)
        );
        $this->assertCount(8, $structure->get_items());
    }

    /**
     * A wrong item saves none of the items.
     */
    public function test_feedback_items_error(): void {
        global $DB;
        $feedback = $this->getDataGenerator()->create_module('feedback', ['course' => $this->course->id]);
        try {
            $this->call('local_learnwise_add_feedback_items', ['cmid' => $feedback->cmid, 'items' => [
                ['type' => 'textfield', 'name' => 'Fine'],
                ['type' => 'multichoice', 'name' => 'No choices'],
            ]]);
            $this->fail('Expected an exception');
        } catch (\local_learnwise\api_exception $e) {
            $this->assertStringStartsWith('items[1].options: ', $e->getMessage());
        }
        $this->assertSame(0, $DB->count_records('feedback_item', ['feedback' => $feedback->id]));
    }

    /**
     * Database fields are added and appear in the templates; a taken name is refused.
     */
    public function test_data_fields(): void {
        global $DB;
        $data = $this->getDataGenerator()->create_module('data', ['course' => $this->course->id]);
        $result = $this->call('local_learnwise_add_data_fields', ['cmid' => $data->cmid, 'fields' => [
            ['type' => 'text', 'name' => 'Title', 'required' => true],
            ['type' => 'menu', 'name' => 'Colour', 'options' => ['Red', 'Green']],
            ['type' => 'textarea', 'name' => 'Body', 'description' => 'Main text'],
        ]]);
        $this->assertSame(['Title', 'Colour', 'Body'], array_column($result['fields'], 'name'));
        $menu = $DB->get_record('data_fields', ['dataid' => $data->id, 'name' => 'Colour']);
        $this->assertSame("Red\nGreen", $menu->param1);
        $this->assertEquals(1, $DB->get_field('data_fields', 'required', ['dataid' => $data->id, 'name' => 'Title']));

        $this->expect_field_error('fields[0].name');
        $this->call(
            'local_learnwise_add_data_fields',
            ['cmid' => $data->cmid, 'fields' => [['type' => 'text', 'name' => 'Title']]]
        );
    }

    /**
     * Lesson pages are added at the end or after a page, with their answers.
     */
    public function test_lesson_pages(): void {
        global $DB;
        $lesson = $this->getDataGenerator()->create_module('lesson', ['course' => $this->course->id]);
        $content = $this->call('local_learnwise_add_lesson_page', ['cmid' => $lesson->cmid, 'type' => 'content',
            'title' => 'Intro', 'contents' => '<p>Read</p>', 'answers' => [['text' => 'Continue']]]);
        $question = $this->call('local_learnwise_add_lesson_page', ['cmid' => $lesson->cmid, 'type' => 'multichoice',
            'title' => 'Q1', 'contents' => '<p>2+2?</p>', 'answers' => [
                ['text' => '4', 'response' => 'Right'], ['text' => '5', 'response' => 'Wrong'],
            ]]);
        $essay = $this->call('local_learnwise_add_lesson_page', ['cmid' => $lesson->cmid, 'type' => 'essay',
            'title' => 'Essay', 'contents' => '<p>Discuss</p>', 'afterpageid' => $content['pageid']]);

        $pages = $DB->get_records('lesson_pages', ['lessonid' => $lesson->id]);
        // Order: content, essay, question.
        $this->assertEquals(0, $pages[$content['pageid']]->prevpageid);
        $this->assertEquals($essay['pageid'], $pages[$content['pageid']]->nextpageid);
        $this->assertEquals($question['pageid'], $pages[$essay['pageid']]->nextpageid);
        $this->assertEquals(0, $pages[$question['pageid']]->nextpageid);
        $this->assertEquals(20, $pages[$content['pageid']]->qtype);

        $answers = array_values($DB->get_records('lesson_answers', ['pageid' => $question['pageid']], 'id'));
        $this->assertCount(2, $answers);
        $this->assertSame('4', $answers[0]->answer);
        $this->assertSame('Right', $answers[0]->response);
        $this->assertEquals(-1, $answers[0]->jumpto);
        $this->assertEquals(0, $answers[1]->jumpto);
        $this->assertEquals(1, $answers[0]->score);
        $this->assertSame(1, $DB->count_records('lesson_answers', ['pageid' => $essay['pageid']]));
    }

    /**
     * Wrong lesson pages are refused with the field name.
     */
    public function test_lesson_page_errors(): void {
        $lesson = $this->getDataGenerator()->create_module('lesson', ['course' => $this->course->id]);
        $cases = [
            'type' => ['type' => 'matching', 'answers' => [['text' => 'x']]],
            'answers' => ['type' => 'truefalse', 'answers' => [['text' => 'True']]],
            'answers[0].jumpto' => ['type' => 'shortanswer', 'answers' => [['text' => 'x', 'jumpto' => 99999]]],
            'afterpageid' => ['type' => 'essay', 'afterpageid' => 99999],
        ];
        foreach ($cases as $field => $params) {
            try {
                $this->call(
                    'local_learnwise_add_lesson_page',
                    ['cmid' => $lesson->cmid, 'title' => 'T', 'contents' => 'C'] + $params
                );
                $this->fail("Expected an exception for {$field}");
            } catch (\local_learnwise\api_exception $e) {
                $this->assertStringStartsWith("{$field}: ", $e->getMessage());
            }
        }
    }
}
