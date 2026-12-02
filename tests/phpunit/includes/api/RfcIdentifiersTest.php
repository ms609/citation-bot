<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . "/testBaseClass.php";

use PHPUnit\Framework\Attributes\DataProvider;

final class RfcIdentifiersTest extends testBaseClass {

    #[DataProvider('identifierCases')]
    public function testIdentifier(string $value, bool $is_doi, string $expected): void {
        $this->assertSame($expected, $is_doi ? rfc_number_from_doi($value) : rfc_number_from_url($value));
    }

    /** @return array<string, array{string, bool, string}> */
    public static function identifierCases(): array {
        return [
            'RFC 9110 DOI' => ['10.17487/RFC9110', true, '9110'],
            'lowercase DOI' => ['10.17487/rfc1950', true, '1950'],
            'RFC zero' => ['10.17487/RFC0', true, ''],
            'DOI suffix injection' => ['10.17487/RFC9110/1', true, ''],
            'wrong prefix' => ['10.1000/RFC9110', true, ''],
            'info URL' => ['https://www.rfc-editor.org/info/rfc9110/', false, '9110'],
            'html URL' => ['https://www.rfc-editor.org/rfc/rfc1950.html', false, '1950'],
            'text URL' => ['https://rfc-editor.org/rfc/rfc1950.txt', false, '1950'],
            'legacy IETF URL' => ['https://tools.ietf.org/html/rfc9110', false, '9110'],
            'datatracker document URL' => ['https://datatracker.ietf.org/doc/rfc9110/', false, '9110'],
            'IETF FTP HTML' => ['https://www.ietf.org/ietf-ftp/rfc/rfc9110.html', false, '9110'],
            'datatracker URL' => ['https://datatracker.ietf.org/doc/html/rfc9110', false, '9110'],
            'draft' => ['https://www.rfc-editor.org/rfc/draft-example', false, ''],
            'fragment' => ['https://www.rfc-editor.org/rfc/rfc9110.html#section-1', false, '9110'],
            'query' => ['https://www.rfc-editor.org/rfc/rfc9110.html?x=1', false, '9110'],
            'resolver URL' => ['https://doi.org/10.17487/RFC1950#section', false, '1950'],
            'legacy DOI resolver' => ['http://dx.doi.org:80/10.17487/rfc9110', false, '9110'],
            'explicit port' => ['https://www.rfc-editor.org:443/rfc/rfc1950.html', false, '1950'],
            'trailing dot' => ['https://rfc-editor.org./info/rfc9110', false, '9110'],
            'datatracker port' => ['https://datatracker.ietf.org:443/doc/html/rfc9110', false, '9110'],
            'evil resolver' => ['https://doi.org.example/10.17487/RFC1950', false, ''],
            'evil suffix' => ['https://www.rfc-editor.org.example/rfc/rfc9110.html', false, ''],
            'credentials' => ['https://www.rfc-editor.org@evil.example/rfc/rfc9110.html', false, ''],
        ];
    }

    #[DataProvider('citationCases')]
    public function testPreservation(string $extra, bool $expected): void {
        $template = $this->make_citation('{{cite web|title=HTTP Semantics' . $extra . '}}');
        $before = $template->parsed_text();
        $this->assertSame($expected, add_verified_rfc_identifier($template, '9110', 'HTTP Semantics'));
        if ($expected) {
            $this->assertSame('9110', $template->get('rfc'));
            $this->assertFalse(add_verified_rfc_identifier($template, '9110', 'HTTP Semantics'));
        } else {
            $this->assertSame($before, $template->parsed_text());
        }
    }

    /** @return array<string, array{string, bool}> */
    public static function citationCases(): array {
        return [
            'matching DOI' => ['|doi=10.17487/RFC9110', true],
            'matching URL' => ['|url=https://www.rfc-editor.org/info/rfc9110/', true],
            'matching XML URL' => ['|doi=10.17487/RFC9110|url=https://www.rfc-editor.org/rfc/rfc9110.xml', true],
            'conflicting XML URL' => ['|doi=10.17487/RFC9110|url=https://www.rfc-editor.org/rfc/rfc9111.xml', false],
            'conflicting DOI' => ['|doi=10.17487/RFC1950', false],
            'conflicting URL' => ['|url=https://www.rfc-editor.org/info/rfc1950/', false],
            'conflicting fragment' => ['|doi=10.17487/RFC9110|url=https://www.rfc-editor.org/rfc/rfc1950.html#section-1', false],
            'conflicting query' => ['|doi=10.17487/RFC9110|url=https://www.rfc-editor.org/rfc/rfc1950.html?x=1', false],
            'conflicting chapter URL' => ['|doi=10.17487/RFC9110|chapter-url=https://www.rfc-editor.org/info/rfc1950', false],
            'conflicting resolver URL' => ['|doi=10.17487/RFC9110|url=https://doi.org/10.17487/RFC1950', false],
            'conflicting URL port' => ['|doi=10.17487/RFC9110|url=https://rfc-editor.org:443/info/rfc1950', false],
            'conflicting conference URL' => ['|doi=10.17487/RFC9110|conference-url=https://rfc-editor.org/info/rfc1950', false],
            'no identity' => ['', false],
            'existing RFC' => ['|rfc=1950', false],
            'malformed citation / |date=2022-00' => ['|doi=10.17487/RFC9110|date=2022-00', false],
            'malformed citation / |year=2022-02-29' => ['|doi=10.17487/RFC9110|year=2022-02-29', false],
            'malformed citation / |publication-date=2022-04-31' => ['|doi=10.17487/RFC9110|publication-date=2022-04-31', false],
            'malformed citation / |date=2022-12-32' => ['|doi=10.17487/RFC9110|date=2022-12-32', false],
            'malformed citation / |date=2022/0/10' => ['|doi=10.17487/RFC9110|date=2022/0/10', false],
            'conflicting identifiers and aliases / |RFC=1950' => ['|doi=10.17487/RFC9110|RFC=1950', false],
            'conflicting identifiers and aliases / |rfc=9110|RFC=1950' => ['|doi=10.17487/RFC9110|rfc=9110|RFC=1950', false],
            'conflicting identifiers and aliases / |chapterurl=https://rfc-editor.org/info/rfc1950' => ['|doi=10.17487/RFC9110|chapterurl=https://rfc-editor.org/info/rfc1950', false],
            'conflicting identifiers and aliases / |conferenceurl=https://rfc-editor.org/info/rfc1950' => ['|doi=10.17487/RFC9110|conferenceurl=https://rfc-editor.org/info/rfc1950', false],
            'conflicting identifiers and aliases / |url=https://doi.org/10.17487%2FRFC1950' => ['|doi=10.17487/RFC9110|url=https://doi.org/10.17487%2FRFC1950', false],
            'conflicting identifiers and aliases / |url=https://datatracker.ietf.org/doc/html/rfc1950' => ['|doi=10.17487/RFC9110|url=https://datatracker.ietf.org/doc/html/rfc1950', false],
        ];
    }

    #[DataProvider('metadataCases')]
    public function testVerifiedMetadata(string $title, string $returnedUrl, bool $expected): void {
        $url = 'https://www.rfc-editor.org/rfc/rfc9110.html';
        $template = $this->make_citation('{{cite web|title=HTTP Semantics|url=' . $url . '}}');
        $before = $template->parsed_text();
        $this->assertSame($expected, enrich_rfc_from_citoid($template, $url, (object) ['title' => $title, 'url' => $returnedUrl, 'itemType' => 'report']));
        if (!$expected) {
            $this->assertSame($before, $template->parsed_text());
        }
    }

    /** @return array<string, array{string, string, bool}> */
    public static function metadataCases(): array {
        return [
            'matching record' => ['HTTP Semantics', 'https://www.rfc-editor.org/info/rfc9110', true],
            'wrong title' => ['Different work', 'https://www.rfc-editor.org/info/rfc9110', false],
            'wrong returned URL' => ['HTTP Semantics', 'https://www.rfc-editor.org/info/rfc1950', false],
            'untrusted host' => ['HTTP Semantics', 'https://example.org/rfc9110', false],
        ];
    }

    #[DataProvider('crossrefCases')]
    public function testCrossrefIdentity(string $xmlTitle, string $restTitle, string $restDoi, bool $expected): void {
        $doi = '10.17487/RFC9110';
        $template = $this->make_citation('{{cite web|title=HTTP Semantics|doi=' . $doi . '}}');
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $xmlTitle . '</article_title></query>');
        $record = (object) ['DOI' => $restDoi, 'title' => [$restTitle], 'type' => 'report'];
        $before = $template->parsed_text();
        $this->assertSame($expected, enrich_rfc_from_crossref($template, $doi, $xml, $record));
        if (!$expected) {
            $this->assertSame($before, $template->parsed_text());
        }
    }

    /** @return array<string, array{string, string, string, bool}> */
    public static function crossrefCases(): array {
        return [
            'matching' => ['HTTP Semantics', 'HTTP Semantics', '10.17487/RFC9110', true],
            'wrong title' => ['Different work', 'Different work', '10.17487/RFC9110', false],
            'disagreeing APIs' => ['HTTP Semantics', 'Different work', '10.17487/RFC9110', false],
            'wrong DOI' => ['HTTP Semantics', 'HTTP Semantics', '10.17487/RFC1950', false],
        ];
    }

    /** @param array<string, mixed> $overrides */
    #[DataProvider('additionalMetadataCases')]
    public function testAdditionalMetadata(array $overrides, bool $expected): void {
        $url = 'https://www.rfc-editor.org/rfc/rfc9110.html';
        $template = $this->make_citation('{{cite web|title=HTTP Semantics|url=' . $url . '}}');
        $record = (object) array_replace(['title' => 'HTTP Semantics', 'url' => $url, 'itemType' => 'report'], $overrides);
        $before = $template->parsed_text();
        $this->assertSame($expected, enrich_rfc_from_citoid($template, $url, $record));
        if (!$expected) {
            $this->assertSame($before, $template->parsed_text());
        }
    }

    /** @return array<string, array{array<string, mixed>, bool}> */
    public static function additionalMetadataCases(): array {
        return [
            'matching DOI' => [['DOI' => '10.17487/RFC9110'], true],
            'different DOI' => [['DOI' => '10.17487/RFC1950'], false],
            'non-RFC DOI' => [['DOI' => '10.1000/example'], false],
            'malformed DOI' => [['DOI' => ['10.17487/RFC9110']], false],
            'missing type' => [['itemType' => null], false],
            'wrong type' => [['itemType' => 'journalArticle'], false],
            'malformed external metadata / numeric title' => [['title' => 42], false],
            'malformed external metadata / object URL' => [['url' => (object) ['href' => 'https://www.rfc-editor.org/info/rfc9110']], false],
            'malformed external metadata / array publisher' => [['publisher' => ['IETF']], false],
            'malformed external metadata / numeric date' => [['date' => 2022], false],
            'malformed external metadata / null identifiers' => [['identifiers' => null], false],
            'synthetic publisher fixture / RFC Editor publisher' => [['publisher' => 'RFC Editor'], true],
            'synthetic publisher fixture / IETF document type' => [['itemType' => 'document'], true],
            'synthetic publisher fixture / nested RFC DOI' => [['identifiers' => (object) ['doi' => '10.17487/RFC9110']], true],
            'synthetic publisher fixture / full publication date' => [['date' => '2022-06-06', 'publisher' => 'Internet Engineering Task Force'], true],
        ];
    }

    public function testExistingRfcDoesNotFetchConflictingDoi(): void {
        $template = $this->make_citation('{{cite web|title=HTTP Semantics|rfc=9110|doi=10.17487/RFC1950}}');
        $this->assertFalse(rfc_citation_identity_agrees($template, '9110', true));
    }

    public function testRfcCitationRejectsUnrelatedDoiLink(): void {
        $citation = $this->make_citation(
            '{{cite report|title=HTTP Semantics|doi=10.17487/RFC9110|url=//doi.org:443/10.1000%2Fother}}'
        );
        $this->assertFalse(rfc_citation_identity_agrees($citation, '9110'));
        $citation->set('url', '//www.rfc-editor.org:443/rfc/%72fc9110.pdf');
        $this->assertTrue(rfc_citation_identity_agrees($citation, '9110'));
        $citation->set('url', '//www.rfc-editor.org:443/rfc/%72fc1950.pdf');
        $this->assertFalse(rfc_citation_identity_agrees($citation, '9110'));
    }

    public function testVerifiedIdentifierOnlyRfcDuringPageProcessing(): void {
        $doi = '10.17487/RFC9110';
        $title = 'HTTP Semantics';
        $xml = '<query><doi type="report-paper_title">' . $doi . '</doi><volume_title>' . $title .
            '</volume_title><year media_type="online">2022</year></query>';
        $rest = (object) ['DOI' => $doi, 'type' => 'report', 'title' => [$title],
            'issued' => (object) ['date-parts' => [[2022, 6]]]];
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => static fn (): SimpleXMLElement => new SimpleXMLElement($xml), 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $title): void {
            $template = $this->process_citation('{{cite report|doi=' . $doi . '}}');
            $this->assertSame('cite report', $template->wikiname());
            $this->assertSame($doi, $template->get('doi'));
            $this->assertSame($title, $template->get('title'));
            $this->assertSame('9110', $template->get('rfc'));
            $this->assertSame('2022', $template->get('date'));
            $this->assertTrue($template->blank('chapter'));
        });
    }

    public function testCrossrefRejectsWrongTypeAndYear(): void {
        $doi = '10.17487/RFC9110';
        $template = $this->make_citation('{{cite web|title=HTTP Semantics|doi=' . $doi . '|year=2022}}');
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>HTTP Semantics</article_title><year>2022</year></query>');
        $before = $template->parsed_text();
        foreach ([(object) ['DOI' => $doi, 'title' => ['HTTP Semantics'], 'type' => 'journal-article'],
            (object) ['DOI' => $doi, 'title' => ['HTTP Semantics'], 'type' => 'report', 'issued' => (object) ['date-parts' => [[2023]]]]] as $record) {
            $this->assertFalse(enrich_rfc_from_crossref($template, $doi, $xml, $record));
            $this->assertSame($before, $template->parsed_text());
        }
    }

    /** @param array<string, mixed> $override */
    #[DataProvider('corruptRfcRecords')]
    public function testCorruptRfcCitoidRecord(array $override): void {
        $url = 'https://www.rfc-editor.org/rfc/rfc9110.html';
        $template = $this->make_citation('{{cite web|title=HTTP Semantics|url=' . $url . '}}');
        $record = (object) array_replace(['title' => 'HTTP Semantics', 'itemType' => 'report', 'url' => $url], $override);
        $before = $template->parsed_text();
        $this->assertTrue(rfc_citoid_guard_required($template, $url, $record));
        $this->assertFalse(rfc_citoid_identity_agrees($template, $url, $record));
        $this->assertFalse(enrich_rfc_from_citoid($template, $url, $record));
        $this->assertSame($before, $template->parsed_text());
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function corruptRfcRecords(): array {
        return ['nested wrong DOI' => [['identifiers' => (object) ['doi' => '10.17487/RFC1950']]],
            'conflicting DOI representations' => [['DOI' => '10.17487/RFC9110', 'identifiers' => (object) ['doi' => '10.17487/RFC1950']]],
            'null DOI' => [['DOI' => null]], 'null nested DOI' => [['identifiers' => (object) ['doi' => null]]],
            'malformed identifiers' => [['identifiers' => []]], 'invalid date' => [['date' => '1990-99-99']],
            'wrong publisher' => [['publisher' => 'Other Publisher']], 'wrong item URL' => [['url' => 'https://www.rfc-editor.org/rfc/rfc1950.html']]];
    }

    public function testConflictingAliasesAndEncodedResolver(): void {
        $doi = '10.17487/RFC9110';
        $this->assertSame('1950', rfc_number_from_url('https://doi.org/10.17487%2FRFC1950'));
        foreach (['|rfc=9110|RFC=1950', '|url=https://doi.org/10.17487%2FRFC1950', '|date=2022-13-99'] as $extra) {
            $template = $this->make_citation('{{cite web|title=HTTP Semantics|doi=' . $doi . $extra . '}}');
            $this->assertFalse(rfc_citation_identity_agrees($template, '9110', true));
        }
    }

}
