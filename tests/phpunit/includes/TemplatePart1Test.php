<?php
declare(strict_types=1);

/*
 * Tests for Template.php
 */

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class TemplatePart1Test extends testBaseClass {

    public function testFirstCommonMistakeIsCorrected(): void {
        $template = $this->make_citation('{{cite journal|show-authors=3}}');
        $template->correct_param_mistakes();
        $this->assertSame('3', $template->get2('display-authors'));
        $this->assertNull($template->get2('show-authors'));
    }

    public function testLotsOfFloatersChecksJournal(): void {
        $text_in = '{{cite journal|isssue 3 volumee 5 | tittle Love|journall Dog|series Not mine today|chapte cows|this is random stuff | zauthor Joe }}';
        // Preserve journall Dog rather than treating the extra l as part of a journal value.
        $text_out = '{{cite journal| series=Not mine today |isssue 3 volumee 5 | tittle Love|journall Dog|chapte cows|this is random stuff | zauthor Joe }}';
        $prepared = $this->prepare_citation($text_in);
        $this->assertSame($text_out, $prepared->parsed_text());
    }

    public function testLotsOfFloatersCiteJournal9780306406157SetsIsbnTo9780306(): void {
        $text_in = "{{cite journal| 978-0-306-40615-7 }}";
        $prepared = $this->prepare_citation($text_in);
        $this->assertSame('978-0-306-40615-7', $prepared->get2('isbn'));
    }

    public function testLotsOfFloatersCiteJournal13Numbers(): void {
        $text_in = "{{cite journal| 123-4567-8901123 }}"; // 13 numbers
        $prepared = $this->prepare_citation($text_in);
        $this->assertSame($text_in, $prepared->parsed_text());
    }

    public function testLotsOfFloatersCiteJournal11Numbers(): void {
        $text_in = "{{cite journal| 12345678901 }}"; // 11 numbers
        $prepared = $this->prepare_citation($text_in);
        $this->assertSame($text_in, $prepared->parsed_text());
    }

    public function testLotsOfFloatersCiteJournalUrlCnnSetsAccessDateTo24November2020(): void {
        $text_in = "{{cite journal| url=http://www.cnn.com | accessdate 24 Nov 2020}}";
        $prepared = $this->prepare_citation($text_in);
        $this->assertSame('24 November 2020', $prepared->get2('access-date'));
        $this->assertNull($prepared->get2('accessdate'));
    }

    public function testLotsMagazinesCiteJournalJournalTheNewYorker(): void {
        $text_in = "{{cite journal| journal=The New Yorker}}";
        $prepared = $this->process_citation($text_in);
        $this->assertSame('{{cite magazine| magazine=The New Yorker}}', $prepared->parsed_text());
    }

    public function testLotsMagazinesCiteJournalPeriodicalTheEconomist(): void {
        $text_in = "{{cite journal| periodical=The Economist}}";
        $prepared = $this->process_citation($text_in);
        $this->assertSame('{{cite news| newspaper=The Economist}}', $prepared->parsed_text());
    }

    public function testParameterWithNoParametersChecksCiteWeb(): void {
        $text = "{{Cite web | text without equals sign  }}";
        $expanded = $this->process_citation($text);
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testParameterWithNoParametersChecksSpecialInput(): void {
        $text = "{{   No pipe }}";
        $expanded = $this->process_citation($text);
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testDashedTemplate(): void {
        $text = "{{cite_news}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("{{cite news}}", $expanded->parsed_text());
    }

    public function testTemplateConvertComplexCiteDocumentCiteDocument(): void {
        $text = "{{cite document}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("{{cite document}}", $expanded->parsed_text());
    }

    public function testTemplateConvertComplex2aa(): void {
        $text = "{{cite document|doi=XXX/978-XXX}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("cite document", $expanded->wikiname());
        $this->assertNotNull($expanded->get2('doi-broken-date')); // This one gets "move perm.." from dx.doi.org, and is bogus
    }

    public function testDOIsMovedStillOkay(): void { // This one gets "move perm.." from dx.doi.org, and works
        $text = "{{cite journal|doi=10.1016/j.chaos.2004.07.021|pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->}}";
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('doi-broken-date'));
    }

    public function testHDLnotBroken(): void {
        $text = "{{cite document|doi=20.1000/100|pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->}}";
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('doi-broken-date'));
    }

    public function testTemplateConvertComplexCiteDocumentCiteJournalConvertsToCiteJournal(): void {
        $text = "{{cite document|journal=X}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("cite journal", $expanded->wikiname());
    }

    public function testTemplateConvertComplex2bb(): void {
        $text = "{{cite document|newspaper=X}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("cite news", $expanded->wikiname());
    }

    public function testTemplateConvertComplex2bc(): void {
        $text = "{{cite document|chapter=X}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("cite book", $expanded->wikiname());
    }

    public function testTemplateConvertComplexCiteDocumentCiteDocumentResultCiteDocument(): void {
        $text = "{{Cite document}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("{{Cite document}}", $expanded->parsed_text());
    }

    public function testTemplateConvertComplex2cb(): void {
        $text = "{{Cite document|doi=XXX/978-XXX|pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("cite document", $expanded->wikiname());
    }

    public function testTemplateConvertComplex2cc(): void {
        $text = "{{Cite document|journal=X}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("cite journal", $expanded->wikiname());
    }

    public function testTemplateConvertComplex2cd(): void {
        $text = "{{Cite document|newspaper=X}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("cite news", $expanded->wikiname());
    }

    public function testTemplateConvertComplex2ce(): void {
        $text = "{{Cite document|chapter=X}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("cite book", $expanded->wikiname());
    }

    public function testPureGarbageCiteJournalTitleBloombergAreYouA(): void {
        $text = "{{cite journal|title=Bloomberg - Are you a robot?}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("{{cite journal}}", $expanded->parsed_text());
    }

    public function testPureGarbageCiteJournalTitleWaybackMachine(): void {
        $text = "{{cite journal|title=Wayback Machine}}";
        $expanded = $this->process_citation($text);
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testPureGarbageCiteJournalTitleWaybackMachineSetsTitle(): void {
        $text = "{{cite journal|title=Wayback Machine|archive-url=XXX}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('', $expanded->get2('title'));
    }

    public function testNoGoonUTF8(): void {
        $text = "{{cite news |date=びっくり１位 白鴎|title=阪神びっくり１位 白鴎大・大山、鉄人魂の持ち主だ|journal=鉄人魂}}";
        $expanded = $this->process_citation($text);
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testAddTitleSameAsWork(): void {
        $text = "{{Cite web|work=John Boy}}";
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('title', 'John boy'));
        $this->assertNull($expanded->get2('title'));
    }

    public function testTitleOfNoneCiteWebNone(): void {
        $text = "{{Cite web|title=none}}";// none is a magic flag
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('url', 'https://www.apple.com/'));
        $this->assertNull($expanded->get2('url'));
    }

    public function testTitleOfNoneCiteWebNoneTitleNone(): void {
        $text = "{{Cite web|title=None}}";
        $expanded = $this->make_citation($text); // None is not a magic flag
        $this->assertTrue($expanded->add_if_new('url', 'https://www.apple.com/'));
        $this->assertSame('https://www.apple.com/', $expanded->get2('url'));
    }

    public function testTitleLink(): void {
        $text = "{{Cite web|url=X}}";
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('title-link', 'x'));
        $text = "{{Cite web}}";
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('title-link', 'x'));
    }

    public function testAddAuthorAgain(): void {
        $text = "{{Cite web|last1=X}}";
        $expanded = $this->process_citation($text);
        $this->assertFalse($expanded->add_if_new('last1', 'Z'));
    }

    public function testAddAuthorAgainDiffRejectsCiteWebAuthor1(): void {
        $text = "{{Cite web|last1=X}}";
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('author1', 'Z'));
    }

    public function testAddAuthorAgainDiffRejectsAuthor1CiteWeb(): void {
        $text = "{{Cite web|author1=X}}";
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('last1', 'Z'));
    }

    public function testAddS2CIDAgain(): void {
        $text = "{{Cite web|S2CID=X}}";
        $expanded = $this->process_citation($text);
        $this->assertFalse($expanded->add_if_new('s2cid', 'Z'));
    }

    public function testDotInVolumeIssue(): void {
        $text = "{{Cite web|issue=1234.|volume=2341.}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('1234', $expanded->get2('issue'));
        $this->assertSame('2341', $expanded->get2('volume'));
    }

    public function testBadPMID(): void {
        $text = "{{Cite web|url=https://www.ncbi.nlm.nih.gov/pubmed/?term=Sainis%20KB%5BAuthor%5D&cauthor=true&cauthor_uid=19447493}}";
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('pmid'));
        $this->assertNull($expanded->get2('pmc'));
        $this->assertSame('https://pubmed.ncbi.nlm.nih.gov/?term=Sainis%20KB%5BAuthor%5D&cauthor=true&cauthor_uid=19447493', $expanded->get2('url'));
    }

    public function testJournal2Web(): void {
        $text = "{{Cite journal|journal=www.cnn.com}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('www.cnn.com', $expanded->get2('website'));
    }

    public function testCleanUpTemplatesCitewebCiteWeb(): void {
        $text = "{{Citeweb}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("{{Cite web}}", $expanded->parsed_text());
        $text = "{{citeweb}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("{{cite web}}", $expanded->parsed_text());
        $text = "{{cite}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("{{citation}}", $expanded->parsed_text());
        $text = "{{Cite}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("{{Citation}}", $expanded->parsed_text());
    }

    public function testLowercasePmidTemplateNameIsPreserved(): void {
        $text = '{{pmid|15896339}}';
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text());
    }

    public function testCleanUpTemplatesCitewebCiteWebPageChecksCiteWeb(): void {
        $text = "{{Citeweb|page=2}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("{{Cite web|page=2}}", $expanded->parsed_text());
        $text = "{{citeweb|page=2}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("{{cite web|page=2}}", $expanded->parsed_text());
        $text = "{{cite|page=2}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("{{citation|page=2}}", $expanded->parsed_text());
        $text = "{{Cite|page=2}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("{{Citation|page=2}}", $expanded->parsed_text());
    }

    public function testCleanUpTemplatesCitewebCiteWebPage2ResultCiteWebPageChecksCiteWeb(): void {
        $text = "{{Citeweb |page=2}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("{{Cite web |page=2}}", $expanded->parsed_text());
        $text = "{{citeweb |page=2}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("{{cite web |page=2}}", $expanded->parsed_text());
        $text = "{{cite |page=2}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("{{citation |page=2}}", $expanded->parsed_text());
        $text = "{{Cite |page=2}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("{{Citation |page=2}}", $expanded->parsed_text());
    }

    public function testCleanUpTemplatesCiteWebCiteWebPage2CapitalizedTemplate(): void {
        $text = "{{Cite   web |p=2}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("{{Cite web |page=2}}", $expanded->parsed_text());
        $text = "{{cite   web |p=2}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("{{cite web |page=2}}", $expanded->parsed_text());
    }

    public function testGetDoiFromCrossref(): void {
        $text = '{{Cite journal | last1 = Glaesemann | first1 = K. R. | last2 = Fried | first2 = L. E. | doi = | title = Improved wood–kirkwood detonation chemical kinetics | journal = Theoretical Chemistry Accounts | volume = 120 | pages = 37–43 | year = 2007 |issue=1–3|pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->|bibcode=<!-- -->}}';
        $expanded = $this->process_citation($text);
        if ($expanded->get2('doi') === null) {
            $this->markTestSkipped('CrossRef API did not respond (rate limit or outage)');
        }
        $this->assertSame('10.1007/s00214-007-0303-9', $expanded->get2('doi'));
    }

    public function testJstorExpansionCiteWebUrlJstorStable101017SetsJstorTo101017S0022381613000030(): void {
        $text = "{{Cite web | url = http://www.jstor.org/stable/10.1017/s0022381613000030}}";
        $prepared = $this->prepare_citation($text);
        $this->assertSame('10.1017/s0022381613000030', $prepared->get2('jstor'));
    }

    public function testDropWeirdJunk(): void {
        $text = "{{cite web |title=Left Handed Incandescent Light Bulbs?|last=|first=|date=24 March 2011 |publisher=eLightBulbs |last1=Eisenbraun|first1=Blair|accessdate=27 July 2016}}";
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('last'));
        $this->assertNull($expanded->get2('first'));
        $this->assertSame('Blair', $expanded->get2('first1'));
        $this->assertSame('Eisenbraun', $expanded->get2('last1'));
    }

    public function testDropBadData(): void {
        $text = "{{cite journal|jstor=3073767|pages=null|page=null|volume=n/a|issue=0|title=[No title found]|coauthors=Duh|last1=Duh|first1=Dum|first=Hello|last=By|author=Yup|author1=Nope|year=2002}}";
        $expanded = $this->with_jstor_citoid_fixture('3073767', fn (): Template => $this->process_citation($text));
        $this->assertSame('Are Helionitronium Trications Stable?', $expanded->get2('title'));
        $this->assertSame('99', $expanded->get2('volume'));
        $this->assertSame('24', $expanded->get2('issue'));
        $this->assertSame('Francisco', $expanded->get2('last2'));
        $this->assertSame('Eisfeld', $expanded->get2('last1'));
        $this->assertSame('Proceedings of the National Academy of Sciences of the United States of America', $expanded->get2('journal'));
        $this->assertSame('15303–15307', $expanded->get2('pages'));
        // JSTOR gives up these, but we do not add since we get journal title and URL is simply jstor stable
        $this->assertNull($expanded->get2('publisher'));
        $this->assertNull($expanded->get2('issn'));
        $this->assertNull($expanded->get2('url'));
    }

    public function testDropBadDataCiteJournalTitleNoTitleFoundRemovesVolume(): void {
        // Offline regression: invalid existing fields must be cleaned while
        // Citoid metadata enriches the citation. testDropBadData() still checks
        // the same JSTOR article through the live service.
        $text = "{{cite journal|author2=BAD|jstor=3073767|pages=null|page=null|volume=n/a|issue=0|title=[No title found]|coauthors=Duh|last1=Duh|first1=Dum|first=Hello|last=By|author=Yup|author1=Nope|year=2005}}";
        $expanded = $this->prepare_citation($text);
        // Sanitization must precede the "add if new" metadata mapping.
        $this->assertNull($expanded->get2('volume'));
        $this->assertNull($expanded->get2('issue'));
        $response = <<<'JSON'
[{
  "itemType": "journalArticle",
  "title": "Are Helionitronium Trications Stable?",
  "publicationTitle": "Proceedings of the National Academy of Sciences of the United States of America",
  "volume": "99",
  "issue": "24",
  "pages": "15303–15307",
  "date": "2002",
  "creators": [
    {"creatorType": "author", "firstName": "Jeffrey S.", "lastName": "Francisco"},
    {"creatorType": "author", "firstName": "Wolfgang", "lastName": "Eisfeld"}
  ]
}]
JSON;
        Zotero::process_zotero_response(
            $response,
            $expanded,
            'https://www.jstor.org/stable/3073767',
            0,
            true,
            true,
            true
        );
        // Match Page::expand_text(): final cleanup follows API enrichment.
        $expanded->final_tidy();

        $this->assertSame('Are Helionitronium Trications Stable?', $expanded->get2('title'));
        $this->assertSame('99', $expanded->get2('volume'));
        $this->assertSame('24', $expanded->get2('issue'));
        $this->assertSame('Duh', $expanded->get2('last1')); // Existing malformed author2 blocks author replacement.
        $this->assertSame('Proceedings of the National Academy of Sciences of the United States of America', $expanded->get2('journal'));
        $this->assertSame('15303–15307', $expanded->get2('pages'));
        $this->assertNull($expanded->get2('publisher'));
        $this->assertNull($expanded->get2('issn'));
        $this->assertNull($expanded->get2('url'));
    }

    public function testZeroIssueCleanupIsJstorSpecific(): void {
        $jstor = $this->prepare_citation('{{cite journal|jstor=3073767|volume=n/a|issue=0}}');
        $this->assertNull($jstor->get2('volume'));
        $this->assertNull($jstor->get2('issue'));

        $other = $this->prepare_citation('{{Cite journal|journal=arXiv|volume=n/a|issue=0}}');
        $this->assertNull($other->get2('volume'));
        $this->assertSame('0', $other->get2('issue'));
    }

    public function testDropBadDataCiteJournalDoi10106350088162(): void {
        $text = "{{cite journal|doi=10.1063/5.0088162|coauthors=HDU|title=dsfadsafdskfldslj;fdsj;klfkdljssfjkl;ad;fkjdsl;kjfsda|pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->}}";
        $expanded = $this->process_citation($text);
        $expanded->forget('s2cid');
        $expanded->forget('hdl');
        $this->assertSame($text, $expanded->parsed_text()); // Bad title blocks cross-ref
    }

    public function testDropBadDataCitationLastArchive(): void {
        $text = "{{citation|last=Archive|first2=Get author RSS}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{citation}}', $expanded->parsed_text());
    }

    public function testDropBadDataCitationLastArchiveLastArchive(): void {
        $text = "{{citation|last=Archive|first2=Email the|last2=Author}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{citation}}', $expanded->parsed_text());
    }

    public function testDropBadDataCitationLastPublished(): void {
        $text = "{{citation|last=Published|first=Me}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{citation|author1=Me}}', $expanded->parsed_text());
    }

    public function testDropBadDataCitationLastPublishedLastPublished(): void {
        $text = "{{citation|last=Published|first1=Me}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{citation|author1=Me}}', $expanded->parsed_text());
    }

    public function testDropBadDataCitationLast1Published(): void {
        $text = "{{citation|last1=Published|first=Me}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{citation|author1=Me}}', $expanded->parsed_text());
    }

    public function testDropBadDataCitationLast1PublishedLast1Published(): void {
        $text = "{{citation|last1=Published|first1=Me}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{citation|author1=Me}}', $expanded->parsed_text());
    }

    public function testBrokenDoiUrlRetentionCiteJournal101093LawEpilRemovesDoiBrokenDate(): void {
        $text = '{{cite journal|url=http://opil.ouplaw.com/view/10.1093/law:epil/9780199231690/law-9780199231690-e1301|title=Israel, Occupied Territories|publisher=|doi=10.1093/law:epil/9780199231690/law-9780199231690-e1301|doi-broken-date=2018-07-07|pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('doi-broken-date'));
        $this->assertNull($expanded->get2('doi'));
        $this->assertNotNull($expanded->get2('url'));
    }

    public function testBrokenDoiUrlRetentionCiteJournalOuplawView101093RemovesDoi(): void {
        // Newer code does not even add it
        $text = '{{cite journal|url=http://opil.ouplaw.com/view/10.1093/law:epil/9780199231690/law-9780199231690-e1301|pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('doi'));
        $this->assertNotNull($expanded->get2('url'));
    }

    public function testBrokenDoiUrlRetentionCiteJournalOupZoolinneanAdvanceArticleSetsDoiTo101093Zoolinnean(): void {
        // valid 10.1098 DOI in contrast to evil ones
        $text = '{{cite journal|url=https://academic.oup.com/zoolinnean/advance-article-abstract/doi/10.1093/zoolinnean/zly047/5049994|pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('10.1093/zoolinnean/zly047', $expanded->get2('doi'));
        $this->assertNotNull($expanded->get2('url'));
    }

    public function testBrokenDoiUrlRetentionCiteJournalWileyJournal101111RemovesDoi(): void {
        // This is an ISSN only doi: it is valid but we do not add those, but leave url too
        $text = '{{cite journal|url=http://onlinelibrary.wiley.com/journal/10.1111/(ISSN)1601-183X/issues |pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('doi'));
        $this->assertNotNull($expanded->get2('url'));
    }

    public function testCrazyDoubleDOI(): void {
        $doi = '10.1126/science.10.1126/SCIENCE.291.5501.24';
        $text = '{{cite journal|doi=' . $doi . '|pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertSame($doi, $expanded->get2('doi'));
    }

    public function testBrokenDoiUrlChangesCiteJournal100001RubbishBotSetsDoiTo101111J(): void {
        $text = '{{cite journal|url=http://dx.doi.org/10.1111/j.1471-0528.1995.tb09132.x|doi=10.0001/Rubbish_bot_failure_test|doi-broken-date=12-31-1999|pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('10.1111/j.1471-0528.1995.tb09132.x', $expanded->get2('doi'));
        $this->assertNotNull($expanded->get2('url'));
    }

    public function testBrokenDoiUrlChangesCiteJournal10117515257541(): void {
        // The following URL is "broken" since it is not escaped properly.  The cite template displays and links it wrong too.
        $text = '{{cite journal|doi=10.1175/1525-7541(2003)004<1147:TVGPCP>2.0.CO;2|url=https://dx.doi.org/10.1175/1525-7541(2003)004<1147:TVGPCP>2.0.CO;2|pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertNotNull($expanded->get2('url'));
    }

    public function testBrokenDoiUrlChangesCiteJournal1014928AmstecKeepsUrlUrlDoiOrg1014928AmstecDoi1014928Amstec231Pmid(): void {
        $text = '{{cite journal|url=http://doi.org/10.14928/amstec.23.1_1|doi=10.14928/amstec.23.1_1|pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->}}';    // This also troublesome DOI
        $expanded = $this->process_citation($text);
        $this->assertNotNull($expanded->get2('url'));
    }

    public function testChangeNothingCiteJournalDoi101111J1471(): void {
        $text = '{{cite journal|doi=10.1111/j.1471-0528.1995.tb09132.x|pages=<!-- -->|title=<!-- -->|journal=<!-- -->|volume=<!-- -->|issue=<!-- -->|year=<!-- -->|authors=<!-- -->|pmid=<!-- -->|url=<!-- -->|s2cid=<!-- -->}}';
        $expanded = $this->process_page($text);
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testChangeNothingCiteJournalDoi100001RubbishBot(): void {
        $text = '{{cite journal | doi=10.0001/Rubbish_bot_failure_test | doi-broken-date = <!-- not broken and the bot is wrong --> }}';
        $expanded = $this->process_page($text);
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testChangeNothingCiteJournalJournalNatureTitleWithoutCaps(): void {
        $text = '{{cite journal |title=The tumbling rotational state of 1I/‘Oumuamua<!-- do not change odd punctuation--> |journal=Nature title without caps <!-- Deny Citation Bot-->    |pages=383-386 <!-- do not change the dash--> }}';
        $expanded = $this->process_page($text);
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testNoLoseUrl(): void {
        $text = '{{cite book |last=Söderström |first=Ulrika |date=2015 |title=Sandby Borg: Unveiling the Sandby Borg Massacre |url= |location= |publisher=Kalmar lāns museum |isbn=9789198236620 |language=Swedish }}';
        $expanded = $this->process_page($text);
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testDotsAndVia(): void {
        $text = '{{cite journal|pmid=4957203|via=Pubmed}}';
        $expanded = $this->process_citation($text);
        if ($expanded->get2('first3') === null) {
            $this->markTestSkipped('PubMed API did not respond (rate limit or outage)');
        }
        $this->assertSame('M. M.', $expanded->get2('first3'));
        $this->assertNull($expanded->get2('via'));
    }

    public function testLoseViaDupCitationSomeJournalRemovesVia(): void {
        $text = '{{citation|work=Some Journal|via=Some Journal}}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('via'));
    }

    public function testLoseViaDupCitationSomeJournalRemovesViaPublisherSomeJournal(): void {
        $text = '{{citation|publisher=Some Journal|via=Some Journal}}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('via'));
    }

    public function testLoseViaDupCitationSomeJournalRemovesViaNewspaperSomeJournal(): void {
        $text = '{{citation|newspaper=Some Journal|via=Some Journal}}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('via'));
    }

    public function testJustBracketsCiteBookTitleW(): void {
        $text = '{{cite book|title=[[W|12px|alt=W]]}}';
        $expanded = $this->process_citation($text);
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testJustBracketsCiteBookTitleFileExamplePng(): void {
        $text = '{{cite book|title=[[File:Example.png|thumb|upright|alt=Example alt text|Example caption]]}}';
        $expanded = $this->process_citation($text);
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testInvalidFirstAuthorIsRemovedFromJournalCitation(): void {
        $text = '{{cite journal|title=Guidelines for the management of adults with hospital-acquired, ventilator-associated, and healthcare-associated pneumonia |journal=Am. J. Respir. Crit. Care Med. |volume=171 |issue=4 |pages=388–416 |year=2005 |pmid=15699079 |doi=10.1164/rccm.200405-644ST|pmid=|pmc=|arxiv=}}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('author1'));
    }

    public function testRemoveASINCiteBookB0002tv0k8PreservesAsin(): void {
        $text = "{{Cite book | asin=B0002TV0K8 |isbn=}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('B0002TV0K8', $expanded->get2('asin'));
        $this->assertSame('', $expanded->get2('isbn')); // Empty, not non-existent
    }

    public function testRemoveASINCiteBookIsbn0226845494PreservesIsbn(): void {
        $text = "{{Cite book | asin=0226845494 |isbn=0226845494}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('0226845494', $expanded->get2('isbn'));
        $this->assertNull($expanded->get2('asin'));
    }

    public function testExistingIsbnPreventsAddingAsin(): void {
        $text = "{{Cite book |isbn=0226845494}}";
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('asin', 'X'));
        $this->assertSame('0226845494', $expanded->get2('isbn'));
        $this->assertNull($expanded->get2('asin'));
    }

    public function testAddASINCiteBook63Code(): void {
        $text = "{{Cite book}}";
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('asin', '6300000000')); // 63.... code
        $this->assertSame('6300000000', $expanded->get2('asin'));
    }

    public function testAddASINCiteBookNotAnIsbnAtAll(): void {
        $text = "{{Cite book}}";
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('asin', 'BNXXXXXXXX')); // Not an ISBN at all
        $this->assertSame('BNXXXXXXXX', $expanded->get2('asin'));
    }

    public function testAddASINAcceptsIsbn0781765625(): void {
        $text = "{{Cite book}}";
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('asin', '0781765625'));
        $this->assertSame('0781765625', $expanded->get2('isbn'));
        $this->assertNull($expanded->get2('asin'));
    }

    public function testAlphanumericAsinRemainsAsin(): void {
        $text = "{{Cite book}}";
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('asin', 'B0002TV0K8'));
        $this->assertSame('B0002TV0K8', $expanded->get2('asin'));
        $this->assertNull($expanded->get2('isbn'));
    }

    public function testAddASINCiteBookXxxxxx(): void {
        $text = "{{Cite book|asin=xxxxxx}}";
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('asin', 'ABC'));
        $this->assertSame('xxxxxx', $expanded->get2('asin'));
        $this->assertNull($expanded->get2('isbn'));
    }

    public function testAddASINCiteBookNotAnIsbnAndNot(): void {
        $text = "{{Cite book}}";
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('asin', '12345')); // Not an ISBN, and not ten characters
        $this->assertNull($expanded->get2('asin'));
        $this->assertNull($expanded->get2('isbn'));
    }

    public function testTemplateRenaming(): void {
        $text = "{{cite web|url=https://books.google.com/books?id=ecrwrKCRr7YC&pg=PA85&lpg=PA85&dq=vestibular+testing+lab+gianoli&keywords=lab&text=vestibular+testing+lab+gianoli|title=Practical Management of the Dizzy Patient|first=Joel A.|last=Goebel|date=6 December 2017|publisher=Lippincott Williams & Wilkins|via=Google Books}}";
        // Should add ISBN and thus convert to Cite book
        $expanded = $this->process_citation($text);
        $this->assertSame('978-0-7817-6562-6', $expanded->get2('isbn'));
        $this->assertSame('cite book', $expanded->wikiname());
    }

    public function testTemplateRenamingURLConvert(): void {
        $text = '{{Cite journal|url=http://www.sciencedirect.com/science/article/pii/B9780123864543000129|last=Roberts|first=L.|date=2014|publisher=Academic Press|isbn=978-0-12-386455-0|editor-last=Wexler|editor-first=Philip|location=Oxford|pages=993–995|doi=10.1016/b978-0-12-386454-3.00012-9|pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('http://www.sciencedirect.com/science/article/pii/B9780123864543000129', $expanded->get2('chapter-url'));
        $this->assertNull($expanded->get2('url'));
    }

    public function testAddStuff(): void {
        $text = "{{cite book|publisher=exist}}";
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('publisher', 'A new publisher to replace it'));

        $this->assertTrue($template->add_if_new('type', 'A description of this'));
        $this->assertSame('A description of this', $template->get2('type'));

        $this->assertTrue($template->add_if_new('id', 'A description of this thing'));
        $this->assertFalse($template->add_if_new('id', 'Another description of this'));
    }

    public function testNonAsciiTypeIsNotAdded(): void {
        $template = $this->make_citation('{{cite book}}');
        $this->assertFalse($template->add_if_new('type', 'データ'));
        $this->assertNull($template->get2('type'));
    }

    public function testHDLasDOIThingCiteJournal201000100(): void {
        $text = '{{Cite journal | doi=20.1000/100|url=http://www.stuff.com/20.1000/100|pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->get_identifiers_from_url());
        $this->assertSame('20.1000/100', $template->get2('doi'));
        $this->assertNotNull($template->get2('url'));
    }

    public function testHDLasDOIThingCiteJournal201000100Doi201000100(): void {
        $text = '{{Cite journal | doi=20.1000/100|url=http://www.stuff.com/20.1000/100.pdf|pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->get_identifiers_from_url());
        $this->assertSame('20.1000/100', $template->get2('doi'));
        $this->assertSame('http://www.stuff.com/20.1000/100.pdf', $template->get2('url'));
    }

    public function testSeriesIsJournal(): void {
        $text = '{{citation | series = Annals of the New York Academy of Sciences| doi = 10.1111/j.1749-6632.1979.tb32775.x|pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('journal')); // Doi returns exact same name for journal as series
    }

    public function testEmptyCoauthorCiteJournalEmptyCoauthor(): void {
        $text = '{{Cite journal|pages=2| coauthor= |coauthors= }}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('{{Cite journal|pages=2}}', $prepared->parsed_text());
    }

    public function testEmptyCoauthorCiteJournalEmptyCoauthorResultCiteJournalPages2(): void {
        $text = '{{Cite journal|pages=2| coauthor=}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('{{Cite journal|pages=2}}', $prepared->parsed_text());
    }

    public function testEmptyCoauthorCiteJournalEmptyCoauthors(): void {
        $text = '{{Cite journal|pages=2| coauthors=}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('{{Cite journal|pages=2}}', $prepared->parsed_text());
    }

    public function testAPCiteWebUrlTheguardianScienceFebRemovesAuthor(): void {
        $text = '{{cite web|author=Associated Press |url=https://www.theguardian.com/science/2018/feb/03/scientists-discover-ancient-mayan-city-hidden-under-guatemalan-jungle}}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('author'));
        $this->assertNull($expanded->get2('publisher'));
        $this->assertSame('Associated Press', $expanded->get2('agency'));
    }

    public function testAssociatedPressAuthorIsRemovedWithoutAffectingOtherAuthors(): void {
        $text = '{{cite web|author1=Dog|author1-link=X|authorlink2=Z|author2=Associated Press |last3=M|first3=N |url=https://www.theguardian.com/science/2018/feb/03/scientists-discover-ancient-mayan-city-hidden-under-guatemalan-jungle}}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('author2'));
        $this->assertNull($expanded->get2('publisher'));
        $this->assertNull($expanded->get2('authorlink2'));
        $this->assertSame('Dog', $expanded->get2('author1'));
        $this->assertSame('X', $expanded->get2('author1-link'));
        $this->assertSame('M', $expanded->get2('last2'));
        $this->assertSame('N', $expanded->get2('first2'));
        $this->assertNull($expanded->get2('last3'));
        $this->assertNull($expanded->get2('first3'));
        $this->assertSame('Associated Press', $expanded->get2('agency'));
    }

    public function test_doi_not_mark_bad(): void {
        $text = '{{cite web|doi=10.1093/acref/9780199545568.001.0001}}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('doi-broken-date'));
    }

    public function testPublisherRemoval(): void {
        foreach (['Google News Archive', '[[Google]]', 'Google News', 'Google.com', '[[Google News]]'] as $publisher) {
            $text = "{{cite journal | publisher = $publisher|url=http://google/}}";
            $prepared = $this->prepare_citation($text);
            $this->assertNull($prepared->get2('publisher'));
        }
    }

    public function testPublisherCoversion(): void {
        $text = '{{cite web|publisher=New york TiMES}}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('publisher'));
        $this->assertSame('New york TiMES', $expanded->get2('work'));
    }

    public function testRemoveWikilinksCiteJournalTitlePureEvilPreservesTitle(): void {
        $expanded = $this->process_citation("{{Cite journal|title=[[Pure Evil]]}}");
        $this->assertSame('[[Pure Evil]]', $expanded->get2('title'));
        $expanded = $this->process_citation("{{Cite journal|title=[[Pure Evil|Pure Evil]]}}");  // Bot bug made these for a while
        $this->assertSame('[[Pure Evil]]', $expanded->get2('title'));
    }

    public function testRemoveWikilinksCiteJournalAuthor1PureEvilPreservesAuthor1(): void {
        $expanded = $this->process_citation("{{Cite journal|author1=[[Pure Evil]]}}");
        $this->assertSame('[[Pure Evil]]', $expanded->get2('author1'));
        $this->assertNull($expanded->get2('author1-link')); // No longer needs to be done
    }

    public function testRemoveWikilinksCiteJournalAuthor1PureAndEvilPreservesAuthor1(): void {
        $expanded = $this->process_citation("{{Cite journal|author1=[[Pure]] and [[Evil]]}}");
        $this->assertSame('[[Pure]] and [[Evil]]', $expanded->get2('author1'));
    }

    public function testRemoveWikilinksCiteJournalAuthor1PureEvilSetsAuthor1ToPureEvilApproximate(): void {
        $expanded = $this->process_citation("{{Cite journal|author1=[[Pure Evil|Approximate Physics]]}}");
        $this->assertSame('[[Pure Evil|Approximate Physics]]', $expanded->get2('author1'));
        $this->assertNull($expanded->get2('author1-link'));
    }

    public function testRemoveWikilinksCiteJournalJournalPureEvilPreservesJournal(): void {
        $expanded = $this->process_citation("{{Cite journal|journal=[[Pure Evil]]}}");
        $this->assertSame('[[Pure Evil]]', $expanded->get2('journal')); // leave fully linked journals
    }

    public function testRemoveWikilinksCiteJournalJournalPureAndEvilSetsJournalToPureAndEvil(): void {
        $expanded = $this->process_citation("{{Cite journal|journal=[[Pure]] and [[Evil]]}}");
        $this->assertSame('Pure and Evil', $expanded->get2('journal'));
    }

    public function testRemoveWikilinksCiteJournalJournalDarkLordOfTheSetsJournalToDarkLordOf(): void {
        $expanded = $this->process_citation("{{Cite journal|journal=Dark Lord of the Sith [[Pure Evil]]}}");
        $this->assertSame('Dark Lord of the Sith Pure Evil', $expanded->get2('journal'));
    }

    public function testRemoveWikilinksCiteJournalTitlePureEvilPreservesTitleTitlePureEvil(): void {
        $expanded = $this->process_citation("{{Cite journal|title=[[Pure Evil]]}}");
        $this->assertSame('[[Pure Evil]]', $expanded->get2('title'));
        $this->assertNull($expanded->get2('title-link'));
    }

    public function testRemoveWikilinksCiteJournalJournalJournalOfTheRoyalPreservesJournal(): void {
        $expanded = $this->process_citation("{{cite journal |journal= Journal of the [[Royal Asiatic Society Hong Kong Branch]]}}");
        $this->assertSame('Journal of the [[Royal Asiatic Society Hong Kong Branch]]', $expanded->get2('journal'));
    }

    public function testRemoveWikilinksCiteJournalTitlePureEvilSetsTitleToPureEvilApproximate(): void {
        $expanded = $this->process_citation("{{Cite journal|title=[[Pure Evil|Approximate Physics]]}}");
        $this->assertSame('[[Pure Evil|Approximate Physics]]', $expanded->get2('title'));
        $this->assertNull($expanded->get2('title-link'));
    }

    public function testRemoveWikilinksCiteJournalTitleDarkLordOfTheSetsTitleToDarkLordOf(): void {
        $expanded = $this->process_citation("{{Cite journal|title=[[Dark]] Lord of the [[Sith (Star Wars)|Sith]] [[Pure Evil]]}}");
        $this->assertSame('Dark Lord of the Sith Pure Evil', $expanded->get2('title'));
    }

    public function testRemoveWikilinksCiteJournalTitleDarkLordOfTheSetsTitleToDarkLordOfTitleDarkLordOf(): void {
        $expanded = $this->process_citation("{{Cite journal|title=Dark Lord of the [[Sith (Star Wars)|Sith]] Pure Evil}}");
        $this->assertSame('Dark Lord of the [[Sith (Star Wars)|Sith]] Pure Evil', $expanded->get2('title'));
        $this->assertNull($expanded->get2('title-link'));
    }

    public function testRemoveWikilinksCiteJournalTitlePureEvilSetsTitleToPureEvil(): void {
        $expanded = $this->process_citation("{{Cite journal|title=[[Pure Evil] }}");
        $this->assertSame('Pure Evil', $expanded->get2('title'));
        $this->assertNull($expanded->get2('title-link'));
    }

    public function testRemoveWikilinksCiteJournalTitlePureEvilSetsTitleToPureEvilTitlePureEvil(): void {
        $expanded = $this->process_citation("{{Cite journal|title=[Pure Evil]]}}");
        $this->assertSame('Pure Evil', $expanded->get2('title'));
    }

    public function testRemoveWikilinksCiteJournalTitleDarkLordOfThePreservesTitle(): void {
        $expanded = $this->process_citation("{{Cite journal|title=Dark Lord of the [[Sith]] Pure Evil}}");
        $this->assertSame('Dark Lord of the [[Sith]] Pure Evil', $expanded->get2('title'));
        $this->assertNull($expanded->get2('title-link'));
    }

    public function testRemoveWikilinksCiteJournalJournalBulletinDuMusUmSetsJournalToBulletinDuMus(): void {
        $expanded = $this->process_citation("{{cite journal|journal=[[Bulletin du Muséum national d’Histoire naturelle, Paris]]}}");
        $this->assertSame("[[Bulletin du Muséum national d'Histoire naturelle, Paris]]", $expanded->get2('journal'));
    }

    public function testRemoveWikilinksCiteJournalJournalBulletinDuMusUmSetsJournalToBulletinDuMusJournalBulletinDuMus(): void {
        $expanded = $this->process_citation("{{cite journal|journal=[[Bulletin du Muséum national d’Histoire naturelle, Paris|Hose]]}}");
        $this->assertSame("[[Bulletin du Muséum national d'Histoire naturelle, Paris|Hose]]", $expanded->get2('journal'));
    }

    public function testRemoveWikilinksCiteJournalLast1PureEvilSetsLast1ToPureEvil(): void {
        $expanded = $this->process_citation("{{Cite journal|last1=[[Pure Evil]]}}");
        $this->assertSame('Pure Evil', $expanded->get2('last1'));
        $this->assertSame('Pure Evil', $expanded->get2('author1-link'));
    }

    public function testRemoveWikilinksCiteJournalLast1PureEvilSetsLast1ToApproximatePhysics(): void {
        $expanded = $this->process_citation("{{Cite journal|last1=[[Pure Evil|Approximate Physics]]}}");
        $this->assertSame('Approximate Physics', $expanded->get2('last1'));
        $this->assertSame('Pure Evil', $expanded->get2('author1-link'));
    }

    public function testRemoveWikilinksCiteJournalLast2PureEvilSetsLast2ToPureEvil(): void {
        $expanded = $this->process_citation("{{Cite journal|last2=[[Pure Evil]]}}");
        $this->assertSame('Pure Evil', $expanded->get2('last2'));
        $this->assertSame('Pure Evil', $expanded->get2('author2-link'));
    }

    public function testRemoveWikilinksCiteJournalLast2PureEvilSetsLast2ToApproximatePhysics(): void {
        $expanded = $this->process_citation("{{Cite journal|last2=[[Pure Evil|Approximate Physics]]}}");
        $this->assertSame('Approximate Physics', $expanded->get2('last2'));
        $this->assertSame('Pure Evil', $expanded->get2('author2-link'));
        $this->assertFalse($expanded->add_if_new('author2-link', 'will not add'));
    }

    public function testRemoveWikilinksCiteJournalLast1PureEvilAndHoserPreservesLast1(): void {
        $expanded = $this->process_citation("{{Cite journal|last1=[[Pure Evil]] and [[Hoser]]}}");
        $this->assertSame('[[Pure Evil]] and [[Hoser]]', $expanded->get2('last1'));
        $this->assertNull($expanded->get2('author1-link'));
    }

    public function testRemoveWikilinksCiteJournalLast1PureRemovesAuthor1Link(): void {
        $expanded = $this->process_citation("{{Cite journal|last1=[[Pure {{!}} Evil]]}}");
        $this->assertNull($expanded->get2('author1-link'));
        $this->assertSame('[[Pure {{!}} Evil]]', $expanded->get2('last1'));
    }

    public function testRemoveWikilinksCiteJournalUrlDsfasdfdsRemovesLast(): void {
        $text = "{{Cite journal|last=[[Nelarine Cornelius|Cornelius]]|first= [[Nelarine Cornelius|Nelarine]]|last2= Todres|first2= Mathew|last3= Janjuha-Jivraj|first3= Shaheena|last4= Woods|first4= Adrian|last5= Wallace|first5= James|date= 2008|title= Corporate Social Responsibility and the Social Enterprise|jstor= 25482219|journal= Journal of Business Ethics|volume= 81|issue= 2|pages= 355–370|doi= 10.1007/s10551-007-9500-7|s2cid= 154580752|url = <!-- dsfasdfds -->|pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->}}";
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('last'));
        $this->assertNull($expanded->get2('first'));
        $this->assertSame('Cornelius', $expanded->get2('last1'));
        $this->assertSame('Nelarine', $expanded->get2('first1'));
        $this->assertSame('Nelarine Cornelius', $expanded->get2('author1-link'));
    }

    public function testRemoveWikilinksCiteJournalTitlePureEvilAndPureSetsTitleToPureEvilAnd(): void {
        $expanded = $this->process_citation("{{Cite journal|title=[[Pure Evil and Pure Evil and Pure Evil]] and Hoser}}");
        $this->assertSame('[[Pure Evil and Pure Evil and Pure Evil|Pure Evil and Pure Evil and Pure Evil and Hoser]]', $expanded->get2('title'));
        $this->assertNull($expanded->get2('title-link'));
    }

    public function testWebsiteAsJournalCiteJournalFoobarSetsWebsiteToFoobar(): void {
        $text = '{{Cite journal | journal=www.foobar.com}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('www.foobar.com', $expanded->get2('website'));
        $this->assertNull($expanded->get2('journal'));
    }

    public function testWebsiteAsJournalCiteJournalFoobarSetsUrlToFoobar(): void {
        $text = '{{Cite journal | journal=https://www.foobar.com}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('https://www.foobar.com', $expanded->get2('url'));
        $this->assertNull($expanded->get2('journal'));
    }

    public function testWebsiteAsJournalCiteJournalWwwFoobarCom(): void {
        $text = '{{Cite journal | journal=[www.foobar.com]}}';
        $expanded = $this->process_citation($text);
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testDropArchiveDotOrgCiteJournalPublisherArchiveOrgRemovesPublisher(): void {
        $text = '{{Cite journal | publisher=archive.org}}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('publisher'));
    }

    public function testDropArchiveDotOrgCiteJournalUrlHttpFakeUrlNotPreservesUrl(): void {
        $text = '{{Cite journal | website=archive.org|url=http://fake.url/NOT_REAL}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('http://fake.url/NOT_REAL', $expanded->get2('url'));
        $this->assertNull($expanded->get2('website'));
    }

    public function testPreferLinkedPublisher(): void {
        $text = "{{cite journal| journal=The History Teacher| publisher=''[[The History Teacher]]'' }}";
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('publisher'));
        $this->assertSame("[[The History Teacher]]", $expanded->get2('journal')); // Quotes do get dropped
    }

    public function testLeaveArchiveURL(): void {
        $text = '{{cite book |chapterurl=http://faculty.haas.berkeley.edu/shapiro/thicket.pdf|isbn=978-0-262-60041-5|archiveurl=https://web.archive.org/web/20070704074830/http://faculty.haas.berkeley.edu/shapiro/thicket.pdf }}';
        $expanded = $this->process_citation($text);
        $this->assertSame('https://web.archive.org/web/20070704074830/http://faculty.haas.berkeley.edu/shapiro/thicket.pdf', $expanded->get2('archiveurl'));
    }

    public function testScriptTitle(): void {
        $text = "{{cite book |author={{noitalic|{{lang|zh-hans|国务院人口普查办公室、国家统计局人口和社会科技统计司编}}}} |date=2012 |script-title=zh:中国2010年人口普查分县资料 |location=Beijing |publisher={{noitalic|{{lang|zh-hans|中国统计出版社}}}} [China Statistics Press] |page= |isbn=978-7-5037-6659-6 }}";
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('title')); // Already have script-title that matches what google books gives us
        $this->assertTrue($expanded->add_if_new('title', 'This English Only'));
        $this->assertSame('This English Only', $expanded->get2('title'));
    }

    public function testPageDuplication(): void {
        // Fake bibcoce otherwise we'll find a bibcode
        $text = '{{cite journal| p=546 |doi=10.1103/PhysRev.57.546|title=Nuclear Fission of Separated Uranium Isotopes |journal=Physical Review |volume=57 |issue=6 |year=1940 |last1=Nier |first1=Alfred O. |last2=Booth |first2=E. T. |last3=Dunning |first3=J. R. |last4=Grosse |first4=A. V. |bibcode=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertSame($text, str_replace([' page=546 ', '|s2cid=4106096 '], [' p=546 ', ''], $expanded->parsed_text()));
    }

    public function testImportedAuthorRespectsFirstSurnameAliasesSetAfterParsing(): void {
        foreach (['author-surname1', 'author1-surname', 'author-last', 'author-last1', 'author1-last'] as $alias) {
            $template = $this->make_citation('{{cite journal|title=Example}}');
            $this->assertTrue($template->set($alias, 'Smith'));
            $this->assertFalse($template->add_if_new('author', 'Jane Jones', literal_author: true));
            $this->assertNull($template->get2('author'));
            $this->assertSame('Smith', $template->get2($alias));
        }
    }

    public function testLastVersusAuthor(): void {
        $text = "{{cite journal|pmid=12858711 }}";
        $expanded = $this->process_citation($text);
        $text = $expanded->parsed_text();
        $expanded = $this->process_citation($text);
        if ($expanded->get2('last1') === null) {
            $this->markTestSkipped('PubMed API did not respond (rate limit or outage)');
        }
        $this->assertNull($expanded->get2('author1'));
        $this->assertSame('Lovallo', $expanded->get2('last1'));
    }

    public function testUnknownJournal(): void {
        $text = '{{cite journal }}';
        $expanded = $this->process_citation($text);
        $expanded->add_if_new('journal', 'Unknown');
        $this->assertTrue($expanded->blank('journal'));
    }

    public function testCiteArxivRecognition(): void {
        $text = '{{Cite web | eprint=1203.0149}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('cite arxiv', $expanded->wikiname());
    }

    public function testTwoUrls(): void {
        $text = '{{citation|url=http://jstor.org/stable/333111333|chapter-url=http://adsabs.harvard.edu/abs/2222NatSR...814768S}}'; // Both fake
        $expanded = $this->process_citation($text);
        $this->assertSame('333111333', $expanded->get2('jstor'));
        $this->assertSame('2222NatSR...814768S', $expanded->get2('bibcode'));
        $this->assertNotNull($expanded->get2('url'));
        $this->assertNotNull($expanded->get2('chapter-url'));
    }

    public function testCommentHandling(): void {
        $text = "{{cite book|pages=3333 <!-- yes --> }} {{cite book <!-- no --> | pages=3<nowiki>-</nowiki>6}} {{cite book | pages=3<pre>-</pre>6}} {{cite book | pages=3<math>-</math>6}} {{cite book | pages=3<score>-</score>6}} {{cite book | pages=3<chem>-</chem>6}}";
        $expanded_page = $this->process_page($text);
        $this->assertSame($text, $expanded_page->parsed_text());
    }

    public function testVoidHandling(): void {
        $text = "{{ Void | dsafadsfadsfdsa {{cite journal|pmid=4543532| quote={{cite journal|pmid=4543531}} }} fdsafsd  }}";
        $expanded_page = $this->process_page($text);
        $this->assertSame($text, $expanded_page->parsed_text());
    }

    public function testParameterAlias(): void {
        $text = '{{cite journal |author-last1=Knops |author-first1=J.M. |author-last2=Nash III |author-first2=T.H.
        |date=1991 |title=Mineral cycling and epiphytic lichens: Implications at the ecosystem level
        |journal=Lichenologist |volume=23 |pages=309–321 |doi=10.1017/S0024282991000452 |issue=3|pmid=<!-- -->|pmc=<!-- -->|arxiv=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('last1'));
        $this->assertNull($expanded->get2('last2'));
        $this->assertNull($expanded->get2('first1'));
        $this->assertNull($expanded->get2('first2'));
    }

    public function testMisspeltParametersCiteJournalYear2017(): void {
        $text = "{{Cite journal | ahtour=S.-X. HU, M.-Y. ZHU, F.-C. ZHAO, and M. STEINER|tutle=A crown group priapulid from the early Cambrian Guanshan Lagerstätte,|jrounal=Geol. Mag.|year= 2017.}}";
        $expanded = $this->process_citation($text);
        $this->assertNotNull($expanded->get2('author')); ## Check: the parameter might be broken down into last1, first1 etc
        $this->assertNotNull($expanded->get2('title'));
        $this->assertNotNull($expanded->get2('journal'));
        $this->assertNotNull($this->getDateAndYear($expanded));
    }

    public function testMisspeltParametersCiteJournalYear2017AhtourSXHu(): void {
        $text = "{{Cite journal | ahtour=S.-X. HU, M.-Y. ZHU, F.-C. ZHAO, and M. STEINER|tutel=A crown group priapulid from the early Cambrian Guanshan Lagerstätte,|jrounal=Geol. Mag.|year= 2017.}}";
        $expanded = $this->process_citation($text);
        $this->assertNotNull($expanded->get2('author')); ## Check: the parameter might be broken down into last1, first1 etc
        $this->assertNotNull($expanded->get2('tutel'));
        $this->assertNotNull($expanded->get2('journal'));
        $this->assertNotNull($this->getDateAndYear($expanded));
    }

    public function testMisspeltParametersCiteBookCiteBookAuthorlinkX(): void {
        $text = "{{cite book|authorlinux=X}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{cite book|authorlink=X}}', $expanded->parsed_text());
    }

    public function testMisspeltParametersCiteBookCiteBookAuthorlinkChecksBook(): void {
        $text = "{{cite book|authorlinks33=X}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{cite book|authorlink33=X}}', $expanded->parsed_text());
    }

    public function testId2ParamCiteBookIsbn9780306SetsIsbnTo9780306(): void {
        $text = '{{cite book |id=ISBN 978-0-306-40615-7, DOI 10.0001/Rubbish_bot_failure_test, {{arxiv|1234.5678}} {{oclc|12354|4567}} {{oclc|1234}} {{ol|12345M}} }}';
        $expanded = $this->process_citation($text);
        $this->assertSame('978-0-306-40615-7', $expanded->get2('isbn'));
        $this->assertSame('1234.5678', $expanded->get2('arxiv'));
        $this->assertSame('10.0001/Rubbish_bot_failure_test', $expanded->get2('doi'));
        $this->assertSame('1234', $expanded->get2('oclc'));
        $this->assertSame('12345M', $expanded->get2('ol'));
        $this->assertNull($expanded->get2('doi-broken-date'));
        $this->assertSame(0, preg_match('~' . sprintf(Template::PLACEHOLDER_TEXT, '\d+') . '~i', $expanded->get('id')));
    }

    public function testId2ParamCiteBookArxivSetsArxivTo12345678(): void {
        $text = '{{cite book | id={{arxiv|id=1234.5678}}}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('1234.5678', $expanded->get2('arxiv'));
    }

    public function testId2ParamCiteBookArxivSetsArxivToZzzz1234567(): void {
        $text = '{{cite book | id={{arxiv|zzzz|1234567}} }}';
        $expanded = $this->process_citation($text);
        $this->assertSame('zzzz/1234567', $expanded->get2('arxiv'));
    }

    public function testId2ParamCiteBookArxivSetsArxivToZzzz1234567IdArxiv(): void {
        $text = '{{cite book | id={{arxiv|zzzz|1234567}} {{arxiv|zzzz|1234567}} }}'; // Two of the same thing
        $expanded = $this->process_citation($text);
        $this->assertSame('zzzz/1234567', $expanded->get2('arxiv'));
        $this->assertSame('{{cite book | arxiv=zzzz/1234567 }}', $expanded->parsed_text());
    }

    public function testId2ParamCiteBookPagesChecksPages12IdArxiv(): void {
        $text = '{{cite book|pages=1-2|id={{arxiv|zzzz|1234567}}}}{{cite book|pages=1-3|id={{arxiv|zzzz|1234567}}}}'; // Two of the same sub-template, but in different templates
        $expanded = $this->process_page($text);
        $this->assertSame('{{cite book|pages=1–2|arxiv=zzzz/1234567 }}{{cite book|pages=1–3|arxiv=zzzz/1234567 }}', $expanded->parsed_text());
    }

    public function testArxivSubtemplatesRejectArchiveWithNewStyleId(): void {
        // An old-style archive combined with a new-style id (astro-ph/1706.05013)
        // is not a valid arXiv identifier and must be dropped.
        $text = '{{cite book | id={{arxiv|astro-ph|1706.05013}} }}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('arxiv'));
    }

    public function testNestedTemplatesCiteBookPagesChecksPages12Book(): void {
        $text = '{{cite book|pages=1-2| {{cnn|{{fox|{{msnbc}}|{{local}}|test}} | hello }} {{tester}} {{ random {{ inside {{tester}} }} | id={{cite book|pages=1-3| {{cnn|{{fox|{{msnbc}}|{{local}}|test}} | hello }} {{tester}} {{ random {{ inside {{tester}} }} }}  }} |  cool stuff | not cool}}}}';
        $expanded = $this->process_citation($text);
        $text = str_replace("-", "–", $text); // Should not change anything other than upgrade dashes
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testNestedTemplatesCiteBookPages12QuoteSeeCiteBook(): void {
        $text = '{{cite book|quote=See {{cite book|pages=1-2|quote=See {{cite book|pages=1-4}}}}|pages=1-3}}';
        $expanded = $this->process_citation($text);
        $text = str_replace("-", "–", $text); // Should not change anything other than upgrade dashes
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testDropPostscriptCitationEmptyPostscript(): void {
        $text = '{{citation|postscript=}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame($text, $prepared->parsed_text());
    }

    public function testDropPostscriptChecksCitation(): void {
        $text = '{{citation|postscript=.}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame($text, $prepared->parsed_text());
    }

    public function testDropPostscriptChecksJournal(): void {
        $text = '{{cite journal|postscript=}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame('{{cite journal}}', $prepared->parsed_text());
    }

    public function testDropPostscriptChecksJournalCiteJournalPostscript(): void {
        $text = '{{cite journal|postscript=.}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame('{{cite journal}}', $prepared->parsed_text());
    }

    public function testDropPostscriptChecksJournalCiteJournalPostscriptNone(): void {
        $text = '{{cite journal|postscript=none}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame($text, $prepared->parsed_text());
    }

    public function testExplicitLocalCs2PreservesPostscriptDot(): void {
        $text = '{{cite journal|mode=cs2|postscript=.}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame($text, $prepared->parsed_text());
    }

    public function testExplicitLocalCs1DropsRedundantPostscriptDot(): void {
        $text = '{{cite journal|mode=cs1|postscript=.}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame('{{cite journal|mode=cs1}}', $prepared->parsed_text());
    }

    /** @return array<string, array{string, ?string}> */
    public static function individualPostscriptCases(): array {
        return [
            'local CS2 with trimmed and uppercase mode' => ['{{cite journal|mode= CS2 |postscript=.}}', '.'],
            'local CS1 with uppercase mode' => ['{{cite journal|mode=CS1|postscript=.}}', null],
            'invalid local mode defaults to CS1' => ['{{cite journal|mode=cs22|postscript=.}}', null],
            'blank local mode defaults to CS1' => ['{{cite journal|mode=|postscript=.}}', null],
            'citation retains dot without mode' => ['{{citation|postscript=.}}', '.'],
            'citation retains dot with local CS1' => ['{{citation|mode=cs1|postscript=.}}', '.'],
            'CS1 retains explicit none' => ['{{cite journal|postscript=none}}', 'none'],
            'CS2 retains explicit none' => ['{{cite journal|mode=cs2|postscript=none}}', 'none'],
            'CS1 retains semicolon' => ['{{cite journal|postscript=;}}', ';'],
            'CS2 retains question mark' => ['{{cite journal|mode=cs2|postscript=?}}', '?'],
            'CS1 drops empty postscript' => ['{{cite journal|postscript=}}', null],
            'CS2 drops empty postscript' => ['{{cite journal|mode=cs2|postscript=}}', null],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('individualPostscriptCases')]
    public function testIndividualPostscriptEdgeCases(string $text, ?string $expected): void {
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame($expected, $prepared->get2('postscript'), $text);
    }

    public function testChangeParametersChecksCitation(): void {
        // publicationplace
        $text = '{{citation|publicationplace=Home}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame('{{citation|publication-place=Home}}', $prepared->parsed_text());
    }

    public function testChangeParametersChecksCitationCitationPublicationPlaceHome(): void {
        $text = '{{citation|publication-place=Home|location=Away}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame($text, $prepared->parsed_text());
    }

    public function testChangeParametersChecksCitationCitationPublicationdate2000(): void {
        // publicationdate
        $text = '{{citation|publicationdate=2000}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame('{{citation|publication-date=2000}}', $prepared->parsed_text());
    }

    public function testChangeParametersChecksDate1999Citation(): void {
        $text = '{{citation|publicationdate=2000|date=1999}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame('{{citation|publication-date=2000|date=1999}}', $prepared->parsed_text());
    }

    public function testChangeParametersChecksCitationCitationOrigyear2000(): void {
        // origyear
        $text = '{{citation|origyear=2000}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame('{{citation|orig-date=2000}}', $prepared->parsed_text());
    }

    public function testChangeParametersChecksDate1999CitationCitationOrigyear2000Date1999(): void {
        $text = '{{citation|origyear=2000|date=1999}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame('{{citation|orig-date=2000|date=1999}}', $prepared->parsed_text());
    }

    public function testOrigYearNotPromotedWhenPublicationDatePresent(): void {
        // Promoting orig-year to year would replace the date that is actually shown and can create ISBN/date errors
        $template = $this->make_citation('{{cite book |title=Paracelsus |orig-year=1894 |publication-date=1976}}');
        $template->tidy_parameter('orig-year');
        $this->assertNull($template->get2('year'));
        $this->assertSame('1894', $template->get2('orig-year'));
        $this->assertSame('1976', $template->get2('publication-date'));
    }

    public function testOrigYearNotPromotedWhenYearPresent(): void {
        $template = $this->make_citation('{{cite book |title=Paracelsus |orig-year=1894 |year=1976}}');
        $template->tidy_parameter('orig-year');
        $this->assertSame('1976', $template->get2('year'));
        $this->assertSame('1894', $template->get2('orig-year'));
    }

    public function testOrigYearStillPromotedWhenNoOtherDate(): void {
        // Unchanged behavior: orig-year does not display without a date, so a plain year is promoted
        $template = $this->make_citation('{{cite book |title=Paracelsus |orig-year=1894}}');
        $template->tidy_parameter('orig-year');
        $this->assertSame('1894', $template->get2('year'));
        $this->assertNull($template->get2('orig-year'));
    }

    public function testDropDuplicatesChecksWorkWorkJournalEmptyWebsiteEmpty(): void {
        $text = '{{citation|work=Work|journal=|magazine=|website=}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame('{{citation|work=Work}}', $prepared->parsed_text());
    }

    public function testDropDuplicatesChecksWorkWorkJournalJournalWebsiteWebsite(): void {
        $text = '{{citation|work=Work|journal=Journal|magazine=Magazine|website=Website}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame($text, $prepared->parsed_text());
    }

    public function testDropDuplicatesChecksYear2000YearEmpty(): void {
        $text = '{{citation|year=2000|year=}}';
        $prepared = $this->process_citation($text);
        $this->assertSame('{{citation|year=2000}}', $prepared->parsed_text());
    }

    public function testDropDuplicatesChecksYearEmptyYear2000(): void {
        $text = '{{citation|year=|year=2000}}';
        $prepared = $this->process_citation($text);
        $this->assertSame('{{citation|year=2000}}', $prepared->parsed_text());
    }

    public function testDropDuplicatesChecksYearEmptyYear2000CitationYearYearYearYearYear(): void {
        $text = '{{citation|year= | year= |year=| year=|year=2000}}';
        $prepared = $this->process_citation($text);
        $this->assertSame('{{citation|year=2000}}', $prepared->parsed_text());
    }

    public function testRepeatedIdenticalYearParametersAreCollapsed(): void {
        $text = '{{citation|year=2000|year=2000}}';
        $prepared = $this->process_citation($text);
        $this->assertSame('{{citation|year=2000}}', $prepared->parsed_text());
    }

    public function testDropDuplicatesChecksYear2000Citation(): void {
        $text = '{{citation|year 2000|year=2000}}';
        $prepared = $this->process_citation($text);
        $this->assertSame('{{citation|year=2000}}', $prepared->parsed_text());
    }

    public function testDropDuplicatesChecksYearEmptyYear2000CitationYearYear2000Year20(): void {
        $text = '{{citation|year=|year 2000|year=2000}}';
        $prepared = $this->process_citation($text);
        $this->assertSame('{{citation|year=2000}}', $prepared->parsed_text());
    }

    public function testDropDuplicatesChecksYearEmptyYear2000CitationYear2000YearYear20(): void {
        $text = '{{citation|year 2000|year=|year=2000}}';
        $prepared = $this->process_citation($text);
        $this->assertSame('{{citation|year=2000}}', $prepared->parsed_text());
    }

    public function testDropDuplicatesChecksYear2000CitationCitationYear2000Year2000(): void {
        $text = '{{citation|year=2000|year 2000}}';
        $prepared = $this->process_citation($text);
        $this->assertSame('{{citation|year=2000}}', $prepared->parsed_text());
    }

    public function testDropDuplicatesChecksYear2000YearEmptyCitationYear2000Year2000(): void {
        $text = '{{citation|year=2000|year=2000|year 2000|year=|year=2000}}';
        $prepared = $this->process_citation($text);
        $this->assertSame('{{citation|year=2000}}', $prepared->parsed_text());
    }

    public function testConflictingRepeatedYearsAreMarkedAsDuplicates(): void {
        $text = '{{citation|year=2000|year=2001|year=2000|year=2001|year=2000}}';
        $prepared = $this->process_citation($text);
        $this->assertSame('{{citation|DUPLICATE_year=2000|DUPLICATE_year=2001|DUPLICATE_year=2000|DUPLICATE_year=2001|year=2000}}', $prepared->parsed_text());
    }

    public function testDropDuplicatesChecksYearEmptyYear2000CiteWebYearYear2000(): void {
        $text = "{{Cite web|year=|year=2000}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{Cite web|year=2000}}', $expanded->parsed_text());
    }

    public function testDropDuplicatesChecksYear2000CiteWebYear2000Year20(): void {
        $text = "{{Cite web|year=2000|year=2000}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{Cite web|year=2000}}', $expanded->parsed_text());
    }

    public function testDropDuplicatesChecksYear2000CiteWeb(): void {
        $text = "{{Cite web|year|year=2000}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{Cite web|year|year=2000}}', $expanded->parsed_text());
    }

    public function testDropDuplicatesChecksCiteWeb(): void {
        $text = "{{Cite web|year|year}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{Cite web|year|year}}', $expanded->parsed_text());
    }

    public function testDropDuplicatesChecksCiteWebCiteWebYearYear2000(): void {
        $text = "{{Cite web|year|year 2000}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{Cite web| date=2000 |year}}', $expanded->parsed_text());
    }

    public function testDropDuplicatesChecksCiteWebCiteWebYear2000Year(): void {
        $text = "{{Cite web|year 2000|year }}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{Cite web| date=2000 |year }}', $expanded->parsed_text());
    }

    public function testDropDuplicatesChecksYear2000YearEmptyCitationYear2000Year(): void {
        $text = '{{citation|year=2000|year=||||||||||||||||||||||||||||||||||||||||}}';
        $prepared = $this->process_citation($text);
        $this->assertSame('{{citation|year=2000}}', $prepared->parsed_text());
    }

    public function testDropDuplicatesChecksYearEmptyTitleYear2000(): void {
        $text = "{{citation|year=|title=X|year=2000}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{citation|title=X|year=2000}}', $expanded->parsed_text());
    }

    public function testDropDuplicatesChecksYear2000TitleYearEmpty(): void {
        $text = "{{citation|year=2000|title=X|year=}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('{{citation|year=2000|title=X}}', $expanded->parsed_text());
    }

    public function testDropDuplicatesChecksTitleEmptyYear2003TitleTen(): void {
        $text = '{{Cite web |title= | year=2003 | title= Ten}}'; // Something between the two but with blank first is different code path, and the item of interest is not year
        $expanded = $this->process_citation($text);
        $this->assertSame('{{Cite web | year=2003 | title= Ten}}', $expanded->parsed_text());
    }

    public function testDropDuplicatesChecksTitle2000TitleEmpty(): void {
        $text = '{{citation|title=2000|title=2000|title 2000|title=|title=2000}}';
        $prepared = $this->process_citation($text);
        $this->assertSame('{{citation|title=2000}}', $prepared->parsed_text());
    }

    public function testFixCAPSJunk(): void {
        $text = '{{citation|URL=X}}';
        $prepared = $this->process_citation($text);
        $this->assertSame('X', $prepared->get('url'));
        $this->assertNull($prepared->get2('URL'));
    }

    public function testFixCAPSJunkChecksUrl(): void {
        $text = '{{cite news|URL=X}}';
        $prepared = $this->process_citation($text);
        $this->assertSame('X', $prepared->get('url'));
        $this->assertNull($prepared->get2('URL'));
    }

    public function testFixCAPSJunkChecksUrlCiteNewsURLUrl(): void {
        $text = '{{cite news|URL=X|url=Y}}';
        $prepared = $this->process_citation($text);
        $this->assertSame('Y', $prepared->get('url'));
        $this->assertSame('X', $prepared->get('URL'));
    }

    public function testFixCAPSJunkChecksUrlCiteJournalURLUrl(): void {
        $text = '{{cite journal|URL=X|url=Y}}';
        $prepared = $this->process_citation($text);
        $this->assertSame('Y', $prepared->get('url'));
        $this->assertNull($prepared->get2('URL'));
        $this->assertSame('X', $prepared->get('DUPLICATE_url'));
    }

    public function testBadPunctuationChecksTitleHuhTitleHuh(): void {
        $text = '{{citation|title=:: Huh ::}}';
        $prepared = $this->make_citation($text);
        $prepared->tidy_parameter('title');
        $this->assertSame(':: Huh ::', $prepared->get2('title'));
    }

    public function testBadPunctuationChecksTitleHuhTitleHuhCitationTitleHuh(): void {
        $text = '{{citation|title=: Huh :}}';
        $prepared = $this->make_citation($text);
        $prepared->tidy_parameter('title');
        $this->assertSame('Huh', $prepared->get2('title'));
    }

    public function testBadPunctuationChecksTitleHuhTitleHuhTitle(): void {
        $text = '{{citation|title=; Huh ;;}}';
        $prepared = $this->make_citation($text);
        $prepared->tidy_parameter('title');
        $this->assertSame('Huh ;;', $prepared->get2('title'));
    }

    public function testWorkParamterChecksWorkRUBBISHTitleRubbishChapterDog(): void {
        $text = '{{citation|work=RUBBISH|title=Rubbish|chapter=Dog}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame('{{citation|title=Rubbish|chapter=Dog}}', $prepared->parsed_text());
    }

    public function testWorkParamterChecksSeriesKeepSeriesLoseWorkWorkKeepSeriesLoseWork(): void {
        $text = '{{cite book|series=Keep Series, Lose Work|work=Keep Series, Lose Work}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame('{{cite book|series=Keep Series, Lose Work}}', $prepared->parsed_text());
    }

    public function testWorkParamterChecksChapterBookChapterWorkBookChapter(): void {
        $text = '{{cite journal|chapter=A book chapter|work=A book chapter}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame('{{cite book|chapter=A book chapter}}', $prepared->parsed_text());
    }

    public function testWorkParamterChecksWorkLiveCitation(): void {
        $text = '{{citation|work=I Live}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame($text, $prepared->parsed_text());
    }

    public function testWorkParamterChecksSpecialInput(): void {
        $text = '{{not cite|work=xyz|chapter=xzy}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame('{{not cite|work=xyz|chapter=xzy}}', $prepared->parsed_text());
    }

    public function testWorkParamterChecksWorkXyzJournalXyz(): void {
        $text = '{{citation|work=xyz|journal=xyz}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame('{{citation|journal=Xyz}}', $prepared->parsed_text());
    }

    public function testWorkParamterChecksWorkEmptyChapterKeepWorkInCitationTemplate(): void {
        $text = '{{citation|work=|chapter=Keep work in Citation template}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame('{{citation|chapter=Keep work in Citation template}}', $prepared->parsed_text());
    }

    public function testWorkParamterChecksWorkWorkShouldBecomeJournalJournal(): void {
        $text = '{{cite journal|work=work should become journal}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame('{{cite journal|journal=Work Should Become Journal}}', $prepared->parsed_text());
    }

    public function testWorkParamterChecksWorkAbcMagazine(): void {
        $text = '{{cite magazine|work=abc}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame('{{cite magazine|magazine=abc}}', $prepared->parsed_text());
    }

    public function testWorkParamterChecksWorkEmptyJournal(): void {
        $text = '{{cite journal|work=}}';
        $prepared = $this->prepare_citation($text);
        $prepared->final_tidy();
        $this->assertSame('{{cite journal}}', $prepared->parsed_text());
    }

    public function testEmptyWorkAndIdAreOmittedAfterPageExpansion(): void {
        foreach (['cite journal', 'cite magazine', 'citation'] as $type) {
            $prefix = '{{' . $type . '|title=Study';
            $this->assertSame($prefix . '}}', $this->process_page($prefix . '|work= |id=}}')->parsed_text());
            foreach (['|work=<!-- keep -->|id=Catalog record', '|work<!-- keep -->=|id<!-- keep -->=', '|id=((0))'] as $fields) {
                $this->assertSame($prefix . $fields . '}}', $this->process_page($prefix . $fields . '}}')->parsed_text());
            }
        }
    }

    public function testOrigYearHandling(): void {
        $text = '{{cite book |year=2009 | origyear = 2000 }}';
        $prepared = $this->process_citation($text);
        $this->assertSame('2000', $prepared->get2('orig-date'));
        $this->assertNull($prepared->get2('orig-year'));
        $this->assertSame('2009', $this->getDateAndYear($prepared));
    }

    public function testDropAmazonKeepsPublisherPublisherAmazonCom(): void {
        $text = '{{Cite journal | publisher=amazon.com}}';
        $expanded = $this->process_citation($text);
        $this->assertNotNull($expanded->get2('publisher'));
    }

    public function testDropAmazonKeepsPublisherPublisherAmazonComUrlAmazonComStuff(): void {
        $text = '{{Cite journal | publisher=amazon.com|url=https://www.amazon.com/stuff}}';
        $expanded = $this->process_citation($text);
        $this->assertNotNull($expanded->get2('publisher'));
    }

    public function testDropAmazonRemovesPublisherPublisherAmazonComUrlAmazonComDp(): void {
        $text = '{{Cite journal | publisher=amazon.com|url=https://www.amazon.com/dp/}}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('publisher'));
    }

    public function testLongAuthorLists(): void {
        $text = '{{cite web | arxiv=1003.3124v2 |doi=<!--Do not add-->}}';
        $expanded = $this->process_citation($text);
        if ($expanded->first_author() === '') {
            $this->markTestSkipped('arXiv API did not respond (rate limited)');
        }
        $this->assertSame('The ATLAS Collaboration', $expanded->first_author());
    }

    public function testLongAuthorListLimitsDisplayedAuthorsWithoutDroppingNames(): void {
        // Same paper as testLongAuthorLists(), but CrossRef records full list of authors instead of collaboration name
        $text = '{{cite web | 10.1016/j.physletb.2010.03.064}}';
        $expanded = $this->process_citation($text);
        if ($expanded->get2('title') === null) {
            $this->markTestSkipped('CrossRef API did not respond (rate limit or outage)');
        }
        $this->assertSame('1', $expanded->get2('display-authors'));
        $this->assertSame('Aielli', $expanded->get2('last30'));
        $this->assertSame("Charged-particle multiplicities in pp interactions at <math>\sqrt{s}=900\\text{ GeV}</math> measured with the ATLAS detector at the LHC", $expanded->get2('title'));
        $this->assertNull($expanded->get2('last31'));
    }

    public function testInPress(): void {
        $this->flush(); // Flaky test - pubmed seems to be annoyed with us sometimes, so take a break
        $this->sleep_pubmed();
        $text = '{{Cite journal|pmid=9858586|date =in press}}';
        $expanded = $this->process_citation($text);
        if ($expanded->blank('last1')) {
            $this->markTestSkipped('PubMed API did not respond (rate limit or outage)');
        }
        $this->assertSame('1999', $this->getDateAndYear($expanded));
    }

    public function testISODates(): void {
        $text = '{{cite book |author=Me |title=Title |year=2007-08-01 }}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('2007-08-01', $prepared->get2('date'));
        $this->assertNull($prepared->get2('year'));
    }

    public function testAccessDateMalformedWithHyphen(): void {
        // Malformed parameter: access-date-2025-07-13 (missing equals sign)
        $text = '{{cite web |date=2025-05-01 |title=Test Title |url=https://example.com |access-date-2025-07-13 |website=example.com}}';
        $prepared = $this->prepare_citation($text);
        $access_date = $prepared->get2('access-date');
        $this->assertSame('13 July 2025', $access_date);
    }

    public function testAccessDateProperlyFormatted(): void {
        // Properly formatted parameter should work correctly
        $text = '{{cite web |title=Test |url=https://example.com |access-date=2025-07-13}}';
        $prepared = $this->prepare_citation($text);
        $access_date = $prepared->get2('access-date');
        $this->assertSame('2025-07-13', $access_date);
    }

    public function testDateMalformedWithSpace(): void {
        // Parameter with space separator instead of equals
        $text = '{{cite web |title=Test |url=https://example.com |date 2025-03-15}}';
        $prepared = $this->prepare_citation($text);
        $date = $prepared->get2('date');
        $this->assertSame('15 March 2025', $date);
    }

    public function testBlockedUrlDomain_ci_nii(): void {
        $text = "{{Cite web|title=Test}}";
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('url', 'https://ci.nii.ac.jp/naid/12345'));
        $this->assertNull($expanded->get2('url'));
    }

    public function testBlockedUrlDomain_cir_nii(): void {
        $text = "{{Cite journal|title=Test}}";
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('url', 'https://cir.nii.ac.jp/crid/1234567890'));
        $this->assertNull($expanded->get2('url'));
    }

    public function testBlockedUrlDomain_infoscience(): void {
        $text = "{{Cite book|title=Test}}";
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('chapter-url', 'https://infoscience.epfl.ch/record/12345'));
        $this->assertNull($expanded->get2('chapter-url'));
    }

    public function testBlockedUrlDomain_caseInsensitive(): void {
        $text = "{{Cite web|title=Test}}";
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('url', 'https://CI.NII.AC.JP/naid/12345'));
        $this->assertNull($expanded->get2('url'));
    }

    public function testBlockedUrlDomain_nonUrlParam(): void {
        // Should not block domains in non-URL parameters
        $text = "{{Cite web|title=Test}}";
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('journal', 'ci.nii.ac.jp Journal'));
        // Note: journal values go through title_case() which capitalizes first letter
        $this->assertSame('Ci.nii.ac.jp Journal', $expanded->get2('journal'));
    }

    public function testBlockedUrlDomain_normalUrl(): void {
        // Should allow normal URLs that don't contain blocked domains
        $text = "{{Cite web|title=Test}}";
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('url', 'https://www.example.com/article'));
        $this->assertSame('https://www.example.com/article', $expanded->get2('url'));
    }

    public function testBlockedUrlDomain_entry_url(): void {
        $text = "{{Cite encyclopedia|title=Test}}";
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('entry-url', 'https://infoscience.epfl.ch/record/123'));
        $this->assertNull($expanded->get2('entry-url'));
    }

    public function testBlockedUrlDomain_event_url(): void {
        $text = "{{Cite conference|title=Test}}";
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('event-url', 'https://ci.nii.ac.jp/event/123'));
        $this->assertNull($expanded->get2('event-url'));
    }

    public function testBlockedUrlPrefix_blocks_gbv_dms(): void {
        $text = "{{Cite web|title=Test}}";
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('url', 'https://www.gbv.de/dms/file.pdf'));
        $this->assertFalse($expanded->add_if_new('url', 'http://www.gbv.de/dms/file.pdf'));
        $this->assertFalse($expanded->add_if_new('url', 'HTTPS://WWW.GBV.DE/DMS/file.pdf'));
        $this->assertNull($expanded->get2('url'));
    }

    public function testBlockedUrlPrefix_allows_other_gbv_paths(): void {
        $text = "{{Cite web|title=Test}}";
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('url', 'https://www.gbv.de/other/path/file.pdf'));
        $this->assertSame('https://www.gbv.de/other/path/file.pdf', $expanded->get2('url'));
        $expanded2 = $this->make_citation($text);
        $this->assertTrue($expanded2->add_if_new('url', 'https://www.gbv.de/'));
        $this->assertSame('https://www.gbv.de/', $expanded2->get2('url'));
    }

    public function testBlockedUrlPrefix_multiple_url_params(): void {
        $text = "{{Cite book|title=Test}}";
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('chapter-url', 'https://www.gbv.de/dms/file.pdf'));
        $this->assertNull($expanded->get2('chapter-url'));
        $this->assertFalse($expanded->add_if_new('url', 'https://ci.nii.ac.jp/naid/123'));
        $this->assertNull($expanded->get2('url'));
    }

    public function testNoDuplicateChapterContribution(): void {
        $text = '{{citation|contribution=My Chapter|contribution-url=https://example.com}}';
        $template = $this->make_citation($text);
        $result = $template->add_if_new('chapter', 'Test Chapter');
        $this->assertFalse($result);
        $this->assertFalse($template->has('chapter'));
    }

    public function testNoDuplicateContributionChapter(): void {
        $text = '{{citation|chapter=My Chapter|chapter-url=https://example.com}}';
        $template = $this->make_citation($text);
        $result = $template->add_if_new('contribution', 'Test Contribution');
        $this->assertFalse($result);
        $this->assertFalse($template->has('contribution'));
    }

    public function testNoChapterWhenJournalInCitation(): void {
        $text = '{{citation|journal=Nature|title=Test Article}}';
        $template = $this->make_citation($text);
        $result = $template->add_if_new('chapter', 'Some Chapter');
        $this->assertFalse($result);
        $this->assertFalse($template->has('chapter'));
    }

    public function testAddIfNewRejectsBadCheckDigitIsbn(): void {
        $text = '{{cite book | title = T | date = 2010 }}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('isbn', '978-0-306-40615-8'));
        $this->assertNull($template->get2('isbn'));
        $this->assertTrue($template->add_if_new('isbn', '978-0-306-40615-7'));
        $this->assertSame('978-0-306-40615-7', $template->get2('isbn'));
    }

    public function testAddIfNewRejectsMalformedArxiv(): void {
        $text = '{{cite journal | title = X | journal = J }}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('arxiv', 'bogus'));
        $this->assertNull($template->get2('arxiv'));
        $this->assertTrue($template->add_if_new('arxiv', '1706.05013'));
        $this->assertSame('1706.05013', $template->get2('arxiv'));
    }

    public function testAddIfNewRejectsMalformedPmid(): void {
        $text = '{{cite journal | title = X | journal = J }}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('pmid', 'notanumber'));
        $this->assertNull($template->get2('pmid'));
    }

    public function testAddIfNewRejectsMalformedPmc(): void {
        $text = '{{cite journal | title = X | journal = J }}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('pmc', 'notnumeric'));
        $this->assertNull($template->get2('pmc'));
    }

    public function testAddIfNewNormalizesPmcPrefix(): void {
        $text = '{{cite journal | title = X | journal = J | pmid = 12345 }}';
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('pmc', 'PMC1234567'));
        $this->assertSame('1234567', $template->get2('pmc'));
    }

    public function testAddIfNewRejectsGenericTitle(): void {
        $text = '{{cite journal | title = X | journal = J }}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('title', 'No Title'));
        $this->assertSame('X', $template->get2('title'));
    }

    public function testValidateAndAddRejectsGenericName(): void {
        $text = '{{cite journal | title = X | journal = J }}';
        $template = $this->make_citation($text);
        $template->validate_and_add('last1', 'google', '', '', false); // lowercase: only the generic-name gate catches it
        $this->assertNull($template->get2('last1'));
        $template->validate_and_add('last1', 'Smith', 'John', '', false);
        $this->assertNotNull($template->get2('last1'));
    }

    public function testValidateAndAddKeepsGivenNameEd(): void {
        // The common given name "Ed" must not be rejected as a generic name.
        $text = '{{cite journal | title = X | journal = J }}';
        $template = $this->make_citation($text);
        $template->validate_and_add('last1', 'Sheeran', 'Ed', '', false);
        $this->assertNotNull($template->get2('last1'));
    }

    public function testAuthorIsHumanKeepsCombinedEdName(): void {
        // Combined "Last, First" strings (as produced by first_author()) must
        // not be rejected just because the first name is the common "Ed".
        $this->assertTrue(author_is_human('Sheeran, Ed'));
        $this->assertTrue(author_is_human('Sheeran, John'));
    }

    public function testAddIfNewRejectsMalformedUrl(): void {
        $text = '{{cite journal | title = X | journal = J }}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('url', 'not a url'));
        $this->assertNull($template->get2('url'));
        $this->assertTrue($template->add_if_new('url', 'https://example.com'));
        $this->assertSame('https://example.com', $template->get2('url'));
    }

    public function testFloatingWwwUrlGetsScheme(): void {
        $text = '{{cite journal | title = X | journal = J |  www.example.com/article }}';
        $expanded = $this->process_citation($text);
        $this->assertSame('https://www.example.com/article', $expanded->get2('url'));
    }

    public function testAddIfNewRejectsOrcidUrl(): void {
        // ORCID URLs identify authors, not the cited work: the bot should
        // never add one as |url= (User talk:Citation bot "Bad ORCID link",
        // "Adds ORCID URL with invalid character...").
        $text = '{{cite journal | title = X | journal = J }}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('url', 'https://orcid.org/0000-0003-0487-0196'));
        $this->assertNull($template->get2('url'));
        $this->assertFalse($template->add_if_new('url', 'http://orcid.org/0000-0001-9153-2907'));
        $this->assertNull($template->get2('url'));
        $this->assertTrue($template->add_if_new('url', 'https://example.com/article'));
        $this->assertSame('https://example.com/article', $template->get2('url'));
    }

    public function testAddIfNewRejectsTimestamplessArchiveUrl(): void {
        $text = '{{cite journal | title = X | journal = J }}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('archive-url', 'https://perma.cc/ABCD-1234'));
        $this->assertNull($template->get2('archive-url'));
        $this->assertTrue($template->add_if_new('archive-url', 'https://web.archive.org/web/20200101000000/https://example.com'));
        $this->assertNotNull($template->get2('archive-url'));
    }
}
