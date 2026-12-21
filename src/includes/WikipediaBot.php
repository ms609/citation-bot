<?php

declare(strict_types=1);

use MediaWiki\OAuthClient\Client;
use MediaWiki\OAuthClient\ClientConfig;
use MediaWiki\OAuthClient\Consumer;
use MediaWiki\OAuthClient\Request;
use MediaWiki\OAuthClient\SignatureMethod\HmacSha1;
use MediaWiki\OAuthClient\Token;

require_once __DIR__ . '/user_messages.php';  // @codeCoverageIgnore
require_once __DIR__ . '/constants.php';      // @codeCoverageIgnore
require_once __DIR__ . '/PublicConfig.php';   // @codeCoverageIgnore
require_once __DIR__ . '/request_security.php'; // @codeCoverageIgnore
require_once __DIR__ . '/WikiUnicode.php';

final class WikipediaBot {
    private const int MAX_DISCOVERY_BATCHES = 4096;
    private Consumer $bot_consumer;
    private Token $bot_token;
    private Consumer $user_consumer;
    private Client $user_client;
    private Token $user_token;
    private static CurlHandle $ch_write;
    private static CurlHandle $ch_logout;
    private string $the_user = '';
    private static ?self $last_WikipediaBot = null;
    private bool $last_write_skipped = false;
    private ?int $last_written_revision = null;

    public static function make_ch(): void {
        static $init_done = false;
        if ($init_done) {
            return;
        }
        $init_done = true;
        $referer = public_url('/');
        // This is a little paranoid - see https://curl.se/libcurl/c/CURLOPT_FAILONERROR.html
        self::$ch_write = bot_curl_init(1.0,
                [CURLOPT_FAILONERROR => true,
                    CURLOPT_POST => true,
                    CURLOPT_REFERER => $referer,
                    CURLOPT_URL => API_ROOT,
                ], 16 * 1024 * 1024);
        self::$ch_logout = bot_curl_init(1.0,
                [CURLOPT_REFERER => $referer, CURLOPT_FAILONERROR => true ], 16 * 1024 * 1024);
        unset($referer);
    }

    /** @param array{action: string, fields: array<string, string>}|null $pending_form */
    public function __construct(?array $pending_form = null) {
        // setup.php must already be run at this point

        $this->bot_consumer = new Consumer((string) getenv('PHP_OAUTH_CONSUMER_TOKEN'), (string) getenv('PHP_OAUTH_CONSUMER_SECRET'));
        $this->bot_token = new Token((string) getenv('PHP_OAUTH_ACCESS_TOKEN'), (string) getenv('PHP_OAUTH_ACCESS_SECRET'));
        // These are only needed if editing as a user
        $this->user_consumer = new Consumer((string) getenv('PHP_WP_OAUTH_CONSUMER'), (string) getenv('PHP_WP_OAUTH_SECRET'));
        $conf = new ClientConfig(WIKI_ROOT . '?title=Special:OAuth');
        $conf->setConsumer($this->user_consumer);
        $conf->setUserAgent(BOT_USER_AGENT);
        $this->user_client = new Client($conf);
        $this->user_token = new Token("", "");

        if (CI) {
            $this->the_user = 'Citation_bot';
        } elseif (!HTML_OUTPUT) { // Running on the command line, and editing using main tokens
            $this->the_user = '';
        } else {
            $this->authenticate_user($pending_form);
        }
        self::$last_WikipediaBot = $this;
    }

    public function get_the_user(): string {
        if ($this->the_user === '') {
            report_error('User Not Set');         // @codeCoverageIgnore
        }
        return $this->the_user;
    }

    public function last_write_was_skipped(): bool {
        return $this->last_write_skipped;
    }

    public function last_written_revision(): ?int {
        return $this->last_written_revision;
    }

    public static function ret_okay(?object $response): bool { // We send back true for thing that are page specific
        if (is_null($response)) {
            report_warning('Wikipedia response was not decoded.  Will sleep and move on.');
            sleep(run_type_mods(10, 2, 2, 1, 2));
            return false;
        }
        if (isset($response->error)) {
            $error_fields = self::mediawiki_error_fields($response->error);
            if ($error_fields === null) {
                report_warning('Wikipedia API returned a malformed error response.');
                return false;
            }
            [$error_code, $response_info] = $error_fields;
            if ($error_code === 'blocked') { // Most CI IPs are blocked, even to logged in users.
                report_error('Bot account or this IP is blocked from editing.');  // @codeCoverageIgnore
            } elseif (mb_strpos($response_info, 'The database has been automatically locked') !== false) {
                report_warning('Wikipedia database Locked.  Aborting changes for this page.  Will sleep and move on.');
            } elseif (mb_strpos($response_info, 'abusefilter-warning-predatory') !== false) {
                report_warning('Wikipedia page contains predatory references.  Aborting changes for this page.');
                return true;
            } elseif (mb_strpos($response_info, 'protected') !== false) {
                report_warning('Wikipedia page is protected from editing.  Aborting changes for this page.');
                return true;
            } elseif (mb_strpos($response_info, 'Wikipedia:Why create an account') !== false) {
                report_error('The bot is editing as you, and you have not granted that permission.  Go to ' . WIKI_ROOT . '?title=Special:OAuthManageMyGrants/update/230820 and grant Citation Bot "Edit existing pages" rights.');  // @codeCoverageIgnore
            } elseif (mb_strpos($response_info, 'The authorization headers in your request are not valid') !== false) {
                report_error('There is something wrong with your Oauth tokens');  // @codeCoverageIgnore
            } elseif ($error_code === 'editconflict' || mb_strpos($response_info, 'Edit conflict') !== false) {
                report_warning('Edit Conflict while saving changes');
                return true;
            } elseif (mb_strpos($response_info, 'Invalid CSRF token') !== false) {
                report_warning('Invalid CSRF token - probably bot edit conflict with itself.  Will sleep and move on');
            } elseif (mb_strpos($response_info, 'Bad title') !== false) {
                report_warning('Bad title error - You probably did a category as a page or pasted invisible characters or some other typo.  Will sleep and move on');
            } elseif (mb_strpos($response_info, "The page you specified does not exist") !== false) {
                report_warning('Bad title error - This page does not exist.  Will sleep and move on');
            } elseif (mb_strpos($response_info, "The page you specified doesn") !== false) {
                report_warning('Bad title error - This page does not exist.  Will sleep and move on');
            } else {
                $err_string = 'API call failed for unexpected reason.  Will sleep and move on: ' . echoable($response_info);
                bot_debug_log($err_string); // Good to know about about these things
                report_warning($err_string);
            }
            sleep(run_type_mods(10, 2, 2, 1, 2));
            return false;
        }
        return true;
    }

    /**
     * @phpstan-impure
     * @param array<string> $params
     */
    private function fetch(array $params, int $depth = 1): ?object { // The $params array is strings only.  No bools or ints, since http_build_query() turns everything into strings
        set_time_limit(120);
        if ($depth > 4) {
            return null;  // @codeCoverageIgnore
        }
        if ($depth > 1) {
            sleep($depth + 2); // @codeCoverageIgnore
        }
        $params['format'] = 'json';

        try {
            $normalized_params = wiki_nfc_request_parameters($params);
            if ($normalized_params === null) {
                report_warning('Unable to NFC-normalize Wikipedia request parameters.');
                return null;
            }
            $params = $normalized_params;
            $token = $this->bot_token;
            $consumer = $this->bot_consumer;
            if (defined('EDIT_AS_USER')) { // @codeCoverageIgnoreStart
                 $token = $this->user_token;
                 $consumer = $this->user_consumer;
            }                                                                // @codeCoverageIgnoreEnd
            $request = Request::fromConsumerAndToken($consumer, $token, 'POST', API_ROOT, $params);
            $request->signRequest(new HmacSha1(), $consumer, $token);
            $authenticationHeader = $request->toHeader();

            curl_setopt_array(self::$ch_write, [
                CURLOPT_POSTFIELDS => http_build_query($params),
                CURLOPT_HTTPHEADER => [$authenticationHeader],
            ]);

            $data = bot_curl_exec_withFalse(self::$ch_write);
            if ($data === false) {     // @codeCoverageIgnoreStart
                $errnoInt = curl_errno(self::$ch_write);
                $errorStr = curl_error(self::$ch_write);
                report_warning('Curl error #' . $errnoInt . ' on a Wikipedia write query: ' . $errorStr);
            }     // @codeCoverageIgnoreEnd
            $data = (string) $data;
            $ret = @json_decode($data);
            unset($data);
            if (self::fetch_response_is_retryable($ret)) {
                unset($ret, $token, $consumer, $request, $authenticationHeader); // save memory during recursion
                return $this->fetch($params, $depth + 1);

            }         // @codeCoverageIgnoreEnd
            return self::ret_okay($ret) ? $ret : null;
            // @codeCoverageIgnoreStart
        } catch (Throwable $E) {
            bot_debug_log('Wikipedia write API failure: ' . $E::class . ': ' . $E->getMessage());
            report_warning("Wikipedia write API request failed; continuing.\n");
            report_info("Response: " . echoable($E->getMessage()));
        }
        return null;
        // @codeCoverageIgnoreEnd
    }

    /**
     * Repair malformed UTF-8, normalize to NFC, and hash exactly the submitted bytes.
     * Invalid byte sequences become U+FFFD; existing valid text is preserved.
     *
     * @return array{text: string, assert: string, md5: string}|null
     */
    public static function edit_safety_parameters(string $text, bool $as_user): ?array {
        if (!mb_check_encoding($text, 'UTF-8')) {
            // Do not use the ambient mbstring substitute setting: it may be "none".
            // Restore it even if scrubbing unexpectedly fails.
            $previous_substitute = mb_substitute_character();
            try {
                // Intentionally configure the global mbstring substitution mode.
                /** @psalm-suppress UnusedFunctionCall */
                mb_substitute_character(0xFFFD);
                $text = mb_scrub($text, 'UTF-8');
            } finally {
                // Restore the global mode even when scrubbing fails.
                /** @psalm-suppress UnusedFunctionCall */
                mb_substitute_character($previous_substitute);
            }
        }
        $normalized = wiki_output_nfc($text);
        if ($normalized === null) {
            return null;
        }
        return [
            'text' => $normalized,
            'assert' => $as_user ? 'user' : 'bot',
            'md5' => md5($normalized),
        ];
    }

    /** @phpstan-impure */
    public function write_page(string $page, string $text, string $editSummary, int $lastRevId, string $startedEditing): bool {
        $this->last_write_skipped = false;
        $this->last_written_revision = null;
        $page_nfc = wiki_output_nfc($page);
        $summary_nfc = wiki_output_nfc($editSummary);
        if ($page_nfc === null || $summary_nfc === null) {
            report_warning('Unable to NFC-normalize Wikipedia edit title or summary.');
            return false;
        }
        $page = $page_nfc;
        $editSummary = $summary_nfc;
        $edit_payload = self::edit_safety_parameters($text, defined('EDIT_AS_USER'));
        if ($edit_payload === null) {
            report_warning('Unable to NFC-normalize Wikipedia edit text.');
            return false;
        }
        if (mb_stripos($edit_payload['text'], "CITATION_BOT_PLACEHOLDER") !== false) {
            report_minor_error("\n ! Placeholder left escaped in text. Aborting for page " . echoable($page));
            return false;
        }

        $response = $this->fetch([
            'action' => 'query',
            'prop' => 'info|revisions',
            'rvprop' => 'timestamp',
            'meta' => 'tokens',
            'titles' => $page,
        ]);

        $myPage = self::response2page($response);
        if ($myPage === null) {
            return false;
        }

        $baseTimeStamp = (string) $myPage->revisions[0]->timestamp;
        $base_revision = $myPage->lastrevid;
        if (!is_int($base_revision) || $base_revision < 1) {
            report_warning('Unable to determine the base revision for the edit.');
            return false;
        }

        if (($lastRevId !== 0 && $base_revision !== $lastRevId)
         || ($startedEditing !== '' && strtotime($baseTimeStamp) > strtotime($startedEditing))) {
            report_warning("Possible edit conflict detected. Aborting.");
            $this->last_write_skipped = true;
            return true;
        }  // This returns true so that we do not try again

        if (empty($response->query->tokens->csrftoken) || !is_string($response->query->tokens->csrftoken)) {
            report_warning('unable to get bot tokens');
            return false;
        }
        // No obvious errors; looks like we're good to go ahead and edit
        $auth_token = $response->query->tokens->csrftoken;
        if (defined('EDIT_AS_USER')) {  // @codeCoverageIgnoreStart
            $auth_token = $this->user_csrf_token();
            if ($auth_token === null) {
                report_warning('Unable to obtain a user edit token. Skipping this write.');
                return false;
            }
        }                              // @codeCoverageIgnoreEnd
        $submit_vars = [
            "action" => "edit",
            "title" => $page,
            ...$edit_payload,
            "summary" => $editSummary,
            "notminor" => "1",
            "bot" => "1",
            "baserevid" => (string) $base_revision,
            "starttimestamp" => $startedEditing,
            "nocreate" => "1",
            "watchlist" => "nochange",
            'token' => $auth_token,
        ];
        $result = $this->fetch($submit_vars);

        if (($result->error->code ?? null) === 'editconflict') {
            $this->last_write_skipped = true;
            return true;
        }
        if (!self::resultsGood($result)) {
            return false;
        }
        $new_revision = $result->edit->newrevid ?? null;
        if (is_int($new_revision) && $new_revision > 0) {
            $this->last_written_revision = $new_revision;
        }

        if (HTML_OUTPUT) {
            report_inline("\n <span class='reddish'>Written to <a href='"   // @codeCoverageIgnore
                . WIKI_ROOT . "?title=" . urlencode($myPage->title) . "'>"  // @codeCoverageIgnore
                . echoable($myPage->title) . '</a></span>');                // @codeCoverageIgnore
        } else {
            report_inline("\n Written to " . echoable($myPage->title) . ". \n");
        }
        return true;
    }

    private function user_csrf_token(): ?string {
        try {
            $raw = $this->user_client->makeOAuthCall(
                $this->user_token,
                API_ROOT . '?action=query&meta=tokens&format=json'
            );
            $response = json_decode($raw, false, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            bot_debug_log('Wikipedia user token request failed: ' . $exception::class);
            return null;
        }
        $token = $response->query->tokens->csrftoken ?? null;
        return is_string($token) && mb_trim($token) !== '' ? $token : null;
    }

    public static function response2page(?object $response): ?stdClass {
        if ($response === null) {
            report_warning("Write request failed");
            return null;
        }
        if (isset($response->warnings)) {
            foreach (['prop', 'info'] as $field) {
                if (isset($response->warnings->{$field})) {
                    $warning = $response->warnings->{$field}->{'*'} ?? null;
                    report_warning(is_string($warning) ? echoable($warning) : 'Malformed Wikipedia warning.');
                    return null;
                }
            }
        }
        if (!isset($response->batchcomplete)) {
            report_warning("Write request triggered no response from server");
            return null;
        }

        if (
            !isset($response->query) ||
            !is_object($response->query) ||
            !isset($response->query->pages) ||
            !is_object($response->query->pages)
        ) {
            report_warning("Pages list is non-existent.  Aborting.");
            return null;
        }
        $myPage = self::first_page_from_response($response);
        if ($myPage === null) {
            report_warning("Pages list was ambiguous or malformed.  Aborting.");
            return null;
        }

        if (
            !isset($myPage->lastrevid) ||
            !is_scalar($myPage->lastrevid) ||
            !isset($myPage->title) ||
            !is_scalar($myPage->title) ||
            !isset($myPage->revisions) ||
            !is_array($myPage->revisions) ||
            !isset($myPage->revisions[0]) ||
            !is_object($myPage->revisions[0]) ||
            !isset($myPage->revisions[0]->timestamp) ||
            !is_scalar($myPage->revisions[0]->timestamp)
        ) {
            report_warning("Page seems not to exist. Aborting.");
            return null;
        }
        if (
            !isset($response->query->tokens) ||
            !is_object($response->query->tokens) ||
            !isset($response->query->tokens->csrftoken) ||
            !is_scalar($response->query->tokens->csrftoken)
        ) {
            report_warning("Response object lacked tokens.  Aborting. ");
            return null;
        }
        return $myPage;
    }

    public static function resultsGood(?object $result): bool {
        if ($result === null) {
            report_warning("Unhandled write error. No response was returned.");
            return false;
        }
        if (isset($result->error)) {
            if (!is_object($result->error)) {
                report_warning("Write error response was malformed.");
                return false;
            }
            $code = $result->error->code ?? '';
            $info = $result->error->info ?? '';
            if (!is_scalar($code) || !is_scalar($info)) {
                report_warning("Write error response was malformed.");
                return false;
            }
            report_warning("Write error: " .
                           echoable(mb_strtoupper((string) $code)) . ": " .
                           str_replace(["You ", " have "], ["This bot ", " has "],
                           echoable((string) $info)));
            return false;
        }
        if (!isset($result->edit) || !is_object($result->edit)) {
            report_warning("Unhandled write error. Write response was malformed.");
            return false;
        }
        if (isset($result->edit->captcha)) {
            report_error("Write error: We encountered a captcha, so the bot cannot be properly logged in.");  // @codeCoverageIgnore
        }
        if (!isset($result->edit->result) || !is_string($result->edit->result) || $result->edit->result === '') {
            report_warning("Unhandled write error.  Please copy this output and " .
                           "<a href='https://en.wikipedia.org/wiki/User_talk:Citation_bot'>" .
                           "report a bug</a>.  There is no need to report the database being locked unless it continues to be a problem. ");
            sleep(5);
            return false;
        }
        if ($result->edit->result !== "Success") {
            report_warning('Attempt to write page returned error: ' . echoable($result->edit->result));
            return false;
        }
        return true;
    }

    /**
     * Extract usable category-member titles from a decoded MediaWiki response.
     *
     * @return array<string>|null
     */
    public static function category_member_titles_from_response(mixed $response): ?array {
        if (
            !is_object($response) ||
            !isset($response->query) ||
            !is_object($response->query) ||
            !isset($response->query->categorymembers) ||
            !is_array($response->query->categorymembers)
        ) {
            return null;
        }

        $list = [];
        // Exclude project, system and maintenance namespaces by ID. Other content
        // namespaces (such as Draft and wiki-specific namespaces) remain eligible.
        foreach ($response->query->categorymembers as $page) {
            if (
                !is_object($page) ||
                !isset($page->title, $page->ns) ||
                !is_string($page->title) ||
                $page->title === '' ||
                !is_int($page->ns) ||
                $page->ns < 0 ||
                $page->ns % 2 !== 0 || // Talk namespaces
                in_array($page->ns, [4, 8, 10, 12, 14, 100, 108, 446, 710, 828, 2300, 2302, 2600], true) ||
                mb_stripos($page->title, '/doc') !== false
            ) {
                continue;
            }
            $list[] = $page->title;
        }
        return $list;
    }

    /**
     * A continuation consists of the module cursor and the generic MediaWiki cursor.
     * Track both so a cycle cannot keep discovery running without adding pages.
     *
     * @param array<string, true> &$seen
     */
    public static function remember_continuation(array &$seen, string $cursor, string $generic): bool {
        // The first batch needs no cursor. Even distinct cursors can keep
        // returning empty or entirely filtered batches indefinitely.
        if (count($seen) >= self::MAX_DISCOVERY_BATCHES - 1) {
            return false;
        }
        $key = mb_strlen($cursor, '8bit') . ':' . $cursor . $generic;
        if (isset($seen[$key])) {
            return false;
        }
        $seen[$key] = true;
        return true;
    }

    /**
     * Normalize existing article links from a MediaWiki parse response.
     *
     * @return array<array{ns: int, title: string}>|null
     */
    public static function parse_links_response(string $json): ?array {
        $response = json_decode($json, true);
        if (!is_array($response) || !isset($response['parse']) || !is_array($response['parse']) ||
            !isset($response['parse']['links']) || !is_array($response['parse']['links'])) {
            return null;
        }

        $links = [];
        foreach ($response['parse']['links'] as $link) {
            if (!is_array($link) || !array_key_exists('exists', $link) ||
                !isset($link['ns']) || !is_int($link['ns']) ||
                !isset($link['*']) || !is_string($link['*']) || $link['*'] === '') {
                continue;
            }
            $links[] = ['ns' => $link['ns'], 'title' => $link['*']];
        }
        return $links;
    }

    /**
     * Fetch one bounded batch of existing links using generator=links, so
     * linked-page discovery can be paginated instead of action=parse
     * materializing the complete link set before admission.
     *
     * @param string $title
     * @param array{gplcontinue: string, continue: string}|null $continue
     * @return array{links: array<array{ns: int, title: string}>, scanned: int, continue: array{gplcontinue: string, continue: string}|null}|null
     */
    public static function linked_pages_batch(
        string $title,
        ?array $continue = null,
        int $limit = 50
    ): ?array {
        $limit = max(1, min(500, $limit));
        $vars = [
            'action' => 'query',
            'generator' => 'links',
            'titles' => $title,
            'gplnamespace' => '0|118',
            'gpllimit' => (string) $limit,
            'prop' => 'info',
        ];
        if ($continue !== null) {
            $vars['gplcontinue'] = $continue['gplcontinue'];
            $vars['continue'] = $continue['continue'];
        }

        $raw = self::query_api($vars);
        $response = @json_decode($raw);
        if (!is_object($response)) {
            return null;
        }
        if (!isset($response->query)) {
            return ['links' => [], 'scanned' => 0, 'continue' => null];
        }
        if (!is_object($response->query)) {
            return null;
        }

        $links = [];
        $scanned = 0;
        if (isset($response->query->pages) && is_object($response->query->pages)) {
            foreach ((array) $response->query->pages as $page) {
                ++$scanned;
                if (
                    !is_object($page) ||
                    isset($page->missing) ||
                    !isset($page->ns, $page->title) ||
                    !is_int($page->ns) ||
                    !is_string($page->title) ||
                    $page->title === ''
                ) {
                    continue;
                }
                $links[] = ['ns' => $page->ns, 'title' => $page->title];
            }
        }

        $next = $response->continue->gplcontinue ?? null;
        $generic_continue = $response->continue->continue ?? null;
        $continuation = null;
        if (is_string($next) && $next !== '') {
            $continuation = [
                'gplcontinue' => $next,
                'continue' => is_string($generic_continue) ? $generic_continue : 'gplcontinue||',
            ];
        }
        return ['links' => $links, 'scanned' => $scanned, 'continue' => $continuation];
    }

    /**
     * Decode a MediaWiki response that is expected to be a JSON object.
     * Non-object JSON is rejected rather than being coerced with an object cast.
     */
    public static function decode_object_response(string $json): stdClass {
        $decoded = json_decode($json);
        return $decoded instanceof stdClass ? $decoded : new stdClass();
    }

    /** @return array{0: string, 1: string}|null */
    public static function mediawiki_error_fields(mixed $error): ?array {
        if (!is_object($error)) {
            return null;
        }
        $code = $error->code ?? '';
        $info = $error->info ?? '';
        if (!is_scalar($code) || !is_scalar($info)) {
            return null;
        }
        return [(string) $code, (string) $info];
    }

    public static function first_page_from_response(mixed $response): ?stdClass {
        if (
            !is_object($response) ||
            !isset($response->query) ||
            !is_object($response->query) ||
            !isset($response->query->pages) ||
            !is_object($response->query->pages)
        ) {
            return null;
        }
        $pages = array_values((array) $response->query->pages);
        if (count($pages) !== 1 || !is_object($pages[0])) {
            return null;
        }
        return (object) (array) $pages[0];
    }

    public static function redirect_target_from_response(mixed $response): ?string {
        if (
            !is_object($response) ||
            !isset($response->query) ||
            !is_object($response->query) ||
            !isset($response->query->redirects) ||
            !is_array($response->query->redirects) ||
            !isset($response->query->redirects[0]) ||
            !is_object($response->query->redirects[0]) ||
            !isset($response->query->redirects[0]->to) ||
            !is_string($response->query->redirects[0]->to) ||
            $response->query->redirects[0]->to === ''
        ) {
            return null;
        }
        return $response->query->redirects[0]->to;
    }

    /** @return array<string> */
    public static function category_members(string $cat): array {
        $cat = self::bare_category_name($cat);
        if ($cat === '') {
            return [];
        }
        $seen_cursors = [];
        $list = [];
        $vars = [
            "cmtitle" => "Category:{$cat}", // Do not urlencode.
            "action" => "query",
            "cmlimit" => "500",
            "list" => "categorymembers",
        ];

        do {
            $res = self::query_api($vars);
            $res = @json_decode($res);
            $titles = self::category_member_titles_from_response($res);
            if ($titles === null) {
                report_warning('Error reading API for category ' . echoable($cat) . "\n\n");   // @codeCoverageIgnore
                return [];                                                                     // @codeCoverageIgnore
            }
            array_push($list, ...$titles);
            $continue = $res->continue->cmcontinue ?? null;
            $generic_continue = $res->continue->continue ?? null;
            if (!is_string($continue) || $continue === '') {
                break;
            }
            $generic_continue = is_string($generic_continue) ? $generic_continue : '';
            if (!self::remember_continuation($seen_cursors, $continue, $generic_continue)) {
                report_warning('Repeated category continuation token or batch limit reached. Cancelling discovery.');
                return [];
            }
            $vars['cmcontinue'] = $continue;
            if ($generic_continue !== '') {
                $vars['continue'] = $generic_continue;
            } else {
                unset($vars['continue']);
            }
        } while (true);
        return $list;
    }

    /**
     * Enumerate category members without materializing work past $max_titles.
     * The callback fires before further discovery once either the fifth
     * runnable title is found or a bounded raw-member probe is exhausted.
     * The latter prevents a category with very few runnable pages but huge
     * filtered membership from consuming unbounded discovery work ungated.
     *
     * @param string $cat
     * @param int $max_titles
     * @param (callable(): void)|null $on_bulk_discovered
     * @param (callable(): void)|null $on_large_discovered
     * @return array<string>
     */
    public static function category_members_bounded(
        string $cat,
        int $max_titles,
        ?callable $on_bulk_discovered = null,
        ?callable $on_large_discovered = null
    ): array {
        if ($max_titles < 1) {
            return [];
        }
        $cat = self::bare_category_name($cat);
        if ($cat === '') {
            return [];
        }

        $seen_cursors = [];
        $list = [];
        $seen = [];
        $bulk_signaled = false;
        $large_signaled = false;
        $raw_members_scanned = 0;
        $probe_batches = 0;
        $vars = [
            'cmtitle' => 'Category:' . $cat,
            'action' => 'query',
            'cmlimit' => (string) (BIG_RUN_PAGE_THRESHOLD + 1),
            'list' => 'categorymembers',
        ];
        $generic_continue = null;

        do {
            $request_vars = $vars;
            if (is_string($generic_continue) && $generic_continue !== '') {
                $request_vars['continue'] = $generic_continue;
            }
            $res = self::query_api($request_vars);
            ++$probe_batches;
            $decoded = @json_decode($res);
            $raw_members = (is_object($decoded) && isset($decoded->query->categorymembers) && is_array($decoded->query->categorymembers))
                ? count($decoded->query->categorymembers)
                : 0;
            $raw_members_scanned += $raw_members;
            $titles = self::category_member_titles_from_response($decoded);
            if ($titles === null) {
                report_warning('Error reading API for category ' . echoable($cat) . "\n\n");
                return [];
            }

            foreach ($titles as $title) {
                if (isset($seen[$title])) {
                    continue;
                }
                $seen[$title] = true;
                $list[] = $title;
                $runnable_count = count($list);

                if (!$bulk_signaled && $runnable_count > BIG_RUN_PAGE_THRESHOLD) {
                    $bulk_signaled = true;
                    if ($on_bulk_discovered !== null) {
                        $on_bulk_discovered();
                    }
                }
                if (!$large_signaled && $runnable_count >= BIG_RUN_LARGE_THRESHOLD) {
                    $large_signaled = true;
                    if ($on_large_discovered !== null) {
                        $on_large_discovered();
                    }
                }
                if ($runnable_count >= $max_titles) {
                    return $list;
                }
            }

            $continue = $decoded->continue->cmcontinue ?? null;
            $generic_continue = $decoded->continue->continue ?? null;
            if (!is_string($continue) || $continue === '') {
                break;
            }
            $generic_continue = is_string($generic_continue) ? $generic_continue : '';
            if (!self::remember_continuation($seen_cursors, $continue, $generic_continue)) {
                report_warning('Repeated category continuation token or batch limit reached. Cancelling discovery.');
                return [];
            }
            $vars['cmcontinue'] = $continue;
            if (
                !$bulk_signaled &&
                big_run_discovery_probe_requires_lease(
                    $raw_members_scanned,
                    $probe_batches,
                    true
                )
            ) {
                $bulk_signaled = true;
                if ($on_bulk_discovered !== null) {
                    $on_bulk_discovered();
                }
            }
            if ($bulk_signaled) {
                $remaining = max(1, $max_titles - count($list));
                $vars['cmlimit'] = (string) min(500, $remaining);
            }
        } while (true);

        return $list;
    }

    public static function get_last_revision(string $page): string {
        $res = self::query_api([
            "action" => "query",
            "prop" => "revisions",
            "titles" => $page,
        ]);
        $res = @json_decode($res);
        $page_object = self::first_page_from_response($res);
        if ($page_object === null) {
            report_minor_error("Failed to get article's last revision for " . echoable($page));      // @codeCoverageIgnore
            return '';                                                                     // @codeCoverageIgnore
        }
        if (!isset($page_object->revisions) || !is_array($page_object->revisions) ||
            !isset($page_object->revisions[0]) || !is_object($page_object->revisions[0]) ||
            !isset($page_object->revisions[0]->revid) || !is_scalar($page_object->revisions[0]->revid)) {
            return '';
        }
        return (string) $page_object->revisions[0]->revid;
    }

    /**
     * Fetch recent contributions for a user within the last $hours hours.
     * Uses list=usercontribs with ucdir=older and ucstart/ucend window.
     * Handles continuation via uccontinue.
     *
     * @return array<object>|null Complete result, or null if the fetch failed.
     */
    public static function fetch_user_contribs(string $user, int $hours = 24): ?array {
        if (mb_trim($user) === '' || $hours < 1) {
            return null;
        }
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $start = $now->format('Y-m-d\TH:i:s\Z');
        $end = $now->sub(new DateInterval('PT' . (string) $hours . 'H'))->format('Y-m-d\TH:i:s\Z');
        $uccontinue = '';
        $generic_continue = null;
        $seen = [];
        $all = [];
        // EN wiki single statistics page: use apihighlimits (uclimit=max → 5000 for bot) via authenticated request
        $use_max = (defined('WIKI_BASE') && WIKI_BASE === 'en');
        $auth_instance = null;
        if ($use_max) {
            $auth_instance = self::$last_WikipediaBot;
            if ($auth_instance === null) {
                $auth_instance = new self();
            }
        }
        // Guard against infinite loops: at most 20 batches (20*5000=100k with max, far above reality)
        for ($batch = 0; $batch < 20; $batch++) {
            $vars = [
                'action' => 'query',
                'list' => 'usercontribs',
                'ucuser' => $user,
                'uclimit' => $use_max ? 'max' : '500',
                'ucprop' => 'comment|timestamp|title',
                'ucdir' => 'older',
                'ucstart' => $start,
                'ucend' => $end,
            ];
            if ($uccontinue !== '') {
                $vars['uccontinue'] = $uccontinue;
            }
            if ($generic_continue !== null) {
                $vars['continue'] = $generic_continue;
            }
            if ($use_max) {
                $res = $auth_instance->query_api_authenticated($vars);
                // Fallback to anon 500 if authenticated max not granted (e.g. in CI without tokens)
                if ($res === '') {
                    $vars['uclimit'] = '500';
                    $res = self::query_api($vars);
                }
            } else {
                $res = self::query_api($vars);
            }
            if ($res === '') {
                report_warning('Failed to fetch complete contribs for ' . echoable($user));
                return null;
            }
            $decoded = self::decode_object_response($res);
            $parsed = statistics_parse_contribs_response($decoded);
            if ($parsed === null) {
                report_warning('Malformed contribs response');
                return null;
            }
            array_push($all, ...$parsed['edits']);
            $next = $parsed['continue'];
            if ($next === null) {
                return $all;
            }
            if (isset($seen[$next])) {
                report_warning('Repeated contribs continuation token.');
                return null;
            }
            $seen[$next] = true;
            $uccontinue = $next;
            $token = $decoded->continue->continue ?? null;
            $generic_continue = is_string($token) ? $token : null;
            // Be nice to the API – small delay between batches.
            usleep(200000);
        }
        report_warning('Contribs pagination reached its batch limit.');
        return null;
    }

    /** @return int -1 if page does not exist; 0 if exists and not redirect; 1 if is redirect */
    public static function is_redirect(string $page): int {
        $res = self::query_api([
            "action" => "query",
            "prop" => "info",
            "titles" => $page,
        ]);
        $res = @json_decode($res);
        if (!isset($res->query->pages)) {
            sleep(5);
            $res = self::query_api([
                "action" => "query",
                "prop" => "info",
                "titles" => $page,
            ]);
            $res = @json_decode($res);
        }
        $page_object = self::first_page_from_response($res);
        if ($page_object === null) {
            report_warning("Failed to get redirect status");
            return -2;
        }
        return isset($page_object->missing) ? -1 : (isset($page_object->redirect) ? 1 : 0);
    }

    public static function redirect_target(string $page): ?string {
        $res = self::query_api([
            "action" => "query",
            "redirects" => "1",
            "titles" => $page,
        ]);
        $res = @json_decode($res);
        $target = self::redirect_target_from_response($res);
        if ($target === null) {
            report_warning("Failed to get redirect target");     // @codeCoverageIgnore
            return null;                                         // @codeCoverageIgnore
        }
        return $target;
    }

    /**
     * Bounded read retries shared by anonymous and signed queries.
     * Each dispatch must recreate its own request, including OAuth signing.
     * @param callable(): string $dispatch
     */
    private static function retry_query_api_read(callable $dispatch, string $retry_label): string {
        for ($attempt = 0; $attempt < 4; $attempt++) {
            if ($attempt > 0) {
                // Three waits between four attempts, not after exhaustion.
                $delay = min(20, (int) (5 * (2 ** ($attempt - 1))));
                sleep($delay);
            }
            $data = $dispatch();
            if ($data === '') {
                if ($attempt < 3) {
                    continue;
                }
                return '';
            }
            $decoded = @json_decode($data);
            if (self::fetch_response_is_retryable($decoded)) {
                bot_debug_log($retry_label . ($decoded->error->code ?? 'unknown'));
                continue;
            }
            if (self::ret_okay($decoded)) {
                return $data;
            }
            return '';
        }
        return '';
    }

    /** @param array<string> $params */
    private static function query_api(array $params): string {
        try {
            $normalized_params = wiki_nfc_request_parameters($params);
            if ($normalized_params === null) {
                report_warning('Unable to NFC-normalize Wikipedia query parameters.');
                return '';
            }
            $params = $normalized_params;
            $params['format'] = 'json';
            if (!isset($params['maxlag'])) {
                $params['maxlag'] = '5';
            }
            return self::retry_query_api_read(static function () use ($params): string {
                // @phpstan-ignore-next-line – API_ROOT is non-empty-string
                curl_setopt_array(self::$ch_logout, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => http_build_query($params),
                    CURLOPT_URL => API_ROOT,
                ]);
                $data = bot_curl_exec_withFalse(self::$ch_logout);
                if ($data === false) {
                    $errnoInt = curl_errno(self::$ch_logout);
                    $errorStr = curl_error(self::$ch_logout);
                    report_warning('Curl error #' . $errnoInt . ' on a Wikipedia API query: ' . $errorStr);
                    $data = '';
                }
                return (string) $data;
            }, 'Retrying query_api after retryable error: ');
        } catch (Throwable $E) {
            bot_debug_log('Wikipedia read API failure: ' . $E::class . ': ' . $E->getMessage());
            report_warning("Wikipedia read API request failed; continuing.\n");
            report_info("Response: " . echoable($E->getMessage()));
        }
        return '';
    }

    /**
     * Authenticated variant of query_api for EN wiki high-limit reads.
     * Uses OAuth signing via ch_write to get apihighlimits (uclimit=max → 5000).
     * Retries on maxlag/ratelimited like query_api but with signed requests.
     * @param array<string> $params
     */
    private function query_api_authenticated(array $params): string {
        try {
            $normalized_params = wiki_nfc_request_parameters($params);
            if ($normalized_params === null) {
                report_warning('Unable to NFC-normalize Wikipedia query parameters.');
                return '';
            }
            $params = $normalized_params;
            $params['format'] = 'json';
            if (!isset($params['maxlag'])) {
                $params['maxlag'] = '5';
            }
            return self::retry_query_api_read(function () use ($params): string {
                $token = $this->bot_token;
                $consumer = $this->bot_consumer;
                if (defined('EDIT_AS_USER')) {
                    $token = $this->user_token;
                    $consumer = $this->user_consumer;
                }
                $request = Request::fromConsumerAndToken($consumer, $token, 'POST', API_ROOT, $params);
                $request->signRequest(new HmacSha1(), $consumer, $token);
                $header = $request->toHeader();
                // @phpstan-ignore-next-line – API_ROOT is non-empty-string
                curl_setopt_array(self::$ch_write, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => http_build_query($params),
                    CURLOPT_HTTPHEADER => [$header],
                    CURLOPT_URL => API_ROOT,
                ]);
                $data = bot_curl_exec_withFalse(self::$ch_write);
                if ($data === false) {
                    $errnoInt = curl_errno(self::$ch_write);
                    $errorStr = curl_error(self::$ch_write);
                    report_warning('Curl error #' . $errnoInt . ' on authenticated query: ' . $errorStr);
                    $data = '';
                }
                return (string) $data;
            }, 'Retrying authenticated query after retryable error: ');
        } catch (Throwable $E) {
            bot_debug_log('Authenticated query failure: ' . $E::class . ': ' . $E->getMessage());
            report_warning("Authenticated query failed; continuing.\n");
            report_info("Response: " . echoable($E->getMessage()));
        }
        return '';
    }

    /**
     * Write the statistics page, allowing creation if it does not exist.
     * Unlike write_page(), this permits creation and is tolerant of missing pages.
     */
    public function write_statistics_page(string $title, string $text, string $summary, bool $create_only = false): bool {
        $title_nfc = wiki_output_nfc($title);
        $summary_nfc = wiki_output_nfc($summary);
        if ($title_nfc === null || $summary_nfc === null) {
            report_warning('Unable to NFC-normalize statistics edit title or summary.');
            return false;
        }
        $title = $title_nfc;
        $summary = $summary_nfc;
        $edit_payload = self::edit_safety_parameters($text, defined('EDIT_AS_USER'));
        if ($edit_payload === null) {
            report_warning('Unable to NFC-normalize statistics edit text.');
            return false;
        }
        // Reuse the authenticated write path but without requiring lastrevid/start timestamp
        $response = $this->fetch([
            'action' => 'query',
            'prop' => 'info|revisions',
            'rvprop' => 'timestamp',
            'meta' => 'tokens',
            'titles' => $title,
        ]);
        $myPage = self::response2page($response);
        if ($create_only && $myPage !== null) {
            report_warning('Statistics page already exists.');
            return false;
        }
        if ($myPage === null) {
            $missingPage = self::first_page_from_response($response);
            if ($missingPage === null || !isset($missingPage->missing)) {
                report_warning('Unable to validate statistics page state.');
                return false;
            }
            // A missing page has no revision metadata, but the signed query still returns a CSRF token.
            if (
                empty($response->query->tokens->csrftoken) ||
                !is_string($response->query->tokens->csrftoken)
            ) {
                report_warning('unable to get bot tokens for statistics page');
                return false;
            }
            $auth_token = $response->query->tokens->csrftoken;
            $baseTimeStamp = '';
            $startTimestamp = '';
        } else {
            if (empty($response->query->tokens->csrftoken) || !is_string($response->query->tokens->csrftoken)) {
                report_warning('unable to get bot tokens');
                return false;
            }
            $auth_token = $response->query->tokens->csrftoken;
            $baseTimeStamp = isset($myPage->revisions[0]->timestamp) && is_string($myPage->revisions[0]->timestamp) ? $myPage->revisions[0]->timestamp : '';
            $startTimestamp = '';
            // read_details gives curtimestamp as starttimestamp when available; reuse if present
            $details = self::read_details($title);
            $cur = $details->curtimestamp ?? '';
            if (is_string($cur) && $cur !== '') {
                $startTimestamp = $cur;
            }
        }
        if (defined('EDIT_AS_USER')) {
            $auth_token = $this->user_csrf_token();
            if ($auth_token === null) {
                report_warning('Unable to obtain a user edit token. Skipping this write.');
                return false;
            }
        }
        $vars = [
            'action' => 'edit',
            'title' => $title,
            ...$edit_payload,
            'summary' => $summary,
            'notminor' => '1',
            'bot' => '1',
            'watchlist' => 'nochange',
            'token' => $auth_token,
        ];
        if ($myPage === null) {
            $vars['createonly'] = '1';
        } elseif ($baseTimeStamp !== '') {
            $vars['basetimestamp'] = $baseTimeStamp;
        }
        if ($startTimestamp !== '') {
            $vars['starttimestamp'] = $startTimestamp;
        }
        $result = $this->fetch($vars);
        if (!self::resultsGood($result)) {
            return false;
        }
        return true;
    }

    public static function read_details(string $title): object {
        $details = self::query_api([
            'action' => 'query',
            'prop' => 'info',
            'titles' => $title,
            'curtimestamp' => 'true',
            'inprop' => 'protection',
        ]);
        return self::decode_object_response($details);
    }

    public static function title_is_in_user_namespace(string $title): bool {
        if (!mb_check_encoding($title, 'UTF-8') || str_contains($title, '|')) {
            return false;
        }
        $response = self::read_details($title);
        $pages = $response->query->pages ?? null;
        if (!is_object($pages)) {
            return false;
        }
        $pages = get_object_vars($pages);
        if (count($pages) !== 1) {
            return false;
        }
        $page = reset($pages);
        return is_object($page) && ($page->ns ?? null) === 2 && !isset($page->invalid);
    }

    public static function bare_category_name(string $category): string {
        $parts = explode(':', $category, 2);
        if (!isset($parts[1])) {
            return $category;
        }
        $prefix = mb_strtolower(normalize_unicode_nfc(mb_trim(str_replace('_', ' ', $parts[0]))));
        if ($prefix === 'category') {
            return mb_trim($parts[1]);
        }
        foreach (self::category_namespace_names() as $name) {
            if ($prefix === $name) {
                return mb_trim($parts[1]);
            }
        }
        return $category;
    }

    /** @return list<string> */
    private static function category_namespace_names(): array {
        static $names = null;
        if ($names !== null) {
            return $names;
        }
        $response = self::decode_object_response(self::query_api([
            'action' => 'query',
            'meta' => 'siteinfo',
            'siprop' => 'namespaces|namespacealiases',
        ]));
        $local = $response->query->namespaces->{'14'}->{'*'} ?? null;
        $aliases = $response->query->namespacealiases ?? null;
        if (!is_string($local)) {
            return [];
        }
        $names = [$local];
        if (is_array($aliases)) {
            foreach ($aliases as $alias) {
                if (is_object($alias) && ($alias->id ?? null) === 14 && is_string($alias->{'*'} ?? null)) {
                    $names[] = $alias->{'*'};
                }
            }
        }
        $names = array_map(static fn (string $name): string => mb_strtolower(normalize_unicode_nfc(str_replace('_', ' ', $name))), $names);
        return $names;
    }

    public static function get_links(string $title): string {
        return self::query_api(['action' => 'parse', 'prop' => 'links', 'page' => $title]);
    }

    public static function get_a_page(string $title, ?int $revision = null): string {
        $title_nfc = wiki_output_nfc($title);
        if ($title_nfc === null) {
            report_warning('Unable to NFC-normalize Wikipedia raw page title.');
            return '';
        }
        $params = ['title' => $title_nfc, 'action' => 'raw'];
        if ($revision !== null) {
            $params['oldid'] = (string) $revision;
        }
        /**
         * The URL is rooted at WIKI_ROOT and the parameters are query-encoded.
         * @psalm-taint-escape ssrf
         * @psalm-taint-escape file
         */
        $url = WIKI_ROOT . '?' . http_build_query($params);
        curl_setopt_array(self::$ch_logout, [
            CURLOPT_HTTPGET => true,
            CURLOPT_URL => $url,
        ]);
        $text = bot_curl_exec_withFalse(self::$ch_logout);
        if ($text === false) {
            // @codeCoverageIgnoreStart
            $errnoInt = curl_errno(self::$ch_logout);
            $errorStr = curl_error(self::$ch_logout);
            report_warning('Curl error #' . $errnoInt . ' on getting Wikipedia page ' . echoable($title) . ': ' . $errorStr);
        }   // @codeCoverageIgnoreEnd
        return (string) $text;
    }

    public static function valid_user_from_response(string $response): ?bool {
        $decoded = @json_decode($response);
        if (
            !is_object($decoded) ||
            !isset($decoded->query) ||
            !is_object($decoded->query) ||
            !isset($decoded->query->users) ||
            !is_array($decoded->query->users) ||
            count($decoded->query->users) !== 1 ||
            !isset($decoded->query->users[0]) ||
            !is_object($decoded->query->users[0])
        ) {
            return null;
        }

        $user = $decoded->query->users[0];
        if (property_exists($user, 'invalid') || property_exists($user, 'missing')) {
            return false;
        }
        if (!isset($user->userid) || !is_int($user->userid) || $user->userid <= 0) {
            return null;
        }
        if (property_exists($user, 'blockid') && !property_exists($user, 'blockpartial')) {
            return false;
        }
        return true;
    }

    public static function is_valid_user(string $user): bool {
        if (!$user) {
            return false;
        }
        $query = [
            "action" => "query",
            "usprop" => "blockinfo",
            "list" => "users",
            "ususers" => $user,
        ];
        $response = self::query_api($query);
        $valid = self::valid_user_from_response($response);
        if ($valid === null) { // try again if weird
            sleep(5);
            $response = self::query_api($query);
            $valid = self::valid_user_from_response($response);
        }
        if ($valid === null) { // try again if weird
            sleep(10);
            $response = self::query_api($query);
            $valid = self::valid_user_from_response($response);
        }
        return $valid ?? false;
    }

    public static function non_standard_mode(): bool {
        return isset(self::$last_WikipediaBot) && self::$last_WikipediaBot->get_the_user() === 'AManWithNoPlan';
    }

    private function get_the_user_internal(): string {
        return $this->the_user;
    }

    public static function get_last_user(): string {
        if (isset(self::$last_WikipediaBot)) {
            return self::$last_WikipediaBot->get_the_user_internal();
        }
        return '';  // @codeCoverageIgnore
    }

    public static function is_automated_tools_request(?string $request_uri): bool {
        return $request_uri !== null && mb_strpos($request_uri, 'automated_tools') !== false;
    }

    /** @param array{action: string, fields: array<string, string>}|null $pending_form */
    private function authenticate_user(?array $pending_form): void {
        $session_name = session_name();
        $session_id = session_id();
        if ($session_name !== false && $session_id !== false) {
            $cookie_params = session_get_cookie_params();
            $session_options = public_session_start_options();
            @setcookie($session_name, $session_id, [
                'expires' => time() + (7 * 24 * 3600),
                'path' => $cookie_params['path'],
                'domain' => $cookie_params['domain'],
                'secure' => (bool) $session_options['cookie_secure'],
                'httponly' => true,
                'samesite' => 'Lax',
            ]); // 7 days
        }
        if (isset($_SESSION['citation_bot_user_id']) &&
            isset($_SESSION['access_key']) &&
            isset($_SESSION['access_secret']) &&
            is_string($_SESSION['citation_bot_user_id']) &&
            self::is_valid_user($_SESSION['citation_bot_user_id'])) {
            $this->the_user = $_SESSION['citation_bot_user_id'];
            $this->user_token = new Token($_SESSION['access_key'], $_SESSION['access_secret']);
            return;
        }
        $request_uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : null;
        if (self::is_automated_tools_request($request_uri)) {
            report_warning('You need to run the bot on a page normally first to get permission tokens');
            bot_html_footer();
            exit(0);
        }
        @session_start(public_session_start_options()); // Need write access
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        unset($_SESSION['request_key'], $_SESSION['request_secret'], $_SESSION['citation_bot_user_id']); // These would be old and unusable if we are here
        if (isset($_SESSION['access_key']) && isset($_SESSION['access_secret'])) {
            try {
                $this->user_token = new Token($_SESSION['access_key'], $_SESSION['access_secret']);
                // Validate the credentials.
                $ident = $this->user_client->identify($this->user_token);
                $user = (string) $ident->username;
                if (!self::is_valid_user($user)) {
                    report_error('User is either invalid or blocked according to ' . API_ROOT . '?action=query&usprop=blockinfo&format=json&list=users&ususers=' . urlencode(str_replace(" ", "_", $user)) . '  If this is the wrong wiki (default en), then try again, and it should work.');
                }
                $this->the_user = $user;
                $_SESSION['citation_bot_user_id'] = $this->the_user;
                session_regenerate_id(true);
                session_write_close(); // Done with the session
                return;
            } catch (Throwable) {
                /** fall through */
            }
        }
        if (empty($_SERVER['REQUEST_URI'])) {
            unset($_SESSION['access_key'], $_SESSION['access_secret'], $_SESSION['citation_bot_user_id'], $_SESSION['request_key'], $_SESSION['request_secret']); // Blow everything away
            report_error('Invalid access attempt to internal API');
        } else {
            unset($_SESSION['access_key'], $_SESSION['access_secret']);
            $return = $_SERVER['REQUEST_URI'];
            unset($_SERVER['REQUEST_URI']);
            if (!is_string($return) || !is_valid_local_return_path($return)) {
                report_error('Invalid URL passes to internal API');
            }
            if ($pending_form !== null) {
                $return = save_oauth_form($_SESSION, $pending_form['action'], $pending_form['fields']);
            }
            session_write_close();

            // The builder uses a fixed endpoint and encodes the request URI
            // as a single query value.
            /** @psalm-taint-escape url_path */
            $authentication_url = oauth_authentication_url($return);
            header("Location: " . $authentication_url);
        }
        exit(0);
    }

    public static function fetch_response_is_retryable(mixed $response): bool {
        if (!is_object($response)) {
            return true;
        }
        if (!isset($response->error)) {
            return false;
        }
        $error_fields = self::mediawiki_error_fields($response->error);
        if ($error_fields === null) {
            return true;
        }
        [$error_code, $response_info] = $error_fields;

        if (in_array($error_code, ['maxlag', 'ratelimited', 'readonly'], true)) {
            return true;
        }
        if (mb_strpos($response_info, 'The database has been automatically locked') !== false) {
            return true;
        }
        if (mb_strpos($response_info, 'Nonce already used') !== false) {
            return true;
        }

        return false;
    }
}
