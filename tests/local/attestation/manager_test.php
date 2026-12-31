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

namespace tiny_cursive\local\attestation;

use advanced_testcase;
use core\task\manager as taskmanager;
use curl;
use stdClass;
use tiny_cursive\task\lookup_attestation;

/**
 * Tests for recording and looking up attestations read from assignment file submissions.
 *
 * @package    tiny_cursive
 * @category   test
 * @copyright  2026 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tiny_cursive\local\attestation\manager
 * @covers     \tiny_cursive\task\lookup_attestation
 * @covers     \tiny_cursive\observers::file_submission_uploaded
 * @covers     \tiny_cursive\observers::submission_removed
 */
final class manager_test extends advanced_testcase {
    /** @var string Fixture path relative to dirroot, as the assign generator expects. */
    const FIXTURE = 'lib/editor/tiny/plugins/cursive/tests/fixtures/cursive_authorship_review.pdf';

    /** @var string A file with no attestation, to replace the PDF with. */
    const OTHER_FILE = 'lib/editor/tiny/plugins/cursive/tests/fixtures/replay_events.json';

    /** @var string Attestation id the fixture links to. */
    const FIXTURE_ID = '0f1e2d3c-4b5a-4968-8776-655443322110';

    /** @var stdClass */
    private $course;

    /** @var stdClass */
    private $assign;

    /** @var stdClass */
    private $student;

    /**
     * A course with Cursive on, a file-submission assignment and an enrolled student.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $this->course = $this->getDataGenerator()->create_course();
        $this->assign = $this->getDataGenerator()->create_module('assign', [
            'course' => $this->course->id,
            'assignsubmission_file_enabled' => 1,
            'assignsubmission_file_maxfiles' => 5,
            'assignsubmission_file_maxsizebytes' => 1024 * 1024,
            'assignsubmission_onlinetext_enabled' => 0,
        ]);
        $this->student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($this->student->id, $this->course->id, 'student');
        set_config("cursive-{$this->course->id}", 1, 'tiny_cursive');
    }

    /**
     * Save a file submission for the student, which raises the assessable_uploaded event.
     *
     * @param string $file Path relative to dirroot.
     */
    private function submit(string $file): void {
        $this->getDataGenerator()->get_plugin_generator('mod_assign')->create_submission([
            'userid' => $this->student->id,
            'cmid' => $this->assign->cmid,
            'file' => $file,
        ]);
    }

    /**
     * Every queued lookup task.
     *
     * @return \core\task\adhoc_task[]
     */
    private function queued_lookups(): array {
        return array_values(taskmanager::get_adhoc_tasks(lookup_attestation::class));
    }

    /**
     * Uploading the fixture records its attestation and queues the verification-site lookup.
     */
    public function test_file_submission_records_attestation_and_queues_lookup(): void {
        global $DB;

        $this->submit(self::FIXTURE);

        $rows = array_values($DB->get_records(manager::TABLE));
        $this->assertCount(1, $rows);
        $row = $rows[0];
        $this->assertEquals($this->student->id, $row->userid);
        $this->assertEquals($this->course->id, $row->courseid);
        $this->assertEquals($this->assign->cmid, $row->cmid);
        $this->assertSame('assign', $row->modulename);
        $this->assertSame('cursive_authorship_review.pdf', $row->filename);
        $this->assertSame(self::FIXTURE_ID, $row->attestationid);
        $this->assertSame('https://cursivetechnology.com/verify/' . self::FIXTURE_ID, $row->verifyurl);
        $this->assertSame(pdf_parser::MODE_PUBLIC, $row->sharemode);
        $this->assertEquals(manager::STATUS_PENDING, $row->status);
        $this->assertSame(sha1_file($this->fixture_path()), $row->contenthash);
        $this->assertGreaterThan(0, (int) $row->resourceid);
        $this->assertGreaterThan(0, (int) $row->fileid);

        $tasks = $this->queued_lookups();
        $this->assertCount(1, $tasks);
        $this->assertEquals($row->id, $tasks[0]->get_custom_data()->id);
    }

    /**
     * Saving the same submission again refreshes the row rather than duplicating it or re-queueing.
     */
    public function test_resubmitting_the_same_file_keeps_one_row(): void {
        global $DB;

        $this->submit(self::FIXTURE);
        $first = $DB->get_record(manager::TABLE, []);
        $this->submit(self::FIXTURE);

        $this->assertCount(1, $DB->get_records(manager::TABLE));
        $this->assertEquals($first->id, $DB->get_record(manager::TABLE, [])->id);
        // The lookup is queued once: Moodle merges identical pending ad-hoc tasks.
        $this->assertCount(1, $this->queued_lookups());
    }

    /**
     * Replacing the PDF with another file removes its attestation from the submission.
     */
    public function test_replacing_the_file_prunes_the_attestation(): void {
        global $DB;

        $this->submit(self::FIXTURE);
        $this->assertCount(1, $DB->get_records(manager::TABLE));

        $this->submit(self::OTHER_FILE);

        $this->assertCount(0, $DB->get_records(manager::TABLE));
    }

    /**
     * Nothing is recorded when scanning is switched off or Cursive is off for the course.
     */
    public function test_scan_respects_the_switches(): void {
        global $DB;

        set_config('attestation_scan', 0, 'tiny_cursive');
        $this->submit(self::FIXTURE);
        $this->assertCount(0, $DB->get_records(manager::TABLE));

        set_config('attestation_scan', 1, 'tiny_cursive');
        set_config("cursive-{$this->course->id}", 0, 'tiny_cursive');
        $this->submit(self::FIXTURE);
        $this->assertCount(0, $DB->get_records(manager::TABLE));
        $this->assertCount(0, $this->queued_lookups());
    }

    /**
     * A link to a host the administrator has not listed is ignored.
     */
    public function test_untrusted_host_is_ignored(): void {
        global $DB;

        set_config('attestation_hosts', "example.org\nverify.example.edu", 'tiny_cursive');
        $this->submit(self::FIXTURE);

        $this->assertCount(0, $DB->get_records(manager::TABLE));
        $this->assertDebuggingCalled();
    }

    /**
     * Trusted hosts: exact match or subdomain, never a look-alike suffix; the default is the Cursive site.
     */
    public function test_trusted_hosts(): void {
        $this->assertSame(['cursivetechnology.com'], manager::trusted_hosts());
        $this->assertTrue(manager::is_trusted_host('cursivetechnology.com'));
        $this->assertTrue(manager::is_trusted_host('Verify.CursiveTechnology.com'));
        $this->assertFalse(manager::is_trusted_host('cursivetechnology.com.evil.example'));
        $this->assertFalse(manager::is_trusted_host('notcursivetechnology.com'));
        $this->assertFalse(manager::is_trusted_host(null));

        set_config('attestation_hosts', " https://Verify.Example.org/ ,example.edu\n\n", 'tiny_cursive');
        $this->assertSame(['verify.example.org', 'example.edu'], manager::trusted_hosts());
        $this->assertFalse(manager::is_trusted_host('cursivetechnology.com'));
        $this->assertTrue(manager::is_trusted_host('a.example.edu'));

        $this->assertTrue(manager::is_trusted_url('https://a.example.edu/v/' . self::FIXTURE_ID));
        $this->assertFalse(manager::is_trusted_url('http://a.example.edu/v/' . self::FIXTURE_ID));
        $this->assertFalse(manager::is_trusted_url('https://user:pass@a.example.edu/v/' . self::FIXTURE_ID));
        $this->assertFalse(manager::is_trusted_url('https://untrusted.example/v/' . self::FIXTURE_ID));

        $base = 'https://a.example.edu/v/' . self::FIXTURE_ID . '?tok=' . str_repeat('ab', 32);
        $this->assertSame(
            'https://a.example.edu/v/' . self::FIXTURE_ID . '/?tok=' . str_repeat('ab', 32),
            manager::resolve_redirect_url($base, '/v/' . self::FIXTURE_ID . '/?tok=' . str_repeat('ab', 32))
        );
        $this->assertNull(manager::resolve_redirect_url($base, 'http://a.example.edu/v/' . self::FIXTURE_ID));
        $this->assertNull(manager::resolve_redirect_url($base, 'https://evil.example/steal'));
        $this->assertNull(manager::resolve_redirect_url($base, '//evil.example/steal'));
    }

    /**
     * A public attestation the site confirms becomes verified, with the key fingerprint and summary stored.
     */
    public function test_lookup_stores_the_verification_sites_answer(): void {
        global $DB;

        $this->submit(self::FIXTURE);
        $row = $DB->get_record(manager::TABLE, []);

        curl::mock_response(json_encode([
            'attestation_id' => self::FIXTURE_ID,
            'doc_title' => 'Essay draft: the water cycle',
            'kid' => '05AF2AF2CEA72999',
            'signature_valid' => true,
            'signature_alg' => 'ES256',
            'freshness' => 'fresh',
            'metadata' => [
                'typed_verified_pct' => 87,
                'total_words' => 1204,
                'wpm' => 31,
                'autotyper_detected' => false,
                'document_url' => 'x',
            ],
            'share_mode' => 'public',
            'created_at' => '2026-10-12 14:05:00',
        ]));

        $this->assertSame('verified', manager::lookup((int) $row->id));

        $row = $DB->get_record(manager::TABLE, ['id' => $row->id]);
        $this->assertEquals(manager::STATUS_VERIFIED, $row->status);
        $this->assertSame('05af2af2cea72999', $row->kid);
        $this->assertSame('Essay draft: the water cycle', $row->doctitle);
        $meta = json_decode($row->metadata, true);
        $this->assertSame(87, $meta['typed_verified_pct']);
        $this->assertSame(1204, $meta['total_words']);
        $this->assertFalse($meta['autotyper_detected']);
        $this->assertArrayNotHasKey('document_url', $meta);

        $external = manager::to_external($row);
        $this->assertSame('verified', $external['status']);
        $this->assertSame(get_string('attestation_status_verified', 'tiny_cursive'), $external['statustext']);
        $this->assertSame(87, $external['typedverifiedpct']);
        $this->assertTrue($external['signaturevalid']);
    }

    /**
     * An answer whose signature does not verify, or that names another attestation, is not treated as verified.
     */
    public function test_lookup_rejects_bad_answers(): void {
        global $DB;

        $this->submit(self::FIXTURE);
        $row = $DB->get_record(manager::TABLE, []);

        curl::mock_response(json_encode([
            'attestation_id' => self::FIXTURE_ID,
            'signature_valid' => false,
            'kid' => 'abcdef0123456789',
        ]));
        $this->assertSame('invalid', manager::lookup((int) $row->id));
        $this->assertFalse(manager::to_external($DB->get_record(manager::TABLE, ['id' => $row->id]))['signaturevalid']);

        curl::mock_response(json_encode(['attestation_id' => '93716a4e-7f41-4a60-91e6-9b2b5c16a6cc', 'signature_valid' => true]));
        $this->assertSame('failed', manager::lookup((int) $row->id));

        curl::mock_response('not json');
        $this->assertSame('failed', manager::lookup((int) $row->id));

        // Plaintext HTTP verify URLs are refused as failed without contacting the remote host.
        $DB->set_field(manager::TABLE, 'verifyurl', 'http://cursivetechnology.com/verify/' . self::FIXTURE_ID, ['id' => $row->id]);
        $this->assertSame('failed', manager::lookup((int) $row->id));
    }

    /**
     * A secure attestation is confirmed through the token-gated verification page the link opens.
     */
    public function test_secure_attestation_is_confirmed_through_the_verify_page(): void {
        global $DB;

        $row = $this->record_secure();
        $this->assertEquals(manager::STATUS_PENDING, $row->status);
        $this->assertCount(1, $this->queued_lookups());

        curl::mock_response(file_get_contents(__DIR__ . '/../../fixtures/verify_page_secure.html'));
        $this->assertSame('verified', manager::lookup((int) $row->id));

        $row = $DB->get_record(manager::TABLE, ['id' => $row->id]);
        $this->assertEquals(manager::STATUS_VERIFIED, $row->status);
        $this->assertSame(pdf_parser::MODE_SECURE, $row->sharemode);
        $this->assertSame('05af2af2cea72999', $row->kid);
        $this->assertSame('Essay draft: the water cycle', $row->doctitle);
        $meta = json_decode($row->metadata, true);
        $this->assertSame(91, $meta['effort_percent']);
        $this->assertSame(324, $meta['active_typing_seconds']);
        $this->assertSame(27, $meta['wpm']);
        $this->assertSame(1146, $meta['total_words']);
        $this->assertSame(86, $meta['typed_verified_pct']);
        $this->assertTrue($meta['authorship_verified']);

        $external = manager::to_external($row);
        $this->assertTrue($external['hasmetrics']);
        $this->assertSame(324, $external['activetypingseconds']);
        $this->assertStringContainsString('91%', $external['metricsummary']);
        $this->assertStringContainsString('27 WPM', $external['metricsummary']);
    }

    /**
     * A page whose signature badge says invalid is stored as invalid; an unrecognised page keeps a bare link.
     */
    public function test_secure_page_variants(): void {
        global $DB;

        $html = file_get_contents(__DIR__ . '/../../fixtures/verify_page_secure.html');

        $row = $this->record_secure();
        curl::mock_response(str_replace('status-badge status-verified', 'status-badge status-invalid', $html));
        $this->assertSame('invalid', manager::lookup((int) $row->id));
        $this->assertFalse(manager::to_external($DB->get_record(manager::TABLE, ['id' => $row->id]))['signaturevalid']);

        curl::mock_response('<html><body>Something else entirely</body></html>');
        $this->assertSame('secure', manager::lookup((int) $row->id));

        // A page describing another attestation is not trusted for this one.
        curl::mock_response(str_replace(self::FIXTURE_ID, '93716a4e-7f41-4a60-91e6-9b2b5c16a6cc', $html));
        $this->assertSame('secure', manager::lookup((int) $row->id));

        $this->assertSame(324, manager::parse_duration('5m 24s'));
        $this->assertSame(4320, manager::parse_duration('1h 12m'));
        $this->assertSame(12, manager::parse_duration('12s'));
        $this->assertNull(manager::parse_duration("{2014}"));
    }

    /**
     * Record a secure attestation for the student without going through a file upload.
     *
     * @return stdClass
     */
    private function record_secure(): stdClass {
        return manager::record([
            'attestationid' => self::FIXTURE_ID,
            'verifyurl' => 'https://cursivetechnology.com/v/' . self::FIXTURE_ID . '?tok=' . str_repeat('ab', 32),
            'sharemode' => pdf_parser::MODE_SECURE,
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
            'contenthash' => sha1('secure'),
            'filename' => 'review.pdf',
        ]);
    }

    /**
     * The queued task runs the lookup.
     */
    public function test_lookup_task_runs_the_lookup(): void {
        global $DB;

        $this->submit(self::FIXTURE);
        $task = $this->queued_lookups()[0];

        curl::mock_response(json_encode([
            'attestation_id' => self::FIXTURE_ID,
            'signature_valid' => true,
            'kid' => '05af2af2cea72999',
        ]));
        ob_start();
        $task->execute();
        $output = ob_get_clean();

        $this->assertStringContainsString('verified', $output);
        $this->assertEquals(manager::STATUS_VERIFIED, $DB->get_record(manager::TABLE, [])->status);
    }

    /**
     * Resetting the course removes its attestations.
     */
    public function test_course_reset_removes_attestations(): void {
        global $DB;

        $this->submit(self::FIXTURE);
        $this->assertCount(1, $DB->get_records(manager::TABLE));

        $event = \core\event\course_reset_ended::create([
            'context' => \context_course::instance($this->course->id),
            'other' => ['reset_options' => []],
        ]);
        \tiny_cursive\observers::reset_tracking_data($event);

        $this->assertCount(0, $DB->get_records(manager::TABLE));
    }

    /**
     * The analytics payload the grading pages load carries the attestations, so the modal can list them.
     */
    public function test_analytics_payload_lists_attestations(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/locallib.php');

        $this->submit(self::FIXTURE);

        $payload = tiny_cursive_get_user_submissions_data($this->student->id, 'assign', $this->assign->cmid);
        $this->assertTrue($payload['res']['hasattestations']);
        $this->assertCount(1, $payload['res']['attestations']);
        $this->assertSame(self::FIXTURE_ID, $payload['res']['attestations'][0]['attestationid']);
        $this->assertSame('pending', $payload['res']['attestations'][0]['status']);

        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $payload = tiny_cursive_get_user_submissions_data($other->id, 'assign', $this->assign->cmid);
        $this->assertFalse($payload['res']['hasattestations']);
        $this->assertSame([], $payload['res']['attestations']);
    }

    /**
     * The analytics templates list the attestations with a link to each verification page.
     */
    public function test_analytics_templates_render_attestations(): void {
        global $CFG, $OUTPUT;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/locallib.php');

        $this->submit(self::FIXTURE);
        $payload = tiny_cursive_get_user_submissions_data($this->student->id, 'assign', $this->assign->cmid);
        $context = ['tabledata' => $payload['res'], 'userid' => $this->student->id, 'apikey' => true];

        foreach (['tiny_cursive/analytics_modal', 'tiny_cursive/analytics_table'] as $template) {
            $html = $OUTPUT->render_from_template($template, $context);
            $this->assertStringContainsString('data-region="tiny_cursive-attestations"', $html, $template);
            $this->assertStringContainsString('https://cursivetechnology.com/verify/' . self::FIXTURE_ID, $html, $template);
            $this->assertStringContainsString(get_string('attestation_status_pending', 'tiny_cursive'), $html, $template);
        }

        $context['tabledata']['attestations'] = [];
        $context['tabledata']['hasattestations'] = false;
        $html = $OUTPUT->render_from_template('tiny_cursive/analytics_modal', $context);
        $this->assertStringNotContainsString('data-region="tiny_cursive-attestations"', $html);
    }

    /**
     * With no keystroke payload, the confirmed PDF metrics fill the analytics table slots.
     */
    public function test_pdf_metrics_fill_the_analytics_payload(): void {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/locallib.php');

        $row = $this->record_secure();
        curl::mock_response(file_get_contents(__DIR__ . '/../../fixtures/verify_page_secure.html'));
        manager::lookup((int) $row->id);

        $payload = tiny_cursive_get_user_submissions_data($this->student->id, 'assign', $this->assign->cmid)['res'];
        $this->assertTrue($payload['attestationsource']);
        $this->assertSame('review.pdf', $payload['attestationsourcefile']);
        $this->assertSame(324, $payload['total_time_seconds']);
        $this->assertSame(91, $payload['effort_ratio']);
        $this->assertSame(27, $payload['words_per_minute']);
        $this->assertSame(1146, $payload['word_count']);
        $this->assertSame(1, $payload['score']);

        // A real keystroke payload is left alone.
        $this->getDataGenerator()->get_plugin_generator('tiny_cursive')->create_submission([
            'userid' => $this->student->id,
            'cmid' => $this->assign->cmid,
            'total_time_seconds' => 626,
        ]);
        $payload = tiny_cursive_get_user_submissions_data($this->student->id, 'assign', $this->assign->cmid)['res'];
        $this->assertArrayNotHasKey('attestationsource', $payload);
        $this->assertEquals(626, $payload['total_time_seconds']);
        $this->assertTrue($payload['hasattestations']);
    }

    /**
     * Each upload says how its signing key relates to the student's other uploads and to other accounts.
     */
    public function test_key_consistency_across_uploads(): void {
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $keya = '05af2af2cea72999';
        $keyb = 'f0ad120608defb57';

        $first = $this->record_with_key((int) $this->student->id, self::FIXTURE_ID, $keya, 'a1');
        $this->assertSame('first', $this->annotated($first)['keystatus']);

        $second = $this->record_with_key((int) $this->student->id, '93716a4e-7f41-4a60-91e6-9b2b5c16a6cc', $keya, 'a2');
        $this->assertSame('same', $this->annotated($second)['keystatus']);
        $this->assertSame(1, $this->annotated($second)['keyuploads']);
        $this->assertStringContainsString('1 other upload', $this->annotated($first)['keynote']);

        $third = $this->record_with_key((int) $this->student->id, '649e24c9-9008-4482-9dcc-dc9ecce8cd89', $keyb, 'b1');
        $this->assertSame('new', $this->annotated($third)['keystatus']);
        $this->assertSame(1, $this->annotated($third)['otherkeys']);
        $this->assertSame('same', $this->annotated($first)['keystatus']);

        $this->record_with_key((int) $other->id, '11111111-2222-4333-8444-555555555555', $keya, 'o1');
        $this->assertSame('shared', $this->annotated($first)['keystatus']);
        $this->assertSame(1, $this->annotated($first)['sharedaccounts']);
        $this->assertSame('new', $this->annotated($third)['keystatus']);

        $history = manager::key_history((int) $this->student->id);
        $this->assertTrue($history['haskeys']);
        $this->assertSame(2, $history['distinctkeys']);
        $this->assertSame(3, $history['uploads']);
        $this->assertTrue($history['multiple']);
        $this->assertSame($keya, $history['keys'][0]['kid']);
        $this->assertSame(2, $history['keys'][0]['uploads']);
        $this->assertSame(1, $history['keys'][0]['sharedaccounts']);
        $this->assertSame(0, $history['keys'][1]['sharedaccounts']);
        $this->assertNull($history['pendingnote']);

        // A student looking at their own report or payload is not told about other accounts.
        $own = manager::key_history((int) $this->student->id, 0, false);
        $this->assertSame(0, $own['keys'][0]['sharedaccounts']);
        $this->assertNull($own['keys'][0]['sharednote']);

        $studentpayload = manager::for_payload((int) $this->assign->cmid, (int) $this->student->id, false);
        $this->assertSame(0, $studentpayload[0]['sharedaccounts']);
        $this->assertNotSame('shared', $studentpayload[0]['keystatus']);

        $graderpayload = manager::for_payload((int) $this->assign->cmid, (int) $this->student->id, true);
        $sharedrows = array_values(array_filter($graderpayload, static fn($r) => $r['kid'] === $keya));
        $this->assertSame('shared', $sharedrows[0]['keystatus']);
        $this->assertSame(1, $sharedrows[0]['sharedaccounts']);

        // An upload whose key is not known yet is counted, not listed.
        $this->record_secure();
        $history = manager::key_history((int) $this->student->id);
        $this->assertSame(1, $history['pending']);
        $this->assertStringContainsString('1 upload', $history['pendingnote']);

        $this->assertFalse(manager::key_history((int) $other->id, (int) $this->course->id + 1)['haskeys']);
        $courseid = (int) $this->course->id;
        $this->assertTrue(manager::key_history((int) $other->id, [$courseid, $courseid + 1])['haskeys']);
        $this->assertFalse(manager::key_history((int) $other->id, [$courseid + 1])['haskeys']);
    }

    /**
     * Record an attestation with a known signing key, as the XMP route would supply it.
     *
     * @param int $userid
     * @param string $attestationid
     * @param string $kid
     * @param string $seed Makes the content hash unique.
     * @return stdClass
     */
    private function record_with_key(int $userid, string $attestationid, string $kid, string $seed): stdClass {
        return manager::record([
            'attestationid' => $attestationid,
            'verifyurl' => 'https://cursivetechnology.com/verify/' . $attestationid,
            'sharemode' => pdf_parser::MODE_PUBLIC,
            'host' => 'cursivetechnology.com',
            'source' => pdf_parser::SOURCE_XMP,
            'kid' => $kid,
            'contenthash' => null,
            'docid' => null,
        ], (object) [
            'cmid' => $this->assign->cmid,
            'courseid' => $this->course->id,
            'resourceid' => 1,
            'userid' => $userid,
            'fileid' => 1,
            'contenthash' => sha1($seed),
            'filename' => $seed . '.pdf',
        ]);
    }

    /**
     * The row as the web service presents it, with its key relation computed afresh.
     *
     * @param stdClass $row
     * @return array
     */
    private function annotated(stdClass $row): array {
        global $DB;
        $records = manager::annotate_keys([$DB->get_record(manager::TABLE, ['id' => $row->id])]);
        return manager::to_external(reset($records));
    }

    /**
     * The course report groups uploads by student and activity, with the worst key relation on top.
     */
    public function test_uploads_for_report(): void {
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        // An activity with no uploads, in a course where Cursive is off so no form hook runs.
        $othercourse = $this->getDataGenerator()->create_course();
        $assign2 = $this->getDataGenerator()->create_module('assign', ['course' => $othercourse->id]);
        $keya = '05af2af2cea72999';

        $this->record_with_key((int) $this->student->id, self::FIXTURE_ID, $keya, 'a1');
        $this->record_with_key((int) $this->student->id, '93716a4e-7f41-4a60-91e6-9b2b5c16a6cc', $keya, 'a2');
        $this->record_with_key((int) $other->id, '11111111-2222-4333-8444-555555555555', $keya, 'o1');
        $this->record_secure(); // Same student and activity, key not known yet.

        $groups = manager::uploads_for_report((int) $this->course->id);
        $this->assertCount(2, $groups);
        $mine = $groups[$this->student->id . '-' . $this->assign->cmid];
        $this->assertSame(3, $mine->count);
        $this->assertSame(0, $mine->verified);
        $this->assertEqualsCanonicalizing(['review.pdf', 'a2.pdf', 'a1.pdf'], $mine->files);
        $this->assertSame([$keya], $mine->kids);
        $this->assertSame('shared', $mine->keystatus);
        $this->assertStringContainsString('1 other account', $mine->keynote);
        $this->assertSame(fullname($this->student), fullname($mine->user));

        $this->assertCount(1, manager::uploads_for_report((int) $this->course->id, 0, (int) $other->id));
        $this->assertCount(0, manager::uploads_for_report((int) $othercourse->id, (int) $assign2->cmid));
        $this->assertSame([], manager::uploads_for_report((int) $this->course->id + 1));
    }

    /**
     * Deleting the activity removes its attestation rows.
     */
    public function test_deleting_the_activity_removes_attestations(): void {
        global $DB;

        $this->submit(self::FIXTURE);
        $this->assertCount(1, $DB->get_records(manager::TABLE));

        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            \core_courseformat\formatactions::cm($this->course->id)->delete((int) $this->assign->cmid);
        } else {
            course_delete_module($this->assign->cmid);
        }

        $this->assertCount(0, $DB->get_records(manager::TABLE));
    }

    /**
     * Absolute path of the fixture.
     *
     * @return string
     */
    private function fixture_path(): string {
        global $CFG;
        return $CFG->dirroot . '/' . self::FIXTURE;
    }

    /**
     * "Remove submission" takes the attestations with it, and leaves other students' rows alone.
     */
    public function test_removing_the_submission_removes_attestations(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        $this->submit(self::FIXTURE);
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->record_with_key((int) $other->id, '11111111-2222-4333-8444-555555555555', 'aaaabbbbccccdddd', 'other');
        $this->assertSame(1, $DB->count_records(manager::TABLE, ['userid' => $this->student->id]));

        $this->setAdminUser();
        $cm = get_coursemodule_from_id('assign', $this->assign->cmid, 0, false, MUST_EXIST);
        $assign = new \assign(\context_module::instance($cm->id), $cm, $this->course);
        $this->assertTrue($assign->remove_submission($this->student->id));

        $this->assertSame(0, $DB->count_records(manager::TABLE, ['userid' => $this->student->id]));
        $this->assertSame(1, $DB->count_records(manager::TABLE, ['userid' => $other->id]));
    }

    /**
     * With scanning off nothing new is read, but replacing the PDF still drops its attestation.
     */
    public function test_replacing_the_file_prunes_while_scanning_is_off(): void {
        global $DB;

        $this->submit(self::FIXTURE);
        set_config('attestation_scan', 0, 'tiny_cursive');

        $this->submit(self::FIXTURE);
        $this->assertSame(1, $DB->count_records(manager::TABLE), 'The file is still there, so its row stays.');

        $this->submit(self::OTHER_FILE);
        $this->assertSame(0, $DB->count_records(manager::TABLE));

        $this->submit(self::FIXTURE);
        $this->assertSame(0, $DB->count_records(manager::TABLE), 'Nothing is read while scanning is off.');
    }
}
