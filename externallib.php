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

use mod_quiz\quiz_settings;
use tiny_cursive\tiny_cursive_data;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use tiny_cursive\constants;
use tiny_cursive\helper;

defined('MOODLE_INTERNAL') || die;

require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once(__DIR__ . '/locallib.php');

/**
 * Tiny cursive plugin.
 *
 * @package tiny_cursive
 * @copyright  CTI <info@cursivetechnology.com>
 * @author kuldeep singh <mca.kuldeep.sekhon@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cursive_json_func_data extends external_api {
    /**
     * get_user_list_parameters.
     *
     * @return external_function_parameters
     */
    public static function get_user_list_parameters() {
        return new external_function_parameters(
            [
                'page' => new external_value(PARAM_INT, '', VALUE_DEFAULT, null),
                'courseid' => new external_value(PARAM_INT, 'Course id', VALUE_DEFAULT, null),
            ],
        );
    }

    /**
     * Get list of users
     *
     * @param int|null $page Page number
     * @param int|null $courseid ID of the course
     * @return false|string JSON encoded list of users or false on failure
     * @throws coding_exception
     * @throws invalid_parameter_exception
     * @throws moodle_exception
     */
    public static function get_user_list($page, $courseid) {

        global $DB;

        // Validate parameters.
        $params = self::validate_parameters(
            self::get_user_list_parameters(),
            [
                'page' => $page,
                'courseid' => $courseid,
            ],
        );

        // Get course context — capability must be checked on the course, not on an
        // arbitrary first module. Using MUST_EXIST also prevents a null-dereference
        // fatal error when the course has no modules.
        $course = $DB->get_record('course', ['id' => $params['courseid']], '*', MUST_EXIST);
        $context = context_course::instance($course->id);
        self::validate_context($context);
        require_capability('tiny/cursive:view', $context);
        // Get the list of users in the course.
        $users = tiny_cursive_data::get_courses_users($params);

        // Return the user list as JSON.
        return json_encode($users);
    }


    /**
     * get_user_list_returns
     *
     * @return external_value
     */
    public static function get_user_list_returns() {
        return new external_value(PARAM_TEXT, 'All quizzes');
    }

    /**
     * get_module_list_parameters
     *
     * @return external_function_parameters
     */
    public static function get_module_list_parameters() {
        return new external_function_parameters(
            [
                'page' => new external_value(PARAM_INT, 'pagenumber', VALUE_DEFAULT, null),
                'courseid' => new external_value(PARAM_INT, 'Course id', VALUE_DEFAULT, null),
            ],
        );
    }

    /**
     * Get list of modules in a course
     *
     * @param int|null $page Page number
     * @param int|null $courseid ID of the course
     * @return false|string JSON encoded list of modules or false on failure
     * @throws coding_exception
     * @throws invalid_parameter_exception
     * @throws moodle_exception
     */
    public static function get_module_list($page, $courseid) {

        global $CFG, $DB;
        require_once($CFG->libdir . '/accesslib.php');

        // Validate parameters.
        $params = self::validate_parameters(
            self::get_module_list_parameters(),
            [
                'page' => $page,
                'courseid' => $courseid,
            ],
        );

        // Get course context — capability must be checked on the course, not on an
        // arbitrary first module. Using MUST_EXIST also prevents a null-dereference
        // fatal error when the course has no modules.
        $course = $DB->get_record('course', ['id' => $params['courseid']], '*', MUST_EXIST);
        $context = context_course::instance($course->id);
        self::validate_context($context);
        require_capability('tiny/cursive:view', $context);
        // Get the list of modules in the course.
        $modules = tiny_cursive_data::get_courses_modules($params);

        // Return the module list as JSON.
        return json_encode($modules);
    }



     /**
      * Returns description of get_module_list() result value
      *
      * @return external_value The return value definition for module list response
      */
    public static function get_module_list_returns() {
        return new external_value(PARAM_TEXT, 'All quizzes');
    }

     /**
      * Returns the parameters definition for cursive_user_comments_func
      *
      * @return external_function_parameters Parameters definition for storing user comments
      */
    public static function cursive_user_comments_func_parameters() {
        return new external_function_parameters(
            [
                'modulename' => new external_value(PARAM_TEXT, 'modulename', VALUE_DEFAULT, ''),
                'cmid' => new external_value(PARAM_INT, 'cmid', VALUE_DEFAULT, 0),
                'resourceid' => new external_value(PARAM_INT, 'resourceid', VALUE_DEFAULT, 0),
                'courseid' => new external_value(PARAM_INT, 'courseid', VALUE_DEFAULT, 0),
                'usercomment' => new external_value(PARAM_TEXT, 'usercomment', VALUE_DEFAULT, null),
                'timemodified' => new external_value(PARAM_INT, 'timemodified', VALUE_DEFAULT, 0),
                'editorid' => new external_value(PARAM_TEXT, 'editorid', VALUE_DEFAULT, ''),
            ],
        );
    }

    /**
     * Store user comments for cursive writing
     *
     * @param string $modulename The name of the module
     * @param int $cmid Course module ID
     * @param int $resourceid Resource ID
     * @param int $courseid Course ID
     * @param string $usercomment The user's comment text
     * @param int $timemodified Time when comment was modified
     * @param string $editorid Editor instance ID
     * @return bool True if comment saved successfully, false otherwise
     * @throws coding_exception If parameters are invalid
     * @throws moodle_exception If user lacks required capabilities
     */
    public static function cursive_user_comments_func(
        $modulename,
        $cmid,
        $resourceid,
        $courseid,
        $usercomment,
        $timemodified,
        $editorid,
    ) {
        global $DB, $USER, $CFG;

        $params = self::validate_parameters(
            self::cursive_user_comments_func_parameters(),
            [
                'modulename' => $modulename,
                'cmid' => $cmid,
                'resourceid' => $resourceid,
                'courseid' => $courseid,
                'usercomment' => $usercomment,
                'timemodified' => $timemodified,
                'editorid' => $editorid,
            ],
        );
        require_once($CFG->libdir . '/accesslib.php');
        // Capability check.
        $context = context_module::instance($params['cmid']);
        self::validate_context($context);
        require_capability("tiny/cursive:write", $context);

        $userid = $USER->id;
        $editoridarr = explode(':', $params['editorid']);
        if (count($editoridarr) > 1) {
            $uniqueid = substr($editoridarr[0] . "\n", 1);
            $slot = substr($editoridarr[1] . "\n", 0, -11);
            $quba = question_engine::load_questions_usage_by_activity($uniqueid);
            $question = $quba->get_question($slot, false);
            $questionid = $question->id;
        }
        $dataobject = new stdClass();
        $dataobject->userid = $userid;
        $dataobject->cmid = $params['cmid'];
        $dataobject->modulename = $params['modulename'];
        $dataobject->resourceid = $params['resourceid'];
        $dataobject->courseid = $params['courseid'];
        $dataobject->questionid = $questionid ?? 0;
        $dataobject->usercomment = $params['usercomment'];
        $dataobject->timemodified = $params['timemodified'];

        try {
            $commentid = (int) $DB->insert_record('tiny_cursive_comments', $dataobject);
            \tiny_cursive\event\comment_created::create_for_comment(
                $context,
                $commentid,
                $params['modulename'],
                (int) $params['resourceid']
            )->trigger();
            return true;
        } catch (moodle_exception $e) {
            debugging($e->getMessage());
            return false;
        }
    }

    /**
     * Returns the expected return value for the user comments function
     *
     * @return external_value The return value definition for user comments response
     */
    public static function cursive_user_comments_func_returns() {
        return new external_value(PARAM_BOOL, 'All User Comments');
    }


    /**
     * cursive_approve_token_func_parameters
     *
     * @return external_function_parameters
     */
    public static function cursive_approve_token_func_parameters() {
        return new external_function_parameters(
            [
                'token' => new external_value(PARAM_TEXT, 'usertoken', VALUE_DEFAULT, ''),
            ],
        );
    }

    /**
     * Verifies and approves a token by sending it to a remote server for validation
     *
     * @param string $token The token to verify and approve
     * @return bool|string Returns the server response if successful, false on failure
     * @throws coding_exception If parameters are invalid
     * @throws dml_exception If there is a database error
     * @throws moodle_exception If token verification fails or there are other errors
     */
    public static function cursive_approve_token_func($token) {
        global $CFG;

        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/lib.php');
        $params = self::validate_parameters(
            self::cursive_approve_token_func_parameters(),
            [
                'token' => $token,
            ],
        );
        // Check if the user has the required capability.
        $context = context_system::instance(); // Assuming a system-wide capability check.
        self::validate_context($context);
        require_capability('tiny/cursive:editsettings', $context);

        $result = cursive_approve_token();

        return $result;
    }


    /**
     * Returns the expected return value for the token approval function
     *
     * @return external_value The return value definition for token approval response
     */
    public static function cursive_approve_token_func_returns() {
        return new external_value(PARAM_TEXT, 'Token Approved');
    }

    /**
     * Returns the parameters definition for get_comment_link function
     *
     * @return external_function_parameters Parameters definition for get_comment_link
     */
    public static function get_comment_link_parameters() {
        return new external_function_parameters(
            [
                'id' => new external_value(PARAM_INT, 'id', VALUE_DEFAULT, null),
                'modulename' => new external_value(PARAM_TEXT, 'modulename', VALUE_DEFAULT, ''),
                'cmid' => new external_value(PARAM_INT, 'cmid', VALUE_DEFAULT, null),
                'questionid' => new external_value(PARAM_INT, 'questionid', VALUE_DEFAULT, null),
                'userid' => new external_value(PARAM_INT, 'userid', VALUE_DEFAULT, null),
                'slot' => new external_value(PARAM_INT, 'Question slot, used when questionid is not known', VALUE_DEFAULT, 0),
            ],
        );
    }

    /**
     * Retrieves comment links and associated data for a given resource
     *
     * @param int $id The resource ID
     * @param string $modulename The name of the module (e.g. 'quiz')
     * @param int $cmid The course module ID
     * @param int $questionid The question ID
     * @param int $userid The user ID
     * @param int $slot The question's slot in the attempt, used when questionid is empty
     * @return string JSON encoded array containing comment data and user writing metrics
     * @throws coding_exception If parameters are invalid
     * @throws dml_exception If there is a database error
     * @throws invalid_parameter_exception If parameters fail validation
     * @throws moodle_exception If capability check fails
     */
    public static function get_comment_link($id, $modulename, $cmid, $questionid, $userid, $slot = 0) {
        global $DB, $CFG, $USER;
        require_once($CFG->dirroot . '/lib/accesslib.php');
        require_once($CFG->dirroot . '/question/lib.php');
        $params = self::validate_parameters(
            self::get_comment_link_parameters(),
            [
                'id' => $id,
                'modulename' => $modulename,
                'cmid' => $cmid,
                'questionid' => $questionid,
                'userid' => $userid,
                'slot' => $slot,
            ],
        );

        $context = context_module::instance($params['cmid']);
        self::validate_context($context);
        require_capability("tiny/cursive:writingreport", $context);

        if (
            !has_capability('tiny/cursive:view', $context) &&
                (int) $params['userid'] !== (int) $USER->id
        ) {
            throw new required_capability_exception($context, 'tiny/cursive:view', 'nopermissions', '');
        }

        // This endpoint only ever serves quiz review pages; every other module has its
        // own webservice (cursive_get_assign_comment_link, cursive_get_forum_comment_link,
        // and so on). Reject anything else rather than falling through to a branch no
        // caller reaches.
        if ($params['modulename'] !== 'quiz') {
            throw new invalid_parameter_exception('modulename must be "quiz"');
        }

        // The review page only names the question to people who may edit it, so other teachers send
        // the slot. The attempt has to belong to this quiz and to the user being asked about.
        if (empty($params['questionid']) && $params['slot'] > 0) {
            $params['questionid'] = (int) $DB->get_field_sql(
                "SELECT qa.questionid
                   FROM {quiz_attempts} quiza
                   JOIN {course_modules} cm ON cm.instance = quiza.quiz AND cm.id = :cmid
                   JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
                   JOIN {question_attempts} qa ON qa.questionusageid = quiza.uniqueid AND qa.slot = :slot
                  WHERE quiza.id = :attemptid AND quiza.userid = :userid",
                [
                    'cmid' => $params['cmid'],
                    'slot' => $params['slot'],
                    'attemptid' => $params['id'],
                    'userid' => $params['userid'],
                ],
            );
        }

        $data['filename'] = '';
        $conditions = [
            "resourceid" => $params['id'],
            "cmid" => $params['cmid'],
            "questionid" => $params['questionid'],
            'userid' => $params['userid'],
        ];
        $table = 'tiny_cursive_comments';
        $recs = $DB->get_records($table, $conditions);
        $sql = 'SELECT filename, content, userid, id AS file_id, uploaded
                  FROM {tiny_cursive_files}
                 WHERE resourceid = :resourceid AND cmid = :cmid
                       AND modulename = :modulename AND questionid=:questionid AND userid = :userid ';
        $filename = $DB->get_record_sql(
            $sql,
            [
                'resourceid' => $params['id'],
                'cmid' => $params['cmid'],
                'modulename' => $params['modulename'],
                'questionid' => $params['questionid'],
                "userid" => $params['userid'],
            ],
        );
        if ($filename) {
            $data['filename'] = $filename->filename;
            $data['questionid'] = $params['questionid'];

            if ($data['filename']) {
                $sql = 'SELECT id AS fileid
                          FROM {tiny_cursive_files}
                         WHERE userid = :userid ORDER BY id ASC';
                $firstfiles = $DB->get_records_sql($sql, ['userid' => $filename->userid], 0, 1);
                $ffile = reset($firstfiles);

                if ($ffile && $ffile->fileid == $filename->file_id) {
                    $data['first_file'] = 1;
                } else {
                    $data['first_file'] = 0;
                }
            }

            if ($filename->file_id) {
                $sql = 'SELECT uwr.*, diff.meta as effort_ratio
                        FROM {tiny_cursive_user_writing} uwr
                    LEFT JOIN {tiny_cursive_writing_diff} diff ON uwr.file_id = diff.file_id
                        WHERE uwr.file_id = :fileid';
                $report = $DB->get_record_sql($sql, ['fileid' => $filename->file_id]);
                if (isset($report->effort_ratio)) {
                    $report->effort_ratio = intval(floatval($report->effort_ratio) * 100);
                }
                if ($report) {
                    $data['score'] = $report->score;
                    $data['total_time_seconds'] = $report->total_time_seconds;
                    $data['word_count'] = $report->word_count;
                    $data['words_per_minute'] = $report->words_per_minute;
                    $data['backspace_percent'] = $report->backspace_percent;
                    $data['copy_behavior'] = $report->copy_behavior;
                    $data['key_count'] = $report->key_count;
                    $data['file_id'] = $filename->file_id;
                    $data['character_count'] = $report->character_count;
                    $data['characters_per_minute'] = $report->characters_per_minute;
                    $data['keys_per_minute'] = $report->keys_per_minute;
                    $data['effort_ratio'] = $report->effort_ratio ?? 0;
                    $data['user_agent'] = $report->user_agent;
                    $data['uploaded'] = $filename->uploaded;
                }
            }
        }
        $usercomment = [];
        if ($recs) {
            foreach ($recs as $key => $rec) {
                array_push($usercomment, $rec);
            }
            $data['resubmit'] = constants::is_resubmitable($data, $filename->file_id);
            $data['file_id'] = $filename->file_id ?? null;
            $data['cmid'] = $params['cmid'];
            return self::json_encode_safe(['usercomment' => $usercomment, 'data' => $data]);
        } else {
            return self::json_encode_safe(['usercomment' => 'comments', 'data' => $data]);
        }
    }


    /**
     * get_comment_link_returns
     *
     * @return external_value
     */
    public static function get_comment_link_returns() {
        return new external_value(PARAM_TEXT, 'Comment Link');
    }

    /**
     * get_forum_comment_link_parameters
     *
     * @return external_function_parameters
     */
    public static function get_forum_comment_link_parameters() {
        return new external_function_parameters(
            [
                'id' => new external_value(PARAM_INT, 'id', VALUE_DEFAULT, null),
                'modulename' => new external_value(PARAM_TEXT, 'modulename', VALUE_DEFAULT, ''),
                'cmid' => new external_value(PARAM_INT, 'cmid', VALUE_DEFAULT, 0),
            ],
        );
    }


    /**
     * Get forum comment link data
     *
     * @param int $id The resource ID
     * @param string $modulename The name of the module
     * @param int|null $cmid The course module ID
     * @return string JSON encoded comment and data
     * @throws coding_exception
     * @throws invalid_parameter_exception
     * @throws moodle_exception
     */
    public static function get_forum_comment_link($id, $modulename, $cmid = null) {
        global $DB, $CFG, $USER;
        require_once($CFG->dirroot . '/lib/accesslib.php');
        require_once($CFG->dirroot . '/question/lib.php');

        $params = self::validate_parameters(
            self::get_forum_comment_link_parameters(),
            [
                'id' => (int) $id,
                'modulename' => $modulename,
                'cmid' => (int) $cmid,
            ],
        );

        $context = context_module::instance($params['cmid']);
        self::validate_context($context);
        require_capability('tiny/cursive:writingreport', $context);

        // Use the caller's modulename (forum/workshop/diary) rather than hardcoding "forum",
        // so cite-source citations resolve for every module that shares this endpoint.
        $conditions = [
            'resourceid' => $params['id'],
            'modulename' => $params['modulename'],
            'cmid' => $params['cmid'],
        ];
        if (!has_capability('tiny/cursive:view', $context)) {
            $conditions['userid'] = $USER->id;
        }
        $recs = $DB->get_records('tiny_cursive_comments', $conditions);

        $sqlparams = ['id' => $params['id'], 'cmid' => $params['cmid'], 'modulename' => $params['modulename']];
        $attempts = "SELECT uw.total_time_seconds, uw.word_count, uw.words_per_minute, uf.uploaded, uw.user_agent,
                            uw.backspace_percent, uw.score, uw.copy_behavior, uf.resourceid,
                            uf.modulename, uf.userid, uf.filename, uw.file_id,
                            diff.meta AS effort_ratio
                        FROM {tiny_cursive_files} uf
                        LEFT JOIN {tiny_cursive_user_writing} uw ON uw.file_id = uf.id
                LEFT JOIN {tiny_cursive_writing_diff} diff ON uf.id = diff.file_id
                     WHERE uf.resourceid = :id
                           AND uf.cmid = :cmid
                           AND uf.modulename = :modulename";

        if (!has_capability('tiny/cursive:view', $context)) {
            $attempts .= " AND uf.userid = :userid";
            $sqlparams['userid'] = $USER->id;
        }

        $records = $DB->get_records_sql($attempts, $sqlparams, 0, 1);
        $data = reset($records) ?: new stdClass();
        if (isset($data->effort_ratio)) {
            $data->effort_ratio = intval(floatval($data->effort_ratio) * 100);
        }
        $data = (array) $data;
        $data['first_file'] = 0;

        if (!isset($data['filename'])) {
            $sql = 'SELECT id as file_id, filename, userid, content
                      FROM {tiny_cursive_files}
                     WHERE resourceid = :resourceid
                            AND cmid = :cmid
                            AND modulename = :modulename';
            $sqlfileparams = [
                'resourceid' => $params['id'],
                'cmid' => $params['cmid'],
                'modulename' => $params['modulename'],
            ];
            if (!has_capability('tiny/cursive:view', $context)) {
                $sql .= " AND userid = :userid";
                $sqlfileparams['userid'] = $USER->id;
            }
            $filenames = $DB->get_records_sql($sql, $sqlfileparams, 0, 1);
            $filename = reset($filenames);

            // A resource with no capture record (e.g. a diary entry written before Cursive was
            // enabled, or a teacher-created entry) yields no file row. Guard the access so the
            // endpoint returns data without a filename instead of erroring; callers already treat
            // a missing filename as "no indicator".
            if ($filename) {
                $data['filename'] = $filename->filename;
                $data['file_id'] = $filename->file_id;
                $data['resubmit'] = constants::is_resubmitable($data, $filename->file_id);
                $data['cmid'] = $params['cmid'];

                $sql = 'SELECT id
                          FROM {tiny_cursive_files}
                         WHERE userid = :userid ORDER BY id ASC';
                $firstfiles = $DB->get_records_sql($sql, ['userid' => $filename->userid], 0, 1);
                $firstfile = reset($firstfiles);
                if ($firstfile && $firstfile->id == $filename->file_id) {
                    $data['first_file'] = 1;
                }
            }
        }

        if (!empty($data['userid']) && !empty($data['file_id'])) {
            $sql = 'SELECT id
                      FROM {tiny_cursive_files}
                     WHERE userid = :userid ORDER BY id ASC';
            $firstfiles = $DB->get_records_sql($sql, ['userid' => $data['userid']], 0, 1);
            $firstfile = reset($firstfiles);
            if ($firstfile && $firstfile->id == $data['file_id']) {
                $data['first_file'] = 1;
            }
        }

        $usercomment = [];
        if ($recs) {
            foreach ($recs as $key => $rec) {
                array_push($usercomment, $rec);
            }

            return self::json_encode_safe(['usercomment' => $usercomment, 'data' => $data]);
        } else {
            return self::json_encode_safe(['usercomment' => 'comments', 'data' => $data]);
        }
    }

    /**
     * Returns description of get_forum_comment_link() result value
     *
     * @return external_value The return value definition for forum comment link response
     */
    public static function get_forum_comment_link_returns() {
        return new external_value(PARAM_TEXT, 'Comment Link');
    }

    /**
     * Returns the parameters definition for get_assign_comment_link function
     *
     * @return external_function_parameters Parameters definition for assignment comment link
     */
    public static function get_assign_comment_link_parameters() {
        return new external_function_parameters(
            [
                'id' => new external_value(PARAM_INT, 'id', VALUE_REQUIRED),
                'modulename' => new external_value(PARAM_TEXT, 'modulename', VALUE_REQUIRED),
                'cmid' => new external_value(PARAM_INT, 'cmid', VALUE_REQUIRED),
            ],
        );
    }

    /**
     * Get assignment comment link
     *
     * @param int $id The assignment submission ID
     * @param string $modulename The module name
     * @param int $cmid The course module ID
     * @return false|string JSON encoded comment data
     * @throws coding_exception
     * @throws dml_exception
     * @throws invalid_parameter_exception
     * @throws moodle_exception
     */
    public static function get_assign_comment_link($id, $modulename, $cmid) {
        global $DB;

        $params = self::validate_parameters(
            self::get_assign_comment_link_parameters(),
            [
                'id' => $id,
                'modulename' => $modulename,
                'cmid' => $cmid,
            ],
        );

        // Check if user has capability to view assignment comments.
        $context = context_module::instance($params['cmid']);
        self::validate_context($context);
        require_capability('tiny/cursive:view', $context);

        $recassignsubmission = $DB->get_record('assign_submission', ['id' => $params['id']], '*', false);
        $userid = $recassignsubmission->userid;
        $conditions = ["userid" => $userid, 'modulename' => $params['modulename'], 'cmid' => $params['cmid']];
        $recs = $DB->get_records('tiny_cursive_comments', $conditions);
        $usercomment = [];
        if ($recs) {
            foreach ($recs as $rec) {
                array_push($usercomment, $rec);
            }
            return self::json_encode_safe($usercomment);
        } else {
            return self::json_encode_safe([['usercomment' => 'comments']]);
        }
    }

    /**
     * Returns description of get_assign_comment_link() result value
     *
     * @return external_value The return value definition for assignment comment link response
     */
    public static function get_assign_comment_link_returns() {
        return new external_value(PARAM_TEXT, 'Comment Link');
    }

    /**
     * Returns the parameters definition for get_assign_grade_comment function
     *
     * @return external_function_parameters Parameters definition for assignment grade comment
     */
    public static function get_assign_grade_comment_parameters() {
        return new external_function_parameters(
            [
                'id' => new external_value(PARAM_INT, 'id', VALUE_REQUIRED),
                'modulename' => new external_value(PARAM_TEXT, 'modulename', VALUE_REQUIRED),
                'cmid' => new external_value(PARAM_INT, 'cmid', VALUE_REQUIRED),
            ],
        );
    }

    /**
     * Get assignment grade comment data
     *
     * @param int $id The user ID
     * @param string $modulename The module name
     * @param int $cmid The course module ID
     * @return false|string JSON encoded comment and data
     * @throws coding_exception
     * @throws dml_exception
     * @throws invalid_parameter_exception
     * @throws moodle_exception
     */
    public static function get_assign_grade_comment($id, $modulename, $cmid) {
        global $DB;

        $params = self::validate_parameters(
            self::get_assign_grade_comment_parameters(),
            [
                'id' => $id,
                'modulename' => $modulename,
                'cmid' => $cmid,
            ],
        );

        // Check if user has capability to view assignment comments.
        $context = context_module::instance($params['cmid']);
        self::validate_context($context);
        require_capability('tiny/cursive:view', $context);

        $conditions = ["userid" => $params['id'], 'modulename' => $params['modulename'], 'cmid' => $params['cmid']];
        $table = 'tiny_cursive_comments';
        $recs = $DB->get_records($table, $conditions);

        $attempts = "SELECT uw.total_time_seconds, uw.word_count, uw.words_per_minute, uw.user_agent,
                            uw.backspace_percent, uw.score, uw.copy_behavior, uf.resourceid,
                            uf.modulename, uf.userid, uw.file_id, uf.filename, uf.uploaded,
                            diff.meta AS effort_ratio
                       FROM {tiny_cursive_user_writing} uw
                       JOIN {tiny_cursive_files} uf ON uw.file_id = uf.id
                  LEFT JOIN {tiny_cursive_writing_diff} diff ON uw.file_id = diff.file_id
                      WHERE uf.userid = :id
                            AND uf.cmid = :cmid
                            AND uf.modulename = :modulename";

        $data =
            $DB->get_record_sql(
                $attempts,
                [
                    'id' => $params['id'],
                    'cmid' => $params['cmid'],
                    'modulename' => $params['modulename'],
                ],
            );
        if (isset($data->effort_ratio)) {
            $data->effort_ratio = intval(floatval($data->effort_ratio) * 100);
        }
        $data = (array) $data;
        if (!isset($data['filename'])) {
            $sql = 'SELECT filename, content, id, userid
                      FROM {tiny_cursive_files}
                     WHERE userid = :userid
                            AND cmid = :cmid
                            AND modulename = :modulename';
            $filename = $DB->get_record_sql(
                $sql,
                ['userid' => $params['id'], 'cmid' => $params['cmid'], 'modulename' => $params['modulename']],
            );

            if ($filename) {
                $data['filename'] = $filename->filename;
                $data['file_id'] = $filename->id;
                $data['userid'] = $filename->userid;
            }
        }
        if (!empty($data['filename'])) {
            $sql = 'SELECT id AS fileid
                      FROM {tiny_cursive_files}
                     WHERE userid = :userid ORDER BY id ASC';
            $firstfiles = $DB->get_records_sql($sql, ['userid' => $data['userid']], 0, 1);
            $ffile = reset($firstfiles);

            if ($ffile && $ffile->fileid == $data['file_id']) {
                $data['first_file'] = 1;
            } else {
                $data['first_file'] = 0;
            }
        }
        $data['resubmit'] = constants::is_resubmitable($data, $data['file_id'] ?? null);
        $data['file_id'] = $data['file_id'] ?? null;
        $data['cmid'] = $params['cmid'];
        // Attestations read from the PDFs this user uploaded, shown in the analytics modal.
        $data['attestations'] = \tiny_cursive\local\attestation\manager::for_payload(
            (int) $params['cmid'],
            (int) $params['id'],
            true
        );
        $data['hasattestations'] = !empty($data['attestations']);
        $data = \tiny_cursive\local\attestation\manager::apply_to_payload($data);
        $usercomment = [];
        if ($recs) {
            foreach ($recs as $key => $rec) {
                array_push($usercomment, $rec);
            }
            return self::json_encode_safe(['usercomment' => $usercomment, 'data' => $data]);
        } else {
            return self::json_encode_safe(['usercomment' => 'comments', 'data' => $data]);
        }
    }

    /**
     * Returns description of get_assign_grade_comment() result value
     *
     * @return external_value The return value definition for assignment grade comment response
     */
    public static function get_assign_grade_comment_returns() {
        return new external_value(PARAM_TEXT, 'Comment Link');
    }

    /**
     * Returns parameters for getting user list submission statistics
     *
     * @return external_function_parameters Parameters definition for submission stats
     */
    public static function get_user_list_submission_stats_parameters() {
        return new external_function_parameters(
            [
                'id' => new external_value(PARAM_INT, 'id', VALUE_DEFAULT, null),
                'modulename' => new external_value(PARAM_TEXT, 'modulename', VALUE_DEFAULT, ''),
                'cmid' => new external_value(PARAM_INT, 'cmid', VALUE_DEFAULT, null),
                'filename' => new external_value(PARAM_TEXT, 'filename', VALUE_DEFAULT, ''),
            ],
        );
    }

    /**
     * Get user list submission statistics
     *
     * @param int $id The user ID
     * @param string $modulename The module name
     * @param int $cmid The course module ID
     * @return false|string JSON encoded submission statistics
     * @throws coding_exception
     * @throws invalid_parameter_exception
     * @throws moodle_exception
     */
    public static function get_user_list_submission_stats($id, $modulename, $cmid) {
        global $USER;

        $params = self::validate_parameters(
            self::get_user_list_submission_stats_parameters(),
            [
                'id' => $id,
                'modulename' => $modulename,
                'cmid' => $cmid,
            ],
        );
        $context = context_module::instance($params['cmid']);
        self::validate_context($context);
        require_capability("tiny/cursive:writingreport", $context);

        if (
            !has_capability('tiny/cursive:view', $context) &&
                (int) $params['id'] !== (int) $USER->id
        ) {
            throw new required_capability_exception($context, 'tiny/cursive:view', 'nopermissions', '');
        }

        $rec = tiny_cursive_get_user_submissions_data($params['id'], $params['modulename'], $params['cmid']);

        return self::json_encode_safe($rec);
    }

    /**
     * Returns description of get_user_list_submission_stats() result value
     *
     * @return external_value The return value definition for submission stats response
     */
    public static function get_user_list_submission_stats_returns() {
        return new external_value(PARAM_TEXT, 'Comment Link');
    }

    /**
     * Returns parameters for filtering writing data
     *
     * @return external_function_parameters Parameters definition for filtering writing data
     */
    public static function cursive_filtered_writing_func_parameters() {
        return new external_function_parameters(
            [
                'id' => new external_value(PARAM_INT, 'id', VALUE_REQUIRED, 0),
            ],
        );
    }

    /**
     * Get filtered writing data for a course
     *
     * @param int $id Course ID
     * @return string|false JSON encoded data containing filtered writing statistics
     * @throws coding_exception If parameters are invalid
     * @throws dml_exception If database query fails
     * @throws invalid_parameter_exception If parameters validation fails
     * @throws moodle_exception If context validation fails
     */
    public static function cursive_filtered_writing_func($id) {
        global $DB, $USER;

        $vparams = self::validate_parameters(
            self::cursive_filtered_writing_func_parameters(),
            [
                'id' => $id,
            ],
        );

        $userid = $USER->id;
        $params = [];

        // Get course context — capability must be checked on the course, not on an
        // arbitrary first module. Using MUST_EXIST also prevents a null-dereference
        // fatal error when the course has no modules.
        $course = $DB->get_record('course', ['id' => $vparams['id']], '*', MUST_EXIST);
        $context = context_course::instance($course->id);
        self::validate_context($context);
        require_capability('tiny/cursive:view', $context);

        $attempts = "SELECT qa.resourceid AS attemptid, qa.timemodified, uw.score, uw.copy_behavior, u.id AS userid,
                            u.firstname, u.lastname, u.email,  qa.cmid AS cmid, qa.courseid, qa.filename, uw.word_count,
                            uw.words_per_minute, uw.total_time_seconds, uw.backspace_percent, uw.user_agent
                       FROM {user} u
                       JOIN {tiny_cursive_files} qa ON u.id = qa.userid
                  LEFT JOIN {tiny_cursive_user_writing} uw ON qa.id = uw.file_id
                      WHERE qa.userid <> :guestid";

        $params = ['guestid' => guest_user()->id];
        if ($userid != 0) {
            $attempts .= " AND qa.userid = :userid";
            $params['userid'] = $userid;
        }
        if ($vparams['id'] != 0) {
            $attempts .= " AND qa.courseid = :id";
            $params['id'] = $vparams['id'];
        }
        $res = $DB->get_records_sql($attempts, $params);
        $recs = [];
        foreach ($res as $key => $value) {
            $value->timemodified = date("l jS \of F Y h:i:s A", $value->timemodified);
            $value->icon = 'fa fa-circle-o';
            $value->color = 'grey';
            array_push($recs, $value);
        }
        $resncount = ['count' => count($res), 'data' => $recs];
        return json_encode($resncount);
    }

    /**
     * Returns description of method result value for cursive_filtered_writing_func
     *
     * @return external_value The return value definition for filtered writing data
     */
    public static function cursive_filtered_writing_func_returns() {
        return new external_value(PARAM_TEXT, 'Comment Link');
    }

    /**
     * Returns parameters for store_user_writing method
     *
     * @return external_function_parameters Parameters definition for storing user writing data
     */
    public static function store_user_writing_parameters() {
        return new external_function_parameters(self::storing_user_writing_param());
    }

    /**
     * Stores user writing data in the database
     *
     * @param int $personid User ID
     * @param int $fileid File ID to store data for
     * @param int $charactercount Total number of characters typed
     * @param int $totaltimeseconds Total time spent writing in seconds
     * @param float $charactersperminute Characters typed per minute
     * @param int $keycount Total number of keystrokes
     * @param float $keysperminute Keystrokes per minute
     * @param int $wordcount Total number of words written
     * @param float $wordsperminute Words written per minute
     * @param float $backspacepercent Percentage of backspace usage
     * @param string $copybehavior Copy/paste behavior flag
     * @param float $score Writing score
     * @param string $useragent User agent flag ex. mobile, tablet.
     * @return array Array containing status and message
     */
    public static function store_user_writing(
        $personid,
        $fileid,
        $charactercount,
        $totaltimeseconds,
        $charactersperminute,
        $keycount,
        $keysperminute,
        $wordcount,
        $wordsperminute,
        $backspacepercent,
        $copybehavior,
        $score,
        $useragent,
    ) {
        global $DB;

        $params = self::validate_parameters(
            self::store_user_writing_parameters(),
            [
                'person_id' => $personid,
                'file_id' => $fileid,
                'character_count' => $charactercount,
                'total_time_seconds' => $totaltimeseconds,
                'characters_per_minute' => $charactersperminute,
                'key_count' => $keycount,
                'keys_per_minute' => $keysperminute,
                'word_count' => $wordcount,
                'words_per_minute' => $wordsperminute,
                'backspace_percent' => $backspacepercent,
                'copy_behavior' => $copybehavior,
                'score' => $score,
                'user_agent' => $useragent,
            ],
        );

        try {
            $context = context_system::instance();
            // Assuming a system-wide capability check.
            self::validate_context($context);
            require_capability('tiny/cursive:editsettings', $context);

            $backspacepercent = round($params['backspace_percent'], 4);

            // Check if the record exists.
            $recordexists = $DB->record_exists('tiny_cursive_user_writing', ['file_id' => $params['file_id']]);
            // Retrieve existing data or initialize a new stdClass object.
            $data =
                $recordexists ? $DB->get_record('tiny_cursive_user_writing', ['file_id' => $params['file_id']]) : new stdClass();

            // Populate data attributes.
            $data->file_id = $params['file_id'];
            $data->total_time_seconds = $params['total_time_seconds'];
            $data->key_count = $params['key_count'];
            $data->keys_per_minute = $params['keys_per_minute'];
            $data->character_count = $params['character_count'];
            $data->characters_per_minute = $params['characters_per_minute'];
            $data->word_count = $params['word_count'];
            $data->words_per_minute = $params['words_per_minute'];
            $data->backspace_percent = $params['backspace_percent'];
            $data->score = $params['score'];
            $data->copy_behavior = $params['copy_behavior'];
            $data->user_agent = $params['user_agent'];

            // Update or insert the record.
            if ($recordexists) {
                $DB->update_record('tiny_cursive_user_writing', $data);
                $recordid = (int) $data->id;
            } else {
                $recordid = (int) $DB->insert_record('tiny_cursive_user_writing', $data);
            }

            \tiny_cursive\event\user_writing_stored::create_for_record(
                $recordid,
                (int) $params['file_id'],
                (int) $params['person_id']
            )->trigger();

            // Return success status.
            return [
                'status' => get_string('success', 'tiny_cursive'),
                'message' => get_string('data_save', 'tiny_cursive'),
            ];
        } catch (dml_exception $e) {
            // Return failure status with error message.
            return [
                'status' => get_string('failed', 'tiny_cursive'),
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Returns description of method result value for store_user_writing
     *
     * @return external_single_structure Returns structure containing status and message
     */
    public static function store_user_writing_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_TEXT, 'status message'),
            'message' => new external_value(PARAM_TEXT, 'message'),
        ]);
    }


    /**
     * Returns parameters for getting reply JSON
     *
     * @return external_function_parameters Parameters definition for getting reply JSON
     */
    public static function cursive_get_reply_json_parameters() {
        return new external_function_parameters([
            'filepath' => new external_value(PARAM_FILE, 'filepath', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Get reply JSON data for a file
     *
     * @param string $filepath Path to the file to get reply JSON for
     * @return stdClass Object containing status and data
     * @throws coding_exception
     * @throws dml_exception
     * @throws invalid_parameter_exception
     * @throws moodle_exception
     */
    public static function cursive_get_reply_json($filepath) {
        global $DB, $USER;

        $params = self::validate_parameters(
            self::cursive_get_reply_json_parameters(),
            [
                'filepath' => $filepath,
            ],
        );
        $parts = explode('_', $params['filepath']);
        if (count($parts) < 3 || !ctype_digit($parts[0]) || !ctype_digit($parts[1]) || !ctype_digit($parts[2])) {
            throw new invalid_parameter_exception('Invalid capture filename.');
        }
        $userid = (int) $parts[0];
        $resourceid = (int) $parts[1];
        $cmid = (int) $parts[2];

        $context = context_module::instance($cmid);
        self::validate_context($context);
        require_capability("tiny/cursive:writingreport", $context);
        if ((int) $USER->id !== $userid) {
            require_capability('tiny/cursive:view', $context);
        }

        $conditions = [
            'filename' => $params['filepath'],
            'userid' => $userid,
            'resourceid' => $resourceid,
            'cmid' => $cmid,
        ];
        $filedata = $DB->get_record('tiny_cursive_files', $conditions, '*', MUST_EXIST);

        $data = new stdClass();
        $content = $filedata->content ?: false;
        $data->status = $content !== false;
        $query = [
            'userid' => $userid,
            'resourceid' => $resourceid,
            'cmid' => $cmid,
            'modulename' => '%_autosave',
        ];
        $where = 'userid = :userid AND resourceid = :resourceid AND cmid = :cmid ' .
            'AND modulename NOT LIKE :modulename';
        $records = $DB->get_records_select('tiny_cursive_comments', $where, $query);
        $data->comments = self::json_encode_safe(array_column($records, 'usercomment'));
        if ($content === false) {
            $content = get_string('filenotfoundor', 'tiny_cursive');
        } else {
            $decodedcontent = json_decode($content, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decodedcontent)) {
                $content = self::json_encode_safe($decodedcontent);
            }
        }
        $data->data = $content;
        $data->original = $filedata->original_content ? s($filedata->original_content) : false;
        return $data;
    }

    /**
     * Returns description of method result value for cursive_get_reply_json
     *
     * @return external_single_structure Returns structure containing status and data
     */
    public static function cursive_get_reply_json_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_BOOL, "file status"),
            'data' => new external_value(PARAM_TEXT, 'Reply Json'),
            'comments' => new external_value(PARAM_TEXT, 'Comments'),
            'original' => new external_value(PARAM_TEXT, 'Original Content'),
        ]);
    }

    /**
     * Method storing_user_writing_param
     *
     * @return array array of parameters for storing data
     */
    public static function storing_user_writing_param() {
        return [
            'person_id' => new external_value(PARAM_INT, 'person or user id', VALUE_REQUIRED),
            'file_id' => new external_value(PARAM_INT, 'file_id', VALUE_REQUIRED),
            'character_count' => new external_value(PARAM_INT, 'character_count', VALUE_REQUIRED),
            'total_time_seconds' => new external_value(PARAM_INT, 'total_time_seconds', VALUE_REQUIRED),
            'characters_per_minute' => new external_value(PARAM_INT, 'characters_per_minute', VALUE_REQUIRED),
            'key_count' => new external_value(PARAM_INT, 'key_count', VALUE_REQUIRED),
            'keys_per_minute' => new external_value(PARAM_INT, 'keys per minutes', VALUE_REQUIRED),
            'word_count' => new external_value(PARAM_INT, 'word_count', VALUE_REQUIRED),
            'words_per_minute' => new external_value(PARAM_INT, 'words_per_minute', VALUE_REQUIRED),
            'backspace_percent' => new external_value(PARAM_FLOAT, 'backspace_percent', VALUE_REQUIRED),
            'copy_behavior' => new external_value(PARAM_FLOAT, 'copy_behavior', VALUE_REQUIRED),
            'score' => new external_value(PARAM_FLOAT, 'score', VALUE_DEFAULT, 0),
            'user_agent' => new external_value(PARAM_TEXT, 'user_agent', VALUE_DEFAULT, 'default'),
        ];
    }
    /**
     * Returns parameters for store_user_writing method
     *
     * @return external_function_parameters Parameters definition for storing user writing data
     */
    public static function cursive_get_analytics_parameters() {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'cmid', VALUE_REQUIRED, 0, true),
            'fileid' => new external_value(PARAM_INT, 'file id', VALUE_REQUIRED, 0, true),
        ]);
    }

    /**
     * Get analytics data for a user submission
     *
     * @param int $cmid Course module ID
     * @param int $fileid File ID
     * @return array Analytics data
     * @throws coding_exception
     * @throws dml_exception
     * @throws invalid_parameter_exception
     * @throws moodle_exception
     */
    public static function cursive_get_analytics($cmid, $fileid) {
        global $DB, $USER;

        $vparams = self::validate_parameters(
            self::cursive_get_analytics_parameters(),
            [
                'cmid' => $cmid,
                'fileid' => $fileid,
            ],
        );

        $context = context_module::instance($vparams['cmid']);
        self::validate_context($context);
        require_capability('tiny/cursive:writingreport', $context);

        $file = $DB->get_record('tiny_cursive_files', ['id' => $vparams['fileid']]);
        if (!$file) {
            throw new invalid_parameter_exception('Invalid file ID');
        }
        if ((int)$file->cmid !== (int)$vparams['cmid']) {
            throw new invalid_parameter_exception('File does not belong to specified course module');
        }
        if (!has_capability('tiny/cursive:view', $context) && (int)$file->userid !== (int)$USER->id) {
            throw new required_capability_exception($context, 'tiny/cursive:view', 'nopermissions', '');
        }

        $sql = "SELECT u.*, d.meta as effort_ratio, cf.userid, cf.uploaded
                  FROM {tiny_cursive_user_writing} u
             LEFT JOIN {tiny_cursive_writing_diff} d ON u.file_id = d.file_id
             LEFT JOIN {tiny_cursive_files} cf ON u.file_id = cf.id
                 WHERE u.file_id = :fileid";

        $params = ['fileid' => $vparams['fileid']];
        $rec = $DB->get_record_sql($sql, $params);
        if (isset($rec->effort_ratio)) {
            $rec->effort_ratio = round($rec->effort_ratio * 100, 2);
        }

        if ($rec) {
            $sql = 'SELECT id AS fileid
                      FROM {tiny_cursive_files}
                     WHERE userid = :userid ORDER BY id ASC';
            $firstfiles = $DB->get_records_sql($sql, ['userid' => $rec->userid], 0, 1);
            $ffile = reset($firstfiles);

            if ($ffile && $ffile->fileid == $rec->file_id) {
                $rec->first_file = 1;
            } else {
                $rec->first_file = 0;
            }
            $rec->resubmit = constants::is_resubmitable($rec, $vparams['fileid']);
            $rec->file_id = $vparams['fileid'];
            $rec->cmid = $vparams['cmid'];
        } else {
            $rec = new stdClass();
            $rec->resubmit = constants::is_resubmitable($rec, $vparams['fileid']);
            $rec->file_id = $vparams['fileid'];
            $rec->cmid = $vparams['cmid'];
        }

        return ['data' => json_encode($rec)];
    }

    /**
     * Returns parameters for cursive_get_analytics method
     *
     * @return external_function_parameters Parameters definition for storing quality metrics data
     */
    public static function cursive_get_analytics_returns() {
        return new external_single_structure([
            'data' => new external_value(PARAM_TEXT, 'Record object'),
        ]);
    }

    /**
     * Returns parameters for store_user_writing method
     *
     * @return external_function_parameters Parameters definition for storing user writing data
     */
    public static function cursive_store_writing_differencs_parameters() {
        return new external_function_parameters([
            'fileid' => new external_value(PARAM_INT, 'file id', VALUE_REQUIRED, 0, true),
            'reconstructed_text' => new external_value(PARAM_TEXT, 'original writing contents', VALUE_REQUIRED, "", true),
            // Base64-encoded JSON, so type cleaning cannot see the HTML inside it. The decoded
            // value is sanitised where it is rendered: pdfexport::prepare_data_structure() and
            // renderComparisonContent() in amd/src/analytic_events.js.
            'submitted_text' => new external_value(PARAM_RAW, 'base64-encoded writing html contents', VALUE_REQUIRED, "", true),
            'meta' => new external_value(PARAM_TEXT, 'meta data', VALUE_DEFAULT, null, true),
        ]);
    }

    /**
     * Store writing differences between reconstructed and submitted text
     *
     * @param int $fileid File identifier
     * @param string $reconstructedtext Original reconstructed text
     * @param string $submittedtext Final submitted text
     * @param string|null $meta Optional metadata
     */
    public static function cursive_store_writing_differencs($fileid, $reconstructedtext, $submittedtext, $meta = null) {
        global $DB;

        $params = self::validate_parameters(
            self::cursive_store_writing_differencs_parameters(),
            [
                'fileid' => $fileid,
                'reconstructed_text' => $reconstructedtext,
                'submitted_text' => $submittedtext,
                'meta' => $meta,
            ],
        );

        $context = context_system::instance(); // Assuming a system-wide capability check.
        self::validate_context($context);
        require_capability('tiny/cursive:editsettings', $context);

        $recordexists = $DB->record_exists('tiny_cursive_writing_diff', ['file_id' => $params['fileid']]);
        $record = $recordexists ? $DB->get_record('tiny_cursive_writing_diff', ['file_id' => $params['fileid']]) : new stdClass();
        $record->file_id = $params['fileid'];
        $record->reconstructed_text = $params['reconstructed_text'];
        $record->submitted_text = $params['submitted_text'];
        $record->meta = $params['meta']; // Add the meta field.

        try {
            if ($recordexists) {
                $DB->update_record('tiny_cursive_writing_diff', $record);
                $recordid = (int) $record->id;
            } else {
                $recordid = (int) $DB->insert_record('tiny_cursive_writing_diff', $record);
            }

            \tiny_cursive\event\writing_diff_stored::create_for_record(
                $recordid,
                (int) $params['fileid']
            )->trigger();

            return [
                'status' => get_string('success', 'tiny_cursive'),
                'message' => get_string('data_save', 'tiny_cursive'),
            ];
        } catch (moodle_exception $e) {
            // Handle the exception.
            return [
                'status' => get_string('failed', 'tiny_cursive'),
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Returns parameters for store_user_writing method
     *
     * @return external_function_parameters Parameters definition for storing user writing data
     */
    public static function cursive_store_writing_differencs_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_TEXT, 'Status message'),
            'message' => new external_value(PARAM_TEXT, 'Message'),
        ]);
    }


    /**
     * Returns parameters for cursive_get_writing_diff method
     *
     * @return external_single_structure Returns structure containing status and message
     */
    public static function cursive_get_writing_differencs_parameters() {
        return new external_function_parameters([
            'fileid' => new external_value(PARAM_INT, 'file id', VALUE_REQUIRED, 0, true),
        ]);
    }

    /**
     * Get writing differences for a user submission
     *
     * @param int $fileid File identifier
     * @return array Writing differences data
     * @throws coding_exception
     * @throws dml_exception
     * @throws invalid_parameter_exception
     * @throws moodle_exception
     */
    public static function cursive_get_writing_differencs($fileid) {
        global $DB, $USER;

        $vparams = self::validate_parameters(
            self::cursive_get_writing_differencs_parameters(),
            [
                'fileid' => $fileid,
            ],
        );

        $file = $DB->get_record(
            'tiny_cursive_files',
            ['id' => $vparams['fileid']],
            'id, cmid, filename, userid',
        );
        if (!$file) {
            throw new invalid_parameter_exception('Invalid file ID');
        }

        $cmid = (int)$file->cmid;
        if (empty($cmid)) {
            $parts = explode('_', $file->filename);
            $cmid = isset($parts[2]) ? (int)$parts[2] : 0;
        }

        $context = context_module::instance($cmid);
        self::validate_context($context);
        require_capability("tiny/cursive:writingreport", $context);

        if (!has_capability('tiny/cursive:view', $context) && (int)$file->userid !== (int)$USER->id) {
            throw new required_capability_exception($context, 'tiny/cursive:view', 'nopermissions', '');
        }

        $sql = "SELECT WD.*, CF.cmid, CF.resourceid, CF.modulename, COUNT(CC.id) AS commentscount, CF.userid, CF.questionid
                  FROM {tiny_cursive_writing_diff} WD
                  JOIN {tiny_cursive_files} CF ON CF.id = WD.file_id
             LEFT JOIN {tiny_cursive_comments} CC ON CC.resourceid = CF.resourceid
                                                AND CC.modulename = CF.modulename
                                                AND CC.cmid = CF.cmid
                                                AND CC.userid = CF.userid
                                                AND CC.questionid = CF.questionid
                 WHERE WD.file_id = :fileid
              GROUP BY WD.id, CF.userid, CF.questionid, CF.cmid, CF.resourceid, CF.modulename";

        $params = ['fileid' => $vparams['fileid']];
        $data = $DB->get_record_sql($sql, $params);
        if ($data) {
            $comments = $DB->get_records(
                'tiny_cursive_comments',
                [
                    'resourceid' => $data->resourceid,
                    'modulename' => $data->modulename,
                    'cmid' => $data->cmid,
                    'userid' => $data->userid,
                    'questionid' => $data->questionid,
                ],
            );
            $data->comments = $comments;
        }

        return ['data' => self::json_encode_safe($data)];
    }

    /**
     * Returns description of method result value for cursive_get_writing_differencs
     *
     * @return external_single_structure Returns structure containing content data
     */
    public static function cursive_get_writing_differencs_returns() {
        return new external_single_structure([
            'data' => new external_value(PARAM_TEXT, 'content data'),
        ]);
    }

    /**
     * Returns parameters for generate_webtoken method
     *
     * @return external_function_parameters Parameters definition for generating web token
     */
    public static function generate_webtoken_parameters() {
        return new external_function_parameters([]);
    }

    /**
     * Generates a web token for authentication
     *
     * @return array Array containing the generated token
     */
    public static function generate_webtoken() {
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('tiny/cursive:editsettings', $context);

        $token = tiny_cursive_create_token_for_user();
        if ($token) {
            set_config('cursivetoken', $token, 'tiny_cursive');
            unset_config('ApiSyncInterval', 'tiny_cursive');
            \tiny_cursive\event\webtoken_generated::create_for_generation()->trigger();
        }
        return ['token' => $token];
    }

    /**
     * Returns description of method result value for generate_webtoken
     *
     * @return external_single_structure Returns structure containing the generated token
     */
    public static function generate_webtoken_returns() {
        return new external_single_structure([
            'token' => new external_value(PARAM_TEXT, 'token'),
        ]);
    }

    /**
     * Returns parameters for write_local_to_json method
     *
     * @return external_function_parameters Parameters definition for writing local data to JSON
     */
    public static function write_local_to_json_parameters() {
        return new external_function_parameters(
            [
                'resourceId' => new external_value(PARAM_INT, 'resourceId', VALUE_DEFAULT, 0),
                'key' => new external_value(PARAM_RAW, 'key detail', VALUE_DEFAULT, ""),
                'keyCode' => new external_value(PARAM_INT, 'key code ', VALUE_DEFAULT, 0),
                'event' => new external_value(PARAM_TEXT, 'event', VALUE_DEFAULT, 0),
                'cmid' => new external_value(PARAM_INT, 'cmid', VALUE_REQUIRED),
                'modulename' => new external_value(PARAM_TEXT, 'Modulename', VALUE_DEFAULT, ""),
                'editorid' => new external_value(PARAM_TEXT, 'editorid', VALUE_DEFAULT, ""),
                'json_data' => new external_value(PARAM_RAW, 'JSON Data', VALUE_DEFAULT, ""),
                "originalText" => new external_value(PARAM_RAW, 'original submission Text', VALUE_DEFAULT, ""),
            ],
        );
    }

    /**
     * Write localstorage jsonObject data to database
     *
     * @param int $resourceid Resource identifier
     * @param string|null $key Key detail
     * @param int|null $keycode Key code
     * @param string $event Event type
     * @param int $cmid Course module ID
     * @param string $modulename Module name
     * @param string|null $editorid Editor identifier
     * @param array $jsondata JSON data to write
     * @param string $originaltext Original submission text
     * @return string name of the saved record.
     */
    public static function write_local_to_json(
        $resourceid = 0,
        $key = null,
        $keycode = null,
        $event = 'keyUp',
        $cmid = 0,
        $modulename = 'quiz',
        $editorid = null,
        $jsondata = [],
        $originaltext = ""
    ) {
        global $USER, $DB, $CFG;

        $params = self::validate_parameters(
            self::write_local_to_json_parameters(),
            [
                'resourceId' => $resourceid,
                'key' => $key,
                'keyCode' => $keycode,
                'event' => $event,
                'cmid' => $cmid,
                'modulename' => $modulename,
                'editorid' => $editorid,
                'json_data' => $jsondata,
                'originalText' => $originaltext,
            ],
        );

        if ((int) $params['cmid'] <= 0) {
            throw new invalid_parameter_exception('Invalid course module ID.');
        }

        $cm = get_coursemodule_from_id(null, $params['cmid'], 0, false, MUST_EXIST);
        $courseid = (int) $cm->course;
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('tiny/cursive:write', $context);

        if (!in_array($cm->modname, constants::NAMES, true) || $params['modulename'] !== $cm->modname) {
            throw new invalid_parameter_exception('Invalid module name for course module.');
        }

        \tiny_cursive\notice::require_acknowledgement((int) $USER->id);

        if (
            $params['resourceId'] == 0 && $params['modulename'] !== 'forum' && $params['modulename'] !== 'oublog' &&
            $params['modulename'] !== 'pdfannotator' && $params['modulename'] !== 'diary'
        ) {
            $params['resourceId'] = $params['cmid'];
            // For Quiz and Assignment there is no resourceid that's why cmid is resourceid.
            // Diary is excluded like forum: a new entry has no id yet, so it is captured under
            // resourceid 0 and the entry_created observer reassigns it to the real diary_entries id.
        }

        $userdata = [];
        $userdata["courseId"] = $courseid;
        $params['courseId'] = $courseid;

        if (!self::is_valid_capture_key($params['key'], true, true)) {
            throw new invalid_parameter_exception('Invalid capture key parameter.');
        }
        $validatedevents = self::validate_and_sanitize_capture_events($params['json_data']);

        $userdata["clientId"] = $CFG->wwwroot;
        $userdata["personId"] = $USER->id;
        $questionid = constants::get_question_id($params['editorid']);

        $fname = $USER->id . '_' . $params['resourceId'] . '_' . $params['cmid'] . '_attempt' . '.json';
        if ($questionid) {
            $fname = $USER->id . '_' . $params['resourceId'] . '_' . $params['cmid'] . '_' . $questionid . '_attempt' . '.json';
        }

        $table = 'tiny_cursive_files';
        $inp = '';

        if ($questionid) {
            $inp = $DB->get_record($table, [
                'cmid' => $params['cmid'],
                'modulename' => $params['modulename'],
                'resourceid' => $params['resourceId'],
                'userid' => $USER->id,
                'questionid' => $questionid,
            ]);
        } else {
            $inp = $DB->get_record($table, [
                'cmid' => $params['cmid'],
                'modulename' => $params['modulename'],
                'resourceid' => $params['resourceId'],
                'userid' => $USER->id,
            ]);
        }
        $temparray = [];

        // Auto save function call.
        $params['questionid'] = $questionid ?? 0;
        constants::cursive_auto_save($params);

        if ($inp) {
            $temparray = json_decode($inp->content, true);
            if (!is_array($temparray)) {
                $temparray = [];
            }
            foreach ($validatedevents as $value) {
                $temparray[] = $value;
            }
            // Only the changed columns: writing the whole row back could undo a newer revision.
            $DB->update_record($table, (object) [
                'id' => $inp->id,
                'content' => self::json_encode_safe($temparray),
                'original_content' => $params['originalText'],
                'uploaded' => 0,
            ]);
            helper::queue_capture_upload((int) $inp->id);
            return 'true';
        } else {
            $dataobj = new stdClass();
            $dataobj->userid = $USER->id;
            $dataobj->resourceid = $params['resourceId'];
            $dataobj->cmid = $params['cmid'];
            $dataobj->modulename = $params['modulename'];
            $dataobj->courseid = $courseid;
            $dataobj->timemodified = time();
            $dataobj->filename = $fname;
            $dataobj->content = self::json_encode_safe($validatedevents);
            $dataobj->original_content = $params['originalText'];
            $dataobj->questionid = $questionid ?? 0;
            $dataobj->uploaded = 0;
            $DB->insert_record($table, $dataobj);
            return $fname;
        }
    }

    /**
     * Validate and strip unexpected fields from captured keystroke JSON events.
     *
     * @param string $rawjson JSON-encoded array of capture events.
     * @return array Validated list of capture event arrays.
     * @throws invalid_parameter_exception If JSON or any event fails validation.
     */
    private static function validate_and_sanitize_capture_events(string $rawjson): array {
        $decoded = json_decode($rawjson, true);
        if (!is_array($decoded) || !array_is_list($decoded)) {
            throw new invalid_parameter_exception('Invalid capture JSON payload.');
        }

        $allowedevents = [
            'keyDown', 'keyUp', 'keydown', 'keyup',
            'mouseDown', 'mouseUp', 'Paste', 'aiInsert',
        ];
        $stringfields = ['clientId', 'pastedContent', 'aiContent', 'userAgent'];
        $numericfields = ['resourceId', 'keyCode', 'courseId', 'personId', 'position', 'rePosition'];

        $sanitized = [];
        foreach ($decoded as $event) {
            if (!is_array($event)) {
                throw new invalid_parameter_exception('Invalid capture event entry.');
            }
            if (!isset($event['event']) || !is_string($event['event']) || !in_array($event['event'], $allowedevents, true)) {
                throw new invalid_parameter_exception('Invalid capture event name.');
            }
            if (
                !isset($event['unixTimestamp']) ||
                (!is_int($event['unixTimestamp']) && !is_float($event['unixTimestamp']) &&
                    (!is_string($event['unixTimestamp']) || !is_numeric($event['unixTimestamp'])))
            ) {
                throw new invalid_parameter_exception('Invalid capture event timestamp.');
            }
            if (!array_key_exists('key', $event)) {
                throw new invalid_parameter_exception('Missing capture event key.');
            }

            $key = $event['key'];
            $ismouseevent = in_array($event['event'], ['mouseDown', 'mouseUp'], true);
            if (!self::is_valid_capture_key($key, $ismouseevent, true)) {
                throw new invalid_parameter_exception('Invalid capture event key.');
            }

            $clean = [
                'event' => $event['event'],
                'key' => $key,
                'unixTimestamp' => is_string($event['unixTimestamp']) ? (float) $event['unixTimestamp'] : $event['unixTimestamp'],
            ];

            foreach ($numericfields as $field) {
                if (array_key_exists($field, $event)) {
                    $val = $event[$field];
                    if ($val !== null && !is_int($val) && !is_float($val) && (!is_string($val) || !is_numeric($val))) {
                        throw new invalid_parameter_exception("Invalid numeric field: {$field}");
                    }
                    $clean[$field] = is_string($val) ? (int) $val : $val;
                }
            }
            foreach ($stringfields as $field) {
                if (array_key_exists($field, $event)) {
                    $val = $event[$field];
                    if ($val !== null && !is_string($val)) {
                        throw new invalid_parameter_exception("Invalid string field: {$field}");
                    }
                    $clean[$field] = $val;
                }
            }
            if (array_key_exists('blocked', $event)) {
                if (!is_bool($event['blocked'])) {
                    throw new invalid_parameter_exception('Invalid boolean field: blocked');
                }
                $clean['blocked'] = $event['blocked'];
            }

            $sanitized[] = $clean;
        }

        return $sanitized;
    }

    /**
     * Check whether a capture key value is a single grapheme cluster or a known named key.
     *
     * @param mixed $key Key value to validate.
     * @param bool $allownull Whether null is permitted (e.g. mouse events).
     * @param bool $allowempty Whether an empty string is permitted.
     * @return bool True if valid.
     */
    private static function is_valid_capture_key($key, bool $allownull = false, bool $allowempty = false): bool {
        if ($key === null) {
            return $allownull;
        }
        if (!is_string($key)) {
            return false;
        }
        if ($key === '') {
            return $allowempty;
        }
        if (preg_match('/^\X$/u', $key) === 1) {
            return true;
        }
        $allowedkeys = [
            'Enter', 'Backspace', 'Delete', 'ControlBackspace', 'Shift', 'Ctrl', 'Alt',
            'ArrowDown', 'ArrowUp', 'Control', 'ArrowRight', 'ArrowLeft', 'Meta',
            'CapsLock', 'Tab', 'Escape', 'PageUp', 'PageDown', 'Insert', 'Home', 'End',
            'NumLock', 'AudioVolumeUp', 'AudioVolumeDown', 'MediaPlayPause',
            'F1', 'F2', 'F3', 'F4', 'F5', 'F6', 'F7', 'F8', 'F9', 'F10', 'F11', 'F12',
            'PrintScreen', 'UnIdentified', 'Unidentified', 'Dead', 'Process', 'Compose',
            'Spacebar', 'left', 'middle', 'right', 'ai',
        ];
        return in_array($key, $allowedkeys, true);
    }

     /**
      * Method write_local_to_json_returns
      * @return external_value Returns the filename as a text parameter
      *
      */
    public static function write_local_to_json_returns() {
        return new external_value(PARAM_TEXT, 'filename');
    }

    /**
     * Returns the parameters for the cursive_get_config function
     *
     * @return external_function_parameters Parameters definition for the external function
     */
    public static function cursive_get_config_parameters() {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'course id', VALUE_DEFAULT, 0),
            'cmid' => new external_value(PARAM_INT, 'cmid', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Get cursive configuration settings for a course and course module
     *
     * @param int $courseid The course ID to get config for
     * @param int $cmid The course module ID to get config for
     * @return array Array containing config status and sync interval
     */
    public static function cursive_get_config($courseid, $cmid) {
        global $PAGE, $USER, $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/lib.php');
        $params = self::validate_parameters(
            self::cursive_get_config_parameters(),
            [
                'courseid' => $courseid,
                'cmid' => $cmid,
            ],
        );

        $context = context_module::instance($params['cmid']);
        self::validate_context($context);
        require_capability("tiny/cursive:writingreport", $context);

        $config       = tiny_cursive_status($params['courseid']);
        $syncinterval = get_config('tiny_cursive', "syncinterval");
        $cm           = get_coursemodule_from_id('', $params['cmid'], $params['courseid'], false, MUST_EXIST);
        $rubrics      = constants::get_rubrics("mod_{$cm->modname}", $context, $cm->modname);

        $canbypasspaste = has_capability('tiny/cursive:bypasspastecontrols', $context);
        $intervention    = (bool) constants::show_comments();

        $submissiondata = new stdClass();
        if ($cm->modname === 'assign') {
            $assign     = new assign($context, null, null);
            $submission = $assign->get_user_submission($USER->id, false);
            $grade      = $assign->get_user_grade($USER->id, false);

            $submissiondata->current = $submission;
            $submissiondata->grade = $grade;
        }
        $quizdata = new stdClass();
        if ($cm->modname === 'quiz') {
            $quiz = quiz_settings::create_for_cmid($params['cmid'], $USER->id);
            $quiz = $quiz->get_quiz();
            $intro = format_text(
                $quiz->intro,
                $quiz->introformat,
                ['context' => $context, 'filter' => true]
            );
            $quizdata->intro = base64_encode(clean_text($intro, FORMAT_HTML));
            $quizdata->open = $quiz->timeopen;
            $quizdata->close = $quiz->timeclose;
        }
        $pastesetting = constants::get_paste_setting($params['courseid'], $params['cmid']);

        $data    = [
            'status'        => $config,
            'sync_interval' => $syncinterval,
            'userid'        => $USER->id,
            'apikey_status' => constants::has_api_key(),
            'mod_state'     => constants::is_active(),
            'plugins'       => json_encode(constants::NAMES),
            'rubrics'       => json_encode($rubrics),
            'submission'    => json_encode($submissiondata),
            'quizinfo'      => json_encode($quizdata),
            'pastesetting'  => $pastesetting,
            'useragent'     => core_useragent::get_device_type(),
            'canbypasspaste' => $canbypasspaste,
            'intervention'   => $intervention,
        ];
        return $data;
    }

    /**
     * Returns description of method result value for cursive_get_config
     *
     * @return external_single_structure Returns a structure containing config status and sync interval
     */
    public static function cursive_get_config_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_BOOL, 'config'),
            'sync_interval' => new external_value(PARAM_INT, 'Data Sync interval'),
            'userid' => new external_value(PARAM_INT, 'userid'),
            'apikey_status' => new external_value(PARAM_BOOL, 'api key status'),
            'mod_state' => new external_value(PARAM_BOOL, "Cursive Module wise active/deactive state"),
            'plugins' => new external_value(PARAM_TEXT, "Supported Plugins Names"),
            'rubrics' => new external_value(PARAM_TEXT, "Assignment or forums rubrics"),
            'submission' => new external_value(PARAM_TEXT, "Submission status"),
            'quizinfo' => new external_value(PARAM_TEXT, 'quiz info'),
            'pastesetting'  => new external_value(PARAM_TEXT, 'Paste setting'),
            'useragent'  => new external_value(PARAM_TEXT, 'User agent'),
            'canbypasspaste' => new external_value(PARAM_BOOL, 'Whether the user may bypass paste controls'),
            'intervention' => new external_value(PARAM_BOOL, 'Whether intervention mode is active for this activity'),
        ]);
    }

    /**
     * Returns the parameters for the get_guidance_state function.
     *
     * @return external_function_parameters Parameters definition for the external function
     */
    public static function get_guidance_state_parameters() {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context id of the page requesting the state', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Resolve, for the calling user, whether the analytics guidance may be shown and
     * whether they currently have it toggled on.
     *
     * The capability is the source of truth for visibility (students never receive a
     * truthy flag), while the saved toggle is only meaningful for users who can view.
     *
     * @param int $contextid Context id of the requesting page; falls back to system context
     * @return array{canviewguidance: bool, showguidance: bool}
     */
    public static function get_guidance_state($contextid) {
        $params = self::validate_parameters(
            self::get_guidance_state_parameters(),
            ['contextid' => $contextid]
        );

        $context = $params['contextid']
            ? context::instance_by_id($params['contextid'])
            : context_system::instance();
        self::validate_context($context);

        $canview = has_capability('tiny/cursive:viewguidance', $context);

        return [
            'canviewguidance' => $canview,
            'showguidance'    => $canview ? (bool) get_user_preferences('tiny_cursive_showguidance', 0) : false,
        ];
    }

    /**
     * Returns description of method result value for get_guidance_state.
     *
     * @return external_single_structure Structure describing the guidance visibility flags
     */
    public static function get_guidance_state_returns() {
        return new external_single_structure([
            'canviewguidance' => new external_value(PARAM_BOOL, 'Whether the user may see analytics guidance'),
            'showguidance' => new external_value(PARAM_BOOL, 'Whether guidance is currently toggled on for this user'),
        ]);
    }

    /**
     * Returns the parameters for the get_lesson_submission_data function
     *
     * @return external_function_parameters The parameters structure containing:
     *         - id (int): Optional lesson ID parameter
     *         - modulename (string): Optional module name parameter
     *         - cmid (int): Optional course module ID parameter
     */
    public static function get_lesson_submission_data_parameters() {
        return new external_function_parameters(
            [
                    'id' => new external_value(PARAM_INT, 'id', VALUE_DEFAULT, null),
                    'modulename' => new external_value(PARAM_TEXT, 'modulename', VALUE_DEFAULT, ''),
                    'cmid' => new external_value(PARAM_INT, 'cmid', VALUE_DEFAULT, 0),
                ],
        );
    }

    /**
     * Gets submission data for a lesson
     *
     * @param int $id The lesson ID
     * @param string $modulename The name of the module
     * @param int $cmid The course module ID
     * @return string JSON encoded submission data
     */
    public static function get_lesson_submission_data($id, $modulename, $cmid) {
        global $USER;

        $params = self::validate_parameters(
            self::get_lesson_submission_data_parameters(),
            [
                    'id' => $id,
                    'modulename' => $modulename,
                    'cmid' => $cmid,
                ],
        );

        $context = context_module::instance($params['cmid']);
        self::validate_context($context);
        require_capability("tiny/cursive:writingreport", $context);

        if (
            !has_capability('tiny/cursive:view', $context) &&
                (int) $params['id'] !== (int) $USER->id
        ) {
            throw new required_capability_exception($context, 'tiny/cursive:view', 'nopermissions', '');
        }

        $rec = tiny_cursive_get_user_submissions_data($params['id'], $params['modulename'], $params['cmid']);

        return self::json_encode_safe($rec);
    }

    /**
     * Returns description of get_lesson_submission_data return value
     *
     * @return external_value Returns a text parameter containing lesson submission data
     */
    public static function get_lesson_submission_data_returns() {
        return new external_value(PARAM_TEXT, 'Lesson data');
    }

    /**
     * Returns the parameters for the disable_cursive function
     *
     * @return external_function_parameters The parameters structure containing:
     *         - disable (bool): Optional boolean parameter to disable cursive
     */
    public static function disable_cursive_parameters() {
        return new external_function_parameters(
            [
                'disable' => new external_value(PARAM_BOOL, 'status', VALUE_DEFAULT, null),
            ]
        );
    }
    /**
     * Disables cursive functionality for all courses
     *
     * @param bool $disable Whether to disable cursive
     * @return bool True if cursive was successfully disabled for all courses
     */
    public static function disable_cursive($disable) {
        global $DB;

        $params = self::validate_parameters(
            self::disable_cursive_parameters(),
            [
                'disable' => $disable,
            ]
        );

        $context = context_system::instance();
        self::validate_context($context);
        require_capability('tiny/cursive:editsettings', $context);

        try {
            $disabled = (bool) $params['disable'];

            // Store one site-wide flag and clear per-course overrides so DB writes
            // stay O(1) regardless of course count.
            set_config('disabledall', $disabled ? '1' : '0', 'tiny_cursive');
            $DB->delete_records_select(
                'config_plugins',
                'plugin = :plugin AND ' . $DB->sql_like('name', ':prefix'),
                ['plugin' => 'tiny_cursive', 'prefix' => 'cursive-%']
            );
            \cache_helper::invalidate_by_definition('core', 'config', [], 'tiny_cursive');

            \tiny_cursive\event\all_courses_status_updated::create_for_toggle($disabled)->trigger();

            return true;
        } catch (moodle_exception $e) {
            // Log error and return false if config update fails.
            debugging('Error disabling cursive: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return false;
        }
    }
    /**
     * Returns description of disable_cursive return value
     *
     * @return external_value Returns a boolean parameter indicating if cursive was disabled
     */
    public static function disable_cursive_returns() {
        return new external_value(PARAM_BOOL, 'cursive disable message');
    }

    /**
     * Returns the parameters for the get_oublog_submission_data function
     *
     * @return external_function_parameters The parameters structure containing:
     *         - id (int): Optional lesson ID parameter
     *         - resourceid (int): Optional resource ID parameter
     *         - modulename (string): Optional module name parameter
     *         - cmid (int): Optional course module ID parameter
     */
    public static function get_oublog_submission_data_parameters() {
        return new external_function_parameters(
            [
                    'id' => new external_value(PARAM_INT, 'id', VALUE_DEFAULT, 0),
                    'resourceid' => new external_value(PARAM_INT, 'post id', VALUE_DEFAULT, 0),
                    'modulename' => new external_value(PARAM_TEXT, 'modulename', VALUE_DEFAULT, ''),
                    'cmid' => new external_value(PARAM_INT, 'cmid', VALUE_DEFAULT, 0),
                ],
        );
    }

    /**
     * Gets submission data for a oublog
     *
     * @param int $id The oublog ID
     * @param int $resourceid The post ID
     * @param string $modulename The name of the module
     * @param int $cmid The course module ID
     * @return string JSON encoded submission data
     */
    public static function get_oublog_submission_data($id, $resourceid, $modulename, $cmid) {
            $params = self::validate_parameters(
                self::get_oublog_submission_data_parameters(),
                [
                        'id' => $id,
                        'resourceid' => $resourceid,
                        'modulename' => $modulename,
                        'cmid' => $cmid,
                    ],
            );

            $context = context_module::instance($params['cmid']);
            self::validate_context($context);
            require_capability("tiny/cursive:view", $context);

            $rec = tiny_cursive_get_user_submissions_data(
                $params['id'],
                $params['modulename'],
                $params['cmid'],
                0,
                $params['resourceid']
            );

            return self::json_encode_safe($rec);
    }

    /**
     * Returns description of get_lesson_submission_data return value
     *
     * @return external_value Returns a text parameter containing lesson submission data
     */
    public static function get_oublog_submission_data_returns() {
        return new external_value(PARAM_TEXT, 'oublog data');
    }


    /**
     * Returns the parameters for the resubmit_payload_data function
     *
     * @return external_function_parameters The parameters structure containing:
     *         - file_id (int): Optional file ID parameter
     *         - cmid (int): Optional course module ID parameter
     */
    public static function resubmit_payload_data_parameters() {
        return new external_function_parameters(
            [
                'file_id' => new external_value(PARAM_INT, 'FILE ID', VALUE_DEFAULT, 0),
                'cmid' => new external_value(PARAM_INT, 'CMID ID', VALUE_DEFAULT, 0),
            ]
        );
    }

    /**
     * Resubmits payload data for a file
     *
     * @param int $fileid The ID of the file to resubmit
     * @param int $cmid The course module ID
     * @return bool True if resubmission was successful, false otherwise
     */
    public static function resubmit_payload_data($fileid, $cmid) {
        global $DB, $USER;

        $params = self::validate_parameters(
            self::resubmit_payload_data_parameters(),
            [
                'file_id' => $fileid,
                'cmid' => $cmid,
            ]
        );

        $context = context_module::instance($params['cmid']);
        self::validate_context($context);
        require_capability("tiny/cursive:write", $context);

        $file = $DB->get_record('tiny_cursive_files', ['id' => $params['file_id']]);
        if (!$file) {
            throw new invalid_parameter_exception('Invalid file ID');
        }
        if ((int)$file->cmid !== (int)$params['cmid']) {
            throw new invalid_parameter_exception('File does not belong to specified course module');
        }
        if (!has_capability('tiny/cursive:view', $context) && (int)$file->userid !== (int)$USER->id) {
            throw new required_capability_exception($context, 'tiny/cursive:view', 'nopermissions', '');
        }

        try {
            $updated = helper::queue_capture_upload((int) $file->id);
            if ($updated) {
                \tiny_cursive\event\payload_resubmitted::create_for_file(
                    $context,
                    (int) $file->id,
                    (int) $file->userid
                )->trigger();
            }
            return $updated;
        } catch (dml_exception $e) {
            return false;
        }
    }

    /**
     * Returns description of resubmit_payload_data return value
     *
     * @return external_value Returns a boolean parameter indicating if resubmission was successful
     */
    public static function resubmit_payload_data_returns() {
        return new external_value(PARAM_BOOL, 'resubmit message');
    }

    /**
     * Returns the parameters definition for get_autosave_content external function.
     *
     * @return external_function_parameters Parameters definition for getting autosave content
     */
    public static function get_autosave_content_parameters() {
        return new external_function_parameters([
                'id' => new external_value(PARAM_INT, 'id', VALUE_DEFAULT, null),
                'modulename' => new external_value(PARAM_TEXT, 'modulename', VALUE_DEFAULT, ''),
                'cmid' => new external_value(PARAM_INT, 'cmid', VALUE_DEFAULT, null),
                'editorid' => new external_value(PARAM_TEXT, 'editor id', VALUE_DEFAULT, null),
                'userid' => new external_value(PARAM_INT, 'userid', VALUE_DEFAULT, null),
                'courseid' => new external_value(PARAM_INT, 'courseid', VALUE_DEFAULT, null),
            ]);
    }

    /**
     * Gets autosaved content for a specific user and resource
     *
     * @param int $id The resource ID
     * @param string $modulename The name of the module (e.g. 'quiz', 'assign')
     * @param int $cmid The course module ID
     * @param string $editorid The editor ID
     * @param int $userid The user ID (defaults to current user)
     * @param int $courseid The course ID
     * @return string JSON encoded array containing usercomment and timemodified fields from tiny_cursive_comments records
     * @throws coding_exception
     * @throws dml_exception
     * @throws invalid_parameter_exception
     * @throws moodle_exception
     * @throws required_capability_exception
     */
    public static function get_autosave_content($id, $modulename, $cmid, $editorid = "", $userid = 0, $courseid = 0) {
        global $DB, $USER;

        $params = self::validate_parameters(
            self::get_autosave_content_parameters(),
            [
                'id' => $id,
                'modulename' => $modulename,
                'cmid' => $cmid,
                'editorid' => $editorid,
                'userid' => $userid,
                'courseid' => $courseid,
            ],
        );

        if (empty($params['userid'])) {
            $params['userid'] = $USER->id;
        }

        if (empty($params['questionid'])) {
            $params['questionid'] = 0;
        }

        $context = context_module::instance($params['cmid']);
        self::validate_context($context);
        require_capability("tiny/cursive:writingreport", $context);

        if (!has_capability('tiny/cursive:view', $context) && (int)$params['userid'] !== (int)$USER->id) {
            $params['userid'] = $USER->id;
        }

        $questionid = constants::get_question_id($params['editorid']);
        if ($questionid) {
            $record = $DB->get_records('tiny_cursive_comments', [
                'cmid' => $params['cmid'],
                'modulename' => $params['modulename'],
                'resourceid' => $params['id'],
                'userid' => $params['userid'],
                'questionid' => $questionid,
                'courseid' => $params['courseid'],
            ], 'id desc', 'usercomment, timemodified');
        } else {
            $record = $DB->get_records('tiny_cursive_comments', [
                'cmid' => $params['cmid'],
                'modulename' => $params['modulename'],
                'resourceid' => $params['id'],
                'userid' => $params['userid'],
                'courseid' => $params['courseid'],
            ], 'id desc', 'usercomment, timemodified');
        }

        if ($record) {
            return self::json_encode_safe(array_values($record));
        } else {
            return json_encode([]);
        }
    }

    /**
     * Returns description of get_autosave_content return value
     *
     * @return external_value Returns a text parameter containing the autosaved content
     */
    public static function get_autosave_content_returns() {
        return new external_value(PARAM_TEXT, 'autosave content');
    }


    /**
     * Returns the parameters definition for update_pdf_annote_id external function.
     *
     * @return external_function_parameters Parameters definition containing:
     *         - resourceid (int): Optional ID parameter
     *         - modulename (string): Optional module name parameter
     *         - cmid (int): Optional course module ID parameter
     *         - userid (int): Optional user ID parameter
     *         - courseid (int): Optional course ID parameter
     */
    public static function update_pdf_annote_id_parameters() {
        return new external_function_parameters([
                'cmid' => new external_value(PARAM_INT, 'cmid', VALUE_DEFAULT, 0),
                'userid' => new external_value(PARAM_INT, 'userid', VALUE_DEFAULT, 0),
                'courseid' => new external_value(PARAM_INT, 'courseid', VALUE_DEFAULT, 0),
                'modulename' => new external_value(PARAM_TEXT, 'modulename', VALUE_DEFAULT, ''),
                'resourceid' => new external_value(PARAM_INT, 'pdf annote comment id', VALUE_DEFAULT, 0),
            ]);
    }

    /**
     * Updates the PDF annotation ID for a comment record
     *
     * @param int $cmid The course module ID
     * @param int $userid The user ID (defaults to current user)
     * @param int $courseid The course ID
     * @param string $modulename The name of the module
     * @param int $resourceid The PDF annotation comment ID
     * @return bool
     * @throws coding_exception
     * @throws dml_exception
     * @throws invalid_parameter_exception
     * @throws moodle_exception
     * @throws required_capability_exception
     */
    public static function update_pdf_annote_id($cmid, $userid, $courseid, $modulename, $resourceid) {
        global $USER;

        $params = self::validate_parameters(
            self::update_pdf_annote_id_parameters(),
            [
                'cmid'       => $cmid,
                'userid'     => $userid,
                'courseid'   => $courseid,
                'modulename' => $modulename,
                'resourceid' => $resourceid,
            ],
        );

        $context = context_module::instance($params['cmid']);
        self::validate_context($context);
        require_capability('tiny/cursive:write', $context);

        $cm = get_coursemodule_from_id(null, $params['cmid'], 0, false, MUST_EXIST);
        if ($cm->modname !== 'pdfannotator') {
            throw new invalid_parameter_exception('Course module is not a PDF Annotator activity');
        }
        if ((int) $params['courseid'] !== (int) $cm->course || $params['modulename'] !== $cm->modname) {
            throw new invalid_parameter_exception('Course module does not match the supplied course or module name');
        }

        if (!has_capability('tiny/cursive:view', $context) && (int)$params['userid'] !== (int)$USER->id) {
            throw new required_capability_exception($context, 'tiny/cursive:view', 'nopermissions', '');
        }

        helper::update_resource_id($params);
        return true;
    }

    /**
     * Returns description of update_pdf_annote_id return value
     *
     * @return external_value Returns a boolean parameter indicating if the update was successful
     */
    public static function update_pdf_annote_id_returns() {
        return new external_value(PARAM_BOOL, 'update pdf annote id');
    }

    /**
     * Returns parameters for remove_student_submission method
     *
     * @return external_function_parameters Parameters definition for removing student submission
     */
    public static function remove_student_submission_parameters() {
        return new external_function_parameters(
            [
                'courseid' => new external_value(PARAM_INT, 'course id'),
                'userid' => new external_value(PARAM_INT, 'user id'),
                'cmid' => new external_value(PARAM_INT, 'course module id'),
            ]
        );
    }

    /**
     * Removes a student submission
     *
     * @param int $courseid The ID of the course
     * @param int $userid The ID of the user
     * @param int $cmid The course module ID
     * @return bool True if the submission was successfully removed
     * @throws coding_exception
     * @throws dml_exception
     * @throws invalid_parameter_exception
     * @throws moodle_exception
     * @throws required_capability_exception
     */
    public static function remove_student_submission($courseid, $userid, $cmid) {
        global $DB, $USER;

        $params = self::validate_parameters(
            self::remove_student_submission_parameters(),
            [
                'courseid' => $courseid,
                'userid' => $userid,
                'cmid' => $cmid,
            ]
        );

        $context = context_module::instance($params['cmid']);
        self::validate_context($context);

        $cm = get_coursemodule_from_id(null, $params['cmid'], 0, false, MUST_EXIST);
        if ($cm->modname !== 'assign') {
            throw new invalid_parameter_exception('Course module is not an assignment');
        }
        if ((int) $params['courseid'] !== (int) $cm->course) {
            throw new invalid_parameter_exception('Course module does not belong to the supplied course');
        }

        if ((int) $params['userid'] === (int) $USER->id) {
            require_capability('tiny/cursive:write', $context);
        } else {
            require_capability('tiny/cursive:deletesubmission', $context);
        }

        $conditions = [
            'courseid' => $params['courseid'],
            'userid' => $params['userid'],
            'cmid' => $params['cmid'],
            'modulename' => 'assign',
            'resourceid' => $params['cmid'],
        ];
        $fileids = $DB->get_fieldset_select(
            'tiny_cursive_files',
            'id',
            'courseid = :courseid AND userid = :userid AND cmid = :cmid
                 AND modulename = :modulename AND resourceid = :resourceid',
            $conditions,
        );
        [$commentmodulesql, $commentmoduleparams] = $DB->get_in_or_equal(
            ['assign', 'assign_autosave'],
            SQL_PARAMS_NAMED,
            'commentmodule',
        );
        $commentconditions = [
            'courseid' => $params['courseid'],
            'userid' => $params['userid'],
            'cmid' => $params['cmid'],
            'resourceid' => $params['cmid'],
        ] + $commentmoduleparams;
        $commentselect = "courseid = :courseid AND userid = :userid AND cmid = :cmid
                 AND resourceid = :resourceid AND modulename $commentmodulesql";

        // Autosaved drafts can exist without a capture file, so they are removed either way.
        $hascomments = $DB->record_exists_select('tiny_cursive_comments', $commentselect, $commentconditions);
        if (!$fileids && !$hascomments) {
            return false;
        }

        $transaction = $DB->start_delegated_transaction();
        if ($fileids) {
            [$insql, $inparams] = $DB->get_in_or_equal($fileids, SQL_PARAMS_NAMED);
            $DB->delete_records_select('tiny_cursive_user_writing', "file_id $insql", $inparams);
            $DB->delete_records_select('tiny_cursive_writing_diff', "file_id $insql", $inparams);
            $DB->delete_records_select('tiny_cursive_files', "id $insql", $inparams);
        }
        $DB->delete_records_select('tiny_cursive_comments', $commentselect, $commentconditions);
        $transaction->allow_commit();

        \tiny_cursive\event\submission_data_deleted::create_for_deletion(
            $context,
            (int) $params['userid'],
            (int) $params['courseid'],
            (int) $params['cmid'],
            count($fileids)
        )->trigger();

        return true;
    }

    /**
     * Returns description of remove_student_submission return value
     *
     * @return external_value Returns a boolean parameter indicating if the submission was successfully removed
     */
    public static function remove_student_submission_returns() {
        return new external_value(PARAM_BOOL, 'remove student submission');
    }

    /**
     * Returns parameters for remove_student_submission method
     *
     * @return external_function_parameters Parameters definition for removing student submission
     */
    public static function get_workshop_submission_parameters() {
        return new external_function_parameters(
            [
                'resourceid' => new external_value(PARAM_INT, 'resource id'),
                'userid' => new external_value(PARAM_INT, 'user id', VALUE_DEFAULT, null),
                'modulename' => new external_value(PARAM_TEXT, 'module name'),
                'cmid' => new external_value(PARAM_INT, 'course module id'),
            ]
        );
    }

    /**
     * Gets workshop submission data
     *
     * @param int $resourceid The resource ID
     * @param int|null $userid The ID of the user
     * @param string $modulename The module name
     * @param int $cmid The course module ID
     * @return string JSON encoded workshop submission data
     * @throws coding_exception
     * @throws dml_exception
     * @throws invalid_parameter_exception
     * @throws moodle_exception
     * @throws required_capability_exception
     */
    public static function get_workshop_submission($resourceid, $userid, $modulename, $cmid) {
        global $DB, $USER;

        $params = self::validate_parameters(
            self::get_workshop_submission_parameters(),
            [
                'resourceid' => $resourceid,
                'userid' => $userid,
                'modulename' => $modulename,
                'cmid' => $cmid,
            ]
        );

        $cm = get_coursemodule_from_id(null, $params['cmid'], 0, false, MUST_EXIST);
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability("tiny/cursive:write", $context);

        if ($params['modulename'] !== 'workshop' || $cm->modname !== 'workshop') {
            throw new invalid_parameter_exception('Invalid module name for course module.');
        }

        $canview = has_capability('tiny/cursive:view', $context);
        if (!$canview) {
            if (!empty($params['userid']) && (int) $params['userid'] !== (int) $USER->id) {
                throw new required_capability_exception($context, 'tiny/cursive:view', 'nopermissions', '');
            }
            $params['userid'] = (int) $USER->id;
        }

        $sqlparams = [
            'resourceid' => $params['resourceid'],
            'cmid' => $params['cmid'],
            'modulename' => $params['modulename'],
        ];
        $attempts = "SELECT uw.total_time_seconds, uw.word_count, uw.words_per_minute, uf.uploaded,
                            uw.backspace_percent, uw.score, uw.copy_behavior, uf.resourceid,
                            uf.modulename, uf.userid, uf.filename, uw.file_id, uw.user_agent,
                            diff.meta AS effort_ratio
                       FROM {tiny_cursive_files} uf
                  LEFT JOIN {tiny_cursive_user_writing} uw ON uw.file_id = uf.id
                  LEFT JOIN {tiny_cursive_writing_diff} diff ON uf.id = diff.file_id
                      WHERE uf.resourceid = :resourceid
                        AND uf.cmid = :cmid
                        AND uf.modulename = :modulename";

        if (!empty($params['userid'])) {
            $attempts .= " AND uf.userid = :userid";
            $sqlparams['userid'] = (int) $params['userid'];
        }
        $attempts .= " ORDER BY uf.id ASC";

        $records = $DB->get_records_sql($attempts, $sqlparams, 0, 1);
        $data = reset($records) ?: new stdClass();
        if (isset($data->effort_ratio)) {
            $data->effort_ratio = intval(floatval($data->effort_ratio) * 100);
        }
        $data = (array) $data;
        $data['first_file'] = 0;

        if (!isset($data['filename'])) {
            $fallbackparams = [
                'resourceid' => $params['resourceid'],
                'cmid' => $params['cmid'],
                'modulename' => $params['modulename'],
            ];
            $sql = 'SELECT id AS file_id, filename, userid
                      FROM {tiny_cursive_files}
                     WHERE resourceid = :resourceid
                       AND cmid = :cmid
                       AND modulename = :modulename';
            if (!empty($params['userid'])) {
                $sql .= ' AND userid = :userid';
                $fallbackparams['userid'] = (int) $params['userid'];
            }
            $sql .= ' ORDER BY id ASC';
            $filenames = $DB->get_records_sql($sql, $fallbackparams, 0, 1);
            $filename = reset($filenames);

            if ($filename) {
                $data['filename'] = $filename->filename;
                $data['file_id'] = $filename->file_id;
                $data['userid'] = $filename->userid;
                $data['resubmit'] = constants::is_resubmitable($data, $filename->file_id);
                $data['cmid'] = $params['cmid'];
            }
        }

        if (!empty($data['userid']) && !empty($data['file_id'])) {
            $sql = 'SELECT id
                      FROM {tiny_cursive_files}
                     WHERE userid = :userid ORDER BY id ASC';
            $firstfiles = $DB->get_records_sql($sql, ['userid' => $data['userid']], 0, 1);
            $firstfile = reset($firstfiles);
            if ($firstfile && $firstfile->id == $data['file_id']) {
                $data['first_file'] = 1;
            }
        }

        return self::json_encode_safe(['data' => $data]);
    }

    /**
     * Returns description of get_workshop_submission return value
     *
     * @return external_value Returns a boolean parameter indicating if the submission was successfully retrieved
     */
    public static function get_workshop_submission_returns() {
        return new external_value(PARAM_TEXT, 'submission data');
    }

    /**
     * JSON-encode payloads safely for PARAM_TEXT external return values and storage.
     *
     * @param mixed $value Value to encode.
     * @return string JSON string with HTML-sensitive characters hex-escaped.
     */
    private static function json_encode_safe($value): string {
        return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }
}
