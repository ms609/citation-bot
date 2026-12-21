<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class UnnamedIsbnSpacingTest extends PHPUnit\Framework\TestCase {
    public function testMixedSeparatorsAndControls(): void {
        foreach (['0-306- 40615-2', '978-0-306- 40615-7', '0  306 40615 2', '978-0-306-40615-7'] as $value) {
            $template = new Template();
            $template->parse_text('{{cite book|title=Example|' . $value . '}}');
            $template->prepare();
            $this->assertSame(str_replace([' ', '-'], '', $value), str_replace('-', '', $template->get('isbn')));
            $this->assertSame(1, mb_substr_count($template->parsed_text(), '40615'));
        }
    }

    public function testRejectedAndConflictingNumbersAreNotDeleted(): void {
        foreach (['978-0-306- 40615-6', '978-0-306- 40615-7'] as $value) {
            $template = new Template();
            $template->parse_text('{{cite book|title=Example|isbn=978-0-14-032872-1|' . $value . '}}');
            $template->prepare();
            $this->assertStringContainsString($value, $template->parsed_text());
            $this->assertSame('978-0-14-032872-1', $template->get('isbn'));
        }
    }
}
