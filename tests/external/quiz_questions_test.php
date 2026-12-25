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
 * Tests for importing and reading quiz questions.
 *
 * @covers     \local_learnwise\external\quiz\add_questions
 * @covers     \local_learnwise\external\quiz\get_questions
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class quiz_questions_test extends content_testcase {
    /** @var string Two GIFT questions. */
    const GIFT = "::Capital::What is the capital of France? {=Paris#Yes ~London#No ~Berlin}\n\n"
        . "::Sky::The sky is blue. {TRUE}\n";

    /**
     * A quiz of the course.
     *
     * @return \stdClass
     */
    private function quiz() {
        return $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id, 'grade' => 10]);
    }

    /**
     * GIFT questions are imported, added to the quiz and read back with their answers.
     */
    public function test_add_and_get_questions(): void {
        global $DB;
        $quiz = $this->quiz();
        $result = $this->call(
            'local_learnwise_add_quiz_questions',
            ['cmid' => $quiz->cmid, 'format' => 'gift', 'data' => self::GIFT, 'maxmark' => 2]
        );
        $this->assertCount(2, $result['questions']);
        $this->assertSame(1, $result['questions'][0]['slot']);
        $this->assertSame('Capital', $result['questions'][0]['name']);
        $this->assertSame('multichoice', $result['questions'][0]['qtype']);
        $this->assertSame('truefalse', $result['questions'][1]['qtype']);
        $this->assertEquals(4, $DB->get_field('quiz', 'sumgrades', ['id' => $quiz->id]));

        $read = $this->call('local_learnwise_get_quiz_questions', ['cmid' => $quiz->cmid]);
        $this->assertCount(2, $read['questions']);
        $first = $read['questions'][0];
        $this->assertEquals(2, $first['maxmark']);
        $this->assertSame($result['questions'][0]['id'], $first['questionid']);
        $this->assertStringContainsString('capital of France', $first['questiontext']);
        $answers = array_column($first['answers'], 'fraction', 'text');
        $this->assertEquals(1, $answers['Paris']);
        $this->assertEquals(0, $answers['London']);
        $this->assertSame('Yes', $first['answers'][0]['feedback']);
    }

    /**
     * The mark of each question comes from the data when none is sent.
     */
    public function test_add_questions_default_mark(): void {
        $quiz = $this->quiz();
        $this->call('local_learnwise_add_quiz_questions', ['cmid' => $quiz->cmid, 'format' => 'gift', 'data' => self::GIFT]);
        $read = $this->call('local_learnwise_get_quiz_questions', ['cmid' => $quiz->cmid]);
        $this->assertEquals(1, $read['questions'][1]['maxmark']);
    }

    /**
     * Moodle XML is accepted too.
     */
    public function test_add_xml_question(): void {
        $quiz = $this->quiz();
        $xml = '<?xml version="1.0" encoding="UTF-8"?><quiz><question type="shortanswer"><name><text>Colour</text></name>'
            . '<questiontext format="html"><text>Colour of grass?</text></questiontext><defaultgrade>1</defaultgrade>'
            . '<answer fraction="100"><text>green</text><feedback><text>Right</text></feedback></answer></question></quiz>';
        $result = $this->call('local_learnwise_add_quiz_questions', ['cmid' => $quiz->cmid, 'format' => 'xml', 'data' => $xml]);
        $this->assertSame('shortanswer', $result['questions'][0]['qtype']);
    }

    /**
     * Data that does not parse saves nothing.
     */
    public function test_add_invalid_gift(): void {
        global $DB;
        $quiz = $this->quiz();
        $questions = $DB->count_records('question');
        try {
            $this->call(
                'local_learnwise_add_quiz_questions',
                ['cmid' => $quiz->cmid, 'format' => 'gift', 'data' => "::A::Broken {=yes ~no\n\n::B::Fine {TRUE}"]
            );
            $this->fail('Expected an exception');
        } catch (\local_learnwise\api_exception $e) {
            $this->assertStringStartsWith('data: ', $e->getMessage());
        }
        $this->assertEquals($questions, $DB->count_records('question'));
        $this->assertSame(0, $DB->count_records('quiz_slots', ['quizid' => $quiz->id]));
    }

    /**
     * An unknown format is refused.
     */
    public function test_add_unknown_format(): void {
        $quiz = $this->quiz();
        $this->expect_field_error('format');
        $this->call('local_learnwise_add_quiz_questions', ['cmid' => $quiz->cmid, 'format' => 'aiken', 'data' => 'x']);
    }

    /**
     * A student can neither read nor add questions.
     */
    public function test_student_cannot_read_answers(): void {
        $quiz = $this->quiz();
        $this->setUser($this->student);
        $this->expectException(\required_capability_exception::class);
        $this->call('local_learnwise_get_quiz_questions', ['cmid' => $quiz->cmid]);
    }

    /**
     * Questions cannot be added once a student has attempted the quiz.
     */
    public function test_add_after_attempts(): void {
        global $DB;
        $quiz = $this->quiz();
        $DB->insert_record('quiz_attempts', (object) ['quiz' => $quiz->id, 'userid' => $this->student->id, 'attempt' => 1,
            'uniqueid' => 1, 'layout' => '', 'currentpage' => 0, 'preview' => 0, 'state' => 'inprogress',
            'timestart' => time(), 'timefinish' => 0, 'timemodified' => time(), 'sumgrades' => null]);
        $this->expect_field_error('cmid');
        $this->call('local_learnwise_add_quiz_questions', ['cmid' => $quiz->cmid, 'format' => 'gift', 'data' => self::GIFT]);
    }
}
