<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class PageTemplateMagicTest extends testBaseClass {
    #[DataProvider('templateMagicCases')]
    public function testTemplateMagicHeuristic(string $title, ?int $namespace, string $text, bool $reject): void {
        $this->assertSame($reject, page_has_substantial_template_magic($title, $text, $namespace));
    }

    /** @return array<string, array{string, int|null, string, bool}> */
    public static function templateMagicCases(): array {
        $magic = '{{#if:{{{author|}}}|{{cite book|author={{{author}}}|title={{{title}}}}}}}';
        return [
            'parameterized citation' => ['Template:Example', 10, $magic, true],
            'three arguments' => ['Template:Example', 10, '{{{1}}} {{{2|}}} {{{3|}}}', true],
            'three parser functions' => ['Template:Example', 10, '{{#if:x|a|b}}{{#switch:x|x=y}}{{#invoke:Example|main}}', true],
            'mixed syntax' => ['Template:Example', 10, '{{#IF:{{{1|}}}|{{PAGENAME}}}}', true],
            'localized template namespace' => ['Vorlage:Beispiel', 10, $magic, true],
            'namespace fallback' => ['Template:Example', null, $magic, true],
            'case insensitive fallback' => ['template:Example', null, $magic, true],
            'main namespace' => ['Example', 0, $magic, false],
            'namespace metadata takes precedence' => ['Template:Example', 0, $magic, false],
            'template talk' => ['Template talk:Example', 11, $magic, false],
            'template talk fallback' => ['Template talk:Example', null, $magic, false],
            'user sandbox' => ['User:Example/Template:Example', 2, $magic, false],
            'title contains template' => ['A Template: Example', null, $magic, false],
            'static citation' => ['Template:Example', 10, '{{cite book|title=Book|pages=1-2}}', false],
            'ordinary nested templates' => ['Template:Example', 10, '{{navbox|list1={{hlist|{{cite web|title=Site}}|{{small|Example}}}}}}', false],
            'two constructs below threshold' => ['Template:Example', 10, '{{#if:{{{1|}}}|Yes}}', false],
            'one argument not counted twice' => ['Template:Example', 10, '{{{1|}}}', false],
            'one transclusion tag pair' => ['Template:Example', 10, '<includeonly>Text</includeonly>', false],
            'transclusion and arguments' => ['Template:Example', 10, '<onlyinclude>{{{1}}}{{{2}}}</onlyinclude>', true],
            'substitution and magic variables' => ['Template:Example', 10, '{{safesubst:Example}}{{FULLPAGENAME}}{{CURRENTYEAR}}', true],
            'magic word prefix is ordinary template' => ['Template:Example', 10, '{{PAGENAME example}}{{CURRENTYEAR example}}{{NAMESPACE example}}', false],
            'escaped pipes' => ['Template:Example', 10, '{{!}}{{!}}{{!}}{{=}}', false],
            'noinclude documentation' => ['Template:Example', 10, '<noinclude>{{documentation}}</noinclude>', false],
            'comment examples' => ['Template:Example', 10, '<!--' . $magic . '-->{{cite book|title=Book}}', false],
            'comment splitting active syntax' => ['Template:Example', 10, '{{<!-- note -->#if:{{{1|}}}|{{PAGENAME}}}}', true],
            'nowiki examples' => ['Template:Example/doc', 10, '<nowiki>' . $magic . '</nowiki>', false],
            'preformatted examples' => ['Template:Example/doc', 10, '<pre>' . $magic . '</pre>', false],
            'syntaxhighlight examples' => ['Template:Example/doc', 10, '<syntaxhighlight lang="wikitext">' . $magic . '</syntaxhighlight>', false],
            'source examples' => ['Template:Example/doc', 10, '<source lang="text">' . $magic . '</source>', false],
            'math examples' => ['Template:Example', 10, '<math>' . $magic . '</math>', false],
            'active syntax after literal' => ['Template:Example', 10, '<nowiki>' . $magic . '</nowiki>' . $magic, true],
            'unterminated nowiki' => ['Template:Example', 10, '<nowiki>' . $magic, false],
        ];
    }

    #[DataProvider('pageReadCases')]
    public function testPageReadRejectsOnlyComplexTemplates(string $title, int $namespace, string $text, bool $accept): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub MediaWiki');
        }

        $details = (object) ['query' => (object) ['pages' => [
            (object) ['title' => $title, 'ns' => $namespace, 'touched' => '2026-10-25T12:00:00Z', 'lastrevid' => 2],
        ]]];
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return(WikipediaBot::class, 'read_details', $details);
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return(WikipediaBot::class, 'get_a_page', $text);
        try {
            $page = new Page();
            $this->assertSame($accept, $page->get_text_from($title));
            $this->assertSame($text, $page->parsed_text());
        } finally {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return(WikipediaBot::class, 'get_a_page');
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return(WikipediaBot::class, 'read_details');
        }
    }

    /** @return array<string, array{string, int, string, bool}> */
    public static function pageReadCases(): array {
        $magic = '{{#if:{{{author|}}}|{{cite book|author={{{author}}}|title={{{title}}}}}}}';
        return [
            'complex template' => ['Template:Example', 10, $magic, false],
            'localized complex template' => ['Vorlage:Beispiel', 10, $magic, false],
            'article with same syntax' => ['Example', 0, $magic, true],
            'static template' => ['Template:Example', 10, '{{cite book|title=Book|pages=1-2}}', true],
            'complex template documentation examples' => ['Template:Example/doc', 10, '<nowiki>' . $magic . '</nowiki>', true],
        ];
    }
}
