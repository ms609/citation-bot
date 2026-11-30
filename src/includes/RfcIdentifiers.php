<?php

declare(strict_types=1);

function rfc_number_from_doi(string $doi): string {
    return preg_match('~\A10\.17487/RFC([1-9][0-9]{0,5})\z~i', $doi, $matches) === 1 ? $matches[1] : '';
}

function rfc_number_from_url(string $url): string {
    // A DOI resolver URL is also an identity assertion, including with a fragment or query.
    if (preg_match('~\Ahttps?://(?:dx\.)?doi\.org\.?(?::[0-9]+)?/([^?#\s]+)(?:[?#][^\s]*)?\z~i', $url, $matches) === 1) {
        return rfc_number_from_doi(rawurldecode($matches[1]));
    }
    // Exact official document paths only; fragments and queries are retained, not used for identity.
    if (preg_match('~\Ahttps?://(?:www\.)?rfc-editor\.org\.?(?::[0-9]+)?/(?:info/rfc([1-9][0-9]{0,5})/?|rfc/rfc([1-9][0-9]{0,5})(?:\.(?:html|txt|pdf))?/?)(?:[?#][^\s]*)?\z~i', $url, $matches) === 1) {
        return $matches[1] !== '' ? $matches[1] : $matches[2];
    }
    return preg_match('~\Ahttps?://(?:datatracker\.ietf\.org\.?(?::[0-9]+)?/doc(?:/html)?|tools\.ietf\.org\.?(?::[0-9]+)?/html|(?:www\.)?ietf\.org\.?(?::[0-9]+)?/(?:rfc|ietf-ftp/rfc))/rfc([1-9][0-9]{0,5})(?:\.(?:html|txt|pdf))?/?(?:[?#][^\s]*)?\z~i', $url, $matches) === 1 ? $matches[1] : '';
}

/** Add a verified RFC identifier only when it does not conflict with an existing identifier. */
function add_verified_rfc_identifier(Template $template, string $number, string $title): bool {
    if (!crossref_proceedings_title_valid($title) ||
        (!crossref_proceedings_titles_match($title, $template->get_without_comments_and_placeholders('title')) &&
            (!$template->blank('title') || rfc_number_from_doi($template->get('doi')) !== $number)) ||
        preg_match('~\A[1-9][0-9]{0,5}\z~', $number) !== 1 ||
        !in_array($template->wikiname(), ['cite web', 'cite book', 'cite journal', 'cite report', 'citation'], true) ||
        !$template->blank_other_than_comments(['rfc', 'RFC'])) {
        return false;
    }
    return rfc_citation_identity_agrees($template, $number) && $template->add('rfc', $number);
}

/** Verify all recognized identifiers before adding an RFC number or requesting its metadata. */
function rfc_citation_identity_agrees(Template $template, string $number, bool $existing_rfc = false): bool {
    if (preg_match('~\A[1-9][0-9]{0,5}\z~', $number) !== 1) {
        return false;
    }
    if (!rfc_citation_dates_valid($template)) {
        return false;
    }
    foreach (['rfc', 'RFC'] as $field) {
        $value = $template->get_without_comments_and_placeholders($field);
        if ($value !== '' && $value !== $number) {
            return false;
        }
    }
    $doi = $template->get_without_comments_and_placeholders('doi');
    if (($doi !== '' && rfc_number_from_doi($doi) !== $number) ||
        ($doi === '' && !$template->blank_other_than_comments('doi'))) {
        return false;
    }
    $matched = $existing_rfc || rfc_number_from_doi($doi) === $number;
    foreach (['url', 'conference-url', 'conferenceurl', ...CHAPTER_URL_ALIASES] as $field) {
        $url_number = rfc_number_from_url($template->get_without_comments_and_placeholders($field));
        if ($url_number !== '' && $url_number !== $number) {
            return false;
        }
        $matched = $matched || $url_number === $number;
    }
    return $matched;
}

function rfc_crossref_identity_agrees(Template $template, string $doi, SimpleXMLElement $xml, object $rest): bool {
    $number = rfc_number_from_doi($doi);
    $titles = $rest->title ?? null;
    $record_doi = $rest->DOI ?? null;
    if ($number === '' || !in_array($rest->type ?? null, ['report', 'standard'], true) ||
        !crossref_proceedings_years_agree($template, $xml, $rest) || count($xml->journal_title) > 0 ||
        count($xml->issn) > 0 || count($xml->issue) > 0 || property_exists($rest, 'article-number') ||
        property_exists($rest, 'issue') || (property_exists($rest, 'ISSN') && $rest->ISSN !== []) ||
        !is_string($record_doi) || !str_i_same($record_doi, $doi) ||
        count($xml->doi) !== 1 || !str_i_same((string) $xml->doi, $doi) ||
        count($xml->article_title) !== 1 || !is_array($titles) || count($titles) !== 1 ||
        !is_string($titles[0] ?? null) || !crossref_proceedings_titles_match($titles[0], (string) $xml->article_title)) {
        return false;
    }
    return rfc_citation_identity_agrees($template, $number) &&
        crossref_proceedings_title_valid($titles[0]) &&
        ($template->blank('title') || crossref_proceedings_titles_match($titles[0], $template->get_without_comments_and_placeholders('title')));
}

function enrich_rfc_from_crossref(Template $template, string $doi, SimpleXMLElement $xml, object $rest): bool {
    if (!rfc_crossref_identity_agrees($template, $doi, $xml, $rest)) {
        return false;
    }
    return add_verified_rfc_identifier($template, rfc_number_from_doi($doi), (string) $xml->article_title);
}

/** The response can contain both a top-level and a nested DOI. Validate before promotion. */
function rfc_citoid_identity_agrees(Template $template, string $url, object $record): bool {
    $number = rfc_number_from_url($url);
    $returned_url = $record->url ?? null;
    $title = $record->title ?? null;
    if ($number === '' || !in_array($record->itemType ?? null, ['report', 'webpage', 'document'], true) ||
        !is_string($returned_url) || rfc_number_from_url($returned_url) !== $number ||
        !is_string($title) || !crossref_proceedings_title_valid($title) ||
        (!crossref_proceedings_titles_match($title, $template->get_without_comments_and_placeholders('title')) &&
            (!$template->blank('title') || ($template->get('rfc') !== $number && rfc_number_from_doi($template->get('doi')) !== $number))) ||
        !rfc_citation_identity_agrees($template, $number, $template->get('rfc') === $number)) {
        return false;
    }
    if (property_exists($record, 'identifiers') && !is_object($record->identifiers)) {
        return false;
    }
    $identifiers = $record->identifiers ?? new stdClass();
    foreach ([[$record, 'DOI'], [$identifiers, 'doi']] as [$source, $field]) {
        if (property_exists($source, $field)) {
            $value = $source->{$field};
            if (!is_string($value) || rfc_number_from_doi($value) !== $number) {
                return false;
            }
        }
    }
    if (property_exists($record, 'publisher') && (!is_string($record->publisher) ||
        !in_array(mb_strtolower($record->publisher), ['rfc editor', 'internet engineering task force', 'ietf',
            'internet society', 'internet research task force', 'irtf'], true))) {
        return false;
    }
    if (property_exists($record, 'date')) {
        $date = $record->date;
        $years = [];
        if (!is_string($date) || !rfc_calendar_date_valid($date) ||
            preg_match_all('~(?<![0-9])[12][0-9]{3}(?![0-9])~', $date, $years) !== 1 ||
            (int) $years[0][0] > (int) date('Y') + 2) {
            return false;
        }
        foreach (['date', 'year', 'publication-date'] as $field) {
            $cited = $template->get_without_comments_and_placeholders($field);
            $cited_years = [];
            if ($cited !== '' && (preg_match_all('~(?<![0-9])[12][0-9]{3}(?![0-9])~', $cited, $cited_years) !== 1 ||
                $cited_years[0][0] !== $years[0][0])) {
                return false;
            }
        }
    }
    return true;
}

function enrich_rfc_from_citoid(Template $template, string $url, object $record): bool {
    return rfc_citoid_identity_agrees($template, $url, $record) &&
        add_verified_rfc_identifier($template, rfc_number_from_url($url), $template->get_without_comments_and_placeholders('title'));
}

/** Inspect all explicit RFC identity assertions, including a returned URL. */
function rfc_citoid_guard_required(Template $template, string $url, object $record): bool {
    $returned = $record->url ?? null;
    if (rfc_number_from_url($url) !== '' || (is_string($returned) && rfc_number_from_url($returned) !== '') ||
        !$template->blank(['rfc', 'RFC']) || rfc_number_from_doi($template->get_without_comments_and_placeholders('doi')) !== '') {
        return true;
    }
    foreach (['url', 'conference-url', 'conferenceurl', ...CHAPTER_URL_ALIASES] as $field) {
        if (rfc_number_from_url($template->get_without_comments_and_placeholders($field)) !== '') {
            return true;
        }
    }
    return false;
}

/** Reject malformed numeric calendar dates without reinterpreting textual citation dates. */
function rfc_calendar_date_valid(string $value): bool {
    if (preg_match('~\A([1-9][0-9]{3})[-/]~', $value) !== 1) {
        return true;
    }
    if (preg_match('~\A([1-9][0-9]{3})[-/]([0-9]{1,2})(?:[-/]([0-9]{1,2}))?\z~', $value, $parts) !== 1) {
        return false;
    }
    return checkdate((int) $parts[2], (int) ($parts[3] ?? '1'), (int) $parts[1]);
}

/** Do not enrich a citation that already contains an impossible numeric date. */
function rfc_citation_dates_valid(Template $template): bool {
    foreach (['date', 'year', 'publication-date', 'CITATION_BOT_PLACEHOLDER_date', 'CITATION_BOT_PLACEHOLDER_year'] as $field) {
        if (!rfc_calendar_date_valid($template->get_without_comments_and_placeholders($field))) {
            return false;
        }
    }
    return true;
}
