<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/testBaseClass.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class SpringerChapterRecoveryTest extends testBaseClass {
    private const string DOI = '10.1007/978-3-540-78646-7_75';
    private const string PAPER = 'Automatic Vandalism Detection in Wikipedia';
    private const string BOOK = 'Advances in Information Retrieval';
    private const string SERIES = 'Lecture Notes in Computer Science';

    /**
     * Publisher-backed bibliographic values, not a captured live Crossref response.
     * @param array<string, mixed>|null $overrides Null models the unavailable REST record.
     */
    #[DataProvider('recoveryCases')]
    public function testRecovery(?array $overrides, string $xmlExtra, string $citationExtra, bool $expected): void {
        $xml = new SimpleXMLElement('<query><doi>' . self::DOI . '</doi><article_title>' . self::PAPER .
            '</article_title><volume_title>' . self::BOOK . '</volume_title><series_title>' . self::SERIES .
            '</series_title><isbn type="print">978-3-540-78645-0</isbn><year>2008</year><volume>4956</volume>' .
            '<first_page>663</first_page><last_page>668</last_page>' . $xmlExtra . '</query>');
        $rest = $overrides === null ? new stdClass() : (object) array_replace([
            'DOI' => self::DOI, 'type' => 'book-chapter', 'title' => [self::PAPER],
            'container-title' => [self::BOOK, self::SERIES], 'publisher' => 'Springer Berlin Heidelberg',
            'ISBN' => ['978-3-540-78645-0', '978-3-540-78646-7'], 'volume' => '4956',
            'issued' => (object) ['date-parts' => [[2008]]], 'page' => '663-668',
        ], $overrides);
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($citationExtra, $expected): void {
            $template = $this->make_citation('{{cite web|s2cid=1090322|doi=' . self::DOI . $citationExtra . '}}');
            $before = $template->parsed_text();
            expand_by_doi($template, true);
            if ($expected) {
                $this->assertSame('cite book', $template->wikiname());
                $this->assertSame(self::PAPER, $template->get('chapter'));
                $this->assertSame(self::BOOK, $template->get('title'));
                $this->assertSame(self::DOI, $template->get('doi'));
                $this->assertSame('1090322', $template->get('s2cid'));
                $this->assertTrue($template->blank(['series', 'isbn', 'publisher', 'volume', 'year', 'date', 'pages', 'page', 'journal']));
                $after = $template->parsed_text();
                $second = $this->make_citation($after);
                expand_by_doi($second, true);
                $this->assertSame($after, $second->parsed_text());
            } else {
                $this->assertSame('cite web', $template->wikiname());
                $this->assertSame($before, $template->parsed_text());
            }
        });
    }

    /** @return array<string, array{array<string, mixed>|null, string, string, bool}> */
    public static function recoveryCases(): array {
        return [
            'REST unavailable' => [null, '', '', true],
            'REST unavailable with access flag' => [null, '', '|doi-access=free', true],
            'conflicting valid ISBN blocks recovery' => [['ISBN' => ['9780262033848']], '', '', false],
            'matching print but not electronic ISBN' => [['ISBN' => ['978-3-540-78645-0']], '', '', false],
            'contradictory typed electronic ISBN' => [['isbn-type' => [(object) ['type' => 'electronic', 'value' => '9780262033848']]], '', '', false],
            'contradictory typed electronic ISBN during limited recovery' => [[
                'isbn-type' => [(object) ['type' => 'electronic', 'value' => '9780262033848']], 'volume' => '9999',
            ], '', '', false],
            'matching typed electronic ISBN during limited recovery' => [[
                'isbn-type' => [(object) ['type' => 'electronic', 'value' => '9783540786467']], 'volume' => '9999',
            ], '', '', true],
            'typed print and electronic ISBN during limited recovery' => [[
                'isbn-type' => [(object) ['type' => 'print', 'value' => '9783540786450'],
                    (object) ['type' => 'electronic', 'value' => '9783540786467']], 'volume' => '9999',
            ], '', '', true],
            'typed print ISBN absent from the flat list during limited recovery' => [[
                'isbn-type' => [(object) ['type' => 'print', 'value' => '9780262033848'],
                    (object) ['type' => 'electronic', 'value' => '9783540786467']], 'volume' => '9999',
            ], '', '', false],
            'conflicting duplicate electronic ISBNs' => [[
                'isbn-type' => [(object) ['type' => 'electronic', 'value' => '9783540786467'],
                    (object) ['type' => 'electronic', 'value' => '9780262033848']],
            ], '', '', false],
            'malformed typed ISBN list' => [['isbn-type' => '9783540786467'], '', '', false],
            'malformed typed electronic ISBN' => [['isbn-type' => [(object) ['type' => 'electronic', 'value' => 'bad']]], '', '', false],
            'conflicting optional volume not imported' => [['volume' => '9999'], '', '', true],
            'conflicting optional pages not imported' => [['page' => '100-105'], '', '', true],
            'conflicting optional date not imported' => [['issued' => (object) ['date-parts' => [[2009]]]], '', '', true],
            'malformed optional ISBN not imported' => [['ISBN' => ['bad']], '', '', true],
            'REST wrong DOI' => [['DOI' => '10.1007/978-3-540-78646-7_74'], '', '', false],
            'REST missing DOI' => [['DOI' => null], '', '', false],
            'REST journal article' => [['type' => 'journal-article'], '', '', false],
            'REST malformed type' => [['type' => ['book-chapter']], '', '', false],
            'REST wrong title' => [['title' => ['Unrelated Paper']], '', '', false],
            'REST malformed title' => [['title' => [42]], '', '', false],
            'REST wrong book' => [['container-title' => ['Unrelated Book']], '', '', false],
            'REST wrong series' => [['container-title' => [self::BOOK, 'Lecture Notes in Bioinformatics']], '', '', false],
            'REST subtitle' => [['subtitle' => ['Unverified subtitle']], '', '', false],
            'REST publisher conflict' => [['publisher' => 'Unrelated Publisher'], '', '', false],
            'REST null publisher' => [['publisher' => null], '', '', false],
            'REST issue' => [['issue' => '2'], '', '', false],
            'REST article number' => [['article-number' => '7'], '', '', false],
            'duplicate XML DOI' => [null, '<doi>' . self::DOI . '</doi>', '', false],
            'duplicate XML title' => [null, '<article_title>Other Paper</article_title>', '', false],
            'duplicate XML series' => [null, '<series_title>Lecture Notes in Bioinformatics</series_title>', '', false],
            'XML journal conflict' => [null, '<journal_title>Other Journal</journal_title>', '', false],
            'XML issue conflict' => [null, '<issue>2</issue>', '', false],
            'existing title' => [null, '', '|title=Other Paper', false],
            'existing URL' => [null, '', '|url=https://example.test/paper', false],
            'existing ISBN' => [null, '', '|isbn=9780262033848', false],
            'existing author' => [null, '', '|last=Other', false],
            'existing comment' => [null, '', '|title=<!-- retain -->', false],
            'REST missing type' => [['type' => null], '', '', false],
            'REST missing paper' => [['title' => null], '', '', false],
            'REST scalar paper' => [['title' => self::PAPER], '', '', false],
            'REST associative paper' => [['title' => ['paper' => self::PAPER]], '', '', false],
            'REST duplicate paper' => [['title' => [self::PAPER, self::PAPER]], '', '', false],
            'REST missing container' => [['container-title' => null], '', '', false],
            'REST scalar container' => [['container-title' => self::BOOK], '', '', false],
            'REST associative container' => [['container-title' => ['book' => self::BOOK]], '', '', false],
            'REST duplicate container' => [['container-title' => [self::BOOK, self::BOOK]], '', '', false],
            'REST series only' => [['container-title' => [self::SERIES]], '', '', false],
            'REST three containers' => [['container-title' => [self::BOOK, self::SERIES, 'Other']], '', '', false],
            'REST numeric container' => [['container-title' => [self::BOOK, 42]], '', '', false],
            'REST malformed subtitle' => [['subtitle' => null], '', '', false],
            'REST malformed publisher' => [['publisher' => ['Springer']], '', '', false],
            'REST empty issue' => [['issue' => null], '', '', false],
            'REST empty article number' => [['article-number' => null], '', '', false],
            'REST malformed volume' => [['volume' => ['4956']], '', '', true],
            'REST malformed pages' => [['page' => [663, 668]], '', '', true],
            'REST malformed year' => [['issued' => (object) ['date-parts' => [[2008, 13]]]], '', '', true],
            'REST malformed ISBN list' => [['ISBN' => '978-3-540-78646-7'], '', '', true],
            'REST reversed containers with invalid volume' => [['container-title' => [self::SERIES, self::BOOK], 'volume' => '9999'], '', '', true],
            'REST proceedings with invalid volume' => [['type' => 'proceedings-article', 'volume' => '9999'], '', '', true],
            'duplicate XML book' => [null, '<volume_title>Other Book</volume_title>', '', false],
            'empty XML journal' => [null, '<journal_title/>', '', false],
            'empty XML issue' => [null, '<issue/>', '', false],
            'existing journal' => [null, '', '|journal=Other Journal', false],
            'existing chapter' => [null, '', '|chapter=Other Chapter', false],
            'existing date' => [null, '', '|year=2008', false],
            'existing series' => [null, '', '|series=' . self::SERIES, false],
            'existing ref' => [null, '', '|ref=none', true],
            'existing website' => [null, '', '|website=Other', false],
            'existing archive URL' => [null, '', '|archive-url=https://example.test/archive', false],
        ];
    }

    /** @return array<string, array{string, string, string, string}> */
    public static function invalidOpenUrlIdentityCases(): array {
        $doi = '<doi>' . self::DOI . '</doi>';
        $paper = '<article_title>' . self::PAPER . '</article_title>';
        $book = '<volume_title>' . self::BOOK . '</volume_title>';
        $series = '<series_title>' . self::SERIES . '</series_title>';
        return [
            'missing DOI' => ['', $paper, $book, $series],
            'wrong DOI' => ['<doi>10.1007/978-3-540-78646-7_74</doi>', $paper, $book, $series],
            'missing paper' => [$doi, '', $book, $series],
            'empty paper' => [$doi, '<article_title/>', $book, $series],
            'missing book' => [$doi, $paper, '', $series],
            'empty book' => [$doi, $paper, '<volume_title/>', $series],
            'missing series' => [$doi, $paper, $book, ''],
            'unknown series' => [$doi, $paper, $book, '<series_title>Unknown Series</series_title>'],
            'identical titles' => [$doi, $paper, '<volume_title>' . self::PAPER . '</volume_title>', $series],
            'nested paper' => [$doi, '<article_title>' . self::PAPER . '<unexpected/></article_title>', $book, $series],
            'nested book' => [$doi, $paper, '<volume_title>' . self::BOOK . '<unexpected/></volume_title>', $series],
            'nested series' => [$doi, $paper, $book, '<series_title>' . self::SERIES . '<unexpected/></series_title>'],
            'nested DOI' => ['<doi>' . self::DOI . '<unexpected/></doi>', $paper, $book, $series],
            'namespaced nested paper' => [$doi, '<article_title>' . self::PAPER . '<x:unexpected xmlns:x="urn:test"/></article_title>', $book, $series],
            'escaped HTML' => [$doi, '<article_title>&lt;b&gt;Example&lt;/b&gt;</article_title>', $book, $series],
            'double escaped HTML' => [$doi, '<article_title>&amp;lt;b&amp;gt;Example&amp;lt;/b&amp;gt;</article_title>', $book, $series],
            'escaped pipe' => [$doi, '<article_title>Example&amp;#124;title</article_title>', $book, $series],
            'escaped template' => [$doi, '<article_title>&amp;#123;&amp;#123;Example&amp;#125;&amp;#125;</article_title>', $book, $series],
            'wikilink' => [$doi, '<article_title>[[Example]]</article_title>', $book, $series],
            'external link' => [$doi, '<article_title>[https://example.test Example]</article_title>', $book, $series],
            'unbalanced bracket' => [$doi, '<article_title>Example [title</article_title>', $book, $series],
            'newline' => [$doi, '<article_title>Example&#10;title</article_title>', $book, $series],
            'bidi control' => [$doi, '<article_title>Example&#x202E;title</article_title>', $book, $series],
            'zero width control' => [$doi, '<article_title>Example&#x200B;title</article_title>', $book, $series],
            'triple escaped markup' => [$doi, '<article_title>&amp;amp;lt;b&amp;amp;gt;Example</article_title>', $book, $series],
            'placeholder' => [$doi, '<article_title>CITATION_BOT_PLACEHOLDER_TEMPLATE 1</article_title>', $book, $series],
        ];
    }

    #[DataProvider('invalidOpenUrlIdentityCases')]
    public function testRecoveryRejectsInvalidOpenUrlIdentity(string $doi, string $paper, string $book, string $series): void {
        $xml = new SimpleXMLElement('<query>' . $doi . $paper . $book . $series . '</query>');
        $template = $this->make_citation('{{cite web|s2cid=1090322|doi=' . self::DOI . '}}');
        $before = $template->parsed_text();
        $this->assertFalse(recover_springer_lecture_notes_book($template, self::DOI, $xml, new stdClass()));
        $this->assertSame($before, $template->parsed_text());
    }

    /** @return array<string, array{string}> */
    public static function unsafeCitationCases(): array {
        return [
            'duplicate DOI' => ['cite web|doi=' . self::DOI . '|doi=' . self::DOI],
            'duplicate S2CID' => ['cite web|doi=' . self::DOI . '|s2cid=1090322|s2cid=9999'],
            'unnamed parameter' => ['cite web|doi=' . self::DOI . '|unexpected'],
            'explicit positional parameter' => ['cite web|doi=' . self::DOI . '|1=unexpected'],
            'other DOI' => ['cite web|doi=10.1007/978-3-540-78646-7_74'],
            'missing DOI' => ['cite web|s2cid=1090322'],
            'blank DOI' => ['cite web|s2cid=1090322|doi='],
            'book template' => ['cite book|doi=' . self::DOI],
            'journal template' => ['cite journal|doi=' . self::DOI],
            'generic citation template' => ['citation|doi=' . self::DOI],
            'unknown field' => ['cite web|doi=' . self::DOI . '|custom=keep'],
            'protected title' => ['cite web|doi=' . self::DOI . '|title=((Existing Title))'],
        ];
    }

    #[DataProvider('safeWebParameterCases')]
    public function testRecoveryPreservesPermittedWebParameters(string $url, string $access_field): void {
        $xml = new SimpleXMLElement('<query><doi>' . self::DOI . '</doi><article_title>' . self::PAPER .
            '</article_title><volume_title>' . self::BOOK . '</volume_title><series_title>' . self::SERIES . '</series_title></query>');
        $citation = $this->make_citation(
            '{{cite web|doi=' . self::DOI . '|title=|url=' . $url . '|url-access=subscription|' . $access_field .
            '=2026-12-01|language=English|ref=none}}'
        );
        $this->assertTrue(recover_springer_lecture_notes_book($citation, self::DOI, $xml, new stdClass()));
        $this->assertSame('cite book', $citation->wikiname());
        $this->assertSame(self::BOOK, $citation->get('title'));
        $this->assertSame(self::PAPER, $citation->get('chapter'));
        $this->assertSame($url, $citation->get('chapter-url'));
        $this->assertSame('subscription', $citation->get('chapter-url-access'));
        $this->assertSame('2026-12-01', $citation->get($access_field));
        $this->assertSame('English', $citation->get('language'));
        $this->assertSame('none', $citation->get('ref'));
    }

    /** @return array<string, array{string, string}> */
    public static function safeWebParameterCases(): array {
        return [
            'DOI resolver and hyphenated access date' => ['https://doi.org/' . self::DOI . '?source=example', 'access-date'],
            'Springer chapter and legacy access date alias' => ['https://link.springer.com/chapter/' . self::DOI, 'accessdate'],
        ];
    }

    public function testChapterLinkAndAccessDateSurvivePageProcessing(): void {
        $url = 'https://link.springer.com/chapter/' . self::DOI;
        $xml = new SimpleXMLElement('<query><doi>' . self::DOI . '</doi><article_title>' . self::PAPER .
            '</article_title><volume_title>' . self::BOOK . '</volume_title><series_title>' . self::SERIES . '</series_title></query>');
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => new stdClass(),
        ], function () use ($url): void {
            $citation = $this->process_citation('{{cite web|doi=' . self::DOI . '|url=' . $url . '|access-date=2026-12-01}}');
            $this->assertSame('cite book', $citation->wikiname());
            $this->assertSame($url, $citation->get('chapter-url'));
            $this->assertSame('2026-12-01', $citation->get('access-date'));
            $output = $citation->parsed_text();
            $this->assertSame($output, $this->process_citation($output)->parsed_text());
        });
    }

    public function testAbsentOrUnrecognizedOpenUrlSeries(): void {
        $base = '<query><doi>' . self::DOI . '</doi><article_title>' . self::PAPER .
            '</article_title><volume_title>' . self::BOOK . '</volume_title>';
        $rest = (object) ['DOI' => self::DOI, 'type' => 'book-chapter', 'title' => [self::PAPER],
            'container-title' => [self::BOOK, self::SERIES]];
        $citation = $this->make_citation('{{cite web|doi=' . self::DOI . '}}');
        $before = $citation->parsed_text();
        $unrecognized = new SimpleXMLElement($base . '<series_title>Different series</series_title></query>');
        $absent = new SimpleXMLElement($base . '</query>');
        $this->assertFalse(recover_springer_lecture_notes_book($citation, self::DOI, $unrecognized, $rest));
        $this->assertFalse(springer_lecture_notes_candidate(self::DOI, $absent, new stdClass()));
        $this->assertFalse(recover_springer_lecture_notes_book($citation, self::DOI, $absent, new stdClass()));
        $this->assertSame($before, $citation->parsed_text());
    }

    public function testAmbiguousPrintIsbnsDoNotCorroborateBookLink(): void {
        $doi = self::DOI;
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><isbn type="electronic">9783540786467</isbn></query>');
        $rest = (object) ['ISBN' => ['9783540786467', '9783540786450', '9780262033848'], 'isbn-type' => [
            (object) ['type' => 'electronic', 'value' => '9783540786467'],
            (object) ['type' => 'print', 'value' => '9783540786450'],
            (object) ['type' => 'print', 'value' => '9780262033848'],
        ]];
        $citation = $this->make_citation('{{cite book|doi=' . $doi . '}}');
        $this->assertTrue(springer_lecture_notes_isbn_agrees($citation, $doi, $xml, $rest));
        $citation->set('url', '//link.springernature.com:443/%62ook/10.1007%2F9783540786450');
        $this->assertFalse(springer_lecture_notes_isbn_agrees($citation, $doi, $xml, $rest));
        $citation->set('url', 'https://link.springer.com/book/10.1007/978-3-540-78646-7');
        $this->assertTrue(springer_lecture_notes_isbn_agrees($citation, $doi, $xml, $rest));
    }

    public function testJournalConversionRollsBackWhenBookTitleCannotBeAdded(): void {
        $citation = $this->make_citation('{{cite journal|title=' . self::PAPER . '|doi=' . self::DOI .
            '|url=https://link.springer.com/chapter/' . self::DOI . '|language=English}}');
        $before = $citation->parsed_text();
        $this->assertFalse($citation->convert_verified_springer_journal_atomically(self::PAPER, '[No title found]'));
        $this->assertSame($before, $citation->parsed_text());
        $this->assertTrue($citation->convert_verified_springer_journal_atomically(self::PAPER, self::BOOK));
        $this->assertSame(self::PAPER, $citation->get('chapter'));
        $this->assertSame(self::BOOK, $citation->get('title'));
        $this->assertSame('English', $citation->get('language'));
        $this->assertSame('https://link.springer.com/chapter/' . self::DOI, $citation->get('chapter-url'));
    }

    #[DataProvider('unsafeCitationCases')]
    public function testRecoveryPreservesUnsafeCitations(string $citation): void {
        $xml = new SimpleXMLElement('<query><doi>' . self::DOI . '</doi><article_title>' . self::PAPER .
            '</article_title><volume_title>' . self::BOOK . '</volume_title><series_title>' . self::SERIES . '</series_title></query>');
        $template = $this->make_citation('{{' . $citation . '}}');
        $before = $template->parsed_text();
        $this->assertFalse(recover_springer_lecture_notes_book($template, self::DOI, $xml, new stdClass()));
        $this->assertSame($before, $template->parsed_text());
    }

    /** @return array<string, array{string}> */
    public static function invalidDoiCases(): array {
        return [
            'different registrant' => ['10.1000/978-3-540-78646-7_75'],
            'invalid checksum' => ['10.1007/978-3-540-78646-8_75'],
            'invalid ISBN length' => ['10.1007/978-3-540_75'],
            'missing chapter suffix' => ['10.1007/978-3-540-78646-7'],
            'nonnumeric chapter suffix' => ['10.1007/978-3-540-78646-7_abc'],
        ];
    }

    #[DataProvider('invalidDoiCases')]
    public function testRecoveryRejectsUnsupportedDoi(string $doi): void {
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . self::PAPER .
            '</article_title><volume_title>' . self::BOOK . '</volume_title><series_title>' . self::SERIES . '</series_title></query>');
        $template = $this->make_citation('{{cite web|doi=' . $doi . '}}');
        $before = $template->parsed_text();
        $this->assertFalse(recover_springer_lecture_notes_book($template, $doi, $xml, new stdClass()));
        $this->assertSame($before, $template->parsed_text());
    }

    public function testRecoveryPreservesBothIdentifierAccessFlags(): void {
        $xml = new SimpleXMLElement('<query><doi>' . self::DOI . '</doi><article_title>' . self::PAPER .
            '</article_title><volume_title>' . self::BOOK . '</volume_title><series_title>' . self::SERIES . '</series_title></query>');
        $template = $this->make_citation('{{cite web|doi=' . self::DOI . '|doi-access=free|s2cid=1090322|s2cid-access=free}}');
        $this->assertTrue(recover_springer_lecture_notes_book($template, self::DOI, $xml, new stdClass()));
        $this->assertSame('cite book', $template->wikiname());
        $this->assertSame(self::DOI, $template->get('doi'));
        $this->assertSame('1090322', $template->get('s2cid'));
        $this->assertSame('free', $template->get('doi-access'));
        $this->assertSame('free', $template->get('s2cid-access'));
    }

    public function testFailedStagedConversionRollsBack(): void {
        $template = $this->make_citation('{{cite web|s2cid=1090322|doi=' . self::DOI . '}}');
        $before = $template->parsed_text();
        $this->assertFalse($template->convert_identifier_only_book_atomically(self::PAPER, '[No title found]'));
        $this->assertSame($before, $template->parsed_text());
        $this->assertSame('cite web', $template->wikiname());
        $this->assertTrue($template->convert_identifier_only_book_atomically(self::PAPER, self::BOOK));
        $this->assertSame('cite book', $template->wikiname());
        $this->assertSame(self::DOI, $template->get('doi'));
    }

    /** @return array<string, array{mixed, bool}> */
    public static function publisherCases(): array {
        return [
            'Springer' => ['Springer', true],
            'Springer-Verlag' => ['Springer-Verlag', true],
            'Springer-Verlag Berlin Heidelberg' => ['Springer-Verlag Berlin Heidelberg', true],
            'Springer comma imprint' => ['Springer, Berlin, Heidelberg', true],
            'Springer Berlin Heidelberg' => ['Springer Berlin Heidelberg', true],
            'Springer Nature' => ['Springer Nature', true],
            'Springer Singapore' => ['Springer Singapore', true],
            'Springer International Publishing' => ['Springer International Publishing', true],
            'Springer Science+Business Media' => ['Springer Science+Business Media', true],
            'case variation' => ['springer-verlag berlin heidelberg', true],
            'unsupplied publisher' => ['', true],
            'arbitrary prefix' => ['Springer unrelated publisher', false],
            'arbitrary suffix' => ['Other Springer', false],
            'null' => [null, false],
            'array' => [['Springer'], false],
            'numeric' => [42, false],
        ];
    }

    #[DataProvider('publisherCases')]
    public function testPublisherImprints(mixed $publisher, bool $expected): void {
        $this->assertSame($expected, springer_lecture_notes_publisher_valid($publisher));
    }

    #[DataProvider('springerRestResponseCases')]
    public function testS2cidRecoveryThroughCrossrefParsers(
        string $response, int $httpCode, bool $expected, bool $ok = true, bool $openurl_series = true
    ): void {
        $xml = '<crossref_result xmlns="http://www.crossref.org/qrschema/2.0"><query_result><body><query status="resolved">' .
            '<doi>' . self::DOI . '</doi><article_title>' . self::PAPER . '</article_title><volume_title>' . self::BOOK .
            '</volume_title>' . ($openurl_series ? '<series_title>' . self::SERIES . '</series_title>' : '') .
            '<isbn type="print">978-3-540-78645-0</isbn><isbn type="electronic">978-3-540-78646-7</isbn>' .
            '<year media_type="print">2008</year><volume>4956</volume>' .
            '<first_page>663</first_page><last_page>668</last_page></query></body></query_result></crossref_result>';
        $s2Response = '{"externalIds":{"DOI":"' . self::DOI . '"}}';
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec_withFalse' => false, 'curl_exec' => false,
            'sleep' => 0, 'usleep' => null,
            'bot_curl_last_transfer' => ['ok' => $ok, 'errno' => $ok ? 0 : 18, 'error' => '', 'http_code' => $httpCode],
            'bot_curl_exec' => static function (CurlHandle $ch) use ($xml, $response): string {
                $url = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
                return match (true) {
                    str_starts_with($url, 'https://www.crossref.org/openurl/') => $xml,
                    str_starts_with($url, 'https://api.crossref.org/v1/works/') => $response,
                    default => '',
                };
            },
            'semanticscholar_request' => static fn (string $url): string => str_contains($url, 'fields=externalIds') ? $s2Response : '',
        ], function () use ($expected): void {
            $citation = $this->process_citation('{{cite web|s2cid=1090322}}');
            $this->assertSame(self::DOI, $citation->get('doi'));
            $this->assertSame('1090322', $citation->get('s2cid'));
            $this->assertTrue($citation->blank(['isbn', 'series', 'volume', 'year', 'journal', 'pages']));
            $this->assertSame($expected ? 'cite book' : 'cite web', $citation->wikiname());
            $this->assertSame($expected ? self::PAPER : '', $citation->get('chapter'));
            $this->assertSame($expected ? self::BOOK : '', $citation->get('title'));
            $this->assertSame($citation->parsed_text(), $this->process_citation($citation->parsed_text())->parsed_text());
        });
    }

    /** @return array<string, array{string, int, bool, 3?: bool, 4?: bool}> */
    public static function springerRestResponseCases(): array {
        // Crossref's REST record for this DOI reports an issued date with a null year.
        $identity = [
            'DOI' => self::DOI, 'type' => 'book-chapter', 'title' => [self::PAPER], 'subtitle' => [],
            'container-title' => [self::SERIES, self::BOOK], 'publisher' => 'Springer Berlin Heidelberg',
            'ISBN' => ['9783540786450', '9783540786467'], 'issued' => ['date-parts' => [[null]]], 'page' => '663-668',
            'isbn-type' => [
                ['type' => 'print', 'value' => '9783540786450'],
                ['type' => 'electronic', 'value' => '9783540786467'],
            ],
        ];
        return [
            'no REST response' => ['', 0, true],
            'REST service unavailable' => ['Service unavailable', 503, true],
            'REST rate limited' => ['Too many requests', 429, true],
            'matching record with the reported missing year' => [
                json_encode(['status' => 'ok', 'message' => $identity], JSON_THROW_ON_ERROR), 200, true,
            ],
            'REST series with missing OpenURL series' => [
                json_encode(['status' => 'ok', 'message' => $identity], JSON_THROW_ON_ERROR), 200, true, true, false,
            ],
            'REST identifies the series but omits the DOI' => [
                json_encode(['status' => 'ok', 'message' => array_diff_key($identity, ['DOI' => true])], JSON_THROW_ON_ERROR),
                200, false, true, false,
            ],
            'OpenURL series with missing REST series' => [
                json_encode(['status' => 'ok', 'message' => array_replace($identity, ['container-title' => [self::BOOK]])], JSON_THROW_ON_ERROR),
                200, true,
            ],
            'REST series and conflicting paper with missing OpenURL series' => [
                json_encode(['status' => 'ok', 'message' => array_replace($identity, ['title' => ['An Unrelated Paper']])], JSON_THROW_ON_ERROR),
                200, false, true, false,
            ],
            'conflicting typed print ISBN' => [
                json_encode(['status' => 'ok', 'message' => array_replace($identity, ['isbn-type' => [
                    ['type' => 'print', 'value' => '9780262033848'],
                    ['type' => 'electronic', 'value' => '9783540786467'],
                ]])], JSON_THROW_ON_ERROR), 200, false,
            ],
            'empty successful REST response' => ['', 200, false],
            'failed HTTP 200 transfer with parseable JSON' => [json_encode(['status' => 'ok', 'message' => $identity], JSON_THROW_ON_ERROR), 200, false, false],
            'empty HTTP no content' => ['', 204, false],
            'partial content with parseable JSON' => [
                json_encode(['status' => 'ok', 'message' => $identity], JSON_THROW_ON_ERROR), 206, false,
            ],
            'empty Crossref message' => ['{"status":"ok","message":{}}', 200, false],
            'numeric chapter title' => [json_encode(['status' => 'ok', 'message' => array_replace($identity, ['title' => [123]])], JSON_THROW_ON_ERROR), 200, false],
            'boolean chapter subtitle' => [json_encode(['status' => 'ok', 'message' => array_replace($identity, ['subtitle' => [true]])], JSON_THROW_ON_ERROR), 200, false],
            'null chapter subtitle' => [json_encode(['status' => 'ok', 'message' => array_replace($identity, ['subtitle' => null])], JSON_THROW_ON_ERROR), 200, false],
            'unparseable REST response' => ['{"status":', 200, false],
            'malformed and contradictory REST record' => [
                '{"status":"ok","message":{"DOI":"10.1007/978-3-540-78646-7_74","type":"journal-article","title":"Unrelated work"}}',
                200, false,
            ],
            'REST not found with an empty response' => ['', 404, false],
        ];
    }

    /**
     * @param string $paper
     * @param string $type
     * @param string $isbn
     * @param bool $restAvailable
     * @param bool $convert
     * @param string $extraIsbn
     * @param array<string, mixed> $rest_overrides
     */
    #[DataProvider('springerOpenUrlEvidenceCases')]
    public function testSpringerOpenUrlEvidence(
        string $paper, string $type, string $isbn, bool $restAvailable, bool $convert, string $extraIsbn = '', array $rest_overrides = []
    ): void {
        $xml = '<query><doi>' . self::DOI . '</doi><article_title>' . htmlspecialchars($paper) .
            '</article_title><volume_title>' . self::BOOK . '</volume_title><series_title>' . self::SERIES .
            '</series_title><isbn type="' . $type . '">' . $isbn . '</isbn>' . $extraIsbn . '<year>2008</year><volume>4956</volume></query>';
        $rest = $restAvailable ? (object) array_replace(['DOI' => self::DOI, 'type' => 'book-chapter', 'title' => [$paper],
            'container-title' => [self::SERIES, self::BOOK], 'ISBN' => ['9783540786450', '9783540786467'],
            'isbn-type' => [(object) ['type' => 'print', 'value' => '9783540786450'],
                (object) ['type' => 'electronic', 'value' => '9783540786467']], 'volume' => '4956'], $rest_overrides) : new stdClass();
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => static fn (): SimpleXMLElement => new SimpleXMLElement($xml), 'query_crossref_newapi' => $rest,
        ], function () use ($paper, $convert, $restAvailable, $extraIsbn): void {
            $template = $this->process_citation('{{cite web|doi=' . self::DOI . '}}');
            $this->assertSame($convert ? 'cite book' : 'cite web', $template->wikiname());
            $this->assertSame($convert ? self::BOOK : '', $template->get('title'));
            $this->assertSame($convert ? $paper : '', $template->get('chapter'));
            $this->assertSame($convert && $restAvailable ? self::SERIES : '', $template->get('series'));
            if ($convert && $extraIsbn !== '') {
                $this->assertSame('', $template->get('isbn'));
            }
        });
    }

    /** @return array<string, array{string, string, string, bool, bool, 5?: string, 6?: array<string, mixed>}> */
    public static function springerOpenUrlEvidenceCases(): array {
        $paper = self::PAPER;
        $formatted = 'Improved Simulation of H<sub>2</sub> Transport';
        $electronic = '9783540786467';
        $print = '9783540786450';
        $other_print = '9780262033848';
        $conflicting_print = ['ISBN' => [$electronic, $print, $other_print], 'isbn-type' => [
            (object) ['type' => 'electronic', 'value' => $electronic], (object) ['type' => 'print', 'value' => $other_print],
        ]];
        return [
            'matching electronic ISBN during outage' => [$paper, 'electronic', $electronic, false, true],
            'conflicting electronic ISBN during outage' => [$paper, 'electronic', '9780262033848', false, false],
            'invalid electronic ISBN during outage' => [$paper, 'electronic', '9783540786468', false, false],
            'print ISBN during outage' => [$paper, 'print', $print, false, true],
            'invalid print ISBN during outage' => [$paper, 'print', '9783540786451', false, false],
            'invalid untyped ISBN during outage' => [$paper, '', '9783540786451', false, false],
            'untagged ISBN matching the DOI during outage' => [$paper, '', $electronic, false, true],
            'uncorroborated untyped ISBN during outage' => [$paper, '', $other_print, false, false],
            'electronic ISBN mislabelled as print' => [$paper, 'print', $electronic, false, false],
            'matching electronic ISBN with REST' => [$paper, 'electronic', $electronic, true, true],
            'REST lists the XML electronic ISBN as print' => [$paper, 'electronic', $print, true, false],
            'matching print ISBN with REST' => [$paper, 'print', $print, true, true],
            'lone OpenURL print ISBN conflicts with typed REST print ISBN' => [$paper, 'print', $print, true, false, '', $conflicting_print],
            'same print conflict during limited recovery' => [$paper, 'print', $print, true, false, '', $conflicting_print + ['issued' => null]],
            'typed print ISBN absent from the flat list' => [$paper, 'electronic', $electronic, true, false, '', array_replace(
                $conflicting_print, ['ISBN' => [$electronic, $print]]
            )],
            'REST also calls the electronic ISBN print' => [$paper, 'electronic', $electronic, true, false, '', ['isbn-type' => [
                (object) ['type' => 'electronic', 'value' => $electronic], (object) ['type' => 'print', 'value' => $electronic],
            ]]],
            'print and electronic ISBNs with REST' => [
                $paper, 'print', $print, true, true, '<isbn type="electronic">' . $electronic . '</isbn>',
            ],
            'electronic and print ISBNs with REST' => [
                $paper, 'electronic', $electronic, true, true, '<isbn type="print">' . $print . '</isbn>',
            ],
            'conflicting electronic ISBN after print' => [
                $paper, 'print', $print, false, false, '<isbn type="electronic">9780262033848</isbn>',
            ],
            'unconfirmed print ISBN' => [
                $paper, 'electronic', $electronic, true, false, '<isbn type="print">9780262033848</isbn>',
            ],
            'duplicate edition' => [
                $paper, 'electronic', $electronic, false, false, '<isbn type="electronic">' . $electronic . '</isbn>',
            ],
            'nested ISBN element' => [
                $paper, 'electronic', $electronic, false, false, '<isbn type="print">' . $print . '<x:n xmlns:x="urn:test"/></isbn>',
            ],
            'verified simple formatting' => [$formatted, 'electronic', $electronic, true, true],
            'same formatting during REST outage' => [$formatted, 'electronic', $electronic, false, false],
            'unapproved markup with matching REST' => [
                'Improved Simulation of <span class="math">H2</span> Transport', 'electronic', $electronic, true, false,
            ],
        ];
    }

    public function testVerifiedSpringerJournalConversionRejectsPeriodicalEvidence(): void {
        $xml = new SimpleXMLElement('<query><doi>' . self::DOI . '</doi><article_title>' . self::PAPER .
            '</article_title><volume_title>' . self::BOOK . '</volume_title><series_title>' . self::SERIES .
            '</series_title><isbn>978-3-540-78645-0</isbn><year>2008</year><volume>4956</volume>' .
            '<first_page>663</first_page><last_page>668</last_page></query>');
        $rest = (object) ['DOI' => self::DOI, 'type' => 'book-chapter', 'title' => [self::PAPER],
            'container-title' => [self::SERIES, self::BOOK], 'publisher' => 'Springer Berlin Heidelberg',
            'ISBN' => ['9783540786450', '9783540786467'], 'volume' => '4956',
            'issued' => (object) ['date-parts' => [[2008]]], 'page' => '663-668'];
        foreach (['|journal=Unrelated Journal', '|issn=1234-5679', '|issue=2', '|pmid=12345678'] as $extra) {
            $template = $this->make_citation('{{cite journal|doi=' . self::DOI . $extra . '}}');
            $this->assertSame('', verified_springer_lecture_notes_series($template, self::DOI, $xml, $rest, true));
        }
        $template = $this->make_citation('{{cite journal|doi=' . self::DOI . '}}');
        $this->assertSame(self::SERIES, verified_springer_lecture_notes_series($template, self::DOI, $xml, $rest, true));
    }

    #[DataProvider('springerChapterUrlCases')]
    public function testVerifiedSpringerChapterChecksCitationUrl(string $url, bool $convert): void {
        $xml = new SimpleXMLElement('<query><doi>' . self::DOI . '</doi><article_title>' . self::PAPER .
            '</article_title><volume_title>' . self::BOOK . '</volume_title><series_title>' . self::SERIES .
            '</series_title><isbn>978-3-540-78645-0</isbn><year>2008</year><volume>4956</volume>' .
            '<first_page>663</first_page><last_page>668</last_page></query>');
        $rest = (object) ['DOI' => self::DOI, 'type' => 'book-chapter', 'title' => [self::PAPER],
            'container-title' => [self::SERIES, self::BOOK], 'publisher' => 'Springer Berlin Heidelberg',
            'ISBN' => ['9783540786450', '9783540786467'], 'volume' => '4956',
            'issued' => (object) ['date-parts' => [[2008]]], 'page' => '663-668'];
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($url, $convert): void {
            $template = $this->process_citation('{{cite journal|doi=' . self::DOI . '|url=' . $url . '}}');
            $this->assertSame(self::DOI, $template->get('doi'));
            $this->assertSame($url, $template->get('chapter-url') ?: $template->get('url'));
            $this->assertSame($convert ? 'cite book' : 'cite journal', $template->wikiname());
            $this->assertSame($convert ? self::BOOK : '', $template->get('title'));
            $this->assertSame($convert ? self::PAPER : '', $template->get('chapter'));
            $this->assertSame($convert ? self::SERIES : '', $template->get('series'));
        });
    }

    /** @return array<string, array{string, bool}> */
    public static function springerChapterUrlCases(): array {
        return [
            'matching Springer chapter' => ['https://link.springer.com/chapter/' . self::DOI, true],
            'different Springer chapter' => ['https://link.springer.com/chapter/10.1007/978-3-540-78646-7_74', false],
            'matching PDF' => ['https://link.springer.com/content/pdf/' . self::DOI . '.pdf?pdf=inline+link', true],
            'conflicting PDF' => ['https://link.springer.com/content/pdf/10.1007/978-3-540-78646-7_74.pdf', false],
            'conflicting encoded PDF' => ['https://link.springer.com/content/pdf/10.1007%2F978-3-540-78646-7_74.pdf#page=2', false],
            'conflicting protocol-relative chapter' => ['//link.springer.com/chapter/10.1007/978-3-540-78646-7_74', false],
            'different encoded Springer chapter' => ['https://link.springer.com/chapter/10.1007%2F978-3-540-78646-7_74#chapter', false],
            'legacy full text' => ['https://link.springer.com/chapter/' . self::DOI . '/fulltext.html', true],
            'legacy full text with encoding and query' => [
                'https://link.springer.com/chapter/10.1007%2F978-3-540-78646-7_75/fulltext.html?source=legacy', true,
            ],
            'legacy full text for another chapter' => [
                'https://link.springer.com/chapter/10.1007/978-3-540-78646-7_74/fulltext.html', false,
            ],
            'verified print book link' => ['https://link.springer.com/book/978-3-540-78645-0', true],
            'verified electronic book link' => ['https://link.springer.com/book/10.1007/978-3-540-78646-7', true],
            'unrelated book ISBN' => ['https://link.springer.com/book/978-0-262-03384-8', false],
            'unrelated book DOI' => ['https://rd.springer.com/book/10.1007/978-0-262-03384-8', false],
            'matching legacy Springer chapter' => ['https://rd.springer.com/chapter/' . self::DOI, true],
            'different legacy Springer chapter' => ['https://rd.springer.com/chapter/10.1007%2F978-3-540-78646-7_74#chapter', false],
        ];
    }

    #[DataProvider('springerConferenceCases')]
    public function testVerifiedSpringerConferenceRetainsTemplate(string $name, string $fields, bool $enrich): void {
        $xml = new SimpleXMLElement('<query><doi>' . self::DOI . '</doi><article_title>' . self::PAPER .
            '</article_title><volume_title>' . self::BOOK . '</volume_title><series_title>' . self::SERIES .
            '</series_title><isbn type="print">978-3-540-78645-0</isbn><year>2008</year><volume>4956</volume>' .
            '<first_page>663</first_page><last_page>668</last_page></query>');
        $rest = (object) ['DOI' => self::DOI, 'type' => 'book-chapter', 'title' => [self::PAPER],
            'container-title' => [self::BOOK, self::SERIES], 'publisher' => 'Springer Berlin Heidelberg',
            'ISBN' => ['9783540786450', '9783540786467'], 'volume' => '4956',
            'issued' => (object) ['date-parts' => [[2008]]], 'page' => '663-668'];
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($name, $fields, $enrich): void {
            $template = $this->make_citation('{{' . $name . '|doi=' . self::DOI . $fields . '}}');
            $before = $template->parsed_text();
            expand_by_doi($template, true);
            $this->assertSame($name, $template->wikiname());
            if (!$enrich) {
                $this->assertSame($before, $template->parsed_text());
                return;
            }
            $this->assertSame(self::PAPER, $template->get('title'));
            $this->assertSame(self::BOOK, $template->get('book-title'));
            $this->assertSame('2008', $template->get('date') ?: $template->get('year'));
            $this->assertSame('663–668', $template->get('pages'));
            $this->assertSame('', $template->get('chapter'));
        });
    }

    /** @return array<string, array{string, string, bool}> */
    public static function springerConferenceCases(): array {
        return [
            'existing conference book title' => ['cite conference', '|book-title=' . self::BOOK, true],
            'conference identified by DOI' => ['cite conference', '', true],
            'conflicting conference book title' => ['cite conference', '|book-title=Unrelated Proceedings', false],
            'conflicting conference paper title' => ['cite conference', '|title=Unrelated Paper', false],
            'unsupported thesis template' => ['cite thesis', '', false],
        ];
    }

    #[DataProvider('strictOpenUrlCases')]
    public function testVerifiedRecordStillUsesFullImporter(string $nested, string $extra): void {
        $xml = new SimpleXMLElement('<query><doi>' . self::DOI . '</doi><article_title>' . self::PAPER . $nested .
            '</article_title><volume_title>' . self::BOOK . '</volume_title><series_title>' . self::SERIES .
            '</series_title><isbn>978-3-540-78645-0</isbn><year>2008</year><volume>4956</volume>' .
            '<first_page>663</first_page><last_page>668</last_page>' . $extra . '</query>');
        $rest = (object) ['DOI' => self::DOI, 'type' => 'book-chapter', 'title' => [self::PAPER],
            'container-title' => [self::SERIES, self::BOOK], 'publisher' => 'Springer-Verlag Berlin Heidelberg',
            'ISBN' => ['978-3-540-78645-0', '978-3-540-78646-7'], 'volume' => '4956',
            'isbn-type' => [(object) ['type' => 'print', 'value' => '9783540786450'],
                (object) ['type' => 'electronic', 'value' => '9783540786467']],
            'issued' => (object) ['date-parts' => [[2008]]], 'page' => '663-668'];
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($nested, $extra): void {
            $input = '{{cite web|s2cid=1090322|doi=' . self::DOI . '}}';
            $template = $this->process_citation($input);
            if ($nested !== '' || $extra !== '') {
                $this->assertSame('cite web', $template->wikiname());
                $this->assertTrue($template->blank(['title', 'chapter', 'series', 'isbn', 'volume', 'pages', 'issue']));
                return;
            }
            $this->assertSame('cite book', $template->wikiname());
            $this->assertSame(self::PAPER, $template->get('chapter'));
            $this->assertSame(self::BOOK, $template->get('title'));
            $this->assertSame(self::SERIES, $template->get('series'));
            $this->assertSame('4956', $template->get('volume'));
            $this->assertSame('1090322', $template->get('s2cid'));
        });
    }

    /** @return array<string, array{string, string}> */
    public static function strictOpenUrlCases(): array {
        return [
            'verified chapter' => ['', ''],
            'nested OpenURL title' => ['<metadata>Other title</metadata>', ''],
            'OpenURL journal issue' => ['', '<issue>3</issue>'],
        ];
    }
}
