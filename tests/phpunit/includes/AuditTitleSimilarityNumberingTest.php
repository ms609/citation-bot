<?php
declare(strict_types=1);

/**
 * The three-edit tolerance of titles_are_similar() must not match different works:
 * titles that differ only in their numbering, and very short titles.
 */

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class AuditTitleSimilarityNumberingTest extends testBaseClass {

    public function testCrossrefRejectsDifferentShortChineseTitle(): void {
        $template = $this->make_citation('{{cite journal|title=肺癌诊疗指南|doi=10.5555/example}}');
        $record = new SimpleXMLElement('<query><doi>10.5555/example</doi><article_title>胃癌诊疗指南</article_title><year>2020</year><first_page>42</first_page></query>');
        $this->assertTrue(uopz_set_return('doi_works', true));
        $this->assertTrue(uopz_set_return('query_crossref', $record));
        $this->assertTrue(uopz_set_return('query_crossref_newapi', (object) []));
        try {
            expand_by_doi($template, true);
            $this->assertNull($template->get2('date'));
            $this->assertNull($template->get2('page'));
        } finally {
            $this->assertTrue(uopz_unset_return('query_crossref_newapi'));
            $this->assertTrue(uopz_unset_return('query_crossref'));
            $this->assertTrue(uopz_unset_return('doi_works'));
        }
    }

    public function testSimplifiedAndTraditionalChineseTitlesCanMatch(): void {
        if (!function_exists('transliterator_transliterate')) {
            $this->markTestSkipped('ICU transliteration is unavailable');
        }
        $this->assertTrue(titles_are_similar('中国历史研究', '中國歷史研究'));
        $this->assertTrue(titles_are_similar('中國歷史研究', '中国历史研究'));
    }

    #[DataProvider('differentWorksProvider')]
    public function testDifferentWorksAreNotSimilar(string $title1, string $title2): void {
        $this->assertFalse(titles_are_similar($title1, $title2));
        $this->assertFalse(titles_are_similar($title2, $title1));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function differentWorksProvider(): array {
        return [
            'roman part numbers' => ['Henry the Fourth, Part I', 'Henry the Fourth, Part II'],
            'roman numbers with an HTML space' => ['Part I', 'Part&nbsp;II'],
            'different years with an HTML space' => ['Annual Report 2019', 'Annual&nbsp;Report 2020'],
            'arabic part numbers' => ['Henry the Fourth, Part 1', 'Henry the Fourth, Part 2'],
            'different parts with a spelling variant' => ['Color Vision Part 1', 'Colour Vision Part 2'],
            'different Roman parts with a spelling variant' => ['Color Vision Part I', 'Colour Vision Part II'],
            'years' => ['Annual Report 2019', 'Annual Report 2020'],
            'chapter numbers' => ['Lecture 3', 'Lecture 12'],
            'lettered types' => ['Hepatitis C virus', 'Hepatitis D virus'],
            'world wars' => ['Britain in World War I', 'Britain in World War II'],
            'four letter titles' => ['Cats', 'Dogs'],
            'one letter apart, four letters' => ['Mars', 'Maps'],
            'a word that looks like a Roman numeral' => ['Mix', '1009'],
            'hepatitis alphabetic labels' => ['Hepatitis A virus', 'Hepatitis B virus'],
            'roman and non-roman hepatitis labels' => ['Hepatitis B virus', 'Hepatitis C virus'],
            'section alphabetic labels' => ['Section A Methods', 'Section B Methods'],
            'lettered part with spelling differences' => ['Colour Vision Part A Measurements', 'Color Vison Part B Measurements'],
            'appendix labels' => ['Appendix A Methods', 'Appendix B Methods'],
            'figure labels' => ['Figure A Methods', 'Figure B Methods'],
            'long label mismatch' => [str_repeat('Molecular pathways and mechanisms in biology ', 8) . 'Section A', str_repeat('Molecular pathways and mechanisms in biology ', 8) . 'Section B'],
            'long number mismatch' => [str_repeat('Molecular pathways and mechanisms in biology ', 8) . 'Part 1', str_repeat('Molecular pathways and mechanisms in biology ', 8) . 'Part 2'],
            'vitamin alphabetic labels' => ['Vitamin A Deficiency', 'Vitamin B Deficiency'],
            'lettered versus numbered section' => ['Section A Methods', 'Section 1 Methods'],
            'lettered versus roman section' => ['Section A Methods', 'Section II Methods'],
            'vitamin C versus roman II' => ['Vitamin C Deficiency', 'Vitamin II Deficiency'],
            'lettered versus numbered part' => ['Part A Methods', 'Part 1 Methods'],
            'vitamin C is a letter, not 100' => ['Vitamin C Deficiency', 'Vitamin 100 Deficiency'],
            'hepatitis C is a letter, not 100' => ['Hepatitis C virus', 'Hepatitis 100 virus'],
            'section C is a letter, not 100' => ['Section C Methods', 'Section 100 Methods'],
            'part L is a letter, not 50' => ['Part L Methods', 'Part 50 Methods'],
            'number mismatch with two spelling typos' => ['Color Vison Part 1 Measurements', 'Colour Vision Part 2 Measurements'],
            'chapter number lost during normalization' => ['Chapter 1 - Introduction to Chemistry', 'Chapter 2 - Introduction to Chemistry'],
            'short Chinese titles differing by one character' => ['肺癌诊疗指南', '胃癌诊疗指南'],
            'longer Japanese titles differing by one character' => ['日本歴史研究：近代社会における肺癌診療と地域医療', '日本歴史研究：近代社会における胃癌診療と地域医療'],
            'distinct traditional characters with a common simplified form' => ['髮型研究方法', '發型研究方法'],
            'Japanese spelled-out volume numbers' => ['日本史研究第一巻', '日本史研究第二巻'],
            'long Chinese volume labels' => [str_repeat('历史研究资料', 45) . '第一卷', str_repeat('历史研究资料', 45) . '第二卷'],
        ];
    }

    #[DataProvider('sameWorkProvider')]
    public function testSmallDifferencesAreStillSimilar(string $title1, string $title2): void {
        $this->assertTrue(titles_are_similar($title1, $title2));
        $this->assertTrue(titles_are_similar($title2, $title1));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function sameWorkProvider(): array {
        return [
            'arabic and roman for the same number' => ['Henry the Fourth, Part 1', 'Henry the Fourth, Part I'],
            'equivalent short part numbers' => ['Part IV', 'Part 4'],
            'equivalent single-character roman' => ['Part I Methods', 'Part 1 Methods'],
            'equivalent multi-character roman' => ['Section II Methods', 'Section 2 Methods'],
            'equivalent roman ten part' => ['Part X Methods', 'Part 10 Methods'],
            'equivalent numbers beyond the edit limit' => ['Volume VIII', 'Volume 8'],
            'equivalent formatted part numbers' => ['Part&nbsp;<i>IV</i>', 'Part 4'],
            'equivalent phases' => ['Phase II', 'Phase 2'],
            'equivalent grades' => ['Grade IV', 'Grade 4'],
            'equivalent stages' => ['Stage III', 'Stage 3'],
            'same part with a spelling variant' => ['Color Vision Part 1', 'Colour Vision Part 1'],
            'same lettered label with typos' => ['Colour Vision Part A Measurements', 'Color Vison Part A Measurements'],
            'long title same label and typo' => [str_repeat('Molecular pathways and mechanisms in biology ', 8) . 'Section A', str_repeat('Molecular pathways and mechanisms in biology ', 7) . 'Moleculer pathways and mechanisms in biology Section A'],
            'spelling variant' => ['Colour perception in birds', 'Color perception in birds'],
            'short spelling variant' => ['Color Vision', 'Colour Vision'],
            'short plural' => ['Analysis', 'Analyses'],
            'ordinary mix is not a numeral' => ['Mix and Match', 'Mix and Matches'],
            'plural' => ['Editorial comment', 'Editorial comments'],
            'ampersand' => ['Tom & Jerry', 'Tom and Jerry'],
            'leading article' => ['The Lancet', 'Lancet'],
            'punctuation only' => ['Mars', 'Mars.'],
            'one typo in a long title' => ['The effect of zinc on growth in rats', 'The effect of zink on growth in rats'],
            'number against no number' => ['Windows 10 guide', 'Windows guide'],
            'same numbers, different punctuation' => ['Covid-19 in children', 'Covid 19 in children'],
            'same Chinese title with spacing' => ['肺癌诊疗指南', '肺癌 诊疗 指南'],
            'same Japanese title with old kanji' => ['東京図書館の歴史', '東京圖書館の歴史'],
            'same Han-only Japanese title with old kanji' => ['東京図書館', '東京圖書館'],
        ];
    }

    public function testNumberingHelper(): void {
        $this->assertFalse(compare_title_numbering('part i', 'part ii'));
        $this->assertFalse(compare_title_numbering('the hobbit, part 1', 'hobbit, part 2'));
        $this->assertTrue(compare_title_numbering('part 1', 'part i'));
        $this->assertNull(compare_title_numbering('windows 10 guide', 'windows guide'));
        $this->assertNull(compare_title_numbering('cats', 'dogs'));
        $this->assertNull(compare_title_numbering('mix of colours', 'xi of colours'));
        $this->assertFalse(compare_title_lettered_labels('Hepatitis A virus', 'Hepatitis B virus'));
        $this->assertFalse(compare_title_lettered_labels('Section A Methods', 'Section B Methods'));
        $this->assertFalse(compare_title_lettered_labels('Section A Methods', 'Section 1 Methods'));
        $this->assertFalse(compare_title_lettered_labels('Section A Methods', 'Section II Methods'));
        $this->assertTrue(compare_title_lettered_labels('Section II Methods', 'Section 2 Methods'));
        $this->assertFalse(compare_title_lettered_labels('Vitamin C Deficiency', 'Vitamin 100 Deficiency'));
        $this->assertTrue(compare_title_lettered_labels('Part I Methods', 'Part 1 Methods'));
        $this->assertFalse(compare_title_numbering('Color Vison Part 1 Measurements', 'Colour Vision Part 2 Measurements'));
        $this->assertNull(compare_title_numbering('Vitamin C', 'Vitamin 100'));
        $this->assertNull(compare_title_numbering('Section C', 'Section 100'));
        $this->assertFalse(compare_title_lettered_labels('Colour Vision Part A Measurements', 'Color Vison Part B Measurements'));
        $this->assertTrue(compare_title_lettered_labels('Appendix A Methods', 'Appendix A Methods'));
        $this->assertNull(compare_title_lettered_labels('a picture of blue', 'a picture of green'));
        $this->assertSame(1990, roman_numeral_value('mcmxc'));
        $this->assertSame(14, roman_numeral_value('xiv'));
    }
}
