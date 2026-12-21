<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class TransferHeartbeatTest extends PHPUnit\Framework\TestCase {
    public function testRegisteredProgressHandlerRenewsLeasesAndRetainsSizeLimit(): void {
        if (!function_exists('uopz_set_hook')) {
            $this->markTestSkipped('Requires uopz to capture cURL options');
        }
        $options = [];
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_hook('curl_setopt_array', static function (CurlHandle $handle, array $settings) use (&$options): void {
            $options = array_replace($options, $settings);
        });
        try {
            $ch = bot_curl_init(1.0, [], 1024);
        } finally {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_hook('curl_setopt_array');
        }
        $this->assertFalse($options[CURLOPT_NOPROGRESS]);
        $callback = $options[CURLOPT_PROGRESSFUNCTION];
        $this->assertIsCallable($callback);
        $calls = 0;
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_hook('bot_curl_gate_heartbeat', static function () use (&$calls): void {
            ++$calls;
        });
        try {
            $this->assertSame(0, $callback($ch, 0, 1024, 0, 0));
            $this->assertSame(1, $callback($ch, 0, 1025, 0, 0));
            $this->assertSame(2, $calls);
        } finally {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_hook('bot_curl_gate_heartbeat');
        }
    }
}
