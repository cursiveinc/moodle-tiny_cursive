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

namespace tiny_cursive;

use question_engine;

defined('MOODLE_INTERNAL') || die();
require_once($CFG->dirroot . '/grade/grading/lib.php');
require_once($CFG->dirroot . '/grade/grading/form/rubric/lib.php');

/**
 * Class constants
 *
 * @package    tiny_cursive
 * @copyright  2025 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @author     Brain Station 23 Ltd <sales@brainstation-23.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class constants {
    /**
     * Base URL for the Cursive Technology API
     * @var string The API base endpoint URL
     */
    public const BASE_URL = 'https://api.cursivetechnology.net/api';

    /**
     * API endpoint path for Moodle integration installs
     * @var string The specific endpoint path for installation operations
     */
    public const API_END = "/moodle/integration/installs";

    /**
     * Array of supported activity module names.
     * const array NAMES List of module names where cursive can be used
     */
    public const NAMES = ["assign", "forum", "quiz", "lesson", 'pdfannotator', 'workshop', 'diary']; // Excluded oublog.

    /**
     * Body ids of the pages on which the editor plugin registers keystroke capture.
     * Must be kept in step with the page list in amd/src/plugin.js.
     * const array EDITOR_PAGES Page body ids where Cursive capture can run
     */
    public const EDITOR_PAGES = [
        'page-mod-assign-editsubmission',
        'page-mod-quiz-attempt',
        'page-mod-forum-view',
        'page-mod-forum-post',
        'page-mod-lesson-view',
        'page-mod-pdfannotator-view',
        'page-mod-workshop-submission',
        'page-mod-workshop-assessment',
        'page-mod-diary-edit',
    ];
    /**
     * How long before a pending PDF Annotator capture was created its comment may have been
     * saved, in seconds. Keystrokes are sent in batches, so a short comment can be saved first.
     * @var int
     */
    public const PDF_RELINK_BEFORE = 120;

    /**
     * How long after the last keystroke of a pending PDF Annotator capture its comment may
     * have been saved, in seconds.
     * @var int
     */
    public const PDF_RELINK_AFTER = 1800;

    /**
     * Array mapping module names to their corresponding rubric areas.
     * Used to identify the correct rubric area for different module types.
     * const array RUBRIC_AREA Mapping of module names to rubric areas
     */
    public const RUBRIC_AREA = ['assign' => 'submissions', 'forum' => 'forum', 'quiz' => 'quiz', 'lesson' =>
                            'lesson'];

    /**
     * Array mapping page body IDs to their corresponding handler functions and module types.
     * Each entry consists of:
     * - Key: The page body ID string
     * - Value: Array containing [handler function name, module type]
     * const array BODY_IDS Mapping of page IDs to handlers
     */
    public const BODY_IDS = [
            'page-mod-forum-discuss'        => ['append_fourm_post', 'forum'],
            'page-mod-forum-view'           => ['append_fourm_post', 'forum'],
            'page-mod-assign-grader'        => ['show_url_in_submission_grade', 'assign'],
            'page-mod-assign-grading'       => ['append_submissions_table', 'assign'],
            'page-mod-quiz-review'          => ['show_url_in_quiz_detail', 'quiz'],
            'page-course-view-participants' => ['append_participants_table', 'course'],
            'page-mod-lesson-essay'         => ['append_lesson_grade_table', 'lesson'],
            'page-mod-pdfannotator-view'    => ['append_pdfannotator', 'pdfannotator'],
            'page-mod-workshop-submission'  => ['append_workshop', 'init'],
            'page-mod-workshop-view'        => ['append_workshop', 'init'],
            'page-mod-diary-report'         => ['append_diary_report', 'diary'],
            'page-mod-diary-reportsingle'   => ['append_diary_report', 'diary'],
        ];
    /**
     * Array mapping page body IDs to their corresponding handler functions and module types.
     * Each entry consists of:
     * - Key: The page body ID string
     * - Value: Array containing [handler function name, module type]
     * const array BODY_IDS Mapping of page IDs to handlers
     */
    public const STUDENT_VIEW = [
            'page-mod-assign-view'         => ['analytics_student_view', 'assignView'],
            'page-mod-quiz-review'         => ['analytics_student_view', 'quizView'],
            'page-mod-forum-discuss'       => ['analytics_student_view', 'forumView'],
            'page-mod-forum-view'          => ['analytics_student_view', 'forumView'],
            'page-mod-lesson-view'         => ['analytics_student_view', 'lessonView'],
            'page-mod-pdfannotator-view'   => ['append_pdfannotator', 'studentView'],
            'page-mod-workshop-view'       => ['append_workshop', 'init'],
            'page-mod-workshop-submission' => ['analytics_student_view', 'workshopView'],
            'page-mod-diary-view'          => ['analytics_student_view', 'diaryView'],
    ];

    /**
     * Default confidence threshold value for cursive validation.
     * Uses configured value from settings or defaults to 0.65 if not set.
     * @return float Minimum confidence score required
     */
    public static function confidence_threshold() {
        $value = get_config('tiny_cursive', 'confidence_threshold');
        return !empty($value) ? floatval($value) : 0.65;
    }

    /**
     * Get the unversioned base URL of the Cursive Technology API, for the
     * install-reporting endpoint (API_END).
     *
     * The tiny_cursive/python_server admin setting carries the versioned base
     * used by the ML endpoints (for example https://api.example.com/api/v3), but
     * the installs route lives at /api without a version segment, so only the
     * scheme, host and port of that setting are reused here. Falls back to
     * BASE_URL when the setting is empty or not a URL.
     *
     * @return string
     */
    public static function base_url(): string {
        $configured = trim((string) get_config('tiny_cursive', 'python_server'));
        if ($configured === '') {
            return self::BASE_URL;
        }

        $parts = parse_url($configured);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return self::BASE_URL;
        }

        $origin = $parts['scheme'] . '://' . $parts['host'];
        if (!empty($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }

        return $origin . '/api';
    }

    /**
     * Get the paste setting for a specific course and course module
     *
     * @param int|null $courseid The course ID, defaults to current course if null
     * @param int|null $cmid The course module ID, defaults to current module if null
     * @return string The paste setting value - either 'allow' or the configured setting
     */
    public static function get_paste_setting($courseid = null, $cmid = null) {
        global $COURSE, $PAGE;

        if ($courseid === null) {
            $courseid = $COURSE->id;
        }

        if ($cmid === null) {
            $cmid = $PAGE?->cm?->id ?? 0;
        }

        $pastekey     = "PASTE{$courseid}_{$cmid}";
        $pastesetting = get_config('tiny_cursive', $pastekey);

        return !empty($pastesetting) ? $pastesetting : 'allow';
    }
    /**
     * Flag indicating whether to display cursive validation comments.
     * Controlled via plugin configuration setting.
     * @return bool Whether to show validation comments
     */
    public static function show_comments() {
        return get_config('tiny_cursive', 'showcomments');
    }


    /**
     * Determine whether Cursive is enabled for a given course.
     *
     * Honours the global disabled kill-switch first, then any explicit per-course
     * override (cursive-<courseid>), and otherwise falls back to the site-wide
     * disabledall setting ('0' = enabled by default, '1' or unset = disabled).
     *
     * @param int $courseid The course ID to check.
     * @return bool True if Cursive is enabled for the course, false otherwise.
     */
    public static function is_course_enabled(int $courseid): bool {
        if (empty($courseid) || $courseid == SITEID || get_config('tiny_cursive', 'disabled')) {
            return false;
        }

        $courseconfig = get_config('tiny_cursive', "cursive-{$courseid}");
        if ($courseconfig !== false) {
            return !empty($courseconfig);
        }

        return get_config('tiny_cursive', 'disabledall') === '0';
    }

    /**
     * Check if the cursive functionality is active for the current page/context
     *
     * @return bool True if cursive is active, false otherwise
     */
    public static function is_active() {
        global $PAGE;
        $instance = $PAGE->cm->id ?? 0;
        $courseid = $PAGE->cm->course ?? $PAGE->course->id;
        $key      = "CUR$courseid$instance";
        $state    = get_config('tiny_cursive', $key);

        if ($state === "1" || $state === false) {
            $state = true;
        }
        // Condition changed for course participants list.
        if ($PAGE->bodyid === array_keys(self::BODY_IDS)[5] && self::is_course_enabled((int) $courseid)) {
            $state = true;
        }

        return $state ? true : false;
    }

    /**
     * Check if a valid API key exists for cursive functionality.
     *
     * Reads the cached API key status without blocking on external network I/O.
     * When the sync interval has expired, advances the interval and queues a
     * background adhoc task to refresh the key.
     *
     * @return bool True if valid API key exists, false otherwise
     */
    public static function has_api_key() {
        $secret       = trim((string) get_config('tiny_cursive', 'secretkey'));
        $apikey       = get_config('tiny_cursive', 'apiKey');
        $syncinterval = (int) (get_config('tiny_cursive', 'ApiSyncInterval') ?: 0);
        $now          = time();
        $nextsync     = $now + (5 * MINSECS);

        if ($secret === '') {
            if (!empty($apikey)) {
                set_config('apiKey', false, 'tiny_cursive');
            }
            if ($syncinterval < $now) {
                set_config('ApiSyncInterval', $nextsync, 'tiny_cursive');
            }
            return false;
        }

        if ($syncinterval <= $now) {
            // Advance the interval before queueing so concurrent requests do not stampede.
            set_config('ApiSyncInterval', $nextsync, 'tiny_cursive');
            if (trim((string) get_config('tiny_cursive', 'python_server')) !== '') {
                \core\task\manager::queue_adhoc_task(new \tiny_cursive\task\verify_token(), true);
            }
        }

        return boolval($apikey);
    }

    /**
     * Refresh the cached API key status from the Cursive verification service.
     *
     * Advances ApiSyncInterval prior to the remote request and preserves the
     * cached apiKey on transport errors or unexpected responses so transient
     * outages do not cause repeated retries or break page rendering.
     *
     * @return bool The resulting cached API key state.
     */
    public static function refresh_api_key(): bool {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/lib.php');

        $secret   = trim((string) get_config('tiny_cursive', 'secretkey'));
        $apikey   = get_config('tiny_cursive', 'apiKey');
        $nextsync = time() + (5 * MINSECS);

        if ($secret === '') {
            if (!empty($apikey)) {
                set_config('apiKey', false, 'tiny_cursive');
            }
            set_config('ApiSyncInterval', $nextsync, 'tiny_cursive');
            return false;
        }

        set_config('ApiSyncInterval', $nextsync, 'tiny_cursive');

        if (trim((string) get_config('tiny_cursive', 'python_server')) === '') {
            return boolval($apikey);
        }

        try {
            $response = cursive_approve_token();
        } catch (\moodle_exception $e) {
            debugging('tiny_cursive: token verification failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return boolval($apikey);
        }

        $data = json_decode((string) $response);
        if (json_last_error() !== JSON_ERROR_NONE || !is_object($data) || !property_exists($data, 'status')) {
            debugging('tiny_cursive: unexpected token verification response.', DEBUG_DEVELOPER);
            return boolval($apikey);
        }

        $newkey = (!empty($data->status) && $data->status) ? $data->status : false;
        if ($newkey != boolval($apikey)) {
            set_config('apiKey', $newkey, 'tiny_cursive');
        }

        return boolval($newkey);
    }


    /**
     * Determines if a submission is resubmittable based on upload and analytics data
     *
     * @param array|object $data Data containing uploaded, effort_ratio and total_time_seconds fields
     * @param int $fileid ID of the file record to check upload status
     * @return bool True if resubmittable, false otherwise
     */
    public static function is_resubmitable($data, $fileid) {
        global $DB;

        if (!self::has_api_key()) {
            return false;
        }

        $data = (object) $data;

        $upload = $DB->get_record('tiny_cursive_files', ['id' => $fileid], 'uploaded', IGNORE_MISSING);
        $upload = $upload ? intval($upload->uploaded) : 0;

        $effort = intval($data->effort_ratio ?? 9999999); // Default to high value if not set, it is possible to get effort 0.
        $analytics = intval($data->total_time_seconds ?? 0);

        return ($upload > 0 && ($effort === 9999999 || $analytics === 0));
    }

    /**
     * Check if the current user is a teacher or admin in the given context
     *
     * @param \context $context The context to check roles in
     * @return bool True if user is teacher/admin, false otherwise
     */
    public static function is_teacher_admin($context) {

        global $USER;

        if (is_siteadmin($USER)) {
                return true;
        }
        // Get roles for user in given context.
        if (has_capability('tiny/cursive:view', $context, $USER->id, false)) {
            return true;
        }

        return false;
    }

    /**
     * Saves an auto-save record for cursive content
     *
     * @param array $params Parameters containing:
     *                      - cmid: Course module ID
     *                      - resourceid: Resource identifier
     *                      - courseid: Course ID
     *                      - original_content: Content to save
     *                      - questionid: Optional question ID
     * @return int|bool The new record ID or false on failure
     */
    public static function cursive_auto_save($params) {
        global $DB, $USER;
        if (self::no_difference($params) || empty(self::normalize_string($params['originalText']))) {
            return false;
        }
        try {
            $autosave = new \stdClass();
            $autosave->userid = $USER->id;
            $autosave->cmid = $params['cmid'];
            $autosave->modulename = $params['modulename'] . "_autosave";
            $autosave->resourceid = $params['resourceId'];
            $autosave->courseid = $params['courseId'];
            $autosave->usercomment = trim($params['originalText']);
            $autosave->questionid = $params['questionid'];
            $autosave->timemodified = time();
            return $DB->insert_record('tiny_cursive_comments', $autosave);
        } catch (\dml_exception $e) {
            return false;
        }
    }

    /**
     * Checks if there is a difference between the current content and previously saved content
     *
     * @param array $params Parameters containing:
     *                      - originalText: Current content to compare
     *                      - cmid: Course module ID
     *                      - resourceId: Resource identifier
     *                      - modulename: Module name
     *                      - questionid: Optional question ID
     * @return bool True if content has changed, false if same
     */
    public static function no_difference($params) {
        global $DB, $USER;
        $record = null;
        if ($params['questionid']) {
            $record = $DB->get_records('tiny_cursive_comments', [
                'cmid' => $params['cmid'],
                'modulename' => $params['modulename'] . "_autosave",
                'resourceid' => $params['resourceId'],
                'userid' => $USER->id,
                'questionid' => $params['questionid'],
                'courseid' => $params['courseId'],
            ], 'timemodified DESC', 'usercomment', 0, 1);
            $record = reset($record);
        } else {
            $record = $DB->get_records('tiny_cursive_comments', [
                'cmid' => $params['cmid'],
                'modulename' => $params['modulename'] . "_autosave",
                'resourceid' => $params['resourceId'],
                'userid' => $USER->id,
                'courseid' => $params['courseId'],
            ], 'timemodified DESC', 'usercomment', 0, 1);
            $record = reset($record);
        }

        if ($record) {
            $a = self::normalize_string($record->usercomment);
            $b = self::normalize_string($params['originalText']);
            return strcasecmp($a, $b) === 0;
        }

        return false;
    }

    /**
     * Normalizes a string by converting HTML entities, removing non-breaking spaces,
     * and standardizing whitespace
     *
     * @param string $str The string to normalize
     * @return string The normalized string
     */
    public static function normalize_string($str) {
        $str = html_entity_decode($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $str = preg_replace('/[\xC2\xA0]/', ' ', $str); // Replace NBSP with normal space.
        $str = preg_replace('/\s+/', ' ', $str); // Normalize multiple spaces.
        return trim($str);
    }

    /**
     * Get rubrics associated with a course module and course
     *
     * @param string $component The course module ID
     * @param \stdClass $context The course ID
     * @param string $area The area to retrieve rubrics for
     * @return array Array of rubric records containing id and name
     */
    public static function get_rubrics($component, $context, $area): array {
        if (!isset(self::RUBRIC_AREA[$area])) {
            return [];
        }

        $gradingmanager = get_grading_manager($context, $component, self::RUBRIC_AREA[$area]);
        $controller = $gradingmanager->get_active_controller();

        if (!$controller) {
            return [];
        }
        $definition = $controller->get_definition();

        return array_values($definition->rubric_criteria ?? []);
    }

    /**
     * Extracts the question ID from an editor ID string
     *
     * @param string $editorid The editor ID containing question information
     * @return int|null The question ID if found, null otherwise
     */
    public static function get_question_id($editorid) {
        $editoridarr = explode(':', $editorid);
        if (count($editoridarr) > 1) {
            $uniqueid = substr($editoridarr[0] . "\n", 1);
            $slot = substr($editoridarr[1] . "\n", 0, -11);
            $quba = question_engine::load_questions_usage_by_activity($uniqueid);
            $question = $quba->get_question($slot, false);
            return $question->id;
        }
        return 0;
    }
}
