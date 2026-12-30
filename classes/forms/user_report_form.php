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
 * Tiny cursive plugin.
 *
 * @package tiny_cursive
 * @copyright  CTI <info@cursivetechnology.com>
 * @author eLearningstack
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tiny_cursive\forms;

use context_course;
use moodleform;
use tiny_cursive\constants;
use tiny_cursive\local\report_access;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Tiny cursive plugin.
 *
 * @package tiny_cursive
 * @copyright  CTI <info@cursivetechnology.com>
 * @author eLearningstack
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class user_report_form extends moodleform {
    /**
     * Tiny cursive plugin user report form.
     */
    public function definition() {
        $mform = &$this->_form;
        $attributes = ['style' => 'width: 90%;'];
        $courseid = (int) ($this->_customdata['courseid'] ?? 0);
        $userid = (int) ($this->_customdata['userid'] ?? 0);
        $users = self::get_user($courseid, 200, $userid);
        $modules = self::get_modules($courseid);
        $module = $this->_customdata['moduleid'] ?? 0;
        $orderby = $this->_customdata['orderby'] ?? 'id';

        $courses = self::get_courses_for_viewer($courseid);

        $mform->addElement(
            'select',
            'courseid',
            get_string('coursename', 'tiny_cursive'),
            $courses,
            $attributes
        );

        $mform->setType('courseid', PARAM_INT);

        if ($courseid) {
            $mform->setDefault('courseid', $courseid);
        }

        $mform->addRule('courseid', null, 'required', null, 'client');
        $mform->addElement('select', 'moduleid', get_string('module_name', 'tiny_cursive'), $modules, $attributes);
        $mform->setType('moduleid', PARAM_TEXT);

        if ($module) {
            $mform->setDefault('moduleid', $module);
        }

        $mform->addElement('select', 'userid', get_string('userename', 'tiny_cursive'), $users, $attributes);
        $mform->setType('userid', PARAM_INT);
        $mform->setDefault('userid', $userid);

        $options = [
            'id'    => get_string('uid', 'tiny_cursive'),
            'name'  => get_string('name', "tiny_cursive"),
            'email' => get_string('email', 'tiny_cursive'),
            'date'  => get_string('date', 'tiny_cursive'),
        ];
        $mform->addElement('select', 'orderby', get_string('orderby', 'tiny_cursive'), $options, $attributes);
        $mform->setType('orderby', PARAM_TEXT);

        if ($orderby) {
            $mform->setDefault('orderby', $orderby);
        }

        $reseturl = new \moodle_url('/lib/editor/tiny/plugins/cursive/tiny_cursive_report.php', [
            'courseid' => $courseid,
        ]);
        $buttonarray = [
            $mform->createElement('submit', 'submitbutton', get_string('submit')),
            $mform->createElement(
                'static',
                'resetbutton',
                '',
                \html_writer::link($reseturl, get_string('reset'), ['class' => 'btn btn-secondary'])
            ),
        ];
        $mform->addGroup($buttonarray, 'buttonar', '', [' '], false);
        $mform->closeHeaderBefore('buttonar');
    }

    /**
     * Tiny cursive plugin user report form data.
     *
     * @return object
     */
    public function get_data() {
        $data = parent::get_data();
        if (!empty($data)) {
            $mform = &$this->_form;
            // Add the parameters properly sanitized to the $data object.
            if (!empty($mform->_submitValues['courseid'])) {
                $data->courseid = clean_param($mform->_submitValues['courseid'], PARAM_INT);
            }
            if (isset($mform->_submitValues['userid'])) {
                $data->userid = clean_param($mform->_submitValues['userid'], PARAM_INT);
            }
            if (!empty($mform->_submitValues['moduleid'])) {
                $data->moduleid = clean_param($mform->_submitValues['moduleid'], PARAM_ALPHANUMEXT);
            }
            if (!empty($mform->_submitValues['orderby'])) {
                $data->orderby = clean_param($mform->_submitValues['orderby'], PARAM_ALPHA);
            }
        }
        return $data;
    }

    /**
     * Tiny cursive plugin get all modules.
     *
     * @param integer $courseid
     * @return array
     */
    public static function get_modules($courseid) {
        // Default option: All modules.
        $mdetail = [0 => get_string('allmodule', 'tiny_cursive')];

        if (!$courseid) {
            return $mdetail;
        }

        $configs = array_filter(
            (array) get_config('tiny_cursive'),
            fn($key) => str_starts_with($key, 'CUR'),
            ARRAY_FILTER_USE_KEY
        );

        $modinfo = get_fast_modinfo($courseid);
        $cms = $modinfo->get_cms();

        foreach ($cms as $cm) {
            if (!in_array($cm->modname, constants::NAMES, true)) {
                continue;
            }

            $key = "CUR{$courseid}{$cm->id}";
            if (isset($configs[$key]) && !(int)$configs[$key]) {
                continue;
            }
            // Add module name.
            $mdetail[$cm->id] = $cm->name ?: $cm->modname;
        }

        return $mdetail;
    }

    /**
     * Return a bounded, formatted list of courses the current user may view in reports.
     *
     * Site admins receive up to $limit non-site courses (only id and fullname queried);
     * other users receive only courses where they hold tiny/cursive:view.
     *
     * @param int $selectedcourseid Currently active course ID to ensure it stays present.
     * @param int $limit Maximum number of courses to load (0 for unlimited).
     * @return array<int, string> Map of courseid => formatted fullname.
     */
    public static function get_courses_for_viewer(int $selectedcourseid = 0, int $limit = 200): array {
        global $DB;

        $records = [];
        if (is_siteadmin()) {
            $records = $DB->get_records_select(
                'course',
                'id <> :siteid',
                ['siteid' => SITEID],
                'fullname ASC',
                'id, fullname',
                0,
                $limit
            );
        } else {
            $courseids = report_access::get_viewable_course_ids_for_user();
            if ($selectedcourseid > 0 && $selectedcourseid !== (int) SITEID && !in_array($selectedcourseid, $courseids, true)) {
                array_unshift($courseids, $selectedcourseid);
            }
            if ($limit > 0 && count($courseids) > $limit) {
                $courseids = array_slice($courseids, 0, $limit);
                if ($selectedcourseid > 0 && $selectedcourseid !== (int) SITEID && !in_array($selectedcourseid, $courseids, true)) {
                    $courseids[count($courseids) - 1] = $selectedcourseid;
                }
            }
            if (!empty($courseids)) {
                $records = $DB->get_records_list('course', 'id', $courseids, 'fullname ASC', 'id, fullname');
            }
        }

        if ($selectedcourseid > 0 && $selectedcourseid !== (int) SITEID && !isset($records[$selectedcourseid])) {
            $selected = $DB->get_record('course', ['id' => $selectedcourseid], 'id, fullname');
            if ($selected) {
                $records[$selectedcourseid] = $selected;
            }
        }

        $courses = [];
        foreach ($records as $course) {
            if ((int) $course->id === (int) SITEID) {
                continue;
            }
            $context = context_course::instance((int) $course->id);
            $courses[(int) $course->id] = format_string($course->fullname, true, ['context' => $context]);
        }

        return $courses;
    }

    /**
     * Tiny cursive plugin get enrolled users for a course.
     *
     * Selects only the name fields needed for display and bounds the result set.
     *
     * @param int $courseid Course ID.
     * @param int $limit Maximum number of enrolled users to return (0 for unlimited).
     * @param int $selecteduserid Selected user ID to ensure inclusion even if beyond $limit.
     * @return array<int, string>
     */
    public static function get_user($courseid, int $limit = 200, int $selecteduserid = 0) {
        global $DB;

        $udetail = [0 => get_string('alluser', 'tiny_cursive')];
        $cid = (int) $courseid;
        if ($cid <= 0 || $cid === (int) SITEID) {
            return $udetail;
        }

        $context = context_course::instance($cid);
        [$enrolledsql, $params] = get_enrolled_sql($context, '', 0, true);
        $namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;

        $sql = "SELECT u.id, {$namefields}
                  FROM {user} u
                  JOIN ({$enrolledsql}) eu ON eu.id = u.id
              ORDER BY u.lastname ASC, u.firstname ASC";

        $users = $DB->get_records_sql($sql, $params, 0, $limit);
        foreach ($users as $user) {
            $udetail[(int) $user->id] = fullname($user);
        }

        if ($selecteduserid > 0 && !isset($udetail[$selecteduserid])) {
            $selectedparams = $params + ['selecteduserid' => $selecteduserid];
            $selectedsql = "SELECT u.id, {$namefields}
                              FROM {user} u
                              JOIN ({$enrolledsql}) eu ON eu.id = u.id
                             WHERE u.id = :selecteduserid";
            $selecteduser = $DB->get_record_sql($selectedsql, $selectedparams);
            if ($selecteduser) {
                $udetail[(int) $selecteduser->id] = fullname($selecteduser);
            }
        }

        return $udetail;
    }
}
