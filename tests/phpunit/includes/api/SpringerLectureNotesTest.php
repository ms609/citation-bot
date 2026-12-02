<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . "/testBaseClass.php";

use PHPUnit\Framework\Attributes\DataProvider;

final class SpringerLectureNotesTest extends testBaseClass {

    #[DataProvider('seriesCases')]
    public function testSeries(string $value, string $expected): void {
        $this->assertSame($expected, springer_lecture_notes_series($value));
        if ($expected !== '') {
            $this->assertTrue(string_is_book_series($value));
        }
    }

    /** @return array<string, array{string, string}> */
    public static function seriesCases(): array {
        return [
            'LNCS' => ['Lecture Notes in Computer Science', 'Lecture Notes in Computer Science'],
            'LNAI' => ['Lecture Notes in Artificial Intelligence', 'Lecture Notes in Artificial Intelligence'],
            'LNBI' => ['Lecture Notes in Bioinformatics', 'Lecture Notes in Bioinformatics'],
            'case' => ['lecture notes in bioinformatics', 'Lecture Notes in Bioinformatics'],
            'combined subseries' => ['Lecture Notes in Computer Science (including subseries Lecture Notes in Artificial Intelligence and Lecture Notes in Bioinformatics)', 'Lecture Notes in Computer Science'],
            'not a series' => ['Lecture Notes in Computer Science Research', ''],
            'ambiguous abbreviation' => ['LNAI', ''],
        ];
    }

    /** @param array<string, mixed> $overrides */
    #[DataProvider('recordCases')]
    public function testEnrichment(array $overrides, string $extra, string $series, bool $expected): void {
        $doi = '10.1007/978-3-540-37258-5_1';
        $title = 'An Example Paper';
        $book = 'Intelligent Computing in Signal Processing and Pattern Recognition';
        $template = $this->make_citation('{{cite book|chapter=' . $title . '|title=' . $book . '|doi=' . $doi . $extra . '}}');
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $title . '</article_title><volume_title>' . $book .
            '</volume_title><series_title>' . $series . '</series_title></query>');
        $rest = (object) array_replace(['DOI' => $doi, 'type' => 'book-chapter', 'title' => [$title], 'container-title' => [$book, $series]], $overrides);
        $before = $template->parsed_text();
        $this->assertSame($expected, enrich_springer_lecture_notes($template, $doi, $xml, $rest));
        if ($expected) {
            $this->assertSame($series, $template->get('series'));
            $this->assertFalse(enrich_springer_lecture_notes($template, $doi, $xml, $rest));
        } else {
            $this->assertSame($before, $template->parsed_text());
        }
    }

    /** @return array<string, array{array<string, mixed>, string, string, bool}> */
    public static function recordCases(): array {
        $series = 'Lecture Notes in Artificial Intelligence';
        return [
            'matching chapter' => [[], '', $series, true],
            'matching proceedings' => [['type' => 'proceedings-article'], '', $series, true],
            'journal article' => [['type' => 'journal-article'], '', $series, false],
            'wrong DOI' => [['DOI' => '10.1007/978-3-540-37258-5_2'], '', $series, false],
            'wrong title' => [['title' => ['Other Paper']], '', $series, false],
            'wrong book' => [['container-title' => ['Other Book']], '', $series, false],
            'existing series' => [[], '|series=Other series', $series, false],
            'conflicting date' => [['issued' => (object) ['date-parts' => [[2023]]]], '|year=2024', $series, false],
            'unverified citation volume' => [[], '|volume=120', $series, false],
            'REST-only volume' => [['volume' => '120'], '', $series, false],
            'malformed volume' => [['volume' => ['120']], '', $series, false],
            'multiple containers' => [['container-title' => ['Other Book', $series]], '', $series, false],
            'malformed date' => [['issued' => (object) ['date-parts' => [[2023, 13]]]], '', $series, false],
            'conflicting periodical' => [[], '|journal=Other Journal', $series, false],
            'conflicting series placeholder' => [[], '|CITATION_BOT_PLACEHOLDER_series=Other', $series, false],
            'unverified subtitle' => [['subtitle' => ['Another title']], '', $series, false],
            'serial issue' => [['issue' => '2'], '', $series, false],
            'article locator' => [['article-number' => '3'], '', $series, false],
            'wrong publisher' => [['publisher' => 'Other'], '', $series, false],
            'wrong existing publisher' => [[], '|publisher=Other', $series, false],
            'book with issue' => [[], '|issue=12', $series, false],
            'conflicting chapter alias' => [[], '|contribution=Different Paper', $series, false],
            'impossible existing date' => [[], '|date=2024-02-30', $series, false],
            'unrelated deposited ISBN' => [['ISBN' => ['9780262033848']], '', $series, false],
            'matching DOI ISBN' => [[], '|isbn=9783540372585', $series, true],
            'unrelated citation ISBN' => [[], '|isbn=9780262033848', $series, false],
            'invalid REST ISBN' => [['ISBN' => ['bad']], '', $series, false],
            'malformed REST ISBN' => [['ISBN' => '9783540372585'], '', $series, false],
            'null REST ISBN' => [['ISBN' => null], '', $series, false],
            'noncanonical ISBN alias' => [[], '|ISBN13=9783540372585', $series, false],
            'unknown series' => [[], '', 'Other series', false],
            'malformed citation / |date=2024-00' => [[], '|date=2024-00', 'Lecture Notes in Artificial Intelligence', false],
            'malformed citation / |year=2023-02-29' => [[], '|year=2023-02-29', 'Lecture Notes in Artificial Intelligence', false],
            'malformed citation / |publication-date=2024-04-31' => [[], '|publication-date=2024-04-31', 'Lecture Notes in Artificial Intelligence', false],
            'malformed citation / |isbn=garbage' => [[], '|isbn=garbage', 'Lecture Notes in Artificial Intelligence', false],
            'malformed citation / |date=2024/12/32' => [[], '|date=2024/12/32', 'Lecture Notes in Artificial Intelligence', false],
            'malformed external metadata / null DOI' => [['DOI' => null], '', 'Lecture Notes in Artificial Intelligence', false],
            'malformed external metadata / numeric title' => [['title' => [42]], '', 'Lecture Notes in Artificial Intelligence', false],
            'malformed external metadata / scalar container' => [['container-title' => 'Intelligent Computing in Signal Processing and Pattern Recognition'], '', 'Lecture Notes in Artificial Intelligence', false],
            'malformed external metadata / null publisher' => [['publisher' => null], '', 'Lecture Notes in Artificial Intelligence', false],
            'malformed external metadata / null issue' => [['issue' => null], '', 'Lecture Notes in Artificial Intelligence', false],
            'conflicting identifiers and aliases / |work=Other Work' => [[], '|work=Other Work', 'Lecture Notes in Artificial Intelligence', false],
            'conflicting identifiers and aliases / |script-chapter=Other' => [[], '|script-chapter=Other', 'Lecture Notes in Artificial Intelligence', false],
            'conflicting identifiers and aliases / |series=Lecture Notes in Computer Science' => [[], '|series=Lecture Notes in Computer Science', 'Lecture Notes in Artificial Intelligence', false],
            'conflicting identifiers and aliases / |article-number=25' => [[], '|article-number=25', 'Lecture Notes in Artificial Intelligence', false],
            'synthetic publisher fixture / Springer Nature imprint' => [['publisher' => 'Springer Nature'], '', 'Lecture Notes in Artificial Intelligence', true],
            'synthetic publisher fixture / Springer Berlin imprint' => [['publisher' => 'Springer Berlin Heidelberg'], '', 'Lecture Notes in Artificial Intelligence', true],
            'synthetic publisher fixture / LNCS series' => [['publisher' => 'Springer'], '', 'Lecture Notes in Computer Science', true],
            'synthetic publisher fixture / LNBI series' => [['publisher' => 'Springer Singapore'], '', 'Lecture Notes in Bioinformatics', true],
        ];
    }

    public function testDuplicateSeriesCannotBypassCandidateGuard(): void {
        $doi = '10.1007/978-3-540-37258-5_1';
        $xml = new SimpleXMLElement('<query><series_title>Other series</series_title>' .
            '<series_title>Lecture Notes in Artificial Intelligence</series_title></query>');
        $this->assertTrue(springer_lecture_notes_candidate($doi, $xml));
        $this->assertFalse(springer_lecture_notes_candidate('10.1000/wrong', $xml));
    }

    public function testConflictingPublisherIsbnLists(): void {
        $doi = '10.1007/978-3-540-37258-5_1';
        $template = $this->make_citation('{{cite book|doi=' . $doi . '|isbn=9780262033848}}');
        $xml = new SimpleXMLElement('<query><isbn>9780262033848</isbn></query>');
        $this->assertFalse(springer_lecture_notes_isbn_agrees($template, $doi, $xml, (object) ['ISBN' => ['9783540372585']]));
        $this->assertTrue(springer_lecture_notes_isbn_agrees($template, $doi, $xml, (object) ['ISBN' => ['9783540372585', '9780262033848']]));
    }

    public function testBlankAndUnrelatedXmlIsbn(): void {
        $doi = '10.1007/978-3-540-37258-5_1';
        $template = $this->make_citation('{{cite book|doi=' . $doi . '}}');
        foreach (['<isbn/>', '<isbn>9780262033848</isbn>'] as $fields) {
            $this->assertFalse(springer_lecture_notes_isbn_agrees($template, $doi, new SimpleXMLElement('<query>' . $fields . '</query>'),
                (object) ['ISBN' => ['9780262033848']]));
        }
    }

    public function testExistingSeriesMustBeVerifiedBeforeGenericImport(): void {
        $doi = '10.1007/978-3-540-37258-5_1';
        $paper = 'An Example Paper';
        $book = 'Intelligent Computing in Signal Processing and Pattern Recognition';
        $series = 'Lecture Notes in Artificial Intelligence';
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper . '</article_title><volume_title>' .
            $book . '</volume_title><series_title>' . $series . '</series_title></query>');
        $rest = (object) ['DOI' => $doi, 'type' => 'book-chapter', 'title' => [$paper], 'container-title' => [$book, $series]];
        $template = $this->make_citation('{{cite book|chapter=' . $paper . '|title=' . $book . '|doi=' . $doi . '|series=' . $series . '}}');
        $this->assertSame($series, verified_springer_lecture_notes_series($template, $doi, $xml, $rest));
        $this->assertFalse(enrich_springer_lecture_notes($template, $doi, $xml, $rest));
        $template = $this->make_citation('{{cite book|chapter=' . $paper . '|title=' . $book . '|doi=' . $doi . '|series=Other Series}}');
        $this->assertSame('', verified_springer_lecture_notes_series($template, $doi, $xml, $rest));
    }

    public function testOnlyCorroboratedChecksumTypoIsRepaired(): void {
        $doi = '10.1007/978-3-540-37258-5_1';
        $paper = 'An Example Paper';
        $book = 'Intelligent Computing in Signal Processing and Pattern Recognition';
        $series = 'Lecture Notes in Artificial Intelligence';
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper . '</article_title><volume_title>' .
            $book . '</volume_title><series_title>' . $series . '</series_title><isbn>9783540372585</isbn></query>');
        $rest = (object) ['DOI' => $doi, 'type' => 'book-chapter', 'title' => [$paper], 'container-title' => [$book, $series],
            'ISBN' => ['9783540372585']];
        $template = $this->make_citation('{{cite book|chapter=' . $paper . '|title=' . $book . '|doi=' . $doi . '|isbn=9783540372580}}');
        $this->assertTrue(enrich_springer_lecture_notes($template, $doi, $xml, $rest));
        $this->assertSame(crossref_proceedings_isbn_key('9783540372585'), crossref_proceedings_isbn_key($template->get('isbn')));
        $this->assertSame($series, $template->get('series'));
        $this->assertFalse(enrich_springer_lecture_notes($template, $doi, $xml, $rest));
        $template = $this->make_citation('{{cite book|chapter=' . $paper . '|title=' . $book . '|doi=' . $doi . '|isbn=9783540372590}}');
        $before = $template->parsed_text();
        $this->assertFalse(enrich_springer_lecture_notes($template, $doi, $xml, $rest));
        $this->assertSame($before, $template->parsed_text());
        $template = $this->make_citation('{{cite book|chapter=' . $paper . '|title=' . $book . '|doi=' . $doi . '|isbn=9783540372580}}');
        $before = $template->parsed_text();
        unset($rest->ISBN);
        $this->assertFalse(enrich_springer_lecture_notes($template, $doi, $xml, $rest));
        $this->assertSame($before, $template->parsed_text());
    }

    /**
     * @param string $cited
     * @param string $xmlIsbn
     * @param array<int, mixed> $isbns
     * @param bool $expected
     */
    #[DataProvider('checksumExpansion')]
    public function testChecksumExpansion(string $cited, string $xmlIsbn, array $isbns, bool $expected): void {
        $doi = '10.1007/978-3-540-37258-5_1';
        $paper = 'An Example Paper';
        $book = 'Intelligent Computing in Signal Processing and Pattern Recognition';
        $series = 'Lecture Notes in Artificial Intelligence';
        $template = $this->make_citation('{{cite book|chapter=' . $paper . '|title=' . $book . '|doi=' . $doi . '|isbn=' . $cited . '}}');
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper . '</article_title><volume_title>' .
            $book . '</volume_title><series_title>' . $series . '</series_title>' .
            ($xmlIsbn === '' ? '' : '<isbn>' . $xmlIsbn . '</isbn>') . '</query>');
        $rest = (object) ['DOI' => $doi, 'type' => 'book-chapter', 'title' => [$paper], 'container-title' => [$book, $series], 'ISBN' => $isbns];
        $before = $template->parsed_text();
        $originalIsbn = $template->get('isbn');
        $this->assertSame($expected ? '978-3-540-37258-5' : '', springer_lecture_notes_checksum_repair($template, $doi, $xml, $rest));
        $this->assertSame($before, $template->parsed_text());
        if ($expected || $cited === '9783540372585') {
            $this->assertTrue(enrich_springer_lecture_notes($template, $doi, $xml, $rest));
            $this->assertSame($series, $template->get('series'));
            $this->assertSame(crossref_proceedings_isbn_key('9783540372585'), crossref_proceedings_isbn_key($template->get('isbn')));
            if (!$expected) {
                $this->assertSame($originalIsbn, $template->get('isbn'));
            }
            $enriched = $template->parsed_text();
            $this->assertFalse(enrich_springer_lecture_notes($template, $doi, $xml, $rest));
            $this->assertSame($enriched, $template->parsed_text());
        } else {
            $this->assertFalse(enrich_springer_lecture_notes($template, $doi, $xml, $rest));
            $this->assertSame($before, $template->parsed_text());
        }
    }

    /** @return array<string, array{string, string, array<int, mixed>, bool}> */
    public static function checksumExpansion(): array {
        return [
            'wrong check digit 1' => ['9783540372581', '9783540372585', ['9783540372585'], true],
            'wrong check digit 2' => ['9783540372582', '9783540372585', ['9783540372585'], true],
            'wrong check digit 3' => ['9783540372583', '9783540372585', ['9783540372585'], true],
            'wrong check digit 4' => ['9783540372584', '9783540372585', ['9783540372585'], true],
            'wrong check digit 6' => ['9783540372586', '9783540372585', ['9783540372585'], true],
            'wrong check digit 7' => ['9783540372587', '9783540372585', ['9783540372585'], true],
            'wrong check digit 8' => ['9783540372588', '9783540372585', ['9783540372585'], true],
            'wrong check digit 9' => ['9783540372589', '9783540372585', ['9783540372585'], true],
            'hyphenated wrong check digit' => ['978-3-540-37258-0', '9783540372585', ['9783540372585'], true],
            'spaced wrong check digit' => ['978 3 540 37258 0', '9783540372585', ['9783540372585'], true],
            'valid checksum no repair' => ['9783540372585', '9783540372585', ['9783540372585'], false],
            'different valid ISBN' => ['9780262033848', '9783540372585', ['9783540372585'], false],
            'non-numeric checksum' => ['978354037258X', '9783540372585', ['9783540372585'], false],
            'missing XML evidence' => ['9783540372580', '', ['9783540372585'], false],
            'wrong XML edition' => ['9783540372580', '9780262033848', ['9783540372585'], false],
            'malformed XML ISBN' => ['9783540372580', 'garbage', ['9783540372585'], false],
            'empty REST ISBN list' => ['9783540372580', '9783540372585', [], false],
            'two REST editions' => ['9783540372580', '9783540372585', ['9783540372585', '9780262033848'], false],
            'wrong REST edition' => ['9783540372580', '9783540372585', ['9780262033848'], false],
            'malformed REST member' => ['9783540372580', '9783540372585', [42], false],
        ];
    }
}
