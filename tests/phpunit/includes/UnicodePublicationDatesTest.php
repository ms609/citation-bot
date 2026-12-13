<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class UnicodePublicationDatesTest extends testBaseClass {
    public function testMonthMarkersAndRangeSeparatorsHaveDifferentMeanings(): void {
        $this->assertSame('2020-03-05', tidy_date('2020年3月5日'));
        $this->assertSame('2020-03-05', tidy_date('2020년 3월 5일'));
        $this->assertSame('2012-04-20', tidy_date('2012年4月20日 星期五'));
        $this->assertSame('2020', tidy_date('2020年'));
        $this->assertSame('2020-03-05', tidy_date('2020年3月5日（木）'));
        $this->assertSame('2020-03-15', tidy_date('15–03–2020'));
        $this->assertSame('March 2020', tidy_date('2020年3月号'));
        $this->assertSame('March 2020', tidy_date('2020年3月'));
        $this->assertSame('March–May 2020', tidy_date('2020年3月～5月'));
        $this->assertSame('March–May 2020', tidy_date('2020年3月–5月'));
        $this->assertSame('2020-03-05', tidy_date('2020–03–05'));
        foreach (['2020年3月〜2月', '2020年3月〜13月', '2020年03月第04期', '2020©03©05',
                  '2020-03-05 – 2020-02-01', '2020-03-05–2020-04-31', '2020年3月4日〜5日'] as $date) {
            $this->assertSame('', tidy_date($date), $date);
        }
    }

    public function testGoogleAndZoteroAgreeOnImportedDates(): void {
        $url = 'https://example.test/page';
        foreach ([
            '2020年3月〜5月' => 'March–May 2020',
            '2020年3月5日' => '5 March 2020',
            '1 février 2020' => '1 February 2020',
            '30 février 2020' => '',
            '2019-12-01 – 2020-01-01' => '1 December 2019 – 1 January 2020',
        ] as $source => $expected) {
            $book = $this->make_citation('{{cite book|title=Test}}');
            apply_google_book_details($book, '<entry xmlns:dc="http://purl.org/dc/elements/1.1/"><title>Test</title><dc:date>' . $source . '</dc:date></entry>');
            $this->assertSame($expected, $book->get('date'), $source);
            $web = $this->make_citation('{{cite web|url=' . $url . '}}');
            $item = ['itemType' => 'webpage', 'title' => 'Example article', 'date' => $source];
            Zotero::process_zotero_response(json_encode([$item], JSON_THROW_ON_ERROR), $web, $url, 0);
            $this->assertSame($expected, $web->get('date'), $source);
        }
    }
}
