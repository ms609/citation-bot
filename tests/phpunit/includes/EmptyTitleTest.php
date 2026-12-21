<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class EmptyTitleTest extends PHPUnit\Framework\TestCase {
    public function testEmptyTitlesInBothModes(): void {
        foreach ([true, false] as $mode) {
            $this->assertSame('', title_capitalization('', $mode));
            $this->assertSame('', title_capitalization('   ', $mode));
            $this->assertSame('[[Test]]', title_capitalization('[[Test]]', $mode));
        }
    }
}
