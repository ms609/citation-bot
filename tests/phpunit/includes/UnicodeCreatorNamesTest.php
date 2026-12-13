<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class UnicodeCreatorNamesTest extends testBaseClass {
    public function testNameSeparatorsAreHandledBeforeParsing(): void {
        foreach ([" ", "\u{00A0}", "\u{202F}", "\u{2009}"] as $space) {
            $name = 'García' . $space . 'M';
            $this->assertSame(['García M', 'García', 'M'], pubmed_split_author_name($name));
            $template = $this->make_citation('{{cite book|title=Test}}');
            apply_google_book_details($template, '<entry xmlns:dc="http://purl.org/dc/elements/1.1/"><title>Test</title><dc:creator>' . $name . '.</dc:creator></entry>');
            $this->assertSame('García', $template->get('last1'));
            $this->assertSame('M.', $template->get('first1'));
        }
        $this->assertSame('Smith, J.; García, M.', format_multiple_authors("Smith\u{00A0}J, García\u{202F}M"));
    }

    public function testInitialsRetainCombiningMarks(): void {
        $q = "Q\u{0307}";
        $this->assertSame($q . '.A.', format_initials($q . 'A'));
        $this->assertSame($q . '.', clean_up_first_names($q));
        $this->assertTrue(is_initials($q . 'AB'));
        $this->assertSame(['Smith ' . $q . 'A', 'Smith', $q . '. A'], pubmed_split_author_name('Smith ' . $q . 'A'));
        $template = $this->make_citation('{{cite journal|title=Test}}');
        $template->validate_and_add('author1', $q . ' Smith', '', '', true);
        $this->assertSame($q . '.', $template->get('first1'));
        $this->assertSame('Smith', $template->get('last1'));
    }

    public function testVancouverKeepsWholeInitialsAndFallsBackForAnEntireList(): void {
        $previous = Template::$name_list_style;
        Template::$name_list_style = VancStyle::NAME_LIST_STYLE_VANC;
        try {
            $template = $this->make_citation('{{cite journal|title=Test}}');
            $template->set('last1', 'Smith');
            $template->set('first1', "E\u{0301}mile\u{00A0}Q\u{0307}ara");
            $template->set('editor-last1', 'Jones');
            $template->set('editor-first1', 'Anna');
            $template->set('editor-last2', 'Sharma');
            $template->set('editor-first2', 'किरण');
            $rendered = $template->parsed_text();
            $this->assertSame("Smith ÉQ\u{0307}", $template->get('vauthors'));
            $this->assertNull($template->get2('veditors'));
            $this->assertSame('Anna', $template->get('editor-first1'));
            $this->assertSame('किरण', $template->get('editor-first2'));
            $this->assertSame($rendered, $template->parsed_text());
        } finally {
            Template::$name_list_style = $previous;
        }
    }
}
