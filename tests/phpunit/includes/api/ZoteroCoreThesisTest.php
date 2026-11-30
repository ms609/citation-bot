<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/testBaseClass.php';

final class ZoteroCoreThesisTest extends testBaseClass {
    private const TITLE = 'The division of Everton Football Club into hostile factions : the development of professional football organisation on Merseyside, 1878-1914';
    private const URL = 'https://core.ac.uk/reader/40102210';

    /**
     * @param string $url
     * @param array<string, mixed> $item
     * @param string $extra
     */
    private function expand_core(string $url, array $item, string $extra = ''): Template {
        $citation = $this->make_citation('{{cite web|url=' . $url . $extra . '}}');
        Zotero::process_zotero_response(json_encode([$item], JSON_THROW_ON_ERROR), $citation, $url, 0, false, true, true);
        return $citation;
    }

    public function testVerifiedRecordIsAThesis(): void {
        $citation = $this->expand_core(self::URL, [
            'itemType' => 'journalArticle', 'title' => self::TITLE, 'author' => [['[object', 'Object]']],
        ]);
        $this->assertSame('cite thesis', $citation->wikiname());
        $this->assertSame('Kennedy', $citation->get('last1'));
        $this->assertSame('David', $citation->get('first1'));
        $this->assertSame('2003', $citation->get('date'));
        $this->assertSame('University of Leeds', $citation->get('publisher'));
        $this->assertSame('PhD', $citation->get('type'));
    }

    public function testDirectPdfOfVerifiedRecord(): void {
        $citation = $this->expand_core('https://core.ac.uk/download/pdf/40102210.pdf', [
            'itemType' => 'journalArticle', 'title' => self::TITLE,
        ]);
        $this->assertSame('cite thesis', $citation->wikiname());
        $this->assertSame('2003', $citation->get('date'));
    }

    public function testVerifiedRecordDoesNotOverwriteExistingAuthor(): void {
        $citation = $this->expand_core(self::URL, ['itemType' => 'journalArticle', 'title' => self::TITLE], '|author=David Kennedy');
        $this->assertSame('cite thesis', $citation->wikiname());
        $this->assertSame('David Kennedy', $citation->get('author'));
    }

    public function testUnrelatedRecordsAreNotAssignedKennedyMetadata(): void {
        foreach ([['https://core.ac.uk/reader/40102211', self::TITLE],
                  ['https://core.ac.uk.example.test/reader/40102210', self::TITLE],
                  [self::URL, 'An unrelated article']] as [$url, $title]) {
            $citation = $this->expand_core($url, ['itemType' => 'journalArticle', 'title' => $title]);
            $this->assertNotSame('cite thesis', $citation->wikiname());
            $this->assertSame('', $citation->get('last1'));
        }
        $citation = $this->expand_core(self::URL, ['itemType' => 'journalArticle', 'title' => self::TITLE], '|title=Unrelated article');
        $this->assertNotSame('cite thesis', $citation->wikiname());
    }

    public function testExplicitDegreeAndUniversityAreNeededForOtherCoreRecords(): void {
        $url = 'https://core.ac.uk/reader/12345';
        $item = ['itemType' => 'journalArticle', 'title' => 'Example research', 'university' => 'Example University', 'thesisType' => 'Ph.D.'];
        $this->assertSame('cite thesis', $this->expand_core($url, $item)->wikiname());
        foreach ([['university' => ''], ['thesisType' => ''], ['thesisType' => 'unknown'],
                  ['publicationTitle' => 'Example Journal'], ['volume' => '12']] as $override) {
            $this->assertNotSame('cite thesis', $this->expand_core($url, array_replace($item, $override))->wikiname());
        }
        $this->assertNotSame('cite thesis', $this->expand_core('https://example.test/article', $item)->wikiname());
    }
}
