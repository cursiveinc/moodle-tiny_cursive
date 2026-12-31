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

namespace tiny_cursive\local;

use context;
use context_course;
use context_module;
use context_system;
use context_user;
use moodle_exception;
use required_capability_exception;
use stdClass;
use tiny_cursive\local\attestation\manager;

/**
 * Shared authorization, course/module context resolution, and group/capability
 * row-filtering helper for Cursive reporting and export endpoints.
 *
 * @package    tiny_cursive
 * @copyright  2026 CTI <info@cursivetechnology.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_access {
    /**
     * Run require_login() for a course/module without mutating the caller's global $PAGE/$COURSE layout state.
     *
     * @param stdClass $course Course record.
     * @param stdClass|null $cm Optional course module record.
     */
    private static function require_course_login(stdClass $course, ?stdClass $cm = null): void {
        global $PAGE, $COURSE;

        $origpage = $PAGE;
        $origcourse = $COURSE;
        $PAGE = new \moodle_page();
        try {
            require_login($course, false, $cm);
        } finally {
            $PAGE = $origpage;
            $COURSE = $origcourse;
        }
    }

    /**
     * Resolve and authorize a course (and optional course module) context for reporting.
     *
     * @param int $courseid Course ID (must be > 0 and not SITEID).
     * @param int $moduleid Optional course module ID (0 for course-wide scope).
     * @return array{course: stdClass, cm: ?stdClass, context: context}
     * @throws moodle_exception When courseid is missing or invalid.
     */
    public static function resolve_course_context(int $courseid, int $moduleid = 0): array {
        if ($courseid <= 0 || $courseid === (int) SITEID) {
            throw new moodle_exception('missingparam', 'error', '', 'courseid');
        }

        $course = get_course($courseid);

        if ($moduleid > 0) {
            $cm = get_coursemodule_from_id('', $moduleid, $courseid, false, MUST_EXIST);
            self::require_course_login($course, $cm);
            $context = context_module::instance((int) $cm->id);
            require_capability('tiny/cursive:view', $context);
            return [
                'course' => $course,
                'cm' => $cm,
                'context' => $context,
            ];
        }

        self::require_course_login($course);
        $context = context_course::instance((int) $course->id);
        require_capability('tiny/cursive:view', $context);

        return [
            'course' => $course,
            'cm' => null,
            'context' => $context,
        ];
    }

    /**
     * Resolve and authorize access for my_writing_report.php.
     *
     * @param int $targetuserid Target user ID (0 resolves to $USER->id).
     * @param int $courseid Optional course ID (0 for all accessible courses).
     * @return array{user: stdClass, course: ?stdClass, courseids: int[], context: context, isown: bool}
     * @throws moodle_exception If the user is invalid, profile cannot be viewed, or access is denied.
     */
    public static function resolve_my_report_access(int $targetuserid = 0, int $courseid = 0): array {
        global $DB, $USER;

        if ($targetuserid <= 0) {
            $targetuserid = (int) $USER->id;
        }
        if ($courseid === (int) SITEID) {
            $courseid = 0;
        }

        $targetuser = $DB->get_record('user', ['id' => $targetuserid, 'deleted' => 0]);
        if (!$targetuser) {
            throw new moodle_exception('invaliduser', 'error');
        }

        $course = null;
        if ($courseid > 0) {
            $course = get_course($courseid);
            self::require_course_login($course);
        }

        if (!user_can_view_profile($targetuser, $course)) {
            throw new moodle_exception('cannotviewprofile', 'error');
        }

        $isown = ((int) $targetuser->id === (int) $USER->id);
        if ($isown) {
            $context = $course
                ? context_course::instance((int) $course->id)
                : context_user::instance((int) $USER->id);
            return [
                'user' => $targetuser,
                'course' => $course,
                'courseids' => $course ? [(int) $course->id] : [],
                'context' => $context,
                'isown' => true,
            ];
        }

        if ($course) {
            $context = context_course::instance((int) $course->id);
            require_capability('tiny/cursive:view', $context);
            return [
                'user' => $targetuser,
                'course' => $course,
                'courseids' => [(int) $course->id],
                'context' => $context,
                'isown' => false,
            ];
        }

        $allowedcourseids = self::get_viewable_course_ids_for_user((int) $targetuser->id);
        if (empty($allowedcourseids)) {
            throw new required_capability_exception(
                context_system::instance(),
                'tiny/cursive:view',
                'nopermissions',
                ''
            );
        }

        return [
            'user' => $targetuser,
            'course' => null,
            'courseids' => $allowedcourseids,
            'context' => context_system::instance(),
            'isown' => false,
        ];
    }

    /**
     * Collect all visible non-site course IDs where the current user holds tiny/cursive:view.
     *
     * @param int $targetuserid Optional target user ID whose attempt courses should also be checked.
     * @return int[]
     */
    public static function get_viewable_course_ids_for_user(int $targetuserid = 0): array {
        global $DB, $USER;

        $candidateids = [];

        $capcourses = get_user_capability_course('tiny/cursive:view', (int) $USER->id, true, 'id, visible');
        if (!empty($capcourses)) {
            foreach ($capcourses as $course) {
                $candidateids[(int) $course->id] = (int) $course->id;
            }
        }

        $mycourses = enrol_get_my_courses('id, visible');
        foreach ($mycourses as $course) {
            $candidateids[(int) $course->id] = (int) $course->id;
        }

        if ($targetuserid > 0) {
            $filecourses = $DB->get_fieldset_sql(
                "SELECT DISTINCT uf.courseid
                   FROM {tiny_cursive_files} uf
                   JOIN {course} c ON c.id = uf.courseid AND c.visible = 1
                  WHERE uf.userid = :userid",
                ['userid' => $targetuserid]
            );
            foreach ($filecourses as $cid) {
                $candidateids[(int) $cid] = (int) $cid;
            }
        }

        $allowed = [];
        foreach ($candidateids as $cid) {
            if ($cid <= 0 || $cid === (int) SITEID) {
                continue;
            }
            $coursecontext = context_course::instance($cid, IGNORE_MISSING);
            if (!$coursecontext) {
                continue;
            }
            if (has_capability('tiny/cursive:view', $coursecontext)) {
                $allowed[] = $cid;
            }
        }

        return $allowed;
    }

    /**
     * Determine whether the current user can view a specific attempt record, enforcing
     * module-level tiny/cursive:view (including Prohibits) and SEPARATEGROUPS.
     *
     * @param int $courseid Record course ID.
     * @param int $cmid Record course module ID.
     * @param int $recorduserid Record owner user ID.
     * @param array $cache Per-request in-memory cache array.
     * @return bool
     */
    public static function can_view_attempt_record(
        int $courseid,
        int $cmid,
        int $recorduserid,
        array &$cache = []
    ): bool {
        global $USER;

        if ($courseid <= 0 || $courseid === (int) SITEID) {
            return false;
        }

        if ((int) $recorduserid === (int) $USER->id) {
            return true;
        }

        if (!isset($cache['courses'][$courseid])) {
            try {
                $cache['courses'][$courseid] = get_course($courseid);
                $cache['modinfo'][$courseid] = get_fast_modinfo($courseid);
            } catch (\Throwable $e) {
                $cache['courses'][$courseid] = false;
                $cache['modinfo'][$courseid] = false;
            }
        }

        $course = $cache['courses'][$courseid];
        $modinfo = $cache['modinfo'][$courseid];
        if (!$course || !$modinfo) {
            return false;
        }

        $cm = null;
        if ($cmid > 0) {
            try {
                $cm = $modinfo->get_cm($cmid);
            } catch (\Throwable $e) {
                $cm = null;
            }
        }

        if ($cm) {
            if (!isset($cache['cm'][$cmid])) {
                $modcontext = context_module::instance((int) $cm->id);
                $canview = has_capability('tiny/cursive:view', $modcontext);
                $groupmode = (int) groups_get_activity_groupmode($cm, $course);
                $accessallgroups = ($groupmode !== SEPARATEGROUPS)
                    || has_capability('moodle/site:accessallgroups', $modcontext);
                $allowedgroupids = [];
                if (!$accessallgroups) {
                    $allowedgroups = groups_get_activity_allowed_groups($cm, (int) $USER->id);
                    $allowedgroupids = $allowedgroups ? array_keys($allowedgroups) : [];
                }

                $cache['cm'][$cmid] = [
                    'canview' => $canview,
                    'accessallgroups' => $accessallgroups,
                    'allowedgroupids' => $allowedgroupids,
                    'groupingid' => (int) ($cm->groupingid ?? 0),
                ];
            }

            $cminfo = $cache['cm'][$cmid];
            if (!$cminfo['canview']) {
                return false;
            }

            if (!$cminfo['accessallgroups']) {
                if (empty($cminfo['allowedgroupids'])) {
                    return false;
                }
                if (!isset($cache['usergroups'][$courseid][$recorduserid])) {
                    $cache['usergroups'][$courseid][$recorduserid] = groups_get_user_groups($courseid, $recorduserid);
                }
                $targetgroups = $cache['usergroups'][$courseid][$recorduserid][$cminfo['groupingid']] ?? [];
                if (empty(array_intersect($cminfo['allowedgroupids'], $targetgroups))) {
                    return false;
                }
            }

            return true;
        }

        if (!isset($cache['courseview'][$courseid])) {
            $cache['courseview'][$courseid] = has_capability('tiny/cursive:view', context_course::instance($courseid));
        }
        return $cache['courseview'][$courseid];
    }

    /**
     * Fetch user attempts data scoped to specific courses/module and filtered by
     * module-level capability and separate-groups restrictions.
     *
     * @param int $userid Target user ID (0 for all users).
     * @param int[] $courseids Allowed course IDs (empty array = all visible courses, for own report only).
     * @param int $moduleid Optional module ID filter (0 for all modules).
     * @param string $orderby Sort column (id, name, email, date).
     * @param int $page Zero-based page index.
     * @param int $limit Page size (0 for all matching records).
     * @param bool $enforceaccess Whether to filter rows via can_view_attempt_record().
     * @return array{count: int, data: array}
     */
    public static function get_attempts_data(
        int $userid,
        array $courseids,
        int $moduleid = 0,
        string $orderby = 'id',
        int $page = 0,
        int $limit = 10,
        bool $enforceaccess = true
    ): array {
        global $DB;

        $allowedcolumns = ['id', 'name', 'email', 'date'];
        if (!in_array($orderby, $allowedcolumns, true)) {
            $orderby = 'id';
        }

        $params = ['userid1' => guest_user()->id];
        $sql = "SELECT uf.id AS fileid, uf.uploaded, u.id AS usrid, uw.id AS uniqueid, uf.questionid,
                       u.firstname, u.lastname, u.email, uf.courseid,
                       u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename,
                       uf.id AS attemptid, uf.timemodified, uf.cmid AS cmid,
                       uf.filename, uw.total_time_seconds AS total_time_seconds,
                       uw.key_count AS key_count, uw.keys_per_minute AS keys_per_minute,
                       uw.character_count AS character_count,
                       uw.characters_per_minute AS characters_per_minute,
                       uw.word_count AS word_count, uw.words_per_minute AS words_per_minute,
                       uw.backspace_percent AS backspace_percent, uw.score AS score,
                       uw.copy_behavior AS copy_behavior, wd.meta AS effort,
                       uw.user_agent
                  FROM {tiny_cursive_files} uf
                  JOIN {user} u ON uf.userid = u.id
                  JOIN {course} c ON c.id = uf.courseid AND c.visible = 1
                  JOIN {course_modules} cm ON cm.id = uf.cmid AND cm.course = uf.courseid AND cm.deletioninprogress = 0
             LEFT JOIN {tiny_cursive_user_writing} uw ON uw.file_id = uf.id
             LEFT JOIN {tiny_cursive_writing_diff} wd ON wd.file_id = uf.id
                 WHERE uf.userid <> :userid1";

        if ($userid > 0) {
            $sql .= " AND uf.userid = :userid2";
            $params['userid2'] = $userid;
        }

        if (!empty($courseids)) {
            [$insql, $inparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'cid');
            $sql .= " AND uf.courseid {$insql}";
            $params = array_merge($params, $inparams);
        }

        if ($moduleid > 0) {
            $sql .= " AND uf.cmid = :cmid";
            $params['cmid'] = $moduleid;
        }

        $sql .= " GROUP BY uf.id, u.id, uw.id, u.firstname, u.lastname, u.email,
                           uf.courseid, uf.timemodified, uf.cmid, uf.filename,
                           uw.total_time_seconds, uw.key_count, uw.keys_per_minute,
                           uw.character_count, uw.characters_per_minute, uw.word_count,
                           uw.words_per_minute, uw.backspace_percent, uw.score, uw.copy_behavior, wd.meta";

        switch ($orderby) {
            case 'name':
                $sql .= ' ORDER BY u.firstname ASC';
                break;
            case 'email':
                $sql .= ' ORDER BY u.email ASC';
                break;
            case 'date':
                $sql .= ' ORDER BY uf.timemodified ASC';
                break;
            default:
                $sql .= ' ORDER BY u.id ASC';
                break;
        }

        $records = $DB->get_records_sql($sql, $params);

        if ($enforceaccess) {
            $cache = [];
            $records = array_filter(
                $records,
                fn($row) => self::can_view_attempt_record(
                    (int) $row->courseid,
                    (int) $row->cmid,
                    (int) $row->usrid,
                    $cache
                )
            );
        }

        $totalcount = count($records);
        if ($limit > 0) {
            $offset = max(0, $page) * $limit;
            $records = array_slice($records, $offset, $limit, true);
        }

        return ['count' => $totalcount, 'data' => $records];
    }

    /**
     * PDF uploads for the course report, limited to the rows the current user may see.
     *
     * Applies the same module capability and separate-groups rules as get_attempts_data().
     *
     * @param int $courseid Course ID.
     * @param int $moduleid Optional course module ID (0 for every activity).
     * @param int $userid Optional student ID (0 for every student).
     * @return stdClass[] As returned by manager::uploads_for_report().
     */
    public static function get_report_uploads(int $courseid, int $moduleid = 0, int $userid = 0): array {
        $cache = [];
        return array_filter(
            manager::uploads_for_report($courseid, $moduleid, $userid),
            static function (stdClass $upload) use (&$cache): bool {
                return self::can_view_attempt_record($upload->courseid, $upload->cmid, $upload->userid, $cache);
            }
        );
    }

    /**
     * Put keystroke captures and PDF uploads into one sorted list.
     *
     * @param stdClass[] $captures Rows from get_attempts_data().
     * @param stdClass[] $uploads Rows from get_report_uploads().
     * @param string $orderby Sort column (id, name, email, date). Ties are ordered by date.
     * @return stdClass[] List of objects with isupload (bool) and record (the original row).
     */
    public static function sort_report_entries(array $captures, array $uploads, string $orderby = 'id'): array {
        $entries = [];
        foreach ($captures as $capture) {
            $entries[] = (object) [
                'isupload' => false,
                'record' => $capture,
                'userid' => (int) $capture->usrid,
                'time' => (int) $capture->timemodified,
                'text' => $orderby === 'email' ? $capture->email : "{$capture->firstname} {$capture->lastname}",
            ];
        }
        foreach ($uploads as $upload) {
            $user = $upload->user;
            $entries[] = (object) [
                'isupload' => true,
                'record' => $upload,
                'userid' => (int) $upload->userid,
                'time' => (int) $upload->latest,
                'text' => $orderby === 'email' ? $user->email : "{$user->firstname} {$user->lastname}",
            ];
        }

        // Names and emails follow the reader's language, whatever the database collation is.
        $ranks = [];
        if ($orderby === 'name' || $orderby === 'email') {
            $texts = array_values(array_unique(array_column($entries, 'text')));
            \core_collator::asort($texts);
            $ranks = array_flip(array_values($texts));
        }

        usort($entries, static function (stdClass $a, stdClass $b) use ($orderby, $ranks): int {
            $first = match ($orderby) {
                'name', 'email' => $ranks[$a->text] <=> $ranks[$b->text],
                'date' => 0,
                default => $a->userid <=> $b->userid,
            };
            return $first ?: ($a->time <=> $b->time);
        });

        return $entries;
    }

    /**
     * Compute aggregate time and word count summary for a user across accessible records.
     *
     * @param int $userid Target user ID.
     * @param int[] $courseids Allowed course IDs (empty array = all courses, for own report only).
     * @param bool $enforceaccess Whether to filter rows via can_view_attempt_record().
     * @return stdClass Object with total_time and word_count properties.
     */
    public static function get_user_profile_summary(
        int $userid,
        array $courseids,
        bool $enforceaccess = true
    ): stdClass {
        global $DB;

        $params = ['userid' => $userid];
        $sql = "SELECT uf.id AS fileid, uf.courseid, uf.cmid, uf.userid,
                       uw.total_time_seconds, uw.word_count
                  FROM {tiny_cursive_user_writing} uw
                  JOIN {tiny_cursive_files} uf ON uw.file_id = uf.id
                  JOIN {course} c ON c.id = uf.courseid AND c.visible = 1
                 WHERE uf.userid = :userid";

        if (!empty($courseids)) {
            [$insql, $inparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'cid');
            $sql .= " AND uf.courseid {$insql}";
            $params = array_merge($params, $inparams);
        }

        $rows = $DB->get_records_sql($sql, $params);
        $cache = [];
        $totaltime = 0;
        $wordcount = 0;

        foreach ($rows as $row) {
            if (
                $enforceaccess
                && !self::can_view_attempt_record((int) $row->courseid, (int) $row->cmid, (int) $row->userid, $cache)
            ) {
                continue;
            }
            $totaltime += (int) ($row->total_time_seconds ?? 0);
            $wordcount += (int) ($row->word_count ?? 0);
        }

        return (object) [
            'total_time' => $totaltime,
            'word_count' => $wordcount,
        ];
    }

    /**
     * Authorize and build CSV export rows for a course (and optional module/user).
     *
     * @param int $courseid Course ID.
     * @param int $moduleid Optional course module ID (0 for course-wide export).
     * @param int $userid Optional target user ID (0 for all users).
     * @return array<int, array> Indexed list of CSV row value arrays.
     * @throws moodle_exception When courseid is missing or user lacks permissions.
     */
    public static function get_csv_export_rows(int $courseid, int $moduleid = 0, int $userid = 0): array {
        global $DB;

        self::resolve_course_context($courseid, $moduleid);

        $admin = get_admin();
        $params = [
            'adminid' => $admin ? (int) $admin->id : 0,
            'courseid' => $courseid,
        ];

        $sql = "SELECT uf.id AS fileid, u.id AS usrid, uf.cmid,
                       " . $DB->sql_concat('u.firstname', "' '", 'u.lastname') . " AS fullname,
                       u.email, uf.courseid,
                       " . $DB->sql_cast_char2int('SUM(COALESCE(uw.total_time_seconds,0))') . " AS total_time,
                       " . $DB->sql_cast_char2int('SUM(COALESCE(uw.key_count,0))') . " AS key_count,
                       CAST(AVG(COALESCE(uw.keys_per_minute,0)) AS DECIMAL(10,2)) AS keys_per_minute,
                       " . $DB->sql_cast_char2int('SUM(COALESCE(uw.character_count,0))') . " AS character_count,
                       CAST(AVG(COALESCE(uw.characters_per_minute,0)) AS DECIMAL(10,2)) AS characters_per_minute,
                       " . $DB->sql_cast_char2int('SUM(COALESCE(uw.word_count,0))') . " AS word_count,
                       CAST(AVG(COALESCE(uw.words_per_minute,0)) AS DECIMAL(10,2)) AS words_per_minute,
                       CAST(AVG(COALESCE(uw.backspace_percent,0)) AS DECIMAL(10,2)) AS backspace_percent,
                       CAST(AVG(COALESCE(uw.score,0)) AS DECIMAL(10,2)) AS score,
                       CAST(AVG(COALESCE(uw.copy_behavior,0)) AS DECIMAL(10,2)) AS copybehavior,
                       CAST(AVG(COALESCE(CAST(wd.meta AS DECIMAL(10,2)),0)) AS DECIMAL(10,2)) AS effort
                  FROM {tiny_cursive_files} uf
                  JOIN {user} u ON u.id = uf.userid
             LEFT JOIN {tiny_cursive_user_writing} uw ON uw.file_id = uf.id
             LEFT JOIN {tiny_cursive_writing_diff} wd ON wd.file_id = uf.id
                 WHERE uf.userid != :adminid
                   AND uf.courseid = :courseid";

        if ($userid > 0) {
            $sql .= " AND uf.userid = :userid";
            $params['userid'] = $userid;
        }

        if ($moduleid > 0) {
            $sql .= " AND uf.cmid = :moduleid";
            $params['moduleid'] = $moduleid;
        }

        $sql .= " GROUP BY uf.id, u.id, uf.cmid, u.email, uf.courseid";
        $records = $DB->get_records_sql($sql, $params);

        $cms = get_fast_modinfo($courseid)->get_cms();
        $rows = [];
        $cache = [];
        foreach ($records as $res) {
            if (!self::can_view_attempt_record((int) $res->courseid, (int) $res->cmid, (int) $res->usrid, $cache)) {
                continue;
            }
            $rows[] = [
                $res->fullname,
                $res->email,
                $res->courseid,
                $res->total_time,
                $res->key_count,
                $res->keys_per_minute,
                $res->character_count,
                $res->characters_per_minute,
                $res->word_count,
                $res->words_per_minute,
                $res->backspace_percent,
                $res->score,
                $res->copybehavior,
                $res->effort,
                isset($cms[$res->cmid]) ? $cms[$res->cmid]->get_formatted_name() : '',
                get_string('report_source_capture', 'tiny_cursive'),
            ];
        }

        return array_merge($rows, self::get_csv_upload_rows($courseid, $moduleid, $userid, $params['adminid'], $cache));
    }

    /**
     * CSV rows for PDF uploads, one per uploaded file, in the same columns as captured writing.
     *
     * A PDF reports fewer measurements than Moodle's own capture. What it does not report is left
     * empty rather than 0, so it does not pull down averages worked out from the file.
     *
     * @param int $courseid Course ID.
     * @param int $moduleid Optional course module ID (0 for every activity).
     * @param int $userid Optional student ID (0 for every student).
     * @param int $adminid User left out of the export, as for captured writing.
     * @param array $cache Access cache shared with the captured rows.
     * @return array<int, array>
     */
    private static function get_csv_upload_rows(
        int $courseid,
        int $moduleid,
        int $userid,
        int $adminid,
        array &$cache
    ): array {
        global $DB;

        $params = ['courseid' => $courseid, 'adminid' => $adminid];
        $where = 'a.courseid = :courseid AND a.userid <> :adminid';
        if ($moduleid > 0) {
            $where .= ' AND a.cmid = :cmid';
            $params['cmid'] = $moduleid;
        }
        if ($userid > 0) {
            $where .= ' AND a.userid = :userid';
            $params['userid'] = $userid;
        }
        $sql = "SELECT a.*, u.firstname, u.lastname, u.email
                  FROM {tiny_cursive_attestation} a
                  JOIN {user} u ON u.id = a.userid
                  JOIN {course_modules} cm ON cm.id = a.cmid AND cm.course = a.courseid AND cm.deletioninprogress = 0
                 WHERE {$where}
              ORDER BY a.userid ASC, a.cmid ASC, a.id ASC";

        $cms = get_fast_modinfo($courseid)->get_cms();
        $rows = [];
        foreach ($DB->get_records_sql($sql, $params) as $record) {
            if (!self::can_view_attempt_record($courseid, (int) $record->cmid, (int) $record->userid, $cache)) {
                continue;
            }
            $upload = manager::to_external($record);
            $score = '';
            if ($upload['hasmetrics']) {
                $score = $upload['signaturevalid'] && $upload['authorshipverified'] ? '1.00' : '0.00';
            }
            $rows[] = [
                $record->firstname . ' ' . $record->lastname,
                $record->email,
                $courseid,
                $upload['activetypingseconds'] ?? '',
                '',
                '',
                '',
                '',
                $upload['totalwords'] ?? '',
                $upload['wpm'] !== null ? sprintf('%.2f', $upload['wpm']) : '',
                '',
                $score,
                '',
                $upload['effortpercent'] !== null ? sprintf('%.2f', $upload['effortpercent'] / 100) : '',
                isset($cms[$record->cmid]) ? $cms[$record->cmid]->get_formatted_name() : '',
                get_string('report_source_pdf', 'tiny_cursive') . ' - ' . $upload['statustext'],
            ];
        }

        return $rows;
    }
}
