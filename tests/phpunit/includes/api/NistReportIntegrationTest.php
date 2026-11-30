<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . "/testBaseClass.php";

use PHPUnit\Framework\Attributes\DataProvider;

final class NistReportIntegrationTest extends testBaseClass {

    /**
     * @param string $extraXml
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('crossrefFallbackCases')]
    public function testRejectedTargetedRecordDoesNotFallBack(string $extraXml, array $overrides): void {
        $doi = '10.6028/NIST.SP.800-53r5';
        $paper = 'Security and Privacy Controls for Information Systems and Organizations';
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper . '</article_title>' .
            '<year>2020</year>' . $extraXml . '</query>');
        $rest = (object) array_replace(['DOI' => $doi, 'type' => 'report', 'title' => [$paper],
            'publisher' => 'National Institute of Standards and Technology'], $overrides);
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $paper): void {
            $template = $this->make_citation('{{cite report|title=' . $paper . '|doi=' . $doi . '}}');
            expand_by_doi($template, true);
            $this->assertSame($paper, $template->get('title'));
            $this->assertTrue($template->blank(['number', 'publisher', 'date', 'year']));
        });
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function crossrefFallbackCases(): array {
        return [
            'wrong report number' => ['', ['number' => 'NIST SP 800-53r4']],
            'wrong publisher' => ['', ['publisher' => 'Other Publisher']],
            'serial metadata' => ['', ['issue' => '2']],
        ];
    }
}
