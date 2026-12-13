<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class TitleSpaceComparisonTest extends testBaseClass {
    public function testEquivalentSpacesDoNotHideOrInventMatches(): void {
        foreach (["\u{00A0}", "\u{202F}", "\u{2009}", "\u{3000}", '&nbsp;', '&#8239;'] as $space) {
            $this->assertTrue(titles_are_similar('The Heart', 'The' . $space . 'Heart'));
            $this->assertTrue(titles_are_similar('The' . $space . 'Heart', 'The Heart'));
            $this->assertFalse(titles_are_similar('The Heart', 'The' . $space . 'Brain'));
            $this->assertFalse(titles_are_similar('Study Part 1', 'Study' . $space . 'Part 2'));
            $this->assertFalse(titles_are_similar('Section Å', 'Section' . $space . 'Ø'));
        }
    }

    public function testPubMedVerificationKeepsTheCitationTitle(): void {
        $template = $this->make_citation('{{cite journal|title=The Heart}}');
        $record = new SimpleXMLElement('<eSummaryResult><DocSum><Id>1974138</Id>' .
            '<Item Name="Title">The&#160;Heart</Item></DocSum></eSummaryResult>');
        $this->assertTrue(uopz_set_return('query_pubmed', ['1974138', 1, ['title']]));
        $this->assertTrue(uopz_set_return('get_entrez_xml', $record));
        $this->assertTrue(uopz_set_return('get_doi_from_crossref', null));
        try {
            find_pmid($template);
        } finally {
            $this->assertTrue(uopz_unset_return('get_doi_from_crossref'));
            $this->assertTrue(uopz_unset_return('get_entrez_xml'));
            $this->assertTrue(uopz_unset_return('query_pubmed'));
        }
        $this->assertSame('1974138', $template->get('pmid'));
        $this->assertSame('The Heart', $template->get('title'));
    }
}
