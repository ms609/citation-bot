<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . "/testBaseClass.php";

use PHPUnit\Framework\Attributes\DataProvider;

final class SpringerLectureNotesIntegrationTest extends testBaseClass {
    public function testRejectedSeriesCannotImportVolumeOrYear(): void {
        $doi = '10.1007/978-3-540-37258-5_1';
        $paper = 'An Example Paper';
        $book = 'Intelligent Computing in Signal Processing and Pattern Recognition';
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper .
            '</article_title><volume_title>' . $book . '</volume_title><series_title>Lecture Notes in Computer Science</series_title>' .
            '<volume>345</volume><year>2024</year></query>');
        $rest = (object) ['DOI' => $doi, 'type' => 'book-chapter', 'title' => ['Unrelated Paper'],
            'container-title' => [$book], 'volume' => '345'];
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $paper, $book): void {
            $template = $this->make_citation('{{cite book|title=' . $book . '|chapter=' . $paper . '|doi=' . $doi . '}}');
            expand_by_doi($template, true);
            $this->assertTrue($template->blank(['series', 'volume', 'date', 'year']));
            $this->assertSame($paper, $template->get('chapter'));
            $this->assertSame($book, $template->get('title'));
        });
    }

    /**
     * @param string $extraXml
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('crossrefFallbackCases')]
    public function testRejectedTargetedRecordDoesNotFallBack(string $extraXml, array $overrides): void {
        $doi = '10.1007/978-3-540-37258-5_1';
        $paper = 'An Example Paper';
        $book = 'Intelligent Computing in Signal Processing and Pattern Recognition';
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper . '</article_title>' .
            '<volume_title>' . $book . '</volume_title>' .
            '<series_title>Lecture Notes in Computer Science</series_title><volume>345</volume><year>2024</year>' . $extraXml . '</query>');
        $rest = (object) array_replace(['DOI' => $doi, 'type' => 'book-chapter', 'title' => [$paper],
            'publisher' => 'Springer', 'container-title' => [$book], 'volume' => '345'], $overrides);
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $paper, $book): void {
            $template = $this->make_citation('{{cite book|title=' . $book . '|chapter=' . $paper . '|doi=' . $doi . '}}');
            expand_by_doi($template, true);
            $this->assertSame($paper, $template->get('chapter'));
            $this->assertSame($book, $template->get('title'));
            $this->assertTrue($template->blank(['series', 'volume', 'publisher', 'date', 'year']));
        });
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function crossrefFallbackCases(): array {
        return [
            'duplicate series' => ['<series_title>Lecture Notes in Bioinformatics</series_title>', []],
            'different DOI' => ['', ['DOI' => '10.1007/978-3-540-37258-5_2']],
            'wrong ISBN' => ['', ['ISBN' => ['9780262033848']]],
        ];
    }

    /**
     * @param string $citation
     * @param array<string, mixed> $overrides
     * @param bool $expected
     */
    #[DataProvider('partialCitationCases')]
    public function testPartialCitationSeries(string $citation, array $overrides, bool $expected): void {
        $doi = '10.1007/978-3-642-39206-1_42';
        $paper = 'Deciding the Winner of an Arbitrary Finite Poset Game is PSPACE-Complete';
        $book = 'Automata, Languages, and Programming';
        $series = 'Lecture Notes in Computer Science';
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper .
            '</article_title><volume_title>' . $book . '</volume_title><series_title>' . $series .
            '</series_title><isbn>978-3-642-39206-1</isbn><volume>7965</volume><year>2013</year></query>');
        $rest = (object) array_replace(['DOI' => $doi, 'type' => 'book-chapter', 'title' => [$paper],
            'container-title' => [$book, $series], 'publisher' => 'Springer Berlin Heidelberg', 'volume' => '7965',
            'ISBN' => ['978-3-642-39206-1']], $overrides);
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($citation, $doi, $paper, $book, $series, $expected): void {
            $template = $this->make_citation('{{' . str_replace(['PAPER', 'BOOK'], [$paper, $book], $citation) . '|doi=' . $doi . '}}');
            $originalTitle = $template->get('title');
            $originalChapter = $template->get('chapter');
            $originalIsbn = $template->get('isbn');
            expand_by_doi($template, true);
            if ($expected) {
                $this->assertSame($paper, $template->get('chapter'));
                $this->assertSame($book, $template->get('title'));
                $this->assertSame($series, $template->get('series'));
                $before = $template->parsed_text();
                // Reparse so last_searched_doi cannot short-circuit the second pass.
                $second = $this->make_citation($before);
                expand_by_doi($second, true);
                $this->assertSame($paper, $second->get('chapter'));
                $this->assertSame($book, $second->get('title'));
                $this->assertSame($series, $second->get('series'));
                foreach (['isbn', 'publisher', 'volume', 'date', 'year'] as $field) {
                    $this->assertSame($template->get($field), $second->get($field), $field);
                }
            } else {
                $this->assertSame($originalTitle, $template->get('title'));
                $this->assertSame($originalChapter, $template->get('chapter'));
                $this->assertSame($originalIsbn, $template->get('isbn'));
                $this->assertTrue($template->blank(['series', 'volume', 'publisher', 'date', 'year']));
            }
        });
    }

    public function testNonSpringerBookReviewGuardStillApplies(): void {
        $doi = '10.1234/example-review';
        $title = 'An Example Book Title';
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $title .
            '</article_title><journal_title>Example Journal</journal_title><volume>12</volume><year>2024</year></query>');
        $rest = (object) ['DOI' => $doi, 'type' => 'journal-article', 'title' => [$title],
            'container-title' => ['Example Journal'], 'volume' => '12'];
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $title, $rest): void {
            $template = $this->make_citation('{{cite book|title=' . $title . '|doi=' . $doi . '}}');
            $this->assertTrue(isCrossRefReviewConfusion($template, $rest, $doi));
            expand_by_doi($template, true);
            $this->assertSame($title, $template->get('title'));
            $this->assertSame('cite book', $template->wikiname());
            $this->assertTrue($template->blank(['chapter', 'journal', 'series', 'volume', 'date', 'year']));
        });
    }

    /** @return array<string, array{string, array<string, mixed>, bool}> */
    public static function partialCitationCases(): array {
        $book = 'Automata, Languages, and Programming';
        $series = 'Lecture Notes in Computer Science';
        return [
            'citation paper title' => ['citation|title=PAPER', [], true],
            'cite web paper title' => ['cite web|title=PAPER', [], true],
            'cite book paper title' => ['cite book|title=PAPER', [], true],
            'cite book proceedings paper title' => ['cite book|title=PAPER', ['type' => 'proceedings-article'], true],
            'cite book chapter only' => ['cite book|chapter=PAPER', [], true],
            'cite book DOI only' => ['cite book', [], true],
            'series then book containers' => ['citation|title=PAPER', ['container-title' => [$series, $book]], true],
            'book then series containers' => ['citation|title=PAPER', ['container-title' => [$book, $series]], true],
            'wrong REST DOI' => ['citation|title=PAPER', ['DOI' => '10.1007/978-3-642-39206-1_43'], false],
            'wrong REST paper' => ['cite web|title=PAPER', ['title' => ['Unrelated Paper']], false],
            'wrong REST book' => ['cite book|title=PAPER', ['container-title' => ['Unrelated Book']], false],
            'journal article with matching title' => ['cite book|title=PAPER', ['type' => 'journal-article'], false],
            'wrong cited chapter' => ['cite book|title=PAPER|chapter=Different Paper', [], false],
            'wrong cited book' => ['cite book|chapter=PAPER|title=Different Book', [], false],
            'unrelated second container' => ['citation|title=PAPER', ['container-title' => [$book, 'Other Series']], false],
            'different recognized series' => ['citation|title=PAPER', ['container-title' => [$book, 'Lecture Notes in Bioinformatics']], false],
            'duplicate book container' => ['citation|title=PAPER', ['container-title' => [$book, $book]], false],
            'wrong cited ISBN' => ['cite book|title=PAPER|isbn=9780262033848', [], false],
            'wrong cited ISBN with existing chapter' => ['cite book|title=BOOK|chapter=PAPER|isbn=9780262033848', [], false],
            'conflicting work' => ['citation|title=PAPER|work=Other Work', [], false],
        ];
    }
}
