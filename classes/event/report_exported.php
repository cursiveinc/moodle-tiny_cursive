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

use context;
use core\event\base;
use moodle_url;

/**
 * Event fired when the aggregate writing activity CSV report is exported.
 *
 * @package    tiny_cursive
 * @copyright  2026 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_exported extends base {
    /**
     * Initialise the event data.
     */
    protected function init(): void {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    /**
     * Create event for a CSV report export.
     *
     * @param context $context Course or module context.
     * @param int $courseid Filtered course ID.
     * @param int $moduleid Filtered module ID (0 for all).
     * @param int $targetuserid Filtered user ID (0 for all).
     * @param int $rowcount Number of rows exported.
     * @return self
     */
    public static function create_for_export(
        context $context,
        int $courseid,
        int $moduleid,
        int $targetuserid,
        int $rowcount
    ): self {
        $data = [
            'context' => $context,
            'other' => [
                'courseid' => $courseid,
                'moduleid' => $moduleid,
                'userid' => $targetuserid,
                'rowcount' => $rowcount,
            ],
        ];
        if ($targetuserid > 0) {
            $data['relateduserid'] = $targetuserid;
        }
        return self::create($data);
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event_report_exported', 'tiny_cursive');
    }

    /**
     * Non-localised event description.
     *
     * @return string
     */
    public function get_description(): string {
        return "The user with id '{$this->userid}' exported the Cursive writing activity CSV report " .
            "for course '{$this->other['courseid']}' (module '{$this->other['moduleid']}', " .
            "user filter '{$this->other['userid']}', rows: {$this->other['rowcount']}).";
    }

    /**
     * URL of the writing report page.
     *
     * @return moodle_url
     */
    public function get_url(): moodle_url {
        return new moodle_url('/lib/editor/tiny/plugins/cursive/tiny_cursive_report.php', [
            'courseid' => $this->other['courseid'],
        ]);
    }

    /**
     * Validate event data.
     *
     * @throws \coding_exception
     */
    protected function validate_data(): void {
        parent::validate_data();

        foreach (['courseid', 'moduleid', 'userid', 'rowcount'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '{$key}' value must be set in other.");
            }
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
