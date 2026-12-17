<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class DebugLogLockTest extends testBaseClass {
    public function testContendedDebugLockTimesOutAndCanBeAcquiredLater(): void {
        $owner = tmpfile();
        if ($owner === false) {
            self::fail('Unable to create lock fixture.');
        }
        $uri = stream_get_meta_data($owner)['uri'] ?? null;
        if ($uri === null) {
            fclose($owner);
            self::fail('Missing lock fixture URI.');
        }
        $contender = fopen($uri, 'r+b');
        if ($contender === false) {
            fclose($owner);
            self::fail('Unable to open lock fixture.');
        }
        try {
            self::assertTrue(flock($owner, LOCK_EX | LOCK_NB));
            $start = hrtime(true);
            self::assertFalse(bot_debug_log_try_lock($contender));
            $elapsed = (hrtime(true) - $start) / 1000000000.0;
            self::assertGreaterThanOrEqual(0.08, $elapsed);
            self::assertLessThan(2.0, $elapsed);
            self::assertTrue(flock($owner, LOCK_UN));
            self::assertTrue(bot_debug_log_try_lock($contender));
            self::assertTrue(flock($contender, LOCK_UN));
        } finally {
            fclose($contender);
            fclose($owner);
        }
    }
}
