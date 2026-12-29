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

/**
 * Reads Cursive authorship attestations out of a PDF.
 *
 * A Cursive Authorship Review PDF (browser extension, tagged renderer from late 2026) carries its
 * verification link as a PDF link annotation: "/URI (https://host/verify/<uuid>)" for a public
 * attestation, or "/URI (https://host/v/<uuid>?tok=<hmac>)" for a secure one. The extension re-saves
 * the file with pdf-lib, which packs those dictionaries into Flate-compressed object streams, so the
 * link is only visible once the file's streams are inflated. Older, image-only reviews carry no link
 * and yield nothing.
 *
 * The parser also understands an XMP packet in the Cursive namespace (XMP_NS), so that once the
 * extension writes one the attestation id, key fingerprint and document hash come from metadata
 * rather than from the link text. No PDF library is used: the file is searched, never interpreted,
 * and nothing in it is executed or rendered.
 *
 * @package    tiny_cursive
 * @copyright  2026 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pdf_parser {
    /** @var string XMP namespace for Cursive attestation metadata (proposed in BRO-185). */
    public const XMP_NS = 'https://cursivetechnology.com/ns/attestation/1.0/';

    /** @var int Largest PDF the parser will read, in bytes. */
    public const MAX_PDF_BYTES = 32 * 1024 * 1024;

    /** @var int Largest single inflated stream, in bytes; a stream that inflates beyond this is skipped. */
    public const MAX_STREAM_BYTES = 16 * 1024 * 1024;

    /** @var int Total inflated bytes per PDF after which scanning stops. */
    public const MAX_TOTAL_INFLATED = 128 * 1024 * 1024;

    /** @var string Share mode of a /verify/ link. */
    public const MODE_PUBLIC = 'public';

    /** @var string Share mode of a /v/ link gated by an HMAC token. */
    public const MODE_SECURE = 'secure';

    /** @var string The attestation was read from a link annotation. */
    public const SOURCE_LINK = 'link';

    /** @var string The attestation was read from XMP metadata. */
    public const SOURCE_XMP = 'xmp';

    /** @var string A verification URL: HTTPS host, route and uuid, with the optional HMAC token of a secure link. */
    private const URL_PATTERN = '~https://([a-z0-9.-]+)(?::\d{1,5})?/(verify|v)/'
        . '([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})(\?tok=[0-9a-f]{64})?~i';

    /** @var string A bare attestation id as the WordPress plugin mints it. */
    private const UUID_PATTERN = '~^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$~i';

    /**
     * Find every Cursive attestation referenced by a PDF.
     *
     * Each item has: attestationid (lower-case uuid), verifyurl, sharemode (MODE_*), host (lower-case),
     * source (SOURCE_*), and, when XMP supplied them, kid, contenthash and docid (otherwise null).
     * Items are unique by attestation id; XMP fields are merged onto a link-sourced item of the same id.
     * Hosts are not checked here: the caller decides which verification hosts it trusts.
     *
     * @param string $bytes The whole PDF.
     * @return array<int, array<string, mixed>> Attestations in the order first seen, or [] for anything that is not a PDF.
     */
    public static function extract(string $bytes): array {
        if (strncmp($bytes, '%PDF-', 5) !== 0 || strlen($bytes) > self::MAX_PDF_BYTES) {
            return [];
        }

        $found = [];
        self::scan_chunk($bytes, $found);
        foreach (self::inflated_streams($bytes) as $chunk) {
            self::scan_chunk($chunk, $found);
        }
        return array_values($found);
    }

    /**
     * Whether a string is an attestation id as the verification site mints them.
     *
     * @param string $value
     * @return bool
     */
    public static function is_attestation_id(string $value): bool {
        return (bool) preg_match(self::UUID_PATTERN, $value);
    }

    /**
     * Search one chunk of (possibly inflated) PDF content for XMP metadata and verification links.
     *
     * @param string $chunk
     * @param array $found Items keyed by attestation id; updated in place.
     */
    private static function scan_chunk(string $chunk, array &$found): void {
        if (strpos($chunk, self::XMP_NS) !== false) {
            foreach (self::read_xmp($chunk) as $item) {
                self::merge($found, $item);
            }
        }
        if (!preg_match_all(self::URL_PATTERN, $chunk, $matches, PREG_SET_ORDER)) {
            return;
        }
        foreach ($matches as $m) {
            self::merge($found, [
                'attestationid' => strtolower($m[3]),
                'verifyurl' => $m[0],
                'sharemode' => strtolower($m[2]) === 'verify' ? self::MODE_PUBLIC : self::MODE_SECURE,
                'host' => strtolower($m[1]),
                'source' => self::SOURCE_LINK,
                'kid' => null,
                'contenthash' => null,
                'docid' => null,
            ]);
        }
    }

    /**
     * Read attestations from an XMP packet that declares the Cursive namespace.
     *
     * Both element form (<cursive:attestationId>…</cursive:attestationId>) and attribute form
     * (cursive:attestationId="…") are accepted, whatever prefix the packet binds to the namespace.
     *
     * @param string $chunk
     * @return array<int, array<string, mixed>>
     */
    private static function read_xmp(string $chunk): array {
        if (!preg_match('~xmlns:([A-Za-z_][\w.-]*)="' . preg_quote(self::XMP_NS, '~') . '"~', $chunk, $ns)) {
            return [];
        }
        $prefix = preg_quote($ns[1], '~');
        $read = static function (string $name) use ($chunk, $prefix): ?string {
            if (preg_match("~<{$prefix}:{$name}>\s*([^<]{1,2048}?)\s*</{$prefix}:{$name}>~", $chunk, $m)) {
                return html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
            }
            if (preg_match("~\b{$prefix}:{$name}=\"([^\"]{1,2048})\"~", $chunk, $m)) {
                return html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
            }
            return null;
        };

        $id = $read('attestationId');
        if ($id === null || !self::is_attestation_id($id)) {
            return [];
        }
        $url = $read('verifyUrl');
        $host = null;
        $mode = $read('shareMode');
        if ($url !== null && preg_match(self::URL_PATTERN, $url, $m) && strtolower($m[3]) === strtolower($id)) {
            $host = strtolower($m[1]);
            $mode = strtolower($m[2]) === 'verify' ? self::MODE_PUBLIC : self::MODE_SECURE;
        } else {
            $url = null;
        }
        $kid = $read('kid');
        $hash = $read('contentHash');
        return [[
            'attestationid' => strtolower($id),
            'verifyurl' => $url,
            'sharemode' => $mode === self::MODE_PUBLIC ? self::MODE_PUBLIC : self::MODE_SECURE,
            'host' => $host,
            'source' => self::SOURCE_XMP,
            'kid' => ($kid !== null && preg_match('~^[0-9a-f]{16}$~i', $kid)) ? strtolower($kid) : null,
            'contenthash' => ($hash !== null && preg_match('~^[0-9a-f]{64}$~i', $hash)) ? strtolower($hash) : null,
            'docid' => $read('docId'),
        ]];
    }

    /**
     * Merge an item into the result set, keyed by attestation id.
     *
     * A link gives the URL; XMP gives the identity fields. When both describe one attestation the
     * item keeps the URL it already has and takes any identity field it was missing.
     *
     * @param array $found
     * @param array $item
     */
    private static function merge(array &$found, array $item): void {
        $id = $item['attestationid'];
        if (!isset($found[$id])) {
            $found[$id] = $item;
            return;
        }
        $existing = &$found[$id];
        foreach (['verifyurl', 'host', 'kid', 'contenthash', 'docid'] as $field) {
            if ($existing[$field] === null && $item[$field] !== null) {
                $existing[$field] = $item[$field];
                if ($field === 'verifyurl') {
                    $existing['sharemode'] = $item['sharemode'];
                }
            }
        }
        if ($item['source'] === self::SOURCE_XMP) {
            $existing['source'] = self::SOURCE_XMP;
        }
    }

    /**
     * Inflate every FlateDecode stream in the file, one at a time.
     *
     * Streams that are not Flate (images, already-plain content) are skipped, as is any stream
     * that does not inflate. Nothing here depends on the cross-reference table, so a damaged or
     * incrementally-updated file is still searched.
     *
     * @param string $bytes
     * @return \Generator<int, string>
     */
    private static function inflated_streams(string $bytes): \Generator {
        $offset = 0;
        $total = 0;
        while (($pos = strpos($bytes, 'stream', $offset)) !== false) {
            $offset = $pos + 6;
            if ($pos >= 3 && substr($bytes, $pos - 3, 3) === 'end') {
                continue; // The "endstream" keyword.
            }
            $datastart = $offset;
            if (substr($bytes, $datastart, 2) === "\r\n") {
                $datastart += 2;
            } else if (substr($bytes, $datastart, 1) === "\n") {
                $datastart += 1;
            } else {
                continue; // Not the stream keyword (for example inside a string).
            }
            $end = strpos($bytes, 'endstream', $datastart);
            if ($end === false) {
                return;
            }
            $offset = $end + 9;

            $dict = substr($bytes, max(0, $pos - 512), min(512, $pos));
            if (strpos($dict, 'FlateDecode') === false) {
                continue;
            }
            $data = substr($bytes, $datastart, $end - $datastart);
            $out = @gzuncompress($data, self::MAX_STREAM_BYTES);
            if ($out === false) {
                $out = @gzuncompress(rtrim($data, "\r\n "), self::MAX_STREAM_BYTES);
            }
            if ($out === false) {
                $out = @gzinflate($data, self::MAX_STREAM_BYTES); // Raw deflate, no zlib header.
            }
            if ($out === false || $out === '') {
                continue;
            }
            $total += strlen($out);
            yield $out;
            if ($total > self::MAX_TOTAL_INFLATED) {
                return;
            }
        }
    }
}
