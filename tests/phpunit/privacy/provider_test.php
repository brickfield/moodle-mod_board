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

namespace mod_board\phpunit\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use mod_board\board;
use mod_board\privacy\provider;
use stdClass;

/**
 * Tests for the mod_board privacy provider deletion methods.
 *
 * @package    mod_board
 * @copyright  2026 Brickfield Education Labs <https://www.brickfield.ie/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_board\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Create a board activity in a new course.
     *
     * @return array The board instance and its module context.
     */
    private function create_board(): array {
        $course = $this->getDataGenerator()->create_course();
        $board = $this->getDataGenerator()->create_module('board', [
            'course' => $course->id,
            'singleusermode' => board::SINGLEUSER_DISABLED,
        ]);
        return [$board, board::context_for_board($board)];
    }

    /**
     * Create a note for a user in the first column of a board, with an image and a file attached.
     *
     * @param stdClass $board The board instance.
     * @param \context $context The board module context.
     * @param stdClass $user The note author.
     * @return stdClass The note record.
     */
    private function create_note_with_files(stdClass $board, \context $context, stdClass $user): stdClass {
        global $DB;

        $columnid = $DB->get_field('board_columns', 'id', ['boardid' => $board->id, 'sortorder' => 1], MUST_EXIST);
        $note = $this->getDataGenerator()->get_plugin_generator('mod_board')->create_note([
            'columnid' => $columnid,
            'userid' => $user->id,
        ]);

        $fs = get_file_storage();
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

        return $note;
    }

    /**
     * Check whether a note still has its image and file attachments.
     *
     * @param \context $context The board module context.
     * @param stdClass $note The note record.
     * @return bool True if both attachments exist.
     */
    private function note_has_files(\context $context, stdClass $note): bool {
        $fs = get_file_storage();
        return $fs->file_exists($context->id, 'mod_board', 'images', $note->id, '/', 'image.png')
            && $fs->file_exists($context->id, 'mod_board', 'files', $note->id, '/', 'file.txt');
    }

    /**
     * Check whether a note has no image or file attachments left.
     *
     * @param \context $context The board module context.
     * @param stdClass $note The note record.
     * @return bool True if neither attachment exists.
     */
    private function note_has_no_files(\context $context, stdClass $note): bool {
        $fs = get_file_storage();
        return $fs->is_area_empty($context->id, 'mod_board', 'images', $note->id)
            && $fs->is_area_empty($context->id, 'mod_board', 'files', $note->id);
    }

    /**
     * Add a comment and a rating from a user to a note.
     *
     * @param stdClass $note The note record.
     * @param stdClass $user The user commenting and rating.
     */
    private function comment_and_rate(stdClass $note, stdClass $user): void {
        global $DB;

        $this->getDataGenerator()->get_plugin_generator('mod_board')->create_comment([
            'noteid' => $note->id,
            'userid' => $user->id,
        ]);
        $DB->insert_record('board_note_ratings', [
            'noteid' => $note->id,
            'userid' => $user->id,
            'timecreated' => time(),
        ]);
    }

    /**
     * Check whether a user has a comment and a rating on a note.
     *
     * @param stdClass $note The note record.
     * @param stdClass $user The user.
     * @return bool True if both the comment and the rating exist.
     */
    private function has_comment_and_rating(stdClass $note, stdClass $user): bool {
        global $DB;

        $params = ['noteid' => $note->id, 'userid' => $user->id];
        return $DB->record_exists('board_comments', $params) && $DB->record_exists('board_note_ratings', $params);
    }

    /**
     * Check whether a user has no comments or ratings left on a note.
     *
     * @param stdClass $note The note record.
     * @param stdClass $user The user.
     * @return bool True if neither a comment nor a rating exists.
     */
    private function has_no_comment_or_rating(stdClass $note, stdClass $user): bool {
        global $DB;

        $params = ['noteid' => $note->id, 'userid' => $user->id];
        return !$DB->record_exists('board_comments', $params) && !$DB->record_exists('board_note_ratings', $params);
    }

    public function test_delete_data_for_user_removes_comments_and_ratings_on_deleted_notes(): void {
        $this->resetAfterTest();

        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $user3 = $this->getDataGenerator()->create_user();
        [$board, $context] = $this->create_board();

        $note1 = $this->create_note_with_files($board, $context, $user1);
        $note2 = $this->create_note_with_files($board, $context, $user2);
        $this->comment_and_rate($note1, $user2);
        $this->comment_and_rate($note2, $user1);
        $this->comment_and_rate($note2, $user3);

        $contextlist = new approved_contextlist($user1, 'mod_board', [$context->id]);
        provider::delete_data_for_user($contextlist);

        // Other users' comments and ratings on the erased user's note go with the note.
        $this->assertTrue($this->has_no_comment_or_rating($note1, $user2));
        // The erased user's own comments and ratings on other notes are removed.
        $this->assertTrue($this->has_no_comment_or_rating($note2, $user1));
        // Unrelated comments and ratings are kept.
        $this->assertTrue($this->has_comment_and_rating($note2, $user3));
    }

    public function test_delete_data_for_users_removes_comments_and_ratings_on_deleted_notes(): void {
        $this->resetAfterTest();

        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $user3 = $this->getDataGenerator()->create_user();
        [$board, $context] = $this->create_board();

        $note1 = $this->create_note_with_files($board, $context, $user1);
        $note2 = $this->create_note_with_files($board, $context, $user2);
        $this->comment_and_rate($note1, $user2);
        $this->comment_and_rate($note2, $user1);
        $this->comment_and_rate($note2, $user3);

        $userlist = new approved_userlist($context, 'mod_board', [$user1->id]);
        provider::delete_data_for_users($userlist);

        $this->assertTrue($this->has_no_comment_or_rating($note1, $user2));
        $this->assertTrue($this->has_no_comment_or_rating($note2, $user1));
        $this->assertTrue($this->has_comment_and_rating($note2, $user3));
    }

    public function test_delete_data_for_user_keeps_other_users_files(): void {
        global $DB;
        $this->resetAfterTest();

        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        [$board, $context] = $this->create_board();

        $note1 = $this->create_note_with_files($board, $context, $user1);
        $note2 = $this->create_note_with_files($board, $context, $user2);

        $contextlist = new approved_contextlist($user1, 'mod_board', [$context->id]);
        provider::delete_data_for_user($contextlist);

        $this->assertFalse($DB->record_exists('board_notes', ['id' => $note1->id]));
        $this->assertTrue($this->note_has_no_files($context, $note1));

        $this->assertTrue($DB->record_exists('board_notes', ['id' => $note2->id]));
        $this->assertTrue($this->note_has_files($context, $note2));
    }

    public function test_delete_data_for_users_keeps_other_users_files(): void {
        global $DB;
        $this->resetAfterTest();

        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $user3 = $this->getDataGenerator()->create_user();
        [$board, $context] = $this->create_board();

        $note1 = $this->create_note_with_files($board, $context, $user1);
        $note2 = $this->create_note_with_files($board, $context, $user2);
        $note3 = $this->create_note_with_files($board, $context, $user3);

        $userlist = new approved_userlist($context, 'mod_board', [$user1->id, $user2->id]);
        provider::delete_data_for_users($userlist);

        foreach ([$note1, $note2] as $note) {
            $this->assertFalse($DB->record_exists('board_notes', ['id' => $note->id]));
            $this->assertTrue($this->note_has_no_files($context, $note));
        }

        $this->assertTrue($DB->record_exists('board_notes', ['id' => $note3->id]));
        $this->assertTrue($this->note_has_files($context, $note3));
    }

    public function test_delete_data_for_user_processes_every_context(): void {
        global $DB;
        $this->resetAfterTest();

        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        [, $emptycontext] = $this->create_board();
        [$board, $context] = $this->create_board();

        $note = $this->create_note_with_files($board, $context, $user1);
        $othernote = $this->create_note_with_files($board, $context, $user2);
        $this->assertTrue($DB->record_exists('board_history', ['boardid' => $board->id, 'userid' => $user1->id]));

        // The board with no notes comes first, so an early exit would skip the second board.
        $contextlist = new approved_contextlist($user1, 'mod_board', [$emptycontext->id, $context->id]);
        provider::delete_data_for_user($contextlist);

        $this->assertFalse($DB->record_exists('board_notes', ['id' => $note->id]));
        $this->assertTrue($this->note_has_no_files($context, $note));
        $this->assertFalse($DB->record_exists('board_history', ['boardid' => $board->id, 'userid' => $user1->id]));

        $this->assertTrue($DB->record_exists('board_notes', ['id' => $othernote->id]));
        $this->assertTrue($this->note_has_files($context, $othernote));
    }
}
