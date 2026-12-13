<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class PubMedAuthorRetentionTest extends testBaseClass {
    private function importAuthor(string $author): Template {
        $record = new SimpleXMLElement('<eSummaryResult><DocSum><Id>1974138</Id><Item Name="AuthorList">' .
            '<Item Name="Author">' . $author . '</Item><Item Name="Author">Jones L</Item>' .
            '</Item></DocSum></eSummaryResult>');
        $templates = [$this->make_citation('{{cite journal|title=Test|pmid=1974138}}')];
        $this->assertTrue(uopz_set_return('get_entrez_xml', $record));
        try {
            query_pmid_api(['1974138'], $templates);
        } finally {
            $this->assertTrue(uopz_unset_return('get_entrez_xml'));
        }
        return $templates[0];
    }

    public function testNormalizeBeforeSuffixAndInitialParsing(): void {
        foreach ([" ", "\u{00A0}", "\u{202F}", "\u{2009}"] as $space) {
            $template = $this->importAuthor('García' . $space . 'M' . $space . 'Jr' . $space);
            $this->assertSame('García', $template->get('last1'));
            $this->assertSame('M. Jr', $template->get('first1'));
            $this->assertSame('Jones', $template->get('last2'));
        }
        foreach (['J-P', 'J‐P', 'J‑P'] as $initials) {
            $template = $this->importAuthor('Smith ' . $initials);
            $this->assertSame('Smith', $template->get('last1'));
            $this->assertSame('J-P', $template->get('first1'));
        }
    }

    public function testUnsplitNameRetainsItsPlace(): void {
        foreach (['王小明', '山田太郎', '김민준', 'García M.'] as $name) {
            $template = $this->importAuthor($name);
            $this->assertSame($name, $template->get('author1'));
            $this->assertSame('Jones', $template->get('last2'));
        }
        $this->assertSame('Jones', $this->importAuthor('---')->get('last1'));
    }
}
