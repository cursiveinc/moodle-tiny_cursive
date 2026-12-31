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

namespace tiny_cursive\external;

use core_external\external_api;
use externallib_advanced_testcase;
use required_capability_exception;
use stdClass;
use tiny_cursive\local\attestation\manager;
use tiny_cursive\local\attestation\pdf_parser;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Tests for the web service listing attestations read from uploaded files.
 *
 * @package    tiny_cursive
 * @category   test
 * @copyright  2026 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tiny_cursive\external\get_file_attestations
 */
final class get_file_attestations_test extends externallib_advanced_testcase {
    /** @var stdClass */
    private $course;

    /** @var stdClass */
    private $assign;

    /** @var stdClass */
    private $teacher;

    /** @var stdClass */
    private $student;

    /** @var stdClass */
    private $otherstudent;

    /**
     * A course with an assignment, a teacher and two students, one of whom has an attestation on record.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $this->course = $this->getDataGenerator()->create_course();
        $this->assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id]);
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->otherstudent = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        manager::record([
            'attestationid' => '0f1e2d3c-4b5a-4968-8776-655443322110',
            'verifyurl' => 'https://cursivetechnology.com/verify/0f1e2d3c-4b5a-4968-8776-655443322110',
            'sharemode' => pdf_parser::MODE_PUBLIC,
            'host' => 'cursivetechnology.com',
            'source' => pdf_parser::SOURCE_LINK,
            'kid' => null,
            'contenthash' => null,
            'docid' => null,
        ], (object) [
            'cmid' => $this->assign->cmid,
            'courseid' => $this->course->id,
            'resourceid' => 1,
            'userid' => $this->student->id,
            'fileid' => 1,
            'contenthash' => sha1('review'),
            'filename' => 'Essay - Cursive Authorship Review.pdf',
        ]);
    }

    /**
     * Call the service and validate its return value.
     *
     * @param array $userids
     * @return array
     */
    private function call(array $userids): array {
        $result = get_file_attestations::execute((int) $this->assign->cmid, $userids);
        return external_api::clean_returnvalue(get_file_attestations::execute_returns(), $result);
    }

    /**
     * A grader sees the student's attestation, with its status in words.
     */
    public function test_grader_lists_a_students_attestations(): void {
        $this->setUser($this->teacher);

        $rows = $this->call([$this->student->id, $this->otherstudent->id]);

        $this->assertCount(1, $rows);
        $this->assertEquals($this->student->id, $rows[0]['userid']);
        $this->assertSame('0f1e2d3c-4b5a-4968-8776-655443322110', $rows[0]['attestationid']);
        $this->assertSame('https://cursivetechnology.com/verify/0f1e2d3c-4b5a-4968-8776-655443322110', $rows[0]['verifyurl']);
        $this->assertSame('pending', $rows[0]['status']);
        $this->assertSame(get_string('attestation_status_pending', 'tiny_cursive'), $rows[0]['statustext']);
        $this->assertSame('Essay - Cursive Authorship Review.pdf', $rows[0]['filename']);
        $this->assertFalse($rows[0]['signaturevalid']);
        $this->assertNull($rows[0]['kid']);
        $this->assertNull($rows[0]['typedverifiedpct']);

        // No user filter lists everyone in the activity.
        $this->assertCount(1, $this->call([]));
    }

    /**
     * A student may list their own attestations without learning about other accounts sharing a key.
     */
    public function test_student_sees_only_their_own(): void {
        $sharedkid = '05af2af2cea72999';
        foreach ([$this->student->id => 's1', $this->otherstudent->id => 's2'] as $uid => $seed) {
            $id = $uid === $this->student->id
                ? '93716a4e-7f41-4a60-91e6-9b2b5c16a6cc'
                : '649e24c9-9008-4482-9dcc-dc9ecce8cd89';
            manager::record([
                'attestationid' => $id,
                'verifyurl' => 'https://cursivetechnology.com/verify/' . $id,
                'sharemode' => pdf_parser::MODE_PUBLIC,
                'host' => 'cursivetechnology.com',
                'source' => pdf_parser::SOURCE_XMP,
                'kid' => $sharedkid,
                'contenthash' => null,
                'docid' => null,
            ], (object) [
                'cmid' => $this->assign->cmid,
                'courseid' => $this->course->id,
                'resourceid' => 1,
                'userid' => $uid,
                'fileid' => 2,
                'contenthash' => sha1($seed),
                'filename' => $seed . '.pdf',
            ]);
        }

        // Graders see the shared-key indicator.
        $this->setUser($this->teacher);
        $teacherrows = $this->call([$this->student->id]);
        $sharedteacher = array_values(array_filter($teacherrows, static fn($r) => $r['kid'] === $sharedkid));
        $this->assertSame('shared', $sharedteacher[0]['keystatus']);
        $this->assertSame(1, $sharedteacher[0]['sharedaccounts']);

        // Students can call the web service for themselves, but never see other accounts' key usage.
        $functions = [];
        include(__DIR__ . '/../../db/services.php');
        $this->assertSame('', $functions['tiny_cursive_get_file_attestations']['capabilities']);

        $this->setUser($this->student);
        $studentrows = $this->call([$this->student->id]);
        $this->assertCount(2, $studentrows);
        $sharedstudent = array_values(array_filter($studentrows, static fn($r) => $r['kid'] === $sharedkid));
        $this->assertNotSame('shared', $sharedstudent[0]['keystatus']);
        $this->assertSame(0, $sharedstudent[0]['sharedaccounts']);

        $this->setUser($this->otherstudent);
        $this->assertCount(1, $this->call([$this->otherstudent->id]));

        $this->expectException(required_capability_exception::class);
        $this->call([$this->student->id]);
    }

    /**
     * Listing the whole activity needs the grader capability.
     */
    public function test_student_cannot_list_the_activity(): void {
        $this->setUser($this->student);
        $this->expectException(required_capability_exception::class);
        $this->call([]);
    }

    /**
     * With separate groups, a grader who cannot access all groups does not see other groups' uploads.
     */
    public function test_separate_groups_hide_other_groups_uploads(): void {
        global $DB;

        $DB->set_field('course', 'groupmode', SEPARATEGROUPS, ['id' => $this->course->id]);
        $DB->set_field('course', 'groupmodeforce', 1, ['id' => $this->course->id]);
        rebuild_course_cache((int) $this->course->id, true);

        $tutor = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $role = $DB->get_record('role', ['shortname' => 'teacher'], '*', MUST_EXIST);
        $context = \context_course::instance($this->course->id);
        assign_capability('tiny/cursive:view', CAP_ALLOW, $role->id, $context->id, true);
        assign_capability('moodle/site:accessallgroups', CAP_PREVENT, $role->id, $context->id, true);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $tutor->id]);

        $this->setUser($tutor);
        $this->assertSame([], $this->call([$this->student->id]));
        $this->assertSame([], $this->call([]));

        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $this->student->id]);
        $this->assertCount(1, $this->call([$this->student->id]));
    }
}
