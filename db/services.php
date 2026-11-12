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
 * Tiny cursive plugin.
 *
 * @package tiny_cursive
 * @copyright  CTI <info@cursivetechnology.com>
 * @author kuldeep singh <mca.kuldeep.sekhon@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'tiny_cursive_get_user_list' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'get_user_list',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'get quiz list by course',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:view',
    ],
    'tiny_cursive_get_module_list' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'get_module_list',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'get quiz list by course',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:view',
    ],
    'tiny_cursive_approve_token' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'cursive_approve_token_func',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'generate Reports for download',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:editsettings',
    ],
    'tiny_cursive_user_comments' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'cursive_user_comments_func',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'User Comments',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:write',
    ],
    'tiny_cursive_get_comment_link' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'get_comment_link',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => ' Comments Links',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:view',
    ],
    'tiny_cursive_get_assign_comment_link' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'get_assign_comment_link',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => ' Comments Links',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:view',
    ],
    'tiny_cursive_get_forum_comment_link' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'get_forum_comment_link',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'get forum comments links',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:view',
    ],
    'tiny_cursive_get_assign_grade_comment' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'get_assign_grade_comment',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'get assign grade comments',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:view',
    ],
    'tiny_cursive_user_list_submission_stats' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'get_user_list_submission_stats',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'get user submissions status',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:view',
    ],

    'tiny_cursive_filtered_writing' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'cursive_filtered_writing_func',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'generate Reports for download',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:view',
    ],
    'cursive_store_user_writing' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'store_user_writing',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'Storing User Writings',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:write',
    ],
    'tiny_cursive_get_reply_json' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'cursive_get_reply_json',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'return the stored json file',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:view',
    ],
    'tiny_cursive_get_writing_statistics' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'cursive_get_analytics',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'return the stored analytics data',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:view',
    ],
    'cursive_store_writing_differences' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'cursive_store_writing_differencs',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'store writing difference data',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:write',
    ],
    'tiny_cursive_get_writing_differences' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'cursive_get_writing_differencs',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'return the stored writing difference data',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:view',
    ],
    'tiny_cursive_generate_webtoken' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'generate_webtoken',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'Generate a webservice token',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:editsettings',
    ],
    'tiny_cursive_write_local_to_json' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'write_local_to_json',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'Store User writing as json',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:view',
    ],
    'tiny_cursive_get_config' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'cursive_get_config',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'get user configuration',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:writingreport',
    ],
    'tiny_cursive_get_guidance_state' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'get_guidance_state',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'Whether the viewer may see analytics guidance and their saved toggle state',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => '',
    ],
    'tiny_cursive_get_lesson_submission_data' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'get_lesson_submission_data',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'get lesson data',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:view',
    ],
    'tiny_cursive_disable_all_course' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'disable_cursive',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'disable cursive for all courses',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:editsettings',
    ],
    'tiny_cursive_get_oublog_submission_data' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'get_oublog_submission_data',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'get oublog data',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:view',
    ],
    'tiny_cursive_resubmit_payload_data' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'resubmit_payload_data',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'resubmit payload data',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:view',
    ],
    'tiny_cursive_get_autosave_content' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'get_autosave_content',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'resubmit payload data',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:view',
    ],
    'tiny_cursive_update_pdf_annote_id' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'update_pdf_annote_id',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'update resourceid for pdf annote analytics file',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:write',
    ],
    'tiny_cursive_remove_submission' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'remove_student_submission',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'remove cursive submission when student submission is removed.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:write, tiny/cursive:deletesubmission',
    ],
    'tiny_cursive_get_workshop_submission' => [
        'classname' => 'cursive_json_func_data',
        'methodname' => 'get_workshop_submission',
        'classpath' => '/lib/editor/tiny/plugins/cursive/externallib.php',
        'description' => 'get workshop submission data',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:view',
    ],
    'tiny_cursive_record_acknowledgement' => [
        'classname' => 'tiny_cursive\external\record_acknowledgement',
        'methodname' => 'execute',
        'description' => 'Record that the calling user acknowledged the data transparency notice',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => '',
    ],
    'tiny_cursive_get_file_attestations' => [
        'classname' => 'tiny_cursive\external\get_file_attestations',
        'methodname' => 'execute',
        'description' => 'List the Cursive attestations read from files uploaded to an assignment',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tiny/cursive:view',
    ],
];

// We define the services to install as pre-build services.
// A pre-build service is not editable by administrator.

$services = [
    'Cursive Json Service' => [
        'functions' => [
            'tiny_cursive_get_module_list',
            'tiny_cursive_user_comments',
            'tiny_cursive_get_comment_link',
            'tiny_cursive_user_list_submission_stats',
            'tiny_cursive_approve_token',
            'tiny_cursive_get_assign_comment_link',
            'tiny_cursive_get_forum_comment_link',
            'tiny_cursive_get_assign_grade_comment',
            'cursive_store_user_writing',
            'tiny_cursive_get_reply_json',
            'tiny_cursive_filtered_writing',
            'tiny_cursive_get_writing_statistics',
            'cursive_store_writing_differences',
            'tiny_cursive_get_writing_differences',
            'tiny_cursive_generate_webtoken',
            'tiny_cursive_write_local_to_json',
            'tiny_cursive_get_config',
        ],
        'shortname' => 'cursive_json_service',
        'downloadfiles' => 1, // Allow file downloads.
        'uploadfiles' => 1, // Allow file uploads.
        'restrictedusers' => 0,
        'enabled' => 1,
        'timecreated' => time(), // Time the service was created.
        'timemodified' => time(), // Time the service was last modified.
    ],
];
