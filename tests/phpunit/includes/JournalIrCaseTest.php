<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class JournalIrCaseTest extends testBaseClass {
    public function testLithuanianJournalSurvivesRepeatedCleanup(): void {
        $text = '{{cite journal|journal=Genocidas ir Rezistencija|language=lt|issn=1392-3463|year=2019}}';
        $template = $this->prepare_citation($text);
        $template->final_tidy();
        $this->assertSame($text, $template->parsed_text());
        $this->assertSame($text, $this->prepare_citation($template->parsed_text())->parsed_text());
    }

    public function testLinkedJournalAndPipedTargetKeepLowercaseIr(): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub MediaWiki redirect status');
        }
        // A missing target would otherwise be rewritten with the wrong capitalization.
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return(WikipediaBot::class, 'is_redirect', -1);
        try {
            foreach (['[[Genocidas ir Rezistencija]]', '[[Genocidas ir Rezistencija|G ir R]]'] as $journal) {
                $template = $this->prepare_citation('{{cite journal|journal=' . $journal . '}}');
                $this->assertSame($journal, $template->get('journal'));
            }
        } finally {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return(WikipediaBot::class, 'is_redirect');
        }
    }

    public function testImportedJournalKeepsConjunctionAndAcronymDistinct(): void {
        $template = $this->make_citation('{{cite journal|title=Example}}');
        $this->assertTrue($template->add_if_new('journal', 'science ir society'));
        $this->assertSame('Science ir Society', $template->get('journal'));
        $this->assertSame('Science ir IR Research', mb_ucwords('science ir IR research'));
    }

    public function testInitialWordAcronymsAndLongerWordsStillCapitalizeNormally(): void {
        $this->assertSame('  Ir A Word', mb_ucwords('  ir a word'));
        $this->assertSame('Mirror Iridium Ir2 Ir_1', mb_ucwords('mirror iridium ir2 ir_1'));
        $this->assertSame('Journal of IR Research', title_capitalization(mb_ucwords('journal of IR research'), true));
        $this->assertSame('X ir Y ir Z', mb_ucwords('x ir y ir z'));
        $this->assertSame("X\tir\nY", mb_ucwords("x\tir\ny"));
    }
}
