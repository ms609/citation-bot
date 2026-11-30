<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/testBaseClass.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class RfcIdentifiersIntegrationTest extends testBaseClass {
    public function testNestedWrongDoiQuarantinesEntireResponse(): void {
        $url = 'https://www.rfc-editor.org/rfc/rfc9110.html';
        $template = $this->make_citation('{{cite web|title=HTTP Semantics|url=' . $url . '}}');
        $before = $template->parsed_text();
        $item = ['title' => 'HTTP Semantics', 'itemType' => 'report', 'url' => $url,
            'identifiers' => ['doi' => '10.17487/RFC1950'], 'date' => '1996', 'publisher' => 'RFC Editor'];
        Zotero::process_zotero_response(json_encode([$item], JSON_THROW_ON_ERROR), $template, $url, 0,
            require_title_match: true, allow_non_profoundly_incomplete: true, skip_doi_expansion: true);
        $this->assertSame($before, $template->parsed_text());
    }

    /**
     * @param string $extra
     * @param string $requested
     * @param string $returned
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('citoidFallbackCases')]
    public function testRejectedResponseCannotReachGenericImporter(string $extra, string $requested, string $returned, array $overrides): void {
        $title = 'HTTP Semantics';
        $template = $this->make_citation('{{cite web|title=' . $title . '|url=' . $requested . $extra . '}}');
        $before = $template->parsed_text();
        $item = array_replace(['title' => $title, 'itemType' => 'report', 'url' => $returned, 'date' => '1996', 'publisher' => 'RFC Editor'], $overrides);
        Zotero::process_zotero_response(json_encode([$item], JSON_THROW_ON_ERROR), $template, $requested, 0,
            require_title_match: true, allow_non_profoundly_incomplete: true, skip_doi_expansion: true);
        $this->assertSame($before, $template->parsed_text());
    }

    /** @return array<string, array{string, string, string, array<string, mixed>}> */
    public static function citoidFallbackCases(): array {
        return [
            'foreign top-level DOI' => ['', 'https://www.rfc-editor.org/rfc/rfc9110.html', 'https://www.rfc-editor.org/rfc/rfc9110.html', ['DOI' => '10.1000/unrelated']],
            'conflicting top-level and nested DOI' => ['', 'https://www.rfc-editor.org/rfc/rfc9110.html', 'https://www.rfc-editor.org/rfc/rfc9110.html',
                ['DOI' => '10.17487/RFC9110', 'identifiers' => ['doi' => '10.17487/RFC1950']]],
            'wrong returned RFC' => ['', 'https://www.rfc-editor.org/rfc/rfc9110.html', 'https://www.rfc-editor.org/rfc/rfc1950.html', []],
            'returned RFC on unrelated request' => ['', 'https://example.org/paper', 'https://www.rfc-editor.org/rfc/rfc9110.html', []],
            'conflicting citation RFC alias' => ['|rfc=1950', 'https://www.rfc-editor.org/rfc/rfc9110.html', 'https://www.rfc-editor.org/rfc/rfc9110.html', []],
        ];
    }
}
