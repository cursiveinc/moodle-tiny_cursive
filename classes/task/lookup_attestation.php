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

namespace tiny_cursive\task;

use core\task\adhoc_task;
use moodle_exception;
use tiny_cursive\local\attestation\manager;

/**
 * Confirms one public Cursive attestation with its verification site.
 *
 * Queued when a public attestation link is read from an uploaded PDF. A site that cannot be
 * reached makes the task fail so Moodle retries it with its usual backoff; after a day of
 * failures the row is marked as failed and the task stops.
 *
 * @package    tiny_cursive
 * @copyright  2026 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lookup_attestation extends adhoc_task {
    /**
     * Task name shown in the admin screens.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('attestationlookuptask', 'tiny_cursive');
    }

    /**
     * Run the lookup for the row named in the custom data.
     */
    public function execute(): void {
        $data = $this->get_custom_data();
        $id = (int) ($data->id ?? 0);
        if ($id <= 0) {
            return;
        }

        try {
            $status = manager::lookup($id);
            mtrace("[tiny_cursive] Attestation {$id}: {$status}.");
        } catch (moodle_exception $e) {
            if ($this->get_fail_delay() >= DAYSECS) {
                manager::mark_failed($id);
                mtrace("[tiny_cursive] Attestation {$id}: giving up after repeated failures ({$e->getMessage()}).");
                return;
            }
            mtrace("[tiny_cursive] Attestation {$id}: lookup unavailable, will retry ({$e->getMessage()}).");
            throw $e;
        }
    }
}
