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
     * @param array $uploads PDF uploads grouped by student and activity, from manager::uploads_for_report().
     * @param string $source Active source filter ('all', 'capture', or 'pdf').
     * @return void
     * @throws coding_exception
     * @throws dml_exception
     * @throws moodle_exception
     */
    public function timer_report(
        $users,
        $courseid,
        $page = 0,
        $limit = 5,
        $baseurl = '',
        array $uploads = [],
        string $source = 'all'
    ) {
        global $CFG;
        require_once($CFG->dirroot . "/lib/editor/tiny/plugins/cursive/lib.php");

        $showcaptures = ($source === 'all' || $source === 'capture');
        $showpdfs = ($source === 'all' || $source === 'pdf');
        $totalcount = (int) ($users['count'] ?? 0);
        $data       = $showcaptures ? ($users['data'] ?? []) : [];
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
            'forum' => $showcaptures ? $this->get_custom_titles($titleids['forum'], 'forum') : [],
            'diary' => $showcaptures ? $this->get_custom_titles($titleids['diary'], 'diary') : [],
        ];
        $questions = $showcaptures ? $this->get_report_questions($data, $cms) : [];

        $dwnldicon = $this->output->pix_icon(
            'download',
            '',
            'tiny_cursive',
            ['class' => 'tiny_cursive-analytics-bar-icon']
        );

        $placeholder = html_writer::tag('button', get_string('analytics', 'tiny_cursive'), [
            'type' => 'button',
            'class' => 'btn btn-secondary btn-sm tiny_cursive-analytics-placeholder',
            'disabled' => 'disabled',
        ]);

        $dateformat = get_string('strftimedatetimeshort', 'langconfig');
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
            $row['source']     = 'capture';
            $row['ispdf']      = false;
            $row['fileid']     = $user->fileid;
            $row['subtext']    = get_string('report_attempt_ref', 'tiny_cursive', $user->fileid);
            $row['username']   = fullname($user);
            $row['email']      = $user->email;
            $row['modulename'] = $module->name;
            $row['timestamp']  = userdate($user->timemodified, $dateformat);
            $row['sourcelabel'] = get_string('report_source_capture', 'tiny_cursive');
            $row['analytics']  = html_writer::div(
                $placeholder,
                'analytic-modal',
                [
                        'data-cmid' => $user->cmid,
                        'data-filepath' => $filepath,
                        'data-id' => $user->attemptid,
                ]
            );
            $row['download']   = html_writer::div(
                html_writer::tag(
                    'button',
                    $dwnldicon . get_string('download', 'tiny_cursive'),
                    [
                        'type' => 'button',
                        'class' => 'tiny_cursive-writing-report download-btn tiny_cursive-analytics-button',
                        'aria-haspopup' => 'dialog',
                        'data-href' => (new moodle_url('/lib/editor/tiny/plugins/cursive/download_json.php', [
                            'fname'   => $user->filename,
                            'user_id' => $user->usrid,
                            'cmid'    => $user->cmid,
                            'course'  => $courseid,
                        ]))->out(false),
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

        // PDF uploads, one row per student and activity. Their ids live in their own namespace
        // ("pdf{user}c{cm}") so a student with both a capture and an upload in one activity never
        // shares a modal id with the capture row, and their modal is fed by the per-student payload.
        $uploadrows = [];
        $sharedkeys = [];
        foreach ($uploads as $upload) {
            $cm = $cms[$upload->cmid] ?? null;
            if (!$cm || !$upload->user) {
                continue;
            }
            $key = "CUR{$courseid}{$cm->id}";
            if (isset($configs[$key]) && !(int)$configs[$key]) {
                continue;
            }
            $keystatus = $upload->keystatus ?? '';
            if ($keystatus === 'shared') {
                foreach ($upload->kids as $kid) {
                    $sharedkeys[$kid] = true;
                }
            }
            $keyshortlabel = $keystatus !== ''
                ? get_string('report_key_' . $keystatus . '_short', 'tiny_cursive')
                : '';
            $primarykey = $upload->kids[0] ?? '';
            $shortkey = core_text::strlen($primarykey) > 10
                ? core_text::substr($primarykey, 0, 6) . "\u{2026}" . core_text::substr($primarykey, -4)
                : $primarykey;
            $keytitle = $primarykey !== '' && !empty($upload->keynote)
                ? get_string('report_key_title', 'tiny_cursive', (object) [
                    'key' => $primarykey,
                    'note' => $upload->keynote,
                ])
                : $primarykey;

            $allverified = $upload->count > 0 && $upload->verified === $upload->count;
            $sourcebadge = $allverified
                ? get_string('report_source_pdf_verified', 'tiny_cursive')
                : get_string('report_source_pdf_count', 'tiny_cursive', (object) [
                    'verified' => $upload->verified,
                    'count' => $upload->count,
                ]);

            $uploadrows[] = [
                'source'        => 'pdf',
                'ispdf'         => true,
                'username'      => fullname($upload->user),
                'email'         => $upload->user->email,
                'modulename'    => $cm->name,
                'subtext'       => implode(', ', $upload->files),
                'timestamp'     => userdate($upload->latest, $dateformat),
                'sourcelabel'   => $sourcebadge,
                'status'        => get_string('report_uploads_confirmed', 'tiny_cursive', (object) [
                    'verified' => $upload->verified,
                    'count' => $upload->count,
                ]),
                'allverified'   => $allverified,
                'keys'          => $primarykey,
                'shortkey'      => $shortkey,
                'keystatus'     => $keystatus,
                'keyshortlabel' => $keyshortlabel,
                'keytitle'      => $keytitle,
                'keynote'       => $upload->keynote,
                'analytics'     => html_writer::div($placeholder, 'analytic-modal-upload', [
                    'data-cmid'   => $upload->cmid,
                    'data-userid' => $upload->userid,
                    'data-id'     => "pdf{$upload->userid}c{$upload->cmid}",
                ]),
                'download'      => '',
            ];
        }

        $capturecount = $totalcount;
        $pdfcount = count($uploadrows);
        if ($limit > 0) {
            $offset = $page * $limit;
            if ($source === 'capture') {
                $pagedrows = $userdata;
                $activetotal = $capturecount;
            } else if ($source === 'pdf') {
                $pagedrows = array_slice($uploadrows, $offset, $limit);
                $activetotal = $pdfcount;
            } else {
                $activetotal = $capturecount + $pdfcount;
                if ($offset < $capturecount) {
                    $pagedrows = $userdata;
                    if ($offset + $limit > $capturecount) {
                        $remaining = max(0, $limit - count($pagedrows));
                        $pagedrows = array_merge($pagedrows, array_slice($uploadrows, 0, $remaining));
                    }
                } else {
                    $pagedrows = array_slice($uploadrows, $offset - $capturecount, $limit);
                }
            }
        } else {
            $allrows = array_merge($showcaptures ? $userdata : [], $showpdfs ? $uploadrows : []);
            $activetotal = count($allrows);
            $pagedrows = $allrows;
        }
        $sharedkeylist = implode(', ', array_keys($sharedkeys));
        $base = $baseurl instanceof moodle_url ? $baseurl : new moodle_url($baseurl);

        $filterurl = static function (string $target) use ($base): string {
            $url = new moodle_url($base);
            $url->param('source', $target);
            $url->remove_params('page');
            return $url->out(false);
        };

        $perpageoptions = [];
        foreach ([10, 20, 50] as $size) {
            $perpageurl = new moodle_url($base);
            $perpageurl->param('perpage', $size);
            $perpageurl->remove_params('page');
            $perpageoptions[] = [
                'value' => $size,
                'url' => $perpageurl->out(false),
                'active' => $limit === $size,
            ];
        }
        $showperpage = ($capturecount + $pdfcount) > 10 || $limit !== 10;

        echo $this->output->render_from_template('tiny_cursive/writing_activity_report', [
            'rows' => $pagedrows,
            'hasrows' => !empty($pagedrows),
            'hasuploads' => $showpdfs && $pdfcount > 0,
            'showfilters' => $pdfcount > 0,
            'showtoolbar' => $pdfcount > 0 || $showperpage,
            'showperpage' => $showperpage,
            'perpageoptions' => $perpageoptions,
            'filterall' => get_string('report_filter_all', 'tiny_cursive', $capturecount + $pdfcount),
            'filtercaptures' => get_string('report_filter_captures', 'tiny_cursive', $capturecount),
            'filterpdfs' => get_string('report_filter_pdfs', 'tiny_cursive', $pdfcount),
            'filterallurl' => $filterurl('all'),
            'filtercapturesurl' => $filterurl('capture'),
            'filterpdfsurl' => $filterurl('pdf'),
            'filterallactive' => $source === 'all',
            'filtercapturesactive' => $source === 'capture',
            'filterpdfsactive' => $source === 'pdf',
            'hassharedkeys' => $showpdfs && !empty($sharedkeys),
            'sharedkeybanner' => get_string('report_shared_key_banner', 'tiny_cursive', $sharedkeylist),
        ]);
        if ($limit > 0 && $activetotal > $limit) {
            echo $this->output->paging_bar($activetotal, $page, $limit, $baseurl);
        }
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
        $totaltime = "0";

        $dwnldicon = $this->output->pix_icon(
            'download',
            '',
            'tiny_cursive',
            ['class' => 'tiny_cursive-analytics-bar-icon']
        );

        $placeholder = html_writer::tag('button', get_string('analytics', 'tiny_cursive'), [
            'type' => 'button',
            'class' => 'btn btn-secondary btn-sm tiny_cursive-analytics-placeholder',
            'disabled' => 'disabled',
        ]);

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

        // Course filter: a plain GET form (select + Go), so keyboard browsing never navigates by itself.
        $courseoptions = [];
        if ($allowallcourses) {
            $courseoptions[] = [
                'value'    => 0,
                'label'    => get_string('allcourses', 'tiny_cursive'),
                'selected' => empty($courseid),
            ];
        }

        foreach ($courses as $course) {
            // Same precedence as the editor and tiny_cursive_status(): per-course override, else the site flag.
            if (constants::is_course_enabled((int) $course->id)) {
                $courseoptions[] = [
                    'value'    => $course->id,
                    'label'    => format_string($course->fullname),
                    'selected' => (int)$courseid === (int)$course->id,
                ];
            }
        }
        $courseform = [
            'action'  => (new moodle_url($baseurl))->out_omit_querystring(),
            'userid'  => $userid,
            'options' => $courseoptions,
        ];

        // Signing keys behind the student's PDF uploads. Only someone other than the student
        // (a grader or admin) is told whether a key has turned up under other accounts.
        $isgrader = is_siteadmin($USER->id) || (int) $USER->id !== (int) $userid;
        // Without a course filter, a grader only gets keys from courses they can report on.
        $keycourses = (int) $courseid;
        if (!$keycourses && (int) $USER->id !== (int) $userid) {
            $keycourses = \tiny_cursive\local\report_access::get_viewable_course_ids_for_user((int) $userid);
        }
        $keyhistory = \tiny_cursive\local\attestation\manager::key_history((int) $userid, $keycourses, $isgrader);
        $keyhistory['own'] = !$isgrader;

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
            if (!constants::is_course_enabled((int) $courseid)) {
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
            $row['lastmodified'] = userdate($user->timemodified, get_string('strftimedaydatetime', 'langconfig'));
            $row['analytics']    = html_writer::div(
                $placeholder,
                'analytic-modal',
                [
                    'data-cmid'     => $user->cmid,
                    'data-filepath' => $filepath,
                    'data-id'       => $user->attemptid,
                ]
            );
            $row['download']    = html_writer::tag(
                'button',
                $dwnldicon . get_string('download', 'tiny_cursive'),
                [
                    'type' => 'button',
                    'class' => 'tiny_cursive-writing-report download-btn tiny_cursive-analytics-button',
                    'aria-haspopup' => 'dialog',
                    'data-href' => (new moodle_url('/lib/editor/tiny/plugins/cursive/download_json.php', [
                        'fname'   => $user->filename,
                        'user_id' => $user->usrid,
                        'cmid'    => $user->cmid,
                        'course'  => $courseid,
                    ]))->out(false),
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

        // PDF uploads count as activity as well.
        $lastupdate = max($lastupdate, $keyhistory['lastupload']);

        // The heading names the user the report is about, whether or not this page has rows.
        $profile = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
        $title = fullname($profile);

        echo $this->output->render_from_template(
            'tiny_cursive/writing_report',
            [
                'total_word' => $userprofile->word_count ?? 0,
                'total_time' => $totaltime,
                'avg_spd'    => $avgwords,
                'username'   => $title,
                'chartdata'  => json_encode($data),
                'userdata'   => $userdata,
                'courseform' => $courseform,
                'coursename' => $coursename,
                'total_sub'  => $totalcount,
                'lastupdate' => $lastupdate ? userdate($lastupdate, get_string('strftimedate', 'langconfig')) : "- -",
                'profile_pic' => $this->output->user_picture($profile, ['size' => 100, 'link' => true]),
                'keyhistory' => $keyhistory,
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
