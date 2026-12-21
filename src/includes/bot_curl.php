<?php

declare(strict_types=1);

require_once __DIR__ . '/GadgetDeadline.php';

const BOT_CURL_DEFAULT_MAX_RESPONSE_BYTES = 134217728; // 128 MiB
const BOT_CURL_ALLOWED_PROTOCOLS_USE = CURLPROTO_HTTP | CURLPROTO_HTTPS;
// Redirects stay on HTTP(S). Historical DOI/HDL FTP Location headers are
// handled explicitly in doiTools.php without fetching the FTP resource.
const BOT_CURL_ALLOWED_PROTOCOLS_END = CURLPROTO_HTTP | CURLPROTO_HTTPS;

/**
 * Return true only for globally routable IP addresses.
 * Some DOIs resolve to bogus IP addresses
 */
function bot_curl_ip_is_public(string $ip): bool {
    $packed = @inet_pton($ip);
    if ($packed === false) {
        return false;
    }

    /*
     * Normalize IPv4-mapped IPv6, including:
     *   ::ffff:127.0.0.1
     *   ::ffff:7f00:1
     */
    if (
        mb_strlen($packed, '8bit') === 16 &&
        mb_substr($packed, 0, 10, '8bit') === str_repeat("\0", 10) &&
        mb_substr($packed, 10, 2, '8bit') === "\xff\xff"
    ) {
        $packed = mb_substr($packed, 12, 4, '8bit');
        $ip = inet_ntop($packed);
    }
    if ($ip === false) {
        return false;
    }

    /*
     * RFC 6052's well-known NAT64 prefix 64:ff9b::/96 embeds the IPv4
     * destination in the final 32 bits. FILTER_FLAG_GLOBAL_RANGE classifies
     * the IPv6 prefix itself as global, which can hide a translated private,
     * loopback, link-local, documentation, or multicast IPv4 destination.
     *
     * Apply the normal IPv4 policy to the embedded address before allowing
     * the connection. Public IPv4 destinations remain usable through NAT64.
     */
    if (
        mb_strlen($packed, '8bit') === 16 &&
        mb_substr($packed, 0, 12, '8bit') ===
            "\x00\x64\xff\x9b" . str_repeat("\0", 8)
    ) {
        $embedded_ipv4 = inet_ntop(
            mb_substr($packed, 12, 4, '8bit')
        );
        return $embedded_ipv4 !== false &&
            bot_curl_ip_is_public($embedded_ipv4);
    }

    /*
     * Reject non-global special-purpose ranges such as:
     *   10.0.0.0/8
     *   100.64.0.0/10
     *   127.0.0.0/8
     *   169.254.0.0/16
     *   172.16.0.0/12
     *   192.0.2.0/24
     *   192.168.0.0/16
     *   198.18.0.0/15
     *   198.51.100.0/24
     *   203.0.113.0/24
     *   IPv6 loopback, link-local, ULA, documentation, etc.
     */
    if (
        filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_GLOBAL_RANGE
        ) === false
    ) {
        return false;
    }

    $packed = inet_pton($ip);
    if ($packed === false) {
        return false;
    }

    /*
     * RFC 8215 reserves 64:ff9b:1::/48 for local-use IPv4/IPv6 translation.
     * PHP's FILTER_FLAG_GLOBAL_RANGE currently classifies this prefix as
     * global, but a deployment can route it to an internal translator.
     * Treat the entire local-use translation prefix as non-public.
     */
    if (
        mb_strlen($packed, '8bit') === 16 &&
        mb_substr($packed, 0, 6, '8bit') === "\x00\x64\xff\x9b\x00\x01"
    ) {
        return false;
    }

    /*
     * FILTER_FLAG_GLOBAL_RANGE still accepts multicast,
     * so explicitly reject it.
     */
    if (mb_strlen($packed, '8bit') === 4) {
        // IPv4 multicast: 224.0.0.0/4
        if ((ord($packed[0]) & 0xf0) === 0xe0) {
            return false;
        }
    } else {
        // IPv6 multicast: ff00::/8
        if (ord($packed[0]) === 0xff) {
            return false;
        }
    }

    return true;
}

/**
 * Abort cURL before it sends a request to a private, loopback, link-local,
 * reserved, or otherwise non-public address.
 */
function bot_curl_check_destination(
    CurlHandle $_ch,
    string $destination_ip,
    string $_local_ip,
    int $_destination_port,
    int $_local_port
): int {
    if (!bot_curl_ip_is_public($destination_ip)) {
        bot_debug_log('Blocked cURL request to non-public address: ' . $destination_ip);
        return CURL_PREREQFUNC_ABORT;
    }

    return CURL_PREREQFUNC_OK;
}

/** @return WeakMap<CurlHandle, int> */
function bot_curl_response_limits(): WeakMap {
    static $limits = null;
    if ($limits === null) {
        $limits = new WeakMap();
    }
    return $limits;
}

/** @return WeakMap<CurlHandle, int> */
function bot_curl_transfer_timeouts(): WeakMap {
    static $timeouts = null;
    if ($timeouts === null) {
        $timeouts = new WeakMap();
    }
    return $timeouts;
}

function bot_curl_get_max_response_bytes(CurlHandle $ch): int {
    return bot_curl_response_limits()[$ch] ?? BOT_CURL_DEFAULT_MAX_RESPONSE_BYTES;
}

/** @return WeakMap<CurlHandle, array{caller: string, oversize: null|array{advertised: int, downloaded: int}}> */
function bot_curl_size_limit_log_context(): WeakMap {
    static $context = null;
    if ($context === null) {
        $context = new WeakMap();
    }
    return $context;
}

/**
 * Show a useful destination without exposing credentials, query values,
 * or fragments (which may contain API tokens or private user data).
 */
function bot_curl_loggable_url(string $url): string {
    $parts = parse_url($url);
    if ($parts === false || !isset($parts['scheme'])) {
        return '(unavailable)';
    }
    $scheme = mb_strtolower($parts['scheme']);
    if (!in_array($scheme, ['http', 'https'], true)) {
        return '(non-HTTP URL)';
    }
    // HTTP(S) URLs without a host are malformed, but a valid non-HTTP URL
    // (such as file:///tmp/test) need not contain one.
    if (!isset($parts['host'])) {
        return '(unavailable)';
    }

    $safe = $scheme . '://' . $parts['host'];
    if (isset($parts['port'])) {
        $safe .= ':' . $parts['port'];
    }
    $safe .= $parts['path'] ?? '';
    if (isset($parts['query'])) {
        $keys = [];
        foreach (explode('&', $parts['query']) as $parameter) {
            if (count($keys) === 10) {
                $keys[] = '...';
                break;
            }
            $key = explode('=', $parameter, 2)[0];
            $keys[] = rawurlencode(mb_substr(rawurldecode($key), 0, 40, '8bit')) . '=REDACTED';
        }
        $safe .= '?' . implode('&', $keys);
    }
    // Keep log lines bounded even for malformed or attacker-controlled URLs.
    $safe = str_replace(["\r", "\n"], ['\\r', '\\n'], $safe);
    return mb_strcut(mb_scrub($safe, 'UTF-8'), 0, 1024, 'UTF-8');
}

function bot_curl_size_limit_message(
    int $limit,
    int $advertised,
    int $downloaded,
    string $caller,
    string $url
): string {
    return 'cURL response exceeded configured limit of ' . $limit . ' bytes' .
        ' (advertised=' . $advertised . ', downloaded=' . $downloaded . ')' .
        '; caller=' . $caller . '; url=' . bot_curl_loggable_url($url);
}

/**
 * Handles in this map are the only cURL handles allowed to relax HTTPS
 * certificate checks.  Keeping the exception explicit prevents an ordinary
 * bot_curl_init() caller from accidentally weakening TLS verification.
 *
 * @return WeakMap<CurlHandle, bool>
 */
function bot_curl_legacy_tls_handles(): WeakMap {
    static $handles = null;
    if ($handles === null) {
        $handles = new WeakMap();
    }
    return $handles;
}

function bot_curl_is_legacy_tls_probe(CurlHandle $ch): bool {
    return isset(bot_curl_legacy_tls_handles()[$ch]);
}

/**
 * Return true only for transport failures for which retrying an obsolete
 * HTTPS server with the legacy TLS policy can be useful.
 *
 * DNS, connection, timeout, HTTP, and application failures must not trigger
 * the insecure fallback.
 */
function bot_curl_is_tls_compatibility_error(int $errno): bool {
    return in_array($errno, [
        CURLE_SSL_CONNECT_ERROR,
        CURLE_SSL_CIPHER,
        /*
         * PHP exposes libcurl's certificate-verification failure (error 60)
         * as CURLE_SSL_CACERT. Modern libcurl calls the same error
         * CURLE_PEER_FAILED_VERIFICATION, but that alias is not exposed by
         * every PHP build used by CI and static analysis.
         */
        CURLE_SSL_CACERT,
    ], true);
}

/**
 * @return WeakMap<CurlHandle, array{ok: bool, errno: int, error: string, http_code: int}>
 */
function bot_curl_transfer_results(): WeakMap {
    static $results = null;
    if ($results === null) {
        $results = new WeakMap();
    }
    return $results;
}

/** @return array{ok: bool, errno: int, error: string, http_code: int} */
function bot_curl_last_transfer(CurlHandle $ch): array {
    return bot_curl_transfer_results()[$ch] ?? [
        'ok' => false,
        'errno' => 0,
        'error' => 'cURL transfer has not run',
        'http_code' => 0,
    ];
}

function bot_curl_apply_security_options(CurlHandle $ch): void {
    $options = [
        CURLOPT_PROTOCOLS => BOT_CURL_ALLOWED_PROTOCOLS_USE,
        CURLOPT_REDIR_PROTOCOLS => BOT_CURL_ALLOWED_PROTOCOLS_END,
        CURLOPT_PREREQFUNCTION => 'bot_curl_check_destination',
    ];

    if (bot_curl_is_legacy_tls_probe($ch)) {
        /*
         * This deliberately weak policy exists only for checking historical
         * publisher sites reached after a DOI/HDL resolver has been contacted
         * over verified HTTPS.  It must never be used for doi.org,
         * hdl.handle.net, Crossref, Wikipedia, or other normal bot traffic.
         *
         * The legacy probe is still protected by the protocol restrictions
         * and CURLOPT_PREREQFUNCTION above, so disabling certificate
         * verification does not disable the bot's SSRF protections.
         */
        $options[CURLOPT_SSL_VERIFYPEER] = false;
        $options[CURLOPT_SSL_VERIFYHOST] = 0;
        $options[CURLOPT_SSLVERSION] = CURL_SSLVERSION_TLSv1;
        $options[CURLOPT_SSL_CIPHER_LIST] = 'ALL:@SECLEVEL=0';
        $options[CURLOPT_AUTOREFERER] = false;
    } else {
        /*
         * Re-apply certificate and hostname verification immediately before
         * every normal transfer.  Caller-supplied options therefore cannot
         * accidentally turn HTTPS authentication off.
         */
        $options[CURLOPT_SSL_VERIFYPEER] = true;
        $options[CURLOPT_SSL_VERIFYHOST] = 2;
    }

    if (!curl_setopt_array($ch, $options)) {
        throw new RuntimeException('Unable to apply mandatory cURL security options.');
    }
}

function curl_limit_page_size(CurlHandle $_ch, int $_DE = 0, int $down = 0, int $_UE = 0, int $_Up = 0): int {
    if (GadgetDeadline::expired()) {
        return 1;
    }
    $max_bytes = bot_curl_get_max_response_bytes($_ch);
    // The second progress value is bytes downloaded; the first is the
    // server-advertised total, which may be unknown or inaccurate.
    if ($down > $max_bytes) {
        $context = bot_curl_size_limit_log_context()[$_ch] ?? [
            'caller' => '(unknown)', 'oversize' => null,
        ];
        if ($context['oversize'] === null) {
            $context['oversize'] = [
                'advertised' => $_DE, 'downloaded' => $down,
            ];
            bot_curl_size_limit_log_context()[$_ch] = $context;
        }
        return 1;
    }
    return 0;
}

/**
 * @param float $time
 * @param array<int, int|string|bool|array<int, string>> $ops
 * @param int $max_bytes
 */
function bot_curl_init(float $time, array $ops, int $max_bytes): CurlHandle {
    $ch = curl_init(); // phpcs:ignore
    if ($ch === false) {
        report_error("curl_init failure"); // @codeCoverageIgnore
    }
    // 1 - Global Defaults
    $user_agent = BOT_USER_AGENT;
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_BUFFERSIZE => 524288, // 512kB chunks
        CURLOPT_MAXREDIRS => 20, // No infinite loops for us, 20 for Elsevier and Springer websites
        CURLOPT_USERAGENT => $user_agent,
        CURLOPT_AUTOREFERER => true,
        CURLOPT_REFERER => "https://en.wikipedia.org",
        CURLOPT_COOKIESESSION => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADEROPT => CURLHEADER_UNIFIED,
        CURLOPT_PROGRESSFUNCTION => 'bot_curl_progress_with_gate_heartbeat',
        CURLOPT_NOPROGRESS => false,
        // Enable libcurl's in-memory cookie engine. Cookies remain available
        // to subsequent transfers on this handle without placing shared
        // cookie state inside the web-served source tree.
        CURLOPT_COOKIEFILE => '',
        // 2 - Default Time by ratio
        CURLOPT_TIMEOUT => (int) ceil(BOT_HTTP_TIMEOUT * $time),
        CURLOPT_CONNECTTIMEOUT => (int) ceil(BOT_CONNECTION_TIMEOUT * $time),
    ]);
    // 3 - Specific options and overrides of defaults
    /**
     * Caller-supplied options are restricted by bot_curl_apply_security_options() below.
     * @psalm-suppress TaintedInput
     */
    curl_setopt_array($ch, $ops);
    // 4 - Security restrictions. These must be applied after caller-supplied
    // options so callers cannot accidentally enable unsafe protocols.
    // Some malformed DOI's redirect to file:// URLs
    //
    // CURLOPT_PREREQFUNCTION protects redirected requests and DNS
    // rebinding by inspecting the actual connected destination address.
    bot_curl_apply_security_options($ch);
    if ($max_bytes <= 0) {
        throw new InvalidArgumentException('Maximum cURL response size must be positive.');
    } elseif ($max_bytes > BOT_CURL_DEFAULT_MAX_RESPONSE_BYTES) {
        throw new InvalidArgumentException('Maximum cURL response size is too large.');
    }
    bot_curl_response_limits()[$ch] = $max_bytes;
    $default_ms = 1000 * (int) ceil(BOT_HTTP_TIMEOUT * $time);
    bot_curl_transfer_timeouts()[$ch] = (int) ($ops[CURLOPT_TIMEOUT_MS] ?? (
        isset($ops[CURLOPT_TIMEOUT]) ? 1000 * (int) $ops[CURLOPT_TIMEOUT] : $default_ms
    ));
    return $ch;
}

/**
 * Create the narrowly scoped legacy HTTPS probe used by DOI/HDL checking.
 *
 * Normal callers must use bot_curl_init().  The legacy policy is marked on
 * the handle and is re-applied by bot_curl_exec_withFalse(), so it cannot be
 * obtained merely by passing insecure CURLOPT_* values to bot_curl_init().
 *
 * @param float $time
 * @param array<int, int|string|bool|array<int, string>> $ops
 * @param int $max_bytes
 */
function bot_curl_init_legacy_tls_probe(float $time, array $ops, int $max_bytes): CurlHandle {
    $ch = bot_curl_init($time, $ops, $max_bytes);
    bot_curl_legacy_tls_handles()[$ch] = true;

    // Apply the legacy policy now as well as immediately before execution.
    bot_curl_apply_security_options($ch);

    return $ch;
}

/** Return the remaining time between HTTP requests in microseconds. */
function bot_curl_throttle_delay(
    float $now_seconds,
    float $last_seconds,
    float $minimum_interval_seconds
): int {
    if ($last_seconds <= 0.0 || $minimum_interval_seconds <= 0.0) {
        return 0;
    }

    $remaining_seconds =
        $minimum_interval_seconds -
        ($now_seconds - $last_seconds);

    if ($remaining_seconds <= 0.0) {
        return 0;
    }

    return min(
        (int) ceil($remaining_seconds * 1_000_000),
        (int) ceil($minimum_interval_seconds * 1_000_000)
    );
}

function bot_curl_exec(CurlHandle $ch): string {
    $result = bot_curl_exec_withFalse($ch);
    return $result === false ? '' : (string) $result;
}

/** Renew any active admission/large-job leases from common cURL hooks. */
function bot_curl_gate_heartbeat(): void {
    if (function_exists('big_jobs_maybe_heartbeat')) {
        big_jobs_maybe_heartbeat();
    }
    if (function_exists('big_run_maybe_heartbeat_current')) {
        big_run_maybe_heartbeat_current();
    }
}

/**
 * Preserve the mandatory response-size guard while also refreshing request
 * leases from libcurl's progress callback during long or stalled transfers.
 */
function bot_curl_progress_with_gate_heartbeat(
    CurlHandle $ch,
    int $download_size = 0,
    int $downloaded = 0,
    int $upload_size = 0,
    int $uploaded = 0
): int {
    bot_curl_gate_heartbeat();
    return curl_limit_page_size(
        $ch,
        $download_size,
        $downloaded,
        $upload_size,
        $uploaded
    );
}

function bot_curl_exec_withFalse(CurlHandle $ch): string|bool {
    // Capture the real caller before entering libcurl; a progress callback's
    // stack cannot identify the PHP code that initiated this transfer.
    $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3);
    $index = ($trace[1]['function'] ?? '') === 'bot_curl_exec' ? 1 : 0;
    $site = $trace[$index] ?? [];
    $owner = $trace[$index + 1] ?? [];
    $file = $site['file'] ?? '(unknown)';
    $root = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR;
    if (str_starts_with($file, $root)) {
        $file = mb_substr($file, mb_strlen($root, '8bit'), null, '8bit');
    }
    $function = ($owner['class'] ?? '') . ($owner['type'] ?? '') .
        ($owner['function'] ?? '{main}');
    bot_curl_size_limit_log_context()[$ch] = [
        'caller' => $file . ':' . ($site['line'] ?? 0) . ' ' . $function,
        'oversize' => null,
    ];

    bot_curl_gate_heartbeat();
    if (bot_curl_is_legacy_tls_probe($ch)) {
        /*
         * An unauthenticated legacy HTTPS endpoint should receive as little
         * ambient state as possible.  In particular, do not disclose the
         * current Wikipedia page through the Referer header. PHP's cURL type
         * contract requires a non-empty CURLOPT_REFERER string, so use the
         * generic Wikipedia origin rather than the current article URL.
         */
        curl_setopt($ch, CURLOPT_REFERER, 'https://en.wikipedia.org/');
    } else {
        /*
         * Keep the page-specific Wikipedia Referer for normal authenticated
         * HTTPS requests. Wikipedia page titles and URLs are public
         * information, so this does not expose private application state.
         *
         * Using the actual public page also gives outbound requests a variety
         * of legitimate Referer values instead of making every Citation Bot
         * request appear to come from one identical synthetic URL. Some
         * upstream services use request metadata when classifying automated
         * traffic, and this variation helps reduce false-positive blocking.
         */
        $last_title = Page::get_last_title();
        if ($last_title === '') {
            $referer_url = WIKI_ROOT;
        } else {
            $referer_url = WIKI_ROOT . '?title=' . urlencode(str_replace(' ', '_', $last_title));
        }
        if ($referer_url === '') {
            $referer_url = 'https://en.wikipedia.org/';
        }
        curl_setopt($ch, CURLOPT_REFERER, $referer_url);
    }

    // Re-assert either the strict or explicitly marked legacy policy.
    bot_curl_apply_security_options($ch);

    // Recompute at execution time because many API clients reuse a handle.
    $configured_ms = bot_curl_transfer_timeouts()[$ch] ?? 0;
    $bounded_ms = GadgetDeadline::timeoutMs($configured_ms);
    if ($bounded_ms !== $configured_ms && !curl_setopt($ch, CURLOPT_TIMEOUT_MS, $bounded_ms)) {
        throw new RuntimeException('Cannot apply gadget transfer deadline');
    }
    $result = @curl_exec($ch);  // phpcs:ignore
    GadgetDeadline::check();
    $size_context = bot_curl_size_limit_log_context()[$ch];
    if ($size_context['oversize'] !== null && !str_contains((string) $size_context['caller'], 'get_headers_array')) {
        // The effective URL is reliable after the transfer (also after a
        // redirect or progress-callback abort), unlike during a callback.
        bot_debug_log(bot_curl_size_limit_message(
            bot_curl_get_max_response_bytes($ch),
            $size_context['oversize']['advertised'],
            $size_context['oversize']['downloaded'],
            $size_context['caller'],
            (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL)
        ));
    }
    bot_curl_gate_heartbeat();
    bot_curl_transfer_results()[$ch] = [
        'ok' => $result !== false,
        'errno' => curl_errno($ch),
        'error' => curl_error($ch),
        'http_code' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
    ];
    return $result;
}
