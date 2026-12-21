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

namespace mod_board\event;

use stdClass;

/**
 * Shared code for board template events.
 *
 * Only the template name is logged, never its columns, description or settings.
 *
 * @package     mod_board
 * @copyright   2026 Brickfield Education Labs <https://www.brickfield.ie/>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class template_base extends \core\event\base {
    /**
     * Create new event.
     *
     * @param stdClass $template The board_templates record.
     * @param array $other Extra values for the event's other data.
     * @return static
     */
    public static function create_from_template(stdClass $template, array $other = []): static {
        /** @var static $event */
        $event = static::create([
            'objectid' => $template->id,
            'context' => \context::instance_by_id($template->contextid),
            'other' => ['name' => $template->name] + $other,
        ]);

        $event->add_record_snapshot('board_templates', $template);

        return $event;
    }

    /**
     * Init function.
     */
    protected function init() {
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'board_templates';
    }

    /**
     * Templates are not part of course backups, so the objectid is not mapped.
     *
     * @return int
     */
    public static function get_objectid_mapping() {
        return self::NOT_MAPPED;
    }

    /**
     * The 'other' fields only contain the template name and flags, not IDs.
     *
     * @return array Empty array
     */
    public static function get_other_mapping(): array {
        return [];
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/mod/board/template/index.php');
    }

    /**
     * Values for the description string.
     *
     * @return stdClass
     */
    protected function get_description_params(): stdClass {
        $obj = new stdClass();
        $obj->userid = $this->userid;
        $obj->objectid = $this->objectid;
        $obj->name = $this->other['name'] ?? '';
        return $obj;
    }
}
