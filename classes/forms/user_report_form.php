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
        // Start dropdowns of course, quiz and user email search field in mform.
        global $PAGE;
        $mform = &$this->_form;
        $attributes = ['style' => 'width: 90%;'];
        $courseid = $this->_customdata['courseid'];
        $users = self::get_user($courseid);
        $userid = $this->_customdata['userid'] ?? 0;
        $modules = self::get_modules($courseid);
        $options = ['multiple' => false, 'includefrontpage' => false];
        $module = $this->_customdata['moduleid'] ?? 0;
        $orderby = $this->_customdata['orderby'] ?? 'id';

        if ($module) {
            $options['modid'] = $module;
        }

        $courses = [];
        $courselist = get_courses();

        foreach ($courselist as $course) {
            if ($course->id == SITEID) {
                continue;
            }

            $courses[$course->id] = format_string($course->fullname);
        }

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
        $mform->setType('userid', PARAM_TEXT);

        if ($userid) {
            $mform->setDefault('userid', $userid);
        }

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

        if (!is_siteadmin()) {
            $PAGE->requires->js_call_amd('tiny_cursive/user_report_addition', 'init', []);
        }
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
            if (!empty($mform->_submitValues['userid'])) {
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
     * Tiny cursive plugin get all users.
     *
     * @param integer $courseid
     * @return array
     */
    public static function get_user($courseid) {

        $udetail = [];

        $udetail[0] = get_string('alluser', 'tiny_cursive');

        if (!empty($courseid)) {
            // Use get_enrolled_users() function instead of raw SQL for better maintainability and security.
            $users = get_enrolled_users(context_course::instance($courseid), '', 0, 'u.*', null, 0, 0, true);
            foreach ($users as $user) {
                $udetail[$user->id] = fullname($user);
            }
        }

        return $udetail;
    }
}
