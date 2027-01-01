<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/testBaseClass.php';

final class PsalmArchiveEncodingFailureTest extends testBaseClass {
    public function testFailedEncodingProbeRegexReturnsNoMetadata(): void {
        if (!function_exists('uopz_set_return') || !function_exists('uopz_unset_return')) {
            $this->markTestSkipped('uopz is required to simulate regex failure');
        }
        $this->assertTrue(uopz_set_return('convert_to_utf8_inside', "Caf\xE9"));
        $this->assertTrue(uopz_set_return('preg_replace', null));
        try {
            $result = convert_to_utf8("Caf\xE9");
        } finally {
            $regexRestored = uopz_unset_return('preg_replace');
            $encodingRestored = uopz_unset_return('convert_to_utf8_inside');
            $this->assertTrue($regexRestored);
            $this->assertTrue($encodingRestored);
        }
        $this->assertSame('', $result);
    }

    public function testValidUtf8StillPassesThrough(): void {
        $this->assertSame('Café', convert_to_utf8('Café'));
    }
}
