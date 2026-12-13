<?php
declare(strict_types=1);

/*
 * Tests for Template.php
 */

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class TemplatePart3Test extends testBaseClass {

    public function testExactTemplateNameAliases(): void {
        foreach ([
            'cite work' => 'cite book',
            'cite chapter' => 'cite book',
            'cite newspaper' => 'cite news',
            'cite website' => 'cite web',
            'cite manual' => 'cite book',
            'cite paper' => 'cite journal',
            'cite contribution' => 'cite encyclopedia',
            'cite periodical' => 'cite magazine',
            'cite' => 'citation',
        ] as $alias => $canonical) {
            $template = $this->make_citation('{{' . $alias . '|title=Example}}');
            $this->assertSame($canonical, $template->wikiname(), $alias);
        }
        $mixed = $this->make_citation('{{CiTe_WeBsItE|title=Example}}');
        $this->assertSame('cite web', $mixed->wikiname());
    }

    public function testSharedIdentifierOpeningGuardPreservesCommentOnlyValues(): void {
        $template = $this->make_citation(
            '{{cite web|title=Example|oclc=<!-- -->|s2cid=S2CID: 12345|ssrn=<!-- -->|pmc=PMC54321}}'
        );
        $method = new \ReflectionMethod(Template::class, 'identifier_tidy_value');
        $this->assertNull($method->invoke($template, 'oclc'));
        $this->assertNull($method->invoke($template, 'ssrn'));
        $this->assertNull($method->invoke($template, 'missing'));
        $this->assertSame('S2CID: 12345', $method->invoke($template, 's2cid'));
        $this->assertSame('PMC54321', $method->invoke($template, 'pmc'));
    }

    public function testRxivParameterFilteringRejectsUnknownServer(): void {
        $template = $this->make_citation('{{cite journal|title=Preprint|issue=7}}');
        $method = new \ReflectionMethod(Template::class, 'remove_disallowed_rxiv_parameters');
        try {
            $method->invoke($template, 'unknown');
            $this->fail('An unsupported preprint server must be rejected');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame('Unsupported preprint server: unknown', $e->getMessage());
        }
        $this->assertSame('7', $template->get('issue'));
    }

    public function testPreprintConversionSharesServerAwareParameterFiltering(): void {
        foreach ([
            ['bioRxiv', '10.1101/2020.01.01.123456', 'cite biorxiv', 'biorxiv'],
            ['medRxiv', '10.1101/2020.01.01.12345678', 'cite medrxiv', 'medrxiv'],
        ] as [$journal, $doi, $expected_name, $id_field]) {
            $template = $this->make_citation(
                '{{cite journal|title=Preprint|journal=' . $journal . '|doi=' . $doi .
                '|last1=Smith|editor1-last=Jones|quote=Preserve|issue=9|volume=2}}'
            );
            $template->tidy_parameter('journal');
            $this->assertSame($expected_name, $template->wikiname());
            $this->assertSame('Smith', $template->get2('last1'));
            $this->assertSame('Jones', $template->get2('editor1-last'));
            $this->assertSame('Preserve', $template->get2('quote'));
            $this->assertNull($template->get2('issue'));
            $this->assertNull($template->get2('volume'));
            $this->assertNotNull($template->get2($id_field));
        }
    }

    public function testPublisherKeepsFullNameWhenShortenedNameIsRejected(): void {
        $template = $this->make_citation('{{cite book|title=Example}}');
        $this->assertTrue($template->add_if_new('publisher', 'Page Publishing'));
        $this->assertSame('Page Publishing', $template->get('publisher'));
        $template = $this->make_citation('{{cite book|title=Example}}');
        $this->assertFalse($template->add_if_new('publisher', 'NONE Publishing'));
    }

    public function testShortPublisherNamesCanBeAdded(): void {
        foreach (['岩波書店', 'MIT', 'PLOS', 'P.U.F.', '北京大学'] as $name) {
            $template = $this->make_citation('{{cite book|title=Example}}');
            $this->assertTrue($template->add_if_new('publisher', $name), $name);
            $this->assertSame($name, $template->get('publisher'));
        }
        foreach (['[s.n.]', 'N/A', 'N. D.', 'unknown', '1234', '??', 'A', 'Inc', 'INC', 'MIT123', '2020 MIT',
            '不明', '未知', 'б.и.', 'S.L.', 'NONE', 'NULL', 'TBD', 'PDF'] as $name) {
            $template = $this->make_citation('{{cite book|title=Example}}');
            $this->assertFalse($template->add_if_new('publisher', $name), $name);
            $this->assertNull($template->get2('publisher'));
        }
    }

    public function testND(): void {  // n.d. is special case that the template recognizes.  Must protect final period.
        $text = '{{Cite journal|date =n.d.}}';
        $expanded = $this->process_citation($text);
        $this->assertSame($text, $expanded->parsed_text());

        $text = '{{Cite journal|year=n.d.}}';
        $expanded = $this->process_citation($text);
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testEndNoteChecksTitleChaucerGeoffrey(): void {
        $book = '{{Cite book |
%0 Book
%A Geoffrey Chaucer
%D 1957
%T The Works of Geoffrey Chaucer
%E F.
%I Houghton
%C Boston
%N 2nd
            }}'; // Not quite clear how %E and %N should be handled here. Needs an assertion.
        $prepared = $this->prepare_citation($book);
        $this->assertSame('Chaucer, Geoffrey', $prepared->first_author());
        $this->assertSame('The Works of Geoffrey Chaucer', $prepared->get2('title'));
        $this->assertSame('1957', $this->getDateAndYear($prepared));
        $this->assertSame('Houghton', $prepared->get2('publisher'));
        $this->assertSame('Boston', $prepared->get2('location'));
    }

    public function testEndNoteChecksTitleClarkHerbert(): void {
        $article = '{{Cite journal |
%0 Journal Article
%A Herbert H. Clark
%D 1982
%T Hearers and Speech Acts
%B Language
%V 58
%P 332-373
            }}'; // Not sure how %B should be handled; needs an assertion.
        $prepared = $this->process_citation($article);
        $this->assertSame('Clark, Herbert H.', $prepared->first_author());
        $this->assertSame('1982', $this->getDateAndYear($prepared));
        $this->assertSame('Hearers and Speech Acts', $prepared->get2('title'));
        $this->assertSame('58', $prepared->get2('volume'));
        $this->assertSame('332–373', $prepared->get2('pages'));
    }

    public function testEndNoteChecksTitleCantucciElena(): void {
        $thesis = '{{Citation |
%0 Thesis
%A Cantucci, Elena
%T Permian strata in South-East Asia
%D 1990
%I University of California, Berkeley
%R 10.1038/ntheses.01928
%@ Ignore
%9 Dissertation}}';
        $prepared = $this->process_citation($thesis);
        $this->assertSame('Cantucci, Elena', $prepared->first_author());
        $this->assertSame('Permian strata in South-East Asia', $prepared->get2('title'));
        $this->assertSame('1990', $this->getDateAndYear($prepared));
        $this->assertSame('University of California, Berkeley', $prepared->get2('publisher'));
        $this->assertSame('10.1038/ntheses.01928', $prepared->get2('doi'));
    }

    public function testEndNoteChecksTitleThisTitle(): void {
        $code_coverage1 = '{{Citation |
%0 Journal Article
%T This Title
%R NOT_A_DOI
%@ 9999-9999}}';
        $prepared = $this->process_citation($code_coverage1);
        $this->assertSame('This Title', $prepared->get2('title'));
        $this->assertNull($prepared->get2('issn')); // ISSNs are no longer added to citations
        $this->assertNull($prepared->get2('doi'));
    }

    public function testEndNoteChecksTitleThisTitleThisTitle(): void {
        $code_coverage2 = '{{Citation |
%0 Book
%T This Title
%@ 0-306-40615-2}}';
        $prepared = $this->process_citation($code_coverage2);
        $this->assertSame('This Title', $prepared->get2('title'));
        $this->assertSame('0-306-40615-2', $prepared->get2('isbn'));
    }

    public function testConvertingISBN10Dashes(): void {
        $text = "{{cite book|isbn=|year=2000}}";
        $prepared = $this->prepare_citation($text);
        $prepared->add_if_new('isbn', '0974900907');
        $this->assertSame('0-9749009-0-7', $prepared->get2('isbn'));  // added with dashes
    }

    public function testConvertingISBN10DashesX(): void {
        $text = "{{cite book|isbn=|year=2000}}";
        $prepared = $this->prepare_citation($text);
        $prepared->add_if_new('isbn', '155404295X');
        $this->assertSame('1-55404-295-X', $prepared->get2('isbn'));  // added with dashes
    }

    public function testEtAl(): void {
        $text = '{{cite book |auths=Alfred A Albertstein, Bertie B Benchmark, Charlie C. Chapman et al. }}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('Albertstein, Alfred A.', $prepared->first_author());
        $this->assertSame('Charlie C.', $prepared->get2('first3'));
        $this->assertSame('etal', $prepared->get2('display-authors'));
    }

    public function testEtAlAsAuthorChecksDisplayAuthorsEtalAuthor1AlfredAlbertstein(): void {
        $text = '{{cite book |author1=Alfred A Albertstein|author2= Bertie B Benchmark|author3 = et al. }}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('etal', $prepared->get2('display-authors'));
        $this->assertNull($prepared->get2('author3'));
    }

    public function testEtAlAsAuthorChecksDisplayAuthorsEtalAuthor1AlfredAlbertsteinCiteBookAuthor1AlfredAlberts(): void {
        $text = '{{cite book |author1=Alfred A Albertstein|author2= Bertie B Benchmark|last3 = et al. }}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('etal', $prepared->get2('display-authors'));
        $this->assertNull($prepared->get2('last3'));
    }

    public function testEtAlAsAuthorChecksDisplayAuthorsEtalAuthor1AlfredAlbertsteinEtal(): void {
        $text = '{{cite book |author1=Alfred A Albertstein|author2= Bertie B Benchmark|author3 = etal. }}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('etal', $prepared->get2('display-authors'));
        $this->assertNull($prepared->get2('author3'));
    }

    public function testEtAlAsAuthorChecksDisplayAuthorsEtalAuthor1AlfredAlbertsteinDisplayAuthors(): void {
        $text = '{{cite book |author1=Alfred A Albertstein|author2= Bertie B Benchmark|last3 = etal }}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('etal', $prepared->get2('display-authors'));
        $this->assertNull($prepared->get2('last3'));
    }

    public function testEtAlAsAuthorChecksDisplayAuthorsEtal(): void {
        $text = '{{cite book|last1=etal}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('etal', $prepared->get2('display-authors'));
        $this->assertNull($prepared->get2('last1'));
    }

    public function testEtAlAsAuthorChecksDisplayAuthorsEtalCiteBookLast1EtAl(): void {
        $text = '{{cite book|last1=et al}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('etal', $prepared->get2('display-authors'));
        $this->assertNull($prepared->get2('last1'));
    }

    public function testEtAlAsAuthorChecksDisplayAuthorsEtalEtal(): void {
        $text = '{{cite book|last1=et al}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('etal', $prepared->get2('display-authors'));
        $this->assertNull($prepared->get2('last1'));
    }

    public function testWebsite2UrlRemovesUrlWebsiteTtpExampleOrg(): void {
        $text = '{{cite book |website=ttp://example.org }}';
        $prepared = $this->prepare_citation($text);
        $this->assertNull($prepared->get2('url'));
    }

    public function testWebsite2UrlRemovesUrlWebsiteExampleOrg(): void {
        $text = '{{cite book |website=example.org }}';
        $prepared = $this->prepare_citation($text);
        $this->assertNull($prepared->get2('url'));
    }

    public function testWebsite2UrlKeepsUrlWebsiteTtpJstorOrgPdf123456(): void {
        $text = '{{cite book |website=ttp://jstor.org/pdf/123456 | jstor=123456 }}';
        $prepared = $this->prepare_citation($text);
        $this->assertNotNull($prepared->get2('url'));
    }

    public function testWebsite2UrlRemovesUrlABCWebsiteABC(): void {
        $text = '{{cite book |website=ABC}}';
        $prepared = $this->prepare_citation($text);
        $this->assertNull($prepared->get2('url'));
        $this->assertSame('ABC', $prepared->get2('website'));
    }

    public function testWebsite2UrlRemovesUrlABCXYZWebsiteABCXYZ(): void {
        $text = '{{cite book |website=ABC XYZ}}';
        $prepared = $this->prepare_citation($text);
        $this->assertNull($prepared->get2('url'));
        $this->assertSame('ABC XYZ', $prepared->get2('website'));
    }

    public function testWebsite2UrlRemovesUrlABCHaveSpacesInMeWebsiteABCHaveSpacesInMe(): void {
        $text = '{{cite book |website=http://ABC/ I have Spaces in Me}}';
        $prepared = $this->prepare_citation($text);
        $this->assertNull($prepared->get2('url'));
        $this->assertSame('http://ABC/ I have Spaces in Me', $prepared->get2('website'));
    }

    public function testHearst (): void {
        $text = '{{cite book|url=http://books.google.com/books?id=p-IDAAAAMBAJ&lpg=PA195&dq=Popular%20Science%201930%20plane%20%22Popular%20Mechanics%22&pg=PA194#v=onepage&q&f=true}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('Hearst Magazines', $expanded->get2('publisher'));
        $this->assertNull($expanded->get2('last1'));
        $this->assertNull($expanded->get2('last'));
        $this->assertNull($expanded->get2('author'));
        $this->assertNull($expanded->get2('author1'));
        $this->assertNull($expanded->get2('authors'));
        $this->assertSame('https://books.google.com/books?id=p-IDAAAAMBAJ&dq=Popular%20Science%201930%20plane%20%22Popular%20Mechanics%22&pg=PA194', $expanded->get2('url'));
    }

    public function testHearst2 (): void {
        $text = '{{cite book|url=http://books.google.com/books?id=p-IDAAAAMBAJ&lpg=PA195&dq=Popular%20Science%201930%20plane%20%22Popular%20Mechanics%22&pg=PA194#v=snippet&q&f=true}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('Hearst Magazines', $expanded->get2('publisher'));
        $this->assertNull($expanded->get2('last1'));
        $this->assertNull($expanded->get2('last'));
        $this->assertNull($expanded->get2('author'));
        $this->assertNull($expanded->get2('author1'));
        $this->assertNull($expanded->get2('authors'));
        $this->assertSame('https://books.google.com/books?id=p-IDAAAAMBAJ&dq=Popular%20Science%201930%20plane%20%22Popular%20Mechanics%22&pg=PA194', $expanded->get2('url'));
    }

    public function testInternalCaps(): void { // checks for title formatting in tidy() not breaking things
        $text = '{{cite journal|journal=ZooTimeKids}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('ZooTimeKids', $prepared->get2('journal'));
    }

    public function testCapsAfterColonAndPeriodJournalTidy(): void {
        $text = '{{Cite journal |journal=In Journal Titles: a word following punctuation needs capitals. Of course.}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('In Journal Titles: A Word Following Punctuation Needs Capitals. Of Course.',
                                      $prepared->get2('journal'));
    }

    public function testExistingWikiText(): void { // checks for formatting in tidy() not breaking things
        $text = '{{cite journal|title=[[Zootimeboys]] and Girls|journal=[[Zootimeboys]] and Girls}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('Zootimeboys and Girls', $prepared->get2('journal'));
        $this->assertSame('[[Zootimeboys]] and Girls', $prepared->get2('title'));
    }

    public function testNewWikiText(): void { // checks for new information that looks like wiki text and needs escaped
        $text = '{{Cite journal|doi=10.1021/jm00193a001|pmid=<!-- -->|pmc=<!-- -->}}';   // This has greek letters, [, ], (, and ).
        $expanded = $this->process_citation($text);
        $this->assertSame('Synthetic studies on β-lactam antibiotics. Part 10. Synthesis of 7β-&#91;2-carboxy-2-(4-hydroxyphenyl)acetamido&#93;-7.alpha.-methoxy-3-&#91;&#91;(1-methyl-1H-tetrazol-5-yl)thio&#93;methyl&#93;-1-oxa-1-dethia-3-cephem-4-carboxylic acid disodium salt (6059-S) and its related 1-oxacephems', $expanded->get2('title'));
    }

    public function testZooKeysChecksJournalZooKeysDoi103897Zookeys44577Pmid(): void {
        $text = '{{Cite journal|doi=10.3897/zookeys.445.7778|pmid=<!-- -->|pmc=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('ZooKeys', $expanded->get2('journal'));
        $this->assertSame('445', $expanded->get2('issue'));
        $this->assertNull($expanded->get2('volume'));
    }

    public function testZooKeysChecksIssue445Doi103897Zookeys44577JournalZookeys(): void {
        $text = '{{Cite journal|doi=10.3897/zookeys.445.7778|journal=[[Zookeys]]|pmid=<!-- -->|pmc=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('445', $expanded->get2('issue'));
        $this->assertNull($expanded->get2('volume'));
    }

    public function testZooKeysChecksIssue551TitleAnUpdatedChecklistOfTheAntJournalZooKeys(): void {
        $text = "{{cite journal|last1=Bharti|first1=H.|last2=Guénard|first2=B.|last3=Bharti|first3=M.|last4=Economo|first4=E.P.|title=An updated checklist of the ants of India with their specific distributions in Indian states (Hymenoptera, Formicidae)|journal=ZooKeys|date=2016|volume=551|pages=1–83|doi=10.3897/zookeys.551.6767|pmid=26877665|pmc=4741291}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('551', $expanded->get2('issue'));
        $this->assertNull($expanded->get2('volume'));
    }

    public function testZooKeysDoiTidyRemovesJournal123Doi103897Zookeys12332Pmid(): void {
        $text = '{{Cite journal|doi=10.3897//zookeys.123.322222|pmid=<!-- -->|pmc=<!-- -->}}'; // Note extra slash for fun
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('doi');
        $this->assertNull($expanded->get2('journal'));
        $this->assertSame('123', $expanded->get2('issue'));
    }

    public function testZooKeysDoiTidyRemovesJournal123Doi103897Zookeys12332Issue2323323(): void {
        $text = '{{Cite journal|doi=10.3897/zookeys.123.322222|issue=2323323|pmid=<!-- -->|pmc=<!-- -->}}';
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('doi');
        $this->assertNull($expanded->get2('journal'));
        $this->assertSame('123', $expanded->get2('issue'));
    }

    public function testZooKeysDoiTidyRemovesJournal123Doi103897Zookeys12332PmidCiteJournalDoi103897Zookeys(): void {
        $text = '{{Cite journal|doi=10.3897/zookeys.123.322222|number=2323323|pmid=<!-- -->|pmc=<!-- -->}}';
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('doi');
        $this->assertNull($expanded->get2('journal'));
        $this->assertSame('123', $expanded->get2('issue'));
    }

    public function testZooKeysDoiTidyRemovesJournalDoi103897Zookeys12332PmidPmc(): void {
        $text = '{{Cite journal|doi=10.3897/zookeys.123.322222X|pmid=<!-- -->|pmc=<!-- -->}}';
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('doi');
        $this->assertNull($expanded->get2('journal'));
        $this->assertNull($expanded->get2('issue'));
    }

    public function testOrthodontist(): void {
        $text = '{{Cite journal|doi=10.1043/0003-3219(BADBADBAD}}'; // These will never work
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('doi');
        $this->assertNull($expanded->get2('doi'));
    }

    public function testZooKeysAddIssue(): void {
        $text = '{{Cite journal|journal=[[ZooKeys]]}}';
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('volume', '33'));
        $this->assertNull($expanded->get2('volume'));
        $this->assertSame('33', $expanded->get2('issue'));
    }

    public function testEJTVolumePreserved(): void {
        $text = '{{Cite journal|journal=[[European Journal of Taxonomy]]|volume=720|issue=1}}';
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('volume');
        $expanded->tidy_parameter('issue');
        $this->assertSame('720', $expanded->get2('volume'));
        $this->assertSame('1', $expanded->get2('issue'));
    }

    public function testEJTVolumeOnly(): void {
        $text = '{{Cite journal|journal=[[European Journal of Taxonomy]]|volume=720}}';
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('volume');
        $this->assertSame('720', $expanded->get2('volume'));
        $this->assertNull($expanded->get2('issue'));
    }

    public function testEJTAddVolume(): void {
        $text = '{{Cite journal|journal=[[European Journal of Taxonomy]]}}';
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('volume', '720'));
        $this->assertSame('720', $expanded->get2('volume'));
        $this->assertNull($expanded->get2('issue'));
    }

    public function testEJTStaleIssueHeals(): void {
        $text = '{{Cite journal|journal=[[European Journal of Taxonomy]]|issue=921|doi=https://doi.org/10.5852/ejt.2024.921.2417}}';
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('volume', '921'));
        $this->assertSame('921', $expanded->get2('volume'));
        $this->assertNull($expanded->get2('issue'));
    }

    public function testEJTStaleIssueHealsWithCommentedDOI(): void {
        $text = '{{Cite journal|journal=[[European Journal of Taxonomy]]|issue=921|doi=10.5852/ejt.2024.921.2417<!-- verify -->}}';
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('volume', '921'));
        $this->assertSame('921', $expanded->get2('volume'));
        $this->assertNull($expanded->get2('issue'));
    }

    public function testEJTOldIssuePreserved(): void {
        $text = '{{Cite journal|journal=European Journal of Taxonomy|issue=359|doi=10.5852/ejt.2017.359}}';
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('volume');
        $expanded->tidy_parameter('issue');
        $this->assertNull($expanded->get2('volume'));
        $this->assertSame('359', $expanded->get2('issue'));
    }

    public function testEJTNoDOIVolumePreserved(): void {
        $text = '{{Cite journal|journal=European Journal of Taxonomy|volume=720}}';
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('volume');
        $expanded->tidy_parameter('issue');
        $this->assertSame('720', $expanded->get2('volume'));
        $this->assertNull($expanded->get2('issue'));
    }

    public function testEJTOldStyleVolumeRefused(): void {
        // Old-style EJT numbers are issues, not volumes (#12 follow-up)
        $text = '{{Cite journal|journal=European Journal of Taxonomy|issue=45|doi=10.5852/ejt.2013.45}}';
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('volume', '45'));
        $this->assertNull($expanded->get2('volume'));
        $this->assertSame('45', $expanded->get2('issue'));
    }

    public function testEJTOldStyleDifferentVolumeAllowed(): void {
        // Fail open when the value does not match the DOI number
        $text = '{{Cite journal|journal=European Journal of Taxonomy|issue=45|doi=10.5852/ejt.2013.45}}';
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('volume', '46'));
        $this->assertSame('46', $expanded->get2('volume'));
        $this->assertSame('45', $expanded->get2('issue'));
    }

    public function testEJTOldHandVolumeBecomesIssue(): void {
        // Old-style numbers are issues: hand-written volume with blank issue is corrected
        $text = '{{Cite journal|journal=European Journal of Taxonomy|volume=467|doi=10.5852/ejt.2018.467}}';
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('volume');
        $this->assertNull($expanded->get2('volume'));
        $this->assertSame('467', $expanded->get2('issue'));
    }

    public function testEJTOldVolumeMismatchPreserved(): void {
        // Fail open when the volume does not match the old DOI number
        $text = '{{Cite journal|journal=European Journal of Taxonomy|volume=99|doi=10.5852/ejt.2018.467}}';
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('volume');
        $this->assertSame('99', $expanded->get2('volume'));
        $this->assertNull($expanded->get2('issue'));
    }

    public function testEJTNoDOIVolumePreservedInTidy(): void {
        // No DOI means no era corroboration: preserve user data as-is
        $text = '{{Cite journal|journal=European Journal of Taxonomy|volume=467}}';
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('volume');
        $this->assertSame('467', $expanded->get2('volume'));
        $this->assertNull($expanded->get2('issue'));
    }

    public function testEJTArticleIdPagesRejected(): void {
        // Bare EJT article IDs are not page ranges: refuse, keeping the real range
        $text = '{{Cite journal|journal=European Journal of Taxonomy|pages=1–51|doi=10.5852/ejt.2024.961.2681}}';
        $expanded = $this->make_citation($text);
        $this->assertFalse($expanded->add_if_new('pages', '2681'));
        $this->assertSame('1–51', $expanded->get2('pages'));
        $this->assertNull($expanded->get2('page'));
    }

    public function testEJTArticleIdPageConverts(): void {
        // Existing bare EJT article ID in page= belongs in article-number
        $text = '{{Cite journal|journal=European Journal of Taxonomy|page=2681|doi=10.5852/ejt.2024.961.2681}}';
        $expanded = $this->make_citation($text);
        $expanded->final_tidy();
        $this->assertNull($expanded->get2('page'));
        $this->assertSame('2681', $expanded->get2('article-number'));
    }

    public function testEJTRangeAddUnaffected(): void {
        // Ordinary ranges still add normally on blank page slots
        $text = '{{Cite journal|journal=European Journal of Taxonomy|doi=10.5852/ejt.2024.961.2681}}';
        $expanded = $this->make_citation($text);
        $this->assertTrue($expanded->add_if_new('pages', '1-51'));
        $this->assertSame('1–51', $expanded->get2('pages'));
    }

    public function testNonEJTArticleIdPageUntouched(): void {
        // EJT-scoped logic must not touch other journals
        $text = '{{Cite journal|journal=Nature|page=2681|doi=10.1038/nature12373}}';
        $expanded = $this->make_citation($text);
        $expanded->final_tidy();
        $this->assertSame('2681', $expanded->get2('page'));
        $this->assertNull($expanded->get2('article-number'));
    }

    public function testEJTPluralArticleIdConverts(): void {
        // Same conversion through the plural slot
        $text = '{{Cite journal|journal=European Journal of Taxonomy|pages=2681|doi=10.5852/ejt.2024.961.2681}}';
        $expanded = $this->make_citation($text);
        $expanded->final_tidy();
        $this->assertNull($expanded->get2('pages'));
        $this->assertSame('2681', $expanded->get2('article-number'));
    }

    public function testEJTOldCommentedVolumeBecomesIssue(): void {
        // Comment-guarded volume still matches after stripping (comment text itself is sanitized on move)
        $text = '{{Cite journal|journal=European Journal of Taxonomy|volume=467<!-- -->|doi=10.5852/ejt.2018.467}}';
        $expanded = $this->make_citation($text);
        $expanded->tidy_parameter('volume');
        $this->assertNull($expanded->get2('volume'));
        $this->assertStringStartsWith('467', (string) $expanded->get2('issue'));
    }

    public function testExistingTitleItalicTagsAreConverted(): void {
        foreach ([
            '<i>Geinitzia</i>',
            '<em>Geinitzia</em>',
            '<italic>Geinitzia</italic>',
            '<italics>Geinitzia</italics>',
            '<I>Geinitzia</I>',
            '&lt;italic&gt;Geinitzia&lt;/italic&gt;',
        ] as $italic_name) {
            $citation = $this->make_citation('{{cite journal|title=A review of ' . $italic_name . '.}}');
            $citation->tidy_parameter('title');
            $this->assertSame("A review of ''Geinitzia''.", $citation->get('title'));
            $text = $citation->parsed_text();
            $citation->tidy_parameter('title');
            $this->assertSame($text, $citation->parsed_text());
        }
    }

    public function testTitleItalicCleanupPreservesOtherMarkup(): void {
        $text = '<ref>{{cite journal|title=A review of <i>Geinitzia</i> and <math>x^2</math>' .
            ' <nowiki><i>literal</i></nowiki>}}</ref><!-- <i>comment</i> -->';
        $expected = str_replace('<i>Geinitzia</i>', "''Geinitzia''", $text);
        $this->assertSame($expected, $this->process_page($text)->parsed_text());
    }

    public function testCommentStillBlocksTitleItalicCleanup(): void {
        $text = '{{cite journal|title=A review of <i>Geinitzia</i><!-- keep formatting -->}}';
        $this->assertSame($text, $this->process_page($text)->parsed_text());
    }

    public function testTitleItalics(): void {
        $text = '{{cite journal|doi=10.1111/pala.12168|pmid=<!-- -->|pmc=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $title = $expanded->get('title');
        $title = str_replace('‐', '-', $title); // Dashes vary
        $title = str_replace("'", "", $title);  // Sometimes there, sometime not
        $this->assertSame("The macro- and microfossil record of the Cambrian priapulid Ottoia", $title);
    }

    public function testSpeciesCapsChecksTitleDoi1010072Fs0011PmidPmc(): void {
        $text = '{{Cite journal | doi = 10.1007%2Fs001140100225|pmid=<!-- -->|pmc=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertSame(str_replace(' ', '', "Crypticmammalianspecies:Anewspeciesofwhiskeredbat(''Myotisalcathoe''n.sp.)inEurope"),
                                      str_replace(' ', '', $expanded->get('title')));
    }

    public function testSpeciesCapsChecksTitleUrlOnlinelibraryWileyComDoi10PmidPmc(): void {
        $text = '{{Cite journal | url = http://onlinelibrary.wiley.com/doi/10.1111/j.1550-7408.2002.tb00224.x/full|pmid=<!-- -->|pmc=<!-- -->}}';
        // Should be able to drop /full from DOI in URL
        $expanded = $this->process_citation($text);
        $this->assertSame(str_replace(' ', '', "''Cryptosporidiumhominis''n.Sp.(Apicomplexa:Cryptosporidiidae)from''Homosapiens''"),
                                      str_replace(' ', '', $expanded->get('title'))); // Can't get Homo sapiens, can get nsp.
    }

    public function testSICI(): void {
        $url = "https://fake.url/sici?sici=9999-9999(196101/03)81:1<43:WLIMP>2.0.CO;2-9";
        $text = "{{Cite journal|url=$url|pmid=<!-- -->|pmc=<!-- -->}}";  // We use a rubbish ISSN and website so that this does not expand any more -- only test SICI code
        $expanded = $this->process_citation($text);
        $this->assertSame('1961', $expanded->get2('date'));
        $this->assertSame('81', $expanded->get2('volume'));
        $this->assertSame('1', $expanded->get2('issue'));
        $this->assertSame('43', $expanded->get2('page'));
    }

    public function testJstorSICI(): void {
        $url = "https://www.jstor.org/sici?sici=0003-0279(196101/03)81:1<43:WLIMP>2.0.CO;2-9";
        $text = "{{Cite journal|url=$url}}";
        $expanded = $this->process_citation($text);
        // ISSN is no longer added, so CrossRef search can't find the JSTOR ID from SICI alone
        $this->assertSame('1961', $expanded->get2('date'));
        $this->assertSame('81', $expanded->get2('volume'));
        $this->assertSame('1', $expanded->get2('issue'));
        $this->assertSame('43', mb_substr($expanded->get('pages') . $expanded->get('page'), 0, 2));  // The jstor expansion can add the page ending
    }

    public function testJstorSICIEncoded(): void {
        $text = '{{Cite journal|url=https://www.jstor.org/sici?sici=0003-0279(196101%2F03)81%3A1%3C43%3AWLIMP%3E2.0.CO%3B2-9}}';
        $expanded = $this->process_citation($text);
        // ISSN is no longer added, so CrossRef search can't find the JSTOR ID from SICI alone
        $this->assertSame('1961', $expanded->get2('date'));
        $this->assertSame('81', $expanded->get2('volume'));
        $this->assertSame('1', $expanded->get2('issue'));
    }

    public function testIgnoreJstorPlants(): void {
        $text = '{{Cite journal| url=http://plants.jstor.org/stable/10.5555/al.ap.specimen.nsw225972 |title=Holotype of Persoonia terminalis L.A.S.Johnson & P.H.Weston [family PROTEACEAE]}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('http://plants.jstor.org/stable/10.5555/al.ap.specimen.nsw225972', $expanded->get2('url'));
        $this->assertNull($expanded->get2('jstor'));
        $this->assertNull($expanded->get2('doi'));
    }

    public function testConvertJournalToBook(): void {
        $doi = '10.1007/978-3-540-74735-2_15';
        $paper = 'AES Encryption Implementation and Analysis on Commodity Graphics Processing Units';
        $book = 'Cryptographic Hardware and Embedded Systems – CHES 2007';
        $series = 'Lecture Notes in Computer Science';
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper .
            '</article_title><volume_title>' . $book . '</volume_title><series_title>' . $series .
            '</series_title><isbn>978-3-540-74735-2</isbn><year>2007</year><volume>4727</volume>' .
            '<first_page>209</first_page><last_page>226</last_page></query>');
        $rest = (object) ['DOI' => $doi, 'type' => 'book-chapter', 'title' => [$paper],
            'container-title' => [$book, $series], 'publisher' => 'Springer Berlin Heidelberg',
            'ISBN' => ['978-3-540-74735-2'], 'volume' => '4727',
            'issued' => (object) ['date-parts' => [[2007]]], 'page' => '209-226'];
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $paper, $book): void {
            $expanded = $this->process_citation('{{Cite journal|doi=' . $doi . '|pmid=<!-- -->|pmc=<!-- -->}}');
            $this->assertSame('cite book', $expanded->wikiname());
            $this->assertSame($doi, $expanded->get('doi'));
            $this->assertSame($paper, $expanded->get('chapter'));
            $this->assertSame($book, $expanded->get('title'));
        });
    }

    public function testRenameToJournal(): void {
        $text = "{{cite arxiv | bibcode = 2013natur1305.7450M}}";
        $prepared = $this->prepare_citation($text);
        $this->assertSame('cite journal', $prepared->wikiname());
        $text = "{{cite arxiv | bibcode = 2013arXiv1305.7450M}}";
        $prepared = $this->prepare_citation($text);
        $this->assertSame('cite arxiv', $prepared->wikiname());
        $text = "{{cite arxiv | bibcode = 2013physics305.7450M}}";
        $prepared = $this->prepare_citation($text);
        $this->assertSame('cite arxiv', $prepared->wikiname());
    }

    public function testArxivDocumentBibcodeCodeChecksBibcodeCiteJournalArxiv1234BibcodeAbc(): void {
        $text = "{{cite arxiv| arxiv=1234|bibcode=abc}}";
        $template = $this->make_citation($text);
        $template->change_name_to('cite journal');
        $template->final_tidy();
        $this->assertSame('cite journal', $template->wikiname());
        $this->assertNull($template->get2('bibcode'));
    }

    public function testArxivDocumentBibcodeCodeChecksCiteJournalJournal(): void {
        $text = "{{cite journal}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('cite journal', $template->wikiname());
    }

    public function testArxivDocumentBibcodeCodeChecksCiteWebWeb(): void {
        $text = "{{cite web}}";
        $template = $this->make_citation($text);
        $template->change_name_to('cite journal');
        $template->final_tidy();
        $this->assertSame('cite web', $template->wikiname());
    }

    public function testArxivDocumentBibcodeCodeChecksCiteWebEprintXxx(): void {
        $text = "{{cite web|eprint=xxx}}";
        $template = $this->make_citation($text);
        $template->change_name_to('cite journal');
        $template->final_tidy();
        $this->assertSame('cite web', $template->wikiname());
    }

    public function testArxivToJournalIfDoi(): void {
        $text = "{{cite arxiv| eprint=1234|doi=10.0001/Rubbish_bot_failure_test}}";
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('cite journal', $template->wikiname());
    }

    public function testChangeNameURL(): void {
        foreach (['X' => null, 'x' => 'x'] as $url => $expected_url) {
            $text = "{{cite web|url={$url}|chapter-url=X|chapter=Z}}";
            $template = $this->process_citation($text);
            $this->assertSame('cite book', $template->wikiname());
            $this->assertSame('Z', $template->get2('chapter'));
            $this->assertSame('X', $template->get2('chapter-url'));
            $this->assertSame($expected_url, $template->get2('url'));
        }
    }

    public function testRenameToExisting(): void {
        $text = "{{cite journal|issue=1|volume=2|doi=3}}";
        $template = $this->make_citation($text);
        $this->assertSame('{{cite journal|issue=1|volume=2|doi=3}}', $template->parsed_text());
        $template->rename('doi', 'issue');
        $this->assertSame('{{cite journal|volume=2|issue=3}}', $template->parsed_text());
        $template->rename('volume', 'issue');
        $this->assertSame('{{cite journal|issue=2}}', $template->parsed_text());
        $template->forget('issue');
        $this->assertSame('{{cite journal}}', $template->parsed_text());
        $this->assertNull($template->get2('issue'));
        $this->assertNull($template->get2('doi'));
        $this->assertNull($template->get2('volume'));
    }

    public function testRenameToArxivWhenLoseUrlChecksCiteWebUrl1Arxiv2(): void {
        $text = "{{cite web|url=1|arxiv=2}}";
        $template = $this->make_citation($text);
        $template->forget('url');
        $this->assertSame('cite web', $template->wikiname());
    }

    public function testRenameToArxivWhenLoseUrlChecksCiteWebUrl1Arxiv2CiteWebUrl1Arxiv2Chapter(): void {
        $text = "{{cite web|url=1|arxiv=2|chapter-url=XYX}}";
        $template = $this->make_citation($text);
        $template->forget('url');
        $this->assertSame('cite web', $template->wikiname());
    }

    public function testDoiInlineChecksJournalNatureTitleDoiInline(): void {
        $text = '{{citation | title = {{doi-inline|10.1038/nature10000|Funky Paper}} }}';
        $expanded = $this->process_citation($text);
        if ($expanded->get2('journal') === null) {
            $this->markTestSkipped('CrossRef/DOI API did not respond');
        }
        $this->assertSame('Nature', $expanded->get2('journal'));
        $this->assertSame('Funky Paper', $expanded->get2('title'));
        $this->assertSame('10.1038/nature10000', $expanded->get2('doi'));
    }

    public function testPagesDashChecksPages12Pages12TitleDoChange(): void {
        $text = '{{cite journal|pages=1-2|title=do change}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('1–2', $prepared->get2('pages'));
    }

    public function testPagesDashChecksAt12TitleDoNotChange(): void {
        $text = '{{cite journal|at=1-2|title=do not change}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('1-2', $prepared->get2('at'));
    }

    public function testPagesDashChecksPagesHttpBogusBogus1212PagesHttpBogusBogus1212TitleDoNotChange(): void {
        $text = '{{cite journal|pages=[http://bogus.bogus/1–2/ 1–2]|title=do not change }}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('[http://bogus.bogus/1–2/ 1–2]', $prepared->get2('pages'));
    }

    public function testPagesDashChecksPages1522Pages15Doi101016Biocontrol201406(): void {
        $text = '{{Cite journal|pages=15|doi=10.1016/j.biocontrol.2014.06.004|pmid=<!-- -->|pmc=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('15–22', $expanded->get2('pages')); // Converted should use long dashes
    }

    public function testPagesDashChecksAtPp425439SeeTable2Doi1010071174699Pmid(): void {
        $text = '{{Cite journal|doi=10.1007/s11746-998-0245-y|at=pp.425–439, see Table&nbsp;2 p.&nbsp;426 for tempering temperatures|pmid=<!-- -->|pmc=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('pp.425–439, see Table&nbsp;2 p.&nbsp;426 for tempering temperatures', $expanded->get2('at')); // Leave complex at=
    }

    public function testPagesDashChecksPagesSeeBooksGoogleComBooksIdRxBwAAPagesSeeBooksGoogleComBooksIdRx(): void {
        $text = '{{cite book|pages=See [//books.google.com/books?id=-_rxBwAAQBAJ&pg=PA107 107]}}';
        $expanded = $this->process_citation($text); // Do not change this hidden URL
        $this->assertSame('See [//books.google.com/books?id=-_rxBwAAQBAJ&pg=PA107 107]', $expanded->get2('pages'));
    }

    public function testPagesDashChecksPagesHttpsBooksGoogleComBooksIdRxBwPagesBooksGoogleComBooksIdRxBwA(): void {
        $text = '{{cite book|pages=[//books.google.com/books?id=-_rxBwAAQBAJ&pg=PA107 107]}}';
        $expanded = $this->process_citation($text); // Do not change dashes in this hidden URL, but upgrade URL to real one
        $this->assertSame('[https://books.google.com/books?id=-_rxBwAAQBAJ&pg=PA107 107]', $expanded->get2('pages'));
    }

    public function testPagesDashChecksPagesAB2PagesAB2TitleDoChange(): void {
        $text = '{{cite journal|pages=AB-2|title=do change}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('AB-2', $prepared->get2('pages'));
    }

    public function testPagesDashChecksPage12TitleDoChange(): void {
        $text = '{{cite journal|page=1-2|title=do change}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('1-2', $prepared->get2('page')); // With no change, but will give warning to user
    }

    public function testBogusPageRanges(): void { // Fake year for code that updates page ranges that start with 1
        $text = '{{Cite journal| year = ' . date("Y") . '| doi = 10.1017/jpa.2018.43|title = New well-preserved scleritomes of Chancelloriida from early Cambrian Guanshan Biota, eastern Yunnan, China|journal = Journal of Paleontology|volume = 92|issue = 6|pages = 1–17|last1 = Zhao|first1 = Jun|last2 = Li|first2 = Guo-Biao|last3 = Selden|first3 = Paul A|pmid=<!-- -->|pmc=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('955–971', $expanded->get2('pages')); // Converted should use long dashes
    }

    public function testBogusPageRangesChecksPages960Doi101017Jpa201843Pages960(): void {
        $text = '{{Cite journal| doi = 10.1017/jpa.2018.43|pages = 960|pmid=<!-- -->|pmc=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('960', $expanded->get2('pages')); // Existing page number was within existing range
    }

    public function testCollapseRanges(): void {
        $text = '{{cite journal|pages=1233-1233|year=1999-1999}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('1233', $prepared->get2('page'));
        $this->assertNull($prepared->get2('pages'));
        $this->assertSame('1999', $prepared->get2('year'));
    }

    public function testSmallWordsChecksJournalWordInNYAndAboutCowAndJournalWordInNyAndAboutCowAnd(): void {
        $text = '{{cite journal|journal=A Word in ny and n y About cow And Then boys the U S A and y and z}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('A Word in NY and N Y About Cow and then Boys the U S A and y and Z', $prepared->get2('journal'));
    }

    public function testSmallWordsChecksJournalAnnOfMathJournalAnnOfMath(): void {
        $text = '{{cite journal|journal=Ann of Math}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('Ann of Math', $prepared->get2('journal'));
    }

    public function testSmallWordsChecksJournalAnnOfMathJournalAnnOfMathCiteJournalJournalAnnOfMath(): void {
        $text = '{{cite journal|journal=Ann. of Math.}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('Ann. of Math.', $prepared->get2('journal'));
    }

    public function testSmallWordsChecksJournalAnnOfMathJournalAnnOfMathAnnOfMath(): void {
        $text = '{{cite journal|journal=Ann. of Math}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('Ann. of Math', $prepared->get2('journal'));
    }

    public function testDoNotAddYearIfDate(): void {
        $text = '{{cite journal|date=2002|doi=10.1635/0097-3157(2002)152[0215:HPOVBM]2.0.CO;2|pmid=<!-- -->|pmc=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('year'));
    }

    public function testAccessDatesKeepsAccessdateDateMarch121913TitleSessionLawsOfTheStateOfWasChapterChapter65ClassifyingPublic(): void {
        $text = '{{cite book |date=March 12, 1913 |title=Session Laws of the State of Washington, 1913 |chapter=Chapter 65: Classifying Public Highways |page=221 |chapter-url=http://leg.wa.gov/CodeReviser/documents/sessionlaw/1913c65.pdf |publisher=Washington State Legislature |accessdate=August 30, 2018}}';
        $expanded = $this->process_citation($text);
        $this->assertNotNull($expanded->get2('accessdate'));
    }

    public function testAccessDatesKeepsAccessdateDateMarch121913TitleSessionLawsOfTheStateOfWasChapterChapter65ClassifyingPublicAccessdate(): void {
        $text = '{{cite book |date=March 12, 1913 |title=Session Laws of the State of Washington, 1913 |chapter=Chapter 65: Classifying Public Highways |page=221 |chapterurl=http://leg.wa.gov/CodeReviser/documents/sessionlaw/1913c65.pdf |publisher=Washington State Legislature |accessdate=August 30, 2018}}';
        $expanded = $this->process_citation($text);
        $this->assertNotNull($expanded->get2('accessdate'));
    }

    public function testIgnoreUnknownCiteTemplates(): void {
        $text = "{{Cite imaginary source | http://google.com | title  I am a title | auhtor = Other, A. N. | issue- 9 | vol. 22 pp. 5-6|doi=10.0001/Rubbish_bot_failure_test }}";
        $expanded = $this->process_citation($text);
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testJustAnISBN(): void {
        $text = '{{cite book |isbn=1452934800}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('stories from jonestown', mb_strtolower($expanded->get('title')));
        $this->assertNull($expanded->get2('url'));
    }

    public function testArxivPDf(): void {
        $text = '{{cite web|url=https://arxiv.org/pdf/1312.7288 }}';
        $expanded = $this->process_citation($text);
        if ($expanded->get2('arxiv') === null) {
            $this->markTestSkipped('arXiv API did not respond (rate limit or outage)');
        }
        $this->assertSame('1312.7288', $expanded->get2('arxiv'));
    }

    public function testEmptyCitations(): void {
        $text = 'bad things like {{cite journal}}{{cite book|||}}{{cite arxiv}}{{cite web}} should not crash bot'; // bot removed pipes
        $expanded = $this->process_page($text);
        $this->assertSame('bad things like {{cite journal}}{{cite book}}{{cite arXiv}}{{cite web}} should not crash bot', $expanded->parsed_text());
    }

    public function testLatexMathInTitle(): void { // This contains Math stuff that should be z~10.  The arXiv form with single-dollar LaTeX is now converted to <math>; the CrossRef forms below are only verified not to get worse.   See https://tex.stackexchange.com/questions/55701/how-do-i-write-sim-approximately-with-the-correct-spacing
        $text = "{{Cite arxiv|eprint=1801.03103}}";
        $expanded = $this->process_citation($text);
        $title = $expanded->get2('title');
        if ($title === null) {
            $this->markTestSkipped('arXiv API did not respond (rate limit or outage)');
        }
        // For some reason we sometimes get the first one - probably just ARXIV
        $title1 = 'A Candidate <math>z\sim10</math> Galaxy Strongly Lensed into a Spatially Resolved Arc';
        $title2 = "RELICS: A Candidate ''z'' ∼ 10 Galaxy Strongly Lensed into a Spatially Resolved Arc";
        $title3 = "RELICS: A Candidate z ∼ 10 Galaxy Strongly Lensed into a Spatially Resolved Arc";
        if (in_array($title, [$title1, $title2, $title3], true)) {
            $title = 'Should not have got this';
        }
        $this->assertSame('Should not have got this', $title); // What did we get
    }

    public function testDropGoogleWebsite(): void {
        $text = "{{Cite book|website=Google.Com|url=http://Invalid.url.not-real.com/}}"; // Include a fake URL so that we are not testing: if (no url) then drop website
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('website'));
    }

    public function testHornorificInTitle(): void { // complaints about this
        $text = "{{cite book|title=Letter from Sir Frederick Trench to the Viscount Duncannon on his proposal for a quay on the north bank of the Thames|url=https://books.google.com/books?id=oNBbAAAAQAAJ|year=1841}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('Trench', $expanded->get2('last1'));
        $this->assertSame('Frederick William', $expanded->get2('first1'));
    }

    public function testPageRange(): void {
        $text = '{{Citation|doi=10.3406/befeo.1954.5607|pmid=<!-- -->|pmc=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('405–554', $expanded->get2('pages'));
    }

    public function testStripPDF(): void {
        $text = '{{cite journal |url=https://link.springer.com/content/pdf/10.1007/BF00428580.pdf}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('10.1007/BF00428580', $prepared->get2('doi'));
    }

    public function testRemoveQuotes(): void {
        $text = '{{cite journal|title="Strategic Acupuncture"}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('"Strategic Acupuncture"', $prepared->get2('title'));
    }

    public function testRemoveQuotesChecksTitleTitleStrategicAcupuncture(): void {
        $text = "{{cite journal|title='Strategic Acupuncture'}}";
        $prepared = $this->prepare_citation($text);
        $this->assertSame("'Strategic Acupuncture'", $prepared->get2('title'));
    }

    public function testRemoveQuotesChecksTitleTitleStrategicAcupunctureStrategicAcupuncture(): void {
        $text = "{{cite journal|title=''Strategic Acupuncture''}}";
        $prepared = $this->prepare_citation($text);
        $this->assertSame("''Strategic Acupuncture''", $prepared->get2('title'));
    }

    public function testRemoveQuotesChecksTitleStrategicAcupunctureTitleStrategicAcupuncture(): void {
        $text = "{{cite journal|title='''Strategic Acupuncture'''}}";
        $prepared = $this->prepare_citation($text);
        $this->assertSame("Strategic Acupuncture", $prepared->get2('title'));
    }

    public function testTrimResearchGate(): void {
        $want = 'https://www.researchgate.net/publication/320041870';
        $text = '{{cite journal|url=http://researchgate.net/publication/320041870_yup}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame($want, $prepared->get2('url'));
    }

    public function testTrimResearchGateChecksUrlUrlResearchgateNetProfileHell(): void {
        $want = 'https://www.researchgate.net/publication/320041870';
        $text = '{{cite journal|url=https://www.researchgate.net/profile/hello_user-person/publication/320041870_EXTRA_STUFF_ON_EN}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame($want, $prepared->get2('url'));
    }

    public function testTrimAcedamiaEdu(): void {
        $text = '{{cite web|url=http://acADemia.EDU/123456/extra_stuff}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('https://www.academia.edu/123456', $prepared->get2('url'));
    }

    public function testTrimFigShare(): void {
        $text = '{{cite journal|url=http://figshare.com/articles/journal_contribution/Volcanic_Setting_of_the_Bajo_de_la_Alumbrera_Porphyry_Cu-Au_Deposit_Farallon_Negro_Volcanics_Northwest_Argentina/22859585}}';
        $prepared = $this->process_citation($text);
        $this->assertSame('https://figshare.com/articles/journal_contribution/22859585', $prepared->get2('url'));
    }

    public function testTrimProquestEbookChecksUrlPublicEbookcentralProquestComCUrlEbookcentralProquestComLib(): void {
        $text = '{{cite web|url=https://ebookcentral.proquest.com/lib/claremont/detail.action?docID=123456}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('https://public.ebookcentral.proquest.com/choice/publicfullrecord.aspx?p=123456', $prepared->get2('url'));
    }

    public function testTrimProquestEbookChecksUrlPublicEbookcentralProquestComCUrlEbookcentralProquestComLibCiteWebUrlHttpsEbookcentralP(): void {
        $text = '{{cite web|url=https://ebookcentral.proquest.com/lib/claremont/detail.action?docID=123456#}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('https://public.ebookcentral.proquest.com/choice/publicfullrecord.aspx?p=123456', $prepared->get2('url'));
    }

    public function testTrimProquestEbookChecksUrlPublicEbookcentralProquestComCUrlEbookcentralProquestComLibPublicEbookcentralProquestCo(): void {
        $text = '{{cite web|url=https://ebookcentral.proquest.com/lib/claremont/detail.action?docID=123456&query=&ppg=35#}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('https://public.ebookcentral.proquest.com/choice/publicfullrecord.aspx?p=123456&query=&ppg=35', $prepared->get2('url'));
    }

    public function testTrimProquestEbookChecksUrlPublicEbookcentralProquestComCUrlEbookcentralProquestComLibFirstVariant(): void {
        $text = '{{cite web|url=http://ebookcentral-proquest-com.libproxy.berkeley.edu/lib/claremont/detail.action?docID=123456#goto_toc}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('https://public.ebookcentral.proquest.com/choice/publicfullrecord.aspx?p=123456', $prepared->get2('url'));
    }

    public function testTrimProquestEbookChecksUrlEbookcentralProquestComLibWeb(): void {
        $text = '{{cite web|url=http://ebookcentral-proquest-com.libproxy.berkeley.edu/lib/claremont/detail.action?docID=123456#goto_toc}}';
        $page = $this->process_page($text);
        $this->assertSame('Altered url. URLs might have been anonymized. Added website. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testTrimGoogleStuff(): void {
        $text = '{{cite web|url=https://www.google.com/search?q=%22institute+for+sustainable+weight+loss%22&btnG=&oq=%22institute+for+sustainable+weight+loss%22&aqs=chrome..69i57j69i59.14823j0j7&sourceid=chrome&ie=UTF-8&as_occt=any&cf=all&as_epq=&as_scoring=YES&as_occt=BUG&cs=0&cf=DOG&as_epq=CAT&btnK=Google+Search&btnK=DOGS&cs=CATS&resnum=#The_hash#The_second_hash}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('https://www.google.com/search?q=%22institute+for+sustainable+weight+loss%22&as_scoring=YES&as_occt=BUG&cf=DOG&as_epq=CAT&btnK=DOGS&cs=CATS#The_hash#The_second_hash', $prepared->get2('url'));
    }

    public function testDOIExtraSlash(): void {
        $text = '{{cite web|doi=10.1109//PESGM41954.2020.9281477|pmid=<!-- -->|pmc=<!-- -->}}';
        $prepared = $this->make_citation($text);
        $prepared->tidy_parameter('doi');
        $this->assertSame('10.1109/PESGM41954.2020.9281477', $prepared->get2('doi'));
    }

    public function testCleanRGTitles(): void {
        $text = '{{cite journal|url=http://researchgate.net/publication/320041870_yup|title=Hello {{!}} Request PDF}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('Hello', $prepared->get2('title'));
        $text = '{{cite journal|url=http://researchgate.net/publication/320041870_yup|title=(PDF) Hello}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('Hello', $prepared->get2('title'));
    }

    public function testHTMLNotLost(): void {
        $text = '{{cite journal|last1=&ndash;|first1=&ndash;|title=&ndash;|journal=&ndash;|edition=&ndash;|pages=&ndash;}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame($text, $prepared->parsed_text());
    }

    public function testTidyBookEdition(): void {
        $text = '{{cite book|title=Joe Blow (First Edition)}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('title');
        $this->assertSame('First', $template->get2('edition'));
        $this->assertSame('Joe Blow', $template->get2('title'));
    }

    public function testDoiValidation(): void {
        $text = '{{cite web|last=Daintith|first=John|title=tar|url=http://www.oxfordreference.com/view/10.1093/acref/9780199204632.001.0001/acref-9780199204632-e-4022|work=Oxford University Press|publisher=A dictionary of chemistry|edition=6th|accessdate=14 March 2013|pmid=<!-- -->|pmc=<!-- -->}}';
        $prepared = $this->prepare_citation($text);
        $this->assertNull($prepared->get2('doi'));
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('doi'));
    }

    public function testVolumeIssueDemixingChecksIssue44Volume1244(): void {
        $text = '{{cite journal|volume = 12(44)}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('44', $prepared->get2('issue'));
        $this->assertSame('12', $prepared->get2('volume'));
    }

    public function testVolumeIssueDemixingChecksIssue4433Volume124433(): void {
        $text = '{{cite journal|volume = 12(44-33)}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('44–33', $prepared->get2('issue'));
        $this->assertSame('12', $prepared->get2('volume'));
    }

    public function testVolumeIssueDemixingChecksNumber222Volume124433(): void {
        $text = '{{cite journal|volume = 12(44-33)| number=222}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('222', $prepared->get2('number'));
        $this->assertSame('12(44-33)', $prepared->get2('volume'));
    }

    public function testVolumeIssueDemixingChecksIssue4433Volume12No4433(): void {
        $text = '{{cite journal|volume = 12, no. 44-33}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('44–33', $prepared->get2('issue'));
        $this->assertSame('12', $prepared->get2('volume'));
    }

    public function testVolumeIssueDemixingChecksNumber222Volume12No4433(): void {
        $text = '{{cite journal|volume = 12, no. 44-33| number=222}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('222', $prepared->get2('number'));
        $this->assertSame('12, no. 44-33', $prepared->get2('volume'));
    }

    public function testVolumeIssueDemixingChecksIssue33Volume1233(): void {
        $text = '{{cite journal|volume = 12.33}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('33', $prepared->get2('issue'));
        $this->assertSame('12', $prepared->get2('volume'));
    }

    public function testVolumeIssueDemixingChecksNumber222Volume1233(): void {
        $text = '{{cite journal|volume = 12.33| number=222}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('222', $prepared->get2('number'));
        $this->assertSame('12.33', $prepared->get2('volume'));
    }

    public function testVolumeIssueDemixingChecksVolume12VolumeVolume12(): void {
        $text = '{{cite journal|volume = Volume 12}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('12', $prepared->get2('volume'));
    }

    public function testVolumeIssueDemixingChecksVolume12VolumeVolume12CiteBookVolumeVolume12(): void {
        $text = '{{cite book|volume = Volume 12}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('12', $prepared->get2('volume'));
    }

    public function testVolumeIssueDemixingChecksVolumeNumber12VolumeNumber12(): void {
        $text = '{{cite journal|volume = number 12}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('number 12', $prepared->get2('volume'));
        $this->assertNull($prepared->get2('issue'));
    }

    public function testVolumeIssueDemixingChecksIssue12VolumeNumber12Doi100001RubbishBotFailureTes(): void {
        $text = '{{cite journal|volume = number 12|doi=10.0001/Rubbish_bot_failure_test}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('12', $prepared->get2('issue'));
        $this->assertNull($prepared->get2('volume'));
    }

    public function testVolumeIssueDemixingRemovesVolume12VolumeNumber12Issue12(): void {
        $text = '{{cite journal|volume = number 12|issue=12|doi=10.0001/Rubbish_bot_failure_test}}';
        $prepared = $this->prepare_citation($text);
        $this->assertNull($prepared->get2('volume'));
        $this->assertSame('12', $prepared->get2('issue'));
    }

    public function testVolumeIssueDemixingRemovesVolume12VolumeNumber12Issue12CiteJournalVolumeNumber12Iss(): void {
        $text = '{{cite journal|volume = number 12|issue=12|doi=10.0001/Rubbish_bot_failure_test}}';
        $prepared = $this->prepare_citation($text);
        $this->assertNull($prepared->get2('volume'));
        $this->assertSame('12', $prepared->get2('issue'));
    }

    public function testVolumeIssueDemixingChecksIssue12IssueNumber12(): void {
        $text = '{{cite journal|issue = number 12}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('12', $prepared->get2('issue'));
    }

    public function testVolumeIssueDemixingChecksVolume12Volume12(): void {
        $text = '{{cite journal|volume = v. 12}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('12', $prepared->get2('volume'));
    }

    public function testVolumeIssueDemixingChecksIssue12Issue12(): void {
        $text = '{{cite journal|issue =(12)}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('12', $prepared->get2('issue'));
    }

    public function testVolumeIssueDemixingChecksIssue7IssueVolume8Issue7(): void {
        $text = '{{cite journal|issue = volume 8, issue 7}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('7', $prepared->get2('issue'));
        $this->assertSame('8', $prepared->get2('volume'));
    }

    public function testVolumeIssueDemixingChecksIssue7IssueVolume8Issue7Volume8(): void {
        $text = '{{cite journal|issue = volume 8, issue 7|volume=8}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('7', $prepared->get2('issue'));
        $this->assertSame('8', $prepared->get2('volume'));
    }

    public function testVolumeIssueDemixingChecksIssueVolume8Issue7IssueVolume8Issue7Volume9(): void {
        $text = '{{cite journal|issue = volume 8, issue 7|volume=9}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('volume 8, issue 7', $prepared->get2('issue'));
        $this->assertSame('9', $prepared->get2('volume'));
    }

    public function testVolumeIssueDemixingChecksIssue333XVIssueNumber333XV(): void {
        $text = '{{cite journal|issue = number 333XV }}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('333XV', $prepared->get2('issue'));
        $this->assertNull($prepared->get2('volume'));
    }

    public function testCleanUpPages(): void {
        $text = '{{cite journal|pages=p.p. 20-23}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('20–23', $prepared->get2('pages')); // Drop p.p. and upgraded dashes
    }

    public function testSpaces(): void {
        // None of the "spaces" in $text are normal spaces.   They are U+2000 to U+200A
        $text = "{{cite book|title=X X X X X X X X X X X X}}";
        $text_out = '{{cite book|title=X X X X X X X X X X X X}}';
        $expanded = $this->process_citation($text);
        $this->assertSame($text_out, $expanded->parsed_text());
        $this->assertTrue($text !== $text_out); // Verify test is valid -- We want to make sure that the spaces in $text are not normal spaces
    }

    public function testMultipleYears(): void {
        $doi = '10.1080/1323238x.2006.11910818';
        $xml = '<query><doi>' . $doi . '</doi><year media_type="online">2017</year><year media_type="print">2006</year></query>';
        $this->with_function_stubs([
            'doi_works' => true,
            'doi_active' => true,
            'bot_curl_exec' => '',
            'curl_exec' => false,
            'sleep' => 0,
            'query_crossref' => static fn (): SimpleXMLElement => new SimpleXMLElement($xml),
            'query_crossref_newapi' => new stdClass(),
        ], function () use ($doi): void {
            $expanded = $this->process_citation('{{cite journal|doi=' . $doi . '}}');
            $this->assertSame('2006', $expanded->get2('date'));
        });
    }

    public function testDuplicateParametersFlagging(): void {
        $text = '{{cite web|year=2010|year=2011}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('2011', $expanded->get2('year'));
        $this->assertSame('2010', $expanded->get2('DUPLICATE_year'));
        $text = '{{cite web|year=|year=2011}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('2011', $expanded->get2('year'));
        $this->assertNull($expanded->get2('DUPLICATE_year'));
        $text = '{{cite web|year=2011|year=}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('2011', $expanded->get2('year'));
        $this->assertNull($expanded->get2('DUPLICATE_year'));
        $text = '{{cite web|year=|year=|year=2011|year=|year=}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('2011', $expanded->get2('year'));
        $this->assertNull($expanded->get2('DUPLICATE_year'));
        $text = '{{cite web|year=|year=|year=|year=|year=}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('{{cite web}}', $expanded->parsed_text());
    }

    public function testBadPMIDSearch(): void { // Matches a PMID search
        $text = '{{cite journal |author=Fleming L |title=Ciguatera Fish Poisoning}}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('pmid'));
        $this->assertNull($expanded->get2('doi'));
    }

    public function testDoiThatIsJustAnISSN(): void {
        $text = '{{cite web |url=http://onlinelibrary.wiley.com/journal/10.1002/(ISSN)1099-0739/homepage/EditorialBoard.html|pmid=<!-- -->|pmc=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('doi'));
        $this->assertSame('http://onlinelibrary.wiley.com/journal/10.1002/(ISSN)1099-0739/homepage/EditorialBoard.html', $expanded->get2('url'));
        $this->assertSame('cite web', $expanded->wikiname());
    }

    public function testEditorsChecksEditor3Set(): void {
        $text = '{{cite journal|editor3=Set}}';
        $prepared = $this->prepare_citation($text);
        $prepared->add_if_new('editor-last3', 'SetItL');
        $prepared->add_if_new('editor-first3', 'SetItF');
        $prepared->add_if_new('editor3', 'SetItN');
        $this->assertSame('Set', $prepared->get2('editor3'));
        $this->assertNull($prepared->get2('editor-last3'));
        $this->assertNull($prepared->get2('editor-first3'));
    }

    public function testEditorsChecksEditorLast3SetItL(): void {
        $text = '{{cite journal}}';
        $prepared = $this->prepare_citation($text);
        $prepared->add_if_new('editor-last3', 'SetItL');
        $prepared->add_if_new('editor-first3', 'SetItF');
        $prepared->add_if_new('editor3', 'SetItN'); // Should not get set
        $this->assertSame('SetItL', $prepared->get2('editor-last3'));
        $this->assertSame('SetItF', $prepared->get2('editor-first3'));
        $this->assertNull($prepared->get2('editor3'));
    }

    public function testEditorsRemovesEditorLast33Journal(): void {
        $text = '{{cite journal}}';
        $prepared = $this->prepare_citation($text);
        $prepared->add_if_new('editor-last33', 'SetIt'); // Huge number
        $this->assertNull($prepared->get2('editor-last33'));
        $this->assertNull($prepared->get2('display-editors'));
    }

    public function testEditorOverflowIsRemovedAndDisplayEditorsSet(): void {
        $text = '{{cite journal|editor29=dfasddsfadsd}}';
        $prepared = $this->prepare_citation($text);
        $prepared->add_if_new('editor-last33', 'SetIt');
        $this->assertNull($prepared->get2('editor-last33'));
        $this->assertSame('1', $prepared->get2('display-editors'));
    }

    public function testAddPages(): void {
        $text = '{{Cite journal|pages=1234-9}}';
        $prepared = $this->prepare_citation($text);
        $prepared->add_if_new('pages', '1230-1240');
        $this->assertSame('1234–9', $prepared->get2('pages'));
    }

    public function testAddPagesChecksPages123444Pages123444(): void {
        $text = '{{Cite journal|pages=1234-44}}';
        $prepared = $this->prepare_citation($text);
        $prepared->add_if_new('pages', '1230-1270');
        $this->assertSame('1234–44', $prepared->get2('pages'));
    }

    public function testSinglePageParameterIsPreserved(): void {
        $text = '{{Cite journal|page=1234}}';
        $prepared = $this->prepare_citation($text);
        $prepared->add_if_new('pages', '1230-1270');
        $this->assertSame('1234', $prepared->get2('page'));
    }

    public function testAddPagesChecksPage1234CiteJournalPage1234(): void {
        $text = '{{Cite journal|page=1234}}';
        $prepared = $this->prepare_citation($text);
        $prepared->add_if_new('pages', '1230-70');
        $this->assertSame('1234', $prepared->get2('page'));
    }

    public function testAddPagesChecksPage1234Pages(): void {
        $text = '{{Cite journal|page=1234}}';
        $prepared = $this->prepare_citation($text);
        $prepared->add_if_new('pages', '1230-9');
        $this->assertSame('1234', $prepared->get2('page'));
    }

    public function testAddBibcode(): void {
        $text = '{{Cite journal|bibcode=1arxiv1}}';
        $prepared = $this->make_citation($text);
        $prepared->add_if_new('bibcode_nosearch', '1234567890123456789');
        $this->assertSame('1234567890123456789', $prepared->get2('bibcode'));
    }

    public function testAddBibcodeRemovesBibcodeCiteJournal(): void {
        $text = '{{Cite journal}}';
        $prepared = $this->make_citation($text);
        $prepared->add_if_new('bibcode_nosearch', '1arxiv1');
        $this->assertNull($prepared->get2('bibcode'));
    }

    public function testEdition(): void {
        $text = '{{Cite journal}}';
        $prepared = $this->prepare_citation($text);
        $this->assertTrue($prepared->add_if_new('edition', '1'));
        $this->assertSame('1', $prepared->get2('edition'));
        $this->assertFalse($prepared->add_if_new('edition', '2'));
        $this->assertSame('1', $prepared->get2('edition'));
    }

    public function testFixRubbishVolumeWithDoi(): void {
        $text = '{{Cite journal|doi= 10.1136/bmj.2.3798.759-a |volume=3798 |issue=3798}}';
        $template = $this->prepare_citation($text);
        $template->final_tidy();
        $this->assertSame('3798', $template->get2('issue'));
        $this->assertSame('2', $template->get2('volume'));
    }

    private function skipIfHdlUnavailable(string $handle): void {
        if (isset(HandleCache::$cache_hdl_null[$handle])) {
            $this->markTestSkipped('HDL API did not respond (rate limit or outage)');
        }
    }

    public function testHandlesAcceptsHdl1012520269UrlHdlHandleNet1012520Journal(): void {
        unset(HandleCache::$cache_hdl_null['10125/20269']);
        $template = $this->make_citation('{{Cite web|url=http://hdl.handle.net/10125/20269////;jsessionid=dfasddsa|journal=X}}');
        $result = $template->get_identifiers_from_url();
        if (!$result) {
            $this->skipIfHdlUnavailable('10125/20269');
        }
        $this->assertTrue($result);
        $this->assertSame('10125/20269', $template->get2('hdl'));
        $this->assertSame('cite web', $template->wikiname());
        $this->assertNotNull($template->get2('url'));
    }

    public function testHandlesChecksHdlCiteWebUrlHdlHandleNetHandle10125(): void {
        unset(HandleCache::$cache_hdl_null['10125/20269']);
        $template = $this->make_citation('{{Cite web|url=https://hdl.handle.net/handle////10125/20269}}');
        $template->get_identifiers_from_url();
        if ($template->get2('hdl') !== '10125/20269') {
            unset(HandleCache::$cache_hdl_null['10125/20269']);
            sleep(run_type_mods(-1, 15, 15, 5, 15));
            $template->get_identifiers_from_url(); // This test is finicky sometimes
        }
        if ($template->get2('hdl') !== '10125/20269') {
            unset(HandleCache::$cache_hdl_null['10125/20269']);
            sleep(run_type_mods(-1, 15, 15, 5, 15));
            $template->get_identifiers_from_url(); // This test is finicky sometimes
        }
        if ($template->get2('hdl') !== '10125/20269') {
            $this->skipIfHdlUnavailable('10125/20269');
        }
        $this->assertSame('cite web', $template->wikiname());
        $this->assertSame('10125/20269', $template->get2('hdl'));
        $this->assertNotNull($template->get2('url'));
    }

    public function testHandlesRejectsUrlUrlHdlHandleNetHandle10125(): void {
        $template = $this->make_citation('{{Cite journal|url=http://hdl.handle.net/handle/10125/dfsjladsflhdsfaewfsdfjhasjdfhldsaflkdshkafjhsdjkfhdaskljfhdsjklfahsdafjkldashafldsfhjdsa_TEST_DATA_FOR_BOT_TO_FAIL_ON}}');
        $this->assertFalse($template->get_identifiers_from_url());
        $this->assertSame('http://hdl.handle.net/handle/10125/dfsjladsflhdsfaewfsdfjhasjdfhldsaflkdshkafjhsdjkfhdaskljfhdsjklfahsdafjkldashafldsfhjdsa_TEST_DATA_FOR_BOT_TO_FAIL_ON', $template->get2('url'));
        $this->assertNull($template->get2('hdl'));
    }

    public function testHandlesChecksHdl1012520269UrlScholarspaceManoaHawaiiEdu(): void {
        unset(HandleCache::$cache_hdl_null['10125/20269']);
        $template = $this->make_citation('{{Cite journal|url=https://scholarspace.manoa.hawaii.edu/handle/10125/20269}}');
        $template->get_identifiers_from_url();
        if ($template->get2('hdl') !== '10125/20269') {
            $this->skipIfHdlUnavailable('10125/20269');
        }
        $this->assertSame('10125/20269', $template->get2('hdl'));
        $this->assertNotNull($template->get2('url'));
    }

    public function testHandlesChecksHdlUrlHdlHandleNet2027LocArk(): void {
        $expected_hdl = '2027/loc.ark:/13960/t6349vh5n?urlappend=%3Bseq=672';
        unset(HandleCache::$cache_hdl_null[$expected_hdl]);
        $template = $this->make_citation('{{Cite journal|url=http://hdl.handle.net/2027/loc.ark:/13960/t6349vh5n?urlappend=%3Bseq=672}}');
        $template->get_identifiers_from_url();
        $this->assertSame($expected_hdl, $template->get2('hdl'));
        $this->assertNotNull($template->get2('url'));
    }

    public function testAuthorToLast(): void {
        $text = '{{Cite journal|author1=Last|first1=First}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('Last', $template->get2('last1'));
        $this->assertSame('First', $template->get2('first1'));
        $this->assertNull($template->get2('author1'));
    }

    public function testAuthorToLastChecksAuthor1LastAuthor1Last(): void {
        $text = '{{Cite journal|author1=Last|first2=First}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('Last', $template->get2('author1'));
        $this->assertSame('First', $template->get2('first2'));
        $this->assertNull($template->get2('last1'));
    }

    public function testAuthorToLastUnnumbered(): void {
        $text = '{{Cite journal|author=Last|first=First}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('Last', $template->get2('last'));
        $this->assertSame('First', $template->get2('first'));
        $this->assertNull($template->get2('author'));
    }

    public function testAuthorToLastUnnumberedCiteBook(): void {
        $text = '{{Cite book|author=Last|first=First|title=A Book}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('Last', $template->get2('last'));
        $this->assertSame('First', $template->get2('first'));
        $this->assertNull($template->get2('author'));
    }

    public function testAuthorToLastUnnumberedWithSecondAuthor(): void {
        $text = '{{Cite journal|author=Last|first=First|author2=Other|first2=Second}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('Last', $template->get2('last1'));
        $this->assertSame('First', $template->get2('first1'));
        $this->assertSame('Other', $template->get2('last2'));
        $this->assertSame('Second', $template->get2('first2'));
        $this->assertNull($template->get2('author'));
        $this->assertNull($template->get2('author2'));
    }

    public function testAuthorToLastUnnumberedNeedsFirst(): void {
        $text = '{{Cite journal|author=Last, First}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('Last, First', $template->get2('author'));
        $this->assertNull($template->get2('last'));
    }

    public function testAuthorToLastUnnumberedIgnoresNumberedFirst(): void {
        $text = '{{Cite journal|author=Last|first2=First}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('Last', $template->get2('author'));
        $this->assertSame('First', $template->get2('first2'));
        $this->assertNull($template->get2('last'));
    }

    public function testAddArchiveDate(): void {
        $text = '{{Cite web|archive-url=https://web.archive.org/web/20190521084631/https://johncarlosbaez.wordpress.com/2018/09/20/patterns-that-eventually-fail/|archive-date=}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('21 May 2019', $template->get2('archive-date'));
    }

    public function testAddArchiveDateChecksArchiveDate21May2019ArchiveUrlWaybackArchiveItOrg455420(): void {
        $text = '{{Cite web|archive-url=https://wayback.archive-it.org/4554/20190521084631/https://johncarlosbaez.wordpress.com/2018/09/20/patterns-that-eventually-fail/|archive-date=}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('21 May 2019', $template->get2('archive-date'));
    }

    public function testAddWebCiteDate(): void {
        $text = '{{Cite web|archive-url=https://www.webcitation.org/6klgx4ZPE}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('24 September 2016', $template->get2('archive-date'));
    }

    public function testJunkData(): void {
        $text = "{{Cite web | title=JSTOR THIS IS A LONG TITLE IN ALL CAPPS AND IT IS BAD|journal=JSTOR|pmid=1974135}} " .
                        "{{Cite web | title=JSTOR This is a title on JSTOR|pmc=1974137}}" .
                        "{{Cite web | title=JSTOR This is a title with IEEE Xplore Document|pmid=1974138}}" .
                        "{{Cite web | title=IEEE Xplore This is a title with Document|pmid=1974138}}" .
                        "{{Cite web | title=JSTOR This is a title document with Volume 3 and page 5|doi= 10.1021/jp101758y}}";
        // Prefix numeric IDs so PHP preserves string array keys.
        $records = [
            'id:1974135' => 'First PubMed study',
            'id:1974137' => 'Central archive study',
            'id:1974138' => 'Second PubMed study',
        ];
        foreach (['none', '1974135', '1974137', '1974138', '10.1021/jp101758y'] as $missing) {
            // Exercise the normal Entrez importer, including both citations with the same PMID.
            $lookup = static function (string $type, string $query) use ($records, $missing): ?SimpleXMLElement {
                $xml = '';
                foreach (array_unique(explode(',', $query)) as $id) {
                    $key = 'id:' . $id;
                    if ($id === $missing || !isset($records[$key]) || $type !== ($id === '1974137' ? 'pmc' : 'pubmed')) {
                        continue;
                    }
                    $xml .= '<DocSum><Id>' . $id . '</Id><Item Name="Title">' . $records[$key] .
                        '</Item><Item Name="FullJournalName">Journal of Physics</Item></DocSum>';
                }
                return $xml === '' ? null : new SimpleXMLElement('<eSummaryResult>' . $xml . '</eSummaryResult>');
            };
            $doi = static function (Template $template) use ($missing): void {
                if ($template->get('doi') === '10.1021/jp101758y' && $missing !== '10.1021/jp101758y') {
                    $template->add_if_new('title', 'Photochemistry study');
                }
            };
            $this->assertTrue(uopz_set_return('bot_curl_exec_withFalse', false));
            $this->assertTrue(uopz_set_return('doi_works', true));
            $this->assertTrue(uopz_set_return('doi_active', true));
            $this->assertTrue(uopz_set_return('query_pubmed', ['', 0, []]));
            $this->assertTrue(uopz_set_return('get_entrez_xml', $lookup, true));
            $this->assertTrue(uopz_set_return('expand_by_doi', $doi, true));
            try {
                $result = $this->process_page($text)->parsed_text();
                $this->assertSame($result, $this->process_page($result)->parsed_text(), $missing);
            } finally {
                $this->assertTrue(uopz_unset_return('expand_by_doi'));
                $this->assertTrue(uopz_unset_return('get_entrez_xml'));
                $this->assertTrue(uopz_unset_return('query_pubmed'));
                $this->assertTrue(uopz_unset_return('doi_active'));
                $this->assertTrue(uopz_unset_return('doi_works'));
                $this->assertTrue(uopz_unset_return('bot_curl_exec_withFalse'));
            }
            $this->assertStringNotContainsString('CITATION_BOT_PLACEHOLDER', $result);
            $this->assertStringContainsString($missing === '1974135' ? 'JSTOR THIS IS A LONG TITLE IN ALL CAPPS AND IT IS BAD' : 'First PubMed study', $result);
            $this->assertStringContainsString($missing === '1974135' ? 'journal=JSTOR' : 'Journal of Physics', $result);
            $this->assertStringContainsString($missing === '1974137' ? 'JSTOR This is a title on JSTOR' : 'Central archive study', $result);
            if ($missing === '1974138') {
                $this->assertStringContainsString('JSTOR This is a title with IEEE Xplore Document', $result);
                $this->assertStringContainsString('IEEE Xplore This is a title with Document', $result);
            } else {
                $this->assertSame(2, mb_substr_count($result, 'Second PubMed study'));
            }
            $this->assertStringContainsString($missing === '10.1021/jp101758y' ? 'JSTOR This is a title document with Volume 3 and page 5' : 'Photochemistry study', $result);
            if ($missing === 'none') {
                $this->assertStringNotContainsString('JSTOR', $result);
                $this->assertStringNotContainsString('IEEE Xplore', $result);
            }
        }
    }

    public function testJunkDataJstor(): void {
        $this->require_live_jstor_ris();
        // Use recognized placeholder values: unrelated real titles must still
        // be protected from mismatching Zotero records.
        $text = "{{Cite web | title=JSTOR|journal=JSTOR|jstor=1974136}}";
        $page = $this->process_page($text);
        if (mb_substr_count($page->parsed_text(), 'JSTOR') !== 0) {
            sleep(run_type_mods(-1, 4, 3, 3, 3));
            $text = $page->parsed_text();
            $page = $this->process_page($text);
        }
        if (preg_match('~\|\s*title\s*=\s*JSTOR(?:\s*\||\s*\}\})~i', $page->parsed_text()) === 1) {
            $this->markTestSkipped('Citoid returned no usable JSTOR metadata');
        }
        $this->assertSame(0, mb_substr_count($page->parsed_text(), 'JSTOR'));
    }

    public function testJunkDataChecksJournalBiochimicaEtBiophysicaActaBBAGDoi101016Bbagen201912JournalBiochimicaEtBiophysicaActa(): void {
        $text = "{{cite journal|doi=10.1016/j.bbagen.2019.129466|journal=Biochimica Et Biophysica Acta|title=Shibboleth Authentication Request}}";
        $template = $this->process_citation($text);
        $this->assertSame('Biochimica et Biophysica Acta (BBA) - General Subjects', $template->get2('journal'));
        $this->assertSame('Time-resolved studies of metalloproteins using X-ray free electron laser radiation at SACLA', $template->get2('title'));
    }

    public function testISSN(): void {
        $text = '{{Cite journal|journal=Yes}}';
        $template = $this->prepare_citation($text);
        $template->add_if_new('issn', '1111-2222');
        $this->assertNull($template->get2('issn')); // ISSN is no longer added
        $template->add_if_new('issn_force', '1111-2222');
        $this->assertNull($template->get2('issn')); // ISSN is no longer added
        $text = '{{Cite journal|journal=Yes}}';
        $template = $this->prepare_citation($text);
        $template->add_if_new('issn_force', 'EEEE-3333'); // Won't happen
        $this->assertNull($template->get2('issn'));
    }

    public function testMathReviewsIdExtractedFromConferenceUrl(): void {
        $text = '{{cite journal|conference-url=https://mathscinet.ams.org/mathscinet-getitem?mr=1234}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('1234', $template->get2('mr'));
    }

    public function testURLSChecksMr1234CiteJournalConferenceurlHttp(): void {
        $text = '{{cite journal|conferenceurl=https://mathscinet.ams.org/mathscinet-getitem?mr=1234}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('1234', $template->get2('mr'));
    }

    public function testURLSChecksMr1234CiteJournalContributionUrlHt(): void {
        $text = '{{cite journal|contribution-url=https://mathscinet.ams.org/mathscinet-getitem?mr=1234}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('1234', $template->get2('mr'));
    }

    public function testMathReviewsIdExtractedFromContributionAndArticleUrls(): void {
        $text = '{{cite journal|contributionurl=https://mathscinet.ams.org/mathscinet-getitem?mr=1234}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('1234', $template->get2('mr'));
    }

    public function testURLSChecksMr1234CiteJournalArticleUrlHttpsMa(): void {
        $text = '{{cite journal|article-url=https://mathscinet.ams.org/mathscinet-getitem?mr=1234}}';
        $template = $this->prepare_citation($text);
        $this->assertSame('1234', $template->get2('mr'));
    }

    public function testlooksLikeBookReview(): void {
        $text = '{{cite journal|journal=X|url=book}}';
        $template = $this->make_citation($text);
        $record = (object) ['doctype' => 'article'];
        $this->assertFalse(citationLooksLikeBook($template));
        $this->assertFalse(looksLikeBookReview($template, $record));
    }

    public function testlooksLikeBookReviewRejectsJournalUrlBookYear2002Isbn(): void {
        $text = '{{cite journal|journal=X|url=book|year=2002|isbn=x|location=x|oclc=x}}';
        $template = $this->make_citation($text);
        $record = (object) ['doctype' => 'article'];
        $this->assertFalse(looksLikeBookReview($template, $record));
    }

    public function testlooksLikeBookReviewAcceptsJournalUrlBookYear2002Isbn(): void {
        $text = '{{cite book|journal=X|url=book|year=2002|isbn=x|location=x|oclc=x}}';
        $template = $this->make_citation($text);
        $record = (object) ['doctype' => 'article'];
        $this->assertTrue(looksLikeBookReview($template, $record));
    }

    public function testCitationBookMatchedToAdsBookIsNotReview(): void {
        $template = $this->make_citation('{{cite book|title=Combinatory Analysis}}');
        $record = (object) ['doctype' => 'book', 'bibcode' => '1915cana.book.....M'];
        $this->assertTrue(citationLooksLikeBook($template));
        $this->assertFalse(adsRecordLooksLikeReview($record));
        $this->assertFalse(looksLikeBookReview($template, $record));
    }

    public function testCitationBookMatchedToAdsArticleIsReview(): void {
        $template = $this->make_citation('{{citation|title=Combinatory Analysis|publisher=Cambridge University Press|place=London|year=1915}}');
        $record = (object) [
            'doctype' => 'article',
            'bibcode' => '1915Natur..96Q.478.',
            'doi' => ['10.1038/096478a0'],
            'pub' => 'Nature',
            'title' => ['Combinatory Analysis'],
        ];
        $this->assertTrue(citationLooksLikeBook($template));
        $this->assertTrue(adsRecordLooksLikeReview($record));
        $this->assertTrue(looksLikeBookReview($template, $record));
    }

    public function testDropBadDq(): void {
        $text = '{{Cite web | url=https://books.google.com/books?id=SjpSkzjIzfsC&dq=subject:HUH&pg=213}}';
        $template = $this->process_citation($text);
        $this->assertSame('https://books.google.com/books?id=SjpSkzjIzfsC&pg=213', $template->get2('url'));
    }

    public function testBlankOtherThanComments(): void {
        $text_in = "{{cite journal| title= # # # CITATION_BOT_PLACEHOLDER_COMMENT 1 # # #   # # # CITATION_BOT_PLACEHOLDER_COMMENT 2 # # # | journal= | issue=3 # # # CITATION_BOT_PLACEHOLDER_COMMENT 3 # # #| volume=65 |lccn= # # # CITATION_BOT_PLACEHOLDER_COMMENT 4 # # # cow # # # CITATION_BOT_PLACEHOLDER_COMMENT 5 # # # }}";
        $template = $this->make_citation($text_in); // Have to explicitly set comments above since Page() encodes and then decodes them
        $this->assertTrue($template->blank_other_than_comments('isbn'));
        $this->assertTrue($template->blank_other_than_comments('title'));
        $this->assertTrue($template->blank_other_than_comments('journal'));
        $this->assertFalse($template->blank_other_than_comments('issue'));
        $this->assertFalse($template->blank_other_than_comments('volume'));
        $this->assertFalse($template->blank_other_than_comments('lccn'));
    }

    public function testCleanUpSomeURLSChecksUrlYoutubeComWatch9NHSOrUHE6UrlYoutubeComWatch3Fv9NHSOrUH(): void {
        $text_in = "{{cite web| url = https://www.youtube.com/watch%3Fv=9NHSOrUHE6c}}";
        $template = $this->make_citation($text_in);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.youtube.com/watch?v=9NHSOrUHE6c', $template->get2('url'));
    }

    public function testCleanUpSomeURLSChecksUrlSpringerComAbcUrlSpringerComAbcCiteas(): void {
        $text_in = "{{cite web| url = https://www.springer.com/abc#citeas}}";
        $template = $this->make_citation($text_in);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.springer.com/abc', $template->get2('url'));
    }

    public function testCleanUpSomeURLSChecksUrlSpringerComAbcUrlSpringerComAbcCiteasCiteWebUrlHttpsWwwSpringerCo(): void {
        $text_in = "{{cite web| url = https://www.springer.com/abc#citeas}}";
        $template = $this->make_citation($text_in);
        $template->tidy_parameter('url');
        $this->assertSame('https://www.springer.com/abc', $template->get2('url'));
    }

    public function testTidyPageRangeLookLikePage(): void {
        $text_in = "{{cite web| page=333-444}}";
        $template = $this->make_citation($text_in);
        $template->tidy_parameter('page');
        $this->assertSame('333-444', $template->get2('page'));
        $this->assertNull($template->get2('pages'));
    }

    public function testTidyPageRangeLookLikePageChecksPages333444(): void {
        $text_in = "{{cite web| page=333–444}}";
        $template = $this->make_citation($text_in);
        $template->tidy_parameter('page');
        $this->assertSame('333–444', $template->get2('pages'));
        $this->assertSame('', $template->get('page'));
    }

    public function testTidyPageRangeLookLikePageChecksPage1444(): void {
        $text_in = "{{cite web| page=1-444}}";
        $template = $this->make_citation($text_in);
        $template->tidy_parameter('page');
        $this->assertSame('1-444', $template->get2('page'));
        $this->assertNull($template->get2('pages'));
    }

    public function testTidyPageRangeLookLikePageChecksPage1444CiteWebPage1444(): void {
        $text_in = "{{cite web| page=1–444}}";
        $template = $this->make_citation($text_in);
        $template->tidy_parameter('page');
        $this->assertSame('1–444', $template->get2('page'));
        $this->assertNull($template->get2('pages'));
    }

    public function testTidyPageKeepsPaperLocatorInPage(): void {
        // Journals like Combinatorial Theory and Algorithms number pages P10:1–P10:42; the P is part of the locator
        $template = $this->make_citation('{{cite journal| page=P10:1–P10:42}}');
        $template->tidy_parameter('page');
        $this->assertSame('P10:1–P10:42', $template->get2('page'));
    }

    public function testTidyPageKeepsPaperLocatorInPages(): void {
        $template = $this->make_citation('{{cite journal| pages=P10:1–P10:22}}');
        $template->tidy_parameter('pages');
        $this->assertSame('P10:1–P10:22', $template->get2('pages'));
    }

    public function testTidyPageKeepsLowerCasePaperLocator(): void {
        $template = $this->make_citation('{{cite journal| pages=p3:1–p3:12}}');
        $template->tidy_parameter('pages');
        $this->assertSame('p3:1–p3:12', $template->get2('pages'));
    }

    public function testTidyPageKeepsOtherLetterLocator(): void {
        $template = $this->make_citation('{{cite journal| pages=A3:1–A3:46}}');
        $template->tidy_parameter('pages');
        $this->assertSame('A3:1–A3:46', $template->get2('pages'));
    }

    public function testTidyPageStillStripsPPrefixFromPlainPage(): void {
        // Unchanged behavior: a p directly before an ordinary page number is a prefix
        $template = $this->make_citation('{{cite journal| page=p12}}');
        $template->tidy_parameter('page');
        $this->assertSame('12', $template->get2('page'));
    }

    public function testTidyGoofyFirstsChecksCitation(): void {
        $text_in = "{{Citation | last1=[[Hose|Dude]]|first1=[[John|Girl]] }}";
        $template = $this->process_citation($text_in);
        $this->assertSame('{{Citation |author1-link=Hose | last1=Dude|first1=Girl }}', $template->parsed_text());
    }

    public function testTidyGoofyFirstsChecksCitationCitationLast1HoseDudeFirst1(): void {
        $text_in = "{{Citation | last1=[[Hose|Dude]]|first1=[[John]] }}";
        $template = $this->process_citation($text_in);
        $this->assertSame('{{Citation |author1-link=Hose | last1=Dude|first1=John }}', $template->parsed_text());
    }

    public function testDashIsEquals(): void {
        $text_in = "{{cite journal|archive=url=https://xy.com }}";
        $template = $this->process_citation($text_in);
        $this->assertSame("https://xy.com", $template->get2('archive-url'));
        $this->assertNull($template->get2('archive'));
    }

    public function testDashIsEqualsChecksArchiveUrlXyCom(): void {
        $text_in = "{{cite news|archive=url=https://xy.com }}";
        $template = $this->process_citation($text_in);
        $this->assertSame("https://xy.com", $template->get2('archive-url'));
        $this->assertNull($template->get2('archive'));
    }

    public function testModsArray(): void {
        $text = '{{cite journal | citation_bot_placeholder_bare_url = XYX }}';
        $template = $this->make_citation($text);
        $template->add('title', 'Thus');
        $this->assertNotNull($template->get2('citation_bot_placeholder_bare_url'));
        $array = $template->modifications();
        $expected = [ 'modifications' => [0 => 'title',  ],
                            'additions' => [0 => 'title',  ],
                            'deletions' => [0 => 'citation_bot_placeholder_bare_url', ],
                            'changeonly' => [],
                            'dashes' => false,
                            'names' => false,
                            'ref' => false,
                            'na' => false,
                             'issue_citebook' => false,
                             'article_number' => false,
                             'article_number_iucn' => false,
                             'cookie_absent' => false];
        $this->assertEqualsCanonicalizing($expected, $array);
        $this->assertNull($template->get2('citation_bot_placeholder_bare_url'));
    }

    public function testMistakesWeDoNotFix(): void {
        $text = '{{new cambridge medieval history|ed10=That Guy}}';
        $template = $this->prepare_citation($text);
        $array = $template->modifications();
        $expected = ['modifications' => [], 'additions' => [], 'deletions' => [], 'changeonly' => [], 'dashes' => false, 'names' => false, 'ref' => false, 'na' => false, 'issue_citebook' => false, 'article_number' => false, 'article_number_iucn' => false, 'cookie_absent' => false];
        $this->assertEqualsCanonicalizing($expected, $array);
    }

    public function testChaptURLisDup(): void {
        $text = "{{cite book|url=https://www.cnn.com/ }}";
        $template = $this->make_citation($text);
        get_unpaywall_url($template, '10.1007/978-3-319-18111-0_47');
        $this->assertFalse($template->add_if_new('chapter-url', 'https://www.cnn.com/'));
        $this->assertNull($template->get2('chapter-url'));
    }

    public function testGoogleBadAuthor(): void {
        $response = <<<'XML'
<entry xmlns:dc="http://purl.org/dc/elements/1.1/">
  <title>Example Book</title>
  <dc:creator>Example Author, 1800-1875</dc:creator>
</entry>
XML;
        $template = $this->make_citation('{{cite book|url=https://books.google.com/books?id=5wllAAAAcAAJ}}');
        apply_google_book_details($template, $response);

        $this->assertSame('Example Book', $template->get2('title'));
        $this->assertNull($template->get2('last1'));
        $this->assertNull($template->get2('last'));
        $this->assertNull($template->get2('author1'));
        $this->assertNull($template->get2('author'));
        $this->assertNull($template->get2('first1'));
        $this->assertNull($template->get2('first'));
    }

    public function testDoiHasNoLastFirstSplit(): void {
        $text = "{{cite journal|doi=10.11468/seikatsueisei1925.16.2_123|pmid=<!-- -->|pmc=<!-- -->}}";
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('last1'));
        $this->assertNull($template->get2('last'));
        $this->assertNull($template->get2('author'));
        $this->assertNull($template->get2('first1'));
        $this->assertNull($template->get2('first'));
        $this->assertSame("大阪市立衛生試験所", $template->get2('author1'));
    }

    public function testArxivHasDOIwithoutData(): void { // This doi is dead, so it takes different path in code
        $text = '{{citation|arxiv=2202.10024|title=TESS discovery of a sub-Neptune orbiting a mid-M dwarf TOI-2136}}';
        $template = $this->process_citation($text);
        $title = $template->get2('title');
        // CrossRef sometimes returns <i>TESS</i> (converted to ''TESS''), other times the plain title is kept
        if (!in_array($title, [
            "''TESS'' discovery of a sub-Neptune orbiting a mid-M dwarf TOI-2136",
            "TESS discovery of a sub-Neptune orbiting a mid-M dwarf TOI-2136",
        ], true)) {
            $this->markTestSkipped('CrossRef API did not respond (rate limit or outage)');
        }
        $doi = $template->get2('doi');
        if (is_null($doi)) {
            $this->markTestSkipped('arXiv API did not respond (rate limit or outage)');
        } else {
            $this->assertSame('10.1093/mnras/stac1448', $doi);
        }
    }

    public function testConflictingChapterAndJournalKeepOriginalType(): void {
        $text = '{{cite journal |last1=Délot |first1=Emmanuèle C |last2=Vilain |first2=Eric J |title=Nonsyndromic 46,XX Testicular Disorders of Sex Development |chapter=Nonsyndromic 46,XX Testicular Disorders/Differences of Sex Development |journal=GeneReviews |date=2003 |url=https://www.ncbi.nlm.nih.gov/books/NBK1416/ |access-date=6 December 2018 |archive-date=23 June 2020 |archive-url=https://web.archive.org/web/20200623171901/https://www.ncbi.nlm.nih.gov/books/NBK1416/ |url-status=live }}';
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('cite journal', $template->wikiname());
        $this->assertSame('GeneReviews', $template->get('journal'));
        $this->assertSame('Nonsyndromic 46,XX Testicular Disorders of Sex Development', $template->get('title'));
        $this->assertSame('Nonsyndromic 46,XX Testicular Disorders/Differences of Sex Development', $template->get('chapter'));
    }

    public function testTransChapterPreservesChapterInFinalTidy(): void {
        $text = '{{cite journal|title=Same Title|chapter=Same Title|trans-chapter=Translated Title}}';
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('Same Title', $template->get2('chapter')); // chapter must not be removed when trans-chapter exists
    }

    public function testSameBookAndChapterTitleKeepsTheChapterLink(): void {
        $url = 'https://elgaronline.com/view/edcoll/9781788970730/9781788970730.00008.xml';
        foreach (['chapter-url', 'chapterurl'] as $param) {
            $text = '{{cite book|last=Towse|first=Ruth|chapter=Teaching Cultural Economics' .
                '|title=Teaching Cultural Economics|' . $param . '=' . $url . '}}';
            $template = $this->make_citation($text);
            $template->tidy();
            $template->final_tidy();

            $this->assertSame('Teaching Cultural Economics', $template->get('title'));
            $this->assertSame('Teaching Cultural Economics', $template->get('chapter'));
            $this->assertSame($url, $template->get($param));
            $this->assertNull($template->get2('url'));
        }
    }

    public function testSameBookAndChapterTitleWithoutASeparateChapterLinkStillCollapses(): void {
        $url = 'https://example.com/book';
        $text = '{{cite book|title=Example Book|chapter=Example Book|url=' . $url . '|chapter-url=' . $url . '}}';
        $template = $this->make_citation($text);
        $template->tidy();
        $template->final_tidy();

        $this->assertSame('Example Book', $template->get('title'));
        $this->assertNull($template->get2('chapter'));
        $this->assertSame($url, $template->get('url'));
    }

    public function testACMConfWithDash(): void {
        $text = '{{cite journal |title=Proceedings of the 1964 19th ACM national conference on - }}';
        $template = $this->process_citation($text);
        $this->assertSame('Proceedings of the 1964 19th ACM national conference', $template->get2('title'));
    }

    public function testACMConfWithDashChecksTitleProceedingsOfThe196419ThTitleEmpty(): void {
        $text = '{{cite conference |title= }}';
        $template = $this->make_citation($text);
        $template->add_if_new('title', 'Proceedings of the 1964 19th ACM national conference on -');
        $this->assertSame('Proceedings of the 1964 19th ACM national conference', $template->get2('title'));
    }

    public function testNullDOInoCrash(): void { // This DOI does not work, but CrossRef does have a record
        sleep(1); // No idea why
        HandleCache::$cache_hdl_bad['10.5604/01.3001.0012.8474'] = true; // Force broken-doi scenario: DOI now resolves but test needs broken-with-metadata
        $text = '{{cite journal | doi=10.5604/01.3001.0012.8474 |doi-broken-date=<!-- --> |pmid=<!-- -->|pmc=<!-- -->}}';
        $template = $this->process_citation($text);
        $this->assertSame('{{cite journal |last1=Kofel |first1=Dominika |title=To Dye or Not to Dye: Bioarchaeological Studies of Hala Sultan Tekke Site, Cyprus |journal=Światowit |date=2019 |volume=56 |pages=89–98 | doi=10.5604/01.3001.0012.8474 |doi-broken-date=<!-- --> |pmid=<!-- -->|pmc=<!-- -->}}', $template->parsed_text());
    }

    public function testTidySomeStuff(): void {
        $text = '{{cite journal | url=http://pubs.rsc.org/XYZ#!divAbstract}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://pubs.rsc.org/XYZ', $template->get2('url'));
    }

    public function testTidySomeStuffChecksUrlPubsRscOrgXYZUrlPubsRscOrgXYZUnauth(): void {
        $text = '{{cite journal | url=http://pubs.rsc.org/XYZ/unauth}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('url');
        $this->assertSame('https://pubs.rsc.org/XYZ', $template->get2('url'));
    }

    public function testTidyPreferVolumesRemovesIssueJournalIllinoisClassicalStudiesIssue3Volume3(): void {
        $text = '{{cite journal | journal=Illinois Classical Studies|issue=3|volume=3}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $this->assertNull($template->get2('issue'));
    }

    public function testTidyPreferVolumesRemovesNumberJournalIllinoisClassicalStudiesVolume3(): void {
        $text = '{{cite journal | journal=Illinois Classical Studies|number=3|volume=3}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $this->assertNull($template->get2('number'));
    }

    public function testTidyPreferVolumesRemovesIssueJournalIllinoisClassicalStudiesIssue3Volume3CiteJournalJournalIllinoisCl(): void {
        $text = '{{cite journal | journal=Illinois Classical Studies|issue=3|volume=3}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('issue');
        $this->assertNull($template->get2('issue'));
    }

    public function testTidyPreferVolumesRemovesNumberJournalIllinoisClassicalStudiesVolume3CiteJournalJournalIllinoisCl(): void {
        $text = '{{cite journal | journal=Illinois Classical Studies|number=3|volume=3}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('number');
        $this->assertNull($template->get2('number'));
    }

    public function testTidyPreferIssuesRemovesVolumeJournalMammalianSpeciesIssue3Volume3(): void {
        $text = '{{cite journal | journal=Mammalian Species|issue=3|volume=3}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $this->assertNull($template->get2('volume'));
    }

    public function testTidyPreferIssuesRemovesVolumeJournalMammalianSpeciesVolume3(): void {
        $text = '{{cite journal | journal=Mammalian Species|number=3|volume=3}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $this->assertNull($template->get2('volume'));
    }

    public function testTidyPreferIssuesRemovesVolumeJournalMammalianSpeciesIssue3Volume3CiteJournalJournalMammalianS(): void {
        $text = '{{cite journal | journal=Mammalian Species|issue=3|volume=3}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('issue');
        $this->assertNull($template->get2('volume'));
    }

    public function testTidyPreferIssuesRemovesVolumeJournalMammalianSpeciesVolume3CiteJournalJournalMammalianS(): void {
        $text = '{{cite journal | journal=Mammalian Species|number=3|volume=3}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('number');
        $this->assertNull($template->get2('volume'));
    }

    public function testTidyIauCircularVolumeBecomesIssue(): void {
        $text = '{{cite journal | journal=IAU Circular | volume=7425 | number=1 | date=May 2000 | page=1 | bibcode=2000IAUC.7425....1E }}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $template->tidy_parameter('number');
        $this->assertNull($template->get2('volume'));
        $this->assertSame('7425', $template->get2('issue'));
        $this->assertNull($template->get2('number'));
        $this->assertSame('1', $template->get2('page'));
    }

    public function testTidyIauCircularNumberBecomesPage(): void {
        $text = '{{cite journal | journal=IAU Circular | volume=7428 | number=2 | date=May 2000 | bibcode=2000IAUC.7428....2S }}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $template->tidy_parameter('number');
        $this->assertNull($template->get2('volume'));
        $this->assertSame('7428', $template->get2('issue'));
        $this->assertNull($template->get2('number'));
        $this->assertSame('2', $template->get2('page'));
    }

    public function testTidyIauCircularSameNumberAndPage(): void {
        $text = '{{cite journal | journal=IAU Circular | volume=7428 | number=2 | date=May 2000 | page=2 | bibcode=2000IAUC.7428....2S }}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('number');
        $template->tidy_parameter('volume');
        $this->assertNull($template->get2('number'));
        $this->assertNull($template->get2('volume'));
        $this->assertSame('7428', $template->get2('issue'));
        $this->assertSame('2', $template->get2('page'));
    }

    public function testTidyCBETVolumeBecomesIssue(): void {
        $text = '{{cite journal | journal=Central Bureau Electronic Telegrams | volume=156 | number=1 | date=May 2005 | page=1 | bibcode=2005CBET..156....1T }}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $template->tidy_parameter('number');
        $this->assertNull($template->get2('volume'));
        $this->assertSame('156', $template->get2('issue'));
        $this->assertNull($template->get2('number'));
        $this->assertSame('1', $template->get2('page'));
    }

    public function testTidyZooKeysVolumeWithNumberStaysDropped(): void {
        $text = '{{cite journal|journal=[[zOOkeys]]|volume=333|number=22}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $this->assertNull($template->get2('volume'));
        $this->assertSame('22', $template->get2('number'));
    }

    public function testTidyIauCircularVolumeWithIssueMovesIssueToPages(): void {
        $text = '{{cite journal | journal=IAU Circular | volume=4225 | issue=2 | date=June 1986 | pages=2 | bibcode=1986IAUC.4225....2P }}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $this->assertNull($template->get2('volume'));
        $this->assertSame('4225', $template->get2('issue'));
        $this->assertSame('2', $template->get2('pages'));
    }

    public function testTidyIauCircularVolumeWithIssueBecomesPage(): void {
        $text = '{{cite journal | journal=IAU Circular | volume=4225 | issue=2 | date=June 1986 | bibcode=1986IAUC.4225....2P }}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $this->assertNull($template->get2('volume'));
        $this->assertSame('4225', $template->get2('issue'));
        $this->assertSame('2', $template->get2('page'));
    }

    public function testTidyIauCircularNumberDuplicatesPages(): void {
        $text = '{{cite journal | journal=IAU Circular | volume=7428 | number=2 | date=May 2000 | pages=2 | bibcode=2000IAUC.7428....2S }}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('number');
        $template->tidy_parameter('volume');
        $this->assertNull($template->get2('number'));
        $this->assertNull($template->get2('volume'));
        $this->assertSame('7428', $template->get2('issue'));
        $this->assertSame('2', $template->get2('pages'));
    }

    public function testTidyIauCircularInSeries(): void {
        $text = '{{citation | series=IAU Circular | volume=7428 | number=2 | title=X | date=May 2000 }}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $template->tidy_parameter('number');
        $this->assertNull($template->get2('volume'));
        $this->assertSame('7428', $template->get2('issue'));
        $this->assertSame('2', $template->get2('page'));
    }

    public function testTidyIauCircularInPeriodical(): void {
        $text = '{{citation | periodical=IAU Circular | volume=7428 | number=2 | title=X | date=May 2000 }}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $template->tidy_parameter('number');
        $this->assertNull($template->get2('volume'));
        $this->assertSame('7428', $template->get2('issue'));
        $this->assertSame('2', $template->get2('page'));
    }

    public function testAddIfNewIauCircularJournalKeepsCircularNumber(): void {
        $text = '{{cite journal | volume=7428 | number=2 | title=X | date=May 2000 | bibcode=2000IAUC.7428....2S }}';
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('journal', 'IAU Circular'));
        $this->assertSame('IAU Circular', $template->get2('journal'));
        $template->final_tidy();
        $this->assertNull($template->get2('volume'));
        $this->assertSame('7428', $template->get2('issue'));
    }

    public function testTidyIauCircularNgc6753Pipeline(): void {
        $text = '{{cite journal | title=Supernova 2000cj in NGC 6753 | last1=Suntzeff | first1=N. | last2=Kundu | first2=A. | journal=IAU Circular | volume=7428 | number=2 | date=May 2000 | page=2 | bibcode=2000IAUC.7428....2S }}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('volume'));
        $this->assertNull($template->get2('number'));
        $this->assertSame('7428', $template->get2('issue'));
        $this->assertSame('2', $template->get2('page'));
    }

    public function testTidyIauCircularDuplicateVolumeAndIssue(): void {
        $text = '{{cite journal | journal=IAU Circular | volume=7428 | issue=7428 | date=May 2000 }}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $this->assertNull($template->get2('volume'));
        $this->assertSame('7428', $template->get2('issue'));
        $this->assertNull($template->get2('page'));
    }

    public function testTidyIauCircularAtIsNotOverwritten(): void {
        $text = '{{cite journal | journal=IAU Circular | volume=7428 | issue=5 | at=9 | date=May 2000 }}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $this->assertNull($template->get2('volume'));
        $this->assertSame('7428', $template->get2('issue'));
        $this->assertNull($template->get2('page'));
        $this->assertSame('9', $template->get2('at'));
        $this->assertSame('5', $template->get2('article-number'));
    }

    public function testTidyIauCircularNumberWithAtIsNotMadePage(): void {
        $text = '{{cite journal | journal=IAU Circular | number=2 | at=9 | date=May 2000 }}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('number');
        $this->assertNull($template->get2('number'));
        $this->assertNull($template->get2('page'));
        $this->assertSame('9', $template->get2('at'));
        $this->assertSame('2', $template->get2('article-number'));
    }

    public function testTidyIauCircularDistinctIssuePreservedAsArticleNumber(): void {
        $text = '{{cite journal | journal=IAU Circular | volume=7428 | issue=5 | page=9 | date=May 2000 }}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $this->assertNull($template->get2('volume'));
        $this->assertSame('7428', $template->get2('issue'));
        $this->assertSame('9', $template->get2('page'));
        $this->assertSame('5', $template->get2('article-number'));
    }

    public function testTidyIauCircularDistinctNumberPreservedAsArticleNumber(): void {
        $text = '{{cite journal | journal=IAU Circular | number=2 | page=9 | date=May 2000 }}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('number');
        $this->assertNull($template->get2('number'));
        $this->assertSame('9', $template->get2('page'));
        $this->assertSame('2', $template->get2('article-number'));
    }

    public function testAddIfNewIauCircularTidiesLocators(): void {
        $text = '{{cite journal |title=X |volume=7428 |issue=5 |date=2020}}';
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('journal', 'IAU Circular'));
        $this->assertSame('IAU Circular', $template->get2('journal'));
        $template->final_tidy();
        $this->assertNull($template->get2('volume'));
        $this->assertSame('7428', $template->get2('issue'));
        $this->assertSame('5', $template->get2('page'));
    }

    public function testAddIfNewIauCircularRejectedJournalDoesNotMutate(): void {
        $text = '{{citation |title=X |work=Nature |volume=7428 |number=2 |date=2020}}';
        $template = $this->make_citation($text);
        $this->assertFalse($template->add_if_new('journal', 'IAU Circular'));
        $template->final_tidy();
        $this->assertNull($template->get2('issue'));
        $this->assertNull($template->get2('page'));
        $this->assertSame('7428', $template->get2('volume'));
        $this->assertSame('2', $template->get2('number'));
    }

    public function testAddIfNewIauCircularTidiesSlightTemplate(): void {
        $text = '{{cite news |title=X |volume=7428 |number=2 |date=2020}}';
        $template = $this->make_citation($text);
        $this->assertTrue($template->add_if_new('journal', 'IAU Circular'));
        $template->final_tidy();
        $this->assertNull($template->get2('volume'));
        $this->assertSame('7428', $template->get2('issue'));
        $this->assertSame('2', $template->get2('page'));
    }

    public function testTidyIauCircularDottedCBETSpelling(): void {
        $text = '{{cite journal | journal=Cent. Bur. Electron. Telegr. | volume=156 | number=1 | page=1 | date=May 2005 }}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $template->tidy_parameter('number');
        $this->assertNull($template->get2('volume'));
        $this->assertNull($template->get2('number'));
        $this->assertSame('156', $template->get2('issue'));
        $this->assertSame('1', $template->get2('page'));
    }

    public function testTidyIauCircularTrailingPeriodName(): void {
        $text = '{{cite journal |journal=IAU Circular. |volume=7428 |number=2 |date=May 2000 }}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $template->tidy_parameter('number');
        $this->assertNull($template->get2('volume'));
        $this->assertNull($template->get2('number'));
        $this->assertSame('7428', $template->get2('issue'));
        $this->assertSame('2', $template->get2('page'));
    }

    public function testTidyIauCircularCombinedVolumeValue(): void {
        $text = '{{cite journal | journal=IAU Circular | volume=7428, no. 2 | date=May 2000 }}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('volume'));
        $this->assertSame('7428', $template->get2('issue'));
        $this->assertSame('2', $template->get2('page'));
    }

    public function testTidyIauCircularCombinedVolumeValueWithNumber(): void {
        $text = '{{cite journal | journal=IAU Circular | volume=7428, no. 2 | number=7428 | date=May 2000 }}';
        $template = $this->make_citation($text);
        $template->tidy();
        $this->assertNull($template->get2('volume'));
        $this->assertNull($template->get2('number'));
        $this->assertSame('7428', $template->get2('issue'));
        $this->assertSame('2', $template->get2('page'));
    }

    public function testTidyATelVolumeBecomesIssue(): void {
        $text = "{{cite journal | journal=The Astronomer's Telegram | volume=3073 | number=1 | date=2010 | page=1 | bibcode=2010ATel.3073....1H }}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $template->tidy_parameter('number');
        $this->assertNull($template->get2('volume'));
        $this->assertSame('3073', $template->get2('issue'));
        $this->assertNull($template->get2('number'));
        $this->assertSame('1', $template->get2('page'));
    }

    public function testTidyATelNumberBecomesPage(): void {
        $text = "{{cite journal | journal=The Astronomer's Telegram | volume=3073 | number=1 | date=2010 | bibcode=2010ATel.3073....1H }}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $template->tidy_parameter('number');
        $this->assertNull($template->get2('volume'));
        $this->assertSame('3073', $template->get2('issue'));
        $this->assertNull($template->get2('number'));
        $this->assertSame('1', $template->get2('page'));
    }

    public function testTidyATelDuplicateVolumeAndIssue(): void {
        $text = "{{cite journal | journal=The Astronomer's Telegram | volume=3073 | issue=3073 | date=2010 }}";
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $this->assertNull($template->get2('volume'));
        $this->assertSame('3073', $template->get2('issue'));
        $this->assertNull($template->get2('page'));
    }

    public function testTidyATelAbbreviationVolumeBecomesIssue(): void {
        $text = '{{cite journal | journal=ATel | volume=3073 | number=1 | date=2010 }}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('volume');
        $template->tidy_parameter('number');
        $this->assertNull($template->get2('volume'));
        $this->assertSame('3073', $template->get2('issue'));
        $this->assertNull($template->get2('number'));
        $this->assertSame('1', $template->get2('page'));
    }

    public function testDoiInlineChecksJournalNaturePhysicsTitleDoiInline(): void {
        $text = '{{citation | title = {{doi-inline|10.1038/nphys806|A transient semimetallic layer in detonating nitromethane}} | doi=10.1038/nphys806 }}';
        $expanded = $this->process_citation($text);
        $this->assertSame('Nature Physics', $expanded->get2('journal'));
        $this->assertSame('A transient semimetallic layer in detonating nitromethane', $expanded->get2('title'));
        $this->assertSame('10.1038/nphys806', $expanded->get2('doi'));
    }

    public function testInformitDoiWithInvalidMetadataIsRemoved(): void {
        $text = '{{cite journal | doi=10.3316/informit.324214324123413412313|pmc=XXXXX}}';
        $template = $this->make_citation($text);
        $template->tidy_parameter('doi');
        $this->assertNull($template->get2('doi'));
    }

    public function testInvokeRejectsSpecialInput(): void {
        $text = "{{#invoke:Cite|web|S2CID=X}}";
        $expanded = $this->process_citation($text);
        $this->assertFalse($expanded->add_if_new('s2cid', 'Z')); // Do something random
        $this->assertSame("{{#invoke:Cite|web}}", $expanded->parsed_text());
    }

    public function testInvokeCiteWebConvertsToJournalAfterJstorLookup(): void {
        $text = "{{#invoke:Cite|web| jstor=1701972 |s2cid= <!-- --> }}";
        $expanded = $this->with_jstor_citoid_fixture('1701972', fn (): Template => $this->process_citation($text));
        $this->assertSame('{{#invoke:Cite|journal| jstor=1701972 |s2cid= <!-- --> |doi= 10.1126/science.242.4880.913 |last1= Labandeira |first1= Conrad C. |last2= Beall |first2= Bret S. |last3= Hueber |first3= Francis M. |title= Early Insect Diversification: Evidence from a Lower Devonian Bristletail from Québec |journal= Science |date= 1988 |volume= 242 |issue= 4880 |pages= 913–916 }}', $expanded->parsed_text());
        $this->assertSame('cite journal', $expanded->wikiname());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invokeJournalSpellings')]
    public function testInvokeJournalProcessesDoiAccessAndPmcEmbargo(string $invocation): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub citation lookups');
        }

        $stubs = [
            'doi_works' => true,
            'doi_active' => true,
            'query_crossref' => null,
            'get_entrez_xml' => null,
            'bot_curl_exec_withFalse' => static function (): never {
                throw new LogicException('Unexpected network request while expanding a journal invocation');
            },
        ];
        foreach ($stubs as $function => $result) {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_set_return($function, $result, $result instanceof Closure);
        }
        try {
            $opening = '<ref>{{' . $invocation . '|';
            $fields = 'title=The cavefish genome reveals candidate genes for eye loss|journal=Nature Communications' .
                      '|doi=10.1038/ncomms6307|pmid=25329095|pmc=4218959';
            $text = $opening . $fields . '|pmc-embargo-date=November 18, 2020}}</ref>';
            $expanded = $this->process_page($text)->parsed_text();

            $this->assertStringStartsWith($opening, $expanded);
            $this->assertStringContainsString('|doi-access=free', $expanded);
            $this->assertStringContainsString('|pmc=4218959', $expanded);
            $this->assertStringNotContainsString('|pmc-embargo-date=', $expanded);
        } finally {
            foreach (array_keys($stubs) as $function) {
                /** @psalm-suppress UnusedFunctionCall */
                uopz_unset_return($function);
            }
        }
    }

    /** @return array<string, array{string}> */
    public static function invokeJournalSpellings(): array {
        return [
            'compact' => ['#invoke:Cite|journal'],
            'space before pipe' => ['#invoke:cite |journal'],
            'space after pipe' => ['#invoke:Cite| journal'],
            'spaces on both sides' => ['#invoke:Cite | journal '],
            'space after colon' => ['#invoke: Cite|journal'],
            'tabs and newline' => ["#invoke:Cite\t|\njournal\t"],
        ];
    }

    public function testInvokeJournalIgnoresOtherModulesAndUnknownFunctions(): void {
        $text = '<ref>{{#invoke:Other |journal|pmc=4218959|pmc-embargo-date=November 18, 2020}}</ref>' .
                '<ref>{{#invoke:Cite |unknown|pmc=4218959|pmc-embargo-date=November 18, 2020}}</ref>';
        $this->assertSame($text, $this->process_page($text)->parsed_text());
    }

    public function testInvokeChecksTitleCiteBook(): void {
        $text = "<ref>{{#invoke:cite|title=X}}{{#invoke:Cite|book|title=X}}{{Cite book|title=X}}{{#invoke:Cite|book|title=X}}{{#invoke:Cite|book | title=X}}{{#invoke:Cite|book |title=X}}{{#invoke:Cite|book| title=X}}<ref>";
        $page = $this->process_page($text);
        $this->assertSame("<ref>{{#invoke:cite|title=X}}{{#invoke:Cite|book|title=X}}{{Cite book|title=X}}{{#invoke:Cite|book|title=X}}{{#invoke:Cite|book | title=X}}{{#invoke:Cite|book |title=X}}{{#invoke:Cite|book| title=X}}<ref>", $page->parsed_text());
    }

    public function testInvokeChecksSpecialInput(): void {
        $text = "{{#invoke:Dummy|Y=X}}{{#invoke:Oddity|Y=X}}{{#invoke:Cite|dummy||Y=X}}";
        $expanded = $this->process_citation($text);
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testInvokeChecksSpecialInputInvokeDummy(): void {
        $text = "{{#invoke:Dummy\n\t\r | \n\r\t|\n\t\r Y=X}}";
        $expanded = $this->process_citation($text);
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testInvokeChecksSpecialInputInvokeOddity(): void {
        $text = "{{#invoke:Oddity\n \r\t|\n \t\rY=X}}";
        $expanded = $this->process_citation($text);
        $this->assertSame($text, $expanded->parsed_text());
    }

    public function testInvokeChecksSpecialInputInvokeCiteDummy(): void {
        $text = "{{#invoke:Cite|dummy\n\t\r | \n\r\t |\n\r\t Y=X}}";
        $expanded = $this->process_citation($text);
        $this->assertSame(addcslashes($text, "\n\t\r"), addcslashes($expanded->parsed_text(), "\n\t\r"));
    }

    public function testInvokeChecksCiteJournal(): void {
        $text = "{{#invoke:Cite|medrxiv|X=Y}}";
        $expanded = $this->make_citation($text);
        $expanded->change_name_to('cite journal', true, true);
        $this->assertSame("{{#invoke:Cite|journal|X=Y}}", $expanded->parsed_text());
    }

    public function testVADuplicate(): void {
        $text = "{{cs1 config|name-list-style=vanc}}<ref>https://pmc.ncbi.nlm.nih.gov/articles/PMC11503076/</ref>{{cs1 config|name-list-style=vanc}}";
        $page = $this->process_page($text);
        $this->assertSame("{{cs1 config|name-list-style=vanc}}<ref>{{cite journal | title=From fibrositis to fibromyalgia to nociplastic pain: How rheumatology helped get us here and where do we go from here? | journal=Annals of the Rheumatic Diseases | date=2024 | volume=83 | issue=11 | pages=1421–1427 | doi=10.1136/ard-2023-225327 | pmid=39107083 | pmc=11503076 | vauthors = Clauw DJ }}</ref>{{cs1 config|name-list-style=vanc}}", $page->parsed_text());
    }

    public function testBioRxivConversion(): void {
        $text = '{{cite journal |last=Smith |first=John |title=Test Paper |journal=bioRxiv |doi=10.1101/123456 |year=2023}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('cite biorxiv', $prepared->wikiname());
        $this->assertSame('10.1101/123456', $prepared->get2('biorxiv'));
        $this->assertNull($prepared->get2('doi'));
        $this->assertNull($prepared->get2('journal'));
    }

    public function testBioRxivParameterFiltering(): void {
        $text = '{{cite journal |title=Test |journal=bioRxiv |doi=10.1101/062109 |volume=10 |pmid=123 |pmc=456}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('cite biorxiv', $prepared->wikiname());
        $this->assertNull($prepared->get2('volume'));
        $this->assertNull($prepared->get2('pmid'));
        $this->assertNull($prepared->get2('pmc'));
    }

    public function testBioRxivNoConversion(): void {
        $text = '{{cite journal |title=Test |journal=bioRxiv |doi=10.1234/wrong}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('cite journal', $prepared->wikiname());
    }

    public function testBioRxivNoConversionDifferentJournal(): void {
        $text = '{{cite journal |title=Test Paper |journal=Nature |doi=10.1101/123456 |volume=500 |pages=123-456}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('cite journal', $prepared->wikiname());
        $this->assertSame('Nature', $prepared->get2('journal'));
        $this->assertSame('10.1101/123456', $prepared->get2('doi'));
        $this->assertSame('500', $prepared->get2('volume'));
        $this->assertSame('123–456', $prepared->get2('pages'));
        $this->assertNull($prepared->get2('biorxiv'));
    }

    public function testBioRxivRealWorldExample(): void {
        // Test case from GitHub issue - parameters should be removed even if present in input
        $text = '{{cite journal |vauthors=Lyu J, Kapolka N, Gumpper R, Alon A, Wang L, Jain MK, Barros-Álvarez X, Sakamoto K, Kim Y, DiBerto J, Kim K, Tummino TA, Huang S, Irwin JJ, Tarkhanova OO, Moroz Y, Skiniotis G, Kruse AC, Shoichet BK, Roth BL |title=AlphaFold2 structures template ligand discovery |journal=BioRxiv: The Preprint Server for Biology |date=December 2023 |pmid=38187536 |pmc=10769324 |doi=10.1101/2023.12.20.572662}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('cite biorxiv', $prepared->wikiname());
        $this->assertSame('10.1101/2023.12.20.572662', $prepared->get2('biorxiv'));
        $this->assertNull($prepared->get2('doi'), 'DOI should be removed (converted to biorxiv parameter)');
        $this->assertNull($prepared->get2('pmid'), 'PMID should be removed from cite biorxiv');
        $this->assertNull($prepared->get2('pmc'), 'PMC should be removed from cite biorxiv');
        $this->assertNull($prepared->get2('journal'), 'Journal should be removed from cite biorxiv');
        // Verify allowed parameters are retained
        $this->assertSame('AlphaFold2 structures template ligand discovery', $prepared->get2('title'));
        $this->assertNotNull($prepared->get2('vauthors'), 'vauthors should be retained');
        $this->assertSame('December 2023', $prepared->get2('date'));
    }

    public function testBioRxivComprehensiveParameterFiltering(): void {
        // Test that ALL disallowed parameters are removed, not just pmid/pmc/doi/journal
        $text = '{{cite journal |title=Test Paper |journal=bioRxiv |doi=10.1101/123456 |year=2023 |volume=5 |issue=3 |pages=100-200 |publisher=Cold Spring Harbor |issn=1234-5678 |url=https://example.com}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('cite biorxiv', $prepared->wikiname());
        $this->assertSame('10.1101/123456', $prepared->get2('biorxiv'));
        // Check that disallowed parameters are removed
        $this->assertNull($prepared->get2('doi'));
        $this->assertNull($prepared->get2('journal'));
        $this->assertNull($prepared->get2('volume'), 'volume should be removed from cite biorxiv');
        $this->assertNull($prepared->get2('issue'), 'issue should be removed from cite biorxiv');
        $this->assertNull($prepared->get2('publisher'), 'publisher should be removed from cite biorxiv');
        $this->assertNull($prepared->get2('issn'), 'issn should be removed from cite biorxiv');
        $this->assertNull($prepared->get2('url'), 'url should be removed from cite biorxiv');
        // Check that allowed parameters are retained
        $this->assertSame('Test Paper', $prepared->get2('title'));
        $this->assertSame('2023', $prepared->get2('year'));
        $this->assertSame('100–200', $prepared->get2('pages'), 'pages is allowed and should be retained');
    }

    public function testMedRxivConversion(): void {
        $text = '{{cite journal |last=Smith |first=John |title=Test Paper |journal=medRxiv |doi=10.1101/19000380 |year=2023}}';
        $prepared = $this->make_citation($text);
        $prepared->tidy_parameter('journal');
        $prepared->tidy();
        $this->assertSame('cite medrxiv', $prepared->wikiname());
        $this->assertSame('19000380', $prepared->get2('medrxiv'));
        $this->assertNull($prepared->get2('doi'));
        $this->assertNull($prepared->get2('journal'));
    }

    public function testMedRxivParameterFiltering(): void {
        $text = '{{cite journal |title=Test |journal=medRxiv |doi=10.1101/19000380 |volume=10 |pmid=123 |pmc=456}}';
        $prepared = $this->make_citation($text);
        $prepared->tidy_parameter('journal');
        $prepared->tidy();
        $this->assertSame('cite medrxiv', $prepared->wikiname());
        $this->assertNull($prepared->get2('volume'));
        $this->assertNull($prepared->get2('pmid'));
        $this->assertNull($prepared->get2('pmc'));
    }

    public function testMedRxivNoConversionWrongDOI(): void {
        $text = '{{cite journal |title=Test |journal=medRxiv |doi=10.1234/wrong}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('cite journal', $prepared->wikiname());
    }

    public function testPreprintParameterInsertionUsesTheCorrectAllowlist(): void {
        $ids = [
            'biorxiv' => '10.1101/2020.01.01.123456',
            'medrxiv' => '10.1101/2020.01.01.12345678',
        ];
        foreach ($ids as $server => $id) {
            $other_server = $server === 'biorxiv' ? 'medrxiv' : 'biorxiv';
            $template = $this->make_citation('{{cite ' . $server . '|title=Preprint}}');
            $this->assertTrue($template->add_if_new('date', '2020'));
            $this->assertTrue($template->add_if_new($server, $id));
            $this->assertFalse($template->add_if_new($other_server, $ids[$other_server]));
            $this->assertSame('2020', $template->get2('date'));
            $this->assertSame($id, $template->get2($server));
            $this->assertNull($template->get2($other_server));
        }
    }

    public function testPreprintIdWithImpossibleDateIsNotAddedOrMoved(): void {
        foreach (['biorxiv' => '10.1101/2021.02.29.123456', 'medrxiv' => '10.64898/2025.04.31.123456v2'] as $server => $doi) {
            $template = $this->make_citation('{{cite journal |title=Test |journal=' . $server . ' |doi=' . $doi . '}}');
            $template->tidy_parameter('journal');
            $this->assertSame('cite journal', $template->wikiname());
            $this->assertSame($doi, $template->get2('doi'));
            $this->assertFalse($template->add_if_new($server, $doi));
            $this->assertFalse($template->add_if_new($server, '2021.02.29.123456'));
            $this->assertNull($template->get2($server));
        }
    }

    public function testMedRxivNoConversionDifferentJournal(): void {
        $text = '{{cite journal |title=Test Paper |journal=Nature Medicine |doi=10.1101/123456 |volume=500 |pages=123-456}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('cite journal', $prepared->wikiname());
        $this->assertSame('Nature Medicine', $prepared->get2('journal'));
        $this->assertSame('10.1101/123456', $prepared->get2('doi'));
        $this->assertSame('500', $prepared->get2('volume'));
        $this->assertSame('123–456', $prepared->get2('pages'));
        $this->assertNull($prepared->get2('medrxiv'));
    }

    public function testMedRxivRealWorldExample(): void {
        // Test case from GitHub issue - parameters should be removed even if present in input
        $text = '{{cite journal |vauthors=Smith A, Johnson B, Williams C |title=COVID-19 Vaccine Study |journal=medRxiv: The Preprint Server for Health Sciences |date=January 2024 |pmid=12345678 |pmc=87654321 |doi=10.1101/2024.01.15.20243001}}';
        $prepared = $this->make_citation($text);
        $prepared->tidy_parameter('journal');
        $prepared->tidy();
        $this->assertSame('cite medrxiv', $prepared->wikiname());
        $this->assertSame('10.1101/2024.01.15.20243001', $prepared->get2('medrxiv'));
        $this->assertNull($prepared->get2('doi'), 'DOI should be removed (converted to medrxiv parameter)');
        $this->assertNull($prepared->get2('pmid'), 'PMID should be removed from cite medrxiv');
        $this->assertNull($prepared->get2('pmc'), 'PMC should be removed from cite medrxiv');
        $this->assertNull($prepared->get2('journal'), 'Journal should be removed from cite medrxiv');
        // Verify allowed parameters are retained
        $this->assertSame('COVID-19 Vaccine Study', $prepared->get2('title'));
        $this->assertNotNull($prepared->get2('vauthors'), 'vauthors should be retained');
        $this->assertSame('January 2024', $prepared->get2('date'));
    }

    public function testMedRxivComprehensiveParameterFiltering(): void {
        // Test that ALL disallowed parameters are removed, not just pmid/pmc/doi/journal
        $text = '{{cite journal |title=Test Paper |journal=medRxiv |doi=10.64898/2025.12.10.20253600 |year=2023 |volume=5 |issue=3 |pages=100-200 |publisher=Cold Spring Harbor |issn=1234-5678 |url=https://example.com}}';
        $prepared = $this->make_citation($text);
        $prepared->tidy_parameter('journal');
        $prepared->tidy();
        $this->assertSame('cite medrxiv', $prepared->wikiname());
        $this->assertSame('10.64898/2025.12.10.20253600', $prepared->get2('medrxiv'));
        // Check that disallowed parameters are removed
        $this->assertNull($prepared->get2('doi'));
        $this->assertNull($prepared->get2('journal'));
        $this->assertNull($prepared->get2('volume'), 'volume should be removed from cite medrxiv');
        $this->assertNull($prepared->get2('issue'), 'issue should be removed from cite medrxiv');
        $this->assertNull($prepared->get2('publisher'), 'publisher should be removed from cite medrxiv');
        $this->assertNull($prepared->get2('issn'), 'issn should be removed from cite medrxiv');
        $this->assertNull($prepared->get2('url'), 'url should be removed from cite medrxiv');
        // Check that allowed parameters are retained
        $this->assertSame('Test Paper', $prepared->get2('title'));
        $this->assertSame('2023', $prepared->get2('year'));
        $this->assertSame('100–200', $prepared->get2('pages'), 'pages is allowed and should be retained');
    }

    public function testMedRxivCapitalization(): void {
        // Test that medRxiv template name has proper capitalization (capital R)
        $text = '{{cite journal |title=Test Paper |journal=medRxiv |doi=10.1101/19000380 |year=2023}}';
        $expanded = $this->process_citation($text);
        // The actual template name should have capital R
        $this->assertStringContainsString('{{cite medRxiv', $expanded->parsed_text());
        // wikiname() should return lowercase version
        $this->assertSame('cite medrxiv', $expanded->wikiname());
    }

    public function testBioRxivCapitalization(): void {
        // Test that bioRxiv template name has proper capitalization (capital R)
        $text = '{{cite journal |title=Test Paper |journal=bioRxiv |doi=10.1101/123456 |year=2023}}';
        $expanded = $this->process_citation($text);
        // The actual template name should have capital R
        $this->assertStringContainsString('{{cite bioRxiv', $expanded->parsed_text());
        // wikiname() should return lowercase version
        $this->assertSame('cite biorxiv', $expanded->wikiname());
    }

    public function testBioRxivToJournalConversion(): void {
        $text = '{{cite biorxiv |last1=Wolf |first1=Luise |last2=Silander |first2=Olin K. |last3=Van Nimwegen |first3=Erik J. |date=2014 |title=Expression noise facilitates the evolution of gene regulation |biorxiv=007237}}';
        $template = $this->make_citation($text);
        $this->assertSame('cite biorxiv', $template->wikiname());
    }

    public function testMedRxivToJournalConversion(): void {
        $text = '{{cite medrxiv |last=Smith |first=John |title=Test Paper |medrxiv=123456 |date=2023}}';
        $template = $this->make_citation($text);
        $this->assertSame('cite medrxiv', $template->wikiname());
    }

    public function testBioRxivToJournalConversionLogic(): void {
        $text = '{{cite biorxiv |last=Smith |first=John |title=Test Title |biorxiv=10.1101/123456 |date=2023}}';
        $template = $this->make_citation($text);

        $this->assertSame('cite biorxiv', $template->wikiname(), 'Template should start as cite biorxiv');
        $this->assertSame('Smith', $template->get2('last'), 'Author should be preserved');
        $this->assertSame('Test Title', $template->get2('title'), 'Title should be preserved');
        $this->assertSame('10.1101/123456', $template->get2('biorxiv'), 'bioRxiv parameter should be present');

        $template->change_name_to('cite journal', false, false);
        $template->add_if_new('doi', '10.1234/test.doi');

        $this->assertSame('cite journal', $template->wikiname(), 'Template should be converted to cite journal');
        $this->assertSame('10.1234/test.doi', $template->get2('doi'), 'DOI should be added');
        $this->assertSame('10.1101/123456', $template->get2('biorxiv'), 'Original bioRxiv parameter should be preserved');
        $this->assertSame('Smith', $template->get2('last'), 'Author should still be present');
        $this->assertSame('Test Title', $template->get2('title'), 'Title should still be present');
    }

    public function testBioRxivToJournalConversionWorks(): void {
        // Using 10.1101/063172 published in Human Genetics as 10.1007/s00439-016-1742-y
        // This is a verified conversion (Kutanan et al. 2016) from bioRxiv API
        $biorxiv_doi = '10.1101/063172';
        $expected_published_doi = '10.1007/s00439-016-1742-y';
        $api_status = null;
        sleep(8);
        $published_doi = get_biorxiv_published_doi($biorxiv_doi, 'biorxiv', $api_status);
        if ($published_doi === null) {
            $this->markTestSkipped(
                "bioRxiv API did not return a published DOI for $biorxiv_doi (rate limit or outage)"
            );
        }

        $this->assertNotNull(
            $published_doi,
            "bioRxiv API did not return published version for bioRxiv DOI $biorxiv_doi.\n" .
            "API should return the published DOI when it exists.\n" .
            "Check https://api.biorxiv.org/details/biorxiv/$biorxiv_doi"
        );

        $this->assertSame(
            $expected_published_doi,
            mb_strtolower((string) $published_doi),
            "API returned a published DOI but not the expected one.\n" .
            "Expected: $expected_published_doi\n" .
            "Got: $published_doi"
        );

        $text = '{{cite bioRxiv |title=Test |biorxiv=063172}}';
        $expanded = $this->process_citation($text);

        $this->assertSame('cite journal', $expanded->wikiname(),
            'Template should be converted from cite bioRxiv to cite journal');
        $this->assertSame($expected_published_doi, mb_strtolower($expanded->get('doi')),
            'Published DOI should be added to template');
        $this->assertSame('063172', $expanded->get2('biorxiv'),
            'Original bioRxiv parameter should be preserved (in numeric form as provided)');
        $this->assertNotEmpty($expanded->get2('title'),
            'Title should be expanded from published article metadata');
        $this->assertNotEmpty($expanded->get2('journal'),
            'Journal name should be added from published article metadata');
    }

    public function testVancSuffixInVauthors(): void {
        // Regression: ordinal and Jr suffixes must be preserved in Vancouver output.
        foreach ([['Jacob', 'P 3rd', 'Jacob P 3rd'], ['Smith', 'P Jr', 'Smith P Jr']] as [$last, $first, $expected]) {
            $text = "{{cite journal |title=Test Title |last1={$last} |first1={$first} }}";
            Template::$name_list_style = VancStyle::NAME_LIST_STYLE_VANC;
            $template = $this->make_citation($text);
            $template->initial_author_params_set([]);
            $result = $template->parsed_text();
            Template::$name_list_style = VancStyle::NAME_LIST_STYLE_DEFAULT;
            $this->assertStringContainsString($expected, $result);
        }
    }

    public function testOrdinalSuffixWrappedInFirstNameNonVanc(): void {
        // Non-Vancouver: numeric ordinal suffix in firstN must be wrapped in ((...)).
        $text = '{{cite journal |title=Test Title |last1=Jacob |first1=P. 3rd }}';
        Template::$name_list_style = VancStyle::NAME_LIST_STYLE_DEFAULT;
        $template = $this->make_citation($text);
        $result = $template->parsed_text();
        $this->assertStringContainsString('((P. 3rd))', $result);
    }

    public function testJrSuffixNotWrappedInFirstName(): void {
        // Text suffix Jr must not be wrapped.
        $text = '{{cite journal |title=Test Title |last1=Smith |first1=P. Jr }}';
        Template::$name_list_style = VancStyle::NAME_LIST_STYLE_DEFAULT;
        $template = $this->make_citation($text);
        $result = $template->parsed_text();
        $this->assertStringNotContainsString('((', $result);
    }

    public function testResearchGateGuardBlocksBookConversion(): void {
        $text = '{{cite journal | doi=10.13140/RG.2.1.1002.9609 }}';
        $template = $this->make_citation($text);
        $template->change_name_to('cite book');
        $this->assertSame('cite journal', $template->wikiname());
    }
}
