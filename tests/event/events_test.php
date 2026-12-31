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

namespace tiny_cursive\event;

use advanced_testcase;
use coding_exception;
use context_course;
use context_module;
use context_system;
use core\event\base;
use cursive_json_func_data;
use moodle_url;

/**
 * Unit tests for tiny_cursive logstore events and triggers.
 *
 * @package     tiny_cursive
 * @covers      \tiny_cursive\event\comment_created
 * @covers      \tiny_cursive\event\notice_report_exported
 * @covers      \tiny_cursive\event\payload_resubmitted
 * @covers      \tiny_cursive\event\report_exported
 * @covers      \tiny_cursive\event\submission_data_deleted
 * @covers      \tiny_cursive\event\user_writing_stored
 * @covers      \tiny_cursive\event\webtoken_generated
 * @covers      \tiny_cursive\event\writing_diff_stored
 * @covers      \tiny_cursive\event\writing_json_downloaded
 * @copyright   2026 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class events_test extends advanced_testcase {
    /**
     * Set up tests.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest(true);
        // Capture without the consent notice; the notice has tests of its own.
        set_config('notice_enabled', 0, 'tiny_cursive');
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/locallib.php');
    }

    /**
     * Test remove_student_submission triggers submission_data_deleted only when records are deleted.
     */
    public function test_submission_data_deleted_event(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');

        $this->setUser($teacher);

        // No matching records: returns false and emits no event.
        $sink = $this->redirectEvents();
        $this->assertFalse(cursive_json_func_data::remove_student_submission(
            (int) $course->id,
            (int) $student->id,
            (int) $assign->cmid
        ));
        $this->assertEmpty($sink->get_events());
        $sink->close();

        // Insert a file record and delete it: triggers submission_data_deleted.
        $DB->insert_record('tiny_cursive_files', (object) [
            'userid' => $student->id,
            'cmid' => (int) $assign->cmid,
            'modulename' => 'assign',
            'resourceid' => (int) $assign->cmid,
            'courseid' => $course->id,
            'filename' => 'test.json',
            'timemodified' => time(),
            'uploaded' => 1,
        ]);

        $sink = $this->redirectEvents();
        $this->assertTrue(cursive_json_func_data::remove_student_submission(
            (int) $course->id,
            (int) $student->id,
            (int) $assign->cmid
        ));
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $event = $events[0];
        $this->assertInstanceOf(submission_data_deleted::class, $event);
        $this->assertSame('d', $event->crud);
        $this->assertSame((int) $teacher->id, (int) $event->userid);
        $this->assertSame((int) $student->id, (int) $event->relateduserid);
        $this->assertSame(context_module::instance((int) $assign->cmid)->id, $event->contextid);
        $this->assertSame(1, $event->other['filecount']);
        $this->assertNotEmpty(submission_data_deleted::get_name());
        $this->assertNotEmpty($event->get_description());
        $this->assertInstanceOf(moodle_url::class, $event->get_url());
        $this->assertFalse(submission_data_deleted::get_other_mapping());
    }

    /**
     * Test generate_webtoken triggers webtoken_generated without exposing the token.
     */
    public function test_webtoken_generated_event(): void {
        $this->setAdminUser();

        $sink = $this->redirectEvents();
        $res = cursive_json_func_data::generate_webtoken();
        $events = array_values(array_filter(
            $sink->get_events(),
            fn($e) => $e instanceof webtoken_generated
        ));
        $sink->close();

        $this->assertNotEmpty($res['token']);
        $this->assertCount(1, $events);
        $event = $events[0];
        $this->assertSame('c', $event->crud);
        $this->assertSame(context_system::instance()->id, $event->contextid);
        $this->assertEmpty($event->other);
        $this->assertStringNotContainsString($res['token'], $event->get_description());
        $this->assertNotEmpty(webtoken_generated::get_name());
        $this->assertInstanceOf(moodle_url::class, $event->get_url());
    }

    /**
     * Test resubmit_payload_data triggers payload_resubmitted.
     */
    public function test_payload_resubmitted_event(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');

        $fileid = $DB->insert_record('tiny_cursive_files', (object) [
            'userid' => $student->id,
            'cmid' => (int) $assign->cmid,
            'modulename' => 'assign',
            'resourceid' => (int) $assign->cmid,
            'courseid' => $course->id,
            'filename' => 'resubmit.json',
            'timemodified' => time(),
            'uploaded' => 1,
        ]);

        $this->setUser($teacher);
        $sink = $this->redirectEvents();
        $this->assertTrue(cursive_json_func_data::resubmit_payload_data((int) $fileid, (int) $assign->cmid));
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $event = $events[0];
        $this->assertInstanceOf(payload_resubmitted::class, $event);
        $this->assertSame('u', $event->crud);
        $this->assertSame((int) $fileid, (int) $event->objectid);
        $this->assertSame((int) $student->id, (int) $event->relateduserid);
        $this->assertSame(context_module::instance((int) $assign->cmid)->id, $event->contextid);
        $this->assertNotEmpty(payload_resubmitted::get_name());
        $this->assertNotEmpty($event->get_description());
        $this->assertInstanceOf(moodle_url::class, $event->get_url());
        $this->assertSame(
            ['db' => 'tiny_cursive_files', 'restore' => base::NOT_MAPPED],
            payload_resubmitted::get_objectid_mapping()
        );
    }

    /**
     * Test store_user_writing and cursive_store_writing_differencs trigger storage events without PII.
     */
    public function test_api_storage_events(): void {
        $this->setAdminUser();

        $sink = $this->redirectEvents();
        $res1 = cursive_json_func_data::store_user_writing(
            42,
            99,
            100,
            60,
            100.0,
            110,
            110.0,
            20,
            20.0,
            5.0,
            0.1,
            0.9,
            'Mozilla'
        );
        $events1 = $sink->get_events();
        $sink->close();

        $this->assertNotEmpty($res1['status']);
        $this->assertCount(1, $events1);
        $event1 = $events1[0];
        $this->assertInstanceOf(user_writing_stored::class, $event1);
        $this->assertSame('u', $event1->crud);
        $this->assertSame(99, $event1->other['fileid']);
        $this->assertSame(42, (int) $event1->relateduserid);
        $this->assertNotEmpty(user_writing_stored::get_name());
        $this->assertNotEmpty($event1->get_description());
        $this->assertInstanceOf(moodle_url::class, $event1->get_url());
        $this->assertSame(
            ['db' => 'tiny_cursive_user_writing', 'restore' => base::NOT_MAPPED],
            user_writing_stored::get_objectid_mapping()
        );
        $this->assertFalse(user_writing_stored::get_other_mapping());

        $sink = $this->redirectEvents();
        $res2 = cursive_json_func_data::cursive_store_writing_differencs(
            99,
            'secret reconstructed text',
            base64_encode('secret submitted text'),
            '0.85'
        );
        $events2 = $sink->get_events();
        $sink->close();

        $this->assertNotEmpty($res2['status']);
        $this->assertCount(1, $events2);
        $event2 = $events2[0];
        $this->assertInstanceOf(writing_diff_stored::class, $event2);
        $this->assertSame('u', $event2->crud);
        $this->assertSame(99, $event2->other['fileid']);
        $this->assertStringNotContainsString('secret reconstructed text', json_encode($event2->other));
        $this->assertNotEmpty(writing_diff_stored::get_name());
        $this->assertNotEmpty($event2->get_description());
        $this->assertInstanceOf(moodle_url::class, $event2->get_url());
        $this->assertSame(
            ['db' => 'tiny_cursive_writing_diff', 'restore' => base::NOT_MAPPED],
            writing_diff_stored::get_objectid_mapping()
        );
        $this->assertFalse(writing_diff_stored::get_other_mapping());
    }

    /**
     * Test cursive_user_comments_func triggers comment_created without storing comment text,
     * and write_local_to_json does not emit autosave log events.
     */
    public function test_comment_created_and_autosave_silent(): void {
        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');

        $this->setUser($student);

        $sink = $this->redirectEvents();
        $ok = cursive_json_func_data::cursive_user_comments_func(
            'assign',
            (int) $assign->cmid,
            (int) $assign->cmid,
            (int) $course->id,
            'Student pasted from textbook',
            time(),
            ''
        );
        $events = $sink->get_events();
        $sink->close();

        $this->assertTrue($ok);
        $this->assertCount(1, $events);
        $event = $events[0];
        $this->assertInstanceOf(comment_created::class, $event);
        $this->assertSame('c', $event->crud);
        $this->assertSame(base::LEVEL_PARTICIPATING, $event->edulevel);
        $this->assertSame('assign', $event->other['modulename']);
        $this->assertStringNotContainsString('Student pasted from textbook', json_encode($event->other));
        $this->assertNotEmpty(comment_created::get_name());
        $this->assertNotEmpty($event->get_description());
        $this->assertInstanceOf(moodle_url::class, $event->get_url());
        $this->assertSame(
            ['db' => 'tiny_cursive_comments', 'restore' => base::NOT_MAPPED],
            comment_created::get_objectid_mapping()
        );
        $this->assertFalse(comment_created::get_other_mapping());

        // Incremental keystroke autosave must not flood logstore with events.
        $sink = $this->redirectEvents();
        cursive_json_func_data::write_local_to_json(
            (int) $assign->cmid,
            'a',
            65,
            'keyDown',
            (int) $assign->cmid,
            'assign',
            '',
            json_encode([['event' => 'keyDown', 'key' => 'a', 'unixTimestamp' => 1700000000000]]),
            'a'
        );
        $this->assertEmpty($sink->get_events());
        $sink->close();
    }

    /**
     * Test export and download event classes metadata, mappings, and validation.
     */
    public function test_export_and_download_events(): void {
        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_user();
        $this->setAdminUser();

        $coursecontext = context_course::instance((int) $course->id);
        $modcontext = context_module::instance((int) $assign->cmid);

        $sink = $this->redirectEvents();
        report_exported::create_for_export($coursecontext, (int) $course->id, 0, (int) $student->id, 12)->trigger();
        notice_report_exported::create_for_export('acknowledged', 'csv')->trigger();
        writing_json_downloaded::create_for_download(
            $modcontext,
            55,
            (int) $student->id,
            (int) $course->id,
            (int) $assign->cmid
        )->trigger();
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(3, $events);

        $this->assertInstanceOf(report_exported::class, $events[0]);
        $this->assertSame('r', $events[0]->crud);
        $this->assertSame(12, $events[0]->other['rowcount']);
        $this->assertSame((int) $student->id, (int) $events[0]->relateduserid);
        $this->assertNotEmpty(report_exported::get_name());
        $this->assertNotEmpty($events[0]->get_description());
        $this->assertInstanceOf(moodle_url::class, $events[0]->get_url());
        $this->assertFalse(report_exported::get_other_mapping());

        $this->assertInstanceOf(notice_report_exported::class, $events[1]);
        $this->assertSame('r', $events[1]->crud);
        $this->assertSame('csv', $events[1]->other['format']);
        $this->assertNotEmpty(notice_report_exported::get_name());
        $this->assertNotEmpty($events[1]->get_description());
        $this->assertInstanceOf(moodle_url::class, $events[1]->get_url());
        $this->assertFalse(notice_report_exported::get_other_mapping());

        $this->assertInstanceOf(writing_json_downloaded::class, $events[2]);
        $this->assertSame('r', $events[2]->crud);
        $this->assertSame(55, (int) $events[2]->objectid);
        $this->assertSame((int) $student->id, (int) $events[2]->relateduserid);
        $this->assertNotEmpty(writing_json_downloaded::get_name());
        $this->assertNotEmpty($events[2]->get_description());
        $this->assertInstanceOf(moodle_url::class, $events[2]->get_url());
        $this->assertSame(
            ['db' => 'tiny_cursive_files', 'restore' => base::NOT_MAPPED],
            writing_json_downloaded::get_objectid_mapping()
        );
        $this->assertFalse(writing_json_downloaded::get_other_mapping());

        // Validation rejects missing required keys.
        $this->expectException(coding_exception::class);
        notice_report_exported::create(['context' => context_system::instance()]);
    }
}
