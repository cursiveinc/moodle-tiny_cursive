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

declare(strict_types=1);

namespace tiny_cursive\local\attestation;

use basic_testcase;

/**
 * Tests for reading Cursive attestations out of a PDF.
 *
 * @package    tiny_cursive
 * @category   test
 * @copyright  2026 Cursive Technology, Inc. <info@cursivetechnology.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tiny_cursive\local\attestation\pdf_parser
 */
final class pdf_parser_test extends basic_testcase {
    /** @var string Attestation id the rendered fixture links to. */
    const FIXTURE_ID = '0f1e2d3c-4b5a-4968-8776-655443322110';

    /** @var string Another attestation id. */
    const OTHER_ID = '93716a4e-7f41-4a60-91e6-9b2b5c16a6cc';

    /**
     * The Authorship Review PDF the browser extension's own renderer wrote for a public attestation.
     *
     * @return string
     */
    private function fixture(): string {
        return file_get_contents(__DIR__ . '/../../fixtures/cursive_authorship_review.pdf');
    }

    /**
     * A minimal PDF wrapper around some objects.
     *
     * @param string $objects
     * @return string
     */
    private function pdf(string $objects): string {
        return "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n{$objects}\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
    }

    /**
     * A link annotation object pointing at a URL.
     *
     * @param string $url
     * @return string
     */
    private function link(string $url): string {
        return "5 0 obj\n<< /Type /Annot /Subtype /Link /A << /S /URI /URI ({$url}) >> >>\nendobj";
    }

    /**
     * Wrap content in a Flate-compressed stream object, as pdf-lib does for object streams.
     *
     * @param string $content
     * @return string
     */
    private function flate(string $content): string {
        $data = gzcompress($content);
        $length = strlen($data);
        return "7 0 obj\n<< /Type /ObjStm /Filter /FlateDecode /Length {$length} >>\nstream\n{$data}\nendstream\nendobj";
    }

    /**
     * An XMP packet in the Cursive namespace.
     *
     * @param array $fields Element name => value.
     * @param string $prefix Namespace prefix to bind.
     * @return string
     */
    private function xmp(array $fields, string $prefix = 'cursive'): string {
        $elements = '';
        foreach ($fields as $name => $value) {
            $elements .= "<{$prefix}:{$name}>{$value}</{$prefix}:{$name}>";
        }
        return '<?xpacket begin="" id="W5M0MpCehiHzreSzNTczkc9d"?><x:xmpmeta xmlns:x="adobe:ns:meta/">'
            . '<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            . "<rdf:Description rdf:about=\"\" xmlns:{$prefix}=\"" . pdf_parser::XMP_NS . "\">{$elements}</rdf:Description>"
            . '</rdf:RDF></x:xmpmeta><?xpacket end="w"?>';
    }

    /**
     * The extension's renderer packs the link annotation into a compressed object stream; it is still read.
     */
    public function test_reads_the_public_link_from_a_rendered_review(): void {
        $bytes = $this->fixture();
        // The link is not visible in the raw bytes: only inflating the streams finds it.
        $this->assertStringNotContainsString(self::FIXTURE_ID, $bytes);

        $items = pdf_parser::extract($bytes);

        $this->assertCount(1, $items);
        $item = $items[0];
        $this->assertSame(self::FIXTURE_ID, $item['attestationid']);
        $this->assertSame('https://cursivetechnology.com/verify/' . self::FIXTURE_ID, $item['verifyurl']);
        $this->assertSame(pdf_parser::MODE_PUBLIC, $item['sharemode']);
        $this->assertSame('cursivetechnology.com', $item['host']);
        $this->assertSame(pdf_parser::SOURCE_LINK, $item['source']);
        $this->assertNull($item['kid']);
        $this->assertNull($item['contenthash']);
    }

    /**
     * A secure share link keeps its token and is reported as secure.
     */
    public function test_reads_a_secure_link_with_its_token(): void {
        $tok = str_repeat('2afd', 16);
        $url = 'https://cursivetechnology.com/v/' . self::OTHER_ID . '?tok=' . $tok;

        $items = pdf_parser::extract($this->pdf($this->link($url)));

        $this->assertCount(1, $items);
        $this->assertSame($url, $items[0]['verifyurl']);
        $this->assertSame(pdf_parser::MODE_SECURE, $items[0]['sharemode']);
        $this->assertSame(self::OTHER_ID, $items[0]['attestationid']);
    }

    /**
     * A link inside a compressed stream is found, and the same link seen twice is one attestation.
     */
    public function test_reads_links_inside_flate_streams_once(): void {
        $url = 'https://verify.cursivetechnology.com:8443/verify/' . self::OTHER_ID;
        $pdf = $this->pdf($this->flate($this->link($url) . "\n" . $this->link($url)) . "\n" . $this->link($url));

        $items = pdf_parser::extract($pdf);

        $this->assertCount(1, $items);
        $this->assertSame('verify.cursivetechnology.com', $items[0]['host']);
        $this->assertSame($url, $items[0]['verifyurl']);
    }

    /**
     * Two different attestations in one file are both reported, in the order first seen.
     */
    public function test_reports_each_attestation(): void {
        $pdf = $this->pdf(
            $this->link('https://cursivetechnology.com/verify/' . self::FIXTURE_ID) . "\n"
            . $this->link('https://example.org/v/' . self::OTHER_ID . '?tok=' . str_repeat('ab', 32))
        );

        $items = pdf_parser::extract($pdf);

        $this->assertSame([self::FIXTURE_ID, self::OTHER_ID], array_column($items, 'attestationid'));
        $this->assertSame(['cursivetechnology.com', 'example.org'], array_column($items, 'host'));
    }

    /**
     * XMP in the Cursive namespace supplies identity fields and is merged with the link of the same id.
     */
    public function test_merges_xmp_identity_fields_with_the_link(): void {
        $kid = '05af2af2cea72999';
        $hash = str_repeat('0123456789abcdef', 4);
        $pdf = $this->pdf(
            "3 0 obj\n<< /Type /Metadata /Subtype /XML >>\nstream\n"
            . $this->xmp([
                'attestationId' => strtoupper(self::FIXTURE_ID),
                'kid' => $kid,
                'contentHash' => $hash,
                'docId' => 'doc-42',
            ], 'cur')
            . "\nendstream\nendobj\n"
            . $this->link('https://cursivetechnology.com/verify/' . self::FIXTURE_ID)
        );

        $items = pdf_parser::extract($pdf);

        $this->assertCount(1, $items);
        $item = $items[0];
        $this->assertSame(self::FIXTURE_ID, $item['attestationid']);
        $this->assertSame('https://cursivetechnology.com/verify/' . self::FIXTURE_ID, $item['verifyurl']);
        $this->assertSame(pdf_parser::MODE_PUBLIC, $item['sharemode']);
        $this->assertSame(pdf_parser::SOURCE_XMP, $item['source']);
        $this->assertSame($kid, $item['kid']);
        $this->assertSame($hash, $item['contenthash']);
        $this->assertSame('doc-42', $item['docid']);
    }

    /**
     * XMP alone is enough when it carries the verification link; a link for a different id is ignored.
     */
    public function test_reads_xmp_without_a_link_annotation(): void {
        $url = 'https://cursivetechnology.com/verify/' . self::OTHER_ID;
        $pdf = $this->pdf($this->xmp(['attestationId' => self::OTHER_ID, 'verifyUrl' => htmlspecialchars($url, ENT_XML1)]));

        $items = pdf_parser::extract($pdf);

        $this->assertCount(1, $items);
        $this->assertSame($url, $items[0]['verifyurl']);
        $this->assertSame('cursivetechnology.com', $items[0]['host']);

        $otherurl = 'https://cursivetechnology.com/verify/' . self::FIXTURE_ID;
        $mismatch = $this->pdf($this->xmp(['attestationId' => self::OTHER_ID, 'verifyUrl' => $otherurl]));
        $items = pdf_parser::extract($mismatch);
        $this->assertCount(2, $items);
        $this->assertNull($items[0]['verifyurl']);
        $this->assertNull($items[0]['host']);
    }

    /**
     * Malformed identity values in XMP are dropped rather than stored.
     */
    public function test_rejects_malformed_xmp_values(): void {
        $pdf = $this->pdf($this->xmp(['attestationId' => self::OTHER_ID, 'kid' => 'not-a-fingerprint', 'contentHash' => 'short']));
        $items = pdf_parser::extract($pdf);
        $this->assertCount(1, $items);
        $this->assertNull($items[0]['kid']);
        $this->assertNull($items[0]['contenthash']);

        $this->assertSame([], pdf_parser::extract($this->pdf($this->xmp(['attestationId' => 'not-a-uuid']))));
    }

    /**
     * Files that are not PDFs, and PDFs without a Cursive link, yield nothing.
     */
    public function test_yields_nothing_for_other_files(): void {
        $this->assertSame([], pdf_parser::extract(''));
        $this->assertSame([], pdf_parser::extract('https://cursivetechnology.com/verify/' . self::OTHER_ID));
        $this->assertSame([], pdf_parser::extract($this->pdf($this->link('https://cursivetechnology.com/'))));
        $httplink = $this->link('http://cursivetechnology.com/verify/' . self::OTHER_ID);
        $this->assertSame([], pdf_parser::extract($this->pdf($httplink)));
        $notuuid = $this->link('https://cursivetechnology.com/verify/not-a-uuid');
        $this->assertSame([], pdf_parser::extract($this->pdf($notuuid)));
        // A stream that does not inflate is skipped, not fatal.
        $broken = "9 0 obj\n<< /Filter /FlateDecode /Length 5 >>\nstream\nxxxxx\nendstream\nendobj";
        $this->assertSame([], pdf_parser::extract($this->pdf($broken)));
    }

    /**
     * Attestation ids are recognised in the shape the verification site mints them.
     */
    public function test_is_attestation_id(): void {
        $this->assertTrue(pdf_parser::is_attestation_id(self::FIXTURE_ID));
        $this->assertTrue(pdf_parser::is_attestation_id(strtoupper(self::FIXTURE_ID)));
        $this->assertFalse(pdf_parser::is_attestation_id('0f1e2d3c4b5a4968877665544332211'));
        $this->assertFalse(pdf_parser::is_attestation_id(''));
    }
}
