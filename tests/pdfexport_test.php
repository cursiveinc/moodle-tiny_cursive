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
use context_module;
use moodle_exception;
use tiny_cursive\local\page\pdfexport;

/**
 * Unit tests for PDF export access control and scoping.
 *
 * @package     tiny_cursive
 * @covers      \tiny_cursive\local\page\pdfexport
 * @copyright   2026 CTI <info@cursivetechnology.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pdfexport_test extends advanced_testcase {
    /**
     * Set up test fixtures.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);

        set_config('secretkey', 'testsecret', 'tiny_cursive');
        set_config('apiKey', 1, 'tiny_cursive');
        set_config('ApiSyncInterval', time() + 3600, 'tiny_cursive');
    }

    /**
     * Helper to insert cursive file, user writing and diff records.
     *
     * @param int $userid
     * @param int $cmid
     * @param int $courseid
     * @param string $modulename
     * @return int The file id
     */
    private function create_cursive_file_record(int $userid, int $cmid, int $courseid, string $modulename = 'assign'): int {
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
            'total_time_seconds' => 120,
            'key_count' => 150,
            'keys_per_minute' => 75,
            'character_count' => 150,
            'characters_per_minute' => 75,
            'word_count' => 30,
            'words_per_minute' => 15,
            'backspace_percent' => 2,
            'score' => 1,
            'copy_behavior' => 0,
        ]);

        $DB->insert_record('tiny_cursive_writing_diff', (object) [
            'file_id' => $fileid,
            'reconstructed_text' => 'Sample submission text',
            'submitted_text' => base64_encode(json_encode('Sample submission text')),
            'meta' => '0.8',
        ]);

        return $fileid;
    }

    /**
     * Test student can export their own file report.
     */
    public function test_student_can_export_own_file(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $assign = $generator->create_module('assign', ['course' => $course->id]);
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');

        $fileid = $this->create_cursive_file_record((int) $student->id, (int) $assign->cmid, (int) $course->id);

        $this->setUser($student);
        $exporter = new pdfexport((int) $course->id, (int) $assign->cmid, (int) $student->id, 0, $fileid);

        ob_start();
        $exporter->download();
        $output = ob_get_clean();

        $this->assertNotEmpty($output);
        $this->assertStringContainsString('CursiveStudentData', $output);
        $this->assertEquals('embedded', $GLOBALS['PAGE']->pagelayout);
        $this->assertStringNotContainsString('secondary-navigation', $output);
    }

    /**
     * Test teacher can export a student's report for the right cm.
     */
    public function test_teacher_can_export_student_report_for_right_cm(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $assign = $generator->create_module('assign', ['course' => $course->id]);
        $student = $generator->create_user();
        $teacher = $generator->create_user();

        $generator->enrol_user($student->id, $course->id, 'student');
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');

        $fileid = $this->create_cursive_file_record((int) $student->id, (int) $assign->cmid, (int) $course->id);

        $this->setUser($teacher);
        [$resolvedcourse, $cm] = get_course_and_cm_from_cmid((int) $assign->cmid);
        require_login($resolvedcourse, false, $cm);
        $exporter = new pdfexport((int) $cm->course, (int) $assign->cmid, (int) $student->id, 0, $fileid);

        ob_start();
        $exporter->download();
        $output = ob_get_clean();

        $this->assertDebuggingNotCalled();
        $this->assertNotEmpty($output);
        $this->assertStringContainsString('CursiveStudentData', $output);
        $this->assertEquals('embedded', $GLOBALS['PAGE']->pagelayout);
        $this->assertStringNotContainsString('secondary-navigation', $output);
        $this->assertStringNotContainsString('drawer-open-index', $output);
    }

    /**
     * Test teacher in Course A cannot export a file from Course B.
     */
    public function test_teacher_cannot_export_file_from_another_course(): void {
        $generator = $this->getDataGenerator();
        $coursea = $generator->create_course();
        $courseb = $generator->create_course();

        $assigna = $generator->create_module('assign', ['course' => $coursea->id]);
        $assignb = $generator->create_module('assign', ['course' => $courseb->id]);

        $teachera = $generator->create_user();
        $studentb = $generator->create_user();

        $generator->enrol_user($teachera->id, $coursea->id, 'editingteacher');
        $generator->enrol_user($studentb->id, $courseb->id, 'student');

        // File belongs to Course B and Assign B.
        $fileidb = $this->create_cursive_file_record((int) $studentb->id, (int) $assignb->cmid, (int) $courseb->id);

        $this->setUser($teachera);

        // Teacher A tries to fetch file B using Course A and Assign A context.
        $exporter = new pdfexport((int) $coursea->id, (int) $assigna->cmid, (int) $studentb->id, 0, $fileidb);
        $this->expectException(moodle_exception::class);
        $exporter->download();
    }

    /**
     * Test teacher in Course A cannot export a file from Course B even when passing Course B's cmid/course.
     */
    public function test_teacher_cannot_export_file_from_another_course_with_target_cm(): void {
        $generator = $this->getDataGenerator();
        $coursea = $generator->create_course();
        $courseb = $generator->create_course();

        $generator->create_module('assign', ['course' => $coursea->id]);
        $assignb = $generator->create_module('assign', ['course' => $courseb->id]);

        $teachera = $generator->create_user();
        $studentb = $generator->create_user();

        $generator->enrol_user($teachera->id, $coursea->id, 'editingteacher');
        $generator->enrol_user($studentb->id, $courseb->id, 'student');

        $fileidb = $this->create_cursive_file_record((int) $studentb->id, (int) $assignb->cmid, (int) $courseb->id);

        $this->setUser($teachera);

        // Teacher A tries to fetch file B using Course B and Assign B context.
        $exporter = new pdfexport((int) $courseb->id, (int) $assignb->cmid, (int) $studentb->id, 0, $fileidb);
        $this->expectException(moodle_exception::class);
        $exporter->download();
    }

    /**
     * Test teacher cannot export when cmid does not match the file's cmid in the same course.
     */
    public function test_teacher_cannot_export_with_mismatched_cmid(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $assign1 = $generator->create_module('assign', ['course' => $course->id]);
        $assign2 = $generator->create_module('assign', ['course' => $course->id]);

        $teacher = $generator->create_user();
        $student = $generator->create_user();

        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $generator->enrol_user($student->id, $course->id, 'student');

        // File belongs to Assign 1.
        $fileid = $this->create_cursive_file_record((int) $student->id, (int) $assign1->cmid, (int) $course->id);

        $this->setUser($teacher);

        // Teacher tries to fetch file with Assign 2 cmid.
        $exporter = new pdfexport((int) $course->id, (int) $assign2->cmid, (int) $student->id, 0, $fileid);
        $this->expectException(moodle_exception::class);
        $exporter->download();
    }

    /**
     * Test teacher with module-level Prohibit on tiny/cursive:view cannot export report for that module,
     * but can still export for other modules where it is allowed.
     */
    public function test_teacher_with_module_level_prohibit(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $assignprohibited = $generator->create_module('assign', ['course' => $course->id]);
        $assignallowed = $generator->create_module('assign', ['course' => $course->id]);

        $teacher = $generator->create_user();
        $student = $generator->create_user();

        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $generator->enrol_user($student->id, $course->id, 'student');

        $fileidprohibited = $this->create_cursive_file_record(
            (int) $student->id,
            (int) $assignprohibited->cmid,
            (int) $course->id
        );
        $fileidallowed = $this->create_cursive_file_record(
            (int) $student->id,
            (int) $assignallowed->cmid,
            (int) $course->id
        );

        // Prohibit tiny/cursive:view on $assignprohibited for editingteacher role.
        $prohibitedcontext = context_module::instance($assignprohibited->cmid);
        $teacherrole = $DB->get_record('role', ['shortname' => 'editingteacher'], '*', MUST_EXIST);
        assign_capability('tiny/cursive:view', CAP_PROHIBIT, $teacherrole->id, $prohibitedcontext->id);
        $prohibitedcontext->mark_dirty();

        $this->setUser($teacher);

        // Verify that exporting from the allowed activity succeeds.
        $allowedexporter = new pdfexport(
            (int) $course->id,
            (int) $assignallowed->cmid,
            (int) $student->id,
            0,
            $fileidallowed
        );
        ob_start();
        $allowedexporter->download();
        $output = ob_get_clean();
        $this->assertNotEmpty($output);
        $this->assertStringContainsString('CursiveStudentData', $output);

        // Verify that exporting from the prohibited activity fails with moodle_exception.
        $prohibitedexporter = new pdfexport(
            (int) $course->id,
            (int) $assignprohibited->cmid,
            (int) $student->id,
            0,
            $fileidprohibited
        );
        $this->expectException(moodle_exception::class);
        $prohibitedexporter->download();
    }
}
