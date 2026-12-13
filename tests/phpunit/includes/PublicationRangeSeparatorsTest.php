<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class PublicationRangeSeparatorsTest extends testBaseClass {
    public function testBothImportersKeepBothEndpoints(): void {
        $url = 'https://example.test/page';
        foreach (['‐', '‑', '‒', '−', '-', '–', '—'] as $dash) {
            $source = '2019-12-01 ' . $dash . ' 2020-01-01';
            $expected = '1 December 2019 – 1 January 2020';
            $book = $this->make_citation('{{cite book|title=Test}}');
            apply_google_book_details($book, '<entry xmlns:dc="http://purl.org/dc/elements/1.1/"><title>Test</title><dc:date>' . $source . '</dc:date></entry>');
            $this->assertSame($expected, $book->get('date'), $source);
            $web = $this->make_citation('{{cite web|url=' . $url . '}}');
            $item = ['itemType' => 'webpage', 'title' => 'Example article', 'date' => $source];
            Zotero::process_zotero_response(json_encode([$item], JSON_THROW_ON_ERROR), $web, $url, 0);
            $this->assertSame($expected, $web->get('date'), $source);
        }
    }

    public function testValidateRangesBeforeDashCleanup(): void {
        foreach (['‐', '‑', '‒', '−'] as $dash) {
            $this->assertSame('March–May 2020', tidy_date('2020年3月' . $dash . '5月'));
            $this->assertSame('1 March – 4 April 2020', tidy_date('2020-03-01' . $dash . '2020-04-04'));
            $this->assertSame('', tidy_date('2020-03-01' . $dash . '2020-02-01'));
            $this->assertSame('', tidy_date('2020-03-01' . $dash . '2020-04-31'));
            $this->assertSame('', tidy_date('2020-03-01' . $dash . '2020-04'));
        }
        $this->assertSame('', tidy_date('−2020'));
    }
}
