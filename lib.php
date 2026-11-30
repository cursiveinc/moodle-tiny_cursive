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
 * Plugin functions for the tiny_cursive plugin.
 *
 * @package   tiny_cursive
 * @copyright 2024, CTI <info@cursivetechnology.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die(); // phpcs:ignore moodle.Files.MoodleInternal.MoodleInternalNotNeeded

use tiny_cursive\constants;
/**
 * Given an array with a file path, it returns the itemid and the filepath for the defined filearea.
 *
 * @param array $args The path (the part after the filearea and before the filename).
 * @return array The itemid and the filepath inside the $args path, for the defined filearea.
 */
function tiny_cursive_get_path_from_pluginfile(array $args): array {
    // Cursive never has an itemid (the number represents the revision but it's not stored in database).
    array_shift($args);

    // Get the filepath.
    if (empty($args)) {
        $filepath = '/';
    } else {
        $filepath = '/' . implode('/', $args) . '/';
    }

    return [
        'itemid'   => 0,
        'filepath' => $filepath,
    ];
}

/**
 * Serves files from the tiny_cursive plugin's file storage area.
 *
 * This function handles file serving requests for files stored in the tiny_cursive
 * plugin's file area. It retrieves and sends the requested file to the user.
 *
 * @param stdClass $course The course object
 * @param stdClass $cm The course module object
 * @param context $context The context object for file access permissions
 * @param string $filearea The file area identifier within tiny_cursive
 * @param array $args Array of path segments identifying the file
 * @param bool $forcedownload If true, forces file download rather than display
 * @param array $options Additional options for file serving (e.g. caching, filters)
 * @return void|bool Returns false if file not found, void otherwise
 */
function tiny_cursive_pluginfile(
    $course,
    $cm,
    context $context,
    string $filearea,
    array $args,
    bool $forcedownload,
    array $options = []
) {
    global $DB, $USER;

    if ($context->contextlevel != CONTEXT_MODULE && $context->contextlevel != CONTEXT_SYSTEM) {
        return false;
    }

    require_login($course, false, $cm);

    $itemid = (int) array_shift($args);
    $filename = array_pop($args);

    if (!$args) {
        $filepath = '/';
    } else {
        $filepath = '/' . implode('/', $args) . '/';
    }

    // Verify access to the requested file.
    $record = $DB->get_record('tiny_cursive_files', ['id' => $itemid]);
    if (!$record || ((int)$USER->id !== (int)$record->userid && !has_capability('tiny/cursive:view', $context))) {
        return false;
    }

    $fs = get_file_storage();

    $file = $fs->get_file($context->id, 'tiny_cursive', $filearea, $itemid, $filepath, $filename);
    if (!$file) {
        return false;
    }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}

/**
 * Extends the course navigation with a link to the Cursive writing report.
 * This function adds a navigation node to access writing reports if the user has appropriate permissions
 * and Cursive is enabled for the course.
 *
 * @param navigation_node $navigation The navigation node to extend
 * @param stdClass $course The course object containing the course details
 * @return void
 * @throws moodle_exception If there is an error creating the navigation node
 */
function tiny_cursive_extend_navigation_course(\navigation_node $navigation, \stdClass $course) {
    global $CFG;
    require_once(__DIR__ . "/locallib.php");

    $cursive = tiny_cursive_status($course->id);

    $url = new moodle_url(
        $CFG->wwwroot . '/lib/editor/tiny/plugins/cursive/tiny_cursive_report.php',
        ['courseid' => $course->id]
    );

    if ($cursive) {
        $context = context_course::instance($course->id);
        $hascap  = has_capability('tiny/cursive:view', $context);
        if ($hascap) {
            $navigation->add(
                get_string('wractivityreport', 'tiny_cursive'),
                $url,
                navigation_node::TYPE_SETTING,
                null,
                null,
                new pix_icon('i/report', '')
            );
        }
    }
}

/**
 * Modifies the global navigation by removing the home node.
 * This function is called when building the global navigation menu and ensures
 * the home node is not displayed.
 *
 * @param global_navigation $navigation The global navigation instance to modify
 * @return void
 */
function tiny_cursive_extend_navigation(global_navigation $navigation) {
    if ($home = $navigation->find('home', global_navigation::TYPE_SETTING)) {
        $home->remove();
    }
}

/**
 * Callback to add Cursive settings to a course module form.
 *
 * This function adds a Cursive configuration section to supported module forms,
 * allowing users to enable/disable Cursive functionality for that specific module instance.
 *
 * @param moodleform $formwrapper The form wrapper containing the module form
 * @param MoodleQuickForm $mform The actual form object to add elements to
 * @return void
 */
function tiny_cursive_coursemodule_standard_elements($formwrapper, $mform) {
    global $PAGE;

    $cursive   = tiny_cursive_status($formwrapper->get_current()->course);
    $plugins   = core_component::get_plugin_list('local');

    if (!$cursive) {
        return;
    }
    if (!isset($plugins['cursive_oublog']) && $PAGE->bodyid === "page-mod-oublog-mod") {
        return;
    }

    $module    = $formwrapper->get_current()->modulename;
    $courseid  = $formwrapper->get_current()->course;
    $instance  = $formwrapper->get_current()->coursemodule;
    $key       = "CUR$courseid$instance";
    $stdkey    = "STD$courseid$instance";
    $state     = get_config('tiny_cursive', $key);
    $stdstate  = get_config('tiny_cursive', $stdkey);

    if ($state === "1" || $state === false) {
        $state = true;
    }
    // Constants::NAMES is cursive supported plugin list defined in tiny_cursive\constant class.
    if (in_array($module, constants::NAMES)) {
        $mform->addElement('header', 'cursiveheader', 'Cursive', 'local_callbacks');
        $options = [
            0 => get_string('disabled', 'tiny_cursive'),
            1 => get_string('enabled', 'tiny_cursive'),
        ];
        $mform->addElement('select', 'cursive', get_string('cursive_status', 'tiny_cursive'), $options);
        $mform->setType('cursive', PARAM_INT);
        $mform->setdefault('cursive', $state);

        $mform->addElement('select', 'student_view', get_string('std_view', 'tiny_cursive'), $options);
        $mform->setType('student_view', PARAM_INT);
        $mform->setdefault('student_view', $stdstate);

        if ($state) {
            $pasteoptions = [
            'allow'       => get_string('paste_allow', 'tiny_cursive'),
            'block'       => get_string('paste_block', 'tiny_cursive'),
            'cite_source' => get_string('paste_cite_source', 'tiny_cursive'),
            ];

            $pastekey     = "PASTE{$courseid}_{$instance}";
            $pastesetting = get_config('tiny_cursive', $pastekey);

            if (!$pastesetting) {
                $pastesetting = 'allow';
            }

            $mform->addElement(
                'select',
                'paste_setting',
                get_string('paste_setting', 'tiny_cursive'),
                $pasteoptions
            );

            $mform->setType('paste_setting', PARAM_TEXT);
            $mform->setDefault('paste_setting', $pastesetting);
            $mform->addHelpButton('paste_setting', 'paste_setting', 'tiny_cursive');
        }
    }
}

/**
 * Handles post-actions for course module editing, specifically for Cursive settings.
 *
 * This function is called after a course module form is submitted. It saves the Cursive
 * state configuration for supported modules.
 *
 * @param stdClass $formdata The form data containing module settings
 * @param stdClass $course The course object
 * @return stdClass The modified form data
 */
function tiny_cursive_coursemodule_edit_post_actions($formdata, $course) {
    global $PAGE;

    $plugins   = core_component::get_plugin_list('local');
    $cursive = tiny_cursive_status($course->id);

    if (!$cursive) {
        return $formdata;
    }
    if (!isset($plugins['cursive_oublog']) && $PAGE->bodyid === "page-mod-oublog-mod") {
        return $formdata;
    }

    // Constants::NAMES is cursive supported plugin list defined in tiny_cursive\constant class.
    if (in_array($formdata->modulename, constants::NAMES)) {
        $state    = $formdata->cursive;
        $courseid = $course->id;
        $instance = $formdata->coursemodule;
        $key      = "CUR$courseid$instance";
        set_config($key, $state, 'tiny_cursive');

        if (!empty($formdata->paste_setting) && $state == 1) {
            $pastekey = "PASTE{$courseid}_{$instance}";
            set_config($pastekey, $formdata->paste_setting, 'tiny_cursive');
        }
        if ($state == 1) {
            $stdkey = "STD{$courseid}{$instance}";
            set_config($stdkey, $formdata->student_view, 'tiny_cursive');
        }
    }

    return $formdata;
}

/**
 * Add a node to the myprofile navigation tree for writing reports.
 *
 * @param \core_user\output\myprofile\tree $tree Navigation tree to add node to
 * @param stdClass $user The user object
 * @param stdClass $course The course object
 * @return void
 * @throws coding_exception
 * @throws moodle_exception
 */
function tiny_cursive_myprofile_navigation(core_user\output\myprofile\tree $tree, $user, $course) {
    global $USER;
    if (empty($course)) {
        $course = get_fast_modinfo(SITEID)->get_course();
    }

    if (isguestuser() || !isloggedin()) {
        return;
    }

    if (\core\session\manager::is_loggedinas() || $USER->id != $user->id) {
        return;
    }

    if (get_config('tiny_cursive', 'disabled')) {
        return;
    }

    $url  = new moodle_url(
        '/lib/editor/tiny/plugins/cursive/my_writing_report.php',
        ['id' => $user->id, 'course' => isset($course->id) ? $course->id : "", 'mode' => 'cursive']
    );
    $node = new core_user\output\myprofile\node(
        'reports',
        'cursive',
        get_string('student_writing_statics', 'tiny_cursive'),
        null,
        $url
    );
    $tree->add_node($node);
}

/**
 * Validate and return the configured Cursive upload base URL.
 *
 * Requires an explicit https:// URL with a valid host. Plain http:// URLs are
 * only permitted when Moodle developer debugging ($CFG->debugdeveloper) is enabled.
 *
 * @return string|null Normalized base URL without trailing slash, or null if invalid/unset.
 */
function tiny_cursive_get_upload_server_url(): ?string {
    global $CFG;

    $server = rtrim(trim((string) get_config('tiny_cursive', 'python_server')), '/');
    if ($server === '' || filter_var($server, FILTER_VALIDATE_URL) === false) {
        return null;
    }

    $parts = parse_url($server);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return null;
    }

    $scheme = strtolower($parts['scheme']);
    $allowhttp = !empty($CFG->debugdeveloper);
    if ($scheme !== 'https' && !($allowhttp && $scheme === 'http')) {
        return null;
    }

    return $server;
}

/**
 * Uploads a file record using multipart form data
 *
 * @param stdClass $filerecord The file record object containing metadata
 * @param string $filenamewithfullpath Full path to the file to upload
 * @param string $wstoken Web service token for authentication
 * @param string $answertext Original submission text
 * @return string One of: success, transient_failure, permanent_failure
 * @throws dml_exception
 */
function tiny_cursive_upload_multipart_record($filerecord, $filenamewithfullpath, $wstoken, $answertext) {
    global $CFG;
    require_once($CFG->dirroot . '/lib/filelib.php');

    $moodleurl = get_config('tiny_cursive', 'host_url');
    $tempfilepath = null;

    try {
        $server = tiny_cursive_get_upload_server_url();
        if ($server === null) {
            mtrace(
                "[tiny_cursive] Upload skipped for record {$filerecord->id}: " .
                'python_server must be configured as an https:// URL.'
            );
            return 'transient_failure';
        }

        $token      = get_config('tiny_cursive', 'secretkey');
        $remoteurl  = $server . '/upload_file';

        $tempfilepath = make_temp_directory('tiny_cursive') . '/' . uniqid('upload_', true);

        // Guard against empty/null content to prevent json_decode() deprecation warnings in PHP 8.1+.
        if (empty($filerecord->content)) {
            echo "Skipping. Empty content in file record: " . $filerecord->id . "\n";
            return false;
        }

        $jsoncontent = json_decode($filerecord->content, true);

        // A payload that cannot be decoded will never succeed, so treat it as permanent.
        if (json_last_error() !== JSON_ERROR_NONE) {
            mtrace("[tiny_cursive] Upload permanent failure for record {$filerecord->id}: invalid JSON payload.");
            return 'permanent_failure';
        }

        file_put_contents($tempfilepath, json_encode($jsoncontent));
        $filetosend = new CURLFILE($tempfilepath, 'application/json', 'uploaded.json');

        // Ensure the temporary file does not exceed the size limit.
        if (filesize($tempfilepath) > 16 * 1024 * 1024) {
            mtrace("[tiny_cursive] Upload permanent failure for record {$filerecord->id}: payload exceeds 16MB.");
            return 'permanent_failure';
        }

        $curl     = new curl();
        $postdata = [
            'file' => $filetosend,
            'resource_id' => $filerecord->id,
            'person_id' => $filerecord->userid,
            'ws_token' => $wstoken,
            'originalsubmission' => $answertext,
            'user_agent' => true,
        ];

        $headers = [
            'Authorization: Bearer ' . $token,
            'X-Moodle-Url: ' . $moodleurl,
            'Content-Type: multipart/form-data',
        ];

        $result = $curl->post($remoteurl, $postdata, [
            'CURLOPT_HTTPHEADER' => $headers,
            'CURLOPT_RETURNTRANSFER' => true,
        ]);

        $httpcode = (int) ($curl->get_info()['http_code'] ?? 0);

        // A transport-level failure may recover on a later run.
        if ($result === false) {
            mtrace("[tiny_cursive] Upload transient failure for record {$filerecord->id}: cURL error {$curl->error}.");
            return 'transient_failure';
        }

        if ($httpcode >= 200 && $httpcode < 300) {
            mtrace("[tiny_cursive] Upload success for record {$filerecord->id} (HTTP {$httpcode}).");
            return 'success';
        }

        // Rate limiting and server errors are worth retrying later.
        if ($httpcode === 429 || $httpcode >= 500 || $httpcode === 0) {
            mtrace("[tiny_cursive] Upload transient failure for record {$filerecord->id} (HTTP {$httpcode}).");
            return 'transient_failure';
        }

        // Other 4xx responses indicate the request itself is bad and will not recover.
        if ($httpcode >= 400) {
            mtrace("[tiny_cursive] Upload permanent failure for record {$filerecord->id} (HTTP {$httpcode}).");
            return 'permanent_failure';
        }

        mtrace("[tiny_cursive] Upload transient failure for record {$filerecord->id}: unexpected HTTP {$httpcode}.");
        return 'transient_failure';
    } catch (moodle_exception $e) {
        mtrace("[tiny_cursive] Upload permanent failure for record {$filerecord->id}: {$e->getMessage()}");
        return 'permanent_failure';
    } finally {
        if ($tempfilepath !== null && file_exists($tempfilepath)) {
            unlink($tempfilepath);
        }
    }
}

/**
 * Creates a URL for a file in the tiny_cursive file area
 *
 * @param \context $context The context object
 * @param stdClass $user The user object containing fileid
 * @return string|false Returns the download URL for the file, or false if no file found
 * @throws coding_exception
 */
function tiny_cursive_file_urlcreate($context, $user) {
    $fs    = get_file_storage();
    $files = $fs->get_area_files($context->id, 'tiny_cursive', 'attachment', $user->fileid, 'sortorder', false);

    foreach ($files as $file) {
        if ($file->get_filename() != '.') {
            $fileurl = moodle_url::make_pluginfile_url(
                $file->get_contextid(),
                $file->get_component(),
                $file->get_filearea(),
                $file->get_itemid(),
                $file->get_filepath(),
                $file->get_filename(),
                true
            );
            // Display the image.
            $downloadurl = $fileurl->get_port() ?
                $fileurl->get_scheme() . '://' . $fileurl->get_host() . ':' . $fileurl->get_port() . $fileurl->get_path() :
                $fileurl->get_scheme() . '://' . $fileurl->get_host() . $fileurl->get_path();
            return $downloadurl;
        }
    }
    return false;
}

/**
 * Get the status of tiny_cursive for a specific course
 *
 * @param int $courseid The ID of the course to check
 * @return bool Returns true if tiny_cursive is enabled for the course, false otherwise
 * @throws dml_exception
 */
function tiny_cursive_status($courseid = 0) {
    if (empty($courseid) || $courseid == SITEID || get_config('tiny_cursive', 'disabled')) {
        return false;
    }
    return !empty(get_config('tiny_cursive', "cursive-$courseid"));
}

/**
 * Verifies a token by sending it to a remote server for approval.
 * This function retrieves the secret key and Moodle URL, then sends them to the remote
 * verification server for authentication. It uses Moodle's curl library to make the request.
 *
 * @return string The response from the remote verification server, empty string if no token configured
 * @throws moodle_exception If token verification fails or there is a curl error
 */
function cursive_approve_token() {
    global $CFG;
    require_once("$CFG->libdir/filelib.php");

    try {
        // Use Moodle's cURL library.
        $token     = trim((string) get_config('tiny_cursive', 'secretkey'));
        $server    = rtrim(trim((string) get_config('tiny_cursive', 'python_server')), '/');
        $moodleurl = $CFG->wwwroot;

        if ($token === '' || $server === '') {
            return "";
        }

        $remoteurl = $server . '/verify-token';
        $curl    = new curl();
        $options = [
            'CURLOPT_RETURNTRANSFER' => true,
            'CURLOPT_CONNECTTIMEOUT' => 3,
            'CURLOPT_TIMEOUT' => 5,
            'CURLOPT_HTTPHEADER' => [
                'Authorization: Bearer ' . $token,
                'X-Moodle-Url: ' . $moodleurl,
                'Content-Type: multipart/form-data',
                'Accept: application/json',
            ],
        ];

        // Prepare POST fields.
        $postfields = [
            'token' => $token,
            'moodle_url' => $moodleurl,
        ];

        $result = $curl->post($remoteurl, $postfields, $options);

        if ($result === false || $curl->get_errno()) {
            throw new moodle_exception('curlerror', 'tiny_cursive', '', null, $curl->error);
        }

        $httpcode = (int) ($curl->get_info()['http_code'] ?? 0);
        if ($httpcode < 200 || $httpcode >= 300) {
            throw new moodle_exception('curlerror', 'tiny_cursive', '', null, "HTTP {$httpcode}");
        }
    } catch (moodle_exception $e) {
        // Log the exception.
        debugging("Error in cursive_approve_token_func: " . $e->getMessage());

        // Return a Moodle exception.
        throw new moodle_exception('errorverifyingtoken', 'tiny_cursive', '', null, $e->getMessage());
    }

    return $result;
}

/**
 * Register user preferences owned by tiny_cursive so they can be saved via AJAX.
 *
 * Whitelisting the preference here is what allows the analytics guidance toggle
 * to persist through core's set_user_preferences web service without a bespoke
 * write endpoint. The permission callback restricts writes to the owning user.
 *
 * @return array Preference definitions keyed by preference name.
 */
function tiny_cursive_user_preferences() {
    return [
        'tiny_cursive_showguidance' => [
            'type' => PARAM_BOOL,
            'null' => NULL_NOT_ALLOWED,
            'default' => 0,
            'permissioncallback' => [core_user::class, 'is_current_user'],
        ],
        // Cache of the acknowledged notice version. The table is the source of truth and
        // this is only ever written server-side, so no user may set it through the API.
        \tiny_cursive\notice::PREFERENCE => [
            'type' => PARAM_INT,
            'null' => NULL_NOT_ALLOWED,
            'default' => 0,
            'permissioncallback' => fn(): bool => false,
        ],
    ];
}
