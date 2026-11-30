<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . "/testBaseClass.php";

use PHPUnit\Framework\Attributes\DataProvider;

final class AclProceedingsTest extends testBaseClass {

    #[DataProvider('doiCases')]
    public function testDoi(string $doi, bool $expected): void {
        $this->assertSame($expected, acl_anthology_paper_doi($doi));
    }

    /** @return array<string, array{string, bool}> */
    public static function doiCases(): array {
        return [
            'modern with v1' => ['10.18653/v1/2022.acl-long.220', true],
            'modern without v1' => ['10.18653/2026.acl-long.1', true],
            'older paper' => ['10.18653/v1/P19-1012', true],
            'volume' => ['10.18653/v1/2022.acl-long.0', false],
            'legacy volume' => ['10.18653/v1/P19-1000', false],
            'foreign prefix' => ['10.1000/2022.acl-long.220', false],
            'malformed path' => ['10.18653/v1/2022.acl-long.220/pdf', false],
        ];
    }

    /** @param array<string, mixed> $overrides */
    #[DataProvider('recordCases')]
    public function testIsbnlessClassifier(array $overrides, string $xml_extra, string $extra, bool $expected): void {
        $doi = '10.18653/v1/2022.acl-long.220';
        $paper = 'An Example Paper';
        $book = 'Proceedings of the Example Conference';
        $template = $this->make_citation('{{cite journal|title=' . $paper . '|journal=' . $book . '|doi=' . $doi . $extra . '}}');
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper . '</article_title><volume_title>' .
            $book . '</volume_title>' . $xml_extra . '</query>');
        $record = (object) array_replace(['DOI' => $doi, 'type' => 'proceedings-article', 'title' => [$paper],
            'container-title' => [$book], 'publisher' => 'Association for Computational Linguistics'], $overrides);
        $before = $template->parsed_text();
        $this->assertSame($expected, verified_acl_isbnless_proceedings($template, $doi, $xml, $record) !== null);
        $this->assertSame($before, $template->parsed_text());
        if ($expected) {
            $this->assertTrue(convert_acl_isbnless_proceedings($template, $doi, $xml, $record));
            $this->assertSame('cite book', $template->wikiname());
            $this->assertSame($paper, $template->get('chapter'));
            $this->assertSame($book, $template->get('title'));
            $this->assertTrue($template->blank('isbn'));
            $this->assertSame('Association for Computational Linguistics', $template->get('publisher'));
        }
    }

    /** @return array<string, array{array<string, mixed>, string, string, bool}> */
    public static function recordCases(): array {
        return [
            'matching paper' => [[], '', '', true],
            'wrong DOI' => [['DOI' => '10.18653/v1/2022.acl-long.221'], '', '', false],
            'wrong type' => [['type' => 'journal-article'], '', '', false],
            'wrong publisher' => [['publisher' => 'Other'], '', '', false],
            'wrong title' => [['title' => ['Other Paper']], '', '', false],
            'wrong volume' => [['container-title' => ['Other Proceedings']], '', '', false],
            'ISBN present' => [[], '<isbn>9780262033848</isbn>', '', false],
            'REST ISBN present' => [['ISBN' => ['9780262033848']], '', '', false],
            'ISSN present' => [[], '<issn>2640-3498</issn>', '', false],
            'REST ISSN present' => [['ISSN' => ['2640-3498']], '', '', false],
            'existing ISBN' => [[], '', '|isbn=9780262033848', false],
            'existing volume' => [[], '', '|volume=2', false],
            'serial type' => [['type' => 'journal-article'], '<journal_title>Transactions</journal_title>', '', false],
            'REST issue' => [['issue' => '1'], '', '', false],
            'REST article number' => [['article-number' => '42'], '', '', false],
            'REST typed ISBN' => [['isbn-type' => [(object) ['value' => '9780262033848', 'type' => 'print']]], '', '', false],
            'REST typed ISSN' => [['issn-type' => [(object) ['value' => '2640-3498', 'type' => 'print']]], '', '', false],
            'archived URL' => [[], '', '|archive-url=https://example.org/', false],
            'chapter conflict' => [[], '', '|chapter=Other', false],
            'date conflict' => [['issued' => (object) ['date-parts' => [[2023]]]], '<year>2024</year>', '', false],
            'pages conflict' => [['page' => '12-15'], '<first_page>10</first_page><last_page>15</last_page>', '', false],
            'wrong official URL' => [[], '', '|url=https://aclanthology.org/2022.acl-long.221/', false],
            'wrong resolver' => [[], '', '|url=https://doi.org/10.18653%2Fv1%2F2022.acl-long.221', false],
            'impossible date' => [[], '<year>2022</year>', '|date=2022-02-30', false],
            'conflicting page aliases' => [[], '<first_page>10</first_page><last_page>20</last_page>', '|page=11|pages=15-16', false],
            'non-numeric at' => [[], '', '|at=Appendix XYZ', false],
            'wrong XML publisher' => [[], '<publisher>Other Publisher</publisher>', '', false],
            'matching paper URL' => [[], '', '|url=https://aclanthology.org/2022.acl-long.220/', true],
            'author preserved' => [[], '', '|last=Example|first=Author', true],
            'existing matching publisher' => [[], '', '|publisher=Association for Computational Linguistics', true],
            'conference alias' => [[], '', '|conferenceurl=https://example.org/', false],
            'issue placeholder' => [[], '', '|CITATION_BOT_PLACEHOLDER_issue=2', false],
            'series placeholder' => [[], '', '|CITATION_BOT_PLACEHOLDER_series=Other', false],
            'conflicting book title' => [[], '', '|book-title=Other', false],
            'chapter translation' => [[], '', '|trans-chapter=Other', false],
            'orphan chapter access' => [[], '', '|chapter-url-access=subscription', false],
            'existing title link' => [[], '', '|title-link=Other', false],
            'existing publisher' => [[], '', '|publisher=Other', false],
            'malformed citation / |date=2022-00' => [[], '', '|date=2022-00', false],
            'malformed citation / |publication-date=2022-04-31' => [[], '', '|publication-date=2022-04-31', false],
            'malformed citation / |year=2022-02-29' => [[], '', '|year=2022-02-29', false],
            'malformed citation / |p=unknown' => [[], '', '|p=unknown', false],
            'malformed citation / |pp=25-10' => [[], '', '|pp=25-10', false],
            'malformed external metadata / null publisher' => [['publisher' => null], '', '', false],
            'malformed external metadata / scalar title' => [['title' => 'An Example Paper'], '', '', false],
            'malformed external metadata / empty container' => [['container-title' => []], '', '', false],
            'malformed external metadata / null ISBN' => [['ISBN' => null], '', '', false],
            'malformed external metadata / null volume' => [['volume' => null], '', '', false],
            'conflicting identifiers and aliases / |chapterurl=https://aclanthology.org/2022.acl-long.221/' => [[], '', '|chapterurl=https://aclanthology.org/2022.acl-long.221/', false],
            'conflicting identifiers and aliases / |periodical=Other' => [[], '', '|periodical=Other', false],
            'conflicting identifiers and aliases / |p=12|pp=13' => [[], '', '|p=12|pp=13', false],
            'conflicting identifiers and aliases / |script-journal=Other' => [[], '', '|script-journal=Other', false],
            'synthetic publisher fixture / publisher XML confirmation' => [[], '<publisher>Association for Computational Linguistics</publisher>', '', true],
            'synthetic publisher fixture / empty typed ISBN collection' => [['ISBN' => [], 'isbn-type' => []], '', '', true],
            'synthetic publisher fixture / matching publication year' => [['issued' => (object) ['date-parts' => [[2022]]]], '<year>2022</year>', '|year=2022', true],
        ];
    }

    public function testEmptyIsbnIsNotAnOptIn(): void {
        $template = $this->make_citation('{{cite journal|title=An Example Paper|journal=Proceedings of the Example Conference}}');
        $before = $template->parsed_text();
        $this->assertFalse($template->convert_verified_proceedings_atomically('An Example Paper', 'Proceedings of the Example Conference', ''));
        $this->assertSame($before, $template->parsed_text());
    }

    public function testNullIsbnConversionDoesNotDiscardAnExistingIsbn(): void {
        $template = $this->make_citation('{{cite journal|title=An Example Paper|journal=Proceedings of the Example Conference|isbn=9780262033848}}');
        $before = $template->parsed_text();
        $this->assertFalse($template->convert_verified_acl_proceedings_atomically('10.18653/v1/2022.acl-long.220', new SimpleXMLElement('<query/>'), new stdClass()));
        $this->assertSame($before, $template->parsed_text());
    }

    #[DataProvider('rollbackExpansion')]
    public function testRollbackExpansion(string $extra): void {
        $doi = '10.18653/v1/2022.acl-long.220';
        $paper = 'An Example Paper';
        $book = 'Proceedings of the Example Conference';
        $template = $this->make_citation('{{cite journal|title=' . $paper . '|journal=' . $book . '|doi=' . $doi . $extra . '}}');
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper . '</article_title><volume_title>' . $book . '</volume_title></query>');
        $rest = (object) ['DOI' => $doi, 'type' => 'proceedings-article', 'title' => [$paper], 'container-title' => [$book],
            'publisher' => 'Association for Computational Linguistics'];
        $before = $template->parsed_text();
        $this->assertFalse(convert_acl_isbnless_proceedings($template, $doi, $xml, $rest));
        $this->assertSame('cite journal', $template->wikiname());
        $this->assertSame($before, $template->parsed_text());
    }

    /** @return array<string, array{string}> */
    public static function rollbackExpansion(): array {
        return [
            '|archive-date=2022-12-01' => ['|archive-date=2022-12-01'],
            '|url-status=dead' => ['|url-status=dead'],
            '|trans-title=Translation' => ['|trans-title=Translation'],
            '|chapter-format=PDF' => ['|chapter-format=PDF'],
            '|script-title=Other' => ['|script-title=Other'],
            '|eissn=1234-5678' => ['|eissn=1234-5678'],
        ];
    }
}
