<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class GadgetDeadlineTest extends PHPUnit\Framework\TestCase {
    #[\Override]
    protected function tearDown(): void {
        GadgetDeadline::clear();
    }

    public function testExpiredRequestAbortsProgressAndCannotBeExtended(): void {
        $ch = bot_curl_init(1.0, [], 1000);
        GadgetDeadline::begin((int) hrtime(true) - 116_000_000_000);
        $this->assertSame(1, curl_limit_page_size($ch));
        try {
            GadgetDeadline::checkpoint();
            $this->fail('Expired expansion continued');
        } catch (GadgetApiRequestException $exception) {
            $this->assertSame(504, $exception->http_status);
            $this->assertSame('expansion_timeout', $exception->error_name);
        }
        GadgetDeadline::clear();
        $this->assertSame(0, curl_limit_page_size($ch));
    }

    public function testShortTimeoutSurvivesAndRetryMustFit(): void {
        GadgetDeadline::begin((int) hrtime(true) - 110_000_000_000);
        $this->assertSame(200, GadgetDeadline::timeoutMs(200));
        $this->assertLessThanOrEqual(5000, GadgetDeadline::timeoutMs(20000));
        $this->assertGreaterThan(0, GadgetDeadline::timeoutMs(0));
        $this->expectException(GadgetApiRequestException::class);
        GadgetDeadline::pause(6);
    }

    public function testReusedHandlesGetTheRemainingTimeBeforeEveryTransfer(): void {
        if (!function_exists('uopz_set_hook')) {
            $this->markTestSkipped('Requires uopz to inspect transfer timeouts');
        }
        new TestPage();
        $ch = bot_curl_init(1.0, [], 1024);
        $limits = [];
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_hook('curl_setopt', static function (CurlHandle $handle, int $option, mixed $value) use (&$limits): void {
            if ($option === CURLOPT_TIMEOUT_MS) {
                $limits[] = $value;
            }
        });
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return('curl_exec', false);
        try {
            GadgetDeadline::begin((int) hrtime(true) - 105_000_000_000);
            bot_curl_exec($ch);
            GadgetDeadline::begin((int) hrtime(true) - 110_000_000_000);
            bot_curl_exec($ch);
            $this->assertCount(2, $limits);
            $this->assertLessThanOrEqual(10000, $limits[0]);
            $this->assertLessThanOrEqual(5000, $limits[1]);
            $this->assertLessThan($limits[0], $limits[1]);
        } finally {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return('curl_exec');
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_hook('curl_setopt');
        }
    }

    public function testRepeatedBookMissesAreScopedToOneRequest(): void {
        $calls = 0;
        $lookup = static function () use (&$calls): string {
            ++$calls;
            return '';
        };
        GadgetDeadline::begin((int) hrtime(true));
        for ($i = 0; $i < 7; ++$i) {
            $this->assertSame('', GadgetDeadline::bookId('0306406152', $lookup));
        }
        $this->assertSame(1, $calls);
        GadgetDeadline::clear();
        GadgetDeadline::bookId('0306406152', $lookup);
        $this->assertSame(2, $calls);
    }
}
