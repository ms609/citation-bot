<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class EmptyArgumentWorkTest extends PHPUnit\Framework\TestCase {
    public function testBlankArgumentsDisappearWithoutLosingNamedValues(): void {
        $template = new Template();
        $template->parse_text('{{citation|year=2000|year=' . str_repeat('|', 100) . '|title=Example}}');
        $template->prepare();
        $this->assertSame('{{citation|year=2000|title=Example}}', $template->parsed_text());
    }

    public function testNoEmptyArgumentSpellingGuesses(): void {
        if (!function_exists('uopz_set_hook')) {
            $this->markTestSkipped('Requires uopz to count edit-distance calculations');
        }
        $calls = 0;
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_hook('levenshtein', static function (string $left) use (&$calls): void {
            if ($left === '') {
                ++$calls;
            }
        });
        try {
            $template = new Template();
            $template->parse_text('{{citation|year=2000|year=' . str_repeat('|', 40) . '}}');
            $template->prepare();
            $this->assertSame(0, $calls);
        } finally {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_hook('levenshtein');
        }
    }

    public function testNumberedArgumentsKeepTheirPositions(): void {
        $template = new Template();
        $template->parse_text('{{citation||second|1=first|title=Example}}');
        $template->prepare();
        $this->assertSame('first', $template->get('1'));
        $this->assertSame('second', $template->get('2'));
    }
}
