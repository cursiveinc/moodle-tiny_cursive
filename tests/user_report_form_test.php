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
use tiny_cursive\forms\user_report_form;

/**
 * Unit tests for user_report_form in tiny_cursive.
 *
 * @package     tiny_cursive
 * @covers      \tiny_cursive\forms\user_report_form
 * @copyright   2026 CTI <info@cursivetechnology.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class user_report_form_test extends advanced_testcase {
    /**
     * Set up tests.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
    }

    /**
     * Test get_modules with empty course ID returns default 'all modules'.
     */
    public function test_get_modules_empty_course(): void {
        $modules = user_report_form::get_modules(0);
        $this->assertArrayHasKey(0, $modules);
    }

    /**
     * Test get_modules returns supported activity modules in course.
     */
    public function test_get_modules_supported_activities(): void {
        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id, 'name' => 'Test Assignment']);

        $modules = user_report_form::get_modules((int) $course->id);
        $this->assertArrayHasKey((int) $assign->cmid, $modules);
        $this->assertEquals('Test Assignment', $modules[(int) $assign->cmid]);
    }

    /**
     * Test get_user returns enrolled course users.
     */
    public function test_get_user_enrolled_members(): void {
        $course = $this->getDataGenerator()->create_course();
        $user1 = $this->getDataGenerator()->create_user(['firstname' => 'Alice', 'lastname' => 'Smith']);
        $user2 = $this->getDataGenerator()->create_user(['firstname' => 'Bob', 'lastname' => 'Jones']);

        $this->getDataGenerator()->enrol_user($user1->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($user2->id, $course->id, 'editingteacher');

        $users = user_report_form::get_user((int) $course->id);
        $this->assertArrayHasKey(0, $users);
        $this->assertArrayHasKey($user1->id, $users);
        $this->assertArrayHasKey($user2->id, $users);
    }

    /**
     * Test get_user bounds results by limit while preserving the currently selected user.
     */
    public function test_get_user_limit_and_selected_preservation(): void {
        $course = $this->getDataGenerator()->create_course();
        $alice = $this->getDataGenerator()->create_user(['firstname' => 'Alice', 'lastname' => 'Alpha']);
        $bob = $this->getDataGenerator()->create_user(['firstname' => 'Bob', 'lastname' => 'Beta']);
        $zara = $this->getDataGenerator()->create_user(['firstname' => 'Zara', 'lastname' => 'Omega']);

        $this->getDataGenerator()->enrol_user($alice->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($bob->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($zara->id, $course->id, 'student');

        $limited = user_report_form::get_user((int) $course->id, 2);
        // Sentinel 0 ('All users') + at most 2 enrolled users.
        $this->assertCount(3, $limited);
        $this->assertArrayNotHasKey($zara->id, $limited);

        // Selected user beyond limit is still included so the select preserves state.
        $withselected = user_report_form::get_user((int) $course->id, 2, (int) $zara->id);
        $this->assertArrayHasKey($zara->id, $withselected);
    }

    /**
     * Test get_courses_for_viewer scopes courses to tiny/cursive:view for teachers and caps admins.
     */
    public function test_get_courses_for_viewer_scoping(): void {
        $course1 = $this->getDataGenerator()->create_course(['fullname' => 'Teacher Course One']);
        $course2 = $this->getDataGenerator()->create_course(['fullname' => 'Teacher Course Two']);
        $course3 = $this->getDataGenerator()->create_course(['fullname' => 'Student Only Course']);

        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course1->id, 'editingteacher');
        $this->getDataGenerator()->enrol_user($teacher->id, $course2->id, 'editingteacher');
        $this->getDataGenerator()->enrol_user($teacher->id, $course3->id, 'student');

        $this->setUser($teacher);
        $teachercourses = user_report_form::get_courses_for_viewer((int) $course1->id);
        $this->assertArrayHasKey($course1->id, $teachercourses);
        $this->assertArrayHasKey($course2->id, $teachercourses);
        $this->assertArrayNotHasKey($course3->id, $teachercourses);
        $this->assertArrayNotHasKey(SITEID, $teachercourses);

        // Admin sees bounded courses, always preserving the currently active course.
        $this->setAdminUser();
        $admincourses = user_report_form::get_courses_for_viewer((int) $course3->id, 1);
        $this->assertArrayHasKey($course3->id, $admincourses);
        $this->assertArrayNotHasKey(SITEID, $admincourses);
    }

    /**
     * Test form renders standard select controls with visible course switcher for both teachers and admins.
     */
    public function test_form_definition_renders_select_controls_for_teacher_and_admin(): void {
        $course1 = $this->getDataGenerator()->create_course(['fullname' => 'Course Alpha']);
        $course2 = $this->getDataGenerator()->create_course(['fullname' => 'Course Beta']);
        $course3 = $this->getDataGenerator()->create_course(['fullname' => 'Unrelated Course']);
        $student = $this->getDataGenerator()->create_user(['firstname' => 'Stu', 'lastname' => 'One']);
        $teacher = $this->getDataGenerator()->create_user();

        $this->getDataGenerator()->enrol_user($student->id, $course1->id, 'student');
        $this->getDataGenerator()->enrol_user($teacher->id, $course1->id, 'editingteacher');
        $this->getDataGenerator()->enrol_user($teacher->id, $course2->id, 'editingteacher');

        // Teacher sees a standard visible course <select> containing both their courses (and not unrelated courses).
        $this->setUser($teacher);
        $teacherform = new user_report_form(null, ['courseid' => $course1->id, 'userid' => 0]);
        $htmlteacher = $teacherform->render();
        $this->assertStringContainsString('<select', $htmlteacher);
        $this->assertStringContainsString('Course Alpha', $htmlteacher);
        $this->assertStringContainsString('Course Beta', $htmlteacher);
        $this->assertStringNotContainsString('Unrelated Course', $htmlteacher);
        $this->assertStringContainsString('Stu One', $htmlteacher);

        // Admin also renders standard <select> controls without user_report_addition hiding.
        $this->setAdminUser();
        $adminform = new user_report_form(null, ['courseid' => $course1->id, 'userid' => $student->id]);
        $htmladmin = $adminform->render();
        $this->assertStringContainsString('Course Alpha', $htmladmin);
        $this->assertStringContainsString('Unrelated Course', $htmladmin);
        $this->assertStringContainsString('Stu One', $htmladmin);
    }
}
