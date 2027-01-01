<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class PsalmCitationDateTest extends testBaseClass {
    /** @return array<string, array{string}> */
    public static function dateFields(): array {
        return [
            'access date' => ['access-date'],
            'archive date' => ['archive-date'],
            'broken DOI date' => ['doi-broken-date'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function urlDateFields(): array {
        return [
            'access date' => ['access-date'],
            'archive date' => ['archive-date'],
        ];
    }

    #[DataProvider('urlDateFields')]
    public function testUnixEpochDateIsValid(string $field): void {
        $previous = date_default_timezone_get();
        date_default_timezone_set('UTC');
        try {
            $template = $this->make_citation('{{cite web|title=Example article|url=https://example.test/item|archive-url=https://web.archive.org/web/20200101000000/https://example.test/item}}');
            Template::$date_style = DateStyle::DATES_ISO;
            $this->assertTrue($template->add_if_new($field, '1970-01-01'));
            $this->assertSame('1970-01-01', $template->get($field));
        } finally {
            date_default_timezone_set($previous);
            Template::$date_style = DateStyle::DATES_WHATEVER;
        }
    }

    #[DataProvider('dateFields')]
    public function testInvalidDateIsNotAdded(string $field): void {
        $template = $this->make_citation('{{cite web|title=Example article}}');
        $this->assertFalse($template->add_if_new($field, 'not a calendar date'));
        $this->assertSame('', $template->get($field));
    }

    public function testInvalidBrokenDoiDateDoesNotOverwriteExistingDate(): void {
        $template = $this->make_citation('{{cite journal|title=Example article|doi-broken-date=2024-01-01}}');
        $this->assertFalse($template->add_if_new('doi-broken-date', 'not a calendar date'));
        $this->assertSame('2024-01-01', $template->get('doi-broken-date'));
    }

    public function testLaterValidBrokenDoiDateCanStillBeRecorded(): void {
        $template = $this->make_citation('{{cite journal|title=Example article|doi=10.1234/example|doi-broken-date=2024-01-01}}');
        Template::$date_style = DateStyle::DATES_ISO;
        try {
            $this->assertTrue($template->add_if_new('doi-broken-date', '2026-12-15'));
            $this->assertSame('2026-12-15', $template->get('doi-broken-date'));
        } finally {
            Template::$date_style = DateStyle::DATES_WHATEVER;
        }
    }
}
