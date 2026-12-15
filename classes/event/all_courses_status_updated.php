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
 * Event fired when Cursive is enabled or disabled across all courses.
 *
 * @package    tiny_cursive
 * @copyright  2026 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class all_courses_status_updated extends base {
    /**
     * Initialise the event data.
     */
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Create the event for a site-wide all-courses enable/disable toggle.
     *
     * @param bool $disabled True if Cursive was disabled across all courses, false if enabled.
     * @return self
     */
    public static function create_for_toggle(bool $disabled): self {
        return self::create([
            'context' => context_system::instance(),
            'other' => [
                'disabled' => $disabled,
            ],
        ]);
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event_all_courses_status_updated', 'tiny_cursive');
    }

    /**
     * Non-localised event description.
     *
     * @return string
     */
    public function get_description(): string {
        $action = $this->other['disabled'] ? 'disabled' : 'enabled';
        return "The user with id '{$this->userid}' {$action} Cursive across all courses.";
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
     * Validate the event data.
     *
     * @throws \coding_exception
     */
    protected function validate_data(): void {
        parent::validate_data();

        if (!isset($this->other['disabled']) || !is_bool($this->other['disabled'])) {
            throw new \coding_exception('The \'disabled\' boolean value must be set in other.');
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
