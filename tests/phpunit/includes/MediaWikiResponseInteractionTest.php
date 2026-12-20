<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class MediaWikiResponseInteractionTest extends testBaseClass {
    private function page(string $title, int $revision): object {
        return (object) [
            'lastrevid' => $revision,
            'title' => $title,
            'revisions' => [
                (object) ['timestamp' => '2026-08-29T12:00:00Z'],
            ],
        ];
    }

    public function testSinglePageResponsePassesBothSelectionAndWriteValidation(): void {
        $page = $this->page('Example', 123);
        $response = (object) [
            'batchcomplete' => true,
            'query' => (object) [
                'pages' => (object) ['123' => $page],
                'tokens' => (object) ['csrftoken' => 'token'],
            ],
        ];

        $selected = WikipediaBot::first_page_from_response($response);
        $write_page = WikipediaBot::response2page($response);

        $this->assertNotNull($selected);
        $this->assertNotNull($write_page);
        $this->assertEquals($page, $selected);
        $this->assertEquals($page, $write_page);
    }

    public function testAmbiguousPageCollectionIsRejectedAtBothLayers(): void {
        $response = (object) [
            'batchcomplete' => true,
            'query' => (object) [
                'pages' => (object) [
                    '1' => $this->page('One', 1),
                    '2' => $this->page('Two', 2),
                ],
                'tokens' => (object) ['csrftoken' => 'token'],
            ],
        ];

        $this->assertNull(WikipediaBot::first_page_from_response($response));
        $this->assertNull(WikipediaBot::response2page($response));
    }

    public function testPageSelectionCanSucceedWhileWriteValidationRejectsBadToken(): void {
        $response = (object) [
            'batchcomplete' => true,
            'query' => (object) [
                'pages' => (object) ['123' => $this->page('Example', 123)],
                'tokens' => (object) ['csrftoken' => ['malformed']],
            ],
        ];

        $this->assertNotNull(WikipediaBot::first_page_from_response($response));
        $this->assertNull(WikipediaBot::response2page($response));
    }

    public function testPageDetailAndWriteParsersAgreeOnAmbiguousCollections(): void {
        $response = (object) [
            'curtimestamp' => '2026-08-29T12:00:00Z',
            'query' => (object) [
                'pages' => (object) [
                    '1' => $this->page('One', 1),
                    '2' => $this->page('Two', 2),
                ],
            ],
        ];

        $this->assertNull(page_details_from_api_response($response));
        $this->assertNull(WikipediaBot::first_page_from_response($response));
    }

    public function testMalformedWriteWarningsAreRejected(): void {
        foreach (['prop', 'info'] as $field) {
            foreach ([new stdClass(), [], null] as $value) {
                $response = (object) ['warnings' => (object) [$field => (object) ['*' => $value]]];
                $this->assertNull(WikipediaBot::response2page($response));
            }
        }
    }

    public function testUserTokenRequiresAValidStringAndContainsTransportErrors(): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('Requires uopz');
        }
        $api = new WikipediaBot();
        $method = new ReflectionMethod(WikipediaBot::class, 'user_csrf_token');
        $client = MediaWiki\OAuthClient\Client::class;
        foreach (['{', '{}', '[]', '{"query":{"tokens":{"csrftoken":{}}}}',
            '{"query":{"tokens":{"csrftoken":123}}}', '{"query":{"tokens":{"csrftoken":" "}}}',
            '{"query":{"tokens":{"csrftoken":"valid"}}}', 'transport'] as $raw) {
            $this->assertTrue(uopz_set_return($client, 'makeOAuthCall', static function () use ($raw): string {
                if ($raw === 'transport') {
                    throw new RuntimeException('Offline');
                }
                return $raw;
            }, true));
            try {
                $this->assertSame(str_contains($raw, 'valid') ? 'valid' : null, $method->invoke($api));
            } finally {
                $this->assertTrue(uopz_unset_return($client, 'makeOAuthCall'));
            }
        }
    }
}
