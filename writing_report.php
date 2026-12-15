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
 * Tiny cursive plugin displaying user writing report.
 *
 * @package tiny_cursive
 * @copyright  CTI <info@cursivetechnology.com>
 * @author kuldeep singh <mca.kuldeep.sekhon@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../../config.php');
use tiny_cursive\constants;
use tiny_cursive\local\report_access;

require_once(__DIR__ . '/locallib.php');
require_once(__DIR__ . '/lib.php');

global $CFG, $DB, $PAGE, $OUTPUT;
require_login(null, false);

if (isguestuser()) {
    redirect($CFG->wwwroot);
}
if (\core\session\manager::is_loggedinas()) {
    redirect(new moodle_url('/user/index.php'));
}

$userid   = optional_param('userid', 0, PARAM_INT);
$courseid = optional_param('courseid', 0, PARAM_INT);
$moduleid = optional_param('moduleid', 0, PARAM_INT);
$orderby  = optional_param('orderby', 'id', PARAM_TEXT);
$page     = optional_param('page', 0, PARAM_INT);

$limit    = 10;

$access = report_access::resolve_course_context($courseid, $moduleid);
$course = $access['course'];

$params   = ['userid' => $userid, 'courseid' => $course->id];
if ($moduleid > 0) {
    $params['moduleid'] = $moduleid;
}

$url     = new moodle_url('/lib/editor/tiny/plugins/cursive/writing_report.php', $params);
$struser = get_string('student_writing_statics', 'tiny_cursive');

$PAGE->navbar->add($course->shortname, new moodle_url('/course/view.php', ['id' => $course->id]));
$PAGE->navbar->add($struser, $url);

$user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0]);
if (!$user) {
    throw new moodle_exception('invaliduser', 'error');
}

$PAGE->requires->js_call_amd(
    'tiny_cursive/cursive_writing_reports',
    'init',
    ["", constants::has_api_key(), get_config('tiny_cursive', 'json_download')]
);

$PAGE->set_context(context_system::instance());
$PAGE->set_url($url);
// A distinct title per report page (2.4.2).
$PAGE->set_title(get_string('report_title_user', 'tiny_cursive', [
    'fullname' => fullname($user),
    'course'   => format_string($course->fullname),
]));
$PAGE->set_heading(get_string('student_writing_statics', 'tiny_cursive'));
$PAGE->set_pagetype('cws'); // CWS: Cursive Writing Statistics.
echo $OUTPUT->header();

$renderer    = $PAGE->get_renderer('tiny_cursive');
$users       = report_access::get_attempts_data($userid, [(int) $course->id], $moduleid, $orderby, $page, $limit);
$userprofile = report_access::get_user_profile_summary($userid, [(int) $course->id]);

echo $renderer->tiny_cursive_user_writing_report($users, $userprofile, $userid, $page, $limit, $url, false);
echo $OUTPUT->footer();
