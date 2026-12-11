<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

use PHPUnit\Framework\Assert;

final class DoiResolutionDeadlineTest extends testBaseClass {
    public function testExpiredDeadlineDoesNotDispatch(): void {
        $this->with_function_stubs([
            'bot_curl_exec_withFalse' => static function (): never {
                Assert::fail('An expired deadline must not dispatch a transfer.');
            },
        ], function (): void {
            self::assertFalse(get_headers_array('https://doi.org/10.1000/expired-budget-fixture', 0.0));
        });
    }

    public function testTimeoutOptionsAreCappedAndResetForEachTransfer(): void {
        $calls = 0;
        $ch = bot_curl_init(1.0, [], 1024);
        $this->with_function_stubs([
            'curl_setopt_array' => static function (CurlHandle $handle, array $opts) use ($ch, &$calls): bool {
                Assert::assertSame($ch, $handle);
                $timeout = $opts[CURLOPT_TIMEOUT_MS] ?? null;
                $connect_timeout = $opts[CURLOPT_CONNECTTIMEOUT_MS] ?? null;
                Assert::assertIsInt($timeout);
                Assert::assertIsInt($connect_timeout);
                ++$calls;
                if ($calls === 1) {
                    Assert::assertGreaterThan(0, $timeout);
                    Assert::assertLessThanOrEqual(3000, $timeout);
                    Assert::assertSame($timeout, $connect_timeout);
                } else {
                    Assert::assertSame(2, $calls);
                    Assert::assertSame(BOT_HTTP_TIMEOUT * 1000, $timeout);
                    Assert::assertSame(BOT_CONNECTION_TIMEOUT * 1000, $connect_timeout);
                }
                return true;
            },
        ], function () use ($ch, &$calls): void {
            self::assertFalse(doi_resolution_set_timeouts($ch, 0.0, 1.0));
            self::assertSame(0, $calls);
            $deadline = hrtime(true) / 1000000000.0 + 3.0;
            self::assertTrue(doi_resolution_set_timeouts($ch, $deadline, 1.0));
            self::assertSame(1, $calls);
            self::assertTrue(doi_resolution_set_timeouts($ch, doi_resolution_deadline(), 1.0));
            self::assertSame(2, $calls);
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
                Assert::assertSame(CURLINFO_REDIRECT_URL, $option);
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
                Assert::assertNotNull($deadline);
                $deadlines[] = $deadline;
                return false;
            },
            'bot_debug_log' => null,
        ], function () use (&$deadlines): void {
            self::assertNull(is_doi_works('10.1000/deadline-retry-fixture'));
            self::assertCount(3, $deadlines);
            self::assertCount(1, array_unique($deadlines, SORT_REGULAR));
            $deadlines = [];
            self::assertNull(is_hdl_works('12345/deadline-retry-fixture'));
            self::assertCount(2, $deadlines);
            self::assertCount(1, array_unique($deadlines, SORT_REGULAR));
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
