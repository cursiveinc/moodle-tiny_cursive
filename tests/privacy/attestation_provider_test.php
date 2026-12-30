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

namespace tiny_cursive\privacy;

use context_module;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use stdClass;
use tiny_cursive\local\attestation\manager;
use tiny_cursive\local\attestation\pdf_parser;

/**
 * Privacy provider tests for the attestations read from uploaded PDFs.
 *
 * @package    tiny_cursive
 * @category   test
 * @copyright  2026 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tiny_cursive\privacy\provider
 */
final class attestation_provider_test extends provider_testcase {
    /** @var stdClass */
    private $course;

    /** @var stdClass */
    private $assign1;

    /** @var stdClass */
    private $assign2;

    /** @var stdClass */
    private $student1;

    /** @var stdClass */
    private $student2;

    /**
     * Two assignments; student 1 has attestations in both, student 2 in the first only.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $this->course = $this->getDataGenerator()->create_course();
        $this->assign1 = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id]);
        $this->assign2 = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id]);
        $this->student1 = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->student2 = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->student1->id = (int) $this->student1->id;
        $this->student2->id = (int) $this->student2->id;

        $this->record((int) $this->student1->id, (int) $this->assign1->cmid, '0f1e2d3c-4b5a-4968-8776-655443322110');
        $this->record((int) $this->student1->id, (int) $this->assign2->cmid, '93716a4e-7f41-4a60-91e6-9b2b5c16a6cc');
        $this->record((int) $this->student2->id, (int) $this->assign1->cmid, '649e24c9-9008-4482-9dcc-dc9ecce8cd89');
    }

    /**
     * Record one attestation.
     *
     * @param int $userid
     * @param int $cmid
     * @param string $attestationid
     */
    private function record(int $userid, int $cmid, string $attestationid): void {
        manager::record([
            'attestationid' => $attestationid,
            'verifyurl' => 'https://cursivetechnology.com/v/' . $attestationid . '?tok=' . str_repeat('ab', 32),
            'sharemode' => pdf_parser::MODE_SECURE,
            'host' => 'cursivetechnology.com',
            'source' => pdf_parser::SOURCE_LINK,
            'kid' => null,
            'contenthash' => null,
            'docid' => null,
        ], (object) [
            'cmid' => $cmid,
            'courseid' => $this->course->id,
            'resourceid' => 1,
            'userid' => $userid,
            'fileid' => 1,
            'contenthash' => sha1($attestationid),
            'filename' => 'review.pdf',
        ]);
    }

    /**
     * Rows remaining per (user, cmid).
     *
     * @param int $userid
     * @param int $cmid
     * @return int
     */
    private function rows(int $userid, int $cmid): int {
        global $DB;
        return $DB->count_records(manager::TABLE, ['userid' => $userid, 'cmid' => $cmid]);
    }

    /**
     * Contexts and users are reported from the attestation table.
     */
    public function test_contexts_and_users(): void {
        $context1 = context_module::instance($this->assign1->cmid);
        $context2 = context_module::instance($this->assign2->cmid);

        $contextids = array_map('intval', provider::get_contexts_for_userid($this->student1->id)->get_contextids());
        $this->assertContains($context1->id, $contextids);
        $this->assertContains($context2->id, $contextids);
        $others = array_map('intval', provider::get_contexts_for_userid($this->student2->id)->get_contextids());
        $this->assertNotContains($context2->id, $others);

        $userlist = new userlist($context1, 'tiny_cursive');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$this->student1->id, $this->student2->id], $userlist->get_userids());

        $userlist = new userlist($context2, 'tiny_cursive');
        provider::get_users_in_context($userlist);
        $this->assertSame([(int) $this->student1->id], array_map('intval', $userlist->get_userids()));
    }

    /**
     * Export writes the attestations of the approved context only.
     */
    public function test_export(): void {
        $context1 = context_module::instance($this->assign1->cmid);
        $context2 = context_module::instance($this->assign2->cmid);

        $contextlist = new approved_contextlist($this->student1, 'tiny_cursive', [$context1->id]);
        provider::export_user_data($contextlist);

        $path = [get_string('pluginname', 'tiny_cursive'), get_string('privacy:attestations', 'tiny_cursive')];
        $exported = writer::with_context($context1)->get_data($path);
        $this->assertCount(1, $exported->attestations);
        $this->assertSame('0f1e2d3c-4b5a-4968-8776-655443322110', $exported->attestations[0]->attestationid);
        $this->assertSame('pending', $exported->attestations[0]->status);
        $this->assertSame(pdf_parser::SOURCE_LINK, $exported->attestations[0]->source);
        $this->assertNotEmpty($exported->attestations[0]->timemodified);
        $this->assertEmpty((array) writer::with_context($context2)->get_data($path));
    }

    /**
     * Every metadata field and summary string declared by the provider exists in tiny_cursive.
     */
    public function test_metadata_strings_exist(): void {
        $collection = new \core_privacy\local\metadata\collection('tiny_cursive');
        provider::get_metadata($collection);
        $strings = get_string_manager();

        foreach ($collection->get_collection() as $item) {
            $this->assertTrue($strings->string_exists($item->get_summary(), 'tiny_cursive'), $item->get_summary());
            foreach ($item->get_privacy_fields() ?? [] as $fieldstr) {
                $this->assertTrue($strings->string_exists($fieldstr, 'tiny_cursive'), $fieldstr);
            }
        }
    }

    /**
     * Deleting a user's data in a context leaves the other context and the other user alone.
     */
    public function test_delete_data_for_user(): void {
        $context1 = context_module::instance($this->assign1->cmid);

        provider::delete_data_for_user(new approved_contextlist($this->student1, 'tiny_cursive', [$context1->id]));

        $this->assertSame(0, $this->rows($this->student1->id, (int) $this->assign1->cmid));
        $this->assertSame(1, $this->rows($this->student1->id, (int) $this->assign2->cmid));
        $this->assertSame(1, $this->rows($this->student2->id, (int) $this->assign1->cmid));
    }

    /**
     * Deleting some users in a context, and everyone in a context.
     */
    public function test_delete_data_for_users_and_context(): void {
        $context1 = context_module::instance($this->assign1->cmid);
        $context2 = context_module::instance($this->assign2->cmid);

        provider::delete_data_for_users(new approved_userlist($context1, 'tiny_cursive', [$this->student2->id]));
        $this->assertSame(1, $this->rows($this->student1->id, (int) $this->assign1->cmid));
        $this->assertSame(0, $this->rows($this->student2->id, (int) $this->assign1->cmid));

        provider::delete_data_for_all_users_in_context($context2);
        $this->assertSame(0, $this->rows($this->student1->id, (int) $this->assign2->cmid));
        $this->assertSame(1, $this->rows($this->student1->id, (int) $this->assign1->cmid));
    }
}
