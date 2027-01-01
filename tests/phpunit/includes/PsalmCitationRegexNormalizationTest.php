<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class PsalmCitationRegexNormalizationTest extends testBaseClass {
    public function testFailedCommentCleanupDoesNotTreatCitationAsBlank(): void {
        if (!function_exists('uopz_set_return') || !function_exists('uopz_unset_return')) {
            $this->markTestSkipped('uopz is required to simulate a regex failure');
        }
        $template = $this->make_citation('{{cite web|title=Example article # # # CITATION_BOT_PLACEHOLDER_COMMENT 1 # # #}}');
        $this->assertTrue(uopz_set_return('preg_replace', null));
        try {
            $blank = $template->blank_other_than_comments('title');
        } finally {
            $this->assertTrue(uopz_unset_return('preg_replace'));
        }
        $this->assertFalse($blank);
        $this->assertStringContainsString('Example article', $template->get('title'));
    }

    public function testPageDashNormalizationStillWorks(): void {
        $template = $this->make_citation('{{cite journal|title=Example article|pages=123-125}}');
        $template->tidy_parameter('pages');
        $this->assertSame('123–125', $template->get('pages'));
    }

    public function testRegularAuthorFormattingIsUnchanged(): void {
        $this->assertSame(format_author('Smith, John'), format_author('Smith, John;'));
    }
}
