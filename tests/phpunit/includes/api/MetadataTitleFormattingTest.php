<?php

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/testBaseClass.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class MetadataTitleFormattingTest extends testBaseClass {
    private const string DOI = '10.36808/if/2022/v148i1/166612';
    private const string EXISTING = 'Eulophia dabia - A  lesser known  Critically Endangered Terrestrial Orchid';
    private const string METADATA = '&lt;i&gt;Eulophia dabia&lt;/i&gt; - A Lesser Known Critically Endangered Terrestrial Orchid';

    #[DataProvider('equivalentTitles')]
    public function testFormattingDoesNotChangeTitleIdentity(string $left, string $right): void {
        $this->assertTrue(titles_are_similar($left, $right));
        $this->assertTrue(titles_are_similar($right, $left));
    }

    /** @return array<string, array{string, string}> */
    public static function equivalentTitles(): array {
        $long = str_repeat('A long scientific title ', 15);
        return [
            'reported title' => [self::EXISTING, self::METADATA],
            'literal HTML' => [self::EXISTING, html_entity_decode(self::METADATA)],
            'wiki italics' => ["''Eulophia dabia'' - A Lesser Known Critically Endangered Terrestrial Orchid", self::METADATA],
            'strong and emphasis' => ['The Study of Orchids', '<strong>The <em>Study</em></strong> of Orchids'],
            'bold and capitals' => ['Study of Orchids', '&lt;B&gt;STUDY&lt;/B&gt; OF ORCHIDS'],
            'long title' => [$long . 'Orchids', $long . '&lt;em&gt;Orchids&lt;/em&gt;'],
            'East Asian title' => ['日本の古典文学', '<i>日本の古典文学</i>'],
            'section label' => ['A Study Section Å', 'A Study Section <i>Å</i>'],
        ];
    }

    #[DataProvider('distinctTitles')]
    public function testFormattingDoesNotEraseIdentityDifferences(string $left, string $right): void {
        $this->assertFalse(titles_are_similar($left, $right));
        $this->assertFalse(titles_are_similar($right, $left));
    }

    /** @return array<string, array{string, string}> */
    public static function distinctTitles(): array {
        return [
            'different section letters' => ['Introduction to Medicine Section Å', 'Introduction to Medicine Section <i>A</i>'],
            'different section numerals' => ['Study Part <b>II</b>', 'Study Part I'],
            'different years' => ['Annual Report <em>2019</em>', 'Annual Report 2020'],
            'different diseases' => ['Hepatitis <i>C</i>', 'Hepatitis D'],
            'different scripts' => ['日本の古典文学第一章物語', '<i>日本の古典文学第二章物語</i>'],
            'different math content' => ['The proof of <math>x+100</math>', 'The proof of <math>y-999</math>'],
        ];
    }

    public function testNegotiatedDoiRepairsResearchGateJournalWithEscapedItalics(): void {
        $url = 'https://www.researchgate.net/publication/358266175';
        $template = $this->make_citation('{{cite journal|last=Joshi|first=Bhavana|title=' . self::EXISTING .
            '|url=' . $url . '|journal=ResearchGate|date=February 2022|volume=148|pages=83–87|doi=' . self::DOI . '}}');
        $original_title = $template->get('title');
        process_doi_json($template, self::DOI, [
            'DOI' => self::DOI,
            'type' => 'article-journal',
            'title' => [self::METADATA],
            'container-title' => ['Indian Forester'],
        ]);
        $this->assertSame('Indian Forester', $template->get('journal'));
        $this->assertSame('ResearchGate', $template->get('via'));
        $this->assertSame($original_title, $template->get('title'));
        $this->assertSame($url, $template->get('url'));
        $this->assertSame('83–87', $template->get('pages'));
    }

    public function testCrossrefOpenUrlRepairsResearchGateJournalWithEscapedItalics(): void {
        $url = 'https://www.researchgate.net/publication/358266175';
        $template = $this->make_citation('{{cite journal|title=' . self::EXISTING . '|doi=' . self::DOI .
            '|url=' . $url . '|journal=ResearchGate}}');
        $record = new SimpleXMLElement('<query><doi>' . self::DOI . '</doi><article_title>' .
            htmlspecialchars(self::METADATA, ENT_XML1, 'UTF-8') .
            '</article_title><journal_title>Indian Forester</journal_title></query>');
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'query_crossref' => $record,
            'query_crossref_newapi' => (object) ['DOI' => self::DOI, 'type' => 'journal-article'],
        ], function () use ($template, $url): void {
            expand_by_doi($template);
            $this->assertSame('Indian Forester', $template->get('journal'));
            $this->assertSame('ResearchGate', $template->get('via'));
            $this->assertSame($url, $template->get('url'));
        });
    }
}
