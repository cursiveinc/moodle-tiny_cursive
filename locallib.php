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
 * Plugin functions for the tiny_cursive plugin.
 *
 * @package   tiny_cursive
 * @copyright 2024, CTI <info@cursivetechnology.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die(); // phpcs:ignore moodle.Files.MoodleInternal.MoodleInternalNotNeeded

use core_external\util;
use tiny_cursive\constants;
/**
 * Get user attempts data from the database
 *
 * @param int $userid The user ID to get attempts for
 * @param int $courseid The course ID to filter by
 * @param int|null $moduleid The module ID to filter by
 * @param string $orderby Field to order results by (id, name, email, date)
 * @param int $page Page number for pagination
 * @param int $limit Number of records per page
 * @return array Array containing total count and data records
 * @throws dml_exception
 */
function tiny_cursive_get_user_attempts_data(
    $userid,
    $courseid,
    $moduleid,
    $orderby = 'id',
    $page = 0,
    $limit = 10
) {
    global $DB;
    $allowedcolumns = ['id', 'name', 'email', 'date'];

    if (!in_array($orderby, $allowedcolumns, true)) {
        $orderby = 'id';
    }

    $params = [];

    $sql = "SELECT uf.id AS fileid, uf.uploaded, u.id AS usrid, uw.id AS uniqueid, uf.questionid,
                   u.firstname, u.lastname, u.email, uf.courseid,
                   u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename,
                   uf.id AS attemptid, uf.timemodified, uf.cmid AS cmid,
                   uf.filename, uw.total_time_seconds AS total_time_seconds,
                   uw.key_count AS key_count, uw.keys_per_minute AS keys_per_minute,
                   uw.character_count AS character_count,
                   uw.characters_per_minute AS characters_per_minute,
                   uw.word_count AS word_count, uw.words_per_minute AS words_per_minute,
                   uw.backspace_percent AS backspace_percent, uw.score AS score,
                   uw.copy_behavior AS copy_behavior, wd.meta as effort,
                   uw.user_agent
              FROM {tiny_cursive_files} uf
              JOIN {user} u ON uf.userid = u.id
              JOIN {course} c ON c.id = uf.courseid AND c.visible = 1
              JOIN {course_modules} cm ON cm.id = uf.cmid AND cm.course = uf.courseid AND cm.deletioninprogress = 0
         LEFT JOIN {tiny_cursive_user_writing} uw ON uw.file_id = uf.id
         LEFT JOIN {tiny_cursive_writing_diff} wd ON wd.file_id = uf.id
             WHERE uf.userid <> :userid1";

    $params['userid1'] = guest_user()->id;

    if ($userid != 0) {
        $sql .= " AND uf.userid = :userid2";
        $params['userid2'] = $userid;
    }

    if ($courseid != 0) {
        $sql .= " AND uf.courseid = :courseid";
        $params['courseid'] = $courseid;
    }

    if ($moduleid != 0) {
        $sql .= " AND uf.cmid = :cmid";
        $params['cmid'] = $moduleid;
    }

    $sql .= " GROUP BY uf.id, u.id, uw.id, u.firstname, u.lastname, u.email,
                       uf.courseid, uf.timemodified, uf.cmid, uf.filename,
                       uw.total_time_seconds, uw.key_count, uw.keys_per_minute,
                       uw.character_count, uw.characters_per_minute, uw.word_count,
                       uw.words_per_minute, uw.backspace_percent, uw.score, uw.copy_behavior, wd.meta ";

    switch ($orderby) {
        case 'name':
            $sql .= 'ORDER BY u.firstname ASC';
            break;
        case 'email':
            $sql .= 'ORDER BY u.email ASC';
            break;
        case 'date':
            $sql .= 'ORDER BY uf.timemodified ASC';
            break;
        default:
            $sql .= 'ORDER BY u.id ASC';
            break;
    }

    $countsql = "SELECT COUNT(*)
                        FROM ($sql) subquery";
    $totalcount = $DB->count_records_sql($countsql, $params);

    if ($limit) {
        $sql .= " LIMIT " . $limit;
        if ($page) {
            $offset = $page * $limit;
            $sql .= " OFFSET " . $offset;
        }
    }
    try {
        $res = $DB->get_records_sql($sql, $params);
    } catch (moodle_exception $e) {
        throw new moodle_exception('dmlreadexception', 'error', '', null, $e->getMessage());
    }

    return ['count' => $totalcount, 'data' => $res];
}

/**
 * Get user writing data from the database with pagination
 *
 * @param int $userid The user ID to get writing data for (0 for all users)
 * @param int $courseid The course ID to filter by (0 for all courses)
 * @param int $moduleid The module ID to filter by (0 for all modules)
 * @param string $orderby Field to order results by (id, name, email, date)
 * @param string $order Sort order (ASC or DESC)
 * @param int $perpage Number of records to skip (for pagination)
 * @param int $limit Maximum number of records to return
 * @return array Array containing total count and data records
 * @throws dml_exception
 */
function tiny_cursive_get_user_writing_data(
    $userid = 0,
    $courseid = 0,
    $moduleid = 0,
    $orderby = 'id',
    $order = 'ASC',
    $perpage = '',
    $limit = ''
) {
    global $DB;

    $params = [];
    $select = "SELECT uf.id AS fileid, u.id AS usrid, uw.id AS uniqueid,
                      u.firstname, u.email, uf.courseid, uf.resourceid AS attemptid, uf.timemodified,
                      uf.cmid AS cmid, uf.filename,
                      uw.total_time_seconds AS total_time_seconds,
                      uw.key_count AS key_count,
                      uw.keys_per_minute AS keys_per_minute,
                      uw.character_count AS character_count,
                      uw.characters_per_minute AS characters_per_minute,
                      uw.word_count AS word_count,
                      uw.words_per_minute AS words_per_minute,
                      uw.backspace_percent AS backspace_percent,
                      uw.score AS score,
                      uw.copy_behavior AS copy_behavior,
                      uw.user_agent
                FROM {tiny_cursive_files} uf
                JOIN {user} u ON uf.userid = u.id
           LEFT JOIN {tiny_cursive_user_writing} uw ON uw.file_id = uf.id
               WHERE uf.userid != ?";

    $params[] = guest_user()->id; // Exclude user ID 1.

    if ($userid != 0) {
        $select .= " AND uf.userid = ?";
        $params[] = $userid;
    }
    if ($courseid != 0) {
        $select .= " AND uf.courseid = ?";
        $params[] = $courseid;
    }
    if ($moduleid != 0) {
        $select .= " AND uf.cmid = ?";
        $params[] = $moduleid;
    }

    $select .= " ORDER BY ? ?";
    $params[] =
        $orderby === 'id' ? 'u.id' : ($orderby === 'name' ? 'u.firstname' : ($orderby === 'email' ? 'u.email' : 'uf.timemodified'));
    $params[] = $order;

    $totalcount = 0;
    if ($limit) {
        $getdetailcount = $DB->get_records_sql($select, $params);
        $totalcount = count($getdetailcount);
        $select .= " LIMIT ?, ?";
        $params[] = $perpage;
        $params[] = $limit;
    }

    $res = $DB->get_records_sql($select, $params);
    $resncount = ['count' => $totalcount, 'data' => $res];

    return $resncount;
}

/**
 * Get user profile data including total time and word count
 *
 * @param int $userid The ID of the user to get profile data for
 * @param int $courseid Optional course ID to filter results (0 for all courses)
 * @return false|mixed Returns false on failure or object with total_time and word_count on success
 * @throws dml_exception
 */
function tiny_cursive_get_user_profile_data($userid, $courseid = 0) {
    global $DB;
    $attempts = [];
    $attempts = "SELECT sum(uw.total_time_seconds) AS total_time,sum(uw.word_count) AS word_count
                   FROM {tiny_cursive_user_writing} uw
                   JOIN {tiny_cursive_files} uf
                        ON uw.file_id = uf.id
                  WHERE uf.userid = :userid";
    if ($courseid != 0) {
        $attempts .= "  AND uf.courseid = :courseid";
    }
    $res = $DB->get_record_sql($attempts, ['userid' => $userid, 'courseid' => $courseid]);
    return $res;
}

/**
 * Get user submissions data including writing metrics and file information
 *
 * @param int $userid The user ID to get submissions for
 * @param string $modulename The name of the module
 * @param int $cmid The course module ID
 * @param int $courseid Optional course ID to filter results (0 for all courses)
 * @param int $oublogpostid Optional blog post ID to filter results (0 for all posts)
 * @return array[] Array containing submission data and file information
 * @throws dml_exception
 */
function tiny_cursive_get_user_submissions_data($userid, $modulename, $cmid, $courseid = 0, $oublogpostid = 0) {
    global $CFG, $DB;
    require_once($CFG->dirroot . "/lib/editor/tiny/plugins/cursive/lib.php");

    $cm = get_coursemodule_from_id($modulename, $cmid);
    $sql = "SELECT uw.total_time_seconds, uw.word_count, uw.words_per_minute, uw.user_agent,
                   uw.backspace_percent, uw.score, uw.copy_behavior, uf.resourceid,
                   uf.modulename, uf.userid, uw.file_id, uf.filename, uf.uploaded, uf.courseid,
                   diff.meta AS effort_ratio
              FROM {tiny_cursive_user_writing} uw
              JOIN {tiny_cursive_files} uf ON uw.file_id = uf.id
         LEFT JOIN {tiny_cursive_writing_diff} diff ON uw.file_id = diff.file_id
             WHERE uf.userid = :userid
                   AND uf.cmid = :cmid
                   AND uf.modulename = :modulename
                   AND uf.courseid = :courseid";

    // Array to hold SQL parameters.
    $params = [
        'userid' => $userid,
        'cmid' => $cmid,
        'modulename' => $modulename,
        'courseid' => $cm->course,
    ];

    if ($oublogpostid != 0) {
        $sql .= " AND uf.resourceid = :oublogid";
        $params['oublogid'] = $oublogpostid;
    }

    // Execute the SQL query using Moodle's database abstraction layer.
    $data = $DB->get_record_sql($sql, $params) ?: new stdClass();

    if (isset($data->effort_ratio)) {
        $data->effort_ratio = intval(floatval($data->effort_ratio) * 100);
    }
    $data = (array) $data;
    if (!isset($data['filename'])) {
        $params = [
            'userid' => $userid,
            'cmid' => $cmid,
            'modulename' => $modulename,
            'courseid' => $cm->course,
        ];
        $sql = 'SELECT id as fileid, userid, filename, content
                  FROM {tiny_cursive_files}
                 WHERE userid = :userid
                       AND cmid = :cmid
                       AND modulename = :modulename
                       AND courseid = :courseid';

        if ($oublogpostid != 0) {
            $sql .= " AND resourceid = :oublogid";
            $params['oublogid'] = $oublogpostid;
        }

        $filename = $DB->get_record_sql($sql, $params);

        if ($filename) {
            $data['filename'] = $filename->filename;
            $data['file_id'] = $filename->fileid ?? '';
            $data['resubmit'] = constants::is_resubmitable($data, $data['file_id']);
            $data['cmid'] = $params['cmid'];
        }
    }

    if (isset($data['filename']) && $data['filename']) {
        $sql = 'SELECT id as fileid
                  FROM {tiny_cursive_files}
                 WHERE userid = :userid ORDER BY id ASC LIMIT 1';

        $ffile = $DB->get_record_sql($sql, ['userid' => $userid]);
        $ffile = (array)$ffile;
        if ($ffile['fileid'] == $data['file_id']) {
            $data['first_file'] = 1;
        } else {
            $data['first_file'] = 0;
        }
    }

    // Attestations read from the PDFs this user uploaded, shown in the analytics modal.
    $canviewall = has_capability('tiny/cursive:view', context_module::instance((int) $cmid));
    $data['attestations'] = \tiny_cursive\local\attestation\manager::for_payload((int) $cmid, (int) $userid, $canviewall);
    $data['hasattestations'] = !empty($data['attestations']);
    $data = \tiny_cursive\local\attestation\manager::apply_to_payload($data);

    $response = [
        'res' => $data,
    ];
    return $response;
}

/**
 * Get course module ID for a given course
 *
 * @param int $courseid The ID of the course to get the module ID for
 * @return int The course module ID, or 0 if not found
 * @throws dml_exception
 */
function tiny_cursive_get_cmid($courseid) {
    global $DB;

    $cm = $DB->get_record(
        'course_modules',
        ['course' => $courseid, 'deletioninprogress' => 0],
        'id',
        IGNORE_MULTIPLE
    );
    $cmid = isset($cm->id) ? $cm->id : 0;

    return $cmid;
}

/**
 * Create a token for a given user
 *
 * @package tiny_cursive
 * @return string The created token
 */
function tiny_cursive_create_token_for_user() {
    global $DB, $USER;
    $token = '';
    $serviceshortname = 'cursive_json_service'; // Replace with your service shortname.
    $service = $DB->get_record('external_services', ['shortname' => $serviceshortname]);
    if ($USER->id && is_siteadmin() && $service) {
        $admin = get_admin();
        $token = util::generate_token(EXTERNAL_TOKEN_PERMANENT, $service, $admin->id, context_system::instance());
    }
    return $token;
}

/**
 * Renders a cummulative CSV download button for the user report page.
 *
 * @param int $courseid The course ID to filter results
 * @param int $moduleid The module ID to filter results
 * @param int $userid The user ID to filter results
 * @return string HTML string representing the rendered table
 */
function tiny_cursive_render_download_button($courseid, $moduleid, $userid) {
    global $OUTPUT;
    // Prepare the URL for the link.
    $url = new moodle_url('/lib/editor/tiny/plugins/cursive/csvexport.php', [
        'sesskey' => sesskey(),
        'courseid' => $courseid,
        'moduleid' => $moduleid,
        'userid' => $userid,
    ]);
    // Prepare the link text.
    $linktext  = get_string('download_csv', 'tiny_cursive');
    // Decorative icon: the link text already says "Download".
    $dwnldicon = $OUTPUT->pix_icon(
        'download',
        '',
        'tiny_cursive',
        ['class' => 'tiny_cursive-analytics-bar-icon']
    );

    // A plain link in the same tab: the file downloads, so there is no new window to warn about.
    $attributes = [
        'id' => 'export',
        'class' => 'btn btn-sm btn-primary',
    ];
    // Generate the link using html_writer::link.
    return html_writer::link($url, $dwnldicon . $linktext, $attributes);
}


/**
 * Renders the X-axis / Y-axis selector controls above the scatter chart.
 *
 * All visible text comes from lang strings so the UI is fully translatable.
 * The returned HTML is pure structure; behaviour is handled by the AMD module
 * tiny_cursive/scatter_chart.
 *
 * @param  string $xaxis  Currently selected X-axis key ('time'|'effort'|'words').
 * @param  string $yaxis  Currently selected Y-axis key ('time'|'effort'|'words').
 * @return string         HTML string ready for echo / html_writer composition.
 */
function tiny_cursive_render_axis_selector(string $xaxis, string $yaxis): string {

    // Axis choices: value => lang string key.
    $axischoices = [
        'time'   => 'axis_time',
        'effort' => 'axis_effort',
        'words'  => 'axis_words',
    ];

    // Build <option> lists for each select.
    $xoptions = '';
    $yoptions = '';
    foreach ($axischoices as $value => $stringkey) {
        $label = get_string($stringkey, 'tiny_cursive');

        $xattrs = ['value' => $value];
        if ($value === $xaxis) {
            $xattrs['selected'] = 'selected';
        }
        if ($value === $yaxis) {
            $xattrs['disabled'] = 'disabled';
        }
        $xoptions .= html_writer::tag('option', $label, $xattrs);

        $yattrs = ['value' => $value];
        if ($value === $yaxis) {
            $yattrs['selected'] = 'selected';
        }
        if ($value === $xaxis) {
            $yattrs['disabled'] = 'disabled';
        }
        $yoptions .= html_writer::tag('option', $label, $yattrs);
    }

    $xselect = html_writer::tag('select', $xoptions, [
        'id'    => 'cursive-xaxis',
        'name'  => 'xaxis',
        'class' => 'custom-select custom-select-sm',
    ]);

    $yselect = html_writer::tag('select', $yoptions, [
        'id'    => 'cursive-yaxis',
        'name'  => 'yaxis',
        'class' => 'custom-select custom-select-sm',
    ]);

    $xlabel = html_writer::tag('label', get_string('xaxis', 'tiny_cursive'), [
        'for'   => 'cursive-xaxis',
        'class' => 'tiny_cursive-me-1 mb-0 font-weight-semibold text-nowrap',
    ]);

    $ylabel = html_writer::tag('label', get_string('yaxis', 'tiny_cursive'), [
        'for'   => 'cursive-yaxis',
        'class' => 'tiny_cursive-ms-3 tiny_cursive-me-1 mb-0 font-weight-semibold text-nowrap',
    ]);

    $submitbtn = html_writer::tag('button', get_string('submit'), [
        'id'    => 'cursive-axis-submit',
        'type'  => 'button',
        'class' => 'btn btn-primary btn-sm tiny_cursive-ms-3',
    ]);

    return html_writer::div(
        $xlabel . $xselect . $ylabel . $yselect . $submitbtn,
        'd-flex align-items-center mb-2 border rounded p-3 mb-3',
        ['id' => 'cursive-axis-controls']
    );
}

/**
 * Renders the X-axis / Y-axis selector controls for the scatter chart (version 2).
 *
 * This version returns only the inner control elements without a wrapping div,
 * allowing the calling page to apply its own container styling. All visible text
 * comes from lang strings so the UI is fully translatable.
 *
 * @param  string $xaxis  Currently selected X-axis key ('time'|'effort'|'words').
 * @param  string $yaxis  Currently selected Y-axis key ('time'|'effort'|'words').
 * @return string         HTML string containing axis selector controls ready for composition.
 */
function tiny_cursive_render_axis_selector_v2(string $xaxis, string $yaxis): string {

    // Axis choices: value => lang string key.
    $axischoices = [
        'time'   => 'axis_time',
        'effort' => 'axis_effort',
        'words'  => 'axis_words',
    ];

    // Build <option> lists for each select with mutual-exclusion disabled states.
    $xoptions = '';
    $yoptions = '';
    foreach ($axischoices as $value => $stringkey) {
        $label = get_string($stringkey, 'tiny_cursive');

        $xattrs = ['value' => $value];
        if ($value === $xaxis) {
            $xattrs['selected'] = 'selected';
        }
        if ($value === $yaxis) {
            $xattrs['disabled'] = 'disabled';
        }
        $xoptions .= html_writer::tag('option', $label, $xattrs);

        $yattrs = ['value' => $value];
        if ($value === $yaxis) {
            $yattrs['selected'] = 'selected';
        }
        if ($value === $xaxis) {
            $yattrs['disabled'] = 'disabled';
        }
        $yoptions .= html_writer::tag('option', $label, $yattrs);
    }

    $xselect = html_writer::tag('select', $xoptions, [
        'id'    => 'cursive-xaxis',
        'name'  => 'xaxis',
        'class' => 'form-control form-control-sm cursive-axis-select',
    ]);

    $yselect = html_writer::tag('select', $yoptions, [
        'id'    => 'cursive-yaxis',
        'name'  => 'yaxis',
        'class' => 'form-control form-control-sm cursive-axis-select',
    ]);

    $xlabel = html_writer::tag('label', get_string('xaxis', 'tiny_cursive'), [
        'for'   => 'cursive-xaxis',
        'class' => 'mb-0',
    ]);

    $ylabel = html_writer::tag('label', get_string('yaxis', 'tiny_cursive'), [
        'for'   => 'cursive-yaxis',
        'class' => 'mb-0',
    ]);

    $xgroup = html_writer::div($xlabel . $xselect, 'cursive-axis-group');
    $ygroup = html_writer::div($ylabel . $yselect, 'cursive-axis-group');

    $submitbtn = html_writer::tag('button', get_string('submit'), [
        'id'    => 'cursive-axis-submit',
        'type'  => 'button',
        'class' => 'btn btn-primary btn-axis-submit',
    ]);

    // Return the inner content only; the wrapping .cursive-axis-bar div
    // is applied by the calling page so the header flex layout works correctly.
    return $xgroup . $ygroup . $submitbtn;
}
