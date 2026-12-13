<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class UnicodeTitlePunctuationTest extends testBaseClass {
    public function testLatinCapitalizationIsIndependentOfAccentEncoding(): void {
        foreach ([
            'Lima: árboles' => 'Lima: Árboles',
            'Atlas/école' => 'Atlas/École',
            'Map (île)' => 'Map (Île)',
            'Reports. åland' => 'Reports. Åland',
        ] as $input => $expected) {
            $this->assertSame($expected, title_capitalization($input, true));
            $decomposed = Normalizer::normalize($input, Normalizer::FORM_D);
            $this->assertIsString($decomposed);
            $this->assertSame($expected, normalize_unicode_nfc(title_capitalization($decomposed, true)));
        }
    }

    public function testSymbolsAndExceptionsKeepTheirCase(): void {
        foreach (['Study: β decay', 'Study: ßeta', 'Study: ﬂower', 'Analysis (α)', 'Data/γ', '[[Lima: árboles]]'] as $input) {
            $this->assertSame($input, title_capitalization($input, true));
        }
        $this->assertSame("''Taxon'' sp. nov. école", title_capitalization('Taxon sp. nov. école', true));
        $this->assertSame('Lima: árboles', title_capitalization('Lima: árboles', false));
    }
}
