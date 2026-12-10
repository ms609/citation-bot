<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class WikiUnicodeOutputTest extends testBaseClass {
    public function testNfcPreservesCompatibilityCharactersAndOpaqueWikitext(): void {
        $input = "Cafe\u{0301} A\u{030A} \u{1100}\u{1161} a\u{0315}\u{0300} ﬁ ² Ａ 😀 https://example.org/cafe%CC%81 &amp;";
        $expected = "Café Å 가 à\u{0315} ﬁ ² Ａ 😀 https://example.org/cafe%CC%81 &amp;";
        $this->assertSame($expected, wiki_output_nfc($input));
        $this->assertSame($expected, wiki_output_nfc($expected));
        $this->assertSame('', wiki_output_nfc(''));
        $this->assertNull(wiki_output_nfc("Invalid\xC3("));
        $this->assertSame('é', wiki_output_nfc('e' . "\u{0301}"));
    }

    public function testRequestNormalizationLeavesOpaqueValuesUntouched(): void {
        $input = "Cafe\u{0301}";
        $params = [
            'title' => $input,
            'titles' => $input . '|A',
            'page' => $input,
            'cmtitle' => 'Category:' . $input,
            'ucuser' => $input,
            'ususers' => $input,
            'summary' => $input,
            'token' => $input,
            'continue' => $input,
            'cmcontinue' => $input,
            'gplcontinue' => $input,
            'md5' => md5($input),
            'oldid' => '123',
        ];
        $expected = $params;
        foreach (['title', 'titles', 'page', 'cmtitle', 'ucuser', 'ususers', 'summary'] as $key) {
            $expected[$key] = str_replace($input, 'Café', $expected[$key]);
        }
        $actual = wiki_nfc_request_parameters($params);
        $this->assertSame($expected, $actual);
        $this->assertSame($expected, wiki_nfc_request_parameters($expected));
        parse_str(http_build_query($actual ?? throw new UnexpectedValueException('Normalization failed')), $decoded);
        $this->assertSame($expected, $decoded);
        $this->assertNull(wiki_nfc_request_parameters(['titles' => "Invalid\xFF"]));
    }

    public function testCanonicalEquivalenceDoesNotTriggerAnArticleEdit(): void {
        $page = new TestPage();
        $page->parse_text('Café');
        $page->overwrite_text("Cafe\u{0301}");
        $this->assertFalse($page->expand_text());
        $page->overwrite_text("Cafe\u{0301} and another sentence.");
        $this->assertTrue($page->expand_text());
    }

    public function testArticleAndStatisticsWritesNormalizeBeforePreflightAndSubmit(): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub MediaWiki');
        }
        $requests = [];
        $preflight = (object) ['batchcomplete' => true, 'query' => (object) [
            'tokens' => (object) ['csrftoken' => 'fixture'],
            'pages' => (object) ['1' => (object) [
                'pageid' => 1,
                'title' => 'Café',
                'lastrevid' => 2,
                'revisions' => [(object) ['timestamp' => '2026-10-25T12:00:00Z']],
            ]],
        ]];
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return(WikipediaBot::class, 'fetch', static function (array $params) use (&$requests, $preflight): object {
            $requests[] = $params;
            return $params['action'] === 'query' ? $preflight : (object) ['edit' => (object) ['result' => 'Success']];
        }, true);
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return(WikipediaBot::class, 'read_details', (object) ['curtimestamp' => '2026-10-25T12:01:00Z']);
        try {
            $bot = new WikipediaBot();
            $title = "Cafe\u{0301}";
            $text = "Cafe\u{0301} 😀";
            $summary = "Re\u{0301}vision";
            $this->assertTrue($bot->write_page($title, $text, $summary, 2, '2026-10-25T12:01:00Z'));
            $this->assertTrue($bot->write_statistics_page($title, $text, $summary));
            $this->assertCount(4, $requests);
            foreach ([0, 2] as $index) {
                $this->assertSame('Café', $requests[$index]['titles']);
                $edit = $requests[$index + 1];
                $this->assertSame('edit', $edit['action']);
                $this->assertSame('Café', $edit['title']);
                $this->assertSame('Café 😀', $edit['text']);
                $this->assertSame('Révision', $edit['summary']);
                $this->assertSame(md5('Café 😀'), $edit['md5']);
                $this->assertSame('fixture', $edit['token']);
            }
            $this->assertFalse($bot->write_page("Bad\xFF", $text, $summary, 2, ''));
            $this->assertFalse($bot->write_page($title, $text, "Bad\xFF", 2, ''));
            $this->assertFalse($bot->write_statistics_page("Bad\xFF", $text, $summary));
            $this->assertFalse($bot->write_statistics_page($title, $text, "Bad\xFF"));
            $this->assertCount(4, $requests);
        } finally {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return(WikipediaBot::class, 'read_details');
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return(WikipediaBot::class, 'fetch');
        }
    }

    public function testSignedRequestsUseTheSameNormalizedParametersForSigningAndTransport(): void {
        if (!function_exists('uopz_set_hook') || !function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub signed MediaWiki transport');
        }
        $signing = new ArrayObject();
        $submitted = new ArrayObject();
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_hook(\MediaWiki\OAuthClient\Request::class, 'fromConsumerAndToken',
            static function (\MediaWiki\OAuthClient\Consumer $consumer, \MediaWiki\OAuthClient\Token $token, string $method, string $url, array $params) use ($signing): void {
                $signing->append($params);
            });
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_hook('curl_setopt_array', static function (CurlHandle $handle, array $options) use ($submitted): void {
            if (isset($options[CURLOPT_POSTFIELDS]) && is_string($options[CURLOPT_POSTFIELDS])) {
                parse_str($options[CURLOPT_POSTFIELDS], $params);
                $submitted->append($params);
            }
        });
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return('bot_curl_exec_withFalse', '{"batchcomplete":true}');
        try {
            $bot = new WikipediaBot();
            $read = new ReflectionMethod(WikipediaBot::class, 'query_api_authenticated');
            $this->assertSame('{"batchcomplete":true}', $read->invoke($bot, [
                'action' => 'query', 'ucuser' => "Cafe\u{0301}", 'uccontinue' => "opaque\u{0301}",
            ]));
            $write = new ReflectionMethod(WikipediaBot::class, 'fetch');
            $payload = WikipediaBot::edit_safety_parameters("Cafe\u{0301}", false)
                ?? throw new UnexpectedValueException('Normalization failed');
            $this->assertIsObject($write->invoke($bot, [
                'action' => 'edit', 'title' => "Cafe\u{0301}", 'summary' => "Re\u{0301}vision",
                ...$payload, 'token' => "opaque\u{0301}",
            ]));
            $expected_requests = [
                [
                    'action' => 'query',
                    'ucuser' => 'Café',
                    'uccontinue' => "opaque\u{0301}",
                    'format' => 'json',
                    'maxlag' => '5',
                ],
                [
                    'action' => 'edit',
                    'title' => 'Café',
                    'summary' => 'Révision',
                    'text' => 'Café',
                    'assert' => 'bot',
                    'md5' => md5('Café'),
                    'token' => "opaque\u{0301}",
                    'format' => 'json',
                ],
            ];
            $this->assertSame($expected_requests, $signing->getArrayCopy());
            $this->assertSame($expected_requests, $submitted->getArrayCopy());
        } finally {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return('bot_curl_exec_withFalse');
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_hook('curl_setopt_array');
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_hook(\MediaWiki\OAuthClient\Request::class, 'fromConsumerAndToken');
        }
    }

    public function testReadRequestsUseNfcBeforeFormAndUrlEncoding(): void {
        if (!function_exists('uopz_set_hook') || !function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub MediaWiki');
        }
        $requests = new ArrayObject();
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_hook('curl_setopt_array', static function (CurlHandle $handle, array $options) use ($requests): void {
            if (isset($options[CURLOPT_POSTFIELDS]) && is_string($options[CURLOPT_POSTFIELDS])) {
                parse_str($options[CURLOPT_POSTFIELDS], $params);
                $requests->append($params);
            } elseif (isset($options[CURLOPT_URL]) && is_string($options[CURLOPT_URL])) {
                parse_str((string) parse_url($options[CURLOPT_URL], PHP_URL_QUERY), $params);
                $requests->append($params);
            }
        });
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return('bot_curl_exec_withFalse', '{}');
        try {
            $title = "Cafe\u{0301}";
            WikipediaBot::read_details($title);
            $this->assertSame('{}', WikipediaBot::get_a_page($title, 123));
            /** @var list<array<string, string>> $request_params */
            $request_params = $requests->getArrayCopy();
            $this->assertCount(2, $request_params);
            $this->assertSame('Café', $request_params[0]['titles']);
            $this->assertSame('Café', $request_params[1]['title']);
            $this->assertSame('123', $request_params[1]['oldid']);
            WikipediaBot::read_details("Bad\xFF");
            $this->assertSame('', WikipediaBot::get_a_page("Bad\xFF"));
            $this->assertCount(2, $requests);
        } finally {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return('bot_curl_exec_withFalse');
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_hook('curl_setopt_array');
        }
    }
}
