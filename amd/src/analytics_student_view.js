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
 * Analytics for Student View option in Cursive editor plugin.
 *
 * @module     tiny_cursive/analytics_student_view
 * @copyright  2026 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {call} from 'core/ajax';
import analyticButton from 'tiny_cursive/analytic_button';
import replayButton from 'tiny_cursive/replay_button';
import AnalyticEvents from 'tiny_cursive/analytic_events';
import Replay from 'tiny_cursive/replay';
import templates from 'core/templates';
import $ from 'jquery';
import {get_string as getString} from 'core/str';

const replayInstances = {};
// eslint-disable-next-line camelcase
window.video_playback = function(mid, filepath, questionid = "") {
    if (filepath !== '') {
        const replay = new Replay(
            'content' + mid,
            filepath,
            10,
            false,
            'player_' + mid + questionid
        );
        replayInstances[mid] = replay;
    } else {
        // eslint-disable-next-line
        templates.render('tiny_cursive/no_submission').then(html => {
            $('#content' + mid).html(html);
        }).catch(e => window.console.error(e));
    }
    return false;
};

export const assignView = (scoreSetting, hasApiKey, userid) => {
    // The row is found by the label mod_assign gives it (assign_submission_onlinetext::get_name()), in the
    // user's language. File-only assignments have no such row, so nothing is added to them.
    getString('onlinetext', 'assignsubmission_onlinetext').then((label) => {
        const target = Array.from(document.querySelectorAll('.generaltable th'))
            .find(th => th.textContent.trim() === label.trim());
        if (!target) {
            return null;
        }
        let cmid = M.cfg.contextInstanceId;
        let args = {id: userid, modulename: 'assign', cmid: cmid};
        let studentData = getStudentData('tiny_cursive_user_list_submission_stats', args);
        setStudentView(studentData, hasApiKey, userid, scoreSetting, target, "", "assign");
        return target;
    }).catch(error => window.console.error(error));
};

export const quizView = (scoreSetting, hasApiKey, userid) => {

    let queObjects = document.querySelectorAll('.que');
    if (queObjects.length > 0) {
        queObjects.forEach(queObject => {
            let flagData = queObject.querySelector('.questionflagpostdata');
            // Without permission to flag questions there is no flag data: send the slot from question-{usage}-{slot}.
            let slot = queObject.id.match(/^question-\d+-(\d+)$/)?.[1] ?? 0;
            let questionid = flagData ? getQuizQuestionId(flagData) : 0;
            let cmid = M.cfg.contextInstanceId;
            let attemptId = new URLSearchParams(window.location.search).get('attempt');
            let args = {id: attemptId, modulename: "quiz", cmid: cmid, questionid: questionid, userid: userid, slot: slot};
            let studentData = getStudentData('tiny_cursive_get_comment_link', args);
            let target = queObject.querySelector('.info') || queObject.querySelector('.content .qtext');
            setStudentView(studentData, hasApiKey, userid, scoreSetting, target, questionid || slot, "quiz");

        });
    }
};

export const forumView = (scoreSetting, hasApiKey, userid) => {
    let forumObject = document.querySelectorAll('[data-region="post"]');
    if (forumObject.length) {
        forumObject.forEach(post => {
            let userId = getForumPostUserId(post);
            // Some forum layouts and anonymous posts omit the author profile link. In that case,
            // query the post and let the external function's ownership filter decide whether the
            // current student has Cursive data for it.
            if (!userId || userId == userid) {
                let postId = post.dataset.postId;
                let cmid = M.cfg.contextInstanceId;
                let target = post.querySelector('#post-content-' + postId);
                if (target) {
                    let args = {id: postId, modulename: "forum", cmid: cmid};
                    let studentData = getStudentData('tiny_cursive_get_forum_comment_link', args);
                    setStudentView(studentData, hasApiKey, postId, scoreSetting, target, "", "forum");
                }
            }
        });
    }
};

export const lessonView = (scoreSetting, hasApiKey, userid) => {
    const lessonForm = document.querySelector('form:has(.reviewessay) #fitem_id_submitbutton .felement');
    if (lessonForm) {
            let cmid = M.cfg.contextInstanceId;
            let args = {id: userid, modulename: "lesson", cmid: cmid};
            let studentData = getStudentData('tiny_cursive_get_lesson_submission_data', args);
            setStudentView(studentData, hasApiKey, userid, scoreSetting, lessonForm, "", "lesson");
    }
};
export const workshopView = (scoreSetting, hasApiKey, userid) => {
    let cmid = M.cfg.contextInstanceId;
    const submission = $('#page-mod-workshop-submission div.author > div.fullname > a')?.attr('href');
    let byUserid = submission ? new URL(submission, window.location.origin).searchParams.get('id') : 0;

    if (!userid) {
        userid = byUserid;
    }
    if (userid == byUserid || document.querySelector('#body')?.classList.contains('teacher_admin')) {
        let args = {resourceid: cmid, userid: userid, modulename: "workshop", cmid: cmid};
        let studentData = getStudentData('tiny_cursive_get_workshop_submission', args);
        let target = document.querySelector('div[role="main"]');

        setStudentView(studentData, hasApiKey, userid, scoreSetting, target, "", "workshop");
    }
    workshopAssessmentView(scoreSetting, hasApiKey);
};

export const diaryView = (scoreSetting, hasApiKey) => {
    // Diary holds multiple entries per student, each with its own authorship record keyed on
    // the diary_entries id. On the student view page every entry heading is rendered as
    // "<h5>Entry: ID-{entryid}, ...</h5>", and the student only ever sees their own entries,
    // so we anchor one indicator per entry off that heading.
    let cmid = M.cfg.contextInstanceId;
    let headings = Array.from(document.querySelectorAll('[role="main"] h5'))
        .filter(h5 => /ID-\d+/.test(h5.textContent));

    headings.forEach(h5 => {
        let match = h5.textContent.match(/ID-(\d+)/);
        if (!match) {
            return;
        }
        let entryId = parseInt(match[1], 10);
        let args = {id: entryId, modulename: "diary", cmid: cmid};
        let studentData = getStudentData('tiny_cursive_get_forum_comment_link', args);
        // Pass the entry id as the per-item identifier (like forum passes the post id) so each
        // entry gets its own button/modal, and use the heading as the placement anchor.
        setStudentView(studentData, hasApiKey, entryId, scoreSetting, h5, "", "diary");
    });
};

export const workshopAssessmentView = (scoreSetting, hasApiKey) => {
    let cmid = M.cfg.contextInstanceId;

    let assessmentId = $('#page-mod-workshop-submission div.assessment-full div.actions form input[name="asid"]')?.attr('value');
    if (!assessmentId) {
        assessmentId = $('#page-mod-workshop-submission div.assessment-full div.title a')?.attr('href');
        assessmentId = assessmentId ? new URL(assessmentId, window.location.origin).searchParams.get('asid') : 0;
    }

    let reviewerId = $('#page-mod-workshop-submission div.assessment-full div.fullname a')?.attr('href');
    reviewerId = reviewerId ? new URL(reviewerId, window.location.origin).searchParams.get('id') : 0;

    let args = {resourceid: assessmentId, userid: reviewerId, modulename: "workshop", cmid: cmid};
    let studentData = getStudentData('tiny_cursive_get_workshop_submission', args);

    let target = document.querySelector('div[role="main"]');
    setStudentView(studentData, hasApiKey, assessmentId, scoreSetting, target, "", "workshopassessment");
};

/**
 * Retrieves student data by making an AJAX call to a Moodle web service.
 *
 * @param {string} methodname - The name of the web service method to call
 * @param {Object} arg - The arguments to pass to the web service method
 * @returns {Promise} A promise that resolves with the student data from the web service
 */
function getStudentData(methodname, arg) {
    const request = {
        methodname: methodname,
        args: arg
    };
    return call([request])[0];
}

/**
 * Sets up the student view by processing student data and creating appropriate UI elements.
 *
 * @param {Promise} data - Promise that resolves with student data from the web service
 * @param {boolean} hasApiKey - Whether the API key is available for analytics features
 * @param {string|number} userid - The ID of the user/student
 * @param {string} scoreSetting - The scoring configuration setting
 * @param {HTMLElement} target - The DOM element where the view should be attached
 * @param {string} questionid - Optional question ID for quiz contexts (default: "")
 * @param {string} module - The module type ("assign", "quiz", "forum", etc.) (default: "")
 */
function setStudentView(data, hasApiKey, userid, scoreSetting, target, questionid = "", module = "") {
    data.done(function(studentData) {
        let data = JSON.parse(studentData);
        let analytics = data?.res ?? data.data;

        if (!analytics[0] && !analytics.filename) {
            return;
        }

        let container = document.createElement('div');
        if (module === "assign") {
            container.className = 'mt-2';
        } else if (module === "lesson") {
            container.className = 'ms-2 text-center';
        } else if (module === "workshop" || module === "workshopassessment") {
            container.className = 'box me-1 inline';
        } else if (module === "diary") {
            container.className = 'mt-2 mb-2';
        } else {
            container.className = 'mt-2 text-center';
        }

        if (!hasApiKey) {
            container.appendChild(replayButton(userid + questionid));
        } else {
            container.appendChild(analyticButton(analytics.effort_ratio, userid, questionid));
        }

        $('div[role="main"] .assessment-full').addClass('mt-3');
        $(container).find('#analytics' + userid).css({'vertical-align': 'middle'});
        $(container).find('#analytics' + userid + ' .tiny_cursive-analytics-left').css('padding', '4px 14px');
        $(container).find('#analytics' + userid + ' .tiny_cursive-replay-left').css('padding', '4px 14px');

        if (module === "forum") {
            target.after(container);
        } else if (module === "workshop") {
            $(target).find('.submission-full').after(container);
        } else if (module === "workshopassessment") {
            $(container).find('#analytics' + userid).css({'vertical-align': 'middle', 'margin-bottom': '1rem'});
            $(target).find('.assessment-full').after(container);
        } else if (module === "diary") {
            // Insert the indicator as a sibling right below the entry heading (h5).
            target.after(container);
        } else if (module === "assign" && target.nextElementSibling) {
            // Put the pill in the data cell, not the row header (header text names every cell in its row).
            target.nextElementSibling.appendChild(container);
        } else {
            target.appendChild(container);
        }

        initEvents(analytics, hasApiKey, userid, scoreSetting, questionid);
    });
    data.fail(function(error) {
        window.console.error('failed to get student data:', error);
    });
}

/**
 * Initializes analytics events and creates the modal interface for student data visualization.
 *
 * @param {Object} data - The student analytics data containing file information, scores, and timestamps
 * @param {boolean} hasApiKey - Whether the API key is available for analytics features
 * @param {string|number} userid - The ID of the user/student
 * @param {string} scoreSetting - The scoring configuration setting
 * @param {string} questionid - Optional question ID for quiz contexts (default: "")
 */
function initEvents(data, hasApiKey, userid, scoreSetting, questionid = "") {
    let events = new AnalyticEvents();

    var context = {
        tabledata: data,
        formattime: events.formatedTime(data),
        page: scoreSetting,
        userid: userid,
        quizid: questionid,
        apikey: hasApiKey
    };

    let authIcon = events.authorshipStatus('default', data.first_file, data.score, scoreSetting);
    events.createModal(userid, context, questionid, replayInstances, authIcon);
    events.analytics(userid, templates, context, questionid, replayInstances, authIcon);
    events.checkDiff(userid, data.file_id, questionid, replayInstances, data.filename);
    events.replyWriting(userid, data.filename, questionid, replayInstances);
}

/**
 * Extracts the question ID from a quiz question flag post data element.
 *
 * @param {HTMLElement} question - The question flag post data element containing the question parameters
 * @returns {string|null} The question ID (qid) extracted from the URL parameters, or null if not found
 */
function getQuizQuestionId(question) {
    let inputdata = question.value;
    let queryparams = new URLSearchParams(inputdata);
    return queryparams.get('qid');
}

/**
 * Extracts the user ID from a forum post element.
 *
 * @param {HTMLElement} post - The forum post element containing user information
 * @returns {string|null} The user ID extracted from the header link URL parameters, or null if not found
 */
function getForumPostUserId(post) {
    const authorLink = post.querySelector(
        '[data-region="author-name"][href], .author-name[href], .header a[href*="/user/"]',
    );
    if (!authorLink?.href) {
        return null;
    }

    return new URL(authorLink.href, window.location.origin).searchParams.get('id');
}
