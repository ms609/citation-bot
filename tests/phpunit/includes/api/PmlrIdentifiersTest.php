<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . "/testBaseClass.php";

use PHPUnit\Framework\Attributes\DataProvider;

final class PmlrIdentifiersTest extends testBaseClass {

    #[DataProvider('urlCases')]
    public function testUrl(string $url, string $expected): void {
        $this->assertSame($expected, pmlr_paper_volume($url));
    }

    /** @return array<string, array{string, string}> */
    public static function urlCases(): array {
        return [
            'ICML 2018' => ['https://proceedings.mlr.press/v80/chen18a.html', '80'],
            'newer volume' => ['https://proceedings.mlr.press/v235/smith24a.html', '235'],
            'volume index' => ['https://proceedings.mlr.press/v80/', ''],
            'index HTML' => ['https://proceedings.mlr.press/v80/index.html', ''],
            'PDF' => ['https://proceedings.mlr.press/v80/chen18a/chen18a.pdf', ''],
            'fragment' => ['https://proceedings.mlr.press/v80/chen18a.html#section', ''],
            'query' => ['https://proceedings.mlr.press/v80/chen18a.html?x=1', ''],
            'lookalike' => ['https://proceedings.mlr.press.evil.example/v80/chen18a.html', ''],
            'zero' => ['https://proceedings.mlr.press/v0/chen18a.html', ''],
            'non-paper' => ['https://proceedings.mlr.press/v80/faq.html', ''],
        ];
    }

    #[DataProvider('citationCases')]
    public function testVolume(string $fields, bool $expected): void {
        $url = 'https://proceedings.mlr.press/v80/chen18a.html';
        $template = $this->make_citation('{{cite journal|title=GradNorm: Gradient Normalization for Adaptive Loss Balancing in Deep Multitask Networks|url=' . $url . $fields . '}}');
        $record = (object) ['url' => $url, 'title' => 'GradNorm: Gradient Normalization for Adaptive Loss Balancing in Deep Multitask Networks',
            'itemType' => 'conferencePaper', 'series' => 'Proceedings of Machine Learning Research', 'volume' => '80'];
        $before = $template->parsed_text();
        $this->assertSame($expected, enrich_pmlr_volume($template, $url, $record));
        if ($expected) {
            $this->assertSame('80', $template->get('volume'));
            $this->assertSame($url, $template->get('url'));
            $this->assertSame('cite journal', $template->wikiname());
            $this->assertFalse(enrich_pmlr_volume($template, $url, $record));
        } else {
            $this->assertSame($before, $template->parsed_text());
        }
    }

    /** @return array<string, array{string, bool}> */
    public static function citationCases(): array {
        return [
            'full journal name' => ['|journal=Proceedings of Machine Learning Research', true],
            'short name' => ['|journal=PMLR', true],
            'known series' => ['|series=Proceedings of Machine Learning Research', true],
            'conflicting volume' => ['|journal=PMLR|volume=81', false],
            'existing correct volume' => ['|journal=PMLR|volume=80', false],
            'unknown journal' => ['|journal=Other Journal', false],
            'conflicting series' => ['|journal=PMLR|series=Other Series', false],
            'conflicting work' => ['|journal=PMLR|work=Other Journal', false],
            'conflicting periodical' => ['|series=PMLR|periodical=Other Journal', false],
            'conflicting unrelated chapter URL' => ['|journal=PMLR|chapter-url=https://example.org/other', false],
            'conflicting chapter URL' => ['|journal=PMLR|chapter-url=https://proceedings.mlr.press/v81/chen18a.html', false],
            'unverified DOI' => ['|journal=PMLR|doi=10.1000/example', false],
            'conflicting chapter alias' => ['|journal=PMLR|contribution=Other', false],
            'wrong existing date' => ['|journal=PMLR|date=2022-02-30', false],
            'article number' => ['|journal=PMLR|article-number=20', false],
            'conflicting page aliases' => ['|journal=PMLR|page=12|pages=14-15', false],
            'wrong publisher' => ['|journal=PMLR|publisher=Other', false],
            'issue present' => ['|journal=PMLR|issue=2', false],
            'malformed citation / |date=2018-00' => ['|journal=PMLR|date=2018-00', false],
            'malformed citation / |publication-date=2018-04-31' => ['|journal=PMLR|publication-date=2018-04-31', false],
            'malformed citation / |year=2018-02-29' => ['|journal=PMLR|year=2018-02-29', false],
            'malformed citation / |p=unknown' => ['|journal=PMLR|p=unknown', false],
            'malformed citation / |pp=25-10' => ['|journal=PMLR|pp=25-10', false],
            'conflicting identifiers and aliases / |conferenceurl=https://proceedings.mlr.press/v81/chen18a.html' => ['|journal=PMLR|conferenceurl=https://proceedings.mlr.press/v81/chen18a.html', false],
            'conflicting identifiers and aliases / |chapterurl=https://proceedings.mlr.press/v80/song18a.html' => ['|journal=PMLR|chapterurl=https://proceedings.mlr.press/v80/song18a.html', false],
            'conflicting identifiers and aliases / |p=12|pp=13' => ['|journal=PMLR|p=12|pp=13', false],
            'conflicting identifiers and aliases / |script-chapter=Other' => ['|journal=PMLR|script-chapter=Other', false],
            'synthetic publisher fixture / publisher short name' => ['|journal=PMLR|publisher=PMLR', true],
            'synthetic publisher fixture / historic series name' => ['|journal=JMLR Workshop and Conference Proceedings', true],
            'synthetic publisher fixture / matching redundant series' => ['|journal=PMLR|series=Proceedings of Machine Learning Research', true],
            'synthetic publisher fixture / single cited page' => ['|journal=PMLR|page=795', true],
        ];
    }

    /** @param array<string, mixed> $overrides */
    #[DataProvider('metadataCases')]
    public function testMetadataConflict(array $overrides): void {
        $url = 'https://proceedings.mlr.press/v80/chen18a.html';
        $title = 'GradNorm: Gradient Normalization for Adaptive Loss Balancing in Deep Multitask Networks';
        $template = $this->make_citation('{{cite journal|title=' . $title . '|journal=PMLR|url=' . $url . '}}');
        $record = (object) array_replace(['url' => $url, 'title' => $title, 'itemType' => 'conferencePaper',
            'series' => 'Proceedings of Machine Learning Research', 'volume' => '80'], $overrides);
        $before = $template->parsed_text();
        $this->assertFalse(enrich_pmlr_volume($template, $url, $record));
        $this->assertSame($before, $template->parsed_text());
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function metadataCases(): array {
        return [
            'unknown external DOI' => [['DOI' => '10.1000/unrelated']],
            'unknown nested DOI' => [['identifiers' => (object) ['doi' => '10.1000/unrelated']]],
            'null DOI' => [['DOI' => null]],
            'malformed identifiers' => [['identifiers' => []]],
            'wrong publisher' => [['publisher' => 'Other Publisher']],
            'invalid calendar' => [['date' => '2018-02-30']],
            'malformed pages' => [['pages' => ['794-803']]],
            'conflicting book title' => [['bookTitle' => 'Other Book']],
            'wrong title' => [['title' => 'Other paper']],
            'wrong URL' => [['url' => 'https://proceedings.mlr.press/v80/song18a.html']],
            'wrong volume' => [['volume' => '81']],
            'malformed volume' => [['volume' => ['80']]],
            'wrong series' => [['series' => 'Other Journal']],
            'conflicting metadata container' => [['publicationTitle' => 'Other Journal']],
            'malformed DOI' => [['DOI' => ['10.1000/example']]],
            'wrong type' => [['itemType' => 'journalArticle']],
            'missing title' => [['title' => null]],
            'malformed external metadata / numeric volume' => [['volume' => 80]],
            'malformed external metadata / null series' => [['series' => null]],
            'malformed external metadata / array URL' => [['url' => ['https://proceedings.mlr.press/v80/chen18a.html']]],
            'malformed external metadata / null issue' => [['issue' => null]],
            'malformed external metadata / numeric date' => [['date' => 2018]],
        ];
    }

    #[DataProvider('hostCases')]
    public function testGenericVolumeGuard(string $url, bool $expected): void {
        $this->assertSame($expected, pmlr_publication_url($url));
    }

    /** @return array<string, array{string, bool}> */
    public static function hostCases(): array {
        return [
            'canonical' => ['https://proceedings.mlr.press/v80/chen18a.html', true],
            'query' => ['https://proceedings.mlr.press/v80/chen18a.html?x=1', true],
            'fragment' => ['https://proceedings.mlr.press/v80/chen18a.html#section', true],
            'PDF' => ['https://proceedings.mlr.press/v80/chen18a/chen18a.pdf', true],
            'explicit port' => ['https://proceedings.mlr.press:443/v80/chen18a.html', true],
            'trailing dot' => ['https://proceedings.mlr.press./v80/chen18a.html', true],
            'nondefault port' => ['https://proceedings.mlr.press:8443/v80/chen18a.html', true],
            'official host with userinfo' => ['https://user@proceedings.mlr.press/v80/chen18a.html', true],
            'lookalike' => ['https://proceedings.mlr.press.evil.example/v80/chen18a.html', false],
            'credentials' => ['https://proceedings.mlr.press@evil.example/v80/chen18a.html', false],
        ];
    }

    public function testGuardIncludesReturnedAndOtherCitationUrls(): void {
        $official = 'https://proceedings.mlr.press/v80/chen18a.html';
        $other = 'https://example.org/paper';
        $template = $this->make_citation('{{cite journal|url=' . $other . '}}');
        $this->assertTrue(pmlr_volume_guard_required($template, $other, (object) ['url' => $official]));
        $this->assertFalse(pmlr_volume_guard_required($template, $other, (object) ['url' => $other]));
        $template = $this->make_citation('{{cite journal|url=' . $other . '|chapter-url=' . $official . '}}');
        $this->assertTrue(pmlr_volume_guard_required($template, $other, (object) ['url' => $other]));
        $template = $this->make_citation('{{cite conference|conferenceurl=' . $official . '}}');
        $this->assertTrue(pmlr_volume_guard_required($template, $other, new stdClass()));
    }

    #[DataProvider('conflictingLocatorCases')]
    public function testConflictingExistingLocators(string $extra): void {
        $url = 'https://proceedings.mlr.press/v80/chen18a.html';
        $title = 'GradNorm: Gradient Normalization for Adaptive Loss Balancing in Deep Multitask Networks';
        $template = $this->make_citation('{{cite journal|title=' . $title . '|journal=PMLR|url=' . $url . $extra . '}}');
        $record = (object) ['url' => $url, 'title' => $title, 'itemType' => 'conferencePaper', 'series' => 'Proceedings of Machine Learning Research',
            'volume' => '80', 'date' => '2018', 'pages' => '794-803'];
        $this->assertSame('', verified_pmlr_volume($template, $url, $record));
    }

    /** @return array<string, array{string}> */
    public static function conflictingLocatorCases(): array {
        return ['wrong year' => ['|date=1900'], 'wrong pages' => ['|pages=999-1000'], 'wrong page' => ['|page=793']];
    }

    public function testVerifiedExistingVolumeIsNotAConflict(): void {
        $url = 'https://proceedings.mlr.press/v80/chen18a.html';
        $title = 'GradNorm: Gradient Normalization for Adaptive Loss Balancing in Deep Multitask Networks';
        $template = $this->make_citation('{{cite journal|title=' . $title . '|journal=PMLR|url=' . $url . '|volume=80|date=2018|page=795}}');
        $record = (object) ['url' => $url, 'title' => $title, 'itemType' => 'conferencePaper', 'series' => 'Proceedings of Machine Learning Research',
            'volume' => '80', 'date' => '2018', 'pages' => '794-803'];
        $before = $template->parsed_text();
        $this->assertSame('80', verified_pmlr_volume($template, $url, $record));
        $this->assertFalse(enrich_pmlr_volume($template, $url, $record));
        $this->assertSame($before, $template->parsed_text());
    }

}
