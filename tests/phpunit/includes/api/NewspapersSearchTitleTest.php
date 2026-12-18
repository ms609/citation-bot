<?php

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/testBaseClass.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class NewspapersSearchTitleTest extends testBaseClass {
    private const string BAD_TITLE = 'Historical Newspapers from 1700s-2000s';
    private const string SEARCH_URL = 'https://www.newspapers.com/search/results/?date=1990-03&iid=2270&keyword=Dappledown+Farm';
    private const string RETURNED_URL = 'https://www.newspapers.com/results/';

    #[DataProvider('badTitleCases')]
    public function testSearchBannerIsNotImported(string $url, string $title): void {
        $template = $this->make_citation('{{cite web|url=' . $url . '}}');
        $before = $template->parsed_text();
        $this->assertFalse($template->add_if_new('title', $title, verified_title: true));
        $this->assertSame($before, $template->parsed_text());
    }

    /** @return array<string, array{string, string}> */
    public static function badTitleCases(): array {
        return [
            'reported March 1990' => [self::SEARCH_URL, self::BAD_TITLE],
            'reported December 1992' => ['https://www.newspapers.com/search/results/?date=1992-12&iid=2270&keyword=Dappledown+Farm', self::BAD_TITLE],
            'reported 1993' => ['https://www.newspapers.com/search/results/?date=1993&iid=2270&keyword=Dappledown+Farm', self::BAD_TITLE],
            'search endpoint' => ['https://newspapers.com/search?query=Dappledown', '  HISTORICAL NEWSPAPERS FROM 1700S - 2000S  '],
            'canonical response URL' => [self::RETURNED_URL, 'Historical Newspapers from 1700s–2000s'],
            'encoded dash and space' => ['https://newspapers.com/search/results', 'Historical&nbsp;Newspapers from 1700s&mdash;2000s'],
            'double encoded dash and formatting' => [self::SEARCH_URL, '&lt;b&gt;Historical Newspapers&lt;/b&gt; from 1700s&amp;ndash;2000s'],
            'title punctuation' => [self::RETURNED_URL, self::BAD_TITLE . '.'],
            'explicit default port' => ['https://WWW.NEWSPAPERS.COM.:443/search/', self::BAD_TITLE],
        ];
    }

    public function testCitoidSearchBannerDoesNotModifyCitation(): void {
        foreach ([false, true] as $title_only) {
            $template = $this->make_citation('{{cite web|url=' . self::SEARCH_URL . '}}');
            $before = $template->parsed_text();
            $response = json_encode([[
                'itemType' => 'webpage', 'title' => self::BAD_TITLE, 'websiteTitle' => 'Newspapers.com',
                'url' => self::RETURNED_URL, 'publisher' => 'Newspapers.com', 'date' => '2026-12-18',
            ]], JSON_THROW_ON_ERROR);
            Zotero::process_zotero_response($response, $template, self::SEARCH_URL, 0,
                skip_doi_expansion: true, title_only: $title_only);
            $this->assertSame($before, $template->parsed_text());
        }
    }

    public function testCitoidSearchBannerFromReturnedUrlDoesNotModifyCitation(): void {
        $url = 'https://example.org/redirect';
        $template = $this->make_citation('{{cite web|url=' . $url . '}}');
        $before = $template->parsed_text();
        $response = json_encode([[
            'itemType' => 'webpage', 'title' => self::BAD_TITLE, 'url' => self::RETURNED_URL,
        ]], JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($response, $template, $url, 0, skip_doi_expansion: true);
        $this->assertSame($before, $template->parsed_text());
    }

    #[DataProvider('validTitleCases')]
    public function testLegitimateTitlesAreNotBlocked(string $url, string $title): void {
        $template = $this->make_citation('{{cite web|url=' . $url . '}}');
        $this->assertTrue($template->add_if_new('title', $title));
        $this->assertFalse($template->blank('title'));
        $this->assertSame($url, $template->get('url'));
    }

    /** @return array<string, array{string, string}> */
    public static function validTitleCases(): array {
        return [
            'individual clipping' => ['https://www.newspapers.com/clipping/1234/', 'Television listings'],
            'individual image' => ['https://www.newspapers.com/image/1234/', 'Sunday television programmes'],
            'different host' => ['https://example.org/search/results/', self::BAD_TITLE],
            'lookalike host' => ['https://newspapers.com.example.org/search/results/', self::BAD_TITLE],
            'lookalike path' => ['https://www.newspapers.com/searching/', self::BAD_TITLE],
            'specific search title' => [self::SEARCH_URL, 'Search results for Dappledown Farm'],
        ];
    }

    public function testCitoidRejectsSearchBannerInBookTitleBeforeChangingType(): void {
        $template = $this->make_citation('{{cite web|url=' . self::SEARCH_URL . '}}');
        $before = $template->parsed_text();
        $response = json_encode([[
            'itemType' => 'bookSection', 'title' => 'Television listings', 'bookTitle' => self::BAD_TITLE,
            'publisher' => 'Newspapers.com', 'url' => self::RETURNED_URL,
        ]], JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($response, $template, self::SEARCH_URL, 0, skip_doi_expansion: true);
        $this->assertSame($before, $template->parsed_text());
    }

    public function testCitoidKeepsAnEditorsExistingSearchTitle(): void {
        $template = $this->make_citation('{{cite web|url=' . self::SEARCH_URL . '|title=Television listings}}');
        $before = $template->parsed_text();
        $response = json_encode([[
            'itemType' => 'webpage', 'title' => self::BAD_TITLE, 'url' => self::RETURNED_URL,
            'publisher' => 'Newspapers.com', 'date' => '2026-12-18',
        ]], JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($response, $template, self::SEARCH_URL, 0,
            allow_non_profoundly_incomplete: true, skip_doi_expansion: true);
        $this->assertSame($before, $template->parsed_text());
    }

    public function testCitoidClippingStillImportsTitle(): void {
        $url = 'https://www.newspapers.com/clipping/1234/';
        $template = $this->make_citation('{{cite web|url=' . $url . '}}');
        $response = json_encode([[
            'itemType' => 'webpage', 'title' => 'Television listings', 'url' => $url,
        ]], JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($response, $template, $url, 0, skip_doi_expansion: true);
        $this->assertSame('Television listings', $template->get('title'));
        $this->assertSame($url, $template->get('url'));
    }
}
