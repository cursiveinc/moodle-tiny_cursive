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
 * Event fired when a user's Cursive submission captures, analytics, diffs, and comments are deleted.
 *
 * @package    tiny_cursive
 * @copyright  2026 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class submission_data_deleted extends base {
    /**
     * Initialise the event data.
     */
    protected function init(): void {
        $this->data['crud'] = 'd';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Create event for permanent deletion of a user's Cursive module data.
     *
     * @param context_module $context Module context.
     * @param int $targetuserid Owner of the deleted submission data.
     * @param int $courseid Course ID.
     * @param int $cmid Course module ID.
     * @param int $filecount Number of capture file records deleted.
     * @return self
     */
    public static function create_for_deletion(
        context_module $context,
        int $targetuserid,
        int $courseid,
        int $cmid,
        int $filecount
    ): self {
        return self::create([
            'context' => $context,
            'relateduserid' => $targetuserid,
            'other' => [
                'courseid' => $courseid,
                'cmid' => $cmid,
                'filecount' => $filecount,
            ],
        ]);
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event_submission_data_deleted', 'tiny_cursive');
    }

    /**
     * Non-localised event description.
     *
     * @return string
     */
    public function get_description(): string {
        return "The user with id '{$this->userid}' deleted Cursive submission data for user " .
            "'{$this->relateduserid}' in course module '{$this->other['cmid']}' " .
            "(files deleted: {$this->other['filecount']}).";
    }

    /**
     * URL of the course writing report.
     *
     * @return moodle_url
     */
    public function get_url(): moodle_url {
        return new moodle_url('/lib/editor/tiny/plugins/cursive/tiny_cursive_report.php', [
            'courseid' => $this->other['courseid'],
            'moduleid' => $this->other['cmid'],
        ]);
    }

    /**
     * Validate event data.
     *
     * @throws \coding_exception
     */
    protected function validate_data(): void {
        parent::validate_data();

        if (!isset($this->relateduserid)) {
            throw new \coding_exception('The \'relateduserid\' must be set.');
        }
        if (!isset($this->other['courseid']) || !isset($this->other['cmid']) || !isset($this->other['filecount'])) {
            throw new \coding_exception('The \'courseid\', \'cmid\', and \'filecount\' values must be set in other.');
        }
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
