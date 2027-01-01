<?php

declare(strict_types=1);

require_once __DIR__ . '/APIResponseGuard.php'; // @codeCoverageIgnore
require_once __DIR__ . '/APISpieVolumeEditors.php'; // @codeCoverageIgnore
require_once __DIR__ . '/APINistReport.php'; // @codeCoverageIgnore
require_once __DIR__ . '/APISpringerLectureNotes.php'; // @codeCoverageIgnore
require_once __DIR__ . '/APIAstmStandard.php'; // @codeCoverageIgnore
require_once dirname(__DIR__) . '/RfcIdentifiers.php'; // @codeCoverageIgnore
require_once __DIR__ . '/APIAclProceedings.php'; // @codeCoverageIgnore

const BAD_DOIS_FROM_CROSSREF = ['10.1355/9789812306319'];
const CROSSREF_PROCEEDINGS_CITATION_LOCATORS = ['page', 'pages', 'p', 'pp', 'at',
    'CITATION_BOT_PLACEHOLDER_page', 'CITATION_BOT_PLACEHOLDER_pages', 'CITATION_BOT_PLACEHOLDER_at'];
const SPIE_PROCEEDINGS_LOCATORS = [...CROSSREF_PROCEEDINGS_CITATION_LOCATORS, 'article-number'];
const NO_CHAPTER_ADD = ['citation', 'cite web', 'cite news', 'cite magazine', 'cite press release', 'cite podcast', 'cite newsgroup', 'cite journal'];

/**
 * @param array<string> $_ids
 * @param array<Template> &$templates
 */
function query_doi_api(array $_ids, array &$templates): void { // $id not used yet  // Pointer to save memory
    foreach ($templates as $template) {
        expand_by_doi($template, $template->cookie_absent_rebuild_pending());
        // Settle the rebuild before independent identifiers can supply metadata.
        $template->finalize_cookie_absent_citation();
    }
    return;
}

function expand_by_doi(Template $template, bool $force = false): void {
    set_time_limit(120);
    $template->verify_doi();  // Sometimes CrossRef has Data even when DOI is broken, so try CrossRef anyway even when return is false
    $doi = $template->get_without_comments_and_placeholders('doi');
    if ($doi === $template->last_searched_doi) {
        return;
    }
    $template->last_searched_doi = $doi;
    if (preg_match(REGEXP_DOI_ISSN_ONLY, $doi)) {
        return;
    }
    if (isset(BAD_DOI_ARRAY[$doi])) { // Really bad ones that do not really exist at all
        return;
    }
    if ($doi && preg_match('~^10\.2307/(\d+)$~', $doi)) {
        $template->add_if_new('jstor', mb_substr($doi, 8));
    }
    if (ieee_standard_doi($doi)) {
        if (!in_array($template->wikiname(), ['cite book', 'cite journal', 'cite web'], true)) {
            return;
        }
        $standard = query_ieee_standard($doi);
        if ($standard !== null) {
            apply_ieee_standard($template, $doi, $standard);
        }
        // Do not fall back to unchecked standard metadata.
        return;
    }
    if (astm_standard_candidate($doi)) {
        if ($template->cookie_absent_rebuild_pending() ||
            !in_array($template->wikiname(), ['cite book', 'cite journal', 'cite web'], true)) {
            return;
        }
        $standard = query_astm_standard($doi);
        if ($standard !== null) {
            apply_astm_standard($template, $doi, $standard);
        }
        // A failed standards lookup must not feed unchecked metadata to the generic DOI importer.
        return;
    }
    $spie_volume_title = '';
    $expand = $doi !== '' && ($force || $template->incomplete());
    $is_acm_doi = mb_stripos($doi, '10.1145/') === 0;
    $is_spie_doi = str_starts_with(mb_strtolower($doi), '10.1117/12.');
    $check_spie_book = $is_spie_doi && $template->wikiname() === 'cite book' &&
        ($template->blank('series') || $template->blank('publisher') || $template->blank('volume') ||
            $template->blank(SPIE_PROCEEDINGS_LOCATORS));
    $check_book_chapter = $doi !== '' && crossref_book_chapter_needs_metadata($template);
    if ($expand || $check_spie_book || $check_book_chapter) {
        $crossRef = query_crossref($doi);
        if ($crossRef) {
            if (!crossref_openurl_doi_agrees($crossRef, $doi)) {
                report_warning('Crossref OpenURL returned an unverified DOI for ' . doi_link($doi));
                return;
            }
            if ($is_acm_doi && !crossref_citation_urls_agree($template, $doi)) {
                return;
            }
            if (in_array(mb_strtolower((string) @$crossRef->article_title), BAD_ACCEPTED_MANUSCRIPT_TITLES, true)) {
                return;
            }
            if (!$template->accept_cookie_absent_doi_metadata(
                (string) $crossRef->doi,
                (string) $crossRef->article_title,
                (string) $crossRef->volume_title
            )) {
                return;
            }
            if ($template->has('title') && mb_trim((string) @$crossRef->article_title) && $template->get('title') !== 'none') { // Verify title of DOI matches existing data somewhat
                $bad_data = true;
                $new = (string) $crossRef->article_title;
                if ($is_spie_doi) {
                    $new = unwrap_spie_paper_title($new);
                }
                if (preg_match('~^(.................+)[\.\?]\s+([IVX]+)\.\s.+$~i', $new, $matches)) {
                    $new = $matches[1];
                    $new_roman = $matches[2];
                } elseif (preg_match('~^([IVX]+)\.[\s\-—]*(.................+)$~iu', $new, $matches)) {
                    $new = $matches[2];
                    $new_roman = $matches[1];
                } else {
                    $new_roman = false;
                }
                foreach (THINGS_THAT_ARE_TITLES as $possible) {
                    if ($template->has($possible)) {
                        $old = $template->get($possible);
                        if (preg_match('~^(.................+)[\.\?]\s+([IVX]+)\.\s.+$~i', $old, $matches)) {
                            $old = $matches[1];
                            $old_roman = $matches[2];
                        } elseif (preg_match('~^([IVX]+)\.[\s\-—]*(.................+)$~iu', $old, $matches)) {
                            $old = $matches[2];
                            $old_roman = $matches[1];
                        } else {
                            $old_roman = false;
                        }
                        if (titles_are_similar($old, $new)) {
                            if ($old_roman && $new_roman) {
                                if ($old_roman === $new_roman) { // If they got roman numeral truncated, then must match
                                    $bad_data = false;
                                    break;
                                }
                            } else {
                                $bad_data = false;
                                break;
                            }
                        }
                    }
                }
                if (isset($crossRef->series_title)) {
                    foreach (THINGS_THAT_ARE_TITLES as $possible) { // Series === series could easily be false positive
                        if ($template->has($possible) && titles_are_similar(preg_replace("~# # # CITATION_BOT_PLACEHOLDER_TEMPLATE \d+ # # #~i", "�", $template->get($possible)), (string) $crossRef->series_title)) {
                            $bad_data = false;
                            break;
                        }
                    }
                }
                if ($bad_data) {
                    report_warning("CrossRef title did not match existing title: doi:" . doi_link($doi));
                    if (isset($crossRef->series_title)) {
                        report_info("Possible new title: " . str_replace("\n", "", echoable((string) $crossRef->series_title)));
                    }
                    if (isset($crossRef->article_title)) {
                        report_info("Possible new title: " . echoable((string) $crossRef->article_title));
                    }
                    foreach (THINGS_THAT_ARE_TITLES as $possible) {
                        if ($template->has($possible)) {
                            report_info("Existing old title: " . echoable(preg_replace("~# # # CITATION_BOT_PLACEHOLDER_TEMPLATE \d+ # # #~i", "�", $template->get($possible))));
                        }
                    }
                    return;
                }
            }
            report_action("Querying CrossRef: doi:" . doi_link($doi));

            if ((string) @$crossRef->volume_title === 'Professional Paper') {
                unset($crossRef->volume_title);
            }
            if ((string) @$crossRef->series_title === 'Professional Paper') {
                unset($crossRef->series_title);
            }
            // Keep the publisher's volume title even when book-title is already set.
            $spie_volume_title = (string) ($crossRef->volume_title ?? '');
            $rest_response = query_crossref_newapi($doi);
            // A rejected REST record can still identify a candidate that requires targeted verification.
            $springer_candidate = springer_lecture_notes_candidate($doi, $crossRef, $rest_response);
            $rest_reports_proceedings = ($rest_response->type ?? null) === 'proceedings-article';
            if ($rest_response !== null && get_object_vars($rest_response) !== []) {
                if (!property_exists($rest_response, 'DOI')) {
                    $rest_response = null;
                } elseif (!is_string($rest_response->DOI) || !doi_metadata_identifiers_match($rest_response->DOI, $doi)) {
                    if (!$template->cookie_absent_rebuild_pending()) {
                        return;
                    }
                    $rest_response = null;
                } elseif (!str_i_same($rest_response->DOI, $doi)) {
                    $rest_response = clone $rest_response;
                    $rest_response->DOI = $doi;
                }
            }
            $crossRefNewAPI = $rest_response ?? new stdClass();
            $crossref_rest_doi = doi_json_scalar($crossRefNewAPI->DOI ?? null) ?? '';
            if (!$is_acm_doi && !$springer_candidate && $template->has('book-title')) {
                unset($crossRef->volume_title);
            }
            $report_title = '';
            if (nist_report_designation($doi) !== '') {
                if ($rest_response === null || verified_nist_report_number($template, $doi, $crossRef, $crossRefNewAPI) === '') {
                    return;
                }
                enrich_nist_report($template, $doi, $crossRef, $crossRefNewAPI);
                $report_title = crossref_openurl_report_title($crossRef);
            }
            $springer_verified = false;
            if ($springer_candidate) {
                if (!in_array($template->wikiname(), ['cite book', 'citation', 'cite web', 'cite journal', 'cite conference'], true)) {
                    report_info('Springer Lecture Notes enrichment declined for this citation template.');
                    return;
                }
                if ($rest_response === null || !crossref_citation_urls_agree($template, $doi)) {
                    report_info('Springer Lecture Notes enrichment declined because a Crossref response or citation link disagrees.');
                    return;
                }
                // Check the original evidence, even if generic import has not established both titles yet.
                if (verified_springer_lecture_notes_series($template, $doi, $crossRef, $crossRefNewAPI, true) === '') {
                    if (!recover_springer_lecture_notes_book($template, $doi, $crossRef, $crossRefNewAPI)) {
                        report_info('Springer Lecture Notes verification declined; not importing unchecked metadata.');
                    }
                    return;
                }
                if ($template->wikiname() === 'cite journal' &&
                    !$template->convert_verified_springer_journal_atomically(
                        (string) $crossRef->article_title, (string) $crossRef->volume_title
                    )) {
                    return;
                }
                $springer_verified = true;
            }
            if (!$expand && !$check_spie_book) {
                // A complete citation only requested the missing book fields.
                enrich_crossref_book_chapter($template, $doi, $crossRefNewAPI, $crossRef);
                return;
            }
            if (rfc_number_from_doi($doi) !== '') {
                if ($rest_response === null || !rfc_crossref_identity_agrees($template, $doi, $crossRef, $crossRefNewAPI)) {
                    return;
                }
                enrich_rfc_from_crossref($template, $doi, $crossRef, $crossRefNewAPI);
                $report_title = crossref_openurl_report_title($crossRef);
            }
            $crossref_type = $crossRefNewAPI->type ?? '';
            $paper_titles = $crossRefNewAPI->title ?? null;
            $rest_paper_title = is_array($paper_titles) && count($paper_titles) === 1 && is_string($paper_titles[0] ?? null) ?
                $paper_titles[0] : '';
            $spie_record = $is_spie_doi ? spie_proceedings_record($doi, $crossRefNewAPI, $crossRef, $spie_volume_title) : null;
            $crossref_volume = (string) $crossRef->volume;
            $record_volume = null;
            $converted_proceedings_journal = false;
            if ($spie_record !== null) {
                $record_volume_title = $spie_record['title'];
                $record_volume = spie_proceedings_volume($template, $doi, $crossRefNewAPI, $crossRef, $spie_record['resource_volume']);
                if ($record_volume === false) {
                    return;
                }
                $crossref_volume = (string) $record_volume;
                $citation_volume = parse_decimal_integer($template->get_without_comments_and_placeholders('volume'));
                if ($template->wikiname() === 'cite journal' && $template->has('title') && $template->has('journal')) {
                    if (
                        ($template->get_without_comments_and_placeholders('volume') !== '' &&
                            ($record_volume === null || $record_volume <= 0 || $citation_volume !== $record_volume)) ||
                        !convert_spie_proceedings_journal($template, $spie_record['paper'], $record_volume_title)
                    ) {
                        return;
                    }
                    $converted_proceedings_journal = true;
                }
            }
            if (!$expand) {
                if ($spie_record !== null && spie_book_titles_match($template, $spie_record['paper'], $spie_record['title'])) {
                    add_spie_proceedings_book_fields(
                        $template, $spie_record['title'], $crossRefNewAPI->publisher ?? null, $record_volume
                    );
                    spie_use_proceedings_locator(
                        $template, $doi, $spie_record['paper'], $spie_record['title'], $spie_record['resource_volume'],
                        $spie_record['submission_pages']
                    );
                }
                spie_add_verified_volume_editors($template, $doi);
                return;
            }
            $preserve_acm_locator = false;
            $crossref_isbn = (string) $crossRef->isbn;
            if ($is_acm_doi && ($rest_reports_proceedings || acm_requires_proceedings_verification($crossRef, $crossRefNewAPI, $doi))) {
                $identity = crossref_proceedings_record_identity($doi, $crossRef, $crossRefNewAPI);
                $openurl_type = (string) ($crossRef->doi['type'] ?? '');
                $cited_isbn = $template->get_without_comments_and_placeholders('isbn');
                $isbn = acm_proceedings_isbn($crossRef, $crossRefNewAPI, $cited_isbn);
                if ($identity === null || $isbn === null || in_array($openurl_type, ['book_title', 'book_content'], true) ||
                    isset($crossRef->journal_title) || isset($crossRef->issue) || property_exists($crossRefNewAPI, 'issue') ||
                    !acm_proceedings_citation_agrees($template, $doi, $identity, $isbn, $crossRefNewAPI) ||
                    !crossref_proceedings_citation_page_aliases_agree($template) ||
                    !crossref_proceedings_volumes_agree($template, $crossRef, $crossRefNewAPI) ||
                    !crossref_proceedings_isbn_evidence_agrees($isbn !== '' ? $isbn : $cited_isbn, $crossRefNewAPI) ||
                    !crossref_proceedings_years_agree($template, $crossRef, $crossRefNewAPI) ||
                    !crossref_proceedings_pages_agree($template, $crossRef, $crossRefNewAPI)) {
                    report_info('ACM proceedings enrichment declined because the records or citation evidence do not agree.');
                    return;
                }
                $crossref_isbn = $isbn;
                $preserve_acm_locator = !$template->blank_other_than_comments([...CROSSREF_PROCEEDINGS_CITATION_LOCATORS, 'article-number']);
                if ($template->wikiname() === 'cite journal') {
                    $converted_proceedings_journal = $template->convert_verified_acm_proceedings_atomically(
                        $identity['paper'], $identity['volume'], $isbn
                    );
                    if (!$converted_proceedings_journal) {
                        enrich_declined_crossref_proceedings($template, $doi, $crossRef, $crossRefNewAPI);
                        return;
                    }
                } elseif (($template->has('journal') || $template->has('CITATION_BOT_PLACEHOLDER_journal')) &&
                    ($template->has('title') || $template->has('CITATION_BOT_PLACEHOLDER_title'))) {
                    report_info('ACM proceedings enrichment declined because this template retains periodical fields.');
                    return;
                }
            }
            // Keep the OpenURL volume title through ACM verification. The supplied book-title takes precedence on import.
            if ($is_acm_doi && $template->has('book-title')) {
                unset($crossRef->volume_title);
            }
            $journal_title = $converted_proceedings_journal ? '' : (string) $crossRef->journal_title;
            if (
                ($crossref_type === 'journal-article' || ($crossref_type === '' && $journal_title !== '')) &&
                conference_citation_conflicts_with_journal($template, $journal_title)
            ) {
                $template->conflicting_journal_doi = $doi;
                report_warning("Journal DOI does not match the cited proceedings: " . doi_link($doi));
                return;
            }
            if (acl_anthology_paper_doi($doi) && $template->wikiname() === 'cite journal' &&
                ($rest_reports_proceedings || (isset($crossRef->volume_title) && !isset($crossRef->journal_title)))) {
                if (!acl_citation_dates_valid($template) || !acl_citation_urls_agree($template, $doi) ||
                    !crossref_proceedings_citation_page_aliases_agree($template, false)) {
                    return;
                }
                if (count($crossRef->isbn) === 0) {
                    convert_acl_isbnless_proceedings($template, $doi, $crossRef, $crossRefNewAPI);
                    // Do not fall through to generic import after a failed verification.
                    return;
                }
            }
            if ($template->wikiname() === 'cite journal' && !$is_spie_doi && !$is_acm_doi &&
                ($template->has('journal') || $template->has('CITATION_BOT_PLACEHOLDER_journal')) &&
                ($template->has('title') || $template->has('CITATION_BOT_PLACEHOLDER_title')) &&
                ((isset($crossRef->volume_title) && isset($crossRef->isbn) && !isset($crossRef->journal_title)) ||
                    ($rest_reports_proceedings && (isset($crossRef->volume_title) || isset($crossRef->isbn))))) {
                $verified = verified_crossref_book_proceedings($template, $doi, $crossRef, $crossRefNewAPI);
                if ($verified === null || !$template->convert_verified_proceedings_atomically(
                    $verified['paper'], $verified['volume'], $verified['isbn']
                )) {
                    // Only fill independently checked missing locators. Never import
                    // book fields (especially ISBN) into a remaining periodical.
                    enrich_declined_crossref_proceedings($template, $doi, $crossRef, $crossRefNewAPI);
                    return;
                }
                $converted_proceedings_journal = true;
                $journal_title = '';
            }
            // A verified Springer chapter is not a journal review, even when
            // the citation still stores its paper title in the title field.
            if (!$springer_verified && isCrossRefReviewConfusion($template, $crossRefNewAPI, $doi)) {
                report_info("Book review confusion rejected for doi:" . doi_link($doi) . " — not adding journal metadata to book citation");
                return;
            }
            if ($rest_paper_title !== '') {
                $new_title = $rest_paper_title;
                if (conference_doi($doi) && isset($crossRefNewAPI->subtitle[0]) && mb_strlen((string) $crossRefNewAPI->subtitle[0]) > 4) {
                    $new_title .= ": " . (string) $crossRefNewAPI->subtitle[0];
                }
                $new_title = str_ireplace(['<i>', '</i>', '</i> :', '  '], [' <i>', '</i> ', '</i>:', ' '], $new_title);
                $template->accept_cookie_absent_doi_metadata($crossref_rest_doi, $new_title);
            } else {
                $new_title = '';
            }
            // Check if this is a book chapter based on DOI type from the new API
            $doi_type = isset($crossRefNewAPI->type) ? (string) $crossRefNewAPI->type : '';
            $is_book_chapter = ($doi_type === 'book-chapter' || $doi_type === 'chapter' || $doi_type === 'book-section');
            $work_aliases_are_blank = $template->blank(WORK_ALIASES);
            if ($work_aliases_are_blank) {
                foreach (WORK_ALIASES as $work_alias) {
                    if ($template->has('CITATION_BOT_PLACEHOLDER_' . $work_alias) && !$template->blank('CITATION_BOT_PLACEHOLDER_' . $work_alias)) {
                        $work_aliases_are_blank = false;
                        break;
                    }
                }
            }
            if ($springer_verified && $template->wikiname() === 'cite conference') {
                if ($template->blank_other_than_comments('title')) {
                    $paper_title = wikify_external_text(restore_italics((string) $crossRef->article_title));
                    if ($paper_title !== '') {
                        $template->add('title', $paper_title);
                    }
                }
                if ($template->blank_other_than_comments('book-title')) {
                    $book_title = wikify_external_text((string) $crossRef->volume_title);
                    if ($book_title !== '') {
                        $template->add('book-title', $book_title);
                    }
                }
            } elseif ($report_title !== '' && (string) ($crossRef->doi['type'] ?? '') === 'report-paper_title') {
                // A report-level title in OpenURL is the work itself, not a book container.
                $template->add_if_new('title', restore_italics($report_title), 'crossref');
            } elseif ($crossRef->volume_title && ($work_aliases_are_blank || $template->wikiname() === 'cite book' || ($is_book_chapter && !in_array($template->wikiname(), NO_CHAPTER_ADD, true)))) {
                if (mb_strtolower($template->get('title')) === mb_strtolower((string) $crossRef->article_title)) {
                    // title= already holds the article title: rename it to chapter= for most templates,
                    // but for cite encyclopedia/encyclopaedia prefer keeping title= and do not add a
                    // duplicate chapter= — so we do nothing for those templates.
                    // News-family templates ignore chapter= with no repair path, so skip them too.
                    if (!in_array($template->wikiname(), ['cite encyclopedia', 'cite encyclopaedia', 'cite news', 'cite magazine', 'cite press release'], true)) {
                        if ($template->has('contribution') || $template->has('contribution-url') || $template->has('article') || $template->has('entry') || $template->has('section')) {
                            // a chapter alias already fills the role; skip rename to avoid CS1 alias conflict
                        } else {
                            $template->rename('title', 'chapter');
                        }
                    }
                } else {
                    if ($new_title !== '' && $crossRef->article_title) {
                        $template->add_if_new('chapter', $new_title, 'crossref');
                    } else {
                        $template->add_if_new('chapter', restore_italics((string) $crossRef->article_title), 'crossref');
                    }
                }
                $template->add_if_new('title', restore_italics((string) $crossRef->volume_title), 'crossref'); // add_if_new will wikify title and sanitize the string
            } else {
                if ($new_title !== '' && $crossRef->article_title) {
                    $template->add_if_new('title', $new_title, 'crossref');
                } else {
                    $template->add_if_new('title', restore_italics((string) $crossRef->article_title), 'crossref');
                }
            }
            $spie_book_fields = $spie_record !== null && ($template->wikiname() === 'cite book' ||
                ($work_aliases_are_blank && $template->has('chapter')));
            if ($spie_record !== null && $spie_book_fields) {
                add_spie_proceedings_book_fields(
                    $template, $spie_record['title'], $crossRefNewAPI->publisher ?? null, $record_volume
                );
            } elseif ($springer_verified) {
                // Both original evidence and the resulting chapter/book titles must agree.
                enrich_springer_lecture_notes($template, $doi, $crossRef, $crossRefNewAPI);
            } elseif (!$springer_candidate) {
                $template->add_if_new('series', (string) $crossRef->series_title, 'crossref');
            }
            $publication_year = crossref_openurl_publication_year($template, $crossRef);
            if ($publication_year !== '' && (mb_strpos($doi, '10.7817/jameroriesoci') === false || $publication_year !== '2021')) {
                // 10.7817/jameroriesoci "re-published" everything in 2021.
                $template->add_if_new('year', $publication_year, 'crossref');
            }
            if ($template->blank(['editor', 'editor1', 'editor-last', 'editor1-last', 'editor-last1']) // If editors present, authors may not be desired
                    && $crossRef->contributors->contributor
                ) {
                $au_i = 0;
                $ed_i = 0;
                // Check to see whether a single author is already set
                // This might be, for example, a collaboration
                $existing_author = $template->first_author();
                $add_authors = $existing_author === '' || author_is_human($existing_author);

                foreach ($crossRef->contributors->contributor as $author) {
                    if (mb_strtoupper((string) $author->surname) === '&NA;') {
                        break; // No Author, leave loop now!  Have only seen upper-case in the wild
                    }
                    if ((string) $author["contributor_role"] === 'editor') {
                        ++$ed_i;
                        $ed_i_str = (string) $ed_i;
                        if ($ed_i < 31 && !isset($crossRef->journal_title)) {
                            $template->add_if_new("editor-last" . $ed_i_str, format_surname((string) $author->surname), 'crossref');
                            $template->add_if_new("editor-first" . $ed_i_str, format_forename((string) $author->given_name), 'crossref');
                        }
                    } elseif ((string) $author['contributor_role'] === 'author' && $add_authors) {
                        ++$au_i;
                        $au_i_str = (string) $au_i;
                        if ((string) $author->surname === 'Editor' && (string) $author->given_name === 'The') {
                            $template->add_if_new("author" . $au_i_str, 'The Editor', 'crossref');
                        } else {
                            $template->add_if_new("last" . $au_i_str, format_surname((string) $author->surname), 'crossref');
                            $template->add_if_new("first" . $au_i_str, format_forename((string) $author->given_name), 'crossref');
                        }
                    }
                }
            }
            enrich_crossref_book_chapter($template, $doi, $crossRefNewAPI, $crossRef);
            // A verified Springer edition pair does not identify an ISBN to insert.
            if (!$springer_verified || count($crossRef->isbn) === 1) {
                $template->add_if_new('isbn', $crossref_isbn, 'crossref');
            }
            $template->add_if_new('journal', $journal_title, 'crossref'); // add_if_new will format the title
            $crossref_volume_number = parse_decimal_integer_prefix($crossref_volume);
            if (!$spie_book_fields && $crossref_volume_number !== null && $crossref_volume_number > 0) {
                $template->add_if_new('volume', $crossref_volume, 'crossref');
            }
            $crossref_issue = $converted_proceedings_journal ? '' : (string) $crossRef->issue;
            $crossref_issue_number = parse_decimal_integer_prefix($crossref_issue);
            if (mb_strpos($crossref_issue, '-') > 0 || ($crossref_issue_number !== null && $crossref_issue_number > 1)) {
                // "1" may refer to a journal without issue numbers,
                //  e.g. 10.1146/annurev.fl.23.010191.001111, as well as a genuine issue 1.    Best ignore.
                if (should_skip_crossref_issue_as_volume_match($doi, (string) $crossRef->volume, $crossref_issue, $template->get_without_comments_and_placeholders('volume'))) {
                    report_warning("CrossRef issue matches existing volume with no record volume; skipping issue for DOI: " . echoable($doi));
                } else {
                    $template->add_if_new('issue', $crossref_issue, 'crossref');
                }
            }
            $preserve_spie_locator = $spie_record !== null && spie_use_proceedings_locator(
                $template, $doi, $spie_record['paper'], $spie_record['title'], $spie_record['resource_volume'],
                $spie_record['submission_pages']
            );
            if (!$preserve_acm_locator && !$preserve_spie_locator && $template->blank("page") &&
                !whole_book_supplies_chapter_pages($template, $doi_type)) {
                if ($crossRef->last_page && (strcmp((string) $crossRef->first_page, (string) $crossRef->last_page) !== 0)) {
                    if (mb_strpos((string) $crossRef->first_page . (string) $crossRef->last_page, '-') === false) { // Very rarely get stuff like volume/issue/year added to pages
                        $template->add_if_new("pages", $crossRef->first_page . "-" . $crossRef->last_page, 'crossref'); //replaced by an endash later in script
                    }
                } else {
                    if (mb_strpos((string) $crossRef->first_page, '-') === false) { // Very rarely get stuff like volume/issue/year added to pages
                        $template->add_if_new("pages", (string) $crossRef->first_page, 'crossref');
                    }
                }
            }
            if (!$preserve_acm_locator && !$preserve_spie_locator && isset($crossRefNewAPI->{"article-number"})) {
                $article_number = (string) $crossRefNewAPI->{"article-number"};
                // AIP can deposit internal CMS identifiers instead of published article numbers.
                if (!str_starts_with($doi, '10.1063/') ||
                    !preg_match('~\A(?:[0-9a-f]{32}|[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})\z~i', mb_trim($article_number))) {
                    $template->add_if_new("article-number", $article_number);
                }
            }
        } else {
            $rest = null;
            if ($check_spie_book && !$expand && ($rest = query_crossref_newapi($doi)) !== null) {
                $spie_record = spie_proceedings_record($doi, $rest);
                if ($spie_record !== null && spie_book_titles_match($template, $spie_record['paper'], $spie_record['title'])) {
                    $record_volume = spie_proceedings_volume($template, $doi, $rest, null, $spie_record['resource_volume']);
                    if ($record_volume !== false) {
                        add_spie_proceedings_book_fields($template, $spie_record['title'], $rest->publisher ?? null, $record_volume);
                        spie_use_proceedings_locator(
                            $template, $doi, $spie_record['paper'], $spie_record['title'], $spie_record['resource_volume'], true
                        );
                    }
                    return;
                }
            }
            if ($check_book_chapter && !$is_acm_doi && $template->get_without_comments_and_placeholders('isbn') !== '') {
                // With a cited ISBN, REST can independently verify an ordinary chapter.
                $chapter = $check_spie_book && !$expand ? $rest : query_crossref_newapi($doi);
                if ($chapter !== null && springer_rest_series($chapter->{'container-title'} ?? null) === '') {
                    enrich_crossref_book_chapter($template, $doi, $chapter);
                }
            }
            if ($expand) {
                report_info("No CrossRef record found for doi '" . echoable($doi) . "'");
                expand_doi_with_dx($template, $doi);
            }
        }
    }
    spie_add_verified_volume_editors($template, $doi, $spie_volume_title);
    return;
}

function crossref_book_chapter_missing_editors(Template $template): bool {
    return !$template->had_initial_editor() && !$template->has_any_editor_parameter() &&
        !$template->has_any_editor_link_or_mask_parameter();
}

function crossref_book_chapter_needs_metadata(Template $template): bool {
    return $template->wikiname() === 'cite book' && $template->has('title') && $template->has('chapter') &&
        ($template->blank('publisher') || $template->blank(LOCATIONS_AND_SUCH) ||
            crossref_book_chapter_missing_editors($template));
}

/** Match a single deposited title, allowing straight and typographic apostrophes. */
function crossref_book_chapter_title_matches(string $cited, mixed $titles): bool {
    return is_array($titles) && count($titles) === 1 && is_string($titles[0] ?? null) &&
        crossref_proceedings_titles_match(str_replace('’', "'", $cited), str_replace('’', "'", $titles[0]));
}

/** Fill missing book fields from a chapter that agrees with the existing citation. */
function enrich_crossref_book_chapter(Template $template, string $doi, object $chapter, ?SimpleXMLElement $openurl = null): void {
    if (!crossref_book_chapter_needs_metadata($template) || ($chapter->type ?? null) !== 'book-chapter' ||
        !is_string($chapter->DOI ?? null) || !doi_metadata_identifiers_match($chapter->DOI, $doi) ||
        !crossref_book_chapter_title_matches($template->get_without_comments_and_placeholders('chapter'), $chapter->title ?? null) ||
        !crossref_book_chapter_title_matches($template->get_without_comments_and_placeholders('title'), $chapter->{'container-title'} ?? null) ||
        !$template->blank_other_than_comments(array_diff(CHAPTER_ALIASES_AND_SCRIPT, ['chapter'])) ||
        !$template->blank_other_than_comments(array_diff(ISBN_ALIASES, ['isbn'])) ||
        !crossref_citation_urls_agree($template, $doi)) {
        return;
    }
    if ($openurl !== null) {
        $deposited_titles = [
            [(string) ($openurl->article_title ?? ''), $chapter->title ?? null],
            [(string) ($openurl->volume_title ?? ''), $chapter->{'container-title'} ?? null],
        ];
        foreach ($deposited_titles as [$openurl_title, $rest_titles]) {
            if (mb_trim($openurl_title) !== '' && !crossref_book_chapter_title_matches($openurl_title, $rest_titles)) {
                return;
            }
        }
    }
    $isbn = $template->get_without_comments_and_placeholders('isbn');
    if (($isbn !== '' && !isset($chapter->ISBN)) || !crossref_proceedings_isbn_evidence_agrees($isbn, $chapter)) {
        return;
    }
    $publisher = is_string($chapter->publisher ?? null) ? mb_trim($chapter->publisher) : '';
    $cited_publisher = $template->get_without_comments_and_placeholders('publisher');
    if ($template->blank(LOCATIONS_AND_SUCH) && is_string($chapter->{'publisher-location'} ?? null)) {
        // The publisher importer shortens Springer imprints to "Springer".
        $publisher_matches = $publisher !== '' && (str_i_same($cited_publisher, $publisher) ||
            (str_i_same($cited_publisher, 'Springer') && str_starts_with(mb_strtolower($publisher), 'springer ')));
        if (!$template->has('publisher') || $publisher_matches) {
            $template->add_if_new('location', $chapter->{'publisher-location'}, 'crossref', verified_publisher_location: $publisher_matches);
        }
    }
    if ($template->blank('publisher') && $publisher !== '') {
        $template->add_if_new('publisher', $publisher, 'crossref');
    }
    if (crossref_book_chapter_missing_editors($template)) {
        add_crossref_parent_book_editors($template, $doi, $chapter, $isbn);
    }
}

/** Follow only an explicit, unambiguous Crossref link to the parent volume. */
function add_crossref_parent_book_editors(Template $template, string $doi, object $chapter, string $isbn): void {
    $relations = $chapter->relation->{'is-part-of'} ?? null;
    if (!is_array($relations) || count($relations) !== 1 || !is_object($relations[0] ?? null) ||
        ($relations[0]->{'id-type'} ?? null) !== 'doi' || !is_string($relations[0]->id ?? null) ||
        !is_array($chapter->ISBN ?? null) || $chapter->ISBN === []) {
        return;
    }
    $parent_doi = citation_link_doi($relations[0]->id) ?? $relations[0]->id;
    if (!is_string($parent_doi) || !doi_valid($parent_doi) || doi_metadata_identifiers_match($parent_doi, $doi)) {
        return;
    }
    $parent = query_crossref_newapi($parent_doi);
    if ($parent === null || !is_string($parent->DOI ?? null) || !doi_metadata_identifiers_match($parent->DOI, $parent_doi) ||
        !in_array($parent->type ?? null, ['book', 'edited-book', 'monograph', 'reference-book', 'proceedings'], true) ||
        !crossref_book_chapter_title_matches($template->get_without_comments_and_placeholders('title'), $parent->title ?? null) ||
        !is_array($parent->ISBN ?? null) || !crossref_proceedings_isbn_evidence_agrees($isbn, $parent) ||
        array_intersect(array_map('crossref_proceedings_isbn_key', $chapter->ISBN),
            array_map('crossref_proceedings_isbn_key', $parent->ISBN)) === []) {
        return;
    }
    $editors = $parent->editor ?? null;
    if (!is_array($editors) || !array_is_list($editors) || count($editors) > 30) {
        return;
    }
    $fields = [];
    foreach ($editors as $index => $editor) {
        if (!is_object($editor) || !is_string($editor->family ?? null) ||
            !is_string($editor->given ?? '') || !is_string($editor->suffix ?? '')) {
            return;
        }
        // Preserve the spelling in the volume record, including internal capitals.
        $family = clean_up_last_names(decode_name_entities($editor->family));
        $given = clean_up_first_names(decode_name_entities($editor->given ?? ''));
        $suffix = clean_up_last_names(decode_name_entities($editor->suffix ?? ''));
        if ($family === '' || in_array(mb_strtolower(mb_trim($given . ' ' . $family)), BAD_AUTHORS, true)) {
            return;
        }
        $number = (string) ($index + 1);
        $fields['editor-last' . $number] = mb_trim($family . ' ' . $suffix);
        if ($given !== '') {
            $fields['editor-first' . $number] = $given;
        }
    }
    $template->add_editor_fields_atomically($fields, 'crossref');
}

/** Fetch the Crossref deposit for fields omitted by OpenURL and REST. */
function query_crossref_unixref(string $doi): ?SimpleXMLElement {
    static $ch = null;
    if ($ch === null) {
        $ch = bot_curl_init(1.0, [CURLOPT_USERAGENT => BOT_CROSSREF_USER_AGENT], 1024 * 1024);
    }
    /** @psalm-taint-escape file */
    $resolver_url = 'https://api.crossref.org/works/' . doi_encode($doi) .
        '/transform/application/vnd.crossref.unixref+xml?mailto=' . CROSSREFUSERNAME;
    curl_setopt($ch, CURLOPT_URL, $resolver_url);
    return parse_crossref_xml_response(bot_curl_exec($ch));
}

function query_crossref_standard_xml(string $doi): ?SimpleXMLElement {
    return query_crossref_unixref($doi);
}

/** Count XML children without narrowing SimpleXMLElement to Countable in static analysis. */
function crossref_standard_xml_count(?SimpleXMLElement $element): int {
    return $element === null ? 0 : $element->count();
}

/** @return array{chapter: string, designator: string, variant: string, publisher: string, isbn: string, year?: string, date_valid?: bool}|null */
function parse_crossref_standard_metadata(?SimpleXMLElement $xml, string $doi): ?array {
    if ($doi === '' || $xml === null || $xml->getName() !== 'doi_records' || crossref_standard_xml_count($xml->doi_record) !== 1 ||
        crossref_standard_xml_count($xml->doi_record->crossref) !== 1 || crossref_standard_xml_count($xml->doi_record->crossref->standard) !== 1) {
        return null;
    }
    $metadata = $xml->doi_record->crossref->standard->standard_metadata ?? null;
    if (!$metadata instanceof SimpleXMLElement || $metadata->count() !== 1 || crossref_standard_xml_count($metadata->doi_data) !== 1 || crossref_standard_xml_count($metadata->doi_data->doi) !== 1 ||
        !str_i_same(mb_trim((string) $metadata->doi_data->doi), $doi) || crossref_standard_xml_count($metadata->titles) !== 1 ||
        crossref_standard_xml_count($metadata->titles->title) !== 1 || crossref_standard_xml_count($metadata->designators) !== 1 ||
        crossref_standard_xml_count($metadata->designators->std_as_published) !== 1) {
        return null;
    }
    $as_published = $metadata->designators->std_as_published ?? null;
    if (!$as_published instanceof SimpleXMLElement || crossref_standard_xml_count($as_published->std_designator) !== 1 || crossref_standard_xml_count($as_published->std_variant_form) > 1 ||
        crossref_standard_xml_count($metadata->publisher) > 1 || (isset($metadata->publisher) && crossref_standard_xml_count($metadata->publisher->publisher_name) > 1)) {
        return null;
    }
    $chapter = mb_trim((string) $metadata->titles->title);
    $designator = mb_trim((string) $as_published->std_designator);
    if (!crossref_proceedings_title_valid($chapter) || preg_match('~\A[\p{L}\d][\p{L}\d .:/+()_-]*\z~u', $designator) !== 1 ||
        preg_match('~\d~', $designator) !== 1 || !crossref_standard_balanced_parentheses($designator)) {
        return null;
    }
    $isbns = [];
    foreach ($metadata->isbn as $candidate) {
        $isbn = mb_trim((string) $candidate);
        if (crossref_proceedings_isbn_allowed($isbn)) {
            $isbns[crossref_proceedings_isbn_key($isbn)] = $isbn;
        } else {
            $isbns = [];
            break;
        }
    }
    // Do not select an edition from multiple distinct ISBNs.
    $isbn = count($isbns) === 1 ? array_values($isbns)[0] : '';
    // Unixref standards can deposit an approval date instead of a publication date.
    $years = [];
    $date_valid = true;
    foreach (['publication_date', 'approval_date'] as $field) {
        $date = $metadata->{$field} ?? null;
        if ($date === null || $date->count() === 0) {
            continue;
        }
        if ($date->count() !== 1 || crossref_standard_xml_count($date->year) !== 1) {
            $date_valid = false;
            $years = [];
            break;
        }
        $candidate_year = (string) $date->year;
        if (preg_match('~\A[12][0-9]{3}\z~', $candidate_year) !== 1 || (int) $candidate_year > (int) date('Y') + 2) {
            $date_valid = false;
            $years = [];
            break;
        }
        $month = (string) $date->month;
        $day = (string) $date->day;
        if (crossref_standard_xml_count($date->month) > 1 || crossref_standard_xml_count($date->day) > 1 ||
            (isset($date->month) && preg_match('~\A[0-9]{1,2}\z~', $month) !== 1) ||
            (isset($date->day) && ($month === '' || preg_match('~\A[0-9]{1,2}\z~', $day) !== 1)) ||
            !checkdate($month === '' ? 1 : (int) $month, $day === '' ? 1 : (int) $day, (int) $candidate_year)) {
            $date_valid = false;
            $years = [];
            break;
        }
        $years[] = $candidate_year;
    }
    $year = count(array_unique($years)) === 1 ? ($years[0] ?? '') : '';
    return [
        'chapter' => $chapter,
        'designator' => $designator,
        'variant' => mb_trim((string) $as_published->std_variant_form),
        'publisher' => mb_trim((string) ($metadata->publisher->publisher_name ?? '')),
        'isbn' => $isbn,
        'year' => $year,
        'date_valid' => $date_valid && count(array_unique($years)) <= 1,
    ];
}

/** Reject a premature closing parenthesis even when total counts agree. */
function crossref_standard_balanced_parentheses(string $value): bool {
    $depth = 0;
    foreach (mb_str_split($value) as $character) {
        if ($character === '(') {
            ++$depth;
        } elseif ($character === ')' && --$depth < 0) {
            return false;
        }
    }
    return $depth === 0;
}

/** @return array{chapter: string, designation: string, title: string, publisher: string, isbn: string, year?: string}|null */
function query_ieee_standard(string $doi): ?array {
    return format_ieee_standard_metadata(parse_crossref_standard_metadata(query_crossref_standard_xml($doi), $doi));
}

/**
 * @param array{chapter: string, designator: string, variant: string, publisher: string, isbn: string, year?: string, date_valid?: bool}|null $record
 * @return array{chapter: string, designation: string, title: string, publisher: string, isbn: string, year?: string}|null
 */
function format_ieee_standard_metadata(?array $record): ?array {
    if ($record === null || ($record['date_valid'] ?? true) === false ||
        !in_array(mb_strtolower($record['publisher']), ['', 'ieee', 'institute of electrical and electronics engineers',
            'the institute of electrical and electronics engineers', 'the institute of electrical and electronics engineers, inc.'], true) ||
        !crossref_proceedings_title_valid($record['chapter'])) {
        return null;
    }
    $designator = $record['designator'];
    $designation = mb_stripos($designator, 'IEEE ') === 0 ? $designator : 'IEEE Std ' . $designator;
    $variant = $record['variant'];
    // IEEE sometimes deposits a variant truncated in the middle of its revision history.
    $title = $designation;
    if (preg_match('~\A' . preg_quote($designation, '~') . ' \([^{}|<>]+\)\z~iu', $variant) === 1 &&
        crossref_standard_balanced_parentheses($variant)) {
        $title = $variant;
    }
    return [
        'chapter' => $record['chapter'],
        'designation' => $designation,
        'title' => sanitize_string($title),
        'publisher' => $record['publisher'],
        'isbn' => $record['isbn'],
        'year' => $record['year'] ?? '',
    ];
}

/** Reject malformed numeric calendar dates without reinterpreting textual citation dates. */
function crossref_standard_calendar_date_valid(string $value): bool {
    if (preg_match('~\A([1-9][0-9]{3})[-/]~', $value) !== 1) {
        return true;
    }
    if (preg_match('~\A([1-9][0-9]{3})[-/]([0-9]{1,2})(?:[-/]([0-9]{1,2}))?\z~', $value, $parts) !== 1) {
        return false;
    }
    return checkdate((int) $parts[2], (int) ($parts[3] ?? '1'), (int) $parts[1]);
}

/** Do not enrich a citation that already contains an impossible numeric date. */
function crossref_standard_citation_dates_valid(Template $template): bool {
    foreach (['date', 'year', 'publication-date', 'CITATION_BOT_PLACEHOLDER_date', 'CITATION_BOT_PLACEHOLDER_year'] as $field) {
        if (!crossref_standard_calendar_date_valid($template->get_without_comments_and_placeholders($field))) {
            return false;
        }
    }
    return true;
}

/** Return a normalized article number, null for an unrelated URL, or false for an ambiguous IEEE destination. */
function ieee_xplore_document_identifier(string $url): string|false|null {
    $url = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (str_starts_with($url, '//')) {
        $url = 'https:' . $url;
    }
    $parts = parse_url($url);
    if ($parts === false) {
        return preg_match('~\Ahttps?://ieeexplore\.ieee\.org\.?(?=[:/?#]|\z)~i', $url) === 1 ? false : null;
    }
    $scheme = mb_strtolower($parts['scheme'] ?? '');
    if (!in_array($scheme, ['http', 'https'], true) ||
        mb_rtrim(mb_strtolower($parts['host'] ?? ''), '.') !== 'ieeexplore.ieee.org') {
        return null;
    }
    $raw_path = $parts['path'] ?? '';
    $path = rawurldecode($raw_path);
    // Recognize encoded identity routes but do not guess how the server normalizes them.
    $document = preg_match('~\A/(?:abstract/)?document(?:/|\z)~i', $path) === 1;
    $legacy_id_route = str_starts_with(mb_strtolower($path), '/arnumber=');
    $query_route = preg_match('~\A/(?:stamp/stamp\.jsp|stamppdf/getpdf\.jsp|stamp\.jsp|xpl/articleDetails\.jsp|xpls?/(?:free)?abs_all\.jsp)(?=/|\z)~i',
        $path, $route) === 1;
    if (!$document && !$legacy_id_route && !$query_route) {
        return null;
    }
    if ($raw_path !== $path || isset($parts['user']) || isset($parts['pass']) ||
        (isset($parts['port']) && $parts['port'] !== ($scheme === 'https' ? 443 : 80))) {
        return false;
    }
    if ($document) {
        if (preg_match('~\A/(?:abstract/)?document/([0-9]+)(?:/|\z)~i', $path, $matches) !== 1 ||
            preg_match('~(?:/\.{1,2}(?:/|\z)|[\\\\;])~', $path) === 1) {
            return false;
        }
        $id = mb_ltrim($matches[1], '0');
        if ($id === '') {
            return false;
        }
    } elseif ($legacy_id_route) {
        if (preg_match('~\A/arnumber=([0-9]+)/?\z~i', $path, $matches) !== 1) {
            return false;
        }
        $id = mb_ltrim($matches[1], '0');
        if ($id === '') {
            return false;
        }
    } elseif ($path !== ($route[0] ?? '')) {
        return false;
    } else {
        // Query-only routes get their first identifier from arnumber.
        $id = null;
    }

    // Do not use parse_str(): a later duplicate can hide a conflicting identifier.
    $query = $parts['query'] ?? '';
    if (str_contains($query, ';')) {
        return false;
    }
    foreach (explode('&', $query) as $parameter) {
        $pair = explode('=', $parameter, 2);
        $key = mb_strtolower(rawurldecode($pair[0]));
        if (str_starts_with($key, 'arnumber[')) {
            return false;
        }
        if ($key !== 'arnumber') {
            continue;
        }
        $value = rawurldecode($pair[1] ?? '');
        if (preg_match('~\A[0-9]+\z~', $value) !== 1) {
            return false;
        }
        $value = mb_ltrim($value, '0');
        if ($value === '' || ($id !== null && $id !== $value)) {
            return false;
        }
        $id = $value;
    }
    return $id ?? false;
}

/**
 * Parse a known publisher URL without losing duplicate selectors or decoding a path twice.
 * @param string $url
 * @param list<string> $hosts
 * @return array{host: string, path: string, query: string}|false|null
 */
function citation_publisher_url(string $url, array $hosts): array|false|null {
    $url = html_entity_decode(mb_trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (str_starts_with($url, '//')) {
        $url = 'https:' . $url;
    }
    $parts = parse_url($url);
    if ($parts === false) {
        foreach ($hosts as $host) {
            if (preg_match('~\Ahttps?://' . preg_quote($host, '~') . '\.?(?=[:/?#]|\z)~i', $url) === 1) {
                return false;
            }
        }
        return null;
    }
    $host = mb_rtrim(mb_strtolower($parts['host'] ?? ''), '.');
    if (!in_array($host, $hosts, true)) {
        return null;
    }
    $scheme = mb_strtolower($parts['scheme'] ?? '');
    $raw_path = $parts['path'] ?? '';
    $path = rawurldecode($raw_path);
    if (!in_array($scheme, ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass']) ||
        (isset($parts['port']) && $parts['port'] !== ($scheme === 'https' ? 443 : 80)) ||
        preg_match('~%(?![0-9a-f]{2})~i', $raw_path) === 1 ||
        preg_match('~[\x00-\x20\x7f\\\\]|(?:^|/)\.{1,2}(?:/|$)~', $path) === 1) {
        return false;
    }
    return ['host' => $host, 'path' => $path, 'query' => $parts['query'] ?? ''];
}

/** Extract a DOI from a known resolver or publisher path. */
function citation_link_doi(string $url): string|false|null {
    $parts = citation_publisher_url($url, ['doi.org', 'dx.doi.org']);
    if (!is_array($parts)) {
        return $parts;
    }
    return preg_match('~\A/(10\.[0-9]{4,}/.+)\z~i', $parts['path'], $match) === 1 ? $match[1] : false;
}

/** @return list<string> */
function crossref_citation_identity_urls(Template $template): array {
    $urls = [];
    foreach (['url', 'conference-url', 'conferenceurl', ...CHAPTER_URL_ALIASES] as $field) {
        $urls[] = $template->get_without_comments_and_placeholders($field);
        array_push($urls, ...$template->cookie_absent_original_values($field));
    }
    return $urls;
}

/** Check comparable identifiers in supplied DOI and publisher links. */
function crossref_citation_urls_agree(Template $template, string $doi, string $related_doi = ''): bool {
    $is_acm = str_starts_with(mb_strtolower($doi), '10.1145/');
    $is_astm = astm_standard_candidate($doi);
    $is_ieee = ieee_standard_doi($doi);
    $is_springer = str_starts_with(mb_strtolower($doi), '10.1007/');
    $is_nist = nist_report_designation($doi) !== '';
    foreach (crossref_citation_identity_urls($template) as $url) {
        $linked_doi = citation_link_doi($url);
        if ($linked_doi === false || ($linked_doi !== null &&
            !str_i_same($linked_doi, doi_decode_transport($doi)) && !str_i_same($linked_doi, doi_decode_transport($related_doi)))) {
            return false;
        }
        if ($is_acm && !acm_citation_url_agrees($url, $doi)) {
            return false;
        }
        if ($is_springer) {
            $chapter = springer_chapter_url_doi($url);
            if ($chapter === false || ($chapter !== null && !str_i_same($chapter, $doi))) {
                return false;
            }
        }
        if ($is_ieee) {
            $document = ieee_xplore_document_identifier($url);
            if ($document === false || ($document !== null && !str_ends_with($doi, '.' . $document))) {
                return false;
            }
        }
        if ($is_astm) {
            $designation = astm_url_designation($url);
            if ($designation === false || ($designation !== null && !astm_standard_designation_matches_doi($designation, $doi))) {
                return false;
            }
        }
        if ($is_nist) {
            $report = nist_report_url_doi($url);
            if ($report === false || ($report !== null && !str_i_same($report, $doi))) {
                return false;
            }
        }
    }
    return true;
}

function astm_url_designation(string $url): string|false|null {
    $parts = citation_publisher_url($url, ['astm.org', 'www.astm.org', 'store.astm.org']);
    if (!is_array($parts)) {
        return $parts;
    }
    $path = $parts['path'];
    if (preg_match('~\A/(?:standards/)?([a-z][a-z0-9_]*-[0-9]{2}[a-z0-9]*)\.html\z~i', $path, $match) === 1) {
        return $match[1];
    }
    return preg_match('~\A/(?:standards/)?[a-z][a-z0-9_]*-[0-9]~i', $path) === 1 ? false : null;
}

/** A native Springer chapter page or PDF is a separate assertion of chapter identity. */
function springer_chapter_url_doi(string $url): string|false|null {
    $parts = citation_publisher_url($url, ['link.springer.com', 'rd.springer.com', 'link.springernature.com']);
    if (!is_array($parts)) {
        return $parts;
    }
    $path = $parts['path'];
    if (preg_match('~\A/(?|chapter/(10\.[0-9]{4,}/[^/]+)(?:/fulltext\.html)?/?|content/pdf/(10\.[0-9]{4,}/[^/]+)\.pdf)\z~i', $path, $match) === 1) {
        return $match[1];
    }
    return preg_match('~\A/(?:chapter|content/pdf)(?:/|\z)~i', $path) === 1 ? false : null;
}

/** Compare current DOI paths and legacy article selectors without guessing from nonnumeric DOI suffixes. */
function acm_citation_url_agrees(string $url, string $doi): bool {
    $parts = citation_publisher_url($url, ['dl.acm.org', 'portal.acm.org']);
    if (!is_array($parts)) {
        return $parts === null;
    }
    $path = $parts['path'];
    if (preg_match('~\A/doi(?:/|\z)~i', $path) === 1) {
        return preg_match('~\A/doi/(?:(?:abs|full|pdf|epdf)/)?(10\.1145/.+)\z~i', $path, $match) === 1 &&
            str_i_same($match[1], $doi);
    }
    if (!str_i_same($path, '/citation.cfm')) {
        return preg_match('~\A/citation\.cfm[/;]~i', $path) !== 1;
    }
    $selectors = [];
    if (str_contains($parts['query'], ';')) {
        return false;
    }
    foreach (explode('&', $parts['query']) as $parameter) {
        $pair = explode('=', $parameter, 2);
        $key = mb_strtolower(rawurldecode($pair[0]));
        if (str_starts_with($key, 'doi[') || str_starts_with($key, 'id[')) {
            return false;
        }
        if ($key !== 'doi' && $key !== 'id') {
            continue;
        }
        if (isset($selectors[$key]) || !isset($pair[1]) || $pair[1] === '') {
            return false;
        }
        $selectors[$key] = rawurldecode($pair[1]);
    }
    if (isset($selectors['doi']) && !str_i_same($selectors['doi'], $doi)) {
        return false;
    }
    if (isset($selectors['id'])) {
        // ACM's legacy proceedings identifiers are deposited as <volume-id>.<article-id>.
        return preg_match('~\A10\.1145/[1-9][0-9]*\.([1-9][0-9]*)\z~i', $doi, $match) === 1 &&
            $selectors['id'] === $match[1];
    }
    return isset($selectors['doi']);
}

/** Keep ambiguous book-like records on the proceedings path unless both records identify an ordinary book. */
function acm_requires_proceedings_verification(SimpleXMLElement $openurl, object $rest, string $doi): bool {
    $xml_type = (string) ($openurl->doi['type'] ?? '');
    $rest_type = $rest->type ?? '';
    if ($rest_type === 'proceedings-article' || $xml_type === 'conference_paper') {
        return true;
    }
    if (!isset($openurl->volume_title) || (isset($openurl->journal_title) && !isset($openurl->isbn))) {
        return false;
    }
    $book_type_agrees = match ($xml_type) {
        'book_title' => in_array($rest_type, ['book', 'monograph', 'edited-book', 'reference-book', 'book-set', 'book-series'], true),
        'book_content' => in_array($rest_type, ['book-chapter', 'book-section', 'book-part', 'reference-entry'], true),
        default => false,
    };
    return !$book_type_agrees || !crossref_openurl_doi_agrees($openurl, $doi) ||
        !is_string($rest->DOI ?? null) || !str_i_same($rest->DOI, $doi);
}

/** Retain a supplied ISBN from a verified edition pair without choosing an edition for the editor. */
function acm_proceedings_isbn(SimpleXMLElement $openurl, object $rest, string $cited): ?string {
    $isbns = $openurl->isbn ?? null;
    if ($isbns === null) {
        return '';
    }
    if ($isbns->count() < 2) {
        return (string) $isbns;
    }
    if ($isbns->count() !== 2 || (empty($rest->ISBN) && empty($rest->{'isbn-type'}))) {
        return null;
    }
    $formats = [];
    foreach ($isbns as $node) {
        $isbn = (string) $node;
        $type = (string) $node['type'];
        $key = crossref_proceedings_isbn_key($isbn);
        if ($node->xpath('./*') !== [] || $key === '' || !in_array($type, ['print', 'electronic'], true) ||
            isset($formats[$key]) || in_array($type, $formats, true) || !crossref_proceedings_isbn_evidence_agrees($isbn, $rest)) {
            return null;
        }
        $formats[$key] = $type;
    }
    $typed_isbns = $rest->{'isbn-type'} ?? [];
    if (is_array($typed_isbns)) {
        foreach ($typed_isbns as $entry) {
            if (is_object($entry) && is_string($entry->value ?? null)) {
                $key = crossref_proceedings_isbn_key($entry->value);
                if (isset($formats[$key]) && $formats[$key] !== ($entry->type ?? null)) {
                    return null;
                }
            }
        }
    }
    return $cited === '' || isset($formats[crossref_proceedings_isbn_key($cited)]) ? $cited : null;
}

/**
 * @param Template $template
 * @param string $doi
 * @param array{chapter: string, designation: string, title: string, publisher: string, isbn: string, year?: string} $standard
 */
function apply_ieee_standard(Template $template, string $doi, array $standard): void {
    if (!str_i_same($template->get_without_comments_and_placeholders('doi'), $doi) ||
        !crossref_standard_citation_dates_valid($template) ||
        !crossref_citation_urls_agree($template, $doi) ||
        (!$template->blank('publisher') && !str_equivalent($template->get('publisher'), $standard['publisher'])) ||
        !$template->blank_other_than_comments(array_diff(ISBN_ALIASES, ['isbn'])) ||
        (!$template->blank('isbn') && (!crossref_proceedings_isbn_allowed($standard['isbn']) ||
            crossref_proceedings_isbn_key($template->get('isbn')) !== crossref_proceedings_isbn_key($standard['isbn'])))) {
        return;
    }
    foreach (['title', 'journal', 'chapter'] as $field) {
        $raw = $template->get3($field);
        if ($raw !== $template->get($field) || str_contains($raw, 'CITATION_BOT_PLACEHOLDER_COMMENT') || str_contains($raw, '<!--')) {
            return;
        }
    }
    $year = $standard['year'] ?? '';
    foreach (['year', 'date', 'publication-date'] as $field) {
        $value = $template->get_without_comments_and_placeholders($field);
        if ($year !== '' && $value !== '' &&
            (preg_match_all('~(?<![0-9])[12][0-9]{3}(?![0-9])~', $value, $years) !== 1 || $years[0][0] !== $year)) {
            return;
        }
    }
    foreach (CHAPTER_ALIASES_AND_SCRIPT as $field) {
        if (!$template->blank($field) && ($field !== 'chapter' ||
            !crossref_proceedings_titles_match($template->get_without_comments_and_placeholders($field), $standard['chapter']))) {
            return;
        }
    }
    if ($template->cookie_absent_rebuild_pending()) {
        // Do not modify a pending citation rebuild through a staged conversion.
        return;
    }
    $template->apply_verified_standard_atomically($doi, $standard);
}

/**
 * @param Template $template
 * @param string $doi
 * @param array{chapter: string, designation: string, title: string, publisher: string, isbn: string} $standard
 */
function apply_crossref_standard(Template $template, string $doi, array $standard): void {
    $title = $template->get_without_comments_and_placeholders('title');
    $journal = $template->get_without_comments_and_placeholders('journal');
    $title_is_chapter = $title !== '' && str_equivalent($title, $standard['chapter']);
    if ($title !== '' && !$title_is_chapter &&
        !str_equivalent($title, $standard['title']) && !str_equivalent($title, $standard['designation'])) {
        return;
    }
    if (!$template->blank([...array_diff(WORK_ALIASES, ['journal']), ...ISSUE_ALIASES, 'issn', 'eissn', 'book-title']) ||
        ($title === '' && !$template->blank('title')) ||
        ($journal === '' && !$template->blank('journal'))) {
        return;
    }
    if (($title === '' || $title_is_chapter) && !$template->blank([...TITLE_LINK_ALIASES, 'script-title', 'trans-title'])) {
        return;
    }
    if ($title_is_chapter && !$template->blank([...CHAPTER_ALIASES_AND_SCRIPT, 'trans-chapter'])) {
        return;
    }
    if ($journal !== '' && (!$title_is_chapter || $template->is_book_series('journal') ||
        (!str_equivalent($journal, $standard['title']) && !str_equivalent($journal, $standard['designation'])))) {
        return;
    }
    if (!$template->accept_cookie_absent_doi_metadata($doi, $standard['chapter'], $standard['title'])) {
        return;
    }

    if ($template->wikiname() !== 'cite book') {
        $template->change_name_to('cite book');
        if ($template->wikiname() !== 'cite book') {
            return;
        }
    }
    if ($journal !== '') {
        // change_name_to() already moves this pair when converting a journal template.
        if ($template->has('journal')) {
            $template->rename('title', 'chapter');
            $template->rename('journal', 'title');
        }
        if ($template->get('title') === $journal && strpbrk($journal, "[<'&") === false) {
            $template->set('title', $standard['title']);
        }
    } elseif ($title_is_chapter) {
        $template->rename('title', 'chapter');
    }
    if ($template->blank('title')) {
        $template->add('title', $standard['title']);
    }
    if ($template->blank(CHAPTER_ALIASES_AND_SCRIPT)) {
        $template->add_if_new('chapter', $standard['chapter'], 'crossref');
    }
    $template->add_if_new('publisher', $standard['publisher'], 'crossref');
    $template->add_if_new('isbn', $standard['isbn'], 'crossref');
}

/** A valid ISBN-10 and its ISBN-13 equivalent share the same 12-digit key. */
function crossref_proceedings_isbn_key(string $isbn): string {
    $digits = str_replace(['–', '—', '−', '‐', '-', '‒', '―', ' '], '', $isbn);
    $digits = mb_strtoupper($digits);
    if (preg_match('~\A(?:[0-9]{9}[0-9X]|[0-9]{13})\z~D', $digits) !== 1 || !isbn_valid($digits)) {
        return '';
    }
    if (mb_strlen($digits) === 10) {
        return '978' . mb_substr($digits, 0, 9);
    }
    return mb_substr($digits, 0, 12);
}

/**
 * Confirm that both Crossref representations identify the same published paper and volume.
 * @return array{paper: string, volume: string}|null
 */
function crossref_proceedings_record_identity(string $doi, SimpleXMLElement $openurl, object $rest): ?array {
    foreach ([$openurl->article_title, $openurl->volume_title] as $field) {
        if (!$field instanceof SimpleXMLElement || count($field) !== 1 || $field->xpath('./*') !== []) {
            return null;
        }
    }
    if ($doi === '' ||
        ($rest->type ?? null) !== 'proceedings-article' ||
        !is_string($rest->DOI ?? null) || !str_i_same($rest->DOI, $doi) ||
        !crossref_openurl_doi_agrees($openurl, $doi) ||
        (property_exists($rest, 'subtitle') && $rest->subtitle !== [])) {
        return null;
    }
    $titles = $rest->title ?? null;
    $containers = $rest->{'container-title'} ?? null;
    if (!is_array($titles) || count($titles) !== 1 || !is_string($titles[0] ?? null) ||
        !is_array($containers) || count($containers) !== 1 || !is_string($containers[0] ?? null)) {
        return null;
    }
    $paper = mb_trim($titles[0]);
    $volume = mb_trim($containers[0]);
    if (!crossref_proceedings_title_valid($paper) || !crossref_proceedings_title_valid($volume) ||
        str_equivalent($paper, $volume) ||
        !crossref_proceedings_titles_match($paper, (string) $openurl->article_title) ||
        !crossref_proceedings_titles_match($volume, (string) $openurl->volume_title)) {
        return null;
    }
    return ['paper' => $paper, 'volume' => $volume];
}

/**
 * @param Template $template
 * @param string $doi
 * @param array{paper: string, volume: string} $identity
 * @param string $isbn
 * @param object $rest
 */
function acm_proceedings_citation_agrees(Template $template, string $doi, array $identity, string $isbn, object $rest): bool {
    if (!str_i_same($template->get_without_comments_and_placeholders('doi'), $doi) ||
        !$template->blank_other_than_comments(array_diff(ISBN_ALIASES, ['isbn'])) ||
        !$template->blank_other_than_comments(['issn', 'eissn', ...ISSUE_ALIASES]) ||
        !acm_proceedings_article_locators_agree($template, $rest)) {
        return false;
    }
    $cited_isbn = $template->get_without_comments_and_placeholders('isbn');
    $matching_isbn = false;
    if ($cited_isbn !== '') {
        $matching_isbn = $isbn !== '' && crossref_proceedings_isbn_key($isbn) === crossref_proceedings_isbn_key($cited_isbn);
        if (!crossref_proceedings_isbn_allowed($cited_isbn) ||
            ($isbn !== '' && !$matching_isbn) ||
            ($isbn === '' && (!property_exists($rest, 'ISBN') || !crossref_proceedings_isbn_evidence_agrees($cited_isbn, $rest)))) {
            return false;
        }
    }
    foreach (['journal', 'CITATION_BOT_PLACEHOLDER_journal', 'book-title'] as $field) {
        $value = $template->get_without_comments_and_placeholders($field);
        if ($value !== '' && !acm_proceedings_venue_agrees($value, $identity['volume'], $matching_isbn && $field !== 'book-title')) {
            return false;
        }
    }
    foreach (CHAPTER_ALIASES_AND_SCRIPT as $field) {
        $value = $template->get_without_comments_and_placeholders($field);
        if ($value !== '' && !crossref_proceedings_titles_match($value, $identity['paper'])) {
            return false;
        }
    }
    foreach (['title', 'CITATION_BOT_PLACEHOLDER_title'] as $field) {
        $value = $template->get_without_comments_and_placeholders($field);
        if ($value !== '' && !crossref_proceedings_titles_match($value, $identity['paper']) &&
            !($template->wikiname() === 'cite book' && crossref_proceedings_titles_match($value, $identity['volume']))) {
            return false;
        }
    }
    return true;
}

/** A matching ISBN can corroborate a missing final plural s in an ACM journal field. */
function acm_proceedings_plural_correction(string $cited, string $deposited, bool $matching_isbn): string {
    if (!$matching_isbn || preg_match('~(?:\A|\s)\p{Lu}?\p{Ll}{3,}\z~u', $cited) !== 1 ||
        !crossref_proceedings_titles_match($cited . 's', $deposited)) {
        return '';
    }
    return $cited . 's';
}

function acm_proceedings_venue_agrees(string $cited, string $deposited, bool $matching_isbn): bool {
    return crossref_proceedings_titles_match($cited, $deposited) ||
        acm_proceedings_plural_correction($cited, $deposited, $matching_isbn) !== '';
}

/** Compare explicit article numbers while allowing textual pin cites such as section names. */
function acm_proceedings_article_locators_agree(Template $template, object $rest): bool {
    $record = $rest->{'article-number'} ?? '';
    $number = is_string($record) || is_int($record) ? mb_trim((string) $record) : '';
    if (!$template->blank_other_than_comments('article-number') &&
        ($number === '' || !str_i_same($template->get_without_comments_and_placeholders('article-number'), $number))) {
        return false;
    }
    foreach (['at', 'CITATION_BOT_PLACEHOLDER_at'] as $field) {
        $locator = $template->get_without_comments_and_placeholders($field);
        if (preg_match('~\Aarticle\s+(?:(?:no\.?|number)\s+)?#?\s*([a-z]*[0-9][a-z0-9.-]*)\z~i', $locator, $parts) === 1 &&
            ($number === '' || !str_i_same($parts[1], $number))) {
            return false;
        }
    }
    return true;
}

/** @return array{paper: string, volume: string}|null */
function crossref_proceedings_identity(Template $template, string $doi, SimpleXMLElement $openurl, object $rest): ?array {
    $identity = crossref_proceedings_record_identity($doi, $openurl, $rest);
    $prefix = $template->has('CITATION_BOT_PLACEHOLDER_journal') ? 'CITATION_BOT_PLACEHOLDER_' : '';
    if ($identity === null || !str_i_same($template->get_without_comments_and_placeholders('doi'), $doi) ||
        !crossref_proceedings_titles_match($identity['paper'], $template->get_without_comments_and_placeholders($prefix . 'title')) ||
        !crossref_proceedings_titles_match($identity['volume'], $template->get_without_comments_and_placeholders($prefix . 'journal'))) {
        return null;
    }
    return $identity;
}

/**
 * Require agreement between Crossref representations of a paper in a book-form proceedings volume.
 * ACM and SPIE use additional citation-specific conversion rules.
 * @return array{paper: string, volume: string, isbn: string}|null
 */
function verified_crossref_book_proceedings(Template $template, string $doi, SimpleXMLElement $openurl, object $rest): ?array {
    $identity = crossref_proceedings_identity($template, $doi, $openurl, $rest);
    if ($identity === null || count($openurl->isbn) !== 1 ||
        isset($openurl->journal_title) || isset($openurl->issn) || isset($openurl->eissn) || isset($openurl->issue) ||
        property_exists($rest, 'issue') || property_exists($rest, 'article-number') ||
        (property_exists($rest, 'ISSN') && $rest->ISSN !== []) ||
        (property_exists($rest, 'issn-type') && $rest->{'issn-type'} !== []) ||
        string_is_book_series($identity['volume']) ||
        !crossref_proceedings_years_agree($template, $openurl, $rest, true) ||
        !crossref_proceedings_pages_agree($template, $openurl, $rest)) {
        return null;
    }
    $paper = $identity['paper'];
    $volume_title = $identity['volume'];
    $series = $template->get_without_comments_and_placeholders('series');
    if (count($openurl->series_title) > 1 || ($series !== '' && isset($openurl->series_title) &&
        !crossref_proceedings_titles_match($series, (string) $openurl->series_title))) {
        return null;
    }
    if (!$template->blank_other_than_comments(['script-title', 'trans-title', 'script-journal', 'script-periodical',
            'script-work', 'trans-journal', 'trans-work', 'conference', 'conference-url',
            'archive-url', 'archiveurl', 'archive-date', 'archivedate', 'url-status', 'deadurl',
            'issn', 'eissn', 'article-number', ...ISSUE_ALIASES, 'CITATION_BOT_PLACEHOLDER_issue'])) {
        return null;
    }
    $isbn = (string) $openurl->isbn;
    if ($isbn === '' || !crossref_proceedings_isbn_evidence_agrees($isbn, $rest)) {
        return null;
    }
    $isbn_key = crossref_proceedings_isbn_key($isbn);
    // Noncanonical ISBN aliases must be resolved by the normal preparation
    // path before we can safely change the citation type.
    if (!$template->blank_other_than_comments(array_diff(ISBN_ALIASES, ['isbn']))) {
        return null;
    }
    $citation_isbn = $template->get_without_comments_and_placeholders('isbn');
    if ($citation_isbn !== '') {
        if (crossref_proceedings_isbn_key($citation_isbn) !== $isbn_key) {
            return null;
        }
        // The shared converter compares literal ISBNs; use the verified input
        // spelling so equivalent ISBN-10/13 forms are accepted without edits.
        $isbn = $citation_isbn;
    } elseif (!$template->blank_other_than_comments('isbn')) {
        return null;
    }
    if (!crossref_proceedings_volumes_agree($template, $openurl, $rest)) {
        return null;
    }
    return ['paper' => $paper, 'volume' => $volume_title, 'isbn' => $isbn];
}

/** Compare volume identity before importing numeric OpenURL volumes. */
function crossref_proceedings_volumes_agree(Template $template, SimpleXMLElement $openurl, object $rest): bool {
    if (count($openurl->volume) > 1) {
        return false;
    }
    $openurl_volume = mb_trim((string) $openurl->volume);
    $rest_volume = $rest->volume ?? '';
    if (property_exists($rest, 'volume') && !is_string($rest->volume) && !is_int($rest->volume)) {
        return false;
    }
    $rest_volume = mb_trim((string) $rest_volume);
    // The current expansion imports numeric OpenURL volumes only. Do not
    // convert when it cannot preserve or verify the volume identity.
    foreach ([$openurl_volume, $rest_volume] as $value) {
        if ($value !== '' && (preg_match('~\A[1-9][0-9]*\z~', $value) !== 1 || parse_decimal_integer($value) === null)) {
            return false;
        }
    }
    if ($rest_volume !== '' && $rest_volume !== $openurl_volume) {
        return false;
    }
    foreach (['volume', 'CITATION_BOT_PLACEHOLDER_volume'] as $field) {
        $citation_volume = $template->get_without_comments_and_placeholders($field);
        if ($citation_volume !== '' && $citation_volume !== $openurl_volume) {
            return false;
        }
        if ($citation_volume === '' && !$template->blank_other_than_comments($field)) {
            return false;
        }
    }
    return true;
}

/** Check supplied REST ISBNs against the ISBN corroborated by OpenURL or the citation. */
function crossref_proceedings_isbn_evidence_agrees(string $isbn, object $rest): bool {
    $isbn_key = crossref_proceedings_isbn_key($isbn);
    if ($isbn !== '' && !crossref_proceedings_isbn_allowed($isbn)) {
        return false;
    }
    // A REST ISBN list may include other editions. Require an independently
    // matching ISBN, but never replace a different ISBN in the citation.
    if (property_exists($rest, 'ISBN')) {
        if (!is_array($rest->ISBN) || !array_is_list($rest->ISBN)) {
            return false;
        }
        $isbn_matches = $isbn === '';
        foreach ($rest->ISBN as $candidate) {
            if (!is_string($candidate)) {
                return false;
            }
            $candidate_key = crossref_proceedings_isbn_key($candidate);
            if (!crossref_proceedings_isbn_allowed($candidate)) {
                return false;
            }
            if ($isbn_key === $candidate_key) {
                $isbn_matches = true;
            }
        }
        if (!$isbn_matches) {
            return false;
        }
    }
    if (property_exists($rest, 'isbn-type')) {
        if (!is_array($rest->{'isbn-type'}) || !array_is_list($rest->{'isbn-type'})) {
            return false;
        }
        $typed_isbns = [];
        foreach ($rest->{'isbn-type'} as $entry) {
            if (!is_object($entry) || !is_string($entry->value ?? null) ||
                !in_array($entry->type ?? null, ['print', 'electronic'], true)) {
                return false;
            }
            $key = crossref_proceedings_isbn_key($entry->value);
            if (!crossref_proceedings_isbn_allowed($entry->value) || (isset($typed_isbns[$key]) && $typed_isbns[$key] !== $entry->type)) {
                return false;
            }
            if (property_exists($rest, 'ISBN') && !in_array($key, array_map('crossref_proceedings_isbn_key', $rest->ISBN), true)) {
                return false;
            }
            $typed_isbns[$key] = $entry->type;
        }
        if ($isbn !== '' && $typed_isbns !== [] && !isset($typed_isbns[$isbn_key])) {
            return false;
        }
    }
    return true;
}

/** Match titles without erasing scientifically significant punctuation. */
function crossref_proceedings_titles_match(string $left, string $right): bool {
    $normalize = static function (string $title): string {
        $title = html_entity_decode($title, ENT_COMPAT | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        $title = safe_preg_replace('~\s+~u', ' ', $title);
        return mb_trim($title);
    };
    $left = $normalize($left);
    $right = $normalize($right);
    return $left !== '' && $right !== '' && $left === $right;
}

/** A valid checksum does not override the bot's known-bad ISBN list. */
function crossref_proceedings_isbn_allowed(string $isbn): bool {
    $key = crossref_proceedings_isbn_key($isbn);
    return $key !== '' && !in_array($key, array_map('crossref_proceedings_isbn_key', BAD_ISBN), true);
}

/** Check decoded as well as literal text so escaped CMS tokens cannot pass. */
function crossref_proceedings_title_valid(string $title): bool {
    $title = mb_trim(html_entity_decode($title, ENT_COMPAT | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'));
    return $title !== '' && !in_array(mb_strtolower(sanitize_string($title)), BAD_TITLES, true) &&
        !in_array(mb_strtolower($title), array_map('mb_strtolower', GOOFY_TITLES), true) &&
        !is_generic_title($title) && !has_unexpanded_cms_token($title);
}

/**
 * Validate the complete date-parts shape, allowing year-only and year-month dates.
 * @return non-empty-list<int>|null
 */
function crossref_publication_date_parts(mixed $date): ?array {
    $parts = is_object($date) ? ($date->{'date-parts'} ?? null) : null;
    if (!is_array($parts) || count($parts) !== 1 || !is_array($parts[0] ?? null) ||
        !array_is_list($parts[0]) || count($parts[0]) < 1 || count($parts[0]) > 3) {
        return null;
    }
    $year = $parts[0][0];
    if (!is_int($year)) {
        return null;
    }
    $date_parts = [$year];
    foreach (array_slice($parts[0], 1) as $part) {
        if (!is_int($part)) {
            return null;
        }
        $date_parts[] = $part;
    }
    if ($year < 1000 || $year > (int) date('Y') + 2 ||
        ($date_parts[1] ?? 1) > 12 || ($date_parts[2] ?? 1) > 31 ||
        !checkdate($date_parts[1] ?? 1, $date_parts[2] ?? 1, $year)) {
        return null;
    }
    return $date_parts;
}

function crossref_proceedings_publication_year(mixed $date): ?int {
    return crossref_publication_date_parts($date)[0] ?? null;
}

/**
 * Retrieve publication dates for a matching Crossref DOI without importing citation fields.
 * @return list<array{year: int, timestamp: ?int}> An empty list means there is no reliable publication date.
 */
function crossref_standalone_doi_dates(string $doi): array {
    $record = query_crossref_newapi($doi);
    if ($record === null || !is_string($record->DOI ?? null) ||
        !doi_metadata_identifiers_match($record->DOI, $doi)) {
        return [];
    }
    $dates = [];
    foreach (['published', 'published-print', 'published-online', 'issued'] as $field) {
        if (!property_exists($record, $field)) {
            continue;
        }
        $parts = crossref_publication_date_parts($record->{$field});
        if ($parts === null || $parts[0] > (int) date('Y')) {
            return [];
        }
        $timestamp = null;
        if (count($parts) > 1) {
            // The first day is conservative for journal access flip dates;
            // embargo rules independently use the end of the publication month.
            $timestamp = mktime(0, 0, 0, $parts[1], $parts[2] ?? 1, $parts[0]);
            if ($timestamp === false || $timestamp > time()) {
                return [];
            }
        }
        $dates[] = ['year' => $parts[0], 'timestamp' => $timestamp];
    }
    $years = array_column($dates, 'year');
    if ($years !== [] && max($years) - min($years) > 1) {
        return [];
    }
    return $dates;
}

/**
 * Read a single unlabeled year or one year per publication medium.
 * @return array<string, int>|null Null means malformed or ambiguous years.
 */
function crossref_openurl_publication_years(SimpleXMLElement $openurl): ?array {
    $years = [];
    foreach ($openurl->year as $element) {
        $medium = (string) $element['media_type'];
        $value = mb_trim((string) $element);
        if (!in_array($medium, ['', 'print', 'online'], true) || isset($years[$medium]) ||
            $element->xpath('./*') !== [] || preg_match('~\A[1-9][0-9]{0,3}\z~', $value) !== 1 ||
            (int) $value > (int) date('Y') + 3) {
            return null;
        }
        $years[$medium] = (int) $value;
    }
    if (count($years) > 1 && isset($years[''])) {
        return null;
    }
    return $years;
}

/** Prefer an existing documented year, then the print year, regardless of XML order. */
function crossref_openurl_publication_year(Template $template, SimpleXMLElement $openurl): string {
    $years = crossref_openurl_publication_years($openurl);
    if ($years === null || $years === []) {
        return '';
    }
    $cited_year = (int) $template->year();
    if (in_array($cited_year, $years, true)) {
        return (string) $cited_year;
    }
    if ($cited_year !== 0 && count($years) > 1) {
        return '';
    }
    return (string) ($years['print'] ?? $years['online'] ?? $years['']);
}

/** Adjacent documented print/online publication years may differ. */
function crossref_proceedings_years_agree(Template $template, SimpleXMLElement $openurl, object $rest, bool $require_isbn_year = false): bool {
    $openurl_years = crossref_openurl_publication_years($openurl);
    if ($openurl_years === null) {
        return false;
    }
    $rest_years = [];
    foreach (['published', 'published-print', 'published-online', 'issued'] as $field) {
        if (property_exists($rest, $field)) {
            $year = crossref_proceedings_publication_year($rest->{$field});
            if ($year === null) {
                return false;
            }
            $rest_years[$field] = $year;
        }
    }
    foreach ($openurl_years as $medium => $year) {
        $same_medium = $rest_years['published-' . $medium] ?? null;
        if ($year < 1000 || $year > (int) date('Y') + 2 ||
            ($same_medium !== null && $year !== $same_medium) ||
            ($rest_years !== [] && !in_array($year, $rest_years, true))) {
            return false;
        }
    }
    $years = [...array_values($rest_years), ...array_values($openurl_years)];
    if ($years !== [] && max($years) - min($years) > 1) {
        return false;
    }
    $cited_years = [];
    foreach (['year', 'date', 'publication-date', 'CITATION_BOT_PLACEHOLDER_year', 'CITATION_BOT_PLACEHOLDER_date'] as $field) {
        $value = $template->get_without_comments_and_placeholders($field);
        if ($value === '') {
            continue;
        }
        if (preg_match_all('~(?<!\d)[1-9][0-9]{3}(?!\d)~', $value, $matches) !== 1 ||
            ($years !== [] && !in_array((int) $matches[0][0], $years, true))) {
            return false;
        }
        $cited_year = (int) $matches[0][0];
        if ($cited_year > (int) date('Y') + 2) {
            return false;
        }
        $cited_years[] = $cited_year;
    }
    // Different citation years are not evidence of an online/print difference.
    if ($years === [] && count(array_unique($cited_years)) > 1) {
        return false;
    }
    $all_years = [...$years, ...$cited_years];
    return !$require_isbn_year || $template->get_without_comments_and_placeholders('isbn') !== '' ||
        $all_years === [] || (min($all_years) >= 1965 && max($all_years) <= (int) date('Y') + 2);
}

/**
 * Numeric locators only: null means not numeric, false means invalid numeric range.
 * @return array{int, int}|false|null
 */
function crossref_proceedings_numeric_pages(string $value): array|false|null {
    if (preg_match('~\A\s*([0-9]+)(?:\s*[-–—]\s*([0-9]+))?\s*\z~u', $value, $matches) !== 1) {
        return null;
    }
    $first = parse_decimal_integer($matches[1]);
    $last = parse_decimal_integer($matches[2] ?? $matches[1]);
    return $first === null || $last === null || $last < $first ? false : [$first, $last];
}

/** A citation may have a pin cite, but contradictory aliases are not a pin cite. */
function crossref_proceedings_citation_page_aliases_agree(Template $template, bool $allow_textual_at = true): bool {
    $previous = null;
    $textual_at = false;
    foreach (CROSSREF_PROCEEDINGS_CITATION_LOCATORS as $field) {
        $value = $template->get_without_comments_and_placeholders($field);
        if ($value === '') {
            continue;
        }
        $range = crossref_proceedings_numeric_pages($value);
        if (in_array($field, ['at', 'CITATION_BOT_PLACEHOLDER_at'], true) && $range === null) {
            if (!$allow_textual_at || $textual_at || $previous !== null) {
                return false;
            }
            $textual_at = true;
            continue;
        }
        if ($textual_at || !is_array($range) || ($previous !== null && $previous !== $range)) {
            return false;
        }
        $previous = $range;
    }
    return true;
}

/** Compare complete numeric publication ranges, permitting contained pin cites. */
function crossref_proceedings_pages_agree(Template $template, SimpleXMLElement $openurl, object $rest): bool {
    if (count($openurl->first_page) > 1 || count($openurl->last_page) > 1 ||
        (property_exists($rest, 'page') && !is_string($rest->page))) {
        return false;
    }
    $first = mb_trim((string) $openurl->first_page);
    $last = mb_trim((string) $openurl->last_page);
    if ($first === '' && $last !== '') {
        return false;
    }
    $xml = crossref_proceedings_numeric_pages($first . ($last === '' ? '' : '-' . $last));
    $rest_page = mb_trim($rest->page ?? '');
    $json = crossref_proceedings_numeric_pages($rest_page);
    // Unhandled nonnumeric locators cannot establish a numeric page identity.
    if (($first !== '' && !is_array($xml)) || ($rest_page !== '' && !is_array($json)) ||
        $xml === false || $json === false || (is_array($xml) && is_array($json) &&
        ($xml[0] !== $json[0] || ($last !== '' && $xml[1] !== $json[1])))) {
        return false;
    }
    // A first-page-only OpenURL record does not establish the end of the paper.
    $record = $last !== '' ? $xml : $json;
    foreach (CROSSREF_PROCEEDINGS_CITATION_LOCATORS as $field) {
        $value = $template->get_without_comments_and_placeholders($field);
        $existing = crossref_proceedings_numeric_pages($value);
        if (in_array($field, ['at', 'CITATION_BOT_PLACEHOLDER_at'], true) && $existing === null) {
            continue; // Textual pin cites are not publication page ranges.
        }
        if (($value !== '' && !is_array($existing)) || (is_array($existing) &&
            ((is_array($record) && ($existing[0] < $record[0] || $existing[1] > $record[1])) ||
                (is_array($xml) && $existing[0] < $xml[0])))) {
            return false;
        }
    }
    return true;
}

/**
 * A declined book conversion is not necessarily a bad DOI. Retain the existing
 * citation structure and fill only missing, corroborated year and page fields.
 * Do not infer authors, editors, ISBN, series, or other book fields here.
 */
function enrich_declined_crossref_proceedings(Template $template, string $doi, SimpleXMLElement $openurl, object $rest): void {
    if ($template->wikiname() !== 'cite journal' ||
        crossref_proceedings_identity($template, $doi, $openurl, $rest) === null ||
        !crossref_proceedings_years_agree($template, $openurl, $rest) ||
        !crossref_proceedings_pages_agree($template, $openurl, $rest)) {
        return;
    }
    if ($template->blank_other_than_comments([...TIME_ALIASES, 'CITATION_BOT_PLACEHOLDER_year', 'CITATION_BOT_PLACEHOLDER_date'])) {
        $year = mb_trim((string) $openurl->year);
        if ($year !== '') {
            $template->add_if_new('year', $year, 'crossref');
        }
    }
    if ($template->blank_other_than_comments(CROSSREF_PROCEEDINGS_CITATION_LOCATORS)) {
        $first = mb_trim((string) $openurl->first_page);
        $last = mb_trim((string) $openurl->last_page);
        $pages = $first . ($last !== '' && $last !== $first ? '-' . $last : '');
        // A REST range can supply the missing end page if OpenURL supplies its start.
        $rest_page = $rest->page ?? '';
        if ($first !== '' && $last === '' && is_string($rest_page) &&
            is_array(crossref_proceedings_numeric_pages($rest_page))) {
            $pages = $rest_page;
        }
        if (is_array(crossref_proceedings_numeric_pages($pages)) && !property_exists($rest, 'article-number')) {
            $template->add_if_new('pages', $pages, 'crossref');
        }
    }
}

function convert_acm_proceedings_journal(Template $template, string $paper_title, string $volume_title, string $volume_isbn): bool {
    // The conference cleanup may have set both fields aside before looking up the DOI.
    $prefix = $template->has('CITATION_BOT_PLACEHOLDER_journal') ? 'CITATION_BOT_PLACEHOLDER_' : '';
    $title = $template->get_without_comments_and_placeholders($prefix . 'title');
    $journal = $template->get_without_comments_and_placeholders($prefix . 'journal');
    $original_journal = $template->get3($prefix . 'journal');
    if ($title === '' || $journal === '' || mb_trim($paper_title) === '' || mb_trim($volume_title) === '' ||
        !crossref_proceedings_titles_match($title, $paper_title) || str_equivalent($title, $journal) ||
        str_equivalent($paper_title, $volume_title) ||
        $template->is_book_series($prefix . 'journal') ||
        ($prefix !== '' && ($template->has_but_maybe_blank('title') || $template->has_but_maybe_blank('journal')))) {
        return false;
    }
    if (!$template->blank([
        ...array_diff(WORK_ALIASES, ['journal']), ...CHAPTER_ALIASES_AND_SCRIPT, ...CHAPTER_URL_ALIASES,
        ...TITLE_LINK_ALIASES, ...ISSUE_ALIASES, 'book-title', 'trans-chapter', 'chapter-format', 'chapter-url-access',
        'issn', 'eissn', 'CITATION_BOT_PLACEHOLDER_chapter', 'CITATION_BOT_PLACEHOLDER_issue',
    ])) {
        return false;
    }

    $isbn = $template->get_without_comments_and_placeholders('isbn');
    $isbn_key = crossref_proceedings_isbn_key($isbn);
    $isbn_matches = $isbn_key !== '' && $isbn_key === crossref_proceedings_isbn_key($volume_isbn);
    if (($isbn !== '' && $volume_isbn !== '' && !$isbn_matches) ||
        !acm_proceedings_venue_agrees($journal, $volume_title, $isbn_matches)) {
        return false;
    }

    if ($prefix !== '') {
        $template->rename($prefix . 'title', 'title');
        $template->rename($prefix . 'journal', 'journal');
    }
    $template->change_name_to('cite book');
    if ($template->wikiname() !== 'cite book') {
        if ($prefix !== '') {
            $template->rename('title', $prefix . 'title');
            $template->rename('journal', $prefix . 'journal');
        }
        return false;
    }
    $book_title = crossref_proceedings_titles_match($journal, $volume_title) ? $original_journal :
        acm_proceedings_plural_correction($original_journal, $volume_title, $isbn_matches);
    return $book_title !== '' && crossref_proceedings_titles_match($template->get3('title'), $original_journal) &&
        ($template->get3('title') === $book_title || $template->set('title', $book_title));
}

/** Strip an outer title element from the comparison text from Crossref. */
function unwrap_spie_paper_title(string $title): string {
    $title = mb_trim(html_entity_decode($title, ENT_COMPAT | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'));
    return safe_preg_replace('~\A<title>\s*(.*?)\s*</title>\z~isu', '$1', $title);
}

/** Read the volume from SPIE's proceedings resource for the exact paper DOI. */
function spie_primary_resource_volume(string $doi, mixed $url): ?int {
    if (!is_string($url) || preg_match('~\A10\.1117/12\.([0-9]+)\z~i', $doi, $paper) !== 1) {
        return null;
    }
    $doi_path = preg_quote($doi, '~');
    $pattern = '~\Ahttps://(?:www\.)?spiedigitallibrary\.org/conference-proceedings-of-spie/([0-9]{1,6})/' .
        $paper[1] . '/[a-z0-9_%.-]+/' . $doi_path . '\.full\z~i';
    if (preg_match($pattern, $url, $match) !== 1 || (int) $match[1] <= 0) {
        return null;
    }
    return (int) $match[1];
}

/** @return array{paper: string, title: string, resource_volume: ?int, submission_pages: bool}|null */
function spie_proceedings_record(string $doi, object $rest, ?SimpleXMLElement $openurl = null, string $openurl_title = ''): ?array {
    $titles = $rest->{'container-title'} ?? null;
    $paper_titles = $rest->title ?? null;
    if (($rest->type ?? null) !== 'proceedings-article' || !is_string($rest->DOI ?? null) ||
        !doi_metadata_identifiers_match($rest->DOI, $doi) || !is_array($titles)) {
        return null;
    }
    $paper = is_array($paper_titles) && count($paper_titles) === 1 && is_string($paper_titles[0] ?? null) ?
        unwrap_spie_paper_title($paper_titles[0]) : '';
    $resource = $rest->resource ?? null;
    $primary = is_object($resource) ? ($resource->primary ?? null) : null;
    $resource_volume = spie_primary_resource_volume($doi, is_object($primary) ? ($primary->URL ?? null) : null);
    if ($openurl !== null && ($titles[0] ?? null) === 'SPIE Proceedings') {
        $title = is_string($titles[1] ?? null) && mb_trim($titles[1]) !== '' ? $titles[1] : $openurl_title;
        return ['paper' => $paper, 'title' => $title, 'resource_volume' => $resource_volume, 'submission_pages' => false];
    }
    // These deposits carry the volume title alone. The publisher's resource identifies the series and volume.
    $title = $titles[0] ?? null;
    $publisher = $rest->publisher ?? null;
    if ($resource_volume === null || count($titles) !== 1 || !is_string($title) || !is_string($publisher) ||
        !str_i_same(mb_trim($publisher), 'SPIE') || !crossref_proceedings_title_valid($paper) ||
        !crossref_proceedings_title_valid($title) || str_equivalent($title, $paper)) {
        return null;
    }
    if ($openurl !== null &&
        (!str_equivalent($paper, unwrap_spie_paper_title((string) $openurl->article_title)) ||
            ($openurl_title !== '' && !str_equivalent($title, $openurl_title)))) {
        return null;
    }
    return ['paper' => $paper, 'title' => $title, 'resource_volume' => $resource_volume, 'submission_pages' => true];
}

/** A missing volume is null. False means the available evidence disagrees. */
function spie_proceedings_volume(
    Template $template, string $doi, object $rest, ?SimpleXMLElement $openurl, ?int $resource_volume
): int|null|false {
    $rest_value = $rest->volume ?? null;
    $rest_volume = is_int($rest_value) || is_string($rest_value) ?
        parse_decimal_integer((string) $rest_value) : null;
    $openurl_volume = parse_decimal_integer((string) ($openurl->volume ?? ''));
    $volume = null;
    $source = '';
    foreach (['Crossref REST' => $rest_volume, 'OpenURL' => $openurl_volume, 'SPIE resource' => $resource_volume] as $label => $number) {
        if ($number === null || $number <= 0) {
            continue;
        }
        if ($volume !== null && $number !== $volume) {
            report_warning('SPIE proceedings ' . $source . ' volume ' . (string) $volume . ' conflicts with ' .
                $label . ' volume ' . (string) $number . ' for doi:' . doi_link($doi));
            return false;
        }
        $volume = $number;
        $source = $label;
    }
    $cited = $template->get_without_comments_and_placeholders('volume');
    if ($volume !== null && $cited !== '' && parse_decimal_integer($cited) !== $volume) {
        report_warning('SPIE proceedings volume ' . (string) $volume . ' conflicts with citation volume ' .
            echoable($cited) . ' for doi:' . doi_link($doi));
        return false;
    }
    return $volume;
}

function spie_book_titles_match(Template $template, string $paper, string $title): bool {
    if ($paper === '' || $title === '' || !str_equivalent($template->get_without_comments_and_placeholders('title'), $title)) {
        return false;
    }
    foreach (CHAPTER_ALIASES as $name) {
        $chapter = $template->get_without_comments_and_placeholders($name);
        if ($chapter !== '') {
            return str_equivalent($chapter, $paper);
        }
    }
    return false;
}

/**
 * Return true when SPIE has supplied the locator decision, including preserving a cited locator.
 * A single-title proceedings deposit can give its submission number as its page.
 */
function spie_use_proceedings_locator(
    Template $template, string $doi, string $paper, string $title, ?int $resource_volume, bool $submission_pages
): bool {
    if (!$template->blank(SPIE_PROCEEDINGS_LOCATORS)) {
        return true;
    }
    if ($resource_volume === null || !crossref_proceedings_title_valid($paper) || !crossref_proceedings_title_valid($title)) {
        return false;
    }
    $cited_volume = $template->get_without_comments_and_placeholders('volume');
    $cited_title = $template->get_without_comments_and_placeholders('title');
    $cited_journal = $template->get_without_comments_and_placeholders('journal');
    if (!doi_metadata_identifiers_match($doi, $template->get_without_comments_and_placeholders('doi')) ||
        ($cited_volume !== '' && parse_decimal_integer($cited_volume) !== $resource_volume) ||
        (!$template->blank_other_than_comments(CHAPTER_ALIASES) && !spie_book_titles_match($template, $paper, $title)) ||
        ($cited_title !== '' && !str_equivalent($cited_title, $paper) && !str_equivalent($cited_title, $title)) ||
        ($cited_journal !== '' && !str_equivalent($cited_journal, $title) && !str_equivalent($cited_journal, 'SPIE Proceedings'))) {
        return true;
    }
    $cid = spie_unixref_citation_identifier(query_crossref_unixref($doi), $doi, $paper, $title, $resource_volume);
    if ($cid === '') {
        return $submission_pages;
    }
    // The generic page importer rejects large all-numeric values, including genuine SPIE CIDs.
    $template->add('page', $cid);
    return true;
}

function spie_use_provider_locator(
    Template $template, string $doi, mixed $publisher, mixed $resource, string $paper, string $title, mixed $volume, mixed $pages
): bool {
    if (!is_string($publisher) || !str_i_same(mb_trim($publisher), 'SPIE')) {
        return false;
    }
    $resource_volume = spie_primary_resource_volume($doi, $resource);
    if ($resource_volume === null || !crossref_proceedings_title_valid($paper) || !crossref_proceedings_title_valid($title)) {
        return false;
    }
    $provider_volume = is_int($volume) || is_string($volume) ? parse_decimal_integer((string) $volume) : null;
    if ($provider_volume !== null && $provider_volume > 0 && $provider_volume !== $resource_volume) {
        return true;
    }
    return spie_use_proceedings_locator(
        $template, $doi, unwrap_spie_paper_title($paper), $title, $resource_volume,
        (is_string($pages) || is_int($pages)) && preg_match('~\A[0-9]{1,4}\z~', mb_trim((string) $pages)) === 1
    );
}

/** The paper's registered presentation component carries the CID in its SPIE URL. */
function spie_unixref_citation_identifier(?SimpleXMLElement $xml, string $doi, string $paper, string $title, int $volume): string {
    if ($xml === null || $xml->getName() !== 'doi_records' || count($xml->doi_record ?? []) !== 1 ||
        count($xml->doi_record->crossref ?? []) !== 1 || count($xml->doi_record->crossref->conference ?? []) !== 1) {
        return '';
    }
    $conference = $xml->doi_record->crossref->conference;
    $proceedings = $conference->proceedings_metadata ?? $conference->proceedings_series_metadata ?? null;
    $record = $conference->conference_paper ?? null;
    if (!$record instanceof SimpleXMLElement || $proceedings === null || $record->count() !== 1 ||
        count($conference->proceedings_metadata ?? []) + count($conference->proceedings_series_metadata ?? []) !== 1 ||
        count($record->titles ?? []) !== 1 || count($record->doi_data ?? []) !== 1 || count($record->doi_data->doi ?? []) !== 1 ||
        count($record->doi_data->resource ?? []) !== 1 || count($record->titles->title ?? []) !== 1 ||
        count($proceedings->proceedings_title ?? []) !== 1 || count($proceedings->publisher->publisher_name ?? []) !== 1 ||
        !str_i_same(mb_trim((string) $proceedings->publisher->publisher_name), 'SPIE') ||
        !doi_metadata_identifiers_match((string) $record->doi_data->doi, $doi) ||
        spie_primary_resource_volume($doi, (string) $record->doi_data->resource) !== $volume ||
        !str_equivalent((string) $record->titles->title, $paper) || !str_equivalent((string) $proceedings->proceedings_title, $title) ||
        count($record->component_list ?? []) !== 1) {
        return '';
    }
    $cid = '';
    foreach ($record->component_list->component as $component) {
        if ((string) $component['parent_relation'] !== 'isPartOf' || count($component->doi_data ?? []) !== 1 ||
            count($component->doi_data->doi ?? []) !== 1 || count($component->doi_data->resource ?? []) !== 1) {
            continue;
        }
        $component_doi = mb_trim((string) $component->doi_data->doi);
        if (preg_match('~\A' . preg_quote($doi, '~') . '\.[0-9]+\z~i', $component_doi) !== 1) {
            continue;
        }
        $pattern = '~\Ahttps://(?:www\.)?spiedigitallibrary\.org/conference-presentations/([0-9]{4,5})/([a-z0-9]{6,7})/' .
            '[a-z0-9_%.-]+/' . preg_quote($component_doi, '~') . '\z~i';
        if (preg_match($pattern, (string) $component->doi_data->resource, $matches) !== 1) {
            continue;
        }
        $candidate = mb_strtoupper($matches[2]);
        if ((int) $matches[1] !== $volume || mb_strlen($candidate) !== mb_strlen($matches[1]) + 2 ||
            !str_starts_with($candidate, $matches[1]) || ($cid !== '' && $cid !== $candidate)) {
            return '';
        }
        $cid = $candidate;
    }
    return $cid;
}

function convert_spie_proceedings_journal(Template $template, string $paper_title, string $volume_title): bool {
    $title = $template->get_without_comments_and_placeholders('title');
    $journal = $template->get_without_comments_and_placeholders('journal');
    if ($paper_title === '' || $volume_title === '' || $title === '' || $journal === '' ||
        !str_equivalent($title, $paper_title) || !str_equivalent($journal, $volume_title) ||
        str_equivalent($title, $journal) || $template->is_book_series('journal')) {
        return false;
    }
    // These fields would either lose their meaning in cite book or collide
    // with the fields change_name_to() moves into the chapter.
    if (!$template->blank([
        ...array_diff(WORK_ALIASES, ['journal']), ...CHAPTER_ALIASES_AND_SCRIPT, ...CHAPTER_URL_ALIASES,
        ...TITLE_LINK_ALIASES, ...ISSUE_ALIASES, 'book-title', 'trans-chapter', 'chapter-format', 'chapter-url-access',
    ])) {
        return false;
    }

    $series = $template->get3('series');
    $composite_series = preg_match('~\AProceedings of (?:the )?SPIE\s+(?:[-–—]|&[mn]dash;)\s+(.+)\z~iu', $series, $matches) === 1;
    if ($composite_series && !str_equivalent($matches[1], $volume_title)) {
        return false;
    }

    $template->change_name_to('cite book');
    if ($template->wikiname() !== 'cite book') {
        return false;
    }
    // Use the Crossref capitalization for a plain volume title. Keep any
    // existing wiki markup and comments carried over from journal=.
    if (str_i_same($template->get3('title'), $volume_title)) {
        $template->set('title', $volume_title);
    }
    if (($composite_series || str_equivalent($series, $volume_title)) && strpbrk($series, '[<') === false) {
        $template->set('series', 'Proceedings of SPIE');
    }
    return true;
}

function add_spie_proceedings_book_fields(Template $template, string $volume_title, mixed $publisher, ?int $volume): void {
    if (!in_array($template->wikiname(), ['cite book', 'cite journal', 'cite web', 'citation'], true) ||
        $volume_title === '' || !titles_are_similar($template->get_without_comments_and_placeholders('title'), $volume_title)) {
        return;
    }
    if ($volume !== null && $template->blank('volume')) {
        $template->add_if_new('volume', (string) $volume, 'crossref');
    }
    // OpenURL often repeats the volume title in its series field.
    $template->add_if_new('series', 'Proceedings of SPIE', 'crossref');
    if (is_string($publisher) && str_i_same(mb_trim($publisher), 'SPIE')) {
        $template->add_if_new('publisher', 'SPIE', 'crossref');
    }
}

function parse_crossref_xml_response(string $raw_xml): ?SimpleXMLElement {
    return ExternalApiResponseGuard::decodeXml($raw_xml);
}

/** A resolved record must contain exactly one scalar DOI for the requested work. */
function crossref_openurl_doi_agrees(SimpleXMLElement $openurl, string $doi): bool {
    $identifier = $openurl->doi;
    if (!$identifier instanceof SimpleXMLElement || $identifier->count() !== 1 || $identifier->xpath('./*') !== [] ||
        !doi_metadata_identifiers_match((string) $identifier, $doi)) {
        return false;
    }
    return $openurl->xpath('preceding-sibling::*[local-name() = "query"] | following-sibling::*[local-name() = "query"]') === [];
}

/** OpenURL uses the volume field for a DOI registered at report title level. */
function crossref_openurl_report_title(SimpleXMLElement $openurl): string {
    $article = $openurl->article_title;
    if (count($article) > 1 || (isset($openurl->article_title) && $article->xpath('./*') !== [])) {
        return '';
    }
    if ((string) ($openurl->doi['type'] ?? '') !== 'report-paper_title' || !isset($openurl->volume_title)) {
        return (string) $article;
    }
    $volume = $openurl->volume_title;
    if ($volume->count() !== 1 || $volume->xpath('./*') !== [] ||
        (isset($openurl->article_title) && !crossref_proceedings_titles_match((string) $article, (string) $volume))) {
        return '';
    }
    return (string) $volume;
}

function query_crossref(string $doi): ?SimpleXMLElement {
    static $ch = null;
    if ($ch === null) {
        $ch = bot_curl_init(1.0, [], 8 * 1024 * 1024);
    }
    if (mb_strpos($doi, '10.2307') === 0) {
        return null; // jstor API is better
    }
    set_time_limit(120);
    /** @psalm-taint-escape file */
    $url = "https://www.crossref.org/openurl/?pid=" . CROSSREFUSERNAME . "&id=doi:" . doi_encode($doi) . "&noredirect=TRUE";
    curl_setopt($ch, CURLOPT_URL, $url);
    for ($i = 0; $i < 2; $i++) {
        $raw_xml = bot_curl_exec($ch);
        if (!$raw_xml) {
            GadgetDeadline::pause(1);
            continue;
            // Keep trying...
        }
        $xml = parse_crossref_xml_response($raw_xml);
        unset($raw_xml);
        if ($xml !== null && isset($xml->query_result->body->query)) {
            $result = $xml->query_result->body->query;
            if ((string) @$result["status"] === "resolved") {
                if (mb_stripos($doi, '10.1515/crll') === 0) {
                    $volume = parse_decimal_integer_prefix(mb_trim((string) @$result->volume)) ?? 0;
                    if ($volume > 1820) {
                        if (isset($result->issue)) {
                            /** @psalm-suppress UndefinedPropertyAssignment */
                            $result->volume = $result->issue;
                            unset($result->issue);
                        } else {
                            unset($result->volume);
                        }
                    }
                }
                if (mb_stripos($doi, '10.3897/ab.') === 0) {
                    unset($result->volume);
                    unset($result->page);
                    unset($result->issue);
                }
                return $result;
            } else {
                return null;
            }
        } else {
            GadgetDeadline::pause(1);
            // Keep trying...
        }
    }
    report_warning("Error loading CrossRef file from DOI " . echoable($doi) . "!");
    return null;
}

function expand_doi_with_dx(Template $template, string $doi, string $published_doi = ''): void {
    /** @psalm-taint-escape ssrf */
    $doi = mb_trim($doi);
    $request_doi = doi_decode_transport($doi);
    if (!$request_doi || rfc_number_from_doi($request_doi) !== '' || nist_report_designation($request_doi) !== '' ||
        ieee_standard_doi($request_doi) || astm_standard_candidate($request_doi) ||
        preg_match('~\A10\.1007/978-[0-9-]+_[0-9]+\z~i', $request_doi) === 1 ||
        !crossref_citation_urls_agree($template, $request_doi, doi_decode_transport($published_doi))) {
        // Targeted identity verification cannot be replaced by a single negotiated record.
        return;
    }
    // See https://crosscite.org/docs.html for discussion of API we are using -- not all agencies resolve the same way
    // https://api.crossref.org/works/$doi can be used to find out the agency
    // https://www.doi.org/registration_agencies.html  https://www.doi.org/RA_Coverage.html List of all ten doi granting agencies - many do not do journals
    // Examples of DOI usage  https://www.doi.org/demos.html
    // This basically does this:
    // curl -LH "Accept: application/vnd.citationstyles.csl+json" https://dx.doi.org/10.5524/100077
    // Data Quality is CrossRef > DX.doi.org > Zotero
    static $ch = null;
    if ($ch === null) {
        $ch = bot_curl_init(1.5, // can take a long time when nothing to be found
        [CURLOPT_HTTPHEADER => ["Accept: application/vnd.citationstyles.csl+json"]],
        8 * 1024 * 1024);
    }
    if (mb_strpos($request_doi, '10.2307') === 0 || // jstor API is better
        mb_strpos($request_doi, '10.24436') === 0 || // They have horrible meta-data
        mb_strpos($request_doi, '10.3972') === 0 || // CNIC/WESTDC data DOIs - unreliable metadata (multiple authors combined in one field)
        mb_strpos($request_doi, '10.5284/1028203') === 0) { // database
        return;
    }
    set_time_limit(120);
    /** @psalm-taint-escape file */
    $resolver_url = 'https://doi.org/' . doi_encode($request_doi);
    curl_setopt($ch, CURLOPT_URL, $resolver_url);
    report_action("Querying dx.doi.org: doi:" . doi_link($doi));
    try {
        $data = bot_curl_exec($ch);
    } catch (Throwable) {          // @codeCoverageIgnoreStart
        $template->mark_inactive_doi();
        return;
    }                      // @codeCoverageIgnoreEnd
    if ($data === "" || mb_stripos($data, 'DOI Not Found') !== false || mb_stripos($data, 'DOI prefix') !== false) {
        $template->mark_inactive_doi();
        return;
    }
    $json = ExternalApiResponseGuard::decodeAssocObject($data);
    unset($data);
    if ($json === null) {
        return;
    }
    ExternalApiResponseGuard::run(
        'DOI content negotiation',
        static function () use ($template, $doi, $json): void {
            process_doi_json($template, $doi, $json);
        }
    );
}

/**
 * Safely follow a path through decoded associative JSON.
 *
 * @param array<mixed> $json
 * @param array<int|string> $path
 */
function doi_json_get(array $json, array $path): mixed {
    $value = $json;
    foreach ($path as $key) {
        if (!is_array($value) || !array_key_exists($key, $value)) {
            return null;
        }
        $value = $value[$key];
    }
    return $value;
}

function doi_json_scalar(mixed $value): ?string {
    return is_scalar($value) ? (string) $value : null;
}

/** The page count of a parent volume cannot identify the cited chapter. */
function whole_book_supplies_chapter_pages(Template $template, string $type): bool {
    return in_array($type, ['book', 'monograph', 'edited-book', 'reference-book'], true) &&
        !$template->blank_other_than_comments([...CHAPTER_ALIASES_AND_SCRIPT, 'trans-chapter']);
}

/** Decode one layer of URL escaping and preserve literal plus signs in DOI names. */
function doi_decode_transport(string $doi): string {
    $decoded = rawurldecode($doi);
    return mb_check_encoding($decoded, 'UTF-8') ? $decoded : $doi;
}

function doi_metadata_identifiers_match(string $reported, string $requested): bool {
    return mb_trim($reported) !== '' && mb_trim($requested) !== '' &&
        str_i_same(doi_decode_transport(mb_trim($reported)), doi_decode_transport(mb_trim($requested)));
}

/**
 * @param Template $template
 * @param string $doi
 * @param array<mixed> $json
 */
function process_doi_json(Template $template, string $doi, array $json): void {
    if (!array_key_exists('DOI', $json) && !array_key_exists('doi', $json)) {
        return;
    }
    foreach (['DOI', 'doi'] as $field) {
        if (array_key_exists($field, $json) && (!is_string($json[$field]) || !doi_metadata_identifiers_match($json[$field], $doi))) {
            return;
        }
    }
    $doi = doi_decode_transport($doi);
    $type = doi_json_scalar($json['type'] ?? null) ?? '';
    $container_title = $json['container-title'] ?? null;
    if (is_array($container_title)) {
        $container_title = $container_title[0] ?? null;
    }
    if (mb_stripos($doi, '10.1145/') === 0 &&
        (!in_array($type, ['article-journal', 'journal-article'], true) ||
            !is_string($container_title) || mb_trim($container_title) === '' ||
            (is_array($json['container-title'] ?? null) && count($json['container-title']) !== 1) ||
            !empty($json['ISBN']) || !empty($json['isbn-type']))) {
        // A single negotiated record is only sufficient for an identified ACM journal article.
        return;
    }
    $container_title = doi_json_scalar($container_title) ?? '';
    $title = $json['title'] ?? null;
    if (is_array($title)) {
        $title = count($title) === 1 ? ($title[0] ?? null) : null;
    }
    if (!$template->accept_cookie_absent_doi_metadata(
        doi_json_scalar($json['DOI'] ?? $json['doi'] ?? null) ?? '',
        doi_json_scalar($title) ?? '',
        in_array($type, ['book', 'monograph', 'edited-book', 'reference-book', 'chapter', 'book-chapter', 'book-section'], true) ? $container_title : ''
    )) {
        return;
    }
    if (
        in_array($type, ['article-journal', 'journal-article'], true) &&
        conference_citation_conflicts_with_journal($template, $container_title)
    ) {
        $template->conflicting_journal_doi = $doi;
        report_warning("Journal DOI does not match the cited proceedings: " . doi_link($doi));
        return;
    }

    /** @param mixed $data */
    $try_to_add_it = static function (string $name, $data) use($template, $doi, $type, $title): void {
        if ($name === 'journal' && $template->access_provider_source_field() !== '') {
            if (!in_array($type, ['article-journal', 'journal-article'], true) ||
                !doi_metadata_identifiers_match($template->get_without_comments_and_placeholders('doi'), $doi) ||
                ($template->has('title') && is_string($title) && !titles_are_similar($template->get('title'), $title))) {
                return;
            }
        } elseif ($template->has($name)) {
            return; // Not worth updating based upon DX
        }
        if (is_null($data)) {
            return;
        }
        while (is_array($data)) {
            if (!isset($data['0']) || isset($data['1'])) {
                return;
            }
            $data = $data['0'];
        }
        if (!is_scalar($data)) {
            return;
        }
        $data = (string) $data;
        if ($data === '') {
            return;
        }
        if ($data === 'Array') {
            return;
        }
        if ($data === 'Unknown') {
            return;
        }
        if (str_ends_with(mb_strtolower($data), '.pdf')) {
            return;
        }
        if (mb_strpos($name, 'author') !== false) { // Remove dates from names from 10.11501/ dois
            if (preg_match('~^(.+), \d{3,4}\-\d{3,4}$~', $data, $matched)) {
                $data = $matched[1];
            }
            if (preg_match('~^(.+), \d{3,4}\-$~', $data, $matched)) {
                $data = $matched[1];
            }
            if (preg_match('~^(.+), \-\d{3,4}$~', $data, $matched)) {
                $data = $matched[1];
            }
        }
        $template->add_if_new($name, $data, 'dx');
        return;
    };
    // BE WARNED:  this code uses the "@$var" method.
    // If the variable is not set, then PHP just passes null, then that is interpreted as a empty string
    if ($template->blank(['date', 'year'])) {
        $try_to_add_it('year', doi_json_get($json, ['issued', 'date-parts', 0, 0]));
        $try_to_add_it('year', doi_json_get($json, ['created', 'date-parts', 0, 0]));
        $try_to_add_it('year', doi_json_get($json, ['published-print', 'date-parts', 0, 0]));
    }
    $dx_unwrap = static function ($data): string {
        while (is_array($data)) {
            if (!isset($data['0']) || isset($data['1'])) {
                return '';
            }
            $data = $data['0'];
        }
        if (!is_scalar($data)) {
            return '';
        }
        return (string) $data;
    };
    $dx_issue = $dx_unwrap($json['issue'] ?? null);
    $dx_volume = $dx_unwrap($json['volume'] ?? null);
    if (should_skip_crossref_issue_as_volume_match($doi, $dx_volume, $dx_issue, $template->get_without_comments_and_placeholders('volume'))) {
        report_warning("CrossRef issue matches existing volume with no record volume; skipping issue for DOI: " . echoable($doi));
    } else {
        $try_to_add_it('issue', @$json['issue']);
    }
    $dx_pages = $json['page'] ?? ($json['pages'] ?? null); // CSL-JSON names the field "page"
    if (
        !whole_book_supplies_chapter_pages($template, $type) &&
        (!in_array($type, ['proceedings-article', 'conference-paper', 'paper-conference'], true) ||
            !spie_use_provider_locator($template, $doi, $json['publisher'] ?? null, doi_json_get($json, ['resource', 'primary', 'URL']),
                doi_json_scalar($title) ?? '', $container_title, $dx_volume, $dx_pages))
    ) {
        $try_to_add_it('pages', $dx_pages);
        $try_to_add_it('page', $dx_pages);
    }
    $try_to_add_it('volume', @$json['volume']);
    $try_to_add_it('isbn', doi_json_get($json, ['ISBN', 0]));
    $try_to_add_it('isbn', doi_json_get($json, ['isbn-type', 'value']));
    $try_to_add_it('isbn', doi_json_get($json, ['isbn-type', 0, 'value']));
    if (isset($json['author']) && is_array($json['author'])) {
        $i = 0;
        // Authors are added before the journal, so compare against the record's own container title
        foreach ($json['author'] as $auth) {
            if (!is_array($auth)) {
                continue;
            }
            $given = doi_json_scalar($auth['given'] ?? null) ?? '';
            $family = doi_json_scalar($auth['family'] ?? null) ?? '';
            $literal = doi_json_scalar($auth['literal'] ?? null) ?? '';
            $full_name = mb_strtolower(mb_trim($given . ' ' . $family . $literal));
            if (in_array($full_name, BAD_AUTHORS, true)) {
                break;
            }
            if ($container_title !== '' && $full_name !== '' && str_equivalent($full_name, $container_title)) {
                // Some journals credit themselves as author of editorials; the journal is already in |journal=
                report_inaction("Not adding journal name as author: " . echoable($full_name));
                continue; // $i is not advanced, so any later authors stay numbered consecutively
            }
            $i += 1;
            if ($family === '' && $given !== '') {
                $try_to_add_it('author' . (string) $i, $given);
            } else {
                $try_to_add_it('last' . (string) $i, $family);
                $try_to_add_it('first' . (string) $i, $given);
                $try_to_add_it('author' . (string) $i, $literal);
            }
        }
    }
    // A chapter may already have a complete roster from its verified parent volume.
    $is_book_chapter_citation = $template->wikiname() === 'cite book' && $template->has('chapter');
    if (isset($json['editor']) && is_array($json['editor']) && $template->wikiname() !== 'cite journal' &&
        (!$is_book_chapter_citation || crossref_book_chapter_missing_editors($template))) {
        $i = 0;
        foreach ($json['editor'] as $auth) {
            if (!is_array($auth)) {
                continue;
            }
            $i += 1;
            $given = doi_json_scalar($auth['given'] ?? null) ?? '';
            $family = doi_json_scalar($auth['family'] ?? null) ?? '';
            $literal = doi_json_scalar($auth['literal'] ?? null) ?? '';
            $full_name = mb_strtolower(mb_trim($given . ' ' . $family . $literal));
            if (in_array($full_name, BAD_AUTHORS, true)) {
                break;
            }
            if ($family === '' && $given !== '') {
                $try_to_add_it('editor' . (string) $i, $given);
            } else {
                $try_to_add_it('editor-last' . (string) $i, $family);
                $try_to_add_it('editor-first' . (string) $i, $given);
                $try_to_add_it('editor' . (string) $i, $literal);
            }
        }
    }
    // Publisher hiding as journal name - defective data
    if (isset($json['container-title']) && isset($json['publisher']) && ($json['publisher'] === $json['container-title'])) {
        unset($json['container-title']);   // @codeCoverageIgnore
    }

    if ($type === 'article-journal' ||
            $type === 'journal-article' ||
            $type === 'article' ||
            $type === 'proceedings-article' ||
            $type === 'conference-paper' ||
            $type === 'paper-conference' ||
            $type === 'entry' ||
            ($type === '' && (isset($json['container-title']) || doi_json_get($json, ['issn', 0]) !== null))) {
        $try_to_add_it('journal', @$json['container-title']);
        $try_to_add_it('title', @$json['title']);
    } elseif ($type === 'journal-issue') { // Very rare: Do not add "title": should be blank anyway.  Got this once from DOI:10.7592/fejf2015.62
        $try_to_add_it('journal', @$json['container-title']);  // @codeCoverageIgnore
    } elseif ($type === 'journal') { // Very rare: Do not add "title": should be blank anyway.  Got this once from DOI:10.1007/13539.2190-6009 and DOI:10.14296/rih/issn.1749.8155
        // Journal type identified; ISSN addition is disabled per request on bot talk page
    } elseif ($type === 'reference-entry' || $type === 'component') { // Very rare: reference-entry from 10.1002/14356007.a02_115.pub2, component from 10.3998/mpub.11422327.cmp.11
        $try_to_add_it('work', @$json['container-title']);    // @codeCoverageIgnore
        $try_to_add_it('title', @$json['title']);        // @codeCoverageIgnore
    } elseif ($type === 'monograph' || $type === 'book' || $type === 'edited-book') {
        $try_to_add_it('title', @$json['title']);
        $try_to_add_it('title', @$json['container-title']);// Usually not set, but just in case this instead of title is set
        $try_to_add_it('location', @$json['publisher-location']);
        $try_to_add_it('publisher', @$json['publisher']);
    } elseif ($type === 'reference-book') { // VERY rare
        $try_to_add_it('title', @$json['title']);          // @codeCoverageIgnore
        $try_to_add_it('title', @$json['container-title']);      // @codeCoverageIgnore
        $try_to_add_it('chapter', @$json['original-title']);    // @codeCoverageIgnore
        $try_to_add_it('location', @$json['publisher-location']); // @codeCoverageIgnore
        $try_to_add_it('publisher', @$json['publisher']);      // @codeCoverageIgnore
    } elseif ($type === 'chapter' || $type === 'book-chapter' || $type === 'book-section') {
        $try_to_add_it('title', @$json['container-title']);
        $try_to_add_it('chapter', @$json['title']);
        $try_to_add_it('location', @$json['publisher-location']);
        $try_to_add_it('publisher', @$json['publisher']);
    } elseif ($type === 'other' || $type === 'software') {
        if (isset($json['container-title'])) {
            $try_to_add_it('title', @$json['container-title']);
            $try_to_add_it('chapter', @$json['title']);
        } else {
            $try_to_add_it('title', @$json['title']);
        }
        $try_to_add_it('location', @$json['publisher-location']);
        $try_to_add_it('publisher', @$json['publisher']);
    } elseif ($type === 'dataset') {
        $try_to_add_it('type', 'Data Set');
        $try_to_add_it('title', @$json['title']);
        $try_to_add_it('location', @$json['publisher-location']);
        $try_to_add_it('publisher', @$json['publisher']);
        if (doi_json_get($json, ['categories', 1]) === null &&
                (($template->wikiname() === 'cite book') || $template->blank(WORK_ALIASES))) { // No journal/magazine set and can convert to book
            $try_to_add_it('chapter', doi_json_get($json, ['categories', 0]));  // Not really right, but there is no cite data set template
        }
    } elseif ($type === '' || $type === 'graphic' || $type === 'report' || $type === 'report-component') {  // Add what we can where we can
        $try_to_add_it('title', @$json['title']);
        $try_to_add_it('location', @$json['publisher-location']);
        $try_to_add_it('publisher', @$json['publisher']);
    } elseif ($type === 'thesis' || $type === 'dissertation' || $type === 'dissertation-thesis') {
        $template->change_name_to('cite thesis');
        $try_to_add_it('title', @$json['title']);
        $try_to_add_it('location', @$json['publisher-location']);
        $try_to_add_it('publisher', @$json['publisher']);
        $external_url = doi_json_scalar($json['URL'] ?? null);
        if ($external_url !== null && mb_stripos($external_url, 'hdl.handle.net') !== false) {
            $template->get_identifiers_from_url($external_url);
        }
    } elseif ($type === 'standard') {
        $try_to_add_it('title', @$json['title']);
        $try_to_add_it('location', @$json['publisher-location']);
        $try_to_add_it('publisher', doi_json_get($json, ['standards-body', 'name']));
        $try_to_add_it('publisher', @$json['publisher']);
        $external_url = doi_json_scalar($json['URL'] ?? null);
        if ($external_url !== null && mb_stripos($external_url, 'hdl.handle.net') !== false) {
            $template->get_identifiers_from_url($external_url);
        }
    } elseif ($type === 'posted-content' || $type === 'grant' || $type === 'song' || $type === 'motion_picture' || $type === 'patent' || $type === 'database') { // posted-content is from bioRxiv
        $try_to_add_it('title', @$json['title']);
    } else {
        $try_to_add_it('title', @$json['title']);                          // @codeCoverageIgnore
        if (!HTML_OUTPUT) {
            /** @psalm-suppress TaintedInput */
            print_r($json);                              // @codeCoverageIgnore
        }
        report_minor_error('DOI returned unexpected data type ' . echoable($type) . ' for ' . doi_link($doi));    // @codeCoverageIgnore
    }
    return;
}

function parse_crossref_newapi_response(string $response): ?object {
    $json = ExternalApiResponseGuard::decodeObject($response);
    if ($json === null) {
        return null;
    }
    if (!isset($json->status) || !is_string($json->status) || $json->status !== 'ok') {
        return null;
    }
    if (!isset($json->message) || !is_object($json->message)) {
        return null;
    }
    $message = $json->message;
    $strict_titles = in_array($message->type ?? null, ['proceedings-article', 'book-chapter'], true);
    foreach (['title', 'subtitle'] as $field) {
        if ($strict_titles && property_exists($message, $field) && !is_array($message->{$field})) {
            return null;
        }
        if (!isset($message->{$field})) {
            continue;
        }
        if (!is_array($message->{$field})) {
            return null;
        }
        foreach ($message->{$field} as $index => $value) {
            if (!is_scalar($value)) {
                return null;
            }
            if ($strict_titles && !is_string($value)) {
                return null;
            }
            $message->{$field}[$index] = (string) $value;
        }
    }
    foreach (['type', 'article-number'] as $field) {
        if (isset($message->{$field}) && !is_scalar($message->{$field})) {
            return null;
        }
    }
    return $message;
}

/** A paper title may match across versions even when the publication venues differ. */
function conference_citation_conflicts_with_journal(Template $template, string $journal): bool {
    $event = $template->get_without_comments_and_placeholders('conference');
    $proceedings = $template->get_without_comments_and_placeholders('book-title');
    if ($event === '' && $template->wikiname() !== 'cite conference') {
        if ($template->blank_other_than_comments(CHAPTER_ALIASES_AND_SCRIPT)) {
            return false;
        }
        if ($proceedings === '') {
            $proceedings = $template->get_without_comments_and_placeholders('title');
        }
        if (!preg_match('~\b(?:proceedings|proc\.?)\s+.*\b(?:conference|symposium|workshop|meeting|congress|colloquium)\b~isu', $proceedings)) {
            return false;
        }
    }
    return $journal === '' || (!str_equivalent($proceedings, $journal) && !str_equivalent($event, $journal));
}

function isCrossRefReviewConfusion(Template $template, object $msg, string $doi = ''): bool {
    if (!function_exists('isBookCitationForReviewGuard') || !isBookCitationForReviewGuard($template)) {
        return false;
    }
    // Only SPIE proceedings qualify for this exception. Other proceedings
    // citations must retain the book-review safeguard (e.g. AIP).
    if (str_starts_with($doi, '10.1117/12.') &&
        in_array($msg->type ?? '', ['proceedings-article', 'conference-paper', 'paper-conference'], true)) {
        return false;
    }
    $container = '';
    if (isset($msg->{'container-title'}) && is_array($msg->{'container-title'}) && isset($msg->{'container-title'}[0]) && is_string($msg->{'container-title'}[0])) {
        $container = (string) $msg->{'container-title'}[0];
    } elseif (isset($msg->journal_title) && is_string($msg->journal_title)) {
        $container = (string) $msg->journal_title;
    }
    // Any container title or volume/page/issue indicates a journal record; for book-review confusion we treat any such as journal-like.
    // The Narrow check is title similarity, not container breadth.
    $journalLike = $container !== '' || isset($msg->volume) || isset($msg->page) || isset($msg->issue);
    if (!$journalLike) {
        return false;
    }
    $title = '';
    if (isset($msg->title) && is_array($msg->title) && isset($msg->title[0]) && is_string($msg->title[0])) {
        $title = (string) $msg->title[0];
    } elseif (isset($msg->article_title) && is_string($msg->article_title)) {
        $title = (string) $msg->article_title;
    }
    if ($title === '' || $template->get('title') === '') {
        return false;
    }
    if (!titles_are_similar($template->get('title'), $title)) {
        return false;
    }
    return true;
}

/**
 * Royal Society backfile records file the volume number in the issue field with no volume.
 * Skip such an issue when it textually matches the citation's volume.
 */
function should_skip_crossref_issue_as_volume_match(string $doi, string $crossref_volume, string $crossref_issue, string $citation_volume): bool {
    $doi_lower = mb_strtolower($doi);
    if (mb_strpos($doi_lower, '10.1098/rstl') !== 0 && mb_strpos($doi_lower, '10.1098/rspl') !== 0) {
        return false;
    }
    if (mb_trim($crossref_volume) !== '' || mb_trim($crossref_issue) === '' || mb_trim($citation_volume) === '') {
        return false;
    }
    return mb_strtolower(mb_trim($crossref_issue)) === mb_strtolower(mb_trim($citation_volume));
}

/**
 * Return an empty object for no response and null for a rejected response.
 * @todo look at using instead https://doi.crossref.org/openurl/?pid=email@address.com&id=doi:10.1080/00222938700771131&redirect=no&format=unixref This API can get article numbers in addition to page numbers. Will need to use exist DX code, and add all the extra checks cross ref code has
 */
function query_crossref_newapi(string $doi): ?object {
    static $ch = null;
    if ($ch === null) {
        $ch = bot_curl_init(1.0,
            [CURLOPT_USERAGENT => BOT_CROSSREF_USER_AGENT],
            4 * 1024 * 1024 );
    }
    /** @psalm-taint-escape file */
    $url = "https://api.crossref.org/v1/works/" . doi_encode($doi) . "?mailto=" . CROSSREFUSERNAME;
    curl_setopt($ch, CURLOPT_URL, $url);
    $json = bot_curl_exec($ch);
    $transfer = bot_curl_last_transfer($ch);
    $http_code = $transfer['http_code'];
    if ((bot_curl_size_limit_log_context()[$ch]['oversize'] ?? null) !== null) {
        return null;
    }
    if ($http_code === 429 || ($http_code >= 500 && $http_code < 600)) {
        GadgetDeadline::pause(2);
        return new stdClass();
    }
    if ($http_code !== 0 && $http_code !== 200) {
        return null;
    }
    if (!$transfer['ok'] && ($http_code === 200 || ($transfer['errno'] !== 0 && $json !== ''))) {
        return null;
    }
    $result = parse_crossref_newapi_response($json);
    if ($result === null) {
        GadgetDeadline::pause(2);
        return $http_code === 0 && $json === '' ? new stdClass() : null;
    }
    unset($json);

    // A bunch of stuff we will never use - make dubug messages and memory smaller

    unset(  $result->reference, $result->assertion, $result->{'reference-count'},
            $result->deposited, $result->link, $result->{'update-policy'}, $result->{'is-referenced-by-count'},
            $result->member, $result->score, $result->prefix, $result->source,
            $result->abstract, $result->URL, $result->{'content-domain'},
            $result->{'short-container-title'}, $result->license,
            $result->indexed, $result->{'references-count'}, $result->resource,
            $result->subject, $result->language);
    if (($result->type ?? null) !== 'book-chapter') {
        unset($result->relation);
    }

    if (get_object_vars($result) === []) {
        return null;
    }
    HandleCache::$cache_active[$doi] = true;
    HandleCache::check_memory_use();
    return $result;
}

function get_doi_from_crossref(Template $template): void {
    static $ch = null;
    if ($ch === null) {
        $ch = bot_curl_init(1.0, [CURLOPT_USERAGENT => BOT_CROSSREF_USER_AGENT], 8 * 1024 * 1024);
    }
    set_time_limit(120);
    if ($template->has('doi')) {
        return;
    }
    report_action("Checking CrossRef database for doi. ");
    $page_range = $template->page_range();
    $year = null;
    if (preg_match('~\A[ \t\r\n\f\v]*\+?([12]\d{3})~D', $template->year(), $year_match) === 1) {
        $year = parse_decimal_integer($year_match[1]);
    }
    $data = [
        'title' => de_wikify($template->get('title'), true),
        'journal' => de_wikify($template->get('journal'), true),
        'author' => $template->first_surname(),
        'year' => $year,
        'volume' => $template->get('volume'),
        'start_page' => (string) @$page_range[1],
        'end_page' => (string) @$page_range[2],
        'issn' => $template->get('issn'),
    ];

    if ($data['year'] === null || $data['year'] < 1900 || $data['year'] > (int) date("Y") + 3) {
        $data['year'] = null;
    } else {
        $data['year'] = (string) $data['year'];
    }
    $start_page_number = parse_decimal_integer_prefix($data['start_page']);
    $end_page_number = parse_decimal_integer_prefix($data['end_page']);
    if (
        $start_page_number !== null &&
        $end_page_number !== null &&
        $end_page_number < $start_page_number
    ) {
        $data['end_page'] = null;
    }

    $novel_data = false;
    foreach ($data as $key => $value) {
        if ($value !== null && $value !== '') {
            if (!$template->api_has_used('crossref', equivalent_parameters($key))) {
                $novel_data = true;
            }
            $template->record_api_usage('crossref', $key);
        }
    }

    if (!$novel_data) {
        return;
    }
    // They already allow some fuzziness in matches
    if (($data['journal'] || $data['issn']) && ($data['start_page'] !== '' || $data['author'])) {
        /**
         * @psalm-taint-escape ssrf
         * @psalm-taint-escape file
         */
        $url =
        "https://www.crossref.org/openurl/?noredirect=TRUE&pid=" .
        CROSSREFUSERNAME .
        ($data['title'] ? "&atitle=" . urlencode($data['title']) : '') .
        ($data['author'] ? "&aulast=" . urlencode($data['author']) : '') .
        ($data['start_page'] !== '' ? "&spage=" . urlencode($data['start_page']) : '') .
        ($data['end_page'] !== null && $data['end_page'] !== '' ? "&epage=" . urlencode($data['end_page']) : '') .
        ($data['year'] ? "&date=" . urlencode($data['year']) : '') .
        ($data['volume'] !== '' ? "&volume=" . urlencode($data['volume']) : '') .
        ($data['issn'] ? "&issn=" . urlencode($data['issn']) : "&title=" . urlencode($data['journal'])) .
        "&mailto=" .
        CROSSREFUSERNAME; // do not encode crossref email
        curl_setopt($ch, CURLOPT_URL, $url);
        $xml = bot_curl_exec($ch);
        $result = parse_crossref_xml_response($xml);
        unset($xml);
        if ($result === null) {
            report_warning("Error loading simpleXML file from CrossRef."); // @codeCoverageIgnore
            return; // @codeCoverageIgnore
        }
        if (!isset($result->query_result->body->query)) {
            report_warning("Unexpected simpleXML file from CrossRef."); // @codeCoverageIgnore
            return; // @codeCoverageIgnore
        }
        $result = $result->query_result->body->query;
        if ((string) $result->attributes()->status === 'malformed') {
            report_minor_error("Cannot search CrossRef: " . echoable((string) $result->msg)); // @codeCoverageIgnore
        } elseif ((string) $result->attributes()->status === "resolved") {
            if (!isset($result->doi)) {
                return;
            }
            $doi = (string) $result->doi;
            if (in_array($doi, BAD_DOIS_FROM_CROSSREF, true)) {
                return;
            }
            // Book review confusion check for OpenURL path
            $tmpMsg = (object) [
                'title' => isset($result->article_title) ? [(string) $result->article_title] : [],
                'container-title' => isset($result->journal_title) ? [(string) $result->journal_title] : [],
                'volume' => isset($result->volume) ? (string) $result->volume : null,
                'page' => isset($result->first_page) ? (string) $result->first_page : null,
            ];
            if (isCrossRefReviewConfusion($template, $tmpMsg)) {
                report_info("Book review confusion rejected for OpenURL doi:" . doi_link($doi) . " — not adding to book citation");
                return;
            }
            report_inline(" Successful!");
            $template->add_if_new('doi', $doi);
            return;
        }
    }
    return;
}

/**
 * Parse bioRxiv/medRxiv publication metadata without trusting nested types.
 */
function parse_biorxiv_publication_response(string $json, ?string &$api_status = null): ?string {
    $api_status = null;
    $data = ExternalApiResponseGuard::decodeObject($json);
    if ($data === null) {
        return null;
    }

    if (isset($data->messages) && is_array($data->messages) && isset($data->messages[0]) &&
        is_object($data->messages[0]) && isset($data->messages[0]->status) &&
        is_string($data->messages[0]->status)) {
        $status = mb_trim((string) $data->messages[0]->status);
        if ($status !== '') {
            $api_status = $status;
        }
    }

    if (!isset($data->collection) || !is_array($data->collection) ||
        !isset($data->collection[0]) || !is_object($data->collection[0])) {
        return null;
    }

    $article = $data->collection[0];
    foreach (['published_doi', 'published'] as $field) {
        if (!isset($article->{$field}) || !is_string($article->{$field})) {
            continue;
        }
        $published_doi = mb_trim((string) $article->{$field});
        if ($published_doi !== '' && $published_doi !== 'NA') {
            return $published_doi;
        }
    }

    return null;
}

/**
 * Check if bioRxiv/medRxiv preprint published via bioRxiv API.
 *
 * @param string $doi DOI (10.1101/* or 10.64898/*)
 * @param string $server Server type: 'biorxiv' or 'medrxiv' (default: 'biorxiv')
 * @param string|null &$api_status API status message (if present)
 * @return string|null Published DOI or null
 */
function get_biorxiv_published_doi(
    string $doi,
    string $server = 'biorxiv',
    ?string &$api_status = null
): ?string {
    $api_status = null;

    if (!rxiv_id_valid($doi, $server)) {
        return null;
    }

    $doi = preg_replace('~v\d+$~', '', $doi); // Remove trailing versions

    // Validate server parameter to prevent SSRF - use explicit literal values
    if ($server === 'biorxiv') {
        $api_server = 'biorxiv';
    } elseif ($server === 'medrxiv') {
        $api_server = 'medrxiv';
    } else {
        return null;
    }

    static $ch = null;
    if ($ch === null) {
        $ch = bot_curl_init(1.0,
            [CURLOPT_USERAGENT => BOT_CROSSREF_USER_AGENT],
            16 * 1024 * 1024);
    }

    /** @psalm-taint-escape file */
    $url = "https://api.biorxiv.org/details/" . $api_server . "/" . doi_encode($doi) . "/na/json"; // Force JSON, just in case default changes
    curl_setopt($ch, CURLOPT_URL, $url);
    $json = bot_curl_exec($ch);
    $published_doi = parse_biorxiv_publication_response($json, $api_status);
    if ($published_doi !== null) {
        $is_biorxiv_doi = (mb_strpos($published_doi, '10.1101/') === 0);
        $is_alt_biorxiv_doi = (mb_strpos($published_doi, '10.64898/') === 0);
        if (!$is_biorxiv_doi && !$is_alt_biorxiv_doi) {
            if (doi_works($published_doi)) {
                return $published_doi;
            }
            bot_debug_log("Got bad DOI from biorxiv: " . echoable($published_doi));
        }
    }
    return null;
}
