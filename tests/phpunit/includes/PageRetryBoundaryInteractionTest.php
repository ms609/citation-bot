<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class PageRetryBoundaryInteractionTest extends testBaseClass {
    public function testPageBoundaryContainsThrowableFromRetrySequence(): void {
        $calls = 0;

        $result = run_page_with_exception_boundary(
            'Example',
            static function () use (&$calls): bool {
                return run_write_with_retries(
                    static function () use (&$calls): bool {
                        ++$calls;
                        if ($calls === 1) {
                            return false;
                        }
                        throw new ValueError('write-layer failure');
                    },
                    2
                );
            }
        );

        $this->assertNull($result);
        $this->assertSame(2, $calls);
    }

    public function testPageBoundaryPreservesSuccessfulRetryResult(): void {
        $calls = 0;

        $result = run_page_with_exception_boundary(
            'Example',
            static function () use (&$calls): bool {
                return run_write_with_retries(
                    static function () use (&$calls): bool {
                        ++$calls;
                        return $calls === 2;
                    },
                    2
                );
            }
        );

        $this->assertTrue($result);
        $this->assertSame(2, $calls);
    }

    public function testPlaceholderFailsOnlyTheAffectedPage(): void {
        $page = new Page();
        $original = 'Literal citation_bot_placeholder in ordinary text.';
        $page->parse_text($original);
        $this->assertNull(run_page_with_exception_boundary('First', $page->expand_text(...)));
        $this->assertSame($original, $page->parsed_text());

        $page->parse_text('Unchanged text.');
        $this->assertFalse(run_page_with_exception_boundary('Next', $page->expand_text(...)));
    }
}
