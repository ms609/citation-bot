<?php

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/testBaseClass.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('citoid-regression')]
final class ZoteroTitleFalsePositivesTest extends testBaseClass {
    /** @return array<string, array{0: string, 1?: string}> */
    public static function legitimateTitleProvider(): array {
        return [
            'document' => ['Document Classification Using Neural Networks'],
            'existence' => ['Why a Universal Algorithm Does Not Exist'],
            'captcha' => ['Evaluating CAPTCHA Security'],
            'cookies' => ['A Guide to Cookie Settings'],
            'privacy' => ['Managing Privacy Settings'],
            'pdf' => ['How to View PDF Files'],
            'publisher' => ['Searching the Wiley Online Library'],
            'wayback' => ['Preserving History with the Wayback Machine'],
            'sign in' => ['How to Sign in Securely'],
            'embedded sign in' => ['Design in Modern Engineering'],
            'log in' => ['How to Log In Securely', 'How to Log in Securely'],
            'log in prefix' => ['Log In Securely with a Passkey', 'Log in Securely with a Passkey'],
            'com' => ['The Rise and Fall of Pets.com'],
            'gov' => ['Evaluating Data.gov'],
            'org' => ['The History of Wikipedia.org'],
            'multiple domains' => ['Comparing Example.com and Example.org'],
            'suffix not a domain' => ['An Analysis of example.commercial Systems'],
        ];
    }

    #[DataProvider('legitimateTitleProvider')]
    public function testLegitimateTitleSurvivesCitoid(string $title, ?string $expectedTitle = null): void {
        $this->assertFalse(is_zotero_exact_bad_title($title));
        foreach (ZOTERO_BAD_TITLES as $substring) {
            $this->assertStringNotContainsStringIgnoringCase($substring, $title);
        }
        $template = $this->make_citation('{{cite web|id=}}');
        Zotero::process_zotero_response(
            json_encode([['title' => $title, 'itemType' => 'webpage']], JSON_THROW_ON_ERROR),
            $template,
            'https://example.test/offline',
            0, false, true, true
        );
        $this->assertSame($expectedTitle ?? $title, $template->get2('title'));
    }

    /** @return array<string, array{string}> */
    public static function invalidTitleProvider(): array {
        return [
            'captcha' => ['captcha'],
            'captcha challenge' => ['captcha challenge'],
            'captcha verification' => ['captcha verification'],
            'cookie settings' => ['cookie settings'],
            'document' => ['document'],
            'does not exist' => ['does not exist'],
            'log in' => ['log in'],
            'page does not exist' => ['page does not exist'],
            'privacy settings' => ['privacy settings'],
            'sign in' => ['sign in'],
            'this page does not exist' => ['this page does not exist'],
            'view pdf' => ['view pdf'],
            'wayback machine' => ['wayback machine'],
            'wiley online library' => ['wiley online library'],
            'case and whitespace' => ['  CaPtChA  '],
            'entity' => ['View&#32;PDF'],
            'com host' => ['example.com'],
            'gov host' => ['DATA.GOV'],
            'org host' => ['www.example.org'],
            'host and path' => ['example.com/path?x=1'],
            'host and port' => ['example.org:8080/path'],
        ];
    }

    #[DataProvider('invalidTitleProvider')]
    public function testInvalidTitleCannotSupplyMetadata(string $title): void {
        $this->assertTrue(is_zotero_exact_bad_title($title));
        $citation = '{{cite web|url=https://example.test/offline}}';
        $template = $this->make_citation($citation);
        Zotero::process_zotero_response(
            json_encode([[
                'title' => $title,
                'itemType' => 'webpage',
                'publisher' => 'Unexpected publisher',
                'date' => '2020-01-01',
            ]], JSON_THROW_ON_ERROR),
            $template,
            'https://example.test/offline',
            0, false, true, true
        );
        $this->assertSame($citation, $template->parsed_text());
    }

    public function testInvalidBookTitleCannotSupplyMetadata(): void {
        $citation = '{{cite book|id=}}';
        $template = $this->make_citation($citation);
        Zotero::process_zotero_response(
            json_encode([[
                'title' => 'A plausible chapter title',
                'bookTitle' => 'Document',
                'itemType' => 'bookSection',
                'publisher' => 'Unexpected publisher',
            ]], JSON_THROW_ON_ERROR),
            $template,
            'https://example.test/offline',
            0, false, true, true
        );
        $this->assertSame($citation, $template->parsed_text());
    }

    public function testInvalidFallbackTitleCannotSupplyMetadata(): void {
        $citation = '{{cite web|id=}}';
        $template = $this->make_citation($citation);
        Zotero::process_zotero_response(
            json_encode([['subject' => 'View PDF', 'itemType' => 'webpage']], JSON_THROW_ON_ERROR),
            $template,
            'https://example.test/offline',
            0, false, true, true
        );
        $this->assertSame($citation, $template->parsed_text());
    }

    public function testSpecificChallengeStillRejected(): void {
        $citation = '{{cite web|id=}}';
        $template = $this->make_citation($citation);
        Zotero::process_zotero_response(
            json_encode([['title' => 'Please verify you are a human', 'itemType' => 'webpage']], JSON_THROW_ON_ERROR),
            $template,
            'https://example.test/offline',
            0, false, true, true
        );
        $this->assertSame($citation, $template->parsed_text());
    }
}
