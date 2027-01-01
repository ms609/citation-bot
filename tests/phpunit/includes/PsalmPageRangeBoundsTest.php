<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class PsalmPageRangeBoundsTest extends testBaseClass {
    public function testOversizedRangeStartsRemainLiteral(): void {
        $start = (string) PHP_INT_MAX . '0';
        $template = $this->make_citation('{{cite journal|title=Example article}}');
        $this->assertTrue($template->add_if_new('pages', $start . '–9'));
        $this->assertSame($start . '–9', $template->get('pages'));
    }

    public function testAbbreviatedEndCannotOverflowInteger(): void {
        $start = (string) PHP_INT_MAX;
        $template = $this->make_citation('{{cite journal|title=Example article}}');
        $this->assertTrue($template->add_if_new('pages', $start . '–9'));
        $this->assertSame($start . '–9', $template->get('pages'));
    }

    public function testUnrepresentableRangeDoesNotReplaceSpecificPage(): void {
        $template = $this->make_citation('{{cite journal|title=Example article|page=123}}');
        $this->assertFalse($template->add_if_new('pages', '12–' . (string) PHP_INT_MAX . '0'));
        $this->assertSame('123', $template->get('page'));
    }

    public function testRepresentableAbbreviationStillExpands(): void {
        $template = $this->make_citation('{{cite journal|title=Example article}}');
        $this->assertTrue($template->add_if_new('pages', '1298-305'));
        $this->assertSame('1298–1305', $template->get('pages'));
    }
}
