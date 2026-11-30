<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . "/testBaseClass.php";

use PHPUnit\Framework\Attributes\DataProvider;

final class PmlrVolumeIntegrationTest extends testBaseClass {
    public function testNoncanonicalUrlCannotBypassVolumeGuard(): void {
        $url = 'https://proceedings.mlr.press/v80/chen18a.html?x=1';
        $title = 'GradNorm: Gradient Normalization for Adaptive Loss Balancing in Deep Multitask Networks';
        $template = $this->make_citation('{{cite journal|title=' . $title . '|journal=Proceedings of Machine Learning Research|url=' . $url . '}}');
        $item = ['title' => $title, 'itemType' => 'conferencePaper', 'url' => $url,
            'publicationTitle' => 'Proceedings of Machine Learning Research', 'volume' => '81'];
        Zotero::process_zotero_response(json_encode([$item], JSON_THROW_ON_ERROR), $template, $url, 0,
            require_title_match: true, allow_non_profoundly_incomplete: true, skip_doi_expansion: true);
        $this->assertTrue($template->blank('volume'));
        $this->assertSame($url, $template->get('url'));
    }

    public function testReturnedOfficialUrlCannotBypassVolumeGuard(): void {
        $url = 'https://example.org/paper';
        $official = 'https://proceedings.mlr.press/v80/chen18a.html';
        $title = 'GradNorm: Gradient Normalization for Adaptive Loss Balancing in Deep Multitask Networks';
        $template = $this->make_citation('{{cite journal|title=' . $title . '|journal=Proceedings of Machine Learning Research|url=' . $url . '}}');
        $item = ['title' => $title, 'itemType' => 'conferencePaper', 'url' => $official,
            'publicationTitle' => 'Proceedings of Machine Learning Research', 'volume' => '81'];
        Zotero::process_zotero_response(json_encode([$item], JSON_THROW_ON_ERROR), $template, $url, 0,
            require_title_match: true, allow_non_profoundly_incomplete: true, skip_doi_expansion: true);
        $this->assertTrue($template->blank('volume'));
    }

    public function testOtherCitationUrlCannotBypassVolumeGuard(): void {
        $url = 'https://example.org/paper';
        $official = 'https://proceedings.mlr.press/v80/chen18a.html';
        $title = 'GradNorm: Gradient Normalization for Adaptive Loss Balancing in Deep Multitask Networks';
        $template = $this->make_citation('{{cite journal|title=' . $title . '|journal=Proceedings of Machine Learning Research|url=' . $url .
            '|chapter-url=' . $official . '}}');
        $item = ['title' => $title, 'itemType' => 'conferencePaper', 'url' => $url,
            'publicationTitle' => 'Proceedings of Machine Learning Research', 'volume' => '81'];
        Zotero::process_zotero_response(json_encode([$item], JSON_THROW_ON_ERROR), $template, $url, 0,
            require_title_match: true, allow_non_profoundly_incomplete: true, skip_doi_expansion: true);
        $this->assertTrue($template->blank('volume'));
    }

    public function testWrongNestedDoiQuarantinesAllMetadata(): void {
        $url = 'https://proceedings.mlr.press/v80/chen18a.html';
        $title = 'GradNorm: Gradient Normalization for Adaptive Loss Balancing in Deep Multitask Networks';
        $template = $this->make_citation('{{cite journal|title=' . $title . '|journal=PMLR|url=' . $url . '}}');
        $before = $template->parsed_text();
        $item = ['title' => $title, 'itemType' => 'conferencePaper', 'url' => $url,
            'publicationTitle' => 'Proceedings of Machine Learning Research', 'volume' => '80',
            'identifiers' => ['doi' => '10.1000/unrelated'], 'date' => '1990', 'pages' => '1-2'];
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
        $title = 'GradNorm: Gradient Normalization for Adaptive Loss Balancing in Deep Multitask Networks';
        $template = $this->make_citation('{{cite journal|title=' . $title . '|journal=PMLR|url=' . $requested . $extra . '}}');
        $before = $template->parsed_text();
        $item = array_replace(['title' => $title, 'itemType' => 'conferencePaper', 'url' => $returned,
            'series' => 'PMLR', 'publicationTitle' => 'Proceedings of Machine Learning Research', 'volume' => '80', 'date' => '2018', 'pages' => '794-803'], $overrides);
        Zotero::process_zotero_response(json_encode([$item], JSON_THROW_ON_ERROR), $template, $requested, 0,
            require_title_match: true, allow_non_profoundly_incomplete: true, skip_doi_expansion: true);
        $this->assertSame($before, $template->parsed_text());
    }

    /** @return array<string, array{string, string, string, array<string, mixed>}> */
    public static function citoidFallbackCases(): array {
        return [
            'conflicting top-level DOI' => ['', 'https://proceedings.mlr.press/v80/chen18a.html', 'https://proceedings.mlr.press/v80/chen18a.html', ['DOI' => '10.1000/unrelated']],
            'wrong volume' => ['', 'https://proceedings.mlr.press/v80/chen18a.html', 'https://proceedings.mlr.press/v80/chen18a.html', ['volume' => '81']],
            'wrong returned URL' => ['', 'https://proceedings.mlr.press/v80/chen18a.html', 'https://proceedings.mlr.press/v81/chen18a.html', []],
            'noncanonical paper PDF' => ['', 'https://proceedings.mlr.press/v80/chen18a/chen18a.pdf', 'https://proceedings.mlr.press/v80/chen18a/chen18a.pdf', []],
            'conflicting citation volume' => ['|volume=81', 'https://proceedings.mlr.press/v80/chen18a.html', 'https://proceedings.mlr.press/v80/chen18a.html', []],
        ];
    }
}
