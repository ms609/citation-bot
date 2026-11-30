<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . "/testBaseClass.php";

use PHPUnit\Framework\Attributes\DataProvider;

final class CrossrefStandardMetadataTest extends testBaseClass {

    private const string DOI = '10.1109/IEEESTD.2022.9844436';

    private static function record(string $fields): SimpleXMLElement {
        return new SimpleXMLElement('<doi_records><doi_record><crossref><standard><standard_metadata>' .
            $fields . '</standard_metadata></standard></crossref></doi_record></doi_records>');
    }

    #[DataProvider('recordCases')]
    public function testParseStandard(string $fields, bool $valid): void {
        $parsed = parse_crossref_standard_metadata(self::record($fields), self::DOI);
        if (!$valid) {
            $this->assertNull($parsed);
            return;
        }
        $this->assertNotNull($parsed);
        $this->assertSame('IEEE Standard for Ethernet', $parsed['chapter']);
        $this->assertSame('802.3-2022', $parsed['designator']);
        $this->assertSame('IEEE Std 802.3-2022', format_ieee_standard_metadata($parsed)['designation'] ?? '');
    }

    /** @return array<string, array{string, bool}> */
    public static function recordCases(): array {
        $title = '<titles><title>IEEE Standard for Ethernet</title></titles>';
        $designator = '<designators><std_as_published><std_designator>802.3-2022</std_designator></std_as_published></designators>';
        $doi = '<doi_data><doi>' . self::DOI . '</doi></doi_data>';
        return [
            'valid' => [$title . $designator . $doi, true],
            'publisher and ISBN' => [$title . $designator . $doi . '<publisher><publisher_name>IEEE</publisher_name></publisher><isbn>9781504487252</isbn>', true],
            'wrong DOI' => [$title . $designator . str_replace(self::DOI, '10.1000/wrong', $doi), false],
            'missing DOI' => [$title . $designator, false],
            'duplicate DOI' => [$title . $designator . $doi . $doi, false],
            'duplicate title' => [$title . $title . $designator . $doi, false],
            'CMS token' => ['<titles><title>{title}</title></titles>' . $designator . $doi, false],
            'bad title' => ['<titles><title>403 Forbidden</title></titles>' . $designator . $doi, false],
            'empty title' => ['<titles><title/></titles>' . $designator . $doi, false],
            'empty designators' => [$title . '<designators/>' . $doi, false],
            'empty as-published node' => [$title . '<designators><std_as_published/></designators>' . $doi, false],
            'duplicate designator element' => [$title . '<designators><std_as_published><std_designator>802.3-2022</std_designator><std_designator>802.3-2018</std_designator></std_as_published></designators>' . $doi, false],
            'duplicate designator' => [$title . $designator . $designator . $doi, false],
            'missing title' => [$designator . $doi, false],
            'missing designation' => [$title . $doi, false],
            'non-number designation' => [$title . str_replace('802.3-2022', 'unknown', $designator) . $doi, false],
            'unbalanced designator' => [$title . str_replace('802.3-2022', '802.3-2022(2018', $designator) . $doi, false],
            'premature closing designator' => [$title . str_replace('802.3-2022', '802.3-2022)(2018', $designator) . $doi, false],
            'unsafe designation' => [$title . str_replace('802.3-2022', '802|3', $designator) . $doi, false],
            'duplicate publisher' => [$title . $designator . $doi . '<publisher><publisher_name>IEEE</publisher_name><publisher_name>Other</publisher_name></publisher>', false],
            'malformed external metadata / empty DOI' => [$title . $designator . '<doi_data><doi/></doi_data>', false],
            'malformed external metadata / duplicate variant' => [$title . str_replace('</std_as_published>', '<std_variant_form>A</std_variant_form><std_variant_form>B</std_variant_form></std_as_published>', $designator) . $doi, false],
            'malformed external metadata / missing as published' => [$title . '<designators><std_as_published><std_variant_form>802.3</std_variant_form></std_as_published></designators>' . $doi, false],
            'malformed external metadata / duplicate doi child' => [$title . $designator . '<doi_data><doi>' . self::DOI . '</doi><doi>' . self::DOI . '</doi></doi_data>', false],
            'malformed external metadata / duplicate as published' => [$title . '<designators><std_as_published/><std_as_published/></designators>' . $doi, false],
        ];
    }

    public function testNonstandardAndEmptyRecords(): void {
        $this->assertNull(parse_crossref_standard_metadata(null, self::DOI));
        $this->assertNull(parse_crossref_standard_metadata(new SimpleXMLElement('<doi_records/>'), self::DOI));
        $this->assertNull(parse_crossref_standard_metadata(new SimpleXMLElement('<doi_records><doi_record/></doi_records>'), self::DOI));
        $this->assertNull(parse_crossref_standard_metadata(new SimpleXMLElement('<doi_records><doi_record><crossref><standard/></crossref></doi_record></doi_records>'), self::DOI));
        $this->assertNull(parse_crossref_standard_metadata(new SimpleXMLElement('<doi_records><doi_record><crossref><journal/></crossref></doi_record></doi_records>'), self::DOI));
    }

    #[DataProvider('variantCases')]
    public function testIeeeVariant(string $variant, string $expected): void {
        $record = ['chapter' => 'IEEE Standard for Ethernet', 'designator' => '802.3-2022', 'variant' => $variant, 'publisher' => 'IEEE', 'isbn' => ''];
        $this->assertSame($expected, format_ieee_standard_metadata($record)['title'] ?? '');
    }

    /** @return array<string, array{string, string}> */
    public static function variantCases(): array {
        return [
            'none' => ['', 'IEEE Std 802.3-2022'],
            'complete' => ['IEEE Std 802.3-2022 (Revision of IEEE Std 802.3-2018)', 'IEEE Std 802.3-2022 (Revision of IEEE Std 802.3-2018)'],
            'premature closing' => ['IEEE Std 802.3-2022 (Revision ) ) (Other)', 'IEEE Std 802.3-2022'],
            'nested valid' => ['IEEE Std 802.3-2022 (Revision (2018))', 'IEEE Std 802.3-2022 (Revision (2018))'],
            'truncated' => ['IEEE Std 802.3-2022 (Revision of IEEE Std', 'IEEE Std 802.3-2022'],
            'different revision' => ['IEEE Std 802.3-2023 (Revision)', 'IEEE Std 802.3-2022'],
        ];
    }

    public function testAmbiguousIsbnAndYear(): void {
        $xml = self::record('<titles><title>IEEE Standard for Ethernet</title></titles>' .
            '<designators><std_as_published><std_designator>802.3-2022</std_designator></std_as_published></designators>' .
            '<doi_data><doi>' . self::DOI . '</doi></doi_data><isbn>9780262033848</isbn><isbn>9780306406157</isbn>' .
            '<publication_date><year>2022</year></publication_date>');
        $record = parse_crossref_standard_metadata($xml, self::DOI);
        $this->assertNotNull($record);
        $this->assertSame('', $record['isbn']);
        $this->assertSame('2022', $record['year'] ?? '');
    }

    #[DataProvider('dateMetadataCases')]
    public function testStandardDateMetadata(string $dates, string $expected): void {
        $xml = self::record('<titles><title>IEEE Standard for Ethernet</title></titles>' .
            '<designators><std_as_published><std_designator>802.3-2022</std_designator></std_as_published></designators>' .
            '<doi_data><doi>' . self::DOI . '</doi></doi_data>' . $dates);
        $record = parse_crossref_standard_metadata($xml, self::DOI);
        $this->assertNotNull($record);
        $this->assertSame($expected, $record['year'] ?? '');
    }

    /** @return array<string, array{string, string}> */
    public static function dateMetadataCases(): array {
        $approval = '<approval_date><month>5</month><day>13</day><year>2022</year></approval_date>';
        return [
            'IEEE approval date shape' => [$approval, '2022'],
            'matching dates' => [$approval . '<publication_date><year>2022</year></publication_date>', '2022'],
            'different dates' => [$approval . '<publication_date><year>2023</year></publication_date>', ''],
            'missing year' => ['<approval_date><month>5</month></approval_date>', ''],
            'duplicate year' => ['<approval_date><year>2022</year><year>2023</year></approval_date>', ''],
            'valid leap day' => ['<approval_date><year>2024</year><month>2</month><day>29</day></approval_date>', '2024'],
            'impossible leap day' => ['<approval_date><year>2023</year><month>2</month><day>29</day></approval_date>', ''],
            'day without month' => ['<approval_date><year>2022</year><day>5</day></approval_date>', ''],
            'duplicate month' => ['<approval_date><year>2022</year><month>5</month><month>6</month></approval_date>', ''],
            'zero month' => ['<approval_date><year>2022</year><month>0</month></approval_date>', ''],
            'empty month' => ['<approval_date><year>2022</year><month/></approval_date>', ''],
            'empty day' => ['<approval_date><year>2022</year><month>5</month><day/></approval_date>', ''],
            'invalid day masks valid publication' => [$approval . '<publication_date><year>2022</year><month>4</month><day>31</day></publication_date>', ''],
            'malformed year' => ['<approval_date><year>not a year</year></approval_date>', ''],
            'synthetic publisher fixture / year only publication' => ['<publication_date><year>2022</year></publication_date>', '2022'],
            'synthetic publisher fixture / month and year publication' => ['<publication_date><year>2022</year><month>12</month></publication_date>', '2022'],
            'synthetic publisher fixture / valid nonleap February' => ['<publication_date><year>2022</year><month>2</month><day>28</day></publication_date>', '2022'],
            'synthetic publisher fixture / duplicated approval records' => ['<approval_date><year>2022</year></approval_date><approval_date><year>2022</year></approval_date>', ''],
        ];
    }

    public function testInvalidAlternativeIsbnPreventsSelection(): void {
        $xml = self::record('<titles><title>IEEE Standard for Ethernet</title></titles>' .
            '<designators><std_as_published><std_designator>802.3-2022</std_designator></std_as_published></designators>' .
            '<doi_data><doi>' . self::DOI . '</doi></doi_data><isbn>9780262033848</isbn><isbn>bad</isbn>');
        $record = parse_crossref_standard_metadata($xml, self::DOI);
        $this->assertNotNull($record);
        $this->assertSame('', $record['isbn']);
    }

    #[DataProvider('invalidPublisherCases')]
    public function testIeeePublisherIdentity(string $publisher): void {
        $record = ['chapter' => 'IEEE Standard for Ethernet', 'designator' => '802.3-2022', 'variant' => '',
            'publisher' => $publisher, 'isbn' => ''];
        $this->assertNull(format_ieee_standard_metadata($record));
    }

    /** @return array<string, array{string}> */
    public static function invalidPublisherCases(): array {
        return ['different organization' => ['Other Standards Organization'], 'error page' => ['403 Forbidden'],
            'ASTM' => ['ASTM International'], 'malformed markup' => ['{{IEEE}}']];
    }

    public function testMalformedDateIsNotMissingDate(): void {
        $fields = '<titles><title>IEEE Standard for Ethernet</title></titles>' .
            '<designators><std_as_published><std_designator>802.3-2022</std_designator></std_as_published></designators>' .
            '<doi_data><doi>' . self::DOI . '</doi></doi_data>';
        $missing = parse_crossref_standard_metadata(self::record($fields), self::DOI);
        $invalid = parse_crossref_standard_metadata(self::record($fields . '<approval_date><year>2022</year><month>13</month></approval_date>'), self::DOI);
        $this->assertNotNull(format_ieee_standard_metadata($missing));
        $this->assertNull(format_ieee_standard_metadata($invalid));
        $this->assertSame('', parse_crossref_standard_metadata(self::record($fields . '<isbn/><isbn>9781504487252</isbn>'), self::DOI)['isbn'] ?? '');
    }

    #[DataProvider('calendarCases')]
    public function testCitationCalendar(string $date, bool $valid): void {
        $this->assertSame($valid, crossref_standard_calendar_date_valid($date));
    }

    /** @return array<string, array{string, bool}> */
    public static function calendarCases(): array {
        return ['leap' => ['2024-02-29', true], 'not leap' => ['2023-02-29', false], 'bad day' => ['2022-04-31', false],
            'bad month' => ['2022-13', false], 'month only' => ['2022-03', true], 'slash' => ['2022/02/30', false],
            'year only' => ['2022', true], 'textual' => ['May 2022', true]];
    }

    public function testRegistrationYearIsNotEditionYear(): void {
        $fields = '<titles><title>IEEE Standard for Ethernet</title></titles>' .
            '<designators><std_as_published><std_designator>802.3-2018</std_designator></std_as_published></designators>' .
            '<doi_data><doi>' . self::DOI . '</doi></doi_data><approval_date><year>2018</year></approval_date>';
        $this->assertSame('IEEE Std 802.3-2018', format_ieee_standard_metadata(parse_crossref_standard_metadata(self::record($fields), self::DOI))['title'] ?? '');
    }

    #[DataProvider('conflictingIeeeCitationCases')]
    public function testExistingBadStandardDataIsPreserved(string $extra): void {
        $template = $this->make_citation('{{cite book|title=IEEE Std 802.3-2022|doi=' . self::DOI . $extra . '}}');
        $before = $template->parsed_text();
        apply_ieee_standard($template, self::DOI, ['chapter' => 'IEEE Standard for Ethernet', 'designation' => 'IEEE Std 802.3-2022',
            'title' => 'IEEE Std 802.3-2022', 'publisher' => 'IEEE', 'isbn' => '9781504487252', 'year' => '2022']);
        $this->assertSame($before, $template->parsed_text());
    }

    /** @return array<string, array{string}> */
    public static function conflictingIeeeCitationCases(): array {
        return ['wrong publisher' => ['|publisher=Other'], 'wrong chapter' => ['|chapter=Other standard'],
            'invalid ISBN' => ['|isbn=9781504487250'], 'different valid ISBN' => ['|isbn=9780262033848'],
            'wrong date' => ['|date=2021'], 'invalid date' => ['|date=2022-02-30'], 'incompatible periodical' => ['|journal=Other Journal']];
    }

    public function testVerifiedIeeeBookEnrichment(): void {
        $template = $this->make_citation('{{cite book|title=IEEE Std 802.3-2022|doi=' . self::DOI . '|date=2022}}');
        apply_ieee_standard($template, self::DOI, ['chapter' => 'IEEE Standard for Ethernet', 'designation' => 'IEEE Std 802.3-2022',
            'title' => 'IEEE Std 802.3-2022', 'publisher' => 'IEEE', 'isbn' => '9781504487252', 'year' => '2022']);
        $this->assertSame('IEEE Standard for Ethernet', $template->get('chapter'));
        $this->assertSame('IEEE', $template->get('publisher'));
        $this->assertSame(crossref_proceedings_isbn_key('9781504487252'), crossref_proceedings_isbn_key($template->get('isbn')));
    }

    #[DataProvider('malformedCitationExpansion')]
    public function testMalformedCitationExpansion(string $extra): void {
        $template = $this->make_citation('{{cite book|title=IEEE Std 802.3-2022|doi=' . self::DOI . $extra . '}}');
        $before = $template->parsed_text();
        apply_ieee_standard($template, self::DOI, ['chapter' => 'IEEE Standard for Ethernet',
            'designation' => 'IEEE Std 802.3-2022', 'title' => 'IEEE Std 802.3-2022',
            'publisher' => 'IEEE', 'isbn' => '9781504487252', 'year' => '2022']);
        $this->assertSame($before, $template->parsed_text());
    }

    /** @return array<string, array{string}> */
    public static function malformedCitationExpansion(): array {
        return [
            '|date=2022-00' => ['|date=2022-00'],
            '|publication-date=2022-04-31' => ['|publication-date=2022-04-31'],
            '|year=2022-13' => ['|year=2022-13'],
            '|isbn=not-an-isbn' => ['|isbn=not-an-isbn'],
            '|date=2022/2/0' => ['|date=2022/2/0'],
        ];
    }

    #[DataProvider('conflictingAliasExpansion')]
    public function testConflictingAliasExpansion(string $extra): void {
        $template = $this->make_citation('{{cite book|title=IEEE Std 802.3-2022|doi=' . self::DOI . $extra . '}}');
        $before = $template->parsed_text();
        apply_ieee_standard($template, self::DOI, ['chapter' => 'IEEE Standard for Ethernet',
            'designation' => 'IEEE Std 802.3-2022', 'title' => 'IEEE Std 802.3-2022',
            'publisher' => 'IEEE', 'isbn' => '9781504487252', 'year' => '2022']);
        $this->assertSame($before, $template->parsed_text());
    }

    /** @return array<string, array{string}> */
    public static function conflictingAliasExpansion(): array {
        return [
            '|contribution=Different standard' => ['|contribution=Different standard'],
            '|script-chapter=Different standard' => ['|script-chapter=Different standard'],
            '|publication-date=2021' => ['|publication-date=2021'],
            '|ISBN13=9780262033848' => ['|ISBN13=9780262033848'],
        ];
    }

    #[DataProvider('rollbackExpansion')]
    public function testRollbackExpansion(string $extra): void {
        $template = $this->make_citation('{{cite book|title=IEEE Std 802.3-2022|doi=' . self::DOI . $extra . '}}');
        $before = $template->parsed_text();
        apply_ieee_standard($template, self::DOI, ['chapter' => 'IEEE Standard for Ethernet',
            'designation' => 'IEEE Std 802.3-2022', 'title' => 'IEEE Std 802.3-2022',
            'publisher' => 'IEEE', 'isbn' => '9781504487252', 'year' => '2022']);
        $this->assertSame('cite book', $template->wikiname());
        $this->assertSame($before, $template->parsed_text());
    }

    /** @return array<string, array{string}> */
    public static function rollbackExpansion(): array {
        return [
            '|issue=7' => ['|issue=7'],
            '|issn=1234-5678' => ['|issn=1234-5678'],
            '|eissn=1234-5678' => ['|eissn=1234-5678'],
            '|work=Other' => ['|work=Other'],
            '|periodical=Other' => ['|periodical=Other'],
            '|chapter=Wrong chapter' => ['|chapter=Wrong chapter'],
            '|publisher=ASTM International' => ['|publisher=ASTM International'],
            '|isbn=9780306406157' => ['|isbn=9780306406157'],
        ];
    }
}
