<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class UnicodeParameterAliasesTest extends testBaseClass {
    public function testBothParameterProcessingPathsAgreeOnCanonicalSpellings(): void {
        foreach ([
            ["e\u{0301}diteur", 'publisher', 'Gallimard'],
            ["publicacio\u{0301}n", 'journal', 'Nature'],
            ["pa\u{0300}gines", 'pages', '10–20'],
            ["ho\u{0323}", 'last', 'Nguyễn'],
            ["an\u{0303}o", 'date', '2021'],
            ["ti\u{0301}tulo", 'title', 'Café'],
        ] as [$name, $target, $value]) {
            $text = '{{cite journal|' . $name . '=' . $value . '}}';
            $minor = $this->make_citation($text);
            $minor->correct_param_mistakes();
            $this->assertSame($value, $minor->get($target));
            $prepared = $this->prepare_citation($text);
            $this->assertSame($value, $prepared->get($target));
            $this->assertSame(1, mb_substr_count($prepared->parsed_text(), '|'));
        }
    }

    public function testAliasCannotReplaceAnExistingPublisher(): void {
        $template = $this->make_citation("{{cite journal|e\u{0301}diteur=Other|publisher=Original}}");
        $template->correct_param_mistakes();
        $template->prepare();
        $this->assertSame('Original', $template->get('publisher'));
        $this->assertSame(1, mb_substr_count($template->parsed_text(), '|publisher='));
        $this->assertStringContainsString('=Other', $template->parsed_text());
        $this->assertFalse($template->has('editor'));
    }

    public function testEquivalentAliasesAndUnknownKeys(): void {
        $template = $this->prepare_citation("{{cite journal|éditeur=Same|e\u{0301}diteur=Same|tiтle=Other}}");
        $this->assertSame(1, mb_substr_count($template->parsed_text(), '=Same'));
        $this->assertSame('Same', $template->get('publisher'));
        $this->assertSame('Other', $template->get('tiтle')); // Cyrillic small te.
        $this->assertFalse($template->has('title'));
    }
}
