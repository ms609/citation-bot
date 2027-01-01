<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/testBaseClass.php';

final class PsalmSparseXmlMetadataTest extends testBaseClass {
    public function testEmptyGoogleBooksEntryPreservesExistingFields(): void {
        $template = $this->make_citation('{{cite book|title=Existing book|year=2020}}');
        apply_google_book_details($template, '<entry/>');
        $this->assertSame('Existing book', $template->get('title'));
        $this->assertSame('2020', $template->get('year'));
        $this->assertSame('', $template->get('isbn'));
    }

    public function testGoogleBooksUsesAlternateTitleWhenAtomTitleIsMissing(): void {
        $template = $this->make_citation('{{cite book}}');
        apply_google_book_details($template, '<entry xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>Example book</dc:title></entry>');
        $this->assertSame('Example book', $template->get('title'));
    }

    public function testGoogleBooksRetainsSubtitleWithoutOptionalLists(): void {
        $template = $this->make_citation('{{cite book}}');
        apply_google_book_details($template, '<entry xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>River ecology</dc:title><dc:title>A field guide</dc:title></entry>');
        $this->assertSame('River ecology: A field guide', $template->get('title'));
        $this->assertSame('', $template->get('isbn'));
    }

    public function testMissingCrossrefIsbnIsNotAnError(): void {
        $record = new SimpleXMLElement('<query/>');
        $this->assertSame('', acm_proceedings_isbn($record, new stdClass(), ''));
    }

    public function testSingleCrossrefIsbnStillReturnsOriginalValue(): void {
        $record = new SimpleXMLElement('<query><isbn>9780262033848</isbn></query>');
        $this->assertSame('9780262033848', acm_proceedings_isbn($record, new stdClass(), ''));
    }

    public function testEmptyArxivFeedReturnsMissingEntry(): void {
        $feed = new SimpleXMLElement('<feed/>');
        $this->assertSame([null], arxiv_entries_for_ids($feed, ['2412.12345']));
    }
}
