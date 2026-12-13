<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class UnnamedParameterBoundaryTest extends testBaseClass {
    public function testParameterPrefixIsNotADelimiter(): void {
        foreach (['authorité', 'pageant', 'page-turner', 'titleist', 'pagesize', 'title中文'] as $word) {
            $text = '{{cite book|' . $word . '}}';
            $this->assertSame($text, $this->prepare_citation($text)->parsed_text());
        }
    }

    public function testFullwidthAndSpacedDelimiters(): void {
        foreach (['title：École', 'title＝École', 'title : École', 'title École', "title\u{202F}: École"] as $arg) {
            $template = $this->prepare_citation('{{cite book|' . $arg . '}}');
            $this->assertSame('École', $template->get('title'));
            $this->assertSame(1, mb_substr_count($template->parsed_text(), '|'));
        }
        $this->assertSame('42', $this->prepare_citation('{{cite book|pages：42}}')->get('page'));
    }

    public function testOnlyHandledValuesAreRemoved(): void {
        foreach (['title：École', 'title École', 'title: École', 'title＋École', 'title: A much longer alternative book title'] as $arg) {
            $text = '{{cite book|title=Original|' . $arg . '}}';
            $this->assertSame($text, $this->prepare_citation($text)->parsed_text());
        }
        $this->assertSame('{{cite book|title=Original}}', $this->prepare_citation('{{cite book|title=Original|title Original}}')->parsed_text());
        $text = '{{cite book|pmid: not-a-number}}';
        $this->assertSame($text, $this->prepare_citation($text)->parsed_text());
    }
}
