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

use context_module;
use core\event\base;
use moodle_url;

/**
 * Event fired when a user stores a cite-source comment.
 *
 * Never stores comment text in event data.
 *
 * @package    tiny_cursive
 * @copyright  2026 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class comment_created extends base {
    /**
     * Initialise the event data.
     */
    protected function init(): void {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'tiny_cursive_comments';
    }

    /**
     * Create event for storing a cite-source comment.
     *
     * @param context_module $context Module context.
     * @param int $commentid tiny_cursive_comments record ID.
     * @param string $modulename Activity module name.
     * @param int $resourceid Resource ID.
     * @return self
     */
    public static function create_for_comment(
        context_module $context,
        int $commentid,
        string $modulename,
        int $resourceid
    ): self {
        return self::create([
            'objectid' => $commentid,
            'context' => $context,
            'other' => [
                'modulename' => $modulename,
                'resourceid' => $resourceid,
            ],
        ]);
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event_comment_created', 'tiny_cursive');
    }

    /**
     * Non-localised event description.
     *
     * @return string
     */
    public function get_description(): string {
        return "The user with id '{$this->userid}' created cite-source comment '{$this->objectid}' " .
            "in course module '{$this->contextinstanceid}' ({$this->other['modulename']}).";
    }

    /**
     * URL of the course writing report.
     *
     * @return moodle_url
     */
    public function get_url(): moodle_url {
        return new moodle_url('/lib/editor/tiny/plugins/cursive/tiny_cursive_report.php', [
            'courseid' => $this->courseid,
            'moduleid' => $this->contextinstanceid,
        ]);
    }

    /**
     * Validate event data.
     *
     * @throws \coding_exception
     */
    protected function validate_data(): void {
        parent::validate_data();

        if (!isset($this->other['modulename']) || !isset($this->other['resourceid'])) {
            throw new \coding_exception('The \'modulename\' and \'resourceid\' values must be set in other.');
        }
    }

    /**
     * Mapping of the object id for backup and restore.
     *
     * @return array
     */
    public static function get_objectid_mapping(): array {
        return ['db' => 'tiny_cursive_comments', 'restore' => base::NOT_MAPPED];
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
