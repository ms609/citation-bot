<?php
declare(strict_types=1);

/*
 * Tests for Template.php
 */

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class TemplatePart2Test extends testBaseClass {
    public function testExplicitZeroLocatorsSurviveCleanup(): void {
        foreach (['issue=0', 'number=0', 'issue=|issue=0', 'number=No. 0', 'issue=00'] as $params) {
            $template = $this->prepare_citation('{{cite journal|title=Editorial|journal=OUSL Journal|volume=1|' . $params . '}}');
            $template->tidy();
            $name = str_starts_with($params, 'number') ? 'number' : 'issue';
            $this->assertSame($params === 'issue=00' ? null : '0', $template->get2($name));
        }
    }

    public function testZeroYearAndCombinedZeroIssueAreHandledIndependently(): void {
        $template = $this->prepare_citation('{{cite journal|title=Editorial|journal=OUSL Journal|year=0|volume=1(0)}}');
        $template->tidy();
        $this->assertNull($template->get2('year'));
        $this->assertSame('1', $template->get('volume'));
        $this->assertSame('0', $template->get('issue'));
    }

    public function testTidyWorkCitationEmptyWorkRemovesWork(): void {
        $text = "{{citation|work=|website=X}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertNull($template->get2('work'));
    }

    public function testTidyWorkCiteWebEmptyWorkRemovesWork(): void {
        $text = "{{cite web|work=}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertNull($template->get2('work'));
    }

    public function testTidyWorkCiteJournalEmptyWork(): void {
        $text = "{{cite journal|work=}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame( '{{cite journal}}', $template->parsed_text());
    }

    public function testTidyChapterTitleSeries(): void {
        $text = "{{cite book|chapter=X|title=X}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertNull($template->get2('title'));
    }

    public function testTidyChapterTitleSeriesCiteJournalRemovesChapter(): void {
        $text = "{{cite journal|chapter=X|title=X}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertNull($template->get2('chapter'));
    }

    public function testTidyKeepsBookSeriesThatIsPartOfTitle(): void {
        $template = $this->make_citation('{{cite book|title=All About Fatal Fury 3|series=All About|volume=10|page=253}}');
        $template->final_tidy();
        $this->assertSame('All About', $template->get2('series'));
        $this->assertSame('10', $template->get2('volume'));
    }

    public function testTidyRemovesBookSeriesIdenticalToTitle(): void {
        $template = $this->make_citation('{{cite book|title=All About|series=All about}}');
        $template->final_tidy();
        $this->assertNull($template->get2('series'));
    }

    public function testTidyChapterNotJournal(): void {
        $text = "{{cite web|chapter=X|title=Y|url=Z}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('cite book', $template->wikiname());
    }

    public function testOxfordDoiConvertsLowercaseCiteWebToBook(): void {
        $text = "{{cite web|chapter=X|title=Y|url=Z|doi=10.1093/1}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('cite book', $template->wikiname());
    }

    public function testOxfordDoiConvertsCapitalizedCiteWebToBook(): void {
        $text = "{{Cite web|chapter=X|title=Y|url=Z|doi=10.1093/1}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('cite book', $template->wikiname());
    }

    public function testPrintWarning(): void { // We don't check, but it does cover code
        $text = "{{cite journal|page=3-4}}";
        $template = $this->process_citation($text);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testRemovePg(): void {
        $text = "{{cite journal|page=pg. 343}}";
        $template = $this->process_citation($text);
        $this->assertSame('343', $template->get2('page'));
    }

    public function testRemovePgCiteJournalPagesPg343349SetsPagesTo343349(): void {
        $text = "{{cite journal|pages=pg. 343–349}}";
        $template = $this->process_citation($text);
        $this->assertSame('343–349', $template->get2('pages'));
    }

    public function testTidyReutersCiteWebNewspaperReutersSetsAgencyToReuters(): void {
        $text = "{{cite web|newspaper=Reuters}}";
        $template = $this->process_citation($text);
        $this->assertSame('Reuters', $template->get2('agency'));
        $this->assertNull($template->get2('newspaper'));
    }

    public function testTidyReutersCiteNewsNewspaperReutersPreservesNewspaper(): void {
        $text = "{{cite news|newspaper=Reuters}}";
        $template = $this->process_citation($text);
        $this->assertSame('Reuters', $template->get2('newspaper'));
        $this->assertNull($template->get2('work'));
    }

    public function testTidyReutersCiteWebUrlReutersComSetsWorkToReuters(): void {
        $text = "{{cite web|newspaper=Reuters|url=reuters.com}}";
        $template = $this->process_citation($text);
        $this->assertSame('Reuters', $template->get2('work'));
        $this->assertNull($template->get2('newspaper'));
    }

    public function testTidyReutersCiteNewsUrlReutersComSetsNewspaperToReuters(): void {
        $text = "{{cite news|newspaper=Reuters|url=reuters.com}}";
        $template = $this->process_citation($text);
        $this->assertSame('Reuters', $template->get2('newspaper'));
        $this->assertNull($template->get2('work'));
    }

    public function testETCTidy(): void {
        $text = "{{cite web|pages=342 etc}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('pages');
        $this->assertSame('342 etc.', $template->get2('pages'));
    }

    public function testZOOKEYStidy(): void {
        $text = "{{cite journal|journal=[[zOOkeys]]|volume=333|issue=22}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $this->assertNull($template->get2('volume'));
        $this->assertSame('22', $template->get2('issue'));
    }

    public function testTidyViaStuffCiteJournalAJstorRemovesVia(): void {
        $text = "{{cite journal|via=A jstor|jstor=X}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('via');
        $this->assertNull($template->get2('via'));
    }

    public function testTidyViaStuffCiteJournalGoogleBooksEtcRemovesVia(): void {
        $text = "{{cite journal|via=google books etc|isbn=X}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('via');
        $this->assertNull($template->get2('via'));
    }

    public function testTidyViaStuffCiteJournalQuestiaEtcRemovesVia(): void {
        $text = "{{cite journal|via=questia etc|isbn=X}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('via');
        $this->assertNull($template->get2('via'));
    }

    public function testTidyViaStuffCiteJournalLibraryRemovesVia(): void {
        $text = "{{cite journal|via=library}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('via');
        $this->assertNull($template->get2('via'));
    }

    public function testTidyViaRemovesRedundantBbcCredit(): void {
        foreach (['publisher=BBC News Online', 'work=BBC News Online'] as $source) {
            foreach (['BBC', 'The BBC', 'bbc.co.uk'] as $via) {
                $template = $this->make_citation('{{cite web|' . $source . '|via=' . $via . '}}');
                $template->tidy_parameter('via');
                $this->assertNull($template->get2('via'), $source . '|via=' . $via);
            }
        }
    }

    public function testTidyViaKeepsDistinctBbcCredit(): void {
        $template = $this->make_citation('{{cite web|publisher=Reuters|via=BBC}}');
        $template->tidy_parameter('via');
        $this->assertSame('BBC', $template->get2('via'));

        $template = $this->make_citation('{{cite web|publisher=BBC News Online|via=Reuters}}');
        $template->tidy_parameter('via');
        $this->assertSame('Reuters', $template->get2('via'));
    }

    public function testTidyViaKeepsUnrelatedOrSpecificBbcCredits(): void {
        foreach ([
            ['BBC News', 'BBC Monitoring'],
            ['ABBC Press', 'BBC'],
            ['BBC News', 'Example BBC Archives'],
            ['BBC', 'BBC News'],
        ] as [$publisher, $via]) {
            $template = $this->make_citation('{{cite web|publisher=' . $publisher . '|via=' . $via . '}}');
            $template->tidy_parameter('via');
            $this->assertSame($via, $template->get2('via'));
        }
    }

    public function testConversionOfURLCiteJournalAmsMathscinetGetitem(): void {
        $text = "{{cite journal|url=https://mathscinet.ams.org/mathscinet-getitem?mr=0012343|chapterurl=https://mathscinet.ams.org/mathscinet-getitem?mr=0012343}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->get_identifiers_from_url());
        $this->assertSame('0012343', $template->get2('mr'));
    }

    public function testConversionOfURLCiteWebWorldcatIssn12341234(): void {
        $text = "{{cite web|url=http://worldcat.org/issn/1234-1234}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->get_identifiers_from_url()); // ISSN is no longer added from WorldCat URL
        $this->assertNull($template->get2('issn'));
        $this->assertSame('http://worldcat.org/issn/1234-1234', $template->get2('url'));
    }

    public function testConversionOfURLCiteWebLoc(): void {
        $text = "{{cite web|url=http://lccn.loc.gov/1234}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->get_identifiers_from_url());
        $this->assertSame('1234', $template->get2('lccn'));
        $this->assertNull($template->get2('url'));
    }

    public function testConversionOfURLCiteWebOpenlibraryBooksOl(): void {
        $text = "{{cite web|url=http://openlibrary.org/books/OL/1234W}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->get_identifiers_from_url());
        $this->assertSame('1234W', $template->get2('ol'));
        $this->assertNull($template->get2('url'));
    }

    public function testTidyJSTOR(): void {
        $text = "{{cite web|jstor=https://www.jstor.org/stable/123456}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('jstor');
        $this->assertSame('123456', $template->get2('jstor'));
        $this->assertSame('cite journal', $template->wikiname());
    }

    public function testAuthorCiteWebJoeJonesSetsAuthor1ToJoeJones(): void {
        $text = "{{cite web|title=X}}";
        $template = $this->make_citation($text);
        $template->set('author1', 'Joe Jones Translated by John Smith');
        $template->tidy_parameter('author1');
        $this->assertSame('Joe Jones', $template->get2('author1'));
        $this->assertSame('Translated by John Smith', $template->get2('others'));
    }

    public function testAuthorsAndAppendCiteWebJoeJonesSetsAuthor1ToJoeJones(): void {
        $text = "{{cite web|title=X}}";
        $template = $this->make_citation($text);
        $template->set('others', 'Kim Bill'); // Must use set
        $template->set('author1', 'Joe Jones Translated by John Smith');
        $template->tidy_parameter('author1');
        $this->assertSame('Joe Jones', $template->get2('author1'));
        $this->assertSame('Kim Bill; Translated by John Smith', $template->get2('others'));
    }

    public function testAuthorsAndAppendCiteWebCitationBotPlaceholderCommentSetsOthersToCitationBotPlaceholder(): void {
        $text = "{{cite web|title=X}}";
        $template = $this->make_citation($text);
        $template->set('others', 'CITATION_BOT_PLACEHOLDER_COMMENT');
        $template->set('author1', 'Joe Jones Translated by John Smith');
        $this->assertSame('CITATION_BOT_PLACEHOLDER_COMMENT', $template->get2('others'));
        $this->assertSame('Joe Jones Translated by John Smith', $template->get2('author1'));
    }

    public function testVolumeIssueDemixingCiteJournalDoi100001RubbishBotSetsVolumeTo12(): void {
        $text = '{{cite journal|issue = volume 12|doi=10.0001/Rubbish_bot_failure_test}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('12', $prepared->get2('volume'));
        $this->assertNull($prepared->get2('issue'));
    }

    public function testVolumeIssueDemixingCiteJournalDoi100001RubbishBotSetsVolumeTo12xx(): void {
        $text = '{{cite journal|issue = volume 12XX|volume=12XX|doi=10.0001/Rubbish_bot_failure_test}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('12XX', $prepared->get2('volume'));
        $this->assertNull($prepared->get2('issue'));
    }

    public function testNewspaperJournalCiteJournalWebsiteXyz(): void {
        $text = "{{cite journal|website=xyz}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('newspaper', 'news.bbc.co.uk'));
        $this->assertNull($template->get2('website'));
        $this->assertSame('News.BBC.co.uk', $template->get2('work'));
        $this->assertNull($template->get2('journal'));
        $this->assertSame('cite journal', $template->wikiname());       // Unchanged
        // This could all change in final_tidy()
    }

    public function testMoreEtAlCiteWebAuthorsJoeEtAlPreservesAuthors(): void {
        $text = "{{cite web|authors=Joe et al.}}";
        $template = $this->make_citation($text);
        $this->assertSame('Joe et al.', $template->get2('authors'));
        $template->handle_et_al();
        $this->assertSame('Joe', $template->get2('author'));
        $this->assertNull($template->get2('authors'));
        $this->assertSame('etal', $template->get2('display-authors'));
    }

    public function testTidyWorkCiteMagazineEmptyWork(): void {
        $text = "{{cite magazine|work=}}";
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame( '{{cite magazine}}', $template->parsed_text());
    }

    public function testTidyChapterTitleSeriesCiteJournalXyzPreservesTitle(): void {
        $text = "{{cite journal|title=XYZ}}";
        $template = $this->make_citation($text);
        $template->add_if_new('series', 'XYZ');
        $this->assertSame('XYZ', $template->get2('title'));
        $this->assertNull($template->get2('series'));

        $text = "{{cite journal|journal=XYZ}}";
        $template = $this->make_citation($text);
        $template->add_if_new('series', 'XYZ');
        $this->assertSame('XYZ', $template->get2('journal'));
        $this->assertNull($template->get2('series'));
    }

    public function testTidyChapterTitleSeriesCiteBookXyzSetsSeriesToXyz(): void {
        $text = "{{cite book|journal=X}}";
        $template = $this->make_citation($text);
        $template->add_if_new('series', 'XYZ');
        $template->tidy_parameter('series');
        $this->assertSame('XYZ', $template->get2('series'));
        $this->assertSame('X', $template->get2('journal'));
    }

    public function testTidyChapterTitleSeries4CiteBookXyzSetsSeriesToXyz(): void {
        $text = "{{cite book|title=X}}";
        $template = $this->make_citation($text);
        $template->add_if_new('series', 'XYZ');
        $template->tidy_parameter('series');
        $this->assertSame('XYZ', $template->get2('series'));
        $this->assertSame('X', $template->get2('title'));
    }

    public function testAllZeroesTidy(): void {
        $text = "{{cite web|issue=000000000}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('issue');
        $this->assertNull($template->get2('issue'));
    }

    public function testAddDupNewsPaper(): void {
        $text = "{{cite web|work=I exist and submit}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('newspaper', 'bbc sports'));
        $this->assertSame('I exist and submit', $template->get2('work'));
        $this->assertNull($template->get2('newspaper'));
    }

    public function testAddBogusBibcode(): void {
        $text = "{{cite web|bibcode=Exists}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('bibcode', 'xyz'));
        $this->assertSame('Exists', $template->get2('bibcode'));
    }

    public function testRejectBogusBibcode(): void {
        $text = "{{cite web}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('bibcode', 'Z'));
        $this->assertNull($template->get2('bibcode'));
    }

    public function testPaddedShortBibcodeAccepted(): void {
        // A short year-led bibcode is padded to 19 characters and kept.
        $text = "{{cite web}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('bibcode', '2019'));
        $this->assertSame('2019' . str_repeat('.', 15), $template->get2('bibcode'));
    }

    public function testvalidate_and_addCiteWebCiteWeb(): void {
        $text = "{{cite web}}";
        $template = $this->make_citation($text);
        $template->validate_and_add('author1', 'George @Hashtags Billy@hotmail.com', 'Sam @Hashtags Billy@hotmail.com', '', false);
        $this->assertSame("{{cite web}}", $template->parsed_text());
    }

    public function testvalidate_and_addCiteWebCiteWebAuthor1George(): void {
        $text = "{{cite web}}";
        $template = $this->make_citation($text);
        $template->validate_and_add('author1', 'George @Hashtags', '', '', false);
        $this->assertSame("{{cite web| author1=George }}", $template->parsed_text());
    }

    public function testvalidate_and_addCiteWebCiteWebLast1George(): void {
        $text = "{{cite web}}";
        $template = $this->make_citation($text);
        $template->validate_and_add('author1', 'George Billy@hotmail.com', 'Sam @Hashtag', '', false);
        $this->assertSame("{{cite web| last1=George | first1=Sam }}", $template->parsed_text());
    }

    public function testvalidate_and_addCiteWebCiteWebLast1Com(): void {
        $text = "{{cite web}}";
        $template = $this->make_citation($text);
        $template->validate_and_add('author1', 'com', 'Sam', '', false);
        $this->assertSame("{{cite web| last1=Com | first1=Sam }}", $template->parsed_text());
    }

    public function testvalidate_and_addCiteWebCiteWebAuthor1GeorgeResultCiteWebAuthor1George(): void {
        $text = "{{cite web}}";
        $template = $this->make_citation($text);
        $template->validate_and_add('author1', '', 'George @Hashtags', '', false);
        $this->assertSame("{{cite web| author1=George }}", $template->parsed_text());
    }

    public function testDateYearRedundancyEtcCiteWeb2004PreservesYear(): void {
        $text = "{{cite web|year=2004|date=}}";
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame("2004", $template->get2('year'));
        $this->assertNull($template->get2('date')); // Not an empty string anymore
    }

    public function testDateYearRedundancyEtcCiteWebNovember2004PreservesDate(): void {
        $text = "{{cite web|date=November 2004|year=}}";
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame("November 2004", $template->get2('date'));
        $this->assertNull($template->get2('year')); // Not an empty string anymore
    }

    public function testDateYearRedundancyEtcCiteWebNovember2004PreservesDateDateNovember2004(): void {
        $text = "{{cite web|date=November 2004|year=Octorberish 2004}}";
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame("November 2004", $template->get2('date'));
        $this->assertNull($template->get2('year'));
    }

    public function testDateYearRedundancyEtcCiteWebSometimesAround2004SetsDateToSometimesAround2004(): void {
        $text = "{{cite web|date=|year=Sometimes around 2004}}";
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame("Sometimes around 2004", $template->get2('date'));
        $this->assertNull($template->get2('year'));
    }

    public function testOddThing(): void {
        $text = '{{journal=capitalization is Good}}';
        $template = $this->process_citation($text);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testTranslator(): void {
        $text = '{{cite web}}';
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('translator1', 'John'));
        $text = '{{cite web|translator=Existing bad data}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('translator1', 'John'));
        $text = '{{cite web}}';
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('translator1', 'John'));
        $this->assertTrue($template->add_if_new('translator2', 'Jill'));
        $this->assertFalse($template->add_if_new('translator2', 'Rob'));  // Add same one again
    }

    public function testAddDuplicateBibcode(): void {
        $text = '{{cite web|url=https://ui.adsabs.harvard.edu/abs/1924MNRAS..84..308E/abstract|bibcode=1924MNRAS..84..308E}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->get_identifiers_from_url());
        $this->assertNotNull($template->get2('url'));
    }

    public function testNonUSAPubMedMore(): void {
        $text = '{{cite web|url=https://europepmc.org/abstract/med/342432/pdf}}';
        $template = $this->make_citation($text);
        $this->assertTrue($template->get_identifiers_from_url());
        $this->assertNotNull($template->get2('url'));
        $this->assertSame('342432', $template->get2('pmid'));
        $this->assertSame('cite journal', $template->wikiname());
    }

    public function testNonUSAPubMedMoreCiteWebUrlEuropepmcScanned(): void {
        $text = '{{cite web|url=https://europepmc.org/scanned?pageindex=1234&articles=pmc43871}}';
        $template = $this->make_citation($text);
        $this->assertTrue($template->get_identifiers_from_url());
        $this->assertNull($template->get2('url'));
        $this->assertSame('43871', $template->get2('pmc'));
        $this->assertSame('cite journal', $template->wikiname());
    }

    public function testNonUSAPubMedMoreCiteWebUrlPubmedcentralcanadaPmccArticles(): void {
        $text = '{{cite web|url=https://pubmedcentralcanada.ca/pmcc/articles/PMC324123/pdf}}';
        $template = $this->make_citation($text);
        $this->assertTrue($template->get_identifiers_from_url());
        $this->assertNull($template->get2('url'));
        $this->assertSame('324123', $template->get2('pmc'));
        $this->assertSame('cite journal', $template->wikiname());
    }

    public function testRubbishArxiv(): void { // Something we do not understand, other than where it is from
        $text = '{{cite web|url=http://arxiv.org/X/abs/3XXX41222342343242}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->get_identifiers_from_url());
        $this->assertNull($template->get2('arxiv'));
        $this->assertNull($template->get2('eprint'));
        $this->assertSame('http://arxiv.org/X/abs/3XXX41222342343242', $template->get2('url'));
        $this->assertSame('cite web', $template->wikiname());
    }

    public function testArchiveAsURL(): void {
        $text = '{{Cite web | url=https://web.archive.org/web/20111030210210/http://www.cap.ca/en/}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->get_identifiers_from_url()); // false because we add no parameters or such
        $this->assertSame('http://www.cap.ca/en/', $template->get2('url'));
        $this->assertSame('https://web.archive.org/web/20111030210210/http://www.cap.ca/en/', $template->get2('archive-url'));
        $this->assertSame('30 October 2011', $template->get2('archive-date'));
    }

    public function testCAPSGoingAwayCiteJournalDoi101016JIfacolSetsTitleToContingencyAnalysisPost(): void {
        $text = '{{Cite journal | doi=10.1016/j.ifacol.2017.08.010|title=THIS IS A VERY BAD ALL CAPS TITLE|journal=THIS IS A VERY BAD ALL CAPS JOURNAL}}';
        $template = $this->process_citation($text);
        $this->assertSame('Contingency Analysis Post-Processing with Advanced Computing and Visualization', $template->get2('title'));
        $this->assertSame('IFAC-PapersOnLine', $template->get2('journal'));
    }

    public function testCAPSGoingAwayCiteBookDoi101109Pesgm2015SetsChapterToSubSecondState(): void {
        $text = '{{Cite book | doi=10.1109/PESGM.2015.7285996|title=THIS IS A VERY BAD ALL CAPS TITLE|chapter=THIS IS A VERY BAD ALL CAPS CHAPTER}}';
        $template = $this->process_citation($text);
        $this->assertSame('Sub-second state estimation implementation and its evaluation with real data', $template->get2('chapter'));
        $this->assertSame('2015 IEEE Power & Energy Society General Meeting', $template->get2('title'));
    }

    public function testCAPSGoingAwayCiteBookDoi101109Pesgm2015SetsChapterToSubSecondStateDoi101109Pesgm(): void {
        $text = '{{Cite book | doi=10.1109/PESGM.2015.7285996|title=Same|chapter=Same}}';
        $template = $this->process_citation($text);
        $this->assertSame('Sub-second state estimation implementation and its evaluation with real data', $template->get2('chapter'));
        $this->assertSame('2015 IEEE Power & Energy Society General Meeting', $template->get2('title'));
    }

    public function testCAPSGoingAwayCiteBookDoi101109Pesgm2015SetsChapterToSubSecondStateTitleSame(): void {
        $text = '{{Cite book | doi=10.1109/PESGM.2015.7285996|title=Same|chapter=Same|journal=Same}}';
        $template = $this->process_citation($text);
        $this->assertSame('Sub-second state estimation implementation and its evaluation with real data', $template->get2('chapter'));
        $this->assertSame('2015 IEEE Power & Energy Society General Meeting', $template->get2('title'));
        $this->assertSame('Same', $template->get2('journal'));
    }

    public function testCAPSGoingAwayCiteBookJournalSamePreservesJournal(): void {
        $text = '{{Cite book | jstor=TEST_DATA_IGNORE |title=Same|chapter=Same|journal=Same}}';
        $template = $this->process_citation($text);
        $this->assertSame('Same', $template->get2('journal'));
        $this->assertSame('Same', $template->get2('title'));
        $this->assertNull($template->get2('chapter'));
    }

    public function testAddUrlDoesNotDuplicateAnEntryUrl(): void {
        $entry_url = 'https://example.com/Entry';
        foreach (['entry-url', 'entryurl'] as $alias) {
            $template = $this->make_citation('{{cite encyclopedia|title=Example|' . $alias . '=' . $entry_url . '}}');
            $this->assertFalse($template->add_if_new('url', 'https://EXAMPLE.com/Entry'));
            $this->assertNull($template->get2('url'));

            $distinct_url = 'https://example.com/entry';
            $this->assertTrue($template->add_if_new('url', $distinct_url));
            $this->assertSame($distinct_url, $template->get2('url'));
            $this->assertSame($entry_url, $template->get2($alias));
        }
    }

    public function testAddDuplicateArchive(): void {
        $text = '{{Cite book | archiveurl=XXX}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('archive-url', 'YYY'));
        $this->assertSame($text, $template->parsed_text());
    }

    public function testRefusesSaveCommandArchiveUrl(): void {
        // A save-command URL triggers a new snapshot; the bot must never add
        // one, even when an archive-date= is already present.
        $text = '{{Cite web | url=https://example.com | title=T | archive-date=2020-01-01}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('archive-url', 'https://web.archive.org/save/https://example.com'));
        $this->assertNull($template->get2('archive-url'));
    }

    public function testRefusesWildcardArchiveUrl(): void {
        // A wildcard URL is a search page, not a snapshot.
        $text = '{{Cite web | url=https://example.com | title=T | archive-date=2020-01-01}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('archive-url', 'https://web.archive.org/web/*/https://example.com'));
        $this->assertNull($template->get2('archive-url'));
    }

    public function testKeepsSnapshotArchiveUrl(): void {
        $text = '{{Cite web | url=https://example.com | title=T}}';
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('archive-url', 'https://web.archive.org/web/20200101000000/https://example.com'));
        $this->assertSame('https://web.archive.org/web/20200101000000/https://example.com', $template->get2('archive-url'));
    }

    public function testSanitizesTrailingDotDoiOnAdd(): void {
        // A trailing dot is stripped before validation, so the salvageable
        // DOI is added repaired rather than refused outright.
        $text = '{{Cite journal | title=T}}';
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('doi', '10.1103/abc.'));
        $this->assertSame('10.1103/abc', $template->get2('doi'));
    }

    public function testRefusesDoiWithSpace(): void {
        // No salvage possible: the value itself is rejected.
        $text = '{{Cite journal | title=T}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('doi', '10.1103/Phys Rev'));
        $this->assertNull($template->get2('doi'));
    }

    public function testRefusesNonNumericSsrn(): void {
        $text = '{{Cite journal | title=T}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('ssrn', 'abc'));
        $this->assertNull($template->get2('ssrn'));
        $this->assertTrue($template->add_if_new('ssrn', '1234567'));
        $this->assertSame('1234567', $template->get2('ssrn'));
    }

    public function testRefusesNonNumericS2cid(): void {
        $text = '{{Cite journal | title=T}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('s2cid', 'not-an-s2cid'));
        $this->assertNull($template->get2('s2cid'));
    }

    public function testRefusesJstorWithScheme(): void {
        $text = '{{Cite journal | title=T}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('jstor', 'https://www.jstor.org/stable/123'));
        $this->assertNull($template->get2('jstor'));
        $this->assertTrue($template->add_if_new('jstor', '7654321'));
        $this->assertSame('7654321', $template->get2('jstor'));
    }

    public function testRefusesHdlWithSpace(): void {
        $text = '{{Cite journal | title=T}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('hdl', '10393/35 779'));
        $this->assertNull($template->get2('hdl'));
        $this->assertTrue($template->add_if_new('hdl', '10393/35779'));
        $this->assertSame('10393/35779', $template->get2('hdl'));
    }

    public function testRefusesBadOclcPrefix(): void {
        $text = '{{Cite journal | title=T}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('oclc', 'ocm1234567'));
        $this->assertNull($template->get2('oclc'));
        $this->assertTrue($template->add_if_new('oclc', 'ocm12345678'));
        $this->assertSame('ocm12345678', $template->get2('oclc'));
    }

    public function testReplaceBadDOI(): void {
        $text = '{{Cite journal | doi=10.0001/Rubbish_bot_failure_test|doi-broken-date=1999|pmid=<!-- -->|pmc=<!-- -->}}';
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('doi', '10.1063/1.2263373'));
        $this->assertSame('10.1063/1.2263373', $template->get2('doi'));
    }

    public function testDropBadDOI(): void {
        $text = '{{Cite journal | doi=10.1063/1.2263373|chapter-url=http://dx.doi.org/10.0001/Rubbish_bot_failure_test|pmid=<!-- -->|pmc=<!-- -->}}';
        $template = $this->process_citation($text);
        $this->assertSame('10.1063/1.2263373', $template->get2('doi'));
        $this->assertNotNull($template->get2('chapter-url'));
    }

    public function testEmptyJunk(): void {
        $text = '{{Cite journal| dsfasfdfasdfsdafsdafd = | issue = | issue = 33}}';
        $template = $this->process_citation($text);
        $this->assertSame('33', $template->get2('issue'));
        $this->assertNull($template->get2('dsfasfdfasdfsdafsdafd'));
        $this->assertSame('{{Cite journal| issue = 33}}', $template->parsed_text());
    }

    public function testFloatersCiteJournalUrlAppleSetsAccessDateTo12December1990(): void {
        $text = '{{Cite journal | url=http://www.apple.com/ |access date 12 December 1990 }}';
        $template = $this->process_citation($text);
        $this->assertSame('12 December 1990', $template->get2('access-date'));
    }

    public function testFloatersCiteJournalUrlAppleSetsAccessDateTo12December1990UrlApple(): void {
        $text = '{{Cite journal | url=http://www.apple.com/ |access date 12 December 1990 |accessdate=}}';
        $template = $this->process_citation($text);
        $this->assertSame('12 December 1990', $template->get2('access-date'));
    }

    public function testFloatersCiteJournalUrlAppleSetsAccessdateTo3May1999(): void {
        $text = '{{Cite journal | url=http://www.apple.com/ |access date 12 December 1990 | accessdate = 3 May 1999 }}';
        $template = $this->process_citation($text);
        $this->assertSame('3 May 1999', $template->get2('accessdate'));
        $this->assertNull($template->get2('access-date'));
    }

    public function testFloatersCiteJournal33SetsIssueToChecksIssue33(): void {
        $text = '{{Cite journal | issue 33 }}';
        $template = $this->process_citation($text);
        $this->assertSame('33', $template->get2('issue'));
    }

    public function testFloatersCiteJournalEmptyIssueSetsIssueToChecksIssue33IssueEmpty(): void {
        $text = '{{Cite journal | issue 33 |issue=}}';
        $template = $this->process_citation($text);
        $this->assertSame('33', $template->get2('issue'));
    }

    public function testFloatersCiteJournalIssue22PreservesIssue(): void {
        $text = '{{Cite journal | issue 33 | issue=22 }}';
        $template = $this->process_citation($text);
        $this->assertSame('22', $template->get2('issue'));
    }

    public function testFloatersCiteJournalUrlCnnSetsArchiveUrlToArchiveWebHttp(): void {
        $text = '{{Cite journal | url=http://cnn.com/ | https://www.archive.org/web/20160313143910/http://ww38.grlmobile.com/}}';
        $template = $this->process_citation($text);
        $this->assertSame('https://www.archive.org/web/20160313143910/http://ww38.grlmobile.com/', $template->get2('archive-url'));
    }

    public function testSuppressWarnings(): void {
        $text = '{{Cite journal |doi=((10.1063/1.478352 )) |pmid=<!-- -->|pmc=<!-- -->}}';
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('doi-broken-date'));
        $this->assertSame('10.1063/1.478352', $template->get2('doi'));
        $this->assertSame('((10.1063/1.478352 ))', $template->get3('doi'));
        $this->assertNotNull($template->get2('journal'));
    }

    public function testAddEditorFalse(): void {
        $text = '{{Cite journal |display-editors = 5 }}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('display-editors', '5'));
    }

    public function testPMCEmbargoCiteJournalPmcEmbargoDateJanuary222020RemovesPmcEmbargoDate(): void {
        $text = '{{Cite journal|pmc-embargo-date=January 22, 2020}}';
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('pmc-embargo-date'));
    }

    public function testPMCEmbargoCiteJournalPmcEmbargoDateJanuary222090RemovesPmcEmbargoDate(): void {
        // A future embargo date without pmc= is an orphan (CS1 "|pmc-embargo-date=
        // requires |pmc=") and must be dropped, like the past date in test 1.
        $text = '{{Cite journal|pmc-embargo-date=January 22, 2090}}';
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('pmc-embargo-date'));
    }

    public function testPMCEmbargoCiteJournalEmptyPmcEmbargoDateRemovesPmcEmbargoDate(): void {
        $text = '{{Cite journal|pmc-embargo-date=}}';
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('pmc-embargo-date'));
    }

    public function testRejectsPastPmcEmbargoDatesButRetainsFutureDate(): void {
        // With pmc= present the future embargo date sticks, so the slot is
        // taken and the duplicate add is refused.
        $text = '{{Cite journal|pmc=PMC1234567}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('pmc-embargo-date', 'November 15, 1990'));
        $this->assertFalse($template->add_if_new('pmc-embargo-date', 'November 15, 2010'));
        $this->assertFalse($template->add_if_new('pmc-embargo-date', 'November 15, 3010'));
        $this->assertTrue($template->add_if_new('pmc-embargo-date', 'November 15, 2090'));
        $this->assertSame('November 15, 2090', $template->get2('pmc-embargo-date')); // Stuck, not dropped as orphan
        $this->assertFalse($template->add_if_new('pmc-embargo-date', 'November 15, 2080'));
    }

    public function testOnlineFirst(): void {
        $text = '{{Cite journal|volume=Online First}}';
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('volume'));

        $text = '{{Cite journal|issue=Online First}}';
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('issue'));
    }

    public function testIDconvertCiteJournalAsin(): void {
        $text = '{{Cite journal | id = {{ASIN|3333|country=eu}} }}';
        $template = $this->process_citation($text);
        $template = $this->make_citation($template->parsed_text()); // Turn sub-templates into text
        $this->assertSame($text, $template->parsed_text());
    }

    public function testIDconvertCiteJournalJstor(): void {
        $text = '{{Cite journal | id = {{JSTOR|33333|issn=xxxx}} }}';
        $template = $this->process_citation($text);
        $template = $this->make_citation($template->parsed_text()); // Turn sub-templates into text
        $this->assertSame($text, $template->parsed_text());
    }

    public function testIDconvertCiteJournalAuthorXxxx(): void {
        $text = '{{Cite journal | id = {{ol|44444|author=xxxx}} }}';
        $template = $this->process_citation($text);
        $template = $this->make_citation($template->parsed_text()); // Turn sub-templates into text
        $this->assertSame($text, $template->parsed_text());
    }

    public function testIDconvertCiteJournalInist(): void {
        $text = '{{Cite journal | id = {{inist|44444}} }}';
        $template = $this->process_citation($text);
        $template = $this->make_citation($template->parsed_text()); // Turn sub-templates into text
        $this->assertSame($text, $template->parsed_text());
    }

    public function testIDconvertCiteJournalOclcSetsOclcTo02268454(): void {
        $text = '{{Cite journal | id = {{oclc|02268454}} {{ol|1234}}      }}';
        $template = $this->process_citation($text);
        $template = $this->make_citation($template->parsed_text()); // Turn sub-templates into text
        $this->assertSame('02268454', $template->get2('oclc'));
        $this->assertNull($template->get2('ol'));
        $this->assertStringContainsString('{{ol|1234}}', $template->parsed_text());
    }

    public function testIDconvertCiteJournalJfmSetsJfmTo02268454(): void {
        $text = '{{Cite journal | id = {{jfm|02268454}} {{lccn|1234}} {{mr|222}} }}';
        $template = $this->process_citation($text);
        $template = $this->make_citation($template->parsed_text()); // Turn sub-templates into text
        $this->assertSame('02268454', $template->get2('jfm'));
        $this->assertSame('12000034', $template->get2('lccn'));
        $this->assertSame('222', $template->get2('mr'));
        $this->assertNull($template->get2('id'));
    }

    public function testCatalogueSubtemplatesConvertToEquivalentIdentifiers(): void {
        foreach ([
            ['{{LCCN|89456}}', 'lccn', '89000456'],
            ['{{LCCN|id=sn94485}}', 'lccn', 'sn94000485'],
            ['{{LCCN|1=2001000001}}', 'lccn', '2001000001'],
            ['{{OL|7100655M}}', 'ol', '7100655M'],
            ['{{OL| 1234A }}', 'ol', '1234A'],
            ['{{OL|id=1234W}}', 'ol', '1234W'],
        ] as [$source, $parameter, $identifier]) {
            $citation = $this->process_citation('{{cite book|title=Study|id=' . $source . '}}');
            $this->assertSame($identifier, $citation->get2($parameter), $source);
            $this->assertNull($citation->get2('id'), $source);
        }
    }

    public function testCatalogueSubtemplatesArePreservedWhenConversionWouldChangeTheLink(): void {
        foreach ([
            '{{LCCN|89456|Catalogue label}}',
            '{{LCCN|id=89456|title=Catalogue label}}',
            '{{LCCN|89456|long=yes}}',
            '{{LCCN|89-456}}',
            '{{LCCN|n79021164}}',
            '{{LCCN| 89456 }}',
            '{{OL|1234}}',
            '{{OL|OL7100655M}}',
            '{{OL|ia:example}}',
            '{{OL|7100655M|author=1}}',
            '{{OL|7100655M<!-- catalogue edition -->}}',
        ] as $source) {
            $input = '{{cite book|title=Study|id=' . $source . '}}';
            $this->assertSame($input, $this->process_page($input)->parsed_text(), $source);
        }
    }

    public function testCatalogueSubtemplateIsKeptWhenTheDestinationIsOccupied(): void {
        $input = '{{cite book|title=Study|lccn=89000455|id={{LCCN|89456}}}}';
        $this->assertSame($input, $this->process_page($input)->parsed_text());
    }

    public function testIDconvertCiteJournalMrSetsMrToChecksMr222IdMrId222(): void {
        $text = '{{Cite journal | id = {{mr|id=222}} }}';
        $template = $this->process_citation($text);
        $template = $this->make_citation($template->parsed_text()); // Turn sub-templates into text
        $this->assertSame('222', $template->get2('mr'));
        $this->assertNull($template->get2('id'));
    }

    public function testIDconvertCiteJournalOstiSetsOstiTo02268454(): void {
        $text = '{{Cite journal | id = {{osti|02268454}} {{ssrn|1234}} }}';
        $template = $this->process_citation($text);
        $template = $this->make_citation($template->parsed_text()); // Turn sub-templates into text
        $this->assertSame('02268454', $template->get2('osti'));
        $this->assertSame('1234', $template->get2('ssrn'));
        $this->assertNull($template->get2('id'));
    }

    public function testIDconvertCiteJournalAsinIdAsin(): void {
        $text = '{{Cite journal | id = {{ASIN|0226845494|country=eu}} }}';
        $template = $this->process_citation($text);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testIDconvertCiteJournalInistIdInist(): void {
        $text = '{{Cite journal | id = {{inist|0226845494}} }}';
        $template = $this->process_citation($text);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testIDconvertCiteJournalArxiv(): void {
        $text = '{{Cite journal|id = {{arxiv}}}}';
        $template = $this->process_citation($text);
        $this->assertSame('{{Cite journal}}', $template->parsed_text());
    }

    public function testIDconvertCiteJournalIsbn(): void {
        $text = '{{cite journal|id={{isbn}} {{oclc}} {{jstor}} {{arxiv}} }}';
        $page = $this->process_page($text);
        $this->assertSame('{{cite journal|id={{isbn}} {{oclc}} {{JSTOR}} }}', $page->parsed_text());
    }

    public function testIDconvertCiteJournalSmallSmall(): void {
        $text = '{{cite journal|id=<small></small>}}';
        $page = $this->process_page($text);
        $this->assertSame('{{cite journal}}', $page->parsed_text());
        $text = '{{cite journal|id=<small> </small>}}';
        $page = $this->process_page($text);
        $this->assertSame('{{cite journal}}', $page->parsed_text());
    }

    public function testIDconvertCiteJournalSmallMr(): void {
        $text = '{{cite journal|id=<small>{{MR|396410}}</small>}}';
        $page = $this->process_page($text);
        $this->assertSame('{{cite journal|mr=396410 }}', $page->parsed_text());
        $text = '{{cite journal|id=<small> </small>{{MR|396410}}}}';
        $page = $this->process_page($text);
        $this->assertSame('{{cite journal|mr=396410 }}', $page->parsed_text());
    }

    public function testIDconvertCiteJournalDafdasfdPmid3432413324214324324SetsPmidTo3432413(): void {
        $text = '{{cite journal|id=dafdasfd PMID 3432413 324214324324 }}';
        $template = $this->process_citation($text);
        $this->assertSame('3432413', $template->get2('pmid'));
    }

    public function testIDconvertCiteJournalProquest(): void {
        $text = '{{Cite journal | id = {{ProQuest|0226845494}} }}';
        $template = $this->process_citation($text);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testCAPS(): void {
        $text = '{{Cite journal | URL = }}';
        $template = $this->process_citation($text);
        $this->assertSame('', $template->get2('url'));
        $this->assertNull($template->get2('URL'));

        $text = '{{Cite journal | QWERTYUIOPASDFGHJKL = ABC}}';
        $template = $this->process_citation($text);
        $this->assertSame('ABC', $template->get2('qwertyuiopasdfghjkl'));
        $this->assertNull($template->get2('QWERTYUIOPASDFGHJKL'));
    }

    public function testDups(): void {
        $text = '{{Cite journal | DUPLICATE_URL = }}';
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('duplicate_url'));
        $this->assertNull($template->get2('DUPLICATE_URL'));
        $text = '{{Cite journal | duplicate_url = }}';
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('duplicate_url'));
        $this->assertNull($template->get2('DUPLICATE_URL'));
        $text = '{{Cite journal|id=|id=|id=|id=|id=|id=|id=|id=|id=|id=|id=|id=}}';
        $template = $this->process_citation($text);
        $this->assertSame('{{Cite journal}}', $template->parsed_text());
    }

    public function testDropSep(): void {
        $text = '{{Cite journal | author_separator = }}';
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('author_separator'));
        $this->assertNull($template->get2('author-separator'));
        $text = '{{Cite journal | author-separator = Something}}';
        $template = $this->process_citation($text);
        $this->assertSame('Something', $template->get2('author-separator'));
    }

    public function testCommonMistakes(): void {
        $text = '{{Cite journal | origmonth = X}}';
        $template = $this->process_citation($text);
        $this->assertSame('X', $template->get2('month'));
        $this->assertNull($template->get2('origmonth'));
    }

    public function testRoman(): void { // No roman and then wrong roman
        $text = '{{Cite journal | title=On q-Functions and a certain Difference Operator|doi=10.1017/S0080456800002751|pmid=<!-- -->|pmc=<!-- -->}}';
        $template = $this->process_citation($text);
        $this->assertSame('Transactions of the Royal Society of Edinburgh', $template->get2('journal'));
        $text = '{{Cite journal | title=XXI.—On q-Functions and a certain Difference Operator|doi=10.1017/S0080456800002751|pmid=<!-- -->|pmc=<!-- -->}}';
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('journal'));
    }

    public function testRomanCiteJournalDoi10106311493184SetsJournalToTheJournalOf(): void { // Bogus roman to start with
        $text = '{{Cite journal | title=Improved heat capacity estimator for path integral simulations. XXXI. part of many|doi=10.1063/1.1493184|pmid=<!-- -->|pmc=<!-- -->}}';
        $template = $this->process_citation($text);
        $this->assertSame('The Journal of Chemical Physics', $template->get2('journal'));
    }

    public function testRomanCiteJournalDoi10101603010104RemovesJournal(): void { // Bogus roman in the middle
        $text = "{{Cite journal | doi = 10.1016/0301-0104(82)87006-7|title=Are atoms intrinsic to molecular electronic wavefunctions? IIII. Analysis of FORS configurations|pmid=<!-- -->|pmc=<!-- -->}}";
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('journal'));
    }

    public function testRomanCiteJournalDoi10101603010104SetsJournalToChemicalPhysics(): void { // Right roman in the middle
        $text = "{{Cite journal | doi = 10.1016/0301-0104(82)87006-7|title=Are atoms intrinsic to molecular electronic wavefunctions? III. Analysis of FORS configurations|pmid=<!-- -->|pmc=<!-- -->}}";
        $template = $this->process_citation($text);
        $this->assertSame('Chemical Physics', $template->get2('journal'));
    }

    public function testAppendToComment(): void {
        $text = '{{cite web}}';
        $template = $this->make_citation($text);
        $template->set('id', 'CITATION_BOT_PLACEHOLDER_COMMENT');
        $template->append_to('id', 'joe');
        $this->assertSame('CITATION_BOT_PLACEHOLDER_COMMENT', $template->get2('id'));
    }

    public function testAppendEmpty(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $template->append_to('id', 'joe');
        $this->assertSame('joe', $template->get2('id'));
    }

    public function testAppendNull(): void {
        $text = '{{cite web}}';
        $template = $this->make_citation($text);
        $template->append_to('id', 'joe');
        $this->assertSame('joe', $template->get2('id'));
    }

    public function testAppendEmptyCiteWebEmptyLastSetsId(): void {
        $text = '{{cite web|last=|id=}}';
        $template = $this->make_citation($text);
        $template->append_to('id', 'joe');
        $this->assertSame('joe', $template->get2('id'));
    }

    public function testAppendAppend(): void {
        $text = '{{cite web|id=X}}';
        $template = $this->make_citation($text);
        $template->append_to('id', 'joe');
        $this->assertSame('Xjoe', $template->get2('id'));
    }

    public function testDateStyles(): void {
        $text = '{{cite web}}';
        $template = $this->make_citation($text);
        Template::$date_style = DateStyle::DATES_MDY;
        $template->add_if_new('date', '12-02-2019');
        $this->assertSame('February 12, 2019', $template->get2('date'));
        $template = $this->make_citation($text);
        Template::$date_style = DateStyle::DATES_DMY;
        $template->add_if_new('date', '12-02-2019');
        $this->assertSame('12 February 2019', $template->get2('date'));
        $template = $this->make_citation($text);
        Template::$date_style = DateStyle::DATES_WHATEVER;
        $template->add_if_new('date', '12-02-2019');
        $this->assertSame('12-02-2019', $template->get2('date'));
    }

    public function testFinalTidyComplicated(): void {
        $text = '{{cite book|series=A|journal=A}}';
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('A', $template->get2('series'));
        $this->assertNull($template->get2('journal'));
    }

    public function testFinalTidyComplicatedCiteJournalASetsJournal(): void {
        $text = '{{cite journal|series=A|journal=A}}';
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('A', $template->get2('journal'));
        $this->assertNull($template->get2('series'));
    }

    public function testFindDOIBadAuthorAndFinalPage(): void { // Testing this code:        If fail, try again with fewer constraints...
        $text = '{{cite journal|last=THIS_IS_BOGUS_TEST_DATA|pages=4346–43563413241234|title=ISiCLE: A Quantum Chemistry Pipeline for Establishing in Silico Collision Cross Section Libraries|journal=Analytical Chemistry|volume=91|issue=7|year=2019|pmid=<!-- -->|pmc=<!-- -->}}';
        $template = $this->make_citation($text);
        get_doi_from_crossref($template);
        $this->assertSame('10.1021/acs.analchem.8b04567', $template->get2('doi'));
    }

    public function testCAPSParams(): void {
        $text = '{{cite journal|ARXIV=|TITLE=|LAST1=|JOURNAL=}}';
        $template = $this->process_citation($text);
        $this->assertSame(mb_strtolower($text), $template->parsed_text());
    }

    public function testTidyTAXON(): void {
        $text = '{{cite journal|journal=TAXON}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('journal');
        $this->assertSame('Taxon', $template->get2('journal'));
    }

    public function testRemoveBadPublisher(): void {
        $text = '{{cite journal|title=X|journal=X|issue=X|volume=X|pages=X-Y|pmc=1234123|publisher=u.s. National Library of medicine}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
    }

    public function testShortSpelling(): void {
        $text = '{{cite journal|lust=X}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('X', $template->get2('last'));

        $text = '{{cite journal|las=X}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('X', $template->get2('last'));

        $text = '{{cite journal|lis=X}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('X', $template->get2('lis'));
    }

    public function testSpellingLots(): void {
        $text = '{{cite journal|totle=X|journul=X|serias=X|auther=X|lust=X|cows=X|pigs=X|contrubution-url=X|controbution-urls=X|chupter-url=X|orl=X}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('{{cite journal|title=X|journal=X|series=X|author=X|last=X|cows=X|page=X|contribution-url=X|contribution-url=X|chapter-url=X|url=X}}', $template->parsed_text());
    }

    public function testAlmostSame(): void {
        $text = '{{cite journal|publisher=[[Abc|Abc]]|journal=Abc}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('[[abc|abc]]', mb_strtolower($template->get('journal'))); // Might "fix" Abc redirect to ABC
    }

    public function testRemoveAuthorLinks(): void {
        $text = '{{cite journal|author3-link=}}';
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('author3-link'));

        $text = '{{cite journal|author3-link=|author3=X}}';
        $template = $this->process_citation($text);
        $this->assertSame('', $template->get2('author3-link'));
    }

    public function testBogusArxivPub(): void {
        $text = '{{cite journal|publisher=arXiv|arxiv=1234}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));

        $text = '{{cite journal|publisher=arXiv}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('arXiv', $template->get2('publisher'));
    }

    public function testBloombergConvert(): void {
        $text = '{{cite journal|url=https://www.bloomberg.com/tosv2.html?vid=&uuid=367763b0-e798-11e9-9c67-c5e97d1f3156&url=L25ld3MvYXJ0aWNsZXMvMjAxOS0wNi0xMC9ob25nLWtvbmctdm93cy10by1wdXJzdWUtZXh0cmFkaXRpb24tYmlsbC1kZXNwaXRlLWh1Z2UtcHJvdGVzdA==}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.bloomberg.com/news/articles/2019-06-10/hong-kong-vows-to-pursue-extradition-bill-despite-huge-protest', $template->get2('url'));
    }

    public function testWork2EncCiteWebUrlPlatoStanfordEduRemovesWork(): void {
        $text = '{{cite web|url=plato.stanford.edu|work=X}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('work');
        $this->assertNull($template->get2('work'));
        $this->assertSame('X', $template->get2('encyclopedia'));
    }

    public function testWork2EncCiteWebXFromEncyclopDiaRemovesWork(): void {
        $text = '{{cite web|work=X from encyclopædia}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('work');
        $this->assertNull($template->get2('work'));
        $this->assertSame('X from encyclopædia', $template->get2('encyclopedia'));
    }

    public function testWork2EncCiteJournalUrlPlatoStanfordEduRemovesEncyclopedia(): void {
        $text = '{{cite journal|url=plato.stanford.edu|work=X}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('work');
        $this->assertNull($template->get2('encyclopedia'));
        $this->assertSame('X', $template->get2('work'));

        $text = '{{cite journal|work=X from encyclopædia}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('work');
        $this->assertNull($template->get2('encyclopedia'));
        $this->assertSame('X from encyclopædia', $template->get2('work'));
    }

    public function testNonPubs(): void {
        $text = '{{cite book|work=citeseerx.ist.psu.edu}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('work');
        $this->assertNull($template->get2('work'));
        $this->assertSame('citeseerx.ist.psu.edu', $template->get2('title'));
    }

    public function testWork2EncCiteBookCiteseerxIstPsuEduRemovesWork(): void {
        $text = '{{cite book|work=citeseerx.ist.psu.edu|title=Exists}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('work');
        $this->assertNull($template->get2('work'));
        $this->assertSame('Exists', $template->get2('title'));
    }

    public function testNullPages(): void {
        $text = '{{cite book|pages=null}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('pages');
        $this->assertNull($template->get2('pages'));
        $template->add_if_new('work', 'null');
        $template->add_if_new('pages', 'null');
        $template->add_if_new('author', 'null');
        $template->add_if_new('journal', 'null');
        $this->assertSame('{{cite book}}', $template->parsed_text());
    }

    public function testInvalidCrossrefYearCannotReplaceExistingYear(): void {
        $current_year = (int) date('Y');
        foreach (['n.d.', 'in press', 'forthcoming', '2025x', '0000', (string) ($current_year + 4)] as $year) {
            $template = $this->make_citation('{{cite journal|title=Example|year=2019}}');
            $template->set('doi', '10.1000/example');
            $this->assertFalse($template->add_if_new('year', $year, 'crossref'));
            $this->assertSame('2019', $template->get('year'));
        }

        $template = $this->make_citation('{{cite journal|title=Example|year=2019}}');
        $template->set('doi', '10.1000/example');
        $this->assertTrue($template->add_if_new('year', (string) ($current_year - 1), 'crossref'));
        $this->assertSame((string) ($current_year - 1), $template->get('year'));
    }

    public function testDoiYearUsesUnpaddedCs1Year(): void {
        foreach ([400, 999, '0999', '0001'] as $year) {
            $template = $this->make_citation('{{cite journal|title=Example}}');
            process_doi_json($template, '10.5555/example', ['DOI' => '10.5555/example', 'issued' => ['date-parts' => [[$year]]]]);
            $this->assertSame(is_int($year) ? (string) $year : null, $template->get2('date'));
        }
    }

    public function testHistoricalCrossrefYearIsAccepted(): void {
        $template = $this->make_citation('{{cite journal|title=Example}}');
        $this->assertTrue($template->add_if_new('year', '1200', 'crossref'));
        $this->assertSame('1200', $template->get('date'));
    }

    public function testDoiJsonSkipsInvalidYearsAndUsesValidFallback(): void {
        $template = $this->make_citation('{{cite journal|title=Example}}');
        process_doi_json($template, '10.5555/example', [
            'DOI' => '10.5555/example',
            'issued' => ['date-parts' => [['2025x']]],
            'created' => ['date-parts' => [[0]]],
            'published-print' => ['date-parts' => [[1200]]],
        ]);
        $this->assertSame('1200', $template->get('date'));
    }

    public function testZeroYearIsRejectedThroughSiciPreparation(): void {
        $template = $this->prepare_citation('{{cite journal|title=Example|id=1234-5678(0000)1:2<42:AB>2.0.CO;2-A}}');
        $this->assertFalse($template->add_if_new('date', '0000'));
        $this->assertNull($template->get2('date'));
        $this->assertSame('42', $template->get('page'));
    }

    public function testUpdateYearCiteJournal2000(): void {
        $text = '{{cite journal|date=2000}}';
        $template = $this->make_citation($text);
        $template->add_if_new('year', (string) date('Y'), 'crossref');
        $this->assertSame((string) date('Y'), $template->get2('date'));
    }

    public function testUpdateYearCiteJournalZyx(): void {
        $text = '{{cite journal|year=ZYX}}';
        $template = $this->make_citation($text);
        $template->add_if_new('year', (string) date('Y'), 'crossref');
        $this->assertSame((string) date('Y'), $template->get('date') . $template->get('year'));
    }

    public function testUpdateYearCiteJournalZyxYearZyx(): void {
        $text = '{{cite journal|year=ZYX}}';
        $template = $this->make_citation($text);
        $template->add_if_new('year', (string) date('Y'), 'crossref');
        $this->assertSame((string) date('Y'), $template->get('date') . $template->get('year'));
    }

    public function testUpdateYearChecksDateJournal(): void {
        $text = '{{cite journal}}';
        $template = $this->make_citation($text);
        $template->add_if_new('year', (string) date('Y'), 'crossref');
        $this->assertSame((string) date('Y'), $template->get2('date'));
    }

    public function testUpdateYearCiteJournal1000PreservesYear(): void {
        $text = '{{cite journal|year=1000}}';
        $template = $this->make_citation($text);
        $template->add_if_new('year', (string) ((int) date('Y') - 10), 'crossref');
        $this->assertSame('1000', $template->get2('year'));
    }

    public function testUpdateYearCiteJournal4000PreservesDate(): void {
        $text = '{{cite journal|date=4000}}';
        $template = $this->make_citation($text);
        $template->add_if_new('year', (string) date('Y'), 'crossref');
        $this->assertSame('4000', $template->get2('date'));
    }

    public function testUpdateYearCiteJournal4000PreservesYear(): void {
        $text = '{{cite journal|year=4000}}';
        $template = $this->make_citation($text);
        $template->add_if_new('year', (string) date('Y'), 'crossref');
        $this->assertSame('4000', $template->get2('year'));
    }

    public function testVerifyDOICiteJournal1111J14710528SetsDoiTo101111J(): void {
        $text = '{{cite journal|doi=1111/j.1471-0528.1995.tb09132.x}}';
        $template = $this->make_citation($text);
        $template->verify_doi();
        $this->assertSame('10.1111/j.1471-0528.1995.tb09132.x', $template->get2('doi'));
    }

    public function testVerifyDOICiteJournal1111J14710528SetsDoiTo101111JDoi1111J1471(): void {
        $text = '{{cite journal|doi=.1111/j.1471-0528.1995.tb09132.x}}';
        $template = $this->make_citation($text);
        $template->verify_doi();
        $this->assertSame('10.1111/j.1471-0528.1995.tb09132.x', $template->get2('doi'));
    }

    public function testVerifyDOICiteJournal01111J1471SetsDoiTo101111J(): void {
        $text = '{{cite journal|doi=0.1111/j.1471-0528.1995.tb09132.x}}';
        $template = $this->make_citation($text);
        $template->verify_doi();
        $this->assertSame('10.1111/j.1471-0528.1995.tb09132.x', $template->get2('doi'));
    }

    public function testVerifyDOICiteJournal101111J1471SetsDoiTo101111J(): void {
        $text = '{{cite journal|doi=10.1111/j.1471-0528.1995.tb09132.x.full}}';
        $template = $this->make_citation($text);
        $template->verify_doi();
        $this->assertSame('10.1111/j.1471-0528.1995.tb09132.x', $template->get2('doi'));
    }

    public function testVerifyDOICiteJournal101111J1471SetsDoiTo101111JDoi101111J(): void {
        $text = '{{cite journal|doi=10.1111/j.1471-0528.1995.tb09132.x#page_scan_tab_contents}}';
        $template = $this->make_citation($text);
        $template->verify_doi();
        $this->assertSame('10.1111/j.1471-0528.1995.tb09132.x', $template->get2('doi'));
    }

    public function testVerifyDOICiteJournal101111J1471SetsDoiTo101111JExpected101111J1471(): void {
        $text = '{{cite journal|doi=10.1111/j.1471-0528.1995.tb09132.x/abstract}}';
        $template = $this->make_citation($text);
        $template->verify_doi();
        $this->assertSame('10.1111/j.1471-0528.1995.tb09132.x', $template->get2('doi'));
    }

    public function testVerifyDOICiteJournal101111J1471SetsDoiTo101111JResult101111J1471(): void {
        $text = '{{cite journal|doi=10.1111/j.1471-0528.1995.tb09132.xv2}}';
        $template = $this->make_citation($text);
        $template->verify_doi();
        $this->assertSame('10.1111/j.1471-0528.1995.tb09132.x', $template->get2('doi'));
    }

    public function testVerifyDOICiteJournal101111J1471SetsDoiTo101111JLowercaseTemplate(): void {
        $text = '{{cite journal|doi=10.1111/j.1471-0528.1995.tb09132.x;jsessionid}}';
        $template = $this->make_citation($text);
        $template->verify_doi();
        $this->assertSame('10.1111/j.1471-0528.1995.tb09132.x', $template->get2('doi'));
    }

    public function testVerifyDOIChecksDoi10111114710528Doi10111114710528(): void {
        $text = '{{cite journal|doi=10.1111/j.1471-0528.1995.tb09132.}}';
        $template = $this->make_citation($text);
        $template->verify_doi();
        $this->assertSame('10.1111/j.1471-0528.1995.tb09132.x', $template->get2('doi'));
    }

    public function testVerifyDOIChecksDoi10111114710528Doi10111114710528CiteJournalDoi10111114(): void {
        $text = '{{cite journal|doi=10.1111/j.1471-0528.1995.tb09132.x;}}';
        $template = $this->make_citation($text);
        $template->verify_doi();
        $this->assertSame('10.1111/j.1471-0528.1995.tb09132.x', $template->get2('doi'));
    }

    public function testVerifyDOICiteJournal10117515257541SetsDoiTo1011751525(): void {
        $text = '{{cite journal|doi=10.1175/1525-7541(2003)004&lt;1147:TVGPCP&gt;2.0.CO;2}}';
        $template = $this->make_citation($text);
        $template->verify_doi();
        $this->assertSame('10.1175/1525-7541(2003)004<1147:TVGPCP>2.0.CO;2', $template->get2('doi'));
    }

    public function testVerifyDOICiteJournal052407b2fEd76SetsDoiTo1052407bChecksDoi10524072ED76Doi0524072ED76(): void {
        $text = '{{cite journal|doi=0.5240/7B2F-ED76-31F6-8CFB-4DB9-M}}'; // Not in crossref, and no meta data in DX.DOI.ORG
        $template = $this->make_citation($text);
        $template->verify_doi();
        $this->assertSame('10.5240/7B2F-ED76-31F6-8CFB-4DB9-M', $template->get2('doi'));
    }

    public function testVerifyDOIChecksDoi10111114710528Doi1011111471052810111114710528(): void {
        $text = '{{cite journal|doi=10.1111/j.1471-0528.1995.tb09132.x</a>}}';
        $template = $this->make_citation($text);
        $template->verify_doi();
        $this->assertSame('10.1111/j.1471-0528.1995.tb09132.x', $template->get2('doi'));
    }

    public function testOxfordTemplate(): void {
        $text = '{{cite web |last1=Courtney |first1=W. P. |last2=Hinings |first2=Jessica |title=Woodley, George (bap. 1786, d. 1846) |url=https://doi.org/10.1093/ref:odnb/29929 |website=Oxford Dictionary of National Biography |publisher=Oxford University Press |accessdate=12 September 2019|pmid=<!-- -->|pmc=<!-- -->}}';
        $template = $this->process_citation($text);
        $this->assertSame('cite odnb', $template->wikiname());
        $this->assertSame('Woodley, George (bap. 1786, d. 1846)', $template->get2('title'));
        $this->assertNotNull($template->get2('url'));
        $this->assertSame('10.1093/ref:odnb/29929', $template->get2('doi'));
        $this->assertNull($template->get2('publisher'));
    }

    /** Now with caps in wikiname */
    public function testOxfordTemplateCiteWebUrlDoi101093RefSetsTitleToCiteOdnbTemplate(): void {
        $text = '{{Cite web |last1=Courtney |first1=W. P. |last2=Hinings |first2=Jessica |title=Woodley, George (bap. 1786, d. 1846) |url=https://doi.org/10.1093/ref:odnb/29929 |website=Oxford Dictionary of National Biography |publisher=Oxford University Press |accessdate=12 September 2019|pmid=<!-- -->|pmc=<!-- -->}}';
        $template = $this->process_citation($text);
        $this->assertSame('cite odnb', $template->wikiname());
        $this->assertSame('Woodley, George (bap. 1786, d. 1846)', $template->get2('title'));
        $this->assertNotNull($template->get2('url'));
        $this->assertSame('10.1093/ref:odnb/29929', $template->get2('doi'));
        $this->assertNull($template->get2('publisher'));
    }

    public function testDoiFromTextWithFiveDigitRegistrant(): void {
        $doi = '10.11646/zootaxa.4963.1.1';
        HandleCache::$cache_good[$doi] = true;
        try {
            $template = $this->prepare_citation('{{cite journal|publisher=See ' . $doi . ' for details}}');
        } finally {
            unset(HandleCache::$cache_good[$doi]);
        }
        $this->assertSame($doi, $template->get2('doi'));
    }

    public function testJournalIsBookSeries(): void {
        $text = '{{cite journal|journal=advances in enzymology and related areas of molecular biology}}';
        $template = $this->process_citation($text);
        $this->assertSame('cite book', $template->wikiname());
        $this->assertNull($template->get2('journal'));
        $this->assertSame('Advances in Enzymology and Related Areas of Molecular Biology', $template->get2('series'));
    }

    public function testAntibioticsAndChemotherapyWithoutDoiRemainsJournal(): void {
        $template = $this->make_citation('{{cite journal|journal=Antibiotics and Chemotherapy}}');
        $template->tidy_parameter('journal');
        $this->assertSame('cite journal', $template->wikiname());
        $this->assertSame('Antibiotics and Chemotherapy', $template->get2('journal'));
        $this->assertNull($template->get2('series'));
    }

    public function testAntibioticsAndChemotherapyWithBlankDoiRemainsJournal(): void {
        $template = $this->make_citation('{{cite journal|journal=Antibiotics and Chemotherapy|doi=}}');
        $template->tidy_parameter('journal');
        $this->assertSame('cite journal', $template->wikiname());
        $this->assertSame('Antibiotics and Chemotherapy', $template->get2('journal'));
        $this->assertNull($template->get2('series'));
    }

    public function testAntibioticsAndChemotherapyRussianDoiRemainsJournal(): void {
        $template = $this->make_citation('{{cite journal|journal=Antibiotics and Chemotherapy|doi=10.37489/0235-2990-2021-66-3-4-82-98}}');
        $template->tidy_parameter('journal');
        $this->assertSame('cite journal', $template->wikiname());
        $this->assertSame('Antibiotics and Chemotherapy', $template->get2('journal'));
        $this->assertNull($template->get2('series'));
    }

    public function testAntibioticsAndChemotherapy24411DoiRemainsJournal(): void {
        $template = $this->make_citation('{{cite journal|journal=Antibiotics and Chemotherapy|doi=10.24411/0235-2990-2019-100012}}');
        $template->tidy_parameter('journal');
        $this->assertSame('cite journal', $template->wikiname());
        $this->assertSame('Antibiotics and Chemotherapy', $template->get2('journal'));
        $this->assertNull($template->get2('series'));
    }

    public function testAntibioticsAndChemotherapyUnknownDoiRemainsJournal(): void {
        $template = $this->make_citation('{{cite journal|journal=Antibiotics and Chemotherapy|doi=10.99999/example}}');
        $template->tidy_parameter('journal');
        $this->assertSame('cite journal', $template->wikiname());
        $this->assertSame('Antibiotics and Chemotherapy', $template->get2('journal'));
        $this->assertNull($template->get2('series'));
    }

    public function testAntibioticsAndChemotherapyRussianDoiRemainsJournalAfterFinalTidy(): void {
        $template = $this->make_citation('{{cite journal|journal=Antibiotics and Chemotherapy|doi=10.37489/0235-2990-2021-66-3-4-82-98}}');
        $template->final_tidy();
        $this->assertSame('cite journal', $template->wikiname());
        $this->assertSame('Antibiotics and Chemotherapy', $template->get2('journal'));
        $this->assertNull($template->get2('series'));
    }

    public function testAntibioticsAndChemotherapyKargerDoiRemainsBookSeries(): void {
        $template = $this->make_citation('{{cite journal|journal=Antibiotics and Chemotherapy|doi=10.1159/000395442}}');
        $template->tidy_parameter('journal');
        $this->assertSame('cite book', $template->wikiname());
        $this->assertNull($template->get2('journal'));
        $this->assertSame('Antibiotics and Chemotherapy', $template->get2('series'));
    }

    public function testOtherBookSeriesClassificationIsUnchanged(): void {
        $template = $this->make_citation('{{cite journal|journal=Methods of Molecular Biology}}');
        $template->tidy_parameter('journal');
        $this->assertSame('cite book', $template->wikiname());
        $this->assertSame('Methods of Molecular Biology', $template->get2('series'));
    }

    public function testNameStuff(): void {
        $text = '{{cite journal|author1=[[Robert Jay Charlson|Charlson]] |first1=R. J.}}';
        $template = $this->process_citation($text);
        $this->assertSame('Robert Jay Charlson', $template->get2('author1-link'));
        $this->assertSame('Charlson', $template->get2('last1'));
        $this->assertSame('R. J.', $template->get2('first1'));
        $this->assertNull($template->get2('author1'));
    }

    public function testSaveAccessType(): void {
        $text = '{{cite web|url=http://doi.org/10.1063/1.2833100 |url-access=Tested|pmid=<!-- -->|pmc=<!-- -->}}';
        $template = $this->make_citation($text);
        $template->get_identifiers_from_url();
        $this->assertNull($template->get2('doi-access'));
        $this->assertNotNull($template->get2('url-access'));
    }

    public function testZooKeysCiteJournalJournalZookeys(): void {
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return(WikipediaBot::class, 'is_redirect', static function (string $title): int {
            return match ($title) {
                'Zookeys' => 1,
                'ZooKeys' => 0,
                default => -2,
            };
        }, true);
        try {
            $text = '{{Cite journal|journal=[[Zookeys]]}}';
            $template = $this->process_citation($text);
            $this->assertSame('{{Cite journal|journal=[[ZooKeys]]}}', $template->parsed_text());
        } finally {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return(WikipediaBot::class, 'is_redirect');
        }
    }

    public function testRedirectFixing(): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub MediaWiki redirect status');
        }

        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return(WikipediaBot::class, 'is_redirect', static function (string $title): int {
            return match ($title) {
                'Journal Of Polymer Science' => 1,
                'Journal of Polymer Science' => 0,
                default => throw new LogicException('Unexpected redirect lookup: ' . $title),
            };
        }, true);
        try {
            $plain = $this->prepare_citation('{{cite journal|journal=[[Journal Of Polymer Science]]}}');
            $this->assertSame('{{cite journal|journal=[[Journal of Polymer Science]]}}', $plain->parsed_text());

            $piped = $this->prepare_citation('{{cite journal|journal=[[Journal Of Polymer Science|"J Poly Sci"]]}}');
            $this->assertSame('[[Journal of Polymer Science|J Poly Sci]]', $piped->get2('journal'));
        } finally {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return(WikipediaBot::class, 'is_redirect');
        }
    }

    public function testFixURLinLocationCiteJournalAppleIndesHtmlRemovesLocation(): void {
        $text = '{{cite journal|location=http://www.apple.com/indes.html}}';
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('location'));
        $this->assertSame('http://www.apple.com/indes.html', $template->get2('url'));
    }

    public function testFixURLinLocationsCiteJournalAppleRemovesLocation(): void {
        $text = '{{cite journal|location=http://www.apple.com/indes.html|url=http://www.apple.com/}}';
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('location'));
        $this->assertSame('http://www.apple.com/indes.html', $template->get2('url'));
    }

    public function testFixURLinLocationsCiteJournalAppleIndesHtmlRemovesLocation(): void {
        $text = '{{cite journal|url=http://www.apple.com/indes.html|location=http://www.apple.com/}}';
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('location'));
        $this->assertSame('http://www.apple.com/indes.html', $template->get2('url'));
    }

    public function testFixURLinLocationsCiteJournalAppleIndesHtmlSetsLocationToIbm(): void {
        $text = '{{cite journal|url=http://www.apple.com/indes.html|location=http://www.ibm.com/}}';
        $template = $this->process_citation($text);
        $this->assertSame('http://www.ibm.com/', $template->get2('location'));
        $this->assertSame('http://www.apple.com/indes.html', $template->get2('url'));
    }

    public function testAddingJunk(): void {
        $text = '{{cite journal}}';
        $template = $this->make_citation($text);
        $template->add_if_new('title', 'n/A');
        $template->add_if_new('journal', 'Undefined');
        $this->assertSame($text, $template->parsed_text());
    }

    public function testRejectsBotCheckTitle(): void {
        $text = '{{cite journal}}';
        $template = $this->make_citation($text);
        $template->add_if_new('title', "Making sure you're not a bot!");
        $this->assertSame($text, $template->parsed_text());
    }

    public function testCleanBritArchive(): void {
        $text = '{{Cite web|title=Register {{!}} British Newspaper Archive|url=https://www.britishnewspaperarchive.co.uk/account/register?countrykey=0&showgiftvoucherclaimingoptions=false&gift=false&nextpage=%2faccount%2flogin%3freturnurl%3d%252fviewer%252fbl%252f0003125%252f18850804%252f069%252f0004&rememberme=false&cookietracking=false&partnershipkey=0&newsletter=false&offers=false&registerreason=none&showsubscriptionoptions=false&showcouponmessaging=false&showfreetrialmessaging=false&showregisteroptions=false&showloginoptions=false&isonlyupgradeable=false|access-date=2022-02-17|website=www.britishnewspaperarchive.co.uk}}';
        $template = $this->process_citation($text);
        $this->assertSame('[[British Newspaper Archive]]', $template->get2('via'));
    }

    public function testHealthAffairs(): void {
        $text = '{{Cite web|url=https://www.healthaffairs.org/do/10.1377/hblog20180605.966625/full/|archiveurl=healthaffairs.org}}';
        $template = $this->process_citation($text);
        $this->assertSame('10.1377/forefront.20180605.966625', $template->get2('doi'));
        $this->assertSame('https://www.healthaffairs.org/do/10.1377/forefront.20180605.966625/full/', $template->get2('url'));
        $this->assertNull($template->get2('archiveurl'));
    }

    public function testAddExitingThingsCiteWebTitleLessNoRetryConversion(): void {
        $text = "{{Cite web}}";
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('publisher', 'Springer Zone'));
        $this->assertFalse($expanded->add_if_new('publisher', 'Goodbye dead'));
        $this->assertSame('cite web', $expanded->wikiname()); // Title-less: no retry conversion
    }

    public function testAddExitingThingsAcceptsCiteWebLocationSpringerZone(): void {
        $text = "{{Cite web}}";
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('location', 'Springer Zone'));
        $this->assertFalse($expanded->add_if_new('location', 'Goodbye dead'));
    }

    public function testFinalTidyRepairsBareHostAndKeepsArchive(): void {
        $template = $this->make_citation('{{cite web|title=Test|url=example.test|' .
            'archive-url=https://web.archive.org/web/20200101000000/https://example.test|archive-date=2020-01-01}}');
        $template->final_tidy();
        $this->assertSame('https://example.test', $template->get2('url'));
        $this->assertSame('https://web.archive.org/web/20200101000000/https://example.test', $template->get2('archive-url'));

        $literal = $this->make_citation('{{cite web|title=Test|url=((example.test))}}');
        $literal->final_tidy();
        $this->assertSame('((example.test))', $literal->get3('url'));
    }

    public function testSchemeLessCitationUrlKeepsTheEntireLink(): void {
        $this->with_function_stubs(['bot_curl_exec' => '', 'bot_curl_exec_withFalse' => false], function (): void {
            foreach ([
                'example.test/Paper?q=1#Figure',
                'www.example.test/Paper%2FPart?q=One#Two',
                'example.test?Q=One#Two',
                'example.test#Figure',
            ] as $url) {
                $text = '{{cite web|title=Study|url=' . $url . '}}';
                $expected = '{{cite web|title=Study|url=https://' . $url . '}}';
                $this->assertSame($expected, $this->process_citation($text)->parsed_text());
                $this->assertSame($expected, $this->process_citation($expected)->parsed_text());
            }
            foreach ([
                './example.test/Paper', 'folder/Paper', '//example.test/Paper', 'example.test in prose',
                'http://example.test/Paper', 'ftp://example.test/Paper', 'example.test:8080/Paper',
                '((example.test/Paper))', 'example.test/Paper<!-- keep -->',
            ] as $url) {
                $text = '{{cite web|title=Study|url=' . $url . '}}';
                $this->assertSame($text, $this->process_page($text)->parsed_text());
            }
        });
    }

    public function testFinalTidyDropsOnlyRedundantPlainArticleNumberUrl(): void {
        $url = 'https://example.test/paper';
        $redundant = $this->make_citation('{{cite journal|url=' . $url . '|article-number=' . $url . '}}');
        $redundant->final_tidy();
        $this->assertNull($redundant->get2('article-number'));
        $this->assertSame($url, $redundant->get2('url'));

        $override = $url . ' # # # CITATION_BOT_PLACEHOLDER_COMMENT 0 # # #';
        $annotated = $this->make_citation('{{cite journal|url=' . $url . '|article-number=' . $override . '}}');
        $annotated->final_tidy();
        $this->assertSame($override, $annotated->get2('article-number'));

        $literal = $this->make_citation('{{cite journal|url=' . $url . '|article-number=((' . $url . '))}}');
        $literal->final_tidy();
        $this->assertSame('((' . $url . '))', $literal->get3('article-number'));
    }

    public function testAddExitingThingsAcceptsCiteWebWebsiteSpringerZone(): void {
        $text = "{{Cite web}}";
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('website', 'Springer Zone'));
        $this->assertFalse($expanded->add_if_new('website', 'Goodbye dead'));
    }

    public function testAllSortsOfBadDataCiteJournalJournalArxiv(): void {
        $text = "{{Cite journal|journal=arXiv|title=[No title found]|issue=null|volume=n/a|page=n/a|pages=null|pmc=1}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{Cite journal|journal=arXiv|title=[No title found]|pmc=1}}', $expanded->parsed_text());
    }

    public function testAllSortsOfBadDataCiteJournalJournalArxivJournalArxiv(): void {
        $text = "{{Cite journal|journal=arXiv|title=[No TITLE found]|issue=null|volume=n/a|page=n/a|pages=null|pmc=1}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{Cite journal|journal=arXiv|title=[No TITLE found]|pmc=1}}', $expanded->parsed_text());
    }

    public function testAllSortsOfBadDataCiteJournalJournalArxivBlah(): void {
        $text = "{{Cite journal|journal=arXiv: blah|title=arXiv|issue=null|volume=n/a|page=n/a|pages=null|eprint=x}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{Cite journal|title=arXiv}}', $expanded->parsed_text());
    }

    public function testAllSortsOfBadDataCiteJournalPagesNA(): void {
        $text = "{{Cite journal|pages=n/a|pmc=1}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{Cite journal|pmc=1}}', $expanded->parsed_text());
    }

    public function testJournalLocatorPlaceholdersPreserveRealValuesAndOverrides(): void {
        $prefix = '{{cite journal|title=Study|journal=Example Journal';
        foreach ([
            '|volume=N/A|page=n/a|pages=0' => '|pages=0',
            '|volume=0|page=9–10|pages=n/a' => '|volume=0|page=9–10',
            '|volume=((n/a))|page=n/a<!-- keep -->' => '|volume=((n/a))|page=n/a<!-- keep -->',
            '|volume<!-- keep -->=n/a|issue=3' => '|volume<!-- keep -->=n/a|issue=3',
        ] as $input => $expected) {
            $this->assertSame($prefix . $expected . '}}', $this->process_page($prefix . $input . '}}')->parsed_text());
        }
        $template = $this->prepare_citation($prefix . '|volume=n/a|page=n/a}}');
        $this->assertTrue($template->add_if_new('volume', '12'));
        $this->assertTrue($template->add_if_new('pages', '15–18'));
        $this->assertSame('12', $template->get2('volume'));
        $this->assertSame('15–18', $template->get2('pages'));
    }

    public function testTidyUpNA(): void {
        $text = "{{Cite journal|volume=n/a|issue=3}}";
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('volume'));
    }

    public function testTidyUpNACiteJournalIssueNARemovesIssue(): void {
        $text = "{{Cite journal|issue=n/a|volume=3}}";
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('issue'));
    }

    public function testExistingVolumeIsNotOverwritten(): void {
        $text = "{{Cite journal|volume=((4))}}";
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->set('volume', '3'));
    }

    public function testTidyWebsitesCiteWebUndefinedRemovesWebsite(): void {
        $text = "{{Cite web|website=Undefined}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('website');
        $this->assertNull($expanded->get2('website'));
    }

    public function testTidyWebsitesCiteWebLatimesCom(): void {
        $text = "{{Cite web|website=latimes.com}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('website');
        $this->AssertSame('[[Los Angeles Times]]', $expanded->get2('website'));
    }

    public function testTidyWebsitesCiteWebNytimesCom(): void {
        $text = "{{Cite web|website=nytimes.com}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('website');
        $this->AssertSame('[[The New York Times]]', $expanded->get2('website'));
    }

    public function testTidyWebsitesCiteWebTheTimesDigitalArchive(): void {
        $text = "{{Cite web|website=The Times Digital Archive}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('website');
        $this->AssertSame('[[The Times]]', $expanded->get2('website'));
    }

    public function testTidyWebsitesCiteWebElectronicGamingMonthly(): void {
        $text = "{{Cite web|website=electronic gaming monthly}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('website');
        $this->AssertSame('electronic gaming monthly', $expanded->get2('magazine'));
        $this->AssertSame('cite magazine', $expanded->wikiname());
    }

    public function testTidyWebsitesCiteWebTheEconomist(): void {
        $text = "{{Cite web|website=the economist}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('website');
        $this->AssertSame('the economist', $expanded->get2('newspaper'));
        $this->AssertSame('cite news', $expanded->wikiname());
    }

    public function testTidyWorkersCiteWebLatimesCom(): void {
        $text = "{{Cite web|work=latimes.com}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('work');
        $this->AssertSame('[[Los Angeles Times]]', $expanded->get2('work'));
    }

    public function testTidyWorkersCiteWebNytimesCom(): void {
        $text = "{{Cite web|work=nytimes.com}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('work');
        $this->AssertSame('[[The New York Times]]', $expanded->get2('work'));
    }

    public function testTidyWorkersCiteWebTheTimesDigitalArchive(): void {
        $text = "{{Cite web|work=The Times Digital Archive}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('work');
        $this->AssertSame('[[The Times]]', $expanded->get2('work'));
    }

    public function testHasNoIssuesAtAll(): void {
        $text = "{{Cite journal|journal=oceanic linguistics special publications|issue=3|volume=5}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('issue');
        $this->AssertNull($expanded->get2('issue'));
        $this->AssertSame('5', $expanded->get2('volume'));
    }

    public function testHasNoIssuesAtAllCiteJournalJournalOceanicLinguisticsSpecialPublications(): void {
        $text = "{{Cite journal|journal=oceanic linguistics special publications|issue=3}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('issue');
        $this->AssertNull($expanded->get2('issue'));
        $this->AssertSame('3', $expanded->get2('volume'));
    }

    public function testHasNoIssuesAtAllCiteJournalJournalOceanicLinguisticsSpecialPublicationsJournalOceanicLinguisticsSpecial(): void {
        $text = "{{Cite journal|journal=oceanic linguistics special publications}}";
        $expanded = $this->make_citation($text);
        $expanded->add_if_new('issue', '3');
        $this->AssertNull($expanded->get2('issue'));
        $this->AssertSame('3', $expanded->get2('volume'));
    }

    public function testHasNoIssuesWithSeries(): void {
        $text = "{{Cite book|series=novartis foundation symposia|issue=57|volume=57}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('issue');
        $this->AssertNull($expanded->get2('issue'));
        $this->AssertSame('57', $expanded->get2('volume'));
    }

    public function testTidyBadArchivesCiteWebArchiveUrlCoAccountRegister(): void {
        $text = "{{Cite web|archive-url=https://www.britishnewspaperarchive.co.uk/account/register/dsfads}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('archive-url');
        $this->AssertNull($expanded->get2('archive-url'));
    }

    public function testTidyBadArchivesCiteWebArchiveUrlWikimediaWIndexPhp(): void {
        $text = "{{Cite web|archive-url=https://meta.wikimedia.org/w/index.php?title=Special:UserLogin:DSFadsfds}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('archive-url');
        $this->AssertNull($expanded->get2('archive-url'));
    }

    public function testTidyBadISSN(): void {
        $text = "{{Cite web|issn=1111222X}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('issn');
        $this->AssertSame('1111-222X', $expanded->get2('issn'));
    }

    public function testIssnCheckDigitIsUppercasedInWebCitation(): void {
        $text = "{{Cite web|issn=1111-222x}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('issn');
        $this->AssertSame('1111-222X', $expanded->get2('issn'));
    }

    public function testTidyBadPeriodical(): void {
        $text = "{{Cite web|periodical=Undefined}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('periodical');
        $this->AssertNull($expanded->get2('periodical'));
    }

    public function testTidyBadPeriodicalCiteWebMedrxiv(): void {
        $text = "{{Cite web|periodical=medrxiv}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('periodical');
        $this->AssertNull($expanded->get2('periodical'));
        $this->AssertSame('medRxiv', $expanded->get2('work'));
        $this->AssertSame('cite web', $expanded->wikiname());
    }

    public function testTidyGoogleSupport(): void {
        $text = "{{Cite web|url=https://support.google.com/hello|publisher=Proudly made by the google plex}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('publisher');
        $this->AssertSame('Google Inc.', $expanded->get2('publisher'));
    }

    public function testTidyURLStatusCiteWebX(): void {
        $text = "{{cite web|url=http://x.com/|deadurl=sì}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('deadurl');
        $this->AssertSame('dead', $expanded->get2('url-status'));
        $this->AssertNull($expanded->get2('deadurl'));
    }

    public function testTidyURLStatusCiteWebXUrlX(): void {
        $text = "{{cite web|url=http://x.com/|deadurl=live}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('deadurl');
        $this->AssertSame('live', $expanded->get2('url-status'));
        $this->AssertNull($expanded->get2('deadurl'));
    }

    public function testRedundantMonthAndDayAreRemovedWhenDateExists(): void {
        $text = "{{cite web|date=March 2000|month=march|day=11}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('month');
        $this->AssertNull($expanded->get2('day'));
        $this->AssertNull($expanded->get2('month'));
    }

    public function testCulturalAdvice(): void {
        $text = "{{cite web|chapter=Cultural Advice|chapter-url=http://anu.edu.au}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('chapter');
        $this->AssertNull($expanded->get2('chapter'));
        $this->AssertNull($expanded->get2('chapter-url'));
        $this->AssertSame('http://anu.edu.au', $expanded->get2('url'));
    }

    public function testChangeNameReject(): void {
        $text = "{{cite document|work=medrxiv}}";
        $expanded = $this->make_citation($text);
        $expanded->change_name_to('cite journal');
        $this->AssertSame('cite document', $expanded->wikiname());
    }

    public function testCapsNewPublisher(): void {
        $text = "{{cite web}}";
        $expanded = $this->make_citation($text);
        $expanded->add_if_new('publisher', 'EXPANSIONISM');
        $this->AssertSame('Expansionism', $expanded->get2('publisher'));
        $this->assertSame('cite web', $expanded->wikiname()); // Title-less: no retry conversion
    }

    public function testCapsNewPublisherCiteWebCiteWebConvertsToCiteWeb(): void {
        $text = "{{cite web}}";
        $expanded = $this->make_citation($text);
        $expanded->add_if_new('publisher', 'EXPANSIONISM');
        $this->AssertSame('Expansionism', $expanded->get2('publisher'));
        $this->assertSame('cite web', $expanded->wikiname()); // Title-less: no retry conversion
    }

    public function testAddAreManyThings(): void {
        $text = "{{cite news}}";
        $expanded = $this->make_citation($text);
        $expanded->add_if_new('newspaper', 'Rock Paper Shotgun');
        $this->AssertNull($expanded->get2('website'));
        $this->AssertSame('Rock Paper Shotgun', $expanded->get2('newspaper'));
    }

    public function testBloomWithVia(): void {
        $text = "{{cite news|via=bloomberg web services and such}}";
        $expanded = $this->make_citation($text);
        $expanded->add_if_new('newspaper', 'The Bloomberg is the way to go');
        $this->AssertNull($expanded->get2('via'));
    }

    public function testURLhiding(): void {
        $text = "{{cite journal|citeseerx=https://citeseerx.ist.psu.edu/viewdoc/summary?doi=10.1.1.88.5725}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame($text, $expanded->parsed_text());
    }

    public function testURLhidingCiteJournalCiteseerxAppleStuff(): void {
        $text = "{{cite journal|citeseerx=https://apple.com/stuff}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame($text, $expanded->parsed_text());
    }

    public function testDeprecatedCiteseerxParameterIsNotAdded(): void {
        $template = $this->make_citation('{{cite journal}}');
        $this->AssertFalse($template->add_if_new('citeseerx', '10.1.1.88.5725'));
        $this->AssertNull($template->get2('citeseerx'));
    }

    public function testCleanArxivDOICiteJournal1048550Arxiv1234(): void {
        $text = "{{cite journal|doi=10.48550/arXiv.1234.56789|pmid=<!-- -->|pmc=<!-- -->}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('doi');
        $this->AssertNull($expanded->get2('doi'));
        $this->AssertSame('1234.56789', $expanded->get2('eprint'));
    }

    public function testCleanArxivDOICiteJournal1048550Arxiv1234Doi1048550Arxiv(): void {
        $text = "{{cite journal|doi=10.48550/arXiv.1234.56789|eprint=1234.56789|pmid=<!-- -->|pmc=<!-- -->}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('doi');
        $this->AssertNull($expanded->get2('doi'));
        $this->AssertSame('1234.56789', $expanded->get2('eprint'));
    }

    public function testCleanArxivDOICiteJournal1048550Arxiv1234Arxiv123456789(): void {
        $text = "{{cite journal|doi=10.48550/arXiv.1234.56789|arxiv=1234.56789|pmid=<!-- -->|pmc=<!-- -->}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('doi');
        $this->AssertNull($expanded->get2('doi'));
        $this->AssertSame('1234.56789', $expanded->get2('arxiv'));
    }

    public function testAddCodeIfThisFails(): void { // Add more oxford code, if these start to work
        $this->AssertFalse(doi_works('10.1093/acref/9780199208951.013.q-author-00005-00000991')); // https://www.oxfordreference.com/view/10.1093/acref/9780199208951.001.0001/q-author-00005-00000991
        $this->AssertFalse(doi_works('10.1093/oao/9781884446054.013.8000020158')); // https://www.oxfordartonline.com/groveart/view/10.1093/gao/9781884446054.001.0001/oao-9781884446054-e-8000020158
    }

    public function testLotsOfZeros(): void {
        $text = "{{cite journal|volume=0000000000000|issue=00000000000}}";
        $expanded = $this->process_citation($text);
        $this->AssertNull($expanded->get2('volume'));
        $this->AssertNull($expanded->get2('issue'));
    }

    public function testWorkToMag(): void {
        $text = "{{cite journal|work=The New Yorker}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('The New Yorker', $expanded->get2('magazine'));
        $this->AssertNull($expanded->get2('work'));
        $this->AssertSame('cite magazine', $expanded->wikiname());
    }

    public function testWorkAgency(): void {
        $text = "{{cite news|work=Reuters|url=SomeThingElse.com}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('Reuters', $expanded->get2('agency'));
        $this->AssertNull($expanded->get2('work'));
    }

    public function testWorkofAmazon(): void {
        $text = "{{cite book|title=Has One|work=Amazon Inc}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('Has One', $expanded->get2('title'));
        $this->AssertNull($expanded->get2('publisher'));
    }

    public function testAbbrInPublisherCiteWebNytc(): void {
        $text = "{{cite web|publisher=nytc|work=new york times}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('new york times', $expanded->get2('work'));
        $this->AssertNull($expanded->get2('publisher'));
    }

    public function testAbbrInPublisherCiteWebNyt(): void {
        $text = "{{cite web|publisher=nyt|work=new york times}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('new york times', $expanded->get2('work'));
        $this->AssertNull($expanded->get2('publisher'));
    }

    public function testAbbrInPublisherCiteWebWpc(): void {
        $text = "{{cite web|publisher=wpc|work=washington post}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('washington post', $expanded->get2('newspaper'));
        $this->AssertNull($expanded->get2('publisher'));
    }

    public function testDoiThatFailsWeird(): void {
        $text = "{{cite web|doi=10.1111/j.1475-4983.2002.32412432423423421314324234233242314234|year=2002|pmid=<!-- -->|pmc=<!-- -->}}"; // Special Papers in Palaeontology - they do not work
        $expanded = $this->process_citation($text);
        $this->AssertNull($expanded->get2('doi'));
    }

    public function testBadURLStatusSettingsCiteWebUrlStatusS(): void {
        $text = "{{cite web|url-status=sì|url=X}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('dead', $expanded->get2('url-status'));
    }

    public function testBadURLStatusSettingsCiteWebUrlStatusNo(): void {
        $text = "{{cite web|url-status=no|url=X}}";
        $expanded = $this->process_citation($text);
        $this->AssertNull($expanded->get2('url-status'));
    }

    public function testBadURLStatusSettingsCiteWebUrlStatusSUrlStatusS(): void {
        // Real snapshot URL: junk archive-url values are dropped in tidy.
        $text = "{{cite web|url-status=sì|url=X|archive-url=https://web.archive.org/web/20200101000000/https://example.com}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('dead', $expanded->get2('url-status'));
    }

    public function testBadURLStatusSettingsCiteWebUrlStatusNoUrlStatusNo(): void {
        // Real snapshot URL: junk archive-url values are dropped in tidy.
        $text = "{{cite web|url-status=no|url=X|archive-url=https://web.archive.org/web/20200101000000/https://example.com}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('live', $expanded->get2('url-status'));
    }

    public function testBadURLStatusSettingsCiteWebUrlStatusDead(): void {
        // Real snapshot URL: junk archive-url values are dropped in tidy.
        $text = "{{cite web|url-status=dead|url=X|archive-url=https://web.archive.org/web/20200101000000/https://example.com}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('dead', $expanded->get2('url-status'));
    }

    public function testBadURLStatusSettingsCiteWebUrlStatusLive(): void {
        // Real snapshot URL: junk archive-url values are dropped in tidy.
        $text = "{{cite web|url-status=live|url=X|archive-url=https://web.archive.org/web/20200101000000/https://example.com}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('live', $expanded->get2('url-status'));
    }

    public function testCiteDocumentHandlesUrlWebsite(): void {
        $text = "{{cite document|url=x|website=x}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite web', $expanded->wikiname());
    }

    public function testCiteDocumentHandlesUrlDocument(): void {
        $text = "{{cite document|url=x|magazine=x}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite magazine', $expanded->wikiname());
    }

    public function testCiteDocumentHandlesUrlDocumentCiteDocumentUrlEncyclopedia(): void {
        $text = "{{cite document|url=x|encyclopedia=x}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite encyclopedia', $expanded->wikiname());
    }

    public function testCiteDocumentHandlesUrlJournal(): void {
        $text = "{{cite document|url=x|journal=x}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite journal', $expanded->wikiname());
    }

    public function testCiteDocumentHandlesUrlWebsiteCiteDocumentUrlWebsite(): void {
        $text = "{{cite document|url=x|website=x}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite web', $expanded->wikiname());
    }

    public function testCiteDocumentHandlesUrlDocumentCiteDocumentUrlMagazine(): void {
        $text = "{{cite document|url=x|magazine=x}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite magazine', $expanded->wikiname());
    }

    public function testCiteDocumentHandlesUrlDocumentCiteEncyclopedia(): void {
        $text = "{{cite document|url=x|encyclopedia=x}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite encyclopedia', $expanded->wikiname());
    }

    public function testCiteDocumentHandlesUrlJournalCiteDocumentUrlJournal(): void {
        $text = "{{cite document|url=x|journal=x}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite journal', $expanded->wikiname());
    }

    public function testCiteDocumentHandlesUrlPmc(): void {
        $text = "{{cite document|url=x|pmc=x}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite document', $expanded->wikiname());
    }

    public function testCiteDocumentTitleThis(): void {
        $text = "{{cite document|title=This|chapter=That}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite book', $expanded->wikiname());
    }

    public function testCitePaperHandlesUrlWebsite(): void {
        $text = "{{cite paper|url=x|website=x}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite web', $expanded->wikiname());
    }

    public function testCitePaperHandlesUrlPaper(): void {
        $text = "{{cite paper|url=x|magazine=x}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite magazine', $expanded->wikiname());
    }

    public function testCitePaperHandlesUrlPaperCitePaperUrlEncyclopedia(): void {
        $text = "{{cite paper|url=x|encyclopedia=x}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite encyclopedia', $expanded->wikiname());
    }

    public function testCitePaperHandlesUrlJournal(): void {
        $text = "{{cite paper|url=x|journal=x}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite journal', $expanded->wikiname());
    }

    public function testCitePaperHandlesUrlWebsiteCitePaperUrlWebsite(): void {
        $text = "{{Cite paper|url=x|website=x}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite web', $expanded->wikiname());
    }

    public function testCitePaperHandlesUrlCitePaper(): void {
        $text = "{{Cite paper|url=x|magazine=x}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite magazine', $expanded->wikiname());
    }

    public function testCitePaperHandlesUrlCitePaperCitePaperUrlEncyclopedia(): void {
        $text = "{{Cite paper|url=x|encyclopedia=x}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite encyclopedia', $expanded->wikiname());
    }

    public function testCitePaperHandlesUrlJournalCitePaperUrlJournal(): void {
        $text = "{{Cite paper|url=x|journal=x}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite journal', $expanded->wikiname());
    }

    public function testCitePaperHandlesUrlPmc(): void {
        $text = "{{Cite paper|url=x|pmc=x}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('cite journal', $expanded->wikiname());
    }

    public function testAreManyThings(): void {
        $text = "{{Cite web}}";
        $expanded = $this->make_citation($text);
        $expanded->add_if_new('newspaper', 'Ballotpedia');
        $this->AssertSame('Ballotpedia', $expanded->get2('website'));
    }

    public function testAreManyThingsHandlesNewspaperCiteNews(): void {
        $text = "{{Cite news}}";
        $expanded = $this->make_citation($text);
        $expanded->add_if_new('newspaper', 'Ballotpedia');
        $this->AssertSame('Ballotpedia', $expanded->get2('newspaper'));
    }

    public function testAreMagazines(): void {
        $text = "{{Cite web|work=official xbox magazine}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('work');
        $this->AssertSame('official xbox magazine', $expanded->get2('magazine'));
        $this->AssertSame('cite magazine', $expanded->wikiname());
        $this->AssertNull($expanded->get2('work'));
    }

    public function testAreMagazinesCiteWebWorkOfficialXboxMagazine(): void {
        $text = "{{Cite web|work=official xbox magazine|doi=X}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('work');
        $this->AssertSame('official xbox magazine', $expanded->get2('work'));
        $this->AssertSame('cite web', $expanded->wikiname());
        $this->AssertNull($expanded->get2('magazine'));
    }

    public function testHDLneedsShorterCitePaper201000100Urlappend(): void {
        $text = "{{cite paper|hdl=20.1000/100?urlappend=%3Bseq=326%3Bownerid=13510798900390116-35}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('20.1000/100', $expanded->get2('hdl'));
    }

    public function testHDLneedsShorterCitePaper201000100UrlappendHdl201000100(): void {
        $text = "{{cite paper|hdl=20.1000/100?urlappend=%3Bseq=326%3Bownerid=13510798900390116-35urlappend}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('20.1000/100', $expanded->get2('hdl'));
    }

    public function testHDLneedsShorterCitePaper2027Mdp39015077587742Urlappend(): void {
        $text = "{{cite paper|hdl=2027/mdp.39015077587742?urlappend=}}";
        $expanded = $this->process_citation($text);
        $this->AssertSame('2027/mdp.39015077587742', $expanded->get2('hdl'));
    }

    public function testSillyURL(): void { // This get checks by string match, but not regex
        $text = '{{cite web|url=https://stuff.nih.gov}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->get_identifiers_from_url());
        $this->assertNotNull($template->get2('url'));
    }

    public function testSillyURLCiteWebEuropepmc(): void {
        $text = '{{cite web|url=https://europepmc.org}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->get_identifiers_from_url());
        $this->assertNotNull($template->get2('url'));
    }

    public function testSillyURLCiteWebPubmedcentralcanada(): void {
        $text = '{{cite web|url=https://pubmedcentralcanada.ca}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->get_identifiers_from_url());
        $this->assertNotNull($template->get2('url'));
    }

    public function testSillyURLCiteWebHttpsCiteseerx(): void {
        $text = '{{cite web|url=https://citeseerx}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->get_identifiers_from_url());
        $this->assertNotNull($template->get2('url'));
    }

    public function testSillyURLCiteWebWorldcat(): void {
        $text = '{{cite web|url=https://worldcat.org}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->get_identifiers_from_url());
        $this->assertNotNull($template->get2('url'));
    }

    public function testSillyURLCiteWebZbmath(): void {
        $text = '{{cite web|url=https://zbmath.org}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->get_identifiers_from_url());
        $this->assertNotNull($template->get2('url'));
    }

    public function testSillyURLCiteWebOsti(): void {
        $text = '{{cite web|url=https://www.osti.gov}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->get_identifiers_from_url());
        $this->assertNotNull($template->get2('url'));
    }

    public function testBaleOutDois(): void {
        $text = "{{cite arXiv|doi=10.1093/oi/authority/343214332|pmid=<!-- -->|pmc=<!-- -->}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('doi');
        $this->AssertSame('cite arxiv', $expanded->wikiname());
    }

    public function testFinalTidyThingsCiteWebChapterMoreStuff(): void {
        $text = "{{Cite web|title=Stuff|chapter=More Stuff}}";
        $expanded = $this->make_citation($text);
        $expanded->final_tidy();
        $this->AssertSame('cite book', $expanded->wikiname());
    }

    public function testFinalTidyThingsCiteWebChapterMoreStuffChapterMoreStuff(): void {
        $text = "{{Cite web|title=Stuff|chapter=More Stuff|series=X|journal=Y}}";
        $expanded = $this->make_citation($text);
        $expanded->final_tidy();
        $this->AssertSame('cite book', $expanded->wikiname());
    }

    public function testFinalTidyThingsCiteWebChapterMoreStuffCapitalizedTemplate(): void {
        $text = "{{Cite web|title=Stuff|chapter=More Stuff|journal=Y}}";
        $expanded = $this->make_citation($text);
        $expanded->final_tidy();
        $this->AssertSame('cite book', $expanded->wikiname());
    }

    public function testFinalTidyThingsHandlesTitleStuffChapterMoreStuffSeries(): void {
        $text = "{{Cite web|title=Stuff|chapter=More Stuff|series=X}}";
        $expanded = $this->make_citation($text);
        $expanded->final_tidy();
        $this->AssertSame('cite book', $expanded->wikiname());
    }

    public function testFinalTidyThingsCiteWebChapterMoreStuffLowercaseTemplate(): void {
        $text = "{{cite web|title=Stuff|chapter=More Stuff}}";
        $expanded = $this->make_citation($text);
        $expanded->final_tidy();
        $this->AssertSame('cite book', $expanded->wikiname());
    }

    public function testFinalTidyThingsHandlesTitleStuffChapterMoreStuffSeriesJournal(): void {
        $text = "{{cite web|title=Stuff|chapter=More Stuff|series=X|journal=Y}}";
        $expanded = $this->make_citation($text);
        $expanded->final_tidy();
        $this->AssertSame('cite book', $expanded->wikiname());
    }

    public function testFinalTidyThingsHandlesTitleStuffChapterMoreStuffJournal(): void {
        $text = "{{cite web|title=Stuff|chapter=More Stuff|journal=Y}}";
        $expanded = $this->make_citation($text);
        $expanded->final_tidy();
        $this->AssertSame('cite book', $expanded->wikiname());
    }

    public function testFinalTidyThingsHandlesTitleStuffChapterMoreStuffSeriesCiteWebTitleStuffChapterMore(): void {
        $text = "{{cite web|title=Stuff|chapter=More Stuff|series=X}}";
        $expanded = $this->make_citation($text);
        $expanded->final_tidy();
        $this->AssertSame('cite book', $expanded->wikiname());
    }

    public function testFinalTidyThingsCiteWebUrlArxivAndSuch(): void {
        $text = "{{Cite web|title=Stuff|url=arxiv_and_such|arxiv=1234}}";
        $expanded = $this->make_citation($text);
        $expanded->final_tidy();
        $this->AssertSame('cite arxiv', $expanded->wikiname());
        $this->AssertNull($expanded->get2('url'));
    }

    public function testFinalTidyThingsCiteWebUrlArxivAndSuchUrlArxivAndSuch(): void {
        $text = "{{cite web|title=Stuff|url=arxiv_and_such|eprint=1234}}";
        $expanded = $this->make_citation($text);
        $expanded->final_tidy();
        $this->AssertSame('cite arxiv', $expanded->wikiname());
        $this->AssertNull($expanded->get2('url'));
    }

    public function testTidyWPContentURLa(): void {
        $text = "{{Cite book|title=Stuff|chapter=More Stuff|url=http://www.dfadsfdsfasd.com/wp-content/chapter/2332}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('url');
        $this->AssertSame('cite book', $expanded->wikiname());
        $this->AssertSame('http://www.dfadsfdsfasd.com/wp-content/chapter/2332', $expanded->get2('chapter-url'));
        $this->AssertNull($expanded->get2('url'));
    }

    public function testTidyWPContentURLb(): void {
        $text = "{{Cite book|title=Stuff|chapter=More Stuff|url=http://www.dfadsfdsfasd.com/wp-content/pages/23332}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('url');
        $this->AssertSame('cite book', $expanded->wikiname());
        $this->AssertSame('http://www.dfadsfdsfasd.com/wp-content/pages/23332', $expanded->get2('chapter-url'));
        $this->AssertNull($expanded->get2('url'));
    }

    public function testTidyWPContentURLc(): void {
        $text = "{{Cite book|title=Stuff|chapter=More Stuff|url=http://www.dfadsfdsfasd.com/wp-content/blah}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('url');
        $this->AssertSame('cite book', $expanded->wikiname());
        $this->AssertSame('http://www.dfadsfdsfasd.com/wp-content/blah', $expanded->get2('url'));
        $this->AssertNull($expanded->get2('chapter-url'));
    }

    public function testTidyArchiveCloseToStart(): void {
        $text = "{{Cite book|title=Stuff|chapter=More Stuff|url=http://archive.org/details/stuff/page/n11}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('url');
        $this->AssertSame('cite book', $expanded->wikiname());
        $this->AssertSame('http://archive.org/details/stuff/page/n11', $expanded->get2('url'));
        $this->AssertNull($expanded->get2('chapter-url'));
    }

    public function testTidyArchiveLaterPageRemainsBookUrl(): void {
        $text = "{{Cite book|title=Stuff|chapter=More Stuff|url=http://archive.org/details/stuff/page/n111}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('url');
        $this->AssertSame('cite book', $expanded->wikiname());
        $this->assertSame('http://archive.org/details/stuff/page/n111', $expanded->get2('url'));
        $this->assertNull($expanded->get2('chapter-url'));
    }

    public function testRemoveContentdirectionsDOIs(): void {
        $text = "{{cite web|doi=10.1336/3dasfdsfadsfsdfdsfdsfdsfdsfdsfsdfds|isbn=X}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('doi');
        $this->AssertNull($expanded->get2('doi'));
    }

    public function testRemoveContentdirectionsDOIsCiteWeb1010363dasfdsfadsfsdfdsfdsfdsfdsfdsfsdfds(): void {
        $text = "{{cite web|doi=10.1036/3dasfdsfadsfsdfdsfdsfdsfdsfdsfsdfds|isbn=X}}";
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('doi');
        $this->AssertNull($expanded->get2('doi'));
    }

    public function testCiteConferenceIncomplete(): void {
        $text = "{{cite conference|title=X|conference=Y}}";
        $expanded = $this->make_citation($text);
        $this->AssertFalse($expanded->incomplete());
    }

    public function testCiteConferenceIncompleteHandlesTitleBookTitle(): void {
        $text = "{{cite conference|title=X|book-title=Y}}";
        $expanded = $this->make_citation($text);
        $this->AssertFalse($expanded->incomplete());
    }

    public function testCiteConferenceIncompleteHandlesTitleChapter(): void {
        $text = "{{cite conference|title=X|chapter=Y}}";
        $expanded = $this->make_citation($text);
        $this->AssertFalse($expanded->incomplete());
    }

    public function testKeepGoogPublish(): void {
        $text = "{{cite web|author=Leeps |url=https://news.google.com/newspapers?nid=1309&dat=19890604&id=tKFUAAAAIBAJ&sjid=NpADAAAAIBAJ&pg=5932,900833&hl=en |title=Rust Busters |publisher=[[New Straits Times]] / [[Google News Archive]] |date=1989-06-04 |access-date=2015-05-03 }}";
        $expanded = $this->process_citation($text);
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testMulitpleNewspapers(): void {
        $text = "{{cite web |url=https://philstar.com/pilipino-star-ngayon/stuff }}";
        $expanded = $this->process_citation($text);
        $this->assertSame('[[Pilipino Star Ngayon]]', $expanded->get2('website'));
    }

    public function testMulitpleNewspapersCiteWebUrlPhilstarStuffSetsWebsiteToThePhilippineStar(): void {
        $text = "{{cite web |url=https://philstar.com/stuff }}";
        $expanded = $this->process_citation($text);
        $this->assertSame('[[The Philippine STAR]]', $expanded->get2('website'));
    }

    public function testAddBadVolume(): void {
        $text = "{{cite journal}}";
        $expanded = $this->make_citation($text);
        $expanded->add_if_new('volume', 'volume 08');
        $this->assertSame('8', $expanded->get2('volume'));
    }

    public function testRandomISSNtests(): void {
        $text = "{{cite journal|issn=AAAA-AAAA}}";
        $expanded = $this->process_citation($text);
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testIssnRemainsUnchangedWhenLookupIsUnavailable(): void {
        $text = "{{cite journal|issn=1682-5845}}";
        $expanded = $this->process_citation($text);
        $this->assertSame($text, $expanded->parsed_text()); // We no longer have an API
    }

    public function testDuplicateCapsCiteJournalDuplicateXAaaa(): void {
        $text = "{{cite journal|duplicate_X=AAAA}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{cite journal|DUPLICATE_x=AAAA}}', $expanded->parsed_text());
        $expanded = $this->process_citation($expanded->parsed_text());
        $this->assertSame('{{cite journal|DUPLICATE_x=AAAA}}', $expanded->parsed_text());
    }

    public function testDuplicateCapsCiteJournalDuplicateXAaaaDuplicateXAaaa(): void {
        $text = "{{cite journal|duplicate_x=AAAA|x=bbbb|X=cccc}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{cite journal|DUPLICATE_x=AAAA|DUPLICATE_x=bbbb|x=cccc}}', $expanded->parsed_text());
        $expanded = $this->process_citation($expanded->parsed_text());
        $this->assertSame('{{cite journal|DUPLICATE_x=AAAA|DUPLICATE_x=bbbb|x=cccc}}', $expanded->parsed_text());
    }

    public function testBadChapterStays(): void {
        $text = "{{cite journal|url=http://oxfordindex.oup.com/view/10.1093/ww/9780199540884.013.U162881|title=Chope, His Honour Robert Charles : Who Was Who - oi|chapter=Chope, His Honour Robert Charles, (26 June 1913–17 Oct. 1988), a Circuit Judge (Formerly Judge of County Courts), 1965–85 |date=December 2007 |doi=10.1093/ww/9780199540884.013.u162881|pmid=<!-- -->|pmc=<!-- -->}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('cite journal', $expanded->wikiname());
        $this->assertSame('Chope, His Honour Robert Charles, (26 June 1913–17 Oct. 1988), a Circuit Judge (Formerly Judge of County Courts), 1965–85', $expanded->get2('chapter'));
    }

    public function testRemoveLinkUnderscores(): void {
        $text = "{{cite journal|author-link3=A_X}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('A X', $expanded->get3('author-link3'));

        $text = "{{cite journal|author-link3=A_X http}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('A_X http', $expanded->get3('author-link3'));
    }

    public function testBookTitleCleanUpChecksTitleBookTitle(): void {
        $text = "{{cite book|book-title=X}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('X', $expanded->get3('title'));
        $this->assertNull($expanded->get2('chapter'));
        $this->assertNull($expanded->get2('book-title'));
    }

    public function testBookTitleCleanUpCiteBookXExpandedGet3Title(): void {
        $text = "{{cite book|book-title=X|title=Y}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('X', $expanded->get3('title'));
        $this->assertSame('Y', $expanded->get3('chapter'));
        $this->assertNull($expanded->get2('book-title'));
    }

    public function testBookTitleCleanUpCiteBookXExpandedGet3TitleResultXExpandedGet3Title(): void {
        $text = "{{cite book|book-title=X|title=X|chapter=Y}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('X', $expanded->get3('title'));
        $this->assertSame('Y', $expanded->get3('chapter'));
        $this->assertNull($expanded->get2('book-title'));
    }

    public function testBookTitleCleanUpCiteBookAndTitleTime(): void {
        $text = "{{cite book|book-title=This is book-title|title=And title time|chapter=Chapter wapper}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('And title time', $expanded->get3('title'));
        $this->assertSame('This is book-title', $expanded->get3('book-title'));
        $this->assertSame('Chapter wapper', $expanded->get3('chapter'));
    }

    public function testArticleNumber(): void {
        $text = "{{cite journal|doi=10.1038/ncomms15367|pmid=<!-- -->|pmc=<!-- -->}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('15367', $expanded->get3('article-number'));
        $this->assertNull($expanded->get2('pages'));
        $this->assertNull($expanded->get2('page'));
    }

    public function testCleanUpArchives(): void {
        $text = "{{cite book| title=Archived Copy| script-title=Kornbluh}}";
        $prepared = $this->process_citation($text);
        $this->assertSame('Kornbluh', $prepared->get2('script-title'));
        $this->assertNull($prepared->get2('title'));
    }

    public function testBlockUnsupportedParamsInCiteBook(): void {
        // Test that journal, work, and website are blocked
        $text = "{{cite book}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('journal', 'Nature'));
        $this->assertFalse($template->add_if_new('work', 'Encyclopedia Britannica'));
        $this->assertFalse($template->add_if_new('website', 'example.com'));
    }

    public function testAllowEncyclopediaInCiteBook(): void {
        // Encyclopedia IS supported in cite book
        $text = "{{cite book}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('encyclopedia', 'Encyclopedia Britannica'));
    }

    public function testBlockIssueInCiteBook(): void {
        // Test that issue parameter is blocked in cite book
        $text = "{{cite book}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('issue', 'Foundations of Quantum Theory'));
        $this->assertNull($template->get2('issue'));
    }

    public function testRemoveExistingIssueFromCiteBook(): void {
        // Test that existing issue parameter is removed from cite book during final_tidy
        $text = "{{cite book|title=Test Book|issue=Foundations of Quantum Theory}}";
        $template = $this->make_citation($text);
        $this->assertSame('Foundations of Quantum Theory', $template->get2('issue'));
        $template->final_tidy();
        $this->assertNull($template->get2('issue'));
    }

    public function testWarnAboutUnsupportedParamsInCiteBook(): void {
        $text = '{{cite book|title=Test Book|chapter=Chapter|journal=Test Journal|work=Test Work}}';
        $template = $this->make_citation($text);
        $warnings = $this->captureCitationWarnings($template->final_tidy(...));

        $this->assertSame('Test Journal', $template->get2('journal'));
        $this->assertSame('Test Work', $template->get2('work'));
        $this->assertMatchesRegularExpression('~unsupported parameter \|journal=Test Journal\|~', implode("\n", $warnings));
        $this->assertMatchesRegularExpression('~unsupported parameter \|work=Test Work\|~', implode("\n", $warnings));
    }

    public function testBlockUnsupportedParamsInHistoricalBookCitation(): void {
        // Test with real historical book citation (Agrippa's De occulta philosophia, 1533)
        // Verifies that journal and work parameters are blocked from being added
        $text = "{{cite book |last1=Agrippa von Nettesheim |first1=Heinrich Cornelius |title=De occulta philosophia libri tres |date=1533 |location=Cologne |pages=160, 163, 276-277 |url=https://www.loc.gov/resource/rbc0001.2009gen12345/?sp=280 |access-date=28 November 2024 }}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('journal', 'Test Journal'));
        $this->assertFalse($template->add_if_new('work', 'Test Work'));
    }

    public function testRejectURLInArticleNumber(): void {
        $text = "{{cite journal}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('article-number', 'https://www.insightturkey.com/'));
        $this->assertNull($template->get2('article-number'));
    }

    public function testRejectURLInVolume(): void {
        $text = "{{cite journal}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('volume', 'http://example.com/vol23'));
        $this->assertNull($template->get2('volume'));
    }

    public function testAllowURLInURLParameter(): void {
        $text = "{{cite journal}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('url', 'https://example.org/article'));
        $this->assertSame('https://example.org/article', $template->get2('url'));
    }

    public function testWarnAboutExistingURLInNonURLParameter(): void {
        $warnings = $this->captureCitationWarnings(function (): void {
            $template = $this->process_citation('{{cite journal|title=Study|journal=Journal|url=https://example.test/toc|article-number=https://example.test/paper}}');
            $this->assertSame('https://example.test/toc', $template->get2('url'));
            $this->assertSame('https://example.test/paper', $template->get2('article-number'));
        });
        $this->assertStringContainsString('Found URL in non-URL parameter |article-number=https://example.test/paper', implode("\n", $warnings));
    }

    /** @return list<string> */
    private function captureCitationWarnings(Closure $run): array {
        $warnings = [];
        $this->assertTrue(uopz_set_hook('report_warning', static function (string $warning) use (&$warnings): void {
            $warnings[] = $warning;
        }));
        try {
            $run();
        } finally {
            $this->assertTrue(uopz_unset_hook('report_warning'));
        }
        return $warnings;
    }

    public function testInvalidExistingIsbnDoesNotDisplaceAsin(): void {
        $text = '{{cite web|title=Test|isbn=978-0-306-40615-8|asin=B000000001}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('isbn');
        $this->assertSame($text, $template->parsed_text());
    }

    public function testPrepareDropsEmptyDuplicatesAndKeepsActualValues(): void {
        $empty = $this->prepare_citation('{{cite journal|title=Test|id=|id=|year=|year=}}');
        $this->assertSame('{{cite journal|title=Test}}', $empty->parsed_text());

        $populated = $this->prepare_citation('{{cite journal|title=Test|id=|id=Catalog record|year=1999|year=}}');
        $this->assertSame('Catalog record', $populated->get2('id'));
        $this->assertSame('1999', $populated->get2('year'));

        $comment = '# # # CITATION_BOT_PLACEHOLDER_COMMENT 0 # # #';
        $annotated = $this->prepare_citation('{{cite journal|title=Test|year=|year=' . $comment . '}}');
        $this->assertSame($comment, $annotated->get2('year'));
    }

    public function testRecognizedBookWorkMovesOnlyToAvailableSeries(): void {
        $series = 'Lecture Notes in Mathematics';
        $prefix = '{{cite book|title=Study';
        foreach ([
            '|work=' . $series => '|series=' . $series,
            '|work=' . $series . '|series=' => '|series=' . $series,
            '|work=' . $series . '|series=' . $series => '|series=' . $series,
            '|work=' . $series . '|series=Other Series' => '|work=' . $series . '|series=Other Series',
            '|work=' . $series . '|series=<!-- review -->' => '|work=' . $series . '|series=<!-- review -->',
            '|work=((' . $series . '))' => '|work=((' . $series . '))',
            '|work<!-- review -->=' . $series => '|work<!-- review -->=' . $series,
            '|work=' . $series . '|publisher=' . $series . '|series=Other Series' => '|work=' . $series . '|publisher=' . $series . '|series=Other Series',
            '|work=Other Work' => '|work=Other Work',
        ] as $input => $expected) {
            $this->assertSame($prefix . $expected . '}}', $this->process_page($prefix . $input . '}}')->parsed_text());
        }
    }

    public function testBookSeriesMoveOnlyWarnsAboutConflictingWork(): void {
        $warnings = [];
        $this->assertTrue(uopz_set_hook('report_warning', static function (string $warning) use (&$warnings): void {
            if (str_contains($warning, 'unsupported parameter |work=')) {
                $warnings[] = $warning;
            }
        }));
        try {
            $text = '{{cite book|title=Study|work=Lecture Notes in Mathematics';
            $this->process_page($text . '}}');
            $this->assertSame([], $warnings);
            $this->process_page($text . '|series=Another Series}}');
            $this->assertCount(1, $warnings);
        } finally {
            $this->assertTrue(uopz_unset_hook('report_warning'));
        }
    }

    public function testSeriesMisspellingCorrectedWhenAdding(): void {
        // Test that misspelling is corrected when adding new series parameter
        $text = "{{cite book|title=Test}}";
        $template = $this->make_citation($text);
        $template->add_if_new('series', 'Progess in Optics');
        $this->assertSame('Progress in Optics', $template->get2('series'));
    }

    public function testSeriesMisspellingCorrectedInTidy(): void {
        // Test that existing misspelling is corrected during tidy
        $text = "{{cite book|series=Progess in Optics}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('Progress in Optics', $template->get2('series'));
    }

    public function testSeriesMisspellingRecognizedAsBookSeries(): void {
        // Test that misspelling is recognized as a book series and converted
        $text = "{{cite journal|journal=Progess in Optics}}";
        $template = $this->process_citation($text);
        $this->assertSame('cite book', $template->wikiname());
        $this->assertSame('Progress in Optics', $template->get2('series'));
    }

    public function testWorkNotAddedWhenPublisherPresent(): void {
        // work= must not be added when publisher= is already set
        $text = "{{cite web|title=Some Article|publisher=Some Organization|url=https://example.org/}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('work', 'Some Organization'));
        $this->assertNull($template->get2('work'));
    }

    public function testWebsiteNotAddedWhenPublisherPresent(): void {
        // website= must not be added when publisher= is already set
        $text = "{{cite web|title=Some Article|publisher=Some Organization|url=https://example.org/}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('website', 'Some Organization'));
        $this->assertNull($template->get2('website'));
    }

    public function testWorkAddedWhenNoPublisher(): void {
        // work= should still be added when there is no publisher
        $text = "{{cite web|title=Some Article|url=https://example.org/}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('work', 'Some Publication'));
        $this->assertSame('Some Publication', $template->get2('work'));
    }

    public function testWebsiteAddedWhenNoPublisher(): void {
        // website= should still be added when there is no publisher
        $text = "{{cite web|title=Some Article|url=https://example.org/}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('website', 'example.org'));
        $this->assertSame('example.org', $template->get2('website'));
    }

    public function testWorkAllowedWhenPublisherIsCommentOnly(): void {
        $text = "{{cite web|title=Some Article|publisher=# # # CITATION_BOT_PLACEHOLDER_COMMENT 0 # # #|url=https://example.org/}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('work', 'Some Publication'));
        $this->assertSame('Some Publication', $template->get2('work'));
    }

    public function testPublisherPreservedWhenWorkBlocked(): void {
        // publisher= must remain intact after work= is blocked; tidy must not drop it
        $text = "{{cite web|title=Some Article|publisher=Haldimand County|url=https://www.haldimandcounty.ca/}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('work', 'Haldimand County'));
        $this->assertNull($template->get2('work'));
        $this->assertSame('Haldimand County', $template->get2('publisher'));
    }

    public function testTidyVolumeVolPrefix(): void {
        $text = '{{cite journal|volume=Vol. 123}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('123', $template->get('volume'));
    }

    public function testTidyVolumeFullVolumePrefix(): void {
        $text = '{{cite journal|volume=Volume 45}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('45', $template->get('volume'));
    }

    public function testTidyPagesPpPrefix(): void {
        $text = '{{cite journal|pages=pp. 251–254}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('251–254', $template->get('pages'));
    }

    public function testTidyPagesPPrefix(): void {
        $text = '{{cite journal|pages=p. 42}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('42', $template->get('pages'));
    }

    public function testTidyOnlineFirstIssue(): void {
        $text = '{{cite journal|issue=Online First}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('issue'));
    }

    public function testTidyOnlinefirstNoSpace(): void {
        $text = '{{cite journal|volume=Onlinefirst}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('volume'));
    }

    public function testTidyPubMedWebsite(): void {
        $text = '{{cite journal|website=PubMed|pmid=12345}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('website'));
    }

    public function testTidyPMCWork(): void {
        $text = '{{cite journal|work=PMC|pmc=PMC12345}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('work'));
    }

    public function testTidyIssnNonBreakingHyphen(): void {
        $text = "{{cite journal|issn=1234\u{2011}5678}}";
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('1234-5678', $template->get('issn'));
    }

    public function testCookieAbsentTitle(): void {
        $text = '{{cite journal|doi=10.1234/example|title=cookieAbsent}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('title'));
    }

    public function testFixOnlineFirstPages(): void {
        $text = '{{cite journal|pages=Online First}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('pages'));
    }

    public function testFixNIHInWork(): void {
        $text = '{{cite journal|work=NIH|pmid=1}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('work'));
    }

    public function testFixNationalLibraryOfMedicineInWebsite(): void {
        $text = '{{cite journal|website=National Library of Medicine|pmid=1}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('website'));
    }

    public function testTidyPagesVolSuffix(): void {
        $text = '{{cite journal |volume=1 |pages=120–129 vol.1}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('120–129', $template->get2('pages'));
        $this->assertSame('1', $template->get2('volume'));
    }

    public function testTidyPagesVolSuffixCapitalized(): void {
        $text = '{{cite journal |volume=1 |pages=120–129 Vol. 1}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('120–129', $template->get2('pages'));
    }

    public function testTidyPagesVolumeSuffix(): void {
        $text = '{{cite journal |volume=45 |pages=22 Volume 45}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('22', $template->get2('pages'));
    }

    public function testTidyPagesVolSuffixWithComma(): void {
        $text = '{{cite journal |volume=1 |pages=120–129, vol. 1}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('120–129', $template->get2('pages'));
    }

    public function testTidyPagesVolSuffixNoPeriod(): void {
        $text = '{{cite journal |volume=1 |pages=120–129 Vol 1}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('120–129', $template->get2('pages'));
    }

    public function testTidyPagesVolSuffixUppercase(): void {
        $text = '{{cite journal |volume=1 |pages=120–129 VOL.1}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('120–129', $template->get2('pages'));
    }

    public function testTidyJournalPMC(): void {
        $text = '{{cite journal|journal=PMC|pmc=9772900}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('journal'));
    }

    public function testTidyJournalPubMed(): void {
        $text = '{{cite journal|journal=PubMed|pmid=12345}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('journal'));
    }

    public function testTidyJournalWikiLinkedNIH(): void {
        $text = '{{cite journal|journal=[[National Institutes of Health]]|pmid=12345}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('journal'));
    }

    public function testTidyJournalWikiLinkedNLM(): void {
        $text = '{{cite journal|journal=[[National Library of Medicine]]|pmid=12345}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('journal'));
    }

    public function testTidyJournalPubMedCentral(): void {
        $text = '{{cite journal|journal=PubMed Central|pmid=12345}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('journal'));
    }

    public function testTidyJournalPubmedDomainToWebsite(): void {
        $text = '{{cite journal|journal=Pubmed.ncbi.NLM.nih.gov|pmid=12345}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('journal'));
        $this->assertSame('Pubmed.ncbi.NLM.nih.gov', $template->get2('website'));
    }

    public function testTidyJournalNIH(): void {
        $text = '{{cite journal|journal=NIH|pmid=12345}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('journal'));
    }

    public function testTidyWorkWikiLinkedPubMed(): void {
        $text = '{{cite journal|work=[[PubMed]]|pmid=12345}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('work'));
    }

    public function testTidyWebsiteWikiLinkedPMC(): void {
        $text = '{{cite journal|website=[[PMC]]|pmc=PMC12345}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('website'));
    }

    /** Tests basic cite ssrn template parsing */
    public function testCiteSrrnBasic(): void {
        $text = '{{cite ssrn|ssrn=936346}}';
        $template = $this->make_citation($text);
        $this->assertSame('936346', $template->get2('ssrn'));
    }

    public function testDetectArticleNumberDigitDirect(): void {
        $text = "{{cite journal|doi=10.1016/j.gfs.2020.100393|pages=100393|journal=Test Journal}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('100393', $template->get2('article-number'));
        $this->assertNull($template->get2('pages'));
    }

    public function testDetectArticleNumberEightDigit(): void {
        $text = "{{cite journal|doi=10.1098/rsbl.2017.0301|pages=20170301|journal=Test Journal}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('20170301', $template->get2('article-number'));
        $this->assertNull($template->get2('pages'));
    }

    public function testDetectArticleNumberAlphaDirect(): void {
        $text = "{{cite journal|doi=10.1002/14651858.CD004052|pages=CD004052|journal=Test Journal}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('CD004052', $template->get2('article-number'));
        $this->assertNull($template->get2('pages'));
    }

    public function testDetectArticleNumberEPrefix(): void {
        $text = "{{cite journal|doi=10.1126/sciadv.adl0822|pages=eadl0822|journal=Test Journal}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('eadl0822', $template->get2('article-number'));
        $this->assertNull($template->get2('pages'));
    }

    public function testDetectArticleNumberCDPub(): void {
        $text = "{{cite journal|doi=10.1002/14651858.CD005216.pub2|pages=CD005216|journal=Test Journal}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('CD005216', $template->get2('article-number'));
        $this->assertNull($template->get2('pages'));
    }

    public function testDetectArticleNumberEPrefixSkipNonAlpha(): void {
        // Lua requires entire value to match e[alphanumeric]+ — dots should prevent match
        $text = "{{cite journal|doi=10.1126/sciadv.adl0822|pages=e.adl0822|journal=Test Journal}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertNull($template->get2('article-number'));
        $this->assertSame('e.adl0822', $template->get2('pages'));
    }

    public function testDetectArticleNumberSkipComma(): void {
        $text = "{{cite journal|doi=10.1016/j.gfs.2020.100393|pages=100,393|journal=Test Journal}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertNull($template->get2('article-number'));
        $this->assertSame('100,393', $template->get2('pages'));
    }

    public function testDetectArticleNumberSkipDash(): void {
        $text = "{{cite journal|doi=10.1016/j.gfs.2020.100393|pages=100393-100400|journal=Test Journal}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertNull($template->get2('article-number'));
        $this->assertSame('100393-100400', $template->get2('pages'));
    }

    public function testDetectArticleNumberSkipURL(): void {
        $text = "{{cite journal|doi=10.1016/j.gfs.2020.100393|pages=https://example.com|journal=Test Journal}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertNull($template->get2('article-number'));
    }

    public function testDetectArticleNumberSkipZootaxa(): void {
        // Both doi and page contain "zootaxa" — should skip (false positive)
        $text = "{{cite journal|doi=10.11646/zootaxa.53401.1.5|pages=zootaxa53401|journal=Test Journal}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertNull($template->get2('article-number'));
        $this->assertSame('zootaxa53401', $template->get2('pages'));
    }

    public function testDetectArticleNumberSkipUnderCiteJournalDoi101016JGfsRemovesArticleNumber(): void {
        $text = "{{cite journal|doi=10.1016/j.gfs.2020.9999|pages=9999|journal=Test Journal}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertNull($template->get2('article-number'));
        $this->assertSame('9999', $template->get2('pages'));
    }

    public function testDetectArticleNumberIUCN(): void {
        $text = "{{cite IUCN|page=e.123|title=Test Species|year=2020}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('e.123', $template->get2('article-number'));
        $this->assertNull($template->get2('page'));
    }

    public function testDetectArticleNumberDeleteIssue(): void {
        $text = "{{cite journal|doi=10.1016/j.gfs.2020.100393|pages=100393|issue=100393|journal=Test Journal}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('100393', $template->get2('article-number'));
        $this->assertNull($template->get2('pages'));
        $this->assertNull($template->get2('issue'));
    }

    public function testDetectArticleNumberSkipCiteBook(): void {
        $text = "{{cite book|doi=10.1016/j.gfs.2020.100393|pages=100393|title=Test Book}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertNull($template->get2('article-number'));
        $this->assertSame('100393', $template->get2('pages'));
    }

    public function testDetectArticleNumberSkipCitationWithoutJournal(): void {
        $text = "{{citation|doi=10.1016/j.gfs.2020.100393|pages=100393}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertNull($template->get2('article-number'));
        $this->assertSame('100393', $template->get2('pages'));
    }

    public function testDetectArticleNumberCitationWithJournal(): void {
        $text = "{{citation|doi=10.1016/j.gfs.2020.100393|pages=100393|journal=Test Journal}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('100393', $template->get2('article-number'));
        $this->assertNull($template->get2('pages'));
    }

    public function testDetectArticleNumberPageParam(): void {
        // Test using singular |page= (not |pages=) to exercise the has('page') branch
        $text = "{{cite journal|doi=10.1016/j.gfs.2020.100393|page=100393|journal=Test Journal}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('100393', $template->get2('article-number'));
        $this->assertNull($template->get2('page'));
    }

    public function testDetectArticleNumberCitationWithWork(): void {
        // Citation template with |work= instead of |journal= should also be eligible
        $text = "{{citation|doi=10.1016/j.gfs.2020.100393|pages=100393|work=Test Work}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('100393', $template->get2('article-number'));
        $this->assertNull($template->get2('pages'));
    }

    public function testArticleNumberReplacesEquivalentAtNote(): void {
        // at=Note 13 vs article-number=N13 (doi 10.37236/1854) should not duplicate
        $text = "{{cite journal|doi=10.37236/1854|at=Note 13|title=Test}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('article-number', 'N13'));
        $this->assertSame('N13', $template->get2('article-number'));
        $this->assertNull($template->get2('at'));
    }

    public function testArticleNumberKeepsComplexAt(): void {
        // Complex at= with extra locator detail must be preserved
        $text = "{{cite journal|doi=10.37236/1854|at=pp.425-439, see Table 2|title=Test}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('article-number', 'N13'));
        $this->assertSame('N13', $template->get2('article-number'));
        $this->assertSame('pp.425-439, see Table 2', $template->get2('at'));
    }

    public function testArticleNumberReplacesLowercaseAtNote(): void {
        $text = "{{cite journal|doi=10.37236/1854|at=note 13|title=Test}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('article-number', 'n13'));
        $this->assertSame('n13', $template->get2('article-number'));
        $this->assertNull($template->get2('at'));
    }

    public function testArticleNumberReplacesAtPaper(): void {
        $text = "{{cite journal|doi=10.0000/test|at=Paper 10|title=Test}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('article-number', 'P10'));
        $this->assertSame('P10', $template->get2('article-number'));
        $this->assertNull($template->get2('at'));
    }

    public function testArticleNumberKeepsMismatchedNotePaperPrefix(): void {
        // Note must not match P-prefix and Paper must not match N-prefix
        $text = "{{cite journal|doi=10.0000/test|at=Note 10|title=Test}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('article-number', 'P10'));
        $this->assertSame('P10', $template->get2('article-number'));
        $this->assertSame('Note 10', $template->get2('at'));
        $text = "{{cite journal|doi=10.0000/test|at=Paper 13|title=Test}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('article-number', 'N13'));
        $this->assertSame('N13', $template->get2('article-number'));
        $this->assertSame('Paper 13', $template->get2('at'));
    }

    public function testArticleNumberKeepsWordOnlyAtNote(): void {
        $text = "{{cite journal|doi=10.0000/test|at=Note on methodology|title=Test}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('article-number', 'N13'));
        $this->assertSame('N13', $template->get2('article-number'));
        $this->assertSame('Note on methodology', $template->get2('at'));
    }

    public function testArticleNumberKeepsAtNoteWithTrailingInfo(): void {
        $text = "{{cite journal|doi=10.37236/1854|at=Note 13, pages 5-10|title=Test}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('article-number', 'N13'));
        $this->assertSame('N13', $template->get2('article-number'));
        $this->assertSame('Note 13, pages 5-10', $template->get2('at'));
    }

    public function testWorkSeriesBecomesSeriesNotTitle(): void {
        // Erxleben-style: title = paper, work = a book series.
        // On cite book conversion the series must land in series=, not title=.
        $text = '{{cite web |title=Introducing Wikidata to the Linked Data Web |work=Lecture Notes in Computer Science |date=2014}}';
        $expanded = $this->make_citation($text);
        $expanded->change_name_to('cite book');
        $this->assertNull($expanded->get2('work'));
        $this->assertSame('Lecture Notes in Computer Science', $expanded->get2('series'));
        $this->assertNotSame('Lecture Notes in Computer Science', $expanded->get2('title'));
        $this->assertNotNull($expanded->get2('title'));
    }

    public function testWorkSeriesKeepsTitle(): void {
        // Najman-style: title = book title, work = a book series.
        // The title must stay in title= and the series in series=.
        $text = '{{cite web |title=Modern approaches to discrete curvature |work=Lecture notes in mathematics |date=2017}}';
        $expanded = $this->make_citation($text);
        $expanded->change_name_to('cite book');
        $this->assertNull($expanded->get2('work'));
        $this->assertSame('Lecture notes in mathematics', $expanded->get2('series'));
        $this->assertSame('Modern approaches to discrete curvature', $expanded->get2('title'));
    }

    public function testForgetUrlRemovesCoupledParams(): void {
        $text = '{{cite web |url=https://example.com |access-date=2024-01-01 |url-access=subscription |archive-url=https://web.archive.org/web/20240101000000/https://example.com |archive-date=2024-01-01 |format=PDF}}';
        $template = $this->make_citation($text);
        $template->forget('url');
        $this->assertNull($template->get2('url'));
        $this->assertNull($template->get2('access-date'));
        $this->assertNull($template->get2('url-access'));
        $this->assertNull($template->get2('archive-url'));
        $this->assertNull($template->get2('archive-date'));
        $this->assertNull($template->get2('format'));
    }

    public function testForgetUrlPreservesArchiveMetadataWhenAnEntryUrlRemains(): void {
        $entry_url = 'https://example.com/entry';
        $archive_url = 'https://web.archive.org/web/20240101000000/https://example.com/entry';
        foreach (['entry-url', 'entryurl'] as $alias) {
            $template = $this->make_citation(
                '{{cite encyclopedia|url=https://example.com|' . $alias . '=' . $entry_url .
                '|access-date=2024-01-01|archive-url=' . $archive_url . '|archive-date=2024-01-01}}'
            );
            $template->forget('url');
            $this->assertNull($template->get2('url'));
            $this->assertSame($entry_url, $template->get2($alias));
            $this->assertSame('2024-01-01', $template->get2('access-date'));
            $this->assertSame($archive_url, $template->get2('archive-url'));
            $this->assertSame('2024-01-01', $template->get2('archive-date'));
        }
    }

    public function testPubmedDeduplicationPreservesTheArchivedUrl(): void {
        $url = 'https://pubmed.ncbi.nlm.nih.gov/1941451/';
        $archive = 'https://web.archive.org/web/20241013000000/' . $url;
        foreach (['archive-url', 'archiveurl'] as $alias) {
            $template = $this->prepare_citation('{{cite book|title=Book|chapter=Chapter|' .
                'chapter-url=https://example.test/chapter|pmid=1941451|url=' . $url .
                '|' . $alias . '=' . $archive . '|archive-date=2024-10-13|url-status=dead}}');
            $this->assertSame($url, $template->get2('url'));
            $this->assertSame('https://example.test/chapter', $template->get2('chapter-url'));
            $this->assertSame($archive, $template->get2($alias));
            $this->assertSame('2024-10-13', $template->get2('archive-date'));
            $this->assertSame('dead', $template->get2('url-status'));
        }

        $unarchived = $this->prepare_citation('{{cite journal|title=Article|pmid=1941451|url=' . $url . '}}');
        $this->assertNull($unarchived->get2('url'));
    }

    public function testLegacyPubmedDeduplicationPreservesArchiveWithoutAnotherUrl(): void {
        $url = 'https://www.ncbi.nlm.nih.gov/pubmed/?term=1941451';
        $archive = 'https://web.archive.org/web/20241013000000/' . $url;
        $template = $this->prepare_citation('{{cite journal|title=Article|pmid=1941451|url=' . $url .
            '|archive-url=' . $archive . '|archive-date=2024-10-13|url-status=dead}}');

        $this->assertSame($url, $template->get2('url'));
        $this->assertSame($archive, $template->get2('archive-url'));
        $this->assertSame('2024-10-13', $template->get2('archive-date'));
        $this->assertSame('dead', $template->get2('url-status'));
    }

    public function testBad1093UrlFallbackRequiresPublisher(): void {
        $text = '{{cite web |url=https://example.com |doi=10.1093/BADDDDDDDD/BADDDDDDD/junl |via=hose |title=Harness title}}';
        $template = $this->make_citation($text);
        $template->forget('url');
        $this->assertNull($template->get2('url'));
        $this->assertNull($template->get2('via'));
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('cite web', $template->wikiname());
        $this->assertSame('hose', $template->get2('work'));
    }

    public function testForgetUrlUsesExplicitJournalWhenDoiIsUnreliable(): void {
        $text = '{{cite web |url=https://example.com |journal=Harness Journal |doi=10.1093/BADDDDDDDD/BADDDDDDD/junl |title=Harness title}}';
        $template = $this->make_citation($text);
        $template->forget('url');
        $this->assertNull($template->get2('url'));
        $this->assertSame('cite journal', $template->wikiname());
        $this->assertSame('Harness Journal', $template->get2('journal'));
    }

    public function testTidyRemovesOrphanedUrlAccess(): void {
        // A citation that arrives with url= already gone but url-access= left behind
        // (e.g. a human TNT'd the url) must be cleaned up, not left with the CS1
        // "|url-access= requires |url=" error.
        $text = '{{cite journal |title=T |journal=J |date=2020 |url-access=subscription}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('url-access'));
    }

    public function testFinalTidyDoesNotMakePublisherLessCiteDocument(): void {
        // final_tidy() must not convert to cite document without a publisher
        // (CS1 "Cite document requires |publisher=").
        $text = '{{cite journal |title=Harness title |doi=10.1093/BADDDDDDDD/BADDDDDDD/junl}}';
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('cite journal', $template->wikiname());
    }

    public function testFinalTidyMakesCiteDocumentWhenPublisherPresent(): void {
        // With a publisher present the cite document conversion is valid.
        $text = '{{cite journal |title=Harness title |doi=10.1093/BADDDDDDDD/BADDDDDDD/junl |publisher=Harness Press}}';
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('cite document', $template->wikiname());
    }

    public function testForgetUrlIgnoresPlaceholderChapterWhenDoiIsUnreliable(): void {
        // A comment-only chapter= is not URL-independent evidence: with an
        // unreliable bad-10.1093 DOI the citation must stay cite web.
        $text = '{{cite web |url=https://example.com |chapter=<!-- --> |doi=10.1093/BADDDDDDDD/BADDDDDDD/junl |title=Harness title}}';
        $template = $this->make_citation($text);
        $template->forget('url');
        $this->assertSame('cite web', $template->wikiname());
    }

    public function testForgetUrlIgnoresCommentOnlyJournalWhenDoiIsUnreliable(): void {
        // A comment-only journal= is not evidence either.
        $text = '{{cite web |url=https://example.com |journal=<!-- --> |doi=10.1093/BADDDDDDDD/BADDDDDDD/junl |title=Harness title}}';
        $template = $this->make_citation($text);
        $template->forget('url');
        $this->assertSame('cite web', $template->wikiname());
    }

    public function testTidyRemovesOrphanedTransChapter(): void {
        // A citation that arrives with trans-chapter= but no chapter= carries
        // the CS1 "|trans-chapter= requires |chapter=" error; tidy must drop
        // the orphan instead of leaving it in place.
        $text = '{{cite journal |title=T |journal=J |date=2020 |trans-chapter=Y}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('trans-chapter'));
    }

    public function testLatePublisherConvertsStrandedWebToDocument(): void {
        // A url-less cite web stranded by the publisher gate must convert
        // once a publisher arrives late (CS1 "Cite document requires
        // |publisher=" is then satisfiable).  No work= here: add_if_new
        // refuses publishers while work is set (established behavior).
        $text = '{{cite web |title=Harness title}}';
        $template = $this->make_citation($text);
        $this->assertSame('cite web', $template->wikiname());
        $template->add_if_new('publisher', 'Harness Press');
        $this->assertSame('Harness Press', $template->get2('publisher'));
        $this->assertSame('cite document', $template->wikiname());
    }

    public function testPublisherTidyRoutesJournalWebToJournal(): void {
        // A url-less cite web that carries journal evidence must become cite
        // journal (not cite document) when its publisher is tidied.
        $text = '{{cite web |title=Harness title |journal=Harness Journal |publisher=Harness Press}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('cite journal', $template->wikiname());
        // Param order must not matter: publisher tidied first must give the
        // same answer.
        $text = '{{cite web |publisher=Harness Press |title=Harness title |journal=Harness Journal}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('cite journal', $template->wikiname());
        // Same priority check for the other evidence families.
        $text = '{{cite web |publisher=Harness Press |title=Harness title |newspaper=Harness News}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('cite news', $template->wikiname());
        $text = '{{cite web |publisher=Harness Press |title=Harness title |arxiv=2401.99999}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('cite arxiv', $template->wikiname());
    }

    public function testPublisherDoesNotConvertWebWithUrl(): void {
        // A cite web that still has its url must never become cite document
        // just because a publisher was added.
        $text = '{{cite web |url=https://example.com |title=Harness title |work=Hose}}';
        $template = $this->make_citation($text);
        $template->add_if_new('publisher', 'Harness Press');
        $this->assertSame('cite web', $template->wikiname());
    }

    public function testTidyRemovesOrphanedTransEntry(): void {
        // trans-entry= without entry= is the same CS1 error family.
        $text = '{{cite journal |title=T |journal=J |date=2020 |trans-entry=Y}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('trans-entry'));
    }

    public function testTidyRemovesOrphanedTransContribution(): void {
        // trans-contribution= without contribution= is the same CS1 error family.
        $text = '{{cite book |title=T |publisher=P |date=2020 |trans-contribution=Y}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('trans-contribution'));
    }

    public function testPmcBeforeEmbargoKeepsBoth(): void {
        // Documents the add order the PubMed path must use: pmc first, then
        // the embargo date (the reverse order loses the date to the orphan
        // drop inside add()).
        $text = '{{Cite journal}}';
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('pmc', 'PMC1234567', 'entrez'));
        $this->assertTrue($template->add_if_new('pmc-embargo-date', 'November 15, 2090', 'entrez'));
        $this->assertSame('1234567', $template->get2('pmc')); // Normalized PMC1234567 to digits
        $this->assertSame('November 15, 2090', $template->get2('pmc-embargo-date'));
        // Reverse order loses the date to the orphan drop inside add().
        $reversed = $this->make_citation('{{Cite journal}}');
        $this->assertTrue($reversed->add_if_new('pmc-embargo-date', 'November 15, 2090', 'entrez'));
        $this->assertNull($reversed->get2('pmc-embargo-date'));
        $this->assertTrue($reversed->add_if_new('pmc', 'PMC1234567', 'entrez'));
        $this->assertNull($reversed->get2('pmc-embargo-date')); // Gone: nothing re-adds it
    }

    public function testTidyRemovesOrphanedPmcEmbargoDate(): void {
        // A future pmc-embargo-date= without pmc= carries the CS1
        // "|pmc-embargo-date= requires |pmc=" error; tidy must drop the
        // orphan instead of leaving it in place.
        $text = '{{cite journal |title=T |journal=J |date=2020 |pmc-embargo-date=2035-06-01}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('pmc-embargo-date'));
    }

    public function testTidyKeepsPmcEmbargoDateWhenPmcPresent(): void {
        // A pmc-embargo-date= whose base pmc= is present must be kept.
        $text = '{{cite journal |title=T |journal=J |date=2020 |pmc=PMC1234567 |pmc-embargo-date=2035-06-01}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('2035-06-01', $template->get2('pmc-embargo-date'));
    }

    public function testTidyKeepsTransChapterWhenBasePresent(): void {
        // A trans-chapter= whose base chapter= is present must be kept.
        $text = '{{cite book |title=T |chapter=C |trans-chapter=Y |publisher=P |date=2020}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('Y', $template->get2('trans-chapter'));
    }

    public function testTidyRemovesOrphanedArchiveDate(): void {
        // An archive-date= without archive-url= carries the CS1
        // "|archive-date= requires |archive-url=" error; tidy must drop the
        // orphan instead of leaving it in place.
        $text = '{{cite web |url=https://example.com |title=T |archive-date=2020-01-01}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('archive-date'));
    }

    public function testTidyKeepsArchiveDateWhenArchiveUrlPresent(): void {
        // An archive-date= whose base archive-url= is present must be kept.
        $text = '{{cite web |url=https://example.com |title=T |archive-url=https://web.archive.org/web/20200101000000/https://example.com |archive-date=2020-01-01}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('2020-01-01', $template->get2('archive-date'));
    }

    public function testNewsRefusesChapterAdd(): void {
        // cite news ignores |chapter= and has no downstream repair path, so
        // the bot must not add one (guard, not repair).
        $text = '{{cite news |title=T |newspaper=N |date=2020}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('chapter', 'C'));
        $this->assertNull($template->get2('chapter'));
        $this->assertSame('cite news', $template->wikiname());
    }

    public function testMagazineRefusesChapterAdd(): void {
        // Same guard for cite magazine.
        $text = '{{cite magazine |title=T |magazine=M |date=2020}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('chapter', 'C'));
        $this->assertNull($template->get2('chapter'));
    }

    public function testJournalStillAcceptsChapterAdd(): void {
        // cite journal has a downstream repair path (rename/convert), so the
        // add must keep working there.
        $text = '{{cite journal |title=T |journal=J |date=2020}}';
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('chapter', 'C'));
        $this->assertSame('C', $template->get2('chapter'));
    }

    public function testTidyKeepsAccessWhenAliasBasePresent(): void {
        // The base url param may use its non-hyphenated alias (contributionurl),
        // so an access param must not be dropped when that alias is present.
        $text = '{{cite book |title=T |contributionurl=https://example.com/c |contribution-url-access=subscription}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('subscription', $template->get2('contribution-url-access'));
    }

    public function testTidyKeepsAccessWithUppercaseUrlBase(): void {
        // The base url param may be written in uppercase (URL), which must still
        // keep url-access.
        $text = '{{cite web |URL=https://example.com |url-access=subscription |title=T}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('subscription', $template->get2('url-access'));
    }

    public function testWorkSeriesDoesNotClobberExistingSeries(): void {
        // If series= is already set to a different value, routing work into
        // series= must not destroy the user-provided series.
        $text = '{{cite web |title=Some paper |work=Lecture Notes in Computer Science |series=Special Series Name |date=2014}}';
        $expanded = $this->make_citation($text);
        $expanded->change_name_to('cite book');
        $this->assertSame('Special Series Name', $expanded->get2('series'));
    }

    public function testWebsiteBecomesViaOnForcedBookConversion(): void {
        $text = '{{cite web |title=Some book |website=Google Books}}';
        $expanded = $this->make_citation($text);
        $expanded->change_name_to('cite book');
        $this->assertSame('cite book', $expanded->wikiname());
        $this->assertNull($expanded->get2('website'));
        $this->assertSame('Google Books', $expanded->get2('via'));
        $this->assertSame('Some book', $expanded->get2('title'));
    }

    public function testWebsiteViaConflictBlocksForcedBookConversion(): void {
        $text = '{{cite web |title=Some book |website=Google Books |via=HathiTrust}}';
        $expanded = $this->make_citation($text);
        $expanded->change_name_to('cite book');
        $this->assertSame('cite web', $expanded->wikiname());
        $this->assertSame('Google Books', $expanded->get2('website'));
        $this->assertSame('HathiTrust', $expanded->get2('via'));
    }

    public function testEquivalentWebsiteAndWorkDroppedOnForcedBookConversion(): void {
        $text = '{{cite web |title=Some chapter |work=Some book |website=Some book |pages=1–2}}';
        $expanded = $this->make_citation($text);
        $expanded->change_name_to('cite book');
        $this->assertSame('cite book', $expanded->wikiname());
        $this->assertNull($expanded->get2('website'));
        $this->assertNull($expanded->get2('via'));
        $this->assertNull($expanded->get2('work'));
        $this->assertSame('Some book', $expanded->get2('title'));
        $this->assertSame('Some chapter', $expanded->get2('chapter'));
    }

    public function testIsbnAdditionDoesNotConvertWebWithWebsite(): void {
        $text = '{{cite web |url=https://example.com/chapter |title=Some chapter |website=Google Books}}';
        $expanded = $this->make_citation($text);
        // A stray ISBN on this cite web would trigger "periodical has ISBN".
        $this->assertFalse($expanded->add_if_new('isbn', '978-615-5211-93-5'));
        $this->assertSame('cite web', $expanded->wikiname());
        $this->assertSame('Google Books', $expanded->get2('website'));
        $this->assertNull($expanded->get2('chapter'));
        $this->assertNull($expanded->get2('isbn'));
    }

    public function testIsbnAdditionDoesNotConvertWebWithJournal(): void {
        $text = '{{cite web |url=https://example.com/article |title=Some article |journal=Some Journal}}';
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('isbn', '978-615-5211-93-5'));
        $this->assertSame('cite web', $expanded->wikiname());
        $this->assertSame('Some Journal', $expanded->get2('journal'));
        $this->assertNull($expanded->get2('isbn'));
    }

    public function testIsbnAdditionDoesNotConvertWebWithIssue(): void {
        $text = '{{cite web |url=https://example.com/article |title=Some article |issue=4}}';
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('isbn', '978-615-5211-93-5'));
        $this->assertSame('cite web', $expanded->wikiname());
        $this->assertSame('4', $expanded->get2('issue'));
        $this->assertNull($expanded->get2('isbn'));
    }

    public function testIsbnAdditionRefusedForReportedAmbiguousWebCitation(): void {
        // Reported case: ISBN added to a cite web with website=Guide books.
        $text = '{{cite web |title=Iterative solution of nonlinear equations in several variables |url=https://dl.acm.org/doi/abs/10.5555/335947 |website=Guide books}}';
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('isbn', '978-0-89871-461-6'));
        $this->assertSame('cite web', $expanded->wikiname());
        $this->assertNull($expanded->get2('isbn'));
        $this->assertSame('Guide books', $expanded->get2('website'));
    }

    public function testIsbnAdditionStillConvertsUnambiguousWebCitation(): void {
        $text = '{{cite web |title=Some book}}';
        $expanded = $this->make_citation($text);
        $expanded->add_if_new('isbn', '978-615-5211-93-5');
        $this->assertSame('cite book', $expanded->wikiname());
        $this->assertSame('Some book', $expanded->get2('title'));
    }

    public function testIsbnAdditionStillConvertsRecognizedBookSeriesWork(): void {
        $text = '{{cite web |title=Some paper |work=Lecture Notes in Computer Science}}';
        $expanded = $this->make_citation($text);
        $expanded->add_if_new('isbn', '978-615-5211-93-5');
        $this->assertSame('cite book', $expanded->wikiname());
        $this->assertNull($expanded->get2('work'));
        $this->assertSame('Lecture Notes in Computer Science', $expanded->get2('series'));
        $this->assertSame('Some paper', $expanded->get2('title'));
    }

    public function testIsbnAdditionConvertsTrustedGoogleBooksWebCitation(): void {
        // A Google Books volume page is the book itself: website= becomes via=.
        $text = '{{cite web |url=https://books.google.com/books?id=SjpSkzjIzfsC |title=Some book |website=Google Books}}';
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('isbn', '978-0-393-30700-9'));
        $this->assertSame('cite book', $expanded->wikiname());
        $this->assertSame('978-0-393-30700-9', $expanded->get2('isbn'));
        $this->assertSame('Google Books', $expanded->get2('via'));
        $this->assertNull($expanded->get2('website'));
    }

    public function testIsbnAdditionConvertsTrustedScienceDirectWebCitation(): void {
        $text = '{{cite web |url=https://www.sciencedirect.com/book/9780123456789 |title=Some book |website=ScienceDirect}}';
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('isbn', '978-0-306-40615-7'));
        $this->assertSame('cite book', $expanded->wikiname());
        $this->assertSame('978-0-306-40615-7', $expanded->get2('isbn'));
        $this->assertSame('ScienceDirect', $expanded->get2('via'));
        $this->assertNull($expanded->get2('website'));
    }

    public function testIsbnAdditionRefusedForTrustedBookUrlWithConflictingVia(): void {
        // change_name_to() would decline this conversion, stranding the ISBN.
        $text = '{{cite web |url=https://books.google.com/books?id=SjpSkzjIzfsC |title=Some book |website=Google Books |via=HathiTrust}}';
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('isbn', '978-0-393-30700-9'));
        $this->assertSame('cite web', $expanded->wikiname());
        $this->assertNull($expanded->get2('isbn'));
    }

    public function testIsbnAdditionRefusedForTrustedBookUrlWithJournal(): void {
        $text = '{{cite web |url=https://books.google.com/books?id=SjpSkzjIzfsC |title=Some book |website=Google Books |journal=Some Journal}}';
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('isbn', '978-0-393-30700-9'));
        $this->assertSame('cite web', $expanded->wikiname());
        $this->assertNull($expanded->get2('isbn'));
    }

    public function testIsbnAdditionRefusedForTrustedBookUrlWithIssue(): void {
        $text = '{{cite web |url=https://books.google.com/books?id=SjpSkzjIzfsC |title=Some book |website=Google Books |issue=4}}';
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('isbn', '978-0-393-30700-9'));
        $this->assertSame('cite web', $expanded->wikiname());
        $this->assertNull($expanded->get2('isbn'));
    }

    public function testTrustedBookSourceUrlBoundaries(): void {
        $positive = [
            'https://books.google.com/books?id=SjpSkzjIzfsC',
            'https://books.google.co.uk/books?id=SjpSkzjIzfsC&redir_esc=y',
            'https://www.google.com/books/edition/Wonderful_Life/SjpSkzjIzfsC',
            'https://books.google.com?id=SjpSkzjIzfsC',
            'https://www.sciencedirect.com/book/9780123456789',
        ];
        foreach ($positive as $url) {
            $expanded = $this->make_citation('{{cite web |url=' . $url . ' |title=Some book |website=Example}}');
            $this->assertTrue($expanded->can_auto_convert_web_to_cite_book(), $url);
        }
        $negative = [
            'https://books.google.com/books?vid=ISBN9780123456789',
            'https://books.google.com/books/content?id=SjpSkzjIzfsC',
            'https://books.google.com/books/about/Wonderful_Life.html',
            'https://www.sciencedirect.com/science/article/pii/1234567890',
            'https://google.com.evil.example/books/edition/Title/ID',
            'https://books.google.com.evil.example/books?id=SjpSkzjIzfsC',
        ];
        foreach ($negative as $url) {
            $expanded = $this->make_citation('{{cite web |url=' . $url . ' |title=Some book |website=Example}}');
            $this->assertFalse($expanded->can_auto_convert_web_to_cite_book(), $url);
        }
    }

    public function testIsbnAdditionRefusedForTrustedBookUrlWithGenericWorkAlias(): void {
        // Audible is in ARE_MANY_THINGS: change_name_to() would decline.
        $text = '{{cite web |url=https://books.google.com/books?id=SjpSkzjIzfsC |title=Some book |website=Audible}}';
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('isbn', '978-0-393-30700-9'));
        $this->assertSame('cite web', $expanded->wikiname());
        $this->assertNull($expanded->get2('isbn'));
    }

    public function testIsbnAdditionRefusedWhenBadDoiWouldBlockConversion(): void {
        // A bad 10.1093 DOI makes change_name_to() decline.
        $text = '{{cite web |url=https://example.com |title=Some book |doi=10.1093/gmo/bad}}';
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('isbn', '978-0-393-30700-9'));
        $this->assertSame('cite web', $expanded->wikiname());
        $this->assertNull($expanded->get2('isbn'));
    }

    public function testIsbnAdditionRefusedWhenResearchGateDoiWouldBlockConversion(): void {
        $text = '{{cite web |url=https://example.com |title=Some book |doi=10.13140/RG.2.2.12345}}';
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('isbn', '978-0-393-30700-9'));
        $this->assertSame('cite web', $expanded->wikiname());
        $this->assertNull($expanded->get2('isbn'));
    }

    public function testChapterAdditionAllowedWhenFinalTidyWillConvert(): void {
        // final_tidy() converts title+chapter directly, despite the bad DOI.
        $text = '{{cite web |url=https://example.com |title=Some book |doi=10.1093/gmo/bad}}';
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('chapter', 'Actual Chapter'));
        $expanded->final_tidy();
        $this->assertSame('cite book', $expanded->wikiname());
        $this->assertSame('Actual Chapter', $expanded->get2('chapter'));
        $this->assertSame('Some book', $expanded->get2('title'));
    }

    public function testChapterAdditionAllowedWhenGenericWorkAliasBlocksConversion(): void {
        // Trusted GB URL + website=Audible: final_tidy() still converts.
        $text = '{{cite web |url=https://books.google.com/books?id=SjpSkzjIzfsC |title=Some book |website=Audible}}';
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('chapter', 'Actual Chapter'));
        $expanded->final_tidy();
        $this->assertSame('cite book', $expanded->wikiname());
        $this->assertSame('Actual Chapter', $expanded->get2('chapter'));
    }

    public function testChapterAdditionDoesNotCreateAmbiguousBookCitation(): void {
        $text = '{{cite web |url=https://example.com/chapter |title=Landing page |website=Actual Book Title}}';
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('chapter', 'Actual Chapter'));
        $this->assertSame('cite web', $expanded->wikiname());
        $this->assertNull($expanded->get2('chapter'));
        $this->assertSame('Actual Book Title', $expanded->get2('website'));
    }

    public function testOxfordIsbnFinalTidyDoesNotConvertAmbiguousWebCitation(): void {
        $text = '{{cite web |url=https://example.com/chapter |title=Some chapter |website=Google Books |isbn=978-0-19-959254-8}}';
        $expanded = $this->make_citation($text);
        $expanded->final_tidy();
        $this->assertSame('cite web', $expanded->wikiname());
        $this->assertSame('Google Books', $expanded->get2('website'));
    }

    public function testFinalTidyWebsiteBecomesViaOnChapteredWebCitation(): void {
        // A human-written chapter= on a cite web with a delivery-site website=:
        // final_tidy() converts directly to cite book (bypassing change_name_to),
        // and website= must be preserved as via= rather than left where CS1
        // would report "|website= ignored". Staying cite web is not an option,
        // since chapter= is itself unsupported there.
        $text = '{{cite web |title=Some book |chapter=Actual Chapter |website=Google Books |url=https://example.com}}';
        $expanded = $this->make_citation($text);
        $expanded->final_tidy();
        $this->assertSame('cite book', $expanded->wikiname());
        $this->assertNull($expanded->get2('website'));
        $this->assertSame('Google Books', $expanded->get2('via'));
        $this->assertSame('Actual Chapter', $expanded->get2('chapter'));
    }

    public function testIsbnAdditionAllowedWhenChapterWillConvertWebToBook(): void {
        // final_tidy() converts title+chapter, so the ISBN can be held.
        $text = '{{cite web |url=https://example.com |title=Some book |chapter=Actual Chapter |website=Google Books}}';
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('isbn', '978-615-5211-93-5'));
        $expanded->final_tidy();
        $this->assertSame('cite book', $expanded->wikiname());
        $this->assertSame('978-615-5211-93-5', $expanded->get2('isbn'));
        $this->assertSame('Google Books', $expanded->get2('via'));
    }

    public function testIsbnAdditionRefusedWhenChapterRepeatsTitle(): void {
        // tidy_parameter('chapter') drops a chapter equal to the title.
        $text = '{{cite web |url=https://example.com |title=Some book |chapter=Some book |website=Google Books}}';
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('isbn', '978-615-5211-93-5'));
        $expanded->final_tidy();
        $this->assertSame('cite web', $expanded->wikiname());
        $this->assertNull($expanded->get2('isbn'));
    }

    public function testIsbnAdditionStillAllowedOnCiteJournalThatConvertsToBook(): void {
        // Scope boundary: only cite web is gated; this still converts.
        $text = '{{cite journal |title=Some book}}';
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('isbn', '978-615-5211-93-5'));
        $this->assertSame('cite book', $expanded->wikiname());
        $this->assertSame('978-615-5211-93-5', $expanded->get2('isbn'));
    }

    public function testAsinAdditionRefusedOnAmbiguousWebCitation(): void {
        // All-numeric asin= is a CS1 error; the ISBN form cannot be held here.
        $text = '{{cite web |url=https://example.com |title=Some book |website=Amazon}}';
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('asin', '0306406152'));
        $this->assertSame('cite web', $expanded->wikiname());
        $this->assertNull($expanded->get2('isbn'));
        $this->assertNull($expanded->get2('asin'));
    }

    public function testDeclinedAmazonConversionKeepsUrl(): void {
        // A cite web with both website= and a conflicting via= declines the
        // book conversion; the Amazon URL must then remain in place, since
        // cite web requires a url=.
        $text = '{{cite web |title=Some book |website=Amazon |via=Goodreads |url=https://www.amazon.com/dp/1234567890}}';
        $expanded = $this->make_citation($text);
        $expanded->get_identifiers_from_url();
        $this->assertSame('cite web', $expanded->wikiname());
        $this->assertNotNull($expanded->get2('url'));
        $this->assertNull($expanded->get2('asin'));
        $this->assertNull($expanded->get2('isbn'));
        $this->assertSame('Amazon', $expanded->get2('website'));
        $this->assertSame('Goodreads', $expanded->get2('via'));
    }

    public function testTidyRemovesOrphanedAsinTld(): void {
        $text = '{{cite web |url=https://example.com |title=T |asin-tld=us}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('asin-tld'));
    }

    public function testTidyRemovesInvalidAsinTld(): void {
        $text = '{{cite web |url=https://example.com |title=T |asin=6301234561 |asin-tld=zz}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('6301234561', $template->get2('asin'));
        $this->assertNull($template->get2('asin-tld'));
    }

    public function testTidyKeepsAndLowercasesValidAsinTld(): void {
        $text = '{{cite web |url=https://example.com |title=T |asin=6301234561 |asin-tld=CO.UK}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('6301234561', $template->get2('asin'));
        $this->assertSame('co.uk', $template->get2('asin-tld'));
    }

    public function testForgetAsinAlsoRemovesAsinTld(): void {
        // When a numeric asin converts to isbn (or asin is dropped as malformed),
        // asin-tld must also be removed regardless of parameter order.
        $text = '{{cite book |title=T |asin=0306406152 |asin-tld=us}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('0306406152', $template->get2('isbn'));
        $this->assertNull($template->get2('asin'));
        $this->assertNull($template->get2('asin-tld'));

        $reversed = $this->make_citation('{{cite web |url=https://example.com |title=T |asin-tld=us |asin=12345}}');
        $reversed->tidy();
        $this->assertNull($reversed->get2('asin'));
        $this->assertNull($reversed->get2('asin-tld'));
    }

    public function testAddIfNewAsinTldGatedOnAsinAndValidity(): void {
        $no_asin = $this->make_citation('{{cite web |url=https://example.com |title=T}}');
        $this->assertFalse($no_asin->add_if_new('asin-tld', 'us'));
        $this->assertNull($no_asin->get2('asin-tld'));

        $with_asin = $this->make_citation('{{cite web |url=https://example.com |title=T |asin=6301234561}}');
        $this->assertFalse($with_asin->add_if_new('asin-tld', 'zz'));
        $this->assertNull($with_asin->get2('asin-tld'));
        $this->assertTrue($with_asin->add_if_new('asin-tld', 'DE'));
        $this->assertSame('de', $with_asin->get2('asin-tld'));
        $this->assertFalse($with_asin->add_if_new('asin-tld', 'fr'));
        $this->assertSame('de', $with_asin->get2('asin-tld'));
    }
}
