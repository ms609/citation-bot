<?php
declare(strict_types=1);

/*
 * Tests for WikiThings.php
 */

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class WikiThingsTest extends testBaseClass {

    public function testCommentParseAndReturn(): void {
        new TestPage(); // Fill page name with test name for debugging
        $comment = new Comment();
        $comment->parse_text('<!-- This is a comment -->');
        $this->assertSame('<!-- This is a comment -->', $comment->parsed_text());
    }

    public function testNowikiParseAndReturn(): void {
        $nowiki = new Nowiki();
        $nowiki->parse_text('<nowiki>some [[markup]]</nowiki>');
        $this->assertSame('<nowiki>some [[markup]]</nowiki>', $nowiki->parsed_text());
    }

    public function testChemistryParseAndReturn(): void {
        $chem = new Chemistry();
        $chem->parse_text('<chem>H2O</chem>');
        $this->assertSame('<chem>H2O</chem>', $chem->parsed_text());
    }

    public function testMathematicsParseAndReturn(): void {
        $math = new Mathematics();
        $math->parse_text('<math>E = mc^2</math>');
        $this->assertSame('<math>E = mc^2</math>', $math->parsed_text());
    }

    public function testMusicscoresParseAndReturn(): void {
        $music = new Musicscores();
        $music->parse_text('<score>notes here</score>');
        $this->assertSame('<score>notes here</score>', $music->parsed_text());
    }

    public function testPreformatedParseAndReturn(): void {
        $pre = new Preformated();
        $pre->parse_text('<pre>preformatted text</pre>');
        $this->assertSame('<pre>preformatted text</pre>', $pre->parsed_text());
    }

    public function testSingleBracketParseAndReturn(): void {
        $bracket = new SingleBracket();
        $bracket->parse_text('{single}');
        $this->assertSame('{single}', $bracket->parsed_text());
    }

    public function testTripleBracketParseAndReturn(): void {
        $bracket = new TripleBracket();
        $bracket->parse_text('{{{triple}}}');
        $this->assertSame('{{{triple}}}', $bracket->parsed_text());
    }

    public function testCommentPlaceholderContainsKey(): void {
        $this->assertStringContainsString('CITATION_BOT_PLACEHOLDER_COMMENT', Comment::PLACEHOLDER_TEXT);
    }

    public function testNowikiPlaceholderContainsKey(): void {
        $this->assertStringContainsString('CITATION_BOT_PLACEHOLDER_NOWIKI', Nowiki::PLACEHOLDER_TEXT);
    }

    public function testChemistryPlaceholderContainsKey(): void {
        $this->assertStringContainsString('CITATION_BOT_PLACEHOLDER_CHEMISTRY', Chemistry::PLACEHOLDER_TEXT);
    }

    public function testMathematicsPlaceholderContainsKey(): void {
        $this->assertStringContainsString('CITATION_BOT_PLACEHOLDER_MATHEMATICS', Mathematics::PLACEHOLDER_TEXT);
    }

    public function testMusicscoresPlaceholderContainsKey(): void {
        $this->assertStringContainsString('CITATION_BOT_PLACEHOLDER_MUSIC', Musicscores::PLACEHOLDER_TEXT);
    }

    public function testPreformatedPlaceholderContainsKey(): void {
        $this->assertStringContainsString('CITATION_BOT_PLACEHOLDER_PREFORMAT', Preformated::PLACEHOLDER_TEXT);
    }

    public function testSingleBracketPlaceholderContainsKey(): void {
        $this->assertStringContainsString('CITATION_BOT_PLACEHOLDER_SINGLE_BRACKET', SingleBracket::PLACEHOLDER_TEXT);
    }

    public function testTripleBracketPlaceholderContainsKey(): void {
        $this->assertStringContainsString('CITATION_BOT_PLACEHOLDER_TRIPLE_BRACKET', TripleBracket::PLACEHOLDER_TEXT);
    }

    public function testCommentRegexpMatchesSimple(): void {
        $text = '<!-- simple comment -->';
        $this->assertMatchesRegularExpression(Comment::REGEXP[0], $text);
    }

    public function testCommentRegexpMatchesMultiline(): void {
        $text = "<!-- multi\nline\ncomment -->";
        $this->assertMatchesRegularExpression(Comment::REGEXP[1], $text);
    }

    public function testNowikiRegexpMatchesBasic(): void {
        $text = '<nowiki>test content</nowiki>';
        $this->assertMatchesRegularExpression(Nowiki::REGEXP[0], $text);
    }

    public function testNowikiRegexpMatchesMultiline(): void {
        $text = "<nowiki>multi\nline</nowiki>";
        $this->assertMatchesRegularExpression(Nowiki::REGEXP[0], $text);
    }

    public function testChemistryRegexpMatches(): void {
        $text = '<chem>CO2 + H2O</chem>';
        $this->assertMatchesRegularExpression(Chemistry::REGEXP[0], $text);
    }

    public function testMathematicsRegexpMatchesPlain(): void {
        $text = '<math>x^2 + y^2 = z^2</math>';
        $this->assertMatchesRegularExpression(Mathematics::REGEXP[0], $text);
    }

    public function testMathematicsRegexpMatchesInlineDisplay(): void {
        $text = '<math display="inline">x^2</math>';
        $this->assertMatchesRegularExpression(Mathematics::REGEXP[0], $text);
    }

    public function testMathematicsRegexpMatchesChem(): void {
        $text = '<math chem>H_2O</math>';
        $this->assertMatchesRegularExpression(Mathematics::REGEXP[0], $text);
    }

    public function testMusicscoresRegexpMatches(): void {
        $text = '<score>some music</score>';
        $this->assertMatchesRegularExpression(Musicscores::REGEXP[0], $text);
    }

    public function testPreformatedRegexpMatches(): void {
        $text = '<pre>formatted code</pre>';
        $this->assertMatchesRegularExpression(Preformated::REGEXP[0], $text);
    }

    public function testSingleBracketRegexpMatchesSingle(): void {
        $text = '{test content}';
        $this->assertMatchesRegularExpression(SingleBracket::REGEXP[0], $text);
    }

    public function testSingleBracketRegexpDoesNotMatchDouble(): void {
        $text = '{{double brackets}}';
        $this->assertDoesNotMatchRegularExpression(SingleBracket::REGEXP[0], $text);
    }

    public function testTripleBracketRegexpMatches(): void {
        $text = '{{{parameter}}}';
        $this->assertMatchesRegularExpression(TripleBracket::REGEXP[0], $text);
    }

    public function testTreatIdenticalSeparatelyIsFalseForAll(): void {
        $this->assertFalse(Comment::TREAT_IDENTICAL_SEPARATELY);
        $this->assertFalse(Nowiki::TREAT_IDENTICAL_SEPARATELY);
        $this->assertFalse(Chemistry::TREAT_IDENTICAL_SEPARATELY);
        $this->assertFalse(Mathematics::TREAT_IDENTICAL_SEPARATELY);
        $this->assertFalse(Musicscores::TREAT_IDENTICAL_SEPARATELY);
        $this->assertFalse(Preformated::TREAT_IDENTICAL_SEPARATELY);
        $this->assertFalse(SingleBracket::TREAT_IDENTICAL_SEPARATELY);
        $this->assertFalse(TripleBracket::TREAT_IDENTICAL_SEPARATELY);
    }

    public function testExtractIdenticalCommentsSharesPlaceholder(): void {
        $page = new Page();
        $page->parse_text('<!-- same --> + <!-- other <tag> --> + <!-- same --> + <!-- other <tag> -->');
        $comments = $page->extract_object(Comment::class);

        $this->assertCount(2, $comments);
        $first = sprintf(Comment::PLACEHOLDER_TEXT, 0);
        $second = sprintf(Comment::PLACEHOLDER_TEXT, 1);
        $this->assertSame($first . ' + ' . $second . ' + ' . $first . ' + ' . $second, $page->parsed_text());
    }

    public function testExtractIdenticalTemplatesSharesPlaceholder(): void {
        $page = new Page();
        $page->parse_text('{{example}} + {{another}} + {{example}}');
        $templates = $page->extract_object(Template::class);

        $this->assertCount(2, $templates);
        $first = sprintf(Template::PLACEHOLDER_TEXT, 0);
        $second = sprintf(Template::PLACEHOLDER_TEXT, 1);
        $this->assertSame($first . ' + ' . $second . ' + ' . $first, $page->parsed_text());
    }

    public function testCommentOverwrite(): void {
        $comment = new Comment();
        $comment->parse_text('<!-- first -->');
        $comment->parse_text('<!-- second -->');
        $this->assertSame('<!-- second -->', $comment->parsed_text());
    }

    public function testParseTextEmptyString(): void {
        $comment = new Comment();
        $comment->parse_text('');
        $this->assertSame('', $comment->parsed_text());
    }

    public function testSyntaxHighlightParseAndReturn(): void {
        $sh = new SyntaxHighlight();
        $sh->parse_text('<syntaxhighlight lang="wikitext">{{doi|10.1080/xxx}}</syntaxhighlight>');
        $this->assertSame('<syntaxhighlight lang="wikitext">{{doi|10.1080/xxx}}</syntaxhighlight>', $sh->parsed_text());
    }

    public function testSyntaxHighlightPlaceholderContainsKey(): void {
        $this->assertStringContainsString('CITATION_BOT_PLACEHOLDER_SYNTAXHIGHLIGHT', SyntaxHighlight::PLACEHOLDER_TEXT);
    }

    public function testSyntaxHighlightRegexpMatchesBasic(): void {
        $text = '<syntaxhighlight>code example</syntaxhighlight>';
        $this->assertMatchesRegularExpression(SyntaxHighlight::REGEXP[0], $text);
    }

    public function testSyntaxHighlightRegexpMatchesWithAttrs(): void {
        $text = '<syntaxhighlight lang="wikitext" inline="1">{{doi|10.1080/xxx}}</syntaxhighlight>';
        $this->assertMatchesRegularExpression(SyntaxHighlight::REGEXP[0], $text);
    }

    public function testSyntaxHighlightBlocksTemplateExtraction(): void {
        $text = 'before <syntaxhighlight lang="wikitext">{{doi|10.1080/xxx}}</syntaxhighlight> after';
        $page = new Page();
        $page->parse_text($text);
        // Extract SyntaxHighlights — this replaces them with placeholders
        $syntaxhighlights = $page->extract_object('SyntaxHighlight');
        $this->assertCount(1, $syntaxhighlights);
        // After extracting SyntaxHighlights, the text should no longer contain the raw tag
        $ref = new ReflectionClass($page);
        $textProp = $ref->getProperty('text');
        $protectedText = $textProp->getValue($page);
        $this->assertStringNotContainsString('<syntaxhighlight', $protectedText);
        // Extract Templates — the {{doi|...}} inside syntaxhighlight should NOT be extracted
        Template::$all_templates = [];
        $templates = $page->extract_object('Template');
        $this->assertCount(0, $templates, 'No templates should be extracted from inside syntaxhighlight blocks');
        Template::$all_templates = [];
    }

    public function testNowikiRegexpIsCaseInsensitiveAndAcceptsAttributes(): void {
        $text = '<NOWIKI class="example">{{cite web|url=https://example.test}}</NOWIKI>';
        $this->assertSame(1, preg_match(Nowiki::REGEXP[0], $text));
    }

    public function testNowikiRegexpProtectsUnclosedRegionThroughEndOfInput(): void {
        $text = '<nowiki>{{cite web|url=https://example.test}}';
        $this->assertSame(1, preg_match(Nowiki::REGEXP[0], $text));
    }

    public function testNowikiRegexpAcceptsSelfClosingTag(): void {
        // @phan-suppress-next-line PhanParamSuspiciousOrder
        $this->assertSame(1, preg_match(Nowiki::REGEXP[0], '<nowiki />'));
    }

    public function testPageLeavesCitationInsideNowikiUntouched(): void {
        $text = '<NOWIKI class="example">{{cite web|url=https://example.test}}</NOWIKI>';
        $page = $this->process_page($text);
        $this->assertSame($text, $page->parsed_text());
    }

    public function testMathematicsRegexpAcceptsCombinedAttributes(): void {
        $text = '<MATH display="block" chem class="example">H_2O</MATH>';
        $this->assertSame(1, preg_match(Mathematics::REGEXP[0], $text));
    }

    public function testPreformattedRegexpAcceptsAttributesAndMixedCase(): void {
        $text = '<PRE class="code">{{cite journal|doi=10.1000/example}}</PRE>';
        $this->assertSame(1, preg_match(Preformated::REGEXP[0], $text));
    }
}
