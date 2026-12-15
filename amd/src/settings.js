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
 * @module     tiny_cursive/settings
 * @category TinyMCE Editor
 * @copyright  CTI <info@cursivetechnology.com>
 * @author kuldeep singh <mca.kuldeep.sekhon@gmail.com>
 */

define(["jquery"], function($) {
    var usersTable = {
        init: function(userRole) {
            usersTable.getToken(userRole);
        },
        getToken: function(userRole) {
            if ($('#page-mod-forum-discuss').find('article').length === 0) {
                return;
            }
            var replyButton = $('a[data-region="post-action"][href*="/post.php?reply="]');
            if (replyButton.length > 0) {
                replyButton.on('click', function(event) {
                    var isTeacher = (userRole === 'teacher_admin');
                    if (!isTeacher) {
                        event.preventDefault();
                        var url = $(this).attr('href');

                        var urlParts = url.split('#');
                        var baseUrl = urlParts[0];
                        var hash = urlParts.length > 1 ? '#' + urlParts[1] : '';

                        if (baseUrl.indexOf('setformat=') > -1) {
                            baseUrl = baseUrl.replace(/setformat=\d/, 'setformat=1');
                        } else if (baseUrl.indexOf('?') > -1) {
                            baseUrl += '&setformat=1';
                        } else {
                            baseUrl += '?setformat=1';
                        }
                        var finalUrl = baseUrl + hash;
                        window.location.href = finalUrl;
                    }
                });
            }
        },
    };
    return usersTable;
});