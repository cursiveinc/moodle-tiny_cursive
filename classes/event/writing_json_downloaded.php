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
 * Event fired when a raw keystroke JSON capture file is downloaded.
 *
 * @package    tiny_cursive
 * @copyright  2026 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class writing_json_downloaded extends base {
    /**
     * Initialise the event data.
     */
    protected function init(): void {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'tiny_cursive_files';
    }

    /**
     * Create event for a raw JSON capture download.
     *
     * @param context_module $context Module context.
     * @param int $fileid tiny_cursive_files record ID.
     * @param int $targetuserid Owner of the downloaded capture.
     * @param int $courseid Course ID.
     * @param int $cmid Course module ID.
     * @return self
     */
    public static function create_for_download(
        context_module $context,
        int $fileid,
        int $targetuserid,
        int $courseid,
        int $cmid
    ): self {
        return self::create([
            'objectid' => $fileid,
            'context' => $context,
            'relateduserid' => $targetuserid,
            'other' => [
                'courseid' => $courseid,
                'cmid' => $cmid,
            ],
        ]);
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event_writing_json_downloaded', 'tiny_cursive');
    }

    /**
     * Non-localised event description.
     *
     * @return string
     */
    public function get_description(): string {
        return "The user with id '{$this->userid}' downloaded the raw writing JSON capture " .
            "with id '{$this->objectid}' for user '{$this->relateduserid}' in course module '{$this->other['cmid']}'.";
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
            'userid' => $this->relateduserid,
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
        if (!isset($this->other['courseid']) || !isset($this->other['cmid'])) {
            throw new \coding_exception('The \'courseid\' and \'cmid\' values must be set in other.');
        }
    }

    /**
     * Mapping of the object id for backup and restore.
     *
     * @return array
     */
    public static function get_objectid_mapping(): array {
        return ['db' => 'tiny_cursive_files', 'restore' => base::NOT_MAPPED];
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
