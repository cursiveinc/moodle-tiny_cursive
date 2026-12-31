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

/**
 * Tiny cursive plugin upgrade script.
 *
 * @package tiny_cursive
 * @copyright  CTI <info@cursivetechnology.com>
 * @author kuldeep singh <mca.kuldeep.sekhon@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die(); // phpcs:ignore moodle.Files.MoodleInternal.MoodleInternalNotNeeded

use tiny_cursive\task\post_upgrade_task;
/**
 * Run all ClamAV plugin upgrade steps between the current DB version and the current version on disk.
 *
 * @param int $oldversion The old version of atto in the DB.
 * @return bool
 */
function xmldb_tiny_cursive_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2023041937) {
        $table = new xmldb_table('tiny_cursive_files');
        $field = new xmldb_field('questionid', XMLDB_TYPE_INTEGER, '20', null, null, null, '0', 'uploaded');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2023041937, 'tiny', 'cursive');
    }

    if ($oldversion < 2024060227) {
        $table = new xmldb_table('tiny_cursive_writing_diff');
        // Check if the table exists.
        if ($dbman->table_exists($table)) {
            // Drop the existing table.
            $dbman->drop_table($table);
        }

        // Define table fields.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('file_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('reconstructed_text', XMLDB_TYPE_TEXT, 'long', null, XMLDB_NOTNULL, null, null);
        $table->add_field('submitted_text', XMLDB_TYPE_TEXT, 'long', null, XMLDB_NOTNULL, null, null);
        $table->add_field('meta', XMLDB_TYPE_TEXT, 'medium', null, null, null, null);

        // Define table keys.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        // Create the new table.
        $dbman->create_table($table);

        // Save upgrade path.
        upgrade_plugin_savepoint(true, 2024060227, 'tiny', 'cursive');
    }

    if ($oldversion < 2024060228) {
        $table = new xmldb_table('tiny_cursive_files');
        $field = new xmldb_field('content', XMLDB_TYPE_TEXT, null, null, null, null, null, 'filename');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2024060228, 'tiny', 'cursive');
    }

    if ($oldversion < 2024060283) {
        $table = new xmldb_table('tiny_cursive_user_writing');
        $field = new xmldb_field('quality_access', XMLDB_TYPE_INTEGER, 2, null, XMLDB_NOTNULL, null, '0', 'copy_behavior');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2024060283, 'tiny', 'cursive');
    }

    if ($oldversion < 2024062004) {
        $table = new xmldb_table('tiny_cursive_files');
        $field = new xmldb_field('original_content', XMLDB_TYPE_TEXT, null, null, false, null, null, 'content');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2024062004, 'tiny', 'cursive');
    }

    // Added Indexing into existing tables.
    if ($oldversion < 2026013002) {
        $table = new xmldb_table('tiny_cursive_files');

        // Composite index for the most common query pattern (non-quiz modules).
        $index = new xmldb_index(
            'idx_files_lookup',
            XMLDB_INDEX_NOTUNIQUE,
            ['cmid', 'modulename', 'resourceid', 'userid']
        );
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Composite index for quiz queries that include questionid.
        $index = new xmldb_index(
            'idx_files_quiz_lookup',
            XMLDB_INDEX_NOTUNIQUE,
            ['cmid', 'modulename', 'resourceid', 'userid', 'questionid']
        );
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Supporting index for user-level queries.
        $index = new xmldb_index('idx_files_userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Supporting index for course-level queries.
        $index = new xmldb_index('idx_files_courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Index for upload status queries.
        $index = new xmldb_index('idx_files_uploaded', XMLDB_INDEX_NOTUNIQUE, ['uploaded']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        $table = new xmldb_table('tiny_cursive_comments');

        // Composite index for the most common query pattern (non-quiz modules).
        $index = new xmldb_index(
            'idx_comments_lookup',
            XMLDB_INDEX_NOTUNIQUE,
            ['cmid', 'modulename', 'resourceid', 'userid']
        );
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Composite index for quiz queries that include questionid.
        $index = new xmldb_index(
            'idx_comments_quiz_lookup',
            XMLDB_INDEX_NOTUNIQUE,
            ['cmid', 'modulename', 'resourceid', 'userid', 'questionid']
        );
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Supporting index for user-level queries.
        $index = new xmldb_index('idx_comments_userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Supporting index for course-level queries.
        $index = new xmldb_index('idx_comments_courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        $table = new xmldb_table('tiny_cursive_user_writing');

        // Index for efficient joins with tiny_cursive_files.
        $index = new xmldb_index('idx_user_writing_fileid', XMLDB_INDEX_NOTUNIQUE, ['file_id']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        $table = new xmldb_table('tiny_cursive_writing_diff');

        // Index for efficient joins with tiny_cursive_files.
        $index = new xmldb_index('idx_writing_diff_fileid', XMLDB_INDEX_NOTUNIQUE, ['file_id']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Savepoint reached.
        upgrade_plugin_savepoint(true, 2026013002, 'tiny', 'cursive');
    }

    if ($oldversion < 2026042300) {
        $table = new xmldb_table('tiny_cursive_user_writing');

        $field = new xmldb_field('user_agent', XMLDB_TYPE_TEXT, null, null, null, null, null, 'score');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Savepoint.
        upgrade_plugin_savepoint(true, 2026042300, 'tiny', 'cursive');
    }

    if ($oldversion < 2026052200) {
        // Define table tiny_cursive_quality_metrics to be dropped if it exists.
        $table = new xmldb_table('tiny_cursive_quality_metrics');

        // Conditionally drop the table.
        if ($dbman->table_exists($table)) {
            $dbman->drop_table($table);
        }

        // Tiny Cursive savepoint reached.
        upgrade_plugin_savepoint(true, 2026052200, 'tiny', 'cursive');
    }

    if ($oldversion < 2026082001) {
        $table = new xmldb_table('tiny_cursive_user_writing');

        // Re-apply the 2026042300 step. Its savepoint is unreachable for sites that
        // installed or upgraded at 2026052100-2026052200, where user_agent was absent
        // from both install.xml and upgrade.php: their recorded version is already
        // above 2026042300, so that block can never run for them again.
        $field = new xmldb_field('user_agent', XMLDB_TYPE_TEXT, null, null, null, null, null, 'score');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $oldfield = new xmldb_field('quality_access');

        if ($dbman->field_exists($table, $oldfield)) {
            $dbman->drop_field($table, $oldfield);
        }

        // Savepoint reached.
        upgrade_plugin_savepoint(true, 2026082001, 'tiny', 'cursive');
    }

    if ($oldversion < 2026100601) {
        // Define table tiny_cursive_notice: the append-only acknowledgement log.
        $table = new xmldb_table('tiny_cursive_notice');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('noticeversion', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('noticetexthash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('idx_notice_user_version', XMLDB_INDEX_UNIQUE, ['userid', 'noticeversion']);
        $table->add_index('idx_notice_timecreated', XMLDB_INDEX_NOTUNIQUE, ['timecreated']);
        $table->add_index('idx_notice_texthash', XMLDB_INDEX_NOTUNIQUE, ['noticetexthash']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Define table tiny_cursive_notice_text: one row per distinct wording ever shown.
        $table = new xmldb_table('tiny_cursive_notice_text');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('noticetexthash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_field('noticetext', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('lang', XMLDB_TYPE_CHAR, '30', null, XMLDB_NOTNULL, null, null);
        $table->add_field('noticeversion', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('idx_notice_text_hash', XMLDB_INDEX_UNIQUE, ['noticetexthash']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Cursive savepoint reached.
        upgrade_plugin_savepoint(true, 2026100601, 'tiny', 'cursive');
    }

    if ($oldversion < 2026100602) {
        // PDF Annotator captures made by students while student view was off were never linked
        // to their comment. Link the ones that can be matched and move the rest aside, so a
        // student's next annotation is not appended to an old capture.
        \tiny_cursive\helper::relink_pending_pdfannotator_captures(null, null, true);

        // Cursive savepoint reached.
        upgrade_plugin_savepoint(true, 2026100602, 'tiny', 'cursive');
    }

    if ($oldversion < 2026123000) {
        // Define table tiny_cursive_attestation: Cursive attestations read from uploaded PDFs.
        $table = new xmldb_table('tiny_cursive_attestation');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('modulename', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, 'assign');
        $table->add_field('resourceid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('fileid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('contenthash', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
        $table->add_field('filename', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('attestationid', XMLDB_TYPE_CHAR, '36', null, XMLDB_NOTNULL, null, null);
        $table->add_field('verifyurl', XMLDB_TYPE_CHAR, '1333', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sharemode', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'secure');
        $table->add_field('source', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'link');
        $table->add_field('status', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('kid', XMLDB_TYPE_CHAR, '16', null, null, null, null);
        $table->add_field('doctitle', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('metadata', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('idx_attest_cm_user', XMLDB_INDEX_NOTUNIQUE, ['cmid', 'userid']);
        $table->add_index('idx_attest_file', XMLDB_INDEX_UNIQUE, ['cmid', 'userid', 'contenthash', 'attestationid']);
        $table->add_index('idx_attest_courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
        $table->add_index('idx_attest_kid', XMLDB_INDEX_NOTUNIQUE, ['kid']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Cursive savepoint reached.
        upgrade_plugin_savepoint(true, 2026123000, 'tiny', 'cursive');
    }

    if ($oldversion < 2026123100) {
        // Raised by every save, so an upload can tell whether the content changed while it was being sent.
        $table = new xmldb_table('tiny_cursive_files');
        $field = new xmldb_field('revision', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'questionid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Cursive savepoint reached.
        upgrade_plugin_savepoint(true, 2026123100, 'tiny', 'cursive');
    }

    post_upgrade_task::queue();

    return true;
}
