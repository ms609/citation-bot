<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class PsalmTemplateRegexParsingTest extends testBaseClass {
    public function testWikilinkPipeIsNotAParameterSeparator(): void {
        $template = $this->make_citation('{{cite web|title=[[Example|Label]]|year=2024}}');
        $this->assertSame('[[Example|Label]]', $template->get('title'));
        $this->assertSame('2024', $template->get('year'));
    }

    public function testLegacyByteDoesNotExposeWikilinkPipe(): void {
        // Exercise the parser directly, without Page's encoding normalization.
        $template = new Template();
        $split = new ReflectionMethod(Template::class, 'split_params');
        $split->invoke($template, "title=[[Example|Label\xE9]]|year=2024");
        $parameters = new ReflectionProperty(Template::class, 'param');
        $parsed = $parameters->getValue($template);
        $this->assertCount(2, $parsed);
        $this->assertSame("[[Example|Label\xE9]]", $parsed[0]->val);
        $this->assertSame('2024', $parsed[1]->val);
    }

    public function testFailedReplacementAbortsRatherThanSplittingPartialText(): void {
        if (!function_exists('uopz_set_return') || !function_exists('uopz_unset_return')) {
            $this->markTestSkipped('uopz is required to simulate a regex failure');
        }
        $template = new Template();
        $split = new ReflectionMethod(Template::class, 'split_params');
        $exception = null;
        $this->assertTrue(uopz_set_return('preg_replace_callback', null));
        try {
            $split->invoke($template, 'title=[[Example|Label]]|year=2024');
        } catch (Exception $caught) {
            $exception = $caught;
        } finally {
            $this->assertTrue(uopz_unset_return('preg_replace_callback'));
        }
        $this->assertInstanceOf(Exception::class, $exception);
        $this->assertSame('page_error', $exception->getMessage());
    }
}
