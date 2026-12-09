<?php

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/testBaseClass.php';

use PHPUnit\Framework\Attributes\Group;

#[Group('citoid-regression')]
final class WebInterstitialTitlesTest extends testBaseClass {
    public function testEveryInterstitialTitleIsRejectedWithoutChangingCitation(): void {
        $url = 'https://example.test/offline';
        $citation = '{{cite web|url=' . $url . '}}';
        $this->assertSame(WEB_INTERSTITIAL_TITLES, array_values(array_unique(WEB_INTERSTITIAL_TITLES)));
        foreach (WEB_INTERSTITIAL_TITLES as $title) {
            $this->assertSame(mb_strtolower(mb_trim($title)), $title);
            $this->assertNotContains($title, ALWAYS_BAD_TITLES);
            foreach ([$title, mb_strtoupper($title), ' ' . $title . ' '] as $variant) {
                $this->assertTrue(is_web_interstitial_title($variant), $variant);
                $template = $this->make_citation($citation);
                Zotero::process_zotero_response(
                    json_encode([[
                        'title' => $variant,
                        'itemType' => 'webpage',
                        'publisher' => 'Incorrect interstitial publisher',
                        'date' => '2024-01-01',
                    ]], JSON_THROW_ON_ERROR),
                    $template, $url, 0, false, true, true
                );
                $this->assertSame($citation, $template->parsed_text(), $variant);
            }
        }
    }

    public function testEncodedAndUnicodeTitlesAreRecognized(): void {
        $this->assertTrue(is_web_interstitial_title('Attention Required! &#124; Cloudflare'));
        $this->assertTrue(is_web_interstitial_title('Just a moment&hellip;'));
        $this->assertTrue(is_web_interstitial_title('Just a moment…'));
    }

    public function testInterstitialPhrasesInsideRealTitlesAreNotRejected(): void {
        $url = 'https://example.test/offline';
        foreach ([
            'Understanding why this content is not available in your country',
            'How to fix error 1020: access denied',
            'The meaning of before you continue to Google',
        ] as $title) {
            $this->assertFalse(is_web_interstitial_title($title));
            $template = $this->make_citation('{{cite web|id=}}');
            Zotero::process_zotero_response(
                json_encode([['title' => $title, 'itemType' => 'webpage']], JSON_THROW_ON_ERROR),
                $template, $url, 0, false, true, true
            );
            $this->assertSame($title, $template->get2('title'));
        }
        foreach (['Access denied', 'Forbidden', '503 Service Unavailable', 'Authentication required'] as $title) {
            $this->assertFalse(is_web_interstitial_title($title));
        }
    }

    public function testFallbackInterstitialTitlePreservesExistingCitation(): void {
        $url = 'https://example.test/offline';
        $citation = '{{cite web|url=' . $url . '|title=A valid existing title}}';
        $template = $this->make_citation($citation);
        Zotero::process_zotero_response(
            json_encode([[
                'subject' => 'This content is not available in your region',
                'itemType' => 'webpage',
                'publisher' => 'Incorrect interstitial publisher',
            ]], JSON_THROW_ON_ERROR),
            $template, $url, 0, false, true, true
        );
        $this->assertSame($citation, $template->parsed_text());
    }
}
