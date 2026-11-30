<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . "/testBaseClass.php";

use PHPUnit\Framework\Attributes\DataProvider;

final class AclProceedingsIntegrationTest extends testBaseClass {
    public function testVerifiedIsbnlessPaperThroughDoiExpansion(): void {
        $doi = '10.18653/v1/2022.acl-long.220';
        $paper = 'An Example Paper';
        $book = 'Proceedings of the Example Conference';
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper .
            '</article_title><volume_title>' . $book . '</volume_title></query>');
        $rest = (object) ['DOI' => $doi, 'type' => 'proceedings-article', 'title' => [$paper],
            'container-title' => [$book], 'publisher' => 'Association for Computational Linguistics'];
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $paper, $book): void {
            $template = $this->make_citation('{{cite journal|title=' . $paper . '|journal=' . $book .
                '|doi=' . $doi . '|last=Example|first=Author|year=2022|url=https://aclanthology.org/2022.acl-long.220/}}');
            expand_by_doi($template, true);
            $this->assertSame('cite book', $template->wikiname());
            $this->assertSame($paper, $template->get('chapter'));
            $this->assertSame($book, $template->get('title'));
            $this->assertSame('Example', $template->get('last'));
            $this->assertSame('Author', $template->get('first'));
            $this->assertSame('2022', $template->year());
            $this->assertSame('https://aclanthology.org/2022.acl-long.220/', $template->get('chapter-url'));
            $this->assertTrue($template->blank('isbn'));
        });
    }

    /**
     * @param string $extraXml
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('crossrefFallbackCases')]
    public function testRejectedTargetedRecordDoesNotFallBack(string $extraXml, array $overrides): void {
        $doi = '10.18653/v1/2022.acl-long.220';
        $paper = 'An Example Paper';
        $book = 'Proceedings of the Example Conference';
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper . '</article_title>' .
            '<volume_title>' . $book . '</volume_title>' .
            '<year>2022</year>' . $extraXml . '</query>');
        $rest = (object) array_replace(['DOI' => $doi, 'type' => 'proceedings-article', 'title' => [$paper],
            'publisher' => 'Association for Computational Linguistics', 'container-title' => [$book]], $overrides);
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $paper, $book): void {
            $template = $this->make_citation('{{cite journal|title=' . $paper . '|journal=' . $book . '|doi=' . $doi . '}}');
            expand_by_doi($template, true);
            $this->assertSame('cite journal', $template->wikiname());
            $this->assertSame($paper, $template->get('title'));
            $this->assertSame($book, $template->get('journal'));
            $this->assertTrue($template->blank(['chapter', 'publisher', 'date', 'year']));
        });
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function crossrefFallbackCases(): array {
        return [
            'wrong publisher' => ['', ['publisher' => 'Other Publisher']],
            'contradictory DOI' => ['', ['DOI' => '10.18653/v1/2022.acl-long.221']],
            'unexpected issue' => ['<issue>2</issue>', []],
        ];
    }
}
