<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class UnicodeInteriorPageTest extends testBaseClass {
    public function testIncomingRangePreservesSpecificLocator(): void {
        foreach ([
            ['page', 'А5', 'А1–А10'],
            ['pages', 'Ω5', 'Ω1-Ω10'],
            ['page', 'É5', '1–10'],
            ['p', "E\u{0301}5", "E\u{0301}1–E\u{0301}10"],
            ['pp', '図5', '図1–図10'],
            ['at', '図 5', '1–10'],
            ['page', '5β', '1β–10β'],
            ['page', '5', 'А1–А10'],
        ] as [$field, $old, $incoming]) {
            $template = $this->make_citation('{{cite journal|year=2001|' . $field . '=' . $old . '}}');
            $before = $template->parsed_text();
            $this->assertFalse($template->add_if_new('pages', $incoming), $old);
            $this->assertSame($before, $template->parsed_text());
        }
    }

    public function testRangeCanStillFillAnEmptyLocatorOrExtendAnAsciiStartingPage(): void {
        $empty = $this->make_citation('{{cite journal|year=2001}}');
        $this->assertTrue($empty->add_if_new('pages', 'А1–А10'));
        $this->assertSame('А1–А10', $empty->get('pages'));
        $start = $this->make_citation('{{cite journal|year=2001|page=123}}');
        $this->assertTrue($start->add_if_new('pages', '123-129'));
        $this->assertSame('123–129', $start->get('pages'));
    }
}
