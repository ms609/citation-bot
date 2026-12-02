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
function springer_lecture_notes_candidate(string $doi, SimpleXMLElement $openurl, ?object $rest = null): bool {
    if (preg_match('~\A10\.1007/978-[0-9-]+_[0-9]+\z~i', $doi) !== 1) {
        return false;
    }
    foreach ($openurl->series_title as $title) {
        if (springer_lecture_notes_series((string) $title) !== '') {
            return true;
        }
    }
    $containers = $rest->{'container-title'} ?? null;
    if (is_array($containers)) {
        foreach ($containers as $title) {
            if (is_string($title) && springer_lecture_notes_series($title) !== '') {
                return true;
            }
        }
    }
    return false;
}

/** Require scalar DOI, chapter and book identity for both Springer import paths. */
function springer_openurl_identity_agrees(string $doi, SimpleXMLElement $openurl, bool $allow_inline_formatting = false): bool {
    if (isset($openurl->journal_title) || isset($openurl->issue)) {
        return false;
    }
    foreach ([$openurl->article_title, $openurl->volume_title] as $field) {
        if (!$field instanceof SimpleXMLElement || count($field) !== 1 || $field->xpath('./*') !== []) {
            return false;
        }
    }
    return crossref_openurl_doi_agrees($openurl, $doi) &&
        springer_lecture_notes_title_valid((string) $openurl->article_title, $allow_inline_formatting) &&
        springer_lecture_notes_title_valid((string) $openurl->volume_title, $allow_inline_formatting);
}

/** Return the OpenURL series, an empty string for absence, or false for ambiguous or unrecognized data. */
function springer_openurl_series(SimpleXMLElement $openurl): string|false {
    if (!isset($openurl->series_title)) {
        return '';
    }
    $field = $openurl->series_title;
    if ($field->count() !== 1 || $field->xpath('./*') !== []) {
        return false;
    }
    $series = springer_lecture_notes_series((string) $field);
    return $series === '' ? false : $series;
}

/** A REST record may corroborate a single series as well as the book title. */
function springer_rest_series(mixed $containers): string|false {
    if (!is_array($containers) || !array_is_list($containers)) {
        return false;
    }
    $series = '';
    foreach ($containers as $container) {
        if (!is_string($container)) {
            return false;
        }
        $name = springer_lecture_notes_series($container);
        if ($name === '') {
            continue;
        }
        if ($series !== '') {
            return false;
        }
        $series = $name;
    }
    return $series;
}

/** Check whether the link identifies the chapter itself, rather than its book or an unrelated site. */
function springer_chapter_link_agrees(string $url, string $doi): bool {
    $link = citation_link_doi($url) ?? springer_chapter_url_doi($url);
    return is_string($link) && str_i_same($link, $doi);
}

/**
 * Recover only chapter/book identity when strict series verification cannot complete.
 * Never feed the rejected record back into the generic DOI importer.
 */
function recover_springer_lecture_notes_book(Template $template, string $doi, SimpleXMLElement $openurl, object $rest): bool {
    if ($template->wikiname() !== 'cite web' || $template->cookie_absent_rebuild_pending() ||
        !str_i_same($template->get_without_comments_and_placeholders('doi'), $doi) ||
        preg_match('~\A10\.1007/(978-[0-9-]+)_[0-9]+\z~i', $doi, $matches) !== 1 ||
        !crossref_proceedings_isbn_allowed($matches[1]) ||
        !springer_openurl_identity_agrees($doi, $openurl)) {
        report_info('Springer chapter recovery declined: OpenURL identity or record type is incomplete or ambiguous.');
        return false;
    }
    $openurl_series = springer_openurl_series($openurl);
    $rest_missing = get_object_vars($rest) === [];
    $rest_series = $rest_missing ? '' : springer_rest_series($rest->{'container-title'} ?? null);
    if ($openurl_series === false || $rest_series === false ||
        ($openurl_series !== '' && $rest_series !== '' && $openurl_series !== $rest_series)) {
        return false;
    }
    $series = $openurl_series !== '' ? $openurl_series : $rest_series;
    $paper = (string) $openurl->article_title;
    $book = (string) $openurl->volume_title;
    if ($series === '' || str_equivalent($paper, $book)) {
        report_info('Springer chapter recovery declined: invalid or indistinguishable titles.');
        return false;
    }

    if (!springer_recovery_isbn_identity_agrees($matches[1], $openurl, $rest)) {
        report_info('Springer chapter recovery declined because the ISBN evidence does not agree.');
        return false;
    }

    // query_crossref_newapi() returns an empty object when no usable REST record
    // is available. Do not treat an incomplete or contradictory nonempty record
    // as an outage. OpenURL alone can establish the basic book/chapter identity.
    if (!$rest_missing) {
        $record_doi = $rest->DOI ?? null;
        $papers = $rest->title ?? null;
        $containers = $rest->{'container-title'} ?? null;
        if (!is_array($containers) || !array_is_list($containers)) {
            report_info('Springer chapter recovery declined: invalid REST container titles.');
            return false;
        }
        foreach ($containers as $container) {
            if (!is_string($container) || !springer_lecture_notes_title_valid($container)) {
                report_info('Springer chapter recovery declined: invalid REST container title.');
                return false;
            }
        }
        if (!is_string($record_doi) || !str_i_same($record_doi, $doi) ||
            !in_array($rest->type ?? null, ['book-chapter', 'proceedings-article'], true) ||
            !is_array($papers) || !array_is_list($papers) || count($papers) !== 1 || !is_string($papers[0] ?? null) ||
            !springer_lecture_notes_title_valid($papers[0]) ||
            !crossref_proceedings_titles_match($papers[0], $paper) ||
            springer_lecture_notes_container_title($containers, $series, $book) === '' ||
            (property_exists($rest, 'subtitle') && $rest->subtitle !== []) ||
            property_exists($rest, 'issue') || property_exists($rest, 'article-number') ||
            (property_exists($rest, 'publisher') && !springer_lecture_notes_publisher_valid($rest->publisher))) {
            report_info('Springer chapter recovery declined: REST identity or record type disagrees.');
            return false;
        }
    }

    if (!$template->convert_identifier_only_book_atomically($paper, $book)) {
        report_info('Springer chapter recovery declined: citation is not safely convertible without changing supplied fields.');
        return false;
    }
    report_info($rest_missing ? 'Springer REST metadata unavailable; recovered chapter and book titles only.' :
        'Springer chapter identity agrees; strict series or optional metadata verification declined, recovered titles only.');
    return true;
}

/** A valid ISBN list must corroborate the DOI's electronic ISBN; print ISBNs may coexist. */
function springer_recovery_isbn_identity_agrees(string $doi_isbn, SimpleXMLElement $openurl, object $rest): bool {
    $electronic = crossref_proceedings_isbn_key($doi_isbn);
    $xml_isbns = springer_openurl_isbns($electronic, $openurl);
    if ($xml_isbns === null) {
        return false;
    }
    $valid = [];
    if (is_array($rest->ISBN ?? null) && array_is_list($rest->ISBN)) {
        foreach ($rest->ISBN as $isbn) {
            if (is_string($isbn) && crossref_proceedings_isbn_allowed($isbn)) {
                $valid[] = crossref_proceedings_isbn_key($isbn);
            }
        }
    }
    if ($valid !== [] && !in_array($electronic, $valid, true)) {
        return false;
    }
    foreach ($xml_isbns as $type => $isbn) {
        $key = crossref_proceedings_isbn_key($isbn);
        if ($key !== $electronic && ($valid === [] ? $type === '' : !in_array($key, $valid, true))) {
            return false;
        }
    }
    return springer_typed_isbn_identity_agrees($electronic, $rest, $xml_isbns, $valid);
}

/**
 * OpenURL can return both editions. A single legacy ISBN may have no type.
 * @return array<string, string>|null
 */
function springer_openurl_isbns(string $electronic, SimpleXMLElement $openurl): ?array {
    $isbns = [];
    foreach ($openurl->isbn as $node) {
        if ($node->xpath('./*') !== []) {
            return null;
        }
        $type = (string) $node['type'];
        $isbn = mb_trim((string) $node);
        $key = crossref_proceedings_isbn_key($isbn);
        if (!in_array($type, ['', 'print', 'electronic'], true) || isset($isbns[$type]) ||
            !crossref_proceedings_isbn_allowed($isbn) ||
            ($type === 'electronic' && $key !== $electronic) || ($type === 'print' && $key === $electronic)) {
            return null;
        }
        $isbns[$type] = $isbn;
    }
    if (count($isbns) > 1 && (count($isbns) !== 2 || !isset($isbns['print'], $isbns['electronic']))) {
        return null;
    }
    return $isbns;
}

/**
 * Check typed REST evidence against the DOI, OpenURL edition labels and the flat REST list.
 * @param string $electronic Normalized electronic ISBN from the DOI
 * @param object $rest Crossref REST record
 * @param array<string, string> $openurl_isbns ISBNs keyed by their OpenURL type
 * @param list<string> $rest_keys Valid ISBN keys from the flat REST list
 */
function springer_typed_isbn_identity_agrees(string $electronic, object $rest, array $openurl_isbns, array $rest_keys): bool {
    if (!property_exists($rest, 'isbn-type')) {
        return true;
    }
    $typed = $rest->{'isbn-type'};
    if (!is_array($typed) || !array_is_list($typed)) {
        return false;
    }
    $print = crossref_proceedings_isbn_key($openurl_isbns['print'] ?? '');
    $rest_print = [];
    foreach ($typed as $entry) {
        if (!is_object($entry) || !is_string($entry->type ?? null) || !is_string($entry->value ?? null) ||
            !crossref_proceedings_isbn_allowed($entry->value)) {
            return false;
        }
        $type = mb_strtolower($entry->type);
        $key = crossref_proceedings_isbn_key($entry->value);
        if (!in_array($type, ['print', 'electronic'], true) ||
            (property_exists($rest, 'ISBN') && !in_array($key, $rest_keys, true)) ||
            ($type === 'electronic' && $key !== $electronic) ||
            ($type === 'print' && $key === $electronic)) {
            return false;
        }
        if ($type === 'print') {
            $rest_print[] = $key;
        }
    }
    return $print === '' || $rest_print === [] || in_array($print, $rest_print, true);
}

/** Limited recovery accepts plain titles. Full verification can also retain simple inline formatting. */
function springer_lecture_notes_title_valid(string $title, bool $allow_inline_formatting = false): bool {
    if (!crossref_proceedings_title_valid($title)) {
        return false;
    }
    $value = $title;
    for ($depth = 0; $depth < 4; ++$depth) {
        if ($allow_inline_formatting) {
            $value = safe_preg_replace('~</?(?:i|b|sub|sup)>~i', '', $value);
        }
        if (strpbrk($value, '{}|<>') !== false || str_contains($value, '[[') || str_contains($value, ']]') ||
            preg_match('~\[(?:https?:|//)|[\x00-\x1F\x7F\p{Cf}]~iu', $value) !== 0 ||
            mb_substr_count($value, '[') !== mb_substr_count($value, ']') ||
            mb_stripos($value, 'CITATION_BOT_PLACEHOLDER') !== false) {
            return false;
        }
        $decoded = html_entity_decode($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        if ($decoded === $value) {
            return true;
        }
        $value = $decoded;
    }
    return false; // Excessively nested escaping is not plain title evidence.
}

/** Recognize publisher imprints without accepting arbitrary Springer-prefixed text. */
function springer_lecture_notes_publisher_valid(mixed $publisher): bool {
    return is_string($publisher) && ($publisher === '' ||
        preg_match('~\ASpringer(?:-Verlag(?: Berlin Heidelberg)?| Nature| International Publishing| Berlin Heidelberg|, Berlin, Heidelberg| Singapore| Science\+Business Media)?\z~i', $publisher) === 1);
}

/** Verify the deposited identity and all citation evidence; optionally allow missing chapter/book fields before import. */
function verified_springer_lecture_notes_series(Template $template, string $doi, SimpleXMLElement $openurl, object $rest, bool $allow_incomplete = false): string {
    $record_doi = $rest->DOI ?? null;
    $journal_candidate = $allow_incomplete && $template->wikiname() === 'cite journal' &&
        $template->blank_other_than_comments(['issn', 'eissn', 'pmid', 'pmc', 'CITATION_BOT_PLACEHOLDER_journal',
            ...array_map(static fn (string $field): string => 'CITATION_BOT_PLACEHOLDER_' . $field, WORK_ALIASES)]);
    if (preg_match('~\A10\.1007/978-[0-9-]+_[0-9]+\z~i', $doi) !== 1 ||
        (!$journal_candidate && !in_array($template->wikiname(), ['cite book', 'citation', 'cite web', 'cite conference'], true)) ||
        !str_i_same($template->get_without_comments_and_placeholders('doi'), $doi) ||
        !in_array($rest->type ?? null, ['book-chapter', 'proceedings-article'], true) ||
        !is_string($record_doi) || !str_i_same($record_doi, $doi) || !springer_openurl_identity_agrees($doi, $openurl, true) ||
        !$template->blank_other_than_comments('CITATION_BOT_PLACEHOLDER_series') ||
        !$template->blank_other_than_comments([...ISSUE_ALIASES, 'article-number', ...array_diff(CHAPTER_ALIASES_AND_SCRIPT, ['chapter'])]) ||
        !springer_citation_dates_valid($template) ||
        !$template->blank_other_than_comments(WORK_ALIASES) ||
        (property_exists($rest, 'subtitle') && $rest->subtitle !== []) ||
        (property_exists($rest, 'issue') || property_exists($rest, 'article-number'))) {
        return '';
    }
    $series = springer_openurl_series($openurl);
    if (!is_string($series) || $series === '' || springer_rest_series($rest->{'container-title'} ?? null) !== $series) {
        return '';
    }
    $existing = $template->get_without_comments_and_placeholders('series');
    if (($existing !== '' && springer_lecture_notes_series($existing) !== $series) ||
        ($existing === '' && !$template->blank('series'))) {
        return '';
    }
    foreach ([$rest->publisher ?? '', $template->get_without_comments_and_placeholders('publisher')] as $publisher) {
        if (!springer_lecture_notes_publisher_valid($publisher)) {
            return '';
        }
    }
    if (property_exists($rest, 'publisher') && !is_string($rest->publisher)) {
        return '';
    }
    $papers = $rest->title ?? null;
    $volume = springer_lecture_notes_container_title($rest->{'container-title'} ?? null, $series, (string) $openurl->volume_title);
    if (!is_array($papers) || count($papers) !== 1 || !is_string($papers[0] ?? null) ||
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
    if ($template->wikiname() === 'cite conference') {
        $book_title = $template->get_without_comments_and_placeholders('book-title');
        return $template->blank_other_than_comments('chapter') &&
            (crossref_proceedings_titles_match($title, $paper) || ($allow_incomplete && $template->blank_other_than_comments('title'))) &&
            (crossref_proceedings_titles_match($book_title, $book) || ($allow_incomplete && $template->blank_other_than_comments('book-title')));
    }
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
        !crossref_proceedings_isbn_allowed($matches[1]) ||
        !$template->blank_other_than_comments(array_diff(ISBN_ALIASES, ['isbn']))) {
        return false;
    }
    $doi_key = crossref_proceedings_isbn_key($matches[1]);
    $xml_isbns = springer_openurl_isbns($doi_key, $openurl);
    if ($xml_isbns === null) {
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
        !springer_typed_isbn_identity_agrees($doi_key, $rest, $xml_isbns, $rest_keys)) {
        return false;
    }
    $xml_keys = [];
    foreach ($xml_isbns as $isbn) {
        $key = crossref_proceedings_isbn_key($isbn);
        if ($key !== $doi_key && !in_array($key, $rest_keys, true)) {
            return false;
        }
        $xml_keys[] = $key;
    }
    $volume_keys = [$doi_key, ...$xml_keys];
    if (!springer_book_links_agree($template, $volume_keys)) {
        return false;
    }
    $cited_isbn = $template->get_without_comments_and_placeholders('isbn');
    if ($cited_isbn === '') {
        return $template->blank_other_than_comments('isbn');
    }
    return (crossref_proceedings_isbn_allowed($cited_isbn) &&
        in_array(crossref_proceedings_isbn_key($cited_isbn), [...$volume_keys, ...$rest_keys], true)) ||
        springer_lecture_notes_checksum_repair($template, $doi, $openurl, $rest) !== '';
}

/**
 * @param Template $template
 * @param string[] $volume_keys
 */
function springer_book_links_agree(Template $template, array $volume_keys): bool {
    foreach (crossref_citation_identity_urls($template) as $url) {
        $parts = citation_publisher_url($url, ['link.springer.com', 'rd.springer.com', 'link.springernature.com']);
        if ($parts === false) {
            return false;
        }
        if ($parts === null || preg_match('~\A/book(?:/|\z)~i', $parts['path']) !== 1) {
            continue;
        }
        if (preg_match('~\A/book/(?:10\.1007/)?([0-9x-]+)/?\z~i', $parts['path'], $match) !== 1 ||
            !in_array(crossref_proceedings_isbn_key($match[1]), $volume_keys, true)) {
            return false;
        }
    }
    return true;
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
