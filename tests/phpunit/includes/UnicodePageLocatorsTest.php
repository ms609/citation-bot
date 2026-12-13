<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class UnicodePageLocatorsTest extends testBaseClass {
    public function testMixedDigitsAreNeverPartiallyParsed(): void {
        foreach (['101–2５', '101–2٥', '101–2५', '١٠١–٢٥', '10１–25'] as $range) {
            $template = $this->make_citation('{{cite journal|title=Test}}');
            $this->assertTrue($template->add_if_new('pages', $range));
            $this->assertSame($range, $template->get('pages'));
        }
        $template = $this->make_citation('{{cite journal|title=Test}}');
        $this->assertTrue($template->add_if_new('pages', '101–25'));
        $this->assertSame('101–125', $template->get('pages'));
    }

    public function testLocatorHyphensSurviveAcrossScripts(): void {
        foreach (['А-3', 'Β-3', 'Б3-5', '2005-Ω', '図 3-1', 'рис. 3-1', "A\u{0301}-3", 'A-3'] as $locator) {
            $template = $this->make_citation('{{cite journal|pages=' . $locator . '}}');
            $template->tidy_parameter('pages');
            $this->assertSame($locator, $template->get('pages'));
        }
        $template = $this->make_citation('{{cite journal|pages=12-14}}');
        $template->tidy_parameter('pages');
        $this->assertSame('12–14', $template->get('pages'));
    }
}
