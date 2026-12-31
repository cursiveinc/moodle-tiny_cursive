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
use cursive_json_func_data;
use dml_missing_record_exception;
use invalid_parameter_exception;
use required_capability_exception;

/**
 * Unit tests for external API functions in tiny_cursive.
 *
 * @package     tiny_cursive
 * @covers      \cursive_json_func_data
 * @copyright   2026 CTI <info@cursivetechnology.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class externallib_test extends advanced_testcase {
    /**
     * Set up tests.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        // Capture without the consent notice; the notice has tests of its own.
        set_config('notice_enabled', 0, 'tiny_cursive');
    }

    /**
     * Create a Cursive capture with analytics for an external-function test.
     *
     * @param int $courseid Course ID.
     * @param int $cmid Course module ID.
     * @param int $userid Capture owner ID.
     * @param string $modulename Module name.
     * @param int $resourceid Resource or submission ID.
     * @param int $questionid Optional quiz question ID.
     * @return int The Cursive file ID.
     */
    private function create_analytics_capture(
        int $courseid,
        int $cmid,
        int $userid,
        string $modulename,
        int $resourceid,
        int $questionid = 0,
    ): int {
        global $DB;

        $fileid = $DB->insert_record('tiny_cursive_files', (object) [
            'userid' => $userid,
            'cmid' => $cmid,
            'modulename' => $modulename,
            'resourceid' => $resourceid,
            'courseid' => $courseid,
            'filename' => "{$userid}_{$resourceid}_{$cmid}_attempt.json",
            'timemodified' => time(),
            'uploaded' => 1,
            'questionid' => $questionid,
        ]);
        $DB->insert_record('tiny_cursive_user_writing', (object) [
            'file_id' => $fileid,
            'total_time_seconds' => 120,
            'key_count' => 100,
            'keys_per_minute' => 50,
            'character_count' => 90,
            'characters_per_minute' => 45,
            'word_count' => 20,
            'words_per_minute' => 10,
            'backspace_percent' => 5.0,
            'score' => 90.0,
            'copy_behavior' => 0.0,
            'user_agent' => 'phpunit',
        ]);
        $DB->insert_record('tiny_cursive_writing_diff', (object) [
            'file_id' => $fileid,
            'reconstructed_text' => 'Test response',
            'submitted_text' => 'Test response',
            'meta' => '0.75',
        ]);

        return (int) $fileid;
    }

    /**
     * Assert that an external-function call is rejected as cross-user access.
     *
     * @param callable $callback Function call to execute.
     */
    private function assert_cross_user_access_denied(callable $callback): void {
        try {
            $callback();
            $this->fail('Expected required_capability_exception for cross-user analytics access.');
        } catch (required_capability_exception $exception) {
            $this->assertNotEmpty($exception->getMessage());
        }
    }

    /**
     * Test disable_cursive requires tiny/cursive:editsettings capability.
     */
    public function test_disable_cursive_capability(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $this->expectException(required_capability_exception::class);
        cursive_json_func_data::disable_cursive(true);
    }

    /**
     * Test disable_cursive succeeds for admin.
     */
    public function test_disable_cursive_admin(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $this->setAdminUser();
        $result = cursive_json_func_data::disable_cursive(true);
        $this->assertTrue($result);
    }

    /**
     * Test disable_cursive uses constant DB writes regardless of course count, clears overrides, and emits an event.
     */
    public function test_disable_cursive_constant_writes_and_event(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/lib.php');

        $this->setAdminUser();

        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();
        set_config("cursive-{$course1->id}", '1', 'tiny_cursive');

        $sink = $this->redirectEvents();
        $this->assertTrue(cursive_json_func_data::disable_cursive(true));
        $sink->close();

        // Measure DB writes with 2 courses vs 17 courses; writes must remain constant (O(1)).
        $sink = $this->redirectEvents();
        $writesbefore1 = $DB->perf_get_writes();
        $this->assertTrue(cursive_json_func_data::disable_cursive(false));
        $writesfew = $DB->perf_get_writes() - $writesbefore1;
        $events1 = $sink->get_events();
        $sink->close();

        $this->assertSame('0', get_config('tiny_cursive', 'disabledall'));
        $this->assertFalse(get_config('tiny_cursive', "cursive-{$course1->id}"));
        $this->assertTrue(tiny_cursive_status((int) $course1->id));
        $this->assertTrue(tiny_cursive_status((int) $course2->id));
        $this->assertCount(1, $events1);
        $this->assertInstanceOf(\tiny_cursive\event\all_courses_status_updated::class, $events1[0]);
        $this->assertFalse($events1[0]->other['disabled']);
        $this->assertNotEmpty($events1[0]->get_description());
        $this->assertNotEmpty($events1[0]::get_name());
        $this->assertInstanceOf(\moodle_url::class, $events1[0]->get_url());

        // Create many more courses and per-course overrides; DB write count must not scale with course count.
        $extra = [];
        for ($i = 0; $i < 15; $i++) {
            $c = $this->getDataGenerator()->create_course();
            $extra[] = $c;
            set_config("cursive-{$c->id}", '0', 'tiny_cursive');
        }

        $sink = $this->redirectEvents();
        $writesbefore2 = $DB->perf_get_writes();
        $this->assertTrue(cursive_json_func_data::disable_cursive(true));
        $writesmany = $DB->perf_get_writes() - $writesbefore2;
        $events2 = $sink->get_events();
        $sink->close();

        $this->assertSame($writesfew, $writesmany);
        $this->assertSame('1', get_config('tiny_cursive', 'disabledall'));
        $this->assertFalse(tiny_cursive_status((int) $course1->id));
        $this->assertFalse(tiny_cursive_status((int) $extra[0]->id));
        $this->assertCount(1, $events2);
        $this->assertInstanceOf(\tiny_cursive\event\all_courses_status_updated::class, $events2[0]);
        $this->assertTrue($events2[0]->other['disabled']);

        // Per-course override still takes precedence after a site-wide toggle.
        set_config("cursive-{$course1->id}", '1', 'tiny_cursive');
        $this->assertTrue(tiny_cursive_status((int) $course1->id));
        $this->assertFalse(tiny_cursive_status((int) $course2->id));
    }

    /**
     * Test remove_student_submission prevents student deleting another user's records.
     */
    public function test_remove_student_submission_idor_prevention(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student1 = $this->getDataGenerator()->create_user();
        $student2 = $this->getDataGenerator()->create_user();

        $this->getDataGenerator()->enrol_user($student1->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($student2->id, $course->id, 'student');

        // Keep this test independent of capabilities cached in a reused PHPUnit database.
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
        unassign_capability('tiny/cursive:deletesubmission', $studentrole->id);

        // Log in as student1 and attempt to remove student2's submission.
        $this->setUser($student1);

        $this->expectException(required_capability_exception::class);
        cursive_json_func_data::remove_student_submission($course->id, $student2->id, (int) $assign->cmid);
    }

    /**
     * Test a student can delete only their own Cursive submission data.
     */
    public function test_remove_student_submission_own_data(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_user();
        $otherstudent = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($otherstudent->id, $course->id, 'student');

        $fileid = $DB->insert_record('tiny_cursive_files', (object) [
            'userid' => $student->id,
            'cmid' => (int) $assign->cmid,
            'modulename' => 'assign',
            'resourceid' => (int) $assign->cmid,
            'courseid' => $course->id,
            'filename' => "{$student->id}_{$assign->cmid}_{$assign->cmid}_attempt.json",
            'timemodified' => time(),
            'uploaded' => 0,
        ]);

        foreach (['assign', 'assign_autosave', 'assign_autosave'] as $modulename) {
            $DB->insert_record('tiny_cursive_comments', (object) [
                'userid' => $student->id,
                'cmid' => (int) $assign->cmid,
                'modulename' => $modulename,
                'resourceid' => (int) $assign->cmid,
                'courseid' => $course->id,
                'usercomment' => 'Target student draft',
                'questionid' => 0,
                'timemodified' => time(),
            ]);
        }
        $othercommentid = $DB->insert_record('tiny_cursive_comments', (object) [
            'userid' => $otherstudent->id,
            'cmid' => (int) $assign->cmid,
            'modulename' => 'assign_autosave',
            'resourceid' => (int) $assign->cmid,
            'courseid' => $course->id,
            'usercomment' => 'Other student draft',
            'questionid' => 0,
            'timemodified' => time(),
        ]);

        $this->setUser($student);
        $this->assertTrue(cursive_json_func_data::remove_student_submission(
            (int) $course->id,
            (int) $student->id,
            (int) $assign->cmid,
        ));
        $this->assertFalse($DB->record_exists('tiny_cursive_files', ['id' => $fileid]));
        $this->assertEquals(0, $DB->count_records('tiny_cursive_comments', [
            'userid' => $student->id,
            'cmid' => (int) $assign->cmid,
            'resourceid' => (int) $assign->cmid,
            'courseid' => $course->id,
        ]));
        $this->assertTrue($DB->record_exists('tiny_cursive_comments', ['id' => $othercommentid]));
    }

    /**
     * Test autosaved drafts are removed even when the student has no capture file.
     */
    public function test_remove_student_submission_drafts_without_file(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');

        $this->setUser($student);
        $this->assertFalse(cursive_json_func_data::remove_student_submission(
            (int) $course->id,
            (int) $student->id,
            (int) $assign->cmid,
        ));

        $DB->insert_record('tiny_cursive_comments', (object) [
            'userid' => $student->id,
            'cmid' => (int) $assign->cmid,
            'modulename' => 'assign_autosave',
            'resourceid' => (int) $assign->cmid,
            'courseid' => $course->id,
            'usercomment' => 'Draft with no capture file',
            'questionid' => 0,
            'timemodified' => time(),
        ]);

        $this->assertTrue(cursive_json_func_data::remove_student_submission(
            (int) $course->id,
            (int) $student->id,
            (int) $assign->cmid,
        ));
        $this->assertEquals(0, $DB->count_records('tiny_cursive_comments', [
            'userid' => $student->id,
            'cmid' => (int) $assign->cmid,
        ]));
    }

    /**
     * Test an editing teacher can delete another user's Cursive submission data.
     */
    public function test_remove_student_submission_teacher_can_delete_student_data(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $teacher = $this->getDataGenerator()->create_user();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');

        $fileids = [];
        foreach (['first', 'second'] as $suffix) {
            $fileids[] = $DB->insert_record('tiny_cursive_files', (object) [
                'userid' => $student->id,
                'cmid' => (int) $assign->cmid,
                'modulename' => 'assign',
                'resourceid' => (int) $assign->cmid,
                'courseid' => $course->id,
                'filename' => "{$student->id}_{$assign->cmid}_{$suffix}_attempt.json",
                'timemodified' => time(),
                'uploaded' => 0,
            ]);
        }

        $this->setUser($teacher);
        $this->assertTrue(cursive_json_func_data::remove_student_submission(
            (int) $course->id,
            (int) $student->id,
            (int) $assign->cmid,
        ));
        foreach ($fileids as $fileid) {
            $this->assertFalse($DB->record_exists('tiny_cursive_files', ['id' => $fileid]));
        }
    }

    /**
     * Test the destructive capability is not granted to the student archetype.
     */
    public function test_delete_submission_capability_assignment(): void {
        global $CFG;

        $capabilities = [];
        require($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/db/access.php');
        $definition = $capabilities['tiny/cursive:deletesubmission'];

        $this->assertSame(RISK_DATALOSS, $definition['riskbitmask']);
        $this->assertSame('write', $definition['captype']);
        $this->assertArrayHasKey('editingteacher', $definition['archetypes']);
        $this->assertArrayNotHasKey('student', $definition['archetypes']);
    }

    /**
     * Test tiny/cursive:view declares RISK_PERSONAL and is not granted to students.
     */
    public function test_view_capability_risk_personal(): void {
        global $CFG, $DB;

        $capabilities = [];
        require($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/db/access.php');
        $definition = $capabilities['tiny/cursive:view'];

        $this->assertSame(RISK_PERSONAL, $definition['riskbitmask']);
        $this->assertSame('read', $definition['captype']);
        $this->assertSame(CONTEXT_MODULE, $definition['contextlevel']);
        $this->assertArrayHasKey('manager', $definition['archetypes']);
        $this->assertArrayHasKey('editingteacher', $definition['archetypes']);
        $this->assertArrayNotHasKey('student', $definition['archetypes']);
        $this->assertSame(
            RISK_PERSONAL,
            (int) $DB->get_field('capabilities', 'riskbitmask', ['name' => 'tiny/cursive:view'], MUST_EXIST)
        );
    }

    /**
     * Test cursive_get_analytics rejects invalid fileid or unauthorized access.
     */
    public function test_cursive_get_analytics_idor_prevention(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student1 = $this->getDataGenerator()->create_user();
        $student2 = $this->getDataGenerator()->create_user();

        $this->getDataGenerator()->enrol_user($student1->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($student2->id, $course->id, 'student');

        // Create a file record for student2.
        $fileid = $DB->insert_record('tiny_cursive_files', (object) [
            'userid' => $student2->id,
            'cmid' => (int) $assign->cmid,
            'modulename' => 'assign',
            'resourceid' => (int) $assign->cmid,
            'courseid' => $course->id,
            'filename' => "{$student2->id}_{$assign->cmid}_{$assign->cmid}_attempt.json",
            'timemodified' => time(),
            'uploaded' => 0,
        ]);

        // Student1 should not be able to get student2's analytics.
        $this->setUser($student1);
        $this->expectException(required_capability_exception::class);
        cursive_json_func_data::cursive_get_analytics((int) $assign->cmid, $fileid);
    }

    /**
     * Test a teacher in one course cannot download another user's data from a different course.
     */
    public function test_json_download_cross_course_authorization(): void {
        $teachercourse = $this->getDataGenerator()->create_course();
        $victimcourse = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('assign', ['course' => $teachercourse->id]);
        $victimassign = $this->getDataGenerator()->create_module('assign', ['course' => $victimcourse->id]);
        $attacker = $this->getDataGenerator()->create_user();
        $victim = $this->getDataGenerator()->create_user();

        $this->getDataGenerator()->enrol_user($attacker->id, $teachercourse->id, 'editingteacher');
        $this->getDataGenerator()->enrol_user($attacker->id, $victimcourse->id, 'student');
        $this->getDataGenerator()->enrol_user($victim->id, $victimcourse->id, 'student');

        $this->setUser($attacker);
        $victimcontext = \context_module::instance((int) $victimassign->cmid);
        $this->assertTrue(has_capability('tiny/cursive:writingreport', $victimcontext));
        $this->assertFalse(has_capability('tiny/cursive:view', $victimcontext));
        $this->expectException(required_capability_exception::class);
        helper::require_json_download_access((int) $victimassign->cmid, (int) $victim->id);
    }

    /**
     * Test replay JSON cannot be read from another student's filename.
     */
    public function test_reply_json_idor_prevention(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $attacker = $this->getDataGenerator()->create_user();
        $victim = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($attacker->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($victim->id, $course->id, 'student');

        $filename = "{$victim->id}_{$assign->cmid}_{$assign->cmid}_attempt.json";
        $DB->insert_record('tiny_cursive_files', (object) [
            'userid' => $victim->id,
            'cmid' => (int) $assign->cmid,
            'modulename' => 'assign',
            'resourceid' => (int) $assign->cmid,
            'courseid' => $course->id,
            'filename' => $filename,
            'content' => '{"payload":[]}',
            'timemodified' => time(),
            'uploaded' => 0,
        ]);

        $this->setUser($attacker);
        $this->expectException(required_capability_exception::class);
        cursive_json_func_data::cursive_get_reply_json($filename);
    }

    /**
     * Test analytics handles users with multiple files without a multiple-record debugging notice.
     */
    public function test_cursive_get_analytics_multiple_files(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');

        $firstfileid = $DB->insert_record('tiny_cursive_files', (object) [
            'userid' => $student->id,
            'cmid' => (int) $assign->cmid,
            'modulename' => 'assign',
            'resourceid' => (int) $assign->cmid,
            'courseid' => $course->id,
            'filename' => "{$student->id}_first_attempt.json",
            'timemodified' => time(),
            'uploaded' => 0,
        ]);
        $secondfileid = $DB->insert_record('tiny_cursive_files', (object) [
            'userid' => $student->id,
            'cmid' => (int) $assign->cmid,
            'modulename' => 'assign',
            'resourceid' => (int) $assign->cmid + 1,
            'courseid' => $course->id,
            'filename' => "{$student->id}_second_attempt.json",
            'timemodified' => time(),
            'uploaded' => 0,
        ]);
        $DB->insert_record('tiny_cursive_user_writing', (object) [
            'file_id' => $secondfileid,
            'total_time_seconds' => 60,
            'key_count' => 100,
            'keys_per_minute' => 100,
            'character_count' => 100,
            'characters_per_minute' => 100,
            'word_count' => 20,
            'words_per_minute' => 20,
            'backspace_percent' => 1,
            'score' => 90,
            'copy_behavior' => 0,
            'user_agent' => 'phpunit',
        ]);

        $this->setUser($student);
        $result = cursive_json_func_data::cursive_get_analytics((int) $assign->cmid, $secondfileid);
        $data = json_decode($result['data']);

        $this->assertNotEquals($firstfileid, $secondfileid);
        $this->assertEquals(0, $data->first_file);
        $this->assertDebuggingNotCalled();
    }

    /**
     * Test the forum analytics fallback handles a missing resource without PHP warnings.
     */
    public function test_get_forum_comment_link_missing_resource(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $DB->insert_record('tiny_cursive_files', (object) [
            'userid' => $student->id,
            'cmid' => (int) $forum->cmid,
            'modulename' => 'forum',
            'resourceid' => 1,
            'courseid' => $course->id,
            'filename' => "{$student->id}_1_{$forum->cmid}_attempt.json",
            'timemodified' => time(),
            'uploaded' => 0,
        ]);

        $this->setUser($student);
        $result = cursive_json_func_data::get_forum_comment_link(999999, 'forum', (int) $forum->cmid);
        $decoded = json_decode($result, true);

        $this->assertSame('comments', $decoded['usercomment']);
        $this->assertDebuggingNotCalled();
    }

    /**
     * Test forum analytics exposes only the current student's comments and files.
     */
    public function test_get_forum_comment_link_student_data_isolation(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $course->id]);
        $student1 = $this->getDataGenerator()->create_user();
        $student2 = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student1->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($student2->id, $course->id, 'student');
        $resourceid = 12345;

        foreach ([$student1, $student2] as $student) {
            $DB->insert_record('tiny_cursive_files', (object) [
                'userid' => $student->id,
                'cmid' => (int) $forum->cmid,
                'modulename' => 'forum',
                'resourceid' => $resourceid,
                'courseid' => $course->id,
                'filename' => "{$student->id}_{$resourceid}_{$forum->cmid}_attempt.json",
                'timemodified' => time(),
                'uploaded' => 0,
            ]);
            $DB->insert_record('tiny_cursive_comments', (object) [
                'userid' => $student->id,
                'cmid' => (int) $forum->cmid,
                'modulename' => 'forum',
                'resourceid' => $resourceid,
                'courseid' => $course->id,
                'usercomment' => "comment-{$student->id}",
                'timemodified' => time(),
            ]);
        }

        $this->setUser($student1);
        $decoded = json_decode(cursive_json_func_data::get_forum_comment_link(
            $resourceid,
            'forum',
            (int) $forum->cmid,
        ), true);

        $this->assertCount(1, $decoded['usercomment']);
        $this->assertSame((int) $student1->id, (int) $decoded['usercomment'][0]['userid']);
        $this->assertSame((int) $student1->id, (int) $decoded['data']['userid']);
        $this->assertSame("comment-{$student1->id}", $decoded['usercomment'][0]['usercomment']);
        $this->assertSame(
            "{$student1->id}_{$resourceid}_{$forum->cmid}_attempt.json",
            $decoded['data']['filename'],
        );

        // A student with no capture for the resource gets a clean, empty data object.
        $student3 = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student3->id, $course->id, 'student');
        $this->setUser($student3);
        $decoded = json_decode(cursive_json_func_data::get_forum_comment_link(
            $resourceid,
            'forum',
            (int) $forum->cmid,
        ), true);
        $this->assertSame('comments', $decoded['usercomment']);
        $this->assertSame(['first_file' => 0], $decoded['data']);
        $this->assertDebuggingNotCalled();
    }

    /**
     * Test the PDF annotation update rejects non-PDF activity modules.
     */
    public function test_update_pdf_annote_id_rejects_non_pdf_module(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $this->expectException(invalid_parameter_exception::class);
        cursive_json_func_data::update_pdf_annote_id(
            (int) $assign->cmid,
            (int) $student->id,
            (int) $course->id,
            'assign',
            123,
        );
    }

    /**
     * Test resubmit_payload_data prevents modifying another user's file.
     */
    public function test_resubmit_payload_data_idor_prevention(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student1 = $this->getDataGenerator()->create_user();
        $student2 = $this->getDataGenerator()->create_user();

        $this->getDataGenerator()->enrol_user($student1->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($student2->id, $course->id, 'student');

        $fileid = $DB->insert_record('tiny_cursive_files', (object) [
            'userid' => $student2->id,
            'cmid' => (int) $assign->cmid,
            'modulename' => 'assign',
            'resourceid' => (int) $assign->cmid,
            'courseid' => $course->id,
            'filename' => "{$student2->id}_{$assign->cmid}_{$assign->cmid}_attempt.json",
            'timemodified' => time(),
            'uploaded' => 1,
        ]);

        // Student1 tries to trigger resubmit on student2's file.
        $this->setUser($student1);
        $this->expectException(required_capability_exception::class);
        cursive_json_func_data::resubmit_payload_data($fileid, (int) $assign->cmid);
    }

    /**
     * Test get_user_list requires tiny/cursive:view capability and returns enrolled users.
     */
    public function test_get_user_list_enrolled_only(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $teacher = $this->getDataGenerator()->create_user();
        $student = $this->getDataGenerator()->create_user();

        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');

        // Student lacks tiny/cursive:view capability.
        $this->setUser($student);
        try {
            cursive_json_func_data::get_user_list(0, (int) $course->id);
            $this->fail('Expected required_capability_exception was not thrown for student');
        } catch (required_capability_exception $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        // Teacher has permission.
        $this->setUser($teacher);
        $result = cursive_json_func_data::get_user_list(0, (int) $course->id);
        $this->assertIsString($result);
        $decoded = json_decode($result, true);
        $this->assertIsArray($decoded);
    }

    /**
     * Test get_module_list requires tiny/cursive:view capability.
     */
    public function test_get_module_list_by_course(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');

        $this->setUser($teacher);
        $result = cursive_json_func_data::get_module_list(0, (int) $course->id);
        $this->assertIsString($result);
        $decoded = json_decode($result, true);
        $this->assertIsArray($decoded);
    }

    // Acceptance-criteria tests for the V-1 / V-2 / V-3 security fix
    // (course-context capability check, clean error on bad id, PARAM_INT guard).

    /**
     * AC-1a: get_user_list — a user whose tiny/cursive:view is granted only at
     * the module level (not the course level) must NOT be able to enumerate all
     * enrolled users of the course.
     *
     * Before the fix the function called get_record('course_modules', IGNORE_MULTIPLE)
     * and checked the capability on whatever module the DB returned first.
     * A module-level-only grant on that module therefore passed the check while
     * returning course-wide data — a broken-access-control bypass.
     * After the fix the check is on context_course, so a module-only grant fails.
     */
    public function test_get_user_list_module_only_grant_is_refused(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $gen    = $this->getDataGenerator();
        $course = $gen->create_course();
        $assign = $gen->create_module('assign', ['course' => $course->id]);
        $user   = $gen->create_user();
        $gen->enrol_user($user->id, $course->id, 'student'); // Enrolled without view capability.

        // Grant tiny/cursive:view on the single module only (not the course).
        $roleid = $gen->create_role();
        assign_capability(
            'tiny/cursive:view',
            CAP_ALLOW,
            $roleid,
            \context_module::instance((int) $assign->cmid)->id,
        );
        role_assign($roleid, $user->id, \context_module::instance((int) $assign->cmid)->id);

        $this->setUser($user);
        $this->expectException(\required_capability_exception::class);
        cursive_json_func_data::get_user_list(0, (int) $course->id);
    }

    /**
     * AC-1b: get_module_list — same module-only grant must be refused for the
     * course-wide module list, for the same reason as AC-1a.
     */
    public function test_get_module_list_module_only_grant_is_refused(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $gen    = $this->getDataGenerator();
        $course = $gen->create_course();
        $assign = $gen->create_module('assign', ['course' => $course->id]);
        $user   = $gen->create_user();
        $gen->enrol_user($user->id, $course->id, 'student');

        $roleid = $gen->create_role();
        assign_capability(
            'tiny/cursive:view',
            CAP_ALLOW,
            $roleid,
            \context_module::instance((int) $assign->cmid)->id,
        );
        role_assign($roleid, $user->id, \context_module::instance((int) $assign->cmid)->id);

        $this->setUser($user);
        $this->expectException(\required_capability_exception::class);
        cursive_json_func_data::get_module_list(0, (int) $course->id);
    }

    /**
     * AC-1c: cursive_filtered_writing_func — module-only grant refused.
     */
    public function test_cursive_filtered_writing_module_only_grant_is_refused(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $gen    = $this->getDataGenerator();
        $course = $gen->create_course();
        $assign = $gen->create_module('assign', ['course' => $course->id]);
        $user   = $gen->create_user();
        $gen->enrol_user($user->id, $course->id, 'student');

        $roleid = $gen->create_role();
        assign_capability(
            'tiny/cursive:view',
            CAP_ALLOW,
            $roleid,
            \context_module::instance((int) $assign->cmid)->id,
        );
        role_assign($roleid, $user->id, \context_module::instance((int) $assign->cmid)->id);

        $this->setUser($user);
        $this->expectException(\required_capability_exception::class);
        cursive_json_func_data::cursive_filtered_writing_func((int) $course->id);
    }

    /**
     * AC-2a: get_user_list with an unknown course id must throw a clean
     * dml_missing_record_exception — not a PHP fatal / TypeError from
     * accessing a property on false.
     */
    public function test_get_user_list_unknown_courseid_throws_clean_exception(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $this->setAdminUser();
        $this->expectException(\dml_missing_record_exception::class);
        cursive_json_func_data::get_user_list(0, 999999999);
    }

    /**
     * AC-2b: get_module_list with an unknown course id — same clean exception.
     */
    public function test_get_module_list_unknown_courseid_throws_clean_exception(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $this->setAdminUser();
        $this->expectException(\dml_missing_record_exception::class);
        cursive_json_func_data::get_module_list(0, 999999999);
    }

    /**
     * AC-2c: cursive_filtered_writing_func with an unknown course id — clean exception.
     */
    public function test_cursive_filtered_writing_unknown_courseid_throws_clean_exception(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $this->setAdminUser();
        $this->expectException(\dml_missing_record_exception::class);
        cursive_json_func_data::cursive_filtered_writing_func(999999999);
    }

    /**
     * AC-3: cursive_filtered_writing_func with a non-numeric string id ("abc")
     * must be rejected by validate_parameters() with invalid_parameter_exception
     * before it reaches any database call.
     *
     * Before the fix the parameter was declared PARAM_TEXT so "abc" passed
     * validate_parameters() and reached get_record(). After the fix it is
     * PARAM_INT so the framework rejects it immediately.
     */
    public function test_cursive_filtered_writing_non_numeric_id_rejected(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $this->setAdminUser();
        $this->expectException(\invalid_parameter_exception::class);
        // Passing a string where PARAM_INT is declared must fail in validate_parameters().
        cursive_json_func_data::cursive_filtered_writing_func('abc');
    }

    /**
     * Test cursive_approve_token requires tiny/cursive:editsettings.
     */
    public function test_cursive_approve_token_capability(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $this->expectException(required_capability_exception::class);
        cursive_json_func_data::cursive_approve_token_func('dummy_token');
    }

    /**
     * Test cursive_user_comments_func stores user comment correctly.
     */
    public function test_cursive_user_comments_func(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');

        $this->setUser($student);
        $result = cursive_json_func_data::cursive_user_comments_func(
            'assign',
            (int) $assign->cmid,
            (int) $assign->cmid,
            (int) $course->id,
            'My feedback comment',
            time(),
            ''
        );

        $this->assertTrue($result);
        $comment = $DB->get_record('tiny_cursive_comments', [
            'userid' => $student->id,
            'cmid' => (int) $assign->cmid,
        ]);
        $this->assertNotEmpty($comment);
        $this->assertEquals('My feedback comment', $comment->usercomment);
    }

    /**
     * Test get_comment_link rejects non-quiz modulename with invalid_parameter_exception.
     */
    public function test_get_comment_link_quiz_validation(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');

        $this->setUser($teacher);
        $this->expectException(invalid_parameter_exception::class);
        cursive_json_func_data::get_comment_link((int) $assign->cmid, 'assign', (int) $assign->cmid, 0, (int) $teacher->id);
    }

    /**
     * Test assignment analytics permit own and teacher access but reject another student.
     */
    public function test_get_user_list_submission_stats_ownership(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student1 = $this->getDataGenerator()->create_user();
        $student2 = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student1->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($student2->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->create_analytics_capture(
            (int) $course->id,
            (int) $assign->cmid,
            (int) $student1->id,
            'assign',
            (int) $assign->cmid,
        );

        $this->setUser($student1);
        $own = json_decode(cursive_json_func_data::get_user_list_submission_stats(
            (int) $student1->id,
            'assign',
            (int) $assign->cmid,
        ), true);
        $this->assertSame((int) $student1->id, (int) $own['res']['userid']);

        $this->setUser($student2);
        $this->assert_cross_user_access_denied(static function () use ($student1, $assign): void {
            cursive_json_func_data::get_user_list_submission_stats(
                (int) $student1->id,
                'assign',
                (int) $assign->cmid,
            );
        });

        $this->setUser($teacher);
        $teacherresult = json_decode(cursive_json_func_data::get_user_list_submission_stats(
            (int) $student1->id,
            'assign',
            (int) $assign->cmid,
        ), true);
        $this->assertSame((int) $student1->id, (int) $teacherresult['res']['userid']);
    }

    /**
     * Test lesson analytics permit own and teacher access but reject another student.
     */
    public function test_get_lesson_submission_data_ownership(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $this->setAdminUser();
        $lesson = $this->getDataGenerator()->create_module('lesson', ['course' => $course->id]);
        $student1 = $this->getDataGenerator()->create_user();
        $student2 = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student1->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($student2->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->create_analytics_capture(
            (int) $course->id,
            (int) $lesson->cmid,
            (int) $student1->id,
            'lesson',
            (int) $lesson->cmid,
        );

        $this->setUser($student1);
        $own = json_decode(cursive_json_func_data::get_lesson_submission_data(
            (int) $student1->id,
            'lesson',
            (int) $lesson->cmid,
        ), true);
        $this->assertSame((int) $student1->id, (int) $own['res']['userid']);

        $this->setUser($student2);
        $this->assert_cross_user_access_denied(static function () use ($student1, $lesson): void {
            cursive_json_func_data::get_lesson_submission_data(
                (int) $student1->id,
                'lesson',
                (int) $lesson->cmid,
            );
        });

        $this->setUser($teacher);
        $teacherresult = json_decode(cursive_json_func_data::get_lesson_submission_data(
            (int) $student1->id,
            'lesson',
            (int) $lesson->cmid,
        ), true);
        $this->assertSame((int) $student1->id, (int) $teacherresult['res']['userid']);
    }

    /**
     * Test quiz analytics permit own and teacher access but reject another student.
     */
    public function test_get_comment_link_ownership(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $student1 = $this->getDataGenerator()->create_user();
        $student2 = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student1->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($student2->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $attemptid = 1234;
        $questionid = 5678;
        $this->create_analytics_capture(
            (int) $course->id,
            (int) $quiz->cmid,
            (int) $student1->id,
            'quiz',
            $attemptid,
            $questionid,
        );

        $this->setUser($student1);
        $own = json_decode(cursive_json_func_data::get_comment_link(
            $attemptid,
            'quiz',
            (int) $quiz->cmid,
            $questionid,
            (int) $student1->id,
        ), true);
        $this->assertNotEmpty($own['data']['filename']);

        $this->setUser($student2);
        $this->assert_cross_user_access_denied(static function () use (
            $attemptid,
            $quiz,
            $questionid,
            $student1,
        ): void {
            cursive_json_func_data::get_comment_link(
                $attemptid,
                'quiz',
                (int) $quiz->cmid,
                $questionid,
                (int) $student1->id,
            );
        });

        $this->setUser($teacher);
        $teacherresult = json_decode(cursive_json_func_data::get_comment_link(
            $attemptid,
            'quiz',
            (int) $quiz->cmid,
            $questionid,
            (int) $student1->id,
        ), true);
        $this->assertNotEmpty($teacherresult['data']['filename']);
    }

    /**
     * A question can be found by its slot, but only in the named user's own attempt at this quiz.
     */
    public function test_get_comment_link_by_slot(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $quizgen = $gen->get_plugin_generator('mod_quiz');
        $quiz = $quizgen->create_instance(['course' => $course->id, 'sumgrades' => 2]);
        $otherquiz = $quizgen->create_instance(['course' => $course->id, 'sumgrades' => 1]);
        $questiongen = $gen->get_plugin_generator('core_question');
        $category = $questiongen->create_question_category();
        $questions = [];
        foreach ([1, 2] as $slot) {
            $questions[$slot] = $questiongen->create_question('essay', null, ['category' => $category->id]);
            quiz_add_quiz_question($questions[$slot]->id, $quiz);
        }
        $student = $gen->create_and_enrol($course, 'student');
        $other = $gen->create_and_enrol($course, 'student');
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $this->setUser($student);
        $attempt = $quizgen->create_attempt($quiz->id, $student->id);
        $this->create_analytics_capture(
            (int) $course->id,
            (int) $quiz->cmid,
            (int) $student->id,
            'quiz',
            (int) $attempt->id,
            (int) $questions[2]->id,
        );

        $this->setUser($teacher);
        $fetch = static fn(int $cmid, int $userid, int $slot): array => json_decode(
            cursive_json_func_data::get_comment_link((int) $attempt->id, 'quiz', $cmid, 0, $userid, $slot),
            true
        )['data'];

        $found = $fetch((int) $quiz->cmid, (int) $student->id, 2);
        $this->assertNotEmpty($found['filename']);
        $this->assertEquals($questions[2]->id, $found['questionid']);
        // Nothing was captured in the first question, and the attempt is not another user's or quiz's.
        $this->assertEmpty($fetch((int) $quiz->cmid, (int) $student->id, 1)['filename']);
        $this->assertEmpty($fetch((int) $quiz->cmid, (int) $other->id, 2)['filename']);
        $this->assertEmpty($fetch((int) $otherquiz->cmid, (int) $student->id, 2)['filename']);
    }

    /**
     * Test workshop analytics enforce ownership against the target user across shared cmid captures.
     */
    public function test_get_workshop_submission_ownership(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $this->setAdminUser();
        $workshop = $this->getDataGenerator()->create_module('workshop', ['course' => $course->id]);
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student1 = $this->getDataGenerator()->create_user();
        $student2 = $this->getDataGenerator()->create_user();
        $student3 = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student1->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($student2->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($student3->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');

        // Workshop submission captures use resourceid = cmid, so all students share the same tuple.
        $resourceid = (int) $workshop->cmid;
        $this->create_analytics_capture(
            (int) $course->id,
            (int) $workshop->cmid,
            (int) $student1->id,
            'workshop',
            $resourceid,
        );
        $this->create_analytics_capture(
            (int) $course->id,
            (int) $workshop->cmid,
            (int) $student2->id,
            'workshop',
            $resourceid,
        );

        // Earliest-file student can read own data (with own userid or omitted/0 userid).
        $this->setUser($student1);
        $own = json_decode(cursive_json_func_data::get_workshop_submission(
            $resourceid,
            0,
            'workshop',
            (int) $workshop->cmid,
        ), true);
        $this->assertSame((int) $student1->id, (int) $own['data']['userid']);

        $ownexplicit = json_decode(cursive_json_func_data::get_workshop_submission(
            $resourceid,
            (int) $student1->id,
            'workshop',
            (int) $workshop->cmid,
        ), true);
        $this->assertSame((int) $student1->id, (int) $ownexplicit['data']['userid']);

        // Earliest-file student must not be able to request a peer's submission analytics.
        $this->assert_cross_user_access_denied(static function () use ($resourceid, $student2, $workshop): void {
            cursive_json_func_data::get_workshop_submission(
                $resourceid,
                (int) $student2->id,
                'workshop',
                (int) $workshop->cmid,
            );
        });

        // Second student with no/0 userid gets only their own data, and cannot request peer data.
        $this->setUser($student2);
        $student2own = json_decode(cursive_json_func_data::get_workshop_submission(
            $resourceid,
            0,
            'workshop',
            (int) $workshop->cmid,
        ), true);
        $this->assertSame((int) $student2->id, (int) $student2own['data']['userid']);

        $this->assert_cross_user_access_denied(static function () use ($resourceid, $student1, $workshop): void {
            cursive_json_func_data::get_workshop_submission(
                $resourceid,
                (int) $student1->id,
                'workshop',
                (int) $workshop->cmid,
            );
        });

        // Student without any capture gets empty data (fallback query must also filter by own userid).
        $this->setUser($student3);
        $student3empty = json_decode(cursive_json_func_data::get_workshop_submission(
            $resourceid,
            0,
            'workshop',
            (int) $workshop->cmid,
        ), true);
        $this->assertArrayNotHasKey('filename', $student3empty['data']);
        $this->assertArrayNotHasKey('userid', $student3empty['data']);

        $this->assert_cross_user_access_denied(static function () use ($resourceid, $student1, $workshop): void {
            cursive_json_func_data::get_workshop_submission(
                $resourceid,
                (int) $student1->id,
                'workshop',
                (int) $workshop->cmid,
            );
        });

        // Teacher with tiny/cursive:view can read any student's data, and missing student returns empty.
        $this->setUser($teacher);
        $teacherforstudent1 = json_decode(cursive_json_func_data::get_workshop_submission(
            $resourceid,
            (int) $student1->id,
            'workshop',
            (int) $workshop->cmid,
        ), true);
        $this->assertSame((int) $student1->id, (int) $teacherforstudent1['data']['userid']);

        $teacherforstudent2 = json_decode(cursive_json_func_data::get_workshop_submission(
            $resourceid,
            (int) $student2->id,
            'workshop',
            (int) $workshop->cmid,
        ), true);
        $this->assertSame((int) $student2->id, (int) $teacherforstudent2['data']['userid']);

        $teacherforstudent3 = json_decode(cursive_json_func_data::get_workshop_submission(
            $resourceid,
            (int) $student3->id,
            'workshop',
            (int) $workshop->cmid,
        ), true);
        $this->assertArrayNotHasKey('filename', $teacherforstudent3['data']);
        $this->assertArrayNotHasKey('userid', $teacherforstudent3['data']);

        $teacherunspecified = json_decode(cursive_json_func_data::get_workshop_submission(
            $resourceid,
            0,
            'workshop',
            (int) $workshop->cmid,
        ), true);
        $this->assertSame((int) $student1->id, (int) $teacherunspecified['data']['userid']);

        // Reject mismatched modulename or non-workshop course module.
        $this->expectException(invalid_parameter_exception::class);
        cursive_json_func_data::get_workshop_submission(
            (int) $assign->cmid,
            (int) $student1->id,
            'workshop',
            (int) $assign->cmid,
        );
    }

    /**
     * Test web token generation requires system-level plugin administration capability.
     */
    public function test_generate_webtoken_capability(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);
        try {
            cursive_json_func_data::generate_webtoken();
            $this->fail('Expected required_capability_exception for web token generation.');
        } catch (required_capability_exception $exception) {
            $this->assertNotEmpty($exception->getMessage());
        }

        $this->setAdminUser();
        $result = cursive_json_func_data::generate_webtoken();
        $this->assertArrayHasKey('token', $result);
    }

    /**
     * Test store_user_writing inserts and updates telemetry records.
     */
    public function test_store_user_writing_and_update(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_user();

        $fileid = $DB->insert_record('tiny_cursive_files', (object) [
            'userid' => $student->id,
            'cmid' => (int) $assign->cmid,
            'modulename' => 'assign',
            'resourceid' => (int) $assign->cmid,
            'courseid' => $course->id,
            'filename' => "{$student->id}_{$assign->cmid}_{$assign->cmid}_attempt.json",
            'timemodified' => time(),
            'uploaded' => 0,
        ]);

        $this->setAdminUser();

        $res1 = cursive_json_func_data::store_user_writing(
            (int) $student->id,
            $fileid,
            120,
            60,
            120.0,
            130,
            130.0,
            25,
            25.0,
            5.2,
            0.0,
            95.5,
            'desktop'
        );

        $this->assertIsArray($res1);
        $this->assertTrue($DB->record_exists('tiny_cursive_user_writing', ['file_id' => $fileid]));

        // Update existing record.
        $res2 = cursive_json_func_data::store_user_writing(
            (int) $student->id,
            $fileid,
            240,
            120,
            120.0,
            260,
            130.0,
            50,
            25.0,
            4.0,
            0.0,
            98.0,
            'desktop'
        );
        $this->assertIsArray($res2);
        $record = $DB->get_record('tiny_cursive_user_writing', ['file_id' => $fileid]);
        $this->assertEquals(240, $record->character_count);
        $this->assertEquals(98.0, $record->score);
    }

    /**
     * Test cursive_store_writing_differencs and cursive_get_writing_differencs with IDOR protection.
     */
    public function test_cursive_writing_differences_and_idor(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student1 = $this->getDataGenerator()->create_user();
        $student2 = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();

        $this->getDataGenerator()->enrol_user($student1->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($student2->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');

        $fileid = $DB->insert_record('tiny_cursive_files', (object) [
            'userid' => $student1->id,
            'cmid' => (int) $assign->cmid,
            'modulename' => 'assign',
            'resourceid' => (int) $assign->cmid,
            'courseid' => $course->id,
            'filename' => "{$student1->id}_{$assign->cmid}_{$assign->cmid}_attempt.json",
            'timemodified' => time(),
            'uploaded' => 0,
        ]);

        // Store diff as admin.
        $this->setAdminUser();
        $storeresult = cursive_json_func_data::cursive_store_writing_differencs(
            $fileid,
            'Reconstructed text',
            'Submitted text',
            'meta'
        );
        $this->assertIsArray($storeresult);
        $this->assertTrue($DB->record_exists('tiny_cursive_writing_diff', ['file_id' => $fileid]));

        // Student2 attempting to view Student1's diff throws exception.
        $this->setUser($student2);
        try {
            cursive_json_func_data::cursive_get_writing_differencs($fileid);
            $this->fail('Expected required_capability_exception was not thrown for unauthorized student');
        } catch (required_capability_exception $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        // Student1 viewing their own diff succeeds.
        $this->setUser($student1);
        $studentresult = cursive_json_func_data::cursive_get_writing_differencs($fileid);
        $this->assertIsArray($studentresult);
        $this->assertArrayHasKey('data', $studentresult);

        // Teacher viewing Student1's diff succeeds.
        $this->setUser($teacher);
        $teacherresult = cursive_json_func_data::cursive_get_writing_differencs($fileid);
        $this->assertIsArray($teacherresult);
        $this->assertArrayHasKey('data', $teacherresult);
    }

    /**
     * Test get_guidance_state capability resolution for student vs teacher.
     */
    public function test_get_guidance_state(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $context = \context_module::instance((int) $assign->cmid);
        $student = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();

        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');

        // Student cannot view guidance.
        $this->setUser($student);
        $studentstate = cursive_json_func_data::get_guidance_state((int) $context->id);
        $this->assertFalse($studentstate['canviewguidance']);
        $this->assertFalse($studentstate['showguidance']);

        // Teacher can view guidance.
        $this->setUser($teacher);
        $teacherstate = cursive_json_func_data::get_guidance_state((int) $context->id);
        $this->assertTrue($teacherstate['canviewguidance']);
    }

    /**
     * Test cursive_get_config returns expected configuration structure.
     */
    public function test_cursive_get_config(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');

        $this->setUser($student);
        $config = cursive_json_func_data::cursive_get_config((int) $course->id, (int) $assign->cmid);
        $this->assertIsArray($config);
        $this->assertArrayHasKey('status', $config);
        $this->assertArrayHasKey('userid', $config);
        $this->assertArrayHasKey('apikey_status', $config);
        $this->assertArrayHasKey('canbypasspaste', $config);
    }

    /**
     * Test write_local_to_json rejects invalid payloads and oversized/markup keys while allowing valid events.
     */
    public function test_write_local_to_json_validates_capture_events(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($student);

        // Valid single-character '<' keystroke and Paste/mouseDown events succeed and escape tags in stored JSON.
        $validevents = json_encode([
            [
                'event' => 'keyDown',
                'key' => '<',
                'keyCode' => 188,
                'unixTimestamp' => 1700000000000,
                'rePosition' => 0,
                'extraUnexpectedProp' => 'strip-me',
            ],
            [
                'event' => 'mouseDown',
                'key' => null,
                'unixTimestamp' => 1700000000100,
                'rePosition' => 1,
            ],
            [
                'event' => 'Paste',
                'key' => 'v',
                'unixTimestamp' => 1700000000200,
                'pastedContent' => '<img src=x>',
            ],
            [
                'event' => 'keyDown',
                'key' => '👍🏽',
                'keyCode' => 0,
                'unixTimestamp' => 1700000000250,
            ],
        ]);

        $originaltext = 'Checking replay output: x < y and <img/src=x/on>';
        $filename = cursive_json_func_data::write_local_to_json(
            (int) $assign->cmid,
            '<',
            188,
            'keyDown',
            (int) $assign->cmid,
            'assign',
            'id_onlinetext_editor',
            $validevents,
            $originaltext
        );

        $record = $DB->get_record('tiny_cursive_files', ['filename' => $filename], '*', MUST_EXIST);
        $this->assertStringNotContainsString('<img', $record->content);
        $this->assertStringNotContainsString('extraUnexpectedProp', $record->content);
        $decoded = json_decode($record->content, true);
        $this->assertCount(4, $decoded);
        $this->assertSame('<', $decoded[0]['key']);
        $this->assertSame('👍🏽', $decoded[3]['key']);
        $this->assertArrayNotHasKey('extraUnexpectedProp', $decoded[0]);
        $this->assertSame($originaltext, $record->original_content);

        // Verify reply JSON and autosave endpoints return content with '<' without failing return validation.
        $replyresult = \core_external\external_api::clean_returnvalue(
            cursive_json_func_data::cursive_get_reply_json_returns(),
            cursive_json_func_data::cursive_get_reply_json($filename)
        );
        $this->assertSame(s($originaltext), $replyresult['original']);

        // Legacy unescaped DB content with literal '<' is also re-encoded safely for PARAM_TEXT return validation.
        $DB->set_field(
            'tiny_cursive_files',
            'content',
            '[{"event":"Paste","key":"v","unixTimestamp":1700000000200,"pastedContent":"<img src=x>"}]',
            ['id' => $record->id]
        );
        $legacyreply = \core_external\external_api::clean_returnvalue(
            cursive_json_func_data::cursive_get_reply_json_returns(),
            cursive_json_func_data::cursive_get_reply_json($filename)
        );
        $this->assertStringNotContainsString('<img', $legacyreply['data']);
        $this->assertSame('<img src=x>', json_decode($legacyreply['data'], true)[0]['pastedContent']);

        $autosaveresult = \core_external\external_api::clean_returnvalue(
            cursive_json_func_data::get_autosave_content_returns(),
            cursive_json_func_data::get_autosave_content(
                (int) $assign->cmid,
                'assign_autosave',
                (int) $assign->cmid,
                'id_onlinetext_editor',
                $student->id,
                $course->id
            )
        );
        $autosaved = json_decode($autosaveresult, true);
        $this->assertCount(1, $autosaved);
        $this->assertSame($originaltext, $autosaved[0]['usercomment']);

        // Verify comment-link endpoints encode '<' safely for PARAM_TEXT return validation.
        $this->setUser($teacher);
        $commentlinkjson = \core_external\external_api::clean_returnvalue(
            cursive_json_func_data::get_assign_grade_comment_returns(),
            cursive_json_func_data::get_assign_grade_comment((int) $student->id, 'assign_autosave', (int) $assign->cmid)
        );
        $commentlink = json_decode($commentlinkjson, true);
        $this->assertIsArray($commentlink['usercomment']);
        $this->assertSame($originaltext, $commentlink['usercomment'][0]['usercomment']);
        $this->setUser($student);

        // Reject event whose key contains markup / exceeds single char or known key name.
        $markuppayload = json_encode([
            [
                'event' => 'keyDown',
                'key' => '<img src=x onerror=alert(1)>',
                'unixTimestamp' => 1700000000300,
            ],
        ]);
        try {
            cursive_json_func_data::write_local_to_json(
                (int) $assign->cmid,
                'a',
                65,
                'keyDown',
                (int) $assign->cmid,
                'assign',
                'id_onlinetext_editor',
                $markuppayload,
                'test'
            );
            $this->fail('Expected invalid_parameter_exception for markup key.');
        } catch (\invalid_parameter_exception $e) {
            $this->assertStringContainsString('key', $e->getMessage());
        }

        // Reject event with unknown event name.
        $badeventpayload = json_encode([
            [
                'event' => 'onload',
                'key' => 'a',
                'unixTimestamp' => 1700000000400,
            ],
        ]);
        $this->expectException(\invalid_parameter_exception::class);
        cursive_json_func_data::write_local_to_json(
            (int) $assign->cmid,
            'a',
            65,
            'keyDown',
            (int) $assign->cmid,
            'assign',
            'id_onlinetext_editor',
            $badeventpayload,
            'test'
        );
    }

    /**
     * Test write_local_to_json rejects cmid=0 and writes no capture or autosave records.
     */
    public function test_write_local_to_json_rejects_zero_cmid(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $payload = json_encode([
            [
                'event' => 'keyDown',
                'key' => 'a',
                'keyCode' => 65,
                'unixTimestamp' => 1700000000000,
            ],
        ]);

        try {
            cursive_json_func_data::write_local_to_json(
                0,
                'a',
                65,
                'keyDown',
                0,
                'assign',
                'id_onlinetext_editor',
                $payload,
                'hello'
            );
            $this->fail('Expected invalid_parameter_exception when cmid is 0.');
        } catch (invalid_parameter_exception $e) {
            $this->assertStringContainsString('Invalid course module ID', $e->getMessage());
        }

        $this->assertSame(0, $DB->count_records('tiny_cursive_files', ['userid' => $user->id]));
        $this->assertSame(0, $DB->count_records('tiny_cursive_comments', ['userid' => $user->id]));
    }

    /**
     * Test write_local_to_json rejects negative and unknown cmids without PHP warnings.
     */
    public function test_write_local_to_json_rejects_invalid_and_unknown_cmid(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $payload = json_encode([
            [
                'event' => 'keyDown',
                'key' => 'a',
                'keyCode' => 65,
                'unixTimestamp' => 1700000000000,
            ],
        ]);

        try {
            cursive_json_func_data::write_local_to_json(
                0,
                'a',
                65,
                'keyDown',
                -5,
                'assign',
                'id_onlinetext_editor',
                $payload,
                'hello'
            );
            $this->fail('Expected invalid_parameter_exception for negative cmid.');
        } catch (invalid_parameter_exception $e) {
            $this->assertStringContainsString('Invalid course module ID', $e->getMessage());
        }

        $this->expectException(dml_missing_record_exception::class);
        cursive_json_func_data::write_local_to_json(
            0,
            'a',
            65,
            'keyDown',
            999999,
            'assign',
            'id_onlinetext_editor',
            $payload,
            'hello'
        );
    }

    /**
     * Test write_local_to_json enforces tiny/cursive:write in the module context and validates modulename.
     */
    public function test_write_local_to_json_enforces_write_capability_and_modulename(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');

        $payload = json_encode([
            [
                'event' => 'keyDown',
                'key' => 'a',
                'keyCode' => 65,
                'unixTimestamp' => 1700000000000,
            ],
        ]);

        // Mismatched modulename is rejected even for an enrolled student with write capability.
        $this->setUser($student);
        try {
            cursive_json_func_data::write_local_to_json(
                (int) $assign->cmid,
                'a',
                65,
                'keyDown',
                (int) $assign->cmid,
                'forum',
                'id_onlinetext_editor',
                $payload,
                'hello'
            );
            $this->fail('Expected invalid_parameter_exception for mismatched modulename.');
        } catch (invalid_parameter_exception $e) {
            $this->assertStringContainsString('Invalid module name', $e->getMessage());
        }

        // Prohibiting tiny/cursive:write at the module context blocks capture writes.
        $modcontext = \context_module::instance((int) $assign->cmid);
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
        assign_capability('tiny/cursive:write', CAP_PROHIBIT, $studentrole->id, $modcontext->id, true);

        try {
            cursive_json_func_data::write_local_to_json(
                (int) $assign->cmid,
                'a',
                65,
                'keyDown',
                (int) $assign->cmid,
                'assign',
                'id_onlinetext_editor',
                $payload,
                'hello'
            );
            $this->fail('Expected required_capability_exception when tiny/cursive:write is prohibited.');
        } catch (required_capability_exception $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->assertSame(0, $DB->count_records('tiny_cursive_files', ['userid' => $student->id]));
        $this->assertSame(0, $DB->count_records('tiny_cursive_comments', ['userid' => $student->id]));
    }
}
