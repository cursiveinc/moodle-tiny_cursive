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

namespace tiny_cursive\local\attestation;

use core\task\manager as taskmanager;
use core_text;
use curl;
use moodle_exception;
use stdClass;
use stored_file;
use tiny_cursive\task\lookup_attestation;

/**
 * Records, looks up and reports the Cursive attestations found in uploaded submission files.
 *
 * One row per (activity, user, file, attestation). Every attestation is confirmed with its
 * verification site in a queued task: a public one through the site's REST route, a secure
 * one through the token-gated verification page the link itself opens (the REST route refuses
 * secure attestations, and the page is the one thing the link's token authorises). Both answer
 * with the signature status and the composition metrics (effort, active writing time, speed,
 * words, authenticated share) that the analytics modal shows. Links are only ever recorded for
 * hosts the administrator trusts, so nothing in a student's PDF can make the site or a grader
 * open an arbitrary address.
 *
 * @package    tiny_cursive
 * @copyright  2026 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manager {
    /** @var string Table holding one row per attestation seen in a submission file. */
    public const TABLE = 'tiny_cursive_attestation';

    /** @var int Waiting for the verification site to be asked. */
    public const STATUS_PENDING = 0;

    /** @var int The verification site confirmed the attestation and its signature. */
    public const STATUS_VERIFIED = 1;

    /** @var int Secure attestation the site would not describe; the link is all there is. */
    public const STATUS_SECURE = 2;

    /** @var int The verification site does not know the attestation. */
    public const STATUS_NOTFOUND = 3;

    /** @var int The lookup could not be completed. */
    public const STATUS_FAILED = 4;

    /** @var int The verification site answered but the attestation's signature did not verify. */
    public const STATUS_INVALID = 5;

    /** @var string[] Language string suffix for each status. */
    public const STATUS_KEYS = [
        self::STATUS_PENDING => 'pending',
        self::STATUS_VERIFIED => 'verified',
        self::STATUS_SECURE => 'secure',
        self::STATUS_NOTFOUND => 'notfound',
        self::STATUS_FAILED => 'failed',
        self::STATUS_INVALID => 'invalid',
    ];

    /** @var string Verification host trusted when the administrator has configured none. */
    public const DEFAULT_HOSTS = 'cursivetechnology.com';

    /** @var string REST route of the WordPress verify plugin, relative to the link's origin. */
    public const LOOKUP_PATH = '/wp-json/cursive/v1/attestation/';

    /** @var string Module whose file submissions are scanned. */
    public const MODULE = 'assign';

    /** @var string[] Metric keys kept in the metadata column, in display order. */
    private const METRIC_KEYS = ['effort_percent', 'active_typing_seconds', 'wpm', 'total_words', 'typed_verified_pct'];

    /**
     * Whether scanning is switched on. An unset setting means on.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        $value = get_config('tiny_cursive', 'attestation_scan');
        return $value === false || $value === '' || (bool) $value;
    }

    /**
     * Hosts whose verification links are recognised, lower-case, without scheme or path.
     *
     * @return string[]
     */
    public static function trusted_hosts(): array {
        $raw = trim((string) get_config('tiny_cursive', 'attestation_hosts'));
        if ($raw === '') {
            $raw = self::DEFAULT_HOSTS;
        }
        $hosts = [];
        foreach (preg_split('/[\s,]+/', core_text::strtolower($raw)) as $host) {
            $host = trim(preg_replace('~^[a-z]+://~', '', $host), " \t./");
            if ($host !== '') {
                $hosts[] = $host;
            }
        }
        return array_values(array_unique($hosts));
    }

    /**
     * Whether a link host is a trusted host or a subdomain of one.
     *
     * @param string|null $host
     * @return bool
     */
    public static function is_trusted_host(?string $host): bool {
        if ($host === null || $host === '') {
            return false;
        }
        $host = core_text::strtolower($host);
        foreach (self::trusted_hosts() as $trusted) {
            if ($host === $trusted || str_ends_with($host, '.' . $trusted)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether a verification URL uses HTTPS on a trusted host (without embedded credentials).
     *
     * @param string|null $url
     * @return bool
     */
    public static function is_trusted_url(?string $url): bool {
        if ($url === null || $url === '') {
            return false;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        if (core_text::strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }
        return self::is_trusted_host($parts['host'] ?? null);
    }

    /**
     * Resolve a redirect Location header against the current URL, allowing only trusted HTTPS targets.
     *
     * @param string $baseurl The URL that returned the redirect response.
     * @param string $location The raw Location header value.
     * @return string|null The resolved trusted HTTPS URL, or null when invalid or untrusted.
     */
    public static function resolve_redirect_url(string $baseurl, string $location): ?string {
        $location = trim($location);
        if ($location === '' || preg_match('/[\x00-\x20\x7f]/', $location)) {
            return null;
        }
        if (str_starts_with($location, '//')) {
            $location = 'https:' . $location;
        }
        if (preg_match('~^[a-z][a-z0-9+.-]*://~i', $location)) {
            return self::is_trusted_url($location) ? $location : null;
        }

        $parts = parse_url($baseurl);
        if (!is_array($parts) || empty($parts['host'])) {
            return null;
        }
        $origin = 'https://' . core_text::strtolower($parts['host'])
            . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
        if (str_starts_with($location, '/')) {
            $resolved = $origin . $location;
        } else {
            $basepath = $parts['path'] ?? '/';
            $dir = rtrim(substr($basepath, 0, (int) strrpos($basepath, '/') + 1), '/');
            $resolved = $origin . ($dir !== '' ? $dir : '') . '/' . $location;
        }
        return self::is_trusted_url($resolved) ? $resolved : null;
    }

    /**
     * Scan the files of a submission and record the attestations they carry.
     *
     * Files that are no longer part of the submission take their attestations with them, so
     * replacing a PDF never leaves a stale link behind. That holds while scanning is switched
     * off too: nothing new is read then, but stale rows still go.
     *
     * @param int $cmid Course module id.
     * @param int $courseid Course id.
     * @param int $submissionid The assign submission id.
     * @param int $userid Owner of the submission.
     * @param string[] $pathnamehashes Pathname hashes of every file now in the submission.
     * @return stdClass[] The rows recorded or refreshed by this scan.
     */
    public static function scan_submission(int $cmid, int $courseid, int $submissionid, int $userid, array $pathnamehashes): array {
        global $CFG;
        require_once($CFG->dirroot . '/lib/editor/tiny/plugins/cursive/lib.php');

        $scan = self::is_enabled() && tiny_cursive_status($courseid);
        $fs = get_file_storage();
        $present = [];
        $recorded = [];
        foreach ($pathnamehashes as $hash) {
            $file = $fs->get_file_by_hash((string) $hash);
            if (!$file || $file->is_directory()) {
                continue;
            }
            $present[] = $file->get_contenthash();
            if (!$scan || !self::looks_like_pdf($file) || $file->get_filesize() > pdf_parser::MAX_PDF_BYTES) {
                continue;
            }
            foreach (pdf_parser::extract($file->get_content()) as $item) {
                if (!self::is_trusted_url($item['verifyurl'])) {
                    $host = $item['host'] ?? '?';
                    debugging("tiny_cursive: ignoring attestation link to untrusted host {$host}", DEBUG_DEVELOPER);
                    continue;
                }
                $recorded[] = self::record($item, (object) [
                    'cmid' => $cmid,
                    'courseid' => $courseid,
                    'resourceid' => $submissionid,
                    'userid' => $userid,
                    'fileid' => $file->get_id(),
                    'contenthash' => $file->get_contenthash(),
                    'filename' => $file->get_filename(),
                ]);
            }
        }
        self::prune($cmid, $userid, $submissionid, $present);
        return $recorded;
    }

    /**
     * Whether a stored file is worth parsing as a PDF.
     *
     * @param stored_file $file
     * @return bool
     */
    public static function looks_like_pdf(stored_file $file): bool {
        if ($file->get_mimetype() === 'application/pdf') {
            return true;
        }
        return core_text::strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION)) === 'pdf';
    }

    /**
     * Insert or refresh the row for one attestation in one file, queueing a lookup for a new one.
     *
     * @param array $item An item from {@see pdf_parser::extract()} with a non-null, trusted verifyurl.
     * @param stdClass $where cmid, courseid, resourceid, userid, fileid, contenthash, filename.
     * @return stdClass The row.
     */
    public static function record(array $item, stdClass $where): stdClass {
        global $DB;

        $now = time();
        $record = $DB->get_record(self::TABLE, [
            'cmid' => $where->cmid,
            'userid' => $where->userid,
            'contenthash' => $where->contenthash,
            'attestationid' => $item['attestationid'],
        ]);

        if ($record) {
            $record->resourceid = $where->resourceid;
            $record->fileid = $where->fileid;
            $record->filename = core_text::substr($where->filename, 0, 255);
            $record->timemodified = $now;
            if (empty($record->kid) && !empty($item['kid'])) {
                $record->kid = $item['kid'];
            }
            $DB->update_record(self::TABLE, $record);
        } else {
            $record = (object) [
                'userid' => $where->userid,
                'courseid' => $where->courseid,
                'cmid' => $where->cmid,
                'modulename' => self::MODULE,
                'resourceid' => $where->resourceid,
                'fileid' => $where->fileid,
                'contenthash' => $where->contenthash,
                'filename' => core_text::substr($where->filename, 0, 255),
                'attestationid' => $item['attestationid'],
                'verifyurl' => core_text::substr($item['verifyurl'], 0, 1333),
                'sharemode' => $item['sharemode'] === pdf_parser::MODE_PUBLIC ? pdf_parser::MODE_PUBLIC : pdf_parser::MODE_SECURE,
                'source' => $item['source'],
                'status' => self::STATUS_PENDING,
                'kid' => $item['kid'] ?? null,
                'doctitle' => null,
                'metadata' => null,
                'timecreated' => $now,
                'timemodified' => $now,
            ];
            $record->id = $DB->insert_record(self::TABLE, $record);
        }

        if ((int) $record->status === self::STATUS_PENDING) {
            self::queue_lookup((int) $record->id);
        }
        return $record;
    }

    /**
     * Queue the verification-site lookup for a row.
     *
     * @param int $id
     */
    public static function queue_lookup(int $id): void {
        $task = new lookup_attestation();
        $task->set_component('tiny_cursive');
        $task->set_custom_data(['id' => $id]);
        taskmanager::queue_adhoc_task($task, true);
    }

    /**
     * Remove the rows of a submission whose file is no longer part of it.
     *
     * @param int $cmid
     * @param int $userid
     * @param int $submissionid
     * @param string[] $presenthashes Content hashes of the files now in the submission.
     */
    public static function prune(int $cmid, int $userid, int $submissionid, array $presenthashes): void {
        global $DB;

        $conditions = ['cmid' => $cmid, 'userid' => $userid, 'resourceid' => $submissionid];
        $rows = $DB->get_records(self::TABLE, $conditions, '', 'id, contenthash');
        $stale = [];
        foreach ($rows as $row) {
            if (!in_array($row->contenthash, $presenthashes, true)) {
                $stale[] = $row->id;
            }
        }
        if ($stale) {
            $DB->delete_records_list(self::TABLE, 'id', $stale);
        }
    }

    /**
     * Attestations recorded for some users in an activity, newest first within each user.
     *
     * @param int $cmid
     * @param int[] $userids
     * @param bool $showshared Whether to include cross-account key sharing details (graders only).
     * @return stdClass[]
     */
    public static function get_for_users(int $cmid, array $userids, bool $showshared = true): array {
        global $DB;

        $userids = array_values(array_unique(array_map('intval', $userids)));
        if (!$userids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['cmid'] = $cmid;
        $order = 'userid ASC, timecreated DESC, id DESC';
        $records = $DB->get_records_select(self::TABLE, "cmid = :cmid AND userid {$insql}", $params, $order);
        return self::annotate_keys($records, $showshared);
    }

    /**
     * Say, for each row that has a signing key, how that key relates to the rest of the table.
     *
     * The attestation id changes with every document; the key fingerprint is what stays with a
     * writer's device. So the useful questions for a grader are whether this student's other
     * uploads were signed by the same key, whether this upload introduces a key the student has not
     * used before, and (when $showshared is true) whether the same key has turned up under another
     * account. Each row gets keystatus (first, same, new or shared), keyuploads (this student's
     * other documents under the same key), otherkeys (the student's other keys) and sharedaccounts
     * (other users with this key, 0 when $showshared is false).
     *
     * @param stdClass[] $records
     * @param bool $showshared Whether to check across other users' accounts (graders only).
     * @return stdClass[] The same rows, annotated.
     */
    public static function annotate_keys(array $records, bool $showshared = true): array {
        global $DB;

        $userids = [];
        $kids = [];
        foreach ($records as $record) {
            $record->keystatus = null;
            $record->keyuploads = 0;
            $record->otherkeys = 0;
            $record->sharedaccounts = 0;
            if (!empty($record->kid)) {
                $userids[(int) $record->userid] = true;
                $kids[$record->kid] = true;
            }
        }
        if (!$kids) {
            return $records;
        }

        // Every keyed upload of the users involved: user => key => documents.
        [$usql, $uparams] = $DB->get_in_or_equal(array_keys($userids), SQL_PARAMS_NAMED, 'u');
        $documents = [];
        $fields = 'id, userid, kid, attestationid';
        $rows = $DB->get_records_select(self::TABLE, "userid {$usql} AND kid IS NOT NULL", $uparams, '', $fields);
        foreach ($rows as $row) {
            $documents[(int) $row->userid][$row->kid][$row->attestationid] = true;
        }

        // Every user who has uploaded something signed by the keys involved (graders only).
        $holders = [];
        if ($showshared) {
            [$ksql, $kparams] = $DB->get_in_or_equal(array_keys($kids), SQL_PARAMS_NAMED, 'k');
            $rows = $DB->get_records_select(self::TABLE, "kid {$ksql}", $kparams, '', 'id, kid, userid');
            foreach ($rows as $row) {
                $holders[$row->kid][(int) $row->userid] = true;
            }
        }

        foreach ($records as $record) {
            if (empty($record->kid)) {
                continue;
            }
            $userid = (int) $record->userid;
            $mine = $documents[$userid] ?? [];
            $samekey = $mine[$record->kid] ?? [];
            unset($samekey[$record->attestationid]);
            $others = $showshared ? ($holders[$record->kid] ?? []) : [];
            unset($others[$userid]);

            $record->keyuploads = count($samekey);
            $record->otherkeys = max(0, count($mine) - 1);
            $record->sharedaccounts = count($others);
            if ($record->sharedaccounts > 0) {
                $record->keystatus = 'shared';
            } else if ($record->keyuploads === 0 && $record->otherkeys > 0) {
                $record->keystatus = 'new';
            } else if ($record->keyuploads > 0) {
                $record->keystatus = 'same';
            } else {
                $record->keystatus = 'first';
            }
        }
        return $records;
    }

    /**
     * A student's signing keys over time, for the writing report.
     *
     * One row per key: when it was first and last seen, how many documents and activities it
     * signed, and (for graders) whether it has turned up under other accounts. Uploads whose key
     * is not known yet are counted separately.
     *
     * @param int $userid
     * @param int|int[] $courseids One course or several; 0 or an empty array for every course.
     * @param bool $showshared Whether to look across other accounts (graders only).
     * @return array Template context: keys, haskeys, distinctkeys, uploads, pending, multiple, summary, pendingnote,
     *         and lastupload (timestamp of the newest upload, 0 when there is none).
     */
    public static function key_history(int $userid, int|array $courseids = 0, bool $showshared = true): array {
        global $DB;

        $where = 'userid = :userid';
        $params = ['userid' => $userid];
        $courseids = array_filter((array) $courseids);
        if ($courseids) {
            [$csql, $cparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'c');
            $where .= " AND courseid {$csql}";
            $params += $cparams;
        }
        $sql = "SELECT kid, COUNT(DISTINCT attestationid) AS uploads, COUNT(DISTINCT cmid) AS activities,
                       MIN(timecreated) AS firstseen, MAX(timecreated) AS lastseen
                  FROM {" . self::TABLE . "}
                 WHERE {$where} AND kid IS NOT NULL
              GROUP BY kid
              ORDER BY firstseen ASC, kid ASC";
        $keys = $DB->get_records_sql($sql, $params);
        $pending = $DB->count_records_select(self::TABLE, "{$where} AND kid IS NULL", $params);
        $lastupload = (int) $DB->get_field_select(self::TABLE, 'MAX(timecreated)', $where, $params);

        $shared = [];
        if ($keys && $showshared) {
            [$ksql, $kparams] = $DB->get_in_or_equal(array_keys($keys), SQL_PARAMS_NAMED, 'k');
            $kparams['owner'] = $userid;
            $shared = $DB->get_records_sql(
                "SELECT kid, COUNT(DISTINCT userid) AS accounts FROM {" . self::TABLE . "}
                  WHERE kid {$ksql} AND userid <> :owner GROUP BY kid",
                $kparams
            );
        }

        $dateformat = get_string('strftimedate', 'langconfig');
        $rows = [];
        $uploads = 0;
        foreach ($keys as $key) {
            $accounts = (int) ($shared[$key->kid]->accounts ?? 0);
            $uploads += (int) $key->uploads;
            $rows[] = [
                'kid' => $key->kid,
                'uploads' => (int) $key->uploads,
                'activities' => (int) $key->activities,
                'firstseen' => userdate((int) $key->firstseen, $dateformat),
                'lastseen' => userdate((int) $key->lastseen, $dateformat),
                'sharedaccounts' => $accounts,
                'sharednote' => $accounts ? get_string('key_history_shared', 'tiny_cursive', $accounts) : null,
            ];
        }
        return [
            'keys' => $rows,
            'haskeys' => !empty($rows),
            'distinctkeys' => count($rows),
            'uploads' => $uploads,
            'pending' => $pending,
            'lastupload' => $lastupload,
            'multiple' => count($rows) > 1,
            'summary' => get_string('key_history_summary', 'tiny_cursive', (object) [
                'keys' => count($rows),
                'uploads' => $uploads,
            ]),
            'pendingnote' => $pending ? get_string('key_history_pending', 'tiny_cursive', $pending) : null,
        ];
    }

    /**
     * One user's attestations in an activity, shaped for the analytics payload and templates.
     *
     * @param int $cmid
     * @param int $userid
     * @param bool|null $showshared Whether to include cross-account key sharing (null = check tiny/cursive:view).
     * @return array
     */
    public static function for_payload(int $cmid, int $userid, ?bool $showshared = null): array {
        if ($showshared === null) {
            $context = \context_module::instance($cmid, IGNORE_MISSING);
            $showshared = $context ? has_capability('tiny/cursive:view', $context) : false;
        }
        return array_map([self::class, 'to_external'], array_values(self::get_for_users($cmid, [$userid], $showshared)));
    }

    /**
     * Fill the analytics payload's metric slots from an uploaded PDF when Moodle captured no typing.
     *
     * The modal's table (authorship, effort, time writing, speed, words) is driven by the keystroke
     * payload the Cursive API returns. A student who wrote elsewhere and uploaded the review PDF has
     * no such payload, so the first attestation that carries metrics (a confirmed one first) fills
     * those slots instead, and the payload says so with `attestationsource`. A keystroke payload is
     * never overridden.
     *
     * @param array $data The payload with `attestations` already set.
     * @return array
     */
    public static function apply_to_payload(array $data): array {
        if (!empty($data['total_time_seconds']) || empty($data['attestations'])) {
            return $data;
        }
        $candidates = array_filter($data['attestations'], static function (array $a): bool {
            return !empty($a['hasmetrics']) && (int) ($a['activetypingseconds'] ?? 0) > 0;
        });
        if (!$candidates) {
            return $data;
        }
        usort($candidates, static function (array $a, array $b): int {
            return (int) $b['signaturevalid'] <=> (int) $a['signaturevalid'];
        });
        $best = reset($candidates);

        $data['total_time_seconds'] = (int) $best['activetypingseconds'];
        $data['effort_ratio'] = $best['effortpercent'];
        $data['words_per_minute'] = $best['wpm'];
        $data['word_count'] = $best['totalwords'];
        $data['backspace_percent'] = null;
        $data['copy_behavior'] = null;
        $data['score'] = ($best['signaturevalid'] && $best['authorshipverified']) ? 1 : 0;
        $data['first_file'] = 0;
        $data['user_agent'] = null;
        $data['attestationsource'] = true;
        $data['attestationsourcefile'] = $best['filename'];
        return $data;
    }

    /**
     * Every attestation recorded in an activity.
     *
     * @param int $cmid
     * @return stdClass[]
     */
    public static function get_for_cm(int $cmid): array {
        global $DB;
        return self::annotate_keys($DB->get_records(self::TABLE, ['cmid' => $cmid], 'userid ASC, timecreated DESC, id DESC'));
    }

    /**
     * Ask the verification site about an attestation and store what it says.
     *
     * Only the host the link points at is contacted, and only when it is trusted. A response that
     * cannot be had right now (network error, rate limit, server error) is thrown so the calling
     * task retries later; a definite answer is stored as the row's status.
     *
     * @param int $id Row id.
     * @return string The status key now on the row ({@see STATUS_KEYS}), or 'missing'.
     * @throws moodle_exception When the site could not be reached and the lookup should be retried.
     */
    public static function lookup(int $id): string {
        global $CFG, $DB;
        require_once($CFG->libdir . '/filelib.php');

        $record = $DB->get_record(self::TABLE, ['id' => $id]);
        if (!$record) {
            return 'missing';
        }

        if (!self::is_trusted_url($record->verifyurl) || !pdf_parser::is_attestation_id($record->attestationid)) {
            return self::set_status($record, self::STATUS_FAILED);
        }

        $parts = parse_url($record->verifyurl);
        $host = core_text::strtolower((string) ($parts['host'] ?? ''));

        if ($record->sharemode === pdf_parser::MODE_PUBLIC) {
            $origin = 'https://' . $host . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
            return self::lookup_public($record, $origin . self::LOOKUP_PATH . $record->attestationid);
        }
        return self::lookup_secure($record);
    }

    /**
     * Confirm a public attestation through the verification site's REST route.
     *
     * @param stdClass $record
     * @param string $url
     * @return string The status key.
     * @throws moodle_exception When the site could not be reached.
     */
    protected static function lookup_public(stdClass $record, string $url): string {
        $curl = new curl();
        $curl->setHeader(['Accept: application/json']);
        $response = $curl->get($url, [], [
            'CURLOPT_TIMEOUT' => 15,
            'CURLOPT_CONNECTTIMEOUT' => 10,
            'CURLOPT_FOLLOWLOCATION' => 0,
        ]);
        $code = self::response_code($curl, $response, $url);

        $json = json_decode((string) $response, true);
        if ($code === 403 && is_array($json) && ($json['share_mode'] ?? '') === pdf_parser::MODE_SECURE) {
            // The link was public when the PDF was made and has since been made secure; the page
            // route needs a token the PDF does not carry.
            $record->sharemode = pdf_parser::MODE_SECURE;
            return self::set_status($record, self::STATUS_SECURE);
        }
        if ($code === 404) {
            return self::set_status($record, self::STATUS_NOTFOUND);
        }
        if ($code !== 200 || !is_array($json) || ($json['attestation_id'] ?? '') !== $record->attestationid) {
            return self::set_status($record, self::STATUS_FAILED);
        }

        $meta = is_array($json['metadata'] ?? null) ? $json['metadata'] : [];
        $payload = is_array($json['payload'] ?? null) ? $json['payload'] : [];
        $temporal = is_array($payload['temporal'] ?? null) ? $payload['temporal'] : [];
        $biometric = is_array($payload['biometric'] ?? null) ? $payload['biometric'] : [];

        self::store_answer($record, [
            'kid' => $json['kid'] ?? null,
            'doc_title' => $json['doc_title'] ?? null,
            'signature_valid' => !empty($json['signature_valid']),
            'authorship_verified' => (int) ($biometric['verification_cycles'] ?? 0) > 0,
            'effort_percent' => $meta['effort_percent'] ?? null,
            'active_typing_seconds' => $temporal['active_typing_seconds'] ?? null,
            'wpm' => $meta['wpm'] ?? null,
            'total_words' => $meta['total_words'] ?? null,
            'typed_verified_pct' => $meta['typed_verified_pct'] ?? null,
            'autotyper_detected' => !empty($meta['autotyper_detected']),
            'signature_alg' => $json['signature_alg'] ?? '',
            'created_at' => $json['created_at'] ?? '',
            'freshness' => $json['freshness'] ?? '',
        ]);
        return self::set_status($record, !empty($json['signature_valid']) ? self::STATUS_VERIFIED : self::STATUS_INVALID);
    }

    /**
     * Confirm a secure attestation by opening the token-gated verification page the link points at.
     *
     * The REST route does not describe secure attestations; the page does, to whoever holds the
     * link's token. Redirects (the site adds a trailing slash) are followed manually up to 3 hops,
     * validating that every target stays HTTPS on a trusted host before requesting it. An
     * unrecognised page leaves the row as a bare secure link.
     *
     * @param stdClass $record
     * @return string The status key.
     * @throws moodle_exception When the site could not be reached.
     */
    protected static function lookup_secure(stdClass $record): string {
        $url = $record->verifyurl;
        $maxredirs = 3;
        $response = '';
        $code = 0;

        for ($hop = 0; $hop <= $maxredirs; $hop++) {
            if (!self::is_trusted_url($url)) {
                return self::set_status($record, self::STATUS_FAILED);
            }

            $curl = new curl();
            $curl->setHeader(['Accept: text/html']);
            $response = $curl->get($url, [], [
                'CURLOPT_TIMEOUT' => 20,
                'CURLOPT_CONNECTTIMEOUT' => 10,
                'CURLOPT_FOLLOWLOCATION' => 0,
            ]);
            $code = self::response_code($curl, $response, $url);

            if (in_array($code, [301, 302, 303, 307, 308], true)) {
                $location = (string) ($curl->get_info()['redirect_url'] ?? '');
                if ($location === '') {
                    foreach ($curl->getResponse() as $header => $value) {
                        if (core_text::strtolower((string) $header) === 'location') {
                            $location = is_array($value) ? (string) reset($value) : (string) $value;
                            break;
                        }
                    }
                }
                $nexturl = self::resolve_redirect_url($url, $location);
                if ($nexturl === null || $hop === $maxredirs) {
                    return self::set_status($record, self::STATUS_FAILED);
                }
                $url = $nexturl;
                continue;
            }
            break;
        }

        if ($code === 404) {
            return self::set_status($record, self::STATUS_NOTFOUND);
        }
        if ($code !== 200) {
            // 403: the token was not accepted. The link stays, unconfirmed.
            return self::set_status($record, $code === 403 ? self::STATUS_SECURE : self::STATUS_FAILED);
        }

        $page = self::read_verify_page((string) $response);
        if ($page === null || ($page['attestation_id'] !== null && $page['attestation_id'] !== $record->attestationid)) {
            return self::set_status($record, self::STATUS_SECURE);
        }
        self::store_answer($record, $page);
        return self::set_status($record, $page['signature_valid'] ? self::STATUS_VERIFIED : self::STATUS_INVALID);
    }

    /**
     * The HTTP status of a request, or an exception when the site should be asked again later.
     *
     * @param curl $curl
     * @param mixed $response
     * @param string $url
     * @return int
     * @throws moodle_exception
     */
    protected static function response_code(curl $curl, $response, string $url): int {
        $code = (int) ($curl->get_info()['http_code'] ?? 0);
        if ($response === false || $curl->get_errno() || $code === 0 || $code === 429 || $code >= 500) {
            throw new moodle_exception('attestation_lookup_unavailable', 'tiny_cursive', '', $url);
        }
        return $code;
    }

    /**
     * Read the verification page's status, identity and composition metrics.
     *
     * The page is the WordPress verify plugin's `templates/verify.php`; the class names used here
     * are its stable hooks (`status-badge`, `verify-card-*`, `metric-label` / `metric-value`).
     * Returns null when the markup is not that page.
     *
     * @param string $html
     * @return array|null Keys as {@see store_answer()} expects, plus attestation_id.
     */
    public static function read_verify_page(string $html): ?array {
        if (strlen($html) > 2 * 1024 * 1024) {
            return null;
        }
        if (!preg_match('~<span class="status-badge status-(verified|invalid)"~', $html, $m)) {
            return null;
        }
        $page = [
            'signature_valid' => $m[1] === 'verified',
            'authorship_verified' => str_contains($html, 'verify-card-icon--verified'),
            'attestation_id' => null,
            'kid' => null,
            'doc_title' => null,
            'effort_percent' => null,
            'active_typing_seconds' => null,
            'wpm' => null,
            'total_words' => null,
            'typed_verified_pct' => null,
        ];
        if (preg_match('~Attestation ID:</strong>\s*<code>([0-9a-f-]{36})</code>~i', $html, $m)) {
            $page['attestation_id'] = core_text::strtolower($m[1]);
        }
        if (preg_match('~Key Fingerprint:</strong>\s*<code>([0-9a-f]{16})</code>~i', $html, $m)) {
            $page['kid'] = core_text::strtolower($m[1]);
        }
        if (preg_match('~<h2 class="hero-doc-title">(.*?)</h2>~s', $html, $m)) {
            $page['doc_title'] = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        if (preg_match('~<div class="verify-card-pct">\s*(\d{1,3})%~', $html, $m)) {
            $page['typed_verified_pct'] = (int) $m[1];
        }
        $metricpattern = '~<div class="metric-label">\s*([A-Za-z ]+?)\s*<.*?<div class="metric-value">(.*?)</div>~s';
        if (preg_match_all($metricpattern, $html, $all, PREG_SET_ORDER)) {
            foreach ($all as $metric) {
                $label = core_text::strtolower(trim($metric[1]));
                $value = trim(html_entity_decode(strip_tags($metric[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $digits = preg_match('~^(\d[\d,]*)~', $value, $d) ? (int) str_replace(',', '', $d[1]) : null;
                if ($label === 'effort') {
                    $page['effort_percent'] = $digits;
                } else if ($label === 'time writing') {
                    $page['active_typing_seconds'] = self::parse_duration($value);
                } else if ($label === 'writing speed') {
                    $page['wpm'] = $digits;
                } else if ($label === 'words') {
                    $page['total_words'] = $digits;
                }
            }
        }
        return $page;
    }

    /**
     * Seconds in a duration as the verification page prints it ("1h 12m", "5m 24s", "12s").
     *
     * @param string $text
     * @return int|null Null when the text holds no duration.
     */
    public static function parse_duration(string $text): ?int {
        if (!preg_match_all('~(\d+)\s*([hms])~i', $text, $parts, PREG_SET_ORDER)) {
            return null;
        }
        $seconds = 0;
        foreach ($parts as $part) {
            $unit = core_text::strtolower($part[2]);
            $seconds += (int) $part[1] * ($unit === 'h' ? 3600 : ($unit === 'm' ? 60 : 1));
        }
        return $seconds;
    }

    /**
     * Keep what a verification answer said about an attestation on its row (status aside).
     *
     * @param stdClass $record
     * @param array $answer kid, doc_title, signature_valid, authorship_verified, the metric keys and
     *        any of autotyper_detected, signature_alg, created_at, freshness.
     */
    protected static function store_answer(stdClass $record, array $answer): void {
        $kid = (string) ($answer['kid'] ?? '');
        if (preg_match('~^[0-9a-f]{16}$~i', $kid)) {
            $record->kid = core_text::strtolower($kid);
        }
        if (isset($answer['doc_title']) && $answer['doc_title'] !== '') {
            $record->doctitle = core_text::substr(clean_param((string) $answer['doc_title'], PARAM_TEXT), 0, 255);
        }
        $keep = [];
        foreach (self::METRIC_KEYS as $key) {
            if (isset($answer[$key]) && is_numeric($answer[$key])) {
                $keep[$key] = (int) $answer[$key];
            }
        }
        $keep['authorship_verified'] = !empty($answer['authorship_verified']);
        $keep['autotyper_detected'] = !empty($answer['autotyper_detected']);
        $keep['signature_alg'] = clean_param((string) ($answer['signature_alg'] ?? ''), PARAM_ALPHANUMEXT);
        $keep['created_at'] = clean_param((string) ($answer['created_at'] ?? ''), PARAM_TEXT);
        $keep['freshness'] = clean_param((string) ($answer['freshness'] ?? ''), PARAM_TEXT);
        $record->metadata = json_encode($keep);
    }

    /**
     * Record that a lookup has given up.
     *
     * @param int $id
     */
    public static function mark_failed(int $id): void {
        global $DB;
        if ($record = $DB->get_record(self::TABLE, ['id' => $id])) {
            self::set_status($record, self::STATUS_FAILED);
        }
    }

    /**
     * Store a row's new status.
     *
     * @param stdClass $record
     * @param int $status
     * @return string The status key.
     */
    protected static function set_status(stdClass $record, int $status): string {
        global $DB;
        $record->status = $status;
        $record->timemodified = time();
        $DB->update_record(self::TABLE, $record);
        return self::STATUS_KEYS[$status];
    }

    /**
     * The status key of a row.
     *
     * @param stdClass $record
     * @return string
     */
    public static function status_key(stdClass $record): string {
        return self::STATUS_KEYS[(int) $record->status] ?? self::STATUS_KEYS[self::STATUS_FAILED];
    }

    /**
     * A row as the web service and templates present it.
     *
     * @param stdClass $record
     * @return array
     */
    public static function to_external(stdClass $record): array {
        $status = self::status_key($record);
        $meta = $record->metadata ? (json_decode($record->metadata, true) ?: []) : [];
        $metric = static function (string $key) use ($meta): ?int {
            return isset($meta[$key]) && is_numeric($meta[$key]) ? (int) $meta[$key] : null;
        };
        $seconds = $metric('active_typing_seconds');
        $hasmetrics = $seconds !== null || $metric('effort_percent') !== null || $metric('total_words') !== null;
        $summary = null;
        if ($hasmetrics) {
            $dash = "\u{2014}";
            $summary = get_string('attestation_metrics', 'tiny_cursive', (object) [
                'effort' => $metric('effort_percent') !== null ? $metric('effort_percent') . '%' : $dash,
                'time' => $seconds !== null ? format_time($seconds) : $dash,
                'wpm' => $metric('wpm') ?? $dash,
                'words' => $metric('total_words') ?? $dash,
            ]);
        }
        $keystatus = $record->keystatus ?? null;
        $keynote = null;
        if ($keystatus !== null) {
            $counts = [
                'first' => null,
                'same' => (int) ($record->keyuploads ?? 0),
                'new' => (int) ($record->otherkeys ?? 0),
                'shared' => (int) ($record->sharedaccounts ?? 0),
            ];
            $keynote = get_string('attestation_key_' . $keystatus, 'tiny_cursive', $counts[$keystatus] ?? null);
        }
        return [
            'id' => (int) $record->id,
            'userid' => (int) $record->userid,
            'filename' => $record->filename,
            'keystatus' => $keystatus,
            'keynote' => $keynote,
            'keyuploads' => (int) ($record->keyuploads ?? 0),
            'otherkeys' => (int) ($record->otherkeys ?? 0),
            'sharedaccounts' => (int) ($record->sharedaccounts ?? 0),
            'attestationid' => $record->attestationid,
            'verifyurl' => $record->verifyurl,
            'sharemode' => $record->sharemode,
            'status' => $status,
            'statustext' => get_string('attestation_status_' . $status, 'tiny_cursive'),
            'kid' => $record->kid ?: null,
            'doctitle' => $record->doctitle ?: null,
            'signaturevalid' => (int) $record->status === self::STATUS_VERIFIED,
            'authorshipverified' => !empty($meta['authorship_verified']),
            'effortpercent' => $metric('effort_percent'),
            'activetypingseconds' => $seconds,
            'timewriting' => $seconds !== null ? format_time($seconds) : null,
            'wpm' => $metric('wpm'),
            'totalwords' => $metric('total_words'),
            'typedverifiedpct' => $metric('typed_verified_pct'),
            'hasmetrics' => $hasmetrics,
            'metricsummary' => $summary,
            'timecreated' => (int) $record->timecreated,
        ];
    }

    /**
     * Remove every row of a course (course reset).
     *
     * @param int $courseid
     */
    public static function delete_for_course(int $courseid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
    }

    /**
     * Remove every row of an activity (activity deleted).
     *
     * @param int $cmid
     */
    public static function delete_for_cm(int $cmid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['cmid' => $cmid]);
    }

    /**
     * Remove every row of one submission (submission removed).
     *
     * @param int $cmid
     * @param int $submissionid
     */
    public static function delete_for_submission(int $cmid, int $submissionid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['cmid' => $cmid, 'resourceid' => $submissionid, 'modulename' => self::MODULE]);
    }

    /**
     * PDF uploads for the course activity report, one entry per student and activity.
     *
     * The report's Analytics modal is scoped to a student in an activity (the same payload the
     * grading pages use), so uploads are grouped the same way: the files, the latest upload, how
     * many were confirmed, and the signing keys with the worst key relation among them.
     *
     * @param int $courseid 0 for every course.
     * @param int $cmid 0 for every activity.
     * @param int $userid 0 for every student.
     * @return stdClass[] Keyed by "userid-cmid", with userid, cmid, courseid, files, latest, count,
     *         verified, kids, keystatus, keynote and the user name fields.
     */
    public static function uploads_for_report(int $courseid = 0, int $cmid = 0, int $userid = 0): array {
        global $DB;

        $conditions = [];
        if ($courseid) {
            $conditions['courseid'] = $courseid;
        }
        if ($cmid) {
            $conditions['cmid'] = $cmid;
        }
        if ($userid) {
            $conditions['userid'] = $userid;
        }
        $records = self::annotate_keys($DB->get_records(self::TABLE, $conditions, 'userid ASC, cmid ASC, timecreated DESC'));
        if (!$records) {
            return [];
        }

        $userids = array_values(array_unique(array_map(fn($r) => (int) $r->userid, $records)));
        $fields = \core_user\fields::for_name()->get_sql('u', false);
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $users = $DB->get_records_sql("SELECT u.id, u.email{$fields->selects} FROM {user} u WHERE u.id {$insql}", $params);

        $rank = ['shared' => 3, 'new' => 2, 'same' => 1, 'first' => 0];
        $groups = [];
        foreach ($records as $record) {
            $key = $record->userid . '-' . $record->cmid;
            if (!isset($groups[$key])) {
                $user = $users[$record->userid] ?? null;
                $groups[$key] = (object) [
                    'userid' => (int) $record->userid,
                    'cmid' => (int) $record->cmid,
                    'courseid' => (int) $record->courseid,
                    'user' => $user,
                    'files' => [],
                    'latest' => 0,
                    'count' => 0,
                    'verified' => 0,
                    'kids' => [],
                    'keystatus' => null,
                    'keynote' => null,
                ];
            }
            $group = $groups[$key];
            $group->files[] = $record->filename;
            $group->latest = max($group->latest, (int) $record->timecreated, (int) $record->timemodified);
            $group->count++;
            if ((int) $record->status === self::STATUS_VERIFIED) {
                $group->verified++;
            }
            if (!empty($record->kid) && !in_array($record->kid, $group->kids, true)) {
                $group->kids[] = $record->kid;
            }
            if ($record->keystatus !== null) {
                $worse = $group->keystatus === null || $rank[$record->keystatus] > $rank[$group->keystatus];
                if ($worse) {
                    $group->keystatus = $record->keystatus;
                    $group->keynote = self::to_external($record)['keynote'];
                }
            }
        }
        return $groups;
    }
}
