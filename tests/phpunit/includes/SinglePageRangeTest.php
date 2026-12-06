<?php
declare(strict_types=1);

/** Regression coverage for identical-endpoint pagination from metadata providers. */

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class SinglePageRangeTest extends testBaseClass {

    /** @return array<string, array{string}> */
    public static function rangeProvider(): array {
        return [
            'hyphen' => ['123-123'],
            'en dash' => ['123–123'],
            'em dash' => ['123—123'],
            'figure dash' => ['123‒123'],
            'Unicode hyphen' => ['123‐123'],
            'nonbreaking hyphen' => ['123‑123'],
            'double hyphen' => ['123--123'],
            'named en dash entity' => ['123&ndash;123'],
            'named em dash entity' => ['123&mdash;123'],
            'decimal en dash entity' => ['123&#8211;123'],
            'decimal em dash entity' => ['123&#8212;123'],
            'hex en dash entity' => ['123&#x2013;123'],
            'hex em dash entity' => ['123&#x2014;123'],
            'spaces' => ['123 - 123'],
            'nonbreaking spaces' => ["123\u{00A0}–\u{00A0}123"],
            'thin spaces' => ["123\u{2009}–\u{2009}123"],
        ];
    }

    #[DataProvider('rangeProvider')]
    public function testEquivalentIncomingRangeNeverChangesExistingPage(string $range): void {
        foreach (['page', 'pages'] as $incoming_param) {
            $template = $this->make_citation('{{cite journal | title=A title | page = 123 | year=1992}}');
            $before = $template->parsed_text();
            $modifications = $template->modifications();
            $this->assertFalse($template->add_if_new($incoming_param, $range));
            $this->assertSame('123', $template->get2('page'));
            $this->assertNull($template->get2('pages'));
            $this->assertSame($before, $template->parsed_text());
            $this->assertSame($modifications, $template->modifications());
            $template->tidy_parameter('page');
            $this->assertSame($before, $template->parsed_text());
            $this->assertSame($modifications, $template->modifications());
        }
    }

    #[DataProvider('rangeProvider')]
    public function testIncomingRangeAddsSingularPageWhenAbsent(string $range): void {
        foreach (['page', 'pages'] as $incoming_param) {
            $template = $this->make_citation('{{cite journal|title=A title}}');
            $this->assertTrue($template->add_if_new($incoming_param, $range));
            $this->assertSame('123', $template->get2('page'));
            $this->assertNull($template->get2('pages'));
            $before = $template->parsed_text();
            $this->assertFalse($template->add_if_new($incoming_param, $range));
            $this->assertSame($before, $template->parsed_text());
        }
    }

    #[DataProvider('rangeProvider')]
    public function testExistingDegeneratePluralRangeIsTidiedToSingular(string $range): void {
        $template = $this->make_citation('{{cite journal|title=A title|pages=' . $range . '|year=1992}}');
        $template->tidy_parameter('pages');
        $this->assertSame('123', $template->get2('page'));
        $this->assertNull($template->get2('pages'));
        $this->assertSame('1992', $template->get2('year'));
        $before = $template->parsed_text();
        $template->tidy_parameter('page');
        $this->assertSame($before, $template->parsed_text());
    }

    /** @return array<string, array{string, string, string}> */
    public static function preservedLocatorProvider(): array {
        return [
            'existing single page' => ['page', '123', '123-123'],
            'existing different single page' => ['page', '124', '123-123'],
            'existing plural numeric page' => ['pages', '123', '123-123'],
            'existing genuine range' => ['pages', '123–129', '123-123'],
            'existing other range' => ['pages', '125–129', '123-123'],
            'existing disjoint page list' => ['pages', '123, 129', '123-123'],
            'existing section locator' => ['page', '3-14', '123-123'],
            'existing supplement locator' => ['page', 'S123', '123-123'],
            'existing article number' => ['article-number', '123', '123-123'],
            'existing at locator' => ['at', 'Figure 3', '123-123'],
            'existing literal locator' => ['page', '((123))', '123-123'],
            'existing non-ASCII page' => ['page', '١٢٣', '123-123'],
            'existing initial page one' => ['page', '1', '1-1'],
            'identical leading zeros' => ['page', '0123', '0123-0123'],
            'existing numeric metadata' => ['page', '123', '123'],
        ];
    }

    #[DataProvider('preservedLocatorProvider')]
    public function testIncomingSinglePageDoesNotReplaceExistingLocator(string $param, string $old, string $incoming): void {
        $template = $this->make_citation('{{cite journal|year=1992|' . $param . '=' . $old . '}}');
        $before = $template->parsed_text();
        $modifications = $template->modifications();
        $this->assertFalse($template->add_if_new('pages', $incoming));
        $this->assertSame($before, $template->parsed_text());
        $this->assertSame($modifications, $template->modifications());
    }

    /** @return array<string, array{string}> */
    public static function invalidNumericRangeProvider(): array {
        return [
            'zero hyphen' => ['0-0'],
            'zero en dash' => ['0–0'],
            'zero entity' => ['0&ndash;0'],
            'over numeric limit' => ['50001-50001'],
            'over numeric limit entity' => ['50001&ndash;50001'],
        ];
    }

    #[DataProvider('invalidNumericRangeProvider')]
    public function testDegenerateRangeDoesNotBypassNumericValidation(string $incoming): void {
        $template = $this->make_citation('{{cite journal|title=A title}}');
        $this->assertFalse($template->add_if_new('pages', $incoming));
        $this->assertNull($template->get2('page'));
        $this->assertNull($template->get2('pages'));
    }

    public function testRealRangeCanStillExtendStartingPage(): void {
        $template = $this->make_citation('{{cite journal|year=1992|page=123}}');
        $this->assertTrue($template->add_if_new('pages', '123-129'));
        $this->assertSame('123–129', $template->get2('pages'));
        $this->assertNull($template->get2('page'));
    }

    public function testRealRangeDoesNotReplaceSpecificInteriorPage(): void {
        $template = $this->make_citation('{{cite journal|year=1992|page=125}}');
        $before = $template->parsed_text();
        $this->assertFalse($template->add_if_new('pages', '123–129'));
        $this->assertSame($before, $template->parsed_text());
    }

    public function testAbbreviatedRangeStillExpands(): void {
        $template = $this->make_citation('{{cite journal|title=A title}}');
        $this->assertTrue($template->add_if_new('pages', '1298-305'));
        $this->assertSame('1298–1305', $template->get2('pages'));
    }

    public function testExistingSingularRangeCollapsesWithoutRenaming(): void {
        $template = $this->make_citation('{{cite journal|page=123–123}}');
        $template->tidy_parameter('page');
        $this->assertSame('123', $template->get2('page'));
        $this->assertNull($template->get2('pages'));
    }

    public function testExistingBarePluralPageIsNotBlanketRenamed(): void {
        $template = $this->make_citation('{{cite journal|pages=123}}');
        $template->tidy_parameter('pages');
        $this->assertSame('123', $template->get2('pages'));
        $this->assertNull($template->get2('page'));
    }

    public function testConflictingPageAliasIsNotDestroyed(): void {
        $template = $this->make_citation('{{cite journal|page=456|pages=123–123}}');
        $template->tidy_parameter('pages');
        $this->assertSame('456', $template->get2('page'));
        $this->assertSame('123', $template->get2('pages'));
    }

    public function testBlankPageAliasIsNotDestroyed(): void {
        $template = $this->make_citation('{{cite journal|page=|pages=123–123}}');
        $template->tidy_parameter('pages');
        $this->assertSame('', $template->get2('page'));
        $this->assertSame('123', $template->get2('pages'));
    }

    public function testArticleNumberIsNotDestroyedByCleanup(): void {
        $template = $this->make_citation('{{cite journal|article-number=456|pages=123–123}}');
        $template->tidy_parameter('pages');
        $this->assertSame('456', $template->get2('article-number'));
        $this->assertSame('123', $template->get2('pages'));
        $this->assertNull($template->get2('page'));
    }

    public function testPageRangeWithPrefixIsCollapsed(): void {
        $template = $this->make_citation('{{cite journal|pages=pp. 123–123}}');
        $template->tidy_parameter('pages');
        $this->assertSame('123', $template->get2('page'));
        $this->assertNull($template->get2('pages'));
    }

    public function testProtectedLiteralRangeIsNotTidied(): void {
        $template = $this->make_citation('{{cite journal|pages=((123–123))}}');
        $before = $template->parsed_text();
        $template->tidy_parameter('pages');
        $this->assertSame($before, $template->parsed_text());
        $this->assertNull($template->get2('page'));
    }

    public function testEuropeanJournalOfTaxonomyArticleIdStillRejected(): void {
        $template = $this->make_citation('{{cite journal|journal=European Journal of Taxonomy|doi=10.5852/ejt.2024.921.2417}}');
        $this->assertFalse($template->add_if_new('pages', '2417-2417'));
        $this->assertNull($template->get2('page'));
        $this->assertNull($template->get2('pages'));
    }

    public function testMetadataOrderIsIrrelevant(): void {
        $first = $this->make_citation('{{cite journal|title=A title}}');
        $this->assertTrue($first->add_if_new('pages', '123-123'));
        $this->assertFalse($first->add_if_new('page', '123'));
        $second = $this->make_citation('{{cite journal|title=A title}}');
        $this->assertTrue($second->add_if_new('page', '123'));
        $this->assertFalse($second->add_if_new('pages', '123-123'));
        $this->assertSame($first->parsed_text(), $second->parsed_text());
    }

    public function testChinampaReportedCitation(): void {
        $template = $this->make_citation('{{cite journal|last=DeWalt|first=Billie|journal=American Anthropologist|volume=94|issue=2|year=1992|page=524|jstor=680550|doi=10.1525/aa.1992.94.2.02a00910}}');
        $before = $template->parsed_text();
        $modifications = $template->modifications();
        $this->assertFalse($template->add_if_new('pages', '524-524'));
        $this->assertSame($before, $template->parsed_text());
        $this->assertSame($modifications, $template->modifications());
        $this->assertSame('524', $template->get2('page'));
        $this->assertNull($template->get2('pages'));
    }
}
