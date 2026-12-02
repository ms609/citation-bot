<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class TextToolsCoverageTest extends testBaseClass {

    public function testWikifyExternalTextWrapsUnsupportedMathTables(): void {
        $this->assertSame(
            '<nowiki><mtable>x</mtable></nowiki>',
            wikify_external_text('<mtable>x</mtable>')
        );
    }

    public function testSanitizeStringCanonicalizesScienceJournalName(): void {
        $this->assertSame('Science', sanitize_string(' Science (New York, N.Y.) '));
    }

    public function testStraightenQuotesHandlesMatchingOuterGuillemets(): void {
        $this->assertSame('Â«inner Â» sameÂ«', straighten_quotes('Â«inner Â» sameÂ«', false));
    }

    public function testTitleCapitalizationCoversSpecialCases(): void {
        $this->assertSame("Ac's", title_capitalization("AC'S", true));
        $this->assertSame('This ppm Code', title_capitalization('This PPM Code', true));
        $this->assertSame('This-ppm, Code', title_capitalization('This-PPM, Code', true));
        $this->assertSame('Journal Series A Notes', title_capitalization('Journal Series a Notes', true));
        $this->assertSame(
            'Bronze Age Class A Cauldrons: Typology, Origins and Chronology',
            title_capitalization(
                'Bronze Age Class A Cauldrons: Typology, Origins and Chronology',
                true
            )
        );
        $this->assertSame(
            'Bronze Age Class a Cauldrons',
            title_capitalization('Bronze Age Class a Cauldrons', true)
        );
        $this->assertSame('netWorker', title_capitalization('NetWorker', true));
        $this->assertSame('MELUS', title_capitalization('Melus', true));
    }

    public function testTidyDatePadsSingleDigitSlashDates(): void {
        $this->assertSame('2011-01-30', tidy_date('30/1/2011'));
        $this->assertSame('2011-01-01', tidy_date('1/1/2011'));
    }

    public function testTidyDateRejectsImplausibleNumericYears(): void {
        $this->assertSame('', tidy_date('99999'));
        $this->assertSame('', tidy_date('00'));
    }

    public function testTidyDateExpandsOlderTwoDigitYear(): void {
        $this->assertSame('1999-04-29', tidy_date('07:30 , 04.29.99'));
    }

    public function testAddIsbnDashesFormatsTenDigitInput(): void {
        $this->assertSame('0-306-40615-2', addISBNdashes('0306406152'));
        $this->assertSame('9999999999999', addISBNdashes('9999999999999'));
    }

    public function testAddIsbnDashesRejectsMalformedNumericLookalikes(): void {
        $this->assertSame('123456789A', addISBNdashes('123456789A'));
        $this->assertSame('123456789012A', addISBNdashes('123456789012A'));
        $this->assertSame('ABCDEFGHIJ', addISBNdashes('ABCDEFGHIJ'));
    }

    public function testChangeIsbnRejectsMalformedTenDigitInput(): void {
        $this->assertSame('-123456789X', changeisbn10Toisbn13('-123456789X', 2007));
        $this->assertSame('12345X7890', changeisbn10Toisbn13('12345X7890', 2007));
    }

    public function testChangeIsbnConvertsUnicodeDashVariants(): void {
        // 0-306-40615-2 is the ISBN-10 form of 978-0-306-40615-7
        $this->assertSame('978-0-306-40615-7', changeisbn10Toisbn13('0-306-40615-2', 2010));
        // em dash, horizontal bar, en dash, figure dash, minus sign, Unicode hyphen
        foreach (["\u{2014}", "\u{2015}", "\u{2013}", "\u{2012}", "\u{2212}", "\u{2010}"] as $dash) {
            $this->assertSame(
                '978-0-306-40615-7',
                changeisbn10Toisbn13('0' . $dash . '306' . $dash . '40615' . $dash . '2', 2010)
            );
        }
    }

    public function testChangeIsbnDoesNotTreatQuestionMarkAsDash(): void {
        $this->assertSame('0?306?40615?2', changeisbn10Toisbn13('0?306?40615?2', 2010));
    }

    public function testRxivDoiFromIdPrefixesOnlyBareIdentifiers(): void {
        $this->assertSame('10.1101/123456', rxiv_doi_from_id('123456'));
        $this->assertSame('10.1101/2020.01.01.123456', rxiv_doi_from_id('2020.01.01.123456'));
        $this->assertSame('10.1101/2020.01.01.123456', rxiv_doi_from_id('10.1101/2020.01.01.123456'));
        $this->assertSame('10.64898/2025.01.01.123456', rxiv_doi_from_id('10.64898/2025.01.01.123456'));
    }

    public function testCleanVolumeRejectsMonthNames(): void {
        $this->assertSame('', clean_volume('November bananas'));
    }

    /**
     * @param array<mixed> $json
     */
    private function processDoiDate(
        array $json,
        string $citation = '{{cite journal}}'
    ): Template {
        $template = $this->make_citation($citation);
        process_doi_json($template, '10.1000/date-test', ['DOI' => '10.1000/date-test'] + $json);
        return $template;
    }

    private function processZoteroDate(
        mixed $date,
        int $accessDate = 0,
        string $citation = '{{cite web}}'
    ): Template {
        $template = $this->make_citation($citation);
        $response = json_encode(
            [
                (object) [
                    'title' => 'External API date test',
                    'itemType' => 'webpage',
                    'date' => $date,
                ],
            ],
            JSON_THROW_ON_ERROR
        );

        Zotero::process_zotero_response(
            $response,
            $template,
            'https://example.test/article',
            $accessDate
        );

        return $template;
    }

    public function testDoiDatePartsUsesIssuedYear(): void {
        $template = $this->processDoiDate([
            'issued' => ['date-parts' => [[2024, 6, 15]]],
            'created' => ['date-parts' => [[2023, 1, 1]]],
            'published-print' => ['date-parts' => [[2022, 1, 1]]],
        ]);

        $this->assertSame('2024', $template->get2('date'));
    }

    public function testDoiDatePartsFallsBackToCreatedWhenIssuedIsMissing(): void {
        $template = $this->processDoiDate([
            'created' => ['date-parts' => [[2023, 7, 4]]],
            'published-print' => ['date-parts' => [[2022, 1, 1]]],
        ]);

        $this->assertSame('2023', $template->get2('date'));
    }

    public function testDoiDatePartsFallsBackToCreatedWhenIssuedIsEmpty(): void {
        $template = $this->processDoiDate([
            'issued' => ['date-parts' => []],
            'created' => ['date-parts' => [[2023]]],
        ]);

        $this->assertSame('2023', $template->get2('date'));
    }

    public function testDoiDatePartsFallsBackToPublishedPrint(): void {
        $template = $this->processDoiDate([
            'issued' => ['date-parts' => []],
            'created' => ['date-parts' => [[]]],
            'published-print' => ['date-parts' => [[2022, 11, 30]]],
        ]);

        $this->assertSame('2022', $template->get2('date'));
    }

    public function testDoiDatePartsUsesFirstReturnedDateTuple(): void {
        $template = $this->processDoiDate([
            'issued' => ['date-parts' => [[2024, 6, 15], [2023, 1, 1]]],
        ]);

        $this->assertSame('2024', $template->get2('date'));
    }

    public function testDoiDatePartsRejectsMalformedStructuresWithoutThrowing(): void {
        $badValues = [
            ['issued' => '2024'],
            ['issued' => ['date-parts' => '2024']],
            ['issued' => ['date-parts' => []]],
            ['issued' => ['date-parts' => [[]]]],
            ['issued' => (object) ['date-parts' => [[2024]]]],
        ];

        foreach ($badValues as $json) {
            $template = $this->processDoiDate($json);
            $this->assertNull(
                $template->get2('year'),
                'Malformed external date structure unexpectedly produced a year'
            );
        }
    }

    public function testDoiDatePartsDoesNotOverwriteExistingYear(): void {
        $template = $this->processDoiDate(
            ['issued' => ['date-parts' => [[2024]]]],
            '{{cite journal|year=1999}}'
        );

        $this->assertSame('1999', $template->get2('year'));
    }

    public function testDoiDatePartsDoesNotAddYearWhenDateAlreadyExists(): void {
        $template = $this->processDoiDate(
            ['issued' => ['date-parts' => [[2024]]]],
            '{{cite journal|date=1999}}'
        );

        $this->assertSame('1999', $template->get2('date'));
        $this->assertNull($template->get2('year'));
    }

    public function testZoteroDateAcceptsStringDate(): void {
        $template = $this->processZoteroDate('2024-06-15');

        $this->assertSame('15 June 2024', $template->get2('date'));
    }

    public function testZoteroDateAcceptsIntegerYearFromExternalApi(): void {
        $template = $this->processZoteroDate(2024);

        $this->assertSame('2024', $template->get2('date'));
    }

    public function testZoteroDateRejectsNonScalarDateField(): void {
        $template = $this->processZoteroDate(['unexpected' => 'array']);

        $this->assertNull($template->get2('date'));
        $this->assertNull($template->get2('title'));
    }

    public function testZoteroDateIgnoresTooShortDateValue(): void {
        $template = $this->processZoteroDate('99');

        $this->assertNull($template->get2('date'));
    }

    public function testZoteroDateBeforeAccessDateIsAccepted(): void {
        $accessDate = (int) strtotime('2024-06-15');
        $template = $this->processZoteroDate('2024-06-14', $accessDate);

        $this->assertSame('14 June 2024', $template->get2('date'));
    }

    public function testZoteroDateEqualToAccessDateIsAccepted(): void {
        $accessDate = (int) strtotime('2024-06-15');
        $template = $this->processZoteroDate('2024-06-15', $accessDate);

        $this->assertSame('15 June 2024', $template->get2('date'));
    }

    public function testZoteroDateAfterAccessDateIsRejected(): void {
        $accessDate = (int) strtotime('2024-06-15');
        $template = $this->processZoteroDate('2024-06-16', $accessDate);

        $this->assertNull($template->get2('date'));
    }

    public function testZoteroPre1900DateUsesNormalDateTidying(): void {
        $template = $this->processZoteroDate('1800-02-03');

        $this->assertSame(tidy_date('1800-02-03'), $template->get2('date'));
    }

    public function testIsPlaceholderBibLocatorRecognizesTbaVariants(): void {
        $this->assertTrue(is_placeholder_bib_locator('TBA'));
        $this->assertTrue(is_placeholder_bib_locator('tba'));
        $this->assertTrue(is_placeholder_bib_locator(' TBD '));
        $this->assertTrue(is_placeholder_bib_locator('in press'));
        $this->assertFalse(is_placeholder_bib_locator('54'));
        $this->assertFalse(is_placeholder_bib_locator(''));
        $this->assertFalse(is_placeholder_bib_locator('TBA special issue'));
    }

}
