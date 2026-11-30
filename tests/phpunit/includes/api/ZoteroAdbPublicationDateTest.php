<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/testBaseClass.php';

final class ZoteroAdbPublicationDateTest extends testBaseClass {
    private function expand_date(string $url, string $date, string $extra = ''): Template {
        $template = $this->make_citation('{{cite web|url=' . $url . $extra . '}}');
        Zotero::process_zotero_response(json_encode([[
            'itemType' => 'webpage', 'title' => 'Example biography', 'date' => $date,
        ]], JSON_THROW_ON_ERROR), $template, $url, 0, false, true, true);
        return $template;
    }

    public function testAdbPlaceholderDatesBecomeYears(): void {
        foreach (['2000', '2007'] as $year) {
            foreach (['adb.anu.edu.au', 'www.adb.anu.edu.au'] as $host) {
                $url = 'https://' . $host . '/biography/example-1234';
                $this->assertSame($year, $this->expand_date($url, $year . '-01-01')->get('date'));
                $this->assertSame($year, $this->expand_date($url, $year)->get('date'));
            }
        }
    }

    public function testExistingDateRepairPreservesOtherDates(): void {
        $url = 'https://adb.anu.edu.au/biography/example-1234';
        foreach (['2000-01-01', '1 January 2000', 'January 1, 2000'] as $existing) {
            $citation = $this->expand_date($url, '2000-01-01', '|date=' . $existing);
            $this->assertSame('2000', $citation->get('date'));
        }
        $citation = $this->expand_date($url, '2000-01-01', '|access-date=2020-01-01|archive-date=2021-01-01');
        $this->assertSame('2000', $citation->get('date'));
        $this->assertStringContainsString('2020', $citation->get('access-date'));
        $this->assertStringContainsString('2021', $citation->get('archive-date'));
        $citation = $this->expand_date($url, '2000-01-01', '|date=1 January 1999');
        $this->assertStringContainsString('1999', $citation->get('date'));
    }

    public function testOtherSitesAndDatesKeepPrecision(): void {
        foreach (['https://example.test/biography/example-1234',
                  'https://adb.anu.edu.au.example.test/biography/example-1234',
                  'https://adb.anu.edu.au/about',
                  'https://example.test/?url=https://adb.anu.edu.au/biography/example-1234'] as $url) {
            $this->assertSame('1 January 2000', $this->expand_date($url, '2000-01-01')->get('date'));
        }
        $url = 'https://adb.anu.edu.au/biography/example-1234';
        $this->assertSame('2 January 2000', $this->expand_date($url, '2000-01-02')->get('date'));
        $this->assertSame('', $this->expand_date($url, '1970-01-01')->get('date'));
        $this->assertSame('', $this->expand_date($url, '2999-01-01')->get('date'));
    }
}
