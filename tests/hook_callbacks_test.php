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

declare(strict_types=1);

namespace tiny_cursive;

use advanced_testcase;
use core\hook\output\before_footer_html_generation;
use core_renderer;

/**
 * Unit tests for hook callbacks in tiny_cursive.
 *
 * @package     tiny_cursive
 * @covers      \tiny_cursive\hook_callbacks
 * @covers      ::tiny_cursive_status
 * @copyright   2026 CTI <info@cursivetechnology.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks_test extends advanced_testcase {
    /**
     * Set up tests.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
    }

    /**
     * Helper to create a dummy hook instance.
     *
     * @return before_footer_html_generation
     */
    private function create_hook(): before_footer_html_generation {
        global $PAGE;
        $renderer = new core_renderer($PAGE, RENDERER_TARGET_GENERAL);
        return new before_footer_html_generation($renderer);
    }

    /**
     * Test that before_footer_html_generation early-exits when $COURSE is empty.
     */
    public function test_before_footer_html_generation_empty_course(): void {
        global $COURSE, $PAGE;

        $COURSE = null;
        $hook = $this->create_hook();

        // Should return early and not register any cursive AMD calls.
        hook_callbacks::before_footer_html_generation($hook);
        $this->assertStringNotContainsString('tiny_cursive', $PAGE->requires->get_end_code());
    }

    /**
     * Test that before_footer_html_generation early-exits when $COURSE is the site course (SITEID).
     */
    public function test_before_footer_html_generation_site_course(): void {
        global $COURSE, $SITE, $PAGE;

        $COURSE = clone($SITE);
        $this->assertEquals(SITEID, $COURSE->id);

        $hook = $this->create_hook();

        // Ensure cursive is even "configured" on site id to prove the guard prevents the check entirely.
        set_config("cursive-" . SITEID, 1, 'tiny_cursive');

        hook_callbacks::before_footer_html_generation($hook);
        $this->assertStringNotContainsString('tiny_cursive', $PAGE->requires->get_end_code());
    }

    /**
     * Test that before_footer_html_generation runs normally when $COURSE is a real course.
     */
    public function test_before_footer_html_generation_real_course(): void {
        global $COURSE, $PAGE;

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $course = $this->getDataGenerator()->create_course();
        $COURSE = $course;
        $this->assertNotEquals(SITEID, $COURSE->id);

        set_config("cursive-{$course->id}", 1, 'tiny_cursive');

        $hook = $this->create_hook();
        hook_callbacks::before_footer_html_generation($hook);

        // When enabled in a real course, settings init AMD script is registered.
        $this->assertStringContainsString('tiny_cursive/settings', $PAGE->requires->get_end_code());
    }

    /**
     * Test tiny_cursive_status guards against 0 and SITEID.
     */
    public function test_tiny_cursive_status(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/lib.php');

        // Course ID 0 or empty should always return false.
        $this->assertFalse(tiny_cursive_status(0));

        // SITEID should always return false, even if database config is somehow set.
        set_config("cursive-" . SITEID, 1, 'tiny_cursive');
        $this->assertFalse(tiny_cursive_status(SITEID));

        // Real course reflects configuration.
        $course = $this->getDataGenerator()->create_course();
        $this->assertFalse(tiny_cursive_status((int) $course->id));

        set_config("cursive-{$course->id}", 1, 'tiny_cursive');
        $this->assertTrue(tiny_cursive_status((int) $course->id));

        set_config("cursive-{$course->id}", 0, 'tiny_cursive');
        $this->assertFalse(tiny_cursive_status((int) $course->id));

        // Site-wide disabledall flag applies when no per-course override exists.
        unset_config("cursive-{$course->id}", 'tiny_cursive');
        set_config('disabledall', '0', 'tiny_cursive');
        $this->assertTrue(tiny_cursive_status((int) $course->id));

        set_config("cursive-{$course->id}", '0', 'tiny_cursive');
        $this->assertFalse(tiny_cursive_status((int) $course->id));

        set_config('disabledall', '1', 'tiny_cursive');
        unset_config("cursive-{$course->id}", 'tiny_cursive');
        $this->assertFalse(tiny_cursive_status((int) $course->id));
    }

    /**
     * Test that course settings form default reflects the site-wide disabledall flag unless overridden.
     */
    public function test_after_form_definition_reflects_site_wide_state(): void {
        global $CFG, $PAGE;
        require_once($CFG->libdir . '/formslib.php');
        require_once($CFG->dirroot . '/course/edit_form.php');

        $course = $this->getDataGenerator()->create_course();
        $PAGE = new \moodle_page();
        $PAGE->set_course($course);

        $wrapper = $this->createMock(\course_edit_form::class);

        set_config('disabledall', '0', 'tiny_cursive');
        $mform1 = new \MoodleQuickForm('course_edit_form_enabled', 'post', '');
        hook_callbacks::after_form_definition(new \core_course\hook\after_form_definition($wrapper, $mform1));
        $this->assertSame('1', $mform1->getElement('cursive_status')->getValue()[0]);

        set_config('disabledall', '1', 'tiny_cursive');
        $mform2 = new \MoodleQuickForm('course_edit_form_disabled', 'post', '');
        hook_callbacks::after_form_definition(new \core_course\hook\after_form_definition($wrapper, $mform2));
        $this->assertSame('0', $mform2->getElement('cursive_status')->getValue()[0]);

        set_config("cursive-{$course->id}", '1', 'tiny_cursive');
        $mform3 = new \MoodleQuickForm('course_edit_form_override', 'post', '');
        hook_callbacks::after_form_definition(new \core_course\hook\after_form_definition($wrapper, $mform3));
        $this->assertSame('1', $mform3->getElement('cursive_status')->getValue()[0]);
    }

    /**
     * Test that before_footer_html_generation checks module context for is_teacher_admin when $PAGE->cm is set.
     */
    public function test_before_footer_html_generation_respects_module_prohibit(): void {
        global $COURSE, $DB, $PAGE;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $assignprohibited = $generator->create_module('assign', ['course' => $course->id]);
        $assignallowed = $generator->create_module('assign', ['course' => $course->id]);
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');

        $prohibitedcontext = \context_module::instance($assignprohibited->cmid);
        $teacherrole = $DB->get_record('role', ['shortname' => 'editingteacher'], '*', MUST_EXIST);
        assign_capability('tiny/cursive:view', CAP_PROHIBIT, $teacherrole->id, $prohibitedcontext->id);
        $prohibitedcontext->mark_dirty();

        $COURSE = $course;
        set_config("cursive-{$course->id}", 1, 'tiny_cursive');
        $this->setUser($teacher);

        // On prohibited module, teacher_admin role must not be passed to JS.
        [, $cmprohibited] = get_course_and_cm_from_cmid($assignprohibited->cmid);
        $PAGE = new \moodle_page();
        $PAGE->set_url('/mod/assign/view.php', ['id' => $assignprohibited->cmid]);
        $PAGE->set_cm($cmprohibited, $course);
        $hook = $this->create_hook();
        hook_callbacks::before_footer_html_generation($hook);
        $endcodeprohibited = $PAGE->requires->get_end_code();
        $this->assertStringContainsString('tiny_cursive/settings', $endcodeprohibited);
        $this->assertStringNotContainsString('teacher_admin', $endcodeprohibited);

        // On allowed module, teacher_admin role is passed to JS.
        [, $cmallowed] = get_course_and_cm_from_cmid($assignallowed->cmid);
        $PAGE = new \moodle_page();
        $PAGE->set_url('/mod/assign/view.php', ['id' => $assignallowed->cmid]);
        $PAGE->set_cm($cmallowed, $course);
        $hook = $this->create_hook();
        hook_callbacks::before_footer_html_generation($hook);
        $endcodeallowed = $PAGE->requires->get_end_code();
        $this->assertStringContainsString('tiny_cursive/settings', $endcodeallowed);
        $this->assertStringContainsString('teacher_admin', $endcodeallowed);
    }
}
