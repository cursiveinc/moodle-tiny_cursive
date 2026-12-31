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
use curl;
use tiny_cursive\task\upload_student_json_cron;
use tiny_cursive\task\post_upgrade_task;

/**
 * Unit tests for scheduled and adhoc tasks in tiny_cursive.
 *
 * @package     tiny_cursive
 * @covers      \tiny_cursive\task\upload_student_json_cron
 * @covers      \tiny_cursive\task\post_upgrade_task
 * @copyright   2026 CTI <info@cursivetechnology.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class cron_task_test extends advanced_testcase {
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
     * Test upload_student_json_cron task metadata.
     */
    public function test_upload_student_json_cron_name(): void {
        $task = new upload_student_json_cron();
        $this->assertNotEmpty($task->get_name());
    }

    /**
     * Test upload_student_json_cron handles execution safely.
     */
    public function test_upload_student_json_cron_safe_execution(): void {
        $task = new upload_student_json_cron();

        // Capture standard mtrace output during execution.
        ob_start();
        $task->execute();
        $output = ob_get_clean();

        $this->assertIsString($output);
    }

    /**
     * Test upload_student_json_cron skips records with cmid=0.
     */
    public function test_upload_student_json_cron_skips_zero_cmid(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        set_config('cursivetoken', 'dummy-test-token', 'tiny_cursive');
        set_config('python_server', 'https://api.example.test', 'tiny_cursive');

        $fileid = $DB->insert_record('tiny_cursive_files', (object) [
            'userid' => $user->id,
            'cmid' => 0,
            'modulename' => 'assign',
            'resourceid' => 0,
            'courseid' => 0,
            'filename' => "{$user->id}_0_0_attempt.json",
            'content' => '[{"event":"keyDown","key":"a","unixTimestamp":1700000000000}]',
            'original_content' => 'a',
            'timemodified' => time(),
            'uploaded' => 0,
            'questionid' => 0,
        ]);

        $task = new upload_student_json_cron();
        ob_start();
        $task->execute();
        $output = ob_get_clean();

        $this->assertStringContainsString("Skipping record {$fileid}: cmid 0 is missing or no longer exists.", $output);
        $this->assertSame(0, (int) $DB->get_field('tiny_cursive_files', 'uploaded', ['id' => $fileid]));
    }

    /**
     * Test upload_student_json_cron skips and does not fall back to the admin token when cursivetoken is empty.
     */
    public function test_upload_student_json_cron_skips_empty_cursivetoken_without_admin_fallback(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_user();
        $admin = get_admin();
        $service = $DB->get_record('external_services', ['shortname' => 'cursive_json_service'], '*', MUST_EXIST);

        // Even when an external token exists for the primary admin, empty cursivetoken must skip.
        $DB->insert_record('external_tokens', (object) [
            'token' => 'admin-secret-token-should-not-be-used',
            'tokentype' => EXTERNAL_TOKEN_PERMANENT,
            'userid' => $admin->id,
            'externalserviceid' => $service->id,
            'contextid' => \context_system::instance()->id,
            'creatorid' => $admin->id,
            'timecreated' => time(),
        ]);

        set_config('cursivetoken', '', 'tiny_cursive');
        set_config('python_server', 'https://api.example.test', 'tiny_cursive');

        $fileid = $DB->insert_record('tiny_cursive_files', (object) [
            'userid' => $user->id,
            'cmid' => (int) $assign->cmid,
            'modulename' => 'assign',
            'resourceid' => 1,
            'courseid' => $course->id,
            'filename' => "{$user->id}_1_{$assign->cmid}_attempt.json",
            'content' => '[{"event":"keyDown","key":"a","unixTimestamp":1700000000000}]',
            'original_content' => 'a',
            'timemodified' => time(),
            'uploaded' => 0,
            'questionid' => 0,
        ]);

        $task = new upload_student_json_cron();
        ob_start();
        $task->execute();
        $output = ob_get_clean();

        $this->assertStringContainsString('Upload cron skipped: no web service token configured', $output);
        $this->assertSame(0, (int) $DB->get_field('tiny_cursive_files', 'uploaded', ['id' => $fileid]));
    }

    /**
     * Test upload_student_json_cron refuses http:// python_server on non-dev sites and allows it in developer mode.
     */
    public function test_upload_student_json_cron_requires_https_unless_debugdeveloper(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/filelib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_user();

        set_config('cursivetoken', 'dedicated-test-token', 'tiny_cursive');
        set_config('python_server', 'http://api.example.test', 'tiny_cursive');
        $CFG->debugdeveloper = false;

        $fileid = $DB->insert_record('tiny_cursive_files', (object) [
            'userid' => $user->id,
            'cmid' => (int) $assign->cmid,
            'modulename' => 'assign',
            'resourceid' => 1,
            'courseid' => $course->id,
            'filename' => "{$user->id}_1_{$assign->cmid}_attempt.json",
            'content' => '[{"event":"keyDown","key":"a","unixTimestamp":1700000000000}]',
            'original_content' => 'a',
            'timemodified' => time(),
            'uploaded' => 0,
            'questionid' => 0,
        ]);

        $task = new upload_student_json_cron();
        ob_start();
        $task->execute();
        $output = ob_get_clean();

        $this->assertStringContainsString(
            'Upload cron skipped: python_server must be an explicitly configured https:// URL.',
            $output
        );
        $this->assertSame(0, (int) $DB->get_field('tiny_cursive_files', 'uploaded', ['id' => $fileid]));

        // With developer debugging enabled, http:// is permitted.
        $CFG->debugdeveloper = true;
        curl::mock_response(json_encode(['status' => 'ok']));

        ob_start();
        $task->execute();
        $devoutput = ob_get_clean();

        $this->assertStringContainsString("Upload success for record {$fileid} (HTTP 200).", $devoutput);
        $this->assertGreaterThan(0, (int) $DB->get_field('tiny_cursive_files', 'uploaded', ['id' => $fileid]));
    }

    /**
     * Test upload_student_json_cron uploads normally when dedicated token and HTTPS URL are configured.
     */
    public function test_upload_student_json_cron_succeeds_with_token_and_https(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/filelib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $user = $this->getDataGenerator()->create_user();

        set_config('cursivetoken', 'dedicated-test-token', 'tiny_cursive');
        set_config('python_server', 'https://api.example.test/', 'tiny_cursive');
        $CFG->debugdeveloper = false;

        $fileid = $DB->insert_record('tiny_cursive_files', (object) [
            'userid' => $user->id,
            'cmid' => (int) $assign->cmid,
            'modulename' => 'assign',
            'resourceid' => 1,
            'courseid' => $course->id,
            'filename' => "{$user->id}_1_{$assign->cmid}_attempt.json",
            'content' => '[{"event":"keyDown","key":"a","unixTimestamp":1700000000000}]',
            'original_content' => 'a',
            'timemodified' => time(),
            'uploaded' => 0,
            'questionid' => 0,
        ]);

        curl::mock_response(json_encode(['status' => 'ok']));

        $task = new upload_student_json_cron();
        ob_start();
        $task->execute();
        $output = ob_get_clean();

        $this->assertStringContainsString("Upload success for record {$fileid} (HTTP 200).", $output);
        $this->assertGreaterThan(0, (int) $DB->get_field('tiny_cursive_files', 'uploaded', ['id' => $fileid]));
    }

    /**
     * Text saved while a record is being uploaded is sent by the next run, and only then.
     *
     * @dataProvider upload_outcome_provider
     * @param string $outcome What the first upload returns.
     */
    public function test_save_during_upload_is_sent_by_next_run(string $outcome): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/externallib.php');

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        set_config('cursivetoken', 'dedicated-test-token', 'tiny_cursive');
        set_config('python_server', 'https://api.example.test', 'tiny_cursive');
        set_config("cursive-{$course->id}", 1, 'tiny_cursive');
        $this->setUser($student);

        $save = static function (string $key, string $text) use ($assign): void {
            \cursive_json_func_data::write_local_to_json(
                0,
                $key,
                ord($key),
                'keyDown',
                (int) $assign->cmid,
                'assign',
                '',
                json_encode([['event' => 'keyDown', 'key' => $key, 'unixTimestamp' => 1700000000000]]),
                $text
            );
        };
        $save('a', 'a');
        $fileid = (int) $DB->get_field('tiny_cursive_files', 'id', ['userid' => $student->id], MUST_EXIST);

        $task = new class extends upload_student_json_cron {
            /** @var array Text and number of events sent, per upload. */
            public array $sent = [];
            /** @var array Result to return, per upload. */
            public array $outcomes = [];
            /** @var ?\Closure Runs once, while the first upload is in progress. */
            public ?\Closure $during = null;

            /**
             * Stands in for the request to the API.
             *
             * @param \stdClass $filerecord
             * @param string $wstoken
             * @param string $answer
             * @return string
             */
            protected function upload_record(\stdClass $filerecord, string $wstoken, string $answer): string {
                $this->sent[] = [$answer, count(json_decode($filerecord->content))];
                if ($this->during) {
                    ($this->during)();
                    $this->during = null;
                }
                return array_shift($this->outcomes) ?? 'success';
            }
        };
        $task->outcomes = [$outcome];
        $task->during = static fn() => $save('b', 'ab');

        ob_start();
        $task->execute();
        $this->assertSame(0, (int) $DB->get_field('tiny_cursive_files', 'uploaded', ['id' => $fileid]));
        $task->execute();
        $this->assertGreaterThan(0, (int) $DB->get_field('tiny_cursive_files', 'uploaded', ['id' => $fileid]));
        // Nothing changed since, so this run sends nothing.
        $task->execute();
        ob_end_clean();

        $this->assertSame([['a', 1], ['ab', 2]], $task->sent);
    }

    /**
     * Outcomes that mark a record as dealt with.
     *
     * @return array
     */
    public static function upload_outcome_provider(): array {
        return [
            'upload accepted' => ['success'],
            'upload refused for good' => ['permanent_failure'],
        ];
    }

    /**
     * Test cursive_json_service in db/services.php is limited to the two write-back callback functions.
     */
    public function test_cursive_json_service_least_privilege(): void {
        global $CFG;

        $services = [];
        $functions = [];
        require($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/db/services.php');

        $this->assertArrayHasKey('Cursive Json Service', $services);
        $this->assertSame(
            ['cursive_store_user_writing', 'cursive_store_writing_differences'],
            $services['Cursive Json Service']['functions']
        );
    }

    /**
     * Test post_upgrade_task metadata.
     */
    public function test_post_upgrade_task_name(): void {
        $task = new post_upgrade_task();
        $this->assertNotEmpty($task->get_name());
    }

    /**
     * Test tiny_cursive_upload_multipart_record returns permanent_failure on empty content.
     */
    public function test_upload_multipart_record_empty_content_returns_permanent_failure(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/lib.php');

        set_config('python_server', 'https://example.invalid', 'tiny_cursive');
        set_config('secretkey', 'testsecret', 'tiny_cursive');

        $filerecord = (object) [
            'id' => 42,
            'userid' => 7,
            'content' => '',
        ];

        ob_start();
        $status = tiny_cursive_upload_multipart_record($filerecord, '7_1_1_attempt.json', 'tok', '');
        $output = ob_get_clean();

        $this->assertSame('permanent_failure', $status);
        $this->assertStringContainsString('Upload permanent failure for record 42: empty content.', $output);
    }
}
