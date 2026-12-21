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
 * Column locked or unlocked event.
 *
 * @package     mod_board
 * @copyright   2026 Brickfield Education Labs <https://www.brickfield.ie/>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lock_column extends \core\event\base {
    /**
     * Create new event.
     *
     * @param stdClass $column
     * @param stdClass $board
     * @param \context_module $context
     * @param bool $locked True if the column was locked, false if it was unlocked.
     * @return self
     */
    public static function create_from_column(stdClass $column, stdClass $board, \context_module $context, bool $locked): self {
        /** @var self $event */
        $event = self::create([
            'objectid' => $column->id,
            'context' => $context,
            'other' => [
                'locked' => (int)$locked,
                'name' => get_config('mod_board', 'addcolumnnametolog') ? $column->name : null,
            ],
        ]);

        $event->add_record_snapshot('board', $board);
        $event->add_record_snapshot('board_columns', $column);

        return $event;
    }

    /**
     * Init function.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'board_columns';
    }

    /**
     * Get name.
     * @return \lang_string|string
     */
    public static function get_name() {
        return get_string('event_lock_column', 'mod_board');
    }

    /**
     * Get description.
     * @return \lang_string|string|null
     */
    public function get_description() {
        $obj = new stdClass();
        $obj->userid = $this->userid;
        $obj->objectid = $this->objectid;
        $identifier = empty($this->other['locked']) ? 'event_unlock_column_desc' : 'event_lock_column_desc';
        return get_string($identifier, 'mod_board', $obj);
    }

    /**
     * Validate the event data.
     *
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();

        if (!isset($this->other['locked'])) {
            throw new \coding_exception('The \'locked\' value must be set in other.');
        }
    }

    /**
     * Map the objectid to its new value when restoring course logs.
     *
     * @return array the name of the restore mapping the objectid links to
     */
    public static function get_objectid_mapping() {
        return [
            'db'        => 'board_columns',
            'restore'   => 'board_column',
        ];
    }

    /**
     * The 'other' fields for this event do not need to mapped during backup and restore as they
     * only contain the lock state and column name, not IDs for anything on the course.
     *
     * @return array Empty array
     */
    public static function get_other_mapping(): array {
        return [];
    }

    #[\Override]
    public function get_url() {
        $context = $this->get_context();
        if (!$context) {
            return null;
        }
        return new \moodle_url('/mod/board/view.php', ['id' => $context->instanceid]);
    }
}
