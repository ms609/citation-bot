<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class TemplateRestorationTest extends PHPUnit\Framework\TestCase {
    private function restore(string ...$texts): string {
        $saved = Template::$all_templates;
        try {
            Template::$all_templates = [];
            $outer = new Template();
            foreach ($texts as $text) {
                $outer = new Template();
                $outer->parse_text($text);
                Template::$all_templates[] = $outer;
            }
            $outer->block_modifications();
            return $outer->parsed_text();
        } finally {
            Template::$all_templates = $saved;
        }
    }

    public function testSiblingAndNestedReferences(): void {
        $first = sprintf(Template::PLACEHOLDER_TEXT, 0);
        $second = sprintf(Template::PLACEHOLDER_TEXT, 1);
        $this->assertSame(
            '{{void|{{a}}|{{b|{{a}}}}|{{a}}}}',
            $this->restore('{{a}}', '{{b|' . $first . '}}', '{{void|' . $first . '|' . $second . '|' . $first . '}}')
        );
    }

    public function testMissingAndCyclicReferencesFailClosed(): void {
        foreach ([0, 1, 99] as $index) {
            try {
                $this->restore(
                    '{{a|' . sprintf(Template::PLACEHOLDER_TEXT, $index) . '}}',
                    '{{void|' . sprintf(Template::PLACEHOLDER_TEXT, 0) . '}}'
                );
                $this->fail('Invalid reference restored');
            } catch (RuntimeException $exception) {
                $this->assertSame('Invalid nested template reference', $exception->getMessage());
            }
        }
    }

    public function testExcessGrowthIsRejectedBeforeSubstitution(): void {
        $this->expectException(WikitextTooComplexException::class);
        $this->restore(
            '{{a|' . str_repeat('x', 1024) . '}}',
            '{{void|' . str_repeat(sprintf(Template::PLACEHOLDER_TEXT, 0), 1100) . '}}'
        );
    }
}
