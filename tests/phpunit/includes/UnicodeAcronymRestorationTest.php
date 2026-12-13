<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class UnicodeAcronymRestorationTest extends testBaseClass {
    public function testLongSDoesNotProduceAnOrphanContinuationByte(): void {
        foreach (['itſ history' => 'Itſ history', 'doſ primeiros estudos' => 'Doſ primeiros estudos'] as $input => $expected) {
            $template = $this->make_citation('{{cite journal|year=2000}}');
            $this->assertTrue($template->add_if_new('title', $input));
            $this->assertTrue(mb_check_encoding($template->parsed_text(), 'UTF-8'));
            $this->assertSame($expected, $template->get('title'));
        }
    }

    public function testOriginalSpellingSurvivesEarlierChangesInByteLength(): void {
        $this->assertSame('Straße ITS DOS ITS Journal', title_capitalization('STRAẞE ITS DOS ITS JOURNAL', true));
        $this->assertSame('Diyarbakir DOS Guide', title_capitalization('DİYARBAKIR DOS GUIDE', true));
        $this->assertSame('Café ITS its DOS dos', title_capitalization('Café ITS its DOS dos', true));
        $this->assertSame('its own DOS', title_capitalization('its own DOS', true));
    }
}
