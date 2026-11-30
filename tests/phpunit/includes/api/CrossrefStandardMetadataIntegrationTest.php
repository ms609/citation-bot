<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . "/testBaseClass.php";

use PHPUnit\Framework\Attributes\DataProvider;

final class CrossrefStandardMetadataIntegrationTest extends testBaseClass {

    #[DataProvider('standardFallbackCases')]
    public function testFailedTargetedLookupNeverCallsGenericCrossref(string $kind, ?string $response): void {
        $doi = '10.1109/IEEESTD.2022.9844436';
        $title = 'IEEE Std 802.3-2022';
        $xml = $response === null ? null : new SimpleXMLElement($response);
        $this->with_function_stubs([
            'doi_works' => true, 'doi_active' => true, 'bot_curl_exec' => '', 'curl_exec' => false, 'sleep' => 0,
            'query_crossref_standard_xml' => $xml,
            'query_crossref' => static function (): never {
                throw new LogicException('Unexpected generic Crossref lookup');
            },
        ], function () use ($doi, $title, $kind): void {
            $template = $this->make_citation('{{' . $kind . '|title=' . $title . '|doi=' . $doi . '}}');
            expand_by_doi($template, true);
            $this->assertSame($title, $template->get('title'));
            $this->assertTrue($template->blank(['chapter', 'publisher', 'isbn', 'volume', 'year']));
        });
    }

    /** @return array<string, array{string, ?string}> */
    public static function standardFallbackCases(): array {
        return [
            'missing Unixref' => ['cite book', null],
            'nonstandard Unixref' => ['cite web', '<doi_records><doi_record><crossref><journal/></crossref></doi_record></doi_records>'],
            'empty standards metadata' => ['cite journal', '<doi_records><doi_record><crossref><standard><standard_metadata/></standard></crossref></doi_record></doi_records>'],
        ];
    }
}
