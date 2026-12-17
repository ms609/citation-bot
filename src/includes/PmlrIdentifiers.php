<?php

declare(strict_types=1);

/** The official paper URL contains the volume, but not the paper's publication year. */
function pmlr_paper_volume(string $url): string {
    return preg_match('~\Ahttps?://proceedings\.mlr\.press/v([1-9][0-9]{0,4})/[a-z][a-z0-9_-]*[0-9]{2}[a-z0-9]*\.html\z~i', $url, $matches) === 1 ? $matches[1] : '';
}

/** Identify the official host even when the URL cannot verify a paper. */
function pmlr_publication_url(string $url): bool {
    $parts = parse_url($url);
    return is_array($parts) && in_array(mb_strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) &&
        in_array(mb_strtolower($parts['host'] ?? ''), ['proceedings.mlr.press', 'proceedings.mlr.press.'], true);
}

/** Suppress unchecked volume imports when any identity URL belongs to PMLR. */
function pmlr_volume_guard_required(Template $template, string $url, object $record): bool {
    $returned = $record->url ?? null;
    if (pmlr_publication_url($url) || (is_string($returned) && pmlr_publication_url($returned))) {
        return true;
    }
    foreach (['url', 'conference-url', 'conferenceurl', ...CHAPTER_URL_ALIASES] as $field) {
        if (pmlr_publication_url($template->get_without_comments_and_placeholders($field))) {
            return true;
        }
    }
    return false;
}

/** Fill a missing volume only when the citation already identifies the PMLR series. */
function verified_pmlr_volume(Template $template, string $url, object $record): string {
    $volume = pmlr_paper_volume($url);
    if ($volume === '' || !$template->blank_other_than_comments(['CITATION_BOT_PLACEHOLDER_volume', 'article-number']) ||
        property_exists($record, 'issue') || property_exists($record, 'ISBN') || property_exists($record, 'article-number') ||
        (!$template->blank('volume') && $template->get('volume') !== $volume) || !pmlr_citation_dates_valid($template) ||
        !in_array($template->wikiname(), ['cite journal', 'cite book', 'cite conference', 'citation'], true)) {
        return '';
    }
    $cited_doi = $template->get_without_comments_and_placeholders('doi');
    if (property_exists($record, 'identifiers') && !is_object($record->identifiers)) {
        return '';
    }
    $identifiers = $record->identifiers ?? new stdClass();
    $record_doi = '';
    foreach ([[$record, 'DOI'], [$identifiers, 'doi']] as [$source, $field]) {
        if (property_exists($source, $field)) {
            $value = $source->{$field};
            if (!is_string($value) || $cited_doi === '' || !str_i_same($value, $cited_doi)) {
                return '';
            }
            $record_doi = $value;
        }
    }
    if (($cited_doi !== '' && !str_i_same($cited_doi, $record_doi)) ||
        ($cited_doi === '' && !$template->blank_other_than_comments('doi'))) {
        return '';
    }
    if (property_exists($record, 'publisher') && (!is_string($record->publisher) ||
        !in_array(mb_strtolower($record->publisher), ['pmlr', 'proceedings of machine learning research',
            'jmlr workshop and conference proceedings'], true))) {
        return '';
    }
    if (!$template->blank('publisher') && !in_array(mb_strtolower($template->get('publisher')),
        ['pmlr', 'proceedings of machine learning research', 'jmlr workshop and conference proceedings'], true)) {
        return '';
    }
    if (property_exists($record, 'date')) {
        $date = $record->date;
        $years = [];
        if (!is_string($date) || !pmlr_calendar_date_valid($date) ||
            preg_match_all('~(?<![0-9])[12][0-9]{3}(?![0-9])~', $date, $years) !== 1 ||
            !isset($years[0][0]) || (int) $years[0][0] > (int) date('Y') + 2) {
            return '';
        }
        foreach (['date', 'year', 'publication-date'] as $field) {
            $cited = $template->get_without_comments_and_placeholders($field);
            $cited_years = [];
            if ($cited !== '' && (preg_match_all('~(?<![0-9])[12][0-9]{3}(?![0-9])~', $cited, $cited_years) !== 1 ||
                !isset($cited_years[0][0]) || $cited_years[0][0] !== $years[0][0])) {
                return '';
            }
        }
    }
    $range = null;
    if (property_exists($record, 'pages')) {
        $range = is_string($record->pages) ? crossref_proceedings_numeric_pages($record->pages) : null;
        if (!is_array($range)) {
            return '';
        }
    }
    $previous = null;
    foreach (['page', 'pages', 'p', 'pp', 'at'] as $field) {
        $value = $template->get_without_comments_and_placeholders($field);
        if ($value === '') {
            continue;
        }
        $cited_range = crossref_proceedings_numeric_pages($value);
        if (!is_array($cited_range) || ($previous !== null && $previous !== $cited_range) ||
            ($range !== null && ($cited_range[0] < $range[0] || $cited_range[1] > $range[1]))) {
            return '';
        }
        $previous = $cited_range;
    }
    $returned_url = $record->url ?? null;
    $record_volume = $record->volume ?? null;
    $paper_title = $record->title ?? null;
    $cited_title = $template->get_without_comments_and_placeholders('chapter');
    if ($cited_title === '') {
        $cited_title = $template->get_without_comments_and_placeholders('title');
        if (property_exists($record, 'bookTitle') && (!is_string($record->bookTitle) ||
            !in_array(mb_strtolower($record->bookTitle), ['pmlr', 'proceedings of machine learning research',
                'jmlr workshop and conference proceedings'], true))) {
            return '';
        }
    } else {
        $book_title = $record->bookTitle ?? null;
        if ($template->wikiname() !== 'cite book' || !is_string($book_title) ||
            !crossref_proceedings_titles_match($book_title, $template->get_without_comments_and_placeholders('title'))) {
            return '';
        }
    }
    if (!$template->blank_other_than_comments(array_diff(CHAPTER_ALIASES_AND_SCRIPT, ['chapter']))) {
        return '';
    }
    if (($record->itemType ?? null) !== 'conferencePaper' || !is_string($returned_url) ||
        $returned_url !== $url || !is_string($record_volume) || $record_volume !== $volume ||
        !is_string($paper_title) || !crossref_proceedings_title_valid($paper_title) ||
        !crossref_proceedings_titles_match($paper_title, $cited_title)) {
        return '';
    }
    foreach (['url', 'conference-url', 'conferenceurl', ...CHAPTER_URL_ALIASES] as $field) {
        $candidate = $template->get_without_comments_and_placeholders($field);
        if ($candidate !== '' && $candidate !== $url) {
            return '';
        }
    }
    // The path identifies a paper only when it is the citation's own main or chapter URL.
    if (!in_array($url, [$template->get_without_comments_and_placeholders('url'),
        $template->get_without_comments_and_placeholders('chapter-url'), $template->get_without_comments_and_placeholders('chapterurl')], true)) {
        return '';
    }
    $names = ['proceedings of machine learning research', 'pmlr', 'jmlr workshop and conference proceedings'];
    $recognized = false;
    foreach (['series', ...WORK_ALIASES] as $field) {
        $value = mb_strtolower($template->get_without_comments_and_placeholders($field));
        if ($value !== '' && !in_array($value, $names, true)) {
            return '';
        }
        $recognized = $recognized || in_array($value, $names, true);
    }
    $record_recognized = false;
    foreach (['series', 'publicationTitle'] as $field) {
        if (!property_exists($record, $field)) {
            continue;
        }
        $value = $record->{$field};
        if (!is_string($value) || ($value !== '' && !in_array(mb_strtolower($value), $names, true))) {
            return '';
        }
        $record_recognized = $record_recognized || in_array(mb_strtolower($value), $names, true);
    }
    if (!$recognized || !$record_recognized) {
        return '';
    }
    // Avoid reinterpreting an issue, and do not change the template or remove the source URL.
    if (!$template->blank_other_than_comments(ISSUE_ALIASES) ||
        $template->get_without_comments_and_placeholders('title') === '') {
        return '';
    }
    return $volume;
}

function enrich_pmlr_volume(Template $template, string $url, object $record): bool {
    $volume = verified_pmlr_volume($template, $url, $record);
    return $volume !== '' && $template->blank('volume') && $template->add_if_new('volume', $volume);
}

/** Reject malformed numeric calendar dates without reinterpreting textual citation dates. */
function pmlr_calendar_date_valid(string $value): bool {
    if (preg_match('~\A([1-9][0-9]{3})[-/]~', $value) !== 1) {
        return true;
    }
    if (preg_match('~\A([1-9][0-9]{3})[-/]([0-9]{1,2})(?:[-/]([0-9]{1,2}))?\z~', $value, $parts) !== 1) {
        return false;
    }
    return checkdate((int) $parts[2], (int) ($parts[3] ?? '1'), (int) $parts[1]);
}

/** Do not enrich a citation that already contains an impossible numeric date. */
function pmlr_citation_dates_valid(Template $template): bool {
    foreach (['date', 'year', 'publication-date', 'CITATION_BOT_PLACEHOLDER_date', 'CITATION_BOT_PLACEHOLDER_year'] as $field) {
        if (!pmlr_calendar_date_valid($template->get_without_comments_and_placeholders($field))) {
            return false;
        }
    }
    return true;
}
