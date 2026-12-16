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
use tiny_cursive\constants;

/**
 * Unit tests for the per-user writing report renderer.
 *
 * @package     tiny_cursive
 * @covers      \tiny_cursive_renderer
 * @copyright   2026 CTI <info@cursivetechnology.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class renderer_test extends advanced_testcase {
    /**
     * Set up test fixtures.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
    }

    /**
     * Render the per-user writing report for a target user and return the HTML.
     *
     * @param int $userid The user the report is about.
     * @param bool $allowallcourses Whether the "All courses" option is offered.
     * @return string
     */
    private function render_report(int $userid, bool $allowallcourses = true): string {
        global $PAGE;

        $PAGE->set_url('/lib/editor/tiny/plugins/cursive/writing_report.php', ['userid' => $userid]);
        $renderer = $PAGE->get_renderer('tiny_cursive');

        $userprofile = (object) ['word_count' => 0, 'total_time' => 0];
        $users = ['count' => 0, 'data' => []];

        ob_start();
        $renderer->tiny_cursive_user_writing_report(
            $users,
            $userprofile,
            $userid,
            0,
            10,
            '/lib/editor/tiny/plugins/cursive/writing_report.php',
            $allowallcourses
        );
        return (string) ob_get_clean();
    }

    /**
     * A page with no rows (an empty report, or a page past the last row) is still
     * headed with the name of the user the report is about, not the viewer's.
     */
    public function test_empty_page_is_headed_with_the_target_user(): void {
        $this->setAdminUser();

        $target = $this->getDataGenerator()->create_user([
            'firstname' => 'Zelda',
            'lastname'  => 'Quartermaine',
        ]);

        $html = $this->render_report((int) $target->id);

        $this->assertStringContainsString('Zelda Quartermaine', $html);
        $this->assertStringNotContainsString('Admin User', $html);
    }

    /**
     * The course filter offers exactly the courses where Cursive is enabled, using the
     * same precedence as the editor: a per-course override wins, otherwise the site flag.
     */
    public function test_course_filter_matches_is_course_enabled(): void {
        $this->setAdminUser();
        $generator = $this->getDataGenerator();

        $target = $generator->create_user();
        $overrideon  = $generator->create_course(['fullname' => 'Course Override On']);
        $overrideoff = $generator->create_course(['fullname' => 'Course Override Off']);
        $nooverride  = $generator->create_course(['fullname' => 'Course No Override']);
        foreach ([$overrideon, $overrideoff, $nooverride] as $course) {
            $generator->enrol_user($target->id, $course->id, 'student');
        }
        set_config("cursive-{$overrideon->id}", '1', 'tiny_cursive');
        set_config("cursive-{$overrideoff->id}", '0', 'tiny_cursive');

        // Site flag unset: only an explicit "on" override is enabled.
        unset_config('disabledall', 'tiny_cursive');
        $html = $this->render_report((int) $target->id);
        $this->assertStringContainsString('Course Override On', $html);
        $this->assertStringNotContainsString('Course Override Off', $html);
        $this->assertStringNotContainsString('Course No Override', $html);
        $this->assertFalse(constants::is_course_enabled((int) $nooverride->id));

        // Site disabled: same as unset.
        set_config('disabledall', '1', 'tiny_cursive');
        $html = $this->render_report((int) $target->id);
        $this->assertStringContainsString('Course Override On', $html);
        $this->assertStringNotContainsString('Course Override Off', $html);
        $this->assertStringNotContainsString('Course No Override', $html);

        // Site enabled: courses without an override follow the site flag, an "off" override still wins.
        set_config('disabledall', '0', 'tiny_cursive');
        $html = $this->render_report((int) $target->id);
        $this->assertStringContainsString('Course Override On', $html);
        $this->assertStringNotContainsString('Course Override Off', $html);
        $this->assertStringContainsString('Course No Override', $html);
        $this->assertTrue(constants::is_course_enabled((int) $nooverride->id));
    }
}
