<?php

declare(strict_types=1);

/** Recognize the publisher's full LNCS and subseries titles without fuzzy matching. */
function springer_lecture_notes_series(string $value): string {
    $value = mb_strtolower(mb_trim($value));
    return match ($value) {
        'lecture notes in computer science',
        'lecture notes in computer science (including subseries lecture notes in artificial intelligence and lecture notes in bioinformatics)',
        'lecture notes in computer science including subseries lecture notes in artificial intelligence and lecture notes in bioinformatics' => 'Lecture Notes in Computer Science',
        'lecture notes in artificial intelligence' => 'Lecture Notes in Artificial Intelligence',
        'lecture notes in bioinformatics' => 'Lecture Notes in Bioinformatics',
        default => '',
    };
}

/** Recognized Springer candidates must never fall back to unchecked series import. */
function springer_lecture_notes_candidate(string $doi, SimpleXMLElement $openurl): bool {
    if (preg_match('~\A10\.1007/978-[0-9-]+_[0-9]+\z~i', $doi) !== 1) {
        return false;
    }
    foreach ($openurl->series_title as $title) {
        if (springer_lecture_notes_series((string) $title) !== '') {
            return true;
        }
    }
    return false;
}

/** Verify the deposited identity and all citation evidence; optionally allow missing chapter/book fields before import. */
function verified_springer_lecture_notes_series(Template $template, string $doi, SimpleXMLElement $openurl, object $rest, bool $allow_incomplete = false): string {
    $record_doi = $rest->DOI ?? null;
    if (preg_match('~\A10\.1007/978-[0-9-]+_[0-9]+\z~i', $doi) !== 1 || !in_array($template->wikiname(), ['cite book', 'citation', 'cite web'], true) ||
        !str_i_same($template->get_without_comments_and_placeholders('doi'), $doi) ||
        !in_array($rest->type ?? null, ['book-chapter', 'proceedings-article'], true) ||
        !is_string($record_doi) || !str_i_same($record_doi, $doi) || count($openurl->doi) !== 1 ||
        !str_i_same((string) $openurl->doi, $doi) || count($openurl->series_title) !== 1 ||
        count($openurl->article_title) !== 1 || count($openurl->volume_title) !== 1 ||
        count($openurl->journal_title) > 0 || !$template->blank_other_than_comments('CITATION_BOT_PLACEHOLDER_series') ||
        !$template->blank_other_than_comments([...ISSUE_ALIASES, 'article-number', ...array_diff(CHAPTER_ALIASES_AND_SCRIPT, ['chapter'])]) ||
        !springer_citation_dates_valid($template) ||
        !$template->blank_other_than_comments(WORK_ALIASES) ||
        (property_exists($rest, 'subtitle') && $rest->subtitle !== []) ||
        (property_exists($rest, 'issue') || property_exists($rest, 'article-number'))) {
        return '';
    }
    $series = springer_lecture_notes_series((string) $openurl->series_title);
    $existing = $template->get_without_comments_and_placeholders('series');
    if (($existing !== '' && springer_lecture_notes_series($existing) !== $series) ||
        ($existing === '' && !$template->blank('series'))) {
        return '';
    }
    foreach ([$rest->publisher ?? '', $template->get_without_comments_and_placeholders('publisher')] as $publisher) {
        if (!is_string($publisher) || ($publisher !== '' && preg_match('~\ASpringer(?:-Verlag| Nature| International Publishing| Berlin Heidelberg| Singapore| Science\+Business Media)?\z~i', $publisher) !== 1)) {
            return '';
        }
    }
    if (property_exists($rest, 'publisher') && !is_string($rest->publisher)) {
        return '';
    }
    $papers = $rest->title ?? null;
    $volume = springer_lecture_notes_container_title($rest->{'container-title'} ?? null, $series, (string) $openurl->volume_title);
    if ($series === '' || !is_array($papers) || count($papers) !== 1 || !is_string($papers[0] ?? null) ||
        $volume === '' || !crossref_proceedings_title_valid($papers[0]) ||
        str_equivalent($papers[0], $volume) ||
        !crossref_proceedings_titles_match($papers[0], (string) $openurl->article_title) ||
        !springer_lecture_notes_citation_titles_agree($template, $papers[0], $volume, $allow_incomplete) ||
        !crossref_proceedings_years_agree($template, $openurl, $rest) ||
        !crossref_proceedings_pages_agree($template, $openurl, $rest)) {
        return '';
    }
    $xml_volume = mb_trim((string) $openurl->volume);
    $rest_volume = $rest->volume ?? '';
    $cited_volume = $template->get_without_comments_and_placeholders('volume');
    if (count($openurl->volume) > 1 || !is_string($rest_volume) ||
        ($xml_volume !== '' && preg_match('~\A[1-9][0-9]*\z~', $xml_volume) !== 1) ||
        ($rest_volume !== '' && $rest_volume !== $xml_volume) ||
        ($cited_volume !== '' && $cited_volume !== $xml_volume)) {
        return '';
    }
    if (!springer_lecture_notes_isbn_agrees($template, $doi, $openurl, $rest)) {
        return '';
    }
    return $series;
}

/** REST can supply a series and a book title; require exactly one matching book and at most one matching series. */
function springer_lecture_notes_container_title(mixed $containers, string $series, string $book): string {
    if ($series === '' || !crossref_proceedings_title_valid($book) || !is_array($containers) ||
        !array_is_list($containers) || count($containers) < 1 || count($containers) > 2) {
        return '';
    }
    $matched_book = false;
    $matched_series = false;
    foreach ($containers as $container) {
        if (!is_string($container) || !crossref_proceedings_title_valid($container)) {
            return '';
        }
        if (!$matched_book && crossref_proceedings_titles_match($container, $book)) {
            $matched_book = true;
        } elseif (!$matched_series && springer_lecture_notes_series($container) === $series) {
            $matched_series = true;
        } else {
            return '';
        }
    }
    return $matched_book ? $book : '';
}

/** Validate original partial titles, or require the final chapter and book title to match exactly. */
function springer_lecture_notes_citation_titles_agree(Template $template, string $paper, string $book, bool $allow_incomplete): bool {
    $chapter = $template->get_without_comments_and_placeholders('chapter');
    $title = $template->get_without_comments_and_placeholders('title');
    if (!$allow_incomplete) {
        return crossref_proceedings_titles_match($chapter, $paper) && crossref_proceedings_titles_match($title, $book);
    }
    if (($chapter === '' && !$template->blank_other_than_comments('chapter')) ||
        ($title === '' && !$template->blank_other_than_comments('title')) ||
        ($chapter !== '' && !crossref_proceedings_titles_match($chapter, $paper))) {
        return false;
    }
    // A lone paper title can be moved to chapter by the existing importer. A supplied chapter
    // fixes the role of title, which must then match the book or be genuinely absent.
    return $title === '' || crossref_proceedings_titles_match($title, $book) ||
        ($chapter === '' && crossref_proceedings_titles_match($title, $paper));
}

function enrich_springer_lecture_notes(Template $template, string $doi, SimpleXMLElement $openurl, object $rest): bool {
    $series = verified_springer_lecture_notes_series($template, $doi, $openurl, $rest);
    if ($series === '') {
        return false;
    }
    $repair = springer_lecture_notes_checksum_repair($template, $doi, $openurl, $rest);
    $repaired = $repair !== '' && $template->add('isbn', $repair);
    $added = $template->blank('series') && $template->add_if_new('series', $series, 'crossref');
    return $repaired || $added;
}

/** Check ISBN identities without treating print and electronic ISBNs as interchangeable. */
function springer_lecture_notes_isbn_agrees(Template $template, string $doi, SimpleXMLElement $openurl, object $rest): bool {
    if (preg_match('~\A10\.1007/(978-[0-9-]+)_[0-9]+\z~i', $doi, $matches) !== 1 ||
        !crossref_proceedings_isbn_allowed($matches[1]) || count($openurl->isbn) > 1 ||
        !$template->blank_other_than_comments(array_diff(ISBN_ALIASES, ['isbn']))) {
        return false;
    }
    $doi_key = crossref_proceedings_isbn_key($matches[1]);
    $xml_isbn = mb_trim((string) $openurl->isbn);
    $xml_key = crossref_proceedings_isbn_key($xml_isbn);
    if (count($openurl->isbn) === 1 && !crossref_proceedings_isbn_allowed($xml_isbn)) {
        return false;
    }
    $rest_isbns = $rest->ISBN ?? [];
    if (!is_array($rest_isbns) || !array_is_list($rest_isbns) || (property_exists($rest, 'ISBN') && $rest->ISBN === null)) {
        return false;
    }
    $rest_keys = [];
    foreach ($rest_isbns as $isbn) {
        if (!is_string($isbn) || !crossref_proceedings_isbn_allowed($isbn)) {
            return false;
        }
        $rest_keys[] = crossref_proceedings_isbn_key($isbn);
    }
    if (($rest_keys !== [] && !in_array($doi_key, $rest_keys, true)) ||
        ($xml_key !== '' && $xml_key !== $doi_key && !in_array($xml_key, $rest_keys, true))) {
        return false;
    }
    $cited_isbn = $template->get_without_comments_and_placeholders('isbn');
    if ($cited_isbn === '') {
        return $template->blank_other_than_comments('isbn');
    }
    return (crossref_proceedings_isbn_allowed($cited_isbn) &&
        in_array(crossref_proceedings_isbn_key($cited_isbn), [$doi_key, $xml_key, ...$rest_keys], true)) ||
        springer_lecture_notes_checksum_repair($template, $doi, $openurl, $rest) !== '';
}

/** Repair only a checksum typo, never replace a valid ISBN or choose a different edition. */
function springer_lecture_notes_checksum_repair(Template $template, string $doi, SimpleXMLElement $openurl, object $rest): string {
    if (preg_match('~\A10\.1007/(978-[0-9-]+)_[0-9]+\z~i', $doi, $matches) !== 1) {
        return '';
    }
    $raw = $template->get3('isbn');
    if ($raw === '' || $raw !== $template->get('isbn') || str_contains($raw, 'CITATION_BOT_PLACEHOLDER') ||
        str_contains($raw, '<!--') || isbn_valid($raw) ||
        !crossref_proceedings_isbn_allowed($matches[1]) || count($openurl->isbn) !== 1) {
        return '';
    }
    $cited_digits = safe_preg_replace('~[ -]+~', '', $raw);
    $correct_digits = str_replace('-', '', $matches[1]);
    $isbns = $rest->ISBN ?? null;
    if (preg_match('~\A978[0-9]{10}\z~', $cited_digits) !== 1 ||
        mb_substr($cited_digits, 0, 12) !== mb_substr($correct_digits, 0, 12) ||
        !is_array($isbns) || !array_is_list($isbns) || count($isbns) !== 1 || !is_string($isbns[0] ?? null) ||
        !crossref_proceedings_isbn_allowed($isbns[0]) || !crossref_proceedings_isbn_allowed((string) $openurl->isbn) ||
        crossref_proceedings_isbn_key($isbns[0]) !== crossref_proceedings_isbn_key($matches[1]) ||
        crossref_proceedings_isbn_key((string) $openurl->isbn) !== crossref_proceedings_isbn_key($matches[1])) {
        return '';
    }
    return $matches[1];
}

/** Reject malformed numeric calendar dates without reinterpreting textual citation dates. */
function springer_calendar_date_valid(string $value): bool {
    if (preg_match('~\A([1-9][0-9]{3})[-/]~', $value) !== 1) {
        return true;
    }
    if (preg_match('~\A([1-9][0-9]{3})[-/]([0-9]{1,2})(?:[-/]([0-9]{1,2}))?\z~', $value, $parts) !== 1) {
        return false;
    }
    return checkdate((int) $parts[2], (int) ($parts[3] ?? '1'), (int) $parts[1]);
}

/** Do not enrich a citation that already contains an impossible numeric date. */
function springer_citation_dates_valid(Template $template): bool {
    foreach (['date', 'year', 'publication-date', 'CITATION_BOT_PLACEHOLDER_date', 'CITATION_BOT_PLACEHOLDER_year'] as $field) {
        if (!springer_calendar_date_valid($template->get_without_comments_and_placeholders($field))) {
            return false;
        }
    }
    return true;
}
