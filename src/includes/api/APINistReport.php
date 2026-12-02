<?php

declare(strict_types=1);

const NIST_REBUILD_BIBLIOGRAPHIC_FIELDS = ['date', 'year', 'publication-date', 'volume', 'isbn', 'isbn13'];
const NIST_REPORT_PUBLISHER = 'National Institute of Standards and Technology';

/** Extract a report identifier without changing the DOI's revision or supplement. */
function nist_report_designation(string $doi): string {
    if (preg_match('~\A10\.6028/NIST\.(SP|IR|TN|FIPS)\.([0-9]{1,5}[A-Za-z]?(?:-[0-9]{1,5}[A-Za-z]?)*(?:r[1-9][0-9]*)?(?:-upd[1-9][0-9]*)?)\z~i', $doi, $matches) !== 1) {
        return '';
    }
    // Drafts have a distinct DOI; do not accidentally present them as final reports.
    if (preg_match('~(?:^|[-.])(?:draft|fpd|ipd|2pd|3pd)(?:[-.]|\z)~i', $matches[2]) === 1) {
        return '';
    }
    return 'NIST ' . mb_strtoupper($matches[1]) . ' ' . $matches[2];
}

/** NIST's official archive encodes the report and its edition in the PDF filename. */
function nist_report_url_doi(string $url): string|false|null {
    $parts = citation_publisher_url($url, ['nvlpubs.nist.gov']);
    if (!is_array($parts)) {
        return $parts;
    }
    if (preg_match('~/(NIST\.(?:SP|IR|TN|FIPS)\.[^/]+)\.pdf\z~i', $parts['path'], $match) !== 1) {
        return preg_match('~/(?:NIST\.(?:SP|IR|TN|FIPS)\.)(?:[^/]*)(?:/|\z)~i', $parts['path']) === 1 ? false : null;
    }
    $doi = '10.6028/' . $match[1];
    return nist_report_designation($doi) !== '' ? $doi : false;
}

/** Only a corroborated Crossref report record may supply a missing report number. */
function verified_nist_report_number(Template $template, string $doi, SimpleXMLElement $openurl, object $record): string {
    $designation = nist_report_designation($doi);
    $titles = $record->title ?? null;
    $record_doi = $record->DOI ?? null;
    $publisher = $record->publisher ?? null;
    if ($designation === '' ||
        !str_i_same($template->get_without_comments_and_placeholders('doi'), $doi) ||
        ($record->type ?? null) !== 'report' || !is_string($record_doi) || !str_i_same($record_doi, $doi) ||
        !crossref_openurl_doi_agrees($openurl, $doi) ||
        count($openurl->journal_title) > 0 || count($openurl->issue) > 0 ||
        count($openurl->issn) > 0 || count($openurl->eissn) > 0 ||
        property_exists($record, 'article-number') || property_exists($record, 'issue') ||
        (property_exists($record, 'ISSN') && $record->ISSN !== []) ||
        !nist_citation_dates_valid($template) ||
        !nist_original_citation_evidence_agrees($template, $openurl, $record) ||
        (property_exists($record, 'subtitle') && $record->subtitle !== []) ||
        !$template->blank_other_than_comments(WORK_ALIASES) || !crossref_proceedings_years_agree($template, $openurl, $record) ||
        !is_array($titles) || count($titles) !== 1 || !is_string($titles[0] ?? null) ||
        !crossref_proceedings_title_valid($titles[0]) ||
        !crossref_proceedings_titles_match($titles[0], crossref_openurl_report_title($openurl)) ||
        (!$template->blank_other_than_comments('title') &&
            !crossref_proceedings_titles_match($titles[0], $template->get_without_comments_and_placeholders('title'))) ||
        !is_string($publisher) ||
        !str_i_same($publisher, NIST_REPORT_PUBLISHER) ||
        !$template->blank_other_than_comments(['issue', 'id', 'publication-number', 'report-number',
            'CITATION_BOT_PLACEHOLDER_number', 'CITATION_BOT_PLACEHOLDER_issue']) ||
        (!$template->blank('publisher') && !str_i_same($template->get('publisher'), $publisher))) {
        return '';
    }
    foreach ($template->cookie_absent_original_values('publisher') as $original_publisher) {
        if (!str_i_same($original_publisher, NIST_REPORT_PUBLISHER)) {
            return '';
        }
    }
    if (!crossref_citation_urls_agree($template, $doi)) {
        return '';
    }
    // Render the DOI revision in NIST's citation convention when no deposited number is present.
    $designation = safe_preg_replace('~r([1-9][0-9]*)\z~i', ', Rev. $1', $designation);
    foreach (['report-number', 'number'] as $field) {
        if (property_exists($record, $field)) {
            $deposited = $record->{$field};
            if (!is_string($deposited)) {
                return '';
            }
            $normalized = safe_preg_replace('~(?:,\s*|\s+)Rev\.?\s+([1-9][0-9]*)\z~i', 'r$1', mb_trim($deposited));
            if (!str_i_same($normalized, nist_report_designation($doi))) {
                return '';
            }
            $designation = mb_trim($deposited);
        }
    }
    $existing = $template->get_without_comments_and_placeholders('number');
    if ($existing === '' && !$template->blank('number')) {
        return '';
    }
    $cited_numbers = [$existing, ...$template->cookie_absent_original_values('number'),
        ...$template->cookie_absent_original_values('report-number'), ...$template->cookie_absent_original_values('publication-number')];
    foreach ($cited_numbers as $number) {
        if ($number === '') {
            continue;
        }
        $normalized = safe_preg_replace('~(?:,\s*|\s+)Rev\.?\s+([1-9][0-9]*)\z~i', 'r$1', $number);
        if (!str_i_same($normalized, nist_report_designation($doi))) {
            return '';
        }
    }
    return $designation;
}

function enrich_nist_report(Template $template, string $doi, SimpleXMLElement $openurl, object $record): bool {
    $number = verified_nist_report_number($template, $doi, $openurl, $record);
    if ($number === '') {
        return false;
    }
    $template->restore_cookie_absent_original_parameters(NIST_REBUILD_BIBLIOGRAPHIC_FIELDS);
    // Supply publisher context for the rebuild after both records and the original publisher agree.
    $added_publisher = $template->cookie_absent_rebuild_pending() && $template->blank('publisher') &&
        $template->add('publisher', NIST_REPORT_PUBLISHER);
    $added_number = $template->wikiname() === 'cite report' && $template->blank('number') &&
        $template->add_if_new('number', $number, 'crossref');
    return $added_publisher || $added_number;
}

/** Compare publication dates at the strongest precision the deposit supplies for that year. */
function nist_original_publication_date_agrees(string $value, SimpleXMLElement $openurl, object $rest): bool {
    if (preg_match('~\A[1-9][0-9]{3}\z~', $value) === 1) {
        $citation = [(int) $value];
    } else {
        $parsed = date_parse($value);
        if ($parsed['error_count'] !== 0 || $parsed['warning_count'] !== 0 || $parsed['year'] === false ||
            isset($parsed['relative']) || !nist_calendar_date_valid($value)) {
            return false;
        }
        $citation = [$parsed['year']];
        if (is_int($parsed['month'])) {
            $citation[] = $parsed['month'];
            if (is_int($parsed['day'])) {
                $citation[] = $parsed['day'];
            }
        }
    }
    $deposited = [];
    foreach (['published', 'published-print', 'published-online', 'issued'] as $field) {
        $date = $rest->{$field} ?? null;
        if (crossref_proceedings_publication_year($date) === $citation[0]) {
            /** @var list<int> $parts */
            $parts = $date->{'date-parts'}[0];
            $deposited[] = $parts;
        }
    }
    if (in_array($citation[0], crossref_openurl_publication_years($openurl) ?? [], true)) {
        $deposited[] = [$citation[0]];
    }
    $precision = 0;
    $match = false;
    foreach ($deposited as $parts) {
        $shared = min(count($citation), count($parts));
        if ($shared >= $precision) {
            $agrees = array_slice($citation, 0, $shared) === array_slice($parts, 0, $shared);
            $match = $agrees || ($shared === $precision && $match);
            $precision = $shared;
        }
    }
    return $match;
}

/** Verify evidence temporarily set aside when removing a cookieAbsent placeholder. */
function nist_original_citation_evidence_agrees(Template $template, SimpleXMLElement $openurl, object $rest): bool {
    $dates = [...$template->cookie_absent_original_values('date'), ...$template->cookie_absent_original_values('year'),
        ...$template->cookie_absent_original_values('publication-date')];
    if (count($dates) > 1 || (isset($dates[0]) && !nist_original_publication_date_agrees($dates[0], $openurl, $rest))) {
        return false;
    }
    foreach (['isbn', 'isbn13'] as $field) {
        foreach ($template->cookie_absent_original_values($field) as $value) {
            $cited = crossref_proceedings_isbn_key($value);
            if (!crossref_proceedings_isbn_allowed($value) || count($openurl->isbn) !== 1 ||
                !crossref_proceedings_isbn_allowed((string) $openurl->isbn) ||
                $cited !== crossref_proceedings_isbn_key((string) $openurl->isbn) ||
                !crossref_proceedings_isbn_evidence_agrees($value, $rest)) {
                return false;
            }
        }
    }
    foreach ($template->cookie_absent_original_values('volume') as $value) {
        $xml_volume = mb_trim((string) $openurl->volume);
        $rest_volume = doi_json_scalar($rest->volume ?? null);
        if (count($openurl->volume) !== 1 || $value !== $xml_volume || ($rest_volume !== null && $value !== $rest_volume)) {
            return false;
        }
    }
    foreach ([...WORK_ALIASES, ...CHAPTER_ALIASES_AND_SCRIPT, 'book-title', 'series', 'edition', 'issn', 'eissn',
        'issue', 'article-number', 'id',
        'CITATION_BOT_PLACEHOLDER_date', 'CITATION_BOT_PLACEHOLDER_year'] as $field) {
        if ($template->cookie_absent_original_values($field) !== []) {
            return false;
        }
    }
    return true;
}

/** Reject malformed numeric calendar dates without reinterpreting textual citation dates. */
function nist_calendar_date_valid(string $value): bool {
    if (preg_match('~\A([1-9][0-9]{3})[-/]~', $value) !== 1) {
        return true;
    }
    if (preg_match('~\A([1-9][0-9]{3})[-/]([0-9]{1,2})(?:[-/]([0-9]{1,2}))?\z~', $value, $parts) !== 1) {
        return false;
    }
    return checkdate((int) $parts[2], (int) ($parts[3] ?? '1'), (int) $parts[1]);
}

/** Do not enrich a citation that already contains an impossible numeric date. */
function nist_citation_dates_valid(Template $template): bool {
    foreach (['date', 'year', 'publication-date', 'CITATION_BOT_PLACEHOLDER_date', 'CITATION_BOT_PLACEHOLDER_year'] as $field) {
        if (!nist_calendar_date_valid($template->get_without_comments_and_placeholders($field))) {
            return false;
        }
    }
    return true;
}
