<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/testBaseClass.php';

final class reportedMetadataRegressionTest extends testBaseClass {
    public function testGermanIssueLabelCannotReplacePages(): void {
        $template = $this->make_citation('{{cite journal|title=Test|doi=10.11588/ejvs.1999.1.828|pages=1–67}}');
        $before = $template->parsed_text();
        foreach (['page', 'pages'] as $field) {
            $this->assertFalse($template->add_if_new($field, 'Bd. 5 Nr. 1 (1999): Electronic Journal of Vedic Studies'));
            $this->assertSame('1–67', $template->get('pages'));
            $this->assertSame($before, $template->parsed_text());
        }
    }

    public function testGermanIssueLabelsAreNotNewPages(): void {
        foreach ([
            'Bd. 5 Nr. 1 (1999): Electronic Journal of Vedic Studies',
            'Band 5, Heft 1 (1999)', 'BD. 5; NR. 1', 'Nr. 1 (1999)', 'No 1 (April 2026)',
        ] as $value) {
            foreach (['page', 'pages'] as $field) {
                $template = $this->make_citation('{{cite journal|title=Test}}');
                $this->assertFalse($template->add_if_new($field, $value));
                $this->assertTrue($template->blank(PAGE_ALIASES));
            }
        }
    }

    public function testNegotiatedDoiIssueLabelCannotReplaceExistingPages(): void {
        $doi = '10.11588/ejvs.1999.1.828';
        foreach ([
            'Bd. 5 Nr. 1 (1999): Electronic Journal of Vedic Studies',
            'Bd. 5 Nr. 1a (1999): Electronic Journal of Vedic Studies',
            'Bd. 5 (1999), Nr. 1: Electronic Journal of Vedic Studies',
            'Bd. 5 / Nr. 1 (1999): Electronic Journal of Vedic Studies',
            'Band 5 (1999): Electronic Journal of Vedic Studies',
            'pp. Bd. 5 Nr. 1 (1999): Journal',
            'p. Bd.&amp;nbsp;5 Nr. 1 (1999)',
            'Bd. 5 – Nr. 1 (1999)',
            'Band 5/1999',
            'Bd. 5 Nr. S1 (1999)',
            '<b>Bd. 5 Nr. 1</b> (1999)',
        ] as $bad) {
            foreach (['page', 'pages'] as $metadata_field) {
                // No year: the preprint-range rule can replace 1–67 when the importer tries page.
                $template = $this->make_citation('{{cite journal|title=Test|doi=' . $doi . '|pages=1–67}}');
                process_doi_json($template, $doi, [
                    'DOI' => $doi, 'type' => 'article-journal', $metadata_field => $bad, 'volume' => '5',
                ]);
                $this->assertSame('1–67', $template->get('pages'), $bad);
                $this->assertTrue($template->blank('page'));
                $this->assertSame('5', $template->get('volume')); // The importer actually ran.
            }
        }
    }

    public function testNegotiatedDoiRejectsIssueLabelButAcceptsRealPages(): void {
        $doi = '10.11588/ejvs.1999.1.828';
        $bad = 'Bd. 5 Nr. 1 (1999): Electronic Journal of Vedic Studies';
        foreach (['page', 'pages'] as $metadata_field) {
            $template = $this->make_citation('{{cite journal|title=Test|doi=' . $doi . '}}');
            $record = ['DOI' => $doi, 'type' => 'article-journal', 'volume' => '5'];
            process_doi_json($template, $doi, $record + [$metadata_field => $bad]);
            $this->assertTrue($template->blank(PAGE_ALIASES));
            $this->assertSame('5', $template->get('volume'));
            process_doi_json($template, $doi, $record + [$metadata_field => '10–25']);
            $this->assertSame('10–25', $template->get('pages'));
            $this->assertTrue($template->blank('page'));
        }
    }

    public function testCitoidPageImportRejectsIssueLabelAndAcceptsValidRange(): void {
        $url = 'https://example.org/article';
        $title = 'A study of ancient scripts';
        $record = ['title' => $title, 'itemType' => 'journalArticle', 'url' => $url, 'volume' => '5'];
        foreach (['', '|pages=1–67'] as $existing) {
            $template = $this->make_citation('{{cite journal|title=' . $title . '|url=' . $url . $existing . '}}');
            foreach ([
                'Bd. 5 Nr. 1 (1999): Electronic Journal of Vedic Studies',
                'Bd. 5 (1999), Nr. 1a: Electronic Journal of Vedic Studies',
            ] as $bad) {
                $response = json_encode([$record + ['pages' => $bad]], JSON_THROW_ON_ERROR);
                Zotero::process_zotero_response($response, $template, $url, 0,
                    allow_non_profoundly_incomplete: true, skip_doi_expansion: true);
                $this->assertSame('5', $template->get('volume')); // The full importer ran.
                $this->assertSame($existing === '' ? '' : '1–67', $template->get('pages'), $bad);
                $this->assertTrue($template->blank(['page', 'p', 'pp']));
            }
            if ($existing === '') {
                $response = json_encode([$record + ['pages' => '10–25']], JSON_THROW_ON_ERROR);
                Zotero::process_zotero_response($response, $template, $url, 0,
                    allow_non_profoundly_incomplete: true, skip_doi_expansion: true);
                $this->assertSame('10–25', $template->get('pages'));
            }
        }
    }

    public function testValidPageLocatorsStillAccepted(): void {
        foreach (['1–67', 'S12–S19', 'iv–xii'] as $value) {
            $template = $this->make_citation('{{cite journal|title=Test}}');
            $this->assertTrue($template->add_if_new('pages', $value));
            $this->assertSame($value, $template->get('pages'));
        }
        $template = $this->make_citation('{{cite journal|title=Test}}');
        $this->assertTrue($template->add_if_new('pages', '123-123'));
        $this->assertSame('123', $template->get('page'));
    }

    public function testBibliographicDescriptionsAreNotPageLocators(): void {
        foreach (['2019. 402 p. ISBN: 978-989', '2019. 402 p.', 'pp. ISBN&amp;nbsp;978-989'] as $value) {
            $template = $this->make_citation('{{cite journal|title=Test|pages=1–26}}');
            $this->assertFalse($template->add_if_new('page', $value));
            $this->assertSame('1–26', $template->get('pages'));
            $this->assertTrue($template->blank('page'));
        }
        $template = $this->make_citation('{{cite journal|title=Test|pages=1–26}}');
        $this->assertTrue($template->add_if_new('pages', '1117–1142'));
        $this->assertSame('1117–1142', $template->get('pages'));
    }

    public function testNegotiatedBookDoiDoesNotSupplyChapterPages(): void {
        $doi = '10.34619/gdut-mspy';
        $record = ['DOI' => $doi, 'type' => 'book', 'title' => 'Collected essays', 'publisher' => 'IEM'];
        foreach (['', '|pages=402'] as $existing) {
            $template = $this->make_citation('{{cite book|title=Collected essays|chapter=An essay|doi=' . $doi .
                '|isbn=978-989-99567-3-5' . $existing . '}}');
            foreach (['2019. 402 p. ISBN: 978-989', '402'] as $value) {
                process_doi_json($template, $doi, $record + ['page' => $value]);
                $this->assertSame($existing === '' ? '' : '402', $template->get('pages'));
                $this->assertTrue($template->blank('page'));
                $this->assertSame('978-989-99567-3-5', $template->get('isbn'));
                $this->assertSame('IEM', $template->get('publisher'));
            }
        }

        $chapter = $this->make_citation('{{cite book|title=Collected essays|chapter=An essay|doi=' . $doi . '}}');
        process_doi_json($chapter, $doi, [
            'DOI' => $doi, 'type' => 'chapter', 'title' => 'An essay', 'container-title' => 'Collected essays', 'page' => '301–311',
        ]);
        $this->assertSame('301–311', $chapter->get('pages'));
    }

    public function testCitoidBookExtentCannotSupplyChapterPages(): void {
        $url = 'https://example.org/collection';
        $template = $this->make_citation('{{cite book|title=Collected essays|chapter=An essay|url=' . $url . '}}');
        $response = json_encode([[
            'itemType' => 'book', 'title' => 'Collected essays', 'publisher' => 'Example Press',
            'url' => $url, 'pages' => '402',
        ]], JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($response, $template, $url, 0,
            allow_non_profoundly_incomplete: true, skip_doi_expansion: true);
        $this->assertSame('Example Press', $template->get('publisher'));
        $this->assertTrue($template->blank(PAGE_ALIASES));
    }

    public function testPagePrefixCleanupPreservesLocators(): void {
        foreach (['pp. 10–25' => '10–25', 'P10:1–P10:42' => 'P10:1–P10:42'] as $raw => $expected) {
            $template = $this->make_citation('{{cite journal|title=Test}}');
            $this->assertTrue($template->add_if_new('pages', $raw));
            $this->assertSame($expected, $template->get('pages'));
        }
    }

    public function testNapReaderResponsePreservesBareReference(): void {
        $url = 'https://www.nap.edu/read/10277/chapter/6#90';
        foreach ([['title' => 'Read'], ['title' => 'A chapter', 'bookTitle' => 'Read']] as $titles) {
            $template = $this->make_citation('{{cite web|url=' . $url .
                '|citation_bot_placeholder_bare_url=' . base64_encode($url) . '}}');
            $response = json_encode([$titles + [
                'itemType' => 'book', 'url' => $url, 'publisher' => 'National Academies Press',
            ]], JSON_THROW_ON_ERROR);
            Zotero::process_zotero_response($response, $template, $url, 0, skip_doi_expansion: true);
            $this->assertSame('cite web', $template->wikiname());
            $this->assertSame($url, $template->get('url'));
            $this->assertTrue($template->blank(['title', 'chapter', 'publisher']));
            $this->assertSame($url, $template->parsed_text());
        }
    }

    public function testFullCitoidBookResponseStillExpandsBareReference(): void {
        foreach ([
            ['https://www.nap.edu/read/10277/chapter/6#90', 'The Missouri River Ecosystem: Exploring the Prospects for Recovery'],
            ['https://www.nationalacademies.org/read/10277/chapter/6#90', 'The Missouri River Ecosystem: Exploring the Prospects for Recovery'],
            ['https://www.nap.edu:443/read/10277/chapter/6#90', 'The Missouri River Ecosystem: Exploring the Prospects for Recovery'],
            ['https://example.org/read/10277', 'Read'],
        ] as [$url, $title]) {
            $template = $this->make_citation('{{cite web|url=' . $url .
                '|citation_bot_placeholder_bare_url=' . base64_encode($url) . '}}');
            $response = json_encode([['title' => $title, 'itemType' => 'book', 'url' => $url,
                'publisher' => 'National Academies Press']], JSON_THROW_ON_ERROR);
            Zotero::process_zotero_response($response, $template, $url, 0, skip_doi_expansion: true);
            $this->assertSame($title, $template->get('title'));
            $this->assertSame($url, $template->get('url'));
            $this->assertFalse($template->blank('publisher'));
            $expanded = $template->parsed_text();
            $this->assertStringContainsString('{{cite ', $expanded);
            $this->assertStringNotContainsString('citation_bot_placeholder_bare_url', $expanded);
        }
    }

    public function testNapReaderPlaceholderRejectedByTemplate(): void {
        foreach ([
            'https://www.nap.edu/read/10277/chapter/6#90',
            'https://nap.edu/read/10277',
            'https://nap.nationalacademies.org/read/10277/chapter/6?x=1#90',
            'https://www.nationalacademies.org/read/10277/chapter/6#90',
        ] as $url) {
            $template = $this->make_citation('{{cite book|url=' . $url . '}}');
            $this->assertFalse($template->add_if_new('title', ' read ', verified_title: true));
            $this->assertTrue($template->blank('title'));
            $this->assertTrue($template->add_if_new('title', 'The Missouri River Ecosystem: Exploring the Prospects for Recovery'));
            $this->assertSame($url, $template->get('url'));
        }
    }

    public function testReadIsNotGloballyBlacklisted(): void {
        foreach ([
            'https://example.org/read/10277/chapter/6',
            'https://nap.edu.example.org/read/10277',
            'https://nap.edu/catalog/10277',
        ] as $url) {
            $this->assertFalse(is_nap_reader_placeholder_title('Read', $url));
            $template = $this->make_citation('{{cite book|url=' . $url . '}}');
            $this->assertTrue($template->add_if_new('title', 'Read'));
            $this->assertSame('Read', $template->get('title'));
        }
    }

    public function testVerifiedNapTitleStillAcceptedFromCitoid(): void {
        $url = 'https://www.nap.edu/read/10277/chapter/6#90';
        $title = 'The Missouri River Ecosystem: Exploring the Prospects for Recovery';
        $template = $this->make_citation('{{cite book|url=' . $url . '}}');
        $response = json_encode([['title' => $title, 'itemType' => 'book', 'url' => $url]], JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($response, $template, $url, 0, skip_doi_expansion: true, title_only: true);
        $this->assertSame($title, $template->get('title'));
        $this->assertSame($url, $template->get('url'));
    }

    public function testMalformedPagesPreserveExistingAliases(): void {
        foreach (['page=25', 'pages=1–67', 'p=25', 'pp=1–67', 'at=See figure 2', 'article-number=e12345'] as $locator) {
            foreach (['page', 'pages'] as $field) {
                $template = $this->make_citation('{{cite journal|title=Test|year=1999|' . $locator . '}}');
                $before = $template->parsed_text();
                $this->assertFalse($template->add_if_new($field, 'Bd. 5 Nr. 1 (1999): Journal'));
                $this->assertSame($before, $template->parsed_text());
            }
        }
    }

    public function testIssueLabelVariantsAndWhitespace(): void {
        foreach ([
            'Bd.5 Nr.1', 'Band 5 Nummer 1', 'Band 5, Heft 1', 'Bd. 5 Nr.: 1',
            'Nr 1 (1999)', 'Nr. #1', 'Nummer 1', 'Heft 1',
            "  Bd.\u{00A0}5\u{202F}Nr.\u{2009}1  ", "Bd.\t5\nNr. 1",
            'pp. Bd. 5 Nr. 1 (1999)', 'Bd.&amp;nbsp;5 Nr. 1', 'pp. No 1 (April 2026)',
            'Issue 3', 'Volume 5, No. 1', 'Bd.&nbsp;5 Nr.&nbsp;1', '&#66;d. 5 Nr. 1',
        ] as $value) {
            foreach (['page', 'pages'] as $field) {
                $template = $this->make_citation('{{cite journal|title=Test}}');
                $this->assertFalse($template->add_if_new($field, $value), $value);
                $this->assertTrue($template->blank(PAGE_ALIASES));
            }
        }
    }

    public function testPrefixedLocatorsNotConfusedWithIssueLabels(): void {
        foreach (['NR12', 'BD12', 'S12', 'A15', 'e12345'] as $value) {
            $template = $this->make_citation('{{cite journal|title=Test}}');
            $this->assertTrue($template->add_if_new('page', $value), $value);
            $this->assertSame($value, $template->get('page'));
        }
    }

    public function testRejectedPagesDoNotPreventLaterValidPages(): void {
        $template = $this->make_citation('{{cite journal|title=Test}}');
        $this->assertFalse($template->add_if_new('pages', 'Bd. 5 Nr. 1'));
        $this->assertTrue($template->add_if_new('pages', '10–25'));
        $this->assertSame('10–25', $template->get('pages'));
        $this->assertFalse($template->add_if_new('page', 'Bd. 5 Nr. 1'));
        $this->assertSame('10–25', $template->get('pages'));
    }

    public function testNapPlaceholderPredicateBoundaries(): void {
        foreach ([
            'http://nap.edu/read/10277/', 'HTTPS://WWW.NAP.EDU/read/10277#90',
            'https://nap.nationalacademies.org/read/10277?x=1',
            'https://www.nap.nationalacademies.org/read/10277/chapter/6#90',
            'https://www.nationalacademies.org/read/10277/chapter/6#90',
            'https://nationalacademies.org/read/10277',
            'http://nap.edu:80/read/10277/',
            'https://www.nap.edu:443/read/10277/chapter/6#90',
            'https://www.nap.edu./read/10277/chapter/6#90',
        ] as $url) {
            foreach (['Read', 'READ', ' read ', "\tRead\n", '&nbsp;Read&nbsp;', 'R&#101;ad', 'Read.', 'R&amp;#101;ad'] as $title) {
                $this->assertTrue(is_nap_reader_placeholder_title($title, $url), $url);
            }
            foreach (['Read more', 'Reading', 'Ready', 'A Read', 'Read: A Novel', ''] as $title) {
                $this->assertFalse(is_nap_reader_placeholder_title($title, $url), $title);
            }
        }
        foreach ([
            '', 'https://nap.edu.evil.test/read/10277', 'https://nap.edu@evil.test/read/10277',
            'https://evil.test/?url=https://nap.edu/read/10277', 'ftp://nap.edu/read/10277',
            'https://nap.edu/READ/10277', 'https://nap.edu/read/10277extra',
            'https://nap.edu/read/', 'https://nap.edu/catalog/10277',
            'https://nationalacademies.org.evil.test/read/10277',
            'https://www.nationalacademies.org/catalog/10277',
            'https://user@nap.edu/read/10277',
            'https://nap.edu:444/read/10277', 'http://nap.edu:443/read/10277',
        ] as $url) {
            $this->assertFalse(is_nap_reader_placeholder_title('Read', $url), $url);
        }
    }

    public function testNapChapterUrlTitleGuard(): void {
        foreach ([
            ['https://nap.nationalacademies.org/read/10277/chapter/6#90', 'Read'],
            ['https://nap.nationalacademies.org:443/read/10277/chapter/6<!-- reader link -->', 'R&amp;#101;ad'],
        ] as [$url, $title]) {
            $template = $this->make_citation('{{cite book|chapter-url=' . $url . '}}');
            $before = $template->parsed_text();
            $this->assertFalse($template->add_if_new('title', $title, verified_title: true));
            $this->assertSame($before, $template->parsed_text());
        }
    }

    public function testNapTitleOnlyResponseLeavesCitationUnchanged(): void {
        $url = 'https://nap.edu/read/10277/chapter/6#90';
        foreach (['Read', 'READ', ' read ', 'Read.', 'R&amp;#101;ad', 'Read (PDF)'] as $title) {
            $template = $this->make_citation('{{cite web|url=' . $url . '}}');
            $before = $template->parsed_text();
            $response = json_encode([['title' => $title, 'itemType' => 'book', 'url' => $url]], JSON_THROW_ON_ERROR);
            Zotero::process_zotero_response($response, $template, $url, 0, skip_doi_expansion: true, title_only: true);
            $this->assertSame($before, $template->parsed_text());
        }
    }

    public function testNapBadResponseDoesNotAlterEditorMetadata(): void {
        $url = 'https://nap.edu/read/10277/chapter/6#90';
        $template = $this->make_citation('{{cite book|title=Existing title|publisher=Existing publisher|page=90|url=' . $url . '}}');
        $before = $template->parsed_text();
        $response = json_encode([['title' => 'Read', 'itemType' => 'book', 'url' => $url,
            'publisher' => 'Wrong publisher', 'pages' => '1–500']], JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($response, $template, $url, 0,
            allow_non_profoundly_incomplete: true, skip_doi_expansion: true);
        $this->assertSame($before, $template->parsed_text());
    }

    public function testCanonicalNapResponseRejectsEncodedNavigationTitles(): void {
        $url = 'https://www.nationalacademies.org/read/10277/chapter/6#90';
        foreach ([
            'Read', '&nbsp;Read&nbsp;', 'R&#101;ad', 'R&amp;#101;ad', '<strong>Read</strong>',
            '<em>Read</em>', '<span>Read</span>', 'Read.', 'Read. (PDF)', "R\u{FFFC}ead",
        ] as $title) {
            $template = $this->make_citation('{{cite web|url=' . $url .
                '|citation_bot_placeholder_bare_url=' . base64_encode($url) . '}}');
            $response = json_encode([['title' => $title, 'itemType' => 'book', 'url' => $url,
                'publisher' => 'National Academies Press']], JSON_THROW_ON_ERROR);
            Zotero::process_zotero_response($response, $template, $url, 0, skip_doi_expansion: true);
            $this->assertSame('cite web', $template->wikiname());
            $this->assertTrue($template->blank(['title', 'chapter', 'publisher']));
            $this->assertSame($url, $template->parsed_text());
        }
    }

    public function testNapBookSectionRejectsNavigationLabelInEitherTitleField(): void {
        $url = 'https://www.nap.edu:443/read/10277/chapter/6#90';
        $book = 'The Missouri River Ecosystem: Exploring the Prospects for Recovery';
        $chapter = 'Values of the Missouri River System and Operations';
        foreach ([
            ['title' => 'Read', 'bookTitle' => $book],
            ['title' => 'Read (PDF)', 'bookTitle' => $book],
            ['title' => '[6] Read', 'bookTitle' => $book],
            ['title' => '[6] Read (PDF)', 'bookTitle' => $book],
            ['title' => '[6] Read&#124;', 'bookTitle' => $book],
            ['title' => 'Read - ProQuest (PDF)', 'bookTitle' => $book],
            ['title' => 'Read (PDF) - ProQuest', 'bookTitle' => $book],
            ['title' => $chapter, 'bookTitle' => "\u{200B}Read"],
            ['title' => $chapter, 'bookTitle' => 'Read (PDF)'],
            ['title' => $chapter, 'bookTitle' => 'R&amp;#101;ad'],
        ] as $titles) {
            $template = $this->make_citation('{{cite web|url=' . $url .
                '|citation_bot_placeholder_bare_url=' . base64_encode($url) . '}}');
            $response = json_encode([$titles + ['itemType' => 'bookSection', 'url' => $url,
                'publisher' => 'National Academies Press', 'pages' => '86–102']], JSON_THROW_ON_ERROR);
            Zotero::process_zotero_response($response, $template, $url, 0, skip_doi_expansion: true);
            $this->assertSame('cite web', $template->wikiname());
            $this->assertTrue($template->blank(['title', 'chapter', 'publisher', ...PAGE_ALIASES]));
            $this->assertSame($url, $template->parsed_text());
        }
    }

    public function testNapChapterImportChecksBothReaderUrlFields(): void {
        $reader = 'https://www.nap.edu/read/10277/chapter/6#90';
        foreach (['url', 'chapter-url', 'chapterurl'] as $field) {
            foreach (['Read', '[6] Read', '[6] Read (PDF)'] as $title) {
                $template = $this->make_citation('{{cite book|' . $field . '=' . $reader . '}}');
                $before = $template->parsed_text();
                $this->assertFalse($template->add_if_new('chapter', $title));
                $this->assertSame($before, $template->parsed_text());
            }
        }
        $template = $this->make_citation('{{cite book|url=https://example.org/read/10277}}');
        $this->assertTrue($template->add_if_new('chapter', '[6] Read'));
        $this->assertSame('Read', $template->get('chapter'));
    }

    public function testNapDoiChapterKeepsBookAndValidChapterTitles(): void {
        $doi = '10.17226/10277';
        $book = 'The Missouri River Ecosystem: Exploring the Prospects for Recovery';
        foreach (['Read' => '', '[6] Read' => '', '[6] Reading the River' => 'Reading the River'] as $title => $expected) {
            $template = $this->make_citation('{{cite book|url=https://www.nap.edu/read/10277/chapter/6#90}}');
            process_doi_json($template, $doi, [
                'DOI' => $doi, 'type' => 'book-chapter', 'container-title' => $book, 'title' => $title,
            ]);
            $this->assertSame($book, $template->get('title'));
            $this->assertSame($expected, $template->get('chapter'));
        }
    }

    public function testNapHiddenTitleCharactersDoNotCausePartialEdits(): void {
        $reader = 'https://www.nationalacademies.org/read/10277/chapter/6#90';
        foreach ([$reader, 'https://example.org/redirect-to-book'] as $url) {
            foreach (["\u{200B}Read", "Read\u{200B}", 'Read&#124;', '&#124;Read', 'Read - ProQuest (PDF)'] as $title) {
                $template = $this->make_citation('{{cite web|url=' . $url . '}}');
                $before = $template->parsed_text();
                $response = json_encode([['title' => $title, 'itemType' => 'book', 'url' => $reader,
                    'publisher' => 'National Academies Press', 'date' => '2002']], JSON_THROW_ON_ERROR);
                Zotero::process_zotero_response($response, $template, $url, 0, skip_doi_expansion: true);
                $this->assertSame($before, $template->parsed_text(), $title);
            }
        }
    }

    public function testRedirectedNapResponseDoesNotMutateCitation(): void {
        $url = 'https://example.org/redirect-to-book';
        $canonical = 'https://www.nationalacademies.org/read/10277/chapter/6#90';
        $template = $this->make_citation('{{cite web|url=' . $url . '}}');
        $before = $template->parsed_text();
        $response = json_encode([['title' => 'Read', 'itemType' => 'book', 'url' => $canonical,
            'publisher' => 'National Academies Press']], JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($response, $template, $url, 0,
            allow_non_profoundly_incomplete: true, skip_doi_expansion: true);
        $this->assertSame($before, $template->parsed_text());
    }

    public function testCanonicalNapTitleOnlyAcceptsRealTitle(): void {
        $url = 'https://www.nationalacademies.org/read/10277/chapter/6#90';
        $title = 'The Missouri River Ecosystem: Exploring the Prospects for Recovery';
        $template = $this->make_citation('{{cite book|url=' . $url . '}}');
        $this->assertFalse($template->add_if_new('title', 'R&#101;ad', verified_title: true));
        $response = json_encode([['title' => $title, 'itemType' => 'book', 'url' => $url]], JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($response, $template, $url, 0, skip_doi_expansion: true, title_only: true);
        $this->assertSame($title, $template->get('title'));
        $this->assertSame($url, $template->get('url'));
    }

    public function testReadTitleFromUnrelatedCitoidResponseStillAccepted(): void {
        $url = 'https://example.org/read/10277';
        $template = $this->make_citation('{{cite book|url=' . $url . '}}');
        $response = json_encode([['title' => 'Read', 'itemType' => 'book', 'url' => $url]], JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($response, $template, $url, 0, skip_doi_expansion: true, title_only: true);
        $this->assertSame('Read', $template->get('title'));
    }
}
