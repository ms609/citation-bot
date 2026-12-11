<?php

/*
 * setup.php sets up the environment
 * Most of the page expansion depends on everything else
 */

declare(strict_types=1);

error_reporting(E_ALL);

date_default_timezone_set('UTC');

if (!mb_internal_encoding('UTF-8')) { /** @phpstan-ignore-line */ /** We are very paranoid */
    echo 'Unable to set encoding';
    exit(0);
}

// With register_argc_argv enabled, a web SAPI populates these
if (PHP_SAPI !== 'cli') {
    unset($GLOBALS['argv'], $GLOBALS['argc'], $_SERVER['argv'], $_SERVER['argc']);
}

/*
 * gitpull.php holds an exclusive advisory lock while the working tree is being
 * replaced. Probe it with a non-blocking shared lock instead of treating the
 * lock pathname's existence as state: the file is intentionally permanent, so
 * a killed deploy process cannot leave the site disabled by a stale sentinel.
 *
 * This check is deliberately self-contained and before mutable application
 * includes. Keep the shared handle alive for the request, including any
 * lazy loads, so deployment cannot replace its files midway.
 */
$git_pull_lock = dirname(__DIR__, 2) . '/git_pull.lock';
$git_pull_in_progress = true;
$git_pull_lock_handle = false;

clearstatcache(true, $git_pull_lock);
if (!is_link($git_pull_lock) && !is_dir($git_pull_lock)) {
    $git_pull_lock_handle = @fopen($git_pull_lock, 'c+');
    if ($git_pull_lock_handle !== false) {
        clearstatcache(true, $git_pull_lock);
        $held_stat = @fstat($git_pull_lock_handle);
        $path_stat = @lstat($git_pull_lock);
        $safe_lock =
            is_array($held_stat) &&
            is_array($path_stat) &&
            (($held_stat['mode'] & 0170000) === 0100000) &&
            (($path_stat['mode'] & 0170000) === 0100000) &&
            $held_stat['dev'] === $path_stat['dev'] &&
            $held_stat['ino'] === $path_stat['ino'];

        if ($safe_lock && function_exists('posix_geteuid')) {
            $owner = @fileowner($git_pull_lock);
            $safe_lock = is_int($owner) && $owner === posix_geteuid();
        }

        if ($safe_lock) {
            @chmod($git_pull_lock, 0600);
            if (@flock($git_pull_lock_handle, LOCK_SH | LOCK_NB)) {
                $git_pull_in_progress = false;
                $GLOBALS['citation_bot_deployment_read_lock'] = $git_pull_lock_handle;
            }
        }
        if ($git_pull_in_progress) {
            @fclose($git_pull_lock_handle);
        }
    }
}

if ($git_pull_in_progress) {
    http_response_code(503);
    @header('Retry-After: 5');
    echo '<!DOCTYPE html><html lang="en" dir="ltr"><head><meta name="viewport" content="width=device-width, initial-scale=1.0" /><meta http-equiv="Content-Type" content="text/html; charset=utf-8" /><link rel="stylesheet" type="text/css" href="assets/results.css" /><title>Citation Bot: error</title></head><body><main><h1>Git pull in progress - please retry in a moment</h1></main></body></html>';
    exit(0);
}
unset($git_pull_lock, $git_pull_in_progress, $git_pull_lock_handle, $held_stat, $path_stat, $safe_lock, $owner);

// Load the shared helper only after the self-contained deployment read gate.
require_once __DIR__ . '/RegularFileIdentity.php';

/**
 * Keep runtime logs in the Citation Bot repository root, one level above the
 * src/ web tree.
 */
function bot_debug_log_path(): string {
    return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'DebugLog.txt';
}

/** @return resource|false */
function bot_debug_log_open_handle() {
    $path = bot_debug_log_path();
    $directory = dirname($path);

    clearstatcache(true, $directory);
    $directory_stat = @lstat($directory);
    if (
        is_link($directory) ||
        !is_dir($directory) ||
        !is_writable($directory) ||
        !is_array($directory_stat) ||
        (($directory_stat['mode'] & 0170000) !== 0040000)
    ) {
        return false;
    }

    $resolved_directory = @realpath($directory);
    $source_root = @realpath(dirname(__DIR__));
    if (
        !is_string($resolved_directory) ||
        !is_string($source_root) ||
        $resolved_directory === $source_root ||
        str_starts_with($resolved_directory, $source_root . DIRECTORY_SEPARATOR)
    ) {
        return false;
    }

    if (function_exists('posix_geteuid')) {
        $directory_owner = @fileowner($directory);
        if (!is_int($directory_owner) || $directory_owner !== posix_geteuid()) {
            return false;
        }
    }

    clearstatcache(true, $path);
    if (is_link($path)) {
        return false;
    }
    $handle = @fopen($path, 'c+');
    if ($handle === false) {
        return false;
    }

    clearstatcache(true, $path);
    $held_stat = @fstat($handle);
    $path_stat = @lstat($path);
    if (!citation_bot_regular_file_identity_matches($held_stat, $path_stat)) {
        @fclose($handle);
        return false;
    }

    if (function_exists('posix_geteuid')) {
        $file_owner = @fileowner($path);
        if (!is_int($file_owner) || $file_owner !== posix_geteuid()) {
            @fclose($handle);
            return false;
        }
    }
    @chmod($path, 0600);
    return $handle;
}

/** @param resource $handle */
function bot_debug_log_try_lock($handle): bool {
    // Logging is best effort: never queue indefinitely behind another writer.
    $deadline = hrtime(true) + 100000000; // 100 ms
    do {
        $would_block = 0;
        if (@flock($handle, LOCK_EX | LOCK_NB, $would_block)) {
            return true;
        }
        if (!$would_block) {
            return false;
        }
        $remaining = (int) floor(($deadline - hrtime(true)) / 1000);
        if ($remaining <= 0) {
            return false;
        }
        usleep(min(10000, $remaining));
    } while (hrtime(true) < $deadline);
    return false;
}

function bot_debug_log(string $log_this): void {
    if (function_exists('echoable')) {
        // Avoid making a new huge string, so do not combine
        if (defined('WIKI_BASE')) {
            $base = WIKI_BASE;
        } else {
            $base = "  ";
        }
        @clearstatcache(); // Deal with multiple writers, but not so paranoid that we get a file lock
        // Keep each event on exactly one physical line so untrusted titles or
        // upstream error text cannot forge additional log entries.
        // The authenticated username is deliberately omitted: it is personal
        // data and is not needed to diagnose upstream or parsing failures.
        $page = str_replace(["\r", "\n"], ['\\r', '\\n'], echoable(Page::get_last_title()));
        $message = str_replace(["\r", "\n"], ['\\r', '\\n'], echoable($log_this));
        $line = $base . ' :: ' . $page . " :: " . $message . "\n";

        $handle = bot_debug_log_open_handle();
        if ($handle === false) {
            return;
        }
        try {
            if (!bot_debug_log_try_lock($handle)) {
                return;
            }
            if (@fseek($handle, 0, SEEK_END) === 0) {
                @fwrite($handle, $line);
                @fflush($handle);
            }
            @flock($handle, LOCK_UN);
        } finally {
            @fclose($handle);
        }
    }
}

function setup_is_gadget_request(): bool {
    return mb_strpos(
        is_string($_SERVER['PHP_SELF'] ?? null) ? $_SERVER['PHP_SELF'] : '',
        '/gadgetapi.php'
    ) !== false;
}

function reject_setup_request(string $message): never {
    if (setup_is_gadget_request() && class_exists('GadgetApiRequestException')) {
        throw new GadgetApiRequestException('invalid_request', 400);
    }
    echo '<!DOCTYPE html><html lang="en" dir="ltr"><head><meta name="viewport" content="width=device-width, initial-scale=1.0" /><meta http-equiv="Content-Type" content="text/html; charset=utf-8" /><link rel="stylesheet" type="text/css" href="assets/results.css" /><title>Citation Bot: error</title></head><body><main><h1>',
        htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'),
        '</h1></main></body></html>';
    exit(1);
}

/**
 * Read an explicit HTTP request parameter without consulting cookies.
 *
 * POST intentionally takes precedence over GET, matching Citation Bot's normal
 * form-submission behavior while avoiding PHP's configurable $_REQUEST merge.
 */
function setup_request_value(string $name): mixed {
    if (isset($_POST[$name])) {
        return $_POST[$name];
    }
    if (isset($_GET[$name])) {
        return $_GET[$name];
    }
    return null;
}

function setup_request_has(string $name): bool {
    return isset($_POST[$name]) || isset($_GET[$name]);
}

if (file_exists(dirname(__DIR__, 2) . '/env.php')) {
    // Set the environment variables with putenv(). Remember to set permissions (not readable!)
    ob_start();
    /** @psalm-suppress MissingFile */
    include_once dirname(__DIR__, 2) . '/env.php';
    $env_output = mb_trim((string) ob_get_contents());
    if ($env_output) {
        bot_debug_log("got this:\n" . $env_output);  // Something unexpected, so log it
    }
    unset($env_output);
    ob_end_clean();
}

require_once __DIR__ . '/PublicConfig.php';
enforce_public_request_configuration(is_string($_SERVER['HTTP_HOST'] ?? null) ? $_SERVER['HTTP_HOST'] : null);

// Bot account has flags set to avoid captchas.  Having an account is not enough. https://en.wikipedia.org/wiki/Special:CentralAuth/Citation_bot
require_once __DIR__ . '/constants/translations.php';
$requested_wiki_base = setup_request_value('wiki_base');
if ($requested_wiki_base !== null) {
    if (!is_string($requested_wiki_base)) {
        reject_setup_request('Unsupported wiki requested - aborting');
    }
    $wiki_base = mb_trim($requested_wiki_base);
    if (!in_array($wiki_base, SUPPORTED_WIKIS, true)) {
        reject_setup_request('Unsupported wiki requested - aborting');
    }
} else {
    $wiki_base = 'en';
}
if ($wiki_base === 'mdwiki') {
    define('WIKI_ROOT', 'https://mdwiki.org/w/index.php');
    define('API_ROOT', 'https://mdwiki.org/w/api.php');
    /** The wiki language code. For example, en, simple, or mdwiki. Note that mdwiki is non-standard */
    define('WIKI_BASE', 'mdwiki');
    define('EDIT_AS_USER', true); // TODO: does this work?
} else {
    define('WIKI_ROOT', 'https://' . $wiki_base . '.wikipedia.org/w/index.php');
    define('API_ROOT', 'https://' . $wiki_base . '.wikipedia.org/w/api.php');
    define('WIKI_BASE', $wiki_base);
}
unset($wiki_base);
unset($requested_wiki_base);

require_once __DIR__ . '/constants.php';

ini_set("user_agent", BOT_USER_AGENT);
include_once dirname(__DIR__, 2) . '/vendor/autoload.php';

define('CI', (bool) getenv('CI') || defined('__PHPUNIT_PHAR__') || defined('PHPUNIT_COMPOSER_INSTALL') || (mb_strpos((string) @$_SERVER['argv'][0], 'phpunit') !== false));
define('GITHUB_EVENT_NAME', (string) getenv('GITHUB_EVENT_NAME'));
define('TRUST_DOI_GOOD', true); // TODO: this is a bit too trusting

$setup_request_page = setup_request_value('page');
$setup_request_page = is_string($setup_request_page) ? $setup_request_page : '';
if ($setup_request_page . (string) ($argv[1] ?? '') === "User:AManWithNoPlan/sandbox3" && !defined('EDIT_AS_USER')) { // Specific page to make sure this code path keeps working; mdwiki has already defined it
    define('EDIT_AS_USER', true);
}
unset($setup_request_page);

if (CI || isset($argv)) {
    define("HTML_OUTPUT", false);
} else {
    define("HTML_OUTPUT", true);
}

// This is needed because the Gadget API expects only JSON back, therefore ALL output from the citation bot is thrown away
if (setup_is_gadget_request()) {
    define("FLUSHING_OKAY", true);
} else {
    define("FLUSHING_OKAY", false);
}

if (setup_request_has('slow') || CI || (isset($argv) && in_array('--slow', $argv, true))) {
    define("SLOW_MODE", true);
} else {
    define("SLOW_MODE", false);
}

if (isset($argv) && in_array('--savetofiles', $argv, true)) {
    define("SAVETOFILES_MODE", true);
} else {
    define("SAVETOFILES_MODE", false);
}

ini_set("memory_limit", "3648M"); // Use Megabytes to match memory usage check code
ini_set("pcre.backtrack_limit", "1425000000");
ini_set("pcre.recursion_limit", "425000000");
$requested_pcre = setup_request_value('pcre');
if (($requested_pcre !== null && $requested_pcre !== '0') || setup_is_gadget_request()) { // Willing to take slight performance penalty on Gadget
    ini_set("pcre.jit", "0");
}
unset($requested_pcre);

if (isset($_POST['PHP_ADSABSAPIKEY'])) {
    if (!is_string($_POST['PHP_ADSABSAPIKEY'])) {
        unset($_POST['PHP_ADSABSAPIKEY']);
        reject_setup_request('Invalid request data');
    }
    $key = $_POST['PHP_ADSABSAPIKEY'];
    unset($_POST['PHP_ADSABSAPIKEY']); // Remove secret from environment
    $key = mb_trim($key);
    if (preg_match('~^[a-zA-Z0-9]{16,120}$~', $key)) {
        define('PHP_ADSABSAPIKEY', $key);
    } else {
        reject_setup_request('Invalid request data');
    }
} elseif (isset($_GET['PHP_ADSABSAPIKEY'])) {
    reject_setup_request('Invalid request data'); // we no longer allow GET of secrets
} else {
    define('PHP_ADSABSAPIKEY', (string) getenv('PHP_ADSABSAPIKEY'));
}

$env_limit_action = mb_trim((string) getenv("PHP_ADSABSAPILIMITACTION"));
if ($env_limit_action !== '') {
    define("PHP_ADSABSAPILIMITACTION", $env_limit_action);
}
unset($env_limit_action);

if ((string) getenv("PHP_S2APIKEY") !== "") {
    define("HEADER_S2", [
        CURLOPT_HTTPHEADER => ["x-api-key: " . (string) getenv("PHP_S2APIKEY")],
        // CURLOPT_HTTPHEADER values are reused on redirects. Do not allow an
        // unexpected cross-host redirect to receive the Semantic Scholar key.
        CURLOPT_FOLLOWLOCATION => false,
    ]);
} else {
    define("HEADER_S2", []);
}

// see https://www.ncbi.nlm.nih.gov/books/NBK25497/ for more information
// Without an API key, any site IP address posting more than 3 requests per second will receive an error message.
$nlm_tool = "WikipediaCitationBot";
$nlm_apikey = (string) getenv("NLM_APIKEY");
$nlm_email = (string) getenv("NLM_EMAIL");
if (!(mb_strpos($nlm_email, '@') > 0)) {
    $nlm_email = PUBMEDUSERNAME;
}
if (mb_strlen($nlm_apikey) < 8) {
    $nlm_apikey = "";
}
define("NLM_LOGIN", "tool=" . urlencode($nlm_tool) . "&email=" . urlencode($nlm_email) . (($nlm_apikey === "") ? "" : ("&api_key=" . urlencode($nlm_apikey))));
unset($nlm_email, $nlm_apikey, $nlm_tool);

function check_blocked(): void {
    global $argv;
    if (!WikipediaBot::is_valid_user('Citation_bot')) {
        $requested_page = setup_request_value('page');
        $the_page =
            (is_string($requested_page) ? $requested_page : '') .
            (string) @$argv[1];
        $ignore_block_requested = setup_request_has('ignore_block');
        if (mb_strpos($the_page, '|') === false) {
            $the_user = WikipediaBot::get_last_user();
            if ($the_user !== '' && mb_strpos($the_page, 'User:' . $the_user . '/') === 0) {
                if (!defined('EDIT_AS_USER')) {
                    define('EDIT_AS_USER', true);
                }
                $ignore_block_requested = false;
            }
        }
        if ($ignore_block_requested) {
            report_warning("Running bot anyway, but it will fail to write.");
        } elseif (defined('EDIT_AS_USER')) {
            echo '</pre><div style="text-align:center"><h1>Citation Bot is currently blocked because of a malfunction - so BE CAREFUL.</h1></div><pre>';
        } else {
            echo '</pre><div style="text-align:center"><h1>Citation Bot is currently blocked because of a malfunction.</h1><br/><h1>Alternatively, the bot has not been fully enabled on the selected wiki yet.</h1><h2><a href="https://en.wikipedia.org/wiki/User_talk:Citation_bot" title="Join the discussion" target="_blank" rel="noopener noreferrer" aria-label="Join the discussion (opens a new window)">Follow the discussion</a></h2></div></main><footer><a href="./" title="Use Citation Bot again"> Edit another page</a>?</footer></body></html>';
            exit(0);
        }
        unset($requested_page, $the_page, $ignore_block_requested);
    }
}

define("MAX_TRIES", 2);
require_once __DIR__ . '/bot_curl.php';
require_once __DIR__ . '/WikiThings.php';
require_once __DIR__ . '/user_messages.php';
require_once __DIR__ . '/NameTools.php';
require_once __DIR__ . '/WikipediaBot.php';
require_once __DIR__ . '/Parameter.php';
require_once __DIR__ . '/MathTools.php';
require_once __DIR__ . '/TextTools.php';
require_once __DIR__ . '/WebTools.php';
require_once __DIR__ . '/doiTools.php';
require_once __DIR__ . '/miscTools.php';
require_once __DIR__ . '/URLtools.php';
require_once __DIR__ . '/Template.php';
require_once __DIR__ . '/api/APIResponseGuard.php';
require_once __DIR__ . '/api/APIzotero.php';
require_once __DIR__ . '/api/APIpii.php';
require_once __DIR__ . '/api/APIdoi.php';
require_once __DIR__ . '/api/APIS2.php';
require_once __DIR__ . '/api/APIBibCode.php';
require_once __DIR__ . '/api/APIPubMed.php';
require_once __DIR__ . '/api/APIgoogle.php';
require_once __DIR__ . '/api/APIunpaywall.php';
require_once __DIR__ . '/api/APIjstor.php';
require_once __DIR__ . '/api/APIarXiv.php';
require_once __DIR__ . '/api/APIarchives.php';
require_once __DIR__ . '/Statistics.php';
require_once __DIR__ . '/Page.php';

if (isset($argv)) {
    define("MAX_PAGES", 1000000);
} else {
    define("MAX_PAGES", 200);
}

if (!CI) { // This is explicitly "tested" in test suite
    Zotero::create_ch_zotero();
    WikipediaBot::make_ch();
}
