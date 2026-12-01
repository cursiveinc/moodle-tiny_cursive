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

namespace tiny_cursive\event;

use context_system;
use core\event\base;
use moodle_url;

/**
 * Event fired when user writing analytics are stored by the Cursive API callback.
 *
 * @package    tiny_cursive
 * @copyright  2026 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class user_writing_stored extends base {
    /**
     * Initialise the event data.
     */
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'tiny_cursive_user_writing';
    }

    /**
     * Create event for storing user writing analytics.
     *
     * @param int $recordid tiny_cursive_user_writing record ID.
     * @param int $fileid Associated tiny_cursive_files record ID.
     * @param int $personid Target user ID (0 if omitted).
     * @return self
     */
    public static function create_for_record(int $recordid, int $fileid, int $personid = 0): self {
        $data = [
            'objectid' => $recordid,
            'context' => context_system::instance(),
            'other' => [
                'fileid' => $fileid,
            ],
        ];
        if ($personid > 0) {
            $data['relateduserid'] = $personid;
        }
        return self::create($data);
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event_user_writing_stored', 'tiny_cursive');
    }

    /**
     * Non-localised event description.
     *
     * @return string
     */
    public function get_description(): string {
        return "The user with id '{$this->userid}' stored writing analytics record " .
            "'{$this->objectid}' for capture file '{$this->other['fileid']}'.";
    }

    /**
     * URL of the Cursive plugin settings page.
     *
     * @return moodle_url
     */
    public function get_url(): moodle_url {
        return new moodle_url('/admin/settings.php', ['section' => 'tiny_cursive_settings']);
    }

    /**
     * Validate event data.
     *
     * @throws \coding_exception
     */
    protected function validate_data(): void {
        parent::validate_data();

        if (!isset($this->other['fileid'])) {
            throw new \coding_exception('The \'fileid\' value must be set in other.');
        }
    }

    /**
     * Mapping of the object id for backup and restore.
     *
     * @return array
     */
    public static function get_objectid_mapping(): array {
        return ['db' => 'tiny_cursive_user_writing', 'restore' => base::NOT_MAPPED];
    }

    /**
     * Mapping of the other fields for backup and restore.
     *
     * @return bool
     */
    public static function get_other_mapping(): bool {
        return false;
    }
}
