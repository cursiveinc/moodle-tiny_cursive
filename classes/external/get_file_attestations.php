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

namespace tiny_cursive\external;

use context_module;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use tiny_cursive\local\attestation\manager;
use tiny_cursive\local\report_access;

/**
 * Lists the Cursive attestations read from the files users uploaded to an assignment.
 *
 * @package    tiny_cursive
 * @copyright  2026 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_file_attestations extends external_api {
    /**
     * Parameters definition.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the assignment'),
            'userids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'User id'),
                'Users to list; empty for every user in the activity',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * List the attestations.
     *
     * Graders (tiny/cursive:view) may ask about anyone; a user may ask about themself.
     *
     * @param int $cmid
     * @param int[] $userids
     * @return array
     */
    public static function execute(int $cmid, array $userids = []): array {
        global $USER;

        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'userids' => $userids]);
        $context = context_module::instance($params['cmid']);
        self::validate_context($context);

        $userids = array_values(array_unique(array_map('intval', $params['userids'])));
        $canviewall = has_capability('tiny/cursive:view', $context);
        $own = count($userids) === 1 && $userids[0] === (int) $USER->id;
        if ($own && !$canviewall) {
            require_capability('tiny/cursive:writingreport', $context);
        } else {
            require_capability('tiny/cursive:view', $context);
        }

        $records = $userids
            ? manager::get_for_users($params['cmid'], $userids, $canviewall)
            : manager::get_for_cm($params['cmid']);
        // Separate groups apply here as they do on the reports.
        $cache = [];
        $records = array_filter($records, static function (\stdClass $record) use (&$cache): bool {
            return report_access::can_view_attempt_record(
                (int) $record->courseid,
                (int) $record->cmid,
                (int) $record->userid,
                $cache
            );
        });
        return array_map([manager::class, 'to_external'], array_values($records));
    }

    /**
     * Return value definition.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Row id'),
            'userid' => new external_value(PARAM_INT, 'User who uploaded the file'),
            'filename' => new external_value(PARAM_FILE, 'Name of the uploaded file'),
            'attestationid' => new external_value(PARAM_ALPHANUMEXT, 'Attestation id on the verification site'),
            'verifyurl' => new external_value(PARAM_URL, 'Verification page link read from the file'),
            'sharemode' => new external_value(PARAM_ALPHA, 'public or secure'),
            'status' => new external_value(PARAM_ALPHA, 'Lookup status key'),
            'statustext' => new external_value(PARAM_TEXT, 'Lookup status, for display'),
            'kid' => new external_value(PARAM_ALPHANUM, 'Signing key fingerprint, when known'),
            'keystatus' => new external_value(PARAM_ALPHA, 'How the key relates to other uploads: first, same, new or shared'),
            'keynote' => new external_value(PARAM_TEXT, 'The key relation in words, for display'),
            'keyuploads' => new external_value(PARAM_INT, 'Other documents of this user signed by the same key'),
            'otherkeys' => new external_value(PARAM_INT, 'Other keys this user has uploaded documents signed by'),
            'sharedaccounts' => new external_value(PARAM_INT, 'Other users who uploaded documents signed by this key'),
            'doctitle' => new external_value(PARAM_TEXT, 'Document title the verification site reported, when known'),
            'signaturevalid' => new external_value(PARAM_BOOL, 'Whether the verification site confirmed the signature'),
            'authorshipverified' => new external_value(PARAM_BOOL, 'Whether TypeID checks passed for the document'),
            'effortpercent' => new external_value(PARAM_INT, 'Effort ratio in percent, when known'),
            'activetypingseconds' => new external_value(PARAM_INT, 'Active writing time in seconds, when known'),
            'timewriting' => new external_value(PARAM_TEXT, 'Active writing time, formatted, when known'),
            'wpm' => new external_value(PARAM_INT, 'Writing speed in words per minute, when known'),
            'totalwords' => new external_value(PARAM_INT, 'Typed words, when known'),
            'typedverifiedpct' => new external_value(PARAM_INT, 'Share of the document typed and verified, when known'),
            'hasmetrics' => new external_value(PARAM_BOOL, 'Whether any composition metric is known'),
            'metricsummary' => new external_value(PARAM_TEXT, 'The metrics on one line, for display, when known'),
            'timecreated' => new external_value(PARAM_INT, 'When the file was first read'),
        ]));
    }
}
