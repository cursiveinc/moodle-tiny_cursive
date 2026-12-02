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
use core\task\manager;
use curl;
use moodle_exception;
use tiny_cursive\constants;
use tiny_cursive\helper;
use tiny_cursive\task\verify_token;

/**
 * Unit tests for helper and constants classes in tiny_cursive.
 *
 * @package     tiny_cursive
 * @covers      \tiny_cursive\constants
 * @covers      \tiny_cursive\helper
 * @copyright   2026 CTI <info@cursivetechnology.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class helper_test extends advanced_testcase {
    /**
     * Set up tests.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
    }

    /**
     * Test constants::NAMES contains all required Moodle modules.
     */
    public function test_supported_module_names(): void {
        $expected = ['assign', 'forum', 'quiz', 'lesson', 'pdfannotator', 'workshop', 'diary'];
        $this->assertEquals($expected, constants::NAMES);
    }

    /**
     * Test constants::has_api_key reflects configuration state.
     */
    public function test_constants_has_api_key(): void {
        set_config('secretkey', '', 'tiny_cursive');
        $this->assertFalse(constants::has_api_key());

        set_config('secretkey', 'valid_secret_key_123', 'tiny_cursive');
        set_config('apiKey', 1, 'tiny_cursive');
        set_config('ApiSyncInterval', time() + 3600, 'tiny_cursive');
        $this->assertTrue(constants::has_api_key());
    }

    /**
     * Test has_api_key returns cached state and queues background verification without blocking.
     */
    public function test_has_api_key_queues_task_and_survives_failures(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/lib.php');
        require_once($CFG->libdir . '/filelib.php');

        set_config('secretkey', 'valid_secret_key_123', 'tiny_cursive');
        set_config('python_server', 'http://127.0.0.1:1', 'tiny_cursive');
        set_config('apiKey', 1, 'tiny_cursive');
        set_config('ApiSyncInterval', time() - 60, 'tiny_cursive');

        // Expired interval: has_api_key() must return cached true immediately without HTTP I/O,
        // advance ApiSyncInterval, and queue a single background verify_token task.
        $this->assertTrue(constants::has_api_key());
        $interval = (int) get_config('tiny_cursive', 'ApiSyncInterval');
        $this->assertGreaterThan(time(), $interval);

        $queued = manager::get_adhoc_tasks(verify_token::class);
        $this->assertCount(1, $queued);

        // Failing verification inside the task must preserve cached apiKey and interval.
        curl::mock_response(false);
        $task = reset($queued);
        $this->assertNotEmpty($task->get_name());
        $task->execute();
        $this->assertDebuggingCalledCount(2);

        $this->assertSame('1', (string) get_config('tiny_cursive', 'apiKey'));
        $this->assertGreaterThan(time(), (int) get_config('tiny_cursive', 'ApiSyncInterval'));

        // A second call within the interval must not fail, block, or queue another task.
        $this->assertTrue(constants::has_api_key());
        $this->assertCount(1, manager::get_adhoc_tasks(verify_token::class));
    }

    /**
     * Test verify_token adhoc task refreshes cached apiKey when the service is reachable.
     */
    public function test_verify_token_task_refreshes_api_key(): void {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        set_config('secretkey', 'valid_secret_key_123', 'tiny_cursive');
        set_config('python_server', 'https://api.example.test', 'tiny_cursive');
        set_config('apiKey', 0, 'tiny_cursive');
        set_config('ApiSyncInterval', time() - 60, 'tiny_cursive');

        $this->assertFalse(constants::has_api_key());
        $queued = manager::get_adhoc_tasks(verify_token::class);
        $this->assertCount(1, $queued);

        curl::mock_response(json_encode(['status' => true]));
        $task = reset($queued);
        $task->execute();

        $this->assertTrue(constants::has_api_key());
        $this->assertGreaterThan(time(), (int) get_config('tiny_cursive', 'ApiSyncInterval'));

        // A subsequent rejection from the service updates the cached apiKey to falsy.
        curl::mock_response(json_encode(['status' => false]));
        $task->execute();
        $this->assertFalse(constants::has_api_key());
    }

    /**
     * Test cursive_approve_token guards empty server URL and throws moodle_exception on transport error.
     */
    public function test_cursive_approve_token_guards_and_errors(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/lib.php');
        require_once($CFG->libdir . '/filelib.php');

        set_config('secretkey', 'valid_secret_key_123', 'tiny_cursive');
        set_config('python_server', '', 'tiny_cursive');
        $this->assertSame('', cursive_approve_token());

        set_config('python_server', 'https://api.example.test', 'tiny_cursive');
        curl::mock_response(false);
        $this->expectException(moodle_exception::class);
        try {
            cursive_approve_token();
        } finally {
            $this->assertDebuggingCalledCount(1);
        }
    }

    /**
     * Test helper::update_resource_id updates cursive files and comments.
     */
    public function test_helper_update_resource_id(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_user();

        $fileid = $DB->insert_record('tiny_cursive_files', (object) [
            'userid' => $user->id,
            'cmid' => (int) $assign->cmid,
            'modulename' => 'assign',
            'resourceid' => 0,
            'courseid' => $course->id,
            'filename' => "{$user->id}_0_{$assign->cmid}_attempt.json",
            'timemodified' => time(),
            'uploaded' => 0,
        ]);

        $DB->insert_record('tiny_cursive_comments', (object) [
            'userid' => $user->id,
            'cmid' => (int) $assign->cmid,
            'modulename' => 'assign',
            'resourceid' => 0,
            'courseid' => $course->id,
            'usercomment' => 'draft comment',
            'timemodified' => time(),
        ]);

        $data = [
            'userid' => $user->id,
            'modulename' => 'assign',
            'courseid' => $course->id,
            'cmid' => (int) $assign->cmid,
            'resourceid' => 555,
        ];

        helper::update_resource_id($data);

        $file = $DB->get_record('tiny_cursive_files', ['id' => $fileid]);
        $this->assertEquals(555, $file->resourceid);
        $this->assertEquals("{$user->id}_555_{$assign->cmid}_attempt.json", $file->filename);

        $comment = $DB->get_record('tiny_cursive_comments', ['userid' => $user->id, 'cmid' => (int) $assign->cmid]);
        $this->assertEquals(555, $comment->resourceid);
    }

    /**
     * Test tiny_cursive_get_user_attempts_data pagination via DML limitfrom/limitnum.
     */
    public function test_get_user_attempts_data_pagination(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/locallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_user();

        $fileids = [];
        for ($i = 1; $i <= 5; $i++) {
            $fileids[] = (int) $DB->insert_record('tiny_cursive_files', (object) [
                'userid' => $user->id,
                'cmid' => (int) $assign->cmid,
                'modulename' => 'assign',
                'resourceid' => $i,
                'courseid' => $course->id,
                'filename' => "{$user->id}_{$i}_{$assign->cmid}_attempt.json",
                'timemodified' => time() + $i,
                'uploaded' => 0,
            ]);
        }

        $page0 = tiny_cursive_get_user_attempts_data((int) $user->id, (int) $course->id, null, 'date', 0, 2);
        $page1 = tiny_cursive_get_user_attempts_data((int) $user->id, (int) $course->id, null, 'date', 1, 2);
        $page2 = tiny_cursive_get_user_attempts_data((int) $user->id, (int) $course->id, null, 'date', 2, 2);
        $all = tiny_cursive_get_user_attempts_data((int) $user->id, (int) $course->id, null, 'date', 0, 0);

        $this->assertSame(5, (int) $page0['count']);
        $this->assertCount(2, $page0['data']);
        $this->assertCount(2, $page1['data']);
        $this->assertCount(1, $page2['data']);
        $this->assertCount(5, $all['data']);

        $this->assertSame([$fileids[0], $fileids[1]], array_values(array_map('intval', array_keys($page0['data']))));
        $this->assertSame([$fileids[2], $fileids[3]], array_values(array_map('intval', array_keys($page1['data']))));
        $this->assertSame([$fileids[4]], array_values(array_map('intval', array_keys($page2['data']))));
    }
}
