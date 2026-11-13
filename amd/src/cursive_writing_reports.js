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
 * @module     tiny_cursive/cursive_writing_reports
 * @category   TinyMCE Editor
 * @copyright  CTI <info@cursivetechnology.com>
 * @author     Brain Station 23 <sales@brainstation-23.com>
 */
import $ from "jquery";
import AJAX from "core/ajax";
import * as str from "core/str";
import templates from "core/templates";
import Replay from "tiny_cursive/replay";
import analyticButton from "tiny_cursive/analytic_button";
import AnalyticEvents from "tiny_cursive/analytic_events";
import Events from "core/modal_events";
import Alert from "core/modal";
import Modal from "core/modal_save_cancel";
import DashboardChart from "tiny_cursive/dashboard_chart";
import replayButton from 'tiny_cursive/replay_button';

export const init = (page, hasApiKey, csvOption) => {
    const replayInstances = {};
    // eslint-disable-next-line
    window.video_playback = function(mid, filepath) {
        if (filepath !== '') {
            const replay = new Replay(
                'content' + mid,
                filepath,
                10,
                false,
                'player_' + mid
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

    str
        .get_strings([
            {key: "field_require", component: "tiny_cursive"},
        ])
        .done(function() {
            getusers(page);
        });

    let myEvents = new AnalyticEvents();
    (async function() {
        try {
            let scoreSetting = await str.get_string('confidence_threshold', 'tiny_cursive');
            const unavailableText = await str.get_string('analytics_unavailable', 'tiny_cursive');
            analyticsEvents(scoreSetting, hasApiKey, parseInt(csvOption), unavailableText);
        } catch (error) {
            window.console.error('Error fetching string:', error);
        }
    })();

    /**
     * Handles the analytics events for each modal on the page.
     *
     * This function iterates over each element with the class `analytic-modal`,
     * retrieves necessary data attributes, and makes an AJAX call to get writing
     * statistics. Once the data is retrieved, it processes and displays it within
     * the modal.
     *
     * @param {Object} scoreSetting - Configuration settings related to scoring.
     * @param {boolean} hasApiKey - api key status
     * @param {boolean} csvOption - csv option status
     * @param {string} unavailableText - Translated text shown in a row when its analytics call fails
     */
    function analyticsEvents(scoreSetting, hasApiKey, csvOption, unavailableText) {

        $(".analytic-modal").each(function() {
            var mid = $(this).data("id");
            var filepath = $(this).data("filepath");
            let context = {};
            context.userid = mid;
            let cmid = $(this).data("cmid");

            AJAX.call([{
                methodname: 'tiny_cursive_get_writing_statistics',
                args: {
                    cmid: cmid,
                    fileid: mid,
                },
            }])[0].done(response => {
                let data = JSON.parse(response.data);

                // Show replay button if no API key, otherwise show analytics button
                if (!hasApiKey) {
                    $(this).html(replayButton(mid));
                } else {
                    $(this).html(analyticButton(data.effort_ratio, $(this).data('id')));
                }

                context.formattime = myEvents.formatedTime(data);
                context.tabledata = data;
                context.apikey = hasApiKey;

                // Perform actions that require context.tabledata
                let authIcon = myEvents.authorshipStatus(data.user_agent, data.first_file, data.score, scoreSetting);
                myEvents.createModal(mid, context, '', replayInstances, authIcon);
                myEvents.analytics(mid, templates, context, '', replayInstances, authIcon);
                myEvents.checkDiff(mid, mid, '', replayInstances, filepath);
                myEvents.replyWriting(mid, filepath, '', replayInstances);

            }).fail(error => {
                window.console.error(error);
                $(this).html($('<span>').addClass('text-danger').attr('role', 'status').text(unavailableText));
            });

        });

        // PDF uploads: one control per student and activity, fed by the per-student payload the
        // grading pages use (keystroke analytics if any, plus the attestations read from the PDFs).
        $(".analytic-modal-upload").each(function() {
            const mid = $(this).data("id");
            const cmid = $(this).data("cmid");
            const userid = $(this).data("userid");
            const context = {userid: mid, apikey: hasApiKey};

            AJAX.call([{
                methodname: 'tiny_cursive_user_list_submission_stats',
                args: {id: userid, modulename: 'assign', cmid: cmid},
            }])[0].done(response => {
                const data = JSON.parse(response).res || {};
                const filepath = data.filename || '';

                if (!hasApiKey) {
                    $(this).html(replayButton(mid));
                } else {
                    $(this).html(analyticButton(data.effort_ratio, mid));
                }

                context.formattime = myEvents.formatedTime(data);
                context.tabledata = data;

                const authIcon = myEvents.authorshipStatus(data.user_agent, data.first_file, data.score, scoreSetting);
                myEvents.createModal(mid, context, '', replayInstances, authIcon);
                myEvents.analytics(mid, templates, context, '', replayInstances, authIcon);
                myEvents.checkDiff(mid, data.file_id, '', replayInstances, filepath);
                myEvents.replyWriting(mid, filepath, '', replayInstances);
            }).fail(error => {
                window.console.error(error);
                $(this).html($('<span>').addClass('text-danger').attr('role', 'status').text(unavailableText));
            });
        });

        $('.download-btn').on('click', async function(e) {
            e.preventDefault();

            const link1 = $(this).data('href');
            const link2 = $(this).data('link');

            let optionModal = Modal;
            let select = document.createElement('select');
            select.id = "download-type";
            select.classList.add('form-control', 'inputUrl');

            const [title, selectLabel, okText] = await str.get_strings([
                {key: 'download', component: 'tiny_cursive'},
                {key: 'download_type', component: 'tiny_cursive'},
                {key: 'ok', component: 'core'},
            ]);
            let modalTitle = title;
            // The format select announces a label (3.3.2).
            const label = document.createElement('label');
            label.setAttribute('for', select.id);
            label.className = 'form-label';
            label.textContent = selectLabel;
            let body = $('<div>').append(label).append(select);

            // Add CSV option
            if (csvOption) {
                try {
                    const text = await str.get_string('payloadjson', 'tiny_cursive');
                    let option = document.createElement('option');
                    option.text = text;
                    option.value = 0;
                    select.appendChild(option);
                } catch (error) {
                    window.console.error(error);
                }
            }

            // Add API key option
            if (hasApiKey) {
                try {
                    const text = await str.get_string('analyticspdf', 'tiny_cursive');
                    let option2 = document.createElement('option');
                    option2.text = text;
                    option2.value = 1;
                    select.appendChild(option2);
                } catch (error) {
                    window.console.error(error);
                }
            }

            // If no options available
            if (!hasApiKey && !csvOption) {
                try {
                    const noOptionText = await str.get_string('no_option', 'tiny_cursive');
                    const messageText = await str.get_string('message_title', 'tiny_cursive');
                    modalTitle = messageText;
                    optionModal = Alert;
                    body = noOptionText;
                } catch (error) {
                    window.console.error(error);
                }
            }

            optionModal.create({
                title: modalTitle,
                body: body,
                removeOnClose: true,
                // The modal takes a map of button action to label; the array form was silently ignored.
                buttons: {save: okText},
                show: true,
            }).then(modal => {
                if (optionModal !== Alert) {
                    modal.getRoot().on(Events.save, function() {
                        const data = document.getElementById('download-type');
                        if (!data) {
                            return;
                        }
                        if (parseInt(data.value)) {
                            window.location.href = link2;
                        } else {
                            window.location.href = link1;
                        }
                    });
                }
                return modal;
            }).catch(error => {
                window.console.error('failed to open modal', error);
            });
        });

        // For Writing Statistics Page.

        if (document.body.id === 'page-cws') {

            const chartTitle = document.getElementById('CursiveChartTitle');
            const chartDesc = document.getElementById('CursiveChartDescription');

            var dataType = $('#CursiveChartTypeSelect').val();
            var chartType = "line";
            var subType = $('#CursiveMetricSelect').val() ?? "";
            var dataset = $('#CursiveChartTypeSelect').data('chart');

            if (hasApiKey) {
                generateProgressChart(dataType, chartType, subType, dataset, false);
                $('#CursiveChartTypeSelect').on('change', function() {
                    chartTitle.textContent = $(this).find(':selected').text();
                    document.getElementById('CursiveMetricSelect').dispatchEvent(new Event('change'));
                    if (this.dataType !== 'progress') {
                        chartDesc.textContent = $(this).find(':selected').data('track');
                    }

                    dataType = $(this).val();
                    chartType = dataType === 'effort' ? 'bar' : 'line';
                    generateProgressChart(dataType, chartType, subType, dataset, false);

                });
                $('#CursiveMetricSelect').on('change', function() {
                    subType = $(this).val();
                    let description = $(this).find(':selected').data('track');
                    chartDesc.textContent = description;
                    generateProgressChart(dataType, chartType, subType, dataset, false);
                });

                document.getElementById('CursiveChartTypeSelect').dispatchEvent(new Event('change'));
                document.getElementById('CursiveMetricSelect').dispatchEvent(new Event('change'));
            } else {
                generateProgressChart("draw", chartType, subType, [], false);
            }
            $('#expandChart').on('click', function() {
                this.setAttribute('aria-expanded', this.getAttribute('aria-expanded') === 'true' ? 'false' : 'true');
                $('#CursiveChartContainer').toggleClass('cursive-expand-height');
                $('#showtext').toggleClass('d-none');
                $('#hidetext').toggleClass('d-none');
                setTimeout(() => {
                    $('#tiny_cursive-chart-container').toggleClass('cursive-hide-chartcontainer');
                }, 200);
            });

            // Keyboard-reachable equivalent of the chart: a data table built from the same values (1.1.1).
            const tableToggle = document.getElementById('CursiveChartTableToggle');
            const tableWrap = document.getElementById('CursiveChartTable');
            if (tableToggle && tableWrap) {
                str.get_strings([
                    {key: 'chart_table_show', component: 'tiny_cursive'},
                    {key: 'chart_table_hide', component: 'tiny_cursive'},
                ]).then(([showText, hideText]) => {
                    tableToggle.addEventListener('click', () => {
                        const open = tableWrap.hidden;
                        tableWrap.hidden = !open;
                        tableToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                        tableToggle.textContent = open ? hideText : showText;
                    });
                    return true;
                }).catch(error => window.console.error(error));
            }
        }
    }

    /**
     * Handles user selection and populates user and module lists based on course selection.
     *
     * This function sets up an event listener for course name changes and makes AJAX calls
     * to retrieve and populate the user list and module list dropdowns with data specific
     * to the selected course.
     *
     * @param {string} page - The current page identifier used for context in templates
     */
    function getusers(page) {
        $("#id_courseid").on('change', function() {
            var courseid = $(this).val();

            var promise1 = AJAX.call([
                {
                    methodname: "tiny_cursive_get_user_list",
                    args: {
                        courseid: courseid,
                    },
                },
            ]);
            promise1[0].done(function(json) {
                var data = JSON.parse(json);
                var context = {
                    tabledata: data,
                    page: page,
                };
                // eslint-disable-next-line
                templates
                    .render("tiny_cursive/user_list", context)
                    .then(function(html) {
                        // Only the options move into the page's own labelled select (no nested select).
                        var filteredUser = $("#id_userid");
                        filteredUser.html($("<div>").html(html).find("select").html());
                        return true;
                    });
            });

            var promise2 = AJAX.call([
                {
                    methodname: "tiny_cursive_get_module_list",
                    args: {
                        courseid: courseid,
                    },
                },
            ]);
            promise2[0].done(function(json) {
                var data = JSON.parse(json);

                var context = {
                    tabledata: data,
                    page: page,
                };
                // eslint-disable-next-line
                templates
                    .render("tiny_cursive/module_list", context)
                    .then(function(html) {
                        var filteredUser = $("#id_moduleid");
                        filteredUser.html($("<div>").html(html).find("select").html());
                        return true;
                    });
            });
        });
    }

    /**
     * Generates a progress chart based on the specified parameters.
     *
     * This function creates a dashboard chart with different configurations depending on the data type.
     * For 'progress' data type, it shows metric controls and passes the subType parameter.
     * For other data types, it hides metric controls and passes null for subType.
     *
     * @param {string} dataType - The type of data to display in the chart (e.g., 'progress', 'effort')
     * @param {string} chartType - The type of chart to render (e.g., 'line', 'bar')
     * @param {string|null} subType - The metric subtype for progress charts, null for other types
     * @param {Array} dataset - The data to be displayed in the chart
     * @param {boolean} toggle - Whether the chart is being toggled/expanded
     */
    function generateProgressChart(dataType, chartType, subType, dataset, toggle) {

        if (dataType === 'progress') {
            $('#CursiveMetricControls').removeClass('d-none');
            new DashboardChart(dataType, chartType, subType, dataset, toggle);
        } else {
            $('#CursiveMetricControls').addClass('d-none');
            new DashboardChart(dataType, chartType, null, dataset, toggle);
        }
    }

};
