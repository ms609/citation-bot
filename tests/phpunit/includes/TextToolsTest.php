<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class TextToolsTest extends testBaseClass {

    public function testCapitalizationChecksMolecularAndCellularBiology(): void {
        new TestPage(); // Fill page name with test name for debugging
        $this->assertSame('Molecular and Cellular Biology', title_capitalization(title_case('Molecular and cellular biology'), true));
    }

    public function testCapitalizationChecksJournal(): void {
        $this->assertSame('z/Journal', title_capitalization(title_case('z/Journal'), true));
    }

    public function testCapitalizationChecksTheJournalOfJournals(): void {
        $this->assertSame('The Journal of Journals', title_capitalization('The Journal Of Journals', true));
    }

    public function testCapitalizationChecksJournalOfChemistry(): void {
        $this->assertSame('A Journal of Chemistry A', title_capitalization('A Journal of Chemistry A', true));
    }

    public function testCapitalizationChecksJournalOfChemistryJournalOfChemistry(): void {
        $this->assertSame('A Journal of Chemistry E', title_capitalization('A Journal of Chemistry E', true));
    }

    public function testCapitalizationCyrillicAnd(): void {
        $this->assertSame('Война и Мир', title_capitalization('ВОЙНА И МИР', true));
        $this->assertSame('Журнал Физической Химии и Техники', title_capitalization('ЖУРНАЛ ФИЗИЧЕСКОЙ ХИМИИ И ТЕХНИКИ', true));
    }

    public function testCapitalizationCyrillicAt(): void {
        $this->assertSame('Город у Моря', title_capitalization('ГОРОД У МОРЯ', true));
    }

    public function testCapitalizationCyrillicSmallWordsFirstAndLast(): void {
        // The first word and the last character keep their capital letter
        $this->assertSame('Человек и Закон У', title_capitalization('ЧЕЛОВЕК И ЗАКОН У', true));
        $this->assertSame('Человек И', title_capitalization('ЧЕЛОВЕК И', true));
        $this->assertSame('И Закон Человек', title_capitalization('И ЗАКОН ЧЕЛОВЕК', true));
    }

    public function testCapitalizationCyrillicLabelLettersKept(): void {
        // Single letters other than и and у are often labels (Hepatitis B, vitamin C) and stay capitalized
        $this->assertSame('Гепатит В и С', title_capitalization('ГЕПАТИТ В И С', true));
        $this->assertSame('Витамин С и Е В Пище', title_capitalization('ВИТАМИН С И Е В ПИЩЕ', true));
    }

    public function testCapitalizationCyrillicMixedCaseUntouched(): void {
        $this->assertSame('Город у моря', title_capitalization('Город у моря', true));
        $this->assertSame('Журнал физической химии и техники', title_capitalization('Журнал физической химии и техники', true));
    }

    public function testCapitalizationChecksThisJournal(): void {
        $this->assertSame('This a Journal', title_capitalization('THIS A JOURNAL', true));
    }

    public function testCapitalizationChecksThisJournalThisJournal(): void {
        $this->assertSame('This a Journal', title_capitalization('THIS A JOURNAL', true));
    }

    public function testCapitalizationChecksTitleCapitalization(): void {
        $this->assertSame("THIS 'A' JOURNAL mittEilUngen", title_capitalization("THIS `A` JOURNAL mittEilUngen", true));
    }

    public function testCapitalizationChecksJohsnonAndMe(): void {
        $this->assertSame('[Johsnon And me]', title_capitalization('[Johsnon And me]', true)); // Do not touch links
    }

    public function testCapitalizationChecksThisIsRobertWWW(): void {
        $this->assertSame('This is robert WWW', title_capitalization('This is robert www', true));
    }

    public function testCapitalizationKeepsMixedCaseGeneNames(): void {
        // rbcL, ndhF and trnK are gene names: deliberate mixed case must not be read as an acronym
        $this->assertSame('The rbcL gene and the matK gene', title_capitalization('The rbcL gene and the matK gene', true));
        $this->assertSame('Chloroplast rbcL, ndhF and trnK sequences', title_capitalization('Chloroplast rbcL, ndhF and trnK sequences', true));
        $this->assertSame('Phylogeny from the trnL-trnF region', title_capitalization('Phylogeny from the trnL-trnF region', true));
    }

    public function testCapitalizationStillUppercasesPlainConsonantAcronyms(): void {
        // The mixed-case exemption must not stop real acronyms from being fixed
        $this->assertSame('A study of HPLC and NMR in plants', title_capitalization('A study of hplc and nmr in plants', true));
        $this->assertSame('HPLC Analysis of Plants', title_capitalization('HPLC ANALYSIS OF PLANTS', true));
    }

    public function testIrCasePreservedInTitles(): void {
        $this->assertSame('Infrared IR Imaging', title_case('infrared IR imaging'));
        $this->assertSame('Science ir Society', title_case('science ir society'));
        $this->assertSame('Ir A Word', title_case('ir a word'));
        $this->assertSame('A Study of IR Sensors', title_capitalization(title_case('A study of IR sensors'), true));
        $this->assertSame('Science ir Society', title_capitalization(title_case('science ir society'), true));
    }

    public function testIrTitleCaseDoesNotChangeOtherWordsOrUrls(): void {
        $this->assertSame('Mirror First', title_case('mirror first'));
        $this->assertSame('Ir2 Example', title_case('ir2 example'));
        $this->assertSame('Iridium Is An Element', title_case('iridium is an element'));
        $this->assertSame('Ir A Word', title_case('Ir a word'));
        $this->assertSame('https://example.org/ir', title_case('https://example.org/ir'));
    }

    public function testCapitalizationKeepsSensuStrictoAbbreviation(): void {
        // "s. str." is an abbreviation, neither an acronym nor the end of a sentence
        $this->assertSame(
            'Phylogenetic Placement and Circumscription of Tribes Inuleae s. str. and Plucheeae (Asteraceae): Evidence from Sequences of Chloroplast Gene ndhF',
            title_capitalization('Phylogenetic Placement and Circumscription of Tribes Inuleae s. str. and Plucheeae (Asteraceae): Evidence from Sequences of Chloroplast Gene ndhF', true)
        );
        $this->assertSame('Phylogeny of the Inuleae s. str. in Europe', title_capitalization('Phylogeny of the Inuleae s. str. in Europe', true));
        $this->assertSame('Revision of the genus Foo s. l. and s. str.', title_capitalization('Revision of the genus Foo s. l. and s. str.', true));
        $this->assertSame('Revision of the genus Foo s.l. and s.str. in Europe', title_capitalization('Revision of the genus Foo s.l. and s.str. in Europe', true));
    }

    public function testCapitalizationKeepsStrAbbreviation(): void {
        $this->assertSame('Bakery str. and bridges', title_capitalization('Bakery str. and bridges', true));
    }

    public function testTitleHasMathMarkupFindsLiveTags(): void {
        $this->assertTrue(title_has_math_markup('The length of an <math>s</math>-increasing sequence of <math>r</math>-tuples'));
        $this->assertTrue(title_has_math_markup('Two quick proofs of <MATH display="inline">\sum k^3</MATH>'));
    }

    public function testTitleHasMathMarkupFindsPageProcessingPlaceholder(): void {
        // Page processing swaps <math> for a placeholder before any template sees the title
        $placeholder = sprintf(Mathematics::PLACEHOLDER_TEXT, '0');
        $this->assertTrue(title_has_math_markup('The length of an ' . $placeholder . '-increasing sequence of ' . sprintf(Mathematics::PLACEHOLDER_TEXT, '1') . '-tuples'));
        $this->assertTrue(title_has_math_markup(mb_strtolower($placeholder))); // Placeholders can get their case changed
    }

    public function testTitleHasMathMarkupIgnoresOtherTitles(): void {
        $this->assertFalse(title_has_math_markup(''));
        $this->assertFalse(title_has_math_markup('The length of an s-increasing sequence of r-tuples'));
        $this->assertFalse(title_has_math_markup("The length of an ''s'' -increasing sequence of ''r'' -tuples")); // Italic form from CrossRef is not math markup
        $this->assertFalse(title_has_math_markup('Water is H<sub>2</sub>O and <sup>13</sup>C is a carbon isotope'));
        $this->assertFalse(title_has_math_markup('A title with ' . sprintf(Chemistry::PLACEHOLDER_TEXT, '0') . ' in it'));
        $this->assertFalse(title_has_math_markup('Mathematics and mathematical methods')); // Word "math" without a tag
    }

    public function testCapitalizationStillCapitalizesAfterOrdinaryPeriods(): void {
        // The abbreviation exemptions must not turn off capitalization after a normal sentence end
        $this->assertSame('Lecture notes. A first course', title_capitalization('Lecture notes. a first course', true));
        $this->assertSame("John's. A note", title_capitalization("John's. a note", true));
    }

    public function testCapitalizationChecksThisIsRobertHttpEXAMPLECOMCASESENSITIVEPATH(): void {
        $this->assertSame('This is robert http://', title_capitalization('This is robert http://', true));
        $this->assertSame('HTTPS://EXAMPLE.COM/CASESENSITIVEPATH', title_capitalization('HTTPS://EXAMPLE.COM/CASESENSITIVEPATH', true));
    }

    public function testCapitalizationChecksThisIsRobertWwwThisIsRobertWww(): void {
        $this->assertSame('This is robert www.', title_capitalization('This is robert www.', true));
    }

    public function testCapitalizationChecksThisIsRobertWwwFirstVariant(): void {
        $this->assertSame('This is robert www-', title_capitalization('This is robert www-', true));
    }

    public function testCapitalizationChecksTheLasVegasTrip(): void {
        $this->assertSame('I the Las Vegas.  Trip.', title_capitalization('I the las Vegas.  Trip.', true));
    }

    public function testCapitalizationChecksTheLasVegasTripTheLasVegasTrip(): void {
        $this->assertSame('I the Las Vegas,  Trip.', title_capitalization('I the las Vegas,  Trip.', true));
    }

    public function testCapitalizationChecksTheLasVegasTripFirstVariant(): void {
        $this->assertSame('I the Las Vegas:  Trip.', title_capitalization('I the las Vegas:  Trip.', true));
    }

    public function testCapitalizationChecksTheLasVegasTripSecondVariant(): void {
        $this->assertSame('I the Las Vegas;  Trip.', title_capitalization('I the las Vegas;  Trip.', true));
    }

    public function testCapitalizationChecksTheLasVegasTripThirdVariant(): void {
        $this->assertSame('I the las Vegas...Trip.', title_capitalization('I the las Vegas...Trip.', true));
    }

    public function testCapitalizationChecksSAGEOpen(): void {
        $this->assertSame('SAGE Open', title_capitalization('Sage Open', true));
    }

    public function testCapitalizationChecksCATitleCapitalization(): void {
        $this->assertSame('CA', title_capitalization('Ca', true));
    }

    public function testCapitalizationChecksTheSeriesAndQu(): void {
        $this->assertSame('The Series A and B qu', title_capitalization('The Series a and b qu', true));
    }

    public function testCapitalizationChecksPENInternational(): void {
        $this->assertSame('PEN International', title_capitalization('Pen International', true));
    }

    public function testCapitalizationChecksTimeOff(): void {
        $this->assertSame('Time Off', title_capitalization('Time off', true));
    }

    public function testCapitalizationChecksITProfessional(): void {
        $this->assertSame('IT Professional', title_capitalization('It Professional', true));
    }

    public function testCapitalizationChecksJOM(): void {
        $this->assertSame('JOM', title_capitalization('Jom', true));
    }

    public function testFrenchCapitalizationChecksTitleCapitalizationTitleCase(): void {
        $this->assertSame("L'Aerotecnica", title_capitalization(title_case("L'Aerotecnica"), true));
    }

    public function testFrenchCapitalizationChecksEvaporationTitleCapitalizationTitleCase(): void {
        $this->assertSame("Phénomènes d'Évaporation d'Hydrologie", title_capitalization(title_case("Phénomènes d'Évaporation d’hydrologie"), true));
    }

    public function testFrenchCapitalizationChecksHydrologiePhenomenesHydrologieTitleCapitalization(): void {
        $this->assertSame("D'Hydrologie Phénomènes d'Évaporation d'Hydrologie l'Aerotecnica", title_capitalization("D'Hydrologie Phénomènes d&#x2019;Évaporation d&#8217;Hydrologie l&rsquo;Aerotecnica", true));
    }

    public function testITS(): void {
        $this->assertSame(                       "Keep case of its Its and ITS",
                            title_capitalization("Keep case of its Its and ITS", true));
        $this->assertSame(                       "ITS Keep case of its Its and ITS",
                            title_capitalization("ITS Keep case of its Its and ITS", true));
    }

    public function testTidyDateChecks2014Maanantai14Heinakuuta2014201204202012420(): void {
        new TestPage(); // Fill page name with test name for debugging
        $this->assertSame('2014', tidy_date('maanantai 14. heinäkuuta 2014'));
        $this->assertSame('2012-04-20', tidy_date('2012年4月20日 星期五'));
        $this->assertSame('2011-05-10', tidy_date('2011-05-10T06:34:00-0400'));
        $this->assertSame('2014-07-01', tidy_date('2014-07-01T23:50:00Z, 2014-07-01'));
        $this->assertSame('', tidy_date('۱۳۸۶/۱۰/۰۴ - ۱۱:۳۰'));
    }

    public function testTidyDateChecks201401240124201416010620111130(): void {
        new TestPage(); // Fill page name with test name for debugging
        $this->assertSame('2014-01-24', tidy_date('01/24/2014 16:01:06'));
        $this->assertSame('2011-11-30', tidy_date('30/11/2011 12:52:08'));
        $this->assertSame('2011', tidy_date('05/11/2011 12:52:08'));
        $this->assertSame('2011-11-11', tidy_date('11/11/2011 12:52:08'));
        $this->assertSame('2018-10-21', tidy_date('Date published (2018-10-21'));
        $this->assertSame('2008-04-29', tidy_date('07:30 , 04.29.08'));
    }

    public function testTidyDateChecks20161003TidyDate(): void {
        new TestPage(); // Fill page name with test name for debugging
        $this->assertSame('', tidy_date('-0001-11-30T00:00:00+00:00'));
        $this->assertSame('', tidy_date('22/22/2010'));  // That is not valid date code
        $this->assertSame('', tidy_date('The date is 88 but not three')); // Not a date, but has some numbers
        $this->assertSame('2016-10-03', tidy_date('3 October, 2016')); // evil comma
    }

    public function testTidyDateChecks22October199922September201999102220000922September22October1999(): void {
        new TestPage(); // Fill page name with test name for debugging
        $this->assertSame('22 October 1999 – 22 September 2000', tidy_date('1999-10-22 - 2000-09-22'));
        $this->assertSame('22 September – 22 October 1999', tidy_date('1999-09-22 - 1999-10-22'));
    }

    public function testTidyDateChecks19691231TidyDate(): void {
        new TestPage(); // Fill page name with test name for debugging
        $this->assertSame('', tidy_date('Invalid'));
        $this->assertSame('', tidy_date('1/1/0001'));
        $this->assertSame('', tidy_date('0001-01-01'));
        $this->assertSame('1969-12-31', tidy_date('1969-12-31'));
        $this->assertSame('', tidy_date('19xx'));
    }

    public function testTidyDateChecks19691231TidyDateTidyDate(): void {
        new TestPage(); // Fill page name with test name for debugging
        $this->assertSame('', tidy_date('2000 1999-1998'));
        $this->assertSame('1969-12-31', tidy_date('1969-12-31'));
        $this->assertSame('', tidy_date('0011-10-07'));
        $this->assertSame('', tidy_date('4444-10-07'));
    }

    public function testTidyDateStripsTimeAndTimezoneFromIsoTimestamp(): void {
        $this->assertSame('1999-09-09', tidy_date('1999-09-09T22:10:11+08:00'));
    }

    public function testTidyDatePreservesTheWrittenMonthAndYearAcrossTimezones(): void {
        $original_timezone = date_default_timezone_get();
        try {
            foreach (['UTC', 'Pacific/Honolulu', 'Pacific/Kiritimati'] as $timezone) {
                date_default_timezone_set($timezone);
                $this->assertSame('May 2020', tidy_date('May 2020 00:30 +1400'), $timezone);
                $this->assertSame('January 2020', tidy_date('2020-01 00:30 +1400'), $timezone);
                $this->assertSame('2020-01-01', tidy_date('2020-01-01T00:30:00+14:00'), $timezone);
            }
        } finally {
            date_default_timezone_set($original_timezone);
        }
    }

    public function testTidyDateChecks20011111Dafdsafsd20011111(): void {
        $this->assertSame('2001-11-11', tidy_date('dafdsafsd    2001-11-11'));
    }

    public function testTidyDateChecks200003273272000DafdsafsdDafdsafsd(): void {
        $this->assertSame('2000-03-27', tidy_date('3/27/2000 dafdsafsd dafdsafsd'));
    }

    public function testTidyDateChecks20000327Dafdsafsd3272000(): void {
        $this->assertSame('2000-03-27', tidy_date('dafdsafsd3/27/2000'));
    }

    public function testTidyDateChecksTidyDate(): void {
        $this->assertSame('', tidy_date('23--'));
    }

    public function testTidyDateReturnsOnlyYearForHistoricDate(): void {
        $this->assertSame('1800', tidy_date('3 Feb 1800'));
    }

    public function testTidyDateHandlesEarlyYearWithLeadingZero(): void {
        $this->assertSame('542', tidy_date('3 Feb 0542'));
    }

    public function testTidyDateChecksTidyDateTidyDate(): void {
        $this->assertSame('', tidy_date('-0003-10-22'));
    }

    public function testTidyDateRejectsSignedNegativeYears(): void {
        $this->assertSame('', tidy_date_inside('-0044'));
        $this->assertSame('', tidy_date('-1500'));
        $this->assertSame('', tidy_date('-1500-10-22'));
        $this->assertSame('', tidy_date('−1500-10-22'));
        $this->assertSame('', tidy_date('Date published (-1500'));
        $this->assertSame('1500', tidy_date('1500-10-22'));
    }

    public function testTidyDateComparesSlashComponentsNumerically(): void {
        $this->assertSame('2005-05-05', tidy_date_inside('5/05/2005'));
        $this->assertSame('2005-05-05', tidy_date_inside('05/5/2005'));
        $this->assertSame('2005-05-05', tidy_date_inside('5/5/2005'));
        $this->assertSame('2005', tidy_date_inside('5/06/2005'));
        $this->assertSame('2005', tidy_date_inside('0/00/2005'));
        $this->assertSame('2005', tidy_date_inside('0/0/2005'));
    }

    public function testTidyDateFutureRejectionChecks4Days(): void {
        new TestPage(); // Fill page name with test name for debugging
        // Event dates more than three days ahead should be rejected.
        $future_date = date('Y-m-d', strtotime('+4 days'));
        $this->assertSame('', tidy_date($future_date, false));
    }

    public function testTidyDateFutureRejectionChecks1Year(): void {
        // Access/archive event dates a year ahead should be rejected.
        $future_date = date('Y-m-d', strtotime('+1 year'));
        $this->assertSame('', tidy_date($future_date, false));
    }

    public function testTidyDateFutureAcceptanceDistinguishes2Days(): void {
        // Test date 2 days in the future (should be accepted)
        $two_days_future = date('Y-m-d', strtotime('+2 days'));
        $this->assertNotSame('', tidy_date($two_days_future));
    }

    public function testTidyDateCurrentAcceptance(): void {
        // Test current date (should be accepted)
        $current_date = date('Y-m-d');
        $this->assertNotSame('', tidy_date($current_date));
    }

    public function testTidyDatePastAcceptance(): void {
        // Test past date (should be accepted)
        $this->assertSame('2020-01-15', tidy_date('2020-01-15'));
    }

    public function testTidyDateMultipleFormats(): void {
        // Future publication dates are permitted in every recognized format.
        $expected = date('Y-m-d', strtotime('+1 year'));
        $this->assertSame($expected, tidy_date(date('j F Y', strtotime('+1 year'))));
        $this->assertSame($expected, tidy_date(date('F j, Y', strtotime('+1 year'))));
        $this->assertSame($expected, tidy_date(date('j M Y', strtotime('+1 year'))));

        // Past dates should be accepted and normalized to ISO format
        $this->assertSame('2020-01-15', tidy_date('15 January 2020'));  // UK format
        $this->assertSame('2020-01-15', tidy_date('January 15, 2020')); // US format
        $this->assertSame('2020-01-15', tidy_date('15 Jan 2020'));      // UK short
        $this->assertSame('2020-01-15', tidy_date('Jan 15, 2020'));     // US short
    }

    public function testRemoveComments(): void {
        new TestPage(); // Fill page name with test name for debugging
        $this->assertSame('ABC', remove_comments('A<!-- -->B# # # CITATION_BOT_PLACEHOLDER_COMMENT 33 # # #C'));
    }

    public function test_titles_are_dissimilar_LONG(): void {
        new TestPage(); // Fill page name with test name for debugging
        $big1 = "asdfgtrewxcvbnjy67rreffdsffdsgfbdfni goreinagoidfhgaodusfhaoleghwc89foxyehoif2faewaeifhajeowhf;oaiwehfa;ociboes;";
        $big1 = $big1 . $big1 . $big1 . $big1 . $big1;
        $big2 = $big1 . "X"; // stuff...X
        $big1 = $big1 . "Y"; // stuff...Y
        $big3 = $big1 . $big1; // stuff...Xstuff...X
        $this->assertTrue(titles_are_similar($big1, $big2));
        $this->assertTrue(titles_are_dissimilar($big1, $big3));
    }

    public function test_titles_are_similar_ticks(): void {
        new TestPage(); // Fill page name with test name for debugging
        $this->assertSame('ejscriptgammaramshg', strip_diacritics('ɞɟɡɣɤɥɠ'));
        $this->assertTrue(titles_are_similar('ɞɟɡɣɤɥɠ', 'ejscriptgammaramshg'));
    }

    public function test_titles_are_similar_series(): void {
        new TestPage(); // Fill page name with test name for debugging
        $this->assertTrue(titles_are_similar('ABC  (clifton, n j ) ', 'ABC  '));
    }

    public function test_titles_are_similar_junk(): void {
        new TestPage(); // Fill page name with test name for debugging
        $this->assertTrue(titles_are_similar('DSFrHdseyJhgdtyhTSFDhge5safdsfasdfa', '��D��S��F��r��H��d��s��e��y��J��h��g��d��t��y��h��T��S��F��D��h��g��e��5��s��a��f��d��s��f��a��s��d��f��a��'));
    }

    public function test_titles_are_similar_junkRejectsEulerianNumbers(): void {
        $x = 'Eulerian Numbers';
        $this->assertFalse(str_i_same($x, $x));
    }

    public function test_chapters_are_simple(): void {
        $this->assertSame('zbcder', titles_simple('Chapter 3 - Zbcder'));
    }

    public function testTitlesSimpleNormalizesConnectorsBeforeWhitespaceRemoval(): void {
        $and = titles_simple('Cats and Dogs and Birds');
        $this->assertSame($and, titles_simple('Cats & Dogs & Birds'));
        $this->assertSame($and, titles_simple('Cats / Dogs / Birds'));
    }

    public function testTitlesSimpleStripsTrailingEdition(): void {
        $this->assertSame('exampletitle', titles_simple('Example Title (Third Edition)'));
    }

    public function testArrowAreQuotesChecksThisThat(): void {
        $text = "This » That";
        $this->assertSame($text, straighten_quotes($text, true));
    }

    public function testArrowAreQuotesChecksSpecialInput(): void {
        $text = "X«Y»Z";
        $this->assertSame('X"Y"Z', straighten_quotes($text, true));
    }

    public function testArrowAreQuotesChecksThisThatThisThat(): void {
        $text = "This › That";
        $this->assertSame($text, straighten_quotes($text, true));
    }

    public function testArrowAreQuotesChecksSpecialInputFirstVariant(): void {
        $text = "X‹Y›Z";
        $this->assertSame("X'Y'Z", straighten_quotes($text, true));
    }

    public function testSingleAngleQuoteEntities(): void {
        $this->assertSame("X'Y'Z", straighten_quotes('X&lsaquo;Y&rsaquo;Z', true));
    }

    public function testArrowAreQuotesChecksThisThatFirstVariant(): void {
        $text = "This » That";
        $this->assertSame($text, straighten_quotes($text, false));
    }

    public function testArrowAreQuotesChecksSpecialInputSecondVariant(): void {
        $text = "X«Y»Z";
        $this->assertSame($text, straighten_quotes($text, false));
    }

    public function testArrowAreQuotesChecksThisThatSecondVariant(): void {
        $text = "This › That";
        $this->assertSame($text, straighten_quotes($text, false));
    }

    public function testArrowAreQuotesChecksSpecialInputThirdVariant(): void {
        $text = "X‹Y›Z";
        $this->assertSame("X'Y'Z", straighten_quotes($text, false));
    }

    public function testArrowAreQuotesChecksSpecialInputFourthVariant(): void {
        $text = "«XY»Z";
        $this->assertSame($text, straighten_quotes($text, false));
    }

    public function testArrowAreQuotesChecksSpecialInputFifthVariant(): void {
        $text = "«XY»Z";
        $this->assertSame('"XY"Z', straighten_quotes($text, true));
    }

    public function testArrowAreQuotesChecksSpecialInputSixthVariant(): void {
        $text = "«Y»";
        $this->assertSame('"Y"', straighten_quotes($text, true));
    }

    public function testArrowAreQuotesChecksSpecialInputSeventhVariant(): void {
        $text = "‹Y›";
        $this->assertSame("'Y'", straighten_quotes($text, true));
    }

    public function testArrowAreQuotesChecksSpecialInputEighthVariant(): void {
        $text = "«Y»";
        $this->assertSame('"Y"', straighten_quotes($text, false));
    }

    public function testArrowAreQuotesChecksSpecialInputNinthVariant(): void {
        $text = "‹Y›";
        $this->assertSame("'Y'", straighten_quotes($text, false));
    }

    public function testArrowAreQuotesChecksLastronauteDuVoxPopDeGuyNant(): void {
        new TestPage(); // Fill page name with test name for debugging
        $text = '«Lastronaute» du vox pop de Guy Nantel était candidat aux élections fédérales... et a perdu';
        $this->assertSame($text, straighten_quotes($text, false));
    }

    public function testArrowAreQuotesChecksLastronauteDuVoxPopDeGuyNantLastronaute(): void {
        $text = '«Lastronaute» du vox pop de Guy Nantel était candidat aux élections fédérales... et a perdu';
        $this->assertSame('"Lastronaute" du vox pop de Guy Nantel était candidat aux élections fédérales... et a perdu', straighten_quotes($text, true));
    }

    public function testC1QuoteNormalization(): void {
        // Raw C1 bytes normalized to ASCII quotes
        $this->assertSame("'smart' and \"test\"", straighten_quotes("\x91smart\x92 and \x93test\x94", true));
        $this->assertSame("'test'", straighten_quotes("\x91test\x92", false));
        $this->assertSame("Text 'with C1' bytes", normalize_c1_quotes("Text \x91with C1\x92 bytes"));
    }

    public function testC1NormalizationPreservesOtherInvalidBytes(): void {
        $dash = "A\x96B";
        $accent = "caf\xE9";
        $mixed = "Déjà \x96 vu";

        $this->assertSame($dash, normalize_c1_quotes($dash));
        $this->assertSame($accent, normalize_c1_quotes($accent));
        $this->assertSame($mixed, normalize_c1_quotes($mixed));
        $this->assertSame($mixed, straighten_quotes($mixed, true));
    }

    public function testC1PreservesValidUTF8(): void {
        // Valid UTF-8 multibyte sequences preserved (en-dashes, CJK, accented chars)
        $this->assertSame("Hartree–Fock Method", straighten_quotes("Hartree–Fock Method", true));
        $this->assertSame("大学における研究", straighten_quotes("大学における研究", true));
        $this->assertSame("ÑÒÓÔ", straighten_quotes("ÑÒÓÔ", true));
    }

    public function testUnicodeNormalizationCanonicalEquivalence(): void {
        $decomposed = "Cafe\u{0301} Society";

        $this->assertSame('Café Society', normalize_unicode_nfc($decomposed));
        $this->assertSame('Cafe Society', strip_diacritics($decomposed));
        $this->assertTrue(titles_are_similar('Café Society', $decomposed));
        $this->assertFalse(titles_are_dissimilar('Café Society', $decomposed));
    }

    public function testUnicodeLevenshteinCountsCodePoints(): void {
        $this->assertSame(1, unicode_levenshtein('東京大学', '東京大學'));
        $this->assertSame(0, unicode_levenshtein('Ελλάδα', 'Ελλάδα'));
    }

    public function testUnicodeNormalizerDependencyIsAvailable(): void {
        $this->assertTrue(class_exists(Normalizer::class));
    }

    public function testUnicodeLevenshteinNormalizesCanonicalEquivalents(): void {
        $this->assertSame(
            0,
            unicode_levenshtein('é', "e\u{0301}")
        );
        $this->assertSame(
            0,
            unicode_levenshtein('Café Society', "Cafe\u{0301} Society")
        );
    }

    public function testUnicodeLevenshteinHandlesMultibyteEdits(): void {
        $this->assertSame(1, unicode_levenshtein('A😀B', 'A😃B'));
        $this->assertSame(1, unicode_levenshtein('東京大学', '東京大学院'));
        $this->assertSame(3, unicode_levenshtein('', '東京a'));
        $this->assertSame(3, unicode_levenshtein('東京a', ''));
    }

    public function testUnicodeLevenshteinIsSymmetric(): void {
        $left = 'Café 東京';
        $right = "Cafe\u{0301} 京都";

        $this->assertSame(
            unicode_levenshtein($left, $right),
            unicode_levenshtein($right, $left)
        );
    }

    public function testUnicodeLevenshteinNormalizesBeforeCountingDifference(): void {
        $this->assertSame(
            1,
            unicode_levenshtein("Cafe\u{0301}", 'Cafè')
        );
    }

    public function testUnicodeLevenshteinFallsBackForInvalidUtf8(): void {
        $this->assertSame(1, unicode_levenshtein("\xFFa", "\xFEa"));
    }

    public function testUnicodeLevenshteinNormalizesHangulJamoComposition(): void {
        $decomposed = "\u{1100}\u{1161}";
        $this->assertSame(0, unicode_levenshtein($decomposed, '가'));
    }

    public function testUnicodeLevenshteinCountsOneEditInsideEmojiZwjSequence(): void {
        $this->assertSame(1, unicode_levenshtein('👩‍🔬', '👨‍🔬'));
    }

    public function testC1EmptyString(): void {
        $this->assertSame('', straighten_quotes('', true));
        $this->assertSame('', normalize_c1_quotes(''));
    }

    public function testC1UnicodeControlChars(): void {
        // Unicode control characters U+0091-U+0094 normalized
        $this->assertSame("'dynamic-lanes'", normalize_c1_quotes("dynamic-lanes"));
        $this->assertSame('"test"', normalize_c1_quotes("test"));
    }

    /**
     * This MML code comes from a real CrossRef search of DOI 10.1016/j.newast.2009.05.001
     *
     * @todo - should do more than just give up and wrap in nowiki
     */
    public function testMathInTitleChecksSpecialInput(): void {
        $text_math = 'Spectroscopic analysis of the candidate <math><mrow>ß</mrow></math> Cephei star <math><mrow>s</mrow></math> Cas: Atmospheric characterization and line-profile variability';
        $this->assertSame($text_math, sanitize_string($text_math));
    }

    public function testMathInTitleChecksSpecialInputFirstVariant(): void {
        $text_math = 'Spectroscopic analysis of the candidate <math><mrow>ß</mrow></math> Cephei star <math><mrow>s</mrow></math> Cas: Atmospheric characterization and line-profile variability';
        // After MathML conversion, <mrow> tags are stripped, leaving just the content
        // Note: title_capitalization doesn't capitalize normal sentence case text, only ALL CAPS
        $expected = 'Spectroscopic analysis of the candidate <math>ß</math> Cephei star <math>s</math> Cas: Atmospheric characterization and line-profile variability';
        $this->assertSame($expected, wikify_external_text($text_math));
    }

    public function testMathInTitleChecksSi37GifElsevierComXmlXocsDtd3Org2001XMLSchema3Org2001XMLSchemaInstance(): void {
        $text_mml = 'Spectroscopic analysis of the candidate <mml:math altimg="si37.gif" overflow="scroll" xmlns:xocs="http://www.elsevier.com/xml/xocs/dtd" xmlns:xs="http://www.w3.org/2001/XMLSchema" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns="http://www.elsevier.com/xml/ja/dtd" xmlns:ja="http://www.elsevier.com/xml/ja/dtd" xmlns:mml="http://www.w3.org/1998/Math/MathML" xmlns:tb="http://www.elsevier.com/xml/common/table/dtd" xmlns:sb="http://www.elsevier.com/xml/common/struct-bib/dtd" xmlns:ce="http://www.elsevier.com/xml/common/dtd" xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:cals="http://www.elsevier.com/xml/common/cals/dtd"><mml:mrow><mml:mi>ß</mml:mi></mml:mrow></mml:math> Cephei star <mml:math altimg="si37.gif" overflow="scroll" xmlns:xocs="http://www.elsevier.com/xml/xocs/dtd" xmlns:xs="http://www.w3.org/2001/XMLSchema" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns="http://www.elsevier.com/xml/ja/dtd" xmlns:ja="http://www.elsevier.com/xml/ja/dtd" xmlns:mml="http://www.w3.org/1998/Math/MathML" xmlns:tb="http://www.elsevier.com/xml/common/table/dtd" xmlns:sb="http://www.elsevier.com/xml/common/struct-bib/dtd" xmlns:ce="http://www.elsevier.com/xml/common/dtd" xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:cals="http://www.elsevier.com/xml/common/cals/dtd"><mml:mrow><mml:mi>s</mml:mi></mml:mrow></mml:math> Cas: Atmospheric characterization and line-profile variability';
        // After MathML conversion, content is properly converted to LaTeX
        // Note: title_capitalization doesn't capitalize normal sentence case text, only ALL CAPS
        $expected = 'Spectroscopic analysis of the candidate <math>ß</math> Cephei star <math>s</math> Cas: Atmospheric characterization and line-profile variability';
        $this->assertSame($expected, wikify_external_text($text_mml));
    }

    public function testSingleDollarLatexInTitle(): void {
        // arXiv supplies LaTeX in single dollar signs; this must come out the same as $$...$$ and MathML do
        $text = 'A Candidate $z\sim10$ Galaxy Strongly Lensed into a Spatially Resolved Arc';
        $expected = 'A Candidate <math>z\sim10</math> Galaxy Strongly Lensed into a Spatially Resolved Arc';
        $this->assertSame($expected, wikify_external_text($text));
    }

    public function testSingleDollarLatexMatchesDoubleDollar(): void {
        $single = wikify_external_text('A Candidate $z\sim10$ Galaxy');
        $double = wikify_external_text('A Candidate $$z\sim10$$ Galaxy');
        $this->assertSame($double, $single);
    }

    public function testSingleDollarLatexMultipleSpans(): void {
        $text = 'Decay of $\alpha$ particles and $\beta$ particles';
        $expected = 'Decay of <math>\alpha</math> particles and <math>\beta</math> particles';
        $this->assertSame($expected, wikify_external_text($text));
    }

    public function testSingleDollarWithoutLatexCommandIsNotMath(): void {
        // Prices and similar text have no LaTeX command, so they must be left alone
        $result = wikify_external_text('A guide that costs $5 and then $10 more');
        $this->assertStringNotContainsString('<math>', $result);
        $this->assertStringContainsString('$5 and then $10', $result);
    }

    public function testSingleDollarNeedsNonSpaceEdges(): void {
        $result = wikify_external_text('Costs $ 5 \times 2 $ in total');
        $this->assertStringNotContainsString('<math>', $result);
    }

    public function testEscapedDollarIsNotMath(): void {
        $result = wikify_external_text('Paying \$5 for \alpha$ today');
        $this->assertStringNotContainsString('<math>', $result);
    }

    public function testMathTagSpacesAddedWhenMissing(): void {
        // Regression test: CrossRef sometimes omits the spaces between math markup and surrounding
        // text, e.g. "Using<math>...</math>Decays" instead of "Using <math>...</math> Decays".
        $input = 'Something<math>X</math>follows';
        $result = wikify_external_text($input);
        $this->assertStringContainsString('<math>X</math> follows', $result);
        $this->assertStringNotContainsString('<math>X</math>follows', $result);
        $this->assertStringContainsString('something <math>', mb_strtolower($result));
    }

    public function testMathTagExistingSpacesPreserved(): void {
        // Existing spaces around math tags must not be doubled.
        $input = 'Something <math>X</math> follows';
        $result = wikify_external_text($input);
        $this->assertStringNotContainsString('  <math>', $result);
        $this->assertStringNotContainsString('</math>  ', $result);
    }

    public function testMathTagNoSpaceBeforeDigit(): void {
        // A digit immediately after </math> does not need a separating space.
        // The closing-tag rule only applies to letters, so "math>2" stays unchanged.
        $input = '<math>X</math>2';
        $result = wikify_external_text($input);
        $this->assertStringNotContainsString('</math> 2', $result);
    }

    public function testURLInTitle(): void {
        $text = '[http://dfadfd]';
        $this->assertSame($text, sanitize_string($text));
    }

    public function testTrailingPeriodsChecksInThe(): void {
        $this->assertSame('In the X.Y.', wikify_external_text('In the X.Y.'));
    }

    public function testTrailingPeriodsChecksInTheInThe(): void {
        $this->assertSame('In the X. Y.', wikify_external_text('In the X. Y.'));
    }

    public function testTrailingPeriodsChecksInTheAnd(): void {
        $this->assertSame('In the X. And Y', wikify_external_text('In the X. and Y.'));
    }

    public function testTrailingPeriodsChecksSpecialInput(): void {
        $this->assertSame('A.B.C.', wikify_external_text('A.B.C.'));
    }

    public function testTrailingPeriodsChecksBlahy(): void {
        $this->assertSame('Blahy', wikify_external_text('Blahy.'));
    }

    public function testTrailingPeriodsChecksBlahyBlahy(): void {
        $this->assertSame('Blahy', wikify_external_text('Blahy............'));
    }

    public function testTrailingPeriodsChecksBlahyFirstVariant(): void {
        $this->assertSame('Blahy.', wikify_external_text('Blahy....... ....'));
    }

    public function testTrailingPeriodsChecksDfadsfdsHoser(): void {
        $this->assertSame('Dfadsfds Hoser......', wikify_external_text('Dfadsfds Hoser..... . .'));
    }

    public function testTrailingNbsp(): void {
        $this->assertSame('Dfadsfds', wikify_external_text('Dfadsfds&nbsp;'));
        $this->assertSame('Dfadsfds', wikify_external_text('Dfadsfds&amp;nbsp;'));
        $this->assertSame('Déjà vu', wikify_external_text("Déjà vu\u{00A0}"));
    }

    public function testItal(): void {
        $this->assertSame("''A''", wikify_external_text('<italics>A</italics>'));
    }

    public function testEm(): void {
        new TestPage(); // Fill page name with test name for debugging
        $this->assertSame("'''A'''", wikify_external_text('<Emphasis Type="Bold">A</Emphasis>'));
    }

    public function testEmChecksSpecialInput(): void {
        $this->assertSame("''A''", wikify_external_text('<em>A</em>'));
    }

    public function testEmIt(): void {
        $this->assertSame("''A''", wikify_external_text('<Emphasis Type="Italic">A</Emphasis>'));
    }

    public function testDollarMath(): void {
        $this->assertSame("<math>Abs</math>", wikify_external_text('$$Abs$$'));
    }

    public function testBrackets(): void {
        $this->assertSame("ABC", remove_brackets('{}{}{A[][][][][]B()(){}[]][][[][C][][][[()()'));
    }

    public function testStrong(): void {
        $this->assertSame('A new genus and two new species of Apomecynini, a new species of Desmiphorini, and new records in Lamiinae and Disteniidae (Coleoptera)', wikify_external_text('. <strong>A new genus and two new species of Apomecynini, a new species of Desmiphorini, and new records in Lamiinae and Disteniidae (Coleoptera)</strong>.'));
    }

    /** The X prevents first character caps */
    public function testCapitalization_lots_more(): void { // Double check that constants are in order when we sort - paranoid
        new TestPage(); // Fill page name with test name for debugging
        $this->assertSame('X BJPsych', title_capitalization(title_case('X Bjpsych'), true));
        $this->assertSame('X delle', title_capitalization(title_case('X delle'), true));
        $this->assertSame('X IEEE', title_capitalization(title_case('X Ieee'), true));
        $this->assertSame('X NASA', title_capitalization(title_case('X Nasa'), true));
        $this->assertSame('X over', title_capitalization(title_case('X Over'), true));
        $this->assertSame('X und', title_capitalization(title_case('X Und'), true));
        $this->assertSame('X within', title_capitalization(title_case('X Within'), true));
        $this->assertSame('X AAPS', title_capitalization(title_case('X Aaps'), true));
        $this->assertSame('X BJOG', title_capitalization(title_case('X Bjog'), true));
    }

    public function testCapitalizationAAAIACMAcronym(): void {
        // Journal title supplied in ALL CAPS should keep the AAAI/ACM acronyms
        $this->assertSame(
            'Proceedings of the AAAI/ACM Conference on AI, Ethics, and Society',
            title_capitalization('PROCEEDINGS OF THE AAAI/ACM CONFERENCE ON AI, ETHICS, AND SOCIETY', false)
        );
        // Production path: title_case() mangles the acronym, title_capitalization() must restore it
        $mangled = title_case('Proceedings of the AAAI/ACM Conference on AI, Ethics, and Society');
        $this->assertSame(
            'Proceedings of the AAAI/ACM Conference on AI, Ethics, and Society',
            title_capitalization($mangled, true)
        );
    }

    public function testCapitalization_lots_moreChecksNeuroforumEGEMs(): void {
        $this->assertSame('X e-Neuroforum', title_capitalization(title_case('X E-Neuroforum'), true));
        $this->assertSame('X eGEMs', title_capitalization(title_case('X Egems'), true));
        $this->assertSame('X eFood', title_capitalization(title_case('X Efood'), true));
        $this->assertSame('X eJHaem', title_capitalization(title_case('X Ejhaem'), true));
        $this->assertSame('X eNeuro', title_capitalization(title_case('X Eneuro'), true));
        $this->assertSame('X eVolo', title_capitalization(title_case('X EVolo'), true));
        $this->assertSame('X HannahArendt.net', title_capitalization(title_case('X hannaharendt.net'), true));
        $this->assertSame('X iJournal', title_capitalization(title_case('X IJournal'), true));
        $this->assertSame('X JABS : Journal of Applied Biological Sciences', title_capitalization(title_case('X Jabs : Journal of Applied Biological Sciences'), true));
    }

    public function testCapitalization_lots_moreChecksLaTrobeMERIP(): void {
        $this->assertSame('X La Trobe', title_capitalization(title_case('X La Trobe'), true));
        $this->assertSame('X MERIP', title_capitalization(title_case('X Merip'), true));
        $this->assertSame('X mSystems', title_capitalization(title_case('X MSystems'), true));
        $this->assertSame('X PhytoKeys', title_capitalization(title_case('X Phytokeys'), true));
        $this->assertSame('X PNAS', title_capitalization(title_case('X Pnas'), true));
    }

    public function testCapitalization_lots_moreChecksSrpArhCelokLekTimeOutLondon(): void {
        $this->assertSame('X Srp Arh Celok Lek', title_capitalization(title_case('X SRP Arh Celok Lek'), true));
        $this->assertSame('X Time Out London', title_capitalization(title_case('X Time out London'), true));
        $this->assertSame('X z/Journal', title_capitalization(title_case('X Z/journal'), true));
        $this->assertSame('X ZooKeys', title_capitalization(title_case('X zookeys'), true));
    }

    public function testCapitalization_lots_moreChecksWwwExampleComCaseSensitivePath(): void {
        $this->assertSame('Www', title_case('www'));
        $this->assertSame('www.', title_case('www.'));
        $this->assertSame('http://', title_case('http://'));
        $this->assertSame('https://example.com/CaseSensitivePath', title_case('https://example.com/CaseSensitivePath'));
        $this->assertSame('abx www-x', title_case('abx www-x'));
        $this->assertSame('Hello There', title_case('hello there'));
    }

    public function testCapitalization_lots_moreChecksTheDOSIsFaster(): void {
        $this->assertSame('The DOS is Faster', title_capitalization('The DOS is Faster', true));
        $this->assertSame('The dos is Faster', title_capitalization('The dos is Faster', true));
        $this->assertSame('The DoS is Faster', title_capitalization('The DoS is Faster', true));
        $this->assertSame('The dOs is Faster', title_capitalization('The dOs is Faster', true));
        $this->assertSame('The DOS Dos dOs is dos Faster', title_capitalization('The DOS Dos dOs is dos Faster', true));
        $this->assertSame('The DOS Dos dOs is dos Faster', title_capitalization('The DOS Dos dOs is dos Faster', false));
        $this->assertSame('DOS', title_capitalization('DOS', true));
        $this->assertSame('dos', title_capitalization('dos', true));
        $this->assertSame('DoS', title_capitalization('DoS', true));
        $this->assertSame('dOs', title_capitalization('dOs', true));
    }

    public function testCapitalization_lots_moreChecksAIDSBioScienceBioResources(): void {
        $this->assertSame('AIDS', title_capitalization('Aids', true));
        $this->assertSame('BioScience', title_capitalization('Bioscience', true));
        $this->assertSame('BioResources', title_capitalization('Bioresources', true));
        $this->assertSame('BioMedical Engineering OnLine', title_capitalization('Biomedical Engineering Online', true));
    }

    public function testCapitalizationASEG(): void {
        $this->assertSame('ASEG Extended Abstracts', title_capitalization(title_case('ASEG Extended Abstracts'), true));
    }

    public function testCapitalizationDeLaPlataCity(): void {
        // The city of La Plata keeps its capital L: it is part of the name
        $this->assertSame('Universidad Nacional de La Plata', title_capitalization('Universidad Nacional de La Plata', true));
        $this->assertSame('Universidad Nacional de La Plata', title_capitalization('UNIVERSIDAD NACIONAL DE LA PLATA', true));
        $this->assertSame('Universidad Nacional de La Plata', title_capitalization('Universidad Nacional De La Plata', true));
        $this->assertSame('Observatorio Astronómico de La Plata', title_capitalization('Observatorio Astronómico de La Plata', true));
        $this->assertSame('Anales del Museo de La Plata, Argentina', title_capitalization('Anales del Museo de La Plata, Argentina', true));
    }

    public function testCapitalizationDeLaPlataRiver(): void {
        // The river Río de la Plata has a lower-case "la"
        $this->assertSame('Río de la Plata', title_capitalization('Río de la Plata', true));
        $this->assertSame('Río de la Plata', title_capitalization('RÍO DE LA PLATA', true));
        $this->assertSame('Río de la Plata', title_capitalization('Río De La Plata', true));
        $this->assertSame('Rio de la Plata', title_capitalization('Rio de la Plata', true));
        $this->assertSame('Estuario del Río de la Plata', title_capitalization('ESTUARIO DEL RÍO DE LA PLATA', true));
        $this->assertSame('Río de la Plata, Argentina', title_capitalization('Río de la Plata, Argentina', true));
    }

    public function testRestorItalicsRegexChecksTitleDoi107717Peerj7240(): void {
        $text = "{{cite journal|doi=10.7717/peerj.7240 }}";
        $template = $this->process_citation($text);
        $this->assertSame("''Ngwevu intloko'': A new early sauropodomorph dinosaur from the Lower Jurassic Elliot Formation of South Africa and comments on cranial ontogeny in ''Massospondylus carinatus''", $template->get2('title'));
    }

    public function testRestorItalicsRegexChecksTitleDoi107717Peerj4224(): void {
        $text = "{{cite journal|doi=10.7717/peerj.4224 }}";
        $template = $this->process_citation($text);
        $this->assertSame("A revised cranial description of ''Massospondylus carinatus'' Owen (Dinosauria: Sauropodomorpha) based on computed tomographic scans and a review of cranial characters for basal Sauropodomorpha", $template->get2('title'));
    }

    public function testVariousEncodesChecksSpecialInput(): void {
        $test = "ショッピング";
        $decoded = smart_decode($test, 'UTF-8', '');
        $this->assertSame($test, $decoded);
    }

    public function testSmartDecodeUsesRequestedThaiEncodingForJapaneseInput(): void {
        $test = "ショッピング";
        $decoded = smart_decode($test, "iso-8859-11", '');
        $this->assertSame('ใทใงใใใณใฐ', $decoded); // Clearly random junk
    }

    public function testSmartDecodeNormalizesUppercaseIsoEncoding(): void {
        $encoded = urldecode('Fran%E7ois');
        $this->assertSame('François', smart_decode($encoded, 'ISO-8859-1', ''));
    }

    public function testConvertToUtf8PreservesValidJapaneseText(): void {
        $input = "\xe3\x82\xb7\xe3\x83\xa7\xe3\x83\x83\xe3\x83\x94\xe3\x83\xb3\xe3\x82\xb0";
        $sample = 'ショッピング';
        $decoded = convert_to_utf8($input);
        $this->assertSame($sample, $decoded);
    }

    public function testVariousEncodesChecksIso88591(): void {
        $sample = "2xSP!#$%&'()*+,-./3x0123456789:;<=>?4x@ABCDEFGHIJKLMNO5xPQRSTUVWXYZ[\]^_6x`abcdefghijklmno7xpqrstuvwxyz{|}~8x9xAxNBSP¡¢£¤¥¦§¨©ª«¬SHY®¯Bx°±²³´µ¶·¸¹º»¼½¾¿CxÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏDxÐÑÒÓÔÕÖ×ØÙÚÛÜÝÞßExàáâãäåæçèéêëìíîïFxðñòóôõö÷øùúûüýþÿ";
        $urlencoded_iso_8859_1 = '2xSP%21%23%24%25%26%27%28%29%2A%2B%2C-.%2F3x0123456789%3A%3B%3C%3D%3E%3F4x%40ABCDEFGHIJKLMNO5xPQRSTUVWXYZ%5B%5C%5D%5E_6x%60abcdefghijklmno7xpqrstuvwxyz%7B%7C%7D%7E8x9xAxNBSP%A1%A2%A3%A4%A5%A6%A7%A8%A9%AA%AB%ACSHY%AE%AFBx%B0%B1%B2%B3%B4%B5%B6%B7%B8%B9%BA%BB%BC%BD%BE%BFCx%C0%C1%C2%C3%C4%C5%C6%C7%C8%C9%CA%CB%CC%CD%CE%CFDx%D0%D1%D2%D3%D4%D5%D6%D7%D8%D9%DA%DB%DC%DD%DE%DFEx%E0%E1%E2%E3%E4%E5%E6%E7%E8%E9%EA%EB%EC%ED%EE%EFFx%F0%F1%F2%F3%F4%F5%F6%F7%F8%F9%FA%FB%FC%FD%FE%FF';
        $decoded = mb_convert_encoding(urldecode($urlencoded_iso_8859_1), "UTF-8", "iso-8859-1");
        $this->assertSame($sample, $decoded);
    }

    public function testVariousEncodesChecksWINDOWS1252(): void {
        $test = "2xSP!#$%&'()*+,-./3x0123456789:;<=>?4x@ABCDEFGHIJKLMNO5xPQRSTUVWXYZ[\]^_6x`abcdefghijklmno7xpqrstuvwxyz{|}~8x9xAxNBSP¡¢£€20AC¥Š0160§š0161©ª«¬SHY®¯Bx°±²³Ž017Dµ¶·ž017E¹º»Œ0152œ0153Ÿ0178¿CxÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏDxÐÑÒÓÔÕÖ×ØÙÚÛÜÝÞßExàáâãäåæçèéêëìíîïFxðñòóôõö÷øùúûüýþÿ";
        $string_utf8_urlencoded = "2xSP%21%23%24%25%26%27%28%29%2A%2B%2C-.%2F3x0123456789%3A%3B%3C%3D%3E%3F4x%40ABCDEFGHIJKLMNO5xPQRSTUVWXYZ%5B%5C%5D%5E_6x%60abcdefghijklmno7xpqrstuvwxyz%7B%7C%7D%7E8x9xAxNBSP%C2%A1%C2%A2%C2%A3%E2%82%AC20AC%C2%A5%C5%A00160%C2%A7%C5%A10161%C2%A9%C2%AA%C2%AB%C2%ACSHY%C2%AE%C2%AFBx%C2%B0%C2%B1%C2%B2%C2%B3%C5%BD017D%C2%B5%C2%B6%C2%B7%C5%BE017E%C2%B9%C2%BA%C2%BB%C5%920152%C5%930153%C5%B80178%C2%BFCx%C3%80%C3%81%C3%82%C3%83%C3%84%C3%85%C3%86%C3%87%C3%88%C3%89%C3%8A%C3%8B%C3%8C%C3%8D%C3%8E%C3%8FDx%C3%90%C3%91%C3%92%C3%93%C3%94%C3%95%C3%96%C3%97%C3%98%C3%99%C3%9A%C3%9B%C3%9C%C3%9D%C3%9E%C3%9FEx%C3%A0%C3%A1%C3%A2%C3%A3%C3%A4%C3%A5%C3%A6%C3%A7%C3%A8%C3%A9%C3%AA%C3%AB%C3%AC%C3%AD%C3%AE%C3%AFFx%C3%B0%C3%B1%C3%B2%C3%B3%C3%B4%C3%B5%C3%B6%C3%B7%C3%B8%C3%B9%C3%BA%C3%BB%C3%BC%C3%BD%C3%BE%C3%BF";
        $string_utf8 = urldecode($string_utf8_urlencoded);
        $string_windows1252_urlencoded = "2xSP%21%23%24%25%26%27%28%29%2A%2B%2C-.%2F3x0123456789%3A%3B%3C%3D%3E%3F4x%40ABCDEFGHIJKLMNO5xPQRSTUVWXYZ%5B%5C%5D%5E_6x%60abcdefghijklmno7xpqrstuvwxyz%7B%7C%7D%7E8x9xAxNBSP%A1%A2%A3%8020AC%A5%8A0160%A7%9A0161%A9%AA%AB%ACSHY%AE%AFBx%B0%B1%B2%B3%8E017D%B5%B6%B7%9E017E%B9%BA%BB%8C0152%9C0153%9F0178%BFCx%C0%C1%C2%C3%C4%C5%C6%C7%C8%C9%CA%CB%CC%CD%CE%CFDx%D0%D1%D2%D3%D4%D5%D6%D7%D8%D9%DA%DB%DC%DD%DE%DFEx%E0%E1%E2%E3%E4%E5%E6%E7%E8%E9%EA%EB%EC%ED%EE%EFFx%F0%F1%F2%F3%F4%F5%F6%F7%F8%F9%FA%FB%FC%FD%FE%FF";
        $string_windows1252 = urldecode($string_windows1252_urlencoded);
        $string_windows1252_converted_to_utf8 = mb_convert_encoding($string_windows1252, "UTF-8", "WINDOWS-1252");
        $string_utf8_coverted_to_windows1252 = mb_convert_encoding($string_utf8, "WINDOWS-1252", "UTF-8");

        $this->assertSame($test, $string_utf8);
        $this->assertSame($test, $string_windows1252_converted_to_utf8);
        $this->assertSame($string_utf8_coverted_to_windows1252, $string_windows1252);
    }

    public function testVariousEncodesChecksISO2022JP(): void {
        $test = "ア イ ウ エ オ カ キ ク ケ コ ガ ギ グ ゲ ゴ サ シ ス セ ソ ザ ジ ズ ゼ ゾ タ チ ツ テ ト ダ ヂ ヅ デ ド ナ ニ ヌ ネ ノ ハ ヒ フ ヘ ホ バ ビ ブ ベ ボ パ ピ プ ペ ポ マ ミ ム メ モ ヤ ユ ヨ ラ リ ル レ ロ ワ ヰ ヱ ヲ";
        $this->assertSame($test, convert_to_utf8(mb_convert_encoding($test, "ISO-2022-JP", "UTF-8")));
    }

    public function testVariousEncodesChecksSpecialInputEUCCN(): void {
        $test = "说文解字简称说文是由东汉经学家文字学家许慎编著的语文工具书著作是中国最早的系统分析汉字字形和考究字源的语文辞书也是世界上最早的字典之说文解字内容共十五卷其中前十四卷为文字解说字头以小篆书写此书编著时首次对“六书做出了具体的解释逐字解释字体来源第十五卷为叙目记录汉字的产生发展功用结构等方面的问题以及作者创作的目的说文解字是最早的按部首编排的汉语字典全书共分个部首收字9353另有“重文即异体字个共10516字说文解字原书作于汉和帝永元十二年100到安帝建光元年（121年）宋太宗雍熙三年年宋太宗命徐铉句中正葛湍王惟恭等同校说文解字分成上下共三十卷奉敕雕版流布后代研究说文多以此版为蓝本如清代段玉裁注释本即用此版说文为底稿而加以注释[1]说文解字是科学文字学和文献语言学的奠基之作在中国语言学史上有重要的地位历代对于说文解字都有许多学者研究清朝时研究最为兴盛段玉裁的说文解字注朱骏声的说文通训定声桂馥的说文解字义证王筠的说文释例说文句读尤备推崇四人也获尊称为说文四大家";
        $this->assertSame($test, convert_to_utf8(mb_convert_encoding($test, "EUC-CN", "UTF-8")));
    }

    public function testVariousEncodesChecksSpecialInputEUCKR(): void {
        $test = "당신 이름이 무엇입니까 이름이 키얀인 어린 소년을 만나보세요. 그러나 그는 다른 많은 이름도 가지고 있습니다. 당신은 얼마나 많은 이름을 가지고 있습니까?";
        $this->assertSame($test, convert_to_utf8(mb_convert_encoding($test, "EUC-KR", "UTF-8")));
    }

    public function testVariousEncodesChecksSmartDecodeUtf8SigUserDefined(): void {
        $this->assertSame('', smart_decode('test', 'utf-8-sig', 'http'));
        $this->assertSame('', smart_decode('test', 'x-user-defined', 'http'));
    }

    public function testRomanNumbers(): void {
        $this->assertSame('MMCCCXXXI', numberToRomanRepresentation(2331));
    }

    public function testRestoreItalicsChecksBuitreraptorGonzalezorum(): void {
        $this->assertSame('Buitreraptor gonzalezorum', restore_italics('Buitreraptor gonzalezorum'));
    }

    public function testRestoreItalicsChecksBuitreraptorGonzalezorumCaBuitreraptorGonzalezorumX(): void {
        $this->assertSame("Ca ''Buitreraptor gonzalezorum'' X", restore_italics('CaBuitreraptor gonzalezorumX'));
    }

    public function testRestoreItalicsChecksBuitreraptorGonzalezorumXXXX(): void {
        $this->assertSame('Buitreraptor gonzalezorumXXXX', restore_italics('Buitreraptor gonzalezorumXXXX'));
    }

    public function testRestoreItalicsChecksTyrannotitanChubutensisRestoreItalics(): void {
        $this->assertSame("To a ''Tyrannotitan chubutensis''-", restore_italics("To aTyrannotitan chubutensis-"));
    }

    public function testCleanDatesChecksCleanDates(): void {
        new TestPage(); // Fill page name with test name for debugging
        $this->assertSame('', clean_dates(''));
    }

    public function testCleanDatesNormalizesMonthRangeDash(): void {
        $this->assertSame('April–May 1995', clean_dates('April-May 1995'));
    }

    public function testCleanDatesInsertsCommaBeforeYear(): void {
        $this->assertSame('December 7, 2023', clean_dates('December 7 2023'));
    }

    public function testCleanDatesChecks8December2022(): void {
        $this->assertSame('8 December 2022', clean_dates('8 December 2022.'));
    }

    public function testCleanDatesChecks8December202208December2022(): void {
        $this->assertSame('8 December 2022', clean_dates('08 December 2022'));
    }

    public function testCleanDatesChecksNovember21981MondayNovember21981(): void {
        $this->assertSame('November 2, 1981', clean_dates('Monday, November 2, 1981'));
    }

    public function testOur_mb_substr_replace(): void {
        $in = "ショッピング";
        $out = "ショッXング";
        $this->assertSame($out, mb_substr_replace($in, 'X', 3, 1));
    }

    public function testTitlesChecksAbCdEf(): void {
        $junk = "(ab)(cd) (ef)";
        $this->assertSame('(ab)(cd) (Ef)', title_capitalization($junk, true));
    }

    public function testTitlesChecksSpecialInput(): void {
        $junk = "ac's";
        $this->assertSame("Ac's", title_capitalization($junk, true));
    }

    public function testTitlesChecksThisDesDoggyDes(): void {
        $junk = "This Des Doggy Des";
        $this->assertSame("This des Doggy Des", title_capitalization($junk, true));
    }

    public function testTitlesChecksNowAndThen(): void {
        $junk = "Now and Then";
        $this->assertSame("Now and Then", title_capitalization($junk, true));
    }

    public function testTitleRomanChecksPartXVIDogs(): void {
        $junk = 'A Part xvi: Dogs';
        $this->assertSame('A Part XVI: Dogs', title_capitalization($junk, true));
    }

    public function testTitleRomanChecksPartXVIDogsPartXviDogs(): void {
        $junk = 'A Part xvi Dogs';
        $this->assertSame('A Part XVI Dogs', title_capitalization($junk, true));
    }

    public function testTitleRomanChecksDogsVII(): void {
        $junk = 'Dogs Vii';
        $this->assertSame('Dogs VII', title_capitalization($junk, true));
    }

    public function testTitleRomanChecksVIIDogs(): void {
        $junk = 'Vii: Dogs';
        $this->assertSame('VII: Dogs', title_capitalization($junk, true));
    }

    public function testTitleProc(): void {
        $junk = 'This is Proceedings a Dog';
        $this->assertSame('This is Proceedings A Dog', title_capitalization($junk, true));
    }

    public function testTitleVar(): void {
        $junk = 'This is var. abc';
        $this->assertSame('This is var. abc', title_capitalization($junk, true));
    }

    public function testTitlePPM(): void {
        $junk = 'This PPM Code';
        $this->assertSame('This ppm Code', title_capitalization($junk, true));
    }

    public function testStringEquSer(): void {
        $s1 = 'advances in anatomy embryology and cell biology';
        $s2 = 'adv anat embryol cell biol';
        $this->assertTrue(str_equivalent($s1, $s2));
    }

    public function testRubbishISBN(): void {
        $junk = "12342";
        $this->assertSame($junk, addISBNdashes($junk));
    }

    public function testCleanDatesXtraChecksDateFebruary2000DateFebruARY2000(): void {
        $text = '{{cite journal|date=FebruARY 2000}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('February 2000', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDate18002000Date18002000(): void {
        $text = '{{cite journal|date=1800-2000}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('1800–2000', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDateJanuaryFebruary2001DateJanuaryFEBRUARY2001(): void {
        $text = '{{cite journal|date=January-FEBRUARY 2001}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('January–February 2001', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDateJanuary1999February2000DateJanuary1999February2000(): void {
        $text = '{{cite journal|date=January 1999-February 2000}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('January 1999 – February 2000', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDateSpring2000DateSpring2000(): void {
        $text = '{{cite journal|date=Spring, 2000}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('Spring 2000', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDateMay32000DateMay032000(): void {
        $text = '{{cite journal|date=May 03 2000}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('May 3, 2000', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDateMay32000DateMay032000CiteJournalDateMay032000(): void {
        $text = '{{cite journal|date=May 03, 2000}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('May 3, 2000', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDateMay31980DateMay31980(): void {
        $text = '{{cite journal|date=May 3 1980}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('May 3, 1980', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDate2010DateCollected2010(): void {
        $text = '{{cite journal|date=Collected 2010}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('2010', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDateMarch1980Date198003(): void {
        $text = '{{cite journal|date=1980-03}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('March 1980', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDate199913Date199913(): void {
        $text = '{{cite journal|date=1999-13}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('1999-13', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDateDate00011130(): void {
        $text = '{{cite journal|date=0001-11-30}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDate1960Date1960Ed(): void {
        $text = '{{cite journal|date=1960/ed}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('1960', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDate1960DateFirstPublished1960(): void {
        $text = '{{cite journal|date=First published 1960}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('1960', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDate1960DateFirstPublishedIn1960(): void {
        $text = '{{cite journal|date=First published in 1960}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('1960', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDate1960DateFirstPublishedIn1960CiteJournalDateFirstPublishe(): void {
        $text = '{{cite journal|date=First published in: 1960}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('1960', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDateSpring2021DateEffectiveSpring2021(): void {
        $text = '{{cite journal|date=Effective spring 2021}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('Spring 2021', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDate20012002Date20012002(): void {
        $text = '{{cite journal|date=2001 & 2002}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('2001–2002', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDate20012002Date2001And2002(): void {
        $text = '{{cite journal|date=2001 and 2002}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('2001–2002', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDate20012003Date20012003(): void {
        $text = '{{cite journal|date=2001 & 2003}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('2001 & 2003', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDate2001And2004Date2001And2004(): void {
        $text = '{{cite journal|date=2001 and 2004}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('2001 and 2004', $prepared->get2('date'));
    }

    public function testCleanDatesXtraChecksDateSummer19943333DateSummer19943333(): void {
        $text = '{{cite journal|date=Summer, 1994-3333}}';
        $prepared = $this->prepare_citation($text);
        $this->assertSame('Summer 1994–3333', $prepared->get2('date'));
    }

    public function testConvertingISBN10intoISBN13ChecksIsbn97809749009Isbn0974900907Url(): void {
        $text = "{{cite book|isbn=0-9749009-0-7|url=<!-- -->|year=2019}}";
        $prepared = $this->prepare_citation($text);
        $this->assertSame('978-0-9749009-0-2', $prepared->get2('isbn'));  // Convert with dashes
    }

    public function testConvertingISBN10intoISBN13ChecksIsbn97809749009Isbn97809749009Url(): void {
        $text = "{{cite book|isbn=978-0-9749009-0-2|url=<!-- -->|year=2019}}";
        $prepared = $this->prepare_citation($text);
        $this->assertSame('978-0-9749009-0-2', $prepared->get2('isbn'));  // Unchanged with dashes
    }

    public function testConvertingISBN10intoISBN13ChecksIsbn9780974900902Isbn9780974900902Url(): void {
        $text = "{{cite book|isbn=9780974900902|url=<!-- -->|year=2019}}";
        $prepared = $this->prepare_citation($text);
        $this->assertSame('9780974900902', $prepared->get2('isbn'));    // Unchanged without dashes
    }

    public function testConvertingISBN10intoISBN13ChecksIsbn9780974900902Isbn0974900907Url(): void {
        $text = "{{cite book|isbn=0974900907|url=<!-- -->|year=2019}}";
        $prepared = $this->prepare_citation($text);
        $this->assertSame('978-0974900902', $prepared->get2('isbn'));   // Convert without dashes
    }

    public function testConvertingISBN10intoISBN13ChecksIsbn97818430916Isbn184309164Url(): void {
        $text = "{{cite book|isbn=1-84309-164-X|url=<!-- -->|year=2019}}";
        $prepared = $this->prepare_citation($text);
        $this->assertSame('978-1-84309-164-6', $prepared->get2('isbn'));  // Convert with dashes and a big X
    }

    public function testConvertingISBN10intoISBN13ChecksIsbn9781843091646Isbn184309164Url(): void {
        $text = "{{cite book|isbn=184309164x|url=<!-- -->|year=2019}}";
        $prepared = $this->prepare_citation($text);
        $this->assertSame('978-1843091646', $prepared->get2('isbn'));   // Convert without dashes and a tiny x
    }

    public function testConvertingISBN10intoISBN13ChecksIsbnHelloBrotherIsbnHelloBrother(): void {
        $text = "{{cite book|isbn=Hello Brother}}";
        $prepared = $this->prepare_citation($text);
        $this->assertSame('Hello Brother', $prepared->get2('isbn')); // Rubbish unchanged
    }

    public function testConvertingISBN10intoISBN13ChecksIsbn1843091649783Isbn1843091649783(): void {
        $text = "{{cite book|isbn=184309164x 978324132412}}";
        $prepared = $this->prepare_citation($text);
        $this->assertSame('184309164x 978324132412', $prepared->get2('isbn'));  // Do not dash between multiple ISBNs
    }

    public function testConvertingISBN10intoISBN13ChecksIsbn0974900907UrlYear2019(): void {
        $text = "{{cite book|isbn=0-9749009-0-7|url=<!-- -->|year=2019}}";
        $page = $this->process_page($text);
        $this->assertSame('Altered isbn. Add: publisher, title, authors 1-2. Upgrade ISBN10 to 13. | [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ', $page->edit_summary());
    }

    public function testJournalCapitalizationChecksJournalEJournalJournalEJournal(): void {
        $expanded = $this->process_citation("{{Cite journal|journal=eJournal}}");
        $this->assertSame('eJournal', $expanded->get2('journal'));
    }

    public function testJournalCapitalizationChecksJournalEJournalJournalEJournalCiteJournalJournalEJournal(): void {
        $expanded = $this->process_citation("{{Cite journal|journal=EJournal}}");
        $this->assertSame('eJournal', $expanded->get2('journal'));
    }

    public function testJournalCapitalizationChecksJournalEJournalJournalEjournalEJournal(): void {
        $expanded = $this->process_citation("{{Cite journal|journal=ejournal}}");
        $this->assertSame('eJournal', $expanded->get2('journal'));
    }

    public function testDeWikifyWikilink(): void {
        $this->assertSame('test link', de_wikify('[[test link]]'));
    }

    public function testDeWikifyPipedWikilink(): void {
        $this->assertSame('display text', de_wikify('[[target|display text]]'));
    }

    public function testDeWikifyBoldMarkup(): void {
        $this->assertSame("'bold'", de_wikify("'''bold'''"));
    }

    public function testDeWikifyItalicMarkup(): void {
        $this->assertSame("'italic'", de_wikify("''italic''"));
    }

    public function testDeWikifyAmpersandRemoved(): void {
        $this->assertSame('', de_wikify('&'));
    }

    public function testDeWikifyPlainText(): void {
        $this->assertSame('plain text', de_wikify('plain text'));
    }

    public function testTruncatePublisherGroup(): void {
        $this->assertSame('Penguin', truncate_publisher('Penguin Group'));
    }

    public function testTruncatePublisherInc(): void {
        $this->assertSame('Company', truncate_publisher('Company Inc'));
    }

    public function testTruncatePublisherIncDot(): void {
        $this->assertSame('Company', truncate_publisher('Company Inc.'));
    }

    public function testTruncatePublisherLtd(): void {
        $this->assertSame('Company', truncate_publisher('Company Ltd'));
    }

    public function testTruncatePublisherPublishing(): void {
        $this->assertSame('Oxford', truncate_publisher('Oxford Publishing'));
    }

    public function testTruncatePublisherNoSuffix(): void {
        $this->assertSame('Random House', truncate_publisher('Random House'));
    }

    public function testStrRemoveIrrelevantBitsEmpty(): void {
        $this->assertSame('', str_remove_irrelevant_bits(''));
    }

    public function testStrRemoveIrrelevantBitsStripsLeadingThe(): void {
        $result = str_remove_irrelevant_bits('The New York Times');
        $this->assertStringNotContainsString('The ', $result);
    }

    public function testStrRemoveIrrelevantBitsAmpersandToAnd(): void {
        $result = str_remove_irrelevant_bits('Smith & Jones');
        $this->assertStringContainsString('and', $result);
    }

    public function testStrRemoveIrrelevantBitsWikilink(): void {
        $result = str_remove_irrelevant_bits('[[Nature (journal)|Nature]]');
        $this->assertStringNotContainsString('[[', $result);
        $this->assertStringContainsString('Nature', $result);
    }

    public function testMbStrrevBasic(): void {
        $this->assertSame('dcba', mb_strrev('abcd'));
    }

    public function testMbStrrevEmpty(): void {
        $this->assertSame('', mb_strrev(''));
    }

    public function testMbStrrevSingleChar(): void {
        $this->assertSame('a', mb_strrev('a'));
    }

    public function testMbStrrevPalindrome(): void {
        $this->assertSame('racecar', mb_strrev('racecar'));
    }

    public function testMbUcwordsLowercase(): void {
        $this->assertSame('Hello World', mb_ucwords('hello world'));
    }

    public function testMbUcwordsSingleWord(): void {
        $this->assertSame('Hello', mb_ucwords('hello'));
    }

    public function testMbUcwordsAlreadyUppercase(): void {
        $this->assertSame('HELLO', mb_ucwords('HELLO'));
    }

    public function testCanSafelyModifyDashesSimpleRange(): void {
        $this->assertTrue(can_safely_modify_dashes('1-10'));
    }

    public function testCanSafelyModifyDashesWithHttp(): void {
        $this->assertFalse(can_safely_modify_dashes('http://example.com'));
    }

    public function testCanSafelyModifyDashesWithProtocolRelative(): void {
        $this->assertFalse(can_safely_modify_dashes('[//example.com]'));
    }

    public function testCanSafelyModifyDashesWithHtmlTag(): void {
        $this->assertFalse(can_safely_modify_dashes('<span>text</span>'));
    }

    public function testCanSafelyModifyDashesWithPlaceholder(): void {
        $this->assertFalse(can_safely_modify_dashes('CITATION_BOT_PLACEHOLDER'));
    }

    public function testCanSafelyModifyDashesWithParenthesis(): void {
        $this->assertFalse(can_safely_modify_dashes('1-(2)'));
    }

    public function testCanSafelyModifyDashesSpacesAndLetters(): void {
        $this->assertFalse(can_safely_modify_dashes('some text'));
    }

    public function testCanSafelyModifyDashesThreeOrMoreDashes(): void {
        $this->assertFalse(can_safely_modify_dashes('1-2-3-4'));
    }

    public function testCanSafelyModifyDashesAlphaNumericPattern(): void {
        $this->assertFalse(can_safely_modify_dashes('A3-5'));
    }

    public function testCanSafelyModifyDashesYearAlpha(): void {
        $this->assertFalse(can_safely_modify_dashes('2005-A'));
    }

    public function testDoiEncodePreservesSlash(): void {
        $this->assertSame('10.1000/test', doi_encode('10.1000/test'));
    }

    public function testDoiEncodeEncodesSpace(): void {
        $result = doi_encode('10.1000/test value');
        $this->assertStringNotContainsString(' ', $result);
        $this->assertStringContainsString('10.1000', $result);
    }

    public function testDoiEncodeMultipleSlashes(): void {
        $this->assertSame('10.1000/path/to/doi', doi_encode('10.1000/path/to/doi'));
    }

    public function testHdlDecodeBasicHandle(): void {
        $this->assertSame('2027/test', hdl_decode('2027/test'));
    }

    public function testHdlDecodeSemicolonEncoded(): void {
        $this->assertSame('2027/test%3Bvalue', hdl_decode('2027/test;value'));
    }

    public function testHdlDecodeHashEncoded(): void {
        $this->assertSame('2027/test%23value', hdl_decode('2027/test#value'));
    }

    public function testHdlDecodeSpaceEncoded(): void {
        $this->assertSame('2027/test%20value', hdl_decode('2027/test value'));
    }

    public function testSafePregReplaceEmptyInput(): void {
        $this->assertSame('', safe_preg_replace('~a~', 'b', ''));
    }

    public function testSafePregReplaceBasicSubstitution(): void {
        $this->assertSame('hello world', safe_preg_replace('~test~', 'world', 'hello test'));
    }

    public function testSafePregReplaceNoMatch(): void {
        $this->assertSame('hello', safe_preg_replace('~zzz~', 'x', 'hello'));
    }

    public function testRemoveCommentsHandlesMalformedUtf8WithoutThrowing(): void {
        $input = "before\xFF<!-- comment -->after";
        $this->assertSame($input, remove_comments($input));
    }

    public function testRemoveCommentsStillRemovesNormalComments(): void {
        $this->assertSame('beforeafter', remove_comments('before<!-- comment -->after'));
    }

    public function testSafePregReplaceCallbackEmptyInput(): void {
        $result = safe_preg_replace_callback('~a~', static function (array $_m): string {
            return 'b';
        }, '');
        $this->assertSame('', $result);
    }

    public function testSafePregReplaceCallbackDoubles(): void {
        $result = safe_preg_replace_callback('~\d+~', static function (array $m): string {
            return (string) ((int) $m[0] * 2);
        }, 'test 5 here');
        $this->assertSame('test 10 here', $result);
    }

    public function testWikifyURLEncodesSpace(): void {
        $this->assertSame('http://example.com/my%20page', wikifyURL('http://example.com/my page'));
    }

    public function testWikifyURLEncodesDoubleQuote(): void {
        $this->assertSame('http://example.com/%22test%22', wikifyURL('http://example.com/"test"'));
    }

    public function testWikifyURLEncodesBrackets(): void {
        $this->assertSame('http://example.com/%5Btest%5D', wikifyURL('http://example.com/[test]'));
    }

    public function testWikifyURLEncodesPipe(): void {
        $this->assertSame('http://example.com/%7Ctest', wikifyURL('http://example.com/|test'));
    }

    public function testWikifyURLNoChangeNeeded(): void {
        $this->assertSame('http://example.com/test', wikifyURL('http://example.com/test'));
    }

    public function testLogableDoi(): void {
        $this->assertSame('10.1000/test', logable_doi('10.1000/test'));
        $result = logable_doi('10.1000/<test>');
        $this->assertStringContainsString('<test>', $result);
        $result = logable_doi('10.1000/sdfs<test>script');
        $this->assertStringContainsString('sdfs<test>script', $result);
        // Now fake HTML encode
        $result = logable_doi('10.1000/&lt;test&gt;');
        $this->assertStringContainsString('<test>', $result);
    }

    public function testCleanVolumeStripsVolDot(): void {
        $this->assertSame('5', clean_volume('Vol. 5'));
    }

    public function testCleanVolumeStripsVolume(): void {
        $this->assertSame('10', clean_volume('Volume 10'));
    }

    public function testCleanVolumeStripsIssue(): void {
        $this->assertSame('3', clean_volume('Issue 3'));
    }

    public function testCleanVolumeNumericOnly(): void {
        $this->assertSame('42', clean_volume('42'));
    }

    public function testCleanVolumeParenthesizedIssueRetainsVolume(): void {
        $this->assertSame('5', clean_volume('5(2)'));
    }

    public function testCleanVolumeKeepsUnicodeAndRecognizesUnicodeLabels(): void {
        $this->assertSame('Ⅲ', clean_volume('Ⅲ'));
        $this->assertSame('12–13', clean_volume('12–13 (3)'));
        $this->assertSame('3', clean_volume("№\u{00A0}3"));
        $this->assertSame('4', clean_volume("Vol.\u{00A0}4"));
    }

    public function testCleanVolumeNovemberReturnsEmpty(): void {
        $this->assertSame('', clean_volume('november'));
    }

    public function testCleanVolumeNostradamusReturnsEmpty(): void {
        $this->assertSame('', clean_volume('nostradamus'));
    }

    public function testWikifyExternalTextNewlineToSpace(): void {
        $this->assertSame('Lax monad something else', wikify_external_text("Lax monad\nsomething else"));
    }

    public function testWikifyExternalTextCRLFToSpace(): void {
        $this->assertSame('Line one Line two', wikify_external_text("Line one\r\nLine two"));
    }

    public function testWikifyExternalTextNewlineWithMath(): void {
        $result = wikify_external_text("x\n$$ y $$");
        $this->assertStringNotContainsString("\n", $result);
    }

    public function testIsbnValidAcceptsCorrectCheckDigits(): void {
        $this->assertTrue(isbn_valid('0-306-40615-2'));      // ISBN-10, check digit 2
        $this->assertTrue(isbn_valid('978-0-306-40615-7'));  // ISBN-13, check digit 7
        $this->assertTrue(isbn_valid('0306406152'));         // no separators
    }

    public function testIsbnValidRejectsWrongCheckDigits(): void {
        $this->assertFalse(isbn_valid('0-306-40615-3'));     // ISBN-10 wrong check digit
        $this->assertFalse(isbn_valid('978-0-306-40615-8')); // ISBN-13 wrong check digit
        $this->assertFalse(isbn_valid('978030640615'));      // too short
        $this->assertFalse(isbn_valid('abcdefghij'));        // non-digit
    }

    public function testIsbnValidRejectsInvalidPrefix(): void {
        $this->assertFalse(isbn_valid('123-4567-890-128')); // valid check digit, prefix not 978/979
        $this->assertFalse(isbn_valid('979-0123456785'));   // 9790 group reserved for ISMN
    }

    public function testArxivIdValid(): void {
        $this->assertTrue(arxiv_id_valid('1706.05013'));          // new style
        $this->assertTrue(arxiv_id_valid('1706.05013v2'));        // new style with version
        $this->assertTrue(arxiv_id_valid('1234.5678'));           // any YYMM.NNNN accepted (matches URLtools)
        $this->assertTrue(arxiv_id_valid('hep-th/9901001'));      // old style
        $this->assertTrue(arxiv_id_valid('math.GT/0309136'));     // old style with class
        $this->assertFalse(arxiv_id_valid('bogus'));
        $this->assertFalse(arxiv_id_valid('1706.05013x'));        // bad version character
        $this->assertFalse(arxiv_id_valid(''));
    }

    public function testPmidValid(): void {
        $this->assertTrue(pmid_valid('1234567'));
        $this->assertTrue(pmid_valid('1'));
        $this->assertTrue(pmid_valid('99999999'));
        $this->assertFalse(pmid_valid('123456789'));              // too long (9 digits)
        $this->assertFalse(pmid_valid('12a45'));
        $this->assertFalse(pmid_valid('0'));
        $this->assertFalse(pmid_valid(''));
    }

    public function testPmcValid(): void {
        $this->assertTrue(pmc_valid('1234567'));
        $this->assertTrue(pmc_valid('PMC1234567'));
        $this->assertTrue(pmc_valid('pmc123'));
        $this->assertFalse(pmc_valid('1234567890123'));           // too long
        $this->assertFalse(pmc_valid('abc'));
        $this->assertFalse(pmc_valid('0'));
        $this->assertFalse(pmc_valid(''));
    }

    public function testRxivIdValid(): void {
        $this->assertTrue(rxiv_id_valid('10.1101/078733'));              // legacy 6-digit (bioRxiv)
        $this->assertTrue(rxiv_id_valid('10.1101/078733v1'));            // legacy with version
        $this->assertTrue(rxiv_id_valid('10.1101/19000380'));            // legacy 8-digit (early medRxiv)
        $this->assertTrue(rxiv_id_valid('10.1101/2019.12.11.123456'));   // dated form
        $this->assertTrue(rxiv_id_valid('10.1101/2019.12.11.123456v2')); // dated with version
        $this->assertTrue(rxiv_id_valid('10.1101/2020.04.05.20054502')); // 8-digit medRxiv form
        $this->assertTrue(rxiv_id_valid('10.64898/2025.12.10.693067'));  // new doi prefix
        $this->assertFalse(rxiv_id_valid('10.1101/abc'));
        $this->assertFalse(rxiv_id_valid('10.1101/2019.13.11.123456'));  // month 13
        $this->assertFalse(rxiv_id_valid('10.1101/2019.12.32.123456'));  // day 32
        $this->assertFalse(rxiv_id_valid('10.64898/test123'));           // 10.64898 requires the dated form
        $this->assertFalse(rxiv_id_valid('bogus'));
        $this->assertFalse(rxiv_id_valid(''));
    }

    public function testRxivIdValidChecksCalendarDates(): void {
        $this->assertTrue(rxiv_id_valid('10.1101/2020.02.29.123456'));
        $this->assertTrue(rxiv_id_valid('10.64898/2024.02.29.12345678v2'));
        $this->assertTrue(rxiv_id_valid('10.64898/2025.04.30.123456'));
        $this->assertFalse(rxiv_id_valid('10.1101/2021.02.29.123456'));
        $this->assertFalse(rxiv_id_valid('10.1101/2020.02.30.123456'));
        $this->assertFalse(rxiv_id_valid('10.64898/2025.04.31.123456v2'));
    }

    public function testRxivDateWindowAndServerSpecificIdentifiers(): void {
        $tomorrow = new DateTimeImmutable('tomorrow', new DateTimeZone('UTC'));
        $this->assertTrue(rxiv_id_valid('10.1101/' . $tomorrow->format('Y.m.d') . '.123456', 'biorxiv'));
        $this->assertFalse(rxiv_id_valid('10.1101/' . $tomorrow->modify('+1 day')->format('Y.m.d') . '.123456', 'biorxiv'));
        $this->assertTrue(rxiv_id_valid('10.1101/2019.12.11.123456', 'biorxiv'));
        $this->assertFalse(rxiv_id_valid('10.1101/2019.12.10.123456', 'biorxiv'));
        $this->assertTrue(rxiv_id_valid('10.1101/2020.01.01.12345678', 'medrxiv'));
        $this->assertTrue(rxiv_id_valid('10.1101/2019.12.26.19014274', 'medrxiv'));
        $this->assertFalse(rxiv_id_valid('10.1101/2020.01.01.123456', 'medrxiv'));
        $this->assertFalse(rxiv_id_valid('10.1101/2020.01.01.12345678', 'biorxiv'));
        $this->assertFalse(rxiv_id_valid("10.1101/2020.01.01.123456\n", 'biorxiv'));
    }

    public function testBibcodeValid(): void {
        $this->assertTrue(bibcode_valid('2015arXiv151206696F'));
        $this->assertTrue(bibcode_valid('2005A&A...430.1063G'));
        $this->assertTrue(bibcode_valid('1234567890123456789')); // numeric bibcodes accepted (matches REGEXP_BIBCODE)
        $this->assertTrue(bibcode_valid('2222NatSR...814768S')); // year 1xxx/2xxx accepted (matches REGEXP_BIBCODE)
        $this->assertFalse(bibcode_valid('xyz'));                 // too short
        $this->assertFalse(bibcode_valid('12345'));               // too short
        $this->assertFalse(bibcode_valid('9999PhRvD..89h4022A')); // year must begin with 1 or 2
        $this->assertFalse(bibcode_valid(''));
    }

    public function testIsGenericName(): void {
        $this->assertTrue(is_generic_name('CNN'));           // site name
        $this->assertTrue(is_generic_name('Reuters'));       // news agency
        $this->assertTrue(is_generic_name('Author'));        // role label
        $this->assertTrue(is_generic_name('Editor'));        // role label
        $this->assertTrue(is_generic_name('Google'));        // site name
        $this->assertTrue(is_generic_name('about us'));      // generic phrase
        $this->assertFalse(is_generic_name('Ed'));           // common given name
        $this->assertFalse(is_generic_name('Ed.'));          // abbreviation of Edward
        $this->assertFalse(is_generic_name('Advisors'));     // CS1 flags only singular Advisor
        $this->assertFalse(is_generic_name('Smith'));
        $this->assertFalse(is_generic_name('John Q. Public'));
        $this->assertFalse(is_generic_name(''));
    }

    public function testIsGenericTitle(): void {
        // Pattern triggers.
        $this->assertTrue(is_generic_title('No Title'));
        $this->assertTrue(is_generic_title('[unknown]'));
        $this->assertTrue(is_generic_title('404'));
        $this->assertTrue(is_generic_title('Error 404'));
        // Plain-text phrases not covered by BAD_TITLES / ZOTERO_BAD_TITLES.
        $this->assertTrue(is_generic_title('HugeDomains'));
        $this->assertTrue(is_generic_title('Redirecting...'));
        $this->assertTrue(is_generic_title('usurped title'));
        // Plain phrases covered by the existing lists are not duplicated here.
        $this->assertFalse(is_generic_title('Wayback Machine'));
        $this->assertFalse(is_generic_title('A real research paper'));
        $this->assertFalse(is_generic_title(''));
    }

    public function testUrlValid(): void {
        $this->assertTrue(url_valid('https://example.com'));
        $this->assertTrue(url_valid('http://example.com/path?q=1#frag'));
        $this->assertTrue(url_valid('ftp://example.com'));
        $this->assertFalse(url_valid('not a url'));   // whitespace
        $this->assertFalse(url_valid('example.com')); // no scheme
        $this->assertFalse(url_valid('http:'));       // nothing after scheme
        $this->assertFalse(url_valid('http://'));     // only slashes
        $this->assertFalse(url_valid(''));
    }

    public function testArchiveUrlHasTimestamp(): void {
        $this->assertTrue(archive_url_has_timestamp('https://web.archive.org/web/20200101000000/https://example.com'));
        $this->assertTrue(archive_url_has_timestamp('https://archive.today/20200101000000/https://example.com'));
        $this->assertTrue(archive_url_has_timestamp('https://wayback.archive-it.org/1234/20200101000000/https://example.com'));
        $this->assertTrue(archive_url_has_timestamp('https://www.webcitation.org/5eKc9qbge'));
        $this->assertFalse(archive_url_has_timestamp('https://perma.cc/ABCD-1234'));
        $this->assertFalse(archive_url_has_timestamp('https://ghostarchive.org/archive/xxxxx'));
        $this->assertFalse(archive_url_has_timestamp('https://web.archive.org/web/https://example.com'));
        $this->assertFalse(archive_url_has_timestamp(''));
    }

    public function testDoiValid(): void {
        $this->assertTrue(doi_valid('10.1103/PhysRevLett.80.904'));
        $this->assertTrue(doi_valid('10.0001/Rubbish_bot_failure_test')); // structural only; blocklists are separate
        $this->assertTrue(doi_valid('10.1000.10/abc')); // dotted registrant subcode
        $this->assertFalse(doi_valid('11.1103/abc')); // wrong directory indicator
        $this->assertFalse(doi_valid('10.1103')); // no suffix
        $this->assertFalse(doi_valid('10.1103/Phys Rev')); // space
        $this->assertFalse(doi_valid('10.1103/a–b')); // en dash
        $this->assertFalse(doi_valid('10.1103/abc.')); // trailing punctuation
        $this->assertFalse(doi_valid(''));
    }

    public function testSsrnValid(): void {
        $this->assertTrue(ssrn_valid('1234567'));
        $this->assertTrue(ssrn_valid('100'));
        $this->assertFalse(ssrn_valid('abc'));
        $this->assertFalse(ssrn_valid('12.5'));
        $this->assertFalse(ssrn_valid('99'));
        $this->assertFalse(ssrn_valid('99999999'));
        $this->assertFalse(ssrn_valid(''));
    }

    public function testS2cidValid(): void {
        $this->assertTrue(s2cid_valid('11733879'));
        $this->assertTrue(s2cid_valid('1'));
        $this->assertFalse(s2cid_valid('abc'));
        $this->assertFalse(s2cid_valid('0'));
        $this->assertFalse(s2cid_valid('999999999'));
        $this->assertFalse(s2cid_valid(''));
    }

    public function testJstorValid(): void {
        $this->assertTrue(jstor_valid('3511692'));
        $this->assertTrue(jstor_valid('j.ctt802dw')); // non-numeric stable forms pass; only CS1-documented refusals apply
        $this->assertFalse(jstor_valid('JSTOR123')); // contains 'jstor'
        $this->assertFalse(jstor_valid('https://www.jstor.org/stable/123')); // URI scheme
        $this->assertFalse(jstor_valid('12 34')); // space
        $this->assertFalse(jstor_valid(''));
    }

    public function testHdlValid(): void {
        $this->assertTrue(hdl_valid('10393/35779'));
        $this->assertTrue(hdl_valid('20.1000/100'));
        $this->assertTrue(hdl_valid('2027/mdp.39015064245429?urlappend=%3Bseq=326'));
        $this->assertFalse(hdl_valid('10393/35 779')); // space
        $this->assertFalse(hdl_valid('10393/a–b')); // en dash
        $this->assertFalse(hdl_valid('10393/35779.')); // trailing punctuation
        $this->assertFalse(hdl_valid(''));
    }

    public function testOclcValid(): void {
        $this->assertTrue(oclc_valid('12345678'));
        $this->assertTrue(oclc_valid('02268454'));
        $this->assertTrue(oclc_valid('ocm12345678'));
        $this->assertTrue(oclc_valid('ocn123456789'));
        $this->assertTrue(oclc_valid('on1234567890'));
        $this->assertTrue(oclc_valid('(OCoLC)12345678'));
        $this->assertFalse(oclc_valid('abc'));
        $this->assertFalse(oclc_valid('ocm1234567')); // ocm needs 8 digits
        $this->assertFalse(oclc_valid('123 456'));
        $this->assertFalse(oclc_valid(''));
    }

    public function testOlValid(): void {
        $this->assertTrue(ol_valid('1234M'));
        $this->assertTrue(ol_valid('1234W'));
        $this->assertTrue(ol_valid('1234A'));
        $this->assertFalse(ol_valid('1234'));
        $this->assertTrue(ol_valid('OL1234M')); // optional prefix stripped per CS1
        $this->assertFalse(ol_valid('ol1234M')); // CS1 recognizes only the uppercase prefix
        $this->assertFalse(ol_valid('abc'));
        $this->assertFalse(ol_valid(''));
    }

    public function testLccnValid(): void {
        $this->assertTrue(lccn_valid('12345678')); // 8: all digits
        $this->assertTrue(lccn_valid('a12345678')); // 9: letter + 8 digits
        $this->assertTrue(lccn_valid('ab12345678')); // 10: two letters
        $this->assertTrue(lccn_valid('20011234')); // 10: leading digits (8+2 overlap)
        $this->assertTrue(lccn_valid('abc12345678')); // 11: letter + two letters
        $this->assertTrue(lccn_valid('ab1234567890')); // 12: two letters
        $this->assertFalse(lccn_valid('1234')); // checker-only; adds stay ungated
        $this->assertFalse(lccn_valid('1234567')); // too short
        $this->assertFalse(lccn_valid('1234567890123')); // too long
        $this->assertFalse(lccn_valid('A12345678')); // uppercase head
        $this->assertFalse(lccn_valid(''));
    }

    public function testDoiRegistrantValid(): void {
        $this->assertTrue(doi_registrant_valid('10.1103/PhysRevLett.80.904'));
        $this->assertTrue(doi_registrant_valid('10.10000/abc'));
        $this->assertTrue(doi_registrant_valid('10.1000.10/abc'));
        $this->assertTrue(doi_registrant_valid('10.100.1/abc')); // short code with subcode
        $this->assertFalse(doi_registrant_valid('10.40000.1/abc')); // 5-digit subcoded above 39999
        $this->assertFalse(doi_registrant_valid('10.5555/abc')); // test registrant
        $this->assertFalse(doi_registrant_valid('10.123/abc')); // below range
        $this->assertFalse(doi_registrant_valid('10.90000/abc')); // above range
        $this->assertFalse(doi_registrant_valid('10.1103')); // no suffix
        $this->assertFalse(doi_registrant_valid(''));
    }

    public function testArchiveUrlValid(): void {
        $this->assertTrue(archive_url_valid('https://web.archive.org/web/20200101000000/https://example.com'));
        $this->assertTrue(archive_url_valid('https://archive.today/20200101000000/https://example.com'));
        $this->assertTrue(archive_url_valid('https://ghostarchive.org/archive/xxxxx')); // structurally fine; timestamp rules are separate
        $this->assertFalse(archive_url_valid('https://web.archive.org/save/https://example.com')); // save command triggers a snapshot
        $this->assertFalse(archive_url_valid('HTTPS://WEB.ARCHIVE.ORG/SAVE/https://example.com')); // host case must not matter
        $this->assertFalse(archive_url_valid('https://web.archive.org/web/*/https://example.com')); // wildcard is a search page
        $this->assertFalse(archive_url_valid('HTTPS://WEB.ARCHIVE.ORG/WEB/*/https://example.com')); // host case must not matter
        $this->assertTrue(archive_url_valid('https://example.com/save/foo')); // non-archive /save/ path is not a save command
        $this->assertFalse(archive_url_valid('not a url'));
        $this->assertFalse(archive_url_valid(''));
    }

    public function testAsinTldValid(): void {
        $this->assertTrue(asin_tld_valid('us'));
        $this->assertTrue(asin_tld_valid('co.uk'));
        $this->assertTrue(asin_tld_valid('com.au'));
        $this->assertTrue(asin_tld_valid('z.cn'));
        $this->assertTrue(asin_tld_valid('za')); // easily pruned entries
        $this->assertTrue(asin_tld_valid('be'));
        $this->assertTrue(asin_tld_valid('eg'));
        $this->assertTrue(asin_tld_valid('ie'));
        $this->assertTrue(asin_tld_valid('UK')); // case-insensitive check
        $this->assertTrue(asin_tld_valid(' US ')); // surrounding whitespace ignored
        $this->assertFalse(asin_tld_valid('zz'));
        $this->assertFalse(asin_tld_valid('.co.uk'));
        $this->assertFalse(asin_tld_valid(''));
    }

    public function testUnicodeLevenshteinNormalizesCombiningMarkOrder(): void {
        $left = "a\u{0301}\u{0323}";
        $right = "a\u{0323}\u{0301}";

        $this->assertSame(0, unicode_levenshtein($left, $right));
    }

    public function testUnicodeLevenshteinDoesNotCompatibilityFold(): void {
        $this->assertSame(1, unicode_levenshtein('Ａ', 'A'));
    }

    public function testUnicodeLevenshteinInvalidIdenticalBytesRemainEqual(): void {
        $this->assertSame(0, unicode_levenshtein("\xFFa", "\xFFa"));
    }

    public function testCleanDatesLeavesPossibleYearRanges(): void {
        foreach (['1901-02', '1910-12', '2000-01', '2001-02'] as $date) {
            $this->assertSame($date, clean_dates($date));
        }
    }

    public function testCleanDatesStillConvertsUnambiguousYearMonth(): void {
        $this->assertSame('May 2020', clean_dates('2020-05'));
        $this->assertSame('December 1914', clean_dates('1914-12'));
        $this->assertSame('March 2005', clean_dates('2005-03'));
    }

    public function testPreparedCitationKeepsPossibleYearRange(): void {
        $prepared = $this->prepare_citation('{{cite journal|date=1910-12}}');
        $this->assertSame('1910-12', $prepared->get2('date'));
    }

    public function testTitleCapitalizationKeepsTheoretiCS(): void {
        $this->assertSame('TheoretiCS', title_capitalization('TheoretiCS', true));
        $this->assertSame('TheoretiCS', title_capitalization('Theoretics', true));
    }

    public function testTitleCapitalizationLeavesOtherTheoreticsNames(): void {
        $this->assertSame('Journal of Theoretics', title_capitalization('Journal of Theoretics', true));
        $this->assertSame('Theoretics of Science', title_capitalization('Theoretics of Science', true));
    }

    public function testTitleCapitalizationTreatsNbspAsWordBreak(): void {
        $this->assertSame('Journal of&nbsp;Things', title_capitalization('Journal of&nbsp;Things', true));
        $this->assertSame('Journal of&nbsp;Things', title_capitalization('Journal Of&nbsp;Things', true));
        $this->assertSame('Annals of&nbsp;the Society', title_capitalization('Annals of&nbsp;the Society', true));
    }
}
