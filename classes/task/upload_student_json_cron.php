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

/**
 * Tiny cursive plugin upload file using cron to the api server.
 *
 * @package tiny_cursive
 * @copyright  CTI <info@cursivetechnology.com>
 * @author kuldeep singh <mca.kuldeep.sekhon@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tiny_cursive\task;

use core\task\scheduled_task;
use tiny_cursive\helper;

/**
 * Tiny cursive plugin upload file using cron to the api server.
 *
 * @package tiny_cursive
 * @copyright  CTI <info@cursivetechnology.com>
 * @author kuldeep singh <mca.kuldeep.sekhon@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upload_student_json_cron extends scheduled_task {
    /**
     * Return the task's name as shown in admin screens.
     *
     * @return string
     */
    public function get_name() {
        return get_string('pluginname', 'tiny_cursive');
    }

    /**
     * Execution function
     *
     * @return void
     * @throws \dml_exception
     */
    public function execute() {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/lib.php');

        $serviceshortname = 'cursive_json_service';
        $service = $DB->get_record('external_services', ['shortname' => $serviceshortname]);
        if (!$service) {
            mtrace('[tiny_cursive] Upload cron skipped: external service not found.');
            return;
        }

        // Require an explicitly configured web-service token; never fall back to a
        // primary admin's token automatically.
        $wstoken = trim((string) get_config('tiny_cursive', 'cursivetoken'));
        if ($wstoken === '') {
            mtrace('[tiny_cursive] Upload cron skipped: no web service token configured (cursivetoken is empty).');
            return;
        }

        // Refuse to transmit writing captures or the web-service token unless
        // python_server is an explicit https:// URL (or http:// under debugdeveloper).
        if (tiny_cursive_get_upload_server_url() === null) {
            mtrace('[tiny_cursive] Upload cron skipped: python_server must be an explicitly configured https:// URL.');
            return;
        }

        // Select only the lightweight columns needed to drive the loop. The large
        // content/original_content blobs are loaded per record, just before upload,
        // to avoid materialising up to $batchsize multi-megabyte rows at once.
        $batchsize = 200;
        $sql = "SELECT tcf.id, tcf.userid, tcf.cmid, tcf.filename, tcf.timemodified, tcf.uploaded
                FROM {tiny_cursive_files} tcf
                WHERE tcf.timemodified > tcf.uploaded
                ORDER BY tcf.timemodified ASC";
        $filerecords = $DB->get_records_sql($sql, null, 0, $batchsize);

        $table = 'tiny_cursive_files';
        $transientfailurecount = 0;
        $successcount = 0;
        $permanentfailurecount = 0;

        $contentrecords = [];
        $modules = [];
        if (!empty($filerecords)) {
            // The revision is read together with the content it belongs to.
            $fields = 'id, content, original_content, revision';
            $contentrecords = $DB->get_records_list($table, 'id', array_keys($filerecords), '', $fields);
            $cmids = array_values(array_unique(array_filter(array_column($filerecords, 'cmid'))));
            if ($cmids) {
                $modules = $DB->get_records_list('course_modules', 'id', $cmids, '', 'id');
            }
        }

        foreach ($filerecords as $filerecord) {
            // Load the heavy columns from the pre-fetched batch.
            $filerecord->content = $contentrecords[$filerecord->id]->content ?? null;
            $answer = (string) ($contentrecords[$filerecord->id]->original_content ?? '');

            // Skip records with empty content to prevent json_decode() errors.
            if (empty($filerecord->content)) {
                mtrace("Skipping record {$filerecord->id}: content is empty.");
                continue;
            }

            // Skip records with missing or non-existent course modules (invalid/orphaned or deleted activity).
            if (empty($filerecord->cmid) || !isset($modules[$filerecord->cmid])) {
                mtrace("Skipping record {$filerecord->id}: cmid {$filerecord->cmid} is missing or no longer exists.");
                continue;
            }

            // Each record is marked straight after its own request, and only if nothing was saved to it
            // since it was read. A newer save leaves it waiting, so the next run sends the full text.
            $revision = (int) $contentrecords[$filerecord->id]->revision;
            $status = $this->upload_record($filerecord, $wstoken, $answer);
            if ($status === 'success') {
                helper::mark_capture_uploaded((int) $filerecord->id, $revision, time());
                $successcount++;
            } else if ($status === 'permanent_failure') {
                helper::mark_capture_uploaded((int) $filerecord->id, $revision, (int) $filerecord->timemodified);
                $permanentfailurecount++;
            } else {
                $transientfailurecount++;
            }
        }

        mtrace(
            "[tiny_cursive] Upload cron summary - batch size: {$batchsize}, processed: " . count($filerecords) .
            ", success: {$successcount}, transient failures: {$transientfailurecount}, permanent failures: {$permanentfailurecount}"
        );
    }

    /**
     * Send one capture to the API.
     *
     * @param \stdClass $filerecord Row with its content loaded.
     * @param string $wstoken Web service token.
     * @param string $answer Original submission text.
     * @return string One of: success, transient_failure, permanent_failure
     */
    protected function upload_record(\stdClass $filerecord, string $wstoken, string $answer): string {
        return tiny_cursive_upload_multipart_record($filerecord, $filerecord->filename, $wstoken, $answer);
    }
}
