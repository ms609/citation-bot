<?php

declare(strict_types=1);

/*
 * CS1 self-validation harness.
 *
 * Runs a matrix of citation templates through the bot's real expansion
 * machinery (fast and slow modes) and flags any expanded output that would
 * trigger a CS1 error, per the encodable rules from Help:CS1 errors and
 * Module:Citation/CS1.  Every checker rule cites its source; see AGENTS.md.
 *
 * Usage (from the repository root):
 *   php tools/cs1_harness.php            # fast mode
 *   php tools/cs1_harness.php --slow     # slow mode
 *   php tools/cs1_harness.php --list     # print the matrix without running
 *
 * The harness needs no credentials. Full expansion cases use fabricated
 * identifiers, and reported conversion cases run directly without enrichment.
 * Exit code is 1 if any "must-pass" case violates the CS1 rules, or if a
 * known-gap case unexpectedly resolves (an XPASS that must be converted).
 */

set_time_limit(0);

// ---------------------------------------------------------------------------
// Bootstrap (must come before any class use)
// ---------------------------------------------------------------------------

$slow_mode = in_array('--slow', $argv ?? [], true);
if (!defined('SLOW_MODE')) {
    define('SLOW_MODE', $slow_mode);
}

// Force CI semantics: report_error() triggers an error (see handler below)
// instead of silently exit(0)ing, so a mid-expansion problem becomes a
// per-case failure rather than killing the whole run.
putenv('CI=1');

// constants.php reads PUBLIC_BASE_URL at load time; provide the same
// fallbacks env.php.example would set in production.
if (!getenv('PUBLIC_BASE_URL')) {
    putenv('PUBLIC_BASE_URL=https://citations.toolforge.org');
}
if (!getenv('ALLOWED_HOSTS')) {
    putenv('ALLOWED_HOSTS=citations.toolforge.org');
}
if (!getenv('ALLOWED_ORIGINS')) {
    putenv('ALLOWED_ORIGINS=https://citations.toolforge.org');
}

// setup.php re-defines SLOW_MODE; our definition wins, and we swallow the
// redundant-redefinition warning it would otherwise emit.
set_error_handler(static function (int $severity, string $message): bool {
    return mb_strpos($message, 'already defined') !== false;
});
$old_error_level = error_reporting(E_ALL & ~E_WARNING);
if (file_exists(dirname(__DIR__) . '/env.php')) {
    /** @psalm-suppress MissingFile */
    include_once dirname(__DIR__) . '/env.php';
}
require_once __DIR__ . '/../src/includes/setup.php';
error_reporting($old_error_level);
restore_error_handler();

// Convert report_error()'s trigger_error() into a catchable exception.
// Errors suppressed with @ are honored (in PHP 8 the @ operator leaves
// error_reporting() set to the insuppressible levels only), matching how
// PHPUnit's own error handler behaves. Only the report_* trigger_error()
// severities (and fatal-ish errors) are escalated, so native E_WARNING,
// E_NOTICE, and E_DEPRECATED pass through and results do not vary with the
// PHP version or incidental codebase warnings.
set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0): bool {
    $insuppressible = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR;
    if ((error_reporting() & ~$insuppressible) === 0) {
        // Error was suppressed with @.
        return true;
    }
    if (($severity & (E_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR | E_USER_WARNING | E_USER_NOTICE)) !== 0) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }
    return true;
});

// setup.php skips channel creation under CI; we need the handle ourselves.
Zotero::create_ch_zotero();

// ---------------------------------------------------------------------------
// CS1 rule data (mirrors the audit and the bot's own coupled-parameter logic)
// ---------------------------------------------------------------------------

const PERIODICAL_PARAMS = ['work', 'journal', 'newspaper', 'magazine', 'website', 'periodical'];

// Module:Citation/CS1 emits err_periodical_ignored only for cite book and
// cite encyclopedia with a periodical set (plus {{citation}} with both
// encyclopedia and a periodical).  Other templates silently drop the param.
// encyclopedia/encyclopaedia elsewhere emit the *different*
// err_parameter_ignored ("Unknown parameter"), which this checker does not
// track.  Script-/trans-periodical variants are unchecked (known hole).
const PERIODICAL_IGNORING_TEMPLATES = ['cite book', 'cite encyclopedia', 'cite encyclopaedia'];

// CS1 templates that ignore |chapter= (and its contribution/article/entry/
// section aliases): cite web, cite news, cite journal, cite magazine, cite
// press release, cite podcast, cite newsgroup, and {{citation}} with work.
const CHAPTER_IGNORING_TEMPLATES = [
    'cite web', 'cite news', 'cite newspaper', 'cite journal', 'cite magazine',
    'cite periodical', 'cite press release', 'cite podcast', 'cite newsgroup',
];

const CHAPTER_PARAMS = ['chapter', 'contribution', 'article', 'entry', 'section'];

// Component forms of |chapter= and its aliases that Module:Citation/CS1 also
// reports as "|chapter= ignored" (err_chapter_ignored checks Chapter,
// TransChapter, ChapterURL, ScriptChapter, and ChapterFormat).
const CHAPTER_COMPONENT_PARAMS = [
    'chapter-url', 'contribution-url', 'article-url', 'entry-url', 'section-url',
    'chapter-format', 'contribution-format', 'article-format', 'entry-format', 'section-format',
    'trans-chapter', 'trans-contribution', 'trans-article', 'trans-entry', 'trans-section',
    'script-chapter', 'script-contribution', 'script-article', 'script-entry', 'script-section',
];

// CS1 periodical templates that report "periodical has ISBN" for any ISBN.
const PERIODICAL_TEMPLATES = ['cite web', 'cite journal', 'cite magazine', 'cite news'];

const ACCESS_PARAMS = [
    'url-access' => ['url', 'URL'],
    'chapter-url-access' => ['chapter-url', 'chapterurl'],
    'contribution-url-access' => ['contribution-url', 'contributionurl'],
    'article-url-access' => ['article-url', 'articleurl'],
    'entry-url-access' => ['entry-url', 'entryurl'],
    'section-url-access' => ['section-url', 'sectionurl'],
    'event-url-access' => ['event-url', 'eventurl'],
    'lay-url-access' => ['lay-url', 'layurl'],
    'transcript-url-access' => ['transcript-url', 'transcripturl'],
    'map-url-access' => ['map-url', 'mapurl'],
    'doi-access' => ['doi'],
];

// Alias groups for the url/archive/access-date family. The bot normally
// canonicalizes these aliases before output (so the checker usually sees the
// canonical names); the groups are defense-in-depth so the rules also hold if
// an alias form ever survives expansion.
const URL_PARAMS = ['url', 'URL'];
const CHAPTER_URL_PARAMS = ['chapter-url', 'chapterurl'];
const ARCHIVE_URL_PARAMS = ['archive-url', 'archiveurl'];
const ARCHIVE_DATE_PARAMS = ['archive-date', 'archivedate'];
const ACCESS_DATE_PARAMS = ['access-date', 'accessdate'];

const TRANS_PARAMS = [
    'trans-title' => ['title', 'script-title'],
    'trans-chapter' => ['chapter', 'script-chapter'],
    'trans-article' => ['article', 'script-article'],
    'trans-contribution' => ['contribution', 'script-contribution'],
    'trans-entry' => ['entry', 'script-entry'],
    'trans-map' => ['map', 'script-map'],
    'trans-quote' => ['quote', 'script-quote'],
    'trans-journal' => ['journal', 'script-journal'],
    'trans-work' => ['work', 'script-work'],
    'trans-magazine' => ['magazine', 'script-magazine'],
    'trans-newspaper' => ['newspaper', 'script-newspaper'],
    'trans-website' => ['website', 'script-website'],
    'trans-encyclopaedia' => ['encyclopaedia', 'script-encyclopaedia'],
    'trans-encyclopedia' => ['encyclopedia', 'script-encyclopedia'],
    'trans-periodical' => ['periodical', 'script-periodical'],
    'trans-section' => ['section', 'script-section'],
];

const TEXT_PARAMS = ['title', 'chapter', 'series', 'journal', 'work', 'magazine', 'newspaper', 'website', 'publisher', 'edition', 'volume', 'issue', 'pages', 'quote', 'trans-title'];

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

function reset_bot_state(): void {
    Template::$all_templates = [];
    Template::$date_style = DateStyle::DATES_WHATEVER;
    Template::$name_list_style = VancStyle::NAME_LIST_STYLE_DEFAULT;
    Template::$page_display_authors = '';
    Zotero::block_zotero();
    AdsAbsControl::big_give_up();
    AdsAbsControl::small_give_up();
}

/** @return array<int, Template> */
function expand_citation(string $wikitext): array {
    reset_bot_state();
    $page = new Page();
    $page->parse_text($wikitext);
    $page->expand_text();
    $templates = [];
    foreach ($page->extract_object('Template') as $template) {
        /** @var Template $template */
        $wikiname = $template->wikiname();
        if (mb_strpos($wikiname, 'cite ') === 0 || $wikiname === 'citation') {
            $templates[] = $template;
        }
    }
    return $templates;
}

/**
 * @param Template $template
 * @param list<string> $names
 */
function has_any(Template $template, array $names): bool {
    foreach ($names as $name) {
        if ($template->has($name)) {
            return true;
        }
    }
    return false;
}

function has_external_link(string $value): bool {
    return preg_match('~\[\s*https?://~i', $value) === 1;
}

// ---------------------------------------------------------------------------
// The CS1 checker
// ---------------------------------------------------------------------------

/** @return array<int, string> */
function check_citation(Template $template): array {
    $violations = [];
    $name = $template->wikiname();

    // R1: title, trans-title, or script-title present and non-empty.
    // CS1 only errors when all three are missing.
    if (!$template->has('title') && !$template->has('trans-title') && !$template->has('script-title')) {
        $violations[] = 'title-empty: CS1 "Missing or empty |title="';
    }

    // R2: trans-<param> requires its base parameter.
    foreach (TRANS_PARAMS as $trans => $bases) {
        if ($template->has($trans) && !has_any($template, $bases)) {
            $violations[] = "orphaned $trans: CS1 \"|$trans= requires |" . $bases[0] . "=\"";
        }
    }

    // R3: <param>-access requires its base URL/DOI parameter (all alias forms).
    foreach (ACCESS_PARAMS as $access => $bases) {
        if ($template->has($access) && !has_any($template, $bases)) {
            $violations[] = "orphaned $access: CS1 \"|$access= requires |" . $bases[0] . "=\"";
        }
    }

    // R4: ISBN check-digit/prefix validation.
    if ($template->has('isbn') && !isbn_valid($template->get('isbn'))) {
        $violations[] = 'isbn-invalid: CS1 "Check |isbn= value"';
    }

    // R5: archive-url/archive-date coupling (alias spellings included).
    if (has_any($template, ARCHIVE_URL_PARAMS) && !has_any($template, ARCHIVE_DATE_PARAMS)) {
        $violations[] = 'archive-url-without-date: CS1 "|archive-url= requires |archive-date="';
    }
    if (has_any($template, ARCHIVE_DATE_PARAMS) && !has_any($template, ARCHIVE_URL_PARAMS)) {
        $violations[] = 'archive-date-without-url: CS1 "|archive-date= requires |archive-url="';
    }
    if (has_any($template, ARCHIVE_URL_PARAMS) && !has_any($template, URL_PARAMS)) {
        $violations[] = 'archive-url-without-url: CS1 "|archive-url= requires |url="';
    }

    // R6: access-date requires url or chapter-url (alias spellings included).
    // CS1 does NOT accept archive-url as satisfying (Module:Citation/CS1).
    if (has_any($template, ACCESS_DATE_PARAMS) && !has_any($template, URL_PARAMS) && !has_any($template, CHAPTER_URL_PARAMS)) {
        $violations[] = 'access-date-orphaned: CS1 "|access-date= requires |url="';
    }

    // R7: no bare external links in free-text parameters.
    foreach (TEXT_PARAMS as $param) {
        if ($template->has($param) && has_external_link($template->get($param))) {
            $violations[] = "external-link-in-$param: CS1 \"External link in |$param=\"";
        }
    }

    // R8: periodical parameters are ignored in cite book/encyclopedia only.
    $periodical_ignored = in_array($name, PERIODICAL_IGNORING_TEMPLATES, true);
    if (!$periodical_ignored && $name === 'citation') {
        $periodical_ignored = $template->has('encyclopedia') && has_any($template, PERIODICAL_PARAMS);
    }
    if ($periodical_ignored) {
        foreach (PERIODICAL_PARAMS as $param) {
            if ($template->has($param)) {
                $violations[] = "$param-in-$name: CS1 \"|$param= ignored\"";
            }
        }
    }

    // R9: cite web errors only when both |url= and |archive-url= are missing.
    if ($name === 'cite web' && !has_any($template, URL_PARAMS) && !has_any($template, ARCHIVE_URL_PARAMS)) {
        $violations[] = 'cite-web-without-url: CS1 "Missing or empty |url="';
    }

    // R10: identifier templates require their identifier.
    if ($name === 'cite arxiv' && !$template->has('arxiv') && !$template->has('eprint')) {
        $violations[] = 'arxiv-required: CS1 "|arxiv= required"';
    }
    if ($name === 'cite biorxiv' && !$template->has('biorxiv')) {
        $violations[] = 'biorxiv-required: CS1 "|biorxiv= required"';
    }
    if ($name === 'cite medrxiv' && !$template->has('medrxiv')) {
        $violations[] = 'medrxiv-required: CS1 "|medrxiv= required"';
    }
    if ($name === 'cite ssrn' && !$template->has('ssrn')) {
        $violations[] = 'ssrn-required: CS1 "|ssrn= required"';
    }

    // R11: cite document requires a publisher.
    if ($name === 'cite document' && !$template->has('publisher')) {
        $violations[] = 'document-without-publisher: CS1 "Cite document requires |publisher="';
    }

    // R12: doi-broken-date requires doi.
    if ($template->has('doi-broken-date') && !$template->has('doi')) {
        $violations[] = 'doi-broken-date-orphaned: CS1 "|doi-broken-date= requires |doi="';
    }

    // R13: format parameters require their url base.
    if ($template->has('format') && !has_any($template, URL_PARAMS)) {
        $violations[] = 'format-orphaned: CS1 "|format= requires |url="';
    }
    if ($template->has('chapter-format') && !has_any($template, CHAPTER_URL_PARAMS)) {
        $violations[] = 'chapter-format-orphaned: CS1 "|chapter-format= requires |chapter-url="';
    }

    // R14: pmc-embargo-date requires pmc.
    if ($template->has('pmc-embargo-date') && !$template->has('pmc')) {
        $violations[] = 'pmc-embargo-date-orphaned: CS1 "|pmc-embargo-date= requires |pmc="';
    }

    // R15: url and title-link must not both be present.
    if (has_any($template, URL_PARAMS) && $template->has('title-link')) {
        $violations[] = 'url-title-link-conflict: CS1 "URL-wikilink conflict"';
    }

    // R16: identifier format checks (validators mirror CS1's structural rules).
    if (($template->has('arxiv') && !arxiv_id_valid($template->get('arxiv'))) ||
        ($template->has('eprint') && !arxiv_id_valid($template->get('eprint')))) {
        $violations[] = 'arxiv-malformed: CS1 "Check |arxiv= value"';
    }
    if ($template->has('pmid') && !pmid_valid($template->get('pmid'))) {
        $violations[] = 'pmid-malformed: CS1 "Check |pmid= value"';
    }
    if ($template->has('pmc') && !pmc_valid($template->get('pmc'))) {
        $violations[] = 'pmc-malformed: CS1 "Check |pmc= value"';
    }
    if ($template->has('bibcode') && !bibcode_valid($template->get('bibcode'))) {
        $violations[] = 'bibcode-malformed: CS1 "Check |bibcode= <message>"';
    }
    if ($template->has('doi') && !doi_valid($template->get('doi'))) {
        $violations[] = 'doi-malformed: CS1 "Check |doi= value"';
    }
    if ($template->has('ssrn') && !ssrn_valid($template->get('ssrn'))) {
        $violations[] = 'ssrn-malformed: CS1 "Check |ssrn= value"';
    }
    if ($template->has('s2cid') && !s2cid_valid($template->get('s2cid'))) {
        $violations[] = 's2cid-malformed: CS1 "Check |s2cid= value"';
    }
    if ($template->has('jstor') && !jstor_valid($template->get('jstor'))) {
        $violations[] = 'jstor-malformed: CS1 "Check |jstor= value"';
    }
    if ($template->has('hdl') && !hdl_valid($template->get('hdl'))) {
        $violations[] = 'hdl-malformed: CS1 "Check |hdl= value"';
    }
    if ($template->has('oclc') && !oclc_valid($template->get('oclc'))) {
        $violations[] = 'oclc-malformed: CS1 "Check |oclc= value"';
    }
    // Ambiguous explicit OL/LCCN values are reported for review and preserved.
    if ($template->has('ol') && !ol_valid($template->get('ol'))) {
        $violations[] = 'ol-malformed: CS1 "Check |ol= value"';
    }
    if ($template->has('lccn') && !lccn_valid($template->get('lccn'))) {
        $violations[] = 'lccn-malformed: CS1 "Check |lccn= value"';
    }
    if ($template->has('doi') && !doi_registrant_valid($template->get('doi'))) {
        $violations[] = 'doi-registrant-malformed: CS1 "Check |doi= value"';
    }
    foreach (['biorxiv', 'medrxiv'] as $param) {
        if ($template->has($param)) {
            if (!rxiv_id_valid(rxiv_doi_from_id($template->get($param)), $param) ||
                rxiv_citation_id($template->get($param), $param) !== $template->get($param)) {
                $violations[] = "rxiv-malformed: invalid |$param= identifier";
            }
        }
    }

    // R17: generic names trigger CS1 "Cite uses generic name".
    foreach (['last', 'first', 'author', 'last1', 'first1', 'author1', 'editor', 'editor1', 'editor-last', 'editor1-last', 'editor-first', 'editor1-first'] as $param) {
        if ($template->has($param) && is_generic_name($template->get($param))) {
            $violations[] = "generic-name-in-$param: CS1 \"Cite uses generic name\"";
        }
    }

    // R18: generic titles trigger CS1 "Cite uses generic title".
    if ($template->has('title') && is_generic_title($template->get('title'))) {
        $violations[] = 'generic-title: CS1 "Cite uses generic title"';
    }

    // R19: url must be structurally valid (CS1 "Check |url= value").
    if ($template->has('url') && !url_valid($template->get('url'))) {
        $violations[] = 'url-malformed: CS1 "Check |url= value"';
    }

    // R20: archive-url must not be a save-command or wildcard URL (CS1 "|archive-url= is malformed").
    foreach (ARCHIVE_URL_PARAMS as $archive_param) {
        if ($template->has($archive_param) && !archive_url_valid($template->get($archive_param))) {
            $violations[] = 'archive-url-malformed: CS1 "|archive-url= is malformed"';
        }
    }

    // R21: |archive-date= / |archive-url= timestamp mismatch
    // (Module:Citation/CS1 err_archive_date_url_ts_mismatch).  Only archive.org
    // snapshot URLs carry an extractable 14-digit timestamp; when |archive-date=
    // is a YYYY-MM-DD date (the form the bot emits) and does not match it, CS1
    // reports a mismatch.
    foreach (ARCHIVE_URL_PARAMS as $archive_param) {
        if (!$template->has($archive_param) || !has_any($template, ARCHIVE_DATE_PARAMS)) {
            continue;
        }
        if (preg_match('~^https?://(?:www\.|web\.)?archive\.org/web/(\d{14})/~i', $template->get($archive_param), $matches) !== 1) {
            continue;
        }
        $timestamp_ymd = mb_substr($matches[1], 0, 4) . '-' . mb_substr($matches[1], 4, 2) . '-' . mb_substr($matches[1], 6, 2);
        foreach (ARCHIVE_DATE_PARAMS as $archive_date_param) {
            if (!$template->has($archive_date_param)) {
                continue;
            }
            $archive_date = $template->get($archive_date_param);
            if (preg_match('~^\d{4}-\d{2}-\d{2}$~', $archive_date) === 1 && $archive_date !== $timestamp_ymd) {
                $violations[] = 'archive-timestamp-mismatch: CS1 "|archive-date= / |archive-url= timestamp mismatch"';
            }
        }
    }

    // R22: chapter parameters are ignored in templates without chapters.
    // {{citation}} counts when it uses |work= or any of its aliases.
    $chapter_ignored = in_array($name, CHAPTER_IGNORING_TEMPLATES, true);
    if (!$chapter_ignored && $name === 'citation') {
        $chapter_ignored = has_any($template, ['work', 'journal', 'newspaper', 'magazine', 'periodical', 'website', 'encyclopedia', 'encyclopaedia']);
    }
    if ($chapter_ignored) {
        foreach (array_merge(CHAPTER_PARAMS, CHAPTER_COMPONENT_PARAMS) as $param) {
            if ($template->has($param)) {
                $violations[] = "$param-in-$name: CS1 \"|$param= ignored\"";
            }
        }
    }

    // R23: maint only (maint_periodical_has_isbn has no message; hidden category).
    // Not a CS1 error.
    if (in_array($name, PERIODICAL_TEMPLATES, true) && $template->get_without_comments_and_placeholders('isbn') !== '') {
        $violations[] = 'isbn-in-periodical: CS1 maint "periodical has ISBN"';
    }

    // R24: ASIN shape per Identifiers.asin: 10 uppercase alphanumerics;
    // numeric-10 must checksum and start 630/631; mixed must start uppercase.
    $asin = $template->get_without_comments_and_placeholders('asin');
    if ($asin !== '') {
        $asin_bad = false;
        if (preg_match('~^[0-9A-Z]{10}$~', $asin) !== 1) {
            $asin_bad = true;
        } elseif (preg_match('~^\d{9}[\dX]$~', $asin) === 1) {
            if (!isbn_valid($asin) || preg_match('~^63[01]~', $asin) !== 1) {
                $asin_bad = true;
            }
        } elseif (preg_match('~^[A-Z][0-9A-Z]*$~', $asin) !== 1) {
            $asin_bad = true;
        }
        if ($asin_bad) {
            $violations[] = 'asin-malformed: CS1 "Check |asin= value"';
        }
    }

    // R25: |asin-tld= requires |asin= (Module:Citation/CS1 err_asintld_missing_asin).
    if ($template->has('asin-tld') && !$template->has('asin')) {
        $violations[] = 'asin-tld-orphaned: CS1 "|asin-tld= requires |asin="';
    }

    // R26: |asin-tld= must be a supported Amazon country/TLD
    // (Module:Citation/CS1 err_bad_asin_tld, emitted only when |asin= is present).
    // Delegates to the bot's shared validator; testAsinTldValid pins the list.
    $asin_tld = $template->get_without_comments_and_placeholders('asin-tld');
    if ($template->has('asin') && $asin_tld !== '' && !asin_tld_valid($asin_tld)) {
        $violations[] = 'asin-tld-malformed: CS1 "Check |asin-tld= value"';
    }

    // R27: page-style locator parameters are mutually exclusive in CS1.
    $locators = [];
    foreach (['page', 'p', 'pp', 'pages', 'at', 'sheet', 'sheets'] as $locator) {
        if ($template->has($locator)) {
            $locators[] = $locator;
        }
    }
    if (count($locators) > 1) {
        $violations[] = 'redundant-locator: CS1 "More than one of |page=, |p=, |pp=, and |pages= specified"';
    }

    // R28: zero-width spaces are invisible characters (Help:CS1 errors#invisible_char).
    foreach (TEXT_PARAMS as $param) {
        if ($template->has($param) && mb_strpos($template->get($param), "\u{200B}") !== false) {
            $violations[] = "zero-width-space-in-$param: CS1 \"zero width space character in |$param=\"";
        }
    }

    return $violations;
}

// ---------------------------------------------------------------------------
// The matrix
// ---------------------------------------------------------------------------

/**
 * Each case is [name, wikitext, expectation].
 * expectation 'pass' means the expanded output must satisfy every CS1 rule.
 * expectation 'isbn-invalid' requires exactly one CS1 invalid-ISBN error; leaving
 *                            a bad input ISBN unchanged is intentional.
 * expectation 'gap'  means the current code is known to leave a CS1 error in
 *                    the output; reported (and tracked) but does not fail the run.
 *
 * @return array<int, array{0: string, 1: string, 2: string, 3?: string}>
 */
function build_matrix(): array {
    return [
        // --- cite web -> cite book conversion (must not leave a periodical error) ---
        ['Human ISBN on chaptered cite web converts to cite book', '{{cite web |url=https://example.com/book |title=Harness book epsilon |chapter=Harness chapter |website=Harness site |isbn=978-0-306-40615-7}}', 'pass'],
        ['Google Books volume url with website converts to book', '{{cite web |url=https://books.google.com/books?id=HarnessVolume |title=Harness book eta |website=Google Books |isbn=978-0-306-40615-7}}', 'pass'],
        ['ScienceDirect book url with website converts to book', '{{cite web |url=https://www.sciencedirect.com/book/9780123456789 |title=Harness book theta |website=ScienceDirect |isbn=978-0-306-40615-7}}', 'pass'],
        // Input ISBNs are left in place; the bot only declines to create them.
        ['GAP input ISBN on periodical cite web is left in place', '{{cite web |url=https://example.com/article |title=Harness article delta |journal=Harness Journal |isbn=978-0-306-40615-7}}', 'gap'],
        ['Malformed numeric asin in input is removed by tidy', '{{cite web |url=https://example.com |title=Harness book kappa |website=Example |asin=12345}}', 'pass'],
        ['630-prefixed ISBN-10 asin is valid', '{{cite web |url=https://example.com |title=X |asin=6301234561}}', 'pass'],
        ['Orphaned asin-tld removed by tidy', '{{cite web |url=https://example.com |title=Harness asin-tld alpha |asin-tld=us}}', 'pass'],
        ['Invalid asin-tld removed by tidy', '{{cite web |url=https://example.com |title=Harness asin-tld beta |asin=6301234561 |asin-tld=zz}}', 'pass'],
        ['Valid asin-tld kept with asin', '{{cite web |url=https://example.com |title=Harness asin-tld gamma |asin=6301234561 |asin-tld=co.uk}}', 'pass'],
        ['asin-tld removed when numeric asin converts to isbn', '{{cite book |title=Harness asin-tld delta |asin=0306406152 |asin-tld=us}}', 'pass'],

        // Reproduce the conversion in Special:Diff/1378823420 without external metadata.
        ['IEEE structure in complexity proceedings', "{{Cite journal |date=1989 |title=Proceedings. Structure in Complexity Theory Fourth Annual Conference (Cat. No.89CH2745-8) |url=https://doi.org/10.1109/sct.1989.41807 |journal=[1989] Proceedings. Structure in Complexity Theory Fourth Annual Conference |publisher=IEEE |pages=0_1 |doi=10.1109/sct.1989.41807}}", 'pass', 'cite book'],
        ['ACM parameterized learning paper', "{{Cite journal |last=Downey |first=Rodney G. |last2=Evans |first2=Patricia A. |last3=Fellows |first3=Michael R. |date=1993 |title=Parameterized learning complexity |url=https://doi.org/10.1145/168304.168311 |journal=Proceedings of the sixth annual conference on Computational learning theory  - COLT '93 |location=New York, New York, USA |publisher=ACM Press |pages=51–57 |doi=10.1145/168304.168311}}", 'pass', 'cite book'],
        ['IEEE counting problems paper', "{{Cite journal |last=Flum |first=J. |last2=Grohe |first2=M. |title=The parameterized complexity of counting problems |url=https://doi.org/10.1109/sfcs.2002.1181978 |journal=The 43rd Annual IEEE Symposium on Foundations of Computer Science, 2002. Proceedings. |publisher=IEEE Comput. Soc |pages=538–547 |doi=10.1109/sfcs.2002.1181978}}", 'pass', 'cite book'],
        ['IEEE isomorphism paper', "{{Cite journal |last=Yijia Chen |last2=Grohe |first2=M. |title=An Isomorphism between Subexponential and Parameterized Complexity Theory |url=https://doi.org/10.1109/ccc.2006.8 |journal=21st Annual IEEE Conference on Computational Complexity (CCC'06) |publisher=IEEE |pages=314–330 |doi=10.1109/ccc.2006.8}}", 'pass', 'cite book'],

        // --- book series recognized from their full name ---
        ['Neurosciences book citation drops duplicate journal', '{{cite book |title=Harness book iota |journal=Curr Top Behav Neurosci |series=Current Topics in Behavioral Neurosciences |isbn=978-0-306-40615-7}}', 'pass'],

        // --- orphaned *-access removal (merged Tier 1 fix) ---
        ['Orphaned url-access removed', '{{cite journal |title=X |journal=J |url-access=subscription}}', 'pass'],
        ['Orphaned chapter-url-access removed', '{{cite journal |title=X |journal=J |chapter-url-access=free}}', 'pass'],
        ['Orphaned contribution-url-access removed', '{{cite journal |title=X |journal=J |contribution-url-access=free}}', 'pass'],
        ['url-access kept when base uses uppercase URL alias', '{{cite web |URL=https://example.com |url-access=subscription |title=X}}', 'pass'],
        ['url-access kept when base uses un-hyphenated alias', '{{cite web |url=https://example.com |url-access=subscription |title=X}}', 'pass'],
        ['chapter-url-access kept with chapter-url base', '{{cite book |title=X |chapter-url=https://example.com |chapter-url-access=free |year=2020}}', 'pass'],
        ['uppercase URL base keeps access-date', '{{cite web |URL=https://example.com |access-date=2020-01-01 |title=X}}', 'pass'],
        ['uppercase URL base keeps archive-url', '{{cite web |URL=https://example.com |archive-url=https://web.archive.org/web/20200101000000/https://example.com |archive-date=2020-01-01 |title=X}}', 'pass'],
        ['uppercase URL base keeps format', '{{cite web |URL=https://example.com |format=PDF |title=X}}', 'pass'],
        ['un-hyphenated chapterurl base keeps chapter-format', '{{cite book |title=X |chapterurl=https://example.com |chapter-format=PDF |year=2020}}', 'pass'],
        ['Orphaned archive-date removed', '{{cite web |url=https://example.com |title=X |archive-date=2020-01-01}}', 'pass'],
        ['Orphaned archivedate removed', '{{cite web |url=https://example.com |title=X |archivedate=2020-01-01}}', 'pass'],
        ['archive-date kept with archive-url base', '{{cite web |url=https://example.com |title=X |archive-url=https://web.archive.org/web/20200101000000/https://example.com |archive-date=2020-01-01}}', 'pass'],
        ['Save-command archive-url removed', '{{cite web |url=https://example.com |title=X |archive-url=https://web.archive.org/save/https://example.com |archive-date=2020-01-01}}', 'pass'],
        ['Wildcard archive-url removed', '{{cite web |url=https://example.com |title=X |archive-url=https://web.archive.org/web/*/https://example.com |archive-date=2020-01-01}}', 'pass'],
        ['GAP archive timestamp mismatch survives tidy', '{{cite web |url=https://example.com |title=X |archive-url=https://web.archive.org/web/20200101000000/https://example.com |archive-date=2020-02-02}}', 'gap'],

        // --- ISBN validation (merged Tier 1 fix) ---
        ['Valid ISBN-10 kept', '{{cite book |title=X |isbn=0-306-40615-2}}', 'pass'],
        ['Valid ISBN-13 kept', '{{cite book |title=X |isbn=978-0-306-40615-7}}', 'pass'],
        ['Bad ISBN-10 preserved for human correction', '{{cite book |title=X |date=2019 |isbn=0-306-40615-1}}', 'isbn-invalid'],

        // --- coupled-parameter consistency (bot prevents these) ---
        ['doi-broken-date removed without doi', '{{cite journal |title=X |journal=J |doi-broken-date=2020-01-01}}', 'pass'],
        ['format removed without url', '{{cite journal |title=X |journal=J |format=PDF}}', 'pass'],
        ['pmc-embargo-date removed without pmc', '{{cite journal |title=X |journal=J |pmc-embargo-date=2020-01-01}}', 'pass'],
        ['future pmc-embargo-date removed without pmc', '{{cite journal |title=X |journal=J |pmc-embargo-date=2035-06-01}}', 'pass'],

        // --- clean citations across template families ---
        ['Clean cite journal', '{{cite journal |title=Some paper |journal=Nature |year=2020 |volume=1 |issue=2 |pages=3}}', 'pass'],
        ['Clean cite book', '{{cite book |title=A Book |publisher=Pub |year=2020 |isbn=978-0-306-40615-7}}', 'pass'],
        ['Clean cite web', '{{cite web |url=https://example.com |title=A page |access-date=2020-01-01}}', 'pass'],
        ['Clean cite news with work= (periodical alias)', '{{cite news |url=https://example.com |title=Story |work=Reuters |date=2020}}', 'pass'],
        ['Clean cite magazine', '{{cite magazine |title=X |magazine=The New Yorker |date=2020}}', 'pass'],
        ['Clean cite encyclopedia', '{{cite encyclopedia |title=X |encyclopedia=Britannica |publisher=P |date=2020}}', 'pass'],
        ['Clean cite web with work= (periodical alias)', '{{cite web |url=https://example.com |title=X |work=SomeWebsite}}', 'pass'],
        ['Clean cite arxiv', '{{cite arxiv |arxiv=2401.99999 |title=X}}', 'pass'],
        ['Clean cite biorxiv', '{{cite biorxiv |biorxiv=10.1101/2020.01.01.000001 |title=X}}', 'pass'],
        ['Clean cite biorxiv with a leap-day identifier', '{{cite biorxiv |biorxiv=10.1101/2020.02.29.000001 |title=X}}', 'pass'],
        ['Clean cite ssrn', '{{cite ssrn |ssrn=1234567 |title=X}}', 'pass'],

        // --- known gaps (documented current CS1 violations, tracked) ---
        ['GAP bad ISBN-13 check digit survives tidy', '{{cite journal |title=X |journal=J |isbn=978-0-306-40615-8}}', 'gap'],
        ['GAP invalid ISBN prefix survives tidy', '{{cite journal |title=X |journal=J |isbn=123-4567-890128}}', 'gap'],
        ['GAP bad ISBN-10 (pre-2007) survives tidy', '{{cite journal |title=X |journal=J |date=1999 |isbn=0-306-40615-1}}', 'gap'],
        ['GAP url-less cite web left as-is', '{{cite web |title=X}}', 'gap'],
        ['GAP empty title left as-is', '{{cite journal |journal=Nature}}', 'gap'],
        ['Orphaned trans-chapter removed', '{{cite journal |title=X |journal=J |trans-chapter=Y}}', 'pass'],
        ['Orphaned trans-entry removed', '{{cite journal |title=X |journal=J |trans-entry=Y}}', 'pass'],
        ['GAP work= survives in cite book', '{{cite book |title=X |work=Some Series |publisher=P |year=2020}}', 'gap'],
        ['Work in cite ssrn is not a periodical error', '{{cite ssrn |ssrn=1234567 |title=X |work=Y}}', 'pass'],
        ['GAP news chapter left as-is', '{{cite news |newspaper=N |date=2020 |chapter=C}}', 'gap'],
        ['GAP chapter-url in cite web survives tidy', '{{cite web |url=https://example.com |title=X |chapter-url=https://example.com/ch}}', 'gap'],
        ['Orphaned chapter-format removed from cite web', '{{cite web |url=https://example.com |title=X |chapter-format=PDF}}', 'pass'],
        ['GAP script-chapter in cite web survives tidy', '{{cite web |url=https://example.com |title=X |script-chapter=ja:章}}', 'gap'],
        ['GAP magazine chapter left as-is', '{{cite magazine |magazine=M |date=2020 |chapter=C}}', 'gap'],
        ['GAP news chapter left as-is with title', '{{cite news |title=T |date=2020 |url=https://example.com |chapter=C}}', 'gap'],
        ['GAP news chapter kept with newspaper', '{{cite news |title=T |newspaper=N |date=2020 |chapter=C}}', 'gap'],
        ['GAP citation work chapter left as-is', '{{citation |title=T |work=W |date=2020 |chapter=C}}', 'gap'],
        ['Malformed arxiv in input removed in tidy', '{{cite journal |title=X |journal=J |arxiv=bogus}}', 'pass'],
        ['Malformed pmc in input removed in tidy', '{{cite journal |title=X |journal=J |pmc=notnumeric}}', 'pass'],
        ['Malformed arxiv/eprint in input removed in tidy', '{{cite journal |title=X |journal=J |eprint=XYZ}}', 'pass'],
        ['Malformed bibcode in input removed in tidy', '{{cite journal |title=X |journal=J |bibcode=Z}}', 'pass'],
        ['Trailing-dot doi repaired in tidy', '{{cite journal |title=X |journal=J |doi=10.1103/abc.}}', 'pass'],
        ['Malformed ssrn in input removed in tidy', '{{cite journal |title=X |journal=J |ssrn=abc}}', 'pass'],
        ['Malformed s2cid in input removed in tidy', '{{cite journal |title=X |journal=J |s2cid=abc}}', 'pass'],
        ['Trailing-dot hdl repaired in tidy', '{{cite journal |title=X |journal=J |hdl=10.1000/abcdef.}}', 'pass'],
        ['Malformed oclc in input removed in tidy', '{{cite journal |title=X |journal=J |oclc=abc}}', 'pass'],
        ['Incomplete nested OL is not emitted as malformed CS1 ol', '{{cite book |title=X |id={{OL|1234}}}}', 'pass'],
        ['Short nested LCCN expands to valid CS1 lccn', '{{cite book |title=X |id={{LCCN|89456}}}}', 'pass'],
        ['GAP bare-digit ol in input survives tidy', '{{cite journal |title=X |journal=J |ol=1234}}', 'gap'],
        ['GAP short lccn in input survives tidy', '{{cite journal |title=X |journal=J |lccn=1234}}', 'gap'],
        ['GAP out-of-range doi registrant in input survives tidy', '{{cite journal |title=X |journal=J |doi=10.123/abc}}', 'gap'],
        ['URL-form jstor normalized in tidy', '{{cite journal |title=X |journal=J |jstor=https://www.jstor.org/stable/123}}', 'pass'],
        ['GAP generic title in input survives tidy', '{{cite journal |title=No Title |journal=J}}', 'gap'],
        ['GAP generic name in input survives tidy', '{{cite journal |title=X |journal=J |last1=CNN}}', 'gap'],
        ['Bare hostname with path gets a URL scheme', '{{cite web |url=example.test/Paper?q=1#Figure |title=X}}', 'pass'],
        ['Bare hostname gets a URL scheme', '{{cite web |url=example.com |title=X}}', 'pass'],
        ['Zero-width spaces inside a title are removed', "{{cite web |url=https://example.com |title=សេចក្តីជូនដំណឹង\u{200B} លេខ\u{200B}នៃការ |language=km}}", 'pass'],
    ];
}

// ---------------------------------------------------------------------------
// Runner
// ---------------------------------------------------------------------------

/** @return array{0: bool, 1: array<int, string>} */
function run_case(string $wikitext, ?string $convert_to): array {
    try {
        ob_start();
        if ($convert_to === null) {
            $templates = expand_citation($wikitext);
        } else {
            reset_bot_state();
            $template = new Template();
            $template->parse_text($wikitext);
            $template->change_name_to($convert_to);
            $templates = [$template];
        }
        ob_end_clean();
    } catch (Throwable $e) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $trace = array_slice(explode("\n", $e->getTraceAsString()), 0, 12);
        return [false, ["expansion error: " . $e->getMessage(), ...$trace]];
    }
    $violations = [];
    foreach ($templates as $template) {
        if ($convert_to !== null && $template->wikiname() !== $convert_to) {
            $violations[] = "Expected conversion to " . $convert_to;
        }
        $violations = array_merge($violations, check_citation($template));
    }
    return [count($templates) > 0, array_values(array_unique($violations))];
}

$list_only = in_array('--list', $argv ?? [], true);
$matrix = build_matrix();

if ($list_only) {
    $mode = SLOW_MODE ? 'slow' : 'fast';
    echo "CS1 harness matrix (mode: $mode)\n";
    foreach ($matrix as $i => [$name, $_wikitext, $expectation]) {
        echo sprintf("  %2d  %-7s %s\n", $i + 1, $expectation, $name);
    }
    exit(0);
}

$mode = SLOW_MODE ? 'slow' : 'fast';
echo "CS1 self-validation harness (mode: $mode)\n";
echo "--------------------------------------------------------------\n";

$passed = 0;
$gaps = 0;
$resolved = 0;
$failed = 0;
$failures = [];

foreach ($matrix as $case) {
    [$name, $wikitext, $expectation] = $case;
    [$produced_output, $violations] = run_case($wikitext, $case[3] ?? null);
    if (!$produced_output) {
        $failed++;
        $failures[] = [$name, $violations];
        echo "FAIL  $name (no citation output produced)\n";
        continue;
    }
    if ($expectation === 'pass' || $expectation === 'isbn-invalid') {
        $matches_expectation = $expectation === 'pass'
            ? $violations === []
            : count($violations) === 1 && str_starts_with($violations[0], 'isbn-invalid:');
        if ($matches_expectation) {
            $passed++;
            echo "PASS  $name\n";
        } else {
            $failed++;
            $failures[] = [$name, $violations];
            echo "FAIL  $name\n";
            foreach ($violations as $violation) {
                echo "        - $violation\n";
            }
        }
    } else {
        $gaps++;
        if ($violations === []) {
            $resolved++;
            $status = 'RESOLVED';
        } else {
            $status = 'KNOWN-GAP';
        }
        echo "GAP   $name [$status]\n";
        foreach ($violations as $violation) {
            echo "        - $violation\n";
        }
    }
}

echo "--------------------------------------------------------------\n";
echo "Summary: $passed passed, $gaps gap cases, $resolved unexpectedly resolved, $failed failed\n";
if ($resolved > 0) {
    echo "\n$resolved gap case(s) unexpectedly resolved: convert them from 'gap' to 'pass' (or confirm the resolution is intentional).\n";
}
if ($failed > 0) {
    echo "\nFailed cases:\n";
    foreach ($failures as [$name, $violations]) {
        echo "  - $name\n";
        foreach ($violations as $violation) {
            echo "      $violation\n";
        }
    }
}

exit($failed > 0 || $resolved > 0 ? 1 : 0);
