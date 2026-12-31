<?php
declare(strict_types=1);

/*
 * Tests for Template.php
 */

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class TemplatePart4Test extends testBaseClass {

    public function testCommentOnlyPostscriptIsRemoved(): void {
        $text = '{{cite web|postscript = <!-- A comment only --> }}';
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('postscript'));
    }

    public function testPostscriptWithCommentAndTemplateIsRemoved(): void {
        $text = '{{cite web|postscript = <!-- A comment only --> {{Some Template}} }}';
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('postscript'));
    }

    public function testSurroundingQuotesAreRemovedFromIssue(): void {
        $text = '{{citation|issue="Something Special"}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('issue');
        $this->assertSame('Something Special', $template->get2('issue'));
    }

    public function testAsciiWhitespaceIsTrimmedFromIssue(): void {
        $text = "{{citation|issue=Dog \t\n\r\0\x0B }}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('issue');
        $this->assertSame('Dog', $template->get2('issue'));
    }

    public function testTrailingHtmlNonbreakingSpaceIsTrimmedFromIssue(): void {
        $text = "{{citation|issue=Dog &nbsp;}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('issue');
        $this->assertSame('Dog', $template->get2('issue'));
    }

    public function testLeadingHtmlNonbreakingSpaceIsTrimmedFromIssue(): void {
        $text = '{{citation|issue=&nbsp; Dog }}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('issue');
        $this->assertSame('Dog', $template->get2('issue'));
    }

    public function testAgencyIsMovedIntoPublisher(): void {
        $text = "{{citation|agency=California Department of Public Health|publisher=California Tobacco Control Program}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('agency');
        $this->assertSame('California Department of Public Health', $template->get2('publisher'));
        $this->assertNull($template->get2('agency'));
    }

    public function testInvalidArxivDoesNotChangeCitationType(): void {
        $text = "{{cite web|arxiv=xxxxxxxxxxxx}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('arxiv');
        $this->assertSame('cite web', $template->wikiname());
    }

    public function testDuplicateAuthorIsMarked(): void {
        $text = "{{cite web|author=X|authors=Y}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('author');
        $this->assertSame('X', $template->get2('DUPLICATE_authors'));
    }

    public function testLinkedAuthorNameIsPreserved(): void {
        $text = "{{cite web|author1=[[Hoser|Yoser]]}}";     // No longer do this, COINS now fixed
        $template = $this->make_citation($text);
        $template->tidy_parameter('author1');
        $this->assertSame('[[Hoser|Yoser]]', $template->get2('author1'));
        $this->assertNull($template->get2('author1-link'));
    }

    public function testInvalidBibcodeDoesNotChangeCitationType(): void {
        $text = "{{cite web|bibcode=abookthisis}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('bibcode');
        $this->assertSame('cite web', $template->wikiname());
    }

    public function testChapterMatchingTitleIsRemoved(): void {
        $text = "{{cite web|title=XXX|chapter=XXX}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('chapter');
        $this->assertNull($template->get2('chapter'));
    }

    public function testTidy9TransChapter(): void {
        $text = "{{cite book|title=XXX|chapter=XXX|trans-chapter=YYY}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('chapter');
        $this->assertSame('XXX', $template->get2('chapter')); // chapter must not be removed when trans-chapter exists
    }

    public function testUnreliableScienceDoiIsRemoved(): void {
        $text = "{{cite web|doi=10.1267/science.040579197}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi'));
    }

    public function testUnreliableArchaeologyDoiIsRemoved(): void {
        $text = "{{cite web|doi=10.5284/1000184}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi'));
    }

    public function testTestPrefixDoiIsRemovedWithoutAddingUrl(): void {
        $text = "{{cite web|doi=10.5555/TEST_DATA}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi'));
        $this->assertNull($template->get2('url'));
    }

    public function testAcceptedManuscriptFormatIsRemoved(): void {
        $text = "{{cite web|format=Accepted manuscript}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('format');
        $this->assertNull($template->get2('format'));
    }

    public function testSubmittedManuscriptFormatIsRemoved(): void {
        $text = "{{cite web|format=Submitted manuscript}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('format');
        $this->assertNull($template->get2('format'));
    }

    public function testFullTextFormatIsRemoved(): void {
        $text = "{{cite web|format=Full text}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('format');
        $this->assertNull($template->get2('format'));
    }

    public function testAcceptedManuscriptChapterFormatIsRemoved(): void {
        $text = "{{cite web|chapter-format=Accepted manuscript}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('chapter-format');
        $this->assertNull($template->get2('chapter-format'));
    }

    public function testSubmittedManuscriptChapterFormatIsRemoved(): void {
        $text = "{{cite web|chapter-format=Submitted manuscript}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('chapter-format');
        $this->assertNull($template->get2('chapter-format'));
    }

    public function testFullTextChapterFormatIsRemoved(): void {
        $text = "{{cite web|chapter-format=Full text}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('chapter-format');
        $this->assertNull($template->get2('chapter-format'));
    }

    public function testRedundantPdfFormatIsRemovedForPdfUrls(): void {
        $text = "{{cite web|chapter-format=portable document format|chapter-url=http://www.x.com/stuff.pdf}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('chapter-format');
        $this->assertNull($template->get2('chapter-format'));
        $text = "{{cite web|format=portable document format|url=http://www.x.com/stuff.pdf}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('format');
        $this->assertNull($template->get2('format'));
    }

    public function testPdfChapterFormatIsRemovedForChapterurlAlias(): void {
        $text = "{{cite web|chapter-format=portable document format|chapterurl=http://www.x.com/stuff.pdf}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('chapter-format');
        $this->assertNull($template->get2('chapter-format'));
    }

    public function testPdfChapterFormatIsRemovedWithoutChapterUrl(): void {
        $text = "{{cite web|chapter-format=portable document format}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('chapter-format');
        $this->assertNull($template->get2('chapter-format'));
    }

    public function testTrailingCommaIsRemovedFromPeriodical(): void {
        $text = "{{cite web|periodical=X,}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('periodical');
        $this->assertSame('X', $template->get2('periodical'));
    }

    public function testMagazineIsMovedToJournalInJournalCitation(): void {
        $text = "{{cite journal|magazine=Xyz}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('magazine');
        $this->assertSame('Xyz', $template->get2('journal'));
    }

    public function testEmptyOtherDayAndMonthParametersAreRemoved(): void {
        $text = "{{cite journal|others=|day=|month=}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('others');
        $template->tidy_parameter('day');
        $template->tidy_parameter('month');
        $this->assertSame('{{cite journal}}', $template->parsed_text());
    }

    public function testDuplicateArchiveDateAliasIsRemoved(): void {
        $text = "{{cite journal|archivedate=X|archive-date=X}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('archivedate');
        $this->assertNull($template->get2('archivedate'));
    }

    public function testPublisherMatchingNewspaperIsRemoved(): void {
        $text = "{{cite journal|newspaper=X|publisher=X}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
    }

    public function testProQuestPublisherBecomesVia(): void {
        $text = "{{cite journal|publisher=Proquest|thesisurl=proquest}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('ProQuest', $template->get2('via'));
    }

    public function testGoogleMapsPublisherIsNormalized(): void {
        $text = "{{cite journal|url=stuff.maps.google.stuff|publisher=something from google land}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('Google Maps', $template->get2('publisher'));
    }

    public function testPublisherMatchingJournalIsRemoved(): void {
        $text = "{{cite journal|journal=X|publisher=X}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
    }

    public function testDistinctJournalIsPreservedWhenBookSeriesExists(): void {
        $text = "{{cite journal|series=Methods of Molecular Biology|journal=biomaas}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('series');
        $this->assertSame('cite journal', $template->wikiname());
        $this->assertSame('biomaas', $template->get2('journal'));
        $this->assertSame('Methods of Molecular Biology', $template->get2('series'));
    }

    public function testMatchingJournalAndBookSeriesConvertsToBook(): void {
        $text = "{{cite journal|series=Methods of Molecular Biology|journal=Methods of Molecular Biology}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('series');
        $this->assertSame('cite book', $template->wikiname());
        $this->assertNull($template->get2('journal'));
    }

    public function testPdfSuffixIsRemovedFromTitle(): void {
        $text = "{{cite journal|title=A title (PDF)|pmc=1234}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('title');
        $this->assertSame('A title', $template->get2('title'));
    }

    public function testWebArchiveSaveUrlIsRemoved(): void {
        $text = "{{cite journal|archive-url=http://web.archive.org/web/save/some_website}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('archive-url');
        $this->assertNull($template->get2('archive-url'));
    }

    public function testArchiveUrlMatchingUrlIsRemoved(): void {
        $text = "{{cite journal|archive-url=XYZ|url=XYZ}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('archive-url');
        $this->assertNull($template->get2('archive-url'));
    }

    public function testBookSeriesPeriodicalIsMovedIntoSeries(): void {
        $text = "{{cite journal|series=|periodical=Methods of Molecular Biology}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('periodical');
        $this->assertSame('cite book', $template->wikiname());
        $this->assertSame('Methods of Molecular Biology', $template->get2('series'));
    }

    public function testBookSeriesDuplicatedInPeriodicalIsDeduplicated(): void {
        $text = "{{cite journal|series=Methods of Molecular Biology|periodical=Methods of Molecular Biology}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('periodical');
        $this->assertSame('cite book', $template->wikiname());
        $this->assertSame('Methods of Molecular Biology', $template->get2('series'));
        $this->assertNull($template->get2('periodical'));
    }

    public function testResearchGateArchiveUrlAndPdfTitleAreCleaned(): void {
        $text = "{{cite journal|archiveurl=http://researchgate.net/publication/1234_feasdfafdsfsd|title=(PDF) abc}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('archiveurl');
        $this->assertSame('https://www.researchgate.net/publication/1234', $template->get2('archiveurl'));
        $this->assertSame('abc', $template->get2('title'));
    }

    public function testAslibProceedingsCapitalizationPreservesLinkTarget(): void {
        foreach ([
            'Aslib Proceedings' => 'ASLIB Proceedings',
            '[[Aslib Proceedings]]' => '[[Aslib Proceedings|ASLIB Proceedings]]',
            '[[ASLIB Proceedings]]' => '[[ASLIB Proceedings]]',
            '[[ASLIB#Publications|Aslib Proceedings]]' => '[[ASLIB#Publications|ASLIB Proceedings]]',
            '[[ASLIB Proceedings|Proceedings]]' => '[[ASLIB Proceedings|Proceedings]]',
        ] as $original => $expected) {
            foreach (['journal', 'periodical'] as $field) {
                $template = $this->make_citation('{{cite journal|title=Example article|' . $field . '=' . $original . '}}');
                $template->tidy_parameter($field);
                $this->assertSame($expected, $template->get($field));
                $template->tidy_parameter($field);
                $this->assertSame($expected, $template->get($field));
            }
        }
    }

    public function testAcademiaArchiveUrlIsCanonicalized(): void {
        $text = "{{cite journal|archiveurl=http://academia.edu/documents/1234_feasdfafdsfsd}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('archiveurl');
        $this->assertSame('https://www.academia.edu/1234', $template->get2('archiveurl'));
    }

    public function testZenodoArchiveFileIsPreserved(): void {
        $url = 'https://zenodo.org/record/1234/files/Supplement%20A.pdf?download=1#page=2';
        $text = '{{cite journal|archiveurl=' . $url . '}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('archiveurl');
        $this->assertSame($url, $template->get2('archiveurl'));
    }

    public function testGoogleSearchTrackingIsRemovedFromArchiveUrl(): void {
        $text = "{{cite journal|archiveurl=https://www.google.com/search?q=%22institute+for+sustainable+weight+loss%22&btnG=Search&oq=%22institute+for+sustainable+weight+loss%22&aqs=chrome..69i57j69i59.14823j0j7&sourceid=chrome&ie=UTF-8&oe=Bogus&rct=ABC}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('archiveurl');
        $this->assertSame('https://www.google.com/search?q=%22institute+for+sustainable+weight+loss%22&oe=Bogus&rct=ABC', $template->get2('archiveurl'));
    }

    public function testScienceDirectViaIsRemovedFromArchiveUrl(): void {
        $text = "{{cite journal|archiveurl=https://sciencedirect.com/stuff_stuff?via=more_stuff}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('archiveurl');
        $this->assertSame('https://sciencedirect.com/stuff_stuff', $template->get2('archiveurl'));
    }

    public function testBloombergUtmIsRemovedFromArchiveUrl(): void {
        $text = "{{cite journal|archiveurl=https://bloomberg.com/stuff_stuff?utm_=more_stuff}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('archiveurl');
        $this->assertSame('https://bloomberg.com/stuff_stuff', $template->get2('archiveurl'));
    }

    public function testResearchGateUrlAndPdfTitleAreCleaned(): void {
        $text = "{{cite journal|url=http://researchgate.net/publication/1234_feasdfafdsfsd|title=(PDF) abc}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.researchgate.net/publication/1234', $template->get2('url'));
        $this->assertSame('abc', $template->get2('title'));
    }

    public function testAcademiaUrlIsCanonicalized(): void {
        $text = "{{cite journal|url=http://academia.edu/documents/1234_feasdfafdsfsd}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.academia.edu/1234', $template->get2('url'));
    }

    public function testZenodoFileAndItsArchiveSurviveDoiCleanup(): void {
        foreach ([
            'https://zenodo.org/record/1234/files/supplement.csv?download=1',
            'https://zenodo.org/records/1234/files/supplement.csv#section',
            'https://zenodo.org/records/1234#files',
            'https://zenodo.org/records/1234/#files',
            'https://zenodo.org/records/1234/?download=1',
            'https://zenodo.org/record/1234/?download=1',
            'https://zenodo.org/record/1234?download=1',
        ] as $url) {
            $archive = 'https://web.archive.org/web/20240101000000/' . $url;
            $template = $this->make_citation('{{cite journal|title=Example|journal=Example Journal|volume=3|year=2020' .
                '|doi=10.5281/zenodo.1234|doi-access=free|url-status=dead|url=' . $url .
                '|archive-url=' . $archive . '|archive-date=2024-01-01}}');
            $templates = [$template];
            drop_urls_that_match_dois($templates);
            $this->assertSame($url, $template->get2('url'));
            $this->assertSame($archive, $template->get2('archive-url'));
            $this->assertSame('2024-01-01', $template->get2('archive-date'));
        }
    }

    public function testZenodoFileAndFragmentArePreserved(): void {
        foreach (['record/1234/files/Supplement.pdf', 'records/1234/files/Supplement.pdf', 'record/1234#files'] as $path) {
            $url = 'https://zenodo.org/' . $path;
            $template = $this->make_citation('{{cite journal|url=' . $url . '}}');
            $template->tidy_parameter('url');
            $this->assertSame($url, $template->get2('url'));
        }
    }

    public function testGoogleSearchTrackingIsRemovedFromUrl(): void {
        $text = "{{cite journal|url=https://www.google.com/search?q=%22institute+for+sustainable+weight+loss%22&oq=%22institute+for+sustainable+weight+loss%22&aqs=chrome..69i57j69i59.14823j0j7&sourceid=chrome&ie=UTF-8&btnG=YUP&cshid=X}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.google.com/search?q=%22institute+for+sustainable+weight+loss%22&btnG=YUP&cshid=X', $template->get2('url'));
    }

    public function testScienceDirectViaIsRemovedFromUrl(): void {
        $text = "{{cite journal|url=https://sciencedirect.com/stuff_stuff?via=more_stuff}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://sciencedirect.com/stuff_stuff', $template->get2('url'));
    }

    public function testBloombergUtmIsRemovedFromUrl(): void {
        $text = "{{cite journal|url=https://bloomberg.com/stuff_stuff?utm_=more_stuff}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://bloomberg.com/stuff_stuff', $template->get2('url'));
    }

    public function testSilverchairWatermarkUrlIsRemovedWithoutArchive(): void {
        $text = "{{cite journal|url=https://watermark.silverchair.com/rubbish}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertNull($template->get2('url'));
    }

    public function testSilverchairWatermarkUrlIsKeptWithArchive(): void {
        $text = "{{cite journal|url=https://watermark.silverchair.com/rubbish|archiveurl=has_one}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://watermark.silverchair.com/rubbish', $template->get2('url'));
    }

    public function testSilverchairWatermarkArchiveUrlIsRemoved(): void {
        $text = "{{cite journal|archiveurl=https://watermark.silverchair.com/rubbish}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('archiveurl');
        $this->assertNull($template->get2('archiveurl'));
    }

    public function testAcademiaS3UrlIsRemoved(): void {
        $text = "{{cite journal|url=https://s3.amazonaws.com/academia.edu/stuff}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertNull($template->get2('url'));
    }

    public function testAcademiaS3ArchiveUrlIsRemoved(): void {
        $text = "{{cite journal|archiveurl=https://s3.amazonaws.com/academia.edu/stuff}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('archiveurl');
        $this->assertNull($template->get2('archiveurl'));
    }

    public function testIeeeProxyHostIsRemoved(): void {
        $text = "{{cite journal|url=https://ieeexplore.ieee.org.proxy/document/1234}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://ieeexplore.ieee.org/document/1234', $template->get2('url'));
    }

    public function testIeeeProxiedPdfKeepsItsDestination(): void {
        $url = 'https://ieeexplore.ieee.org.proxy/iel5/232/32/123456.pdf?yup';
        $template = $this->make_citation('{{cite journal|url=' . $url . '}}');
        $template->get_identifiers_from_url();
        $this->assertSame($url, $template->get2('url'));
    }

    public function testOxfordHandbooksProxyUrlRemovesLibraryVia(): void {
        $text = "{{cite journal|url=https://www.oxfordhandbooks.com.proxy/view/1234|via=Library}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.oxfordhandbooks.com/view/1234', $template->get2('url'));
        $this->assertNull($template->get2('via'));
    }

    public function testTheAgeNewsUrlIsPreserved(): void { // Do not drop AU
        $text = "{{cite news|title=Misogynist rants from Young Libs|url=http://www.theage.com.au/victoria/misogynist-rants-from-young-libs-20140809-3dfhw.html|accessdate=10 August 2014|newspaper=[[The Age]]|date=10 August 2014|agency=[[Fairfax Media]]}}";
        $template = $this->process_citation($text);
        $this->assertSame('http://www.theage.com.au/victoria/misogynist-rants-from-young-libs-20140809-3dfhw.html', $template->get2('url'));
    }

    public function testOxfordArtProxyUrlPreservesVia(): void {
        $text = "{{cite journal|url=https://www.oxfordartonline.com.proxy/view/1234|via=me}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.oxfordartonline.com/view/1234', $template->get2('url'));
        $this->assertSame('me', $template->get2('via'));
    }

    public function testScienceDirectProxyHostIsRemoved(): void {
        $text = "{{cite journal|url=https://sciencedirect.com.proxy/stuff_stuff|via=the via}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.sciencedirect.com/stuff_stuff', $template->get2('url'));
    }

    public function testUniversityProxyHostIsRemoved(): void {
        $text = "{{cite journal|url=https://www.random.com.mutex.gmu/stuff_stuff|via=the via}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.random.com/stuff_stuff', $template->get2('url'));
        $this->assertNull($template->get2('via'));
    }

    public function testHyphenatedUniversityProxyHostIsRemoved(): void {
        $text = "{{cite journal|url=https://www-random-com.mutex.gmu/stuff_stuff|via=the via}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.random.com/stuff_stuff', $template->get2('url'));
        $this->assertNull($template->get2('via'));
    }

    public function testPercentEncodedGaleGoUrlIsUnwrapped(): void {
        $text = "{{cite journal|url=http://proxy/url=https://go.galegroup.com%2fpsSTUFF}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://go.galegroup.com/psSTUFF', $template->get2('url'));
    }

    public function testGaleGoUrlIsUnwrapped(): void {
        $text = "{{cite journal|url=http://proxy/url=https://go.galegroup.com/STUFF}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://go.galegroup.com/STUFF', $template->get2('url'));
    }

    public function testPercentEncodedGaleLinkUrlIsUnwrapped(): void {
        $text = "{{cite journal|url=http://proxy/url=https://link.galegroup.com%2fpsSTUFF}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://link.galegroup.com/psSTUFF', $template->get2('url'));
    }

    public function testGaleLinkUrlIsUnwrapped(): void {
        $text = "{{cite journal|url=http://proxy/url=https://link.galegroup.com/STUFF}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://link.galegroup.com/STUFF', $template->get2('url'));
    }

    public function testGaleGoParametersArePreserved(): void {
        $text = "{{cite journal|url=https://go.galegroup.com/STUFF&u=UNIV&date=1234}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://go.galegroup.com/STUFF&u=UNIV&date=1234', $template->get2('url'));
    }

    public function testGaleLinkParametersArePreserved(): void {
        $text = "{{cite journal|url=https://link.galegroup.com/STUFF&u=UNIV&date=1234}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://link.galegroup.com/STUFF&u=UNIV&date=1234', $template->get2('url'));
    }

    public function testProQuestDocviewUrlIsCanonicalized(): void {
        $text = "{{cite journal|url=https://search.proquest.com/STUFF/docview/1234/STUFF}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.proquest.com/docview/1234', $template->get2('url'));
    }

    public function testProQuestLoginRedirectIsCanonicalized(): void {
        $text = "{{cite journal|url=http://host.com/login?url=https://search-proquest-com-stuff/STUFF/docview/1234/34123/342}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.proquest.com/docview/1234', $template->get2('url'));
    }

    public function testProQuestAlphanumericDocviewIdIsPreserved(): void {
        $text = "{{cite journal|url=https://search.proquest.com/docview/1234abc}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.proquest.com/docview/1234abc', $template->get2('url'));
    }

    public function testProQuestOpenviewUrlIsCanonicalized(): void {
        $text = "{{cite journal|url=https://search.proquest.com/openview/1234abc}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.proquest.com/openview/1234abc', $template->get2('url'));
    }

    public function testProQuestDocviewTrackingSuffixIsRemoved(): void {
        $text = "{{cite journal|url=https://search.proquest.com/docview/1234abc/se-32413232}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.proquest.com/docview/1234abc', $template->get2('url'));
    }

    public function testProQuestInstitutionalProxyUrlIsCanonicalized(): void {
        $text = "{{cite journal|url=https://0-search-proquest-com.schoo.org/STUFF/docview/1234/2314/3214}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.proquest.com/docview/1234', $template->get2('url'));
    }

    public function testProQuestInstitutionalProxyRemovesVia(): void {
        $text = "{{cite journal|url=https://0-search-proquest-com.scoolaid.net/STUFF/docview/1234/2314/3214|via=library proquest}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.proquest.com/docview/1234', $template->get2('url'));
        $this->assertNull($template->get2('via'));
    }

    public function testProQuestLoginRedirectRemovesVia(): void {
        $text = "{{cite journal|url= http://host.com/login/?url=https://0-search-proquest-com.scoolaid.net/STUFF/docview/1234/2314/3214|via=dude}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.proquest.com/docview/1234', $template->get2('url'));
        $this->assertNull($template->get2('via'));
    }

    public function testAlternateProQuestLoginRedirectRemovesVia(): void {
        $text = "{{cite journal|url= http://host.com/login/?url=https://0-search-proquest.scoolaid.net/STUFF/docview/1234/2314/3214|via=dude}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.proquest.com/docview/1234', $template->get2('url'));
        $this->assertNull($template->get2('via'));
    }

    public function testProQuestDissertationUrlIsCanonicalized(): void {
        $text = "{{cite journal|url=https://search.proquest.com/dissertations/docview/1234}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.proquest.com/dissertations/docview/1234', $template->get2('url'));
    }

    public function testProQuestFulltextSuffixIsRemoved(): void {
        $text = "{{cite journal|url=https://search.proquest.com/docview/1234/fulltext}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.proquest.com/docview/1234', $template->get2('url'));
    }

    public function testProQuestAccountParameterIsRemoved(): void {
        $text = "{{cite journal|url=https://search.proquest.com/docview/1234?account=XXXXX}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.proquest.com/docview/1234', $template->get2('url'));
    }

    public function testPmcPrefixIsRemovedFromPmcIdentifier(): void {
        $text = "{{cite journal|pmc = pMC12341234}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('pmc');
        $this->assertSame('12341234', $template->get2('pmc'));
    }

    public function testFalseQuotesParameterIsRemoved(): void {
        $text = "{{cite journal|quotes=false}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('quotes');
        $this->assertNull($template->get2('quotes'));
    }

    public function testSingleLetterQuotesParameterIsRemoved(): void {
        $text = "{{cite journal|quotes=Y}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('quotes');
        $this->assertNull($template->get2('quotes'));
    }

    public function testMeaningfulQuotesParameterIsPreserved(): void {
        $text = "{{cite journal|quotes=Hello There}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('quotes');
        $this->assertSame('Hello There', $template->get2('quotes'));
    }

    public function testWebsiteDomainInJournalIsMovedToWebsite(): void {
        $text = "{{cite web|journal=www.cnn.com}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('journal');
        $this->assertSame(str_replace('journal', 'website', $text), $template->parsed_text());
    }

    public function testTidyChecksJournalCnnComWeb(): void {
        $text = "{{cite web|journal=cnn.com}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('journal');
        $this->assertSame(str_replace('journal', 'website', $text), $template->parsed_text());
    }

    public function testTidyChecksJournalWeb(): void {
        $text = "{{cite web|journal=www.x}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('journal');
        $this->assertSame(str_replace('journal', 'website', $text), $template->parsed_text());
    }

    public function testTidyChecksJournalThewebOrgWeb(): void {
        $text = "{{cite web|journal=theweb.org}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('journal');
        $this->assertSame(str_replace('journal', 'website', $text), $template->parsed_text());
    }

    public function testTidyChecksJournalThewebNetWeb(): void {
        $text = "{{cite web|journal=theweb.net}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('journal');
        $this->assertSame(str_replace('journal', 'website', $text), $template->parsed_text());
    }

    public function testTidyRemovesWebsiteJournalTheWebNet(): void {
        $text = "{{cite web|journal=the web.net}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('journal');
        $this->assertNull($template->get2('website'));
    }

    public function testTidyRemovesJournalJournalOpenidTransactionInProgresIsbn1234Chapter(): void {
        $text = "{{cite web|journal=openid transaction in progress|isbn=1234|chapter=X|title=Y}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertNull($template->get2('journal'));
    }

    public function testTidyChecksPublisherGoogleIncUrlDevelopersGoogleComPublisherTheGoogleHiveMind(): void {
        $text = "{{cite web|url=developers.google.com|publisher=the google hive mind}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('Google Inc.', $template->get2('publisher'));
    }

    public function testTidyChecksPublisherGoogleIncUrlSupportGoogleComPublisherTheGoogleHiveMind(): void {
        $text = "{{cite web|url=support.google.com|publisher=the Google hive mind}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('Google Inc.', $template->get2('publisher'));
    }

    public function testPagesLabelAndRangeAreNormalized(): void {
        $text = "{{cite journal |pages=Pages: 1-2 }}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('pages');
        $this->assertSame('1–2', $template->get2('pages'));
    }

    public function testPagePrefixAndRangeAreNormalized(): void {
        $text = "{{cite journal |pages=p. 1-2 }}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('pages');
        $this->assertSame('1–2', $template->get2('pages'));
    }

    public function testTidyRemovesWebsiteWebsiteArXiv(): void {
        $text = "{{cite arxiv|website=arXiv}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('website');
        $this->assertNull($template->get2('website'));
    }

    public function testTidyChecksUrlRocksbackpagesComLibraryArticlUrlWwwRocksbackpagesComWikipeViaWikiStuff(): void {
        $text = "{{cite web|url=https://www-rocksbackpages-com.wikipedialibrary.idm.oclc.org/Library/Article/camel-over-the-moon |via = wiki stuff }}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.rocksbackpages.com/Library/Article/camel-over-the-moon', $template->get2('url'));
        $this->assertNull($template->get2('via'));
    }

    public function testTidyChecksUrlRocksbackpagesComLibraryArticlUrlRocksbackpagesComWikipediaViaMyDog(): void {
        $text = "{{cite web|url=https://rocksbackpages-com.wikipedialibrary.idm.oclc.org/Library/Article/camel-over-the-moon |via=My Dog}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://rocksbackpages.com/Library/Article/camel-over-the-moon', $template->get2('url'));
        $this->assertSame('My Dog', $template->get2('via'));
    }

    public function testTidyChecksUrlSearchEbscohostComUrlButteIdmOclcOrgLoginQurlHt(): void {
        $text = "{{cite web|url=https://butte.idm.oclc.org/login?qurl=http://search.ebscohost.com/X}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('http://search.ebscohost.com/X', $template->get2('url'));
    }

    public function testTidyChecksUrlSearchEbscohostComUrlButteIdmOclcOrgLoginUrlHtt(): void {
        $text = "{{cite web|url=https://butte.idm.oclc.org/login?url=http://search.ebscohost.com/X}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('http://search.ebscohost.com/X', $template->get2('url'));
    }

    public function testTidyChecksUrlGoGalegroupComUrlGoGalegroupComCcclibraryId(): void {
        $text = "{{cite web|url=https://go.galegroup.com.ccclibrary.idm.oclc.org/X}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://go.galegroup.com/X', $template->get2('url'));
    }

    public function testTidyChecksUrlSearchEbscohostComUrlButteIdmOclcOrgLoginUrlHttCiteWebUrlHttpsButteIdmOclc(): void {
        $text = "{{cite web|url=https://butte.idm.oclc.org/login?url=http://search.ebscohost.com%2fX}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('http://search.ebscohost.com/X', $template->get2('url'));
    }

    public function testTidyChecksUrlUrlLoginLibproxyUnionEduLogin(): void {
        $text = "{{cite web|url=https://login.libproxy.union.edu/login?qurl=https://go.gale.com%2fps%2fretrieve.do%3ftabID%3dT002%26resultListType%3dRESULT_LIST%26searchResultsType%3dSingleTab%26searchType%3dBasicSearchForm%26currentPosition%3d1%26docId%3dGALE%257CA493733315%26docType%3dArticle%26sort%3dRelevance%26contentSegment%3dZGPP-MOD1%26prodId%3dITOF%26contentSet%3dGALE%257CA493733315%26searchId%3dR2%26userGroupName%3dnysl_ca_unionc%26inPS%3dtrue}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://go.gale.com/ps/retrieve.do?tabID=T002&resultListType=RESULT_LIST&searchResultsType=SingleTab&searchType=BasicSearchForm&currentPosition=1&docId=GALE%7CA493733315&docType=Article&sort=Relevance&contentSegment=ZGPP-MOD1&prodId=ITOF&contentSet=GALE%7CA493733315&searchId=R2&userGroupName=nysl_ca_unionc&inPS=true', $template->get2('url'));
    }

    public function testTidyChecksUrlUrlLoginLibproxyUnionEduLoginFirstVariant(): void {
        $text = "{{cite web|url=https://login.libproxy.union.edu/login?url=https://go.gale.com/ps/retrieve.do?tabID=T002&resultListType=RESULT_LIST&searchResultsType=SingleTab&searchType=BasicSearchForm&currentPosition=1&docId=GALE%7CA493733315&docType=Article&sort=Relevance&contentSegment=ZGPP-MOD1&prodId=ITOF&contentSet=GALE%7CA493733315&searchId=R2&userGroupName=nysl_ca_unionc&inPS=true}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame("https://go.gale.com/ps/retrieve.do?tabID=T002&resultListType=RESULT_LIST&searchResultsType=SingleTab&searchType=BasicSearchForm&currentPosition=1&docId=GALE%7CA493733315&docType=Article&sort=Relevance&contentSegment=ZGPP-MOD1&prodId=ITOF&contentSet=GALE%7CA493733315&searchId=R2&userGroupName=nysl_ca_unionc&inPS=true", $template->get2('url'));
    }

    public function testTidyChecksUrlUrlLoginLibproxyUnionEduLoginSecondVariant(): void {
        $text = "{{cite web|url=https://login.libproxy.union.edu/login?url=https%3A%2F%2Fgo.gale.com/ps/retrieve.do?tabID=T002&resultListType=RESULT_LIST&searchResultsType=SingleTab&searchType=BasicSearchForm&currentPosition=1&docId=GALE%7CA493733315&docType=Article&sort=Relevance&contentSegment=ZGPP-MOD1&prodId=ITOF&contentSet=GALE%7CA493733315&searchId=R2&userGroupName=nysl_ca_unionc&inPS=true}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame("https://go.gale.com/ps/retrieve.do?tabID=T002&resultListType=RESULT_LIST&searchResultsType=SingleTab&searchType=BasicSearchForm&currentPosition=1&docId=GALE%7CA493733315&docType=Article&sort=Relevance&contentSegment=ZGPP-MOD1&prodId=ITOF&contentSet=GALE%7CA493733315&searchId=R2&userGroupName=nysl_ca_unionc&inPS=true", $template->get2('url'));
    }

    public function testNumericAsinIsConvertedToIsbn(): void {
        $text = "{{cite web|asin=0671748750}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('asin');
        $this->assertSame("0671748750", $template->get2('isbn'));
        $this->assertNull($template->get2('asin'));
    }

    public function testInvalidIsbnLikeAsinRemainsAsin(): void {
        $text = "{{cite web|asin=6371748750}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('asin');
        $this->assertSame("6371748750", $template->get2('asin'));
        $this->assertNull($template->get2('isbn'));
    }

    public function testTidyChecksUrlHaaretzCoIlGallery201006UrlWwwHaaretzCoIlWikipedialibViaWikiStuff(): void {
        $text = "{{cite web|url=https://www-haaretz-co-il.wikipedialibrary.idm.oclc.org/gallery/2010-06-28/ty-article/0000017f-f85f-d47e-a37f-f97fac920000 |via = wiki stuff }}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.haaretz.co.il/gallery/2010-06-28/ty-article/0000017f-f85f-d47e-a37f-f97fac920000', $template->get2('url'));
        $this->assertNull($template->get2('via'));
    }

    public function testIncompleteAcceptsUrlPermaArchivesOrgPqd1234IsbnXxxxTitleXxxIssue(): void {
        $text = "{{cite book|url=http://perma-archives.org/pqd1234|isbn=Xxxx|title=xxx|issue=a|volume=x}}"; // Non-date website
        $template = $this->make_citation($text);
        $this->assertTrue($template->profoundly_incomplete());
        $this->assertTrue($template->profoundly_incomplete('http://perma-archives.org/pqd1234'));
    }

    public function testIncompleteAcceptsUrlPerfectlyAcceptableWebsiteIsbnXxxxIssueHhVolumeRrfff(): void {
        $text = "{{cite book|url=http://a_perfectly_acceptable_website/pqd1234|isbn=Xxxx|issue=hh|volume=rrfff|title=xxx}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->profoundly_incomplete());
        $this->assertTrue($template->profoundly_incomplete('http://a_perfectly_acceptable_website/pqd1234'));
        $this->assertTrue($template->profoundly_incomplete('http://perma-archives.org/pqd1234'));
    }

    public function testIncompleteAcceptsUrlPermaArchivesOrgPqd1234IsbnXxxxTitleXxxIssueCiteBookUrlHttpPermaArchives(): void {
        $text = "{{cite book|url=http://perma-archives.org/pqd1234|isbn=Xxxx|title=xxx|issue=a|volume=x|author1=Yes}}"; // Non-date website
        $template = $this->make_citation($text);
        $this->assertTrue($template->profoundly_incomplete());
        $this->assertFalse($template->profoundly_incomplete('http://perma-archives.org/pqd1234'));
    }

    public function testIncompleteAcceptsUrlFoxnewsComWebsiteFoxTitleXxxIssue(): void {
        $text = "{{cite web|url=http://foxnews.com/x|website=Fox|title=xxx|issue=a|year=2000}}"; // Non-journal website
        $template = $this->make_citation($text);
        $this->assertTrue($template->profoundly_incomplete());
        $this->assertFalse($template->profoundly_incomplete('http://foxnews.com/x'));
    }

    public function testIncompleteAcceptsUrlFoxnewsComTitleXxxIssueYear2000(): void {
        $text = "{{cite web|url=http://foxnews.com/x|contribution=Fox|title=xxx|issue=a|year=2000}}"; // Non-journal website
        $template = $this->make_citation($text);
        $this->assertTrue($template->profoundly_incomplete());
        $this->assertFalse($template->profoundly_incomplete('http://foxnews.com/x'));
    }

    public function testIncompleteAcceptsUrlFoxnewsComTitleXxxIssueYear2000CiteWebUrlHttpFoxnewsComEncy(): void {
        $text = "{{cite web|url=http://foxnews.com/x|encyclopedia=Fox|title=xxx|issue=a|year=2000}}"; // Non-journal website
        $template = $this->make_citation($text);
        $this->assertTrue($template->profoundly_incomplete());
        $this->assertFalse($template->profoundly_incomplete('http://foxnews.com/x'));
    }

    public function testIncompleteNgaGovernor(): void {
        $text = "{{cite web|url=https://www.nga.org/governor/william-calhoun-mcdonald/|website=National Governors Association|title=William Calhoun McDonald}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->profoundly_incomplete('https://www.nga.org/governor/william-calhoun-mcdonald/'));
    }

    public function testAddEditorAcceptsEditorLast1Phil(): void {
        $text = "{{cite journal}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('editor-last1', 'Phil'));
        $this->assertSame('Phil', $template->get2('editor-last1'));
    }

    public function testEditorLastCannotBeAddedWhenUnnumberedEditorLastExists(): void {
        $text = "{{cite journal|editor-last=Junk}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('editor-last1', 'Phil'));
    }

    public function testAddEditorAcceptsEditor1Phil(): void {
        $text = "{{cite journal}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('editor1', 'Phil'));
        $this->assertSame('Phil', $template->get2('editor1'));
    }

    public function testNumberedEditorCannotBeAddedWhenEditorLastExists(): void {
        $text = "{{cite journal|editor-last=Junk}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('editor1', 'Phil'));
    }

    public function testFirstAuthorInitialsAreNormalizedWhenAdded(): void {
        $text = "{{cite journal}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('first1', 'X M'));
        $this->assertSame('X. M.', $template->get2('first1'));
    }

    public function testSecondAuthorInitialsAreNormalizedWhenAdded(): void {
        $text = "{{cite journal}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('first2', 'X M'));
        $this->assertSame('X. M.', $template->get2('first2'));
    }

    public function testDisplayEd(): void {
        $text = "{{cite journal}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('display-editors', '3'));
        $this->assertSame('3', $template->get2('display-editors'));
    }

    public function testArchiveDateAcceptsArchiveDateJanuary202010ArchiveUrlWebArchiveOrgWeb201001(): void {
        // archive-url= present so the added date is no orphan.
        $text = "{{cite journal|archive-url=https://web.archive.org/web/20100101000000/https://example.com}}";
        $template = $this->make_citation($text);
        Template::$date_style = DateStyle::DATES_MDY;
        $this->assertTrue($template->add_if_new('archive-date', '20 JAN 2010'));
        $this->assertSame('January 20, 2010', $template->get2('archive-date'));
    }

    public function testArchiveDateAcceptsArchiveDate20January2010ArchiveUrlWebArchiveOrgWeb201001(): void {
        // archive-url= present so the added date is no orphan.
        $text = "{{cite journal|archive-url=https://web.archive.org/web/20100101000000/https://example.com}}";
        $template = $this->make_citation($text);
        Template::$date_style = DateStyle::DATES_DMY;
        $this->assertTrue($template->add_if_new('archive-date', '20 JAN 2010'));
        $this->assertSame('20 January 2010', $template->get2('archive-date'));
    }

    public function testArchiveDateAcceptsArchiveDate20January2010ArchiveUrlWebArchiveOrgWeb201001CiteJournalArchiveUrlHttpsWe(): void {
        // archive-url= present so the added date is no orphan.
        $text = "{{cite journal|archive-url=https://web.archive.org/web/20100101000000/https://example.com}}";
        $template = $this->make_citation($text);
        Template::$date_style = DateStyle::DATES_WHATEVER;
        $this->assertTrue($template->add_if_new('archive-date', '20 JAN 2010'));
        $this->assertSame('20 January 2010', $template->get2('archive-date'));
    }

    public function testArchiveDateRejectsArchiveDate20100120ArchiveUrlWebArchiveOrgWeb201001(): void {
        // archive-url= present so the added date is no orphan.
        $text = "{{cite journal|archive-url=https://web.archive.org/web/20100101000000/https://example.com}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('archive-date', 'SDAFEWFEWW#F#WFWEFESFEFSDFDFD'));
        $this->assertNull($template->get2('archive-date'));
        Template::$date_style = DateStyle::DATES_ISO;
        $this->assertTrue($template->add_if_new('archive-date', '20 JAN 2010'));
        $this->assertSame('2010-01-20', $template->get2('archive-date'));
    }

    public function testIssuesOnly(): void {
        $text = "{{cite journal |last=Rauhut |first=O.W. |year=2004 |title=The interrelationships and evolution of basal theropod dinosaurs |journal=Special Papers in Palaeontology |volume=69 |pages=213}}";
        $template = $this->process_citation($text); // Does not drop year - terrible bug
        $this->assertSame($text, $template->parsed_text());
    }

    public function testAccessDateAcceptsAccessDateJanuary202010UrlXXX(): void {
        $text = "{{cite journal|url=XXX}}";
        $template = $this->make_citation($text);
        Template::$date_style = DateStyle::DATES_MDY;
        $this->assertTrue($template->add_if_new('access-date', '20 JAN 2010'));
        $this->assertSame('January 20, 2010', $template->get2('access-date'));
    }

    public function testAccessDateAcceptsAccessDate20January2010UrlXXX(): void {
        $text = "{{cite journal|url=XXX}}";
        $template = $this->make_citation($text);
        Template::$date_style = DateStyle::DATES_DMY;
        $this->assertTrue($template->add_if_new('access-date', '20 JAN 2010'));
        $this->assertSame('20 January 2010', $template->get2('access-date'));
    }

    public function testAccessDateAcceptsAccessDate20January2010UrlXXXCiteJournalUrlXXX(): void {
        $text = "{{cite journal|url=XXX}}";
        $template = $this->make_citation($text);
        Template::$date_style = DateStyle::DATES_WHATEVER;
        $this->assertTrue($template->add_if_new('access-date', '20 JAN 2010'));
        $this->assertSame('20 January 2010', $template->get2('access-date'));
    }

    public function testAccessDateRejectsAccessDateUrlXXX(): void {
        $text = "{{cite journal|url=XXX}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('access-date', 'SDAFEWFEWW#F#WFWEFESFEFSDFDFD'));
        $this->assertNull($template->get2('access-date'));
    }

    public function testAccessDateAcceptsAccessDateJournal(): void {
        $text = "{{cite journal}}"; // NO url
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('access-date', '20 JAN 2010')); // Pretty bogus return value
        $this->assertNull($template->get2('access-date'));
    }

    public function testWorkStuffChecksJournalYesIndeedWorkYesIndeed(): void {
        $text = "{{cite journal|work=Yes Indeed}}";
        $template = $this->make_citation($text);
        $template->add_if_new('journal', 'Yes indeed');
        $this->assertSame('Yes Indeed', $template->get2('journal'));
        $this->assertNull($template->get2('work'));
    }

    public function testWorkStuffChecksWorkYesIndeedWorkYesIndeed(): void {
        $text = "{{cite journal|work=Yes Indeed}}";
        $template = $this->make_citation($text);
        $template->add_if_new('journal', 'No way sir');
        $this->assertSame('Yes Indeed', $template->get2('work'));
        $this->assertNull($template->get2('journal'));
    }

    public function testViaStuff(): void {
        $text = "{{cite journal|via=Yes Indeed}}";
        $template = $this->make_citation($text);
        $template->add_if_new('journal', 'Yes indeed');
        $this->assertSame('Yes Indeed', $template->get2('journal'));
        $this->assertNull($template->get2('via'));
    }

    public function testNewspaperJournal(): void {
        $text = "{{cite journal|publisher=news.bbc.co.uk}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('newspaper', 'news.bbc.co.uk'));
        $this->assertNull($template->get2('newspaper'));
    }

    public function testNewspaperJournalBBC(): void {
        $text = "{{cite journal|publisher=Bbc.com}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('newspaper', 'BBC News'));
        $this->assertNull($template->get2('newspaper'));
        $this->assertSame('BBC News', $template->get2('work'));
        $this->assertNull($template->get2('publisher'));
    }

    public function testNewspaperJournaXl(): void {
        $text = "{{cite journal|work=exists}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('newspaper', 'news.bbc.co.uk'));
        $this->assertNull($template->get2('newspaper'));
        $this->assertSame('exists', $template->get2('work'));
    }

    public function testNewspaperJournaXk(): void {
        $text = "{{cite journal|via=This is from the times}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('newspaper', 'Times'));
        $this->assertNull($template->get2('via'));
        $this->assertSame('Times', $template->get2('newspaper'));
    }

    public function testNewspaperJournalRejectsNewspaperWorkWork(): void {
        $text = "{{cite journal|work=A work}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('newspaper', 'news.bbc.co.uk'));
        $this->assertNull($template->get2('newspaper'));
    }

    public function testNewspaperJournalAcceptsWebsiteNewsBBCCoUkWebsiteXyz(): void {
        $text = "{{cite web|website=xyz}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('newspaper', 'news.bbc.co.uk'));
        $this->assertNull($template->get2('website'));
        $this->assertSame('News.BBC.co.uk', $template->get2('work'));
    }

    public function testNewspaperJournalAcceptsWebsiteJunkAndStuffWebsiteXyz(): void {
        $text = "{{cite journal|website=xyz}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('newspaper', 'Junk and stuff'));
        $this->assertNull($template->get2('website'));
        $this->assertSame('Junk and Stuff', $template->get2('newspaper'));
    }

    public function testNewspaperJournalAcceptsViaSomethingJournal(): void {
        $text = "{{cite journal|via=Something}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('newspaper', 'A newspaper'));
    }

    public function testNewspaperJournal2aa(): void {
        $text = "{{cite journal|via=Times}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('newspaper', 'The Times'));
        $this->assertNull($template->get2('via'));
        $this->assertSame('Times', $template->get2('newspaper'));
    }

    public function testNewspaperJournal2bb(): void {
        $text = "{{cite journal|via=A Post website}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('newspaper', 'The Sun Post'));
        $this->assertNull($template->get2('via'));
        $this->assertSame('The Sun Post', $template->get2('newspaper'));
    }

    public function testNewspaperJournalAcceptsPublisherBigCompanyPublisherBigCompany(): void {
        $text = "{{cite journal|publisher=A Big Company}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('newspaper', 'A Big Company'));
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('A Big Company', $template->get2('newspaper'));
    }

    public function testNewspaperJournalAcceptsJournalBigCompanyWebsiteBigCompany(): void {
        $text = "{{cite journal|website=A Big Company}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('journal', 'A Big Company'));
        $this->assertSame('A Big Company', $template->get2('journal'));
        $this->assertNull($template->get2('website'));
    }

    public function testNewspaperJournalAcceptsJournalSmallLittleCompanyWebsiteBigCompany(): void {
        $text = "{{cite journal|website=A Big Company}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('journal', 'A Small Little Company'));
        $this->assertSame('A Small Little Company', $template->get2('journal'));
        $this->assertNull($template->get2('website'));
    }

    public function testNewspaperJournalAcceptsJournalBigCompanyWebsiteBigCompanyCiteJournalWebsiteBigCompany(): void {
        $text = "{{cite journal|website=[[A Big Company]]}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('journal', 'A Small Little Company'));
        $this->assertSame('[[A Big Company]]', $template->get2('journal'));
        $this->assertNull($template->get2('website'));
    }

    public function testAddTwice(): void {
        $text = "{{cite journal}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('series', 'The Sun Post'));
        $this->assertFalse($template->add_if_new('series', 'The Dog'));
        $this->assertSame('The Sun Post', $template->get2('series'));
    }

    public function testExistingIsTitleRejectsTitleJournal(): void {
        $text = "{{cite journal|encyclopedia=Existing Data}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('title', 'Existing Data'));
        $this->assertNull($template->get2('title'));
    }

    public function testExistingIsTitleRejectsTitleJournalCiteJournalDictionaryExistin(): void {
        $text = "{{cite journal|dictionary=Existing Data}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('title', 'Existing Data'));
        $this->assertNull($template->get2('title'));
    }

    public function testExistingIsTitleRejectsTitleJournalExistingData(): void {
        $text = "{{cite journal|journal=Existing Data}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('title', 'Existing Data'));
        $this->assertNull($template->get2('title'));
    }

    public function testUpdateIssue(): void {
        $text = "{{cite journal|issue=1|volume=}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('issue', '7'));
        $this->assertFalse($template->add_if_new('issue', '8'));
        $this->assertSame('7', $template->get2('issue'));
    }

    public function testExistingCustomPage(): void {
        $text = "{{cite journal|pages=footnote 7}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('pages', '3-22'));
        $this->assertSame('footnote 7', $template->get2('pages'));
    }

    public function testPagesIsArticle(): void {
        $text = "{{cite journal|pages=431234}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('pages', '1-34'));
        $this->assertSame('431234', $template->get2('pages'));
    }

    public function testExitingURLRejectsUrlJournal(): void {
        $text = "{{cite journal|conferenceurl=http://XXXX-TEST.COM}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('url', 'http://XXXX-TEST.COM'));
        $this->assertNull($template->get2('url'));
    }

    public function testExitingURLRejectsTitleLinUrlXyz(): void {
        $text = "{{cite journal|url=xyz}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('title-link', 'abc'));
        $this->assertNull($template->get2('title-lin'));
    }

    public function testResearchGateDOI(): void {
        $text = "{{cite journal|doi=10.13140/RG.2.2.26099.32807|pmid=<!-- -->|pmc=<!-- -->}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('doi', '10.1002/jcc.21074'));       // Not the same article, random
        $this->assertSame('10.1002/jcc.21074', $template->get2('doi'));
    }

    public function testResearchJstorDOI(): void {
        $text = "{{cite journal|doi=10.2307/1974136|pmid=<!-- -->|pmc=<!-- -->}}";
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('doi-broken-date', '1 DEC 2019'));
        $this->assertNull($template->get2('doi'));
    }

    public function testAddBrokenDateFormatsDateInDefaultStyle(): void {
        $text = "{{cite journal|doi=10.1000/date-format-fixture}}";
        $template = $this->make_citation($text);
        $yesterday = time() - 86400;
        $this->assertTrue($template->add_if_new('doi-broken-date', mb_strtoupper(date('j M Y', $yesterday))));
        $this->assertSame(date('j F Y', $yesterday), $template->get2('doi-broken-date'));
    }

    public function testAddBrokenDateFormatsDateInMdyStyle(): void {
        $text = "{{cite journal|doi=10.1000/date-format-fixture}}";
        $template = $this->make_citation($text);
        Template::$date_style = DateStyle::DATES_MDY;
        $yesterday = time() - 86400;
        $this->assertTrue($template->add_if_new('doi-broken-date', mb_strtoupper(date('j M Y', $yesterday))));
        $this->assertSame(date('F j, Y', $yesterday), $template->get2('doi-broken-date'));
    }

    public function testAddBrokenDateFormatsDateInDmyStyle(): void {
        $text = "{{cite journal|doi=10.1000/date-format-fixture}}";
        $template = $this->make_citation($text);
        Template::$date_style = DateStyle::DATES_DMY;
        $yesterday = time() - 86400;
        $this->assertTrue($template->add_if_new('doi-broken-date', mb_strtoupper(date('j M Y', $yesterday))));
        $this->assertSame(date('j F Y', $yesterday), $template->get2('doi-broken-date'));
    }

    public function testAddBrokenDateFormatsDateInIsoStyle(): void {
        $text = "{{cite journal|doi=10.1000/date-format-fixture}}";
        $template = $this->make_citation($text);
        Template::$date_style = DateStyle::DATES_ISO;
        $yesterday = time() - 86400;
        $this->assertTrue($template->add_if_new('doi-broken-date', mb_strtoupper(date('j M Y', $yesterday))));
        $this->assertSame(date('Y-m-d', $yesterday), $template->get2('doi-broken-date'));
    }

    public function testTidyBrokenDateRefreshesStaleOrInvalidDate(): void {
        foreach (['2026-11-30', 'not a date'] as $value) {
            $template = $this->make_citation('{{cite journal|doi=10.1000/date-format-fixture|doi-broken-date=' . $value . '}}');
            $before = date('j F Y');
            $template->tidy_parameter('doi-broken-date');
            // Accept either day if the test happens to cross midnight.
            $this->assertContains($template->get2('doi-broken-date'), [$before, date('j F Y')]);
            $this->assertSame('10.1000/date-format-fixture', $template->get2('doi'));
        }
    }

    public function testTidyBrokenDateKeepsCutoffAndNewerDates(): void {
        foreach (['2026-12-01', '2026-12-02'] as $value) {
            $template = $this->make_citation('{{cite journal|doi=10.1000/date-format-fixture|doi-broken-date=' . $value . '}}');
            $template->tidy_parameter('doi-broken-date');
            $this->assertSame($value, $template->get2('doi-broken-date'));
        }
    }

    public function testTidyBrokenDateRemovesDateWithoutDoi(): void {
        $template = $this->make_citation('{{cite journal|doi-broken-date=2026-11-30}}');
        $template->tidy_parameter('doi-broken-date');
        $this->assertNull($template->get2('doi-broken-date'));
    }

    public function testNotBrokenDOI(): void {
        $text = "{{cite journal|doi-broken-date = # # # CITATION_BOT_PLACEHOLDER_COMMENT # # # }}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('doi-broken-date', '1 DEC 2019'));
    }

    public function testForgettersChangeTypeChecksCiteWebId(): void {
        $text = "{{cite web|id=x}}";
        $template = $this->make_citation($text);
        $template->forget('url');
        $this->assertSame('cite web', $template->wikiname());
    }

    public function testForgettersChangeTypeChecksCiteJournalJournal(): void {
        $text = "{{cite web|journal=X}}";
        $template = $this->make_citation($text);
        $template->forget('url');
        $this->assertSame('cite journal', $template->wikiname());
    }

    public function testForgettersChangeTypeChecksCiteNewsNewspaper(): void {
        $text = "{{cite web|newspaper=X}}";
        $template = $this->make_citation($text);
        $template->forget('url');
        $this->assertSame('cite news', $template->wikiname());
    }

    public function testForgettersChangeTypeChecksCiteBookChapter(): void {
        $text = "{{cite web|chapter=X}}";
        $template = $this->make_citation($text);
        $template->forget('url');
        $this->assertSame('cite book', $template->wikiname());
    }

    public function testForgettersChangeOtherURLS(): void {
        $text = "{{cite web|chapter-url=Y|chapter=X}}";
        $template = $this->make_citation($text);
        $template->forget('chapter');
        $this->assertSame('Y', $template->get2('url'));
    }

    public function testForgettersChangeOtherURLSChecksUrlChapter(): void {
        $text = "{{cite web|chapterurl=Y|chapter=X}}";
        $template = $this->make_citation($text);
        $template->forget('chapter');
        $this->assertSame('Y', $template->get2('url'));
    }

    public function testForgettersChangeWWWWork(): void {
        $text = "{{cite web|url=X|work=www.apple.com}}";
        $template = $this->make_citation($text);
        $template->forget('url');
        $this->assertNull($template->get2('work'));
    }

    public function testCommentShields(): void {
        $text = "{{cite web|work = # # CITATION_BOT_PLACEHOLDER_COMMENT # #}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->set('work', 'new'));
        $this->assertSame('# # CITATION_BOT_PLACEHOLDER_COMMENT # #', $template->get2('work'));
    }

    public function testRenameSpecialCasesChecksWorkNewId(): void {
        $text = "{{cite web|id=x}}";
        $template = $this->make_citation($text);
        $template->rename('work', 'work');
        $template->rename('work', 'work', 'new');
        $this->assertSame('new', $template->get2('work'));
    }

    public function testRenameSpecialCasesChecksJournalNewId(): void {
        $text = "{{cite web|id=x}}";
        $template = $this->make_citation($text);
        $template->rename('work', 'journal');
        $template->rename('work', 'journal', 'new');
        $this->assertSame('New', $template->get2('journal'));
    }

    public function testRenameSpecialCasesRemovesJournalWeb(): void {
        $text = "{{cite web}}"; // param will be null
        $template = $this->make_citation($text);
        $template->rename('work', 'journal');
        $template->rename('work', 'journal', 'new');
        $this->assertNull($template->get2('journal'));
    }

    public function testRenameSpecialCasesRemovesUrlTitle(): void {
        $text = "{{cite web|title=X|url=Y}}";
        $template = $this->make_citation($text);
        $template->rename('title', 'chapter');
        $this->assertNull($template->get2('url'));
        $this->assertNull($template->get2('title'));
        $this->assertSame('X', $template->get2('chapter'));
        $this->assertSame('Y', $template->get2('chapter-url'));
    }

    public function testRenameTitleToChapterDoesNotDuplicateContributionUrl(): void {
        $text = "{{citation|contribution-url=https://example.com/chapter|title=My Title|url=https://example.com}}";
        $template = $this->make_citation($text);
        $template->rename('title', 'chapter');
        $this->assertNull($template->get2('title'));
        $this->assertSame('My Title', $template->get2('chapter'));
        $this->assertSame('https://example.com', $template->get2('url'));
        $this->assertSame('https://example.com/chapter', $template->get2('contribution-url'));
        $this->assertNull($template->get2('chapter-url'));
    }

    public function testModificationsOdd(): void {
        $text = "{{cite web}}"; // param will be null to start
        $template = $this->make_citation($text);
        $this->assertTrue($template->add('work', 'The Journal'));
        $this->assertSame('The Journal', $template->get2('work'));
        $this->assertNull($template->get2('journal'));
        $ret = $template->modifications();
        $this->assertTrue(isset($ret['deletions']));
        $this->assertTrue(isset($ret['changeonly']));
        $this->assertTrue(isset($ret['additions']));
        $this->assertTrue(isset($ret['dashes']));
        $this->assertTrue(isset($ret['names']));
    }

    public function testTidyMR(): void {
        $text = "{{cite web|mr=mr2343}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('mr');
        $this->assertSame('2343', $template->get2('mr'));
    }

    public function testTidyContributionUrl(): void {
        $text = "{{citation|contribution=Paper|contribution-url=https://www.researchgate.net/publication/123456_Some_Title}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('contribution-url');
        $this->assertSame('https://www.researchgate.net/publication/123456', $template->get2('contribution-url'));
    }

    public function testTidyContributionUrlDropsPairedMetadata(): void {
        foreach (['contribution-url', 'contributionurl'] as $url_param) {
            $text = "{{citation|contribution=Paper|{$url_param}=https://watermark.silverchair.com/rubbish|contribution-format=PDF|contribution-url-access=free|access-date=2020-01-01}}";
            $template = $this->make_citation($text);
            $template->tidy_parameter($url_param);
            $this->assertNull($template->get2($url_param));
            $this->assertNull($template->get2('contribution-format'));
            $this->assertNull($template->get2('contribution-url-access'));
            $this->assertNull($template->get2('access-date'));
        }
    }

    public function testTidyAgencyChecksWorkAssociatedPressAgencyAssociatedPressUrlApnewsCom(): void {
        $text = "{{cite web|agency=associated press|url=apnews.com}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('agency');
        $this->assertSame('associated press', $template->get2('work'));
        $this->assertNull($template->get2('agency'));
    }

    public function testTidyAgencyChecksWorkAPNewsAgencyAssociatedPressUrlApnewsCom(): void {
        $text = "{{cite web|agency=Associated Press|url=apnews.com}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('agency');
        $this->assertSame('AP News', $template->get2('work'));
        $this->assertNull($template->get2('agency'));
    }

    public function testTidyAgencyChecksWorkAPNewsAgencyAPUrlApnewsCom(): void {
        $text = "{{cite web|agency=AP|url=apnews.com}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('agency');
        $this->assertSame('AP News', $template->get2('work'));
        $this->assertNull($template->get2('agency'));
    }

    public function testTidyAgencyChecksWorkAPNewsAgencyAssociatedPressUrlApnewsComArticleExample(): void {
        $text = "{{cite news|agency=[[Associated Press]]|url=https://apnews.com/article/example}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('agency');
        $this->assertSame('[[AP News]]', $template->get2('work'));
        $this->assertNull($template->get2('agency'));
    }

    public function testTidyAgencyChecksWorkAPNewsAgencyAssociatedPressNewsUrlApnewsComArticleExample(): void {
        $text = "{{cite news|agency=Associated Press News|url=https://apnews.com/article/example}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('agency');
        $this->assertSame('AP News', $template->get2('work'));
        $this->assertNull($template->get2('agency'));
    }

    public function testTidyAgencyChecksWorkAPNewsAgencyAssociatedPressNewsUrlApnewsComArticleExampleCiteNewsAgencyAssociatedPres(): void {
        $text = "{{cite news|agency=[[Associated Press News]]|url=https://apnews.com/article/example}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('agency');
        $this->assertSame('[[AP News]]', $template->get2('work'));
        $this->assertNull($template->get2('agency'));
    }

    public function testTidyWorkAssociatedPressNews(): void {
        $text = "{{cite news|work=Associated Press News}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('work');
        $this->assertSame('AP News', $template->get2('work'));
    }

    public function testTidyWorkLinkedAssociatedPressNews(): void {
        $text = "{{cite news|work=[[Associated Press News]]}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('work');
        $this->assertSame('[[AP News]]', $template->get2('work'));
    }

    public function testTidyClass(): void {
        $text = "{{cite web|class=|series=X}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('class');
        $this->assertNull($template->get2('class'));
    }

    public function testTidyMonthRemovesDay3Dec2000Year2000(): void {
        $text = "{{cite web|day=3|month=Dec|year=2000}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('month');
        $this->assertNull($template->get2('day'));
        $this->assertNull($template->get2('month'));
        $this->assertSame('3 Dec 2000', $template->get2('date'));
    }

    public function testTidyMonthRemovesDayDec2000Year2000(): void {
        $text = "{{cite web|month=Dec|year=2000}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('month');
        $this->assertNull($template->get2('day'));
        $this->assertNull($template->get2('month'));
        $this->assertSame('Dec 2000', $template->get2('date'));
    }

    public function testGetYearChecks2000Date2000Nov(): void {
        $text = "{{cite web|date=2000 Nov}}";
        $template = $this->make_citation($text);
        $this->assertSame('2000', $template->year());
    }

    public function testGetYearChecks2000DateNov2000(): void {
        $text = "{{cite web|date=Nov 2000}}";
        $template = $this->make_citation($text);
        $this->assertSame('2000', $template->year());
    }

    public function testGetYearChecks2000Date2000(): void {
        $text = "{{cite web|date=2000}}";
        $template = $this->make_citation($text);
        $this->assertSame('2000', $template->year());
    }

    public function testGetYearChecks2000Year2000(): void {
        $text = "{{cite web|year=2000}}";
        $template = $this->make_citation($text);
        $this->assertSame('2000', $template->year());
    }

    public function testTidyDeadurlRemovesDeadurlDead(): void {
        $text = "{{cite web|deadurl=y}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('deadurl');
        $this->assertNull($template->get2('deadurl'));
        $this->assertNull($template->get2('dead-url'));
        $this->assertSame('dead', $template->get2('url-status'));
    }

    public function testTidyDeadurlRemovesDeadurlLive(): void {
        $text = "{{cite web|dead-url=alive}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('dead-url');
        $this->assertNull($template->get2('deadurl'));
        $this->assertNull($template->get2('dead-url'));
        $this->assertSame('live', $template->get2('url-status'));
    }

    public function testTidyDeadurlRemovesDeadurlUnfit(): void {
        $text = "{{cite web|dead-url=unfit}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('dead-url');
        $this->assertNull($template->get2('deadurl'));
        $this->assertNull($template->get2('dead-url'));
        $this->assertSame('unfit', $template->get2('url-status'));
    }

    public function testTidyLastAmpRemovesLastAuthorAmpWeb(): void {
        $text = "{{cite web|lastauthoramp=false}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('lastauthoramp');
        $this->assertNull($template->get2('last-author-amp'));
        $this->assertNull($template->get2('lastauthoramp'));
        $this->assertNull($template->get2('name-list-style'));
    }

    public function testTidyLastAmpRemovesLastAuthorAmpAmp(): void {
        $text = "{{cite web|last-author-amp=yes}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('last-author-amp');
        $this->assertNull($template->get2('last-author-amp'));
        $this->assertNull($template->get2('lastauthoramp'));
        $this->assertSame('amp', $template->get2('name-list-style'));
    }

    public function testTidyOIDOI(): void {
        $text = "{{cite web|doi=10.1093/oi/authority.9876543210|url=http://oxfordreference.com/view/10.1093/oi/authority.9876543210|pmid=<!-- -->|pmc=<!-- -->}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi'));
    }

    public function testTidyEPILDOI(): void {
        $text = "{{cite web|url=http://opil.ouplaw.com/view/10.1093/law:epil/9780199231690/law-9780199231690-e1206|doi=10.1093/law:epil/9780199231690/law-9780199231690-e1206|pmid=<!-- -->|pmc=<!-- -->}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi'));
    }

    public function testTidyPeriodicalQuotes(): void {
        $text = "{{cite web|journal=‘X’}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('journal');
        $this->assertSame("'X'", $template->get2('journal'));
    }

    public function testTidyPublisherLinks(): void {
        $text = "{{cite web|publisher=[[XYZ|X]]|journal=X}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('[[XYZ|X]]', $template->get2('journal'));
        $this->assertNull($template->get2('publisher'));
    }

    public function testTidyPublisherMatchesJournalWithAndOrAmpersand(): void {
        foreach ([
            ['Archives of Pathology & Laboratory Medicine', 'Archives of Pathology and Laboratory Medicine'],
            ['Archives of Pathology and Laboratory Medicine', 'Archives of Pathology &amp; Laboratory Medicine'],
        ] as [$journal, $publisher]) {
            $text = '{{cite journal|title=Pathologic Quiz Case|doi=10.5858/2004-128-1453-pqcaan' .
                '|journal=' . $journal . '|publisher=' . $publisher . '}}';
            $template = $this->make_citation($text);
            $template->tidy_parameter('publisher');

            $this->assertSame($journal, $template->get('journal'));
            $this->assertNull($template->get2('publisher'));
        }
    }

    public function testTidyPublisherKeepsADifferentOrganization(): void {
        $text = '{{cite journal|title=Pathologic Quiz Case|doi=10.5858/2004-128-1453-pqcaan' .
            '|journal=Archives of Pathology & Laboratory Medicine|publisher=College of American Pathologists}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');

        $this->assertSame('College of American Pathologists', $template->get('publisher'));
    }

    public function testTidyPublisherGoogleSupport(): void {
        $text = "{{cite web|publisher=google hive mind|url=support.google.com}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('Google Inc.', $template->get2('publisher'));
    }

    public function testTidyPublisherGoogleBlog(): void {
        $text = "{{cite web|publisher=google land hive mind|url=http://github.com}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('google land hive mind', $template->get2('publisher'));
    }

    public function testTidyPublisherAndWebsite(): void {
        $text = "{{cite web|publisher=New York Times|website=www.newyorktimes.com}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('New York Times', $template->get2('work'));
        $this->assertNull($template->get2('publisher'));
        $this->assertNull($template->get2('website'));
    }

    public function testTidyPublisherAndWorks(): void {
        $text = "{{cite web|publisher=new york times digital archive|journal=new york times communications llc}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('new york times communications llc', $template->get2('journal'));
        $this->assertNull($template->get2('publisher'));
    }

    public function testTidyTimesArchive(): void {
        $text = "{{cite web|publisher=the times digital archive.}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('The Times Digital Archive', $template->get2('publisher'));
    }

    public function testTidyTimesArchiveAndWorkRemovesPublisherPublisherTheTimesDigitalArchiveNewspaperTheTimes(): void {
        $text = "{{cite web|publisher=the times digital archive|newspaper=the times}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
    }

    public function testTidyTimesArchiveAndWorkRemovesPublisherPublisherTheTimesDigitalArchiveNewspaperTimesLondon(): void {
        $text = "{{cite web|publisher=the times digital archive|newspaper=times (london)}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
    }

    public function testTidyTimesArchiveAndWorkRemovesPublisherPublisherTheTimesDigitalArchiveNewspaperTimesLondonCiteWebPublisherTheTimesDigi(): void {
        $text = "{{cite web|publisher=the times digital archive|newspaper=times [london]}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
    }

    public function testTidyWPandLegacy(): void {
        $text = "{{cite web|publisher=the washington post – via legacy.com}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('Legacy.com', $template->get2('via'));
        $this->assertSame('[[The Washington Post]]', $template->get2('publisher'));
    }

    public function testTidyWPandWorkRemovesPublisherTheWashingtonPostPublisherTheWashingtonPostWebsitesWebsiteWashingtonpostCom(): void {
        $text = "{{cite web|publisher=the washington post websites|website=washingtonpost.com}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('[[The Washington Post]]', $template->get2('website'));
    }

    public function testTidyWPandWorkRemovesPublisherWashingtonPostPublisherTheWashingtonPostWebsitesWebsiteWashingtonPost(): void {
        $text = "{{cite web|publisher=the washington post websites|website=washington post}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('washington post', $template->get2('website'));
    }

    public function testTidyWPandDepartment(): void {
        $text = "{{cite web|publisher=the washington post|work=entertainment}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('entertainment', $template->get2('department'));
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('the washington post', $template->get2('newspaper'));
    }

    public function testTidySDandDepartment(): void {
        $text = "{{cite web|publisher=san diego union tribune|work=entertainment}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('entertainment', $template->get2('department'));
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('san diego union tribune', $template->get2('work'));
    }

    public function testCiteNewsSectionBecomesDepartmentInPage(): void {
        $citation = '{{cite news |last1=Hind |first1=Andrew |last2=da Silva |first2=Maria'
            . ' |title=Visit to Cobalt has a silver lining |date=May 15, 2008 |work=[[Toronto Star]]'
            . ' |section=Travel Section |url=https://www.thestar.com/Travel/article/424925'
            . '|archive-url=https://web.archive.org/web/20080517220925/http://www.thestar.com/Travel/article/424925'
            . '|url-status=dead|archive-date=May 17, 2008}}';
        $text = 'Further reading<ref>' . $citation . '</ref>';
        $expected = str_replace('|section=', '|department=', $text);

        $this->assertSame($expected, $this->process_page($text)->parsed_text());
        $this->assertSame($expected, $this->process_page($expected)->parsed_text());
    }

    public function testCiteNewsSectionCanReplaceAnEmptyDepartment(): void {
        $text = '{{cite news|title=Local news|newspaper=Daily News|section=OBITUARIES|department=}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertSame('OBITUARIES', $template->get2('department'));
        $this->assertNull($template->get2('section'));
    }

    public function testCiteNewsSectionKeepsAnEditorCommentOnEmptyDepartment(): void {
        $text = 'Text<ref>{{cite news|title=Local news|section=Travel|<!-- verify the section -->department=}}</ref>';
        $this->assertSame($text, $this->process_page($text)->parsed_text());
    }

    /** @return array<string, array{string}> */
    public static function citeNewsSectionsToKeep(): array {
        return [
            'existing department' => ['{{cite news|title=Local news|section=Travel|department=Features}}'],
            'existing title note' => ['{{cite news|title=Local news|section=Travel|title-note=Features}}'],
            'populated duplicate department' => ['{{cite news|title=Local news|section=Travel|department=|department=Features}}'],
            'conflicting sections' => ['{{cite news|title=Local news|section=Travel|section=Features}}'],
            'section link' => ['{{cite news|title=Local news|section=Travel|section-url=https://example.com/travel}}'],
            'chapter link alias' => ['{{cite news|title=Local news|section=Travel|chapter-url=https://example.com/travel}}'],
            'section format' => ['{{cite news|title=Local news|section=Travel|section-format=PDF}}'],
            'section translation' => ['{{cite news|title=Local news|section=Travel|trans-section=Voyages}}'],
            'section in another script' => ['{{cite news|title=Local news|section=Travel|script-section=ja:旅行}}'],
            'numeric locator' => ['{{cite news|title=Local news|section=2.3}}'],
            'unrecognized label' => ['{{cite news|title=Local news|section=Special Reports Section}}'],
            'missing article title' => ['{{cite news|newspaper=Daily News|section=Travel}}'],
            'book section' => ['{{cite book|title=Collected Essays|section=Travel}}'],
        ];
    }

    #[DataProvider('citeNewsSectionsToKeep')]
    public function testCiteNewsSectionRenameLeavesAmbiguousCitationsAlone(string $text): void {
        $template = $this->make_citation($text);
        $template->tidy_parameter('section');
        $this->assertSame($text, $template->parsed_text());
    }

    public function testTidyNYTandWorksRemovesPublisherNewYorkTimesWebsitePublisherTheNewYorkTimesSubscriptioWebsiteNewYorkTimesWebsite(): void {
        $text = "{{cite web|publisher=the new york times (subscription required)|website=new york times website}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('new york times website', $template->get2('website'));
    }

    public function testTidyNYTandWorksRemovesPublisherTheNewYorkTimesPublisherTheNewYorkTimesWebsiteNytimesCom(): void {
        $text = "{{cite web|publisher=the new york times|website=nytimes.com}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('[[The New York Times]]', $template->get2('website'));
    }

    public function testTidySJMNandWorksRemovesPublisherMercuryNewsPublisherSanJoseMercuryNewsWebsiteMercuryNews(): void {
        $text = "{{cite web|publisher=san jose mercury news|website=mercury news}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('mercury news', $template->get2('website'));
    }

    public function testTidySJMNandWorksRemovesPublisherSanJoseMercuryNewsPublisherSanJoseMercuryNewsWebsiteMercurynewsCom(): void {
        $text = "{{cite web|publisher=san jose mercury-news|website=mercurynews.com}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('[[San Jose Mercury News]]', $template->get2('website'));
    }

    public function testTidySDllc(): void {
        $text = "{{cite web|publisher=the san diego union tribune, LLC}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('The San Diego Union-Tribune', $template->get2('publisher'));
    }

    public function testTidyForbesChecksPublisherForbesMediaPublisherForbesForbesMedia(): void {
        $text = "{{cite web|publisher=forbes (forbes Media)}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('Forbes Media', $template->get2('publisher'));
    }

    public function testTidyForbesChecksPublisherForbesPublisherForbesInc(): void {
        $text = "{{cite web|publisher=Forbes, inc.}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('Forbes', $template->get2('publisher'));
    }

    public function testTidyForbesChecksPublisherForbesPublisherForbesComLlcTM(): void {
        $text = "{{cite web|publisher=forbes.com llc™}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('Forbes', $template->get2('publisher'));
    }

    public function testTidyForbesChecksPublisherForbesPublishingPublisherForbesPublishingCompany(): void {
        $text = "{{cite web|publisher=forbes publishing company}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('Forbes Publishing', $template->get2('publisher'));
    }

    public function testTidyForbesandWorksRemovesPublisherForbesWebsitePublisherForbesPublishingWebsiteForbesWebsite(): void {
        $text = "{{cite web|publisher=forbes publishing|website=forbes website}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('forbes website', $template->get2('website'));
    }

    public function testTidyForbesandWorksRemovesPublisherForbesPublisherForbesComWebsiteFromTheWebsiteForbesCom(): void {
        $text = "{{cite web|publisher=forbes.com|website=from the website forbes.com}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('[[Forbes]]', $template->get2('website'));
    }

    public function testTidyForbesandAgencyChecksPublisherForbesPublishingPublisherForbesPublishingWebsiteAFXNews(): void {
        $text = "{{cite web|publisher=forbes publishing|website=AFX News}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('Forbes Publishing', $template->get2('publisher'));
        $this->assertSame('AFX News', $template->get2('agency'));
    }

    public function testTidyForbesandAgencyChecksPublisherForbesPublisherForbesComWebsiteThomsonFinancialNews(): void {
        $text = "{{cite web|publisher=forbes.com|website=Thomson Financial News}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('Forbes', $template->get2('publisher'));
        $this->assertSame('Thomson Financial News', $template->get2('agency'));
    }

    public function testTidyLATimesChecksPublisherLosAngelesTimesPublisherTheLaTimesWorkThisIsWorkThatStays(): void {
        $text = "{{cite web|publisher=the la times|work=This is a work that stays}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('Los Angeles Times', $template->get2('publisher'));
    }

    public function testTidyLATimesChecksPublisherLosAngelesTimesPublisherTheLaTimesWorkThisIsWorkThatStaysCiteWebPublisherTheLaTimesWo(): void {
        $text = "{{cite web|publisher=[[the la times]]|work=This is a work that stays}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('[[Los Angeles Times]]', $template->get2('publisher'));
    }

    public function testTidyLAandWorksRemovesPublisherLosAngelesTimesAndStuffPublisherLosAngelesTimesWebsiteLosAngelesTimesAndStuff(): void {
        $text = "{{cite web|publisher=Los Angeles Times|website=los angeles times and stuff}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('los angeles times and stuff', $template->get2('website'));
    }

    public function testTidyLAandWorksRemovesPublisherLosAngelesTimesPublisherLosAngelesTimesWebsiteLatimesCom(): void {
        $text = "{{cite web|publisher=Los Angeles Times|website=latimes.com}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('[[Los Angeles Times]]', $template->get2('website'));
    }

    public function testLAandVia(): void {
        $text = "{{cite web|publisher=Los Angeles Times|website=laweekly.com}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('Los Angeles Times', $template->get2('publisher'));
        $this->assertSame('laweekly.com', $template->get2('via'));
    }

    public function testNoPublisherNeeded(): void {
        $text = "{{cite web|publisher=This is Just Random Stuff|website=new york times magazine}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('new york times magazine', $template->get2('website'));
    }

    public function testTidyGaurdianChecksWorkThisIsWorkThatStaysPublisherTheGuardianMediaGroupWorkThisIsWorkThatStays(): void {
        $text = "{{cite web|publisher=the guardian media group|work=This is a work that stays}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('This is a work that stays', $template->get2('work'));
        $this->assertSame('the guardian media group', $template->get2('publisher'));
    }

    public function testTidyGaurdianRemovesPublisherTheGuardianPublisherTheGuardianMediaGroupWorkTheguardianCom(): void {
        $text = "{{cite web|publisher=the guardian media group|work=theguardian.com}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('[[The Guardian]]', $template->get2('work'));
    }

    public function testTidyEconChecksWorkThisIsWorkThatStaysPublisherTheEconomistGroupWorkThisIsWorkThatStays(): void {
        $text = "{{cite web|publisher=the economist group|work=This is a work that stays}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('This is a work that stays', $template->get2('work'));
        $this->assertSame('the economist group', $template->get2('publisher'));
    }

    public function testTidyEconRemovesPublisherTheEconomistPublisherTheEconomistGroupWorkEconomistCom(): void {
        $text = "{{cite web|publisher=the economist group|work=economist.com}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('[[The Economist]]', $template->get2('work'));
    }

    public function testTidySDChecksWorkThisIsWorkThatStaysPublisherTheSanDiegoUnionTribuneWorkThisIsWorkThatStays(): void {
        $text = "{{cite web|publisher=the san diego union tribune|work=This is a work that stays}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertSame('This is a work that stays', $template->get2('work'));
        $this->assertSame('the san diego union tribune', $template->get2('publisher'));
    }

    public function testTidySDRemovesPublisherTheSanDiegoUnionTribunePublisherTheSanDiegoUnionTribuneWorkSignOnSanDiegoCom(): void {
        $text = "{{cite web|publisher=the san diego union tribune|work=SignOnSanDiego.com}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('[[The San Diego Union-Tribune]]', $template->get2('work'));
    }

    public function testTidyNewsUk(): void {
        $text = "{{cite web|publisher=news UK|work=thetimes.co.uk}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('publisher');
        $this->assertNull($template->get2('publisher'));
        $this->assertSame('[[The Times]]', $template->get2('work'));
    }

    public function testRefComment(): void {
        $text = "{{cite web|ref=harv <!--       -->}}";
        $template = $this->process_citation($text);
        $this->assertSame('<!--       -->', $template->get2('ref'));
    }

    public function testCleanBloomArchives(): void {
        $text = "{{cite web|archive-url=https://web.archive.org/web/434132432/https://www.bloomberg.com/tosv2.html?1}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('archive-url');
        $this->assertNull($template->get2('archive-url'));
    }

    public function testCleanGoogleArchives(): void {
        $text = "{{cite web|archive-url=https://web.archive.org/web/434132432/https://apis.google.com/js/plusone.js}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('archive-url');
        $this->assertNull($template->get2('archive-url'));

        $text = "{{cite web|archive-url=https://web.archive.org/web/434132432/https://www.google-analytics.com/ga.js}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('archive-url');
        $this->assertNull($template->get2('archive-url'));
    }

    public function testCleanebscohost(): void {
        $text = "{{cite web|url=ebscohost.com?AN=1234}}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('http://connection.ebscohost.com/c/articles/1234', $template->get2('url'));
    }

    public function testAuthorsChecksAuthor3JoeJoesTitle(): void {
        $text = "{{cite web|title=X}}";
        $template = $this->make_citation($text);
        $template->set('author3', '[[Joe|Joes]]'); // Must use set
        $template->tidy_parameter('author3');
        $this->assertSame('[[Joe|Joes]]', $template->get2('author3'));
        $this->assertNull($template->get2('author3-link'));
    }

    public function testMoreEtAl(): void {
        $text = "{{cite web|authors=John, et al.}}";
        $template = $this->make_citation($text);
        $template->handle_et_al();
        $this->assertSame('John', $template->get2('author'));
        $this->assertSame('etal', $template->get2('display-authors'));
    }

    public function testAddingEtAl(): void {
        $text = "{{cite web}}";
        $template = $this->process_citation($text);
        $template->set('authors', 'et al');
        $template->tidy_parameter('authors');
        $this->assertNull($template->get2('authors'));
        $this->assertSame('etal', $template->get2('display-authors'));
        $this->assertNull($template->get2('author'));
    }

    public function testAddingEtAlRemovesAuthorEtal(): void {
        $text = "{{cite web}}";
        $template = $this->process_citation($text);
        $template->set('author', 'et al');
        $template->tidy_parameter('author');
        $this->assertNull($template->get2('author'));
        $this->assertNull($template->get2('authors'));
        $this->assertSame('etal', $template->get2('display-authors'));
    }

    public function testCiteTypeWarningsChecksChapterCiteJournalJournalChapterEmpty(): void {
        $text = "{{cite web|journal=X|chapter=|publisher=}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('cite journal', $template->wikiname());
        $this->assertNull($template->get2('chapter'));
        $this->assertNull($template->get2('publisher'));
    }

    public function testCiteTypeWarningsChecksTitleCiteWebJournalChapter(): void {
        $text = "{{cite web|journal=X|chapter=Y|}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('cite web', $template->wikiname());
        $this->assertSame('Y', $template->get2('title'));
    }

    public function testCiteTypeWarningsRemovesBibcodeEprintXYZBibcodeXXXX(): void {
        $text = "{{cite arxiv|eprint=XYZ|bibcode=XXXX}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertNull($template->get2('bibcode'));
    }

    public function testTidyPublisher(): void {
        $text = "{{citation|publisher='''''''''X'''''''''}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('X', $template->get2('work'));
    }

    public function testRemoveTitleIfDictionaryAndEntryAreSet(): void {
        $text = "{{cite dictionary|title=Supernatural &#124; Definition of Supernatural by Merriam-Webster|dictionary=Merriam-Webster|entry=supernatural}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertNull($template->get2('title'));
    }

    public function testDoiConditionalAfterYear_Free(): void {
        $text = '{{cite journal|doi=10.1155/2007/example|year=2007}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiConditionalAfterYear_AtThreshold_NotFree(): void {
        $text = '{{cite journal|doi=10.1155/2006/example|year=2006}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_TnsreOnThreshold_Free(): void {
        $text = '{{cite journal|doi=10.1109/tnsre.example|date=2020-07-01}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_TnsreBeforeThreshold_NotFree(): void {
        $text = '{{cite journal|doi=10.1109/tnsre.example|date=2020-06-30}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_TnsreYearOnlyThreshold_NotFree(): void {
        $text = '{{cite journal|doi=10.1109/tnsre.example|year=2020}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_WsbOnThreshold_Free(): void {
        $text = '{{cite journal|doi=10.1002/wsb.example|date=2023-03-01}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_WsbBeforeThreshold_NotFree(): void {
        $text = '{{cite journal|doi=10.1002/wsb.example|date=2023-02-28}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_WsbYearOnlyThreshold_NotFree(): void {
        $text = '{{cite journal|doi=10.1002/wsb.example|year=2023}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_WsbNoDate_NotFree(): void {
        $text = '{{cite journal|doi=10.1002/wsb.example}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_WsbExistingAccessPreserved(): void {
        $text = '{{cite journal|doi=10.1002/wsb.example|date=2023-06-01|doi-access=limited}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('limited', $template->get2('doi-access'));
    }

    public function testDoiConditionalEmbargoMonths_PnasOldArticle_Free(): void {
        $text = '{{cite journal|doi=10.1073/pnas.0000000|date=January 2010}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiConditionalEmbargoMonths_PnasCurrentMonth_NotFree(): void {
        $text = '{{cite journal|doi=10.1073/pnas.0000000|date=' . date('F Y') . '}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalEmbargoMonths_YearOnlyOld_Free(): void {
        $text = '{{cite journal|doi=10.1002/lno.example|year=2010}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiConditionalNoDate_NotFree(): void {
        $text = '{{cite journal|doi=10.1002/lno.example}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalExistingAccessPreserved(): void {
        $text = '{{cite journal|doi=10.1002/lno.example|date=January 2010|doi-access=limited}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('limited', $template->get2('doi-access'));
    }

    public function testDoiConditionalEmbargoMonths_UnresolvableDate_NotFree(): void {
        $text = '{{cite journal|doi=10.1002/lno.example|date=forthcoming}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_HbmOnThreshold_Free(): void {
        $text = '{{cite journal|doi=10.1002/hbm.example|date=2020-01-01}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_HbmBeforeThreshold_NotFree(): void {
        $text = '{{cite journal|doi=10.1002/hbm.example|date=2019-12-31}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_HbmYearOnlyFlipYear_Free(): void {
        $text = '{{cite journal|doi=10.1002/hbm.example|year=2020}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_WeOnThreshold_Free(): void {
        $text = '{{cite journal|doi=10.1002/we.example|date=2021-01-01}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_WeBeforeThreshold_NotFree(): void {
        $text = '{{cite journal|doi=10.1002/we.example|date=2020-12-31}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_AelmOnThreshold_Free(): void {
        $text = '{{cite journal|doi=10.1002/aelm.example|date=2023-01-01}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_AelmBeforeThreshold_NotFree(): void {
        $text = '{{cite journal|doi=10.1002/aelm.example|date=2022-12-31}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_AogsOnThreshold_Free(): void {
        $text = '{{cite journal|doi=10.1111/aogs.example|date=2022-01-01}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_AogsBeforeThreshold_NotFree(): void {
        $text = '{{cite journal|doi=10.1111/aogs.example|date=2021-12-31}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_ChasOnThreshold_Free(): void {
        $text = '{{cite journal|doi=10.1021/acs.chas.6c00007|date=2026-01-01}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_ChasBeforeThreshold_NotFree(): void {
        $text = '{{cite journal|doi=10.1021/acs.chas.3c00120|date=2024-01-22}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_ChasYearOnlyFlipYear_Free(): void {
        $text = '{{cite journal|doi=10.1021/acs.chas.6c00007|year=2026}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_ChasYearOnlyBeforeFlip_NotFree(): void {
        $text = '{{cite journal|doi=10.1021/acs.chas.0c00075|year=2020}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_AnnualReviewsOnThreshold_Free(): void {
        $text = '{{cite journal|doi=10.1146/annurev-example-010123-000001|date=2023-01-01}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_AnnualReviewsBeforeThreshold_NotFree(): void {
        $text = '{{cite journal|doi=10.1146/annurev-example-122822-000001|date=2022-12-31}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_AnnualReviewsLaterYear_Free(): void {
        $text = '{{cite journal|doi=10.1146/annurev-example-060525-000001|date=2025-06-05}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_AnnualReviewsYearOnlyFlipYear_Free(): void {
        $text = '{{cite journal|doi=10.1146/annurev-example-010123-000001|year=2023}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_AnnualReviewsYearOnlyBeforeFlip_NotFree(): void {
        $text = '{{cite journal|doi=10.1146/annurev-example-010122-000001|year=2022}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_AnnualReviewsOldStyleDoi_NotFree(): void {
        $text = '{{cite journal|doi=10.1146/annurev.fl.23.010191.001111|date=1991}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_AnnualReviewsNoDate_NotFree(): void {
        $text = '{{cite journal|doi=10.1146/annurev-example-010123-000001}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_AnnualReviewsExistingAccessPreserved(): void {
        $text = '{{cite journal|doi=10.1146/annurev-example-010124-000001|date=2024-01-01|doi-access=limited}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('limited', $template->get2('doi-access'));
    }

    /** @return array<string, array{string, string, ?string}> */
    public static function annualReviewsS2OAccessProvider(): array {
        return [
            'Public Health 2016 not free'          => ['10.1146/annurev-publhealth-010117-000001', '2016-12-31', null],
            'Public Health 2017 free'              => ['10.1146/annurev-publhealth-010117-000001', '2017-01-01', 'free'],
            'Public Health 2018 free'              => ['10.1146/annurev-publhealth-010117-000001', '2018-12-31', 'free'],
            'Public Health 2019 not free'          => ['10.1146/annurev-publhealth-010117-000001', '2019-01-01', null],
            'Public Health 2020 free'              => ['10.1146/annurev-publhealth-010117-000001', '2020-01-01', 'free'],
            'Cancer Biology 2019 not free'         => ['10.1146/annurev-cancerbio-010120-000001', '2019-12-31', null],
            'Cancer Biology 2020 free'             => ['10.1146/annurev-cancerbio-010120-000001', '2020-01-01', 'free'],
            'Environment 2019 not free'            => ['10.1146/annurev-environ-010120-000001', '2019-12-31', null],
            'Environment 2020 free'                => ['10.1146/annurev-environ-010120-000001', '2020-01-01', 'free'],
            'Nuclear 2019 not free'                => ['10.1146/annurev-nucl-010120-000001', '2019-12-31', null],
            'Nuclear 2020 free'                    => ['10.1146/annurev-nucl-010120-000001', '2020-01-01', 'free'],
            'Political Science 2019 not free'      => ['10.1146/annurev-polisci-010120-000001', '2019-12-31', null],
            'Political Science 2020 free'          => ['10.1146/annurev-polisci-010120-000001', '2020-01-01', 'free'],
            'Political Science 2022 free open-ended' => ['10.1146/annurev-polisci-010120-000001', '2022-12-31', 'free'],
            'Virology 2020 not free'               => ['10.1146/annurev-virology-010121-000001', '2020-12-31', null],
            'Virology 2021 free'                   => ['10.1146/annurev-virology-010121-000001', '2021-01-01', 'free'],
            'Genomics 2020 not free'               => ['10.1146/annurev-genom-010121-000001', '2020-12-31', null],
            'Genomics 2021 free'                   => ['10.1146/annurev-genom-010121-000001', '2021-01-01', 'free'],
            'Biomedical Engineering 2020 not free' => ['10.1146/annurev-bioeng-010121-000001', '2020-12-31', null],
            'Biomedical Engineering 2021 free'     => ['10.1146/annurev-bioeng-010121-000001', '2021-01-01', 'free'],
        ];
    }

    #[DataProvider('annualReviewsS2OAccessProvider')]
    public function testAnnualReviewsS2OAccess(string $doi, string $date, ?string $expected): void {
        $template = $this->make_citation('{{cite journal|doi=' . $doi . '|date=' . $date . '}}');
        $template->tidy_parameter('doi');
        $this->assertSame($expected, $template->get2('doi-access'));
    }

    public function testDoiConditionalYearRange_PublicHealthYearOnly_Free(): void {
        $text = '{{cite journal|doi=10.1146/annurev-publhealth-010117-000001|year=2017}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiConditionalYearRange_PublicHealthYearOnly2019_NotFree(): void {
        $text = '{{cite journal|doi=10.1146/annurev-publhealth-010117-000001|year=2019}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalYearRange_PublicHealthPublicationDate_Free(): void {
        $text = '{{cite journal|doi=10.1146/annurev-publhealth-010117-000001|publication-date=2017-06-01}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiConditionalAfterDate_ChasNoDate_NotFree(): void {
        $text = '{{cite journal|doi=10.1021/acs.chas.6c00007}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi-access'));
    }

    public function testDoiConditionalEmbargoMonths_PnasSevenMonthsOld_Free(): void {
        $text = '{{cite journal|doi=10.1073/pnas.0000000|date=' . date('F Y', strtotime('-7 months')) . '}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiConditionalAfterYear_EpjcSlash_Free(): void {
        $text = '{{cite journal|doi=10.1140/epjc/s10052-2015-0000-0|year=2015}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiFreePrefixEpjconf1140_Free(): void {
        $text = '{{cite journal|doi=10.1140/epjconf/e2009-00912-1}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiFreePrefixEpjconf1051_Free(): void {
        $text = '{{cite journal|doi=10.1051/epjconf/202429511013}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertSame('free', $template->get2('doi-access'));
    }

    public function testDoiFreePrefixDetected(): void {
        $doi_t = new Template();
        $doi_t->parse_text('{{doi|10.1186/s12915-020-00940-y}}');
        $doi_t->set_free_doi_access();
        $this->assertSame('free', $doi_t->get2('doi-access'));
        $this->assertStringContainsString('10.1186/s12915-020-00940-y|doi-access=free', $doi_t->parsed_text());
    }

    public function testDoiInlineFreePrefixDetected(): void {
        $doi_t = new Template();
        $doi_t->parse_text('{{doi-inline|10.1186/s12915-020-00940-y|Title}}');
        $doi_t->set_free_doi_access();
        $this->assertSame('free', $doi_t->get2('doi-access'));
        $this->assertStringContainsString('10.1186/s12915-020-00940-y|Title|doi-access=free', $doi_t->parsed_text());
    }

    /**
     * @param string $doi
     * @param list<int> $parts
     */
    private static function standalone_doi_record(string $doi, array $parts): object {
        return (object) [
            'DOI' => $doi,
            'published' => (object) ['date-parts' => [$parts]],
        ];
    }

    /** @return array<string, array{string, ?object, string, ?string}> */
    public static function standaloneDoiConditionalCases(): array {
        $pnas = '10.1073/pnas.0709951105';
        $pnas_text = '{{doi|' . $pnas . '}}';
        $pnas_free = '{{doi|' . $pnas . '|doi-access=free}}';
        $old = self::standalone_doi_record('10.1073/PNAS.0709951105', [2008, 7, 22]);
        $recent = self::standalone_doi_record($pnas, [(int) date('Y'), (int) date('n')]);
        $ambiguous = clone $old;
        $ambiguous->{'published-print'} = $recent->published;
        $recent_later = (object) ['DOI' => $pnas, 'published-print' => $recent->published];
        $five_months_ago = strtotime('first day of -5 months');
        $seven_months_ago = strtotime('first day of -7 months');
        $recent_later->{'published-online'} = (object) [
            'date-parts' => [[(int) date('Y', $seven_months_ago), (int) date('n', $seven_months_ago)]],
        ];
        $hbm = '10.1002/hbm.20131';
        $hbm_text = '{{doi|' . $hbm . '}}';
        $tnsre = '10.1109/tnsre.1234';
        $tnsre_text = '{{doi|' . $tnsre . '}}';
        $hindawi = '10.1155/123456';
        $hindawi_text = '{{doi|' . $hindawi . '}}';
        $annual = '10.1146/annurev-publhealth-1234';
        $annual_text = '{{doi|' . $annual . '}}';
        $jeb = '10.1242/jeb.123456';
        $jeb_text = '{{doi|' . $jeb . '}}';
        $eight_months_ago = strtotime('first day of -8 months');

        return [
            'original FlyNap spacing and alias' => [
                '{{ DOI |' . $pnas . '}}', $old, '{{ doi |' . $pnas . '|doi-access=free}}', $pnas,
            ],
            'leading whitespace' => [
                '{{doi| ' . $pnas . '}}', $old, '{{doi| ' . $pnas . '| doi-access=free}}', $pnas,
            ],
            'blank access field' => [
                '{{doi|' . $pnas . '|doi-access=}}', $old, $pnas_free, $pnas,
            ],
            'protected access field' => [
                '{{doi|' . $pnas . '|doi-access=((limited))}}', null,
                '{{doi|' . $pnas . '|doi-access=((limited))}}', null,
            ],
            'explicitly broken DOI' => [
                '{{doi|' . $pnas . '|doi-broken-date=2025-08-01}}', null,
                '{{doi|' . $pnas . '|doi-broken-date=2025-08-01}}', null,
            ],
            'inline title is not the DOI' => [
                '{{doi-inline|10.1234/example|' . $pnas . '}}', null,
                '{{doi-inline|10.1234/example|' . $pnas . '}}', null,
            ],
            'non-string identifier' => [
                $pnas_text, (object) ['DOI' => [$pnas], 'published' => $old->published], $pnas_text, $pnas,
            ],
            'issued conflicts with publication' => [
                $pnas_text, (object) ['DOI' => $pnas, 'published' => $old->published, 'issued' => $recent->published],
                $pnas_text, $pnas,
            ],
            'online only' => [
                $pnas_text, (object) ['DOI' => $pnas, 'published-online' => $old->published], $pnas_free, $pnas,
            ],
            'print only' => [
                $pnas_text, (object) ['DOI' => $pnas, 'published-print' => $old->published], $pnas_free, $pnas,
            ],
            'adjacent publication years both eligible' => [
                $pnas_text, (object) ['DOI' => $pnas, 'published-online' => $old->published,
                    'published-print' => (object) ['date-parts' => [[2009, 1]]]], $pnas_free, $pnas,
            ],
            'inconsistent old publication years' => [
                $pnas_text, (object) ['DOI' => $pnas, 'published-online' => $old->published,
                    'published-print' => (object) ['date-parts' => [[2012, 1]]]], $pnas_text, $pnas,
            ],
            'date range is ambiguous' => [
                $pnas_text, (object) ['DOI' => $pnas, 'published' => (object) ['date-parts' => [[2007], [2008]]]],
                $pnas_text, $pnas,
            ],
            'valid leap day' => [
                $pnas_text, self::standalone_doi_record($pnas, [2008, 2, 29]), $pnas_free, $pnas,
            ],
            'invalid leap day' => [
                $pnas_text, self::standalone_doi_record($pnas, [2009, 2, 29]), $pnas_text, $pnas,
            ],
            'empty date' => [$pnas_text, self::standalone_doi_record($pnas, []), $pnas_text, $pnas],
            'extra date part' => [
                $pnas_text, self::standalone_doi_record($pnas, [2008, 7, 22, 1]), $pnas_text, $pnas,
            ],
            'print and online straddle journal flip' => [
                $hbm_text, (object) ['DOI' => $hbm, 'published-online' => (object) ['date-parts' => [[2019, 12]]],
                    'published-print' => (object) ['date-parts' => [[2020, 1]]]], $hbm_text, $hbm,
            ],
            'legacy broken DOI alias' => [
                '{{doi|' . $pnas . '|doi-inactive-date=2015}}', null,
                '{{doi|' . $pnas . '|doi-inactive-date=2015}}', null,
            ],
            'markup in DOI' => [
                '{{doi|10.1073/pnas.<b>article</b>}}', null, '{{doi|10.1073/pnas.<b>article</b>}}', null,
            ],
            'publisher landing page' => ['{{doi|10.1073/pnas}}', null, '{{doi|10.1073/pnas}}', null],
            'reported PNAS DOI' => [$pnas_text, $old, $pnas_free, $pnas],
            'inline with display text' => [
                '{{doi-inline|' . $pnas . '|Article title}}', $old,
                '{{doi-inline|' . $pnas . '|Article title|doi-access=free}}', $pnas,
            ],
            'explicit numbered parameters out of order' => [
                '{{doi-inline|2=Article title|1=' . $pnas . '}}', $old,
                '{{doi-inline|2=Article title|1=' . $pnas . '|doi-access=free}}', $pnas,
            ],
            'existing restricted access upgraded once' => [
                '{{doi|' . $pnas . '|doi-access=limited}}', $old, $pnas_free, $pnas,
            ],
            'already free needs no lookup' => [$pnas_free, null, $pnas_free, null],
            'current month not free' => [$pnas_text, $recent, $pnas_text, $pnas],
            'recent article preserves existing access' => [
                '{{doi|' . $pnas . '|doi-access=limited}}', $recent,
                '{{doi|' . $pnas . '|doi-access=limited}}', $pnas,
            ],
            'year only old enough' => [
                $pnas_text, self::standalone_doi_record($pnas, [2008]), $pnas_free, $pnas,
            ],
            'year only current' => [
                $pnas_text, self::standalone_doi_record($pnas, [(int) date('Y')]), $pnas_text, $pnas,
            ],
            'five months ago' => [
                $pnas_text, self::standalone_doi_record($pnas, [
                    (int) date('Y', $five_months_ago), (int) date('n', $five_months_ago),
                ]), $pnas_text, $pnas,
            ],
            'seven months ago' => [
                $pnas_text, self::standalone_doi_record($pnas, [
                    (int) date('Y', $seven_months_ago), (int) date('n', $seven_months_ago),
                ]), $pnas_free, $pnas,
            ],
            'more recent print date is not yet free' => [$pnas_text, $recent_later, $pnas_text, $pnas],
            'contradictory years' => [$pnas_text, $ambiguous, $pnas_text, $pnas],
            'unavailable API' => [$pnas_text, null, $pnas_text, $pnas],
            'empty Crossref response' => [$pnas_text, new stdClass(), $pnas_text, $pnas],
            'mismatching DOI' => [
                $pnas_text, self::standalone_doi_record('10.1073/pnas.0000000', [2008]), $pnas_text, $pnas,
            ],
            'missing registered DOI' => [
                $pnas_text, (object) ['published' => $old->published], $pnas_text, $pnas,
            ],
            'registration date is not a publication date' => [
                $pnas_text, (object) ['DOI' => $pnas, 'created' => $old->published], $pnas_text, $pnas,
            ],
            'issued publication date fallback' => [
                $pnas_text, (object) ['DOI' => $pnas, 'issued' => $old->published], $pnas_free, $pnas,
            ],
            'malformed publication date' => [
                $pnas_text, self::standalone_doi_record($pnas, [2008, 2, 30]), $pnas_text, $pnas,
            ],
            'future publication date' => [
                $pnas_text, self::standalone_doi_record($pnas, [(int) date('Y') + 1]), $pnas_text, $pnas,
            ],
            'date parts must be integers' => [
                $pnas_text, (object) ['DOI' => $pnas, 'published' => (object) ['date-parts' => [['2008']]]],
                $pnas_text, $pnas,
            ],
            'date with missing parts' => [
                $pnas_text, (object) ['DOI' => $pnas, 'published' => new stdClass()], $pnas_text, $pnas,
            ],
            'malformed publication date does not fall back to issued' => [
                $pnas_text, (object) ['DOI' => $pnas, 'published' => null, 'issued' => $old->published],
                $pnas_text, $pnas,
            ],
            'Hindawi before free year' => [
                $hindawi_text, self::standalone_doi_record($hindawi, [2006]), $hindawi_text, $hindawi,
            ],
            'Hindawi after free year' => [
                $hindawi_text, self::standalone_doi_record($hindawi, [2007]),
                '{{doi|' . $hindawi . '|doi-access=free}}', $hindawi,
            ],
            'HBM before flip' => [$hbm_text, self::standalone_doi_record($hbm, [2019]), $hbm_text, $hbm],
            'HBM year-only after first-of-year flip' => [
                $hbm_text, self::standalone_doi_record($hbm, [2020]), '{{doi|' . $hbm . '|doi-access=free}}', $hbm,
            ],
            'IEEE mid-year flip with year only' => [
                $tnsre_text, self::standalone_doi_record($tnsre, [2020]), $tnsre_text, $tnsre,
            ],
            'IEEE mid-year flip with month' => [
                $tnsre_text, self::standalone_doi_record($tnsre, [2020, 7]),
                '{{doi|' . $tnsre . '|doi-access=free}}', $tnsre,
            ],
            'Annual Review year range' => [
                $annual_text, self::standalone_doi_record($annual, [2017]),
                '{{doi|' . $annual . '|doi-access=free}}', $annual,
            ],
            'Annual Review gap between rules' => [
                $annual_text, self::standalone_doi_record($annual, [2019]), $annual_text, $annual,
            ],
            'Annual Review overlapping prefixes' => [
                $annual_text, self::standalone_doi_record($annual, [2020]),
                '{{doi|' . $annual . '|doi-access=free}}', $annual,
            ],
            'JEB twelve-month embargo still active' => [
                $jeb_text, self::standalone_doi_record($jeb, [
                    (int) date('Y', $eight_months_ago), (int) date('n', $eight_months_ago),
                ]), $jeb_text, $jeb,
            ],
            'JEB twelve-month embargo elapsed' => [
                $jeb_text, self::standalone_doi_record($jeb, [2010]),
                '{{doi|' . $jeb . '|doi-access=free}}', $jeb,
            ],
            'unconditional DOI needs no lookup' => [
                '{{doi|10.1371/journal.pone.0070414}}', null,
                '{{doi|10.1371/journal.pone.0070414|doi-access=free}}', null,
            ],
            'unmatched prefix needs no lookup' => [
                '{{doi|10.1234/nonfree-example}}', null, '{{doi|10.1234/nonfree-example}}', null,
            ],
            'missing DOI needs no lookup' => ['{{doi|2=Title}}', null, '{{doi|2=Title}}', null],
            'invalid DOI needs no lookup' => [
                '{{doi|10.1073/pnas. broken}}', null, '{{doi|10.1073/pnas. broken}}', null,
            ],
        ];
    }

    #[DataProvider('standaloneDoiConditionalCases')]
    public function testStandaloneDoiConditionalAccess(string $text, ?object $record, string $expected,
        ?string $requested_doi): void {
        $lookups = [];
        $this->with_function_stubs([
            'query_crossref_newapi' => static function (string $doi) use (&$lookups, $record): ?object {
                $lookups[] = $doi;
                return $record;
            },
        ], function () use ($text, $expected, $requested_doi, &$lookups): void {
            $template = new Template();
            $template->parse_text($text);
            $template->set_free_doi_access();
            $this->assertSame($expected, $template->parsed_text());
            $this->assertSame($requested_doi === null ? [] : [$requested_doi], $lookups);
        });
    }

    public function testStandaloneDoiDoesNotPreventInlineTitleExtraction(): void {
        $doi = '10.1073/pnas.0709951105';
        $this->with_function_stubs([
            'query_crossref_newapi' => self::standalone_doi_record($doi, [2008, 7, 22]),
            'doi_works' => true,
            'doi_active' => true,
            'query_doi_api' => null,
            'expand_by_doi' => null,
            'get_doi_from_crossref' => null,
            'get_doi_from_semanticscholar' => null,
            'find_pmid' => null,
            'expand_by_adsabs' => null,
            'get_open_access_url' => null,
        ], function () use ($doi): void {
            $inline = '{{doi-inline|' . $doi . '|Circulating blood cells}}';
            $text = '{{cite journal|title=' . $inline . '|journal=Example Journal|year=2008|doi=' . $doi . '}}';
            $result = $this->process_page($text . ' Also ' . $inline)->parsed_text();
            $this->assertStringContainsString('|title=Circulating blood cells', $result);
            $this->assertStringContainsString('|doi=' . $doi, $result);
            $this->assertStringEndsWith('Also {{doi-inline|' . $doi . '|Circulating blood cells|doi-access=free}}', $result);
        });
    }

    public function testStandaloneDoiSkipsProtectedPageContent(): void {
        $text = '<nowiki>{{doi|10.1073/pnas.0709951105}}</nowiki> <!-- {{doi-inline|10.1073/pnas.0709951105|Title}} -->';
        $this->with_function_stubs([
            'query_crossref_newapi' => static function (): never {
                throw new LogicException('Unexpected Crossref lookup for protected text');
            },
        ], function () use ($text): void {
            $this->assertSame($text, $this->process_page($text)->parsed_text());
        });
    }

    public function testStandaloneDoiConditionalAccessPageCache(): void {
        $pnas = '10.1073/pnas.0709951105';
        $unavailable = '10.1073/pnas.0000000';
        $lookups = [];
        $record = self::standalone_doi_record($pnas, [2008, 7, 22]);
        $this->with_function_stubs([
            'query_crossref_newapi' => static function (string $doi) use (&$lookups, $pnas, $record): ?object {
                $lookups[] = $doi;
                return $doi === $pnas ? $record : null;
            },
        ], function () use ($pnas, $unavailable, &$lookups): void {
            $upper = mb_strtoupper($pnas);
            $text = '{{doi|' . $pnas . '}} and {{doi-inline|' . $upper . '|Article title}}; ' .
                '{{doi|' . $unavailable . '}} and {{doi-inline|' . $unavailable . '|Other title}}.';
            $expected = '{{doi|' . $pnas . '|doi-access=free}} and {{doi-inline|' . $upper .
                '|Article title|doi-access=free}}; {{doi|' . $unavailable . '}} and {{doi-inline|' .
                $unavailable . '|Other title}}.';
            $this->assertSame($expected, $this->process_page($text)->parsed_text());
            $this->assertSame([$pnas, $unavailable], $lookups);
            $lookups = [];
            // A failed lookup is cached only within the current page.
            $this->assertSame($expected, $this->process_page($expected)->parsed_text());
            $this->assertSame([$unavailable], $lookups);
        });
    }

    public function testDoiFreePrefixPreservesLeadingSpace(): void {
        $doi_t = new Template();
        $doi_t->parse_text('{{doi| 10.1186/s12915-020-00940-y}}');
        $doi_t->set_free_doi_access();
        $this->assertSame('free', $doi_t->get2('doi-access'));
        $this->assertStringContainsString('10.1186/s12915-020-00940-y| doi-access=free', $doi_t->parsed_text());
    }

    public function testDoiFreePrefixDoesNotDuplicateExistingAccess(): void {
        $doi_t = new Template();
        $doi_t->parse_text('{{doi|10.1186/s12915-020-00940-y|doi-access=free}}');
        $doi_t->set_free_doi_access();
        $this->assertSame(1, mb_substr_count($doi_t->parsed_text(), 'doi-access=free'));
        $this->assertSame('free', $doi_t->get2('doi-access'));
    }

    public function testDoiFreePrefixUpgradesExistingRestrictedAccess(): void {
        $doi_t = new Template();
        $doi_t->parse_text('{{doi|10.1186/s12915-020-00940-y|doi-access=limited}}');
        $doi_t->set_free_doi_access();
        $this->assertSame('free', $doi_t->get2('doi-access'));
        $this->assertSame(1, mb_substr_count($doi_t->parsed_text(), 'doi-access='));
    }

    public function testDoiNonFreePrefixNotDetected(): void {
        $doi_t = new Template();
        $doi_t->parse_text('{{doi|10.1234/nonfree-example}}');
        $doi_t->set_free_doi_access();
        $this->assertNull($doi_t->get2('doi-access'));
    }

    public function testOpenAccessRemoved(): void {
        $text = '{{cite journal|title=Test|doi=10.1234/example|open-access=yes}}';
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('open-access'));
        $this->assertNull($template->get2('osti-access'));
    }

    public function testOpenAccessRemovedWithoutDoi(): void {
        $text = '{{cite journal|title=Test|open-access=yes}}';
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('open-access'));
    }

    private function tidy_issue(string $text): Template {
        $template = $this->make_citation($text);
        $template->tidy_parameter('issue');
        return $template;
    }

    public function testAnnualReviewCellBiologySkipsOnlyImportedIssueOne(): void {
        $template = $this->make_citation('{{cite journal|doi=10.1146/annurev-cellbio-012624-031419|volume=40}}');
        $this->assertFalse($template->add_if_new('issue', '1', 'crossref'));
        $this->assertFalse($template->add_if_new('number', '1', 'crossref'));
        $this->assertNull($template->get2('issue'));
        $this->assertNull($template->get2('number'));
        $this->assertTrue($template->add_if_new('issue', '2', 'crossref'));
        $this->assertSame('2', $template->get2('issue'));
        $this->assertSame('40', $template->get2('volume'));

        $template = $this->make_citation('{{cite journal|journal=Example Quarterly|volume=40}}');
        $this->assertTrue($template->add_if_new('issue', '1', 'entrez'));
        $this->assertSame('1', $template->get2('issue'));
    }

    public function testAnnualReviewBogusIssueVolumePresent(): void {
        $t = $this->tidy_issue('{{Cite journal|volume=62|issue=Volume 62, 2024|journal=Annual Review of Astronomy and Astrophysics}}');
        $this->assertNull($t->get2('issue'));
        $this->assertSame('62', $t->get2('volume'));
    }

    public function testAnnualReviewBogusIssueVolumeAbsent(): void {
        $t = $this->tidy_issue('{{Cite journal|issue=Volume 62, 2024|journal=Annual Review of Astronomy and Astrophysics}}');
        $this->assertNull($t->get2('issue'));
        $this->assertSame('62', $t->get2('volume'));
    }

    public function testAnnualReviewBogusIssueCaseInsensitive(): void {
        $t = $this->tidy_issue('{{Cite journal|volume=62|issue=volume 62, 2024|journal=Annual Review of Astronomy and Astrophysics}}');
        $this->assertNull($t->get2('issue'));
        $this->assertSame('62', $t->get2('volume'));
    }

    public function testAnnualReviewBogusIssueNoComma(): void {
        $t = $this->tidy_issue('{{Cite journal|volume=62|issue=Volume 62 2024|journal=Annual Review of Astronomy and Astrophysics}}');
        $this->assertNull($t->get2('issue'));
        $this->assertSame('62', $t->get2('volume'));
    }

    public function testAnnualReviewBogusIssueImplausibleYearNotRemoved(): void {
        $t = $this->tidy_issue('{{Cite journal|volume=62|issue=Volume 62, 0001|journal=Annual Review of Astronomy and Astrophysics}}');
        $this->assertSame('Volume 62, 0001', $t->get2('issue'));
        $this->assertSame('62', $t->get2('volume'));
    }

    public function testPageDisplayAuthorsPreventsRogueEtal(): void {
        Template::$page_display_authors = '3';
        $text = '{{cite journal |last1=Smith |last2=et al. }}';
        $template = $this->make_citation($text);
        $template->fix_rogue_etal();
        $this->assertNull($template->get2('display-authors'));
        Template::$page_display_authors = '';
    }

    public function testPageDisplayAuthorsPreventsHandleEtal(): void {
        Template::$page_display_authors = '3';
        $text = '{{cite web|authors=Joe et al.}}';
        $template = $this->make_citation($text);
        $template->handle_et_al();
        $this->assertNull($template->get2('display-authors'));
        Template::$page_display_authors = '';
    }

    public function testPageDisplayAuthorsUnsetStillSetsEtal(): void {
        Template::$page_display_authors = '';
        $text = '{{cite web|authors=Joe et al.}}';
        $template = $this->make_citation($text);
        $template->handle_et_al();
        $this->assertSame('etal', $template->get2('display-authors'));
    }

    public function testCookieAbsentCiteWebIsRebuiltFromDoi(): void {
        HandleCache::$cache_good['10.9999/cookie.1'] = true;
        HandleCache::$cache_active['10.9999/cookie.1'] = true;
        $text = '{{cite web |title=Sage Journals: Discover world-class research |url=https://journals.sagepub.com/action/cookieAbsent |access-date=2026-09-03 |website=Sage Journals |doi=10.9999/cookie.1 |pmid=12345 |ref=none}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertNull($template->get2('url'));
        $this->assertNull($template->get2('title'));
        $this->assertNull($template->get2('website'));
        $this->assertNull($template->get2('access-date'));
        $this->assertSame('10.9999/cookie.1', $template->get2('doi'));
        $this->assertSame('12345', $template->get2('pmid'));
        $this->assertSame('none', $template->get2('ref'));
    }

    public function testCookieAbsentDoiWithQuerySuffixIsCleaned(): void {
        HandleCache::$cache_good['10.9999/cookie.2'] = true;
        HandleCache::$cache_active['10.9999/cookie.2'] = true;
        $text = '{{cite web |title=Sage Journals: Discover world-class research |url=https://journals.sagepub.com/action/cookieAbsent |website=Sage Journals |doi=10.9999/cookie.2?download=true}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('10.9999/cookie.2', $template->get2('doi'));
        $this->assertNull($template->get2('title'));
        $this->assertNull($template->get2('url'));
    }

    public function testCookieAbsentDoiWithFragmentSuffixIsCleaned(): void {
        HandleCache::$cache_good['10.9999/cookie.3'] = true;
        HandleCache::$cache_active['10.9999/cookie.3'] = true;
        $text = '{{cite web |title=Sage Journals: Discover world-class research |url=https://journals.sagepub.com/action/cookieAbsent |website=Sage Journals |doi=10.9999/cookie.3#d1e139}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('10.9999/cookie.3', $template->get2('doi'));
        $this->assertNull($template->get2('title'));
        $this->assertNull($template->get2('url'));
    }

    public function testCookieAbsentKeepsLegalAmpersandInDoi(): void {
        HandleCache::$cache_good['10.9999/cookie.17&part=2'] = true;
        HandleCache::$cache_active['10.9999/cookie.17&part=2'] = true;
        $text = '{{cite web |title=Sage Journals: Discover world-class research |url=https://journals.sagepub.com/action/cookieAbsent |website=Sage Journals |doi=10.9999/cookie.17&part=2}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('10.9999/cookie.17&part=2', $template->get2('doi'));
        $this->assertNull($template->get2('title'));
        $this->assertNull($template->get2('url'));
    }

    public function testCookieAbsentWithoutDoiIsUntouched(): void {
        $text = '{{cite web |title=Science |url=https://www.science.org/action/cookieAbsent |website=AAAS}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('https://www.science.org/action/cookieAbsent', $template->get2('url'));
        $this->assertSame('Science', $template->get2('title'));
    }

    public function testCookieAbsentWithDeadDoiIsUntouched(): void {
        HandleCache::$cache_hdl_bad['10.9999/cookie.4'] = true;
        $text = '{{cite web |title=Sage Journals: Discover world-class research |url=https://journals.sagepub.com/action/cookieAbsent |website=Sage Journals |doi=10.9999/cookie.4}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertNotNull($template->get2('url'));
        $this->assertNotNull($template->get2('title'));
    }

    public function testCookieAbsentDropsAccessWithoutBase(): void {
        HandleCache::$cache_good['10.9999/cookie.5'] = true;
        HandleCache::$cache_active['10.9999/cookie.5'] = true;
        $text = '{{cite web |title=Sage Journals: Discover world-class research |url=https://journals.sagepub.com/action/cookieAbsent |hdl-access=free |doi=10.9999/cookie.5}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertNull($template->get2('hdl-access'));
        $this->assertSame('10.9999/cookie.5', $template->get2('doi'));
    }

    public function testCookieAbsentPreservesIdentifiersAndAccess(): void {
        HandleCache::$cache_good['10.9999/cookie.6'] = true;
        HandleCache::$cache_active['10.9999/cookie.6'] = true;
        $text = '{{cite web |title=Sage Journals: Discover world-class research |url=https://journals.sagepub.com/action/cookieAbsent |doi=10.9999/cookie.6 |pmid=12345678 |pmc=1234567 |hdl=1234/5678 |hdl-access=free |bibcode=2020ApJ...123....1A |jstor=12345 |jstor-access=free |osti=12345 |osti-access=free |ol=OL123456M |ol-access=free |s2cid=789 |ssrn=12345}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('1234/5678', $template->get2('hdl'));
        $this->assertSame('free', $template->get2('hdl-access'));
        $this->assertSame('2020ApJ...123....1A', $template->get2('bibcode'));
        $this->assertSame('12345', $template->get2('jstor'));
        $this->assertSame('12345', $template->get2('osti'));
        $this->assertSame('OL123456M', $template->get2('ol'));
        $this->assertSame('789', $template->get2('s2cid'));
        $this->assertSame('12345', $template->get2('ssrn'));
        $this->assertSame('12345678', $template->get2('pmid'));
        $this->assertSame('1234567', $template->get2('pmc'));
    }

    public function testCookieAbsentDropsPmcEmbargoWithoutPmc(): void {
        HandleCache::$cache_good['10.9999/cookie.7'] = true;
        HandleCache::$cache_active['10.9999/cookie.7'] = true;
        $text = '{{cite web |title=Sage Journals: Discover world-class research |url=https://journals.sagepub.com/action/cookieAbsent |pmc-embargo-date=2030-01-01 |doi=10.9999/cookie.7}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertNull($template->get2('pmc-embargo-date'));
    }

    public function testCookieAbsentKeepsPmcEmbargoWithPmc(): void {
        HandleCache::$cache_good['10.9999/cookie.8'] = true;
        HandleCache::$cache_active['10.9999/cookie.8'] = true;
        $text = '{{cite web |title=Sage Journals: Discover world-class research |url=https://journals.sagepub.com/action/cookieAbsent |pmc=1234567 |pmc-embargo-date=2030-01-01 |doi=10.9999/cookie.8}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('1234567', $template->get2('pmc'));
        $this->assertSame('2030-01-01', $template->get2('pmc-embargo-date'));
    }

    public function testCookieAbsentInArchiveUrlTriggers(): void {
        HandleCache::$cache_good['10.9999/cookie.9'] = true;
        HandleCache::$cache_active['10.9999/cookie.9'] = true;
        $text = '{{cite web |title=Sage Journals: Discover world-class research |url=https://example.test/article |archive-url=https://web.archive.org/web/20200101/https://journals.sagepub.com/action/cookieAbsent |archive-date=2020-01-01 |website=Sage Journals |doi=10.9999/cookie.9}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertNull($template->get2('archive-url'));
        $this->assertNull($template->get2('url'));
        $this->assertSame('10.9999/cookie.9', $template->get2('doi'));
    }

    public function testCookieAbsentInTitleTriggers(): void {
        HandleCache::$cache_good['10.9999/cookie.10'] = true;
        HandleCache::$cache_active['10.9999/cookie.10'] = true;
        $text = '{{cite web |title=https://www.nejm.org/action/cookieAbsent |website=NEJM |doi=10.9999/cookie.10}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertNull($template->get2('title'));
        $this->assertNull($template->get2('website'));
        $this->assertSame('10.9999/cookie.10', $template->get2('doi'));
    }

    public function testCookieAbsentChapterUrlIsNotResurrectedAsUrl(): void {
        HandleCache::$cache_good['10.9999/cookie.12'] = true;
        HandleCache::$cache_active['10.9999/cookie.12'] = true;
        $text = '{{cite book |chapter=Introduction |chapter-url=https://link.springer.com/action/cookieAbsent |title=The Book |isbn=978-0-306-40615-7 |doi=10.9999/cookie.12}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('10.9999/cookie.12', $template->get2('doi'));
        $this->assertNull($template->get2('url'));
        $this->assertNull($template->get2('chapter-url'));
        $this->assertNull($template->get2('chapter'));
        $this->assertNull($template->get2('isbn'));
    }

    public function testCookieAbsentWebsiteIsNotResurrectedAsWorkForBad1093Doi(): void {
        HandleCache::$cache_good['10.1093/cookieabsenttest/x'] = true;
        HandleCache::$cache_active['10.1093/cookieabsenttest/x'] = true;
        $text = '{{cite web |title=Sage Journals: Discover world-class research |url=https://journals.sagepub.com/action/cookieAbsent |website=Example Site |via=Publisher |doi=10.1093/cookieabsenttest/x}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('10.1093/cookieabsenttest/x', $template->get2('doi'));
        $this->assertNull($template->get2('url'));
        $this->assertNull($template->get2('website'));
        $this->assertNull($template->get2('via'));
        $this->assertNull($template->get2('work'));
    }

    public function testCookieAbsentOnlyInCommentDoesNotTrigger(): void {
        HandleCache::$cache_good['10.9999/cookie.14'] = true;
        HandleCache::$cache_active['10.9999/cookie.14'] = true;
        $text = '{{cite web |title=Real title |url=https://example.test/article<!-- cookieAbsent backup link --> |doi=10.9999/cookie.14}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('Real title', $template->get2('title'));
        $this->assertSame('https://example.test/article<!-- cookieAbsent backup link -->', $template->get2('url'));
    }

    public function testCookieAbsentUppercaseParametersAreCleaned(): void {
        HandleCache::$cache_good['10.9999/cookie.15'] = true;
        HandleCache::$cache_active['10.9999/cookie.15'] = true;
        $text = '{{cite web |Title=Sage Journals: Discover world-class research |URL=https://journals.sagepub.com/action/cookieAbsent |DOI=10.9999/cookie.15}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('10.9999/cookie.15', $template->get2('doi'));
        $this->assertNull($template->get2('title'));
        $this->assertNull($template->get2('url'));
    }

    public function testCookieAbsentIssnOnlyDoiIsUntouched(): void {
        HandleCache::$cache_good['10.9999/(ISSN)1234-5678'] = true;
        HandleCache::$cache_active['10.9999/(ISSN)1234-5678'] = true;
        $text = '{{cite web |title=Sage Journals: Discover world-class research |url=https://journals.sagepub.com/action/cookieAbsent |doi=10.9999/(ISSN)1234-5678}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertNotNull($template->get2('url'));
        $this->assertNotNull($template->get2('title'));
    }

    public function testCookieAbsentBadDoiArrayEntryIsUntouched(): void {
        HandleCache::$cache_good['10.1126/science'] = true;
        HandleCache::$cache_active['10.1126/science'] = true;
        $text = '{{cite web |title=Sage Journals: Discover world-class research |url=https://journals.sagepub.com/action/cookieAbsent |doi=10.1126/science}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertNotNull($template->get2('url'));
        $this->assertNotNull($template->get2('title'));
    }

    public function testCookieAbsentJstorDoiIsUntouched(): void {
        HandleCache::$cache_good['10.2307/41166371'] = true;
        HandleCache::$cache_active['10.2307/41166371'] = true;
        $text = '{{cite web |title=On JSTOR |url=https://www.jstor.org/action/cookieAbsent |doi=10.2307/41166371}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertNotNull($template->get2('url'));
        $this->assertNotNull($template->get2('title'));
    }

    public function testCookieAbsentWithNonCrossrefDoiIsUntouched(): void {
        HandleCache::$cache_good['10.9999/cookie.18'] = true;
        HandleCache::$cache_inactive['10.9999/cookie.18'] = true;
        $text = '{{cite web |title=Sage Journals: Discover world-class research |url=https://journals.sagepub.com/action/cookieAbsent |doi=10.9999/cookie.18}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertNotNull($template->get2('url'));
        $this->assertNotNull($template->get2('title'));
    }

    public function testCookieAbsentPreservesMixedCaseAccessDependencies(): void {
        HandleCache::$cache_good['10.9999/cookie.case'] = true;
        HandleCache::$cache_active['10.9999/cookie.case'] = true;
        $text = '{{cite journal |title=Sage Journals |url=https://journals.sagepub.com/action/cookieAbsent |DOI=10.9999/cookie.case |DOI-access=free |PMC=1234567 |pmc-embargo-date=2030-01-01}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('10.9999/cookie.case', $template->get2('doi'));
        $this->assertSame('free', $template->get2('doi-access'));
        $this->assertSame('1234567', $template->get2('pmc'));
        $this->assertSame('2030-01-01', $template->get2('pmc-embargo-date'));
        $this->assertNull($template->get2('title'));
        $this->assertNull($template->get2('url'));
    }

    public function testCookieAbsentInLaterDuplicateUrlTriggers(): void {
        HandleCache::$cache_good['10.9999/cookie.duplicate'] = true;
        HandleCache::$cache_active['10.9999/cookie.duplicate'] = true;
        $text = '{{cite web |title=Sage Journals |url=https://example.test/article |url=https://journals.sagepub.com/action/cookieAbsent |doi=10.9999/cookie.duplicate}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertNull($template->get2('url'));
        $this->assertSame('10.9999/cookie.duplicate', $template->get2('doi'));
    }

    public function testCookieAbsentProseDoesNotTrigger(): void {
        HandleCache::$cache_good['10.9999/cookie.prose'] = true;
        HandleCache::$cache_active['10.9999/cookie.prose'] = true;
        $text = '{{cite web |title=Handling cookieAbsent sessions |url=https://example.test/article |doi=10.9999/cookie.prose}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('Handling cookieAbsent sessions', $template->get2('title'));
        $this->assertSame('https://example.test/article', $template->get2('url'));
    }

    public function testCookieAbsentEntryurlTriggers(): void {
        HandleCache::$cache_good['10.9999/cookie.entryurl'] = true;
        HandleCache::$cache_active['10.9999/cookie.entryurl'] = true;
        $text = '{{cite book |title=Book |entryurl=https://journals.sagepub.com/action/cookieAbsent |doi=10.9999/cookie.entryurl}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertNull($template->get2('entryurl'));
        $this->assertNull($template->get2('title'));
        $this->assertSame('10.9999/cookie.entryurl', $template->get2('doi'));
    }

    public function testCookieAbsentUrlValuedWebsiteTriggers(): void {
        HandleCache::$cache_good['10.9999/cookie.website'] = true;
        HandleCache::$cache_active['10.9999/cookie.website'] = true;
        $text = '{{cite web |title=Sage Journals |website=https://journals.sagepub.com/action/cookieAbsent |doi=10.9999/cookie.website}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertNull($template->get2('website'));
        $this->assertNull($template->get2('title'));
        $this->assertSame('10.9999/cookie.website', $template->get2('doi'));
    }

    public function testCookieAbsentFailedRebuildRestoresOriginalCitation(): void {
        HandleCache::$cache_good['10.9999/cookie.restore'] = true;
        HandleCache::$cache_active['10.9999/cookie.restore'] = true;
        $text = '{{cite web |title=Original title |url=https://journals.sagepub.com/action/cookieAbsent |website=Sage Journals |doi=10.9999/cookie.restore}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $template->add('publisher', 'Sage');
        $template->change_name_to('cite document', true, true);
        $this->assertSame('cite document', $template->wikiname());
        $template->finalize_cookie_absent_citation();
        $this->assertSame('Original title', $template->get2('title'));
        $this->assertSame('https://journals.sagepub.com/action/cookieAbsent', $template->get2('url'));
        $this->assertSame('Sage Journals', $template->get2('website'));
        $this->assertSame('cite web', $template->wikiname());
    }

    public function testCookieAbsentRepeatedFinalizationIsStable(): void {
        HandleCache::$cache_good['10.9999/cookie.repeat'] = true;
        HandleCache::$cache_active['10.9999/cookie.repeat'] = true;
        $text = '{{cite web |title=Original title |url=https://journals.sagepub.com/action/cookieAbsent |website=Sage Journals |doi=10.9999/cookie.repeat}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $template->finalize_cookie_absent_citation();
        $template->finalize_cookie_absent_citation();
        $this->assertSame('Original title', $template->get2('title'));
        $this->assertSame('https://journals.sagepub.com/action/cookieAbsent', $template->get2('url'));
        $this->assertSame('Sage Journals', $template->get2('website'));
        $this->assertSame('cite web', $template->wikiname());
    }

    public function testCookieAbsentSuccessfulRebuildIsCommitted(): void {
        HandleCache::$cache_good['10.9999/cookie.commit'] = true;
        HandleCache::$cache_active['10.9999/cookie.commit'] = true;
        $text = '{{cite web |title=Sage Journals: Discover world-class research |url=https://journals.sagepub.com/action/cookieAbsent |website=Sage Journals |doi=10.9999/cookie.commit}}';
        $template = $this->make_citation($text);
        $template->last_searched_doi = '10.9999/cookie.commit';
        $template->prepare();
        $this->assertNull($template->get2('title'));
        $record = new SimpleXMLElement('<query><doi>10.9999/COOKIE.COMMIT</doi><article_title>Rebuilt title</article_title>' .
            '<journal_title>Rebuilt Journal</journal_title><contributors/></query>');
        $this->assertTrue(uopz_set_return('query_crossref', $record));
        $this->assertTrue(uopz_set_return('query_crossref_newapi', (object) [
            'DOI' => '10.9999/wrong-record',
            'title' => ['Title from another work'],
        ]));
        try {
            $templates = [$template];
            query_doi_api(['10.9999/cookie.commit'], $templates);
        } finally {
            $this->assertTrue(uopz_unset_return('query_crossref_newapi'));
            $this->assertTrue(uopz_unset_return('query_crossref'));
        }
        $this->assertSame('Rebuilt title', $template->get2('title'));
        $this->assertSame('Rebuilt Journal', $template->get2('journal'));
        $this->assertSame('10.9999/cookie.commit', $template->get2('doi'));
        $this->assertNull($template->get2('url'));
        $this->assertNull($template->get2('website'));
        $template->finalize_cookie_absent_citation();
        $this->assertSame('Rebuilt title', $template->get2('title'));
        $this->assertTrue($template->modifications()['cookie_absent']);
    }

    public function testCookieAbsentConflictingDoisLeavesCitationUntouched(): void {
        HandleCache::$cache_good['10.9999/cookie.conflict.a'] = true;
        HandleCache::$cache_active['10.9999/cookie.conflict.a'] = true;
        HandleCache::$cache_good['10.9999/cookie.conflict.b'] = true;
        HandleCache::$cache_active['10.9999/cookie.conflict.b'] = true;
        $text = '{{cite web |title=Sage Journals |url=https://journals.sagepub.com/action/cookieAbsent |doi=10.9999/cookie.conflict.a |doi=10.9999/cookie.conflict.b}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('https://journals.sagepub.com/action/cookieAbsent', $template->get2('url'));
        $this->assertSame('Sage Journals', $template->get2('title'));
    }

    public function testCookieAbsentPathSuffixDoesNotTrigger(): void {
        HandleCache::$cache_good['10.9999/cookie.suffix'] = true;
        HandleCache::$cache_active['10.9999/cookie.suffix'] = true;
        $text = '{{cite web |title=Sage Journals |url=https://journals.sagepub.com/action/cookieAbsentX |doi=10.9999/cookie.suffix}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('https://journals.sagepub.com/action/cookieAbsentX', $template->get2('url'));
        $this->assertSame('Sage Journals', $template->get2('title'));
    }

    public function testCookieAbsentUrlWithTrailingQueryTriggers(): void {
        HandleCache::$cache_good['10.9999/cookie.trailing'] = true;
        HandleCache::$cache_active['10.9999/cookie.trailing'] = true;
        $text = '{{cite web |title=Sage Journals |url=https://journals.sagepub.com/action/cookieAbsent?needAccess=true |doi=10.9999/cookie.trailing}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertNull($template->get2('url'));
        $this->assertNull($template->get2('title'));
        $this->assertSame('10.9999/cookie.trailing', $template->get2('doi'));
    }

    public function testCookieAbsentUrlWithSessionSuffixTriggers(): void {
        HandleCache::$cache_good['10.9999/cookie.session'] = true;
        HandleCache::$cache_active['10.9999/cookie.session'] = true;
        $text = '{{cite web |title=Sage Journals |url=https://journals.sagepub.com/action/cookieAbsent;jsessionid=ABC123 |doi=10.9999/cookie.session}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertNull($template->get2('url'));
        $this->assertNull($template->get2('title'));
        $this->assertSame('10.9999/cookie.session', $template->get2('doi'));
    }

    public function testCookieAbsentBarelyProcessedTemplateIsCleaned(): void {
        HandleCache::$cache_good['10.9999/cookie.thesis'] = true;
        HandleCache::$cache_active['10.9999/cookie.thesis'] = true;
        $text = '{{cite thesis |title=Sage Journals |url=https://journals.sagepub.com/action/cookieAbsent |doi=10.9999/cookie.thesis}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertNull($template->get2('url'));
        $this->assertNull($template->get2('title'));
        $this->assertSame('10.9999/cookie.thesis', $template->get2('doi'));
    }

    public function testCookieAbsentPreservesQuote(): void {
        HandleCache::$cache_good['10.9999/cookie.quote'] = true;
        HandleCache::$cache_active['10.9999/cookie.quote'] = true;
        $text = '{{cite web |title=Sage Journals |url=https://journals.sagepub.com/action/cookieAbsent |quote=Important finding |doi=10.9999/cookie.quote}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('Important finding', $template->get2('quote'));
        $this->assertNull($template->get2('title'));
        $this->assertNull($template->get2('url'));
        $this->assertSame('10.9999/cookie.quote', $template->get2('doi'));
    }

    public function testCookieAbsentResolvingFullDoiIsKeptAsIs(): void {
        HandleCache::$cache_hdl_bad['10.9999/cookie.fullfirst'] = true;
        HandleCache::$cache_good['10.9999/cookie.fullfirst?x=1'] = true;
        HandleCache::$cache_active['10.9999/cookie.fullfirst?x=1'] = true;
        $text = '{{cite web |title=Sage Journals |url=https://journals.sagepub.com/action/cookieAbsent |doi=10.9999/cookie.fullfirst?x=1}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('10.9999/cookie.fullfirst?x=1', $template->get2('doi'));
        $this->assertNull($template->get2('title'));
        $this->assertNull($template->get2('url'));
    }

    public function testCookieAbsentEquivalentDoisProceed(): void {
        HandleCache::$cache_good['10.9999/cookie.equiv'] = true;
        HandleCache::$cache_active['10.9999/cookie.equiv'] = true;
        HandleCache::$cache_good['10.9999/cookie.equiv?x=1'] = true;
        $text = '{{cite web |title=Sage Journals |url=https://journals.sagepub.com/action/cookieAbsent |doi=10.9999/cookie.equiv?x=1 |doi=10.9999/cookie.equiv}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('10.9999/cookie.equiv', $template->get2('doi'));
        $this->assertNull($template->get2('title'));
        $this->assertNull($template->get2('url'));
    }

    public function testCookieAbsentAuthorLossRestoresOriginal(): void {
        HandleCache::$cache_good['10.9999/cookie.authorloss'] = true;
        HandleCache::$cache_active['10.9999/cookie.authorloss'] = true;
        $text = '{{cite web |last1=Smith |first1=John |title=Sage Journals |url=https://journals.sagepub.com/action/cookieAbsent |doi=10.9999/cookie.authorloss}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $template->finalize_cookie_absent_citation();
        $this->assertSame('Smith', $template->get2('last1'));
        $this->assertSame('John', $template->get2('first1'));
        $this->assertSame('Sage Journals', $template->get2('title'));
        $this->assertSame('https://journals.sagepub.com/action/cookieAbsent', $template->get2('url'));
        $this->assertSame('cite web', $template->wikiname());
        $this->assertTrue($template->had_initial_author());
    }

    public function testCookieAbsentAuthoredRebuildIsCommitted(): void {
        HandleCache::$cache_good['10.9999/cookie.authored'] = true;
        HandleCache::$cache_active['10.9999/cookie.authored'] = true;
        $text = '{{cite web |last1=Smith |first1=John |title=Sage Journals |url=https://journals.sagepub.com/action/cookieAbsent |doi=10.9999/cookie.authored}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertFalse($template->had_initial_author());
        process_doi_json($template, '10.9999/cookie.authored', [
            'DOI' => '10.9999/cookie.authored',
            'type' => 'article-journal',
            'title' => 'Rebuilt title',
            'container-title' => 'Rebuilt Journal',
            'author' => [['family' => 'Smith', 'given' => 'John']],
        ]);
        $template->finalize_cookie_absent_citation();
        $this->assertSame('Rebuilt title', $template->get2('title'));
        $this->assertSame('Smith', $template->get2('last1'));
        $this->assertNull($template->get2('url'));
        $this->assertTrue($template->modifications()['cookie_absent']);
    }

    public function testCookieAbsentCannotBeRebuiltFromAnIndependentPmid(): void {
        $doi = '10.9999/cookie.independent';
        HandleCache::$cache_good[$doi] = true;
        HandleCache::$cache_active[$doi] = true;
        $url = 'https://journals.sagepub.com/action/cookieAbsent';
        $template = $this->prepare_citation('{{cite journal|title=Study of red flowers|last1=Smith|' .
            'journal=Original Journal|url=' . $url . '|doi=' . $doi . '|pmid=9876543}}');
        $record = new SimpleXMLElement('<eSummaryResult><DocSum><Id>9876543</Id>' .
            '<Item Name="Title">Different study from PubMed</Item><Item Name="FullJournalName">Other Journal</Item>' .
            '<Item Name="AuthorList"><Item Name="Author">Doe J</Item></Item></DocSum></eSummaryResult>');
        $this->assertTrue(uopz_set_return('query_crossref', null));
        $this->assertTrue(uopz_set_return('expand_doi_with_dx', null));
        $this->assertTrue(uopz_set_return('get_entrez_xml', $record));
        try {
            $templates = [$template];
            query_doi_api([$doi], $templates);
            query_pmid_api(['9876543'], $templates);
            $template->finalize_cookie_absent_citation();
        } finally {
            $this->assertTrue(uopz_unset_return('get_entrez_xml'));
            $this->assertTrue(uopz_unset_return('expand_doi_with_dx'));
            $this->assertTrue(uopz_unset_return('query_crossref'));
        }
        $this->assertSame($url, $template->get2('url'));
        $this->assertSame('Study of red flowers', $template->get2('title'));
        $this->assertSame('Smith', $template->get2('last1'));
        $this->assertFalse($template->modifications()['cookie_absent']);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function cookieAbsentConflictingMetadata(): iterable {
        yield 'wrong returned DOI' => ['10.9999/cookie.wrong', 'Study of red flowers', 'Smith'];
        yield 'different title' => ['10.9999/cookie.identity', 'History of early radio', 'Smith'];
        yield 'different author' => ['10.9999/cookie.identity', 'Study of red flowers', 'Doe'];
    }

    #[DataProvider('cookieAbsentConflictingMetadata')]
    public function testCookieAbsentRestoresOriginalWhenDoiMetadataConflicts(string $record_doi, string $title, string $surname): void {
        $doi = '10.9999/cookie.identity';
        HandleCache::$cache_good[$doi] = true;
        HandleCache::$cache_active[$doi] = true;
        $text = '{{cite journal|title=Study of red flowers|last1=Smith|journal=Original Journal|' .
            'url=https://journals.sagepub.com/action/cookieAbsent|doi=' . $doi . '}}';
        $template = $this->prepare_citation($text);
        process_doi_json($template, $doi, [
            'DOI' => $record_doi,
            'type' => 'article-journal',
            'title' => $title,
            'container-title' => 'Replacement Journal',
            'author' => [['family' => $surname, 'given' => 'John']],
        ]);
        $template->finalize_cookie_absent_citation();
        $this->assertSame($text, $template->parsed_text());
        $this->assertFalse($template->modifications()['cookie_absent']);
    }

    public function testCookieAbsentCleanupDoesNotRetargetTemplate(): void {
        HandleCache::$cache_good['10.1093/cookieabsenttest/retarget'] = true;
        HandleCache::$cache_active['10.1093/cookieabsenttest/retarget'] = true;
        $text = '{{cite web |title=Sage Journals |url=https://journals.sagepub.com/action/cookieAbsent |publisher=Sage |doi=10.1093/cookieabsenttest/retarget}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('cite web', $template->wikiname());
    }

    public function testNonCookieAbsentCitationUntouched(): void {
        HandleCache::$cache_good['10.9999/cookie.11'] = true;
        $text = '{{cite web |title=Example |url=https://example.test/article |website=Example |doi=10.9999/cookie.11}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertSame('https://example.test/article', $template->get2('url'));
        $this->assertSame('Example', $template->get2('title'));
    }

    public function testCookieAbsentWebarchiveTemplateUntouched(): void {
        $text = '{{Webarchive |url=https://web.archive.org/web/2020/https://journals.sagepub.com/action/cookieAbsent |date=2020-01-01}}';
        $template = $this->make_citation($text);
        $template->prepare();
        $this->assertNotNull($template->get2('url'));
    }

    public function testCookieAbsentCitationIsRebuiltAsJournal(): void {
        $text = '{{cite web |title=Sage Journals: Discover world-class research |url=https://journals.sagepub.com/action/cookieAbsent |access-date=2026-09-03 |website=Sage Journals |doi=10.1177/0145561320940115}}';
        $expanded = $this->process_citation($text);
        if ($expanded->get2('url') !== null) {
            $this->markTestSkipped('DOI look-up unavailable');
        }
        $this->assertSame('cite journal', $expanded->wikiname());
        $this->assertNotNull($expanded->get2('title'));
        $this->assertNotNull($expanded->get2('journal'));
        $this->assertNull($expanded->get2('website'));
        $this->assertNotSame('Sage Journals: Discover world-class research', $expanded->get2('title'));
    }
}
