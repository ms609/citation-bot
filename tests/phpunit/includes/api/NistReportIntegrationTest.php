<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . "/testBaseClass.php";

use PHPUnit\Framework\Attributes\DataProvider;

final class NistReportIntegrationTest extends testBaseClass {

    public function testVerifiedIdentifierOnlyReportDuringPageProcessing(): void {
        $doi = '10.6028/NIST.SP.800-53r5';
        $title = 'Security and Privacy Controls for Information Systems and Organizations';
        $xml = '<query><doi type="report-paper_title">' . $doi . '</doi><volume_title>' . $title .
            '</volume_title><year media_type="online">2020</year></query>';
        $rest = (object) ['DOI' => $doi, 'type' => 'report', 'title' => [$title],
            'publisher' => 'National Institute of Standards and Technology', 'issued' => (object) ['date-parts' => [[2020, 9, 23]]]];
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => static fn (): SimpleXMLElement => new SimpleXMLElement($xml), 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $title): void {
            foreach (['cite report' => 'NIST SP 800-53, Rev. 5', 'cite web' => ''] as $name => $number) {
                $template = $this->process_citation('{{' . $name . '|doi=' . $doi . '}}');
                $this->assertSame($name, $template->wikiname());
                $this->assertSame($doi, $template->get('doi'));
                $this->assertSame($title, $template->get('title'));
                $this->assertSame($number, $template->get('number'));
                $this->assertSame('2020', $template->get('date'));
                $this->assertTrue($template->blank('chapter'));
            }
        });
    }

    /**
     * @param string $name
     * @param array<string, mixed>|null $rest_overrides
     * @param string $extra
     * @param bool $rebuild
     */
    #[DataProvider('cookieAbsentReportCases')]
    public function testCookieAbsentReportRebuild(string $name, ?array $rest_overrides, string $extra, bool $rebuild): void {
        $doi = '10.6028/NIST.SP.800-53r5';
        $paper = 'Security and Privacy Controls for Information Systems and Organizations';
        $publisher = 'National Institute of Standards and Technology';
        $url = 'https://example.com/action/cookieAbsent';
        $xml = '<query><doi type="report-paper_title">' . $doi . '</doi><volume_title>' . $paper .
            '</volume_title><year media_type="online">2020</year></query>';
        $rest = $rest_overrides === null ? new stdClass() : (object) array_replace([
            'DOI' => $doi, 'title' => [$paper], 'type' => 'report', 'publisher' => $publisher,
            'issued' => (object) ['date-parts' => [[2020, 9, 23]]],
        ], $rest_overrides);
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => static fn (): SimpleXMLElement => new SimpleXMLElement($xml), 'query_crossref_newapi' => $rest,
        ], function () use ($name, $doi, $paper, $publisher, $url, $extra, $rebuild): void {
            $input = '{{' . $name . '|doi=' . $doi . '|url=' . $url . $extra . '}}';
            $before = $this->make_citation($input);
            $citation = $this->process_citation($input);
            $this->assertSame($doi, $citation->get('doi'));
            if (!$rebuild) {
                $this->assertSame($url, $citation->get('url'));
                foreach (['title', 'publisher', 'number', 'chapter-url', 'date', 'year', 'isbn', 'volume'] as $field) {
                    $this->assertSame($before->get($field), $citation->get($field));
                }
                return;
            }
            $this->assertSame($name === 'cite web' ? 'cite document' : $name, $citation->wikiname());
            $this->assertSame($paper, $citation->get('title'));
            $this->assertSame($publisher, $citation->get('publisher'));
            if ($before->has('year')) {
                $this->assertSame($before->get('year'), $citation->get('year'));
                $this->assertTrue($citation->blank('date'));
            } else {
                $this->assertSame($before->get('date') ?: '2020', $citation->get('date'));
            }
            $this->assertSame($name === 'cite report' ? 'NIST SP 800-53, Rev. 5' : '', $citation->get('number'));
            $this->assertTrue($citation->blank(['url', 'chapter']));
        });
    }

    /** @return array<string, array{string, array<string, mixed>|null, string, bool}> */
    public static function cookieAbsentReportCases(): array {
        return [
            'verified report' => ['cite report', [], '', true],
            'verified report cited as a web page' => ['cite web', [], '', true],
            'original publisher and edition agree' => ['cite report', [],
                '|number=NIST SP 800-53, Rev. 5|publisher=National Institute of Standards and Technology', true],
            'conflicting original publication year' => ['cite report', [], '|year=2019', false],
            'conflicting original publication date' => ['cite report', [], '|date=2020-09-24', false],
            'matching original publication date' => ['cite report', [], '|date=2020-09-23', true],
            'matching original publication year' => ['cite report', [], '|year=2020', true],
            'access date is unrelated to publication' => ['cite report', [], '|access-date=2025-01-01', true],
            'uncorroborated original ISBN' => ['cite report', [], '|isbn=9780262033848', false],
            'uncorroborated original volume' => ['cite report', [], '|volume=4', false],
            'missing REST' => ['cite report', null, '', false],
            'conflicting REST DOI' => ['cite report', ['DOI' => '10.6028/NIST.SP.800-53r4'], '', false],
            'conflicting REST title' => ['cite report', ['title' => ['An Unrelated Report']], '', false],
            'conflicting original title' => ['cite report', [], '|title=An Unrelated Report', false],
            'conflicting original edition' => ['cite report', [], '|number=NIST SP 800-53, Rev. 4', false],
            'conflicting original publisher' => ['cite report', [], '|publisher=Other Publisher', false],
            'conflicting encoded PDF on default port' => ['cite report', [],
                '|chapter-url=//nvlpubs.nist.gov:443/nistpubs/SpecialPublications/%4EIST.SP.800-53r4.pdf', false],
            'conflicting original PDF link' => ['cite report', [],
                '|chapter-url=https://nvlpubs.nist.gov/nistpubs/SpecialPublications/NIST.SP.800-53r4.pdf', false],
        ];
    }

    /**
     * @param string $extraXml
     * @param array<string, mixed> $overrides
     * @param string $name
     * @param string $extraCitation
     */
    #[DataProvider('crossrefFallbackCases')]
    public function testRejectedTargetedRecordDoesNotFallBack(string $extraXml, array $overrides, string $name = 'cite report', string $extraCitation = ''): void {
        $doi = '10.6028/NIST.SP.800-53r5';
        $paper = 'Security and Privacy Controls for Information Systems and Organizations';
        $xml = new SimpleXMLElement('<query><doi type="report-paper_title">' . $doi . '</doi><volume_title>' . $paper . '</volume_title>' .
            '<year>2020</year>' . $extraXml . '</query>');
        $rest = (object) array_replace(['DOI' => $doi, 'type' => 'report', 'title' => [$paper],
            'publisher' => 'National Institute of Standards and Technology'], $overrides);
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $paper, $name, $extraCitation): void {
            $template = $this->process_citation('{{' . $name . '|title=' . $paper . '|doi=' . $doi . $extraCitation . '}}');
            $this->assertSame($paper, $template->get('title'));
            $this->assertTrue($template->blank(['number', 'publisher', 'date', 'year']));
        });
    }

    /** @return array<string, array{string, array<string, mixed>, 2?: string, 3?: string}> */
    public static function crossrefFallbackCases(): array {
        return [
            'wrong report number' => ['', ['number' => 'NIST SP 800-53r4']],
            'wrong publisher' => ['', ['publisher' => 'Other Publisher']],
            'serial metadata' => ['', ['issue' => '2']],
            'conflicting component title' => ['<article_title>Other Report</article_title>', []],
            'ambiguous report title' => ['<volume_title>Other Report</volume_title>', []],
            'wrong publisher in cite web' => ['', ['publisher' => 'Other Publisher'], 'cite web'],
            'wrong publisher in CS2' => ['', ['publisher' => 'Other Publisher'], 'citation'],
            'wrong revision in native PDF link' => [
                '', [], 'cite web', '|url=https://nvlpubs.nist.gov/nistpubs/SpecialPublications/NIST.SP.800-53r4.pdf',
            ],
        ];
    }
}
