<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class DoiResolutionDeadlineTest extends testBaseClass {
    public function testExpiredDeadlineDoesNotDispatch(): void {
        $this->with_function_stubs([
            'bot_curl_exec_withFalse' => static function (): false {
                self::fail('An expired deadline must not dispatch a transfer.');
            },
        ], function (): void {
            self::assertFalse(get_headers_array('https://doi.org/10.1000/expired-budget-fixture', 0.0));
        });
    }

    public function testTimeoutOptionsAreCappedAndResetForEachTransfer(): void {
        $options = [];
        $ch = curl_init();
        if ($ch === false) {
            self::fail('Unable to create cURL fixture.');
        }
        $this->with_function_stubs([
            'curl_setopt_array' => static function (CurlHandle $handle, array $opts) use (&$options): bool {
                $options[] = $opts;
                return true;
            },
        ], function () use ($ch, &$options): void {
            self::assertFalse(doi_resolution_set_timeouts($ch, 0.0, 1.0));
            self::assertSame([], $options);
            $deadline = hrtime(true) / 1000000000.0 + 3.0;
            self::assertTrue(doi_resolution_set_timeouts($ch, $deadline, 1.0));
            self::assertGreaterThan(0, $options[0][CURLOPT_TIMEOUT_MS]);
            self::assertLessThanOrEqual(3000, $options[0][CURLOPT_TIMEOUT_MS]);
            self::assertSame($options[0][CURLOPT_TIMEOUT_MS], $options[0][CURLOPT_CONNECTTIMEOUT_MS]);
            self::assertTrue(doi_resolution_set_timeouts($ch, doi_resolution_deadline(), 1.0));
            self::assertSame(BOT_HTTP_TIMEOUT * 1000, $options[1][CURLOPT_TIMEOUT_MS]);
            self::assertSame(BOT_CONNECTION_TIMEOUT * 1000, $options[1][CURLOPT_CONNECTTIMEOUT_MS]);
        });
    }

    public function testRedirectCycleStopsBeforeThirdTransfer(): void {
        $initial = 'https://doi.org/10.1000/cycle-budget-fixture';
        $requests = 0;
        $this->with_function_stubs([
            'bot_curl_exec_withFalse' => static function () use (&$requests): string {
                ++$requests;
                return '';
            },
            'curl_getinfo' => static function (CurlHandle $handle, int $option) use (&$requests, $initial): string {
                self::assertSame(CURLINFO_REDIRECT_URL, $option);
                return $requests === 1 ? 'https://publisher.example/article' : $initial . '#section';
            },
            'bot_debug_log' => null,
        ], function () use ($initial, &$requests): void {
            self::assertFalse(get_headers_array($initial));
            self::assertSame(2, $requests);
        });
    }

    public function testRedirectKeysPreservePathAndQueryButIgnoreFragments(): void {
        self::assertSame(
            doi_resolution_redirect_key('https://EXAMPLE.org:443/p?q=A#one'),
            doi_resolution_redirect_key('https://example.org/p?q=A#two')
        );
        self::assertNotSame(
            doi_resolution_redirect_key('https://example.org/P?q=A'),
            doi_resolution_redirect_key('https://example.org/p?q=A')
        );
        self::assertNotSame(
            doi_resolution_redirect_key('https://example.org/p?q=A'),
            doi_resolution_redirect_key('https://example.org/p?q=a')
        );
    }

    public function testDoiAndHdlRetriesReuseTheirOriginalDeadline(): void {
        $deadlines = [];
        $this->with_function_stubs([
            'get_headers_array' => static function (string $url, ?float $deadline = null) use (&$deadlines): false {
                self::assertNotNull($deadline);
                $deadlines[] = $deadline;
                return false;
            },
            'bot_debug_log' => null,
        ], function () use (&$deadlines): void {
            self::assertNull(is_doi_works('10.1000/deadline-retry-fixture'));
            self::assertCount(3, $deadlines);
            self::assertSame([$deadlines[0], $deadlines[0], $deadlines[0]], $deadlines);
            $deadlines = [];
            self::assertNull(is_hdl_works('12345/deadline-retry-fixture'));
            self::assertCount(2, $deadlines);
            self::assertSame($deadlines[0], $deadlines[1]);
        });
    }

    public function testFailedNegativeConfirmationIsIndeterminate(): void {
        $requests = 0;
        $this->with_function_stubs([
            'get_headers_array' => static function () use (&$requests): array|false {
                ++$requests;
                return $requests === 1
                    ? doi_headers_mark_transport_trust(['0' => 'HTTP/1.1 404 Not Found'], true)
                    : false;
            },
        ], function () use (&$requests): void {
            self::assertNull(is_doi_works('10.1000/deadline-confirmation-fixture'));
            self::assertSame(2, $requests);
        });
    }
}
