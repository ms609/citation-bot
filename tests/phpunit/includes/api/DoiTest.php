<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/testBaseClass.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class DoiTest extends testBaseClass {
    private const string IEEE_STANDARD_DOI = '10.1109/IEEESTD.2022.9844436';
    private const string IEEE_STANDARD_TITLE = 'IEEE Std 802.3-2022 (Revision of IEEE Std 802.3-2018)';
    private const string IEEE_STANDARD_CHAPTER = 'IEEE Standard for Ethernet';

    private static function ieeeStandardXml(string $doi, string $variant): string {
        return '<doi_records><doi_record><crossref><standard><standard_metadata>' .
            '<titles><title>' . self::IEEE_STANDARD_CHAPTER . '</title></titles>' .
            '<designators><std_as_published><std_designator>802.3-2022</std_designator>' .
            '<std_variant_form>' . $variant . '</std_variant_form></std_as_published></designators>' .
            '<approval_date><month>5</month><day>13</day><year>2022</year></approval_date>' .
            '<isbn media_type="electronic">978-1-5044-8725-2</isbn>' .
            '<publisher><publisher_name>IEEE</publisher_name></publisher>' .
            '<doi_data><doi>' . $doi . '</doi></doi_data></standard_metadata></standard></crossref></doi_record></doi_records>';
    }

    #[DataProvider('ieeeStandardCitationCases')]
    public function testIeeeStandardDuringPageProcessing(string $source, string $publisher): void {
        $request_count = 0;
        $xml = self::ieeeStandardXml(mb_strtolower(self::IEEE_STANDARD_DOI), self::IEEE_STANDARD_TITLE);
        $this->with_function_stubs([
            'doi_works' => true,
            'doi_active' => true,
            'curl_exec' => false,
            'sleep' => 0,
            'bot_curl_exec' => static function (CurlHandle $handle) use (&$request_count, $xml): string {
                $url = (string) curl_getinfo($handle, CURLINFO_EFFECTIVE_URL);
                if (!str_contains($url, '/transform/application/vnd.crossref.unixref+xml?')) {
                    return '';
                }
                ++$request_count;
                return $xml;
            },
        ], function () use ($source, $publisher, &$request_count): void {
            $citation = $source . '|date=July 2022|pages=1–7025|doi=' . self::IEEE_STANDARD_DOI .
                '|isbn=978-1-5044-8725-2}}';
            $template = $this->process_citation($citation);

            $this->assertSame(1, $request_count);
            $this->assertSame('cite book', $template->wikiname());
            $this->assertSame(self::IEEE_STANDARD_CHAPTER, $template->get('chapter'));
            $this->assertSame(self::IEEE_STANDARD_TITLE, $template->get('title'));
            $this->assertSame($publisher, $template->get('publisher'));
            $this->assertSame('July 2022', $template->get('date'));
            $this->assertSame('1–7025', $template->get('pages'));
            $this->assertSame('978-1-5044-8725-2', $template->get('isbn'));
            $this->assertTrue($template->blank(['journal', 'volume', 'issue']));

            $updated = $template->parsed_text();
            $this->assertSame($updated, $this->process_citation($updated)->parsed_text());
        });
    }

    /** @return array<string, array{string, string}> */
    public static function ieeeStandardCitationCases(): array {
        return [
            'reported cite journal' => [
                '{{Cite journal|title=' . self::IEEE_STANDARD_CHAPTER .
                '|journal=IEEE STD 802.3-2022 (Revision of IEEE STD 802.3-2018)', 'IEEE',
            ],
            'existing cite book with a descriptive title' => [
                '{{Cite book|title=' . self::IEEE_STANDARD_CHAPTER, 'IEEE',
            ],
            'already structured with an explicit publisher' => [
                '{{Cite book|chapter=' . self::IEEE_STANDARD_CHAPTER . '|title=' . self::IEEE_STANDARD_TITLE .
                '|publisher=[[Institute of Electrical and Electronics Engineers|IEEE]]',
                '[[Institute of Electrical and Electronics Engineers|IEEE]]',
            ],
        ];
    }

    public function testIeeeStandardWithoutACompleteVariant(): void {
        $this->with_function_stubs([
            'doi_works' => true,
            'doi_active' => true,
            'bot_curl_exec' => self::ieeeStandardXml(self::IEEE_STANDARD_DOI, 'IEEE Std 802.3-2022 (Revision of'),
        ], function (): void {
            $template = $this->make_citation('{{cite web|doi=' . self::IEEE_STANDARD_DOI . '}}');
            expand_by_doi($template);

            $this->assertSame('cite book', $template->wikiname());
            $this->assertSame('IEEE Std 802.3-2022', $template->get('title'));
            $this->assertSame(self::IEEE_STANDARD_CHAPTER, $template->get('chapter'));
            $this->assertSame('IEEE', $template->get('publisher'));
            $this->assertSame('978-1-5044-8725-2', $template->get('isbn'));
            $this->assertTrue($template->blank(['date', 'year', 'pages', 'volume', 'issue']));
        });
    }

    public function testIeeeStandardWithConflictingJournal(): void {
        $this->with_function_stubs([
            'doi_works' => true,
            'doi_active' => true,
            'bot_curl_exec' => self::ieeeStandardXml(self::IEEE_STANDARD_DOI, self::IEEE_STANDARD_TITLE),
        ], function (): void {
            $template = $this->make_citation('{{cite journal|title=' . self::IEEE_STANDARD_CHAPTER .
                '|journal=IEEE Std 802.3-2018|doi=' . self::IEEE_STANDARD_DOI . '}}');
            expand_by_doi($template);

            $this->assertSame('cite journal', $template->wikiname());
            $this->assertSame(self::IEEE_STANDARD_CHAPTER, $template->get('title'));
            $this->assertSame('IEEE Std 802.3-2018', $template->get('journal'));
            $this->assertTrue($template->blank(['chapter', 'publisher']));
        });
    }

    public function testIeeeStandardRejectsDifferentRecordDoi(): void {
        $this->with_function_stubs([
            'bot_curl_exec' => self::ieeeStandardXml('10.1109/IEEESTD.2018.8457469', self::IEEE_STANDARD_TITLE),
        ], function (): void {
            $this->assertNull(query_ieee_standard(self::IEEE_STANDARD_DOI));
        });
    }

    #[DataProvider('ieeeDoiUrlCases')]
    public function testIeeeStandardChecksDoiUrls(string $field, string $url, bool $convert): void {
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'curl_exec' => false, 'sleep' => 0,
            'bot_curl_exec' => self::ieeeStandardXml(self::IEEE_STANDARD_DOI, self::IEEE_STANDARD_TITLE),
        ], function () use ($field, $url, $convert): void {
            $template = $this->make_citation('{{cite web|doi=' . self::IEEE_STANDARD_DOI . '|' . $field . '=' . $url . '}}');
            $before = $template->parsed_text();
            expand_by_doi($template, true);
            if (!$convert) {
                $this->assertSame($before, $template->parsed_text());
                return;
            }
            $this->assertSame('cite book', $template->wikiname());
            $this->assertSame(self::IEEE_STANDARD_TITLE, $template->get('title'));
            $this->assertSame($url, $template->get($field));
        });
    }

    /** @return array<string, array{string, string, bool}> */
    public static function ieeeDoiUrlCases(): array {
        return [
            'older DOI URL' => ['url', 'https://doi.org/10.1109/IEEESTD.2018.8457469', false],
            'older encoded DOI URL' => ['url', 'https://dx.doi.org/10.1109%2FIEEESTD.2018.8457469#section', false],
            'older DOI in chapter URL' => ['chapter-url', 'https://doi.org/10.1109/IEEESTD.2018.8457469', false],
            'older DOI in conference URL' => ['conferenceurl', 'https://doi.org/10.1109/IEEESTD.2018.8457469', false],
            'same DOI URL' => ['url', 'https://doi.org/10.1109%2Fieeestd.2022.9844436', true],
            'publisher URL' => ['url', 'https://ieeexplore.ieee.org/document/9844436', true],
            'matching protocol-relative Xplore document' => ['url', '//ieeexplore.ieee.org/document/9844436', true],
            'conflicting protocol-relative Xplore document' => ['url', '//ieeexplore.ieee.org/document/8457469', false],
            'conflicting protocol-relative DOI' => ['url', '//doi.org/10.1109/IEEESTD.2018.8457469', false],
            'different IEEE Xplore document' => ['url', 'https://ieeexplore.ieee.org/document/8457469', false],
            'different IEEE Xplore abstract link' => ['chapter-url', 'https://ieeexplore.ieee.org/abstract/document/8457469#abstract', false],
            'matching stamp' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?tp=&arnumber=9844436', true],
            'different stamp' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?tp=&arnumber=8457469', false],
            'matching stamp chapter' => ['chapter-url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=9844436', true],
            'different stamp conference' => ['conferenceurl', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=8457469', false],
            'matching stamp conference' => ['conference-url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=9844436', true],
            'reordered parameters' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=9844436&tp=', true],
            'additional parameters' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?foo=bar&arnumber=9844436&tp=', true],
            'encoded identifier' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=%39%38%34%34%34%33%36', true],
            'encoded key' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?%61rnumber=9844436', true],
            'leading zeroes' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=0009844436', true],
            'duplicate identical' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=9844436&arnumber=9844436', true],
            'duplicate normalized' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=09844436&arnumber=9844436', true],
            'duplicate conflicting first' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=8457469&arnumber=9844436', false],
            'duplicate conflicting last' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=9844436&arnumber=8457469', false],
            'empty identifier' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=', false],
            'missing identifier' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?tp=', false],
            'non-numeric identifier' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=9844436x', false],
            'zero identifier' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=0', false],
            'fragment only' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp#arnumber=9844436', false],
            'fragment ignored' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=9844436#arnumber=8457469', true],
            'array key' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber%5B%5D=9844436', false],
            'encoded duplicate key' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=9844436&%61rnumber=8457469', false],
            'ambiguous separator' => ['url', 'https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=9844436;arnumber=8457469', false],
        ];
    }

    #[DataProvider('ieeeStampEditionCases')]
    public function testIeeeStampEditionDuringPageProcessing(
        string $year, string $article, string $extra, bool $convert, string $stampPath = 'stamp/stamp.jsp',
        string $suffix = '', string $port = ''
    ): void {
        $doi = '10.1109/IEEESTD.' . $year . '.' . $article;
        $title = 'IEEE Std 15288-' . $year;
        $chapter = 'Systems and software engineering — System life cycle processes';
        // Synthetic Unixref record with the real edition DOI; no optional ISBN is invented.
        $xml = '<doi_records><doi_record><crossref><standard><standard_metadata>' .
            '<titles><title>' . $chapter . '</title></titles>' .
            '<designators><std_as_published><std_designator>15288-' . $year . '</std_designator>' .
            '<std_variant_form>' . $title . '</std_variant_form></std_as_published></designators>' .
            '<approval_date><year>' . $year . '</year></approval_date>' .
            '<publisher><publisher_name>IEEE</publisher_name></publisher>' .
            '<doi_data><doi>' . $doi . '</doi></doi_data></standard_metadata></standard></crossref></doi_record></doi_records>';
        $url = 'https://ieeexplore.ieee.org' . $port . '/' . $stampPath . '?tp=&arnumber=7106435' . $suffix;
        $requests = 0;
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'curl_exec' => false, 'sleep' => 0,
            'bot_curl_exec' => static function (CurlHandle $handle) use ($xml, &$requests): string {
                if (!str_contains((string) curl_getinfo($handle, CURLINFO_EFFECTIVE_URL), '/transform/application/vnd.crossref.unixref+xml?')) {
                    return '';
                }
                ++$requests;
                return $xml;
            },
        ], function () use ($doi, $title, $chapter, $url, $extra, $convert, &$requests): void {
            $template = $this->process_citation('{{cite web|doi=' . $doi . '|url=' . $url . $extra . '}}');
            $this->assertGreaterThan(0, $requests);
            $this->assertSame($doi, $template->get('doi'));
            $this->assertSame($url, $template->get('url'));
            if ($convert) {
                $this->assertSame('cite book', $template->wikiname());
                $this->assertSame($title, $template->get('title'));
                $this->assertSame($chapter, $template->get('chapter'));
                $this->assertSame('IEEE', $template->get('publisher'));
            } else {
                $this->assertSame('cite web', $template->wikiname());
                $this->assertTrue($template->blank(['chapter', 'publisher', 'isbn']));
                $this->assertSame($extra === '' ? '' : 'ISO/IEC/IEEE 15288:2015', $template->get('title'));
                $this->assertSame($extra === '' ? '' : '2015', $template->get('year'));
            }
            $output = $template->parsed_text();
            $this->assertSame($output, $this->process_citation($output)->parsed_text());
        });
    }

    /** @return array<string, array{string, string, string, bool, 4?: string, 5?: string, 6?: string}> */
    public static function ieeeStampEditionCases(): array {
        return [
            'matching 2015 edition' => ['2015', '7106435', '', true],
            'conflicting 2023 edition without other evidence' => ['2023', '10123367', '', false],
            'conflicting edition with existing metadata' => ['2023', '10123367', '|title=ISO/IEC/IEEE 15288:2015|year=2015', false],
            'matching PDF download' => ['2015', '7106435', '', true, 'stampPDF/getPDF.jsp'],
            'conflicting PDF download' => ['2023', '10123367', '', false, 'stampPDF/getPDF.jsp'],
            'matching short stamp URL' => ['2015', '7106435', '', true, 'stamp.jsp'],
            'conflicting short stamp URL' => ['2023', '10123367', '', false, 'stamp.jsp'],
            'matching legacy link with fragment' => ['2015', '7106435', '', true, 'xpl/articleDetails.jsp', '#details'],
            'conflicting legacy link with fragment' => ['2023', '10123367', '', false, 'xpl/articleDetails.jsp', '#details'],
            'conflicting legacy link with explicit port' => ['2023', '10123367', '', false, 'xpls/abs_all.jsp', '', ':443'],
            'legacy link with two article numbers' => ['2015', '7106435', '', false, 'xpl/articleDetails.jsp', '&arnumber=10123367'],
            'legacy link with invalid second value' => ['2015', '7106435', '', false, 'xpl/articleDetails.jsp', '&arnumber=bad'],
        ];
    }

    public function testIeeeStampConflictingCitationUrls(): void {
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'curl_exec' => false, 'sleep' => 0,
            'bot_curl_exec' => self::ieeeStandardXml(self::IEEE_STANDARD_DOI, self::IEEE_STANDARD_TITLE),
        ], function (): void {
            $template = $this->make_citation('{{cite web|doi=' . self::IEEE_STANDARD_DOI .
                '|url=https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=9844436' .
                '|chapter-url=https://ieeexplore.ieee.org/document/8457469}}');
            $before = $template->parsed_text();
            expand_by_doi($template, true);
            $this->assertSame($before, $template->parsed_text());
        });
    }

    #[DataProvider('ieeeXploreIdentifierCases')]
    public function testIeeeXploreDocumentIdentifier(string $url, string|false|null $expected): void {
        $this->assertSame($expected, ieee_xplore_document_identifier($url));
    }

    /** @return array<string, array{string, string|false|null}> */
    public static function ieeeXploreIdentifierCases(): array {
        return [
            'canonical' => ['https://ieeexplore.ieee.org/document/7106435', '7106435'],
            'abstract' => ['https://ieeexplore.ieee.org/abstract/document/7106435#abstract', '7106435'],
            'protocol-relative document' => ['//ieeexplore.ieee.org/document/7106435', '7106435'],
            'protocol-relative stamp' => ['//ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=7106435', '7106435'],
            'document subpath' => ['https://ieeexplore.ieee.org/document/7106435/references', '7106435'],
            'document matching query' => ['https://ieeexplore.ieee.org/document/7106435?arnumber=7106435', '7106435'],
            'document conflicting query' => ['https://ieeexplore.ieee.org/document/7106435?arnumber=10123367', false],
            'abstract conflicting query' => ['https://ieeexplore.ieee.org/abstract/document/7106435?ARNUMBER=10123367', false],
            'invalid port' => ['https://ieeexplore.ieee.org:99999/document/7106435', false],
            'noncanonical port' => ['https://ieeexplore.ieee.org:8080/document/7106435', false],
            'encoded path' => ['https://ieeexplore.ieee.org/%64ocument/7106435', false],
            'encoded identifier in path' => ['https://ieeexplore.ieee.org/document/%37106435', false],
            'stamp extra path' => ['https://ieeexplore.ieee.org/stamp/stamp.jsp/extra?arnumber=7106435', false],
            'PDF download extra path' => ['https://ieeexplore.ieee.org/stampPDF/getPDF.jsp/extra?arnumber=7106435', false],
            'PDF download with conflicting article numbers' => ['https://ieeexplore.ieee.org/stampPDF/getPDF.jsp?arnumber=7106435&arnumber=10123367', false],
            'short stamp URL with no article number' => ['https://ieeexplore.ieee.org/stamp.jsp?tp=', false],
            'case conflicting query' => ['https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=7106435&ARNUMBER=10123367', false],
            'dot path' => ['https://ieeexplore.ieee.org/document/7106435/../10123367', false],
            'invalid document' => ['https://ieeexplore.ieee.org/document/7106435abc', false],
            'missing document' => ['https://ieeexplore.ieee.org/document/', false],
            'zero document' => ['https://ieeexplore.ieee.org/document/000', false],
            'HTML entity separator' => ['https://ieeexplore.ieee.org/stamp/stamp.jsp?tp=&amp;arnumber=7106435', '7106435'],
            'case and DNS root dot' => ['https://IEEEXPLORE.IEEE.ORG./stamp/stamp.jsp?arnumber=7106435', '7106435'],
            'explicit port' => ['https://ieeexplore.ieee.org:443/stamp/stamp.jsp?arnumber=7106435', '7106435'],
            'lookalike host' => ['https://ieeexplore.ieee.org.example.test/stamp/stamp.jsp?arnumber=7106435', null],
            'userinfo spoof' => ['https://ieeexplore.ieee.org@example.test/stamp/stamp.jsp?arnumber=7106435', null],
            'unrelated IEEE path' => ['https://ieeexplore.ieee.org/search/searchresult.jsp?arnumber=7106435', null],
            'unrelated website' => ['https://example.test/document/7106435', null],
            'non HTTP scheme' => ['ftp://ieeexplore.ieee.org/document/7106435', null],
            'oversized numeric identifier' => ['https://ieeexplore.ieee.org/stamp/stamp.jsp?arnumber=123456789012345678901234567890', '123456789012345678901234567890'],
            'missing URL' => ['', null],
        ];
    }

    #[DataProvider('acmProceedingsCitationCases')]
    public function testAcmProceedingsClassificationDuringPageProcessing(
        string $journal, string $isbn, string $extra, string $rest_doi, bool $convert,
        string $crossref_isbn = '9798400722783',
        string $years = '<year media_type="print">2026</year><year media_type="online">2026</year>',
        ?int $online_year = null
    ): void {
        $doi = '10.1145/3772318.3790723';
        $paper_title = 'Y-zipper: 3D Printing Flexible–Rigid Transition Mechanism for Rapid and Reversible Assembly';
        $volume_title = 'Proceedings of the 2026 CHI Conference on Human Factors in Computing Systems';
        // Keep the print/online year elements returned by OpenURL for the reported paper.
        $record = '<crossref_result xmlns="http://www.crossref.org/qrschema/2.0"><query_result><body><query status="resolved">' .
            '<doi type="conference_paper">' . $doi . '</doi><isbn>' . $crossref_isbn . '</isbn><volume_title>' .
            $volume_title . '</volume_title><article_title>' . $paper_title . '</article_title>' . $years .
            '<first_page>1</first_page><last_page>17</last_page></query></body></query_result></crossref_result>';
        $citation = '{{Cite journal |last1=Li |first1=Jiaji |last2=Chang |first2=Xiang |last3=Li |first3=Mingming ' .
            '|last4=Cao |first4=Dingning |last5=Perroni-Scharf |first5=Maxine |last6=Mrzyglocki |first6=Jeremy ' .
            '|last7=Yamamoto |first7=Takumi |last8=Freeman |first8=William |last9=Mueller |first9=Stefanie ' .
            '|date=2026-04-13 |title=' . $paper_title . ' |url=https://dl.acm.org/doi/' . $doi . ' |journal=' . $journal .
            ' |language=en |publisher=ACM |pages=1–17 |doi=' . $doi . $isbn . '|doi-access=free' . $extra . ' }}';
        $this->with_function_stubs([
            'doi_works' => true,
            'doi_active' => true,
            'bot_curl_exec' => static fn (CurlHandle $ch): string =>
                str_starts_with((string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL), 'https://www.crossref.org/openurl/') ? $record : '',
            'curl_exec' => false,
            'sleep' => 0,
            'query_crossref_newapi' => (object) [
                'DOI' => $rest_doi,
                'type' => 'proceedings-article',
                'title' => [$paper_title],
                'container-title' => [$volume_title],
                'issued' => (object) ['date-parts' => [[2026, 4, 13]]],
                'page' => '1-17',
                ...($online_year === null ? [] : ['published-online' => (object) ['date-parts' => [[$online_year]]]]),
            ],
        ], function () use ($citation, $convert, $paper_title, $volume_title, $journal, $doi): void {
            $template = $this->process_citation($citation);
            $this->assertSame($convert ? 'cite book' : 'cite journal', $template->wikiname());
            $this->assertSame($convert ? $volume_title : $paper_title, $template->get('title'));
            $this->assertSame($convert ? $paper_title : '', $template->get('chapter'));
            $this->assertSame($convert ? '' : $journal, $template->get('journal'));
            $this->assertSame($doi, $template->get('doi'));
            $this->assertSame('1–17', $template->get('pages'));
            if ($convert) {
                $this->assertSame('979-8-4007-2278-3', $template->get('isbn'));
                $this->assertSame('2026-04-13', $template->get('date'));
                $this->assertSame('ACM', $template->get('publisher'));
                $this->assertSame('free', $template->get('doi-access'));
                $this->assertSame('Mueller', $template->get('last9'));
                $output = $template->parsed_text();
                $this->assertSame($output, $this->process_citation($output)->parsed_text());
            }
        });
    }

    /** @return array<string, array{string, string, string, string, bool, 5?: string, 6?: string, 7?: int}> */
    public static function acmProceedingsCitationCases(): array {
        $doi = '10.1145/3772318.3790723';
        $journal = 'Proceedings of the 2026 CHI Conference on Human Factors in Computing System';
        $isbn = ' |isbn=979-8-4007-2278-3';
        return [
            'reported Freeman citation' => [$journal, $isbn, '', $doi, true],
            'exact proceedings title without an input ISBN' => [$journal . 's', '', '', $doi, true],
            'title discrepancy without a Crossref ISBN' => [$journal, $isbn, '', $doi, false, ''],
            'different conference year' => [str_replace('2026', '2025', $journal) . 's', $isbn, '', $doi, false],
            'conflicting ISBN' => [$journal . 's', ' |isbn=978-0-262-03384-8', '', $doi, false],
            'periodical issue' => [$journal . 's', $isbn, '|issue=2', $doi, false],
            'different DOI returned by Crossref' => [$journal . 's', $isbn, '', '10.1145/3772318.3790724', false],
            'online year before print year' => [$journal, $isbn, '', $doi, true, '9798400722783',
                '<year media_type="online">2026</year><year media_type="print">2026</year>'],
            'online and print years disagree' => [$journal, $isbn, '', $doi, false, '9798400722783',
                '<year media_type="online">2025</year><year media_type="print">2026</year>'],
            'adjacent print and online years corroborated by REST' => [$journal, $isbn, '', $doi, true, '9798400722783',
                '<year media_type="online">2025</year><year media_type="print">2026</year>', 2025],
            'nonadjacent proceedings years even when corroborated by REST' => [$journal, $isbn, '', $doi, false, '9798400722783',
                '<year media_type="print">2026</year><year media_type="online">2016</year>', 2016],
            'duplicate print years' => [$journal, $isbn, '', $doi, false, '9798400722783',
                '<year media_type="print">2026</year><year media_type="print">2026</year>'],
        ];
    }

    public function testAcmPluralCorrectionPreservesSuppliedMarkup(): void {
        $paper = 'A Conference Paper';
        $singular = 'Proceedings of the Research &amp; Design System';
        $plural = 'Proceedings of the Research & Design Systems';
        $isbn = '979-8-4007-2278-3';
        $citation = $this->make_citation('{{cite journal|title=' . $paper . '|journal=' . $singular .
            '|doi=10.1145/3772318.3790723|isbn=' . $isbn . '}}');
        $original = $citation->parsed_text();
        $this->assertFalse($citation->convert_verified_acm_proceedings_atomically(
            $paper, 'Proceedings of the Research & Engineering Systems', $isbn
        ));
        $this->assertSame($original, $citation->parsed_text());
        $this->assertFalse($citation->convert_verified_acm_proceedings_atomically($paper, $plural, ''));
        $this->assertSame($original, $citation->parsed_text());
        $this->assertTrue($citation->convert_verified_acm_proceedings_atomically($paper, $plural, $isbn));
        $this->assertSame($singular . 's', $citation->get3('title'));
        $this->assertSame($paper, $citation->get3('chapter'));
    }

    /** @param array<string, mixed> $restOverrides */
    #[DataProvider('acmCrossrefEvidenceCases')]
    public function testAcmProceedingsChecksBothRecords(array $restOverrides, string $isbn, bool $convert): void {
        $doi = '10.1145/3772318.3790723';
        $paper = 'Y-zipper: 3D Printing Flexible–Rigid Transition Mechanism for Rapid and Reversible Assembly';
        $volume = 'Proceedings of the 2026 CHI Conference on Human Factors in Computing Systems';
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper . '</article_title>' .
            '<volume_title>' . $volume . '</volume_title>' . ($isbn === '' ? '' : '<isbn>' . $isbn . '</isbn>') .
            '<year>2026</year><first_page>1</first_page><last_page>17</last_page></query>');
        $rest = (object) array_replace(['DOI' => $doi, 'type' => 'proceedings-article', 'title' => [$paper],
            'container-title' => [$volume]], $restOverrides);
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $paper, $volume, $isbn, $convert): void {
            $citation = '{{cite journal|title=' . $paper . '|journal=' . $volume . '|doi=' . $doi . '}}';
            $template = $this->process_citation($citation);
            $this->assertSame($doi, $template->get('doi'));
            if (!$convert) {
                $this->assertSame('cite journal', $template->wikiname());
                $this->assertSame($paper, $template->get('title'));
                $this->assertSame($volume, $template->get('journal'));
                $this->assertTrue($template->blank(['isbn', 'chapter', 'page', 'pages', 'date', 'year']));
                return;
            }
            $this->assertSame('cite book', $template->wikiname());
            $this->assertSame($paper, $template->get('chapter'));
            $this->assertSame($volume, $template->get('title'));
            $this->assertSame('1–17', $template->get('pages'));
            $this->assertSame($isbn, str_replace('-', '', $template->get('isbn')));

            $identifier_only = $this->process_citation('{{cite journal|doi=' . $doi . '}}');
            $this->assertSame($paper, $identifier_only->get('chapter'));
            $this->assertSame($volume, $identifier_only->get('title'));
        });
    }

    /** @return array<string, array{array<string, mixed>, string, bool}> */
    public static function acmCrossrefEvidenceCases(): array {
        $isbn = '9798400722783';
        return [
            'matching records' => [['ISBN' => [$isbn], 'page' => '1-17'], $isbn, true],
            'equivalent encoded REST DOI' => [['DOI' => '10.1145%2F3772318.3790723', 'ISBN' => [$isbn]], $isbn, true],
            'exact identity without ISBN' => [['page' => '1-17'], '', true],
            'conflicting REST ISBN' => [['ISBN' => ['9780262033848']], $isbn, false],
            'conflicting REST typed ISBN' => [
                ['isbn-type' => [(object) ['type' => 'print', 'value' => '9780262033848']]], $isbn, false,
            ],
            'malformed REST ISBN list' => [['ISBN' => $isbn], $isbn, false],
            'conflicting pages' => [['page' => '30-40'], $isbn, false],
            'conflicting year' => [['issued' => (object) ['date-parts' => [[2024]]]], $isbn, false],
            'conflicting OpenURL and REST paper' => [['title' => ['An Unrelated Paper']], $isbn, false],
        ];
    }

    #[DataProvider('acmBookRecordCases')]
    public function testAcmBooksAndChaptersUseBookMetadata(string $xmlType, string $restType, string $paper, bool $import): void {
        $doi = '10.1145/2787754.2787757';
        $book = 'An Example ACM Book';
        $isbn = '9798400722783';
        $xml = new SimpleXMLElement('<query><doi type="' . $xmlType . '">' . $doi . '</doi>' .
            '<volume_title>' . $book . '</volume_title><isbn>' . $isbn . '</isbn><year>2026</year>' .
            ($paper === '' ? '' : '<article_title>' . $paper . '</article_title>') . '</query>');
        $rest = (object) ['DOI' => $doi, 'type' => $restType, 'ISBN' => [$isbn],
            'title' => [$paper === '' ? $book : $paper], 'container-title' => $paper === '' ? [] : [$book]];
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $book, $paper, $isbn, $import): void {
            $template = $this->process_citation('{{cite book|doi=' . $doi . '}}');
            $this->assertSame('cite book', $template->wikiname());
            $this->assertSame($import ? $book : '', $template->get('title'));
            $this->assertSame($import ? $paper : '', $template->get('chapter'));
            $this->assertSame($import ? $isbn : '', str_replace('-', '', $template->get('isbn')));
        });
    }

    /** @return array<string, array{string, string, string, bool}> */
    public static function acmBookRecordCases(): array {
        return [
            'ordinary book' => ['book_title', 'book', '', true],
            'monograph' => ['book_title', 'monograph', '', true],
            'ordinary book chapter' => ['book_content', 'book-chapter', 'Chapter Three', true],
            'OpenURL identifies a conference paper' => ['conference_paper', 'book-chapter', 'Chapter Three', false],
            'REST identifies a proceedings article' => ['book_content', 'proceedings-article', 'Chapter Three', false],
        ];
    }

    #[DataProvider('acmEditionPairCases')]
    public function testAcmProceedingsEditionPair(string $cited, string $typedPrint, bool $convert, string $bookTitle = ''): void {
        $doi = '10.1145/3772318.3790723';
        $paper = 'An Example Conference Paper';
        $book = 'Proceedings of the Example Conference';
        $print = '9798400722783';
        $electronic = '9780262033848';
        $xml = new SimpleXMLElement('<query><doi type="conference_paper">' . $doi . '</doi><article_title>' . $paper . '</article_title>' .
            '<volume_title>' . $book . '</volume_title><isbn type="print">' . $print . '</isbn>' .
            '<isbn type="electronic">' . $electronic . '</isbn><year>2026</year><first_page>1</first_page><last_page>17</last_page></query>');
        $rest = (object) ['DOI' => $doi, 'type' => 'proceedings-article', 'title' => [$paper], 'container-title' => [$book],
            'page' => '1-17', 'ISBN' => [$print, $electronic], 'isbn-type' => [
                (object) ['type' => 'print', 'value' => $typedPrint],
                (object) ['type' => 'electronic', 'value' => $typedPrint === $print ? $electronic : $print],
            ]];
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $book, $paper, $cited, $convert, $bookTitle): void {
            $template = $this->process_citation('{{cite journal|doi=' . $doi . '|title=' . $paper . '|journal=' . $book .
                ($cited === '' ? '' : '|isbn=' . $cited) . ($bookTitle === '' ? '' : '|book-title=' . $bookTitle) . '}}');
            $this->assertSame($convert ? 'cite book' : 'cite journal', $template->wikiname());
            $this->assertSame($cited, str_replace('-', '', $template->get('isbn')));
            $this->assertSame($convert ? $paper : '', $template->get('chapter'));
            $this->assertSame($convert ? '1–17' : '', $template->get('pages'));
        });
    }

    /** @return array<string, array{string, string, bool, 3?: string}> */
    public static function acmEditionPairCases(): array {
        return [
            'no edition chosen automatically' => ['', '9798400722783', true],
            'print ISBN preserved' => ['9798400722783', '9798400722783', true],
            'electronic ISBN preserved' => ['9780262033848', '9798400722783', true],
            'conflicting existing ISBN' => ['9783540786467', '9798400722783', false],
            'conflicting format' => ['', '9780262033848', false],
            'case-only difference in existing book title' => [
                '9798400722783', '9798400722783', false, 'Proceedings of the example Conference',
            ],
            'punctuation-only difference in existing book title' => [
                '9798400722783', '9798400722783', false, 'Proceedings of the Example Conference.',
            ],
        ];
    }

    #[DataProvider('acmFirstPassCases')]
    public function testVerifiedAcmFirstPassPreservesLocators(
        string $fields, ?string $locator, string $value = '1–17', bool $convert = true, ?string $article_number = '7'
    ): void {
        $doi = '10.1145/3772318.3790723';
        $paper = 'An Example Conference Paper';
        $book = 'Proceedings of the Example Conference';
        $xml = '<query><doi>' . $doi . '</doi><article_title>' . $paper . '</article_title>' .
            '<volume_title>' . $book . '</volume_title><year>2026</year><first_page>1</first_page><last_page>17</last_page></query>';
        $rest = (object) ['DOI' => $doi, 'type' => 'proceedings-article', 'title' => [$paper],
            'container-title' => [$book], 'page' => '1-17'];
        if ($locator !== null && $article_number !== null) {
            $rest->{'article-number'} = $article_number;
        }
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => static fn (): SimpleXMLElement => new SimpleXMLElement($xml), 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $paper, $book, $fields, $locator, $value, $convert): void {
            $citation = '{{cite journal|doi=' . $doi . strtr($fields, ['@paper@' => $paper, '@book@' => $book]) . '}}';
            $template = $this->process_citation($citation);
            $this->assertSame($convert ? 'cite book' : 'cite journal', $template->wikiname());
            $this->assertSame($value, $template->get($locator ?? 'pages'));
            if (!$convert) {
                $this->assertTrue($template->blank(['chapter', 'isbn', 'date', 'year']));
                return;
            }
            $this->assertSame($paper, $template->get('chapter'));
            $this->assertSame($book, $template->get('title'));
            $this->assertTrue($template->blank('isbn'));
            if ($locator === 'article-number') {
                $this->assertTrue($template->blank(['page', 'pages', 'at']));
            } else {
                $this->assertTrue($template->blank('article-number'));
            }
            $this->assertSame($template->parsed_text(), $this->process_citation($template->parsed_text())->parsed_text());
        });
    }

    /** @return array<string, array{string, ?string, 2?: string, 3?: bool, 4?: string|null}> */
    public static function acmFirstPassCases(): array {
        return [
            'DOI only' => ['', null],
            'venue only' => ['|journal=@book@', null],
            'paper title only' => ['|title=@paper@', null],
            'supplied numeric pin cite' => ['|title=@paper@|journal=@book@|page=7', 'page', '7'],
            'supplied textual pin cite' => ['|title=@paper@|journal=@book@|at=Article 7', 'at', 'Article 7'],
            'supplied range' => ['|title=@paper@|journal=@book@|pages=7–8', 'pages', '7–8'],
            'supplied first page as pages' => ['|title=@paper@|journal=@book@|pages=1', 'pages', '1'],
            'supplied article number matches' => ['|title=@paper@|journal=@book@|article-number=7', 'article-number', '7'],
            'supplied article number disagrees' => ['|title=@paper@|journal=@book@|article-number=42', 'article-number', '42', false],
            'supplied textual article number disagrees' => ['|title=@paper@|journal=@book@|at=Article 42', 'at', 'Article 42', false],
            'supplied textual article number without evidence' => ['|title=@paper@|journal=@book@|at=Article 7', 'at', 'Article 7', false, null],
            'unrelated textual pin cite without evidence' => ['|title=@paper@|journal=@book@|at=Section 3', 'at', 'Section 3', true, null],
        ];
    }

    public function testAcmProceedingsVerifySuppliedBookTitleBeforeImport(): void {
        $doi = '10.1145/3772318.3790723';
        $paper = 'An Example Conference Paper';
        $volume = 'Proceedings of the Example Conference';
        $isbn = '9798400722783';
        $xml = '<query><doi>' . $doi . '</doi><article_title>' . $paper . '</article_title>' .
            '<volume_title>' . $volume . '</volume_title><isbn>' . $isbn . '</isbn>' .
            '<year>2026</year><first_page>1</first_page><last_page>17</last_page></query>';
        $rest = (object) ['DOI' => $doi, 'type' => 'proceedings-article', 'title' => [$paper],
            'container-title' => [$volume], 'ISBN' => [$isbn], 'page' => '1-17'];
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => static fn (): SimpleXMLElement => new SimpleXMLElement($xml), 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $volume, $isbn): void {
            $prefix = '{{cite conference|doi=' . $doi . '|book-title=';
            $matching = $this->process_citation($prefix . $volume . '}}');
            $this->assertSame('cite conference', $matching->wikiname());
            $this->assertSame($volume, $matching->get('book-title'));
            $this->assertSame('2026', $matching->get('date'));
            $this->assertSame('1–17', $matching->get('pages'));
            $this->assertSame($isbn, str_replace('-', '', $matching->get('isbn')));

            $conflicting = $this->process_citation($prefix . 'Proceedings of Another Conference}}');
            $this->assertSame('Proceedings of Another Conference', $conflicting->get('book-title'));
            $this->assertTrue($conflicting->blank(['date', 'year', 'pages', 'isbn']));
        });
    }

    public function testAcmProceedingsPreserveMeaningfulTitleCase(): void {
        $doi = '10.1145/3772318.3790723';
        $paper = 'Reaction Kinetics in CO Oxidation';
        $volume = 'Proceedings of the Example Conference on CO Oxidation';
        $isbn = '9798400722783';
        $xml = '<query><doi>' . $doi . '</doi><article_title>' . $paper . '</article_title>' .
            '<volume_title>' . $volume . '</volume_title><isbn>' . $isbn . '</isbn>' .
            '<year>2026</year><first_page>1</first_page><last_page>17</last_page></query>';
        $rest = (object) ['DOI' => $doi, 'type' => 'proceedings-article', 'title' => [$paper],
            'container-title' => [$volume], 'ISBN' => [$isbn], 'page' => '1-17'];
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => static fn (): SimpleXMLElement => new SimpleXMLElement($xml), 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $paper, $volume, $isbn): void {
            $other_paper = str_replace('CO Oxidation', 'Co Oxidation', $paper);
            $other_volume = str_replace('CO Oxidation', 'Co Oxidation', $volume);
            $ending = '|doi=' . $doi . '|isbn=' . $isbn . '}}';
            foreach ([
                '{{cite journal|title=' . $other_paper . '|journal=' . $volume . $ending,
                '{{cite journal|title=' . $paper . '|journal=' . $other_volume . $ending,
                '{{cite conference|book-title=' . $other_volume . $ending,
            ] as $input) {
                $before = $this->make_citation($input);
                $after = $this->process_citation($input);
                $this->assertSame($before->wikiname(), $after->wikiname());
                foreach (['title', 'journal', 'book-title'] as $field) {
                    $this->assertSame($before->get($field), $after->get($field));
                }
                $this->assertTrue($after->blank(['chapter', 'date', 'year', 'pages']));
            }
            $matching = $this->process_citation('{{cite journal|title=' . $paper . '|journal=' . $volume . $ending);
            $this->assertSame('cite book', $matching->wikiname());
            $this->assertSame($paper, $matching->get('chapter'));
            $this->assertSame($volume, $matching->get('title'));
        });
    }

    /**
     * @param string $name
     * @param string $extra
     * @param string $xmlExtra
     * @param array<string, mixed>|null $overrides
     * @param bool $allowLocators
     */
    #[DataProvider('acmUnsafeConversionCases')]
    public function testAcmPreservesConflictingOrProtectedCitations(
        string $name, string $extra, string $xmlExtra, ?array $overrides, bool $allowLocators = false
    ): void {
        $doi = '10.1145/3772318.3790723';
        $paper = 'Y-zipper: 3D Printing Flexible–Rigid Transition Mechanism for Rapid and Reversible Assembly';
        $volume = 'Proceedings of the 2026 CHI Conference on Human Factors in Computing Systems';
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper .
            '</article_title><volume_title>' . $volume . '</volume_title><isbn>9798400722783</isbn>' .
            '<year>2026</year><first_page>1</first_page><last_page>17</last_page>' . $xmlExtra . '</query>');
        $rest = $overrides === null ? new stdClass() : (object) array_replace([
            'DOI' => $doi, 'type' => 'proceedings-article', 'title' => [$paper],
            'container-title' => [$volume], 'ISBN' => ['9798400722783'], 'page' => '1-17',
        ], $overrides);
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'curl_exec' => false, 'bot_curl_exec' => '',
            'bot_curl_exec_withFalse' => false, 'sleep' => 0, 'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $paper, $volume, $name, $extra, $allowLocators): void {
            $input = '{{' . $name . '|title=' . $paper . '|journal=' . $volume . '|doi=' . $doi . $extra . '}}';
            $before = $this->make_citation($input);
            $citation = $this->process_citation($input);
            $this->assertSame($name, $citation->wikiname());
            foreach (['doi', 'title', 'journal', 'url', 'archive-url', 'asin', 'page'] as $field) {
                $this->assertSame($before->get($field), $citation->get($field));
            }
            $this->assertTrue($citation->blank(['isbn', 'chapter', 'chapter-url', 'volume', 'issue']));
            if (!$allowLocators) {
                $this->assertSame($before->get('pages'), $citation->get('pages'));
                $this->assertTrue($citation->blank(['date', 'year']));
            }
            $this->assertSame($citation->parsed_text(), $this->process_citation($citation->parsed_text())->parsed_text());
        });
    }

    #[DataProvider('acmPartialCitationCases')]
    public function testAcmPartialCitationRejectsConflictingEvidence(string $extra, bool $accepted): void {
        $doi = '10.1145/3772318.3790723';
        $paper = 'An Example Conference Paper';
        $volume = 'Proceedings of the Example Conference';
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper . '</article_title>' .
            '<volume_title>' . $volume . '</volume_title><isbn>9798400722783</isbn><year>2026</year>' .
            '<first_page>1</first_page><last_page>17</last_page></query>');
        $rest = (object) ['DOI' => $doi, 'type' => 'proceedings-article', 'title' => [$paper],
            'container-title' => [$volume], 'ISBN' => ['9798400722783'], 'page' => '1-17'];
        $template = $this->make_citation('{{cite journal|doi=' . $doi . $extra . '}}');
        $identity = crossref_proceedings_record_identity($doi, $xml, $rest);
        $this->assertNotNull($identity);
        if ($identity === null) {
            return;
        }
        $this->assertSame($accepted, acm_proceedings_citation_agrees($template, $doi, $identity, '9798400722783', $rest) &&
            crossref_proceedings_citation_page_aliases_agree($template) &&
            crossref_proceedings_pages_agree($template, $xml, $rest));
        if (!$accepted) {
            $this->with_function_stubs([
                'doi_works' => true, 'doi_active' => true, 'curl_exec' => false, 'bot_curl_exec' => '', 'sleep' => 0,
                'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
            ], function () use ($template): void {
                $before = $template->parsed_text();
                expand_by_doi($template, true);
                $this->assertSame($before, $template->parsed_text());
            });
        }
    }

    /** @return array<string, array{string, bool}> */
    public static function acmPartialCitationCases(): array {
        return [
            'matching venue only' => ['|journal=Proceedings of the Example Conference', true],
            'conflicting venue only' => ['|journal=Proceedings of Another Conference', false],
            'matching title only' => ['|title=An Example Conference Paper', true],
            'conflicting title only' => ['|title=An Unrelated Paper', false],
            'conflicting book title' => ['|book-title=Other Proceedings', false],
            'conflicting ISBN' => ['|isbn=9780262033848', false],
            'supplied ISSN' => ['|issn=1234-5679', false],
            'conflicting article number' => ['|article-number=42', false],
            'contained numeric pin cite' => ['|at=7', true],
            'out of range numeric pin cite' => ['|at=900', false],
            'reversed numeric pin cite' => ['|at=12-3', false],
            'textual pin cite' => ['|at=Section 3', true],
            'textual pin cite and numeric alias' => ['|at=Section 3|page=3', false],
        ];
    }

    /** @return array<string, array{string, string, string, array<string, mixed>|null, 4?: bool}> */
    public static function acmUnsafeConversionCases(): array {
        return [
            'REST unavailable' => ['cite journal', '', '', null],
            'REST reports a journal article' => ['cite journal', '', '', ['type' => 'journal-article']],
            'OpenURL reports a journal issue' => ['cite journal', '', '<journal_title>Other Journal</journal_title><issue>3</issue>', []],
            'conflicting volume' => ['cite journal', '', '<volume>3</volume>', ['volume' => '4']],
            'conflicting CS2 ISBN' => ['citation', '', '', ['ISBN' => ['9780262033848']]],
            'supplied ASIN' => ['cite journal', '|asin=B012345678', '', [], true],
            'conflicting pin cites' => ['cite journal', '|page=3|pages=4', '', []],
            'other DOI URL' => ['cite journal', '|url=https://doi.org/10.1145/3772318.3790724', '', []],
            'other ACM full text with a DNS root dot' => [
                'cite journal', '|url=https://dl.acm.org./doi/full/10.1145/3772318.3790724', '', [],
            ],
            'other ACM full text' => ['cite journal', '|url=https://dl.acm.org/doi/full/10.1145/3772318.3790724', '', []],
            'other ACM legacy DOI' => ['cite journal', '|url=https://dl.acm.org/citation.cfm?doi=10.1145/3772318.3790724', '', []],
            'other ACM article id' => ['cite journal', '|url=https://dl.acm.org/citation.cfm?id=3790724', '', []],
            'conflicting legacy id and DOI' => [
                'cite journal', '|url=//portal.acm.org:443/%63itation.cfm?%69d=3790724&amp;doi=10.1145%2F3772318.3790723', '', [],
            ],
            'duplicate matching ACM article id' => [
                'cite journal', '|url=https://dl.acm.org/citation.cfm?id=3790723&amp;id=3790723', '', [],
            ],
            'array-style ACM article id' => [
                'cite journal', '|url=https://dl.acm.org/citation.cfm?id%5B%5D=3790723', '', [],
            ],
            'conflicting duplicate ACM legacy DOI' => [
                'cite journal', '|url=https://dl.acm.org/citation.cfm?doi=10.1145%2F3772318.3790723&amp;doi=10.1145%2F3772318.3790724', '', [],
            ],
            'archived paper link' => ['cite journal', '|url=https://example.org/paper' .
                '|archive-url=https://web.archive.org/web/20260101000000/https://example.org/paper|archive-date=2026-01-01', '', [], true],
        ];
    }

    public function testAcmLegacyCitationAllowsMatchingDoi(): void {
        $doi = '10.1145/3772318.3790723';
        $url = 'https://dl.acm.org/citation.cfm?preflayout=flat&amp;doi=10.1145%2F3772318.3790723';
        $template = $this->make_citation('{{cite journal|doi=' . $doi . '|url=' . $url . '}}');
        $this->assertTrue(crossref_citation_urls_agree($template, $doi));
    }

    public function testAcmLegacyArticleIdentifierNeedsAKnownDoiShape(): void {
        $url = '//portal.acm.org:443/%63itation.cfm?%69d=%33%37%39%30%37%32%33&amp;preflayout=flat';
        $this->assertTrue(acm_citation_url_agrees($url, '10.1145/3772318.3790723'));
        $this->assertFalse(acm_citation_url_agrees($url, '10.1145/custom.3790723'));
        $this->assertFalse(acm_citation_url_agrees($url, '10.1145/3790723'));
    }

    public function testCrossRefNewApiParserRejectsNonStringProceedingsTitles(): void {
        foreach (['"title":[123]', '"subtitle":[true]', '"title":[false]'] as $field) {
            $this->assertNull(parse_crossref_newapi_response(
                '{"status":"ok","message":{"type":"proceedings-article",' . $field . '}}'
            ));
        }
        $this->assertNotNull(parse_crossref_newapi_response(
            '{"status":"ok","message":{"type":"proceedings-article","title":["123"],"subtitle":["Example"]}}'
        ));
    }

    /** @param array<string, mixed> $rest_overrides */
    #[DataProvider('crossrefBookProceedingsCases')]
    public function testCrossrefBookProceedingsClassification(
        array $rest_overrides, string $xml_extra, string $xml_isbn, string $citation_extra, bool $verified
    ): void {
        $doi = '10.5555/example-proceedings-paper';
        $paper = 'An Example Numerical Method';
        $proceedings = 'Proceedings of the Example Conference';
        $record = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper .
            '</article_title><volume_title>' . $proceedings . '</volume_title><isbn>' . $xml_isbn .
            '</isbn>' . $xml_extra . '</query>');
        $rest = (object) array_replace([
            'DOI' => $doi, 'type' => 'proceedings-article', 'title' => [$paper],
            'container-title' => [$proceedings], 'ISBN' => ['9780262033848'],
        ], $rest_overrides);
        $template = $this->make_citation('{{cite journal|title=' . $paper . '|journal=' . $proceedings .
            '|doi=' . $doi . $citation_extra . '}}');
        $original = $template->parsed_text();
        $result = verified_crossref_book_proceedings($template, $doi, $record, $rest);
        if ($verified) {
            $this->assertNotNull($result);
            $this->assertSame($paper, $result['paper']);
            $this->assertSame($proceedings, $result['volume']);
            $this->assertSame('978026203384', crossref_proceedings_isbn_key($result['isbn']));
        } else {
            $this->assertNull($result);
        }
        $this->assertSame($original, $template->parsed_text());
    }

    /** @return array<string, array{array<string, mixed>, string, string, string, bool}> */
    public static function crossrefBookProceedingsCases(): array {
        $isbn = '9780262033848';
        return [
            'verified book proceedings' => [[], '', $isbn, '', true],
            'REST ISBN null' => [['ISBN' => null], '', $isbn, '', false],
            'multiple REST ISBNs' => [['ISBN' => ['9798400722783', '978-0-262-03384-8']], '', $isbn, '', true],
            'ISBN-10 in REST' => [['ISBN' => ['0262033844']], '', $isbn, '', true],
            'ISBN-10 in OpenURL' => [[], '', '0262033844', '', true],
            'ISBN-10 in citation' => [[], '', $isbn, '|isbn=0-262-03384-4', true],
            'journal article' => [['type' => 'journal-article'], '', $isbn, '', false],
            'whole proceedings volume' => [['type' => 'proceedings'], '', $isbn, '', false],
            'ordinary book chapter' => [['type' => 'book-chapter'], '', $isbn, '', false],
            'standard' => [['type' => 'standard'], '', $isbn, '', false],
            'missing type' => [['type' => null], '', $isbn, '', false],
            'malformed type' => [['type' => ['proceedings-article']], '', $isbn, '', false],
            'missing REST DOI' => [['DOI' => null], '', $isbn, '', false],
            'wrong REST DOI' => [['DOI' => '10.5555/other'], '', $isbn, '', false],
            'malformed REST DOI' => [['DOI' => ['10.5555/example-proceedings-paper']], '', $isbn, '', false],
            'duplicate OpenURL DOI' => [[], '<doi>10.5555/other</doi>', $isbn, '', false],
            'missing REST title' => [['title' => []], '', $isbn, '', false],
            'different REST paper title' => [['title' => ['Another Paper']], '', $isbn, '', false],
            'blank REST paper title' => [['title' => [' ']], '', $isbn, '', false],
            'ambiguous REST paper title' => [['title' => ['An Example Numerical Method', 'Another Paper']], '', $isbn, '', false],
            'malformed REST paper title' => [['title' => [42]], '', $isbn, '', false],
            'duplicate OpenURL article title' => [[], '<article_title>Another Paper</article_title>', $isbn, '', false],
            'different REST container' => [['container-title' => ['Another Symposium']], '', $isbn, '', false],
            'same paper and container' => [['container-title' => ['An Example Numerical Method']], '', $isbn, '', false],
            'blank REST container' => [['container-title' => [' ']], '', $isbn, '', false],
            'malformed container' => [['container-title' => 'Proceedings of the Example Conference'], '', $isbn, '', false],
            'ambiguous containers' => [['container-title' => ['Series', 'Proceedings of the Example Conference']], '', $isbn, '', false],
            'duplicate OpenURL volume title' => [[], '<volume_title>Another Symposium</volume_title>', $isbn, '', false],
            'missing ISBN' => [[], '', '', '', false],
            'invalid ISBN' => [[], '', '9780262033849', '', false],
            'blacklisted ISBN-13' => [['ISBN' => ['9780918678072']], '', '9780918678072', '', false],
            'blacklisted ISBN-10' => [['ISBN' => ['9780918678072']], '', '0918678072', '', false],
            'blacklisted ISBN with dashes' => [['ISBN' => ['0-918678-07-2']], '', '978-0-918678-07-2', '', false],
            'blacklisted ISBN with spaces' => [['ISBN' => ['9780918678072']], '', '978 0 918678 07 2', '', false],
            'duplicate OpenURL ISBN' => [[], '<isbn>9798400722783</isbn>', $isbn, '', false],
            'conflicting REST ISBN' => [['ISBN' => ['9798400722783']], '', $isbn, '', false],
            'empty REST ISBN list' => [['ISBN' => []], '', $isbn, '', false],
            'malformed REST ISBN' => [['ISBN' => '9780262033848'], '', $isbn, '', false],
            'malformed REST ISBN member' => [['ISBN' => [$isbn, ['9780262033848']]], '', $isbn, '', false],
            'blacklisted secondary ISBN' => [['ISBN' => [$isbn, '9780918678072']], '', $isbn, '', false],
            'invalid REST ISBN member' => [['ISBN' => [$isbn, '9780262033849']], '', $isbn, '', false],
            'associative REST ISBN' => [['ISBN' => ['print' => $isbn]], '', $isbn, '', false],
            'REST ISSN' => [['ISSN' => ['1234-5679']], '', $isbn, '', false],
            'REST ISSN type' => [['issn-type' => [['value' => '1234-5679', 'type' => 'print']]], '', $isbn, '', false],
            'malformed REST ISSN' => [['ISSN' => null], '', $isbn, '', false],
            'empty REST ISSN lists' => [['ISSN' => [], 'issn-type' => []], '', $isbn, '', true],
            'OpenURL ISSN' => [[], '<issn>1234-5679</issn>', $isbn, '', false],
            'OpenURL electronic ISSN' => [[], '<eissn>1234-5679</eissn>', $isbn, '', false],
            'OpenURL periodical' => [[], '<journal_title>Proceedings of the Example Conference</journal_title>', $isbn, '', false],
            'REST issue' => [['issue' => '2'], '', $isbn, '', false],
            'REST issue null' => [['issue' => null], '', $isbn, '', false],
            'OpenURL issue' => [[], '<issue>2</issue>', $isbn, '', false],
            'citation ISBN conflict' => [[], '', $isbn, '|isbn=9798400722783', false],
            'citation ISBN invalid' => [[], '', $isbn, '|isbn=9780262033849', false],
            'trailing newline ISBN' => [[], '', "9780262033848\n", '', false],
            'conflicting ISBN alias' => [[], '', $isbn, '|isbn13=9798400722783', false],
            'citation ISSN' => [[], '', $isbn, '|issn=1234-5679', false],
            'citation issue' => [[], '', $isbn, '|issue=2', false],
            'archived citation' => [[], '', $isbn, '|archive-url=https://web.archive.org/web/20240101000000/https://example.org/paper', false],
            'publication year conflict' => [[], '<year>2024</year>', $isbn, '|year=2019', false],
            'publication year agrees' => [[], '<year>2024</year>', $isbn, '|year=2024', true],
            'documented online year' => [['published-online' => (object) ['date-parts' => [[2023]]],
                'published-print' => (object) ['date-parts' => [[2024]]]], '<year>2024</year>', $isbn, '|year=2023', true],
            'REST year conflict' => [['issued' => (object) ['date-parts' => [[2023]]]], '<year>2024</year>', $isbn, '', false],
            'invalid month' => [['issued' => (object) ['date-parts' => [[2024, 99, 1]]]], '', $isbn, '', false],
            'invalid day' => [['issued' => (object) ['date-parts' => [[2024, 2, 30]]]], '', $isbn, '', false],
            'valid REST-only leap day' => [['issued' => (object) ['date-parts' => [[2024, 2, 29]]]], '', $isbn, '', true],
            'valid month precision' => [['issued' => (object) ['date-parts' => [[2024, 2]]]], '', $isbn, '', true],
            'multiple date rows' => [['issued' => (object) ['date-parts' => [[2024], [2025]]]], '', $isbn, '', false],
            'invalid month type' => [['issued' => (object) ['date-parts' => [[2024, '2']]]], '', $isbn, '', false],
            'widely separated publication years' => [['published-online' => (object) ['date-parts' => [[1994]]],
                'published-print' => (object) ['date-parts' => [[2024]]]], '<year>2024</year>', $isbn, '|year=1994', false],
            'REST-only pre-ISBN year' => [['issued' => (object) ['date-parts' => [[1955]]]], '', $isbn, '', false],
            'citation-only pre-ISBN year' => [[], '', $isbn, '|year=1955', false],
            'malformed year' => [['issued' => (object) ['date-parts' => [[true]]]], '', $isbn, '', false],
            'series conflict' => [[], '<series_title>Example Series</series_title>', $isbn, '|series=Unrelated Series', false],
            'series agreement' => [[], '<series_title>Example Series</series_title>', $isbn, '|series=Example Series', true],
            'duplicate XML series' => [[], '<series_title>A</series_title><series_title>B</series_title>', $isbn, '', false],
            'pre-ISBN publication year' => [[], '<year>1955</year>', $isbn, '', false],
            'future publication year' => [[], '<year>9999</year>', $isbn, '', false],
            'conflicting API page ranges' => [['page' => '50-60'], '<first_page>10</first_page><last_page>15</last_page>', $isbn, '', false],
            'conflicting citation page ranges' => [[], '<first_page>10</first_page><last_page>15</last_page>', $isbn, '|pages=50–60', false],
            'matching citation page ranges' => [['page' => '10-15'], '<first_page>10</first_page><last_page>15</last_page>', $isbn, '|pages=10–15', true],
            'contained page range' => [['page' => '10-15'], '<first_page>10</first_page><last_page>15</last_page>', $isbn, '|pages=11–12', true],
            'outside single page' => [[], '<first_page>10</first_page><last_page>15</last_page>', $isbn, '|page=90', false],
            'reversed page ranges' => [['page' => '15-10'], '<first_page>15</first_page><last_page>10</last_page>', $isbn, '', false],
            'reversed citation range' => [[], '<first_page>10</first_page><last_page>15</last_page>', $isbn, '|pages=12–11', false],
            'first-page-only corroborated by REST' => [['page' => '10-15'], '<first_page>10</first_page>', $isbn, '|page=12', true],
            'first-page-only disagreement' => [['page' => '11-15'], '<first_page>10</first_page>', $isbn, '', false],
            'last-page-only invalid' => [[], '<last_page>15</last_page>', $isbn, '', false],
            'overflow page range' => [['page' => '10-99999999999999999999999'], '', $isbn, '', false],
            'single page pin cite' => [[], '<first_page>10</first_page><last_page>15</last_page>', $isbn, '|page=12', true],
            'REST article number' => [['article-number' => '12345'], '', $isbn, '', false],
            'existing article number' => [[], '', $isbn, '|article-number=12345', false],
            'unverified subtitle' => [['subtitle' => ['A different paper']], '', $isbn, '', false],
            'valid ISBN type' => [['isbn-type' => [(object) ['value' => $isbn, 'type' => 'print']]], '', $isbn, '', true],
            'conflicting ISBN type' => [['isbn-type' => [(object) ['value' => '9798400722783', 'type' => 'print']]], '', $isbn, '', false],
            'malformed ISBN type' => [['isbn-type' => [(object) ['value' => $isbn, 'type' => true]]], '', $isbn, '', false],
            'translated title' => [[], '', $isbn, '|trans-title=Another title', false],
            'script title' => [[], '', $isbn, '|script-title=ja:Example', false],
            'script journal' => [[], '', $isbn, '|script-journal=ja:Example', false],
            'conference URL' => [[], '', $isbn, '|conference-url=https://example.org/event', false],
            'malformed REST volume' => [['volume' => ['1']], '', $isbn, '', false],
            'null REST volume' => [['volume' => null], '', $isbn, '', false],
            'non-numeric REST volume' => [['volume' => 'One'], '', $isbn, '', false],
            'non-numeric OpenURL volume' => [[], '<volume>One</volume>', $isbn, '', false],
            'zero volume' => [['volume' => 0], '<volume>0</volume>', $isbn, '', false],
            'overflow volume' => [[], '<volume>99999999999999999999999</volume>', $isbn, '', false],
            'duplicate OpenURL volume' => [[], '<volume>1</volume><volume>2</volume>', $isbn, '', false],
            'different API volumes' => [['volume' => '2'], '<volume>1</volume>', $isbn, '', false],
            'different citation volume' => [[], '<volume>1</volume>', $isbn, '|volume=2', false],
            'unverified citation volume' => [[], '', $isbn, '|volume=2', false],
            'REST-only volume' => [['volume' => '1'], '', $isbn, '', false],
            'matching volumes' => [['volume' => '1'], '<volume>1</volume>', $isbn, '|volume=1', true],
            'integer REST volume' => [['volume' => 1], '<volume>1</volume>', $isbn, '', true],
            'OpenURL-only volume' => [[], '<volume>1</volume>', $isbn, '|volume=1', true],
            'citation-only contradictory dates' => [[], '', $isbn, '|year=2020|date=2024', false],
            'citation-only adjacent dates not documented' => [[], '', $isbn, '|year=2023|date=2024', false],
            'citation-only matching date and year' => [[], '', $isbn, '|year=2024|date=2024-01-01', true],
            'citation-only future year with existing ISBN' => [[], '', $isbn, '|year=9999|isbn=9780262033848', false],
            'malformed REST date with zero month' => [['issued' => (object) ['date-parts' => [[2024, 0]]]], '', $isbn, '', false],
            'valid leap day corroborated by OpenURL' => [['issued' => (object) ['date-parts' => [[2024, 2, 29]]]], '<year>2024</year>', $isbn, '', true],
            'invalid leap day' => [['issued' => (object) ['date-parts' => [[2023, 2, 29]]]], '', $isbn, '', false],
            'nonnumeric REST pages versus numeric XML' => [['page' => 'A10-A15'], '<first_page>10</first_page><last_page>15</last_page>', $isbn, '', false],
            'nonnumeric XML pages versus numeric REST' => [['page' => '10-15'], '<first_page>A10</first_page><last_page>A15</last_page>', $isbn, '', false],
            'unhandled alphanumeric pages on both APIs' => [['page' => 'A10-A15'], '<first_page>A10</first_page><last_page>A15</last_page>', $isbn, '', false],
            'nonnumeric citation locator' => [[], '<first_page>10</first_page><last_page>15</last_page>', $isbn, '|pages=A10–A15', false],
            'pin cite before XML first page' => [[], '<first_page>10</first_page>', $isbn, '|page=9', false],
            'pin cite at XML first page' => [[], '<first_page>10</first_page>', $isbn, '|page=10', true],
            'pin cite after XML first page with unknown end' => [[], '<first_page>10</first_page>', $isbn, '|page=15', true],
            'REST only page range contains pin cite' => [['page' => '10-15'], '', $isbn, '|page=12', true],
            'REST only page range excludes pin cite' => [['page' => '10-15'], '', $isbn, '|page=16', false],
            'duplicate XML first page' => [[], '<first_page>10</first_page><first_page>11</first_page>', $isbn, '', false],
            'duplicate XML last page' => [[], '<first_page>10</first_page><last_page>15</last_page><last_page>16</last_page>', $isbn, '', false],
            'malformed REST page list' => [['page' => ['10-15']], '', $isbn, '', false],
            'explicit null REST page' => [['page' => null], '', $isbn, '', false],
            'duplicate identical ISBN type' => [['isbn-type' => [(object) ['value' => $isbn, 'type' => 'print'], (object) ['value' => $isbn, 'type' => 'print']]], '', $isbn, '', true],
            'contradictory equivalent ISBN types' => [['isbn-type' => [(object) ['value' => $isbn, 'type' => 'print'], (object) ['value' => '0262033844', 'type' => 'electronic']]], '', $isbn, '', false],
            'blacklisted typed ISBN without REST ISBN list' => [['isbn-type' => [(object) ['value' => '9780918678072', 'type' => 'print']]], '', $isbn, '', false],
            'duplicate equivalent REST ISBNs' => [['ISBN' => [$isbn, '0262033844']], '', $isbn, '', true],
            'malformed REST ISBN boolean' => [['ISBN' => [true]], '', $isbn, '', false],
        ];
    }

    #[DataProvider('crossrefBookProceedingsCitationConflicts')]
    public function testCrossrefBookProceedingsCitationConflict(string $field, string $value, bool $verified): void {
        $doi = '10.5555/example-proceedings-paper';
        $paper = 'An Example Numerical Method';
        $proceedings = 'Proceedings of the Example Conference';
        $record = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper .
            '</article_title><volume_title>' . $proceedings . '</volume_title><isbn>9780262033848</isbn>' .
            '<volume>7</volume></query>');
        $rest = (object) ['DOI' => $doi, 'type' => 'proceedings-article', 'title' => [$paper],
            'container-title' => [$proceedings], 'ISBN' => ['9780262033848'], 'volume' => 7];
        $template = $this->make_citation('{{cite journal|title=' . $paper . '|journal=' . $proceedings . '|doi=' . $doi . '}}');
        $template->set($field, $value);
        $original = $template->parsed_text();
        if ($verified) {
            $this->assertNotNull(verified_crossref_book_proceedings($template, $doi, $record, $rest));
        } else {
            $this->assertNull(verified_crossref_book_proceedings($template, $doi, $record, $rest));
        }
        $this->assertSame($original, $template->parsed_text());
    }

    /** @return array<string, array{string, string, bool}> */
    public static function crossrefBookProceedingsCitationConflicts(): array {
        return [
            'different template DOI' => ['doi', '10.5555/other', false],
            'different cited paper' => ['title', 'An Unrelated Paper', false],
            'different cited conference' => ['journal', 'Proceedings of Another Conference', false],
            'generic series instead of volume title' => ['journal', 'Lecture Notes in Computer Science', false],
            'matching placeholder volume' => ['CITATION_BOT_PLACEHOLDER_volume', '7', true],
            'conflicting placeholder volume' => ['CITATION_BOT_PLACEHOLDER_volume', '8', false],
            'placeholder issue' => ['CITATION_BOT_PLACEHOLDER_issue', '2', false],
        ];
    }

    #[DataProvider('crossrefBookProceedingsTitleCases')]
    public function testCrossrefBookProceedingsTitles(string $paper, string $proceedings, bool $verified): void {
        $doi = '10.5555/example-proceedings-paper';
        $record = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper .
            '</article_title><volume_title>' . $proceedings . '</volume_title><isbn>9780262033848</isbn></query>');
        $rest = (object) ['DOI' => $doi, 'type' => 'proceedings-article', 'title' => [$paper],
            'container-title' => [$proceedings], 'ISBN' => ['9780262033848']];
        $template = $this->make_citation('{{cite journal|title=' . $paper . '|journal=' . $proceedings . '|doi=' . $doi . '}}');
        $original = $template->parsed_text();
        $result = verified_crossref_book_proceedings($template, $doi, $record, $rest);
        $this->assertSame($verified, $result !== null);
        $this->assertSame($original, $template->parsed_text());
    }

    /** @return array<string, array{string, string, bool}> */
    public static function crossrefBookProceedingsTitleCases(): array {
        return [
            'valid titles' => ['An Example Numerical Method', 'Proceedings of the Example Conference', true],
            'paper is access error' => ['Page not found', 'Proceedings of the Example Conference', false],
            'volume is access error' => ['An Example Numerical Method', 'Page not found', false],
            'paper is generic' => ['No Title', 'Proceedings of the Example Conference', false],
            'volume is generic' => ['An Example Numerical Method', 'No Title', false],
            'paper is CMS token' => ['[node:title]', 'Proceedings of the Example Conference', false],
            'volume is CMS token' => ['An Example Numerical Method', '[site:name]', false],
            'volume is error 404' => ['An Example Numerical Method', '404 Not Found', false],
            'paper is forbidden' => ['403 Forbidden', 'Proceedings of the Example Conference', false],
            'volume is access challenge' => ['An Example Numerical Method', 'Just a moment', false],
            'paper is None' => ['None', 'Proceedings of the Example Conference', false],
            'encoded CMS paper token' => ['&#91;node:title&#93;', 'Proceedings of the Example Conference', false],
            'encoded CMS volume token' => ['An Example Numerical Method', '&#91;site:name&#93;', false],
            'volume is known access gate' => ['An Example Numerical Method', 'Checking your browser', false],
        ];
    }

    public function testCrossrefBookProceedingsWithoutRestIsbn(): void {
        $doi = '10.5555/example-proceedings-paper';
        $record = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>Example Paper</article_title>' .
            '<volume_title>Example Proceedings</volume_title><isbn>9780262033848</isbn></query>');
        $rest = (object) ['DOI' => $doi, 'type' => 'proceedings-article', 'title' => ['Example Paper'],
            'container-title' => ['Example Proceedings']];
        $template = $this->make_citation('{{cite journal|title=Example Paper|journal=Example Proceedings|doi=' . $doi . '}}');
        $this->assertNotNull(verified_crossref_book_proceedings($template, $doi, $record, $rest));
    }

    #[DataProvider('crossrefBookProceedingsIntegrationCases')]
    public function testCrossrefBookProceedingsConversion(string $doi, string $extra, string $type, bool $convert): void {
        // Synthetic metadata under representative publisher namespaces; no network.
        $paper = 'An Example Numerical Method';
        $proceedings = 'Proceedings of the Example Conference';
        $record = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper .
            '</article_title><volume_title>' . $proceedings . '</volume_title><isbn>9780262033848</isbn>' .
            '<year>2024</year><first_page>10</first_page><last_page>15</last_page></query>');
        $rest = (object) ['DOI' => $doi, 'type' => $type, 'title' => [$paper],
            'container-title' => [$proceedings], 'ISBN' => ['9780262033848']];
        $citation = '{{cite journal|title=' . $paper . '|journal=' . $proceedings . '|doi=' . $doi .
            '|last=Example|pages=10–15|date=2024|publisher=Example Press' . $extra . '}}';
        $this->with_function_stubs([
            'doi_works' => true,
            'doi_active' => true,
            'bot_curl_exec' => '',
            'curl_exec' => false,
            'sleep' => 0,
            'query_crossref' => $record,
            'query_crossref_newapi' => $rest,
        ], function () use ($citation, $convert, $paper, $proceedings, $doi): void {
            $template = $this->make_citation($citation);
            expand_by_doi($template, true);
            $this->assertSame($convert ? 'cite book' : 'cite journal', $template->wikiname());
            $this->assertSame($convert ? $proceedings : $paper, $template->get('title'));
            $this->assertSame($convert ? $paper : '', $template->get('chapter'));
            $this->assertSame($convert ? '' : $proceedings, $template->get('journal'));
            $this->assertSame($doi, $template->get('doi'));
            $this->assertSame('10–15', $template->get('pages'));
            $this->assertSame('Example', $template->get('last'));
            $this->assertSame('Example Press', $template->get('publisher'));
            if (!$convert && !str_contains($citation, '|isbn=')) {
                $this->assertTrue($template->blank('isbn'));
            }
            if ($convert) {
                $this->assertSame('2024', $template->get('date'));
                $this->assertSame('978026203384', crossref_proceedings_isbn_key($template->get('isbn')));
                $updated = $template->parsed_text();
                $again = $this->make_citation($updated);
                expand_by_doi($again, true);
                $this->assertSame($updated, $again->parsed_text());
            }
        });
    }

    /** @return array<string, array{string, string, string, bool}> */
    public static function crossrefBookProceedingsIntegrationCases(): array {
        $doi = '10.5555/example-proceedings-paper';
        return [
            'unknown prefix' => [$doi, '', 'proceedings-article', true],
            'IEEE' => ['10.1109/EXAMPLE.2024.1234567', '', 'proceedings-article', true],
            'Springer' => ['10.1007/978-3-031-00000-0_1', '', 'proceedings-article', true],
            'SIAM' => ['10.1137/1.9781611970000.1', '', 'proceedings-article', true],
            'ASME' => ['10.1115/EXAMPLE2024-12345', '', 'proceedings-article', true],
            'AIAA' => ['10.2514/6.2024-1234', '', 'proceedings-article', true],
            'SAE' => ['10.4271/2024-01-1234', '', 'proceedings-article', true],
            'existing ISBN-10' => [$doi, '|isbn=0-262-03384-4', 'proceedings-article', true],
            'existing conflicting ISBN' => [$doi, '|isbn=9798400722783', 'proceedings-article', false],
            'citation issue' => [$doi, '|issue=2', 'proceedings-article', false],
            'citation ISSN' => [$doi, '|issn=1234-5679', 'proceedings-article', false],
            'archived source' => [$doi, '|url=https://example.org/paper|archive-url=https://web.archive.org/web/20240101000000/https://example.org/paper|archive-date=2024-01-01', 'proceedings-article', false],
            'journal article' => [$doi, '', 'journal-article', false],
            'whole proceedings' => [$doi, '', 'proceedings', false],
            'book chapter' => [$doi, '', 'book-chapter', false],
        ];
    }

    public function testCrossrefBookProceedingsPlaceholderConversion(): void {
        $doi = '10.5555/example-proceedings-paper';
        $paper = 'An Example Numerical Method';
        $proceedings = 'Proceedings of the Example Conference';
        $record = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper .
            '</article_title><volume_title>' . $proceedings . '</volume_title><isbn>9780262033848</isbn>' .
            '<year>2024</year><first_page>10</first_page><last_page>15</last_page></query>');
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $record,
            'query_crossref_newapi' => (object) ['DOI' => $doi, 'type' => 'proceedings-article',
                'title' => [$paper], 'container-title' => [$proceedings], 'ISBN' => ['9780262033848']],
        ], function () use ($doi, $paper, $proceedings): void {
            $template = $this->make_citation('{{cite journal|title=' . $paper . '|journal=' . $proceedings . '|doi=' . $doi . '}}');
            $template->rename('title', 'CITATION_BOT_PLACEHOLDER_title');
            $template->rename('journal', 'CITATION_BOT_PLACEHOLDER_journal');
            expand_by_doi($template, true);
            $this->assertSame('cite book', $template->wikiname());
            $this->assertSame($proceedings, $template->get('title'));
            $this->assertSame($paper, $template->get('chapter'));
            $this->assertStringNotContainsString('CITATION_BOT_PLACEHOLDER', $template->parsed_text());

            $source = '{{cite journal|title=' . $paper . '|journal=' . $proceedings . '|doi=' . $doi . '}}';
            $processed = $this->process_citation($source);
            $this->assertSame('cite book', $processed->wikiname());
            $this->assertSame($paper, $processed->get('chapter'));
            $this->assertSame($proceedings, $processed->get('title'));
            $this->assertStringNotContainsString('CITATION_BOT_PLACEHOLDER', $processed->parsed_text());
            $updated = $processed->parsed_text();
            $this->assertSame($updated, $this->process_citation($updated)->parsed_text());
        });
    }

    #[DataProvider('crossrefBookProceedingsAtomicCases')]
    public function testCrossrefBookProceedingsAtomicConversion(string $extra, bool $expected): void {
        $paper = 'An Example Numerical Method';
        $volume = 'Proceedings of the Example Conference';
        $doi = '10.5555/example-proceedings-paper';
        $template = $this->make_citation('{{cite journal|title=' . $paper . '|journal=' . $volume .
            '|doi=' . $doi . '|last=Example|pages=10–15' . $extra . '}}');
        $before = $template->parsed_text();
        $this->assertSame($expected, $template->convert_verified_proceedings_atomically($paper, $volume, '9780262033848'));
        if (!$expected) {
            $this->assertSame($before, $template->parsed_text());
            return;
        }
        $this->assertSame('cite book', $template->wikiname());
        $this->assertSame($volume, $template->get('title'));
        $this->assertSame($paper, $template->get('chapter'));
        $this->assertSame($doi, $template->get('doi'));
        $this->assertSame('Example', $template->get('last'));
        $this->assertSame('10–15', $template->get('pages'));
        $this->assertSame('978026203384', crossref_proceedings_isbn_key($template->get('isbn')));
    }

    /** @return array<string, array{string, bool}> */
    public static function crossrefBookProceedingsAtomicCases(): array {
        return [
            'ordinary citation' => ['|year=2024', true],
            'protected title' => ['|trans-title=Other title', false],
            'ISBN addition rejected after rename' => ['|year=1955', false],
            'archive must stay attached' => ['|url=https://example.org/paper|archive-url=https://web.archive.org/web/20240101000000/https://example.org/paper|archive-date=2024-01-01', false],
            'existing conflicting ISBN' => ['|isbn=9798400722783', false],
            'periodical issue' => ['|issue=2', false],
            'periodical ISSN' => ['|issn=1234-5679', false],
        ];
    }

    public function testCrossrefBookProceedingsPunctuationDoesNotCollapse(): void {
        $this->assertFalse(crossref_proceedings_titles_match('A-B', 'AB'));
        $this->assertFalse(crossref_proceedings_titles_match('Part II', 'Part III'));
        $this->assertTrue(crossref_proceedings_titles_match('A  Paper', 'A Paper'));
        $this->assertFalse(crossref_proceedings_titles_match('CO oxidation', 'Co oxidation'));
        $this->assertFalse(crossref_proceedings_titles_match('Measurement of x', 'Measurement of X'));
        $this->assertFalse(crossref_proceedings_titles_match('A Paper', 'a paper'));
    }

    public function testCrossrefBookProceedingsDeclineStillAddsLocators(): void {
        $doi = '10.5555/example-proceedings-paper';
        $paper = 'An Example Numerical Method';
        $volume = 'Proceedings of the Example Conference';
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper .
            '</article_title><volume_title>' . $volume . '</volume_title><year>2024</year>' .
            '<first_page>10</first_page><last_page>15</last_page></query>');
        $rest = (object) ['DOI' => $doi, 'type' => 'proceedings-article', 'title' => [$paper],
            'container-title' => [$volume], 'page' => '10-15'];
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $paper, $volume): void {
            $template = $this->make_citation('{{cite journal|title=' . $paper . '|journal=' . $volume . '|doi=' . $doi . '}}');
            expand_by_doi($template, true);
            $this->assertSame('cite journal', $template->wikiname());
            $this->assertSame($paper, $template->get('title'));
            $this->assertSame($volume, $template->get('journal'));
            $this->assertTrue($template->blank(['isbn', 'chapter']));
            $this->assertSame('2024', $template->year());
            $this->assertSame('10–15', $template->get('pages'));
        });
    }

    public function testCrossrefBookProceedingsDeclineWithWrongDoiDoesNotEnrich(): void {
        $doi = '10.5555/example-proceedings-paper';
        $paper = 'An Example Numerical Method';
        $volume = 'Proceedings of the Example Conference';
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper .
            '</article_title><volume_title>' . $volume . '</volume_title><year>2024</year>' .
            '<first_page>10</first_page><last_page>15</last_page></query>');
        $rest = (object) ['DOI' => '10.5555/wrong', 'type' => 'proceedings-article', 'title' => [$paper],
            'container-title' => [$volume]];
        $template = $this->make_citation('{{cite journal|title=' . $paper . '|journal=' . $volume . '|doi=' . $doi . '}}');
        $before = $template->parsed_text();
        enrich_declined_crossref_proceedings($template, $doi, $xml, $rest);
        $this->assertSame($before, $template->parsed_text());
    }

    public function testCrossrefBookProceedingsJournalConflictGuardStillRuns(): void {
        $doi = '10.5555/example-proceedings-paper';
        $paper = 'An Example Numerical Method';
        $volume = 'Proceedings of the Example Conference';
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper .
            '</article_title><volume_title>' . $volume . '</volume_title><isbn>9780262033848</isbn></query>');
        $rest = (object) ['DOI' => $doi, 'type' => 'journal-article', 'title' => [$paper],
            'container-title' => ['Unrelated Journal']];
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref' => $xml, 'query_crossref_newapi' => $rest,
        ], function () use ($doi, $paper, $volume): void {
            $template = $this->make_citation('{{cite journal|title=' . $paper . '|journal=' . $volume .
                '|conference=Example Conference|doi=' . $doi . '}}');
            expand_by_doi($template, true);
            $this->assertSame($doi, $template->conflicting_journal_doi);
            $this->assertSame('cite journal', $template->wikiname());
            $this->assertTrue($template->blank('isbn'));
        });
    }

    /** @param array<string, mixed> $overrides */
    #[DataProvider('crossrefBookProceedingsFallbackCases')]
    public function testCrossrefBookProceedingsFallbackSafety(array $overrides, string $xml_fields, string $extra, string $year, string $pages): void {
        $doi = '10.5555/example-proceedings-paper';
        $paper = 'An Example Numerical Method';
        $volume = 'Proceedings of the Example Conference';
        $xml = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $paper .
            '</article_title><volume_title>' . $volume . '</volume_title>' . $xml_fields . '</query>');
        $rest = (object) array_replace(['DOI' => $doi, 'type' => 'proceedings-article',
            'title' => [$paper], 'container-title' => [$volume]], $overrides);
        $template = $this->make_citation('{{cite journal|title=' . $paper . '|journal=' . $volume .
            '|doi=' . $doi . '|last=Example|publisher=Example Press' . $extra . '}}');
        $before = $template->parsed_text();
        $before_date = $template->get('date');
        $before_year = $template->get('year');
        $before_page = $template->get('page');
        $before_at = $template->get('at');
        enrich_declined_crossref_proceedings($template, $doi, $xml, $rest);
        $this->assertSame('cite journal', $template->wikiname());
        $this->assertSame($paper, $template->get('title'));
        $this->assertSame($volume, $template->get('journal'));
        $this->assertSame($doi, $template->get('doi'));
        $this->assertSame('Example', $template->get('last'));
        $this->assertSame('Example Press', $template->get('publisher'));
        $this->assertTrue($template->blank(['isbn', 'chapter']));
        // add_if_new('year', ...) stores a newly imported year in date=.
        $this->assertSame($year !== '' ? $year : $before_date, $template->get('date'));
        $this->assertSame($before_year, $template->get('year'));
        $this->assertSame($before_page, $template->get('page'));
        $this->assertSame($before_at, $template->get('at'));
        $this->assertSame($pages, $template->get('pages'));
        if ($year === '' && $pages === '') {
            $this->assertSame($before, $template->parsed_text());
        }
        $updated = $template->parsed_text();
        enrich_declined_crossref_proceedings($template, $doi, $xml, $rest);
        $this->assertSame($updated, $template->parsed_text());
    }

    /** @return array<string, array{array<string, mixed>, string, string, string, string}> */
    public static function crossrefBookProceedingsFallbackCases(): array {
        $xml = '<year>2024</year><first_page>10</first_page><last_page>15</last_page>';
        return [
            'normal fallback' => [['page' => '10-15'], $xml, '', '2024', '10–15'],
            'wrong DOI' => [['DOI' => '10.5555/wrong'], $xml, '', '', ''],
            'wrong title' => [['title' => ['Other paper']], $xml, '', '', ''],
            'wrong container' => [['container-title' => ['Other conference']], $xml, '', '', ''],
            'wrong type' => [['type' => 'journal-article'], $xml, '', '', ''],
            'reversed XML range' => [[], '<year>2024</year><first_page>15</first_page><last_page>10</last_page>', '', '', ''],
            'conflicting REST range' => [['page' => '11-15'], $xml, '', '', ''],
            'nonnumeric REST pages' => [['page' => 'A10-A15'], $xml, '', '', ''],
            'malformed REST date' => [['issued' => (object) ['date-parts' => [[2024, 13]]]], $xml, '', '', ''],
            'article number never becomes pages' => [['article-number' => '42'], $xml, '', '2024', ''],
            'preserve page alias' => [[], $xml, '|page=12', '2024', ''],
            'preserve date alias' => [[], $xml, '|date=2024', '', '10–15'],
            'preserve at locator' => [[], $xml, '|at=Section 2', '2024', ''],
            'complete range from REST' => [['page' => '10-15'], '<first_page>10</first_page>', '', '', '10–15'],
            'no metadata' => [[], '', '', '', ''],
        ];
    }

    public function testCrossrefBookProceedingsRollbackPreservesAsin(): void {
        $paper = 'An Example Numerical Method';
        $volume = 'Proceedings of the Example Conference';
        $template = $this->make_citation('{{cite journal|title=' . $paper . '|journal=' . $volume .
            '|doi=10.5555/example-proceedings-paper|year=2024|asin=B012345678}}');
        $before = $template->parsed_text();
        // Adding an ISBN normally removes ASIN; the transaction must not lose it.
        $this->assertFalse($template->convert_verified_proceedings_atomically($paper, $volume, '9780262033848'));
        $this->assertSame($before, $template->parsed_text());
        $this->assertSame('B012345678', $template->get('asin'));
    }

    public function testCrossrefBookProceedingsUrlMetadataSurvives(): void {
        $paper = 'An Example Numerical Method';
        $volume = 'Proceedings of the Example Conference';
        $url = 'https://example.org/paper.pdf';
        $template = $this->make_citation('{{cite journal|title=' . $paper . '|journal=' . $volume .
            '|doi=10.5555/example-proceedings-paper|year=2024|url=' . $url . '|url-access=free|format=PDF}}');
        $before = $template->parsed_text();
        // A conservative refusal is acceptable, but a successful conversion must preserve all three values.
        if ($template->convert_verified_proceedings_atomically($paper, $volume, '9780262033848')) {
            $this->assertSame('cite book', $template->wikiname());
            $this->assertSame($url, $template->get('chapter-url'));
            $this->assertSame('free', $template->get('chapter-url-access'));
            $this->assertSame('PDF', $template->get('chapter-format'));
            $this->assertTrue($template->blank(['url', 'url-access', 'format']));
        } else {
            $this->assertSame($before, $template->parsed_text());
        }
    }

    public function testAcmJournalArticleKeepsItsPeriodical(): void {
        $doi = '10.1145/358589.358596';
        $title = 'Improving computer program readability to aid modification';
        $journal = 'Communications of the ACM';
        $record = new SimpleXMLElement('<query><doi>' . $doi . '</doi><journal_title>' . $journal .
            '</journal_title><article_title>' . $title . '</article_title><volume>25</volume><issue>8</issue>' .
            '<year>1982</year><first_page>512</first_page><last_page>521</last_page></query>');
        $this->with_function_stubs([
            'doi_works' => true,
            'doi_active' => true,
            'bot_curl_exec' => '',
            'curl_exec' => false,
            'sleep' => 0,
            'query_crossref' => $record,
            'query_crossref_newapi' => (object) [
                'DOI' => $doi, 'type' => 'journal-article', 'title' => [$title], 'container-title' => [$journal],
            ],
        ], function () use ($doi, $title, $journal): void {
            $template = $this->process_citation('{{cite journal|title=' . $title . '|journal=' . $journal . '|doi=' . $doi . '}}');
            $this->assertSame('cite journal', $template->wikiname());
            $this->assertSame($title, $template->get('title'));
            $this->assertSame($journal, $template->get('journal'));
            $this->assertSame('8', $template->get('issue'));
            $this->assertSame('', $template->get('chapter'));
        });
    }

    public function testCrossrefContributorDecodesHtmlEntitiesBeforeNameFormatting(): void {
        $template = $this->make_citation('{{cite journal|title=Example|doi=10.5555/example}}');
        $record = new SimpleXMLElement(
            '<query><doi>' . '10.5555/example' . '</doi><article_title>Example</article_title><journal_title>Example Journal</journal_title>' .
            '<contributors><contributor contributor_role="author"><surname>M&amp;amp;uuml;ller</surname>' .
            '<given_name>Fran&amp;amp;ccedil;ois</given_name></contributor>' .
            '<contributor contributor_role="author"><surname>Smith&amp;#60;ref&amp;#62;Test&amp;#60;/ref&amp;#62;</surname>' .
            '<given_name>Jane</given_name></contributor></contributors></query>'
        );
        $this->assertTrue(uopz_set_return('doi_works', true));
        $this->assertTrue(uopz_set_return('query_crossref', $record));
        $this->assertTrue(uopz_set_return('query_crossref_newapi', (object) []));
        try {
            expand_by_doi($template, true);
            $this->assertSame('Müller', $template->get('last1'));
            $this->assertSame('François', $template->get('first1'));
            $this->assertStringContainsString('&#60;', $template->get('last2'));
            $this->assertStringNotContainsString('<', $template->get('last2'));
            $this->assertStringNotContainsString('<Ref>', $template->parsed_text());
        } finally {
            $this->assertTrue(uopz_unset_return('query_crossref_newapi'));
            $this->assertTrue(uopz_unset_return('query_crossref'));
            $this->assertTrue(uopz_unset_return('doi_works'));
        }
    }

    public function testCrossrefStopsAfterTwoUnusableResponses(): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub Crossref');
        }
        $attempts = 0;
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return('bot_curl_exec', static function () use (&$attempts): string {
            return ++$attempts === 1 ? '' : '<broken';
        }, true);
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return('sleep', 0);
        try {
            $this->assertNull(query_crossref('10.1000/coverage-fixture'));
            $this->assertSame(2, $attempts);
        } finally {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return('sleep');
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return('bot_curl_exec');
        }
    }

    public function testJournalDoiDoesNotEnrichProceedingsCitation(): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub DOI metadata');
        }

        $doi = '10.7155/jgaa.00318';
        $record = new SimpleXMLElement(
            '<query><doi>' . $doi . '</doi><article_title>Superpatterns and Universal Point Sets</article_title>' .
            '<journal_title>Journal of Graph Algorithms and Applications</journal_title>' .
            '<year>2014</year><volume>18</volume><issue>2</issue>' .
            '<first_page>177</first_page><last_page>209</last_page></query>'
        );
        $stubs = [
            'bot_curl_exec' => '',
            'curl_exec' => false,
            'sleep' => 0,
            'doi_works' => true,
            'doi_active' => true,
            'query_crossref' => $record,
            'query_crossref_newapi' => (object) ['type' => 'journal-article'],
        ];
        foreach ($stubs as $name => $value) {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_set_return($name, $value);
        }
        try {
            $proceedings = '[[International Symposium on Graph Drawing|Proc. 21st International Symposium on Graph Drawing (GD 2013)]]';
            $citation = $this->process_citation(
                '{{citation|contribution=Superpatterns and universal point sets|title=' . $proceedings .
                '|year=2013|doi=' . $doi . '|bibcode=2013arXiv1308.0403B|s2cid=6229641}}'
            );
            $this->assertSame('Superpatterns and universal point sets', $citation->get('contribution'));
            $this->assertSame($proceedings, $citation->get('title'));
            $this->assertSame('2013', $citation->get('year'));
            $this->assertSame($doi, $citation->get('doi'));
            foreach (['journal', 'volume', 'issue', 'pages'] as $parameter) {
                $this->assertNull($citation->get2($parameter), $parameter);
            }
        } finally {
            foreach (array_keys($stubs) as $name) {
                /** @psalm-suppress UnusedFunctionCall */
                uopz_unset_return($name);
            }
        }
    }

    public function testProceedingsCitationRejectsJournalDoiJson(): void {
        $doi = '10.7155/jgaa.00318';
        $citation = $this->make_citation(
            '{{cite book|chapter=Superpatterns and universal point sets|' .
            'title=Proceedings of the 21st International Symposium on Graph Drawing|year=2013|doi=' . $doi . '}}'
        );
        $original = $citation->parsed_text();
        process_doi_json($citation, $doi, [
            'DOI' => $doi,
            'type' => 'article-journal',
            'title' => 'Superpatterns and Universal Point Sets',
            'container-title' => 'Journal of Graph Algorithms and Applications',
            'volume' => '18',
            'issue' => '2',
            'pages' => '177-209',
        ]);
        $this->assertSame($original, $citation->parsed_text());

        if (function_exists('uopz_set_return')) {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_set_return('get_unpaywall_url', static function (): string {
                throw new LogicException('A DOI for a different version must not supply an open access URL');
            }, true);
            try {
                get_open_access_url($citation);
            } finally {
                /** @psalm-suppress UnusedFunctionCall */
                uopz_unset_return('get_unpaywall_url');
            }
        }

        process_bibcode_data($citation, (object) [
            'title' => ['Superpatterns and Universal Point Sets'],
            'pub' => 'Journal of Graph Algorithms and Applications',
            'volume' => '18',
            'page' => ['177-209'],
        ]);
        $this->assertSame($original, $citation->parsed_text());
    }

    public function testProceedingsCitationCanUseProceedingsDoiJson(): void {
        $doi = '10.1000/proceedings';
        foreach (['proceedings-article', 'article-journal'] as $type) {
            $citation = $this->make_citation(
                '{{cite book|chapter=Example paper|title=Proceedings of the Example Symposium|doi=' . $doi . '}}'
            );
            process_doi_json($citation, $doi, [
                'DOI' => $doi,
                'type' => $type,
                'container-title' => 'Proceedings of the Example Symposium',
                'pages' => '1-12',
            ]);
            $this->assertSame('1–12', $citation->get('pages'));
        }
    }

    public function testCrossRefNewApiParserAcceptsObjectMessage(): void {
        $result = parse_crossref_newapi_response(
            '{"status":"ok","message":{"title":["Expected title"]}}'
        );

        $this->assertNotNull($result);
        $this->assertSame(['Expected title'], $result->title);
    }

    public function testCrossRefNewApiParserRejectsNonObjectMessage(): void {
        foreach (['[]', 'null', '"metadata"', '42', 'true'] as $message) {
            $result = parse_crossref_newapi_response(
                '{"status":"ok","message":' . $message . '}'
            );
            $this->assertNull($result);
        }
    }

    public function testCrossRefNewApiParserRejectsInvalidEnvelope(): void {
        $this->assertNull(parse_crossref_newapi_response('not json'));
        $this->assertNull(parse_crossref_newapi_response('{"status":"error","message":{}}'));
        $this->assertNull(parse_crossref_newapi_response('{"status":[],"message":{}}'));
    }

    public function testCrossRefNewApiParserRejectsMalformedNestedFields(): void {
        foreach ([
            '{"status":"ok","message":{"title":{}}}',
            '{"status":"ok","message":{"title":[{}]}}',
            '{"status":"ok","message":{"subtitle":"bad"}}',
            '{"status":"ok","message":{"type":[]}}',
            '{"status":"ok","message":{"article-number":{}}}',
        ] as $response) {
            $this->assertNull(parse_crossref_newapi_response($response));
        }
    }

    public function testCrossRefNewApiParserNormalizesScalarTitleEntries(): void {
        $result = parse_crossref_newapi_response(
            '{"status":"ok","message":{"title":[123],"subtitle":[true],"type":"journal-article"}}'
        );
        $this->assertNotNull($result);
        $this->assertSame(['123'], $result->title);
        $this->assertSame(['1'], $result->subtitle);
    }

    #[DataProvider('doiNegotiationGuardCases')]
    public function testDoiNegotiationWhenOpenUrlIsUnavailable(string $doi, string $url, bool $requestExpected, string $name = 'cite report'): void {
        $title = 'A Report on an Example Publication';
        $requests = 0;
        $response = json_encode([
            'DOI' => $doi, 'type' => 'report', 'title' => $title, 'publisher' => 'Example Publisher',
            'issued' => ['date-parts' => [[1996]]], 'page' => '50-77',
        ], JSON_THROW_ON_ERROR);
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'query_crossref' => null, 'curl_exec' => false, 'sleep' => 0,
            'bot_curl_exec' => static function (CurlHandle $handle) use ($response, &$requests): string {
                if (str_starts_with((string) curl_getinfo($handle, CURLINFO_EFFECTIVE_URL), 'https://doi.org/')) {
                    ++$requests;
                    return $response;
                }
                return '';
            },
        ], function () use ($doi, $url, $title, $requestExpected, $name, &$requests): void {
            $template = $this->make_citation('{{' . $name . '|title=' . $title . '|doi=' . $doi . $url . '}}');
            $before = $template->parsed_text();
            expand_by_doi($template, true);
            $this->assertSame($requestExpected ? 1 : 0, $requests);
            if (!$requestExpected) {
                $this->assertSame($before, $template->parsed_text());
                return;
            }
            $this->assertSame('Example Publisher', $template->get('publisher'));
            $this->assertSame('50–77', $template->get('pages'));
        });
    }

    /** @return array<string, array{string, string, bool, 3?: string}> */
    public static function doiNegotiationGuardCases(): array {
        return [
            'recognized NIST report' => ['10.6028/NIST.SP.800-53r5', '', false],
            'NIST in cite web' => ['10.6028/NIST.SP.800-53r5', '', false, 'cite web'],
            'NIST in CS2' => ['10.6028/NIST.SP.800-53r5', '', false, 'citation'],
            'encoded NIST DOI in a protected citation' => ['((10.6028%2FNIST.SP.800-53r5))', '', false],
            'RFC in an unsupported template' => ['10.17487/RFC9110', '', false, 'cite thesis'],
            'Springer chapter without OpenURL' => ['10.1007/978-3-540-78646-7_73', '', false, 'cite web'],
            'encoded Springer DOI in a protected citation' => ['((10.1007%2F978-3-540-78646-7_73))', '', false, 'cite web'],
            'IEEE in unsupported template' => ['10.1109/IEEESTD.2015.7106435', '', false, 'cite report'],
            'ASTM in unsupported template' => ['10.1520/D638-14', '', false, 'cite report'],
            'recognized RFC with a conflicting citation URL' => [
                '10.17487/RFC9110', '|url=https://www.rfc-editor.org/rfc/rfc1950.html', false,
            ],
            'other report DOI still uses content negotiation' => ['10.5555/example-report', '', true],
        ];
    }

    /** @param array<string, string> $identifiers */
    #[DataProvider('negotiatedDoiIdentityCases')]
    public function testNegotiatedDoiIdentity(
        array $identifiers, bool $expected, string $venue = '', string $doi = '10.1145/3772318.3790723'
    ): void {
        $response = json_encode($identifiers + [
            'type' => 'paper-conference', 'title' => 'An Example Conference Paper',
            'container-title' => 'An Example Conference', 'page' => '50-77',
        ], JSON_THROW_ON_ERROR);
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'query_crossref' => null,
            'bot_curl_exec' => $response, 'curl_exec' => false, 'sleep' => 0,
        ], function () use ($doi, $expected, $venue): void {
            $input = $venue === '' ? '{{cite web|doi=' . $doi . '}}' :
                '{{cite journal|doi=' . $doi . '|journal=' . $venue . '|title=An Existing Paper}}';
            $template = $this->process_citation($input);
            $this->assertSame($doi, $template->get('doi'));
            $this->assertSame($expected ? 'An Example Conference Paper' : ($venue === '' ? '' : 'An Existing Paper'), $template->get('title'));
            $this->assertSame($expected ? '50–77' : '', $template->get('pages'));
        });
    }

    /** @return array<string, array{array<string, string>, bool, 2?: string, 3?: string}> */
    public static function negotiatedDoiIdentityCases(): array {
        return [
            'wrong DOI' => [['DOI' => '10.1145/3772318.3790724'], false],
            'conflicting aliases' => [['DOI' => '10.1145/3772318.3790723', 'doi' => '10.1145/3772318.3790724'], false],
            'matching ACM DOI is insufficient' => [['DOI' => '10.1145/EXAMPLE'], false, '', '10.1145/example'],
            'matching lowercase ACM DOI key' => [['doi' => '10.1145/3772318.3790723'], false],
            'ACM record omits the DOI' => [[], false],
            'matching non-ACM DOI' => [['DOI' => '10.9999/NEGOTIATED-EXAMPLE'], true, '', '10.9999/negotiated-example'],
            'matching lowercase non-ACM DOI key' => [['doi' => '10.9999/negotiated-example'], true, '', '10.9999/negotiated-example'],
            'existing ACM venue cannot be verified through negotiation' => [
                ['DOI' => '10.1145/3772318.3790723'], false, 'Proceedings of the Existing Conference',
            ],
        ];
    }

    public function testEncodedDoiNegotiationPreservesPlusAndMatchesResponse(): void {
        $citation_doi = '10.9999%2Fexample+label';
        $doi = '10.9999/example+label';
        $request_urls = [];
        $response = json_encode(['DOI' => $doi, 'doi' => $citation_doi, 'type' => 'article-journal',
            'title' => 'An Example Article', 'page' => '50-77'], JSON_THROW_ON_ERROR);
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'query_crossref' => null, 'curl_exec' => false, 'sleep' => 0,
            'bot_curl_exec' => static function (CurlHandle $handle) use (&$request_urls, $response): string {
                $url = (string) curl_getinfo($handle, CURLINFO_EFFECTIVE_URL);
                if (!str_starts_with($url, 'https://doi.org/')) {
                    return '';
                }
                $request_urls[] = $url;
                return $response;
            },
        ], function () use ($citation_doi, &$request_urls): void {
            $template = $this->process_citation('{{cite web|doi=((' . $citation_doi . '))}}');
            $this->assertNotEmpty($request_urls);
            foreach ($request_urls as $url) {
                $this->assertStringContainsString('example%2Blabel', $url);
            }
            $this->assertSame($citation_doi, $template->get('doi'));
            $this->assertSame('An Example Article', $template->get('title'));
            $this->assertSame('50–77', $template->get('pages'));
        });
    }

    /** @param array<string, mixed> $metadata */
    #[DataProvider('acmNegotiatedJournalCases')]
    public function testAcmNegotiationRequiresVerifiedJournalRecord(array $metadata, bool $import): void {
        $doi = '10.1145/3772318.3790723';
        $response = json_encode($metadata + ['title' => 'An Example Article', 'page' => '50-77'], JSON_THROW_ON_ERROR);
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'query_crossref' => null, 'bot_curl_exec' => $response,
            'curl_exec' => false, 'sleep' => 0,
        ], function () use ($doi, $import): void {
            $template = $this->process_citation('{{cite web|doi=' . $doi . '}}');
            $this->assertSame($doi, $template->get('doi'));
            $this->assertSame($import ? 'cite journal' : 'cite web', $template->wikiname());
            $this->assertSame($import ? 'An Example Article' : '', $template->get('title'));
            $this->assertSame($import ? '50–77' : '', $template->get('pages'));
            $this->assertTrue($template->blank('isbn'));
        });
    }

    /** @return array<string, array{array<string, mixed>, bool}> */
    public static function acmNegotiatedJournalCases(): array {
        $doi = '10.1145/3772318.3790723';
        $journal = ['type' => 'article-journal', 'container-title' => 'An Example Journal'];
        $proceedings = ['DOI' => $doi, 'container-title' => 'Proceedings of an Example Conference', 'ISBN' => ['9798400722783']];
        return [
            'matching journal DOI' => [$journal + ['DOI' => $doi], true],
            'matching lowercase journal DOI key' => [$journal + ['doi' => $doi], true],
            'journal missing DOI' => [$journal, false],
            'journal with conflicting DOI' => [$journal + ['DOI' => '10.1145/3772318.3790724'], false],
            'typeless proceedings' => [$proceedings, false],
            'proceedings with unknown type' => [$proceedings + ['type' => 'article'], false],
            'journal type with proceedings ISBN' => [$proceedings + ['type' => 'article-journal'], false],
            'journal type with missing journal' => [['DOI' => $doi, 'type' => 'article-journal'], false],
            'journal type with malformed journal' => [['DOI' => $doi, 'type' => 'article-journal', 'container-title' => true], false],
            'journal type with ambiguous journals' => [[
                'DOI' => $doi, 'type' => 'article-journal', 'container-title' => ['An Example Journal', 'Other Journal'],
            ], false],
        ];
    }

    public function testDoiJsonHelpersRejectObjectsAndBadPaths(): void {
        $this->assertNull(doi_json_scalar((object) ['bad' => 'shape']));
        $this->assertNull(doi_json_get(['issued' => 'bad'], ['issued', 'date-parts', 0, 0]));
        $this->assertNull(doi_json_get(['issn' => (object) ['bad' => true]], ['issn', 0]));
        $this->assertSame('2026', doi_json_scalar(2026));
        $this->assertSame(
            2026,
            doi_json_get(['issued' => ['date-parts' => [[2026]]]], ['issued', 'date-parts', 0, 0])
        );
    }

    public function testProcessDoiJsonIgnoresMalformedNestedValues(): void {
        $template = $this->make_citation('{{cite journal}}');
        process_doi_json($template, '10.1000/test', [
            'DOI' => '10.1000/test',
            'issued' => (object) ['date-parts' => [[2026]]],
            'ISBN' => (object) ['unexpected' => true],
            'issn' => (object) ['unexpected' => true],
            'author' => [
                ['given' => (object) ['unexpected' => true], 'family' => 'Valid'],
                'not-an-array',
            ],
            'URL' => [],
            'title' => (object) ['unexpected' => true],
            'type' => 'article-journal',
        ]);

        $this->assertNull($template->get2('title'));
        $this->assertNull($template->get2('year'));
    }

    /**
     * @param Template $template
     * @param array<string, mixed> $json
     */
    private function processDoiJsonOffline(Template $template, array $json): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to guard offline DOI metadata tests');
        }
        $requests = new ArrayObject();
        $this->assertTrue(uopz_set_return('curl_exec', static function () use ($requests): never {
            $requests->append(true);
            throw new LogicException('Unexpected network request while applying DOI JSON metadata');
        }, true));
        try {
            process_doi_json($template, '10.1000/offline-metadata', ['DOI' => '10.1000/offline-metadata'] + $json);
            $this->assertCount(0, $requests);
        } finally {
            $this->assertTrue(uopz_unset_return('curl_exec'));
        }
    }

    /**
     * @param string $citation
     * @param list<mixed> $editors
     * @param string $expected
     */
    #[DataProvider('doiJsonEditorsProvider')]
    public function testDoiJsonMetadataEditors(string $citation, array $editors, string $expected): void {
        $template = $this->make_citation($citation);
        $this->processDoiJsonOffline($template, ['type' => 'book', 'editor' => $editors]);
        $this->assertSame($expected, $template->parsed_text());
    }

    /** @return array<string, array{string, list<mixed>, string}> */
    public static function doiJsonEditorsProvider(): array {
        $person = ['given' => 'Jane', 'family' => 'Smith'];
        return [
            'given and family' => ['{{cite book}}', [$person], '{{cite book| editor-first1=Jane | editor-last1=Smith }}'],
            'given only' => ['{{cite book}}', [['given' => 'Prince']], '{{cite book| editor1=Prince }}'],
            'literal name' => ['{{cite book}}', [['literal' => 'Example Consortium']], '{{cite book| editor1=Example Consortium }}'],
            'malformed entries do not consume a number' => ['{{cite book}}', [null, 'invalid', $person], '{{cite book| editor-first1=Jane | editor-last1=Smith }}'],
            'invalid given field cannot become citation text' => ['{{cite book}}', [['given' => ['bad'], 'family' => 'Smith']], '{{cite book| editor-last1=Smith }}'],
            'rejected contributor stops the list' => ['{{cite book}}', [['literal' => 'author'], $person], '{{cite book}}'],
            'existing editor is preserved' => ['{{cite book|editor=Original Editor}}', [$person], '{{cite book|editor=Original Editor}}'],
            'journal does not acquire book editors' => ['{{cite journal|title=Original title}}', [$person], '{{cite journal|title=Original title}}'],
        ];
    }

    #[DataProvider('doiJsonAuthorDateSuffixesProvider')]
    public function testDoiJsonMetadataAuthorDateSuffixes(string $name, string $expected): void {
        $template = $this->make_citation('{{cite book}}');
        $this->processDoiJsonOffline($template, ['type' => 'book', 'author' => [['literal' => $name]]]);
        $this->assertSame($expected, $template->parsed_text());
    }

    /** @return array<string, array{string, string}> */
    public static function doiJsonAuthorDateSuffixesProvider(): array {
        $person = '{{cite book| last1=Smith | first1=Jane }}';
        return [
            'birth and death' => ['Smith, Jane, 1900-1980', $person],
            'birth only' => ['Smith, Jane, 1900-', $person],
            'death only' => ['Smith, Jane, -1980', $person],
            'digits in a corporate name' => ['3M', '{{cite book| author1=3M }}'],
        ];
    }

    #[DataProvider('doiJsonFieldValuesProvider')]
    public function testDoiJsonMetadataFieldValues(mixed $value, ?string $publisher): void {
        $citation = '{{cite book|title=Original title}}';
        $template = $this->make_citation($citation);
        $this->processDoiJsonOffline($template, [
            'type' => 'book', 'title' => 'Replacement title', 'publisher' => $value,
        ]);
        $this->assertSame('Original title', $template->get2('title'));
        $this->assertSame($publisher, $template->get2('publisher'));
        $this->assertSame(
            $publisher === null ? $citation : '{{cite book|title=Original title |publisher=Fixture Press }}',
            $template->parsed_text()
        );
    }

    /** @return array<string, array{mixed, string|null}> */
    public static function doiJsonFieldValuesProvider(): array {
        return [
            'scalar' => ['Fixture Press', 'Fixture Press'],
            'single-item array' => [['Fixture Press'], 'Fixture Press'],
            'nested single-item arrays' => [[[['Fixture Press']]], 'Fixture Press'],
            'null' => [null, null],
            'empty string' => ['', null],
            'empty array' => [[], null],
            'multiple values' => [['Fixture Press', 'Other Press'], null],
            'nested multiple values' => [[['Fixture Press', 'Other Press']], null],
            'associative array' => [['name' => 'Fixture Press'], null],
            'object' => [(object) ['name' => 'Fixture Press'], null],
            'false' => [false, null],
            'array placeholder' => ['Array', null],
            'unknown placeholder' => ['Unknown', null],
            'PDF filename' => ['metadata.PDF', null],
        ];
    }

    #[DataProvider('doiJsonWorkTypesProvider')]
    public function testDoiJsonMetadataWorkTypes(
        string $type,
        bool $has_container,
        string $expected_name,
        string $title,
        ?string $chapter
    ): void {
        $json = [
            'type' => $type, 'title' => 'Fixture Title',
            'publisher' => 'Fixture Press', 'publisher-location' => 'Paris',
        ];
        if ($has_container) {
            $json['container-title'] = 'Fixture Collection';
        }
        $template = $this->make_citation('{{cite book}}');
        $this->processDoiJsonOffline($template, $json);
        $this->assertSame($expected_name, $template->wikiname());
        $this->assertSame($title, $template->get2('title'));
        $this->assertSame($chapter, $template->get2('chapter'));
        $this->assertSame('Fixture Press', $template->get2('publisher'));
        $this->assertSame('Paris', $template->get2('location'));
        $this->assertSame(
            '{{' . $expected_name . '| title=' . $title . ' |' .
                ($chapter === null ? '' : ' chapter=' . $chapter . ' |') .
                ' publisher=Fixture Press | location=Paris }}',
            $template->parsed_text()
        );

        $original = '|title=Original title|chapter=Original chapter|publisher=Original press|location=Rome}}';
        $preserved = $this->make_citation('{{cite book' . $original);
        $this->processDoiJsonOffline($preserved, $json);
        $this->assertSame('{{cite book' . $original, $preserved->parsed_text());
    }

    /** @return iterable<string, array{string, bool, string, string, string|null}> */
    public static function doiJsonWorkTypesProvider(): iterable {
        foreach (['other', 'software'] as $type) {
            yield $type . ' with container' => [$type, true, 'cite book', 'Fixture Collection', 'Fixture Title'];
            yield $type . ' without container' => [$type, false, 'cite book', 'Fixture Title', null];
        }
        foreach (['', 'graphic', 'report', 'report-component', 'standard'] as $type) {
            yield 'standalone ' . $type => [$type, false, 'cite book', 'Fixture Title', null];
        }
        foreach (['thesis', 'dissertation', 'dissertation-thesis'] as $type) {
            yield $type => [$type, false, 'cite thesis', 'Fixture Title', null];
        }
    }

    public function testDoiJsonMetadataStandardPrefersStandardsBodyToPublisher(): void {
        $template = $this->make_citation('{{cite book}}');
        $this->processDoiJsonOffline($template, [
            'type' => 'standard', 'title' => 'Fixture Standard',
            'standards-body' => ['name' => 'Fixture Standards Body'], 'publisher' => 'Other Publisher',
        ]);
        $this->assertSame('{{cite book| title=Fixture Standard | publisher=Fixture Standards Body }}', $template->parsed_text());
    }

    /** @param array<string, mixed> $dates */
    #[DataProvider('doiJsonYearsProvider')]
    public function testDoiJsonMetadataYearPrecedence(array $dates, ?string $expected): void {
        $json = ['type' => 'book', ...$dates];
        $template = $this->make_citation('{{cite book}}');
        $this->processDoiJsonOffline($template, $json);
        $this->assertSame($expected, $template->get2('date'));
        $this->assertNull($template->get2('year'));
        $this->assertSame($expected === null ? '{{cite book}}' : '{{cite book| date=' . $expected . ' }}', $template->parsed_text());

        foreach (['{{cite book|date=1999-06-15}}', '{{cite book|year=1999}}'] as $citation) {
            $preserved = $this->make_citation($citation);
            $this->processDoiJsonOffline($preserved, $json);
            $this->assertSame($citation, $preserved->parsed_text());
        }
    }

    /** @return array<string, array{array<string, mixed>, string|null}> */
    public static function doiJsonYearsProvider(): array {
        $created = ['created' => ['date-parts' => [[2002]]]];
        $printed = ['published-print' => ['date-parts' => [[2003]]]];
        return [
            'issued wins' => [['issued' => ['date-parts' => [[2001]]], ...$created, ...$printed], '2001'],
            'created fallback' => [[...$created, ...$printed], '2002'],
            'invalid issued falls back' => [['issued' => ['date-parts' => [['Unknown']]], ...$created, ...$printed], '2002'],
            'zero issued falls back' => [['issued' => ['date-parts' => [[0]]], ...$created], '2002'],
            'print fallback' => [['issued' => null, 'created' => ['date-parts' => [[]]], ...$printed], '2003'],
            'unusable dates stay absent' => [['issued' => ['date-parts' => [['invalid']]], 'created' => null], null],
        ];
    }

    #[DataProvider('doiJsonHandleTypesProvider')]
    public function testDoiJsonMetadataHandleExtraction(string $type): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub Handle resolution');
        }
        $handles = new ArrayObject();
        $this->assertTrue(uopz_set_return('hdl_works', static function (string $handle) use ($handles): string {
            $handles->append($handle);
            return 'https://example.test/fulltext';
        }, true));
        try {
            foreach ([
                'https://hdl.handle.net/2027.42/1234' => '2027.42/1234',
                'https://example.test/item' => null,
            ] as $url => $expected) {
                $template = $this->make_citation('{{cite book}}');
                $this->processDoiJsonOffline($template, ['type' => $type, 'URL' => $url]);
                $this->assertSame($expected, $template->get2('hdl'));
                $this->assertNull($template->get2('url'));
                $this->assertSame($type === 'thesis' ? 'cite thesis' : 'cite book', $template->wikiname());
            }
            $this->assertSame(['2027.42/1234'], $handles->getArrayCopy());
        } finally {
            $this->assertTrue(uopz_unset_return('hdl_works'));
        }
    }

    /** @return array<string, array{string}> */
    public static function doiJsonHandleTypesProvider(): array {
        return ['thesis' => ['thesis'], 'standard' => ['standard']];
    }

    public function testBiorxivParserRejectsMalformedNestedFields(): void {
        $status = null;
        $this->assertNull(parse_biorxiv_publication_response(
            '{"messages":[{"status":{}}],"collection":[{"published_doi":{}}]}',
            $status
        ));
        $this->assertNull($status);

        $this->assertSame(
            '10.1000/published',
            parse_biorxiv_publication_response(
                '{"messages":[{"status":"ok"}],"collection":[{"published_doi":"10.1000/published"}]}',
                $status
            )
        );
        $this->assertSame('ok', $status);
    }

    public function testBiorxivParserAcceptsUtf8Bom(): void {
        $status = null;
        $response =
            "\xEF\xBB\xBF" .
            '{"messages":[{"status":"ok"}],"collection":[{"published_doi":"10.1000/published"}]}';

        $this->assertSame(
            '10.1000/published',
            parse_biorxiv_publication_response($response, $status)
        );
        $this->assertSame('ok', $status);
    }

    public function testBiorxivParserAcceptsBomBeforeJsonWhitespace(): void {
        $status = null;
        $response =
            "\xEF\xBB\xBF \n" .
            '{"messages":[{"status":"ok"}],"collection":[{"published_doi":"10.1000/published"}]}';

        $this->assertSame(
            '10.1000/published',
            parse_biorxiv_publication_response($response, $status)
        );
        $this->assertSame('ok', $status);
    }

    public function testBiorxivParserRejectsInvalidUtf8(): void {
        $status = null;
        $response =
            '{"messages":[{"status":"ok"}],"collection":[{"published_doi":"10.1000/' .
            "\xFF" .
            '"}]}';

        $this->assertNull(
            parse_biorxiv_publication_response($response, $status)
        );
        $this->assertNull($status);
    }

    public function testBiorxivParserRejectsExcessiveJsonNesting(): void {
        $status = null;
        $response = str_repeat('{"x":', 140) . '1' . str_repeat('}', 140);

        $this->assertNull(
            parse_biorxiv_publication_response($response, $status)
        );
        $this->assertNull($status);
    }

    public function testBiorxivParserRejectsWrongTopLevelJsonShapes(): void {
        foreach (['[]', 'null', '"metadata"', '123', 'true'] as $response) {
            $status = 'stale';
            $this->assertNull(
                parse_biorxiv_publication_response($response, $status),
                $response
            );
            $this->assertNull($status);
        }
    }

    public function testBiorxivParserRejectsDoubleUtf8Bom(): void {
        $status = null;
        $response =
            "\xEF\xBB\xBF\xEF\xBB\xBF" .
            '{"messages":[{"status":"ok"}],"collection":[{"published_doi":"10.1000/published"}]}';

        $this->assertNull(parse_biorxiv_publication_response($response, $status));
        $this->assertNull($status);
    }

    public function testBiorxivParserRejectsBomAfterWhitespace(): void {
        $status = null;
        $response =
            " \xEF\xBB\xBF" .
            '{"messages":[{"status":"ok"}],"collection":[{"published_doi":"10.1000/published"}]}';

        $this->assertNull(parse_biorxiv_publication_response($response, $status));
        $this->assertNull($status);
    }

    public function testExpansion_doi_not_from_crossrefRG(): void {
        $text = '{{Cite journal| doi= 10.13140/RG.2.1.1002.9609|pmid=<!-- -->|pmc=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('Lesson Study as a form of in-School Professional Development', $expanded->get2('title'));
        $this->assertSame('2015', $expanded->get2('date'));
        $this->assertSame('Aoibhinn Ni Shuilleabhain', $expanded->get2('author1'));
    }

    public function testExpansion_doi_not_from_crossrefJapanJournal(): void {
        $text = '{{cite journal|doi=10.11429/ppmsj1919.17.0_48|pmid=<!-- -->|pmc=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('On the Interaction of Elementary Particles. I', $expanded->get2('title'));
        $this->assertSame('1935', $expanded->get2('date'));
        $this->assertSame('Proceedings of the Physico-Mathematical Society of Japan. 3rd Series', $expanded->get2('journal'));
        $this->assertSame('17', $expanded->get2('volume'));
        $this->assertSame('YUKAWA', $expanded->get2('last1'));
        $this->assertSame('Hideki', $expanded->get2('first1'));
    }

    /** See https://www.doi.org/demos.html  NOT ALL EXPAND AT THIS TIME */
    public function testExpansion_doi_not_from_crossrefBook(): void {
        $expanded = $this->make_citation('{{Cite journal}}');
        expand_doi_with_dx($expanded, '10.1017/CBO9780511983658');  // This is cross-ref doi, so for DX DOI expansion
        $this->assertSame('{{Cite book| last1=Luo | first1=Zhi-Quan | last2=Pang | first2=Jong-Shi | last3=Ralph | first3=Daniel | title=Mathematical Programs with Equilibrium Constraints | date=1996 | publisher=Cambridge University Press | isbn=978-0-521-57290-3 }}', $expanded->parsed_text());
    }

    public function testExpansion_doi_not_from_crossrefBookChapter(): void {
        $expanded = $this->make_citation('{{Cite journal}}');
        expand_doi_with_dx($expanded, '10.1002/0470841559.ch1');  // This is cross-ref doi, so for DX DOI expansion
        $this->assertSame('{{Cite book| title=Internetworking LANs and WANs | chapter=Network Concepts | date=2001 | pages=1–30 | publisher=Wiley | isbn=978-0-471-97514-4 }}', $expanded->parsed_text());
    }

    public function testExpansion_doi_not_from_crossrefDataCiteSubsets(): void {
        $expanded = $this->make_citation('{{Cite journal}}');
        expand_doi_with_dx($expanded, '10.1594/PANGAEA.726855');
        $this->assertSame('{{Cite journal| last1=Irino | first1=Tomohisa | last2=Tada | first2=Ryuji | title=Chemical and mineral compositions of sediments from ODP Site 127-797 | date=2009 }}', $expanded->parsed_text());
    }

    public function testExpansion_doi_not_from_crossrefDataCiteEarthquake(): void {
        $expanded = $this->make_citation('{{Cite journal}}');
        expand_doi_with_dx($expanded, '10.1594/GFZ.GEOFON.gfz2009kciu');
        $this->assertSame('{{Cite journal| author1=Geofon Operator | title=GEOFON event gfz2009kciu (NW Balkan Region) | date=2009 | publisher=Deutsches GeoForschungsZentrum GFZ }}', $expanded->parsed_text());
    }

    public function testExpansion_doi_not_from_crossrefDataCiteMappedVisualization(): void {
        $expanded = $this->make_citation('{{Cite journal}}');
        expand_doi_with_dx($expanded, '10.1594/PANGAEA.667386');
        $this->assertSame('{{Cite book| last1=Kraus | first1=Stefan | last2=del Valle | first2=Rodolfo | title=Geological map of Potter Peninsula (King George Island, South Shetland Islands, Antarctic Peninsula) | chapter=Impact of climate induced glacier melt on marine coastal systems, Antarctica (IMCOAST/IMCONet) | date=2008 | publisher=Pangaea }}', $expanded->parsed_text());
    }

    public function testExpansion_doi_not_from_crossrefDataCitevideo(): void {
        $expanded = $this->make_citation('{{Cite journal}}');
        expand_doi_with_dx($expanded, '10.3207/2959859860');
        $this->assertSame('{{Cite journal| last1=Kirchhof | first1=Bernd | title=Silicone oil bubbles entrapped in the vitreous base during silicone oil removal | date=2009 }}', $expanded->parsed_text());
    }

    public function testExpansion_doi_not_from_crossref_fISTIC_Journal(): void {
        $expanded = $this->make_citation('{{Cite journal}}');
        expand_doi_with_dx($expanded, '10.3866/PKU.WHXB201112303');
        $this->assertSame('{{Cite journal| last3=Ning | first3=MA | last4=Wei-Zhou | first4=WANG | last1=Yu | first1=ZHANG | title=Correlation between Bond-Length Change and Vibrational Frequency Shift in Hydrogen-Bonded Complexes Revisited | journal=Acta Physico-Chimica Sinica | date=2012 | volume=28 | issue=3 | pages=499–503 }}', $expanded->parsed_text());
    }

    public function testExpansion_doi_not_from_crossref_fISTIC_Data(): void {
        $expanded = $this->make_citation('{{Cite journal}}');
        expand_doi_with_dx($expanded, '10.3972/water973.0145.db');
        $this->assertSame('{{Cite journal}}', $expanded->parsed_text());
    }

    public function testExpansion_doi_not_from_crossref_ISTIC_Thesis(): void {
        $expanded = $this->make_citation('{{Cite journal}}');
        expand_doi_with_dx($expanded, '10.7666/d.y351065');
        $this->assertSame('{{Cite journal}}', $expanded->parsed_text());
    }

    public function testExpansion_doi_not_from_crossref_JaLC_Journal(): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub DOI content negotiation');
        }
        $expanded = $this->make_citation('{{Cite journal}}');
        $doi = '10.11467/isss2003.7.1_11';
        $response = json_encode([
            'DOI' => $doi,
            'type' => 'article-journal',
            'title' => '大学におけるWebメールとターミナルサービスの研究',
            'container-title' => 'Society for Standardization Studies',
            'author' => [
                ['family' => '竹本', 'given' => '賢太郎'],
                ['family' => '川東', 'given' => '正美'],
                ['family' => '久保', 'given' => '信行'],
                ['family' => '左近', 'given' => '多喜男'],
            ],
            'issued' => ['date-parts' => [[2009]]],
            'volume' => '7',
            'page' => '11-20',
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return('bot_curl_exec', $response);
        try {
            expand_doi_with_dx($expanded, $doi);
        } finally {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return('bot_curl_exec');
        }
        $this->assertSame('{{Cite journal| last1=竹本 | first1=賢太郎 | last2=川東 | first2=正美 | last3=久保 | first3=信行 | last4=左近 | first4=多喜男 | title=大学におけるWebメールとターミナルサービスの研究 | journal=Society for Standardization Studies | date=2009 | volume=7 | pages=11–20 }}', $expanded->parsed_text());
    }

    public function testExpansion_doi_not_from_crossref_JaLC_JournalChecksCiteJournal107875LeadingAuthor200(): void {
        $expanded = $this->make_citation('{{Cite journal}}');
        expand_doi_with_dx($expanded, '10.7875/leading.author.2.e008');
        $this->assertSame('{{Cite journal| last1=川崎 | first1=努 | title=植物における免疫誘導と病原微生物の感染戦略 | journal=領域融合レビュー | date=2013 | volume=2 }}', $expanded->parsed_text());
    }

    public function testExpansion_doi_not_from_crossref_mEDRA_Journal(): void {
        $expanded = $this->make_citation('{{Cite journal}}');
        expand_doi_with_dx($expanded, '10.1430/8105');
        if ($expanded->get2('title') === null) {
            $this->markTestSkipped('doi.org API did not respond (rate limit or outage)');
        }
        $this->assertSame("{{Cite journal| author1=Romano Prodi | title=L'Industria dopo l'euro | journal=L'Industria | date=2002 | issue=4 | pages=559–566 }}", $expanded->parsed_text());
    }

    public function testExpansion_doi_not_from_crossref_mEDRA_Monograph(): void {
        $expanded = $this->make_citation('{{Cite journal}}');
        expand_doi_with_dx($expanded, '10.1392/BC1.0');
        if ($expanded->get2('title') === null) {
            $this->markTestSkipped('doi.org API did not respond (rate limit or outage)');
        }
        $this->assertSame('{{Cite journal| last1=Attanasio | first1=Piero | title=The use of Doi in eContent value chain | date=2004 | publisher=mEDRA }}', $expanded->parsed_text());
    }

    /** http://doi.airiti.com/. They allow you to easily find the RA, but they seem to no longer do meta-data http://www.airitischolar.com/doi/WhichRA/index.jsp */
    public function testExpansion_doi_not_from_crossref_airiti_journal(): void {
        $expanded = $this->make_citation('{{Cite journal}}');
        expand_doi_with_dx($expanded, '10.6620/ZS.2018.57-30');
        if ($expanded->parsed_text() === '{{Cite journal}}') {
            $this->assertSame('{{Cite journal}}', $expanded->parsed_text());
        } else {
            $this->assertSame('{{Cite journal| author1=Jun Aoyama | author2=Sam Wouthuyzen | author3=Michael J. Miller | author4=Hagi Y. Sugeha | author5=Mari Kuroki | author6=Shun Watanabe | author7=Augy Syahailatua | author8=Fadly Y. Tantu | author9=Seishi Hagihara | author10=Triyanto | author11=Tsuguo Otake | author12=Katsumi Tsukamoto | title=Reproductive Ecology and Biodiversity of Freshwater Eels around Sulawesi Island Indonesia | journal=Zoological Studies | date=2018 | volume=無 | issue=57 }}', $expanded->parsed_text());
        }
    }

    /** http://www.eidr.org/ */
    public function testExpansion_doi_not_from_crossref_eidr_Black_Panther_Movie(): void {
        $expanded = $this->make_citation('{{Cite journal}}');
        expand_doi_with_dx($expanded, '10.5240/7B2F-ED76-31F6-8CFB-4DB9-M');
        if ($expanded->get2('title') === null) {
            $this->markTestSkipped('doi.org API did not respond (rate limit or outage)');
        }
        $this->assertSame('{{Cite journal| last1=Coogler | first1=Ryan | title=Black Panther | date=2018 }}', $expanded->parsed_text());
    }

    /** http://www.kisti.re.kr/eng/ */
    public function testExpansion_doi_not_from_crossref_kisti_journal(): void {
        $expanded = $this->make_citation('{{Cite journal}}');
        expand_doi_with_dx($expanded, '10.3743/KOSIM.2011.28.2.117');
        if ($expanded->parsed_text() === '{{Cite journal}}') {
            $this->assertSame('{{Cite journal}}', $expanded->parsed_text());
        } else {
            $this->assertSame('{{Cite journal| last1=Kim | first1=Byung-Kyu | last2=Kang | first2=Mu-Yeong | last3=Choi | first3=Seon-Heui | last4=Kim | first4=Soon-Young | last5=You | first5=Beom-Jong | last6=Shin | first6=Jae-Do | title=Citing Behavior of Korean Scientists on Foreign Journals in KSCD | journal=Journal of the Korean Society for Information Management | date=2011 | volume=28 | issue=2 | pages=117–133 }}', $expanded->parsed_text());
        }
    }

    /** https://publications.europa.eu/en/ */
    public function testExpansion_doi_not_from_crossref_europa_monograph(): void {
        $expanded = $this->make_citation('{{Cite journal}}');
        sleep(3);
        expand_doi_with_dx($expanded, '10.2788/14231');
        if ($expanded->has('author1')) {
            $this->assertSame('{{Cite journal| author1=European Commission. Joint Research Centre. Institute for Environment and Sustainability | last2=Vogt | first2=Jürgen | last3=Foisneau | first3=Stéphanie | title=European river and catchment database, version 2.0 (CCM2) : Analysis tools | date=2007 | publisher=Publications Office }}', $expanded->parsed_text());
        } else {
            $this->markTestSkipped('doi.org API did not respond (rate limit or outage)');
        }
    }

    public function testComplexCrossRef(): void {
        $text = '{{citation | title = Deciding the Winner of an Arbitrary Finite Poset Game is PSPACE-Complete| arxiv =<!-- -->| bibcode = <!-- --> | doi=10.1007/978-3-642-39206-1_42}}';
        $expanded = $this->process_citation($text);
        if ($expanded->get2('chapter') !== null) {
            $this->assertSame('Deciding the Winner of an Arbitrary Finite Poset Game is PSPACE-Complete', $expanded->get2('chapter'));
            $this->assertSame('Lecture Notes in Computer Science', $expanded->get2('series'));
            $this->assertSame('Automata, Languages, and Programming', $expanded->get2('title'));
        } else {
            $this->markTestSkipped('CrossRef API did not respond (rate limit or outage)');
        }
    }

    public function testThesisDOI(): void {
        $doi = '10.17077/etd.g638o927';
        $text = "{{cite journal|doi=$doi}}";
        $template = $this->make_citation($text);
        expand_doi_with_dx($template, $doi);
        $this->assertSame($doi, $template->get2('doi'));
        $this->assertSame("The caregiver's journey", $template->get2('title'));
        $this->assertSame('The University of Iowa', $template->get2('publisher'));
        $this->assertSame('2018', $template->get2('date'));
        $this->assertSame('Schumacher', $template->get2('last1'));
        $this->assertSame('Lisa Anne', $template->get2('first1'));
    }

    public function testCrossRefAddSeriesRemovesSeriesDoi1010631283310TitleTransientSemiMetallicLayerPmid(): void {
        $text = "{{Cite book | doi = 10.1063/1.2833100| title = A Transient Semi-Metallic Layer in Detonating Nitromethane|pmid=<!-- -->|pmc=<!-- -->}}";
        $template = $this->process_citation($text);
        $this->assertNull($template->get2('series'));
    }

    public function testNonSpieProceedingsRetainBookReviewGuard(): void {
        $template = $this->make_citation(
            '{{cite book|doi=10.1063/1.2833100|title=A Transient Semi-Metallic Layer in Detonating Nitromethane}}'
        );
        $crossref = (object) [
            'type' => 'proceedings-article',
            'title' => ['A Transient Semi-Metallic Layer in Detonating Nitromethane'],
            'container-title' => ['AIP Conference Proceedings'],
        ];
        $this->assertTrue(isCrossRefReviewConfusion($template, $crossref, '10.1063/1.2833100'));
    }

    public function testCrossRefAddSeriesChecksDate2008Doi1010631283310TitleAIPConferenceProceedings(): void {
        // Kind of messed up, but "matches" enough to expand
        $text = "{{Cite book | doi = 10.1063/1.2833100| title = AIP Conference Proceedings|pmid=<!-- -->|pmc=<!-- -->}}";
        $template = $this->process_citation($text);
        $this->assertSame("2008", $template->get2('date'));
    }

    public function testCrossRefAddEditors(): void {
        $text = "{{Cite book | doi = 10.1117/12.135408|pmid=<!-- -->|pmc=<!-- -->}}";
        $template = $this->process_citation($text);
        $this->assertSame("Kopera", $template->get2('editor-last1'));
    }

    #[DataProvider('malformedSpieRestContainerTitles')]
    public function testSpieExpansionContinuesWithMalformedRestContainerTitle(mixed $container_title): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub Crossref');
        }
        $record = new SimpleXMLElement(
            '<query><doi>' . '10.1117/12.703370' . '</doi><article_title>Fixture paper</article_title><volume>6505</volume><year>2007</year></query>'
        );
        $response = json_encode([
            'status' => 'ok',
            'message' => [
                'DOI' => '10.1117/12.703370',
                'type' => 'proceedings-article',
                'title' => ['Fixture paper'],
                'container-title' => $container_title,
            ],
        ], JSON_THROW_ON_ERROR);
        $stubs = [
            'doi_works' => true,
            'doi_active' => true,
            'query_crossref' => $record,
            'bot_curl_exec' => $response,
        ];
        foreach ($stubs as $name => $value) {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_set_return($name, $value);
        }
        try {
            $template = $this->make_citation('{{cite journal|doi=10.1117/12.703370}}');
            expand_by_doi($template, true);

            $this->assertSame('Fixture paper', $template->get('title'));
            $this->assertSame('6505', $template->get('volume'));
            $this->assertSame('', $template->get('series'));
        } finally {
            foreach (array_keys($stubs) as $name) {
                /** @psalm-suppress UnusedFunctionCall */
                uopz_unset_return($name);
            }
        }
    }

    /** @return array<string, array{mixed}> */
    public static function malformedSpieRestContainerTitles(): array {
        return [
            'object' => [new stdClass()],
            'scalar' => ['SPIE Proceedings'],
            'nested array' => [[['SPIE Proceedings']]],
            'missing title' => [null],
        ];
    }

    public function testSpieProceedingsSeriesFromCrossrefContainer(): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub Crossref');
        }
        $doi = '10.1117/12.703370';
        $title = 'Security, Steganography, and Watermarking of Multimedia Contents IX';
        $chapter = 'Digital imaging sensor identification (Further study)';
        $record = new SimpleXMLElement(
            '<query><doi>' . $doi . '</doi><article_title>' . $chapter . '</article_title>' .
            '<volume_title>' . $title . '</volume_title><volume>6505</volume><year>2007</year></query>'
        );
        $stubs = [
            'doi_works' => true,
            'doi_active' => true,
            'query_crossref' => $record,
            'query_crossref_newapi' => (object) [
                'DOI' => $doi,
                'type' => 'proceedings-article',
                'title' => [$chapter],
                'container-title' => ['SPIE Proceedings', $title],
            ],
        ];
        foreach ($stubs as $name => $value) {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_set_return($name, $value);
        }
        try {
            $template = $this->make_citation('{{cite journal|doi=' . $doi . '}}');
            expand_by_doi($template, true);
            $template->final_tidy();
            $this->assertSame('cite book', $template->wikiname());
            $this->assertSame($title, $template->get('title'));
            $this->assertSame($chapter, $template->get('chapter'));
            $this->assertSame('Proceedings of SPIE', $template->get('series'));
            $this->assertSame('6505', $template->get('volume'));
            // The local, sourced roster enriches editors even without REST.
            $this->assertSame('Delp III', $template->get2('editor-last1'));
            $this->assertSame('Edward J.', $template->get2('editor-first1'));
            $this->assertSame('Wong', $template->get2('editor-last2'));
            $this->assertSame('Ping Wah', $template->get2('editor-first2'));
        } finally {
            foreach (array_keys($stubs) as $name) {
                /** @psalm-suppress UnusedFunctionCall */
                uopz_unset_return($name);
            }
        }
    }

    /**
     * @param string $citation
     * @param bool $older_record
     * @param array<string, mixed> $rest_overrides
     * @param string $expected_series
     * @param string $expected_publisher
     * @param bool $expect_same_citation
     */
    #[DataProvider('spieProceedingsBookMetadataCases')]
    public function testSpieProceedingsBookMetadata(string $citation, bool $older_record, array $rest_overrides,
        string $expected_series, string $expected_publisher, bool $expect_same_citation): void {
        $warnings = [];
        $this->with_function_stubs([
            ...self::spieProceedingsStubs($older_record, $rest_overrides),
            'report_warning' => static function (string $message) use (&$warnings): void {
                $warnings[] = $message;
            },
        ], function () use ($citation, $expected_series, $expected_publisher, $expect_same_citation, &$warnings): void {
            $template = $this->make_citation($citation);
            if ($template->has('isbn')) {
                $this->assertFalse($template->incomplete());
            }
            $before = $template->parsed_text();
            $volume = $template->get('volume');
            $pages = $template->get('pages');
            $chapter_url = $template->get('chapter-url');
            $archive_url = $template->get('archive-url');
            $editor_last = $template->get('editor-last');
            $templates = [$template];
            query_doi_api([$template->get('doi')], $templates);
            $template->final_tidy();

            $this->assertSame($expected_series, $template->get('series'));
            $this->assertSame($expected_publisher, $template->get('publisher'));
            if ($volume === '17') {
                $this->assertStringContainsString('SPIE proceedings volume 133 conflicts with citation volume 17', implode("\n", $warnings));
            }
            if ($expect_same_citation) {
                $this->assertSame($before, $template->parsed_text());
            } else {
                $this->assertSame('cite book', $template->wikiname());
                $this->assertNotSame('', $template->get('chapter'));
            }
            if ($volume !== '') {
                $this->assertSame($volume, $template->get('volume'));
                $this->assertSame($pages, $template->get('pages'));
            }
            $this->assertSame($chapter_url, $template->get('chapter-url'));
            $this->assertSame($archive_url, $template->get('archive-url'));
            $this->assertSame($editor_last, $template->get('editor-last'));
        });
    }

    /**
     * @param bool $older_record
     * @param array<string, mixed> $rest_overrides
     * @param ?string $openurl_volume
     * @return array<string, mixed>
     */
    private static function spieProceedingsStubs(bool $older_record = false, array $rest_overrides = [], ?string $openurl_volume = null): array {
        if ($older_record) {
            $doi = '10.1117/12.956078';
            $volume_title = 'Optics in Missile Engineering';
            $paper_title = '&lt;title&gt;Scattering From Infrared Missile Domes&lt;/title&gt;';
            $volume = '0133';
            $year = '1978';
            $first_page = '71';
            $last_page = '77';
        } else {
            $doi = '10.1117/12.611774';
            $volume_title = 'UV/Optical/IR Space Telescopes: Innovative Technologies and Concepts II';
            $paper_title = 'Preliminary design of the Wide-Field Infrared Survey Explorer (WISE)';
            $volume = '5899';
            $year = '2005';
            $first_page = '58990R';
            $last_page = '';
        }
        // Both OpenURL records file the volume title in series_title.
        $record = new SimpleXMLElement('<query><doi>' . $doi . '</doi><series_title>' . $volume_title .
            '</series_title><volume_title>' . $volume_title . '</volume_title><article_title>' .
            htmlspecialchars($paper_title, ENT_XML1, 'UTF-8') . '</article_title><volume>' .
            htmlspecialchars($openurl_volume ?? $volume, ENT_XML1, 'UTF-8') .
            '</volume><year>' . $year . '</year><first_page>' . $first_page . '</first_page><last_page>' .
            $last_page . '</last_page></query>');
        $rest = (object) array_replace([
            'DOI' => $doi,
            'type' => 'proceedings-article',
            'title' => [$paper_title],
            'container-title' => ['SPIE Proceedings', $volume_title],
            'publisher' => 'SPIE',
            'volume' => $volume,
        ], $rest_overrides);
        return [
            'doi_works' => true,
            'doi_active' => true,
            'query_crossref' => $record,
            'query_crossref_newapi' => $rest,
        ];
    }

    /** @return array<string, array{string, bool, array<string, mixed>, string, string, bool}> */
    public static function spieProceedingsBookMetadataCases(): array {
        $wise = '{{cite book|title=UV/Optical/IR Space Telescopes: Innovative Technologies and Concepts II' .
            '|chapter=Preliminary design of the Wide-Field Infrared Survey Explorer (WISE)' .
            '|volume=5899|pages=262–273|date=10 August 2005|doi=10.1117/12.611774' .
            '|editor-last=MacEwen|editor-first=Howard A.' .
            '|chapter-url=http://wise.ssl.berkeley.edu/documents/WISESPIE_SanDiego05.pdf' .
            '|archive-url=https://web.archive.org/web/20090521083142/http://wise.ssl.berkeley.edu/documents/WISESPIE_SanDiego05.pdf' .
            '|archive-date=21 May 2009|url-status=live';
        $optics = '{{cite book|title=Optics in Missile Engineering|chapter=Scattering from Infrared Missile Domes' .
            '|year=1978|doi=10.1117/12.956078';
        return [
            'WISE book' => [$wise . '}}', false, [], 'Proceedings of SPIE', 'SPIE', false],
            'WISE DOI only' => ['{{cite journal|doi=10.1117/12.611774}}', false, [], 'Proceedings of SPIE', 'SPIE', false],
            'otherwise complete book' => [$wise . '|isbn=9780819458933|last1=Mainzer|last2=Eisenhardt|display-authors=1}}',
                false, [], 'Proceedings of SPIE', 'SPIE', false],
            '1978 proceedings with unpadded volume' => [$optics . '|volume=133|pages=71–77}}',
                true, [], 'Proceedings of SPIE', 'SPIE', false],
            '1978 book with journal locators' => [$optics . '|volume=17|page=647}}', true, [], '', '', true],
            '1978 journal with proceedings DOI' => [
                '{{cite journal|title=Scattering from infrared missile domes|journal=Opt. Eng.' .
                '|series=Optics in Missile Engineering|year=1978|volume=17|page=647|doi=10.1117/12.956078}}',
                true, [], 'Optics in Missile Engineering', '', true,
            ],
            'explicit metadata' => [$wise . '|series=SPIE Conference Proceedings|publisher=[[SPIE]]}}',
                false, [], 'SPIE Conference Proceedings', '[[SPIE]]', true],
            'comment-protected metadata' => [$wise . '|series=<!-- keep blank -->|publisher=<!-- keep blank -->}}',
                false, [], '<!-- keep blank -->', '<!-- keep blank -->', true],
            'mismatched REST DOI' => [$wise . '}}', false, ['DOI' => '10.1117/12.956078'], '', '', true],
            'missing REST DOI' => [$wise . '}}', false, ['DOI' => null], '', '', true],
            'wrong REST work type' => [$wise . '}}', false, ['type' => 'journal-article'], '', '', true],
            'malformed REST publisher' => [$wise . '}}', false, ['publisher' => ['SPIE']], 'Proceedings of SPIE', '', false],
            'conflicting book title' => [str_replace('title=UV/Optical/IR Space Telescopes: Innovative Technologies and Concepts II',
                'title=Unrelated Volume', $wise) . '}}', false, [], '', '', true],
        ];
    }

    /** @return array<string, array{string, string, string, string, string, string}> */
    public static function spieReportedBookCases(): array {
        return [
            'Wiaux' => ['10.1117/12.2501872', '10809', 'International Conference on Extreme Ultraviolet Lithography 2018',
                'Mask 3D effects experimental measurements with NA 0.55 anamorphic imaging (Conference Presentation)', '2018', '9781510622135'],
            'Lin' => ['10.1117/12.2584288', '11609', 'Extreme Ultraviolet (EUV) Lithography XII',
                'Optimization of the EUV contact layer process for 7nm FPGA production', '2021', '9781510640511'],
        ];
    }

    /** @return array<string, mixed> */
    private static function spieSingleTitleStubs(string $doi, string $volume, string $title, string $paper, string $year,
        string $page = ''): array {
        $resource = 'https://www.spiedigitallibrary.org/conference-proceedings-of-spie/' .
            $volume . '/' . mb_substr($doi, mb_strlen('10.1117/12.')) . '/paper-title/' . $doi . '.full';
        // These Crossref deposits have one container title and no volume field in REST.
        $rest = (object) [
            'DOI' => $doi, 'type' => 'proceedings-article', 'title' => [$paper], 'container-title' => [$title],
            'publisher' => 'SPIE', 'resource' => (object) ['primary' => (object) ['URL' => $resource]],
        ];
        $openurl = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' .
            htmlspecialchars($paper, ENT_XML1) . '</article_title><volume_title>' . htmlspecialchars($title, ENT_XML1) .
            '</volume_title><year>' . $year . '</year><first_page>' . $page . '</first_page></query>');
        return ['doi_works' => true, 'doi_active' => true, 'query_crossref' => $openurl, 'query_crossref_newapi' => $rest];
    }

    #[DataProvider('spieReportedBookCases')]
    public function testSpieEnrichesReportedBooks(string $doi, string $volume, string $title, string $paper, string $year, string $isbn): void {
        $stubs = self::spieSingleTitleStubs($doi, $volume, $title, $paper, $year);
        $this->with_function_stubs($stubs, function () use ($doi, $volume, $title, $paper, $year, $isbn): void {
            $book = '{{cite book|title=' . $title . '|chapter=' . $paper . '|doi=' . $doi . '|year=' . $year .
                '|isbn=' . $isbn . '|last1=First|last2=Second|display-authors=1|editor-last=Existing|page=31';
            foreach (['', '|volume=' . $volume, '|series=Proceedings of SPIE|publisher=SPIE'] as $fields) {
                $template = $this->make_citation($book . $fields . '}}');
                $this->assertFalse($template->incomplete());
                expand_by_doi($template);
                $template->final_tidy();

                $this->assertSame($volume, $template->get('volume'));
                $this->assertSame('Proceedings of SPIE', $template->get('series'));
                $this->assertSame('SPIE', $template->get('publisher'));
                $this->assertSame('31', $template->get('page'));
                $this->assertSame('Existing', $template->get('editor-last'));
                $again = $this->make_citation($template->parsed_text());
                expand_by_doi($again);
                $again->final_tidy();
                $this->assertSame($template->parsed_text(), $again->parsed_text());
            }
        });
    }

    public function testSpieSingleTitleBookRejectsConflictingEvidence(): void {
        [$doi, $volume, $title, $paper, $year, $isbn] = self::spieReportedBookCases()['Wiaux'];
        $book = '{{cite book|title=' . $title . '|chapter=' . $paper . '|doi=' . $doi . '|year=' . $year .
            '|isbn=' . $isbn . '|last1=First|last2=Second|display-authors=1';
        $original = self::spieSingleTitleStubs($doi, $volume, $title, $paper, $year);
        $rest = $original['query_crossref_newapi'];
        $openurl = self::spieSingleTitleStubs($doi, $volume, $title, $paper, $year)['query_crossref'];
        $openurl->addChild('volume', '11609');

        $cases = [
            [$book, ['query_crossref' => $openurl]],
            [$book, ['query_crossref_newapi' => (object) [...(array) $rest, 'resource' => null]]],
            [$book, ['query_crossref_newapi' => (object) [...(array) $rest, 'resource' => (object) [
                'primary' => (object) ['URL' => str_replace($doi . '.full', '10.1117/12.2584288.full', $rest->resource->primary->URL)],
            ]]]],
            [$book . '|volume=11609', []],
            [str_replace($paper, 'A different paper', $book), []],
            [str_replace($title, 'A different volume title', $book), []],
        ];
        foreach ($cases as [$citation, $overrides]) {
            $this->with_function_stubs(array_replace($original, $overrides), function () use ($citation): void {
                $template = $this->make_citation($citation . '}}');
                $before = $template->parsed_text();
                expand_by_doi($template);
                $this->assertSame($before, $template->parsed_text());
            });
        }
    }

    public function testSpieCompleteBookUsesSingleTitleRecordIfOpenUrlIsUnavailable(): void {
        [$doi, $volume, $title, $paper, $year, $isbn] = self::spieReportedBookCases()['Wiaux'];
        $stubs = self::spieSingleTitleStubs($doi, $volume, $title, $paper, $year);
        $stubs['query_crossref'] = null;
        $this->with_function_stubs($stubs, function () use ($doi, $volume, $title, $paper, $year, $isbn): void {
            $template = $this->make_citation('{{cite book|title=' . $title . '|chapter=' . $paper . '|doi=' . $doi .
                '|year=' . $year . '|isbn=' . $isbn . '|last1=First|last2=Second|display-authors=1}}');
            $this->assertFalse($template->incomplete());
            expand_by_doi($template);

            $this->assertSame($volume, $template->get('volume'));
            $this->assertSame('Proceedings of SPIE', $template->get('series'));
            $this->assertSame('SPIE', $template->get('publisher'));
        });
    }

    /** @return array<string, array{string, string, string, string, string, string, string}> */
    public static function spieCitationIdentifierCases(): array {
        $reported = self::spieReportedBookCases();
        $title = 'Extreme Ultraviolet (EUV) Lithography IX';
        return [
            'conference presentation' => [...array_slice($reported['Wiaux'], 0, 5), '45', '1080913'],
            'conference paper' => [...array_slice($reported['Lin'], 0, 5), '31', '116090V'],
            'iN7 paper' => ['10.1117/12.2299389', '10583', $title,
                'Electrical comparison of iN7 EUV hybrid and EUV single patterning BEOL metal layers', '2018', '26', '105830U'],
            'stochastic effects' => ['10.1117/12.2300541', '10583', $title,
                'Stochastic effects in EUV lithography', '2018', '53', '105831K'],
            'all-numeric' => ['10.1117/12.2299648', '10583', $title,
                'Attenuated PSM for EUV: Can they mitigate 3D mask effects?', '2018', '35', '1058312'],
        ];
    }

    private static function spieUnixrefComponent(string $doi, string $volume, string $cid, string $id = '9876543210'): string {
        $component_doi = $doi . '.' . $id;
        return '<component parent_relation="isPartOf"><doi_data><doi>' . $component_doi . '</doi><resource>' .
            'https://www.spiedigitallibrary.org/conference-presentations/' . $volume . '/' . $cid . '/paper-title/' .
            $component_doi . '</resource></doi_data></component>';
    }

    private static function spieUnixrefFixture(string $doi, string $volume, string $title, string $paper, string $components): SimpleXMLElement {
        $rest = self::spieSingleTitleStubs($doi, $volume, $title, $paper, '')['query_crossref_newapi'];
        return new SimpleXMLElement(
            '<doi_records><doi_record><crossref><conference><proceedings_metadata><proceedings_title>' .
            htmlspecialchars($title, ENT_XML1) . '</proceedings_title><publisher><publisher_name>SPIE</publisher_name></publisher>' .
            '</proceedings_metadata><conference_paper><titles><title>' . htmlspecialchars($paper, ENT_XML1) . '</title></titles>' .
            '<doi_data><doi>' . $doi . '</doi><resource>' . $rest->resource->primary->URL . '</resource></doi_data>' .
            '<component_list>' . $components . '</component_list></conference_paper></conference></crossref></doi_record></doi_records>'
        );
    }

    #[DataProvider('spieCitationIdentifierCases')]
    public function testSpieLocatorUsesRegisteredCid(
        string $doi, string $volume, string $title, string $paper, string $year, string $page, string $cid
    ): void {
        $stubs = self::spieSingleTitleStubs($doi, $volume, $title, $paper, $year, $page);
        $stubs['query_crossref_newapi']->{'article-number'} = $page;
        $stubs['query_crossref_unixref'] = self::spieUnixrefFixture($doi, $volume, $title, $paper, self::spieUnixrefComponent($doi, $volume, $cid));
        $stubs['bot_curl_exec'] = '';
        $this->with_function_stubs($stubs, function () use ($doi, $volume, $title, $paper, $year, $cid): void {
            $book = '{{cite book|title=' . $title . '|chapter=' . $paper . '|doi=' . $doi . '|year=' . $year .
                '|isbn=9781510616585|last1=First|last2=Second|display-authors=1|volume=' . $volume .
                '|publisher=SPIE|series=Proceedings of SPIE}}';
            foreach (['{{cite journal|doi=' . $doi . '}}', $book] as $input) {
                $template = $this->process_citation($input);
                $this->assertSame('cite book', $template->wikiname());
                $this->assertSame($cid, $template->get('page'));
                $this->assertSame('', $template->get('pages'));
                $this->assertSame('', $template->get('article-number'));
                $this->assertSame($volume, $template->get('volume'));
                $again = $this->process_citation($template->parsed_text());
                $this->assertSame($template->parsed_text(), $again->parsed_text());
            }
        });
    }

    public function testSpieLocatorPreservesCitedPagesAndDeclinesConflictingComponents(): void {
        [$doi, $volume, $title, $paper, $year, $page, $cid] = self::spieCitationIdentifierCases()['conference paper'];
        $book = '{{cite book|title=' . $title . '|chapter=' . $paper . '|doi=' . $doi;
        $valid = self::spieUnixrefComponent($doi, $volume, $cid);
        $stubs = self::spieSingleTitleStubs($doi, $volume, $title, $paper, $year, $page);
        $stubs['query_crossref_newapi']->{'article-number'} = $page;
        $stubs['query_crossref_unixref'] = self::spieUnixrefFixture($doi, $volume, $title, $paper, $valid);
        $this->with_function_stubs($stubs, function () use ($book, $cid): void {
            foreach (['page' => $cid, 'pages' => '12–15', 'at' => 'See Figure 2', 'p' => '31',
                'article-number' => $cid] as $field => $value) {
                $template = $this->make_citation($book . '|' . $field . '=' . $value . '}}');
                expand_by_doi($template);
                $this->assertSame($value, $template->get($field));
                if ($field !== 'page') {
                    $this->assertSame('', $template->get('page'));
                }
            }
            $template = $this->make_citation($book . '|page=<!-- keep blank -->}}');
            expand_by_doi($template);
            $this->assertSame('<!-- keep blank -->', $template->get('page'));
            $this->assertSame('', $template->get('article-number'));
        });
        $other = [
            '',
            self::spieUnixrefComponent($doi, '10583', '1058312'),
            self::spieUnixrefComponent('10.1117/12.2501872', $volume, $cid),
            $valid . self::spieUnixrefComponent($doi, $volume, '116090W', '9876543211'),
        ];
        foreach ($other as $components) {
            $stubs['query_crossref_unixref'] = self::spieUnixrefFixture($doi, $volume, $title, $paper, $components);
            $this->with_function_stubs($stubs, function () use ($book): void {
                $template = $this->make_citation($book . '}}');
                expand_by_doi($template);
                $this->assertTrue($template->blank(['page', 'pages', 'article-number']));
            });
        }
        foreach ([null, new SimpleXMLElement('<doi_records><doi_record><crossref><conference/></crossref></doi_record></doi_records>')] as $invalid) {
            $stubs['query_crossref_unixref'] = $invalid;
            $this->with_function_stubs($stubs, function () use ($book): void {
                $template = $this->make_citation($book . '}}');
                expand_by_doi($template);
                $this->assertTrue($template->blank(['page', 'pages', 'article-number']));
            });
        }
        $older_volume = '9650';
        $older_cid = '965001';
        $older_xml = self::spieUnixrefFixture($doi, $older_volume, $title, $paper, self::spieUnixrefComponent($doi, $older_volume, $older_cid));
        $this->assertSame($older_cid, spie_unixref_citation_identifier($older_xml, $doi, $paper, $title, (int) $older_volume));
    }

    /** @return array<string, array{string, string, string, string, string, string, string}> */
    public static function spieExternalPaginationCases(): array {
        return array_intersect_key(self::spieCitationIdentifierCases(), ['conference presentation' => true, 'conference paper' => true]);
    }

    #[DataProvider('spieExternalPaginationCases')]
    public function testSpieLocatorIsPreferredToNegotiatedAndCitoidPages(
        string $doi, string $volume, string $title, string $paper, string $year, string $page, string $cid
    ): void {
        $stubs = self::spieSingleTitleStubs($doi, $volume, $title, $paper, $year, $page);
        $resource = $stubs['query_crossref_newapi']->resource->primary->URL;
        $stubs['query_crossref_unixref'] = self::spieUnixrefFixture($doi, $volume, $title, $paper, self::spieUnixrefComponent($doi, $volume, $cid));
        $stubs['bot_curl_exec'] = '';
        $this->with_function_stubs($stubs, function () use ($resource, $doi, $volume, $title, $paper, $page, $cid): void {
            $citation = '{{cite book|title=' . $title . '|chapter=' . $paper . '|doi=' . $doi . '|volume=' . $volume;
            $negotiated = ['DOI' => $doi, 'type' => 'proceedings-article', 'title' => $paper, 'container-title' => $title,
                'publisher' => 'SPIE', 'resource' => ['primary' => ['URL' => $resource]], 'page' => $page];
            $new = $this->make_citation($citation . '}}');
            process_doi_json($new, $doi, $negotiated);
            $this->assertSame($cid, $new->get('page'));
            $existing = $this->make_citation($citation . '|pages=10–15}}');
            process_doi_json($existing, $doi, $negotiated);
            $this->assertSame('10–15', $existing->get('pages'));
            $this->assertSame('', $existing->get('page'));

            $citoid = json_encode([['DOI' => $doi, 'itemType' => 'conferencePaper', 'title' => $paper, 'proceedingsTitle' => $title,
                'publisher' => 'SPIE', 'url' => $resource, 'pages' => $page]], JSON_THROW_ON_ERROR);
            $this->assertTrue(uopz_set_return(Zotero::class, 'zotero_request', $citoid));
            try {
                $new = $this->make_citation($citation . '}}');
                Zotero::expand_by_zotero($new, 'https://doi.org/' . $doi, true, allow_non_profoundly_incomplete: true);
                $this->assertSame($cid, $new->get('page'));
                $existing = $this->make_citation($citation . '|page=' . $cid . '}}');
                Zotero::expand_by_zotero($existing, 'https://doi.org/' . $doi, true, allow_non_profoundly_incomplete: true);
                $this->assertSame($cid, $existing->get('page'));
                $this->assertSame('', $existing->get('pages'));
            } finally {
                $this->assertTrue(uopz_unset_return(Zotero::class, 'zotero_request'));
            }
        });
    }

    public function testSpieLocatorKeepsLegacyPagination(): void {
        $doi = '10.1117/12.535829';
        $paper = 'Characterization of ACLV for advanced technology nodes using scatterometer-based lens fingerprinting technique';
        $title = 'Optical Microlithography XVII';
        $stubs = self::spieSingleTitleStubs($doi, '5377', $title, $paper, '2004', '581');
        $stubs['query_crossref_newapi']->{'container-title'} = ['SPIE Proceedings', $title];
        $stubs['query_crossref_newapi']->resource->primary->URL = 'http://proceedings.spiedigitallibrary.org/proceeding.aspx?doi=' . $doi;
        $stubs['query_crossref_unixref'] = static function (): never {
            self::fail('A legacy SPIE proceedings deposit should keep its pagination without a CID request.');
        };
        $this->with_function_stubs($stubs, function () use ($doi, $title, $paper): void {
            $template = $this->make_citation('{{cite book|title=' . $title . '|chapter=' . $paper . '|doi=' . $doi . '}}');
            expand_by_doi($template);
            $this->assertSame('581', $template->get('page'));
        });
    }

    private const string WISE_PAPER = 'Preliminary design of the Wide-field Infrared Survey Explorer (WISE)';
    private const string WISE_VOLUME = 'UV/Optical/IR Space Telescopes: Innovative Technologies and Concepts II';
    private const string WISE_JOURNAL = 'Uv/Optical/Ir Space Telescopes: Innovative Technologies and Concepts II';

    public function testSpieConvertsReportedWiseCitationAndPreservesItsFields(): void {
        $paper_url = 'http://wise.ssl.berkeley.edu/documents/WISESPIE_SanDiego05.pdf';
        $fields = [
            'last1' => 'Mainzer', 'first1' => 'Amanda K.', 'last2' => 'Eisenhardt', 'first2' => 'Peter',
            'last3' => 'Wright', 'first3' => 'Edward L.', 'last4' => 'Liu', 'first4' => 'Feng-Chuan',
            'last5' => 'Irace', 'first5' => 'William', 'last6' => 'Heinrichsen', 'first6' => 'Ingolf',
            'last7' => 'Cutri', 'first7' => 'Roc', 'last8' => 'Duval', 'first8' => 'Valerie',
            'editor-last' => 'MacEwen', 'editor-first' => 'Howard A.',
            'date' => '10 August 2005', 'volume' => '5899', 'pages' => '262–273',
            'arxiv' => 'astro-ph/0508246', 'bibcode' => '2005SPIE.5899..262M',
            'doi' => '10.1117/12.611774', 's2cid' => '118977552',
            'archive-url' => 'https://web.archive.org/web/20090521083142/' . $paper_url,
            'archive-date' => '21 May 2009', 'access-date' => '5 March 2010', 'url-status' => 'live',
        ];
        $citation = '{{cite journal|title=' . self::WISE_PAPER . '|journal=' . self::WISE_JOURNAL .
            '|series=Proceedings of the SPIE – ' . self::WISE_VOLUME . '|url=' . $paper_url;
        foreach ($fields as $field => $value) {
            $citation .= '|' . $field . '=' . $value;
        }
        $this->with_function_stubs([
            ...self::spieProceedingsStubs(),
            'bot_curl_exec' => '',
        ], function () use ($citation, $fields, $paper_url): void {
            $template = $this->process_citation($citation . '}}');
            $this->assertSame('cite book', $template->wikiname());
            $this->assertSame(self::WISE_PAPER, $template->get('chapter'));
            $this->assertSame(self::WISE_VOLUME, $template->get('title'));
            $this->assertSame('Proceedings of SPIE', $template->get('series'));
            $this->assertSame('SPIE', $template->get('publisher'));
            $this->assertSame($paper_url, $template->get('chapter-url'));
            $this->assertSame('', $template->get('url'));
            $this->assertSame('', $template->get('journal'));
            foreach ($fields as $field => $value) {
                $this->assertSame($value, $template->get($field), $field);
            }
            $this->assertSame($template->parsed_text(), $this->process_citation($template->parsed_text())->parsed_text());
        });
    }

    public function testSpieConvertsJournalWithEscapedCrossrefPaperTitle(): void {
        $citation = '{{cite journal|title=Scattering from infrared missile domes|journal=Optics in Missile Engineering' .
            '|series=Optics in Missile Engineering|volume=133|pages=71–77|year=1978|doi=10.1117/12.956078}}';
        $this->with_function_stubs(self::spieProceedingsStubs(true), function () use ($citation): void {
            $template = $this->make_citation($citation);
            expand_by_doi($template);
            $template->final_tidy();

            $this->assertSame('cite book', $template->wikiname());
            $this->assertSame('Scattering from infrared missile domes', $template->get('chapter'));
            $this->assertSame('Optics in Missile Engineering', $template->get('title'));
            $this->assertSame('133', $template->get('volume'));
            $this->assertSame('71–77', $template->get('pages'));
            $this->assertSame('Proceedings of SPIE', $template->get('series'));
            $this->assertSame('SPIE', $template->get('publisher'));
        });
    }

    public function testSpieConversionPreservesLinkedVolumeAndExistingPublisher(): void {
        $this->with_function_stubs(self::spieProceedingsStubs(), function (): void {
            $linked_volume = '[[Proceedings volume 5899|' . self::WISE_JOURNAL . ']]';
            $template = $this->make_citation('{{cite journal|title=' . self::WISE_PAPER . '|journal=' . $linked_volume .
                '|doi=10.1117/12.611774|series=SPIE Conference Proceedings|publisher=[[SPIE]]}}');
            expand_by_doi($template);
            $template->final_tidy();

            $this->assertSame('cite book', $template->wikiname());
            $this->assertSame($linked_volume, $template->get('title'));
            $this->assertSame('SPIE Conference Proceedings', $template->get('series'));
            $this->assertSame('[[SPIE]]', $template->get('publisher'));
        });
    }

    public function testSpieConversionImportsMissingBookFieldsWithoutJournalIssue(): void {
        $record = new SimpleXMLElement('<query><doi>' . '10.1117/12.611774' . '</doi><article_title>' . self::WISE_PAPER . '</article_title>' .
            '<volume_title>' . self::WISE_VOLUME . '</volume_title><volume>5899</volume><year>2005</year>' .
            '<journal_title>SPIE Proceedings</journal_title><issue>2</issue><first_page>58990R</first_page>' .
            '<contributors><contributor contributor_role="author"><surname>Mainzer</surname>' .
            '<given_name>Amanda K.</given_name></contributor></contributors></query>');
        $this->with_function_stubs([
            ...self::spieProceedingsStubs(),
            'query_crossref' => $record,
        ], function (): void {
            $template = $this->make_citation('{{cite journal|title=' . self::WISE_PAPER .
                '|journal=' . self::WISE_JOURNAL . '|doi=10.1117/12.611774}}');
            expand_by_doi($template);
            $template->final_tidy();

            $this->assertSame('cite book', $template->wikiname());
            $this->assertSame('5899', $template->get('volume'));
            $this->assertSame('2005', $template->get('date'));
            $this->assertSame('Mainzer', $template->get('last1'));
            $this->assertSame('', $template->get('journal'));
            $this->assertSame('', $template->get('issue'));
        });
    }

    #[DataProvider('spieCrossrefVolumeConflicts')]
    public function testSpieDeclinesExpansionWhenCrossrefVolumeNumbersConflict(string $citation, bool $complete = false): void {
        $warnings = [];
        $this->with_function_stubs([
            ...self::spieProceedingsStubs(false, [], '17'),
            'report_warning' => static function (string $message) use (&$warnings): void {
                $warnings[] = $message;
            },
        ], function () use ($citation, $complete, &$warnings): void {
            $template = $this->make_citation($citation);
            $this->assertSame(!$complete, $template->incomplete());
            $before = $template->parsed_text();
            expand_by_doi($template);
            $this->assertSame($before, $template->parsed_text());
            $this->assertStringContainsString('Crossref REST volume 5899 conflicts with OpenURL volume 17', implode("\n", $warnings));
        });
    }

    /** @return array<string, array{string, 1?: bool}> */
    public static function spieCrossrefVolumeConflicts(): array {
        $journal = '{{cite journal|title=' . self::WISE_PAPER . '|journal=' . self::WISE_JOURNAL . '|doi=10.1117/12.611774';
        $book = '{{cite book|chapter=' . self::WISE_PAPER . '|title=' . self::WISE_VOLUME . '|doi=10.1117/12.611774';
        return [
            'journal without a volume' => [$journal . '}}'],
            'journal with the REST volume' => [$journal . '|volume=5899}}'],
            'journal with the OpenURL volume' => [$journal . '|volume=17}}'],
            'book without a volume' => [$book . '}}'],
            'book eligible for series and publisher only' => [
                $book . '|volume=5899|pages=262–273|date=2005|isbn=9780819458933|last1=Mainzer|last2=Eisenhardt|display-authors=1}}',
                true,
            ],
            'DOI only' => ['{{cite journal|doi=10.1117/12.611774}}'],
        ];
    }

    #[DataProvider('spieCrossrefVolumeFallbacks')]
    public function testSpieConversionImportsVerifiedCrossrefVolume(mixed $rest_volume, string $openurl_volume, string $expected_volume): void {
        $this->with_function_stubs(self::spieProceedingsStubs(false, ['volume' => $rest_volume], $openurl_volume), function () use ($expected_volume): void {
            $template = $this->make_citation('{{cite journal|title=' . self::WISE_PAPER .
                '|journal=' . self::WISE_JOURNAL . '|doi=10.1117/12.611774}}');
            expand_by_doi($template);
            $template->final_tidy();

            $this->assertSame('cite book', $template->wikiname());
            $this->assertSame($expected_volume, $template->get('volume'));
            $this->assertSame('Proceedings of SPIE', $template->get('series'));
            $this->assertSame('SPIE', $template->get('publisher'));
        });
    }

    /** @return array<string, array{mixed, string, string}> */
    public static function spieCrossrefVolumeFallbacks(): array {
        return [
            'numeric agreement with padding and an integer REST value' => [5899, '05899', '5899'],
            'REST volume only' => ['5899', '', '5899'],
            'OpenURL volume only' => [null, '5899', '5899'],
            'malformed REST volume' => [['17'], '5899', '5899'],
            'boolean REST volume' => [true, '5899', '5899'],
            'zero REST volume' => ['0', '5899', '5899'],
            'negative REST volume' => ['-17', '5899', '5899'],
            'zero OpenURL volume' => ['5899', '0', '5899'],
            'non-numeric suffix in OpenURL volume' => ['5899', '17A', '5899'],
            'out-of-range OpenURL volume' => ['5899', str_repeat('9', 25), '5899'],
            'neither source supplies a usable volume' => [null, '17A', ''],
        ];
    }

    public function testSpiePageProcessingLeavesVolumeUnsetWhenCrossrefSourcesConflict(): void {
        $this->with_function_stubs([
            ...self::spieProceedingsStubs(false, [], '17'),
            'bot_curl_exec' => '',
        ], function (): void {
            $template = $this->process_citation('{{cite journal|title=' . self::WISE_PAPER . '|journal=' . self::WISE_JOURNAL .
                '|pages=262–273|doi=10.1117/12.611774}}');

            $this->assertSame('cite journal', $template->wikiname());
            $this->assertSame('', $template->get('volume'));
            $this->assertSame('', $template->get('series'));
            $this->assertSame('', $template->get('publisher'));
            $this->assertSame('262–273', $template->get('pages'));
        });
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, mixed> $rest
     */
    #[DataProvider('spieJournalConversionConflicts')]
    public function testSpieJournalConversionDeclinesConflictingEvidence(array $fields, array $rest = []): void {
        $citation = '{{cite journal';
        foreach (array_replace([
            'title' => self::WISE_PAPER, 'journal' => self::WISE_JOURNAL, 'volume' => '5899',
            'pages' => '262–273', 'date' => '10 August 2005', 'doi' => '10.1117/12.611774',
        ], $fields) as $field => $value) {
            $citation .= '|' . $field . '=' . $value;
        }
        $this->with_function_stubs(self::spieProceedingsStubs(false, $rest), function () use ($citation): void {
            $template = $this->make_citation($citation . '}}');
            $before = $template->parsed_text();
            expand_by_doi($template);

            $this->assertSame($before, $template->parsed_text());
        });
    }

    /** @return array<string, array{array<string, string>, 1?: array<string, mixed>}> */
    public static function spieJournalConversionConflicts(): array {
        return [
            'different paper' => [['title' => 'An unrelated paper', 'series' => self::WISE_VOLUME]],
            'different volume title' => [['journal' => 'An unrelated journal']],
            'different volume number' => [['volume' => '17']],
            'ambiguous volume' => [['volume' => '5899A']],
            'duplicate work alias' => [['work' => 'Another work']],
            'existing journal translation' => [['trans-journal' => 'Translated journal title']],
            'existing chapter alias' => [['contribution' => 'Existing contribution']],
            'protected chapter' => [['chapter' => '<!-- keep blank -->']],
            'competing chapter URL' => [['url' => 'https://example.org/paper.pdf', 'chapter-url' => 'https://example.org/other.pdf']],
            'paper title link' => [['title-link' => 'Wide-field Infrared Survey Explorer']],
            'journal-only issue' => [['issue' => '2']],
            'different composite series' => [['series' => 'Proceedings of the SPIE – Another Volume']],
            'different REST DOI' => [[], ['DOI' => '10.1117/12.956078']],
            'different REST volume title' => [[], ['container-title' => ['SPIE Proceedings', 'Another Volume']]],
            'missing REST container data' => [[], ['container-title' => null]],
            'malformed REST paper title' => [[], ['title' => [new stdClass()]]],
            'different REST paper title' => [[], ['title' => ['An unrelated paper']]],
        ];
    }

    public function testSpieJournalArticleKeepsJournalMetadata(): void {
        $doi = '10.1117/12.7972298';
        $title = 'Scattering from Infrared Missile Domes';
        $record = new SimpleXMLElement('<query><doi>' . $doi . '</doi><article_title>' . $title . '</article_title>' .
            '<journal_title>Optical Engineering</journal_title><volume>17</volume><year>1978</year>' .
            '<first_page>647</first_page><last_page>651</last_page></query>');
        $this->with_function_stubs([
            'doi_works' => true,
            'doi_active' => true,
            'query_crossref' => $record,
            'query_crossref_newapi' => (object) [
                'DOI' => $doi,
                'type' => 'journal-article',
                'title' => [$title],
                'container-title' => ['Optical Engineering'],
                'publisher' => 'SPIE-Intl Soc Optical Eng',
                'volume' => '17',
            ],
        ], function () use ($doi, $title): void {
            $template = $this->make_citation('{{cite journal|doi=' . $doi . '}}');
            expand_by_doi($template);
            $template->final_tidy();

            $this->assertSame('cite journal', $template->wikiname());
            $this->assertSame($title, $template->get('title'));
            $this->assertSame('Optical Engineering', $template->get('journal'));
            $this->assertSame('17', $template->get('volume'));
            $this->assertSame('647–651', $template->get('pages'));
            $this->assertSame('', $template->get('series'));
            $this->assertSame('', $template->get('publisher'));
        });
    }

    public function testSpieCrossrefVolumeTitleFallbackPreservesPaperCitation(): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub Crossref');
        }
        $doi = '10.1117/12.703370';
        $paperTitle = 'Digital imaging sensor identification (further study)';
        $volumeTitle = 'Security, Steganography, and Watermarking of Multimedia Contents IX';
        $record = new SimpleXMLElement(
            '<query><doi>' . $doi . '</doi><article_title>' . $paperTitle . '</article_title>' .
            '<volume_title>' . $volumeTitle . '</volume_title><volume>6505</volume><year>2007</year></query>'
        );
        $stubs = [
            'doi_works' => true,
            'doi_active' => true,
            'query_crossref' => $record,
            'query_crossref_newapi' => (object) [
                'type' => 'proceedings-article',
                'title' => [$paperTitle],
                'container-title' => ['SPIE Proceedings', $volumeTitle],
            ],
        ];
        foreach ($stubs as $name => $value) {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_set_return($name, $value);
        }
        try {
            // A generic existing book-title prevents the normal Crossref
            // volume-title rewrite, so enrichment must use the verified fallback.
            $template = $this->make_citation('{{cite book|doi=' . $doi .
                '|title=' . $paperTitle . '|book-title=SPIE Proceedings|volume=6505|year=2007}}');
            expand_by_doi($template, true);
            $this->assertSame($paperTitle, $template->get2('title'));
            $this->assertSame('Delp III', $template->get2('editor-last1'));
            $this->assertSame('Edward J.', $template->get2('editor-first1'));
            $this->assertSame('Wong', $template->get2('editor-last2'));
            $this->assertSame('Ping Wah', $template->get2('editor-first2'));
        } finally {
            foreach (array_keys($stubs) as $name) {
                /** @psalm-suppress UnusedFunctionCall */
                uopz_unset_return($name);
            }
        }
    }

    public function testBlankTypeFromDXChecksDate2015Doi1014989Doctor1925Pmid(): void {
        $text = "{{cite book| doi=10.14989/doctor.k19250 |pmid=<!-- -->|pmc=<!-- -->}}";
        $prepared = $this->process_citation($text);
        $this->assertSame('2015', $prepared->get2('date'));
    }

    public function testBlankTypeFromDXChecksLast1CollinsDoi1026099Aacp5268Pmid(): void {
        $text = "{{Cite journal|doi=10.26099/aacp-5268|pmid=<!-- -->|pmc=<!-- -->}}";
        $prepared = $this->process_citation($text);
        $this->assertSame('Collins', $prepared->get2('last1'));
    }

    public function testCrossRefAlternativeAPI(): void {
        $text = "{{cite journal| doi=10.1080/00222938700771131 |s2cid=<!-- --> |pmid=<!-- --> |pmc=<!-- --> |arxiv=<!-- --> |jstor=<!-- --> |bibcode=<!-- --> }}";
        $prepared = $this->process_citation($text);
        $this->assertSame("Life cycles of ''Phialella zappai'' n. Sp., ''Phialella fragilis'' and ''Phialella'' sp. (Cnidaria, Leptomedusae, Phialellidae) from central California", $prepared->get2('title'));
    }

    public function testCrossrefFallbackPreservesExistingBookCitation(): void {
        $text = "{{Cite book |date=2012-11-12 |title=The Analects of Confucius |url=http://dx.doi.org/10.4324/9780203715246 |doi=10.4324/9780203715246|isbn=9780203715246 |last1=Estate |first1=The Arthur Waley |pmid=<!-- -->|pmc=<!-- -->}}";
        $prepared = $this->process_citation($text);
        $this->assertSame($text, $prepared->parsed_text());
    }

    public function testCrossRefAlternativeAPIChecksLastGalbacsFirstPeterTitleTheTheoryOfNewClassicalMacPublisherSpringer(): void {
        $text = "{{cite book |last=Galbács |first=Peter |title=The Theory of New Classical Macroeconomics. A Positive Critique |location=Heidelberg/New York/Dordrecht/London |publisher=Springer |year=2015 |isbn= 978-3-319-17578-2|doi=10.1007/978-3-319-17578-2 |series=Contributions to Economics |pmid=<!-- -->|pmc=<!-- -->}}";
        $prepared = $this->process_citation($text);
        $this->assertSame($text, $prepared->parsed_text());
    }

    public function testCrossRefAlternativeAPIChecksUrlTaylorfrancisComBooksEdit1TitleMediaAndSuicideInternationDate20171031PublisherRoutledge(): void {
        $text = "{{Cite book |url=https://www.taylorfrancis.com/books/edit/10.4324/9781351295246/media-suicide-thomas-niederkrotenthaler-steven-stack |title=Media and Suicide: International Perspectives on Research, Theory, and Policy |date=2017-10-31 |publisher=Routledge |isbn=978-1-351-29524-6 |editor-last=Niederkrotenthaler |editor-first=Thomas |location=New York |doi=10.4324/9781351295246 |editor-last2=Stack |editor-first2=Steven|pmid=<!-- -->|pmc=<!-- -->}}";
        $prepared = $this->process_citation($text);
        $this->assertSame($text, $prepared->parsed_text());
    }

    public function testPoundDOI(): void {
        $text = "{{cite book |url=https://link.springer.com/chapter/10.1007%2F978-3-642-75924-6_15#page-1|pmid=<!-- -->|pmc=<!-- -->}}";
        $expanded = $this->process_citation($text);
        $this->assertSame('10.1007/978-3-642-75924-6_15', $expanded->get2('doi'));
    }

    public function testPlusDOI(): void {
        $doi = "10.1002/1097-0142(19840201)53:3+<815::AID-CNCR2820531334>3.0.CO;2-U#page_scan_tab_contents=342342"; // Also check #page_scan_tab_contents stuff too
        $text = "{{cite journal|doi = $doi |pmid=<!-- -->|pmc=<!-- -->}}";
        $expanded = $this->process_citation($text);
        $this->assertSame("10.1002/1097-0142(19840201)53:3+<815::AID-CNCR2820531334>3.0.CO;2-U", $expanded->get2('doi'));
    }

    public function testNewsDoiUrlStripsSessionId(): void {
        $text = "{{cite news|url=http://doi.org/10.1021/cen-v076n048.p024;jsessionid=222|pmid=<!-- -->|pmc=<!-- -->}}"; // Also check jsesssion removal
        $expanded = $this->process_citation($text);
        $this->assertSame('10.1021/cen-v076n048.p024', $expanded->get2('doi'));
    }

    public function testDoiExpansionChecksDoiCiteJournalPmidPmc(): void {
        $text = "{{Cite web | http://onlinelibrary.wiley.com/doi/10.1111/j.1475-4983.2012.01203.x/abstract|pmid=<!-- -->|pmc=<!-- -->}}";
        $prepared = $this->prepare_citation($text);
        $this->assertSame('cite journal', $prepared->wikiname());
        $this->assertSame('10.1111/j.1475-4983.2012.01203.x', $prepared->get2('doi'));
    }

    public function testDoiExpansionChecksDoiCiteWebUrlOnlinelibraryWileyComDoi10(): void {
        $text = "{{Cite web | url = http://onlinelibrary.wiley.com/doi/10.1111/j.1475-4983.2012.01203.x/abstract}}";
        $expanded = $this->prepare_citation($text);
        $this->assertSame('cite web', $expanded->wikiname());
        $this->assertSame('10.1111/j.1475-4983.2012.01203.x', $expanded->get2('doi'));
        $this->assertNotNull($expanded->get2('url'));
    }

    public function testDoiExpansionKeepsUrlUrlLinkSpringerComArticle1010Doi101007BF002337Pmid(): void {
        // Recognize official DOI targets in URL with extra fragments - fall back to S2
        $text = '{{cite journal | url = https://link.springer.com/article/10.1007/BF00233701#page-1 | doi = 10.1007/BF00233701|pmid=<!-- -->|pmc=<!-- -->}}';
        $expanded = $this->process_citation($text);
        $this->assertNotNull($expanded->get2('url'));
    }

    public function testDoiExtractionPreservesUnverifiedSourceUrl(): void {
        // Replace this test with a real URL (if one exists)
        $text = "{{Cite web | url = http://fake.url/doi/10.1111/j.1475-4983.2012.01203.x/file.pdf}}"; // Fake URL, real DOI
        $expanded = $this->prepare_citation($text);
        $this->assertSame('cite web', $expanded->wikiname());
        $this->assertSame('10.1111/j.1475-4983.2012.01203.x', $expanded->get2('doi'));
        // Do not drop PDF files, in case they are open access and the DOI points to a paywall
        $this->assertSame('http://fake.url/doi/10.1111/j.1475-4983.2012.01203.x/file.pdf', $expanded->get2('url'));
    }

    public function testOxfordMusicDoiConvertsCiteWebToDocument(): void {
        $text = '{{cite web |doi=10.1093/gmo/9781561592630.article.J441700 |title=Tatum, Art(hur, Jr.) (jazz) |last=Howlett |first=Felicity |publisher=Oxford University Press |date=2002|pmid=<!-- -->|pmc=<!-- -->}}';
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('{{cite document |doi=10.1093/gmo/9781561592630.article.J441700 |title=Tatum, Art(hur, Jr.) (jazz) |last=Howlett |first=Felicity |publisher=Oxford University Press |date=2002|pmid=<!-- -->|pmc=<!-- -->}}', $template->parsed_text());
    }

    public function testOxfordMusicDoiConversionPreservesTemplateCase(): void {
        $text = '{{Cite web |doi=10.1093/gmo/9781561592630.article.J441700 |title=Tatum, Art(hur, Jr.) (jazz) |last=Howlett |first=Felicity |publisher=Oxford University Press |date=2002|pmid=<!-- -->|pmc=<!-- -->}}';
        $template = $this->make_citation($text);
        $template->final_tidy();
        $this->assertSame('{{Cite document |doi=10.1093/gmo/9781561592630.article.J441700 |title=Tatum, Art(hur, Jr.) (jazz) |last=Howlett |first=Felicity |publisher=Oxford University Press |date=2002|pmid=<!-- -->|pmc=<!-- -->}}', $template->parsed_text());
    }

    public function testDOI1093WW(): void {
        $text = '{{cite web |doi=10.1093/ww/9780199540891.001.0001/ww-9780199540884-e-221850|pmid=<!-- -->|pmc=<!-- -->}}';
        $template = $this->process_citation($text);
        $this->assertSame('10.1093/ww/9780199540884.013.U221850', $template->get2('doi'));
    }

    public function testBookChapterDOIFromJournal(): void {
        // Test that book chapter DOIs are properly expanded in a single pass
        // Previously required two passes: first to change template type, second to add chapter
        $text = '{{cite journal | doi = 10.1016/B978-0-12-801022-8.00014-3 }}';
        $template = $this->process_citation($text);
        // Should be converted to cite book
        $this->assertSame('cite book', $template->wikiname());
        // Should have chapter title added in single pass
        $chapter = $template->get2('chapter');
        $this->assertIsString($chapter);
        // @phan-suppress-next-line PhanTypeMismatchArgumentNullable - assertIsString guarantees non-null
        $this->assertStringContainsString('Adenosine', $chapter);
        // Should have book title
        $title = $template->get2('title');
        $this->assertIsString($title);
        // @phan-suppress-next-line PhanTypeMismatchArgumentNullable - assertIsString guarantees non-null
        $this->assertStringContainsString('Adenosine Receptors', $title);
        // Should have series
        $this->assertSame('International Review of Neurobiology', $template->get2('series'));
    }

    public function testNoHaveBadChapter(): void {
        $text = "{{Citation |last=Chuku |first=Gloria |title=Kenneth Dike: The Father of Modern African Historiography |date=2013 |work=The Igbo Intellectual Tradition: Creative Conflict in African and African Diasporic Thought |pages=137–164 |editor-last=Chuku |editor-first=Gloria |url=https://link.springer.com/chapter/10.1057/9781137311290_6 |access-date=2024-11-18 |place=New York |publisher=Palgrave Macmillan US |language=en |doi=10.1057/9781137311290_6 |isbn=978-1-137-31129-0|url-access=subscription }}";
        $template = $this->process_citation($text);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testConferenceCitationPreservesArticleTitleFromDoi(): void {
        $text = '{{citation
 | last1=Shugart | first1=Alan | last2=Tong | first2=Yang-hu
 | year=1966
 | title=IBM 2321 data cell drive
 | journal=Proceedings of the April 26–28, 1966, Spring Joint Computer Conference
 | publisher=Association for Computing Machinery (ACM)
 | place=New York City, New York
 | pages=335–345
 | doi=10.1145/1464182.1464223
 | isbn=978-1-4503-7892-5
 | url=http://portal.acm.org/citation.cfm?id=1464223
 | doi-access=free
}}';
        $template = $this->process_citation($text);
        $title = $template->get2('title');
        if ($title === null) {
            $this->markTestSkipped('CrossRef API did not respond (rate limit or outage)');
        }
        $this->assertSame('IBM 2321 data cell drive', $title);
        $this->assertNull($template->get2('chapter'));
    }

    public function testPreprintIdsUseCs1ParameterForms(): void {
        foreach ([
            ['biorxiv', '078733', '10.1101/078733'],
            ['biorxiv', '2020.02.29.123456v2', '10.1101/2020.02.29.123456v2'],
            ['medrxiv', '2020.02.29.12345678v2', '10.1101/2020.02.29.12345678v2'],
            ['medrxiv', '10.1101/19000380', '19000380'],
            ['medrxiv', '10.1101/2019.12.26.19014274', '10.1101/2019.12.26.19014274'],
        ] as [$server, $input, $expected]) {
            $template = $this->make_citation('{{cite ' . $server . '|title=Example}}');
            $this->assertTrue($template->add_if_new($server, $input));
            $this->assertSame($expected, $template->get($server));
        }
    }

    public function testGetBioRxivPublishedDoiChecksCalendarBeforeLookup(): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub bioRxiv');
        }
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return('bot_curl_exec', '{"messages":[{"status":"ok"}]}');
        try {
            $this->assertNull(get_biorxiv_published_doi('10.1101/2021.02.29.123456', 'biorxiv', $status));
            $this->assertNull($status);
            $this->assertNull(get_biorxiv_published_doi('10.64898/2024.02.29.12345678v2', 'medrxiv', $status));
            $this->assertSame('ok', $status);
            $this->assertNull(get_biorxiv_published_doi('10.1101/2019.12.26.19014274', 'medrxiv', $status));
            $this->assertSame('ok', $status);
        } finally {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return('bot_curl_exec');
        }
    }

    public function testGetBioRxivPublishedDoi(): void {
        $result = get_biorxiv_published_doi('10.1234/invalid');
        $this->assertNull($result);

        $result = get_biorxiv_published_doi('10.1101/999999999');
        $this->assertNull($result);
    }

    public function testCrossrefOpenUrlIncludesZeroLocatorsWithoutAnAuthor(): void {
        $template = $this->make_citation('{{cite journal|title=Example article|journal=Example journal|volume=0|pages=0–2}}');
        $queries = [];
        $this->assertTrue(uopz_set_return('bot_curl_exec', static function (CurlHandle $handle) use (&$queries): string {
            $queries[] = curl_getinfo($handle, CURLINFO_EFFECTIVE_URL);
            return '<crossref_result><query_result><body><query status="unresolved"/></body></query_result></crossref_result>';
        }, true));
        try {
            get_doi_from_crossref($template);
        } finally {
            $this->assertTrue(uopz_unset_return('bot_curl_exec'));
        }
        $this->assertCount(1, $queries);
        $this->assertStringContainsString('&spage=0&epage=2&volume=0&', implode('', $queries));
    }

    public function testCrossrefXmlParserRejectsMalformedResponses(): void {
        $this->assertNull(parse_crossref_xml_response(''));
        $this->assertNull(parse_crossref_xml_response('not xml'));
        $this->assertNull(parse_crossref_xml_response("<query_result>\xFF</query_result>"));
        $this->assertNull(parse_crossref_xml_response('<query_result><body>'));
    }

    public function testCrossrefXmlParserAcceptsExpectedShape(): void {
        $xml = parse_crossref_xml_response(
            '<crossref_result><query_result><body><query status="resolved"><doi>10.1000/test</doi></query></body></query_result></crossref_result>'
        );
        $this->assertInstanceOf(SimpleXMLElement::class, $xml);
        $this->assertSame('resolved', (string) $xml->query_result->body->query['status']);
        $this->assertSame('10.1000/test', (string) $xml->query_result->body->query->doi);
    }

    public function testCrossRefDoesNotReturnNatureReviewForBook(): void {
        $template = $this->make_citation('{{citation|editor=Turnbull, H. W.|title=The James Gregory Tercentenary Memorial Volume|publication-place=London|year=1939}}');
        $crossRefMsg = (object) [
            'title' => ['James Gregory Tercentenary Memorial Volume'],
            'container-title' => ['Nature'],
            'volume' => '144',
            'page' => '1062-1063',
            'issued' => (object) ['date-parts' => [[1939]]],
            'DOI' => '10.1038/1441062a0',
            'type' => 'journal-article',
        ];
        $this->assertTrue(isCrossRefReviewConfusion($template, $crossRefMsg), 'CrossRef Nature hit for book title should be flagged as review');
    }

    public function testCrossRefIssueMatchingVolumeIsSkippedForRstlBackfile(): void {
        $this->assertTrue(should_skip_crossref_issue_as_volume_match('10.1098/rstl.1873.0014', '', '163', '163'));
    }

    public function testCrossRefIssueMatchingVolumeIsSkippedForRsplBackfile(): void {
        $this->assertTrue(should_skip_crossref_issue_as_volume_match('10.1098/rspl.1850.0001', '', '6', '6'));
    }

    public function testCrossRefIssueMatchingVolumeIsKeptWhenRecordHasVolume(): void {
        $this->assertFalse(should_skip_crossref_issue_as_volume_match('10.1098/rstl.1867.0001', '157', '157', '157'));
    }

    public function testCrossRefIssueMatchingVolumeIsKeptOutsideFamily(): void {
        $this->assertFalse(should_skip_crossref_issue_as_volume_match('10.1002/andp.201800355', '', '5', '5'));
    }

    public function testCrossRefIssueMatchingVolumeIsKeptWithoutCitationVolume(): void {
        $this->assertFalse(should_skip_crossref_issue_as_volume_match('10.1098/rstl.1873.0014', '', '163', ''));
    }

    public function testCrossRefIssueMatchingVolumeIsKeptWhenDifferent(): void {
        $this->assertFalse(should_skip_crossref_issue_as_volume_match('10.1098/rstl.1873.0014', '', '163', '164'));
    }

    public function testCrossRefIssueMatchingVolumeIgnoresCaseAndWhitespace(): void {
        $this->assertTrue(should_skip_crossref_issue_as_volume_match('10.1098/RSTL.1873.0014', '', ' 163 ', '163'));
    }

    public function testDoiJsonSkipsRstlBackfileIssueMatchingVolume(): void {
        $template = $this->make_citation('{{cite journal|doi=10.1098/rstl.1873.0014|volume=163|title=XIII. Results}}');
        process_doi_json($template, '10.1098/rstl.1873.0014', [
            'DOI' => '10.1098/rstl.1873.0014',
            'type' => 'journal-article',
            'issue' => '163',
            'title' => ['XIII. Results'],
        ]);
        $this->assertNull($template->get2('issue'));
    }

    public function testDoiJsonKeepsIssueWhenRecordHasVolume(): void {
        $template = $this->make_citation('{{cite journal|doi=10.1098/rstl.1867.0001|volume=157|title=Test}}');
        process_doi_json($template, '10.1098/rstl.1867.0001', [
            'DOI' => '10.1098/rstl.1867.0001',
            'type' => 'journal-article',
            'issue' => '157',
            'volume' => '157',
            'title' => ['Test'],
        ]);
        $this->assertSame('157', $template->get2('issue'));
    }

    public function testDoiJsonKeepsIssueOutsideFamily(): void {
        $template = $this->make_citation('{{cite journal|doi=10.1002/andp.201800355|volume=5|title=Test}}');
        process_doi_json($template, '10.1002/andp.201800355', [
            'DOI' => '10.1002/andp.201800355',
            'type' => 'journal-article',
            'issue' => '5',
            'title' => ['Test'],
        ]);
        $this->assertSame('5', $template->get2('issue'));
    }

    public function testDoiJsonSkipsArrayFormRstlBackfileIssue(): void {
        $template = $this->make_citation('{{cite journal|doi=10.1098/rstl.1873.0014|volume=163|title=XIII. Results}}');
        process_doi_json($template, '10.1098/rstl.1873.0014', [
            'DOI' => '10.1098/rstl.1873.0014',
            'type' => 'journal-article',
            'issue' => ['163'],
            'title' => ['XIII. Results'],
        ]);
        $this->assertNull($template->get2('issue'));
    }

    public function testDoiJsonDoesNotAddJournalNameAsAuthor(): void {
        // Some journals credit themselves as the author of editorials
        $template = $this->make_citation('{{cite journal|doi=10.1000/journal-as-author}}');
        process_doi_json($template, '10.1000/journal-as-author', [
            'DOI' => '10.1000/journal-as-author',
            'type' => 'journal-article',
            'title' => ['An editorial'],
            'container-title' => ['The Lancet Child & Adolescent Health'],
            'author' => [['literal' => 'The Lancet Child & Adolescent Health']],
        ]);
        $this->assertNull($template->get2('author1'));
        $this->assertNull($template->get2('author'));
        $this->assertNull($template->get2('last1'));
        $this->assertNull($template->get2('first1'));
        $this->assertNull($template->get2('vauthors'));
    }

    public function testDoiJsonDoesNotAddJournalNameAsAuthorStringContainerTitle(): void {
        $template = $this->make_citation('{{cite journal|doi=10.1000/journal-as-author-string}}');
        process_doi_json($template, '10.1000/journal-as-author-string', [
            'DOI' => '10.1000/journal-as-author-string',
            'type' => 'journal-article',
            'title' => ['An editorial'],
            'container-title' => 'Lancet Child and Adolescent Health', // string form; no "The"; "and" for "&"
            'author' => [['literal' => 'The Lancet Child & Adolescent Health']],
        ]);
        $this->assertNull($template->get2('author1'));
        $this->assertNull($template->get2('last1'));
    }

    public function testDoiJsonKeepsOtherAuthorsAndNumbersThemConsecutively(): void {
        $template = $this->make_citation('{{cite journal|doi=10.1000/journal-and-person}}');
        process_doi_json($template, '10.1000/journal-and-person', [
            'DOI' => '10.1000/journal-and-person',
            'type' => 'journal-article',
            'title' => ['An editorial'],
            'container-title' => ['The Lancet Child & Adolescent Health'],
            'author' => [
                ['literal' => 'The Lancet Child & Adolescent Health'],
                ['given' => 'Jane', 'family' => 'Smith'],
            ],
        ]);
        $this->assertSame('Smith', $template->get2('last1'));
        $this->assertSame('Jane', $template->get2('first1'));
        $this->assertNull($template->get2('last2'));
    }

    #[DataProvider('doiDxUrlProvider')]
    public function testExpandDoiWithDxEncodesReservedCharactersInUrl(string $doi, string $expected_url): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub DOI content negotiation');
        }
        $template = $this->make_citation('{{cite journal|doi=' . $doi . '}}');
        $urls = [];
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return('bot_curl_exec', static function ($handle) use (&$urls): string {
            $urls[] = (string) curl_getinfo($handle, CURLINFO_EFFECTIVE_URL);
            return 'not json';
        }, true);
        try {
            expand_doi_with_dx($template, $doi);
        } finally {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return('bot_curl_exec');
        }

        $this->assertSame([$expected_url], $urls);
    }

    /** @return array<string, array{string, string}> */
    public static function doiDxUrlProvider(): array {
        return [
            'hash' => ['10.1000/foo#bar', 'https://doi.org/10.1000/foo%23bar'],
            'already percent-encoded hash' => ['10.1000/foo%23bar', 'https://doi.org/10.1000/foo%23bar'],
            'query and ampersand' => ['10.1000/foo?bar&baz', 'https://doi.org/10.1000/foo%3Fbar%26baz'],
        ];
    }

    public function testDoiJsonStillAddsAuthorsWhenNoContainerTitle(): void {
        $template = $this->make_citation('{{cite journal|doi=10.1000/person-only}}');
        process_doi_json($template, '10.1000/person-only', [
            'DOI' => '10.1000/person-only',
            'type' => 'journal-article',
            'title' => ['A paper'],
            'author' => [['given' => 'Jane', 'family' => 'Smith']],
        ]);
        $this->assertSame('Smith', $template->get2('last1'));
        $this->assertSame('Jane', $template->get2('first1'));
    }
}
