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
use context_course;
use context_module;
use context_system;
use moodle_exception;
use required_capability_exception;
use tiny_cursive\local\report_access;

/**
 * Unit tests for report access control, course/module scoping, module Prohibits,
 * separate groups, and cross-course isolation across the reporting scripts.
 *
 * @package     tiny_cursive
 * @covers      \tiny_cursive\local\report_access
 * @copyright   2026 CTI <info@cursivetechnology.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report_access_test extends advanced_testcase {
    /**
     * Set up test fixtures.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
    }

    /**
     * Reset global $PAGE between simulated page requests in a single test.
     */
    private function reset_page(): void {
        $GLOBALS['PAGE'] = new \moodle_page();
    }

    /**
     * Insert a cursive file + writing + diff record for a user/module/course.
     *
     * @param int $userid
     * @param int $cmid
     * @param int $courseid
     * @param string $modulename
     * @param int $wordcount
     * @return int File record ID.
     */
    private function create_attempt(
        int $userid,
        int $cmid,
        int $courseid,
        string $modulename = 'assign',
        int $wordcount = 25
    ): int {
        global $DB;

        $fileid = $DB->insert_record('tiny_cursive_files', (object) [
            'userid' => $userid,
            'cmid' => $cmid,
            'modulename' => $modulename,
            'resourceid' => 1,
            'courseid' => $courseid,
            'filename' => "{$userid}_1_{$cmid}_attempt.json",
            'timemodified' => time(),
            'uploaded' => time(),
            'questionid' => 0,
        ]);

        $DB->insert_record('tiny_cursive_user_writing', (object) [
            'file_id' => $fileid,
            'total_time_seconds' => 60,
            'key_count' => 100,
            'keys_per_minute' => 100,
            'character_count' => 100,
            'characters_per_minute' => 100,
            'word_count' => $wordcount,
            'words_per_minute' => $wordcount,
            'backspace_percent' => 1,
            'score' => 1,
            'copy_behavior' => 0,
        ]);

        $DB->insert_record('tiny_cursive_writing_diff', (object) [
            'file_id' => $fileid,
            'reconstructed_text' => 'Test text',
            'submitted_text' => base64_encode(json_encode('Test text')),
            'meta' => '0.9',
        ]);

        return (int) $fileid;
    }

    /**
     * Writing report / course context resolution requires courseid and rejects missing courseid
     * even after visiting a valid course (no session fallback).
     */
    public function test_writing_report_requires_courseid_no_session_fallback(): void {
        global $SESSION;

        $gen = $this->getDataGenerator();
        $coursea = $gen->create_course();
        $courseb = $gen->create_course();
        $assigna = $gen->create_module('assign', ['course' => $coursea->id]);
        $assignb = $gen->create_module('assign', ['course' => $courseb->id]);

        $teacher = $gen->create_user();
        $student = $gen->create_user();
        $gen->enrol_user($teacher->id, $coursea->id, 'editingteacher');
        $gen->enrol_user($student->id, $coursea->id, 'student');
        $gen->enrol_user($student->id, $courseb->id, 'student');

        $this->create_attempt((int) $student->id, (int) $assigna->cmid, (int) $coursea->id);
        $this->create_attempt((int) $student->id, (int) $assignb->cmid, (int) $courseb->id);

        $this->setUser($teacher);
        $this->reset_page();

        // First request with courseid=A succeeds and returns only Course A data.
        $access = report_access::resolve_course_context((int) $coursea->id);
        $this->assertEquals((int) $coursea->id, (int) $access['course']->id);
        $data = report_access::get_attempts_data((int) $student->id, [(int) $coursea->id]);
        $this->assertEquals(1, $data['count']);
        $this->assertArrayNotHasKey('lastcourseid', (array) $SESSION);

        // Second request without courseid throws missingparam even if session previously held anything.
        $SESSION->lastcourseid = (int) $coursea->id;
        $this->reset_page();
        $this->expectException(moodle_exception::class);
        report_access::resolve_course_context(0);
    }

    /**
     * Cross-course isolation: teacher in Course A cannot query Course B or pass Course B's cmid under Course A.
     */
    public function test_cross_course_and_mismatched_module_rejected(): void {
        $gen = $this->getDataGenerator();
        $coursea = $gen->create_course();
        $courseb = $gen->create_course();
        $assignb = $gen->create_module('assign', ['course' => $courseb->id]);

        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $coursea->id, 'editingteacher');

        $this->setUser($teacher);
        $this->reset_page();

        // Teacher cannot access Course B.
        try {
            report_access::resolve_course_context((int) $courseb->id);
            $this->fail('Expected exception when teacher accesses unrelated course.');
        } catch (moodle_exception $e) {
            $this->assertInstanceOf(moodle_exception::class, $e);
        }

        // Teacher cannot pass Course B's moduleid with Course A's courseid.
        $this->reset_page();
        $this->expectException(moodle_exception::class);
        report_access::resolve_course_context((int) $coursea->id, (int) $assignb->cmid);
    }

    /**
     * CSV export: a user with only a module-level grant on cm 1 can export cm 1,
     * but is refused for course-wide export and for cm 2.
     */
    public function test_csv_export_module_only_grant_cannot_export_course_or_other_module(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $cm1 = $gen->create_module('assign', ['course' => $course->id]);
        $cm2 = $gen->create_module('assign', ['course' => $course->id]);

        $user = $gen->create_user();
        $student = $gen->create_user();
        $gen->enrol_user($user->id, $course->id, 'student');
        $gen->enrol_user($student->id, $course->id, 'student');

        $this->create_attempt((int) $student->id, (int) $cm1->cmid, (int) $course->id);
        $this->create_attempt((int) $student->id, (int) $cm2->cmid, (int) $course->id);

        // Grant tiny/cursive:view only on cm1.
        $roleid = $gen->create_role();
        assign_capability('tiny/cursive:view', CAP_ALLOW, $roleid, context_module::instance((int) $cm1->cmid)->id);
        role_assign($roleid, $user->id, context_module::instance((int) $cm1->cmid)->id);

        $this->setUser($user);
        $this->reset_page();

        // Allowed on cm1.
        $rows = report_access::get_csv_export_rows((int) $course->id, (int) $cm1->cmid);
        $this->assertCount(1, $rows);

        // Refused on course-wide export.
        $this->reset_page();
        try {
            report_access::get_csv_export_rows((int) $course->id, 0);
            $this->fail('Expected course-wide CSV export to be refused.');
        } catch (required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        // Refused on cm2 export.
        $this->reset_page();
        $this->expectException(required_capability_exception::class);
        report_access::get_csv_export_rows((int) $course->id, (int) $cm2->cmid);
    }

    /**
     * Module-level CAP_PROHIBIT on cm2 hides cm2 from course-wide report, profile summary, and CSV export,
     * and blocks explicit cm2 requests.
     */
    public function test_module_prohibit_enforced_across_report_and_csv(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $cm1 = $gen->create_module('assign', ['course' => $course->id]);
        $cm2 = $gen->create_module('assign', ['course' => $course->id]);

        $teacher = $gen->create_user();
        $student = $gen->create_user();
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        $gen->enrol_user($student->id, $course->id, 'student');

        $this->create_attempt((int) $student->id, (int) $cm1->cmid, (int) $course->id, 'assign', 30);
        $this->create_attempt((int) $student->id, (int) $cm2->cmid, (int) $course->id, 'assign', 70);

        // Apply module-level Prohibit on cm2 for editingteacher role.
        $teacherrole = $GLOBALS['DB']->get_record('role', ['shortname' => 'editingteacher'], '*', MUST_EXIST);
        assign_capability(
            'tiny/cursive:view',
            CAP_PROHIBIT,
            $teacherrole->id,
            context_module::instance((int) $cm2->cmid)->id,
            true
        );

        $this->setUser($teacher);
        $this->reset_page();

        // Course-wide attempts and CSV must only return cm1 (word_count = 30), excluding cm2 (word_count = 70).
        $attempts = report_access::get_attempts_data((int) $student->id, [(int) $course->id]);
        $this->assertEquals(1, $attempts['count']);
        $first = reset($attempts['data']);
        $this->assertEquals((int) $cm1->cmid, (int) $first->cmid);

        $summary = report_access::get_user_profile_summary((int) $student->id, [(int) $course->id]);
        $this->assertEquals(30, $summary->word_count);

        $csvrows = report_access::get_csv_export_rows((int) $course->id, 0);
        $this->assertCount(1, $csvrows);

        // Explicit request for cm2 throws.
        $this->reset_page();
        $this->expectException(required_capability_exception::class);
        report_access::resolve_course_context((int) $course->id, (int) $cm2->cmid);
    }

    /**
     * my_writing_report: own view allowed, other-as-student denied, course teacher allowed for own course,
     * and course-level Prohibit overrides a system-level grant.
     */
    public function test_my_writing_report_own_student_teacher_and_course_prohibit(): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $coursea = $gen->create_course();
        $courseb = $gen->create_course();
        $assigna = $gen->create_module('assign', ['course' => $coursea->id]);
        $assignb = $gen->create_module('assign', ['course' => $courseb->id]);

        $student1 = $gen->create_user();
        $student2 = $gen->create_user();
        $teacher = $gen->create_user();
        $sysviewer = $gen->create_user();

        $gen->enrol_user($student1->id, $coursea->id, 'student');
        $gen->enrol_user($student1->id, $courseb->id, 'student');
        $gen->enrol_user($student2->id, $coursea->id, 'student');
        $gen->enrol_user($teacher->id, $coursea->id, 'editingteacher');
        $gen->enrol_user($sysviewer->id, $coursea->id, 'student');
        $gen->enrol_user($sysviewer->id, $courseb->id, 'student');

        $this->create_attempt((int) $student1->id, (int) $assigna->cmid, (int) $coursea->id, 'assign', 15);
        $this->create_attempt((int) $student1->id, (int) $assignb->cmid, (int) $courseb->id, 'assign', 45);

        // 1. Student1 viewing own report (all courses) succeeds.
        $this->setUser($student1);
        $this->reset_page();
        $own = report_access::resolve_my_report_access((int) $student1->id, 0);
        $this->assertTrue($own['isown']);
        $ownattempts = report_access::get_attempts_data((int) $student1->id, $own['courseids']);
        $this->assertEquals(2, $ownattempts['count']);

        // 2. Student2 attempting to view student1's report (course A or all courses) is denied.
        $this->setUser($student2);
        $this->reset_page();
        try {
            report_access::resolve_my_report_access((int) $student1->id, (int) $coursea->id);
            $this->fail('Expected student viewing another student in course to be denied.');
        } catch (required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        $this->reset_page();
        try {
            report_access::resolve_my_report_access((int) $student1->id, 0);
            $this->fail('Expected student viewing another student across all courses to be denied.');
        } catch (required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        // 3. Ordinary course teacher in Course A can view student1 in Course A, and all-courses filters to Course A only.
        $this->setUser($teacher);
        $this->reset_page();
        $taccess = report_access::resolve_my_report_access((int) $student1->id, (int) $coursea->id);
        $this->assertFalse($taccess['isown']);
        $this->assertEquals([(int) $coursea->id], $taccess['courseids']);

        $this->reset_page();
        $tall = report_access::resolve_my_report_access((int) $student1->id, 0);
        $this->assertEquals([(int) $coursea->id], $tall['courseids']);
        $tallattempts = report_access::get_attempts_data((int) $student1->id, $tall['courseids']);
        $this->assertEquals(1, $tallattempts['count']);

        // 4. System-level view holder with course-level Prohibit in Course A is denied in Course A
        // and only sees Course B in all-courses view.
        $sysroleid = $gen->create_role();
        assign_capability('tiny/cursive:view', CAP_ALLOW, $sysroleid, context_system::instance()->id);
        role_assign($sysroleid, $sysviewer->id, context_system::instance()->id);

        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
        assign_capability(
            'tiny/cursive:view',
            CAP_PROHIBIT,
            $studentrole->id,
            context_course::instance((int) $coursea->id)->id,
            true
        );

        $this->setUser($sysviewer);
        $this->reset_page();
        $sysall = report_access::resolve_my_report_access((int) $student1->id, 0);
        $this->assertNotContains((int) $coursea->id, $sysall['courseids']);
        $this->assertContains((int) $courseb->id, $sysall['courseids']);

        $this->reset_page();
        $this->expectException(required_capability_exception::class);
        report_access::resolve_my_report_access((int) $student1->id, (int) $coursea->id);
    }

    /**
     * Separate groups: a non-editing teacher without moodle/site:accessallgroups only sees
     * submissions from students in their own group.
     */
    public function test_separate_groups_filtering(): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $assign = $gen->create_module('assign', ['course' => $course->id]);

        $group1 = $gen->create_group(['courseid' => $course->id]);
        $group2 = $gen->create_group(['courseid' => $course->id]);

        $teacher = $gen->create_user();
        $student1 = $gen->create_user();
        $student2 = $gen->create_user();

        $gen->enrol_user($teacher->id, $course->id, 'teacher');
        $gen->enrol_user($student1->id, $course->id, 'student');
        $gen->enrol_user($student2->id, $course->id, 'student');

        $gen->create_group_member(['groupid' => $group1->id, 'userid' => $teacher->id]);
        $gen->create_group_member(['groupid' => $group1->id, 'userid' => $student1->id]);
        $gen->create_group_member(['groupid' => $group2->id, 'userid' => $student2->id]);

        // Give non-editing teacher tiny/cursive:view in the course, ensuring no accessallgroups.
        $teacherrole = $DB->get_record('role', ['shortname' => 'teacher'], '*', MUST_EXIST);
        $coursectx = context_course::instance((int) $course->id);
        assign_capability('tiny/cursive:view', CAP_ALLOW, $teacherrole->id, $coursectx->id, true);
        assign_capability('moodle/site:accessallgroups', CAP_PREVENT, $teacherrole->id, $coursectx->id, true);

        $this->create_attempt((int) $student1->id, (int) $assign->cmid, (int) $course->id);
        $this->create_attempt((int) $student2->id, (int) $assign->cmid, (int) $course->id);

        $this->setUser($teacher);
        $this->reset_page();

        $attempts = report_access::get_attempts_data(0, [(int) $course->id], (int) $assign->cmid);
        $this->assertEquals(1, $attempts['count']);
        $only = reset($attempts['data']);
        $this->assertEquals((int) $student1->id, (int) $only->usrid);

        $this->reset_page();
        $csvrows = report_access::get_csv_export_rows((int) $course->id, 0);
        $this->assertCount(1, $csvrows);
        $this->assertEquals(fullname($student1), $csvrows[0][0]);

        // PDF uploads and the chart follow the same rule as keystroke attempts.
        $this->create_upload((int) $student1->id, (int) $assign->cmid, (int) $course->id);
        $this->create_upload((int) $student2->id, (int) $assign->cmid, (int) $course->id);
        $uploads = report_access::get_report_uploads((int) $course->id);
        $this->assertSame([$student1->id . '-' . $assign->cmid], array_keys($uploads));

        $csvrows = report_access::get_csv_export_rows((int) $course->id, 0);
        $this->assertSame([fullname($student1), fullname($student1)], array_column($csvrows, 0));

        $chart = new \tiny_cursive\local\page\visualization((int) $course->id, '', 0, 0);
        $method = new \ReflectionMethod($chart, 'get_course_analytics');
        $method->setAccessible(true);
        $buckets = $method->invoke($chart, (int) $course->id, 0, 'pdf');
        $this->assertCount(1, $buckets);
        $this->assertCount(1, $buckets[0]->data);
        $this->assertSame(fullname($student1), $buckets[0]->data[0]->label);
    }

    /**
     * Record a confirmed PDF attestation with metrics.
     *
     * @param int $userid
     * @param int $cmid
     * @param int $courseid
     * @param array $overrides Field values that replace the defaults.
     */
    private function create_upload(int $userid, int $cmid, int $courseid, array $overrides = []): void {
        global $DB;
        $DB->insert_record('tiny_cursive_attestation', (object) array_merge([
            'userid' => $userid,
            'courseid' => $courseid,
            'cmid' => $cmid,
            'contenthash' => sha1("upload{$userid}"),
            'filename' => "essay{$userid}.pdf",
            'attestationid' => \core\uuid::generate(),
            'verifyurl' => 'https://cursivetechnology.com/verify/example',
            'status' => \tiny_cursive\local\attestation\manager::STATUS_VERIFIED,
            'metadata' => json_encode([
                'active_typing_seconds' => 600,
                'total_words' => 300,
                'wpm' => 30,
                'effort_percent' => 90,
            ]),
            'timecreated' => time(),
            'timemodified' => time(),
        ], $overrides));
    }

    /**
     * The export has a row for each uploaded PDF, in the same columns as captured writing.
     */
    public function test_csv_export_includes_pdf_uploads(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $assign = $gen->create_module('assign', ['course' => $course->id, 'name' => 'Essay']);
        $student = $gen->create_and_enrol($course, 'student');
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $this->create_attempt((int) $student->id, (int) $assign->cmid, (int) $course->id);
        $this->create_upload((int) $student->id, (int) $assign->cmid, (int) $course->id);
        $this->create_upload((int) $student->id, (int) $assign->cmid, (int) $course->id, [
            'contenthash' => sha1('pending'),
            'status' => \tiny_cursive\local\attestation\manager::STATUS_PENDING,
            'metadata' => null,
        ]);

        $this->setUser($teacher);
        $this->reset_page();
        $rows = report_access::get_csv_export_rows((int) $course->id);
        $this->assertCount(3, $rows);
        $this->assertCount(1, array_unique(array_map('count', $rows)));

        [$capture, $verified, $pending] = $rows;
        $this->assertSame(['Essay', 'Capture'], array_slice($capture, 14));
        $this->assertSame([fullname($student), $student->email], array_slice($verified, 0, 2));
        $this->assertEquals([600, 300, '30.00', '0.90'], [$verified[3], $verified[8], $verified[9], $verified[13]]);
        $this->assertSame(['Essay', 'PDF - Verified'], array_slice($verified, 14));
        // Values the PDF does not report are empty, not zero.
        $this->assertSame('', $verified[4]);
        $this->assertSame(['', '', ''], [$pending[3], $pending[11], $pending[13]]);
        $this->assertSame('PDF - Awaiting lookup', $pending[15]);
    }

    /**
     * Captures and PDF uploads are sorted as one list.
     */
    public function test_sort_report_entries_mixes_captures_and_uploads(): void {
        $capture = static fn(int $id, string $name, int $time): \stdClass => (object) [
            'usrid' => $id, 'firstname' => $name, 'lastname' => 'Test', 'email' => "{$id}@example.com", 'timemodified' => $time,
        ];
        $upload = static fn(int $id, string $name, int $time): \stdClass => (object) [
            'userid' => $id, 'latest' => $time,
            'user' => (object) ['firstname' => $name, 'lastname' => 'Test', 'email' => "{$id}@example.com"],
        ];
        $captures = [$capture(1, 'Zoe', 10), $capture(3, 'Bea', 40)];
        $uploads = [$upload(2, 'adam', 30), $upload(1, 'Zoe', 5)];
        $order = static fn(string $by): array => array_map(
            static fn($entry) => ($entry->isupload ? 'pdf' : 'typed') . $entry->userid,
            report_access::sort_report_entries($captures, $uploads, $by)
        );

        $this->assertSame(['pdf1', 'typed1', 'pdf2', 'typed3'], $order('id'));
        $this->assertSame(['pdf2', 'typed3', 'pdf1', 'typed1'], $order('name'));
        $this->assertSame(['pdf1', 'typed1', 'pdf2', 'typed3'], $order('email'));
        $this->assertSame(['pdf1', 'typed1', 'pdf2', 'typed3'], $order('date'));
    }
}
