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
 * Tiny cursive plugin csv export.
 *
 * @package tiny_cursive
 * @copyright  CTI <info@cursivetechnology.com>
 * @author kuldeep singh <mca.kuldeep.sekhon@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../../config.php');

use tiny_cursive\local\report_access;

require_once($CFG->libdir . "/csvlib.class.php");
require_once(__DIR__ . '/locallib.php');
require_once(__DIR__ . '/lib.php');

require_login();
require_sesskey();

global $CFG, $DB;

$courseid = optional_param('courseid', 0, PARAM_INT);
$userid   = optional_param('userid', 0, PARAM_INT);
$moduleid = optional_param('moduleid', 0, PARAM_INT);

$rows = report_access::get_csv_export_rows($courseid, $moduleid, $userid);

$headers = [
    get_string('fullname', 'tiny_cursive'),
    get_string('email', 'tiny_cursive'),
    get_string('courseid', 'tiny_cursive'),
    get_string('total_time_seconds', 'tiny_cursive'),
    get_string('key_count', 'tiny_cursive'),
    get_string('keys_per_minute', 'tiny_cursive'),
    get_string('character_count', 'tiny_cursive'),
    get_string('characters_per_minute', 'tiny_cursive'),
    get_string('word_count', 'tiny_cursive'),
    get_string('words_per_minute', 'tiny_cursive'),
    get_string('backspace_percent', 'tiny_cursive'),
    get_string('score', 'tiny_cursive'),
    get_string('copybehavior', 'tiny_cursive'),
    get_string('effort_ratio', 'tiny_cursive'),
    get_string('module_name', 'tiny_cursive'),
    get_string('report_source', 'tiny_cursive'),
];

$exportcsv = new csv_export_writer('comma');
$exportcsv->set_filename(get_string('wractivityreport', 'tiny_cursive'));
$exportcsv->add_data($headers); // Add Header Row.

foreach ($rows as $userrow) {
    $exportcsv->add_data($userrow);
}

$eventcontext = $moduleid > 0 ? context_module::instance($moduleid) : context_course::instance($courseid);
\tiny_cursive\event\report_exported::create_for_export(
    $eventcontext,
    $courseid,
    $moduleid,
    $userid,
    count($rows)
)->trigger();

$exportcsv->download_file();
