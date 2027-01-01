<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/testBaseClass.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class CrossrefBookChapterMetadataTest extends testBaseClass {
    private const string SPRINGER_DOI = '10.1007/978-1-4419-9917-7_706';
    private const string SPRINGER_BOOK_DOI = '10.1007/978-1-4419-9917-7';
    private const string SPRINGER_ISBN = '978-1-4419-9916-0';
    private const string SPRINGER_TITLE = 'Biographical Encyclopedia of Astronomers';
    private const string SPRINGER_CHAPTER = 'Jacchia, Luigi Giuseppe';
    private const string PISA_DOI = '10.12871/978883339843321';

    public function testSpringerChapterGetsVerifiedBookMetadata(): void {
        $template = $this->make_citation(self::springerCitation());
        $chapter = self::springerChapter();
        $requests = $this->expandChapter($template, $chapter, self::springerBook());

        $this->assertSame([self::SPRINGER_DOI, self::SPRINGER_BOOK_DOI], $requests);
        $this->assertSame('Springer', $template->get('publisher'));
        $this->assertSame('New York, NY', $template->get('location'));
        foreach (self::springerBook()['editor'] as $index => $editor) {
            $number = (string) ($index + 1);
            $this->assertSame($editor['given'], $template->get('editor-first' . $number));
            $this->assertSame($editor['family'], $template->get('editor-last' . $number));
        }
        $this->assertSame('Saladyga', $template->get('last1'));
        $this->assertSame('1101', $template->get('page'));
        $this->assertSame(self::SPRINGER_ISBN, $template->get('isbn'));
        $this->assertSame(self::SPRINGER_DOI, $template->get('doi'));

        $expanded = $template->parsed_text();
        $second = $this->make_citation($expanded);
        $this->assertSame([self::SPRINGER_DOI], $this->expandChapter($second, $chapter, self::springerBook()));
        $this->assertSame($expanded, $second->parsed_text());
    }

    public function testCompletePisaCitationGetsPublisherWithoutParentLookup(): void {
        $book = 'Proceedings of the SISFA 42nd Annual Conference. Perugia, 26-29 September 2022';
        $chapter = "Luigi G. Jacchia: From the starry skies of Loiano to the American moon race of the 60's";
        $template = $this->make_citation('{{cite book|doi=' . self::PISA_DOI . '|title=' . $book .
            '|chapter=' . $chapter . '|isbn=978-88-3339-879-2|date=2023|display-authors=1|last1=Buzzoni' .
            '|first1=Alberto|last2=Bönoli|first2=Fabrizio|page=156}}');
        $this->assertFalse($template->incomplete());
        $requests = $this->expandChapter($template, [
            'DOI' => self::PISA_DOI,
            'type' => 'book-chapter',
            'title' => [str_replace("'", '’', $chapter)],
            'container-title' => [$book],
            'publisher' => 'Pisa University Press',
            'ISBN' => ['9788833398792'],
            'relation' => new stdClass(),
        ]);

        $this->assertSame([self::PISA_DOI], $requests);
        $this->assertSame('Pisa University Press', $template->get('publisher'));
        $this->assertFalse($template->has_any_editor_parameter());
        $this->assertSame('', $template->get('location'));
        $this->assertSame($chapter, $template->get('chapter'));
        $this->assertSame('156', $template->get('page'));
    }

    #[DataProvider('rejectedParentRecords')]
    public function testBadParentDoesNotAddEditors(array $overrides): void {
        $template = $this->make_citation(self::springerCitation());
        $requests = $this->expandChapter($template, self::springerChapter(), array_replace(self::springerBook(), $overrides));
        $this->assertSame([self::SPRINGER_DOI, self::SPRINGER_BOOK_DOI], $requests);
        $this->assertSame('Springer', $template->get('publisher'));
        $this->assertFalse($template->has_any_editor_parameter());
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function rejectedParentRecords(): array {
        return [
            'wrong DOI' => [['DOI' => '10.1007/wrong']],
            'chapter posing as book' => [['type' => 'book-chapter']],
            'wrong book' => [['title' => ['Dictionary of Scientific Biography']]],
            'wrong edition' => [['ISBN' => ['9780262033848']]],
            'electronic ISBN only' => [['ISBN' => ['9781441999177']]],
            'malformed roster' => [['editor' => [['given' => 'Thomas', 'family' => 'Hockey'], ['given' => 'Incomplete']]]],
        ];
    }

    public function testPreservesEditorAndPublicationPlace(): void {
        $template = $this->make_citation(self::springerCitation('|editor-last1=Hockey|place=New York'));
        $requests = $this->expandChapter($template, self::springerChapter(), self::springerBook());
        $this->assertSame([self::SPRINGER_DOI], $requests);
        $this->assertSame('Hockey', $template->get('editor-last1'));
        $this->assertSame('', $template->get('editor-first1'));
        $this->assertSame('', $template->get('editor-last2'));
        $this->assertSame('New York', $template->get('place'));
        $this->assertSame('', $template->get('location'));
    }

    public function testConflictingCitationIsbnBlocksNewMetadata(): void {
        $template = $this->make_citation(str_replace(self::SPRINGER_ISBN, '9780262033848', self::springerCitation()));
        $requests = $this->expandChapter($template, self::springerChapter(), self::springerBook());
        $this->assertSame([self::SPRINGER_DOI], $requests);
        $this->assertTrue($template->blank(['publisher', 'location', 'editor-last1']));
    }

    public function testAmbiguousParentRelationDoesNotTriggerLookup(): void {
        $chapter = self::springerChapter();
        $chapter['relation']['is-part-of'][] = ['id-type' => 'doi', 'id' => '10.1007/other'];
        $template = $this->make_citation(self::springerCitation());
        $this->assertSame([self::SPRINGER_DOI], $this->expandChapter($template, $chapter, self::springerBook()));
        $this->assertFalse($template->has_any_editor_parameter());
    }

    public function testVerifiedRestChapterCanEnrichWhenOpenUrlIsUnavailable(): void {
        $template = $this->make_citation(self::springerCitation());
        $requests = $this->expandChapter($template, self::springerChapter(), self::springerBook(), false);
        $this->assertSame([self::SPRINGER_DOI, self::SPRINGER_BOOK_DOI], $requests);
        $this->assertSame('Springer', $template->get('publisher'));
        $this->assertSame('New York, NY', $template->get('location'));
        $this->assertSame('Hockey', $template->get('editor-last1'));
    }

    public function testRestOnlyChapterRequiresACitedIsbn(): void {
        $template = $this->make_citation(str_replace('|isbn=' . self::SPRINGER_ISBN, '', self::springerCitation()));
        $this->assertSame([], $this->expandChapter($template, self::springerChapter(), self::springerBook(), false));
        $this->assertTrue($template->blank(['publisher', 'location', 'editor-last1']));
    }

    public function testExistingMatchingPublisherGetsLocation(): void {
        $template = $this->make_citation(self::springerCitation('|publisher=Springer|editor=Existing Editor'));
        $this->expandChapter($template, self::springerChapter());
        $this->assertSame('Springer', $template->get('publisher'));
        $this->assertSame('New York, NY', $template->get('location'));
        $this->assertSame('Existing Editor', $template->get('editor'));
    }

    public function testExistingDifferentPublisherKeepsItsImprint(): void {
        $template = $this->make_citation(self::springerCitation('|publisher=Different Press|editor=Existing Editor'));
        $this->expandChapter($template, self::springerChapter());
        $this->assertSame('Different Press', $template->get('publisher'));
        $this->assertSame('', $template->get('location'));
    }

    public function testPublisherFromAnotherSourceDoesNotGetConflictingLocation(): void {
        $template = $this->make_citation(self::springerCitation());
        $this->assertTrue($template->add_if_new('publisher', 'Different Press'));
        $this->expandChapter($template, self::springerChapter(), self::springerBook());
        $this->assertSame('Different Press', $template->get('publisher'));
        $this->assertSame('', $template->get('location'));
    }

    public function testPublisherImportKeepsDistinctVia(): void {
        $template = $this->make_citation(self::springerCitation('|via=Independent Archive'));
        $this->expandChapter($template, self::springerChapter(), self::springerBook());
        $template->tidy_parameter('via');
        $this->assertSame('Springer', $template->get('publisher'));
        $this->assertSame('Independent Archive', $template->get('via'));
    }

    public function testConflictingOpenUrlBookTitleBlocksNewMetadata(): void {
        $template = $this->make_citation(self::springerCitation());
        $requests = $this->expandChapter($template, self::springerChapter(), self::springerBook(),
            openurl_book_title: 'Earlier Edition of the Encyclopedia');
        $this->assertSame([self::SPRINGER_DOI], $requests);
        $this->assertTrue($template->blank(['publisher', 'location', 'editor-last1']));
    }

    public function testNegotiatedMetadataCannotExtendVerifiedParentRoster(): void {
        // The Springer-specific fallback already skips content negotiation. Exercise
        // the same REST relation through a DOI that can use both metadata sources.
        $doi = '10.5555/chapter';
        $template = $this->make_citation(str_replace(self::SPRINGER_DOI, $doi, self::springerCitation()));
        $chapter = array_replace(self::springerChapter(), ['DOI' => $doi]);
        $negotiated_editors = [...self::springerBook()['editor'], ['given' => 'Unrelated', 'family' => 'Person']];
        $this->expandChapter($template, $chapter, self::springerBook(), false,
            negotiated: ['DOI' => $doi, 'type' => 'book-chapter', 'editor' => $negotiated_editors]);

        $this->assertSame('Green', $template->get('editor-last8'));
        $this->assertSame('', $template->get('editor-last9'));
        $this->assertSame('', $template->get('editor-first9'));
    }

    private static function springerCitation(string $extra = ''): string {
        return '{{cite book|title=' . self::SPRINGER_TITLE . '|chapter=' . self::SPRINGER_CHAPTER .
            '|last1=Saladyga|first1=Michael|page=1101|date=2014|isbn=' . self::SPRINGER_ISBN .
            '|doi=' . self::SPRINGER_DOI . $extra . '}}';
    }

    /** @return array{DOI: string, type: string, title: list<string>, container-title: list<string>, publisher: string, publisher-location: string, ISBN: list<string>, relation: array<string, list<array<string, string>>>} */
    private static function springerChapter(): array {
        return [
            'DOI' => self::SPRINGER_DOI,
            'type' => 'book-chapter',
            'title' => [self::SPRINGER_CHAPTER],
            'container-title' => [self::SPRINGER_TITLE],
            'publisher' => 'Springer New York',
            'publisher-location' => 'New York, NY',
            'ISBN' => ['9781441999160', '9781441999177'],
            'relation' => ['is-part-of' => [['id-type' => 'doi', 'id' => 'https://doi.org/' . self::SPRINGER_BOOK_DOI]]],
        ];
    }

    /** @return array{DOI: string, type: string, title: list<string>, ISBN: list<string>, editor: list<array{given: string, family: string}>} */
    private static function springerBook(): array {
        return [
            'DOI' => self::SPRINGER_BOOK_DOI,
            'type' => 'reference-book',
            'title' => [self::SPRINGER_TITLE],
            'ISBN' => ['9781441999160', '9781441999177'],
            'editor' => [
                ['given' => 'Thomas', 'family' => 'Hockey'],
                ['given' => 'Virginia', 'family' => 'Trimble'],
                ['given' => 'Thomas R.', 'family' => 'Williams'],
                ['given' => 'Katherine', 'family' => 'Bracher'],
                ['given' => 'Richard A.', 'family' => 'Jarrell'],
                ['given' => 'Jordan D.', 'family' => 'Marché'],
                ['given' => 'JoAnn', 'family' => 'Palmeri'],
                ['given' => 'Daniel W. E.', 'family' => 'Green'],
            ],
        ];
    }

    /**
     * @param Template $template
     * @param array<string, mixed> $chapter
     * @param array<string, mixed> $book
     * @param bool $openurl_available
     * @param string|null $openurl_book_title
     * @param array<string, mixed> $negotiated
     * @return list<string>
     */
    private function expandChapter(Template $template, array $chapter, array $book = [], bool $openurl_available = true,
        ?string $openurl_book_title = null, array $negotiated = []): array {
        $doi = $template->get('doi');
        $openurl = new SimpleXMLElement('<query/>');
        $openurl->addChild('doi', $doi);
        $openurl->addChild('article_title', $template->get('chapter'));
        $openurl->addChild('volume_title', $openurl_book_title ?? $template->get('title'));
        $requests = [];
        $this->with_function_stubs([
            'doi_works' => true,
            'doi_active' => true,
            // The stubbed body must have matching transport metadata, not a prior live transfer.
            'bot_curl_last_transfer' => ['ok' => true, 'errno' => 0, 'error' => '', 'http_code' => 200],
            'bot_curl_size_limit_log_context' => new WeakMap(),
            'query_crossref' => $openurl_available ? $openurl : null,
            'expand_doi_with_dx' => static function (Template $target, string $requested) use ($negotiated): void {
                if ($negotiated !== []) {
                    process_doi_json($target, $requested, $negotiated);
                }
            },
            'bot_curl_exec' => static function (CurlHandle $handle) use ($doi, $chapter, $book, &$requests): string {
                $path = parse_url((string) curl_getinfo($handle, CURLINFO_EFFECTIVE_URL), PHP_URL_PATH);
                if (!is_string($path) || !str_starts_with($path, '/v1/works/')) {
                    throw new RuntimeException('Unexpected Crossref request');
                }
                $requested = rawurldecode(mb_substr($path, mb_strlen('/v1/works/')));
                $requests[] = $requested;
                return json_encode([
                    'status' => 'ok',
                    'message' => $requested === $doi ? $chapter : $book,
                ], JSON_THROW_ON_ERROR);
            },
        ], static function () use ($template): void {
            $page = new Page();
            $templates = [$template];
            $page->expand_templates_from_identifier('doi', $templates);
        });
        return $requests;
    }
}
