<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class OxfordUrlProgressTest extends PHPUnit\Framework\TestCase {
    public function testCommentAfterOdnbUrlSurvivesPageExpansion(): void {
        $input = '{{cite ODNB|url=https://www.oxforddnb.com/view/42<!--source-->|title=Example}}';
        $page = new Page();
        $page->parse_text($input);
        $page->expand_text();
        $this->assertSame($input, $page->parsed_text());
    }

    public function testProtectedAndEditableSuffixes(): void {
        $url = 'https://www.oxforddnb.com/view/42';
        $template = new Template();
        $template->parse_text('{{cite ODNB|url=((' . $url . '?rskey=1#part))}}');
        clean_cite_odnb($template);
        clean_and_expand_up_oxford_stuff($template, 'url');
        $this->assertSame('((' . $url . '?rskey=1#part))', $template->get3('url'));

        $plain = new Template();
        $plain->parse_text('{{cite ODNB|url=' . $url . '?rskey=1#part}}');
        clean_cite_odnb($plain);
        $this->assertSame($url, $plain->get('url'));
    }
}
