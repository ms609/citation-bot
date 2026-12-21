<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class ProtectedSpaceProgressTest extends PHPUnit\Framework\TestCase {
    public function testBothEdgesRespectNewlyExposedProtection(): void {
        foreach ([
            '&nbsp;((&nbsp;Press))' => '((&nbsp;Press))',
            '((Press&nbsp;))&nbsp;' => '((Press&nbsp;))',
            '&nbsp;&nbsp;Press&nbsp;&nbsp;' => 'Press',
        ] as $input => $expected) {
            $template = new Template();
            $template->parse_text('{{cite book|publisher=' . $input . '}}');
            $template->tidy_parameter('publisher');
            $this->assertSame($expected, $template->get3('publisher'));
        }
    }
}
