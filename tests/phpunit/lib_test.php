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

namespace mod_board\phpunit;

use mod_board\board;
use mod_board\local\note;
use mod_board\local\template;

/**
 * Board lib.php tests.
 *
 * @package    mod_board
 * @copyright  2025 Brickfield Education Labs <https://www.brickfield.ie/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class lib_test extends \advanced_testcase {
    /**
     * Test deleting of board activity.
     * @covers \board_delete_instance
     */
    public function test_board_delete_instance(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course([]);
        $user = $this->getDataGenerator()->create_user();
        $usercontext = \context_user::instance($user->id);

        /** @var \mod_board_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_board');
        $fs = get_file_storage();

        $board1 = $this->getDataGenerator()->create_module('board', ['course' => $course->id]);
        $context1 = board::context_for_board($board1);
        $board2 = $this->getDataGenerator()->create_module('board', ['course' => $course->id]);
        $context2 = board::context_for_board($board2);

        $column1 = array_values($DB->get_records('board_columns', ['boardid' => $board1->id], 'id ASC'))[0];
        $column2 = array_values($DB->get_records('board_columns', ['boardid' => $board2->id], 'id ASC'))[0];

        $note1 = $generator->create_note(['columnid' => $column1->id, 'userid' => $user->id]);
        $note2 = $generator->create_note(['columnid' => $column2->id, 'userid' => $user->id]);
        $comment1 = $generator->create_comment(['noteid' => $note1->id]);
        $comment2 = $generator->create_comment(['noteid' => $note2->id]);
        $this->setUser($user);
        \mod_board\local\note::rate($note1->id);
        \mod_board\local\note::rate($note2->id);

        $draftfile = $fs->create_file_from_string([
            'contextid' => $usercontext->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => 6661,
            'filepath' => '/',
            'filename' => 'image.png',
        ], 'xx');
        $note1 = note::update_attachment(
            $note1->id,
            ['type' => board::MEDIATYPE_IMAGE, 'info' => 'Some image', 'draftitemid' => 6661],
            $context1
        );
        $draftfile = $fs->create_file_from_string([
            'contextid' => $usercontext->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => 6662,
            'filepath' => '/',
            'filename' => 'image.png',
        ], 'xx');
        $note2 = note::update_attachment(
            $note2->id,
            ['type' => board::MEDIATYPE_IMAGE, 'info' => 'Some image', 'draftitemid' => 6662],
            $context2
        );

        $this->assertTrue($DB->record_exists('board_history', ['boardid' => $board1->id]));
        $this->assertTrue($DB->record_exists('board_history', ['boardid' => $board2->id]));

        board_delete_instance($board1->id);

        $this->assertFalse($DB->record_exists('board_history', ['boardid' => $board1->id]));
        $this->assertTrue($DB->record_exists('board_history', ['boardid' => $board2->id]));

        $this->assertFalse($DB->record_exists('board_columns', ['boardid' => $board1->id]));
        $this->assertFalse($DB->record_exists('board_columns', ['id' => $column1->id]));
        $this->assertFalse($DB->record_exists('board_notes', ['columnid' => $column1->id]));
        $this->assertFalse($DB->record_exists('board_note_ratings', ['noteid' => $note1->id]));
        $this->assertFalse($DB->record_exists('board_comments', ['noteid' => $note1->id]));
        $this->assertFalse($fs->file_exists($context1->id, 'mod_board', 'images', $note1->id, '/', 'image.png'));

        $this->assertTrue($DB->record_exists('board_columns', ['id' => $column2->id]));
        $this->assertTrue($DB->record_exists('board_columns', ['boardid' => $board2->id]));
        $this->assertTrue($DB->record_exists('board_notes', ['columnid' => $column2->id]));
        $this->assertTrue($DB->record_exists('board_note_ratings', ['noteid' => $note2->id]));
        $this->assertTrue($DB->record_exists('board_comments', ['noteid' => $note2->id]));
        $this->assertTrue($fs->file_exists($context2->id, 'mod_board', 'images', $note2->id, '/', 'image.png'));
    }

    /**
     * Create a board with notes, comments, ratings, attachments and history from two users.
     *
     * @param \stdClass $course The course to add the board to.
     * @return array The board instance and its first column.
     */
    private function create_board_with_content(\stdClass $course): array {
        global $DB;

        /** @var \mod_board_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_board');
        $fs = get_file_storage();

        $board = $this->getDataGenerator()->create_module('board', ['course' => $course->id]);
        $context = board::context_for_board($board);
        $column = array_values($DB->get_records('board_columns', ['boardid' => $board->id], 'id ASC'))[0];

        $user1 = $this->getDataGenerator()->create_and_enrol($course);
        $user2 = $this->getDataGenerator()->create_and_enrol($course);
        foreach ([[$user1, $user2], [$user2, $user1]] as [$author, $other]) {
            $note = $generator->create_note(['columnid' => $column->id, 'userid' => $author->id]);
            $generator->create_comment(['noteid' => $note->id, 'userid' => $other->id]);
            $DB->insert_record('board_note_ratings', ['noteid' => $note->id, 'userid' => $other->id, 'timecreated' => time()]);
            foreach (['images' => 'image.png', 'files' => 'file.txt'] as $filearea => $filename) {
                $fs->create_file_from_string([
                    'contextid' => $context->id,
                    'component' => 'mod_board',
                    'filearea' => $filearea,
                    'itemid' => $note->id,
                    'filepath' => '/',
                    'filename' => $filename,
                ], 'content');
            }
        }

        // A file in another area of the board, which reset must not touch.
        $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_board',
            'filearea' => 'intro',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'intro.png',
        ], 'content');

        return [$board, $column];
    }

    /**
     * Check whether a board still has any user content.
     *
     * @param \stdClass $board The board instance.
     * @return bool True if the board has notes, comments, ratings, attachments or history.
     */
    private function board_has_content(\stdClass $board): bool {
        global $DB;

        $context = board::context_for_board($board);
        $fs = get_file_storage();
        $notesql = "SELECT n.id FROM {board_notes} n JOIN {board_columns} c ON c.id = n.columnid WHERE c.boardid = ?";

        return $DB->record_exists_sql($notesql, [$board->id])
            || $DB->record_exists_select('board_comments', "noteid IN ($notesql)", [$board->id])
            || $DB->record_exists_select('board_note_ratings', "noteid IN ($notesql)", [$board->id])
            || $DB->record_exists('board_history', ['boardid' => $board->id])
            || !$fs->is_area_empty($context->id, 'mod_board', 'images', false)
            || !$fs->is_area_empty($context->id, 'mod_board', 'files', false);
    }

    /**
     * Test that course reset removes all user content from the course's boards.
     * @covers \board_reset_userdata
     * @covers \board_reset_board_content
     */
    public function test_board_reset_userdata_deletes_content(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $othercourse = $this->getDataGenerator()->create_course();
        [$board1, $column1] = $this->create_board_with_content($course);
        [$board2] = $this->create_board_with_content($course);
        [$otherboard] = $this->create_board_with_content($othercourse);

        // Keep board1's note ids so we can check no comments or ratings are left pointing at them.
        $board1noteids = $DB->get_fieldset_select('board_notes', 'id', 'columnid = ?', [$column1->id]);
        $this->assertNotEmpty($board1noteids);

        $status = board_reset_userdata((object)[
            'courseid' => $course->id,
            'reset_board_all' => 1,
            'timeshift' => 0,
        ]);

        $this->assertCount(1, $status);
        $this->assertFalse($status[0]['error']);

        $this->assertFalse($this->board_has_content($board1));
        $this->assertFalse($this->board_has_content($board2));
        [$insql, $inparams] = $DB->get_in_or_equal($board1noteids);
        $this->assertFalse($DB->record_exists_select('board_comments', "noteid $insql", $inparams));
        $this->assertFalse($DB->record_exists_select('board_note_ratings', "noteid $insql", $inparams));

        // Columns, settings and other file areas stay.
        $this->assertTrue($DB->record_exists('board_columns', ['id' => $column1->id]));
        $this->assertTrue($DB->record_exists('board', ['id' => $board1->id]));
        $context1 = board::context_for_board($board1);
        $this->assertTrue(get_file_storage()->file_exists($context1->id, 'mod_board', 'intro', 0, '/', 'intro.png'));

        // Boards in other courses are untouched.
        $this->assertTrue($this->board_has_content($otherboard));
    }

    /**
     * Test that course reset leaves boards alone when the option is not selected.
     * @covers \board_reset_userdata
     */
    public function test_board_reset_userdata_not_selected(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        [$board] = $this->create_board_with_content($course);

        $status = board_reset_userdata((object)[
            'courseid' => $course->id,
            'reset_board_all' => 0,
            'timeshift' => 0,
        ]);

        $this->assertSame([], $status);
        $this->assertTrue($this->board_has_content($board));
    }

    /**
     * Test that course reset shifts the board post by date.
     * @covers \board_reset_userdata
     */
    public function test_board_reset_userdata_shifts_postby(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $postby = time() + DAYSECS;
        $board = $this->getDataGenerator()->create_module('board', [
            'course' => $course->id,
            'postbyenabled' => 1,
            'postby' => $postby,
        ]);
        $nodeadline = $this->getDataGenerator()->create_module('board', ['course' => $course->id]);
        $this->assertEquals($postby, $DB->get_field('board', 'postby', ['id' => $board->id]));
        $this->assertEquals(0, $DB->get_field('board', 'postby', ['id' => $nodeadline->id]));

        $status = board_reset_userdata((object)[
            'courseid' => $course->id,
            'reset_board_all' => 0,
            'timeshift' => WEEKSECS,
        ]);

        $this->assertCount(1, $status);
        $this->assertEquals($postby + WEEKSECS, $DB->get_field('board', 'postby', ['id' => $board->id]));
        $this->assertEquals(0, $DB->get_field('board', 'postby', ['id' => $nodeadline->id]));
    }

    /**
     * Test the course reset form defaults.
     * @covers \board_reset_course_form_defaults
     */
    public function test_board_reset_course_form_defaults(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->assertSame(['reset_board_all' => 1], board_reset_course_form_defaults($course));
    }

    /**
     * Test that only templates offered to the course are applied when a board is created.
     * @covers \board_add_instance
     */
    public function test_board_add_instance_template(): void {
        global $DB;
        $this->resetAfterTest();

        $category = $this->getDataGenerator()->create_category();
        $othercategory = $this->getDataGenerator()->create_category();
        $course = $this->getDataGenerator()->create_course(['category' => $category->id]);

        $templates = [
            'category' => \context_coursecat::instance($category->id),
            'system' => \context_system::instance(),
            'other' => \context_coursecat::instance($othercategory->id),
        ];
        foreach ($templates as $key => $context) {
            $templates[$key] = template::create((object)[
                'name' => "Template {$key}",
                'contextid' => $context->id,
                'columns' => "{$key} 1\n{$key} 2",
                'singleusermode' => board::SINGLEUSER_PRIVATE,
            ]);
        }

        // Templates from the course's own category and from the system context are applied.
        foreach (['category', 'system'] as $key) {
            $board = $this->getDataGenerator()->create_module('board', [
                'course' => $course->id,
                'templateid' => $templates[$key]->id,
            ]);
            $columns = $DB->get_fieldset_select('board_columns', 'name', 'boardid = ? ORDER BY sortorder', [$board->id]);
            $this->assertSame(["{$key} 1", "{$key} 2"], $columns);
            $this->assertEquals(board::SINGLEUSER_PRIVATE, $board->singleusermode);
        }

        // A template from another category is ignored and the board gets the defaults.
        $board = $this->getDataGenerator()->create_module('board', [
            'course' => $course->id,
            'templateid' => $templates['other']->id,
        ]);
        $this->assertDebuggingCalled();
        $heading = get_string('default_column_heading', 'mod_board');
        $columns = $DB->get_fieldset_select('board_columns', 'name', 'boardid = ? ORDER BY sortorder', [$board->id]);
        $this->assertSame([$heading, $heading, $heading], $columns);
        $this->assertEquals(board::SINGLEUSER_DISABLED, $board->singleusermode);
    }
}
