<?php

declare(strict_types=1);

/*
 * Page contains methods that will do most of the higher-level work of expanding
 * citations on the wikipage associated with the Page object.
 * Provides functions to read, parse, expand text,
 * handle collected page modifications, and save the edited page text.
 */

require_once __DIR__ . '/WikiThings.php';       // @codeCoverageIgnoreStart
require_once __DIR__ . '/WikitextWorkBudget.php';
require_once __DIR__ . '/Template.php';
require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/api/APIdoi.php';
require_once __DIR__ . '/api/APIS2.php';
require_once __DIR__ . '/api/APIBibCode.php';
require_once __DIR__ . '/api/APIPubMed.php';
require_once __DIR__ . '/api/APIgoogle.php';
require_once __DIR__ . '/api/APIunpaywall.php';
require_once __DIR__ . '/api/APIjstor.php';
require_once __DIR__ . '/api/APIarXiv.php';
require_once __DIR__ . '/api/APIarchives.php';
require_once __DIR__ . '/TextTools.php';
require_once __DIR__ . '/miscTools.php';
require_once __DIR__ . '/URLtools.php';
require_once __DIR__ . '/user_messages.php';
require_once __DIR__ . '/api/APIzotero.php';
require_once __DIR__ . '/api/APIpii.php';
require_once __DIR__ . '/api/APIissn.php'; // @codeCoverageIgnoreEnd

const UNPROTECTED_PAGE = ["autoconfirmed", "extendedconfirmed", "editautoreviewprotected"];
const PROTECTED_PAGE = ["sysop", "templateeditor"];

/** @return array{0: object, 1: string}|null */
function page_details_from_api_response(mixed $details): ?array {
    if (
        !is_object($details) ||
        !isset($details->query) ||
        !is_object($details->query) ||
        !isset($details->query->pages) ||
        (!is_object($details->query->pages) && !is_array($details->query->pages))
    ) {
        return null;
    }

    $pages = array_values((array) $details->query->pages);
    if (count($pages) !== 1 || !is_object($pages[0])) {
        return null;
    }
    $my_details = $pages[0];

    if (property_exists($my_details, 'lastrevid')) {
        $last_revision_id = $my_details->lastrevid;
        if (
            is_string($last_revision_id) &&
            preg_match('~\A\d+\z~D', $last_revision_id) === 1
        ) {
            $last_revision_id = parse_decimal_integer($last_revision_id);
        }
        if (!is_int($last_revision_id) || $last_revision_id < 0) {
            return null;
        }
        $my_details->lastrevid = $last_revision_id;
    }

    $read_at = $details->curtimestamp ?? '';
    if (!is_scalar($read_at)) {
        $read_at = '';
    }

    return [$my_details, (string) $read_at];
}

/**
 * Template implementations can contain citations whose parameters are computed
 * at transclusion time. Do not try to normalize sufficiently complex ones.
 */
function page_has_substantial_template_magic(string $title, string $text, ?int $namespace): bool {
    // Prefer the API namespace, including on wikis with localized namespace names.
    if ($namespace !== null ? $namespace !== 10 : preg_match('~^Template\s*:~i', $title) !== 1) {
        return false;
    }

    $text = remove_comments($text);
    foreach ([...Nowiki::REGEXP, ...Chemistry::REGEXP, ...Mathematics::REGEXP,
        ...Musicscores::REGEXP, ...Preformated::REGEXP, ...SyntaxHighlight::REGEXP,
        ...SourceCode::REGEXP] as $pattern) {
        $text = safe_preg_replace($pattern, ' ', $text);
    }

    // Count openings, not closing braces or tags. Ordinary transclusions and
    // escaped pipes do not contribute to the score.
    $minimum_constructs = 3;
    $count = preg_match_all(
        '~\{\{\{|\{\{\s*(?:#[a-z][a-z0-9_-]*\s*:|' .
        '(?:subst|safesubst|msgnw|int|lc|lcfirst|uc|ucfirst|formatnum|padleft|padright|plural|gender|grammar|urlencode|anchorencode|fullurl|localurl|filepath|ns|nse|#tag)\s*:|' .
        '(?:(?:FULL|BASE|SUB|ROOT|TALK|SUBJECT|ARTICLE)?PAGENAMEE?|NAMESPACEE?|NAMESPACENUMBER|' .
        '(?:CURRENT|LOCAL)(?:YEAR|MONTH|MONTH1|MONTHNAME|MONTHABBREV|DAY|DAY2|DOW|DAYNAME|TIME|HOUR|WEEK|TIMESTAMP)|' .
        'REVISION(?:ID|DAY|DAY2|MONTH|MONTH1|YEAR|TIMESTAMP|USER)|SITENAME|SERVER|SERVERNAME|CONTENTLANGUAGE)\s*(?=[}:|]))|' .
        '<(?:includeonly|onlyinclude)\s*>~i',
        $text
    );
    return $count === false || $count >= $minimum_constructs;
}

class Page {
    protected string $text = '';
    protected string $title = '';
    /** @var array<bool|array<string>> */
    private array $modifications = [];
    private bool $odnb_sub_removed = false;
    protected DateStyle $date_style = DateStyle::DATES_WHATEVER;
    protected VancStyle $name_list_style = VancStyle::NAME_LIST_STYLE_DEFAULT;
    protected string $page_display_authors = '';
    private string $read_at = '';
    private string $start_text = '';
    private int $lastrevid = 0;
    private bool $page_error = false;
    private bool $cs2_mode = false;
    private string $explicit_citation_mode = '';
    private const int CS2_INFERENCE_MINIMUM = 5; // Citation templates, all CS2, needed to infer cs2 mode without {{cs1 config}}
    private static bool $told_fast = false;
    protected static string $last_title = '';

    public function __construct(private readonly ?WikitextWorkBudget $work_budget = null) {
        $this->construct_modifications_array();
        if (!self::$told_fast) {
            if (!SLOW_MODE) {
                report_info("Will skip the search for new bibcodes and the expanding of URLs in non-slow mode"); // @codeCoverageIgnore
            }
            self::$told_fast = true;
        }
    }

    public function get_text_from(string $title): bool {
        $this->construct_modifications_array(); // Could be new page

        $details = WikipediaBot::read_details($title);
        $parsed_details = page_details_from_api_response($details);

        if ($parsed_details === null) {
            $message = "Error: Could not fetch page.";
            if (
                isset($details->error) &&
                is_object($details->error) &&
                isset($details->error->info) &&
                is_scalar($details->error->info)
            ) {
                $message .= " " . (string) $details->error->info;
            }
            report_warning(echoable($message));
            return false;
        }
        [$my_details, $read_at] = $parsed_details;
        $this->read_at = $read_at;

        $details = $my_details;
        if (isset($details->invalid)) {
            report_warning("Page invalid: " . (isset($details->invalidreason) ? echoable((string) $details->invalidreason) : ''));
            return false;
        }
        if (
            !isset($details->touched) ||
            !isset($details->lastrevid) ||
            !is_int($details->lastrevid) ||
            $details->lastrevid < 1
        ) {
            report_warning("Could not even get the page.     Perhaps non-existent?");
            return false;
        }

        if (!isset($details->title)) {
            report_warning("Could not even get the page title.");
            return false;
        }

        if (!empty($details->protection)) {
            /** @var array<object> $the_protections */
            $the_protections = (array) $details->protection;
            foreach ($the_protections as $protects) {
                if (isset($protects->type) && (string) $protects->type === "edit" && isset($protects->level)) {
                    $the_level = (string) $protects->level;
                    if (in_array($the_level, UNPROTECTED_PAGE, true)) {
                        // We are good
                    } elseif (in_array($the_level, PROTECTED_PAGE, true)) {
                        report_warning("Page is protected.");
                        return false;
                    } else {
                        report_minor_error("Unexpected protection status: " . echoable($the_level));    // @codeCoverageIgnore
                    }
                }
            }
        }

        $this->title = (string) $details->title;
        self::$last_title = $this->title;
        $this->lastrevid = $details->lastrevid;

        $this->text = WikipediaBot::get_a_page($title, $this->lastrevid);

        if ($this->text === '') {
            report_warning('Page ' . echoable($title) . ' from ' . str_replace(['/w/index.php', 'https://'], ['', ''], WIKI_ROOT) . ' appears to be empty ');
            return false;
        }
        $this->start_text = $this->text;
        $namespace = $details->ns ?? null;
        if (page_has_substantial_template_magic($this->title, $this->text, is_int($namespace) ? $namespace : null)) {
            report_warning('Page contains substantial template programming syntax. Skipping.');
            return false;
        }
        $this->set_date_pattern();
        $this->set_name_list_style();
        $this->set_page_display_authors();

        if (preg_match('~\#redirect *\[\[~i', $this->text)) {
            report_warning("Page is a redirect.");
            if (mb_strlen($this->text) > 2000) {
                $test_text = preg_replace("~\[\[Category\:[^\]\{\}\[]+\]\]~", "", $this->text);
                if (mb_strlen($test_text) > 1500) {
                     bot_debug_log($this->title . " is probably not a redirect");
                }
            }
            return false;
        }
        return true;
    }

    public function parse_text(string $text): void {
        $this->work_budget?->preflight($text);
        $this->construct_modifications_array(); // Could be new page
        $this->text = $text;
        $this->start_text = $this->text;
        $this->set_date_pattern();
        $this->set_name_list_style();
        $this->set_page_display_authors();
        $this->title = '';
        self::$last_title = '';
        $this->read_at = '';
        $this->lastrevid = 0;
    }

    public function parsed_text(): string {
        return $this->text;
    }

    /**
     * @param string $identifier parameter to send to api_function, e.g. "pmid"
     * @param array<Template> &$templates array of pointers to the templates
     */
    public function expand_templates_from_identifier(string $identifier, array &$templates): void { // Pointer to save memory
        $ids = [];
        set_time_limit(120);
        switch ($identifier) {
            case 'pmid':
            case 'pmc':
                $api = 'entrez';
                break;
            case 'bibcode':
                $api = 'adsabs';
                break;
            case 'doi':
                $api = 'crossref';
                break;
            case 'url':
                $api = 'zotero';
                break;
            case 'jstor':
                $api = 'jstor';
                break;
            default:
                $api = $identifier;                                            // @codeCoverageIgnore
                report_error('expand_templates_from_identifier got: ' . $api); // @codeCoverageIgnore
        }
        $num_template = count($templates);
        for ($i = 0; $i < $num_template; $i++) {
            if (in_array($templates[$i]->wikiname(), TEMPLATES_WE_PROCESS, true)) {
                if ($templates[$i]->has($identifier)
                && !$templates[$i]->api_has_used($api, equivalent_parameters($identifier))) {
                        $ids[$i] = $templates[$i]->get_without_comments_and_placeholders($identifier);
                }
            }
        }
        $api_function = 'query_' . $identifier . '_api';
        $api_function($ids, $templates);

        foreach (array_keys($ids) as $i) {
            // Record this afterwards so we don't block the api_function itself
            $templates[$i]->record_api_usage($api, $identifier);
        }
    }

    /**
     * @param string $regex
     * @param callable(array<string>):string $replacement
     */
    private function replace_bare_references(string $regex, callable $replacement): void {
        if ($this->work_budget !== null) {
            $replacement = $this->work_budget->boundConversions($this->text, $replacement);
        }
        $this->text = safe_preg_replace_callback($regex, $replacement, $this->text);
    }

    private function convert_bare_references(): void {
        $citation_count = mb_substr_count($this->text, '{{cite ') +
            mb_substr_count($this->text, '{{Cite ') +
            mb_substr_count($this->text, '{{citation') +
            mb_substr_count($this->text, '{{Citation');
        $ref_count = mb_substr_count($this->text, '<ref') + mb_substr_count($this->text, '<Ref');
        // PLAIN URLS Converted to Templates
        $template_type = $this->cs2_mode ? 'citation' : 'cite web';
        // Ones like <ref>http://www.../....{{full|date=April 2016}}</ref> (?:full) so we can add others easily
        $this->replace_bare_references(
            "~(<(?:\s*)ref[^>]*?>)(\s*\[?(https?:\/\/[^ >}{\]\[]+?)\]?\s*{{(?:full|Full citation needed)(?:|\|date=[a-zA-Z0-9 ]+)}})(<\s*?\/\s*?ref(?:\s*)>)~i",
            static function (array $matches) use ($template_type): string {
                return $matches[1] . '{{' . $template_type . ' | url=' . wikifyURL($matches[3]) . ' | ' . mb_strtolower('CITATION_BOT_PLACEHOLDER_BARE_URL') . '=' . base64_encode($matches[2]) . ' }}' . $matches[4];
            }
        );
        // Ones like <ref>http://www.../....{{Bare URL inline|date=April 2016}}</ref>
        $this->replace_bare_references(
            "~(<(?:\s*)ref[^>]*?>)(\s*\[?(https?:\/\/[^ >}{\]\[]+?)\]?\s*{{Bare URL inline(?:|\|date=[a-zA-Z0-9 ]+)}})(<\s*?\/\s*?ref(?:\s*)>)~i",
            static function (array $matches) use ($template_type): string {
                return $matches[1] . '{{' . $template_type . ' | url=' . wikifyURL($matches[3]) . ' | ' . mb_strtolower('CITATION_BOT_PLACEHOLDER_BARE_URL') . '=' . base64_encode($matches[2]) . ' }}' . $matches[4];
            }
        );
        // Ones like <ref>http://www.../....</ref>; <ref>[http://www.../....]</ref>     Also, allow a trailing period, space+period, or comma
        $this->replace_bare_references(
            "~(<(?:\s*)ref[^>]*?>)(\s*\[?(https?:\/\/[^ >}{\]\[]+?)[ \,\.]*\]?[\s\.\,]*)(<\s*?\/\s*?ref(?:\s*)>)~i",
            static function (array $matches) use ($template_type): string {
                return $matches[1] . '{{' . $template_type . ' | url=' . wikifyURL($matches[3]) . ' | ' . mb_strtolower('CITATION_BOT_PLACEHOLDER_BARE_URL') . '=' . base64_encode($matches[2]) . ' }}' . $matches[4];
            }
        );
        // Ones like <ref>[http://www... http://www...]</ref>
        $this->replace_bare_references(
            "~(<(?:\s*)ref[^>]*?>)((\s*\[)(https?:\/\/[^\s>\}\{\]\[]+?)(\s+)(https?:\/\/[^\s>\}\{\]\[]+?)(\s*\]\s*))(<\s*?\/\s*?ref(?:\s*)>)~i",
            static function (array $matches) use ($template_type): string {
                if ($matches[4] === $matches[6]) {
                    return $matches[1] . '{{' . $template_type . ' | url=' . wikifyURL($matches[4]) . ' | ' . mb_strtolower('CITATION_BOT_PLACEHOLDER_BARE_URL') . '=' . base64_encode($matches[2]) . ' }}' . $matches[8];
                }
                return $matches[0];
            }
        );
        // PLAIN {{DOI}}, {{PMID}}, {{PMC}} {{isbn}} {{oclc}} {{bibcode}} {{arxiv}} Converted to templates
        $this->replace_bare_references(
            // like <ref>{{doi|10.1244/abc}}</ref>
            "~(<(?:\s*)ref[^>]*?>)(\s*\{\{(?:doi\|10\.\d{4,6}\/[^\s\}\{\|]+?|pmid\|\d{4,9}|pmc\|\d{4,9}|oclc\|\d{4,9}|isbn\|[0-9\-xX]+?|arxiv\|\d{4}\.\d{4,5}(?:|v\d+)|arxiv\|[a-z\.\-]{2,12}\/\d{7,8}(?:|v\d+)|bibcode\|[12]\d{3}[\w\d\.&]{15}|jstor\|[^\s\}\{\|]+?)\}\}\s*)(<\s*?\/\s*?ref(?:\s*)>)~i",
            static function (array $matches): string {
                $type = 'cite journal';
                if (preg_match('~^\s*\{\{(arxiv|isbn|oclc)\|~i', $matches[2], $identifier)) {
                    $type = mb_strtolower($identifier[1]) === 'arxiv' ? 'cite arxiv' : 'cite book';
                }
                return $matches[1] . '{{' . $type . ' | id=' . $matches[2] . ' | ' . mb_strtolower('CITATION_BOT_PLACEHOLDER_BARE_URL') . '=' . base64_encode($matches[2]) . ' }}' . $matches[3];
            }
        );
        // PLAIN DOIS Converted to templates
        $this->replace_bare_references(
            // like <ref>10.1244/abc</ref>
            "~(<(?:\s*)ref[^>]*?>)(\s*10\.[0-9]{4,6}\/\S+?\s*)(<\s*?\/\s*?ref(?:\s*)>)~i",
            static function (array $matches): string {
                return $matches[1] . '{{cite journal | doi=' . str_replace('|', '%7C', $matches[2]) . ' | ' . mb_strtolower('CITATION_BOT_PLACEHOLDER_BARE_URL') . '=' . base64_encode($matches[2]) . ' }}' . $matches[3];
            }
        );
        if (
            ($ref_count < 2) ||
            (($citation_count / $ref_count) >= 0.5)
        ) {
            $this->replace_bare_references(
                // like <ref>John Doe, [https://doi.org/10.1244/abc Foo], Bar 1789.</ref>
                // also without titles on the urls
                "~(<(?:\s*)ref[^>]*?>)([^\{\}<\[\]]+\[)(https?://\S+?/10\.[0-9]{4,6}\/[^\[\]\{\}\s]+?)( [^\]\[\{\}]+?\]|\])(\s*[^<\]\[]+?)(<\s*?\/\s*?ref(?:\s*)>)~i",
                static function (array $matches): string {
                    $UPPER = mb_strtoupper($matches[0]);
                    if (mb_substr_count($UPPER, 'HTTP') !== 1 || // more than one url
                            mb_substr_count($UPPER, '10.') > 3 || // More than one doi probably
                            mb_substr_count($UPPER, '*') !== 0 || // A list!!!
                            mb_substr_count($UPPER, "\n") > 8 || // who knows
                            mb_substr_count($UPPER, 'SEE ALSO') !== 0 ||
                            mb_substr_count($UPPER, ', SEE ') !== 0 ||
                            mb_substr_count($UPPER, 'CITATION_BOT_PLACEHOLDER_COMMENT') !== 0 ||
                            mb_substr_count($UPPER, '{{CITE') !== 0 ||
                            mb_substr_count($UPPER, '{{CITATION') !== 0 ||
                            mb_substr_count($UPPER, '{{ CITE') !== 0 ||
                            mb_substr_count($UPPER, '{{ CITATION') !== 0 ||
                            mb_strpos($matches[1], 'note') !== false
                        ) {
                        return $matches[0];
                    }
                    return $matches[1] . '{{cite journal | url=' . wikifyURL($matches[3]) . ' | ' . mb_strtolower('CITATION_BOT_PLACEHOLDER_BARE_URL') . '=' . base64_encode($matches[2] . $matches[3] . $matches[4] . $matches[5]) . ' }}' . $matches[6];
                }
            );
        }
    }

    public function expand_text(): bool {
        set_time_limit(120);
        $this->page_error = false;
        $this->cs2_mode = false;
        $this->explicit_citation_mode = '';
        $this->announce_page();
        if ($this->text === '') {
            report_warning("No text retrieved.\n");
            return false;
        }

        // COMMENTS AND NOWIKI ETC. //
        /** @var array<Comment> $comments */
        $comments = $this->extract_object('Comment');
        /** @var array<Nowiki> $nowiki */
        $nowiki = $this->extract_object('Nowiki');
        /** @var array<Chemistry> $chemistry */
        $chemistry = $this->extract_object('Chemistry');
        /** @var array<Mathematics> $mathematics */
        $mathematics = $this->extract_object('Mathematics');
        /** @var array<Musicscores> $musicality */
        $musicality = $this->extract_object('Musicscores');
        /** @var array<Preformated> $preformated */
        $preformated = $this->extract_object('Preformated');
        /** @var array<SyntaxHighlight> $syntaxhighlights */
        $syntaxhighlights = $this->extract_object('SyntaxHighlight');
        /** @var array<SourceCode> $sourcecode */
        $sourcecode = $this->extract_object('SourceCode');
        set_time_limit(120);
        [$allow_bots, $cs1_optout] = $this->bot_directives();
        if (!$allow_bots) {
            report_warning("Page marked with {{nobots}} template.    Skipping.");
            $this->text = $this->start_text;
            return false;
        }
        if (!$cs1_optout) {
            $this->set_cs2_mode();
            $this->convert_bare_references();
        }
        // TEMPLATES
        set_time_limit(120);
        /** @var array<TripleBracket> $triplebrack */
        $triplebrack = $this->extract_object('TripleBracket');
        /** @var array<SingleBracket> $singlebrack */
        $singlebrack = $this->extract_object('SingleBracket');
        /** @var array<Template> $all_templates */
        $all_templates = $this->extract_object('Template');
        set_time_limit(120);
        if ($this->page_error) {
            $this->text = $this->start_text;
            if ($this->title !== "") {
                bot_debug_log($this->title . " page failed");
            }
            return false;
        }
        Template::$all_templates = &$all_templates; // Pointer to save memory
        Template::$date_style = $this->date_style;
        Template::$name_list_style = $this->name_list_style;
        Template::$page_display_authors = $this->page_display_authors;
        foreach ($all_templates as $this_template) {
            $this_template->set_page_citation_mode($this->explicit_citation_mode);
            if ($this_template->wikiname() === 'void') {
                $this_template->block_modifications();
            }
        }
        /** @var array<Template> $our_templates */
        $our_templates = [];
        /** @var array<Template> $our_templates_slight */
        $our_templates_slight = [];
        /** @var array<Template> $our_templates_conferences */
        $our_templates_conferences = [];
        // Tag standalone {{doi}} and {{doi-inline}} templates with free-DOI access
        foreach ($all_templates as $this_template) {
            if (in_array($this_template->wikiname(), ['doi', 'doi-inline'], true)) {
                $this_template->set_free_doi_access();
            }
        }
        report_phase('Remedial work to prepare citations');
        foreach ($all_templates as $this_template) {
            set_time_limit(120);
            $this_template->prepare_rxiv();
            if (in_array($this_template->wikiname(), TEMPLATES_WE_PROCESS, true)) {
                $our_templates[] = $this_template;
                $this_template->correct_param_mistakes();
                $this_template->prepare();
            } elseif (in_array($this_template->wikiname(), TEMPLATES_WE_SLIGHTLY_PROCESS, true)) {
                $our_templates_slight[] = $this_template;
                $this_template->correct_param_mistakes();
                $this_template->prepare(); // does very little
                $this_template->get_identifiers_from_url();
                expand_by_google_books($this_template);
                $this_template->tidy();
                $this_template->tidy_parameter('dead-url');
                $this_template->tidy_parameter('deadurl');
            } elseif (in_array($this_template->wikiname(), TEMPLATES_WE_BARELY_PROCESS, true)) { // No capitalization of thesis, etc.
                $our_templates_slight[] = $this_template;
                clean_google_books($this_template);
                $this_template->correct_param_mistakes();
                $this_template->get_identifiers_from_url();
                $this_template->tidy();
                $this_template->tidy_parameter('dead-url');
                $this_template->tidy_parameter('deadurl');
                if ($this_template->wikiname() === 'cite conference') {
                    $our_templates_conferences[] = $this_template;
                }
            } elseif (in_array($this_template->wikiname(), TEMPLATES_WE_CHAPTER_URL, true)) {
                $our_templates_slight[] = $this_template;
                $this_template->rename('chapterurl', 'chapter-url');
            } elseif ($this_template->wikiname() === 'cite magazine' || $this_template->wikiname() === 'cite periodical') {
                $our_templates_slight[] = $this_template;
                if ($this_template->blank('magazine') && !$this_template->blank_other_than_comments('work')) {
                    $this_template->rename('work', 'magazine');
                }
                if ($this_template->has('magazine')) {
                    $this_template->set('magazine', straighten_quotes(mb_trim($this_template->get('magazine')), true));
                }
                $this_template->correct_param_mistakes();
                $this_template->prepare(); // does very little
                $this_template->get_identifiers_from_url();
                expand_by_google_books($this_template);
                $this_template->tidy();
                $this_template->tidy_parameter('dead-url');
                $this_template->tidy_parameter('deadurl');
            } elseif ($this_template->wikiname() === 'cite odnb') {
                clean_cite_odnb($this_template);
                clean_google_books($this_template);
                $this_template->tidy_parameter('title');
            } elseif ($this_template->wikiname() === 'cite episode' || $this_template->wikiname() === 'cite interview') {
                clean_google_books($this_template);
                $this_template->correct_param_mistakes();
                $this_template->tidy_parameter('dead-url');
                $this_template->tidy_parameter('deadurl');
                $this_template->tidy_parameter('title');
            } elseif (mb_strpos($this_template->wikiname(), 'cite ') === 0) {
                clean_google_books($this_template);
                $this_template->tidy_parameter('dead-url');
                $this_template->tidy_parameter('deadurl');
                $this_template->tidy_parameter('title');
                // THIS CATCH ALL NEEDS TO BE LAST IN THE LIST!!!!!!
            }
        }
        // Second cookieAbsent pass over all templates now that branch-specific
        // URL and identifier discovery has run.  Only supported citation types
        // with a qualifying DOI are affected; everything else returns untouched.
        // This must precede batch DOI expansion below: a placeholder title would
        // otherwise block the rebuilt metadata from being added.
        foreach ($all_templates as $this_template) {
            $this_template->prepare_cookie_absent_citation();
        }
        // BATCH API CALLS
        report_phase('Consult APIs to expand templates');
        set_time_limit(120);
        $this->expand_templates_from_identifier('doi', $our_templates);    // Do DOIs first!  Try again later for added DOIs
        $this->expand_templates_from_identifier('doi', $our_templates_slight);
        foreach ($our_templates_slight as $this_template) { // Is is really a journal, after expanding DOI
            if ($this_template->has('journal') &&
                    $this_template->has('doi') &&
                    ($this_template->has('volume') || $this_template->has('issue')) &&
                    ($this_template->has('year') || $this_template->has('date')) &&
                    ($this_template->has('page') || $this_template->has('pages')) &&
                    $this_template->has('title')) {
                $this_template->change_name_to('cite journal', true, true);
            }
            if ($this_template->has('url')) {
                $the_url = $this_template->get('url');
                // TODO - add more "blessed" hosts that probably should not be cite news OR have good Zotero translators
                $new_url = str_ireplace(['bangkokpost.com', 'nytimes.com', 'mdpi.com', 'frontiersin.org', 'plos.org', 'sciencedirect.com', 'onlinelibrary.wiley.com'], '', $the_url);
                if (($the_url !== $new_url) || $this_template->blank('title') || ($this_template->has('via') && $this_template->blank(WORK_ALIASES))) {
                     $array_of_template = [$this_template];
                     $this->expand_templates_from_identifier('url', $array_of_template);
                } elseif (SLOW_MODE && $this_template->has_missing_title_placeholder()) {
                    Zotero::expand_by_zotero($this_template, title_only: true);
                } elseif (SLOW_MODE && $this_template->cnn_byline_slots() !== []) {
                    Zotero::verify_cnn_byline($this_template);
                }
            }
        }
        $this->expand_templates_from_identifier('pmid', $our_templates);
        $this->expand_templates_from_identifier('pmc', $our_templates);
        $this->expand_templates_from_identifier('bibcode', $our_templates);
        $this->expand_templates_from_identifier('jstor', $our_templates);
        $this->expand_templates_from_identifier('doi', $our_templates);
        expand_arxiv_templates($our_templates);
        $this->expand_templates_from_identifier('url', $our_templates);

        report_phase('Expand individual templates by API calls');
        foreach ($our_templates as $this_template) {
            set_time_limit(120);
            expand_by_google_books($this_template);
            get_doi_from_crossref($this_template);
            get_doi_from_semanticscholar($this_template);
            find_pmid($this_template);
            if ($this_template->blank('bibcode') ||
                    mb_stripos($this_template->get('bibcode'), 'arxiv') !== false ||
                    mb_stripos($this_template->get('bibcode'), 'tmp') !== false) {
                $no_arxiv = $this_template->blank('arxiv');
                expand_by_adsabs($this_template); // Try to get a bibcode
                if (!$this_template->blank('arxiv') && $no_arxiv) {  // Added an arXiv.  Stuff to learn and sometimes even find a DOI -- VERY RARE
                    $tmp_array = [$this_template];                  // @codeCoverageIgnore
                    expand_arxiv_templates($tmp_array);         // @codeCoverageIgnore
                }
            }
            get_open_access_url($this_template);
        }
        $this->expand_templates_from_identifier('doi', $our_templates);
        set_time_limit(120);
        drop_urls_that_match_dois($our_templates);
        drop_urls_that_match_dois($our_templates_conferences);

        // Last ditch usage of ISSN - This could mean running the bot again will add more things
        foreach ($all_templates as $this_template) {
            if (in_array($this_template->wikiname(), ISSN_TEMPLATES, true)) {
                use_issn($this_template);
            }
        }
        expand_templates_from_archives($our_templates);

        report_phase('Remedial work to clean up templates');
        foreach ($our_templates as $this_template) {
            // Clean up:
            // Settle any pending rebuild before recording changes
            $this_template->finalize_cookie_absent_citation();
            if (!$this_template->initial_author_params()) {
                $this_template->handle_et_al();
            }
            $new_cs2_citation = $this->cs2_mode &&
                $this_template->has(mb_strtolower('CITATION_BOT_PLACEHOLDER_BARE_URL'));
            $this_template->final_tidy();

            // Metadata can select a specialized citation template. Preserve the
            // page style on new citations even when their template changes.
            if ($new_cs2_citation && $this_template->wikiname() !== 'citation' && $this_template->blank('mode')) {
                $this_template->add('mode', 'cs2');
            }

            // Record any modifications that have been made:
            $this->merge_template_modifications($this_template->modifications());
        }
        $log_bad_chapter = false;
        foreach ($all_templates as $this_template) {
            if ($this_template->has('chapter')) {
                if (in_array($this_template->wikiname(), ['cite journal', 'cite news'], true)) {
                    $log_bad_chapter = true;
                }
            }
        }
        if ($log_bad_chapter) { // We can fix these and find these fast
            bot_debug_log($this->title . " page has ignored chapter"); // @codeCoverageIgnore
        }

        foreach ($our_templates_slight as $this_template) {
            // Settle any pending rebuild before recording changes
            $this_template->finalize_cookie_absent_citation();
            // Tidy first, as for $our_templates above, so that what the final pass changes is recorded too
            $this_template->final_tidy();
            // Record any modifications that have been made:
            $this->merge_template_modifications($this_template->modifications());
        }
        set_time_limit(120);

        // Record modifications from all templates (including those not in our_templates or our_templates_slight)
        foreach ($all_templates as $this_template) {
            if (!in_array($this_template->wikiname(), TEMPLATES_WE_PROCESS, true) &&
                !in_array($this_template->wikiname(), TEMPLATES_WE_SLIGHTLY_PROCESS, true) &&
                !in_array($this_template->wikiname(), TEMPLATES_WE_BARELY_PROCESS, true)) {
                // Only record modifications for templates not already processed above
                $this->merge_template_modifications($this_template->modifications());
            }
        }

        // Release memory ASAP
        unset($our_templates);
        unset($our_templates_slight);
        unset($our_templates_conferences);

        $this->replace_object($all_templates);
        // remove circular memory reference that makes garbage collection harder and reset
        Template::$all_templates = [];
        Template::$date_style = DateStyle::DATES_WHATEVER;
        Template::$name_list_style = VancStyle::NAME_LIST_STYLE_DEFAULT;
        Template::$page_display_authors = '';
        unset($all_templates);

        $old_text = $this->text;
        $this->text = safe_preg_replace('~(\{\{[Cc]ite ODNB\s*\|[^\{\}\_]+_?[^\{\}\_]+\}\}\s*)\{\{ODNBsub\}\}~u', '$1', $this->text); // Allow only one underscore to shield us from MATH etc.
        $this->text = safe_preg_replace('~(\{\{[Cc]ite ODNB\s*\|[^\{\}\_]*ref ?= ?\{\{sfn[^\{\}\_]+\}\}[^\{\}\_]*\}\}\s*)\{\{ODNBsub\}\}~u', '$1', $this->text); // Allow a ref={{sfn in the template
        if ($old_text !== $this->text) {
            $this->odnb_sub_removed = true;
        }

        set_time_limit(120);
        $this->replace_object($singlebrack);
        unset($singlebrack);
        $this->replace_object($triplebrack);
        unset($triplebrack);
        $this->replace_object($preformated);
        unset($preformated);
        $this->replace_object($syntaxhighlights);
        unset($syntaxhighlights);
        $this->replace_object($sourcecode);
        unset($sourcecode);
        $this->replace_object($musicality);
        unset($musicality);
        $this->replace_object($mathematics);
        unset($mathematics);
        $this->replace_object($chemistry);
        unset($chemistry);
        $this->replace_object($nowiki);
        unset($nowiki);
        $this->replace_object($comments);
        unset($comments);
        $this->work_budget?->scan($this->text);
        set_time_limit(120);

        if (mb_stripos($this->text, 'CITATION_BOT_PLACEHOLDER') !== false) {
            echo '<p>', echoable($this->text), '</p>'; // @codeCoverageIgnoreStart
            $this->text = $this->start_text;
            if ($this->title !== "") {
                bot_debug_log($this->title . " page failed");
            }
            report_error('CITATION_BOT_PLACEHOLDER found after processing');  // @codeCoverageIgnoreEnd
        }

        // we often just fix Journal caps, so must be case sensitive compare
        // Avoid minor edits - gadget API will make these changes, since it does not check return code
        $caps_ok = ['isbn', '{{jstor', '{{youtube', '{{cite biorxiv'];
        $last_first_in = [' last=', ' last =', '|last=', '|last =', ' first=', ' first =', '|first=', '|first =', ' author-link=', ' author-link =', '|author-link=', '|author-link =', ' author-mask=', ' author-mask =', '|author-mask=', '|author-mask =', 'ite newspaper', '|format=PDF', '|format = PDF', '|format =PDF', '|format= PDF', '| format=PDF', '| format = PDF', '| format =PDF', '| format= PDF', '|format=PDF ', '|format = PDF ', '|format =PDF ', '|format= PDF ', '| format=PDF ', '| format = PDF ', '| format =PDF ', '| format= PDF ', 'Cite ', 'cite ', 'ubscription required', 'newspaper', ' title=', ' title =', '|title=', '|title =', ' url=', ' url =', '|url=', '|url ='];
        $last_first_out = [' last1=', ' last1 =', '|last1=', '|last1 =', ' first1=', ' first1 =', '|first1=', '|first1 =', ' author-link1=', ' author-link1 =', '|author-link1=', '|author-link1 =', ' author-mask1=', ' author-mask1 =', '|author-mask1=', '|author-mask1 =', 'ite news', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Cite', 'cite', 'ubscription', 'work', ' chapter=', ' chapter =', '|chapter=', '|chapter =', ' chapter-url=', ' chapter-url =', '|chapter-url=', '|chapter-url ='];
        // @codeCoverageIgnoreStart
        if ((WIKI_ROOT === 'https://simple.wikipedia.org/w/index.php') || (mb_stripos($this->title, "draft:") === 0)) { // Backload clean-up
            $caps_ok = [];
            $last_first_in = [];
            $last_first_out = [];
        } // @codeCoverageIgnoreEnd
        // Canonically equivalent wikitext is not a substantive edit. Keep the
        // original parser state; the actual output boundary enforces strict NFC.
        $normalized_text = safe_preg_replace('~\s+\}\}~u', '}}', normalize_unicode_nfc($this->text));
        $normalized_start = safe_preg_replace('~\s+\}\}~u', '}}', normalize_unicode_nfc($this->start_text));
        $normalized_text = safe_preg_replace('~\|\s*[\w-]+\s*=\s*(?=\||\}\})~u', '', $normalized_text);
        $normalized_start = safe_preg_replace('~\|\s*[\w-]+\s*=\s*(?=\||\}\})~u', '', $normalized_start);
        return strcmp(str_replace($last_first_in, $last_first_out, str_ireplace($caps_ok, $caps_ok, $normalized_text)),
                                    str_replace($last_first_in, $last_first_out, str_ireplace($caps_ok, $caps_ok, $normalized_start))) !== 0;
    }

    /** @param array<bool|array<string>> $template_mods */
    private function merge_template_modifications(array $template_mods): void {
        foreach (array_keys($template_mods) as $key) {
            if (!isset($this->modifications[$key])) {
                $this->modifications[$key] = $template_mods[$key];                                       // @codeCoverageIgnore
                report_minor_error('unexpected modifications key: ' . echoable((string) $key));  // @codeCoverageIgnore
            } elseif (is_array($this->modifications[$key]) && is_array($template_mods[$key])) {
                $this->modifications[$key] = array_unique([...$this->modifications[$key], ...$template_mods[$key]]);
            } else {
                $this->modifications[$key] = $this->modifications[$key] || $template_mods[$key]; // bool like mod_dashes
            }
        }
    }

    public function edit_summary(string $edit_summary_end = ''): string {
        $auto_summary = "";
        /** @var array<string> $changeonly */
        $changeonly = $this->modifications["changeonly"];
        $altered_list = $changeonly;
        /** @var array<string> $additions */
        $additions = $this->modifications["additions"];
        $additions = array_filter($additions, static fn (string $name): bool => $name !== '');
        /** @var array<string> $deletions */
        $deletions = $this->modifications["deletions"];
        if (count($altered_list) !== 0) {
            if (count($altered_list) === 1) {
                $op = "Altered";
            } else {
                $op = "Alter:";
            }
            $auto_summary .= $op . " " . implode(", ", $altered_list) . ". ";
            unset($op);
        }
        unset($altered_list);
        if (mb_strpos(implode(" ", $changeonly), 'url') !== false) {
            $auto_summary .= "URLs might have been anonymized. ";
        }
        if (count($additions) !== 0) {
            if (count($additions) === 1) {
                $op = "Added";
            } else {
                $op = "Add:";
            }
            $auto_summary .= $op . " ";
            unset($op);
            $min_au = 9999;
            $max_au = 0;
            $min_ed = 9999;
            $max_ed = 0;
            foreach (array_reverse($additions) as $add) {
                if (preg_match('~editor[^\d]*(\d+)~', $add, $match)) {
                    if ($match[1] < $min_ed) {
                        $min_ed = $match[1];
                    }
                    if ($match[1] > $max_ed) {
                        $max_ed = $match[1];
                    }
                } elseif (preg_match('~(?:author|last|first)(\d+)~', $add, $match)) {
                    if ($match[1] < $min_au) {
                        $min_au = $match[1];
                    }
                    if ($match[1] > $max_au) {
                        $max_au = $match[1];
                    }
                } else {
                    $auto_summary .= $add . ', ';
                }
            }
            if ($max_au) {
                $auto_summary .= "authors {$min_au}-{$max_au}. ";
            }
            if ($max_ed) {
                $auto_summary .= "editors {$min_ed}-{$max_ed}. ";
            }
            if (!$max_ed && !$max_au) {
                $auto_summary = mb_substr($auto_summary, 0, -2) . '. ';
            }
        }

        if (count($deletions) !== 0) {
            $pos1 = array_search('url', $deletions);
            if ($pos1 !== false) {
                unset($deletions[$pos1]);
            }
            $pos2 = array_search('chapter-url', $deletions);
            if ($pos2 !== false) {
                unset($deletions[$pos2]);
            }
            $pos3 = array_search('chapterurl', $deletions);
            if ($pos3 !== false) {
                unset($deletions[$pos3]);
            }
            $pos4 = array_search('accessdate', $deletions);
            if ($pos4 !== false) {
                unset($deletions[$pos4]);
            }
            $pos5 = array_search('access-date', $deletions);
            if ($pos5 !== false) {
                unset($deletions[$pos5]);
            }
            $pos6 = array_search(mb_strtolower('CITATION_BOT_PLACEHOLDER_BARE_URL'), $deletions);
            if ($pos6 !== false) {
                unset($deletions[$pos6]);
            }
            $pos7 = array_search('ref', $deletions);
            if ($pos7 !== false && $this->modifications["ref"]) {
                unset($deletions[$pos7]);
            }
            $pos8 = array_search('issue', $deletions);
            if ($pos8 !== false && $this->modifications["issue_citebook"]) {
                unset($deletions[$pos8]);
            }
            if ($pos1 !== false || $pos2 !== false || $pos3 !== false) {
                if (mb_strpos($auto_summary, 'chapter-url') !== false) {
                    $auto_summary .= "Removed or converted URL. ";
                } else {
                    $auto_summary .= "Removed URL that duplicated identifier. ";
                }
            }
            if ($pos4 !== false || $pos5 !== false) {
                $auto_summary .= "Removed access-date with no URL. ";
            }
            if ($pos6 !== false) {
                $auto_summary .= "Changed bare reference to CS1/2. ";
            }
        }
        $auto_summary .= ((count($deletions) !== 0)
            ? "Removed parameters. "
            : ""
            ) . (($this->modifications["dashes"])
            ? "Formatted [[WP:ENDASH|dashes]]. "
            : "");
        if (count($deletions) !== 0 && count($additions) !== 0 && $this->modifications["names"]) {
            $auto_summary .= 'Some additions/deletions were parameter name changes. ';
        } elseif ($this->modifications["names"]) {
            $auto_summary .= 'Normalized parameter names. ';
        }
        if ($this->modifications["ref"]) {
            $auto_summary .= 'Removed redundant ref parameter. ';
        }
        if ($this->modifications["na"]) {
            $auto_summary .= 'Removed invalid "n/a" parameter values. ';
        }
        if ($this->modifications["issue_citebook"]) {
            $auto_summary .= 'Removed unsupported issue parameter from cite book. ';
        }
        if ($this->modifications["article_number"]) {
            $auto_summary .= 'Converted page numbers to article numbers. ';
        }
        if ($this->modifications["article_number_iucn"]) {
            $auto_summary .= 'Converted deprecated page parameter to article-number in cite IUCN. ';
        }
        if ($this->modifications["cookie_absent"]) {
            $auto_summary .= 'Rebuilt citation from DOI after removing cookieAbsent link. ';
        }
        if ($this->odnb_sub_removed) {
            $auto_summary .= 'Removed ODNBsub template. ';
        }
        $isbn978_added = (mb_substr_count($this->text, '978 ') + mb_substr_count($this->text, '978-')) - (mb_substr_count($this->start_text, '978 ') + mb_substr_count($this->start_text, '978-'));
        $isbn_added = (mb_substr_count($this->text, 'isbn') + mb_substr_count($this->text, 'ISBN')) -
                      (mb_substr_count($this->start_text, 'isbn') + mb_substr_count($this->start_text, 'ISBN'));
        if (($isbn978_added > 0) && ($isbn978_added > $isbn_added)) { // Still will get false positives for isbn=blank converted to isbn=978......
            $auto_summary .= 'Upgrade ISBN10 to 13. ';
        }
        if (mb_stripos($auto_summary, 'template') !== false) {
            foreach (['cite|', 'Cite|', 'citebook', 'Citebook', 'cit book', 'Cit book', 'cite books', 'Cite books',
                'book reference', 'Book reference', 'citejournal', 'Citejournal', 'citeweb', 'Citeweb',
                'cite-web', 'Cite-web', 'cit web', 'Cit web', 'cit journal', 'Cit journal',
                'cit news', 'Cit news', 'cite url', 'Cite url', 'web cite', 'Web cite',
                'book cite', 'Book cite', 'cite-book', 'Cite-book', 'citenews', 'Citenews',
                'citepaper', 'Citepaper', 'cite new|', 'Cite new|', 'citation journal', 'Citation journal',
                'cite new |', 'Cite new |', 'cite |', 'Cite |',
            ] as $try_me) {
                if (mb_substr_count($this->text, $try_me) < mb_substr_count($this->start_text, $try_me)) {
                    $auto_summary .= 'Removed Template redirect. ';
                    break;
                }
            }
        }
        if (!$auto_summary) {
            $auto_summary = "Misc citation tidying. ";
        }
        $auto_summary .= "| [[:en:WP:UCB|Use this bot]]. [[:en:WP:DBUG|Report bugs]]. ";

        // @codeCoverageIgnoreStart
        /** @var array<string, array<string, string>> $translations_by_wiki */
        $translations_by_wiki = EDIT_SUMMARY_TRANSLATIONS;
        $translations = $translations_by_wiki[WIKI_BASE] ?? null;
        if ($translations !== null) {
            // Apply longest matching keys first and do not translate replacement text again.
            $auto_summary = strtr($auto_summary, $translations);
        } elseif (!in_array(WIKI_BASE, ENGLISH_WIKI, true)) {
            report_error('invalid wiki in edit summary');
        }
        // @codeCoverageIgnoreEnd
        return $auto_summary . $edit_summary_end;
    }

    public function write(WikipediaBot $api, string $edit_summary_end = ''): bool {
        /** @var array<bool> $failures */
        static $failures = [false, false, false, false, false];
        [$allow_bots] = $this->bot_directives(true);
        if (!$allow_bots) {
            report_warning("Can't write to " . echoable($this->title) . " - prohibited by {{bots}} template.");
            return false;
        }
        $failures[0] = $failures[1];
        $failures[1] = $failures[2];
        $failures[2] = $failures[3];
        $failures[3] = $failures[4];
        $failures[4] = false;
        throttle(); // This is only writing.    Not pages that are left unchanged
        if ($api->write_page($this->title, $this->text,
                        $this->edit_summary($edit_summary_end),
                        $this->lastrevid, $this->read_at)) {
            return true;
        }
        // @codeCoverageIgnoreStart
        if (CI) {
            return false;
        }
        sleep(9);    // could be database being locked
        report_info("Trying to write again after waiting");
        $return = $api->write_page($this->title, $this->text,
                    $this->edit_summary($edit_summary_end),
                    $this->lastrevid, $this->read_at);
        if ($return) {
            return true;
        }
        $failures[4] = true;
        if ($failures[0] && $failures[1] && $failures[2] && $failures[3]) {
            report_error("Five failures in a row -- shutting down the bot on page " . echoable($this->title));
        }
        sleep(9);
        return false;
        // @codeCoverageIgnoreEnd
    }

    /**
     * @param class-string<Template|WikiThings> $class
     * @return array<WikiThings|Template>
     */
    public function extract_object(string $class): array {
        $i = 0;
        $text = $this->text;
        /** @var array<string> $regexp_in */
        $regexp_in = $class::REGEXP;
        /** @var string $placeholder_text */
        $placeholder_text = $class::PLACEHOLDER_TEXT;
        /** @var bool $treat_identical_separately */
        $treat_identical_separately = $class::TREAT_IDENTICAL_SEPARATELY;
        /** @var array<WikiThings|Template> $objects */
        $objects = [];

        if (count($regexp_in) > 1) { // Loop over array four times, since sometimes more complex regex fails and starting over works
            foreach ($regexp_in as $regexp) {
                $regexp_in[] = $regexp;
            }
            foreach ($regexp_in as $regexp) {
                $regexp_in[] = $regexp;
            }
        }

        $preg_ok = true;
        foreach ($regexp_in as $regexp) {
            while (true) {
                $this->work_budget?->scan($text);
                $preg_ok = preg_match($regexp, $text, $match);
                if (!$preg_ok) {
                    break;
                }
                if ($class === Template::class) {
                    $this->work_budget?->recordTemplate($match[0]);
                }
                $obj = new $class();
                try {
                    $obj->parse_text($match[0]);
                } catch (Exception) {
                    $this->page_error = true;
                    $this->text = $text;
                    return $objects;
                }
                /** @var non-empty-string $separator */
                $separator = $match[0];
                $placeholder = sprintf($placeholder_text, $i);
                $this->work_budget?->checkReplacement($text, $separator, $placeholder);
                $exploded = $treat_identical_separately ? explode($separator, $text, 2) : explode($separator, $text);
                unset($separator, $text, $match);
                $text = implode($placeholder, $exploded);
                $i++;
                unset($exploded);
                $objects[] = $obj;
            }
        }
        /** @phpstan-ignore isset.variable, function.alreadyNarrowedType */
        if ($preg_ok === false && isset($regexp) && is_string($regexp)) {
            // @codeCoverageIgnoreStart
            $regexp = str_replace('~su', '~s', $regexp);
            while (true) { // try last most powerful REGEX without unicode
                $this->work_budget?->scan($text);
                $preg_ok = preg_match($regexp, $text, $match);
                if (!$preg_ok) {
                    break;
                }
                if ($class === Template::class) {
                    $this->work_budget?->recordTemplate($match[0]);
                }
                $obj = new $class();
                try {
                    $obj->parse_text($match[0]);
                } catch (Exception) {
                    $this->page_error = true;
                    $this->text = $text;
                    return $objects;
                }
                /** @var non-empty-string $separator */
                $separator = $match[0];
                $placeholder = sprintf($placeholder_text, $i);
                $this->work_budget?->checkReplacement($text, $separator, $placeholder);
                $exploded = $treat_identical_separately ? explode($separator, $text, 2) : explode($separator, $text);
                unset($separator, $text, $match);
                $text = implode($placeholder, $exploded);
                $i++;
                unset($exploded);
                $objects[] = $obj;
            }
            // @codeCoverageIgnoreEnd
        }

        if ($preg_ok === false) { // Something went wrong.  Often from bad wiki-text.
            if ($this->work_budget !== null && in_array(preg_last_error(), [
                PREG_BACKTRACK_LIMIT_ERROR, PREG_RECURSION_LIMIT_ERROR, PREG_JIT_STACKLIMIT_ERROR,
            ], true)) {
                throw new WikitextTooComplexException();
            }
            gc_collect_cycles(); // @codeCoverageIgnoreStart
            $this->page_error = true;
            report_minor_error('Regular expression failure in ' . echoable($this->title) . ' when extracting ' . $class . 's');
            if ($class === "Template") {
                $parse_errors = TEMPLATE_PARSE_ERRORS[WIKI_BASE] ?? null;
                if ($parse_errors === null) {
                    report_warning('invalid wiki in Template error message code');
                    exit(0);
                }
                [$err1, $err2] = $parse_errors;
                echo '<p><h3>', $err1, '</h3><h4>', $err2, '</h4></p><p>', echoable($text), '</p>';
            }
            // @codeCoverageIgnoreEnd
        }
        $this->text = $text;
        return $objects;
    }

    /** @param array<WikiThings|Template> &$objects */
    private function replace_object(array &$objects): void {  // Pointer to save memory
        set_time_limit(120);
        if ($objects) {
            $i = count($objects);
            $reverse = array_reverse($objects);
            foreach ($reverse as $obj) {
                --$i;
                $placeholder = sprintf(constant($obj::class . '::PLACEHOLDER_TEXT'), $i);
                $replacement = $obj->parsed_text();
                $this->work_budget?->checkReplacement($this->text, $placeholder, $replacement, case_insensitive: true);
                // A placeholder may have been changed to title case.
                $this->text = str_ireplace($placeholder, $replacement, $this->text);
            }
        }
    }

    private function announce_page(): void {
        $url_encoded_title = urlencode($this->title);
        if ($url_encoded_title === '') {
            return;
        }
        html_echo("\n<hr>[" . date("H:i:s") . "] Processing page '<a href='" . WIKI_ROOT . "?title={$url_encoded_title}' style='font-weight:bold;'>"
                . echoable($this->title)
                . "</a>' &mdash; <a href='" . WIKI_ROOT . "?title={$url_encoded_title}"
                . "&amp;action=edit' style='font-weight:bold;'>edit</a>&mdash;<a href='" . WIKI_ROOT . "?title={$url_encoded_title}"
                . "&amp;action=history' style='font-weight:bold;'>history</a> ",
                "\n[" . date("H:i:s") . "] Processing page " . $this->title . "...\n");
    }

    /**
     * Read literal parameters from balanced templates in a single pass. Pipes
     * inside nested templates, arguments and wikilinks belong to those frames.
     *
     * @return Generator<int, array{string, array<string, string>, int}>
     */
    private function page_template_settings(string $text): Generator {
        $text = remove_comments($text);
        $frames = [];
        $position = 0;
        while (preg_match('~\{\{\{?|\[\[|\}\}\}?|\]\]|\|~', $text, $match, PREG_OFFSET_CAPTURE, $position) === 1) {
            [$token, $offset] = $match[0];
            $position = $offset + mb_strlen($token, '8bit');
            $current = array_key_last($frames);
            if ($token[0] === '{' || $token[0] === '[') {
                if ($current !== null) {
                    $frames[$current]['nested'] = true;
                }
                $this->work_budget?->checkDepth(count($frames) + 1);
                $frames[] = [
                    'closing' => strtr($token, '{[', '}]'),
                    'offset' => $offset,
                    'field' => $position,
                    'nested' => false,
                    'name' => null,
                    'params' => [],
                ];
                continue;
            }
            if ($current === null) {
                continue;
            }
            $frame = $frames[$current];
            $closing = str_starts_with($token, $frame['closing']);
            if ($frame['closing'] === '}}' && ($closing || $token === '|')) {
                if (!$frame['nested']) {
                    $field_length = $offset - $frame['field'];
                    if ($frame['name'] === null && $field_length <= 255) {
                        $name = mb_substr($text, $frame['field'], $field_length, '8bit');
                        $name = mb_strtolower(mb_trim(safe_preg_replace('~[\s_]+~u', ' ', $name)));
                        $frame['name'] = mb_trim(safe_preg_replace('~^template\s*:\s*~', '', $name));
                    } elseif ($frame['name'] !== null && preg_match(
                        '~\G\s*(allow|deny|optout|mode)\s*=~i',
                        $text,
                        $param,
                        0,
                        $frame['field']
                    ) === 1) {
                        $value_start = $frame['field'] + mb_strlen($param[0], '8bit');
                        $frame['params'][mb_strtolower($param[1])] = mb_strtolower(mb_trim(mb_substr($text, $value_start, $offset - $value_start, '8bit')));
                    }
                }
                $frame['name'] ??= '';
                $frame['field'] = $position;
                $frame['nested'] = false;
            }
            if ($closing) {
                $position = $offset + mb_strlen($frame['closing'], '8bit');
                if ($frame['name'] !== null && $frame['name'] !== '') {
                    yield [$frame['name'], $frame['params'], $frame['offset']];
                }
                array_pop($frames);
            } else {
                $frames[$current] = $frame;
            }
        }
    }

    /** @return array{bool, bool} Whether to allow editing and skip bare-reference conversion. */
    private function bot_directives(bool $shield_protected = false): array {
        $text = $this->text;
        if ($shield_protected) {
            $text = remove_comments($text);
            foreach ([...Nowiki::REGEXP, ...Chemistry::REGEXP, ...Mathematics::REGEXP,
                ...Musicscores::REGEXP, ...Preformated::REGEXP, ...SyntaxHighlight::REGEXP,
                ...SourceCode::REGEXP] as $pattern) {
                $text = safe_preg_replace($pattern, ' ', $text);
            }
        }
        $has_allow_list = false;
        $allowed_by_list = false;
        $cs1_optout = false;
        foreach ($this->page_template_settings($text) as [$name, $params]) {
            if ($name === 'nobots') {
                return [false, false];
            }
            if ($name !== 'bots') {
                continue;
            }
            $deny = self::bot_list($params['deny'] ?? '');
            $optout = self::bot_list($params['optout'] ?? '');
            if (array_intersect($deny, ['all', 'citation bot']) || in_array('all', $optout, true)) {
                return [false, false];
            }
            $cs1_optout = $cs1_optout || in_array('cs1', $optout, true);
            if (isset($params['allow'])) {
                $has_allow_list = true;
                $allow = self::bot_list($params['allow']);
                if (in_array('none', $allow, true)) {
                    return [false, false];
                }
                $allowed_by_list = $allowed_by_list || (bool) array_intersect($allow, ['all', 'citation bot']);
            }
        }
        return [!$has_allow_list || $allowed_by_list, $cs1_optout];
    }

    /** @return list<string> */
    private static function bot_list(string $value): array {
        return array_map(
            static fn (string $item): string => mb_trim(safe_preg_replace('~[\s_]+~u', ' ', $item)),
            explode(',', $value)
        );
    }

    private function set_name_list_style(): void {
        // get value of name-list-style parameter in "cs1 config" templates such as {{cs1 config |name-list-style=vanc }}

        $name_list_style = VancStyle::NAME_LIST_STYLE_DEFAULT;
        $pattern = '~{{\s*?cs1\s*?config[^}]*?name-list-style\s*?=\s*?(\w+|\&)(?:\b)?[^}]*?}}~im';
        if (preg_match($pattern, $this->text, $matches)) {
            $s = mb_strtolower($matches[1]); // We ONLY deal with first one
            if ($s === 'default' || $s === 'none') {
                $name_list_style = VancStyle::NAME_LIST_STYLE_DEFAULT;
            } elseif ($s === 'serial' || $s === 'and' ) {
                $name_list_style = VancStyle::NAME_LIST_STYLE_AND;
            } elseif ($s === 'vanc') {
                $name_list_style = VancStyle::NAME_LIST_STYLE_VANC;
            } elseif ($s === 'amp' || $s === '&' || $s === 'ampersand') {
                $name_list_style = VancStyle::NAME_LIST_STYLE_AMP;
            } elseif ($s !== '') {
                bot_debug_log('Weird name-list-style found: ' . echoable($s));
            }
        }
        $this->name_list_style = $name_list_style;
    }

    private function set_page_display_authors(): void {
        $this->page_display_authors = '';
        $pattern = '/{{\s*?cs1\s*?config[^}]*?display-authors\s*?=\s*?(\w+)\b[^}]*?}}/im';
        if (preg_match($pattern, $this->text, $matches)) {
            $this->page_display_authors = mb_strtolower($matches[1]);
        }
    }

    private function set_cs2_mode(): void {
        $explicit_mode = '';
        $first_config = PHP_INT_MAX;
        $cs2_count = 0;
        $has_cs1 = false;
        foreach ($this->page_template_settings($this->text) as [$name, $params, $offset]) {
            $mode = $params['mode'] ?? '';
            if ($name === 'cs1 config' && ($mode === 'cs1' || $mode === 'cs2') && $offset < $first_config) {
                $first_config = $offset;
                $explicit_mode = $mode;
            } elseif ($name === 'citation' || (
                $name !== 'cite needed' && $name !== 'cite check' &&
                (str_starts_with($name, 'cite ') || in_array($name, TEMPLATES_WE_PROCESS, true) ||
                    in_array($name, TEMPLATES_WE_SLIGHTLY_PROCESS, true) || in_array($name, TEMPLATES_WE_BARELY_PROCESS, true))
            )) {
                if ($mode === 'cs2' || ($name === 'citation' && $mode !== 'cs1')) {
                    ++$cs2_count;
                } else {
                    $has_cs1 = true;
                }
            }
        }
        $this->explicit_citation_mode = $explicit_mode;
        $this->cs2_mode = $explicit_mode === 'cs2' ||
            ($explicit_mode === '' && !$has_cs1 && $cs2_count >= self::CS2_INFERENCE_MINIMUM);
    }

    private function set_date_pattern(): void {
        // see {{use_mdy_dates}} and {{use_dmy_dates}}
        $date_style = DateStyle::DATES_WHATEVER;
        if (!in_array(WIKI_BASE, ENGLISH_WIKI, true)) { // anything that is not en, simple, mdwiki
            $date_style = DateStyle::DATES_ISO;
        }
        if (preg_match('~\{\{Use mdy dates[^\}\{]*\}\}~i', $this->text)) {
            $date_style = DateStyle::DATES_MDY;
        }
        if (preg_match('~\{\{Use mdy[^\}\{]*\}\}~i', $this->text)) {
            $date_style = DateStyle::DATES_MDY;
        }
        if (preg_match('~\{\{mdy[^\}\{]*\}\}~i', $this->text)) {
            $date_style = DateStyle::DATES_MDY;
        }
        if (preg_match('~\{\{Use dmy dates[^\}\{]*\}\}~i', $this->text)) {
            $date_style = DateStyle::DATES_DMY;
        }
        if (preg_match('~\{\{Use dmy[^\}\{]*\}\}~i', $this->text)) {
            $date_style = DateStyle::DATES_DMY;
        }
        if (preg_match('~\{\{dmy[^\}\{]*\}\}~i', $this->text)) {
            $date_style = DateStyle::DATES_DMY;
        }
        $this->date_style = $date_style;
    }

    private function construct_modifications_array(): void {
        $this->odnb_sub_removed = false;
        $this->modifications['changeonly'] = [];
        $this->modifications['additions'] = [];
        $this->modifications['deletions'] = [];
        $this->modifications['modifications'] = [];
        $this->modifications['dashes'] = false;
        $this->modifications['names'] = false;
        $this->modifications['ref'] = false;
        $this->modifications['na'] = false;
        $this->modifications['issue_citebook'] = false;
        $this->modifications['article_number'] = false;
        $this->modifications['article_number_iucn'] = false;
        $this->modifications['cookie_absent'] = false;
    }

    public static function get_last_title(): string {
        return self::$last_title;
    }
}
