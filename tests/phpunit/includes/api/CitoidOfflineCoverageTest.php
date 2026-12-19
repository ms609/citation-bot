<?php

declare(strict_types=1);

/*
 * Deterministic Citoid/Zotero edge-case coverage.
 * No network access, rate-limit configuration, or credentials are required.
 */

require_once dirname(__DIR__, 3) . '/testBaseClass.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('citoid-regression')]
final class CitoidOfflineCoverageTest extends testBaseClass {
    /** @return array<string, array{string, bool}> */
    public static function archiveStatusProvider(): array {
        $archive = 'https://web.archive.org/web/20121030080958/https://www.cnn.com/2020/01/01/example/index.html';
        $archived = '|archive-url=' . $archive . '|archive-date=30 October 2012';
        return [
            'implicit dead' => [$archived, false],
            'empty status' => [$archived . '|url-status=', false],
            'whitespace status' => [$archived . '|url-status=   ', false],
            'comment-only status' => [$archived . '|url-status=<!-- keep -->', false],
            'legacy archive alias' => ['|archiveurl=' . $archive . '|archivedate=30 October 2012', false],
            'blank canonical alias' => ['|archive-url=|archiveurl=' . $archive, false],
            'timestamp without archive date' => ['|archive-url=' . $archive, false],
            'explicit live' => [$archived . '|url-status=live', true],
            'explicit live with comment' => [$archived . '|url-status=live<!-- keep -->', true],
            'unknown status' => [$archived . '|url-status=bot: unknown', true],
            'legacy live status' => [$archived . '|deadurl=no', true],
            'legacy hyphenated live status' => [$archived . '|dead-url=no', true],
            'explicit dead' => [$archived . '|url-status=dead', false],
            'explicit deviated' => [$archived . '|url-status=deviated', false],
            'explicit unfit' => [$archived . '|url-status=unfit', false],
            'explicit usurped' => [$archived . '|url-status=usurped', false],
            'dead without archive' => ['|url-status=dead', false],
            'unarchived' => ['', true],
            'archive date only' => ['|archive-date=30 October 2012', true],
            'blank archive' => ['|archive-url=', true],
            'malformed archive' => ['|archive-url=not a URL', true],
            'save command' => ['|archive-url=https://web.archive.org/save/https://www.cnn.com/2020/01/01/example/index.html', true],
            'wildcard search' => ['|archive-url=https://web.archive.org/web/*/https://www.cnn.com/2020/01/01/example/index.html', true],
        ];
    }

    #[DataProvider('archiveStatusProvider')]
    public function testArchivedOriginalUrlLookup(string $parameters, bool $lookup): void {
        if (!function_exists('uopz_set_return') || !function_exists('uopz_unset_return')) {
            $this->markTestSkipped('uopz is required to stub Citoid');
        }
        $url = 'https://www.cnn.com/2020/01/01/example/index.html';
        $template = $this->make_citation('{{cite web|title=Example article|url=' . $url . $parameters . '}}');
        $before = $template->parsed_text();
        $requests = [];
        $this->assertTrue(uopz_set_return(Zotero::class, 'zotero_request', static function (string $requested) use (&$requests): string {
            $requests[] = $requested;
            return 'No items returned from any translator';
        }, true));
        try {
            $expected = $lookup ? [$url] : [];
            Zotero::expand_by_zotero($template);
            $this->assertSame($expected, $requests);
            $this->assertSame($before, $template->parsed_text());

            $requests = [];
            Zotero::verify_cnn_byline($template);
            $this->assertSame($expected, $requests);
            $this->assertSame($before, $template->parsed_text());
        } finally {
            $this->assertTrue(uopz_unset_return(Zotero::class, 'zotero_request'));
        }
    }

    public function testArchivedOriginalDoesNotBlockOtherLookupUrls(): void {
        if (!function_exists('uopz_set_return') || !function_exists('uopz_unset_return')) {
            $this->markTestSkipped('uopz is required to stub Citoid');
        }
        $url = 'https://example.test/Study';
        $archive = '|archive-url=https://web.archive.org/web/20200101000000/' . $url;
        $requests = [];
        $this->assertTrue(uopz_set_return(Zotero::class, 'zotero_request', static function (string $requested) use (&$requests): string {
            $requests[] = $requested;
            return 'No items returned from any translator';
        }, true));
        try {
            $template = $this->make_citation('{{cite web|url=' . $url . $archive . '}}');
            $alternate = 'https://doi.org/10.5555/example';
            Zotero::expand_by_zotero($template, $alternate, true);
            $this->assertSame([$alternate], $requests);

            $requests = [];
            $template = $this->make_citation('{{cite book|chapter-url=' . $url . $archive . '}}');
            Zotero::expand_by_zotero($template);
            $this->assertSame([$url], $requests);

            $requests = [];
            $template = $this->make_citation('{{cite web|url=https://web.archive.org/web/20200101000000/' . $url . '}}');
            Zotero::expand_by_zotero($template);
            $this->assertSame(['https://web.archive.org/web/20200101000000/' . $url], $requests);
        } finally {
            $this->assertTrue(uopz_unset_return(Zotero::class, 'zotero_request'));
        }
    }

    /**
     * Exercise the complete malformed-field guard before metadata reaches a
     * citation template. Invalid data must not silently become citation text.
     */
    public function testMalformedZoteroFieldsDoNotAlterCitation(): void {
        foreach ([
            'title', 'publicationTitle', 'bookTitle', 'subject', 'caseName',
            'nameOfAct', 'DOI', 'extra', 'date', 'ISBN', 'issue', 'pages',
            'itemType', 'publisher', 'volume', 'series', 'rights',
            'university', 'thesisType',
        ] as $field) {
            $citation = '{{cite web|id=}}';
            $template = $this->make_citation($citation);
            $item = (object) [
                'title' => 'Offline validation',
                'itemType' => 'webpage',
            ];
            $item->{$field} = ['not', 'a scalar'];
            Zotero::process_zotero_response(
                json_encode([$item], JSON_THROW_ON_ERROR),
                $template,
                'https://example.test/offline',
                0
            );
            $this->assertSame($citation, $template->parsed_text(), 'Rejected field: ' . $field);
        }
    }

    public function testNestedMalformedZoteroFieldsDoNotAlterCitation(): void {
        $overrides = [
            ['identifiers' => ['unexpected']],
            ['identifiers' => (object) ['doi' => ['not scalar']]],
            ['author' => 'not an array'],
            ['author' => ['not an array entry']],
            ['author' => [['a' => (object) ['not' => 'scalar']]]],
            ['creators' => 'not an array'],
            ['creators' => ['not an object entry']],
            ['creators' => [(object) ['creatorType' => ['bad']]]],
            ['creators' => [(object) ['firstName' => ['bad']]]],
            ['creators' => [(object) ['lastName' => ['bad']]]],
        ];
        foreach ($overrides as $index => $fields) {
            $citation = '{{cite web|id=}}';
            $template = $this->make_citation($citation);
            $item = (object) array_merge([
                'title' => 'Offline validation',
                'itemType' => 'webpage',
            ], $fields);
            Zotero::process_zotero_response(
                json_encode([$item], JSON_THROW_ON_ERROR),
                $template,
                'https://example.test/offline',
                0
            );
            $this->assertSame($citation, $template->parsed_text(), 'Rejected nested payload: ' . $index);
        }
    }

    /** A scalar response is not a usable Citoid citation item. */
    public function testNonItemResponsesDoNotAlterCitation(): void {
        foreach ([
            'Internal Server Error',
            'Remote page not found',
            'No items returned from any translator',
            'An error occurred during translation. Please check translation with the Zotero client.',
            '<html><title>502 Bad Gateway</title></html>',
            '<html>503 Service Temporarily Unavailable</html>',
            '<html><title>Wikimedia Error</title></html>',
            'null', 'true', 'false', '123', '[]', '{}',
            json_encode(['type' => 'about:blank', 'title' => 'Bad gateway'], JSON_THROW_ON_ERROR),
        ] as $response) {
            $citation = '{{cite web|id=}}';
            $template = $this->make_citation($citation);
            Zotero::process_zotero_response($response, $template, 'https://example.test/offline', 0, true);
            $this->assertSame($citation, $template->parsed_text(), 'Rejected response: ' . $response);
        }
    }

    /**
     * A JSTOR stable identifier is an identity check, not just a title hint.
     * Citation metadata for a different item must remain untouched.
     */
    public function testJstorIdentityAndTitleChecksRejectMismatchedMetadata(): void {
        $url = 'https://www.jstor.org/stable/12345678';
        $payloads = [
            ['title' => 'Study of offline citations', 'itemType' => 'journalArticle', 'url' => 'https://www.jstor.org/stable/87654321'],
            ['title' => 'Different article', 'itemType' => 'journalArticle', 'url' => $url],
            ['title' => 'Study of offline citations', 'itemType' => 'journalArticle', 'url' => ['bad']],
            ['title' => 'Study of offline citations', 'type' => 'article', 'url' => $url],
            ['title' => 'Study of offline citations', 'itemType' => '', 'url' => $url],
        ];
        foreach ($payloads as $payload) {
            $citation = '{{cite journal|title=Study of offline citations|url=' . $url . '}}';
            $template = $this->make_citation($citation);
            Zotero::process_zotero_response(
                json_encode([$payload], JSON_THROW_ON_ERROR), $template, $url, 0, true, false, true
            );
            $this->assertSame($citation, $template->parsed_text());
        }
    }

    /**
     * Metadata in `extra` is parsed locally and need not make an HTTP request.
     * Exercise independent extraction paths using inert citation identifiers.
     */
    public function testExtraMetadataExtractionWithoutLiveServices(): void {
        $payloads = [
            ['extra' => 'PMID: 12345678 PMCID: PMC7654321', 'field' => 'pmid', 'value' => '12345678'],
            ['extra' => 'PMID: 12345678, 12345678', 'field' => 'pmid', 'value' => '12345678'],
            ['extra' => 'OCLC: ocm12345678', 'field' => 'oclc', 'value' => '12345678'],
            ['extra' => 'OCLC: ocn12345678', 'field' => 'oclc', 'value' => '12345678'],
            ['extra' => 'Open Library ID: OL1234567M', 'field' => 'ol', 'value' => '1234567M'],
        ];
        foreach ($payloads as $payload) {
            $template = $this->make_citation('{{cite web|id=}}');
            Zotero::process_zotero_response(
                json_encode([(object) [
                    'title' => 'Offline identifier extraction',
                    'itemType' => 'webpage',
                    'extra' => $payload['extra'],
                ]], JSON_THROW_ON_ERROR),
                $template,
                'https://example.test/offline',
                0, false, true, true
            );
            $this->assertSame($payload['value'], $template->get2($payload['field']));
        }
    }

    /** Test title rejection without relying on an external Zotero server. */
    public function testUnusableTitlesCannotCreateMetadata(): void {
        foreach (['Not Found', 'Newstream', '404', '/404', '%%%%%%', '�' . str_repeat('�', 8), 'Please verify', 'Please verify you are a human'] as $title) {
            $citation = '{{cite web|id=}}';
            $template = $this->make_citation($citation);
            Zotero::process_zotero_response(
                json_encode([['title' => $title, 'itemType' => 'webpage']], JSON_THROW_ON_ERROR),
                $template,
                'https://example.test/offline',
                0, false, true, true
            );
            $this->assertSame($citation, $template->parsed_text());
        }
    }

    /** Bot-challenge page titles must never become |title=, even outside Citoid. */
    public function testPleaseVerifyTitleIsNotAdded(): void {
        $template = $this->make_citation('{{cite web|url=http://example.com/page}}');
        $this->assertFalse($template->add_if_new('title', 'Please verify'));
        $this->assertNull($template->get2('title'));
        $this->assertContains('please verify', BAD_TITLES);
        $this->assertContains('Please verify', ZOTERO_BAD_TITLES);
    }

    /** Geographic access restrictions are not bibliographic titles. */
    public function testGeographicRestrictionTitleIsNotAdded(): void {
        $citation = '{{cite web|url=https://example.test/offline}}';
        $this->assertContains('no access outside uk', ALWAYS_BAD_TITLES);
        $this->assertContains('no access outside uk', BAD_TITLES);
        $this->assertContains('No access outside UK', ZOTERO_BAD_TITLES);
        foreach (['No access outside UK', 'NO ACCESS OUTSIDE UK', 'no access outside uk'] as $title) {
            $template = $this->make_citation($citation);
            $this->assertFalse($template->add_if_new('title', $title));
            $this->assertNull($template->get2('title'));
        }
        foreach (['No access outside UK', 'NO ACCESS OUTSIDE UK', 'no access outside uk', 'No access outside UK | Channel 5'] as $title) {
            $template = $this->make_citation($citation);
            Zotero::process_zotero_response(
                json_encode([['title' => $title, 'itemType' => 'webpage']], JSON_THROW_ON_ERROR),
                $template,
                'https://example.test/offline',
                0, false, true, true
            );
            $this->assertSame($citation, $template->parsed_text(), $title);
        }
    }

    /** A legitimate title about licensing must still be accepted. */
    public function testGeographicLicensingTitleIsAccepted(): void {
        $title = 'Geographic restrictions and licensing in the United Kingdom';
        $template = $this->make_citation('{{cite web|url=https://example.test/offline}}');
        Zotero::process_zotero_response(
            json_encode([['title' => $title, 'itemType' => 'webpage']], JSON_THROW_ON_ERROR),
            $template,
            'https://example.test/offline',
            0, false, true, true
        );
        $this->assertSame($title, $template->get2('title'));
    }

    /** Verify response canonicalization without copying tainted raw bytes to a citation. */
    public function testCitoidRawResponseHandlingOfInvalidUtf8(): void {
        $trim = new ReflectionMethod(Zotero::class, 'trim_raw_response');
        $excerpt = new ReflectionMethod(Zotero::class, 'raw_response_excerpt');
        $this->assertSame('article', $trim->invoke(null, " \tarticle \n"));
        $this->assertSame('article', $excerpt->invoke(null, 'article more', 7));
        $binary = "\xff\x80A\xfe";
        $this->assertSame($binary, $excerpt->invoke(null, $binary, 4));
        $this->assertSame("\xff\x80A", $excerpt->invoke(null, $binary, 3));
    }

    /** A JSTOR DOI alias and its bare stable identifier must identify the same item. */
    public function testJstorStableIdCanonicalization(): void {
        $identifier = new ReflectionMethod(Zotero::class, 'jstor_stable_id');
        foreach ([
            'https://www.jstor.org/stable/123456' => '123456',
            'https://jstor.org/stable/10.2307/123456' => '123456',
            'https://www.jstor.org/stable/10.2307%2F123456' => '123456',
            'https://jstor.org/stable/123456?seq=1' => '123456',
        ] as $url => $expected) {
            $this->assertSame($expected, $identifier->invoke(null, $url));
        }
        foreach (['https://example.test/stable/123456', 'https://jstor.org/article/123456'] as $url) {
            $this->assertNull($identifier->invoke(null, $url));
        }
    }

    /**
     * Scalars supplied by Citoid must be cast consistently. This guard is
     * invoked directly to avoid any unnecessary template or network activity.
     */
    public function testScalarNormalizationAndCreatorFieldCasting(): void {
        $normalizer = new ReflectionMethod(Zotero::class, 'normalize_zotero_result');
        $item = (object) [
            'title' => 42,
            'issue' => 3,
            'volume' => 7,
            'rights' => true,
            'identifiers' => (object) ['doi' => 123],
            'author' => [[0 => 123, 1 => 'Example']],
            'creators' => [(object) ['creatorType' => 99, 'firstName' => true, 'lastName' => 456]],
        ];
        $this->assertTrue($normalizer->invoke(null, $item, 'https://example.test/offline'));
        $this->assertSame('42', $item->title);
        $this->assertSame('3', $item->issue);
        $this->assertSame('7', $item->volume);
        $this->assertSame('1', $item->rights);
        $this->assertSame('123', $item->identifiers->doi);
        $this->assertSame('123', $item->author[0][0]);
        $this->assertSame('99', $item->creators[0]->creatorType);
        $this->assertSame('1', $item->creators[0]->firstName);
        $this->assertSame('456', $item->creators[0]->lastName);
    }

    /** @return array<string, array{int, bool}> */
    public static function statusProvider(): array {
        return [
            'network error' => [0, false],
            'success' => [200, true],
            'created' => [201, true],
            'accepted' => [202, true],
            'no content' => [204, false],
            'reset content' => [205, false],
            'partial content' => [206, true],
            'last success status' => [299, true],
            'redirect' => [302, false],
            'bad request' => [400, false],
            'rate limited' => [429, false],
            'upstream unavailable' => [503, false],
        ];
    }

    #[DataProvider('statusProvider')]
    public function testEmptyResponseRetryIsOnlyForPotentiallyBodyBearingSuccess(
        int $status,
        bool $expected
    ): void {
        $this->assertSame($expected, Zotero::citoid_empty_body_retryable($status));
    }

    /**
     * Citoid emits these fields as substitutes for a missing title in some
     * item types. Do not regress to an empty citation title.
     */
    public function testCitoidUsesSupportedFallbackTitleFields(): void {
        foreach (['subject', 'caseName', 'nameOfAct'] as $field) {
            $title = 'Offline fallback ' . $field;
            $template = $this->make_citation('{{cite web|id=}}');
            Zotero::process_zotero_response(
                json_encode([['itemType' => 'webpage', $field => $title]], JSON_THROW_ON_ERROR),
                $template,
                'https://example.test/offline',
                0,
                false,
                true,
                true
            );
            $this->assertSame($title, $template->get2('title'), 'Fallback field ' . $field);
        }
    }

    public function testCitoidTitleIdentityRequiresComparableFields(): void {
        $matches = new ReflectionMethod(Zotero::class, 'response_title_matches_template');
        $result = (object) ['itemType' => 'journalArticle', 'title' => 'Unrelated study'];
        $this->assertFalse($matches->invoke(
            null, $result, $this->make_citation('{{cite journal|series=Academic Studies}}')
        ));
        $this->assertFalse($matches->invoke(
            null, $result, $this->make_citation('{{cite journal|trans-title=Different translation}}')
        ));
        $this->assertTrue($matches->invoke(
            null, $result, $this->make_citation('{{cite journal|trans-title=Unrelated study}}')
        ));
        $this->assertFalse($matches->invoke(
            null, $result, $this->make_citation('{{cite journal|chapter=Different chapter}}')
        ));
        $this->assertTrue($matches->invoke(
            null, (object) ['itemType' => 'bookSection', 'title' => 'Matching chapter'],
            $this->make_citation('{{cite book|chapter=Matching chapter}}')
        ));
    }

    public function testMalformedZoteroAuthorNamesFailValidation(): void {
        $normalize = new ReflectionMethod(Zotero::class, 'normalize_zotero_result');
        $item = (object) [
            'title' => 'Offline item',
            'itemType' => 'webpage',
            'author' => [['lastName' => (object) ['unsafe' => 'nested']]],
        ];
        $this->assertFalse($normalize->invoke(null, $item, 'https://example.test/offline'));
    }

}
