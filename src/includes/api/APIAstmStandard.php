<?php

declare(strict_types=1);

/** Restrict Unixref lookups to the versioned ASTM designation-shaped DOI family. */
function astm_standard_candidate(string $doi): bool {
    return preg_match('~\A10\.1520/[A-Z][0-9]{2,6}[A-Z]?(?:_[A-Z][0-9]{2,6}[A-Z]?)?-[0-9]{2}[A-Z0-9]*\z~i', $doi) === 1;
}

/** Compare the encoded ASTM revision, ignoring only DOI-specific zero padding. */
function astm_standard_designation_matches_doi(string $designator, string $doi): bool {
    if (!astm_standard_candidate($doi)) {
        return false;
    }
    $normalize = static function (string $value): string {
        $value = mb_strtoupper(str_replace('_', '/', $value));
        $value = safe_preg_replace('~\(([0-9]{2})([0-9]{2})\)~', 'R$2', $value);
        $value = safe_preg_replace('~(^|/)([A-Z])0+([1-9][0-9]*)~', '$1$2$3', $value);
        return safe_preg_replace('~E0+([0-9]+)\z~', 'E$1', $value);
    };
    return $normalize($designator) === $normalize(mb_substr($doi, 8));
}

/**
 * @param array{chapter: string, designator: string, variant: string, publisher: string, isbn: string, year?: string, date_valid?: bool}|null $record
 * @return array{chapter: string, designation: string, title: string, publisher: string, isbn: string, year: string}|null
 */
function format_astm_standard_metadata(?array $record, string $doi): ?array {
    if ($record === null || ($record['date_valid'] ?? true) === false || !in_array(mb_strtolower($record['publisher']), ['astm international', 'astm'], true) ||
        !crossref_proceedings_title_valid($record['chapter'])) {
        return null;
    }
    $designator = $record['designator'];
    if (preg_match('~\A(?:ASTM )?([A-Z][0-9]{1,6}[A-Z]?(?:/[A-Z][0-9]{1,6}[A-Z]?)?-[0-9]{2}[a-z]?(?:\([0-9]{4}\))?(?:e[0-9]+)?)\z~i', $designator, $match) !== 1) {
        return null;
    }
    // Preserve the exact as-published revision, reaffirmation and erratum.
    $designation = 'ASTM ' . $match[1];
    if (!astm_standard_designation_matches_doi($match[1], $doi)) {
        return null;
    }
    $year = $record['year'] ?? '';
    if (preg_match('~\(([0-9]{4})\)~', $match[1], $reaffirmation) === 1 && $year !== $reaffirmation[1]) {
        return null;
    }
    // Missing and conflicting deposited years are indistinguishable here; decline both.
    if (preg_match('~\A[12][0-9]{3}\z~', $year) !== 1 || (int) $year > (int) date('Y') + 2) {
        return null;
    }
    if (!isset($reaffirmation[1]) &&
        (preg_match('~-([0-9]{2})~', $match[1], $edition) !== 1 || mb_substr($year, -2) !== $edition[1])) {
        return null;
    }
    return ['chapter' => $record['chapter'], 'designation' => $designation, 'title' => $designation,
        'publisher' => $record['publisher'], 'isbn' => '', 'year' => $year];
}

/** @return array{chapter: string, designation: string, title: string, publisher: string, isbn: string, year: string}|null */
function query_astm_standard(string $doi): ?array {
    if (!astm_standard_candidate($doi)) {
        return null;
    }
    return format_astm_standard_metadata(parse_crossref_standard_metadata(query_crossref_standard_xml($doi), $doi), $doi);
}

/**
 * @param Template $template
 * @param string $doi
 * @param array{chapter: string, designation: string, title: string, publisher: string, isbn: string, year?: string} $standard
 */
function apply_astm_standard(Template $template, string $doi, array $standard): void {
    $verified = format_astm_standard_metadata(['chapter' => $standard['chapter'], 'designator' => $standard['designation'],
        'variant' => '', 'publisher' => $standard['publisher'], 'isbn' => '', 'year' => $standard['year'] ?? ''], $doi);
    if ($verified === null || $standard['title'] !== $verified['title'] || $standard['designation'] !== $verified['designation'] ||
        $standard['isbn'] !== '' || $template->cookie_absent_rebuild_pending()) {
        return;
    }
    // Strict revision matching: punctuation and edition markers are significant.
    // Do not move protected or archived citations into a different template type.
    if (!str_i_same($template->get_without_comments_and_placeholders('doi'), $doi) ||
        !in_array($template->wikiname(), ['cite book', 'cite journal', 'cite web'], true) ||
        !$template->blank_other_than_comments(['archive-url', 'archiveurl', 'archive-date', 'archivedate',
        'url-status', 'deadurl', 'trans-title', 'script-title', 'trans-journal', 'script-journal',
        ...ISBN_ALIASES, ...ISSUE_ALIASES, 'issn', 'eissn', ...CHAPTER_ALIASES_AND_SCRIPT, ...CHAPTER_URL_ALIASES,
        'chapter-format', 'chapter-url-access', 'registration', 'subscription'])) {
        return;
    }
    foreach (['title', 'journal'] as $field) {
        $value = $template->get_without_comments_and_placeholders($field);
        if ($template->get3($field) !== $template->get($field) ||
            str_contains($template->get3($field), 'CITATION_BOT_PLACEHOLDER_COMMENT') ||
            str_contains($template->get3($field), '<!--') ||
            ($value !== '' && !str_i_same($value, $standard['designation']) &&
                ($field !== 'title' || !crossref_proceedings_titles_match($value, $standard['chapter'])))) {
            return;
        }
    }
    if (!$template->blank('publisher') && !str_i_same($template->get('publisher'), $standard['publisher'])) {
        return;
    }
    foreach (['year', 'date', 'publication-date', 'CITATION_BOT_PLACEHOLDER_year', 'CITATION_BOT_PLACEHOLDER_date'] as $field) {
        $value = $template->get_without_comments_and_placeholders($field);
        if ($value !== '' && (preg_match_all('~(?<![0-9])[12][0-9]{3}(?![0-9])~', $value, $years) !== 1 || $years[0][0] !== $verified['year'])) {
            return;
        }
    }
    if (!crossref_standard_citation_dates_valid($template) || !$template->blank_other_than_comments(['volume', 'article-number'])) {
        return;
    }
    foreach (['page', 'pages', 'p', 'pp'] as $field) {
        $value = $template->get_without_comments_and_placeholders($field);
        if ($value !== '' && !is_array(crossref_proceedings_numeric_pages($value))) {
            return;
        }
    }
    foreach (['url', 'conference-url', 'conferenceurl', ...CHAPTER_URL_ALIASES] as $field) {
        $url = $template->get_without_comments_and_placeholders($field);
        if (preg_match('~\Ahttps?://(?:dx\.)?doi\.org\.?(?::[0-9]+)?/([^?#]+)~i', $url, $parts) === 1 &&
            !str_i_same(rawurldecode($parts[1]), $doi)) {
            return;
        }
    }
    $template->apply_verified_standard_atomically($doi, $standard);
}
