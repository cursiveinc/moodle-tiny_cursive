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

use tiny_cursive\constants;

/**
 * tiny_cursive_renderer
 */
class tiny_cursive_renderer extends plugin_renderer_base {
    /**
     * Generates a timer report table with user attempt data.
     *
     * @param array $users Array containing user attempt data and count
     * @param int $courseid ID of the course
     * @param int $page Current page number for pagination
     * @param int $limit Number of records per page
     * @param string $baseurl Base URL for pagination links
     * @return void
     * @throws coding_exception
     * @throws dml_exception
     * @throws moodle_exception
     */
    public function timer_report($users, $courseid, $page = 0, $limit = 5, $baseurl = '') {
        global $CFG;
        require_once($CFG->dirroot . "/lib/editor/tiny/plugins/cursive/lib.php");

        $totalcount = $users['count'];
        $data       = $users['data'];
        $configs = get_config('tiny_cursive');
        $configs = array_filter((array)$configs, fn($key) => str_starts_with($key, 'CUR'), ARRAY_FILTER_USE_KEY);
        $modinfo  = get_fast_modinfo($courseid);
        $cms = $modinfo->get_cms(); // Course modules.
        $titleids = ['forum' => [], 'diary' => []];
        foreach ($data as $user) {
            $cm = $cms[$user->cmid] ?? null;
            if ($cm && isset($titleids[$cm->modname])) {
                $titleids[$cm->modname][] = $user->fileid;
            }
        }
        $customtitles = [
            'forum' => $this->get_custom_titles($titleids['forum'], 'forum'),
            'diary' => $this->get_custom_titles($titleids['diary'], 'diary'),
        ];
        $questions = $this->get_report_questions($data, $cms);

        $dwnldicon = $this->output->pix_icon(
            'download',
            'download',
            'tiny_cursive',
            ['class' => 'tiny_cursive-analytics-bar-icon']
        );

        $userdata      = [];

        foreach ($data as $user) {
            $cm = $cms[$user->cmid] ?? null;

            if (!$cm) {
                continue;
            }

            $filepath = $user->filename;
            $key = "CUR{$courseid}{$cm->id}";

            if (!in_array($cm->modname, constants::NAMES, true)) {
                continue;
            }
            // Excluding cursive disabled modules.
            if (isset($configs[$key]) && !(int)$configs[$key]) {
                continue;
            }

            $module = (object) ['name' => $cm->name];
            if (isset($customtitles[$cm->modname][$user->fileid])) {
                $module->name .= $customtitles[$cm->modname][$user->fileid];
            }

            if ($cm->modname === 'quiz' && !empty($user->questionid) && isset($questions[$user->questionid])) {
                $module->name .= ' / ' . format_string($questions[$user->questionid]->name);
            }

            $row               = [];
            $row['fileid']     = $user->fileid;
            $row['username']   = fullname($user);
            $row['email']      = $user->email;
            $row['modulename'] = $module->name;
            $row['timestamp']  = date("l jS \of F Y h:i:s A", $user->timemodified);
            $row['analytics']  = html_writer::div(
                get_string('analytics', 'tiny_cursive'),
                'analytic-modal',
                [
                        'data-cmid' => $user->cmid,
                        'data-filepath' => $filepath,
                        'data-id' => $user->attemptid,
                ]
            );
            $row['download']   = html_writer::div(
                html_writer::link(
                    new moodle_url('/lib/editor/tiny/plugins/cursive/download_json.php', [
                        'fname'   => $user->filename,
                        'user_id' => $user->usrid,
                        'cmid'    => $user->cmid,
                        'course'  => $courseid,
                        ]),
                    $dwnldicon . get_string('download', 'tiny_cursive'),
                    [
                        'class' => 'tiny_cursive-writing-report download-btn tiny_cursive-analytics-button',
                        'aria-describedby' => get_string('download_attempt_json', 'tiny_cursive'),
                        'role'  => 'button',
                        'data-link' => constants::has_api_key() ? new moodle_url('/lib/editor/tiny/plugins/cursive/pdfexport.php', [
                            'id'      => $user->usrid,
                            'file'    => $user->fileid,
                            'cmid'    => $user->cmid,
                            'course'  => $courseid,
                            'qid'     => $user->questionid ?? 0]) : "",
                        ],
                )
            );
            $userdata[] = $row;
        }

        echo $this->output->render_from_template('tiny_cursive/writing_activity_report', [
            'userdata' => $userdata,
        ]);
        echo $this->output->paging_bar($totalcount, $page, $limit, $baseurl);
    }

    /**
     * Generates a user writing report with analytics and download options
     *
     * @param array $users Array containing user attempt data and count
     * @param stdClass $userprofile User profile data including word count and time stats
     * @param int $userid ID of the user
     * @param int $page Current page number for pagination
     * @param int $limit Number of records per page
     * @param string $baseurl Base URL for pagination links
     * @param bool $allowallcourses Whether to include the all-courses selector option
     * @return void
     * @throws coding_exception
     * @throws dml_exception
     * @throws moodle_exception
     */
    public function tiny_cursive_user_writing_report(
        $users,
        $userprofile,
        $userid,
        $page = 0,
        $limit = 5,
        $baseurl = '',
        $allowallcourses = true
    ) {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . "/lib/editor/tiny/plugins/cursive/lib.php");

        $courseid  = optional_param('courseid', 0, PARAM_INT) ?: optional_param('course', 0, PARAM_INT);
        $svg       = $this->output->pix_icon('analytics', 'analytics icon', 'tiny_cursive', ['class' => 'mr-0']);
        $totaltime = "0";
        $icon      = html_writer::tag('i', $svg, ['class' => 'tiny_cursive-analytics-icon']);

        $dwnldicon = $this->output->pix_icon(
            'download',
            'download',
            'tiny_cursive',
            ['class' => 'tiny_cursive-analytics-bar-icon']
        );

        if (isset($userprofile->total_time) && $userprofile->total_time > 0) {
            $seconds = (int)$userprofile->total_time;
            $hours   = floor($seconds / 3600);
            $minutes = floor(($seconds % 3600) / 60);
            $secs    = $seconds % 60;

            if ($hours > 0) {
                $totaltime = sprintf('%d:%02d:%02d', $hours, $minutes, $secs);
            } else {
                $totaltime = sprintf('%d:%02d', $minutes, $secs);
            }

            $avgwords = round($userprofile->word_count / ($seconds / 60));
        } else {
            $totaltime = '0';
            $avgwords  = 0;
        }

        if (is_siteadmin($USER->id)) {
            $courses = enrol_get_users_courses($userid, true, 'id, fullname, shortname', 'fullname ASC');
        } else if ((int) $USER->id !== (int) $userid) {
            $courses = array_filter(
                enrol_get_users_courses($USER->id, true, 'id, fullname, shortname', 'fullname ASC'),
                fn($c) => has_capability('tiny/cursive:view', context_course::instance((int) $c->id))
            );
        } else {
            $courses = enrol_get_users_courses($USER->id, true, 'id, fullname, shortname', 'fullname ASC');
        }

        if ($courseid > 0 && !isset($courses[$courseid])) {
            $courses[$courseid] = get_course($courseid);
        }

        $options    = [];
        $currenturl = new moodle_url($baseurl, ['userid' => $userid, 'courseid' => null]);

        $allcoursesurl = $currenturl->out(false, ['courseid' => null]);
        $allattributes =
            empty($courseid) ? ['value' => $allcoursesurl, 'selected' => 'selected'] : ['value' => $allcoursesurl];
        if ($allowallcourses) {
            $options[] = html_writer::tag('option', get_string('allcourses', 'tiny_cursive'), $allattributes);
        }

        $disabledall = get_config('tiny_cursive', 'disabledall');
        foreach ($courses as $course) {
            $cursive = get_config('tiny_cursive', "cursive-$course->id");

            if ($cursive == '1' || ($cursive === false && $disabledall !== '1')) {
                $courseurl   = new moodle_url($baseurl, ['userid' => $userid, 'courseid' => $course->id]);
                $cattributes = (isset($courseid) && $courseid == $course->id) ? ['value' => $courseurl,
                'selected'   => 'selected'] : ['value' => $courseurl];
                $options[]   = html_writer::tag('option', $course->fullname, $cattributes);
            }
        }

        $select = html_writer::tag('select', implode('', $options), [
            'id'       => 'course-select',
            'class'    => 'custom-select',
            'onchange' => 'window.location.href=this.value',
        ]);

        $totalcount = $users['count'];
        $data       = $users['data'];

        $modinfos = [];
        foreach (array_unique(array_column($data, 'courseid')) as $datacourseid) {
            if ($datacourseid) {
                $modinfos[$datacourseid] = get_fast_modinfo($datacourseid);
            }
        }
        $rowcms = [];
        $titleids = ['forum' => [], 'diary' => []];
        foreach ($data as $user) {
            $cm = $modinfos[$user->courseid]->cms[$user->cmid] ?? null;
            $rowcms[$user->fileid] = $cm;
            if ($cm && isset($titleids[$cm->modname])) {
                $titleids[$cm->modname][] = $user->fileid;
            }
        }
        $customtitles = [
            'forum' => $this->get_custom_titles($titleids['forum'], 'forum'),
            'diary' => $this->get_custom_titles($titleids['diary'], 'diary'),
        ];
        $allcms = [];
        foreach ($modinfos as $modinfo) {
            $allcms += $modinfo->get_cms();
        }
        $questions = $this->get_report_questions($data, $allcms);

        $coursename = $courses[$courseid]->fullname ?? get_string('allcourses', 'tiny_cursive');
        $userdata = [];
        $lastupdate = 0;
        foreach ($data as &$user) {
            $courseid = $user->courseid;
            $lastupdate = $user->timemodified > $lastupdate ? $user->timemodified : $lastupdate;
            $cursive = get_config('tiny_cursive', "cursive-$courseid");
            if ($cursive == '0' || ($cursive === false && $disabledall === '1')) {
                continue;
            }

            $cm = $rowcms[$user->fileid] ?? null;
            if (!$cm) {
                continue;
            }
            $user->title = $cm->name;
            $user->cshortname = $courses[$courseid]->shortname ?? '';
            $module = (object) ['name' => $cm->name];
            if (isset($customtitles[$cm->modname][$user->fileid])) {
                $module->name .= $customtitles[$cm->modname][$user->fileid];
            }
            $filepath = $user->filename;
            if ($cm->modname === 'quiz' && !empty($user->questionid) && isset($questions[$user->questionid])) {
                $module->name .= ' / ' . format_string($questions[$user->questionid]->name);
            }
            $row      = [];
            $row['modulename']   = $module ? $module->name : '';
            $row['lastmodified'] = date("l jS \of F Y h:i:s A", $user->timemodified);
            $row['analytics']    = html_writer::div(
                html_writer::span(
                    $dwnldicon . html_writer::span(get_string('analytics', 'tiny_cursive')),
                    'd-inline-flex align-items-center text-white'
                ),
                'analytic-modal',
                [
                    'data-cmid'     => $user->cmid,
                    'data-filepath' => $filepath,
                    'data-id'       => $user->attemptid,
                ]
            );
            $row['download']    = html_writer::link(
                new moodle_url('/lib/editor/tiny/plugins/cursive/download_json.php', [
                    'fname'   => $user->filename,
                    'user_id' => $user->usrid,
                    'cmid'    => $user->cmid,
                    'course'  => $courseid,
                ]),
                $dwnldicon . get_string('download', 'tiny_cursive'),
                [
                    'class' => 'tiny_cursive-writing-report download-btn tiny_cursive-analytics-button',
                    'aria-describedby' => get_string('download_attempt_json', 'tiny_cursive'),
                    'role'  => 'button',
                    'data-link' => constants::has_api_key() ? new moodle_url('/lib/editor/tiny/plugins/cursive/pdfexport.php', [
                        'id'      => $user->usrid,
                        'file'    => $user->fileid,
                        'cmid'    => $user->cmid,
                        'course'  => $courseid,
                        'qid'     => $user->questionid ?? 0]) : "",
                ],
            );
            $userdata[] = $row;
        }

        $title = fullname($user ?? $USER);

        $profile = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
        echo $this->output->render_from_template(
            'tiny_cursive/writing_report',
            [
                'total_word' => $userprofile->word_count ?? 0,
                'total_time' => $totaltime,
                'avg_spd'    => $avgwords,
                'username'   => $title,
                'chartdata'  => json_encode($data),
                'userdata'   => $userdata,
                'options'    => $select,
                'coursename' => $coursename,
                'total_sub'  => $totalcount,
                'lastupdate' => $lastupdate ? date("F j, Y", $lastupdate) : "- -",
                'profile_pic' => $this->output->user_picture($profile, ['size' => 100, 'link' => true]),
            ],
        );

        $pagingbar = new paging_bar($totalcount, $page, $limit, $baseurl);
        echo $this->output->render($pagingbar);
    }

    /**
     * Batch-load formatted per-submission titles for report rows.
     *
     * @param array $fileids Cursive file ids.
     * @param string $modname Activity module name.
     * @return array Title suffixes keyed by Cursive file id.
     */
    private function get_custom_titles(array $fileids, string $modname): array {
        global $DB;

        if (!$fileids || !in_array($modname, ['forum', 'diary'], true)) {
            return [];
        }
        if ($modname === 'diary' && !core_component::get_plugin_directory('mod', 'diary')) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal(array_unique($fileids), SQL_PARAMS_NAMED);
        if ($modname === 'forum') {
            $sql = "SELECT cp.id AS fileid,
                           CASE WHEN p.parent = 0 THEN p.subject
                                ELSE " . $DB->sql_concat('pp.subject', "' / '", 'p.subject') . "
                            END AS title
                      FROM {tiny_cursive_files} cp
                 LEFT JOIN {forum_posts} p ON cp.resourceid = p.id
                 LEFT JOIN {forum_posts} pp ON p.parent = pp.id
                     WHERE cp.id {$insql}";
        } else {
            $sql = "SELECT cp.id AS fileid, e.title, e.timecreated
                      FROM {tiny_cursive_files} cp
                 LEFT JOIN {diary_entries} e ON cp.resourceid = e.id
                     WHERE cp.id {$insql}";
        }

        $titles = [];
        foreach ($DB->get_records_sql($sql, $params) as $fileid => $record) {
            if ($modname === 'forum' && trim((string) $record->title) !== '') {
                $titles[$fileid] = ' / ' . format_string($record->title);
            } else if ($modname === 'diary') {
                if (trim((string) $record->title) !== '') {
                    $subtitle = format_string($record->title);
                } else {
                    $subtitle = !empty($record->timecreated) ? userdate($record->timecreated) : '';
                }
                if ($subtitle !== '') {
                    $titles[$fileid] = " - {$subtitle}";
                }
            }
        }

        return $titles;
    }

    /**
     * Load each quiz question required by report rows once.
     *
     * @param array $data Report records.
     * @param array $cms Course modules keyed by id.
     * @return array Question objects keyed by question id.
     */
    private function get_report_questions(array $data, array $cms): array {
        $questionids = [];
        foreach ($data as $user) {
            $cm = $cms[$user->cmid] ?? null;
            if ($cm && $cm->modname === 'quiz' && !empty($user->questionid)) {
                $questionids[$user->questionid] = $user->questionid;
            }
        }

        $questions = [];
        foreach ($questionids as $questionid) {
            $questions[$questionid] = question_bank::load_question($questionid);
        }
        return $questions;
    }
}
