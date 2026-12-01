<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . "/testBaseClass.php";

use PHPUnit\Framework\Attributes\DataProvider;

final class AstmStandardTest extends testBaseClass {

    #[DataProvider('doiCases')]
    public function testCandidate(string $doi, bool $expected): void {
        $this->assertSame($expected, astm_standard_candidate($doi));
    }

    /** @return array<string, array{string, bool}> */
    public static function doiCases(): array {
        return [
            'D638 revision' => ['10.1520/D0638-22', true],
            'reaffirmation and erratum' => ['10.1520/D0006_D0006M-95R11E01', true],
            'older version' => ['10.1520/d0638-10', true],
            'journal DOI' => ['10.1520/JAI12345', false],
            'book DOI' => ['10.1520/STP12345S', false],
            'not ASTM' => ['10.1000/D0638-22', false],
            'trailing path' => ['10.1520/D0638-22/extra', false],
        ];
    }

    #[DataProvider('designationCases')]
    public function testFormat(string $designator, string $publisher, string $doi, ?string $expected): void {
        $record = ['chapter' => 'Standard Test Method for Tensile Properties of Plastics', 'designator' => $designator,
            'variant' => 'ASTM D638-99', 'publisher' => $publisher, 'isbn' => '', 'year' => str_contains($designator, '(') ? '2011' : (str_contains($designator, '-10') ? '2010' : '2022')];
        $actual = format_astm_standard_metadata($record, $doi);
        $this->assertSame($expected, $actual['designation'] ?? null);
        if ($expected !== null) {
            $this->assertSame($expected, $actual['title'] ?? null);
        }
    }

    /** @return array<string, array{string, string, string, ?string}> */
    public static function designationCases(): array {
        return [
            'version' => ['ASTM D638-22', 'ASTM International', '10.1520/D0638-22', 'ASTM D638-22'],
            'reaffirmation' => ['ASTM D6/D6M-95(2011)e1', 'ASTM International', '10.1520/D0006_D0006M-95R11E01', 'ASTM D6/D6M-95(2011)e1'],
            'wrong century reaffirmation' => ['ASTM D6/D6M-95(1911)e1', 'ASTM International', '10.1520/D0006_D0006M-95R11E01', null],
            'wrong erratum' => ['ASTM D6/D6M-95(2011)e2', 'ASTM International', '10.1520/D0006_D0006M-95R11E01', null],
            'prefix omitted' => ['D638-10', 'ASTM', '10.1520/D0638-10', 'ASTM D638-10'],
            'undated' => ['ASTM D638', 'ASTM International', '10.1520/D0638-22', null],
            'incorrect publisher' => ['ASTM D638-22', 'Other', '10.1520/D0638-22', null],
            'unsafe' => ['ASTM D638-22|x', 'ASTM International', '10.1520/D0638-22', null],
            'different revision' => ['ASTM D638-10', 'ASTM International', '10.1520/D0638-22', null],
            'other SDO' => ['IEEE 802.3-2022', 'ASTM International', '10.1520/D0638-22', null],
            'malformed external metadata / empty designator' => ['', 'ASTM International', '10.1520/D0638-22', null],
            'malformed external metadata / empty publisher' => ['D638-22', '', '10.1520/D0638-22', null],
            'malformed external metadata / embedded XML' => ['<D638-22>', 'ASTM International', '10.1520/D0638-22', null],
            'malformed external metadata / invalid year width' => ['D638-2022', 'ASTM International', '10.1520/D0638-22', null],
            'malformed external metadata / unmatched reaffirmation' => ['D638-22(2022', 'ASTM International', '10.1520/D0638-22', null],
            'synthetic publisher fixture / alternate ASTM spelling' => ['D638-22', 'ASTM', '10.1520/d0638-22', 'ASTM D638-22'],
            'synthetic publisher fixture / E-series standard' => ['E8-22', 'ASTM International', '10.1520/E0008-22', 'ASTM E8-22'],
            'synthetic publisher fixture / letter revision' => ['D638-22a', 'ASTM International', '10.1520/D0638-22A', 'ASTM D638-22a'],
        ];
    }

    public function testEnrichVerifiedVersion(): void {
        $doi = '10.1520/D0638-22';
        $title = 'Standard Test Method for Tensile Properties of Plastics';
        $template = $this->make_citation('{{cite book|title=ASTM D638-22|doi=' . $doi . '}}');
        apply_astm_standard($template, $doi, ['chapter' => $title, 'designation' => 'ASTM D638-22',
            'title' => 'ASTM D638-22', 'publisher' => 'ASTM International', 'isbn' => '', 'year' => '2022']);
        $this->assertSame('ASTM D638-22', $template->get('title'));
        $this->assertSame($title, $template->get('chapter'));
        $this->assertSame('ASTM International', $template->get('publisher'));
        $this->assertSame($doi, $template->get('doi'));
    }

    public function testPreserveDifferentRevision(): void {
        $doi = '10.1520/D0638-22';
        $template = $this->make_citation('{{cite book|title=ASTM D638-10|doi=' . $doi . '}}');
        $before = $template->parsed_text();
        apply_astm_standard($template, $doi, ['chapter' => 'Standard Test Method for Tensile Properties of Plastics',
            'designation' => 'ASTM D638-22', 'title' => 'ASTM D638-22', 'publisher' => 'ASTM International', 'isbn' => '', 'year' => '2022']);
        $this->assertSame($before, $template->parsed_text());
    }

    #[DataProvider('dateCases')]
    public function testExistingDate(string $extra, bool $expected): void {
        $doi = '10.1520/D0638-22';
        $template = $this->make_citation('{{cite book|title=ASTM D638-22|doi=' . $doi . $extra . '}}');
        $before = $template->parsed_text();
        apply_astm_standard($template, $doi, ['chapter' => 'Standard Test Method for Tensile Properties of Plastics',
            'designation' => 'ASTM D638-22', 'title' => 'ASTM D638-22', 'publisher' => 'ASTM International', 'isbn' => '', 'year' => '2022']);
        if ($expected) {
            $this->assertSame('Standard Test Method for Tensile Properties of Plastics', $template->get('chapter'));
        } else {
            $this->assertSame($before, $template->parsed_text());
        }
    }

    /** @return array<string, array{string, bool}> */
    public static function dateCases(): array {
        return [
            'matching year' => ['|year=2022', true],
            'matching date' => ['|date=2022-04-01', true],
            'different year' => ['|year=2020', false],
            'conflicting dates' => ['|year=2022|date=2021', false],
            'ambiguous date' => ['|date=2021 or 2022', false],
            'existing ISBN' => ['|isbn=9780262033848', false],
            'archive' => ['|archive-url=https://example.org/', false],
        ];
    }

    #[DataProvider('editionYearCases')]
    public function testEditionYear(string $year, bool $expected): void {
        $record = ['chapter' => 'Standard Test Method for Tensile Properties of Plastics',
            'designator' => 'D638-22', 'variant' => '', 'publisher' => 'ASTM International', 'isbn' => '', 'year' => $year];
        $this->assertSame($expected, format_astm_standard_metadata($record, '10.1520/D0638-22') !== null);
    }

    /** @return array<string, array{string, bool}> */
    public static function editionYearCases(): array {
        return [
            'missing or ambiguous year' => ['', false],
            'matching year' => ['2022', true],
            'different year' => ['2023', false],
            'future century' => ['2122', false],
            'invalid year' => ['22', false],
        ];
    }

    #[DataProvider('invalidDirectRecordCases')]
    public function testDirectApplicationRequiresVerifiedEdition(string $designation, string $title, string $year, string $isbn): void {
        $doi = '10.1520/D0638-22';
        $template = $this->make_citation('{{cite book|title=ASTM D638-22|doi=' . $doi . '}}');
        $before = $template->parsed_text();
        apply_astm_standard($template, $doi, ['chapter' => 'Standard Test Method for Tensile Properties of Plastics',
            'designation' => $designation, 'title' => $title, 'publisher' => 'ASTM International', 'isbn' => $isbn, 'year' => $year]);
        $this->assertSame($before, $template->parsed_text());
    }

    /** @return array<string, array{string, string, string, string}> */
    public static function invalidDirectRecordCases(): array {
        return [
            'missing year' => ['ASTM D638-22', 'ASTM D638-22', '', ''],
            'incorrect year' => ['ASTM D638-22', 'ASTM D638-22', '2021', ''],
            'different revision' => ['ASTM D638-10', 'ASTM D638-10', '2010', ''],
            'different title' => ['ASTM D638-22', 'ASTM D638-10', '2022', ''],
            'unexpected ISBN' => ['ASTM D638-22', 'ASTM D638-22', '2022', '9780262033848'],
        ];
    }

    #[DataProvider('corruptCitationCases')]
    public function testCorruptCitationDeclinesConversion(string $extra): void {
        $doi = '10.1520/D0638-22';
        $template = $this->make_citation('{{cite book|title=ASTM D638-22|doi=' . $doi . $extra . '}}');
        $before = $template->parsed_text();
        apply_astm_standard($template, $doi, ['chapter' => 'Standard Test Method for Tensile Properties of Plastics',
            'designation' => 'ASTM D638-22', 'title' => 'ASTM D638-22', 'publisher' => 'ASTM International', 'isbn' => '', 'year' => '2022']);
        $this->assertSame($before, $template->parsed_text());
    }

    /** @return array<string, array{string}> */
    public static function corruptCitationCases(): array {
        return ['impossible date' => ['|date=2022-02-30'], 'bad month' => ['|date=2022-13'], 'unexpected volume' => ['|volume=999'],
            'placeholder pages' => ['|pages=unknown'], 'reversed range' => ['|pages=20-10'], 'article number' => ['|article-number=9'],
            'wrong DOI URL' => ['|url=https://doi.org/10.1520/D0638-10'], 'encoded wrong DOI URL' => ['|url=https://doi.org/10.1520%2FD0638-10']];
    }

    #[DataProvider('malformedCitationExpansion')]
    public function testMalformedCitationExpansion(string $extra): void {
        $doi = '10.1520/D0638-22';
        $template = $this->make_citation('{{cite book|title=ASTM D638-22|doi=' . $doi . $extra . '}}');
        $before = $template->parsed_text();
        apply_astm_standard($template, $doi, ['chapter' => 'Standard Test Method for Tensile Properties of Plastics',
            'designation' => 'ASTM D638-22', 'title' => 'ASTM D638-22', 'publisher' => 'ASTM International',
            'isbn' => '', 'year' => '2022']);
        $this->assertSame($before, $template->parsed_text());
    }

    /** @return array<string, array{string}> */
    public static function malformedCitationExpansion(): array {
        return [
            '|p=unknown' => ['|p=unknown'],
            '|pp=12-3' => ['|pp=12-3'],
            '|publication-date=2022-06-31' => ['|publication-date=2022-06-31'],
            '|date=2022/00' => ['|date=2022/00'],
            '|year=2022-02-29' => ['|year=2022-02-29'],
        ];
    }

    #[DataProvider('conflictingAliasExpansion')]
    public function testConflictingAliasExpansion(string $extra): void {
        $doi = '10.1520/D0638-22';
        $template = $this->make_citation('{{cite book|title=ASTM D638-22|doi=' . $doi . $extra . '}}');
        $before = $template->parsed_text();
        apply_astm_standard($template, $doi, ['chapter' => 'Standard Test Method for Tensile Properties of Plastics',
            'designation' => 'ASTM D638-22', 'title' => 'ASTM D638-22', 'publisher' => 'ASTM International',
            'isbn' => '', 'year' => '2022']);
        $this->assertSame($before, $template->parsed_text());
    }

    /** @return array<string, array{string}> */
    public static function conflictingAliasExpansion(): array {
        return [
            '|chapter-url=https://doi.org/10.1520/D0638-10' => ['|chapter-url=https://doi.org/10.1520/D0638-10'],
            '|conference-url=https://doi.org/10.1520/D0638-10' => ['|conference-url=https://doi.org/10.1520/D0638-10'],
            'other native ASTM revision' => ['|url=https://www.astm.org/d0638-14.html'],
            '|conferenceurl=https://dx.doi.org/10.1520/D0638-10' => ['|conferenceurl=https://dx.doi.org/10.1520/D0638-10'],
            '|chapterurl=https://doi.org/10.1520/D0638-10' => ['|chapterurl=https://doi.org/10.1520/D0638-10'],
        ];
    }

    public function testMatchingAstmPublisherLinkAllowsEnrichment(): void {
        $doi = '10.1520/D0638-22';
        $url = 'https://www.astm.org/d0638-22.html';
        $template = $this->make_citation('{{cite book|title=ASTM D638-22|doi=' . $doi . '|url=' . $url . '}}');
        apply_astm_standard($template, $doi, ['chapter' => 'Standard Test Method for Tensile Properties of Plastics',
            'designation' => 'ASTM D638-22', 'title' => 'ASTM D638-22', 'publisher' => 'ASTM International',
            'isbn' => '', 'year' => '2022']);
        $this->assertSame('ASTM International', $template->get('publisher'));
        $this->assertSame($url, $template->get('url'));
    }

    #[DataProvider('astmStoreEditionCases')]
    public function testAstmStoreEditionDuringPageProcessing(string $revision, bool $enrich): void {
        $doi = '10.1520/D0638-22';
        $chapter = 'Standard Test Method for Tensile Properties of Plastics';
        $publisher = 'ASTM International';
        $url = 'https://store.astm.org/d0638-' . $revision . '.html';
        $xml = '<doi_records><doi_record><crossref><standard><standard_metadata>' .
            '<titles><title>' . $chapter . '</title></titles>' .
            '<designators><std_as_published><std_designator>ASTM D638-22</std_designator>' .
            '</std_as_published></designators><approval_date><year>2022</year></approval_date>' .
            '<publisher><publisher_name>' . $publisher . '</publisher_name></publisher>' .
            '<doi_data><doi>' . $doi . '</doi></doi_data></standard_metadata></standard></crossref></doi_record></doi_records>';
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'curl_exec' => false, 'sleep' => 0,
            'bot_curl_exec' => static fn (CurlHandle $handle): string =>
                str_contains((string) curl_getinfo($handle, CURLINFO_EFFECTIVE_URL), '/transform/application/vnd.crossref.unixref+xml?') ? $xml : '',
        ], function () use ($doi, $url, $chapter, $publisher, $enrich): void {
            $template = $this->process_citation('{{cite book|title=ASTM D638-22|doi=' . $doi . '|url=' . $url . '}}');
            $this->assertSame($doi, $template->get('doi'));
            $this->assertSame($url, $template->get('url'));
            $this->assertSame($enrich ? $chapter : '', $template->get('chapter'));
            $this->assertSame($enrich ? $publisher : '', $template->get('publisher'));
        });
    }

    /** @return array<string, array{string, bool}> */
    public static function astmStoreEditionCases(): array {
        return ['matching store edition' => ['22', true], 'different store edition' => ['14', false]];
    }

    #[DataProvider('rollbackExpansion')]
    public function testRollbackExpansion(string $extra): void {
        $doi = '10.1520/D0638-22';
        $template = $this->make_citation('{{cite book|title=ASTM D638-22|doi=' . $doi . $extra . '}}');
        $before = $template->parsed_text();
        apply_astm_standard($template, $doi, ['chapter' => 'Standard Test Method for Tensile Properties of Plastics',
            'designation' => 'ASTM D638-22', 'title' => 'ASTM D638-22', 'publisher' => 'ASTM International',
            'isbn' => '', 'year' => '2022']);
        $this->assertSame('cite book', $template->wikiname());
        $this->assertSame($before, $template->parsed_text());
    }

    /** @return array<string, array{string}> */
    public static function rollbackExpansion(): array {
        return [
            '|journal=Different journal' => ['|journal=Different journal'],
            '|publisher=IEEE' => ['|publisher=IEEE'],
            '|chapter=Different chapter' => ['|chapter=Different chapter'],
            '|issue=7' => ['|issue=7'],
            '|issn=1234-5678' => ['|issn=1234-5678'],
            '|isbn=9780306406157' => ['|isbn=9780306406157'],
        ];
    }
}
