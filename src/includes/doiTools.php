<?php

declare(strict_types=1);

require_once __DIR__ . '/bot_curl.php'; // @codeCoverageIgnore

/**
 * @performance Stores results in 6 memory caches to avoid checking the same things repeatedly.
 * Clears all caches when they get too large (over 100,000 items, counting full URLs as 10 items each).
 */
final class HandleCache {
    // Greatly speed-up by having one array of each kind and only look for hash keys, not values
    private const int MAX_CACHE_SIZE = 100000;
    public const int MAX_HDL_SIZE = 1024;

    /** @var array<bool> */
    public static array $cache_active = [];             // DOI is in CrossRef, no claims if it still works.
    /** @var array<bool> */
    public static array $cache_inactive = BAD_DOI_ARRAY;// DOI is not in CrossRef
    /** @var array<bool> */
    public static array $cache_good = [];               // DOI works
    /** @var array<string> */
    public static array $cache_hdl_loc = [];            // Final HDL location URL
    /** @var array<bool> */
    public static array $cache_hdl_bad = BAD_DOI_ARRAY; // HDL/DOI does not resolve to anything
    /** @var array<bool> */
    public static array $cache_hdl_null = [];           // HDL/DOI resolves to null

    /**
     * @codeCoverageIgnore
     */
    private function __construct() {
        // This is a static class
    }

    public static function check_memory_use(): void {
        $usage = count(self::$cache_inactive) +
                        count(self::$cache_active) +
                        count(self::$cache_good) +
                        count(self::$cache_hdl_bad) +
                        10 * count(self::$cache_hdl_loc) + // These include a path too
                        count(self::$cache_hdl_null);
        if ($usage > self::MAX_CACHE_SIZE) {
            self::free_memory();    // @codeCoverageIgnore
        }
    }

    public static function free_memory(): void {
        self::$cache_active = [];
        self::$cache_inactive = BAD_DOI_ARRAY;
        self::$cache_good = [];
        self::$cache_hdl_loc = [];
        self::$cache_hdl_bad = BAD_DOI_ARRAY;
        self::$cache_hdl_null = [];
        gc_collect_cycles();
    }
}

/*
 * get_headers_array() records whether every network hop used authenticated
 * HTTPS.  The marker is deliberately added after network headers are read, so
 * a remote server cannot forge it with a similarly named HTTP header.
 *
 * Missing markers are treated as strict for hand-built/internal header arrays;
 * every live network result returned by get_headers_array() is explicitly
 * marked before it is interpreted.
 */
const DOI_HEADER_TRUST_KEY = '__citation_bot_transport_trust';
const DOI_HEADER_TRUST_STRICT = 'strict';
const DOI_HEADER_TRUST_UNAUTHENTICATED = 'unauthenticated';

/**
 * @param array<string|array<string>> $headers
 * @return array<string|array<string>>
 */
function doi_headers_mark_transport_trust(array $headers, bool $authenticated): array {
    $headers[DOI_HEADER_TRUST_KEY] =
        $authenticated ? DOI_HEADER_TRUST_STRICT : DOI_HEADER_TRUST_UNAUTHENTICATED;
    return $headers;
}

/** @param array<string|array<string>> $headers */
function doi_headers_are_authenticated(array $headers): bool {
    $trust = $headers[DOI_HEADER_TRUST_KEY] ?? DOI_HEADER_TRUST_STRICT;
    return is_string($trust) && $trust === DOI_HEADER_TRUST_STRICT;
}

/**
 * Negative observations are authoritative only when the complete redirect
 * chain was authenticated.  HTTP and legacy-TLS responses may prove that an
 * old site is reachable, but a network attacker could forge a 404 or similar
 * failure, so those failures become "unknown" rather than "broken".
 *
 * @param array<string|array<string>> $headers
 */
function doi_negative_header_result(array $headers): ?bool {
    return doi_headers_are_authenticated($headers) ? false : null;
}

// ============================================= DOI functions ======================================

/**
 * Does not reflect if DOI works, but if CrossRef has data
 */
function doi_active(string $doi): ?bool {
    $doi = mb_trim($doi);
    if (isset(HandleCache::$cache_active[$doi])) {
        return true;
    }
    if (isset(HandleCache::$cache_inactive[$doi])) {
        return false;
    }
    $works = is_doi_active($doi);
    if ($works === null) { // Temporary problem - do not cache
        return null; // @codeCoverageIgnore
    }
    if ($works === false) {
        HandleCache::$cache_inactive[$doi] = true;
        return false;
    }
    HandleCache::$cache_active[$doi] = true;
    return true;
}

function doi_works(string $doi): ?bool {
    $doi = mb_trim($doi);
    if (TRUST_DOI_GOOD && isset(NULL_DOI_BUT_GOOD[$doi])) {
        return true;
    }
    if (isset(NULL_DOI_ANNOYING[$doi])) {
        return false;
    }
    foreach (NULL_DOI_STARTS_BAD as $bad_start) {
        if (mb_stripos($doi, $bad_start) === 0) {
            return false; // all gone
        }
    }
    if (mb_strlen($doi) > HandleCache::MAX_HDL_SIZE) {
        return null;   // @codeCoverageIgnore
    }
    if (isset(HandleCache::$cache_good[$doi])) {
        return true;
    }
    if (isset(HandleCache::$cache_hdl_bad[$doi])) {
        return false;
    }
    if (isset(HandleCache::$cache_hdl_null[$doi])) {
        return null;   // @codeCoverageIgnore
    }
    HandleCache::check_memory_use();

    $works = is_doi_works($doi);
    if ($works === null) {  // These are unexpected nulls
        HandleCache::$cache_hdl_null[$doi] = true;   // @codeCoverageIgnore
        return null;   // @codeCoverageIgnore
    }
    if ($works === false) {
        if (isset(NULL_DOI_BUT_GOOD[$doi])) {
            bot_debug_log('Got bad for good HDL: ' . logable_doi($doi));
            return true; // We log these and see if they have changed
        }
        HandleCache::$cache_hdl_bad[$doi] = true;
        return false;
    }
    HandleCache::$cache_good[$doi] = true;
    if (isset(NULL_DOI_LIST[$doi])) {
        bot_debug_log('Got good for bad HDL: ' . logable_doi($doi));
    }
    return true;
}

function is_doi_active(string $doi): ?bool {
    static $ch = null;
    if ($ch === null) {
        $ch = bot_curl_init(1.0, [
            CURLOPT_HEADER => true,
            CURLOPT_NOBODY => false,
            CURLOPT_USERAGENT => BOT_CROSSREF_USER_AGENT,
        ], 4 * 1024 * 1024);
    }
    $doi = mb_trim($doi);
    /** @psalm-taint-escape file */
    $url = "https://api.crossref.org/v1/works/" . doi_encode($doi) . "?mailto=" . CROSSREFUSERNAME; // do not encode crossref email
    curl_setopt($ch, CURLOPT_URL, $url);
    $return = bot_curl_exec($ch);
    $header_length = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $header = mb_substr($return, 0, $header_length, '8bit');  // Byte count, not characters
    $body = mb_substr($return, $header_length, null, '8bit'); // Byte count, not characters
    $response_code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if ($header === "" || ($response_code === 503) || ($response_code === 429)) {
        GadgetDeadline::pause(4);                                                             // @codeCoverageIgnoreStart
        if ($response_code === 429) {
            GadgetDeadline::pause(4);  // WE are getting blocked
        }
        $return = bot_curl_exec($ch);
        $response_code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $header_length = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $header = mb_substr($return, 0, $header_length, '8bit');  // Byte count, not characters
        $body = mb_substr($return, $header_length, null, '8bit'); // Byte count, not characters
    }                                                                       // @codeCoverageIgnoreEnd
    if ($response_code === 429) {  // WE are still getting blocked
        GadgetDeadline::pause(run_type_mods(10, 2, 2, 1, 2));   // @codeCoverageIgnore
    }
    if ($header === "" || ($response_code === 503) || ($response_code === 429)) {
        return null;  // @codeCoverageIgnore
    }
    if ($body === 'Resource not found.') {
        return false;
    }
    if ($response_code === 200) {
        return true;
    }
    if ($response_code === 404) { // @codeCoverageIgnoreStart
        return false;
    }
    bot_debug_log("CrossRef server error loading headers for DOI " . logable_doi($doi) . " : " . echoable((string) $response_code));
    report_warning("CrossRef server error loading headers for DOI " . echoable($doi) . " : " . echoable((string) $response_code));
    return null;                  // @codeCoverageIgnoreEnd
}

/**
 * Calculate the DOI resolver throttle delay.
 *
 * @param float $now_seconds Current wall-clock time in seconds.
 * @param float $last_seconds Previous request time in seconds.
 * @param float $minimum_interval_seconds Minimum spacing in seconds.
 * @return int Microseconds to sleep.
 */
function dx_throttle_delay(
    float $now_seconds,
    float $last_seconds,
    float $minimum_interval_seconds = 0.040
): int {
    return bot_curl_throttle_delay($now_seconds, $last_seconds, $minimum_interval_seconds);
}

function throttle_dx(): void {
    static $last = 0.0;
    $now = microtime(true);
    $delay = dx_throttle_delay($now, $last);
    if ($delay > 0) {
        GadgetDeadline::pauseMicros($delay);
    }
    $last = microtime(true);
}

/** The local registrant rejection applies only to DOI-shaped handles. */
function doi_has_invalid_registrant(string $doi): bool {
    return preg_match('~\A10\.([^/]*)/~', mb_trim($doi), $matches) === 1 &&
        !doi_registrant_code_valid($matches[1]);
}

function is_doi_works(string $doi): ?bool {
    $doi = mb_trim($doi);
    // And now some obvious fails
    if (mb_strpos($doi, '/') === false) {
        return false;
    }
    if (mb_strpos($doi, 'CITATION_BOT_PLACEHOLDER') !== false) {
        return false;
    }
    if (preg_match('~^10\.1007/springerreference~', $doi)) {
        return false;
    }
    if (!preg_match('~^[^/]+/~', $doi)) {
        return false;
    }
    if (isset(NULL_DOI_ANNOYING[$doi])) {
        return false;
    }
    if (preg_match('~^10\.4435\/BSPI\.~i', $doi)) {
        return false;  // TODO: old ones like 10.4435/BSPI.2018.11 are casinos, and new one like 10.4435/BSPI.2024.06 go to the main page
    }
    if (isset(NULL_DOI_BUT_GOOD[$doi])) {
        if (mb_strpos($doi, '10.1353/') === 0) {
            return true; // TODO - muse is annoying
        } elseif (mb_strpos($doi, '10.1175/') === 0) {
            return true; // TODO - American Meteorological Society is annoying
        }
    }

    if (doi_has_invalid_registrant($doi)) {
        return false;
    }
    $deadline = doi_resolution_deadline();
    throttle_dx();

    $url = "https://doi.org/" . doi_encode($doi);
    $headers_test = get_headers_array($url, $deadline);
    if ($headers_test === false) {
        if (isset(NULL_DOI_LIST[$doi])) {
            return false;
        }
        foreach (NULL_DOI_STARTS_BAD as $bad_start) {
            if (mb_stripos($doi, $bad_start) === 0) {
                return false; // all gone
            }
        }
        if (isset(NULL_DOI_BUT_GOOD[$doi])) {
            return true;     // @codeCoverageIgnoreStart
        }
        $headers_test = get_headers_array($url, $deadline);
        bot_debug_log('Got null for HDL: ' . logable_doi($doi));     // @codeCoverageIgnoreEnd
    }
    if ($headers_test === false) {
        $headers_test = get_headers_array($url, $deadline);     // @codeCoverageIgnore
    }
    if ($headers_test === false) {  // most likely bad - note that null means do not add or remove doi-broken-date from pages
        return null;     // @codeCoverageIgnore
    }
    if (mb_stripos($doi, '10.1126/scidip.') === 0) {
        /** @var string $resp1 */
        $resp1 = @$headers_test['1'];
        if ($resp1 === 'HTTP/1.1 404 Forbidden') {  // https://doi.org/10.1126/scidip.ado5059
            unset($headers_test['1']); // @codeCoverageIgnore
        }
    }
    if (interpret_doi_header($headers_test, $doi) !== false) {
        return interpret_doi_header($headers_test, $doi);
    }
    // Got 404 - try again, since we cache this and add doi-broken-date to pages, we should be double sure
    $headers_test = get_headers_array($url, $deadline);
    // A failed confirmation (including a timeout or redirect cycle) is
    // indeterminate, not a second authoritative negative response.
    if ($headers_test === false) {
        return null;
    }
    return interpret_doi_header($headers_test, $doi);
}

/** @param array<string|array<string>> $headers_test */
function interpret_doi_header(array $headers_test, string $doi): ?bool {
    if (empty($headers_test['Location']) && empty($headers_test['location'])) {
        return doi_negative_header_result($headers_test); // leads nowhere
    }
    // Redirect handling can intentionally stop after a resolver Location
    // (for example, ftp://), so later response status lines may be absent.
    $resp0 = $headers_test['0'] ?? '';
    if (!is_string($resp0)) {
        $resp0 = implode(' ', $resp0);
    }
    $resp1 = $headers_test['1'] ?? '';
    if (!is_string($resp1)) {
        $resp1 = implode(' ', $resp1);
    }
    $resp2 = $headers_test['2'] ?? '';
    if (!is_string($resp2)) {
        $resp2 = implode(' ', $resp2);
    }

    if (mb_strpos($resp0, '302') !== false && mb_strpos($resp1, '301') !== false && mb_strpos($resp2, '404') !== false) {
        if (isset(NULL_DOI_LIST[$doi])) {
            return false;
        }
        if (isset(NULL_DOI_BUT_GOOD[$doi])) {
            return true;
        }
        bot_debug_log('Got weird stuff for HDL: ' . logable_doi($doi));
        return null;
    }
    if (mb_strpos($resp0, '302') !== false && mb_strpos($resp1, '503') !== false && $resp2 === '') {
        if (isset(NULL_DOI_LIST[$doi])) {
            return false;
        }
        if (isset(NULL_DOI_BUT_GOOD[$doi])) {
            return true;
        }
        bot_debug_log('Got two bad hops for HDL: ' . logable_doi($doi));
        return null;
    }
    if (mb_stripos($resp0 . $resp1 . $resp2, '404 Not Found') !== false || mb_stripos($resp0 . $resp1 . $resp2, 'HTTP/1.1 404') !== false) {
        return doi_negative_header_result($headers_test); // Bad only when authenticated
    }
    if (mb_stripos($resp0, '302 Found') !== false || mb_stripos($resp0, 'HTTP/1.1 302') !== false) {
        return true;    // Good
    }
    if (mb_stripos((string) @json_encode($headers_test), 'dtic.mil') !== false) { // grumpy
        return true;  // @codeCoverageIgnore
    }
    if (mb_stripos($resp0, '301 Moved Permanently') !== false || mb_stripos($resp0, 'HTTP/1.1 301') !== false) { // Could be DOI change or bad prefix
        if (mb_stripos($resp1, '302 Found') !== false || mb_stripos($resp1, 'HTTP/1.1 302') !== false) {
            return true;    // Good
        } elseif (mb_stripos($resp1, '301 Moved Permanently') !== false || mb_stripos($resp1, 'HTTP/1.1 301') !== false) {        // @codeCoverageIgnoreStart
            if (mb_stripos($resp2, '200 OK') !== false || mb_stripos($resp2, 'HTTP/1.1 200') !== false) {
                return true;
            } else {
                return doi_negative_header_result($headers_test);
            }
        } else {
            return doi_negative_header_result($headers_test);
        }
    }
    report_minor_error("Unexpected response in is_doi_works " . echoable($resp0));
    return null; // @codeCoverageIgnoreEnd
}

/** @param array<string|array<string>> $headers_test */
function get_loc_from_hdl_header(array $headers_test): ?string {
    if (isset($headers_test['Location'][0]) && is_array(@$headers_test['Location'])) { // Should not be an array, but on rare occasions we get one
        return (string) $headers_test['Location'][0];    // @codeCoverageIgnore
    } elseif (isset($headers_test['location'][0]) && is_array(@$headers_test['location'])) {
        return (string) $headers_test['location'][0];    // @codeCoverageIgnore
    } elseif (isset($headers_test['location'])) {
        /** @var string $location */
        $location = @$headers_test['location'];
        return $location;
    } elseif (isset($headers_test['Location'])) {        // @codeCoverageIgnore
        /** @var string $location */                       // @codeCoverageIgnore
        $location = @$headers_test['Location'];            // @codeCoverageIgnore
        return $location;                                  // @codeCoverageIgnore
    } else { // @codeCoverageIgnoreStart
        bot_debug_log("Got weird header from a handle");    // Have NEVER seen this - do not log/print since probably crazy text
        return null;
    }                // @codeCoverageIgnoreEnd
}

function sanitize_doi(string $doi): string {
    if (mb_substr($doi, -1) === '.') {
        $try_doi = mb_substr($doi, 0, -1);
        if (doi_works($try_doi)) { // If it works without dot, then remove it
            $doi = $try_doi;
        } elseif (doi_works($try_doi . '.x')) { // Missing the very common ending .x
            $doi = $try_doi . '.x';
        } elseif (!doi_works($doi)) { // It does not work, so just remove it to remove wikipedia error.  It's messed up
            $doi = $try_doi;
        }
    }
    if (mb_substr($doi, -1) === '\\') {
        $doi = mb_substr($doi, 0, -1); // Remove trailing backslash (LaTeX artifact)
    }
    $doi = safe_preg_replace('~^https?://d?x?\.?doi\.org/~i', '', $doi); // Strip URL part if present
    $doi = safe_preg_replace('~^/?d?x?\.?doi\.org/~i', '', $doi);
    $doi = safe_preg_replace('~^doi:~i', '', $doi); // Strip doi: part if present
    $doi = str_replace("+", "%2B", $doi); // plus signs are valid DOI characters, but in URLs are "spaces"
    $doi = str_replace(HTML_ENCODE_DOI, HTML_DECODE_DOI, mb_trim(urldecode_valid_utf8($doi)));
    $pos = (int) mb_strrpos($doi, '.');
    if ($pos) {
        $extension = (string) mb_substr($doi, $pos);
        if (in_array(mb_strtolower($extension), DOI_BAD_ENDS, true)) {
            $doi = (string) mb_substr($doi, 0, $pos);
        }
    }
    $pos = (int) mb_strrpos($doi, '#');
    if ($pos) {
        $extension = (string) mb_substr($doi, $pos);
        if (mb_strpos(mb_strtolower($extension), '#page_scan_tab_contents') === 0) {
            $doi = (string) mb_substr($doi, 0, $pos);
        }
    }
    $pos = (int) mb_strrpos($doi, ';');
    if ($pos) {
        $extension = (string) mb_substr($doi, $pos);
        if (mb_strpos(mb_strtolower($extension), ';jsessionid') === 0) {
            $doi = (string) mb_substr($doi, 0, $pos);
        }
    }
    $pos = (int) mb_strrpos($doi, '/');
    if ($pos) {
        $extension = (string) mb_substr($doi, $pos);
        if (in_array(mb_strtolower($extension), DOI_BAD_ENDS2, true)) {
            $doi = (string) mb_substr($doi, 0, $pos);
        }
    }
    $new_doi = str_replace('//', '/', $doi);
    if ($new_doi !== $doi) {
        if (doi_works($new_doi) || !doi_works($doi)) {
            $doi = $new_doi; // Double slash DOIs do exist
        }
    }
    // And now for 10.1093 URLs
    // The add chapter/page stuff after the DOI in the URL and it looks like part of the DOI to us
    // Things like 10.1093/oxfordhb/9780199552238.001.0001/oxfordhb-9780199552238-e-003 and 10.1093/acprof:oso/9780195304923.001.0001/acprof-9780195304923-chapter-7
    if (mb_strpos($doi, '10.1093') === 0 && doi_works($doi) === false) {
        if (preg_match('~^(10\.1093/oxfordhb.+)(?:/oxfordhb.+)$~', $doi, $match) ||
                preg_match('~^(10\.1093/acprof.+)(?:/acprof.+)$~', $doi, $match) ||
                preg_match('~^(10\.1093/acref.+)(?:/acref.+)$~', $doi, $match) ||
                preg_match('~^(10\.1093/ref:odnb.+)(?:/odnb.+)$~', $doi, $match) ||
                preg_match('~^(10\.1093/ww.+)(?:/ww.+)$~', $doi, $match) ||
                preg_match('~^(10\.1093/anb.+)(?:/anb.+)$~', $doi, $match)) {
            $new_doi = $match[1];
            if (doi_works($new_doi)) {
                $doi = $new_doi;
            }
        }
    }
    // Clean up book DOIs
    if (!doi_works($doi) && preg_match('~^(10\.\d+\/9\d{12})(\-\d{1,3})(\/.+)$~', $doi, $matches)) {
        if (doi_works($matches[1] . $matches[2]) || doi_works($matches[1])) {
            $doi = $matches[1] . $matches[2];
        }
    }

    return $doi;
}

/**
 * Cut a DOI found in running text or a URL at the first thing that cannot be part of it: a
 * publisher page suffix such as /full, /abstract or /pdf, markup, white space, a quote or a query.
 *
 * A page suffix only counts when it follows some of the DOI's own suffix and ends at a path
 * boundary or at enclosing punctuation. Otherwise DOIs such as 10.4000/abstractairanica.4242 or 10.1234/fullerene.2020.1
 * would be cut down to the bare registrant.
 */
function trim_doi_url_suffix(string $doi): string {
    $pattern = "~^(10\.[0-9]{4,9}(?:/|%2[fF]).+?)((?:/abstracts?|/e?pdf(?:plus|direct)?|/full(?:-?text)?|/figures?|/default)(?=$|[/?#.\s|\"]|</|[)\]}]+[.,;:]*(?:$|[\s|\"]|</))|</span>|[\s\|\"\?]|</).*+$~u";
    $matched = preg_match($pattern, $doi, $new_match);
    if ($matched === false && !mb_check_encoding($doi, 'UTF-8')) {
        $matched = preg_match(mb_substr($pattern, 0, -1, '8bit'), $doi, $new_match);
    }
    if ($matched === 1) {
        return $new_match[1];
    }
    return $doi;
}

/**
 * @return array<string> Returns an array containing:
 * 0 => text containing a DOI, possibly encoded, possibly with additional text.
 * 1 => the decoded DOI
 */
function extract_doi(string $text): array {
    $pattern = "~(10\.[0-9]{4,9}(/|%2[fF])..([^\s\|\"\?&>]|&l?g?t;|<[^\s\|\"\?&]*>)+)~u";
    $matched = preg_match($pattern, $text, $match);
    if ($matched === false && !mb_check_encoding($text, 'UTF-8')) {
        $matched = preg_match(mb_substr($pattern, 0, -1, '8bit'), $text, $match);
    }
    if ($matched === 1) {
        $doi = trim_doi_url_suffix($match[1]);
        $doi_candidate = sanitize_doi($doi);
        while (preg_match(REGEXP_DOI, $doi_candidate) && !doi_works($doi_candidate)) {
            $last_delimiter = 0;
            foreach (['/', '.', '#', '?', '~'] as $delimiter) {
                $delimiter_position = (int) mb_strrpos($doi_candidate, $delimiter);
                $last_delimiter = ($delimiter_position > $last_delimiter) ? $delimiter_position : $last_delimiter;
            }
            $doi_candidate = mb_substr($doi_candidate, 0, $last_delimiter);
        }
        if (doi_works($doi_candidate)) {
            $doi = $doi_candidate;
        }
        if (!doi_works($doi) && !doi_works(sanitize_doi($doi))) { // Reject URLS like ...../25.10.2015/2137303/default.htm
            if (preg_match('~^10\.([12]\d{3})~', $doi, $new_match)) {
                if (preg_match("~[0-3][0-9]\.10\." . $new_match[1] . "~", $text)) {
                    return ['', ''];
                }
            }
        }
        return [$match[0], sanitize_doi($doi)];
    }
    return ['', ''];
}

function not_bad_10_1093_doi(string $url): bool { // We assume DOIs are bad, unless on good list
    if ($url === '') {
        return true;
    }
    if (!preg_match('~10.1093/([^/]+)/~u', $url, $match)) {
        return true;
    }
    $test = mb_strtolower($match[1]);
    // Current OUP Good list, with legacy entries retained for historical DOIs
    if (in_array($test, GOOD_10_1093_DOIS, true)) {
        return true;
    }
    return false;
}

function bad_10_1093_doi(string $url): bool {
    return !not_bad_10_1093_doi($url);
}

    /** Returns null/false/String of location */
function is_hdl_works(string $hdl): string|null|false {
    $hdl = mb_trim($hdl);
    $deadline = doi_resolution_deadline(true);
    GadgetDeadline::pauseMicros(100000);
    $url = "https://hdl.handle.net/" . $hdl;
    $headers_test = get_headers_array($url, $deadline);
    if ($headers_test === false) {
        $headers_test = get_headers_array($url, $deadline); // @codeCoverageIgnore
    }
    if ($headers_test === false) { // most likely bad
        return null; // @codeCoverageIgnore
    }
    $result = interpret_doi_header($headers_test, $hdl);
    if ($result !== true) {
        return $result;
    }
    return get_loc_from_hdl_header($headers_test);
}

function ieee_standard_doi(string $doi): bool {
    return preg_match('~\A10\.1109/IEEESTD\.\d{4}\.\d+\z~i', $doi) === 1;
}

function conference_doi(string $doi): bool {
    if (ieee_standard_doi($doi)) {
        return false;
    }
    if (mb_stripos($doi, '10.1007/978-3-662-44777') === 0) {
        return false; // Manual override of stuff
    }
    if (mb_strpos($doi, '10.1109/') === 0 ||
        mb_strpos($doi, '10.1145/') === 0 ||
        mb_strpos($doi, '10.1117/') === 0 ||
        mb_strpos($doi, '10.2991/') === 0 ||
        mb_stripos($doi, '10.21437/Eurospeech') === 0 ||
        mb_stripos($doi, '10.21437/interspeech') === 0 ||
        mb_stripos($doi, '10.21437/SLTU') === 0 ||
        mb_stripos($doi, '10.21437/TAL') === 0 ||
        (mb_strpos($doi, '10.1007/978-') === 0 && mb_strpos($doi, '_') !== false) ||
        mb_stripos($doi, '10.2991/erss') === 0 ||
        mb_stripos($doi, '10.2991/jahp') === 0) {
        return true;
    }
    return false;
}

/** null/false/String of location */
function hdl_works(string $hdl): string|null|false {
    $hdl = mb_trim($hdl);
    $hdl = str_replace('%2F', '/', $hdl);
    // And now some obvious fails
    if (mb_strpos($hdl, '/') === false) {
        return false;
    }
    if (mb_strpos($hdl, 'CITATION_BOT_PLACEHOLDER') !== false) {
        return false;
    }
    if (mb_strpos($hdl, '123456789') === 0) {
        return false;
    }
    if (mb_strlen($hdl) > HandleCache::MAX_HDL_SIZE) {
        return null;
    }
    if (isset(HandleCache::$cache_hdl_loc[$hdl])) {
        return HandleCache::$cache_hdl_loc[$hdl];
    }
    if (isset(HandleCache::$cache_hdl_bad[$hdl])) {
        return false;
    }
    if (isset(HandleCache::$cache_hdl_null[$hdl])) {
        return null; // @codeCoverageIgnore
    }
    if (mb_strpos($hdl, '10.') === 0 && doi_works($hdl) === false) {
        return false;
    }
    $works = is_hdl_works($hdl);
    if ($works === null) {
        if (isset(NULL_DOI_LIST[$hdl])) {                // @codeCoverageIgnoreStart
            HandleCache::$cache_hdl_bad[$hdl] = true;    // These are know to be bad, so only check one time during run
            return false;
        }
        foreach (NULL_DOI_STARTS_BAD as $bad_start) {
            if (mb_stripos($hdl, $bad_start) === 0) {
                HandleCache::$cache_hdl_bad[$hdl] = true;  // all bad
                return false;
            }
        }
        HandleCache::$cache_hdl_null[$hdl] = true;
        return null;                                     // @codeCoverageIgnoreEnd
    }
    if ($works === false) {
        HandleCache::$cache_hdl_bad[$hdl] = true;
        return false;
    }
    HandleCache::$cache_hdl_loc[$hdl] = $works;
    return $works;
}

/** @return array<string> */
function get_possible_dois(string $doi): array {
    $trial = [];
    $trial[] = $doi;
    // DOI not correctly formatted
    switch (mb_substr($doi, -1)) {
        case ".":
            // Missing a terminal 'x'?
            $trial[] = $doi . "x";
            $trial[] = mb_substr($doi, 0, -1);
            break;
        case ",":
        case ";":
        case "\"":
            // Or is this extra punctuation copied in?
            $trial[] = mb_substr($doi, 0, -1);
    }
    // A pasted query can itself contain another DOI. Do not offer that DOI
    // (or other pieces of the query) as a replacement for the cited work.
    if (preg_match('~^(10\.[0-9]{4,9}/[^\s?]+)\s*\?[^=&?#\s]+=~u', $doi, $match) === 1) {
        if (doi_works($doi) !== false) {
            return [$doi];
        }
        $trial[] = $match[1];
        return $trial;
    }
    if (mb_substr($doi, -4) === '</a>' || mb_substr($doi, -4) === '</A>') {
        $trial[] = mb_substr($doi, 0, -4);
    }
    if (mb_substr($doi, 0, 3) !== "10.") {
        if (mb_substr($doi, 0, 2) === "0.") {
            $trial[] = "1" . $doi;
        } elseif (mb_substr($doi, 0, 1) === ".") {
            $trial[] = "10" . $doi;
        } else {
            $trial[] = "10." . $doi;
        }
    }
    if (preg_match("~^(.+)(10\.\d{4,9}/.+)~", mb_trim($doi), $match)) {
        $trial[] = $match[1];
        $trial[] = $match[2];
    }
    if (mb_strpos($doi, '10.1093') === 0 && doi_works($doi) !== true) {
        if (preg_match('~^10\.1093/(?:ref:|)odnb/9780198614128\.001\.0001/odnb\-9780198614128\-e\-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/ref:odnb/' . $matches[1];
            $trial[] = '10.1093/odnb/9780198614128.013.' . $matches[1];
        }
        if (preg_match('~^10\.1093/odnb/(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/ref:odnb/' . $matches[1];
            $trial[] = '10.1093/odnb/9780198614128.013.' . $matches[1];
        }
        if (preg_match('~^10\.1093/ref:odnb/(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/odnb/9780198614128.013.' . $matches[1];
        }
        if (preg_match('~^10\.1093/9780198614128.013.(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/odnb/9780198614128.013.' . $matches[1];
        }
        if (preg_match('~^10\.1093/anb/9780198606697\.001\.0001/anb\-9780198606697\-e\-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/anb/9780198606697.article.' . $matches[1];
        }
        if (preg_match('~^10\.1093/benz/9780199773787\.001\.0001/acref-9780199773787\-e\-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/benz/9780199773787.article.B' . $matches[1];
        }
        if (preg_match('~^10\.1093/gao/9781884446054\.001\.0001/oao\-9781884446054\-e\-7000(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/gao/9781884446054.article.T' . $matches[1];
        }
        if (preg_match('~^10\.1093/gao/9781884446054\.001\.0001/oao\-9781884446054\-e\-700(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/gao/9781884446054.article.T' . $matches[1];
        }
        if (preg_match('~^10\.1093/acref/9780195301731\.001\.0001/acref\-9780195301731\-e\-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/acref/9780195301731.013.' . $matches[1];
        }
        if (preg_match('~^10\.1093/ww/(9780199540891|9780199540884)\.001\.0001/ww\-9780199540884\-e\-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/ww/9780199540884.013.U' . $matches[2];
        }
        if (preg_match('~^10\.1093/gmo/9781561592630\.001\.0001/omo-9781561592630-e-00000(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/gmo/9781561592630.article.' . $matches[1];
        }
        if (preg_match('~^10\.1093/gmo/9781561592630\.001\.0001/omo-9781561592630-e-100(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/gmo/9781561592630.article.A' . $matches[1];
        }
        if (preg_match('~^10\.1093/gmo/9781561592630\.001\.0001/omo-9781561592630-e-5000(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/gmo/9781561592630.article.O' . $matches[1];
        }
        if (preg_match('~^10\.1093/gmo/9781561592630\.001\.0001/omo-9781561592630-e-400(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/gmo/9781561592630.article.L' . $matches[1];
        }
        if (preg_match('~^10\.1093/gmo/9781561592630\.001\.0001/omo-9781561592630-e-2000(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/gmo/9781561592630.article.J' . $matches[1];
        }
        if (preg_match('~^10\.1093/acrefore/9780199366439\.001\.0001/acrefore\-9780199366439\-e\-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/acrefore/9780199366439.013.' . $matches[1];
        }
        if (preg_match('~^10\.1093/acrefore/9780190228613\.001\.0001/acrefore\-9780190228613\-e\-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/acrefore/9780190228613.013.' . $matches[1];
        }
        if (preg_match('~^10\.1093/acrefore/9780199389414\.001\.0001/acrefore\-9780199389414\-e\-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/acrefore/9780199389414.013.' . $matches[1];
        }
        if (preg_match('~^10\.1093/acrefore/9780199329175\.001\.0001/acrefore\-9780199329175\-e\-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/acrefore/9780199329175.013.' . $matches[1];
        }
        if (preg_match('~^10\.1093/acrefore/9780190277734\.001\.0001/acrefore\-9780190277734\-e\-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/acrefore/9780190277734.013.' . $matches[1];
        }
        if (preg_match('~^10\.1093/acrefore/9780190846626\.001\.0001/acrefore\-9780190846626\-e\-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/acrefore/9780190846626.013.' . $matches[1];
        }
        if (preg_match('~^10\.1093/acrefore/9780190228620\.001\.0001/acrefore\-9780190228620\-e\-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/acrefore/9780190228620.013.' . $matches[1];
        }
        if (preg_match('~^10\.1093/acrefore/9780199340378\.001\.0001/acrefore\-9780199340378\-e\-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/acrefore/9780199340378.013.' . $matches[1];
        }
        if (preg_match('~^10\.1093/acrefore/9780190854584\.001\.0001/acrefore\-9780190854584\-e\-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/acrefore/9780190854584.013.' . $matches[1];
        }
        if (preg_match('~^10\.1093/acrefore/9780199381135\.001\.0001/acrefore\-9780199381135\-e\-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/acrefore/9780199381135.013.' . $matches[1];
        }
        if (preg_match('~^10\.1093/acrefore/9780190236557\.001\.0001/acrefore\-9780190236557\-e\-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/acrefore/9780190236557.013.' . $matches[1];
        }
        if (preg_match('~^10\.1093/acrefore/9780190228637\.001\.0001/acrefore\-9780190228637\-e\-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/acrefore/9780190228637.013.' . $matches[1];
        }
        if (preg_match('~^10\.1093/acrefore/9780190201098\.001\.0001/acrefore\-9780190201098\-e\-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/acrefore/9780190201098.013.' . $matches[1];
        }
        if (preg_match('~^10\.1093/oso/(\d{13})\.001\.0001/oso\-(\d{13})\-chapter\-(\d+)$~', $doi, $matches)) {
            if ($matches[1] === $matches[2]) {
                $trial[] = '10.1093/oso/' . $matches[1] . '.003.' . mb_str_pad($matches[3], 4, "0", STR_PAD_LEFT);
            }
        }
        if (preg_match('~^10\.1093/med/9780199592548\.001\.0001/med\-9780199592548-chapter-(\d+)$~', $doi, $matches)) {
            $trial[] = '10.1093/med/9780199592548.003.' . mb_str_pad($matches[1], 4, "0", STR_PAD_LEFT);
        }
        if (preg_match('~^10\.1093/oso/(\d{13})\.001\.0001/oso\-(\d{13})$~', $doi, $matches)) {
            if ($matches[1] === $matches[2]) {
                $trial[] = '10.1093/oso/' . $matches[1] . '.001.0001';
            }
        }
        if (preg_match('~^10\.1093/oxfordhb/(\d{13})\.001\.0001/oxfordhb\-(\d{13})-e-(\d+)$~', $doi, $matches)) {
            if ($matches[1] === $matches[2]) {
                $trial[] = '10.1093/oxfordhb/' . $matches[1] . '.013.' . $matches[3];
                $trial[] = '10.1093/oxfordhb/' . $matches[1] . '.013.0' . $matches[3];
                $trial[] = '10.1093/oxfordhb/' . $matches[1] . '.003.' . $matches[3];
                $trial[] = '10.1093/oxfordhb/' . $matches[1] . '.003.0' . $matches[3];
            }
        }
    }
    $replacements = ["&lt;" => "<", "&gt;" => ">"];
    if (preg_match("~&[lg]t;~", $doi)) {
        $trial[] = str_replace(array_keys($replacements), $replacements, $doi);
    }
    $changed = true;
    $try = $doi;
    while ($changed) {
        $changed = false;
        $pos = mb_strrpos($try, '.');
        if ($pos) {
            $extension = mb_substr($try, $pos);
            if (in_array(mb_strtolower($extension), DOI_BAD_ENDS, true)) {
                $try = mb_substr($try, 0, $pos);
                $trial[] = $try;
                $changed = true;
            }
        }
        $pos = mb_strrpos($try, '#');
        if ($pos) {
            $extension = mb_substr($try, $pos);
            if (mb_strpos(mb_strtolower($extension), '#page_scan_tab_contents') === 0) {
                $try = mb_substr($try, 0, $pos);
                $trial[] = $try;
                $changed = true;
            }
        }
        $pos = mb_strrpos($try, ';');
        if ($pos) {
            $extension = mb_substr($try, $pos);
            if (mb_strpos(mb_strtolower($extension), ';jsessionid') === 0) {
                $try = mb_substr($try, 0, $pos);
                $trial[] = $try;
                $changed = true;
            }
        }
        $pos = mb_strrpos($try, '/');
        if ($pos) {
            $extension = mb_substr($try, $pos);
            if (in_array(mb_strtolower($extension), DOI_BAD_ENDS2, true)) {
                $try = mb_substr($try, 0, $pos);
                $trial[] = $try;
                $changed = true;
            }
        }
        if (preg_match('~^(.+)v\d{1,2}$~', $try, $matches)) { // Versions
            $try = $matches[1];
            $trial[] = $try;
            $changed = true;
        }
    }
    return $trial;
}

function check_doi_for_jstor(string $doi, Template $template): void {
    if ($template->has('jstor')) {
        return;
    }
    /** @psalm-taint-escape ssrf */
    $doi = mb_trim($doi);
    if ($doi === '') {
        return;
    }
    if (preg_match('~^\d+$~', $doi)) {
        return; // Just numbers - this WILL match a JSTOR, but who knows what it really is!
    }

    $pos = mb_strpos($doi, '?');
    if ($pos !== false) {
        $doi = mb_substr($doi, 0, $pos);
    }

    // 10.2307 is JSTOR's DOI prefix, so this mapping is deterministic and
    // does not need a network round-trip.
    if (preg_match('~^10\.2307/(.+)$~i', $doi, $matches) === 1) {
        if (jstor_valid($matches[1])) {
            $template->add_if_new('jstor', $matches[1]);
        }
        return;
    }

    // A publisher DOI can also be a JSTOR stable identifier, but that cannot
    // be inferred from the DOI alone without probing JSTOR's browser-only RIS
    // endpoint. Genuine JSTOR stable URLs are handled by URL identifier
    // extraction, so do not invent a |jstor= value here.
}

/**
 * Monotonic wall-clock budget, shared by every attempt for one identifier.
 * @phpstan-impure
 */
function doi_resolution_deadline(bool $hdl = false): float {
    return hrtime(true) / 1000000000.0 + ($hdl ? 120.0 : 60.0);
}

/**
 * Remaining time changes even when the deadline argument is unchanged.
 * @phpstan-impure
 */
function doi_resolution_remaining_ms(float $deadline): int {
    return max(0, (int) floor(($deadline - hrtime(true) / 1000000000.0) * 1000));
}

/** Keep the existing per-hop limits, but never exceed the remaining budget. */
function doi_resolution_set_timeouts(CurlHandle $ch, float $deadline, float $time): bool {
    $remaining = doi_resolution_remaining_ms($deadline);
    if ($remaining <= 0) {
        return false; // A zero cURL timeout would disable the limit.
    }
    return curl_setopt_array($ch, [
        CURLOPT_TIMEOUT_MS => min($remaining, 1000 * (int) ceil(BOT_HTTP_TIMEOUT * $time)),
        CURLOPT_CONNECTTIMEOUT_MS => min($remaining, 1000 * (int) ceil(BOT_CONNECTION_TIMEOUT * $time)),
    ]);
}

/** Canonicalize only HTTP transport-equivalent URL components. */
function doi_resolution_redirect_key(string $url): string {
    $parts = parse_url($url);
    if (!is_array($parts)) {
        return explode('#', $url, 2)[0];
    }
    unset($parts['fragment']);
    $parts['scheme'] = mb_strtolower($parts['scheme'] ?? '');
    $parts['host'] = mb_strtolower($parts['host'] ?? '');
    if (($parts['scheme'] === 'https' && ($parts['port'] ?? null) === 443) ||
        ($parts['scheme'] === 'http' && ($parts['port'] ?? null) === 80)) {
        unset($parts['port']);
    }
    $parts['path'] = $parts['path'] ?? '/';
    ksort($parts);
    return http_build_query($parts, '', '&', PHP_QUERY_RFC3986);
}

/**
 * Successful results include DOI_HEADER_TRUST_KEY, which records whether the
 * complete redirect chain was authenticated.
 *
 * @param string $url Resolver URL.
 * @param float|null $deadline Shared monotonic deadline in seconds.
 * @return false|array<string|array<string>>
 */
function get_headers_array(string $url, ?float $deadline = null): false|array {
    static $last_url = "none yet";
    static $curl_strict_doi;
    static $curl_strict_hdl;
    static $curl_legacy_doi;
    static $curl_legacy_hdl;
    /** @var array<string|array<string>> $headers */
    static $headers = [];

    if (!isset($curl_strict_doi)) {
        $curl_options = [
            CURLOPT_HEADER => false,
            CURLOPT_NOBODY => false, // get_headers() uses GET by default
            /*
             * Redirects are followed one hop at a time below.  This is the
             * security boundary that lets doi.org/hdl.handle.net remain fully
             * authenticated while still permitting a broken downstream
             * publisher to receive a narrowly scoped legacy-TLS retry.
             */
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        ];
        $curl_strict_doi = bot_curl_init(
            run_type_mods(4, 2, 1, 1, 1) / 4.0, // Give up faster in test suite
            $curl_options, 8 * 1024 * 1024
        );
        $curl_strict_hdl = bot_curl_init(
            run_type_mods(3, 3, 1, 1, 1), // Handles suck
            $curl_options, 8 * 1024 * 1024
        );
        /*
         * Legacy handles are separate objects.  They are never used for the
         * resolver itself and are selected only after a strict downstream
         * HTTPS request fails with a TLS/certificate compatibility error.
         */
        $curl_legacy_doi = bot_curl_init_legacy_tls_probe(
            run_type_mods(4, 2, 1, 1, 1) / 4.0,
            $curl_options, 8 * 1024 * 1024
        );
        $curl_legacy_hdl = bot_curl_init_legacy_tls_probe(
            run_type_mods(3, 3, 1, 1, 1),
            $curl_options, 8 * 1024 * 1024
        );

        foreach ([$curl_strict_hdl, $curl_strict_doi, $curl_legacy_hdl, $curl_legacy_doi] as $ch) {
            curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function (CurlHandle $_ch, string $line) use (&$headers): int {
                $length = mb_strlen($line, '8bit');
                $line = mb_trim($line);
                if ($line === '') {
                    return $length;
                }
                if (preg_match('~^HTTP/\S+\s+\d{3}(?:\s+.*)?$~', $line)) {
                    $headers[] = $line;
                    return $length;
                }
                $colon = mb_strpos($line, ':');
                if ($colon === false) {
                    return $length;
                }
                $name = mb_substr($line, 0, $colon);
                $value = mb_trim(mb_substr($line, $colon + 1));
                if (!isset($headers[$name])) {
                    $headers[$name] = $value;
                } elseif (is_array($headers[$name])) {
                    $headers[$name][] = $value;
                } else {
                    $headers[$name] = [$headers[$name], $value];
                }
                return $length;
            });
            // Preserve GET semantics, but do not retain response bodies in memory.
            // Some old publisher sites mishandle HEAD, so replacing this with
            // CURLOPT_NOBODY would reduce the bot's historical-site coverage.
            curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function (CurlHandle $_ch, string $data): int {
                    return mb_strlen($data, '8bit');
            });
        }
    }

    set_time_limit(120);

    /*
     * The initial resolver URL is trusted infrastructure and must always use
     * verified HTTPS.  Check the parsed host instead of using a string prefix
     * so a look-alike such as doi.org.example is never accepted.
     */
    if ($url === '') {
        /*
         * Reject an invalid resolver URL and establish the non-empty-string
         * invariant required by CURLOPT_URL for the initial request and all
         * subsequent redirect handling.
         */
        report_error("BAD URL in get_headers_array");
    }
    $initial_parts = parse_url($url);
    if (
        !is_array($initial_parts) ||
        mb_strtolower((string) ($initial_parts['scheme'] ?? '')) !== 'https'
    ) {
        report_error("BAD URL in get_headers_array");
    }
    $initial_host = mb_strtolower((string) ($initial_parts['host'] ?? ''));

    if ($initial_host === 'doi.org') {
        $strict_ch = $curl_strict_doi;
        $legacy_ch = $curl_legacy_doi;
        $time = run_type_mods(4, 2, 1, 1, 1) / 4.0;
    } elseif ($initial_host === 'hdl.handle.net') {
        $strict_ch = $curl_strict_hdl;
        $legacy_ch = $curl_legacy_hdl;
        $time = (float) run_type_mods(3, 3, 1, 1, 1);
    } else {
        report_error("BAD URL in get_headers_array");
    }

    $deadline ??= doi_resolution_deadline($initial_host === 'hdl.handle.net');
    if (doi_resolution_remaining_ms($deadline) <= 0) {
        return false;
    }
    if ($last_url === $url) {
        // Do not start a retry when its existing delay would exhaust the budget.
        if (doi_resolution_remaining_ms($deadline) <= 5000) {
            return false;
        }
        GadgetDeadline::pause(5);
    }
    $last_url = $url;

    $headers = [];
    $current_url = $url;
    $redirect_count = 0;
    $first_hop = true;
    $authenticated_chain = true;
    $seen = [];

    while (true) {
        $key = doi_resolution_redirect_key($current_url);
        if (isset($seen[$key])) {
            bot_debug_log('DOI/HDL redirect cycle detected: ' . $url);
            return false;
        }
        $seen[$key] = true;
        /*
         * Every hop is attempted with normal verified TLS first.  If a
         * downstream historical HTTPS site cannot pass certificate/TLS
         * validation, only that one hop is retried with the legacy policy.
         *
         * Trust is monotonic: once the chain crosses plain HTTP or legacy
         * TLS, later verified-HTTPS hops cannot restore authentication because
         * the untrusted hop could have selected their destination.
         */
        $current_scheme = parse_url($current_url, PHP_URL_SCHEME);
        if (!is_string($current_scheme)) {
            return false;
        }
        $current_scheme = mb_strtolower($current_scheme);
        if ($current_scheme === 'http') {
            $authenticated_chain = false;
        } elseif ($current_scheme !== 'https') {
            return false;
        }

        $headers_before_hop = $headers;
        // Both HTTP(S) handles check the connected IP via bot_curl_check_destination.
        /**
         * @psalm-taint-escape ssrf
         * @psalm-taint-escape file
         */
        $hop_url = $current_url;
        curl_setopt($strict_ch, CURLOPT_URL, $hop_url);
        $used_ch = $strict_ch;

        if (!doi_resolution_set_timeouts($strict_ch, $deadline, $time)) {
            return false;
        }
        if (bot_curl_exec_withFalse($strict_ch) === false) {
            if (doi_resolution_remaining_ms($deadline) <= 0) {
                return false;
            }
            $transfer = bot_curl_last_transfer($strict_ch);
            $current_host = parse_url($current_url, PHP_URL_HOST);
            $current_host = is_string($current_host) ? mb_strtolower($current_host) : '';

            $trusted_resolver =
                $current_host === 'doi.org' ||
                $current_host === 'hdl.handle.net';

            /*
             * Never relax TLS for the original resolver or for a redirect
             * that returns to trusted resolver infrastructure.  Legacy mode
             * is solely for downstream publisher/archive HTTPS endpoints.
             */
            if (
                $first_hop ||
                $trusted_resolver ||
                $current_scheme !== 'https' ||
                !bot_curl_is_tls_compatibility_error($transfer['errno'])
            ) {
                return false;
            }

            // Discard any partial headers from the failed strict attempt.
            $headers = $headers_before_hop;
            bot_debug_log(
                'Retrying DOI/HDL redirect with legacy TLS for host: ' .
                ($current_host !== '' ? $current_host : '[unknown]')
            );

            curl_setopt($legacy_ch, CURLOPT_URL, $hop_url);
            if (!doi_resolution_set_timeouts($legacy_ch, $deadline, $time) ||
                bot_curl_exec_withFalse($legacy_ch) === false) {
                return false;
            }
            /*
             * Certificate verification is intentionally disabled on this one
             * fallback transfer.  Preserve the observation for reachability,
             * but do not permit it to establish an authoritative failure.
             */
            $authenticated_chain = false;
            $used_ch = $legacy_ch;
        }

        if (doi_resolution_remaining_ms($deadline) <= 0) {
            return false;
        }
        $redirect_url = curl_getinfo($used_ch, CURLINFO_REDIRECT_URL);
        if (!is_string($redirect_url) || $redirect_url === '') {
            return doi_headers_mark_transport_trust($headers, $authenticated_chain);
        }

        ++$redirect_count;
        if ($redirect_count > 40) {
            bot_debug_log('DOI/HDL redirect limit exceeded');
            return false;
        }

        $redirect_scheme = parse_url($redirect_url, PHP_URL_SCHEME);
        if (!is_string($redirect_scheme)) {
            return false;
        }
        $redirect_scheme = mb_strtolower($redirect_scheme);

        if ($redirect_scheme === 'ftp') {
            /*
             * Historical DOI records can legitimately resolve to FTP.  The
             * resolver's authenticated Location header is sufficient evidence
             * for the existing DOI/HDL logic; do not start a new primary FTP
             * transfer, which the global cURL policy intentionally forbids.
             */
            return doi_headers_mark_transport_trust($headers, $authenticated_chain);
        }
        if ($redirect_scheme !== 'http' && $redirect_scheme !== 'https') {
            // Preserve the existing rejection of file:// and other schemes.
            return false;
        }

        $current_url = $redirect_url;
        $first_hop = false;
    }
}

function doi_is_bad (string $doi): bool {
    $doi = mb_strtolower($doi);
    if ($doi === '10.5284/1000184' || // DOI for the entire database
        $doi === '10.1267/science.040579197' || //  PMID test doi
        $doi === '10.2307/3511692' || // common review
        $doi === '10.1377/forefront' || // over-truncated
        $doi === '10.1126/science' || // over-truncated
        $doi === '10.1111/j' || // over-truncated
        $doi === '10.3138/j' || // over-truncated
        $doi === '10.7556/jaoa' || // over-truncated
        $doi === '10.7591/j' || // over-truncated
        $doi === '10.7722/j' || // over-truncated
        $doi === '10.1002/bies' || // over-truncated
        $doi === '10.1002/job' || // over-truncated
        $doi === '10.5465/ame' || // over-truncated
        $doi === '10.5465/amp' || // over-truncated
        $doi === '10.3316/ielapa' || // over-truncated
        $doi === '10.3316/informit' || // over-truncated
        $doi === '10.1023/b:boli' || // over-truncated
        $doi === '10.1023/b:cyto' || // over-truncated
        $doi === '10.1023/b:land' || // over-truncated
        $doi === '10.1093/acrefore' || // over-truncated
        $doi === '10.1093/acref' || // over-truncated
        $doi === '10.1093/gao' || // over-truncated
        $doi === '10.1093/gmo' || // over-truncated
        $doi === '10.1093/nsr' || // over-truncated
        $doi === '10.1093/oi' || // over-truncated
        $doi === '10.1093/logcom' || // over-truncated
        $doi === '10.1111/bjep' || // over-truncated
        $doi === '10.1146/annurev' || // over-truncated
        $doi === '10.1093/oi/authority' || // over-truncated
        $doi === '10.1377/forefront' || // over-truncated
        $doi === '10.3905/jpm' || // over-truncated
        mb_strpos($doi, '10.0000/') === 0 || // just urls that look like DOIs
        mb_strpos($doi, '10.5779/hypothesis') === 0 || // SPAM took over
        mb_strpos($doi, '10.5555/') === 0 || // Test DOI prefix
        mb_strpos($doi, '10.5860/choice.') === 0 || // Paywalled book review
        mb_strpos($doi, '10.1093/law:epil') === 0 || // Those do not work
        mb_strpos($doi, '10.1093/oi/authority') === 0 || // Those do not work
        (mb_strpos($doi, '10.10520/') === 0 && !doi_works($doi)) || // Has doi in the URL, but is not a doi
        (mb_strpos($doi, '10.1967/') === 0 && !doi_works($doi)) || // Retired DOIs
        (mb_strpos($doi, '10.1043/0003-3219(') === 0 && !doi_works($doi)) || // Per-email.  The Angle Orthodontist will NEVER do these, since they have <> and [] in them
        (mb_strpos($doi, '10.3316/') === 0 && !doi_works($doi)) || // These do not work - https://search.informit.org/doi/10.3316/aeipt.207729 etc.
        (mb_strpos($doi, '10.1002/was.') === 0 && !doi_works($doi)) || // do's not doi's
        mb_strpos($doi, '10.48550/arxiv') === 0 || // ignore
        preg_match(REGEXP_DOI_ISSN_ONLY, $doi) // Journal landing page
       ) {
        return true;
    }
    return false;
}
