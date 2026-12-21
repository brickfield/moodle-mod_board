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

use mod_board\local\template;

/**
 * Test the board template events.
 *
 * @package    mod_board
 * @copyright  2026 Brickfield Education Labs <https://www.brickfield.ie/>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_board\event\template_base
 * @covers     \mod_board\event\template_created
 * @covers     \mod_board\event\template_updated
 * @covers     \mod_board\event\template_deleted
 */
final class template_events_test extends \advanced_testcase {
    /**
     * Run a callback and return the single event it triggered.
     *
     * @param callable $callback
     * @return \core\event\base
     */
    private function capture_event(callable $callback): \core\event\base {
        $sink = $this->redirectEvents();
        $callback();
        $events = $sink->get_events();
        $sink->close();
        $this->assertCount(1, $events);
        return reset($events);
    }

    public function test_events(): void {
        $this->resetAfterTest();

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $category = $this->getDataGenerator()->create_category();
        $catcontext = \context_coursecat::instance($category->id);
        $data = (object)[
            'name' => 'Retro',
            'contextid' => $catcontext->id,
            'columns' => "Secret column 1\nSecret column 2",
            'description' => 'Secret description',
        ];

        // Created, in the template's own context.
        $template = null;
        $event = $this->capture_event(function () use ($data, &$template) {
            $template = template::create($data);
        });
        $this->assertInstanceOf(\mod_board\event\template_created::class, $event);
        $this->assertSame($template->id, $event->objectid);
        $this->assertSame('board_templates', $event->objecttable);
        $this->assertEquals($catcontext->id, $event->contextid);
        $this->assertSame($user->id, $event->userid);
        $this->assertSame('c', $event->crud);
        $this->assertSame($event::LEVEL_OTHER, $event->edulevel);
        $this->assertSame('Template created', $event->get_name());
        $this->assertSame(['name' => 'Retro', 'imported' => 0], $event->other);
        $expected = " created board template with id '{$template->id}' and name 'Retro'";
        $this->assertStringContainsString($expected, $event->get_description());
        $this->assertSame('/mod/board/template/index.php', $event->get_url()->out_as_local_url(false));
        $this->assertEquals($template, $event->get_record_snapshot('board_templates', $template->id));

        // Imported.
        $event = $this->capture_event(function () use ($data) {
            template::create($data, true);
        });
        $this->assertInstanceOf(\mod_board\event\template_created::class, $event);
        $this->assertSame(1, $event->other['imported']);
        $this->assertStringContainsString(' imported board template', $event->get_description());

        // Updated, in the system context once moved there.
        $data->id = $template->id;
        $data->name = 'Retro 2';
        $data->contextid = \context_system::instance()->id;
        $event = $this->capture_event(function () use ($data) {
            template::update($data);
        });
        $this->assertInstanceOf(\mod_board\event\template_updated::class, $event);
        $this->assertSame($template->id, $event->objectid);
        $this->assertEquals(\context_system::instance()->id, $event->contextid);
        $this->assertSame('u', $event->crud);
        $this->assertSame('Template updated', $event->get_name());
        $this->assertSame(['name' => 'Retro 2'], $event->other);
        $this->assertStringContainsString(' updated board template', $event->get_description());

        // Deleted, with a snapshot of the removed record.
        $event = $this->capture_event(function () use ($template) {
            template::delete($template->id);
        });
        $this->assertInstanceOf(\mod_board\event\template_deleted::class, $event);
        $this->assertSame($template->id, $event->objectid);
        $this->assertSame('d', $event->crud);
        $this->assertSame('Template deleted', $event->get_name());
        $this->assertStringContainsString(' deleted board template', $event->get_description());
        $this->assertSame('Retro 2', $event->get_record_snapshot('board_templates', $template->id)->name);

        // Deleting a template that no longer exists triggers nothing.
        $sink = $this->redirectEvents();
        template::delete($template->id);
        $this->assertCount(0, $sink->get_events());
        $sink->close();
    }
}
