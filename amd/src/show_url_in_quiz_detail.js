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
 * @module     tiny_cursive/show_url_in_quiz_detail
 * @category TinyMCE Editor
 * @copyright  CTI <info@cursivetechnology.com>
 * @author kuldeep singh <mca.kuldeep.sekhon@gmail.com>
 */

define(["jquery", "core/ajax", "core/str", "core/templates", "./replay", "./analytic_button", "./analytic_events",
    "./replay_button"], function(
    $,
    AJAX,
    str,
    templates,
    Replay,
    analyticButton,
    AnalyticEvents,
    replayButton
) {
    const replayInstances = {};
    // eslint-disable-next-line
    window.video_playback = function (mid, filepath, questionid) {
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

    var usersTable = {

        init: function(scoreSetting, showcomment, hasApiKey) {
            str
                .get_strings([
                    {key: "field_require", component: "tiny_cursive"},
                ])
                .done(function() {
                    usersTable.appendSubmissionDetail(scoreSetting, hasApiKey);
                });
        },
        appendSubmissionDetail: function(scoreSetting, hasApiKey) {
            let subUrl = window.location.href;
            let parm = new URL(subUrl);
            let attemptId = parm.searchParams.get('attempt');
            let cmid = M.cfg.contextInstanceId;
            var userid = '';
            var tableRow = $('table.quizreviewsummary tbody tr');
            tableRow.each(function() {
                var href = $(this).find('a[href*="/user/view.php"]').attr('href');
                if (href) {
                    var id = href.match(/id=(\d+)/);
                    if (id) {
                        userid = id[1];
                    }
                }
            });

            if (!userid) {
                return;
            }

            $('#page-mod-quiz-review .que').each(function() {
                const que = $(this);
                // The div id is question-{usage}-{slot} for everyone. The "Edit question" link that names the
                // question is only there for people who may edit it, so the server looks it up from the slot.
                const slot = (this.id.match(/^question-\d+-(\d+)$/) || [])[1];
                if (!slot) {
                    return;
                }

                let args = {id: attemptId, modulename: "quiz", "cmid": cmid, "questionid": 0, "userid": userid, "slot": slot};
                let methodname = 'tiny_cursive_get_comment_link';
                let com = AJAX.call([{methodname, args}]);
                com[0].done(function(json) {
                    var data = JSON.parse(json);

                    if (data.data.filename) {

                        const questionid = data.data.questionid;
                        var filepath = '';
                        if (data.data.filename) {
                            filepath = data.data.filename;
                        }
                        let analyticButtonDiv = document.createElement('div');
                        analyticButtonDiv.classList.add('text-center', 'mt-2');

                        if (!hasApiKey) {
                            $(analyticButtonDiv).html(replayButton(userid + questionid));
                        } else {
                            analyticButtonDiv.append(analyticButton(data.data.effort_ratio, userid, questionid));
                        }

                        // The question's info column, so a reader of the question text never meets a control mid-sentence.
                        (que.find('.info').length ? que.find('.info') : que.find('.qtext')).append(analyticButtonDiv);

                        let myEvents = new AnalyticEvents();
                        var context = {
                            tabledata: data.data,
                            formattime: myEvents.formatedTime(data.data),
                            page: scoreSetting,
                            userid: userid,
                            quizid: questionid,
                            apikey: hasApiKey
                        };

                        let authIcon = myEvents.authorshipStatus(data.data?.user_agent,
                            data.data.first_file, data.data.score, scoreSetting);
                        myEvents.createModal(userid, context, questionid, replayInstances, authIcon);
                        myEvents.analytics(userid, templates, context, questionid, replayInstances, authIcon);
                        myEvents.checkDiff(userid, data.data.file_id, questionid, replayInstances, filepath);
                        myEvents.replyWriting(userid, filepath, questionid, replayInstances);

                    }
                }).fail(error => window.console.error(error));
            });
        },
    };
    return usersTable;
});
