<?php

declare(strict_types=1);

const VALID_PARAMS = ['jstor', 'doi', 'pmc', 's2cid', 'pmid', 'hdl', 'osti', 'isbn', 'lccn', 'ol', 'oclc'];
set_time_limit(120);

require_once __DIR__ . '/includes/RequestRateLimit.php';
require_once __DIR__ . '/includes/setup.php';
send_configured_cors_header(is_string($_SERVER['HTTP_ORIGIN'] ?? null) ? $_SERVER['HTTP_ORIGIN'] : null);

// usage: PUBLIC_BASE_URL/generate_template.php?doi=<DOI> and such

function die_in_template(string $err, int $http_status): never {
    http_response_code($http_status);
    echo '<!DOCTYPE html><html lang="en" dir="ltr"><head><meta name="viewport" content="width=device-width, initial-scale=1.0" /><meta http-equiv="Content-Type" content="text/html; charset=utf-8" /><link rel="stylesheet" type="text/css" href="assets/results.css" /><title>Make a Template</title></head><body><a href="#main-content" class="skip-link">Skip to main content</a><header><h1>Citation Bot – Generate Template</h1></header><main id="main-content"><h2>Generated citation template</h2><pre>',
        $err;
    bot_html_footer(template_generator: true);
    exit(0);
}

// PHP collapses repeated scalar keys in $_GET. Count fields before that
// normalization, using the same separators as the PHP query parser.
$query = $_SERVER['QUERY_STRING'] ?? null;
if (is_string($query)) {
    $separators = (string) ini_get('arg_separator.input');
    $query_bytes = mb_strlen($query, '8bit');
    $field_start = strspn($query, $separators);
    $field_end = $field_start + strcspn($query, $separators, $field_start);
    $after_separators = $field_end + strspn($query, $separators, $field_end);
    if ($field_start === $query_bytes || $after_separators !== $query_bytes) {
        die_in_template('Exactly one parameter must be passed', 400);
    }
}
unset($query);

if (count($_GET) !== 1) {
    die_in_template('Exactly one parameter must be passed', 400);
}
$param = array_key_first($_GET);
$value = $_GET[$param];
unset($_GET, $_POST, $_REQUEST); // Memory minimize

if (!is_string($param) || !is_string($value)) {
    die_in_template('Invalid parameter type error for passed parameter', 400);
}
if (!mb_check_encoding($param, 'UTF-8') || !mb_check_encoding($value, 'UTF-8')) {
    die_in_template('Invalid UTF-8 parameter data', 400);
}
if (mb_strlen($value, 'UTF-8') < 3) {
    die_in_template('Unset parameter error', 400);
}
if (mb_strlen($value, 'UTF-8') > 100) {
    die_in_template('Excessive parameter error', 400);
}
if ((mb_strpos($value, "'") !== false) || (mb_strpos($value, '"') !== false) || (mb_strpos($value, "|") !== false) || (mb_strpos($value, " ") !== false)) {
    die_in_template('Invalid parameter value error', 400);
}
$param = mb_strtolower($param, 'UTF-8');
if (!in_array($param, VALID_PARAMS, true)) {
    die_in_template('Unexpected parameter passed', 400);
}

try {
    $retry_after = request_rate_limit_consume_layered(
        'generate-template',
        GENERATE_TEMPLATE_RATE_LIMIT_CAPACITY,
        GENERATE_TEMPLATE_RATE_LIMIT_REFILL_PER_SECOND,
        GENERATE_TEMPLATE_CLIENT_RATE_LIMIT_CAPACITY,
        GENERATE_TEMPLATE_CLIENT_RATE_LIMIT_REFILL_PER_SECOND,
        is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : null,
        require_storage: true
    );
} catch (RequestRateLimitStorageException) {
    @header('Cache-Control: no-store');
    die_in_template('Request limiting is temporarily unavailable. Please try again shortly.', 503);
}
if ($retry_after !== null) {
    @header('Retry-After: ' . $retry_after);
    @header('Cache-Control: no-store');
    die_in_template('Too many requests. Please try again shortly.', 429);
}
unset($retry_after);

// Keep partial progress out of the response if expansion fails.
$initial_level = ob_get_level();
ob_start();
try {
    echo '<!DOCTYPE html><html lang="en" dir="ltr"><head><meta name="viewport" content="width=device-width, initial-scale=1.0" /><meta http-equiv="Content-Type" content="text/html; charset=utf-8" /><link rel="stylesheet" type="text/css" href="assets/results.css" /><title>Make a Template</title></head><body><a href="#main-content" class="skip-link">Skip to main content</a><header><h1>Citation Bot – Generate Template</h1></header><main id="main-content"><h2>Generated citation template</h2><pre>';

    $t = new Template();
    $t->parse_text('{{cite web }}');
    /**
     * The user sent this in, so we declare it to not be tainted, and we do some checking
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape html
     */
    $t->set($param, $value);
    $text = $t->parsed_text();
    unset($t, $param, $value);

    $page = new Page();
    $page->parse_text($text);
    $page->expand_text();
    $text = wiki_output_nfc($page->parsed_text());
    unset($page);
} catch (Throwable $exception) {
    while (ob_get_level() > $initial_level) {
        ob_end_clean();
    }
    bot_debug_log('Template generation failed: ' . $exception::class);
    die_in_template('Unable to generate citation.', 500);
}

if ($text === null) {
    http_response_code(500);
    echo 'Unable to normalize generated citation.';
    bot_html_footer(template_generator: true);
    ob_end_flush();
    return;
}

echo "\n\n", echoable('<ref>' . $text . '</ref>'), "\n\n";
bot_html_footer(template_generator: true);
ob_end_flush();
