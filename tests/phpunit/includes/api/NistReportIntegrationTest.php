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
