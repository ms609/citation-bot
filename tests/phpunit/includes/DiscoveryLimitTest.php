<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class DiscoveryLimitTest extends PHPUnit\Framework\TestCase {
    public function testDistinctCursorsCannotContinueForever(): void {
        $seen = [];
        for ($i = 1; $i < 4096; ++$i) {
            if (!WikipediaBot::remember_continuation($seen, (string) $i, '-||')) {
                $this->fail('Premature stop at batch ' . $i);
            }
        }
        $this->assertFalse(WikipediaBot::remember_continuation($seen, '4096', '-||'));
        $this->assertCount(4095, $seen);
    }

    public function testBothCursorComponentsStillMatter(): void {
        $seen = [];
        $this->assertTrue(WikipediaBot::remember_continuation($seen, 'page', 'a'));
        $this->assertTrue(WikipediaBot::remember_continuation($seen, 'page', 'b'));
        $this->assertFalse(WikipediaBot::remember_continuation($seen, 'page', 'a'));
    }
}
