<?php

declare(strict_types=1);

function acl_anthology_paper_doi(string $doi): bool {
    // ACL dropped the v1/ prefix in September 2026; both forms occur.
    return preg_match('~\A10\.18653/(?:v1/)?(?:[A-Z][0-9]{2}-(?![0-9]000\z)[0-9]{4}|[0-9]{4}\.[a-z0-9-]+\.[1-9][0-9]*)\z~i', $doi) === 1;
}

/** @return array{paper: string, volume: string}|null */
function verified_acl_isbnless_proceedings(Template $template, string $doi, SimpleXMLElement $openurl, object $rest): ?array {
    $publisher = $rest->publisher ?? null;
    if (!acl_citation_dates_valid($template) || !acl_citation_urls_agree($template, $doi) ||
        !acl_citation_page_aliases_agree($template) || count($openurl->publisher) > 1 ||
        (isset($openurl->publisher) && !str_i_same(mb_trim((string) $openurl->publisher), 'Association for Computational Linguistics')) ||
        string_is_book_series((string) $openurl->volume_title)) {
        return null;
    }
    if (!acl_anthology_paper_doi($doi) || $template->wikiname() !== 'cite journal' || $template->cookie_absent_rebuild_pending() ||
        !is_string($publisher) || !str_i_same($publisher, 'Association for Computational Linguistics') ||
        (!$template->blank('publisher') && !str_i_same($template->get('publisher'), $publisher)) ||
        count($openurl->isbn) > 0 || count($openurl->issn) > 0 || count($openurl->eissn) > 0 || count($openurl->journal_title) > 0 ||
        count($openurl->issue) > 0 || count($openurl->volume) > 0 || count($openurl->series_title) > 0 ||
        property_exists($rest, 'issue') || property_exists($rest, 'volume') || property_exists($rest, 'article-number') ||
        (property_exists($rest, 'ISBN') && $rest->ISBN !== []) || (property_exists($rest, 'isbn-type') && $rest->{'isbn-type'} !== []) ||
        (property_exists($rest, 'ISSN') && $rest->ISSN !== []) || (property_exists($rest, 'issn-type') && $rest->{'issn-type'} !== []) ||
        !$template->blank_other_than_comments([...ISBN_ALIASES, ...ISSUE_ALIASES, 'issn', 'eissn', 'volume', 'series',
            'article-number', 'conference', 'conference-url', 'conferenceurl', 'book-title', 'trans-chapter',
            'chapter-format', 'chapter-url-access', ...TITLE_LINK_ALIASES, 'CITATION_BOT_PLACEHOLDER_volume',
            'CITATION_BOT_PLACEHOLDER_issue', 'CITATION_BOT_PLACEHOLDER_series', 'CITATION_BOT_PLACEHOLDER_chapter',
            'archive-url', 'archiveurl', 'archive-date', 'archivedate', 'url-status', 'deadurl', 'trans-title', 'script-title',
            'trans-journal', 'script-journal', ...CHAPTER_ALIASES_AND_SCRIPT, ...CHAPTER_URL_ALIASES, ...array_diff(WORK_ALIASES, ['journal'])]) ||
        !crossref_proceedings_years_agree($template, $openurl, $rest) || !crossref_proceedings_pages_agree($template, $openurl, $rest)) {
        return null;
    }
    return crossref_proceedings_identity($template, $doi, $openurl, $rest);
}

function convert_acl_isbnless_proceedings(Template $template, string $doi, SimpleXMLElement $openurl, object $rest): bool {
    return $template->convert_verified_acl_proceedings_atomically($doi, $openurl, $rest);
}

/** Reject malformed numeric calendar dates without reinterpreting textual citation dates. */
function acl_calendar_date_valid(string $value): bool {
    if (preg_match('~\A([1-9][0-9]{3})[-/]~', $value) !== 1) {
        return true;
    }
    if (preg_match('~\A([1-9][0-9]{3})[-/]([0-9]{1,2})(?:[-/]([0-9]{1,2}))?\z~', $value, $parts) !== 1) {
        return false;
    }
    return checkdate((int) $parts[2], (int) ($parts[3] ?? '1'), (int) $parts[1]);
}

/** Do not enrich a citation that already contains an impossible numeric date. */
function acl_citation_dates_valid(Template $template): bool {
    foreach (['date', 'year', 'publication-date', 'CITATION_BOT_PLACEHOLDER_date', 'CITATION_BOT_PLACEHOLDER_year'] as $field) {
        if (!acl_calendar_date_valid($template->get_without_comments_and_placeholders($field))) {
            return false;
        }
    }
    return true;
}

/** Recognize official paper links without mistaking fragments for paper identity. */
function acl_citation_urls_agree(Template $template, string $doi): bool {
    $id = safe_preg_replace('~\A10\.18653/(?:v1/)?~i', '', $doi);
    foreach (['url', 'conference-url', 'conferenceurl', ...CHAPTER_URL_ALIASES] as $field) {
        $url = $template->get_without_comments_and_placeholders($field);
        if (preg_match('~\Ahttps?://(?:www\.)?aclanthology\.org\.?(?::[0-9]+)?/([^?#]+)~i', $url, $parts) === 1) {
            $candidate = safe_preg_replace('~(?:\.pdf|/)\z~i', '', rawurldecode($parts[1]));
            if (!str_i_same($candidate, $id)) {
                return false;
            }
        } elseif (preg_match('~\Ahttps?://(?:dx\.)?doi\.org\.?(?::[0-9]+)?/([^?#]+)~i', $url, $parts) === 1 &&
            !str_i_same(safe_preg_replace('~\A10\.18653/(?:v1/)?~i', '', rawurldecode($parts[1])), $id)) {
            return false;
        }
    }
    return true;
}

/** A citation may have a pin cite, but contradictory aliases are not a pin cite. */
function acl_citation_page_aliases_agree(Template $template): bool {
    $previous = null;
    foreach (['page', 'pages', 'p', 'pp', 'at'] as $field) {
        $value = $template->get_without_comments_and_placeholders($field);
        if ($value === '') {
            continue;
        }
        $range = crossref_proceedings_numeric_pages($value);
        if (!is_array($range) || ($previous !== null && $previous !== $range)) {
            return false;
        }
        $previous = $range;
    }
    return true;
}
