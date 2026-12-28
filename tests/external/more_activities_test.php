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
 * Tests for creating and updating books, choices, feedbacks, external tools, glossaries, wikis,
 * databases and lessons.
 *
 * @covers     \local_learnwise\local\activity\book
 * @covers     \local_learnwise\local\activity\choice
 * @covers     \local_learnwise\local\activity\feedback
 * @covers     \local_learnwise\local\activity\lti
 * @covers     \local_learnwise\local\activity\glossary
 * @covers     \local_learnwise\local\activity\wiki
 * @covers     \local_learnwise\local\activity\data
 * @covers     \local_learnwise\local\activity\lesson
 * @package    local_learnwise
 * @copyright  2026 LearnWise <help@learnwise.ai>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class more_activities_test extends content_testcase {
    /**
     * Each type: fields to create it with, values expected in its table, and the related tables to compare.
     *
     * @return array
     */
    public static function type_provider(): array {
        return [
            'book' => ['book', ['numbering' => 2, 'customtitles' => true], ['numbering' => 2, 'customtitles' => 1], []],
            'feedback' => ['feedback', ['anonymous' => 1, 'timeopen' => 1893456000, 'timeclose' => 1893542400,
                'multiple_submit' => true], ['anonymous' => 1, 'timeopen' => 1893456000, 'multiple_submit' => 1], []],
            'glossary' => ['glossary', ['displayformat' => 'continuous', 'entbypage' => 25],
                ['displayformat' => 'continuous', 'entbypage' => 25], []],
            'wiki' => ['wiki', ['wikimode' => 'individual', 'firstpagetitle' => 'Start'],
                ['wikimode' => 'individual', 'firstpagetitle' => 'Start'], []],
            'data' => ['data', ['requiredentries' => 2, 'maxentries' => 5, 'approval' => true],
                ['requiredentries' => 2, 'maxentries' => 5, 'approval' => 1], []],
            'lesson' => ['lesson', ['grade' => 50, 'maxattempts' => 3, 'timelimit' => 1200],
                ['grade' => 50, 'maxattempts' => 3, 'timelimit' => 1200], []],
            'choice' => ['choice', ['options' => [['text' => 'Yes'], ['text' => 'No', 'limit' => 4]], 'allowmultiple' => true,
                'allowupdate' => true, 'limitanswers' => true, 'timeopen' => 1893456000],
                ['allowmultiple' => 1, 'allowupdate' => 1, 'limitanswers' => 1, 'timeopen' => 1893456000],
                ['choice_options' => 'choiceid']],
            'lti' => ['lti', ['toolurl' => 'https://tool.example.com/launch', 'instructorchoiceacceptgrades' => true,
                'grade' => 30, 'instructorcustomparameters' => "a=1"],
                ['toolurl' => 'https://tool.example.com/launch', 'grade' => 30, 'instructorcustomparameters' => 'a=1'], []],
        ];
    }

    /**
     * Each type is created with non-default settings, and changing only its description keeps them.
     *
     * @dataProvider type_provider
     * @param string $modname
     * @param array $fields
     * @param array $expected
     * @param array $tables
     */
    public function test_create_and_update_description($modname, array $fields, array $expected, array $tables): void {
        global $DB;
        $result = $this->create($modname, ['name' => "New {$modname}"] + $fields);
        $record = $DB->get_record($modname, ['id' => $result['instanceid']], '*', MUST_EXIST);
        foreach ($expected as $name => $value) {
            $this->assertEquals($value, $record->$name, $name);
        }
        $this->assertSame("New {$modname}", $record->name);

        $before = $this->snapshot($result['cmid'], $tables);
        $this->call("local_learnwise_update_{$modname}", ['cmid' => $result['cmid'], 'intro' => '<p>Changed</p>']);
        $after = $this->snapshot($result['cmid'], $tables);
        $this->assert_only_changed($before, $after, [$modname => ['intro' => '<p>Changed</p>', 'introformat' => FORMAT_HTML]]);
    }

    /**
     * Choice options are changed by id, added without one, and deleted with an empty text.
     */
    public function test_choice_options(): void {
        global $DB;
        $result = $this->create('choice', ['name' => 'Pick', 'options' => [['text' => 'A'], ['text' => 'B'], ['text' => 'C']]]);
        $options = array_values($DB->get_records('choice_options', ['choiceid' => $result['instanceid']], 'id'));
        $this->assertSame(['A', 'B', 'C'], array_column($options, 'text'));

        $this->call('local_learnwise_update_choice', ['cmid' => $result['cmid'], 'options' => [
            ['id' => $options[0]->id, 'text' => 'A2', 'limit' => 3],
            ['id' => $options[1]->id, 'text' => ''],
            ['text' => 'D'],
        ]]);
        $after = $DB->get_records('choice_options', ['choiceid' => $result['instanceid']], 'id');
        $this->assertSame(['A2', 'C', 'D'], array_values(array_column($after, 'text')));
        $this->assertEquals(3, $after[$options[0]->id]->maxanswers);

        $this->expect_field_error('options[0].id');
        $this->call('local_learnwise_update_choice', ['cmid' => $result['cmid'], 'options' => [['id' => 99999, 'text' => 'x']]]);
    }

    /**
     * A choice needs an option; the form validation says so.
     */
    public function test_choice_without_options(): void {
        $this->expect_field_error('options');
        $this->create('choice', ['name' => 'Pick']);
    }

    /**
     * An external tool needs a type or URL, and a grade needs grades accepted.
     */
    public function test_lti_rules(): void {
        try {
            $this->create('lti', ['name' => 'Tool']);
            $this->fail('Expected an exception');
        } catch (\local_learnwise\api_exception $e) {
            $this->assertStringStartsWith('typeid: ', $e->getMessage());
        }
        $this->expect_field_error('grade');
        $this->create('lti', ['name' => 'Tool', 'toolurl' => 'https://tool.example.com/', 'instructorchoiceacceptgrades' => false,
            'grade' => 10]);
    }

    /**
     * The wiki mode and first page title are only taken on create.
     */
    public function test_wiki_create_only_fields(): void {
        $this->assertArrayHasKey('firstpagetitle', wiki\create::execute_parameters()->keys);
        $this->assertArrayNotHasKey('firstpagetitle', wiki\update::execute_parameters()->keys);
        $this->assertArrayNotHasKey('wikimode', wiki\update::execute_parameters()->keys);
    }

    /**
     * A multiple-submit change is refused once a feedback has responses.
     */
    public function test_feedback_multiple_submit_locked(): void {
        global $DB;
        $result = $this->create('feedback', ['name' => 'F', 'multiple_submit' => false]);
        $DB->insert_record('feedback_completed', (object) ['feedback' => $result['instanceid'], 'userid' => $this->student->id,
            'timemodified' => time(), 'random_response' => 0, 'anonymous_response' => 2, 'courseid' => $this->course->id]);
        $this->expect_field_error('multiple_submit');
        $this->call('local_learnwise_update_feedback', ['cmid' => $result['cmid'], 'multiple_submit' => true]);
    }

    /**
     * A glossary display format must be one of the site's.
     */
    public function test_glossary_display_format(): void {
        $this->expect_field_error('displayformat');
        $this->create('glossary', ['name' => 'G', 'displayformat' => 'nosuchformat']);
    }
}
