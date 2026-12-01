<?php

declare(strict_types=1);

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

/** Only a corroborated Crossref report record may supply a missing report number. */
function verified_nist_report_number(Template $template, string $doi, SimpleXMLElement $openurl, object $record): string {
    $designation = nist_report_designation($doi);
    $titles = $record->title ?? null;
    $record_doi = $record->DOI ?? null;
    $publisher = $record->publisher ?? null;
    if ($designation === '' ||
        !str_i_same($template->get_without_comments_and_placeholders('doi'), $doi) ||
        ($record->type ?? null) !== 'report' || !is_string($record_doi) || !str_i_same($record_doi, $doi) ||
        count($openurl->doi) !== 1 || !str_i_same((string) $openurl->doi, $doi) ||
        count($openurl->journal_title) > 0 || count($openurl->issue) > 0 ||
        count($openurl->issn) > 0 || count($openurl->eissn) > 0 ||
        property_exists($record, 'article-number') || property_exists($record, 'issue') ||
        (property_exists($record, 'ISSN') && $record->ISSN !== []) ||
        !nist_citation_dates_valid($template) ||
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
    foreach (['url', 'conference-url', 'conferenceurl', ...CHAPTER_URL_ALIASES] as $field) {
        foreach ([$template->get_without_comments_and_placeholders($field), ...$template->cookie_absent_original_values($field)] as $url) {
            if (preg_match('~\Ahttps?://(?:dx\.)?doi\.org\.?(?::[0-9]+)?/([^?#]+)~i', $url, $parts) === 1 &&
                !str_i_same(rawurldecode($parts[1]), $doi)) {
                return '';
            }
            if (preg_match('~\Ahttps?://nvlpubs\.nist\.gov/[^?#]*/(NIST\.(?:SP|IR|TN|FIPS)\.[^/?#]+)\.pdf(?:[?#].*)?\z~i', $url, $parts) === 1 &&
                !str_i_same('10.6028/' . rawurldecode($parts[1]), $doi)) {
                return '';
            }
        }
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
    // Supply publisher context for the rebuild after both records and the original publisher agree.
    $added_publisher = $template->cookie_absent_rebuild_pending() && $template->blank('publisher') &&
        $template->add('publisher', NIST_REPORT_PUBLISHER);
    $added_number = $template->wikiname() === 'cite report' && $template->blank('number') &&
        $template->add_if_new('number', $number, 'crossref');
    return $added_publisher || $added_number;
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
