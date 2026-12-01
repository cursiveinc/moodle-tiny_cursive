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
 * Event fired when the notice acknowledgement report is downloaded.
 *
 * @package    tiny_cursive
 * @copyright  2026 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notice_report_exported extends base {
    /**
     * Initialise the event data.
     */
    protected function init(): void {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Create event for a notice report export.
     *
     * @param string $mode Report mode (acknowledged or pending).
     * @param string $format Download format (e.g. csv, excel, ods).
     * @return self
     */
    public static function create_for_export(string $mode, string $format): self {
        return self::create([
            'context' => context_system::instance(),
            'other' => [
                'mode' => $mode,
                'format' => $format,
            ],
        ]);
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event_notice_report_exported', 'tiny_cursive');
    }

    /**
     * Non-localised event description.
     *
     * @return string
     */
    public function get_description(): string {
        return "The user with id '{$this->userid}' exported the Cursive notice acknowledgements report " .
            "(mode '{$this->other['mode']}', format '{$this->other['format']}').";
    }

    /**
     * URL of the notice report page.
     *
     * @return moodle_url
     */
    public function get_url(): moodle_url {
        return new moodle_url('/lib/editor/tiny/plugins/cursive/notice_report.php', [
            'mode' => $this->other['mode'],
        ]);
    }

    /**
     * Validate event data.
     *
     * @throws \coding_exception
     */
    protected function validate_data(): void {
        parent::validate_data();

        if (!isset($this->other['mode']) || !isset($this->other['format'])) {
            throw new \coding_exception('The \'mode\' and \'format\' values must be set in other.');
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
