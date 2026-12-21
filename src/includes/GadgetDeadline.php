<?php

declare(strict_types=1);

require_once __DIR__ . '/GadgetApi.php';

/** Keep five seconds of the gadget's 120-second allowance for the response. */
final class GadgetDeadline {
    private static ?int $end = null;

    /** @var array<string, string> */
    private static array $book_ids = [];

    public static function begin(int $started_ns): void {
        self::$end = $started_ns + 115_000_000_000;
        self::$book_ids = [];
    }

    public static function clear(): void {
        self::$end = null;
        self::$book_ids = [];
    }

    public static function expired(): bool {
        return self::$end !== null && hrtime(true) >= self::$end;
    }

    public static function check(int $reserve_us = 0): void {
        if (self::$end !== null && hrtime(true) + $reserve_us * 1000 >= self::$end) {
            throw new GadgetApiRequestException('expansion_timeout', 504);
        }
    }

    public static function checkpoint(): void {
        if (self::$end === null) {
            set_time_limit(120);
            return;
        }
        self::check();
    }

    public static function pause(int $seconds): void {
        self::check($seconds * 1000000);
        sleep($seconds);
        self::check();
    }

    public static function pauseMicros(int $microseconds): void {
        self::check($microseconds);
        usleep($microseconds);
        self::check();
    }

    public static function timeoutMs(int $configured): int {
        if (self::$end === null) {
            return $configured;
        }
        $left = (int) floor((self::$end - hrtime(true)) / 1000000);
        if ($left < 1) {
            throw new GadgetApiRequestException('expansion_timeout', 504);
        }
        return $configured > 0 ? min($configured, $left) : $left;
    }

    /**
     * Cache only a compact volume ID or a miss, never the full response.
     *
     * @param string $isbn
     * @param Closure():string $lookup
     */
    public static function bookId(string $isbn, Closure $lookup): string {
        self::check();
        if (self::$end === null) {
            return $lookup();
        }
        $key = 'isbn:' . $isbn;
        self::$book_ids[$key] ??= $lookup();
        return self::$book_ids[$key];
    }
}
