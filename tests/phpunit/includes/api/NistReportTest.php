<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . "/testBaseClass.php";

use PHPUnit\Framework\Attributes\DataProvider;

final class NistReportTest extends testBaseClass {

    #[DataProvider('designationCases')]
    public function testDesignation(string $doi, string $expected): void {
        $this->assertSame($expected, nist_report_designation($doi));
    }

    /** @return array<string, array{string, string}> */
    public static function designationCases(): array {
        return [
            'special publication' => ['10.6028/NIST.SP.800-53r5', 'NIST SP 800-53r5'],
            'FIPS' => ['10.6028/NIST.FIPS.197-upd1', 'NIST FIPS 197-upd1'],
            'IR' => ['10.6028/NIST.IR.8286A', 'NIST IR 8286A'],
            'technical note' => ['10.6028/NIST.TN.2200', 'NIST TN 2200'],
            'draft' => ['10.6028/NIST.SP.800-53r5-draft', ''],
            'first public draft' => ['10.6028/NIST.SP.800-53r5.fpd', ''],
            'second initial draft' => ['10.6028/NIST.SP.800-53r5-2ipd', ''],
            'draft suffix' => ['10.6028/NIST.SP.800-53r5-draft2', ''],
            'unknown suffix' => ['10.6028/NIST.SP.800-53r5-xyz', ''],
            'fourth public draft' => ['10.6028/NIST.SP.800-90C.4pd', ''],
            'numeric edition' => ['10.6028/NIST.SP.800-63-4', 'NIST SP 800-63-4'],
            'other family' => ['10.6028/NIST.JRES.123.001', ''],
            'foreign DOI' => ['10.1000/NIST.SP.800-53r5', ''],
            'extra path' => ['10.6028/NIST.SP.800-53r5/extra', ''],
        ];
    }

    /**
     * @param string $extra
     * @param array<string, mixed> $overrides
     * @param bool $expected
     */
    #[DataProvider('recordCases')]
    public function testReportEnrichment(string $extra, array $overrides, bool $expected): void {
        $doi = '10.6028/NIST.SP.800-53r5';
        $title = 'Security and Privacy Controls for Information Systems and Organizations';
        $template = $this->make_citation('{{cite report|title=' . $title . '|doi=' . $doi . $extra . '}}');
        $record = (object) array_replace(['DOI' => $doi, 'type' => 'report', 'title' => [$title],
            'publisher' => 'National Institute of Standards and Technology'], $overrides);
        $before = $template->parsed_text();
        $this->assertSame($expected, enrich_nist_report($template, $doi, new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $title . '</article_title></query>'), $record));
        if ($expected) {
            $this->assertSame($overrides['number'] ?? 'NIST SP 800-53, Rev. 5', $template->get('number'));
            $this->assertFalse(enrich_nist_report($template, $doi, new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $title . '</article_title></query>'), $record));
        } else {
            $this->assertSame($before, $template->parsed_text());
        }
    }

    /** @return array<string, array{string, array<string, mixed>, bool}> */
    public static function recordCases(): array {
        return [
            'matched' => ['', [], true],
            'wrong resolver URL' => ['|url=https://doi.org/10.6028/NIST.SP.800-53r4', [], false],
            'wrong PDF URL' => ['|url=https://nvlpubs.nist.gov/nistpubs/SpecialPublications/NIST.SP.800-53r4.pdf', [], false],
            'impossible cited date' => ['|date=2020-02-30', [], false],
            'periodical ISSN' => ['', ['ISSN' => ['1234-5678']], false],
            'article locator' => ['', ['article-number' => '9'], false],
            'null issue' => ['', ['issue' => null], false],
            'conflicting date' => ['|year=2021', ['issued' => (object) ['date-parts' => [[2020]]]], false],
            'invalid date' => ['', ['issued' => (object) ['date-parts' => [[2020, 13]]]], false],
            'wrong DOI' => ['', ['DOI' => '10.6028/NIST.SP.800-53r4'], false],
            'wrong type' => ['', ['type' => 'journal-article'], false],
            'wrong title' => ['', ['title' => ['Other work']], false],
            'wrong publisher' => ['', ['publisher' => 'Other'], false],
            'existing report number' => ['|number=NIST SP 800-53r4', [], false],
            'existing id' => ['|id=SP 800-53', [], false],
            'existing publisher' => ['|publisher=Other', [], false],
            'matching deposited number' => ['', ['number' => 'NIST SP 800-53r5'], true],
            'wrong deposited number' => ['', ['number' => 'NIST SP 800-53r4'], false],
            'malformed deposited number' => ['', ['report-number' => ['800-53r5']], false],
            'number placeholder' => ['|CITATION_BOT_PLACEHOLDER_number=Old', [], false],
            'issue placeholder' => ['|CITATION_BOT_PLACEHOLDER_issue=Old', [], false],
            'periodical conflict' => ['|journal=Other', [], false],
            'unverified subtitle' => ['', ['subtitle' => ['Different report']], false],
            'malformed title' => ['', ['title' => [123]], false],
            'malformed citation / |date=2020-00' => ['|date=2020-00', [], false],
            'malformed citation / |publication-date=2020-06-31' => ['|publication-date=2020-06-31', [], false],
            'malformed citation / |year=2021-02-29' => ['|year=2021-02-29', [], false],
            'malformed citation / |date=2020/12/32' => ['|date=2020/12/32', [], false],
            'malformed citation / |number=not-a-report-number' => ['|number=not-a-report-number', [], false],
            'malformed external metadata / null publisher' => ['', ['publisher' => null], false],
            'malformed external metadata / scalar title' => ['', ['title' => 'Security and Privacy Controls for Information Systems and Organizations'], false],
            'malformed external metadata / null DOI' => ['', ['DOI' => null], false],
            'malformed external metadata / numeric number' => ['', ['number' => 80053], false],
            'malformed external metadata / null subtitle' => ['', ['subtitle' => null], false],
            'conflicting identifiers and aliases / |report-number=NIST SP 800-53r4' => ['|report-number=NIST SP 800-53r4', [], false],
            'conflicting identifiers and aliases / |publication-number=800-53r4' => ['|publication-number=800-53r4', [], false],
            'conflicting identifiers and aliases / |chapter-url=https://doi.org/10.6028/NIST.SP.800-53r4' => ['|chapter-url=https://doi.org/10.6028/NIST.SP.800-53r4', [], false],
            'conflicting identifiers and aliases / |conferenceurl=https://doi.org/10.6028/NIST.SP.800-53r4' => ['|conferenceurl=https://doi.org/10.6028/NIST.SP.800-53r4', [], false],
            'synthetic publisher fixture / official deposited revision spelling' => ['', ['number' => 'NIST SP 800-53 Rev 5'], true],
            'synthetic publisher fixture / publication year only' => ['', ['published' => (object) ['date-parts' => [[2020]]]], true],
            'synthetic publisher fixture / publication full date' => ['', ['issued' => (object) ['date-parts' => [[2020, 9, 23]]]], true],
        ];
    }

    public function testDepositedRevisionSpelling(): void {
        $doi = '10.6028/NIST.SP.800-53r5';
        $title = 'Security and Privacy Controls for Information Systems and Organizations';
        $template = $this->make_citation('{{cite report|title=' . $title . '|doi=' . $doi . '}}');
        $record = (object) ['DOI' => $doi, 'type' => 'report', 'title' => [$title],
            'publisher' => 'National Institute of Standards and Technology', 'number' => 'NIST SP 800-53 Rev. 5'];
        $this->assertTrue(enrich_nist_report($template, $doi, new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $title . '</article_title></query>'), $record));
        $this->assertSame('NIST SP 800-53 Rev. 5', $template->get('number'));
    }

    #[DataProvider('openurlCases')]
    public function testOpenurlIdentity(string $xmlDoi, string $xmlTitle, bool $expected): void {
        $doi = '10.6028/NIST.SP.800-53r5';
        $title = 'Security and Privacy Controls for Information Systems and Organizations';
        $template = $this->make_citation('{{cite report|title=' . $title . '|doi=' . $doi . '}}');
        $record = (object) ['DOI' => $doi, 'type' => 'report', 'title' => [$title],
            'publisher' => 'National Institute of Standards and Technology', 'number' => 'NIST SP 800-53, Rev. 5'];
        $xml = new SimpleXMLElement('<query><doi>' . $xmlDoi . '</doi><article_title>' . $xmlTitle . '</article_title></query>');
        $this->assertSame($expected, enrich_nist_report($template, $doi, $xml, $record));
        if ($expected) {
            $this->assertSame('NIST SP 800-53, Rev. 5', $template->get('number'));
        }
    }

    /** @return array<string, array{string, string, bool}> */
    public static function openurlCases(): array {
        $title = 'Security and Privacy Controls for Information Systems and Organizations';
        return [
            'matched' => ['10.6028/NIST.SP.800-53r5', $title, true],
            'different DOI' => ['10.6028/NIST.SP.800-53r4', $title, false],
            'different title' => ['10.6028/NIST.SP.800-53r5', 'Other work', false],
        ];
    }

    public function testSerialOpenurlIsNotReportEvidence(): void {
        $doi = '10.6028/NIST.SP.800-53r5';
        $title = 'Security and Privacy Controls for Information Systems and Organizations';
        $template = $this->make_citation('{{cite report|title=' . $title . '|doi=' . $doi . '}}');
        $record = (object) ['DOI' => $doi, 'type' => 'report', 'title' => [$title], 'publisher' => 'National Institute of Standards and Technology'];
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $title . '</article_title><issn>1234-5678</issn></query>');
        $this->assertSame('', verified_nist_report_number($template, $doi, $xml, $record));
    }
}
