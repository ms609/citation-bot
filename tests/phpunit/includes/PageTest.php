<?php
declare(strict_types=1);

/*
 * Tests for Page.php
 */

require_once dirname(__DIR__, 2) . '/testBaseClass.php';
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;

final class PageTest extends testBaseClass {

    public function testPageDetailsParserRejectsMalformedResponses(): void {
        $this->assertNull(page_details_from_api_response(null));
        $this->assertNull(page_details_from_api_response((object) ['query' => []]));
        $this->assertNull(page_details_from_api_response(
            (object) ['query' => (object) ['pages' => 'not a page collection']]
        ));
        $this->assertNull(page_details_from_api_response(
            (object) ['query' => (object) ['pages' => (object) ['1' => 'not a page']]]
        ));
    }

    public function testPageDetailsParserNormalizesRevisionId(): void {
        $page = (object) [
            'title' => 'Example',
            'lastrevid' => '000456',
        ];
        $parsed = page_details_from_api_response((object) [
            'curtimestamp' => '2026-09-14T14:00:00Z',
            'query' => (object) ['pages' => (object) ['1' => $page]],
        ]);

        $this->assertNotNull($parsed);
        $this->assertSame(456, $parsed[0]->lastrevid);
    }

    #[DataProvider('invalidLastRevisionIdProvider')]
    public function testPageDetailsParserRejectsInvalidRevisionId(mixed $last_revision_id): void {
        $page = (object) [
            'title' => 'Example',
            'lastrevid' => $last_revision_id,
        ];

        $this->assertNull(page_details_from_api_response((object) [
            'curtimestamp' => '2026-09-14T14:00:00Z',
            'query' => (object) ['pages' => (object) ['1' => $page]],
        ]));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidLastRevisionIdProvider(): array {
        return [
            'fuzzy numeric string' => ['456junk'],
            'fractional string' => ['456.5'],
            'negative string' => ['-1'],
            'negative integer' => [-1],
            'boolean' => [true],
            'float' => [456.0],
            'null' => [null],
            'array' => [[456]],
        ];
    }

    public function testPageDetailsParserSanitizesTimestamp(): void {
        $page = (object) ['title' => 'Example'];
        $parsed = page_details_from_api_response((object) [
            'curtimestamp' => ['unexpected'],
            'query' => (object) ['pages' => (object) ['1' => $page]],
        ]);

        $this->assertNotNull($parsed);
        $this->assertSame($page, $parsed[0]);
        $this->assertSame('', $parsed[1]);
    }

    public function testPageDetailsParserAcceptsExpectedShape(): void {
        $page = (object) ['title' => 'Example'];
        $parsed = page_details_from_api_response((object) [
            'curtimestamp' => '2026-08-28T20:00:00Z',
            'query' => (object) ['pages' => (object) ['1' => $page]],
        ]);

        $this->assertNotNull($parsed);
        $this->assertSame($page, $parsed[0]);
        $this->assertSame('2026-08-28T20:00:00Z', $parsed[1]);
    }

    public function testPageTextCallbacksUseSafePregWrapper(): void {
        $source = file_get_contents(dirname(__DIR__, 3) . '/src/includes/Page.php');
        $this->assertIsString($source);

        // Direct preg_replace_callback() can return null on a PCRE runtime
        // failure, which cannot be assigned to Page::$text (declared string).
        $this->assertSame(
            0,
            mb_substr_count($source, '$this->text = preg_replace_callback(')
        );
        $this->assertStringContainsString(
            '$this->text = safe_preg_replace_callback($regex, $replacement, $this->text);',
            $source
        );
    }

    public function testPageChangeSummaryChecksAlteredTemplateTypeEnWPUCBUseChapterChapterNameTitleBookName(): void {
        $page = $this->process_page('{{cite journal|chapter=chapter name|title=book name}}{stuff}{{{Stuffy|dsafsdf}}}'); // Change to book from journal
        $this->assertSame('Altered template type. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testPageChangeSummaryChecksMiscCitationTidyingEnWPUCBUseBook(): void {
        $page = $this->process_page('{{cite book||quote=a quote}}'); // Just lose extra pipe
        $this->assertSame('Misc citation tidying. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testPageChangeSummaryChecksHttpOnlinelibraryWileyComDoiStrReplace(): void {
        $page = $this->process_page('<ref>http://onlinelibrary.wiley.com/doi/10.1111/j.1475-4983.2012.01203.x</ref>');
        $this->assertSame('Altered template type. Add: doi, pages, issue, volume, date, journal, title, authors 1-2. Changed bare reference to CS1/2. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', str_replace('s2cid, ', '', $page->edit_summary()));
    }

    public function testPageChangeSummaryChecksChapterUrlBooksGoogleComBooksIdTo0TitleIsbnXXX(): void { // Mixture of dropping chapter-url and moving URL to chapter-url. Bogus template content
        $page = $this->process_page('{{cite book|chapter=X|chapter-url= https://mathscinet.ams.org/mathscinet-getitem?mr=2320282|last1=X|last2=X|first1=X|first2=X |url= https://books.google.com/books?id=to0yXzq_EkQC&pg=PP154|title=Y|isbn=XXX|year=XXX}}');
        if (mb_strpos($page->parsed_text(), '| publisher=') === false) {
            $this->markTestSkipped('Google Books API did not respond (rate limit or outage)');
        }
        $this->assertSame('Add: mr, publisher, date. Removed parameters. Some additions/deletions were parameter name changes. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testPageChangeSummaryChecksAlteredTemplateTypeEnWPUCBUseWeb(): void {
        $page = $this->process_page('{{cite web|<!-- comment --> journal=Journal Name}}'); // Comment BEFORE parameter
        $this->assertSame('Altered template type. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
        $this->assertSame('{{cite journal|<!-- comment --> journal=Journal Name}}', $page->parsed_text());
    }

    public function testPageChangeSummaryChecksAlteredTemplateTypeEnWPUCBUseWebCiteWebJournalJournalName(): void {
        $page = $this->process_page('{{cite web|journal<!-- comment -->=Journal Name}}'); // Comment AFTER parameter
        $this->assertSame('Altered template type. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
        $this->assertSame('{{cite journal|journal<!-- comment -->=Journal Name}}', $page->parsed_text());
    }

    public function testPageChangeSummaryChecksAddedZblEnWPUCBUseThisUrlZbmathOrgFormatCompleteAn1(): void {
        $page = $this->process_page('{{cite news|url=http://zbmath.org/?format=complete&q=an:1111.22222}}'); // Very little done to cite news
        $this->assertSame('Added zbl. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testPageChangeSummaryChecksTitleMr1234Journal(): void {
        $page = $this->process_page('{{cite journal|chapter-url=https://mathscinet.ams.org/mathscinet-getitem?mr=1234|title=mr=1234}}');
        $this->assertSame('{{cite journal|url=https://mathscinet.ams.org/mathscinet-getitem?mr=1234|title=mr=1234 | mr=1234 }}', $page->parsed_text());
        $this->assertSame('Add: mr, url. Removed URL that duplicated identifier. Normalized parameter names. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testPageChangeSummaryChecksTitleMr1234JournalCiteJournalChapterurlHttpsMa(): void {
        $page = $this->process_page('{{cite journal|chapterurl=https://mathscinet.ams.org/mathscinet-getitem?mr=1234|title=mr=1234}}');
        $this->assertSame('{{cite journal|url=https://mathscinet.ams.org/mathscinet-getitem?mr=1234|title=mr=1234 | mr=1234 }}', $page->parsed_text());
        $this->assertSame('Add: mr, url. Removed URL that duplicated identifier. Normalized parameter names. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testPageChangeSummaryChecksTitleMr1234JournalFirstVariant(): void {
        $page = $this->process_page('{{cite journal|distribution-url=https://mathscinet.ams.org/mathscinet-getitem?mr=1234|title=mr=1234}}');
        $this->assertSame('{{cite journal|contribution-url=https://mathscinet.ams.org/mathscinet-getitem?mr=1234|title=mr=1234 | mr=1234 }}', $page->parsed_text());
        $this->assertSame('Add: mr, contribution-url. Removed parameters. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testPageChangeSummaryChecksJournalRemovedAccessDateWithNoURLEn(): void {
        $page = $this->process_page('{{cite journal|accessdate=12 Nov 2000}}');
        $this->assertSame('Removed access-date with no URL. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testPageChangeSummaryChecksTitleJournal(): void {
        $page = $this->process_page('{{cite journal|chapter-url=http://www.facebook.com/|title=X|journal=Y}}');
        $this->assertSame('Added url. Removed URL that duplicated identifier. Normalized parameter names. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testPageChangeSummaryChecksJournal(): void {
        $page = $this->process_page('{{cite journal|notestitle=X}}');
        $this->assertSame('Altered template type. Normalized parameter names. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testPageChangeSummaryChecksPages4455Journal(): void {
        $page = $this->process_page('{{cite journal|pages=44-55}}');
        $this->assertSame('Altered pages. Formatted [[WP:ENDASH|dashes]]. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testPageChangeSummaryChecksTitleTestBookIssueSomeIssue(): void {
        $page = $this->process_page('{{cite book|title=Test Book|issue=Some Issue}}');
        $this->assertSame('Removed unsupported issue parameter from cite book. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testPageChangeSummaryCookieAbsent(): void {
        $page = $this->process_page('{{cite web |title=Sage Journals: Discover world-class research |url=https://journals.sagepub.com/action/cookieAbsent |website=Sage Journals |doi=10.1177/0145561320940115}}');
        if (mb_strpos($page->parsed_text(), 'cookieAbsent') !== false) {
            $this->markTestSkipped('DOI look-up unavailable');
        }
        $this->assertStringContainsString('Rebuilt citation from DOI after removing cookieAbsent link.', $page->edit_summary());
    }

    public function testModificationsMergeAcrossTemplates(): void {
        // Two templates each produce modifications; the merged result must
        // combine array-typed keys (changeonly/additions/deletions) and
        // bool-typed keys (dashes) without a TypeError.
        $page = $this->process_page('{{cite journal|pages=44-55}}{{cite journal|title=X}}');
        $summary = $page->edit_summary();
        $this->assertStringContainsString('Altered pages', $summary);
        $this->assertStringContainsString('dashes', $summary);
    }

    public function testBotReadblocked(): void {
        $page = new TestPage();
        $page->get_text_from('User:Blocked Testing Account/readtest');
        $this->assertSame('', $page->parsed_text()); // We will not read anything since it is blocked!
    }

    public function testBotRead(): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub MediaWiki transport');
        }

        $wikitext = 'A page with a {{cite journal|title=Example}} citation.';
        $details = '{"curtimestamp":"2026-10-25T12:00:00Z","query":{"pages":{"1":' .
            '{"title":"Example","touched":"2026-10-25T11:00:00Z","lastrevid":2,"protection":[]}}}}';
        $calls = 0;
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return('bot_curl_exec_withFalse', static function () use (&$calls, $details, $wikitext): string {
            return match (++$calls) {
                1 => $details,
                2 => $wikitext,
                default => throw new LogicException('Unexpected MediaWiki request'),
            };
        }, true);
        try {
            $page = new TestPage();
            $this->assertTrue($page->get_text_from('Example'));
            $this->assertSame($wikitext, $page->parsed_text());
            $this->assertSame(2, $calls);
        } finally {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return('bot_curl_exec_withFalse');
        }
    }

    public function testBotReadNonExistent(): void {
        $page = new TestPage();
        $this->assertFalse($page->get_text_from('User:Blocked Testing Account/readtest/NOT_REAL_EVER'));
    }

    #[DoesNotPerformAssertions]
    public function testDontCrashOnDates(): void { // See zotero test testRespectDates for actually making sure that it is used
        $text = '{{Use dmy dates}}{{cite web}}';
        $this->process_page($text);
        $text = '{{Use mdy dates}}{{cite web}}';
        $this->process_page($text);
        $text = '{{Use mdy dates}}{{Use dmy dates}}{{cite web}}';
        $this->process_page($text);
        $text = '{{dmy}}{{cite web}}';
        $this->process_page($text);
        $text = '{{mdy}}{{cite web}}';
        $this->process_page($text);
        $text = '{{mdy}}{{dmy}}{{cite web}}';
        $this->process_page($text);
    }

    #[DoesNotPerformAssertions]
    public function testDontCrashOnVanNames(): void { // Goofy ones too
        $text = '{{cs1 config |name-list-style=vanc }}{{cite web}}';
        $this->process_page($text);
        $text = '{{cs1 config |name-list-style=doggiesandcats }}{{cite web}}';
        $this->process_page($text);
        $text = '{{cs1 config |name-list-style=doggiesandcats }}{{cs1 config |name-list-style=fries }}{{cite web}}';
        $this->process_page($text);
        $text = '{{cs1 config |name-list-style=doggiesandcats }}{{cs1 config|name-list-style=vanc }}{{cite web}}';
        $this->process_page($text);
        $text = '{{cs1 config |name-list-style=vanc }}{{cs1 config |name-list-style=fries }}{{cite web}}';
        $this->process_page($text);
        $text = '{{cs1 config |name-list-style=vanc }}{{cs1 config| name-list-style=amp}}{{cite web}}';
        $this->process_page($text);
    }

    public function testVancNamesChecksDoi101364OFS1992ThPmidPmcArxiv(): void {
        $in = '{|}{{cs1 config|name-list-style=vanc}}<!-- -->{{{|}}}{{cite book| doi = 10.1364/OFS.1992.Th22 | pmid = <!-- --> | pmc = <!-- --> | chapter-url = <!-- --> |  arxiv = <!-- --> | title = Optical Fiber Sensors | chapter = Optical Fibers in Sensor Applications: Designing for Mechanical Reliability | date = 1992 | pages = TH22 | vauthors = }}';
        $out = '{|}{{cs1 config|name-list-style=vanc}}<!-- -->{{{|}}}{{cite book| doi = 10.1364/OFS.1992.Th22 | pmid = <!-- --> | pmc = <!-- --> | chapter-url = <!-- --> |  arxiv = <!-- --> | title = Optical Fiber Sensors | chapter = Optical Fibers in Sensor Applications: Designing for Mechanical Reliability | date = 1992 | pages = TH22 | vauthors = Glaesemann GS, Hawk RM }}';
        $page = $this->process_page($in);
        $this->assertSame($out, $page->parsed_text());
        $this->assertSame('Add: authors 1-2. Removed parameters. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testVancNamesChecksDoi101364OFS1992ThPmidPmcArxivAddAuthors12RemovedParameter(): void {
        $in = '{|}{{cs1 config|name-list-style=doggiesandcats}}<!-- -->{{{|}}}{{cite book| doi = 10.1364/OFS.1992.Th22 | pmid = <!-- --> | pmc = <!-- --> | chapter-url = <!-- --> |  arxiv = <!-- --> | title = Optical Fiber Sensors | chapter = Optical Fibers in Sensor Applications: Designing for Mechanical Reliability | date = 1992 | pages = TH22 | vauthors = }}';
        $out = '{|}{{cs1 config|name-list-style=doggiesandcats}}<!-- -->{{{|}}}{{cite book| last1 = Glaesemann | first1 = G. S. | last2 = Hawk | first2 = R. M. | doi = 10.1364/OFS.1992.Th22 | pmid = <!-- --> | pmc = <!-- --> | chapter-url = <!-- --> |  arxiv = <!-- --> | title = Optical Fiber Sensors | chapter = Optical Fibers in Sensor Applications: Designing for Mechanical Reliability | date = 1992 | pages = TH22 }}';
        $page = $this->process_page($in);
        $this->assertSame($out, $page->parsed_text());
        $this->assertSame('Add: authors 1-2. Removed parameters. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testVancNamesChecksDoi101364OFS1992ThPmidPmcArxivFirstVariant(): void {
        $in = '{|}{{cs1 config|name-list-style=amp}}<!-- -->{{{|}}}{{cite book| doi = 10.1364/OFS.1992.Th22 | pmid = <!-- --> | pmc = <!-- --> | chapter-url = <!-- --> |  arxiv = <!-- --> | title = Optical Fiber Sensors | chapter = Optical Fibers in Sensor Applications: Designing for Mechanical Reliability | date = 1992 | pages = TH22 | vauthors = }}';
        $out = '{|}{{cs1 config|name-list-style=amp}}<!-- -->{{{|}}}{{cite book| last1 = Glaesemann | first1 = G. S. | last2 = Hawk | first2 = R. M. | doi = 10.1364/OFS.1992.Th22 | pmid = <!-- --> | pmc = <!-- --> | chapter-url = <!-- --> |  arxiv = <!-- --> | title = Optical Fiber Sensors | chapter = Optical Fibers in Sensor Applications: Designing for Mechanical Reliability | date = 1992 | pages = TH22 }}';
        $page = $this->process_page($in);
        $this->assertSame($out, $page->parsed_text());
        $this->assertSame('Add: authors 1-2. Removed parameters. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testVancNamesChecksDoi101364OFS1992ThPmidPmcArxivSecondVariant(): void {
        $in = '{|}{{cs1 config|name-list-style=default}}<!-- -->{{{|}}}{{cite book| doi = 10.1364/OFS.1992.Th22 | pmid = <!-- --> | pmc = <!-- --> | chapter-url = <!-- --> |  arxiv = <!-- --> | title = Optical Fiber Sensors | chapter = Optical Fibers in Sensor Applications: Designing for Mechanical Reliability | date = 1992 | pages = TH22 | vauthors = }}';
        $out = '{|}{{cs1 config|name-list-style=default}}<!-- -->{{{|}}}{{cite book| last1 = Glaesemann | first1 = G. S. | last2 = Hawk | first2 = R. M. | doi = 10.1364/OFS.1992.Th22 | pmid = <!-- --> | pmc = <!-- --> | chapter-url = <!-- --> |  arxiv = <!-- --> | title = Optical Fiber Sensors | chapter = Optical Fibers in Sensor Applications: Designing for Mechanical Reliability | date = 1992 | pages = TH22 }}';
        $page = $this->process_page($in);
        $this->assertSame($out, $page->parsed_text());
        $this->assertSame('Add: authors 1-2. Removed parameters. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testVancNamesChecksDoi101364OFS1992ThPmidPmcArxivThirdVariant(): void {
        $in = '{|}{{cs1 config|name-list-style=}}<!-- -->{{{|}}}{{cite book| doi = 10.1364/OFS.1992.Th22 | pmid = <!-- --> | pmc = <!-- --> | chapter-url = <!-- --> |  arxiv = <!-- --> | title = Optical Fiber Sensors | chapter = Optical Fibers in Sensor Applications: Designing for Mechanical Reliability | date = 1992 | pages = TH22 | vauthors = }}';
        $out = '{|}{{cs1 config|name-list-style=}}<!-- -->{{{|}}}{{cite book| last1 = Glaesemann | first1 = G. S. | last2 = Hawk | first2 = R. M. | doi = 10.1364/OFS.1992.Th22 | pmid = <!-- --> | pmc = <!-- --> | chapter-url = <!-- --> |  arxiv = <!-- --> | title = Optical Fiber Sensors | chapter = Optical Fibers in Sensor Applications: Designing for Mechanical Reliability | date = 1992 | pages = TH22 }}';
        $page = $this->process_page($in);
        $this->assertSame($out, $page->parsed_text());
        $this->assertSame('Add: authors 1-2. Removed parameters. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testVancNamesChecksMiscCitationTidyingEnWPUCBUseDoi101364OFS1992ThPmidPmc(): void {
        $in = '{|}{{cs1 config|name-list-style=vanc}}<!-- -->{{{|}}}{{cite book| doi = 10.1364/OFS.1992.Th22 | pmid = <!-- --> | pmc = <!-- --> | chapter-url = <!-- --> |  arxiv = <!-- --> | title = Optical Fiber Sensors | chapter = Optical Fibers in Sensor Applications: Designing for Mechanical Reliability | date = 1992 | pages = TH22 | vauthors = <!-- -- >}}';
        $out = '{|}{{cs1 config|name-list-style=vanc}}<!-- -->{{{|}}}{{cite book| doi = 10.1364/OFS.1992.Th22 | pmid = <!-- --> | pmc = <!-- --> | chapter-url = <!-- --> |  arxiv = <!-- --> | title = Optical Fiber Sensors | chapter = Optical Fibers in Sensor Applications: Designing for Mechanical Reliability | date = 1992 | pages = TH22 | vauthors = <!-- -- >}}';
        $page = $this->process_page($in);
        $this->assertSame($out, $page->parsed_text());
        $this->assertSame('Misc citation tidying. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testVancNamesChecksMiscCitationTidyingEnWPUCBUseDoi101364OFS1992ThPmidPmcMiscCitationTidyingEnWPUCBUs(): void {
        $in = '{|}{{cs1 config|name-list-style=vanc}}<!-- -->{{{|}}}{{cite book| doi = 10.1364/OFS.1992.Th22 | pmid = <!-- --> | pmc = <!-- --> | chapter-url = <!-- --> |  arxiv = <!-- --> | title = Optical Fiber Sensors | chapter = Optical Fibers in Sensor Applications: Designing for Mechanical Reliability | date = 1992 | pages = TH22 | vauthors = SomeBadExistingData }}';
        $out = '{|}{{cs1 config|name-list-style=vanc}}<!-- -->{{{|}}}{{cite book| doi = 10.1364/OFS.1992.Th22 | pmid = <!-- --> | pmc = <!-- --> | chapter-url = <!-- --> |  arxiv = <!-- --> | title = Optical Fiber Sensors | chapter = Optical Fibers in Sensor Applications: Designing for Mechanical Reliability | date = 1992 | pages = TH22 | vauthors = SomeBadExistingData }}';
        $page = $this->process_page($in);
        $this->assertSame($out, $page->parsed_text());
        $this->assertSame('Misc citation tidying. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testOverwriteTestPage(): void {
        $page = new TestPage();
        $page->overwrite_text('Dogs');
        $this->assertSame('Dogs', $page->parsed_text());
    }

    public function testBotReadRedirect(): void {
        $page = new TestPage();
        $this->assertFalse($page->get_text_from('Wikipedia:UCB'));
    }

    public function testBotReadInvalidNamespace(): void {
        $page = new TestPage();
        $this->assertFalse($page->get_text_from('Bogus:UCBdfasdsfasdfd'));
    }

    public function testBotReadInvalidPage(): void {
        $page = new TestPage();
        $this->assertFalse($page->get_text_from('.'));
    }

    private function readSharedWriteTestPage(TestPage $page, string $title): void {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            if ($page->get_text_from($title)) {
                return;
            }
            if ($attempt < 3) {
                sleep(2);
            }
        }
        self::fail('Could not read the shared Wikipedia write-test page after three attempts: ' . $title);
    }

    public function testBotExpandWrite(): void { // The shared page is only ever written with the expanded citation, so a failed or overlapping run cannot leave it broken. Good revision: https://en.wikipedia.org/w/index.php?title=User:Blocked_Testing_Account/writetest&oldid=1372041963
        $this->requires_secrets(function (): void {
            $api = new WikipediaBot();
            $writeTestPage = 'User:Blocked Testing Account/writetest';
            $trialCitation = '{{Cite journal | doi = 10.1038/nature09068 | pmid=<!-- --> | url=<!-- --> |pmc=<!-- --> |arxiv=<!-- --> |bibcode=<!-- --> |hdl=<!-- --> |s2cid=<!-- --> }}';

            // Expand in memory first and check the result before the shared page is touched.
            // A lookup failure now fails the test without leaving the unexpanded citation on the wiki.
            $expansion = $this->process_page($trialCitation);
            $this->assertTrue(mb_strpos($expansion->edit_summary(), 'journal, ') > 3);
            $expanded_text = $expansion->parsed_text();
            $this->assertTrue(mb_strpos($expanded_text, 'Nature') > 5);

            // Several CI runs (or a developer's local run) can use this page at the same time.
            // Each run writes the same expanded citation plus a comment that is unique to the run, so
            // the page never holds anything but a good citation and every run makes a real edit.
            $run_id = getenv('GITHUB_RUN_ID');
            $run_token = '';
            if (is_string($run_id) && $run_id !== '') {
                $run_token = $run_id . '-';
            }
            $run_token .= bin2hex(random_bytes(4));
            $marker = '<!-- UCB write test ' . $run_token . ' -->';
            $without_marker = static fn (string $text): string => safe_preg_replace('~<!-- UCB write test [A-Za-z0-9-]+ -->$~u', '', $text);

            $page = new TestPage();
            $page_result = false;
            $text_before_write = '';
            $max_attempts = 4;
            for ($attempt = 1; $attempt <= $max_attempts; $attempt++) {
                // Read immediately before writing, so that the revision id and read time are current
                $this->readSharedWriteTestPage($page, $writeTestPage);
                $text_before_write = $page->parsed_text();
                $page->overwrite_text($expanded_text . $marker);
                $page_result = $page->write($api, "Testing bot write function (run " . $run_token . ") | #UCB_Testing");
                if (!$page_result || !$api->last_write_was_skipped()) {
                    break;
                }
                // Someone else edited the page after we read it, so write_page() skipped our edit. Read again and retry
                sleep(random_int(2, 8));
            }
            $this->assertFalse($api->last_write_was_skipped(), 'Write was skipped because of edit conflicts ' . $max_attempts . ' times in a row');
            sleep(6);

            // Double check we can read it back
            $this->readSharedWriteTestPage($page, $writeTestPage);
            $read_back = $without_marker($page->parsed_text());
            if (!$page_result && (bool) getenv('CI')) {
                // Not all "CI" which includes any phpunit, but only GitHub Actions or TRAVIS or other fully automatic CI
                // ! API call failed: '''Your IP address is in a range which has been blocked on all wikis.''' The block was made by [//meta.wikimedia.org/wiki/User:Jon_Kolbert Jon Kolbert] (meta.wikimedia.org). The reason given is ''[[m:NOP|Open Proxy]]: Colocation webhost - Contact [[m:Special:Contact/stewards|stewards]] if you are affected ''. * Start of block: 02:23, 27 October 2019 * Expiration of block: 02:23, 27 October 2021
                $this->assertSame($without_marker($text_before_write), $read_back);
            } else {
                // Another run may have written after us. It wrote the same citation, with a different marker.
                // MediaWiki stores text as NFC, so compare in that form.
                $this->assertSame(normalize_unicode_nfc($expanded_text), normalize_unicode_nfc($read_back));
            }
            $this->assertTrue((bool) getenv('CI') || $page_result); // If we have tokens and are not in CI, then should have worked
            $this->assertTrue(mb_strpos($page->parsed_text(), 'Nature') > 5);
        });
    }

    public function testNobots(): void {
        $api = new WikipediaBot();
        $text = '{{cite thesis|url=https://mathscinet.ams.org/mathscinet-getitem?mr=1234}}{{nobots}}';
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text());
        $this->assertFalse($page->write($api, "Testing bot write function"));
    }

    public function testNobotsChecksUrlMathscinetAmsOrgMathscinetThesis(): void {
        $api = new WikipediaBot();
        $text = '{{cite thesis|url=https://mathscinet.ams.org/mathscinet-getitem?mr=1234}}{{bots|allow=not_you}}';
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text());
        $this->assertFalse($page->write($api, "Testing bot write function"));
    }

    public function testEmptyPage(): void {
        foreach (['', '  ', " \n ", '  move along, nothing to see here ', '  move along, nothing to see here {{}} ', ' }}}}{{{{ ', '{{{{}}', '{{{{  }}', '{{{{}}}}}}}}'] as $text) {
            $page = $this->process_page($text);
            $this->assertSame($text, $page->parsed_text());
        }
    }

    public function testUrlReferencesAAAAA(): void {
        $page = $this->process_page("URL reference test 1 <ref name='bob'>http://doi.org/10.1007/s12668-011-0022-5< / ref>\n Second reference: \n<ref >  [https://www.ncbi.nlm.nih.gov/pmc/articles/PMC3705692/] </ref> URL reference test 1");
        $parsed = preg_replace(['~\| s2cid=5178100 ~', '~\| arxiv=1111\.5297(?:v\d+)? ~'], '', $page->parsed_text());
        if (mb_strpos($parsed, 'last1=Giesa') === false) {
            $this->markTestSkipped('CrossRef API did not respond (rate limit or outage)');
        }
        if (mb_strpos($parsed, 'last1=Mahajan') === false) {
            $this->markTestSkipped('PubMed/CrossRef API did not respond (rate limit or outage)');
        }
        $this->assertSame("URL reference test 1 <ref name='bob'>{{cite journal | last1=Giesa | first1=Tristan | last2=Spivak | first2=David I. | last3=Buehler | first3=Markus J. | title=Reoccurring Patterns in Hierarchical Protein Materials and Music: The Power of Analogies | journal=Bionanoscience | date=2011 | volume=1 | issue=4 | pages=153–161 | doi=10.1007/s12668-011-0022-5 | url=http://doi.org/10.1007/s12668-011-0022-5 }}< / ref>\n Second reference: \n<ref >{{cite journal | last1=Mahajan | first1=P. T. | last2=Pimple | first2=P. | last3=Palsetia | first3=D. | last4=Dave | first4=N. | last5=De Sousa | first5=A. | title=Indian religious concepts on sexuality and marriage | journal=Indian Journal of Psychiatry | date=2013 | volume=55 | issue=Suppl 2 | pages=S256-62 | doi=10.4103/0019-5545.105547 | doi-access=free | pmid=23858264 | pmc=3705692 }}</ref> URL reference test 1", $parsed);
    }

    public function testUrlReferencesAA(): void {
        $page = $this->process_page(" text <ref name='dog' > 10.1063/1.2263373 </ref>");
        $this->assertTrue((bool) mb_strpos($page->parsed_text(), 'title'));
    }

    public function testUrlReferencesBB(): void {
        $page = $this->process_page(" text <ref name='dog' >[http://doi.org/10.1007/s12668-011-0022-5 http://doi.org/10.1007/s12668-011-0022-5]</ref>");
        $this->assertTrue((bool) mb_strpos($page->parsed_text(), 'title'));
    }

    public function testUrlReferencesThatFail(): void {
        $text = 'testUrlReferencesThatFail <ref name="bob">http://this.fails/nothing< / ref> testUrlReferencesThatFail <ref >  http://this.fails/nothing </ref> testUrlReferencesThatFail <ref>10.0001/Rubbish_bot_failure_test</ref>';
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text());
    }

    public function testExpandsJstorReferenceWithinRefTags(): void {
        $text = "<ref>{{doi|10.2307/962034}}</ref>";
        $page = $this->with_jstor_citoid_fixture('962034', fn (): TestPage => $this->process_page($text));
        $this->assertSame('<ref>{{cite journal | last1=Jarman | first1=Douglas | title=Alban Berg, Wilhelm Fliess and the Secret Programme of the Violin Concerto | journal=The Musical Times | date=1983 | volume=124 | issue=1682 | pages=218–223 | doi=10.2307/962034 | jstor=962034 }}</ref>', $page->parsed_text());
    }

    public function testUrlReferencesWithTextChecksTitleAlbanBergWilhelmFliessAndTJournalTheMusicalTimesDate1983Volume124TheMusicalTimes(): void {
        $text = "<ref>Jarman, D. (1983). [https://www.jstor.org/discover/10.2307/962034?uid=3738032&amp;uid=373072751&amp;uid=2&amp;uid=|||||||||3&amp;uid=60&amp;sid=21102523353593 Alban Berg, Wilhelm Fliess and the Secret Programme of the Violin Concerto]. ''The Musical Times'' Vol. 124, No. 1682 (Apr. 1983), pp. 218–223</ref>";
        $page = $this->with_jstor_citoid_fixture('962034', fn (): TestPage => $this->process_page($text));
        $this->assertSame('<ref>{{cite journal | last1=Jarman | first1=Douglas | title=Alban Berg, Wilhelm Fliess and the Secret Programme of the Violin Concerto | journal=The Musical Times | date=1983 | volume=124 | issue=1682 | pages=218–223 | doi=10.2307/962034 | jstor=962034 | url=https://www.jstor.org/stable/962034 }}</ref>', $page->parsed_text());
    }

    public function testUrlReferencesWithTextChecksComplexityStatesThe(): void {
        $text = "<ref>[[Murray Gell-Mann]] (1995) &quot;[http://onlinelibrary.wiley.com/doi/10.1002/cplx.6130010105/pdf What is complexity? Remarks on simplicity and complexity by the Nobel Prize-winning author of The Quark and the Jaguar]&quot; ''Complexity'' states the 'algorithmic information complexity' (AIC) of some string of bits is the shortest length computer program which can print out that string of bits.</ref>";
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text());
    }

    public function testUrlReferencesWithTextChecksTitleNoteOnTheTermBantuAsFirstJournalAfricanStudiesDate1968Volume27(): void {
        $text = "<ref>Raymond O. Silverstein, &quot;A note on the term 'Bantu' as first used by W. H. I. Bleek&quot;, ''African Studies'' 27 (1968), 211–212, [https://www.doi.org/10.1080/00020186808707298 doi:10.1080/00020186808707298].</ref>";
        $page = $this->process_page($text);
        $this->assertSame('<ref>{{cite journal | last1=Silverstein | first1=Raymond O. | title=A note on the term "Bantu" as first used by W. H. I. Bleek | journal=African Studies | date=1968 | volume=27 | issue=4 | pages=211–212 | doi=10.1080/00020186808707298 | url=https://www.doi.org/10.1080/00020186808707298 }}</ref>', $page->parsed_text());
    }

    public function testUrlReferencesWithTextChecksBiodiversityAndConservation(): void { // Has [[ ]] in it
        $text = "<ref>[[Chandra Prakash Kala|Kala, C.P.]] and Ratajc, P. 2012.[https://rd.springer.com/article/10.1007/s10531-012-0246-x &quot;High altitude biodiversity of the Alps and the Himalayas: ethnobotany, plant distribution and conservation perspective&quot;.] ''Biodiversity and Conservation'', 21 (4): 1115–1126.</ref>";
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text());
    }

    public function testExpandsWileyDoiReferenceWithMultipleAuthors(): void {
        $text = "<ref>Stoeckelhuber, Mechthild, Alexander Sliwa, and Ulrich Welsch. &quot;[http://onlinelibrary.wiley.com/doi/10.1002/1097-0185(20000701)259:3%3C312::AID-AR80%3E3.0.CO;2-X/full Histo‐physiology of the scent‐marking glands of the penile pad, anal pouch, and the forefoot in the aardwolf (Proteles cristatus)].&quot; The anatomical record 259.3 (2000): 312-326.</ref>";
        $page = $this->process_page($text);
        $parsed = str_replace('| s2cid=9250632 ', '', $page->parsed_text());
        if (mb_strpos($parsed, 'last1=Stoeckelhuber') === false ||
            mb_strpos($parsed, 'pmid=10861364') === false) {
            $this->markTestSkipped('CrossRef/PubMed API did not respond (rate limit or outage)');
        }
        $this->assertSame('<ref>{{cite journal | last1=Stoeckelhuber | first1=Mechthild | last2=Sliwa | first2=Alexander | last3=Welsch | first3=Ulrich | title=Histo-physiology of the scent-marking glands of the penile pad, anal pouch, and the forefoot in the aardwolf (Proteles cristatus) | journal=The Anatomical Record | date=2000 | volume=259 | issue=3 | pages=312–326 | doi=10.1002/1097-0185(20000701)259:3<312::AID-AR80>3.0.CO;2-X | pmid=10861364 | url=http://onlinelibrary.wiley.com/doi/10.1002/1097-0185(20000701)259:3%3C312::AID-AR80%3E3.0.CO;2-X/full }}</ref>', $parsed);
    }

    public function testExpandsTaylorFrancisReferenceWithMultipleAuthors(): void {
        $text = "<ref>Emma Ambrose, Cas Mudde (2015). ''[http://www.tandfonline.com/doi/abs/10.1080/13537113.2015.1032033 Canadian Multiculturalism and the Absence of the Far Right]'' Nationalism and Ethnic Politics Vol. 21 Iss. 2.</ref>";
        $page = $this->process_page($text);
        $this->assertSame('<ref>{{cite journal | last1=Ambrose | first1=Emma | last2=Mudde | first2=Cas | title=Canadian Multiculturalism and the Absence of the Far Right | journal=Nationalism and Ethnic Politics | date=2015 | volume=21 | issue=2 | pages=213–236 | doi=10.1080/13537113.2015.1032033 | url=http://www.tandfonline.com/doi/abs/10.1080/13537113.2015.1032033 }}</ref>', str_replace('| s2cid=145773856 ', '', $page->parsed_text()));
    }

    public function testExpandsSpringerReferenceWithBibliographicMetadata(): void {
        $text = "<ref>Gregory, T. Ryan. (2008). [https://link.springer.com/article/10.1007/s12052-007-0001-z ''Evolution as Fact, Theory, and Path'']. ''Evolution: Education and Outreach'' 1 (1): 46–52.</ref>";
        $page = $this->process_page($text);
        $this->assertSame('<ref>{{cite journal | last1=Gregory | first1=T. Ryan | title=Evolution as Fact, Theory, and Path | journal=Evolution: Education and Outreach | date=2008 | volume=1 | pages=46–52 | doi=10.1007/s12052-007-0001-z | url=https://link.springer.com/article/10.1007/s12052-007-0001-z }}</ref>', str_replace('| s2cid=19788314 ', '', $page->parsed_text()));
    }

    public function testExpandsAcmReferenceAndLeavesMalformedTextUntouched(): void {
        $text = "<ref>James L. Elshoff, Michael Marcotty, [http://doi.acm.org/10.1145/358589.358596 Improving computer program readability to aid modification], Communications of the ACM, v.25 n.8, p.512-521, Aug 1982.</ref>";
        $page = $this->process_page($text);
        $this->assertSame('<ref>{{cite journal | last1=Elshoff | first1=James L. | last2=Marcotty | first2=Michael | title=Improving computer program readability to aid modification | journal=Communications of the ACM | date=1982 | volume=25 | issue=8 | pages=512–521 | doi=10.1145/358589.358596 | url=http://doi.acm.org/10.1145/358589.358596 }}</ref>', str_replace('| s2cid=30026641 ', '', $page->parsed_text()));
    }

    public function testUrlReferencesWithTextChecksSpecialInput(): void { // Two "urls"
        $text = "<ref>http James L. Elshoff, Michael Marcotty, [http://doi.acm.org/10.1145/358589.358596 Improving computer program readability to aid modification], Communications of the ACM, v.25 n.8, p.512-521, Aug 1982.</ref>";
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text());
    }

    public function testUrlReferencesWithTextChecksSpecialInputFirstVariant(): void { // See also
        $text = "<ref>See Also, James L. Elshoff, Michael Marcotty, [http://doi.acm.org/10.1145/358589.358596 Improving computer program readability to aid modification], Communications of the ACM, v.25 n.8, p.512-521, Aug 1982.</ref>";
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text());
    }

    public function testUrlReferencesWithTextChecksSpecialInputSecondVariant(): void { // Two bad ones. Make sure we do not loop or anything
        $text = "<ref>See Also, James L. Elshoff, Michael Marcotty, [http://doi.acm.org/10.1145/358589.358596 Improving computer program readability to aid modification], Communications of the ACM, v.25 n.8, p.512-521, Aug 1982.</ref>";
        $text = $text . $text;
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text());
    }

    public function testUrlReferencesWithTextChecksSpecialInputThirdVariant(): void {  // One that does not work and returns exact same text
        $text = "<ref>James L. Elshoff, Michael Marcotty, [http://fake.url/10.0001/Rubbish_bot_failure_test Improving computer program readability to aid modification], Communications of the ACM, v.25 n.8, p.512-521, Aug 1982.</ref>";
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text());
    }

    public function testUrlReferencesWithTextChecksSpecialInputFourthVariant(): void {
        $text = "<ref></ref><ref>James L. Elshoff, Michael Marcotty, [http://doi.acm.org/10.1145/358589.358596 Improving computer program readability to aid modification], Communications of the ACM, v.25 n.8, p.512-521, Aug 1982.</ref>";
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text());
    }

    public function testUrlReferencesWithTextChecksWebStrReplace(): void {
        $text = "<ref>{{cite web}}</ref><ref>{{cite web}}</ref><ref>James L. Elshoff, Michael Marcotty, [http://doi.acm.org/10.1145/358589.358596 Improving computer program readability to aid modification], Communications of the ACM, v.25 n.8, p.512-521, Aug 1982.</ref>";
        $page = $this->process_page($text);
        $this->assertSame('<ref>{{cite web}}</ref><ref>{{cite web}}</ref><ref>{{cite journal | last1=Elshoff | first1=James L. | last2=Marcotty | first2=Michael | title=Improving computer program readability to aid modification | journal=Communications of the ACM | date=1982 | volume=25 | issue=8 | pages=512–521 | doi=10.1145/358589.358596 | url=http://doi.acm.org/10.1145/358589.358596 }}</ref>', str_replace('| s2cid=30026641 ', '', $page->parsed_text()));
    }

    public function testUrlReferencesWithTextChecksHttpDoiAcmOrg101145(): void {
        $text = "<ref>[http://doi.acm.org/10.1145/358589.358596 http://doi.acm.org/10.1145/358589.3585964444]</ref>";
        $text = $text . $text;
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text());
    }

    public function testUrlReferencesWithTextAcceptsArxiv08060013ArXivAPIDidNotRespondRateLimPhysRevD78081701(): void {
        sleep(2); // TODO - why is this test so slow
        $text = "<ref>{{arxiv|0806.0013}}</ref>";
        $page = $this->process_page($text);
        if (mb_stripos($page->parsed_text(), 'doi') === false) {
            $this->markTestSkipped('arXiv API did not respond (rate limit or outage)');
        }
        $this->assertTrue((bool) mb_stripos($page->parsed_text(), 'PhysRevD.78.081701'));
    }

    public function testUrlReferencesWithTextAcceptsIsbn97817826262997817826262(): void {
        $text = "<ref>{{isbn|9781782626299}}</ref>";
        $page = $this->process_page($text);
        $this->assertTrue((bool) mb_stripos($page->parsed_text(), '978-1-78262-629-9'));
    }

    public function testUrlReferencesWithTextAcceptsHttpsDoiOrg10230796Jstor962034(): void {
        $text = "<ref>https://doi.org/10.2307/962034{{full}}</ref>";
        $page = $this->with_jstor_citoid_fixture('962034', fn (): TestPage => $this->process_page($text));
        $this->assertTrue((bool) mb_stripos($page->parsed_text(), 'jstor=962034'));
    }

    public function testUrlReferencesWithTextAcceptsHttpsDoiOrg10230796Jstor962034HttpsDoiOrg10230796(): void {
        $text = "<ref>https://doi.org/10.2307/962034{{Bare URL inline}}</ref>";
        $page = $this->with_jstor_citoid_fixture('962034', fn (): TestPage => $this->process_page($text));
        $this->assertTrue((bool) mb_stripos($page->parsed_text(), 'jstor=962034'));
    }

    public function testConfer(): void {
        $text = '{{cite conference|work=Yup}}';
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text());
    }

    public function testMagazine(): void {
        $text = '{{cite magazine|work=Yup}}';
        $page = $this->process_page($text);
        $this->assertTrue((bool) mb_strpos($page->parsed_text(), 'magazine=Yup'));
    }

    public function testThesis(): void {
        $text = '{{cite thesis|url=https://mathscinet.ams.org/mathscinet-getitem?mr=1234}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('1234', $expanded->get2('mr'));
    }

    public function testNobotsChecksUrlMathscinetAmsOrgMathscinetThesisCiteThesisUrlHttpsMathscinet(): void {
        $text = '{{cite thesis|url=https://mathscinet.ams.org/mathscinet-getitem?mr=1234}}{{bots|allow=Citation Bot}}';
        $page = $this->process_page($text);
        $this->assertSame('{{cite thesis| mr=1234 |url=https://mathscinet.ams.org/mathscinet-getitem?mr=1234}}{{bots|allow=Citation Bot}}', $page->parsed_text());
    }

    public function testNobotsChecksUrlMathscinetAmsOrgMathscinetThesisFirstVariant(): void {
        $text = '{{cite thesis|url=https://mathscinet.ams.org/mathscinet-getitem?mr=1234}}{{bots|allow=none}}';
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text());
    }

    public function testNobotsChecksUrlMathscinetAmsOrgMathscinetThesisBotDirectiveForms(): void {
        $text = '{{cite thesis|url=https://mathscinet.ams.org/mathscinet-getitem?mr=1234}}{{bots|allow=BobsCoolBot}}';
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text());
    }

    #[DataProvider('botDirectiveForms')]
    public function testBotDirectiveForms(string $directive, bool $denied): void {
        $text = $directive . '{{cite journal|pages=44-55}}';
        $page = new TestPage();
        $page->parse_text($text);
        $this->assertSame(!$denied, $page->expand_text());
        $this->assertSame($denied ? $text : $directive . '{{cite journal|pages=44–55}}', $page->parsed_text());
        if ($denied) {
            $this->assertFalse($page->write(new WikipediaBot()));
        }
    }

    /** @return array<string, array{string, bool}> */
    public static function botDirectiveForms(): array {
        return [
            'whitespace and multiline' => ["{{ bots |\n deny = Citation bot }}", true],
            'namespace and comma list' => ['{{Template:Bots|deny=Other,Citation_bot}}', true],
            'comment in parameter' => ['{{bots|d<!-- comment -->eny=Citation bot}}', true],
            'nested unrelated parameter' => ['{{bots|reason={{!}}|deny=Citation bot}}', true],
            'legacy optout all' => ['{{ bots | optout=all }}', true],
            'mixed-case deny name' => ['{{bots|Deny=Citation bot}}', true],
            'mixed-case allow none' => ['{{bots|Allow=none}}', true],
            'mixed-case optout all' => ['{{bots|Optout=all}}', true],
            'namespace on nobots' => ['{{Template:Nobots }}', true],
            'exact denial name' => ['{{bots|deny=Not Citation bot}}', false],
            'exact allow name' => ['{{bots|allow=Not Citation bot}}', true],
            'protected denial' => ['<nowiki>{{bots|deny=Citation bot}}</nowiki>', false],
        ];
    }

    #[DataProvider('cs1OptOutProvider')]
    public function testCs1OptOut(string $marker, string $reference, bool $opted_out): void {
        $existing_citation = '{{cite journal|pages=44-55}}';
        $this->with_jstor_citoid_fixture('962034', function () use ($marker, $reference, $existing_citation, $opted_out): TestPage {
            $page = $this->process_page($marker . $reference . $existing_citation);
            $this->assertStringContainsString('{{cite journal|pages=44–55}}', $page->parsed_text());
            if ($opted_out) {
                $this->assertStringContainsString($reference, $page->parsed_text());
                $this->assertStringNotContainsString('Changed bare reference to CS1/2.', $page->edit_summary());
                // Check that reusing the page object for a page without the opt-out still allows expansion.
                $page->parse_text($reference);
                $this->assertTrue($page->expand_text());
            }
            $this->assertStringContainsString('jstor=962034', $page->parsed_text());
            return $page;
        });
    }

    /** @return array<string, array{string, string, bool}> */
    public static function cs1OptOutProvider(): array {
        $bare_url = '<ref>https://doi.org/10.2307/962034</ref>';
        return [
            'bare URL' => ['{{bots|optout=CS1}}', $bare_url, true],
            'DOI template' => ['{{bots|optout=CS1}}', '<ref>{{doi|10.2307/962034}}</ref>', true],
            'plain DOI' => ['{{bots|optout=CS1}}', '<ref>10.2307/962034</ref>', true],
            'DOI with reference text' => ['{{bots|optout=CS1}}', '<ref>Jarman, [https://doi.org/10.2307/962034 Violin Concerto], 1983.</ref>', true],
            'CS2 mode' => ['{{cs1 config|mode=cs2}}{{bots|optout=CS1}}', $bare_url, true],
            'list, spacing and case' => ['{{ Bots | optout = MassMessage, cS1 , afd }}', $bare_url, true],
            'mixed-case parameter name' => ['{{bots|Optout=CS1}}', $bare_url, true],
            'second parameter with a comment' => ['{{Template:Bots|deny=AnotherBot|optout=CS1<!-- keep simple references -->}}', $bare_url, true],
            'protected regions' => ['<!-- {{bots|optout=CS1}} --><nowiki>{{bots|optout=CS1}}</nowiki>', $bare_url, false],
            'nested unrelated parameter' => ['{{bots|reason={{!}}|optout=CS1}}', $bare_url, true],
            'unrelated opt-out' => ['{{bots|optout=CS12}}', $bare_url, false],
        ];
    }

    public function testCs1OptOutDoesNotOverrideBotDenial(): void {
        $text = '{{bots|optout=CS1}}{{bots|deny=Citation bot}}{{cite journal|pages=44-55}}';
        $page = new TestPage();
        $page->parse_text($text);

        $this->assertFalse($page->expand_text());
        $this->assertSame($text, $page->parsed_text());
    }

    public function testODNBChecksTitlePierrepointAlbert19051992CiteODNB(): void {
        $text = '{{Cite ODNB|title=Pierrepoint, Albert, (1905–1992)|ref=harv}} {{ODNBsub}}';
        $page = $this->process_page($text);
        $this->assertSame('{{Cite ODNB|title=Pierrepoint, Albert, (1905–1992)}} ', $page->parsed_text());
    }

    public function testOdnbRemovalDoesNotCarryOverToTheNextPage(): void {
        $page = new TestPage();
        $page->parse_text('{{Cite ODNB|title=Pierrepoint, Albert, (1905–1992)}} {{ODNBsub}}');
        $this->assertTrue($page->expand_text());
        $this->assertStringContainsString('ODNBsub', $page->edit_summary());

        $page->parse_text('{{cite journal|pages=44-55}}');
        $this->assertTrue($page->expand_text());
        $this->assertStringNotContainsString('ODNBsub', $page->edit_summary());
    }

    public function testODNBChecksTitlePierrepointAlbert19051992CiteODNBCiteODNBTitlePierrepointAlbe(): void {
        $text = '{{Cite ODNB|title=Pierrepoint, Albert,_(1905–1992)}} {{ODNBsub}}';
        $page = $this->process_page($text);
        $this->assertSame('{{Cite ODNB|title=Pierrepoint, Albert,_(1905–1992)}} ', $page->parsed_text());
    }

    public function testODNBChecksTitlePierrepointAlbert19051992CiteODNBFirstVariant(): void {
        $text = '{{Cite ODNB|title=Pierrepoint,_Albert,_(1905–1992)}} {{ODNBsub}}';
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text()); // two underscores
    }

    public function testODNBChecksTitlePierrepointAlbert19051992CiteODNBSecondVariant(): void {
        $text = '{{Cite ODNB|title=Pierrepoint, Albert, (1905–1992)}}{{Yup}}{{ODNBsub}}';
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text()); // template in the way
    }

    public function testBadWikiTextPage(): void {
        $text = "{{cite journal|doi=10.2307/962034}}{{cite journal|<ref></ref>doi=10.2307/962034}}";
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text());
    }

    public function testWikiTitlePrint(): void {
        $text = 'John Smith';
        $output = wiki_link($text);
        $this->assertSame('Wikipedia page : John Smith', $output);
    }

    public function testChapterUrlLots(): void {
        $text = "{{new cambridge medieval history|chapterurl=https://cnn.com|chapter=XYX}}";
        $page = $this->process_page($text);
        $this->assertSame("{{new cambridge medieval history|chapter-url=https://cnn.com|chapter=XYX}}", $page->parsed_text());
        $this->assertSame('Normalized parameter names. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testChapterUrlChanges(): void {
        $text = "{{cite book|chapter-url=https://pep-web.org|title=X}}";
        $page = $this->process_page($text);
        $this->assertSame("{{cite book|url=https://pep-web.org|title=X}}", $page->parsed_text());
        $this->assertSame('Added url. Removed URL that duplicated identifier. Normalized parameter names. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testRefHarv(): void {
        $text = "{{cite iucn|ref=harv}}";
        $page = $this->process_page($text);
        $this->assertSame("{{cite iucn}}", $page->parsed_text());
        $this->assertSame('Removed redundant ref parameter. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testRefBlank(): void {
        $text = "{{cite iucn|ref=}}";
        $page = $this->process_page($text);
        $this->assertSame("{{cite iucn}}", $page->parsed_text());
        $this->assertSame('Removed redundant ref parameter. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testODNBsubRemoval(): void {
        $text = "{{cite ODNB|title=Test Article|author=John Doe}}{{ODNBsub}}";
        $page = $this->process_page($text);
        $this->assertSame("{{cite ODNB|title=Test Article|author=John Doe}}", $page->parsed_text());
        $this->assertSame('Removed ODNBsub template. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testInterview(): void {
        $text = "{{cite interview|url=https://books.google.com/books?id=Sw4EAAAAMBAJ&pg=PT12&dq=%22The+Dennis+James+Carnival%22#v=onepage&q=%22The%20Dennis%20James%20Carnival%22&f=false}}";
        $template = $this->process_citation($text);
        $this->assertSame("https://books.google.com/books?id=Sw4EAAAAMBAJ&dq=%22The+Dennis+James+Carnival%22&pg=PT12", $template->get('url'));
    }

    public function testAddEditorsSummary(): void {
        $text = "{{Cite journal | doi-access=free|url=http://www.hbw.com/species/somali-pigeon-columba-oliviae|title=Somali Pigeon (Columba oliviae)|journal=Birds of the World|date=4 March 2020|last1=Baptista|first1=Luis F.|last2=Trail|first2=Pepper W.|last3=Horblit|first3=H. M.|last4=Sharpe|first4=Christopher J.|last5=Boesman|first5=Peter F. D.|last6=Garcia|first6=Ernest|doi=10.2173/bow.sompig1.01}}";
        $page = $this->process_page($text);
        $this->assertSame('Add: editors 1-5. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testConvertURLSummary(): void {
        $text = "{{cite thesis |last=Hopkins-Weise |first=Jeffrey Ellis |date=2003-09-01 |title=Australian Involvement in the New Zealand Wars of the 1840s and 1860s |type=MPhil. |chapter=Sydney Manufacture of Coehorn Mortars |publisher=University of Queensland |docket= |oclc= |url=https://espace.library.uq.edu.au/data/UQ_198457/the17900.pdf?Expires=1650241198&Key-Pair-Id=APKAJKNBJ4MJBJNC6NLQ&Signature=gEyFpad5YhGNqdoOeq-utC-RLOB7KujpHfPCaNrUj-9KgjhunuqaY6gX5TIIrPQigy4To58NDSqVyGgr4a2DUE9O6AaiO8RjnVG8LDJWrgZqykR0H4xO8rJAy5cnCaTvhFhyAbeJLP7cOrqSgUfyuXvNO46SxiNoW3QNP-futcvJi7hbCKhYVJmTjoPl0HdsNunU3238Y8t2U3eCBtITFfiWcLXuX4od8xDf9Hbpb0~JwsZhyRnhzN0gv8FvD2V2vTku-MYR5H8KzcPsl3ovlP9HZ74cnlQpBXv4XKjG~6LzCBYHsnbNPxHERYLwR1qjnlrKTSAVBrV3mZ05z9Z2jQ__ |access-date=2022-04-18|page=57}}";
        $page = $this->process_page($text);
        $this->assertSame('Misc citation tidying. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testConvertURLSummaryChecksLastHopkinsWeiseFirstJeffreyEllisDate20030901TitleAustralianInvolvementInThe(): void {
        $text = "{{cite web |last=Hopkins-Weise |first=Jeffrey Ellis |date=2003-09-01 |title=Australian Involvement in the New Zealand Wars of the 1840s and 1860s |type=MPhil. |chapter=Sydney Manufacture of Coehorn Mortars |publisher=University of Queensland |docket= |oclc= |url=https://espace.library.uq.edu.au/data/UQ_198457/the17900.pdf?Expires=1650241198&Key-Pair-Id=APKAJKNBJ4MJBJNC6NLQ&Signature=gEyFpad5YhGNqdoOeq-utC-RLOB7KujpHfPCaNrUj-9KgjhunuqaY6gX5TIIrPQigy4To58NDSqVyGgr4a2DUE9O6AaiO8RjnVG8LDJWrgZqykR0H4xO8rJAy5cnCaTvhFhyAbeJLP7cOrqSgUfyuXvNO46SxiNoW3QNP-futcvJi7hbCKhYVJmTjoPl0HdsNunU3238Y8t2U3eCBtITFfiWcLXuX4od8xDf9Hbpb0~JwsZhyRnhzN0gv8FvD2V2vTku-MYR5H8KzcPsl3ovlP9HZ74cnlQpBXv4XKjG~6LzCBYHsnbNPxHERYLwR1qjnlrKTSAVBrV3mZ05z9Z2jQ__ |access-date=2022-04-18|page=57}}";
        $page = $this->process_page($text);
        $this->assertSame('Altered template type. Added chapter-url. Removed or converted URL. Normalized parameter names. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testConvertCiteNews(): void {
        $text = "{{Cite news|doi=10.1088/1742-6596/1087/6/062024|pmid=<!-- -->|pmc=<!-- -->}}";
        $template = $this->process_citation($text);
        $this->assertSame('10.1088/1742-6596/1087/6/062024', $template->get2('doi'));
        $this->assertSame('The application of 3D technology in video games', $template->get2('title'));
        $this->assertSame('1087', $template->get2('volume'));
        $this->assertSame('cite news', $template->wikiname());
    }

    public function testDuplicateStuff(): void {
        $text = "{{cite journal|chapter-url=https://cnn.com|chapterurl=|accessdate=|access-date=2020-10-10|url=https://cnn2.com}}";
        $template = $this->process_citation($text);
        $this->assertSame('https://cnn.com', $template->get2('chapter-url'));
        $this->assertSame('2020-10-10', $template->get2('access-date'));
        $this->assertSame('https://cnn2.com', $template->get2('url'));
        $this->assertNull($template->get2('chapterurl'));
        $this->assertNull($template->get2('accessdate'));
    }

    public function testPMIDwithComment(): void { /* Make sure we do not get PMID out of alignment */
        $this->sleep_pubmed();
        $text_inn = '{{cite journal|pmid=24432}}{{cite journal|pmid=<!-- -->}}{{cite journal|pmid=34232}}';
        $text_out = '{{cite journal|last1=Fung |first1=K. P. |last2=Ng |first2=M. H. |title=Purification of human diploid fibroblast interferon by immobilized neuraminidase |journal=Archives of Virology |date=1978 |volume=56 |issue=1–2 |pages=1–6 |doi=10.1007/BF01317278 |pmid=24432}}{{cite journal|pmid=<!-- -->}}{{cite journal|title=Oral epidemiology |journal=South African Medical Journal = Suid-Afrikaanse Tydskrif vir Geneeskunde |date=1978 |volume=54 |issue=21 |pages=843–844 |pmid=34232}}';
        $page = $this->process_page($text_inn);
        $result = $page->parsed_text();
        if (!str_contains($result, 'Fung') || !str_contains($result, 'Oral epidemiology')) {
            $this->markTestSkipped('PubMed API did not respond (rate limit or outage)');
        }
        $this->assertSame($text_out, $result);
    }

    public function testTitleToChapterOnlyChangeIsNotEdit(): void { // Report 1: title->chapter with no other changes should not trigger edit
        $page = new TestPage();
        $page->parse_text('{{cite book|title=Test Article Title}}');
        $page->overwrite_text('{{cite book|chapter=Test Article Title}}');
        $this->assertFalse($page->expand_text());
    }

    public function testTitleToChapterBundledWithOtherChangesIsEdit(): void { // Report 1: title->chapter bundled with other real changes should trigger edit
        $page = new TestPage();
        $page->parse_text('{{cite book|title=Test Article Title}}');
        $page->overwrite_text('{{cite book|chapter=Test Article Title|publisher=Some Publisher}}');
        $this->assertTrue($page->expand_text());
    }

    public function testCiteEncyclopediaTitleNotChangedToChapter(): void { // Report 2: title->chapter should not happen in cite encyclopedia
        $page = new TestPage();
        $page->parse_text('{{cite encyclopedia|title=Test Entry Title}}');
        $page->overwrite_text('{{cite encyclopedia|chapter=Test Entry Title}}');
        $this->assertFalse($page->expand_text());
    }

    public function testChapterToTitleOnlyChangeIsNotEdit(): void { // chapter->title with no other changes should not trigger edit
        $page = new TestPage();
        $page->parse_text('{{cite web|chapter=Test Article Title}}');
        $page->overwrite_text('{{cite web|title=Test Article Title}}');
        $this->assertFalse($page->expand_text());
    }

    public function testNewTitleAdditionIsEdit(): void { // Genuine title= addition (no pre-existing title) must still trigger edit
        $page = new TestPage();
        $page->parse_text('{{cite web|url=https://example.com}}');
        $page->overwrite_text('{{cite web|url=https://example.com|title=Some Article}}');
        $this->assertTrue($page->expand_text());
    }

    public function testNewUrlAdditionIsEdit(): void { // Genuine url= addition (no pre-existing url) must still trigger edit
        $page = new TestPage();
        $page->parse_text('{{cite web|title=Some Article}}');
        $page->overwrite_text('{{cite web|title=Some Article|url=https://example.com}}');
        $this->assertTrue($page->expand_text());
    }

    public function testCS2ModeBareUrl(): void {
        // When CS2 mode is active, bare URL ref expansion uses {{citation}}
        // instead of {{cite web}}. The wrapper may be reverted if no metadata
        // is found, but we verify no {{cite web}} is present.
        $page = $this->process_page('{{cs1 config|mode=cs2}}
<ref>https://doi.org/10.1007/s12668-011-0022-5</ref>');
        $parsed = $page->parsed_text();
        if (mb_strpos($parsed, 'doi=10.1007/s12668-011-0022-5') !== false
            && mb_strpos($parsed, 'title=') !== false) {
            $this->assertStringNotContainsString('{{cite web', $parsed);
        } else {
            $this->markTestSkipped('CrossRef or DOI expansion did not respond (rate limit or outage)');
        }
    }

    public function testCosmeticWhitespaceOnlyNotEdit(): void { // Whitespace-only change should not trigger edit
        $page = new TestPage();
        $page->parse_text('{{cite web|url=https://example.com|title=Hello}}');
        $page->overwrite_text('{{cite web|url=https://example.com|title=Hello  }}');
        $this->assertFalse($page->expand_text());
    }

    public function testCosmeticBlankParamOnlyNotEdit(): void { // Blank param additions should not trigger edit
        $page = new TestPage();
        $page->parse_text('{{cite web|url=https://example.com|title=Hello}}');
        $page->overwrite_text('{{cite web|url=https://example.com|title=Hello|date=}}');
        $this->assertFalse($page->expand_text());
    }

    public function testCapsOkBiorxivNormalization(): void { // Case-only change for biorxiv should not trigger edit
        $page = new TestPage();
        $page->parse_text('{{cite biorxiv|title=Test}}');
        $page->overwrite_text('{{cite BioRxiv|title=Test}}');
        $this->assertFalse($page->expand_text());
    }

    public function testFixCosmeticRenumberingOnly(): void {
        $page = new TestPage();
        $page->parse_text('{{cite web|url=https://example.com|title=Hi|last=Smith|first=J}}');
        $page->overwrite_text('{{cite web|url=https://example.com|title=Hi|last1=Smith|first1=J}}');
        $this->assertFalse($page->expand_text());
    }

    #[DataProvider('dateStyleProvider')]
    public function testPageDateStyleConfiguration(
        string $text,
        DateStyle $expected
    ): void {
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text());
        $this->assertSame($expected, $page->get_date_style());
    }

    /**
     * @return array<string, array{string, DateStyle}>
     */
    public static function dateStyleProvider(): array {
        return [
            'use dmy dates' => [
                '{{Use dmy dates}}{{cite web}}',
                DateStyle::DATES_DMY,
            ],
            'use mdy dates' => [
                '{{Use mdy dates}}{{cite web}}',
                DateStyle::DATES_MDY,
            ],
            'short dmy template' => [
                '{{dmy}}{{cite web}}',
                DateStyle::DATES_DMY,
            ],
            'short mdy template' => [
                '{{mdy}}{{cite web}}',
                DateStyle::DATES_MDY,
            ],
            'use dmy alias' => [
                '{{Use dmy}}{{cite web}}',
                DateStyle::DATES_DMY,
            ],
            'use mdy alias' => [
                '{{Use mdy}}{{cite web}}',
                DateStyle::DATES_MDY,
            ],

            // set_date_pattern() checks MDY first, then DMY,
            // so DMY wins when both forms are present.
            'mdy followed by dmy' => [
                '{{Use mdy dates}}{{Use dmy dates}}{{cite web}}',
                DateStyle::DATES_DMY,
            ],
            'dmy followed by mdy still resolves dmy' => [
                '{{Use dmy dates}}{{Use mdy dates}}{{cite web}}',
                DateStyle::DATES_DMY,
            ],
            'short mdy followed by short dmy' => [
                '{{mdy}}{{dmy}}{{cite web}}',
                DateStyle::DATES_DMY,
            ],
            'short dmy followed by short mdy' => [
                '{{dmy}}{{mdy}}{{cite web}}',
                DateStyle::DATES_DMY,
            ],

            'case insensitive mdy' => [
                '{{USE MDY DATES}}{{cite web}}',
                DateStyle::DATES_MDY,
            ],
            'case insensitive dmy' => [
                '{{USE DMY DATES}}{{cite web}}',
                DateStyle::DATES_DMY,
            ],

            'mdy with parameter' => [
                '{{Use mdy dates|date=August 2026}}{{cite web}}',
                DateStyle::DATES_MDY,
            ],
            'dmy with parameter' => [
                '{{Use dmy dates|date=August 2026}}{{cite web}}',
                DateStyle::DATES_DMY,
            ],

            'no date configuration' => [
                '{{cite web}}',
                DateStyle::DATES_WHATEVER,
            ],
            'unrelated date-like template' => [
                '{{date|2026-08-23}}{{cite web}}',
                DateStyle::DATES_WHATEVER,
            ],
        ];
    }

    #[DataProvider('nameListStyleProvider')]
    public function testPageNameListStyleConfiguration(
        string $text,
        VancStyle $expected
    ): void {
        $page = $this->process_page($text);
        $page->expand_text();
        $this->assertSame($text, $page->parsed_text());
        $this->assertSame($expected, $page->get_name_list_style());
    }

    /**
     * @return array<string, array{string, VancStyle}>
     */
    public static function nameListStyleProvider(): array {
        return [
            'vancouver' => [
                '{{cs1 config |name-list-style=vanc }}{{cite web}}',
                VancStyle::NAME_LIST_STYLE_VANC,
            ],
            'default' => [
                '{{cs1 config |name-list-style=default }}{{cite web}}',
                VancStyle::NAME_LIST_STYLE_DEFAULT,
            ],
            'none' => [
                '{{cs1 config |name-list-style=none }}{{cite web}}',
                VancStyle::NAME_LIST_STYLE_DEFAULT,
            ],
            'serial' => [
                '{{cs1 config |name-list-style=serial }}{{cite web}}',
                VancStyle::NAME_LIST_STYLE_AND,
            ],
            'and' => [
                '{{cs1 config |name-list-style=and }}{{cite web}}',
                VancStyle::NAME_LIST_STYLE_AND,
            ],
            'amp' => [
                '{{cs1 config |name-list-style=amp }}{{cite web}}',
                VancStyle::NAME_LIST_STYLE_AMP,
            ],
            'ampersand' => [
                '{{cs1 config |name-list-style=ampersand }}{{cite web}}',
                VancStyle::NAME_LIST_STYLE_AMP,
            ],

            'case insensitive vanc' => [
                '{{CS1 CONFIG |NAME-LIST-STYLE=VANC }}{{cite web}}',
                VancStyle::NAME_LIST_STYLE_VANC,
            ],
            'spacing variations' => [
                '{{ cs1 config    | name-list-style = vanc }}{{cite web}}',
                VancStyle::NAME_LIST_STYLE_VANC,
            ],

            'unknown value falls back to default' => [
                '{{cs1 config |name-list-style=doggiesandcats }}{{cite web}}',
                VancStyle::NAME_LIST_STYLE_DEFAULT,
            ],
            'no cs1 config' => [
                '{{cite web}}',
                VancStyle::NAME_LIST_STYLE_DEFAULT,
            ],

            // Only the first matching cs1 config is used.
            'unknown first then unknown' => [
                '{{cs1 config |name-list-style=doggiesandcats }}'
                . '{{cs1 config |name-list-style=fries }}'
                . '{{cite web}}',
                VancStyle::NAME_LIST_STYLE_DEFAULT,
            ],
            'unknown first then vanc' => [
                '{{cs1 config |name-list-style=doggiesandcats }}'
                . '{{cs1 config |name-list-style=vanc }}'
                . '{{cite web}}',
                VancStyle::NAME_LIST_STYLE_DEFAULT,
            ],
            'vanc first then unknown' => [
                '{{cs1 config |name-list-style=vanc }}'
                . '{{cs1 config |name-list-style=fries }}'
                . '{{cite web}}',
                VancStyle::NAME_LIST_STYLE_VANC,
            ],
            'vanc first then amp' => [
                '{{cs1 config |name-list-style=vanc }}'
                . '{{cs1 config |name-list-style=amp }}'
                . '{{cite web}}',
                VancStyle::NAME_LIST_STYLE_VANC,
            ],
            'amp first then vanc' => [
                '{{cs1 config |name-list-style=amp }}'
                . '{{cs1 config |name-list-style=vanc }}'
                . '{{cite web}}',
                VancStyle::NAME_LIST_STYLE_AMP,
            ],
        ];
    }

    #[DataProvider('pageDisplayAuthorsProvider')]
    public function testPageDisplayAuthorsConfiguration(
        string $text,
        string $expected
    ): void {
        $page = $this->process_page($text);
        $page->expand_text();
        $this->assertSame($expected, $page->get_page_display_authors());
        $this->assertSame($text, $page->parsed_text());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function pageDisplayAuthorsProvider(): array {
        return [
            'etal' => [
                '{{cs1 config |display-authors=etal }}{{cite web}}',
                'etal',
            ],
            'numeric' => [
                '{{cs1 config |display-authors=5 }}{{cite web}}',
                '5',
            ],
            'uppercase normalized' => [
                '{{cs1 config |display-authors=ETAL }}{{cite web}}',
                'etal',
            ],
            'missing setting' => [
                '{{cite web}}',
                '',
            ],
        ];
    }

    public function testRenamingAuthorToLastAloneIsNotSaved(): void {
        foreach (['', '1'] as $n) {
            $page = new TestPage();
            $page->parse_text("{{cite journal |author{$n}=Smith |first{$n}=John |title=An imaginary fixture article |journal=Imaginary Fixture Quarterly |date=2001}}");
            $this->assertFalse($page->expand_text());
            $this->assertSame("{{cite journal |last{$n}=Smith |first{$n}=John |title=An imaginary fixture article |journal=Imaginary Fixture Quarterly |date=2001}}", $page->parsed_text());
        }
    }

    public function testRenamingAuthorAlongsideARealChangeIsSaved(): void {
        $page = new TestPage();
        $page->parse_text('{{cite journal |author=Smith |first=John |title=An imaginary fixture article |journal=Imaginary Fixture Quarterly |date=2020-05}}');
        $this->assertTrue($page->expand_text());
    }
}
