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
 * @author kuldeep singh <mca.kuldeep.sekhon@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tiny_cursive;

use context_course;
use context_module;
use core\hook\output\before_footer_html_generation;
use core_component;
use core_course\hook\after_form_definition;
use core_course\hook\after_form_submission;
use tiny_cursive\constants;

use function array_key_exists;

/**
 * Tiny cursive plugin hook callback class.
 *
 * @package tiny_cursive
 * @copyright  CTI <info@cursivetechnology.com>
 * @author Brain Station 23 <sales@brainstation-23.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Hook to modify the output before footer HTML is generated.
     *
     * @param before_footer_html_generation $hook
     */
    public static function before_footer_html_generation(before_footer_html_generation $hook) {
        global $PAGE, $COURSE, $USER, $CFG;

        if (empty($COURSE->id) || $COURSE->id == SITEID || during_initial_install()) {
            return;
        }

        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/locallib.php');
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/lib.php');

        $cursivestatus = tiny_cursive_status($COURSE->id);
        $context       = "";

        if (!$cursivestatus) {
            return;
        }

        $cmid = $PAGE?->cm?->id ?? 0;
        if ($cmid) {
            $context = context_module::instance($cmid);
        }
        if ($context && !has_capability('tiny/cursive:writingreport', $context, $USER->id)) {
            return;
        }

        if ($cmid && $PAGE->bodyid === 'page-mod-pdfannotator-view' && isloggedin() && !isguestuser()) {
            // Repair a capture whose browser link call never arrived, before the user's next
            // annotation is appended to it.
            helper::relink_pending_pdfannotator_captures((int) $USER->id, (int) $cmid);
        }

        $context  = $cmid ? context_module::instance($cmid) : context_course::instance($COURSE->id);
        $userrole = constants::is_teacher_admin($context) ? 'teacher_admin' : '';

        $plugins  = core_component::get_plugin_list('local');
        $PAGE->requires->js_call_amd('tiny_cursive/settings', 'init', [constants::show_comments(), $userrole]);
        // PDF capture relinking is required for data integrity and must not depend on the
        // optional student analytics view setting.
        if (
            $PAGE->bodyid === 'page-mod-pdfannotator-view' &&
                $userrole === '' && constants::is_active() &&
                !intval(get_config('tiny_cursive', "STD$COURSE->id$cmid"))
        ) {
            // Use the long-standing init export for compatibility with a stale Moodle JavaScript
            // cache during deployment. The final argument limits the current build to linking only.
            $PAGE->requires->js_call_amd(
                'tiny_cursive/append_pdfannotator',
                'init',
                [0, false, false, $USER->id, false, true],
            );
        }
        if ($PAGE->bodyid === 'page-mod-assign-removesubmissionconfirm') {
            $PAGE->requires->js_call_amd('tiny_cursive/remove_submission', 'init', []);
        }
        // For Student Analytics view.
        if (
            array_key_exists($PAGE->bodyid, constants::STUDENT_VIEW) &&
                $userrole === '' && constants::is_active()
        ) {
            if (intval(get_config('tiny_cursive', "STD$COURSE->id$cmid"))) {
                $PAGE->requires->js_call_amd(
                    "tiny_cursive/" . constants::STUDENT_VIEW[$PAGE->bodyid][0],
                    constants::STUDENT_VIEW[$PAGE->bodyid][1],
                    [constants::confidence_threshold(), constants::has_api_key(), $USER->id],
                );
            }
        }

        if (array_key_exists($PAGE->bodyid, constants::BODY_IDS) && $userrole === 'teacher_admin') {
            if (constants::BODY_IDS[$PAGE->bodyid][1] === "oublog" && !isset($plugins['cursive_oublog'])) {
                return;
            }

            if (constants::is_active()) {
                $PAGE->requires->js_call_amd(
                    "tiny_cursive/" . constants::BODY_IDS[$PAGE->bodyid][0],
                    'init',
                    [constants::confidence_threshold(), constants::show_comments(), constants::has_api_key(), $USER->id],
                );
            }
        }
    }

    /**
     * Hook to modify the form after its definition.
     *
     * @param after_form_definition $hook The hook instance
     */
    public static function after_form_definition(after_form_definition $hook) {
        global $COURSE;

        if (get_config('tiny_cursive', 'disabled')) {
            return;
        }

        $mform = $hook->mform;
        $mform->addElement('header', 'Cursive', get_string('pluginname', 'tiny_cursive'), [], [
            'collapsed' => false,
        ]);
        // Add a static element for the notice above the enable/disable dropdown.
        $noticemsg = s(get_config('tiny_cursive', 'note_text') ?: get_string('cursive_enable_notice', 'tiny_cursive'));
        $defaulturl = 'https://cursivetechnology.com/moodle-integration-how-it-works';
        $noticeurl = clean_param(get_config('tiny_cursive', 'note_url') ?: $defaulturl, PARAM_URL);
        $urltext   = s(get_config('tiny_cursive', 'note_url_text') ?: get_string('cursive_more_info', 'tiny_cursive'));

        $link = \html_writer::link($noticeurl, $urltext, ['target' => '_blank', 'rel' => 'noopener noreferrer']);
        $notice = "{$noticemsg} " . $link;

        $mform->addElement('static', 'cursive_notice', '', $notice);

        $mform->addElement('select', 'cursive_status', get_string('cursive_status', 'tiny_cursive'), [
            '0' => get_string('disabled', 'tiny_cursive'),
            '1' => get_string('enabled', 'tiny_cursive'),
        ]);

        $default = get_config('tiny_cursive', "cursive-$COURSE->id");
        if ($default === false) {
            $default = get_config('tiny_cursive', 'disabledall') === '0' ? '1' : '0';
        }
        $mform->setDefault('cursive_status', $default);
    }

    /**
     * Hook to handle form submission after it is processed.
     *
     * @param after_form_submission $hook The hook instance containing the form submission data
     */
    public static function after_form_submission(after_form_submission $hook) {
        $data = $hook->get_data();
        if (!isset($data->cursive_status) || empty($data->id)) {
            return;
        }

        set_config("cursive-{$data->id}", $data->cursive_status, 'tiny_cursive');
    }
}
