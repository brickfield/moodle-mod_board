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

namespace mod_board\phpunit\event;

use mod_board\board;
use mod_board\local\column;

/**
 * Test move_column event.
 *
 * @package    mod_board
 * @copyright  2026 Brickfield Education Labs <https://www.brickfield.ie/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_board\event\move_column
 */
final class move_column_test extends \advanced_testcase {
    public function test_event(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course([]);
        $user = $this->getDataGenerator()->create_user();
        $board = $this->getDataGenerator()->create_module('board', ['course' => $course->id]);
        $context = board::context_for_board($board);

        // The board starts with three default columns, so this is the fourth.
        $column = column::create($board->id, 'Col A');

        $this->setUser($user);

        set_config('addcolumnnametolog', 1, 'mod_board');

        // The requested position is a 0-based index, so 1 puts the column second.
        $sink = $this->redirectEvents();
        column::move($column->id, 1);
        $events = $sink->get_events();
        $sink->close();
        $this->assertCount(1, $events);
        $event = $events[0];
        $this->assertSame('2', $DB->get_field('board_columns', 'sortorder', ['id' => $column->id]));
        $this->assertInstanceOf(\mod_board\event\move_column::class, $event);
        $this->assertSame($column->id, $event->objectid);
        $this->assertSame('board_columns', $event->objecttable);
        $this->assertSame($context->id, $event->contextid);
        $this->assertSame($user->id, $event->userid);
        $this->assertSame('u', $event->crud);
        $this->assertSame($event::LEVEL_OTHER, $event->edulevel);
        $this->assertSame('Column moved', $event->get_name());
        $this->assertSame(2, $event->other['sortorder']);
        $this->assertSame('Col A', $event->other['name']);
        $this->assertStringContainsString("to position '2'", $event->get_description());
        $this->assertSame('/mod/board/view.php?id=' . $board->cmid, $event->get_url()->out_as_local_url(false));

        set_config('addcolumnnametolog', 0, 'mod_board');

        // An out-of-range position puts the column last, and the event records where it really went.
        $sink = $this->redirectEvents();
        column::move($column->id, 10);
        $events = $sink->get_events();
        $sink->close();
        $this->assertCount(1, $events);
        $event = $events[0];
        $actual = (int)$DB->get_field('board_columns', 'sortorder', ['id' => $column->id]);
        $this->assertSame(4, $actual);
        $this->assertSame($actual, $event->other['sortorder']);
        $this->assertNull($event->other['name']);
    }
}
