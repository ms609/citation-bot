<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/constants.php'; // @codeCoverageIgnoreStart
require_once dirname(__DIR__) . '/Template.php';
require_once dirname(__DIR__) . '/URLtools.php';
require_once dirname(__DIR__) . '/miscTools.php'; // @codeCoverageIgnoreEnd
require_once dirname(__DIR__) . '/RegularFileIdentity.php';

const MAGIC_STRING_URLS = 'CITATION_BOT_PLACEHOLDER_URL_POINTER_';
const CITOID_ZOTERO = "https://en.wikipedia.org/api/rest_v1/data/citation/zotero/";
const THESIS_TYPES = ['PhD', 'MS', 'MA', 'MFA', 'MBA', 'EdD', 'BSN', 'DMin', 'DDiv'];
const BAD_URL_STATUS = ['usurped', 'unfit', 'dead', 'deviated'];

/**
 * @param array<string> $_ids
 * @param array<Template> &$templates
 */
function query_url_api(array $_ids, array &$templates): void { // Pointer to save memory
    Zotero::query_url_api_class($templates);
}

final class Zotero {
    private const int ZOTERO_GIVE_UP = 5;
    private const int ZOTERO_SKIPS = 100;
    private const int ZOTERO_BASE_DELAY_MICROSECONDS = 100000;
    private const int ZOTERO_MAX_DELAY_MICROSECONDS = 10000000;
    private const string ERROR_DONE = 'ERROR_DONE';
    private static int $zotero_announced = 0;
    private static CurlHandle $zotero_ch;
    private static int $zotero_failures_count = 0;
    private static int $zotero_retry_after_microseconds = 0;

    /**
     * @codeCoverageIgnore
     */
    private function __construct() {
        // This is a static class
    }

    public static function create_ch_zotero(): void {
        static $is_setup = false;
        if ($is_setup) {
            return;
        }
        $is_setup = true;
        $time = (float) run_type_mods(1, 3, 3, 3, 3);
        self::$zotero_ch = bot_curl_init($time, [
            CURLOPT_URL => CITOID_ZOTERO,
            CURLOPT_HTTPHEADER => ['accept: application/json; charset=utf-8', 'Accept-Language: en-US,en,en-GB,en-CA', 'Cache-Control: no-cache, must-revalidate'],
        ], 8 * 1024 * 1024);
    }

    public static function block_zotero(): void {
        self::$zotero_failures_count = 1000000;
        self::$zotero_retry_after_microseconds = 0;
    }

    public static function unblock_zotero(): void {
        self::$zotero_failures_count = 0;
        self::$zotero_retry_after_microseconds = 0;
    }

    public static function retry_delay_microseconds(int $failure_count): int {
        $bounded_failure_count = min(max($failure_count, 0), 9);
        return self::ZOTERO_BASE_DELAY_MICROSECONDS * (1 + $bounded_failure_count);
    }

    /**
     * Work around https://phabricator.wikimedia.org/T413651 without changing
     * the URL authority, where percent-encoded hyphens make a host invalid.
     */
    public static function encode_url_for_zotero(string $url): string {
        if (preg_match('~^(https?://[^/?#]+)(.*)$~i', $url, $matches) === 1) {
            return urlencode($matches[1]) . str_replace('-', '%2D', urlencode($matches[2]));
        }
        return urlencode($url);
    }

    private static function normalize_zotero_result(stdClass $result, string $url): bool {
        $scalar_fields = [
            'title',
            'publicationTitle',
            'bookTitle',
            'subject',
            'caseName',
            'nameOfAct',
            'DOI',
            'extra',
            'date',
            'ISBN',
            'issue',
            'pages',
            'itemType',
            'publisher',
            'volume',
            'series',
            'rights',
            'university',
            'thesisType',
        ];
        foreach ($scalar_fields as $field) {
            if (!isset($result->{$field})) {
                continue;
            }
            if (!is_scalar($result->{$field})) {
                report_warning("Malformed Zotero response field '" . $field . "' for URL " . echoable($url));
                return false;
            }
            $result->{$field} = (string) $result->{$field};
        }

        if (isset($result->identifiers)) {
            if (!is_object($result->identifiers)) {
                report_warning("Malformed Zotero response field 'identifiers' for URL " . echoable($url));
                return false;
            }
            if (isset($result->identifiers->doi)) {
                if (!is_scalar($result->identifiers->doi)) {
                    report_warning("Malformed Zotero response field 'identifiers.doi' for URL " . echoable($url));
                    return false;
                }
                $result->identifiers->doi = (string) $result->identifiers->doi;
            }
        }

        if (isset($result->author)) {
            if (!is_array($result->author)) {
                report_warning("Malformed Zotero response field 'author' for URL " . echoable($url));
                return false;
            }
            foreach ($result->author as $author_index => $author) {
                if (!is_array($author)) {
                    report_warning("Malformed Zotero response author entry for URL " . echoable($url));
                    return false;
                }
                foreach ($author as $name_index => $name_part) {
                    if (!is_scalar($name_part)) {
                        report_warning("Malformed Zotero response author name for URL " . echoable($url));
                        return false;
                    }
                    $result->author[$author_index][$name_index] = (string) $name_part;
                }
                if (array_any($result->author[$author_index], is_serialized_creator_placeholder(...))) {
                    unset($result->author[$author_index]);
                }
            }
            $result->author = array_values($result->author);
        }

        if (isset($result->creators)) {
            if (!is_array($result->creators)) {
                report_warning("Malformed Zotero response field 'creators' for URL " . echoable($url));
                return false;
            }
            foreach ($result->creators as $creator_index => $creator) {
                if (!is_object($creator)) {
                    report_warning("Malformed Zotero response creator entry for URL " . echoable($url));
                    return false;
                }
                foreach (['creatorType', 'firstName', 'lastName', 'name'] as $field) {
                    if (isset($creator->{$field})) {
                        if (!is_scalar($creator->{$field})) {
                            report_warning("Malformed Zotero response creator field '" . $field . "' for URL " . echoable($url));
                            return false;
                        }
                        $creator->{$field} = (string) $creator->{$field};
                    }
                }
                if (is_serialized_creator_placeholder($creator->name ?? '') ||
                    is_serialized_creator_placeholder($creator->firstName ?? '') ||
                    is_serialized_creator_placeholder($creator->lastName ?? '')) {
                    unset($result->creators[$creator_index]);
                }
            }
            $result->creators = array_values($result->creators);
        }

        return true;
    }

    /**
     * Some websites list the site or publication name as the only "author"
     * (e.g. Citoid reports "Fun N' Taste" as the sole creator of funntaste.com).
     * Such names are not people and must not be added as authors. Returns true
     * when the given creator name matches the publication title, book title, or
     * the URL host.
     */
    private static function creator_is_site_name(string $name, string $url, object $result): bool {
        $name = mb_trim($name);
        foreach (['publicationTitle', 'bookTitle'] as $field) {
            if (isset($result->{$field}) && str_i_same(normalize_unicode_nfc($name), normalize_unicode_nfc((string) $result->{$field}))) {
                return true;
            }
        }
        if (preg_match('~^https?://([^/]+)~', $url, $hostname) === 1) {
            $hostname = str_ireplace('www.', '', (string) $hostname[1]);
            if (str_i_same($name, $hostname)) {
                return true;
            }
        }
        return false;
    }

    private static function original_url_is_unusable(Template $template): bool {
        $status = mb_strtolower($template->get_without_comments_and_placeholders('url-status'));
        if ($status !== '') {
            return in_array($status, BAD_URL_STATUS, true);
        }

        // Preserve explicitly provided legacy statuses until normal citation
        // tidying has converted them to url-status.
        if ($template->get_without_comments_and_placeholders('dead-url') !== '' ||
            $template->get_without_comments_and_placeholders('deadurl') !== '') {
            return false;
        }

        // CS1 defaults an archived URL to dead when url-status is absent or
        // empty (Template:Citation Style documentation/url). Do not infer
        // this for chapter-url alone or for malformed archive links.
        if ($template->get_without_comments_and_placeholders('url') === '') {
            return false;
        }
        foreach (['archive-url', 'archiveurl'] as $param) {
            if (archive_url_valid($template->get_without_comments_and_placeholders($param))) {
                return true;
            }
        }
        return false;
    }

    public static function verify_cnn_byline(Template $template): void {
        $url = $template->get3('url');
        if (self::original_url_is_unusable($template) ||
            $url !== $template->get_without_comments_and_placeholders('url') ||
            preg_match(REGEXP_IS_URL, $url) !== 1
        ) {
            return;
        }

        $items = ExternalApiResponseGuard::decodeJson(self::zotero_request($url));
        if (is_array($items) && count($items) === 1 && ($items[0] ?? null) instanceof stdClass &&
            self::normalize_zotero_result($items[0], $url)
        ) {
            self::apply_verified_cnn_byline($template, $items[0], $url);
        }
    }

    private static function apply_verified_cnn_byline(Template $template, stdClass $result, string $url): void {
        $slots = $template->cnn_byline_slots();
        if ($slots === [] || ($result->itemType ?? '') !== 'newspaperArticle' ||
            !is_string($result->url ?? null) || !isset($result->title) ||
            !citation_urls_equivalent($template->get('url'), $url) ||
            !citation_urls_equivalent($result->url, $url) ||
            !str_i_same(normalize_unicode_nfc(mb_trim($result->title)), normalize_unicode_nfc(mb_trim($template->get('title'))))
        ) {
            return;
        }

        $slot = 0;
        foreach ($result->creators ?? [] as $creator) {
            if (($creator->creatorType ?? '') !== 'author') {
                continue;
            }
            ++$slot;
            $name = mb_trim($creator->name ?? '');
            $last = mb_trim($creator->lastName ?? '');
            if (isset($result->author) && array_values(array_filter($result->author[$slot - 1] ?? [], static fn (string $part): bool => mb_trim($part) !== '')) !== ['CNN']) {
                continue;
            }
            if (mb_trim($creator->firstName ?? '') === '' &&
                (($name === 'CNN' && in_array($last, ['', 'CNN'], true)) ||
                    ($name === '' && $last === 'CNN' && in_array($creator->fieldMode ?? null, [1, '1'], true)))
            ) {
                $template->use_verified_cnn_byline($slot);
            }
        }
    }

    private static function record_zotero_failure(): void {
        self::$zotero_failures_count += 1;
        if (self::$zotero_failures_count > self::ZOTERO_GIVE_UP) {
            report_warning("Giving up on URL expansion for a while");
            self::$zotero_failures_count += self::ZOTERO_SKIPS;
        }
    }

    /**
     * @param array<Template> &$templates
     */
    public static function query_url_api_class(array &$templates): void { // Pointer to save memory
        foreach ($templates as $template) {
            if (preg_match('~pii/(S\d{16})(?:|\/|\?|\:|\&|\;)$~i', $template->get('url'), $matches)) { // PII
                if ($template->blank('doi')) {
                    $doi = get_doi_from_pii($matches[1]);
                    if (doi_works($doi)) {
                        $template->add_if_new('doi', $doi);
                    }
                }
                unset($doi, $matches);
            }
        }

        if (!SLOW_MODE) {
            return; // @codeCoverageIgnore
        }

        self::$zotero_announced = 1;
        foreach ($templates as $template) {
            $doi = $template->get('doi');
            if (!doi_active($doi)) { // Do not expand if DOI works with CrossRef
                self::expand_by_zotero($template);
            }
            foreach (['biorxiv', 'medrxiv'] as $preprint_param) {
                $preprint_id = $template->get($preprint_param);
                if ($preprint_id === '') {
                    continue;
                }
                $preprint_doi = rxiv_doi_from_id($preprint_id);
                if (!rxiv_id_valid($preprint_doi, $preprint_param)) {
                    continue;
                }
                if ($template->blank('doi')) {
                    $template->add_if_new('doi', $preprint_doi);
                    expand_by_doi($template, true); // this data is better than zotero
                } elseif (mb_strstr($template->get('doi'), '10.1101') === false && mb_strstr($template->get('doi'), '10.64898') === false) {
                    expand_doi_with_dx($template, $preprint_doi, $doi);  // dx data is better than zotero
                    self::expand_by_zotero($template, 'https://dx.doi.org/' . $preprint_doi); // Rare case there is a different DOI
                }
            }
            $doi = $template->get('doi'); // might have changed
            if (!doi_active($doi)) {
                // CiteSeerX is deliberately not expanded: expand_by_zotero() skips CiteSeerX URLs and
                // add_if_new() no longer adds citeseerx.  A branch for it used to live here, but its URL had
                // a leading space, so it failed the URL check and never did anything.
                //  Has a CAPTCHA -- if ($template->has('jfm'))
                //  Has a CAPTCHA -- if ($template->has('zbl'))
                //  Do NOT do MR -- it is a review not the article itself. Note that html does have doi, but do not use it.
                if ($template->has('hdl')) {
                    self::expand_by_zotero($template, 'https://hdl.handle.net/' . $template->get('hdl'));
                }
                if ($template->has('osti')) {
                    self::expand_by_zotero($template, 'https://www.osti.gov/biblio/' . $template->get('osti'));
                }
                if ($template->has('rfc') && rfc_citation_identity_agrees($template, $template->get('rfc'), true)) {
                    self::expand_by_zotero($template, 'https://www.rfc-editor.org/rfc/rfc' . $template->get('rfc') . '.html', require_title_match: true);
                }
                if ($template->has('ssrn')) {
                    // Progressive backoff before SSRN Zotero calls to prevent rate limiting
                    static $ssrn_calls = 0;
                    $ssrn_calls++;
                    GadgetDeadline::pause($ssrn_calls <= 1 ? 2 : 5);
                    // Attempt Zotero expansion with retries if no metadata received
                    for ($attempt = 0; $attempt < 3; $attempt++) {
                        if ($attempt > 0) {
                            GadgetDeadline::pause($attempt === 1 ? 2 : 5);
                        }
                        self::expand_by_zotero($template, 'https://papers.ssrn.com/sol3/papers.cfm?abstract_id=' . $template->get('ssrn'));
                        if ($template->has('title')) {
                            break;
                        }
                    }
                    if (!$template->has('title')) {
                        report_warning("SSRN metadata not available from Citoid for abstract_id=" . echoable($template->get('ssrn')));
                    }
                }
            }
            $doi = $template->get('doi'); // might have changed
            if (doi_works($doi)) {
                if (!doi_active($doi) && !preg_match(REGEXP_DOI_ISSN_ONLY, $doi)) {
                    self::expand_by_zotero($template, 'https://dx.doi.org/' . $doi);  // DOIs without meta-data
                }
                if ($template->blank('title') && mb_stripos($doi, "10.1023/A:") === 0) {
                    self::expand_by_zotero($template, 'https://link.springer.com/article/' . $doi); // DOIs without title meta-data
                }
            }
        }
    }

    /**
     * Check that the locked descriptor is still the intended private regular file.
     * This detects symlink swaps and inode replacement before each check.
     *
     * @param resource $handle
     * Filesystem state can change between calls (inode replacement).
     * @phpstan-impure
     */
    private static function citoid_lock_file_matches_path($handle, string $path): bool {
        $open_file = @fstat($handle);
        clearstatcache(true, $path);
        $named_file = @lstat($path);
        if ($open_file === false || $named_file === false) {
            return false;
        }
        if (!citation_bot_regular_file_identity_matches($open_file, $named_file) ||
            // Keep production validation consistent with offline mutex tools.
            ($open_file['mode'] & 0022) !== 0 ||
            ($named_file['mode'] & 0022) !== 0 ||
            $open_file['nlink'] !== 1) {
            return false;
        }
        return !function_exists('posix_geteuid') || $open_file['uid'] === posix_geteuid();
    }

    /**
     * Read process-local config before FastCGI/SAPI config. PHP-FPM may prefer
     * SAPI variables in getenv() even after an env.php putenv() assignment.
     * Preserve empty string values: an explicit empty path must fail closed.
     *
     * @phpstan-impure
     */
    private static function citoid_config_value(string $name): string|false {
        // PHP-FPM/FastCGI can prefer a SAPI-supplied value over putenv().
        // An explicit env.php assignment should take precedence, including ''.
        $local = getenv($name, true);
        return $local !== false ? $local : getenv($name);
    }

    private static function citoid_is_local_directory(string $directory): bool {
        return str_starts_with($directory, '/') &&
            !str_starts_with($directory, '//') &&
            !str_contains($directory, '\\') &&
            preg_match('~[\x00-\x1f\x7f]~', $directory) === 0 &&
            preg_match('~(?:\A|/)\.\.?(?:/|\z)~', $directory) === 0;
    }

    /**
     * Validate absolute directory syntax before checking ownership and inode identity.
     *
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     */
    private static function citoid_validated_local_directory(string $directory): ?string {
        return self::citoid_is_local_directory($directory) ? $directory : null;
    }

    /**
     * The fixed environment key is deployment configuration, not request data.
     * False means absent; null means configured but invalid. Keep them distinct
     * so an invalid shared mount can never authorize a local fallback.
     * Ownership, inode and namespace checks still run before file operations.
     *
     * @phpstan-impure
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     */
    private static function citoid_configured_rate_limit_directory(): string|false|null {
        $configured = self::citoid_config_value('CITOID_RATE_LIMIT_DIR');
        if ($configured === false) {
            return false;
        }
        return self::citoid_is_local_directory($configured) ? $configured : null;
    }

    /**
     * Resolve the explicit rate-limit lock namespace; never infer topology.
     *
     * @phpstan-impure
     */
    private static function citoid_rate_limit_directory(?string $directory = null): ?string {
        if ($directory !== null) {
            return $directory; // Test-only override, not used by production calls.
        }
        $configured = self::citoid_configured_rate_limit_directory();
        if ($configured !== false) {
            return $configured;
        }
        if (self::citoid_config_value('CITOID_ALLOW_LOCAL_FALLBACK') === '1') {
            return sys_get_temp_dir() . '/citation-bot-citoid-rate-limit';
        }
        return null; // Missing configuration must never imply local-only use.
    }

    /**
     * Read a completed timestamp record. rate.lock is the stable flock mutex;
     * rate.state is atomically replaced while that mutex is held. Until the
     * first state publication, accept the old in-lock timestamp for upgrades.
     *
     * @param resource $lock
     * @return array{float, bool}|false Timestamp and full-cooldown-required flag.
     * @phpstan-impure
     */
    private static function citoid_read_state($lock, string $directory): array|false {
        $path = $directory . '/rate.state';
        clearstatcache(true, $path);
        $named = @lstat($path);
        if ($named === false) {
            // No published state is ambiguous: it may be a new/legacy install
            // or a previously published state that disappeared. Always wait a
            // full interval before publishing, even if the legacy value is old.
            // An interrupted legacy truncate is treated as empty.
            rewind($lock);
            $raw = stream_get_contents($lock, 65);
            if ($raw === false || mb_strlen($raw, '8bit') > 64) {
                return false;
            }
            $raw = mb_trim($raw);
            if ($raw === '') {
                return [0.0, true];
            }
            $stamp = (float) $raw;
            if (!is_numeric($raw) || !is_finite($stamp) || $stamp <= 0.0) {
                return false;
            }
            // Unlike rate.state, legacy content has no checksum to confirm
            // that a future timestamp reflects a wall-clock rollback.
            if ($stamp > microtime(true)) {
                return false;
            }
            return [$stamp, true];
        }
        if (($named['mode'] & 0170000) !== 0100000 || $named['nlink'] !== 1 ||
            ($named['mode'] & 0077) !== 0 ||
            (function_exists('posix_geteuid') && $named['uid'] !== posix_geteuid())) {
            return false;
        }
        $state = @fopen($path, 'rb');
        if ($state === false) {
            return false;
        }
        try {
            if (!self::citoid_lock_file_matches_path($state, $path)) {
                return false;
            }
            $raw = @stream_get_contents($state, 65);
            if ($raw === false || mb_strlen($raw, '8bit') > 64 ||
                preg_match('~^CB1\|([0-9]{10,12}\.[0-9]{6})\|([0-9a-f]{16})\n$~D', $raw, $match) !== 1 ||
                !hash_equals(mb_substr(hash('sha256', $match[1]), 0, 16, '8bit'), $match[2])) {
                return false;
            }
            $stamp = (float) $match[1];
            return is_finite($stamp) && $stamp > 0.0 ? [$stamp, false] : false;
        } finally {
            fclose($state);
        }
    }

    /**
     * Require an administrator-provisioned marker for configured shared locks.
     * Its absence detects many missing-mount cases where a local directory
     * already exists at the expected path. It cannot prove cross-host flock.
     *
     * @phpstan-impure
     */
    private static function citoid_namespace_matches(string $directory, string $expected): bool {
        if (preg_match('~\A[0-9a-f]{32}\z~D', $expected) !== 1) {
            return false;
        }
        $path = $directory . '/rate.namespace';
        clearstatcache(true, $path);
        $named = @lstat($path);
        if ($named === false || ($named['mode'] & 0170000) !== 0100000 ||
            ($named['mode'] & 0077) !== 0 || $named['nlink'] !== 1 || $named['size'] !== 39 ||
            (function_exists('posix_geteuid') && $named['uid'] !== posix_geteuid())) {
            return false;
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        try {
            if (!self::citoid_lock_file_matches_path($handle, $path)) {
                return false;
            }
            $contents = @stream_get_contents($handle, 65);
            clearstatcache(true, $path);
            $after = @lstat($path);
            return $contents === 'CBNS1|' . $expected . "\n" &&
                $after !== false && ($after['mode'] & 0077) === 0 &&
                self::citoid_lock_file_matches_path($handle, $path);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Verify an opened directory still names the same private inode.
     * A directory descriptor also lets us sync rename metadata after publish.
     *
     * @param resource $handle
     * @phpstan-impure
     */
    private static function citoid_directory_matches_path($handle, string $directory): bool {
        $opened = @fstat($handle);
        clearstatcache(true, $directory);
        $named = @lstat($directory);
        if ($opened === false || $named === false) {
            return false;
        }
        if (($opened['mode'] & 0170000) !== 0040000 ||
            ($named['mode'] & 0170000) !== 0040000 ||
            ($named['mode'] & 0077) !== 0 || ($opened['mode'] & 0077) !== 0 ||
            $opened['dev'] !== $named['dev'] || $opened['ino'] !== $named['ino']) {
            return false;
        }
        return !function_exists('posix_geteuid') ||
            ($opened['uid'] === posix_geteuid() && $named['uid'] === posix_geteuid());
    }

    /**
     * Do not replace a directory, symlink or an untrusted published state.
     * @phpstan-impure
     */
    private static function citoid_state_target_safe(string $path): bool {
        clearstatcache(true, $path);
        $named = @lstat($path);
        if ($named === false) {
            return !file_exists($path) && !is_link($path);
        }
        return ($named['mode'] & 0170000) === 0100000 &&
            ($named['mode'] & 0077) === 0 && $named['nlink'] === 1 &&
            (!function_exists('posix_geteuid') || $named['uid'] === posix_geteuid());
    }

    /**
     * Publish a complete state record without changing the stable lock inode.
     * The file is synced and closed before rename; directory fsync makes the
     * rename durable where the filesystem supports that guarantee.
     * Unsupported directory fsync fails closed, even after visible publication.
     *
     * @param resource $lock
     * @phpstan-impure
     */
    private static function citoid_commit_state($lock, string $lock_path, string $directory): bool {
        $directory_handle = @fopen($directory, 'rb');
        if ($directory_handle === false) {
            return false;
        }
        $temporary_path = null;
        try {
            if (!self::citoid_directory_matches_path($directory_handle, $directory) ||
                !self::citoid_lock_file_matches_path($lock, $lock_path)) {
                return false;
            }
            try {
                $temporary_path = $directory . '/rate.pending.' . bin2hex(random_bytes(12));
            } catch (Throwable) {
                return false;
            }
            $pending = @fopen($temporary_path, 'x+b');
            if ($pending === false) {
                return false;
            }
            $write_ok = false;
            try {
                $stamp = sprintf('%.6F', microtime(true));
                $payload = 'CB1|' . $stamp . '|' . mb_substr(hash('sha256', $stamp), 0, 16, '8bit') . "\n";
                if (!@chmod($temporary_path, 0600) ||
                    !self::citoid_lock_file_matches_path($pending, $temporary_path)) {
                    return false;
                }
                $length = mb_strlen($payload, '8bit');
                $offset = 0;
                while ($offset < $length) {
                    $written = @fwrite($pending, mb_substr($payload, $offset, null, '8bit'));
                    if ($written === false || $written === 0) {
                        return false;
                    }
                    $offset += $written;
                }
                $write_ok = @fflush($pending) && @fsync($pending);
            } finally {
                $write_ok = @fclose($pending) && $write_ok;
            }
            if (!$write_ok ||
                !self::citoid_lock_file_matches_path($lock, $lock_path) ||
                !self::citoid_directory_matches_path($directory_handle, $directory) ||
                !self::citoid_state_target_safe($directory . '/rate.state')) {
                return false;
            }
            if (!@rename($temporary_path, $directory . '/rate.state')) {
                return false;
            }
            // fsync() on a directory is supported by the target Linux runtime.
            // If it fails, the record may be visible but admission must fail.
            $durable = @fsync($directory_handle) &&
                self::citoid_directory_matches_path($directory_handle, $directory) &&
                self::citoid_lock_file_matches_path($lock, $lock_path);
        } finally {
            if ($temporary_path !== null) {
                // Unlink only our unique pending pathname (rename removed it on success).
                @unlink($temporary_path);
            }
            $directory_closed = @fclose($directory_handle);
        }
        return $durable && $directory_closed;
    }

    /**
     * Pace the Citoid request budget, failing closed if coordination is unsafe.
     * All replicas must use the SAME shared, flock-capable lock directory.
     * The local temp directory is allowed only by explicit opt-in on one instance.
     * The optional directory/timeout arguments are for isolated regression tests.
     *
     * @param-out string|null $failure_reason
     * @phpstan-impure
     */
    private static function throttle_citoid_requests(
        ?string $directory = null,
        ?float $lock_timeout_seconds = null,
        ?string &$failure_reason = null
    ): bool {
        $failure_reason = null;
        // Never create an implicit local mutex if the configured directory
        // is absent. Creation is permitted only for explicitly opted-in
        // single-instance fallback, not a test-only directory override.
        $configured = $directory === null &&
            self::citoid_config_value('CITOID_RATE_LIMIT_DIR') !== false;
        $namespace_id = $configured ? self::citoid_config_value('CITOID_RATE_LIMIT_NAMESPACE_ID') : '';
        // Resolve absent configuration once; every later check receives a string.
        if ($namespace_id === false) {
            $failure_reason = 'namespace-invalid';
            return false;
        }
        $allow_local_creation = $directory === null &&
            self::citoid_config_value('CITOID_RATE_LIMIT_DIR') === false &&
            self::citoid_config_value('CITOID_ALLOW_LOCAL_FALLBACK') === '1';
        $directory = self::citoid_rate_limit_directory($directory);
        // Use a local absolute path, never a caller-relative lock namespace.
        if ($directory === null) {
            $failure_reason = $configured ? 'configuration-invalid' : 'configuration-missing';
            return false;
        }
        $directory = self::citoid_validated_local_directory($directory);
        if ($directory === null) {
            $failure_reason = 'configuration-invalid';
            return false;
        }
        $timeout = $lock_timeout_seconds ?? 15.0;
        if (!is_finite($timeout) || $timeout < 0.0 || $timeout > 60.0) {
            $failure_reason = 'timeout-invalid';
            return false;
        }
        if (!is_dir($directory)) {
            if (!$allow_local_creation) {
                $failure_reason = 'directory-unavailable';
                return false;
            }
            // A concurrent initializer may have created it already.
            if (!@mkdir($directory, 0700)) {
                clearstatcache(true, $directory);
                if (!is_dir($directory)) {
                    $failure_reason = 'directory-unavailable';
                    return false;
                }
            }
        }
        // Shared deployments must not resolve aliases to different mutex paths.
        // Preserve the existing local-fallback behavior.
        if ($configured && realpath($directory) !== $directory) {
            $failure_reason = 'configuration-invalid';
            return false;
        }
        clearstatcache(true, $directory);
        $dir_stat = @lstat($directory);
        if ($dir_stat === false || ($dir_stat['mode'] & 0170000) !== 0040000 ||
            ($dir_stat['mode'] & 0077) !== 0 ||
            (function_exists('posix_geteuid') && $dir_stat['uid'] !== posix_geteuid())) {
            $failure_reason = 'directory-unsafe';
            return false;
        }
        // The configured namespace must be provisioned on the intended mount.
        // An existing directory alone is insufficient: a missing mount can
        // expose an unrelated directory with the same absolute pathname.
        if ($configured && !self::citoid_namespace_matches($directory, $namespace_id)) {
            $failure_reason = 'namespace-invalid';
            return false;
        }
        $lock_path = $directory . '/rate.lock';
        if (is_link($lock_path)) {
            $failure_reason = 'lock-unavailable';
            return false;
        }
        // A missing mutex on a configured shared mount is a deployment error:
        // c+ would silently create a different inode on a disconnected host.
        // Only explicit single-instance fallback and test overrides create it.
        $lock = @fopen($lock_path, $configured ? 'r+b' : 'c+');
        if ($lock === false) {
            $failure_reason = 'lock-unavailable';
            return false;
        }
        $locked = false;
        try {
            // A blocking flock can hang an entire PHP/ParaTest worker. Bound
            // acquisition using a monotonic timer, not the adjustable wall clock.
            $deadline = hrtime(true) + (int) ceil($timeout * 1000000000.0);
            do {
                if (@flock($lock, LOCK_EX | LOCK_NB)) {
                    $locked = true;
                    break;
                }
                // Bound each poll by the remaining monotonic acquisition
                // budget. A zero timeout still performs one nonblocking try.
                $remaining = $deadline - hrtime(true);
                if ($remaining <= 0) {
                    $failure_reason = 'lock-timeout';
                    return false;
                }
                GadgetDeadline::pauseMicros((int) min(50000, max(1, ceil($remaining / 1000.0))));
            } while (true);
            if (!self::citoid_lock_file_matches_path($lock, $lock_path)) {
                $failure_reason = 'lock-integrity';
                return false;
            }
            if ($configured && !self::citoid_namespace_matches($directory, $namespace_id)) {
                $failure_reason = 'namespace-invalid';
                return false;
            }
            // Keep validating the existing checksummed/legacy state, but never
            // use a timestamp from another host to decide how long to wait.
            // A fast peer clock can otherwise allow admissions less than one
            // real second apart. Hold the common mutex for a full monotonic
            // second on EVERY admission, including after idle periods.
            if (self::citoid_read_state($lock, $directory) === false) {
                $failure_reason = 'state-invalid';
                return false;
            }
            // hrtime() is local monotonic elapsed time, not a shared epoch.
            // Because the exclusive lock spans this entire delay, peer wall
            // clocks cannot shorten the global admission interval. Repeat
            // after interrupted sleeps until the whole second has elapsed.
            $deadline = hrtime(true) + 1000000000;
            $remaining = $deadline - hrtime(true);
            while ($remaining > 0) {
                GadgetDeadline::pauseMicros((int) min(1000000, max(1, ceil($remaining / 1000.0))));
                $remaining = $deadline - hrtime(true);
            }
            if (!self::citoid_lock_file_matches_path($lock, $lock_path)) {
                $failure_reason = 'lock-integrity';
                return false;
            }
            if ($configured && !self::citoid_namespace_matches($directory, $namespace_id)) {
                $failure_reason = 'namespace-invalid';
                return false;
            }
            if (!self::citoid_commit_state($lock, $lock_path, $directory)) {
                $failure_reason = 'publication-failed';
                return false;
            }
            return true;
        } finally {
            if ($locked) {
                flock($lock, LOCK_UN);
            }
            fclose($lock);
        }
    }

    /**
     * Both the initial attempt and retry use this identical admission gate.
     * The test-only directory argument permits transport-free regression tests.
     *
     * @param callable():string $dispatch
     * @param-out string|null $failure_reason
     * @phpstan-impure
     */
    private static function citoid_guarded_send(
        callable $dispatch,
        ?string &$failure_reason = null,
        ?string $directory = null
    ): string|false {
        $failure_reason = null;
        if (!self::throttle_citoid_requests($directory, null, $failure_reason)) {
            return false;
        }
        return $dispatch();
    }

    /** A successful Citoid citation response must be HTTP 2xx. */
    public static function citoid_http_success(int $status): bool {
        return $status >= 200 && $status < 300;
    }

    /** 204/205 intentionally contain no body; neither should trigger a retry. */
    public static function citoid_empty_body_retryable(int $status): bool {
        return self::citoid_http_success($status) && $status !== 204 && $status !== 205;
    }

    /**
     * @performance Keeps track of errors and adds small delays (0.1-0.2 seconds) when things go wrong.
     * After 5 errors in a row, pauses for 100 tries to avoid overloading the service. Tries again once if it times out.
     */
    private static function zotero_request(string $url): string {
        set_time_limit(120);
        if (self::$zotero_failures_count > self::ZOTERO_GIVE_UP) {
            self::$zotero_failures_count -= 1;
            if (self::$zotero_failures_count === self::ZOTERO_GIVE_UP) {
                self::$zotero_failures_count = 0; // @codeCoverageIgnore
            }
        }

        /**
         * @psalm-taint-escape ssrf
         * @psalm-taint-escape file
         */
        $the_url = CITOID_ZOTERO . self::encode_url_for_zotero($url);
        curl_setopt(self::$zotero_ch, CURLOPT_URL, $the_url);

        if (self::$zotero_failures_count > self::ZOTERO_GIVE_UP) {
            return self::ERROR_DONE;
        }

        $delay = max(self::retry_delay_microseconds(self::$zotero_failures_count), self::$zotero_retry_after_microseconds);
        $delay = min($delay, self::ZOTERO_MAX_DELAY_MICROSECONDS);
        self::$zotero_retry_after_microseconds = 0;
        GadgetDeadline::pauseMicros($delay);
        $failure_reason = null;
        try {
            $zotero_response = self::citoid_guarded_send(
                static fn (): string => bot_curl_exec(self::$zotero_ch),
                $failure_reason
            );
        } catch (Throwable $e) {
            bot_debug_log('Citoid/Zotero request failed: ' . $e::class . ': ' . $e->getMessage());
            report_warning("Citoid/Zotero request failed; continuing without URL metadata.");
            self::record_zotero_failure();
            return self::ERROR_DONE;
        }
        if ($zotero_response === false) {
            report_warning('Citoid admission denied (' . ($failure_reason ?? 'unknown') . '); skipping unpaced request.');
            self::record_zotero_failure();
            return self::ERROR_DONE;
        }
        $response_code = (int) curl_getinfo(self::$zotero_ch, CURLINFO_RESPONSE_CODE);
        if ($zotero_response === '' && ($response_code === 204 || $response_code === 205)) {
            // Valid no-content reply: no metadata is available, but the service
            // did not fail and another paced HTTP attempt would be wasteful.
            self::$zotero_failures_count = 0;
            return self::ERROR_DONE;
        }
        if ($zotero_response === '' && self::citoid_empty_body_retryable($response_code)) {
            GadgetDeadline::pause(2); // @codeCoverageIgnore
            try {
                $failure_reason = null;
                $zotero_response = self::citoid_guarded_send(
                    static fn (): string => bot_curl_exec(self::$zotero_ch),
                    $failure_reason
                ); // @codeCoverageIgnore
                if ($zotero_response === false) {
                    report_warning('Citoid retry admission denied (' . ($failure_reason ?? 'unknown') . ').');
                    self::record_zotero_failure();
                    return self::ERROR_DONE;
                }
            } catch (Throwable $e) {
                bot_debug_log('Citoid/Zotero retry failed: ' . $e::class . ': ' . $e->getMessage());
                report_warning("Citoid/Zotero retry failed; continuing without URL metadata.");
                self::record_zotero_failure();
                return self::ERROR_DONE;
            }
            $response_code = (int) curl_getinfo(self::$zotero_ch, CURLINFO_RESPONSE_CODE); // @codeCoverageIgnore
        }
        if ($response_code === 429 || $response_code >= 500) {
            // @codeCoverageIgnoreStart
            if (defined('CURLINFO_RETRY_AFTER')) {
                $retry_after = (int) curl_getinfo(self::$zotero_ch, CURLINFO_RETRY_AFTER);
                self::$zotero_retry_after_microseconds = min(max($retry_after, 0) * 1000000, self::ZOTERO_MAX_DELAY_MICROSECONDS);
            }
            report_warning("Citoid returned HTTP " . (string) $response_code . " for URL: " . echoable($url));
            self::record_zotero_failure();
            return self::ERROR_DONE;
            // @codeCoverageIgnoreEnd
        }
        // An HTTP 4xx response can be a valid JSON problem object with a
        // "title" property. It is never citation metadata.
        if (!self::citoid_http_success($response_code)) {
            report_info('Citoid returned HTTP ' . (string) $response_code . ' for URL ' . echoable($url));
            return self::ERROR_DONE;
        }
        if ($zotero_response === '') {
            // @codeCoverageIgnoreStart
            report_warning(curl_error(self::$zotero_ch) . "  For URL: " . echoable($url));
            self::record_zotero_failure();
            return self::ERROR_DONE;
            // @codeCoverageIgnoreEnd
        }
        self::$zotero_failures_count = 0;
        return $zotero_response;
    }

    public static function expand_by_zotero(
        Template $template,
        ?string $url = null,
        bool $do_it_anyway = false,
        bool $require_title_match = false,
        bool $allow_non_profoundly_incomplete = false,
        bool $skip_doi_expansion = false,
        bool $title_only = false
    ): void {
        $access_date = 0;
        if (is_null($url)) {
            if (self::original_url_is_unusable($template)) {
                return;
            }
            $access = strtotime(tidy_date($template->get('accessdate') . ' ' . $template->get('access-date'), false));
            $archive = strtotime(tidy_date($template->get('archivedate') . ' ' . $template->get('archive-date'), false));
            if ($access !== false && $archive !== false) {
                $access_date = min($access, $archive);
            } else {
                $access_date = $access !== false ? $access : (int) $archive;
            }
            if ($template->has('url')) {
                $url = $template->get('url');
            } elseif ($template->has('chapter-url')) {
                $url = $template->get('chapter-url');
            } elseif ($template->has('chapterurl')) {
                $url = $template->get('chapterurl');
            } else {
                return;
            }
            if (preg_match('~^https?://(?:dx\.|)doi\.org~i', $url)) {
                return;
            }
            if (preg_match('~^https?://semanticscholar\.org~i', $url)) {
                return;
            }
            if (preg_match(REGEXP_BIBCODE, urldecode($url))) {
                return;
            }
            if (preg_match("~^https?://citeseerx\.ist\.psu\.edu~i", $url)) {
                return;
            }
            if (preg_match("~\barxiv\.org/.*(?:pdf|abs|ftp/arxiv/papers/\d{4})/(.+?)(?:\.pdf)?$~i", $url)) {
                return;
            }
        }

        if (!$allow_non_profoundly_incomplete && !$template->profoundly_incomplete($url) &&
            !$template->has_missing_title_placeholder()) {
            return; // Only risk unvetted data if there's little good data to sully
        }

        if (mb_stripos($url, 'CITATION_BOT_PLACEHOLDER') !== false) {
            return; // That's a bad url
        }

        // Clean up URLs
        if (preg_match('~^(https?://(?:www\.|)nature\.com/articles/[a-zA-Z0-9\.]+)\.pdf(?:|\?.*)$~i', $url, $matches)) { // remove .PDF from Nature urls
            $url = $matches[1]; // @codeCoverageIgnore
        }
        if (preg_match('~^(https?://(?:www\.|)mdpi\.com/.+)(?:/pdf\-vor|/pdf)$~', $url, $matches)) {
            $url = $matches[1];
        }

        $bad_url = implode('|', ZOTERO_AVOID_REGEX);
        if (!$do_it_anyway && preg_match("~^https?://(?:www\.|m\.|ftp\.|web\.|)(?:" . $bad_url . ")~i", $url)) {
            return;
        }

        // Is it actually a URL. Zotero will search for non-url things too!
        if (preg_match('~^https?://[^/]+/?$~', $url) === 1) {
            return;  // Just a host name
        }
        set_time_limit(120); // This can be slow
        if (preg_match(REGEXP_IS_URL, $url) !== 1) {
            return;  // See https://mathiasbynens.be/demo/url-regex/ This regex is more exact than validator. We only spend time on this after quick and dirty check is passed
        }
        set_time_limit(120);
        if (self::$zotero_announced === 1) {
            report_action("Using Zotero translation server to retrieve details from URLs and identifiers");
            self::$zotero_announced = 0;
        }
        $zotero_response = self::zotero_request($url);
        self::process_zotero_response(
            $zotero_response,
            $template,
            $url,
            $access_date,
            $require_title_match,
            $allow_non_profoundly_incomplete,
            $skip_doi_expansion,
            $title_only
        );
        return;
    }

    public static function process_zotero_response(
        string $zotero_response,
        Template $template,
        string $url,
        int $access_date,
        bool $require_title_match = false,
        bool $allow_non_profoundly_incomplete = false,
        bool $skip_doi_expansion = false,
        bool $title_only = false
    ): void {
        ExternalApiResponseGuard::run(
            'Citoid/Zotero',
            static function () use (
                $zotero_response,
                $template,
                $url,
                $access_date,
                $require_title_match,
                $allow_non_profoundly_incomplete,
                $skip_doi_expansion,
                $title_only
            ): void {
                self::process_zotero_response_unchecked(
                    $zotero_response,
                    $template,
                    $url,
                    $access_date,
                    $require_title_match,
                    $allow_non_profoundly_incomplete,
                    $skip_doi_expansion,
                    $title_only
                );
            }
        );
    }

    private static function trim_raw_response(string $response): string {
        return mb_check_encoding($response, 'UTF-8')
            ? mb_trim($response)
            : mb_trim($response, " \t\n\r\0\x0B", '8bit');
    }

    private static function raw_response_excerpt(string $response, int $limit = 500): string {
        return mb_check_encoding($response, 'UTF-8')
            ? mb_substr($response, 0, $limit)
            : mb_substr($response, 0, $limit, '8bit');
    }

    /** Known invalid titles are not evidence that the returned article is different. */
    private static function jstor_title_is_placeholder(Template $template): bool {
        return $template->has('title') && in_array(
            mb_strtolower(mb_trim($template->get('title'))),
            ['[no title found]', 'jstor'],
            true
        );
    }

    /** The stable identifier in a canonical JSTOR URL, if present. */
    private static function jstor_stable_id(string $url): ?string {
        $parts = parse_url($url);
        if (!is_array($parts) || !in_array(mb_strtolower($parts['host'] ?? ''), ['jstor.org', 'www.jstor.org'], true)) {
            return null;
        }
        if (preg_match('~^/stable/(.+)$~', $parts['path'] ?? '', $matches) !== 1) {
            return null;
        }
        return preg_replace('~^10\.2307/~i', '', rawurldecode($matches[1]));
    }

    /** Do not combine metadata from two explicitly different JSTOR items. */
    private static function jstor_result_conflicts_with_url(stdClass $result, string $url): bool {
        if (!isset($result->url)) {
            return false; // Citoid sometimes returns a publisher URL instead.
        }
        if (!is_string($result->url)) {
            return true; // A malformed identity field must not be trusted.
        }
        $requested = self::jstor_stable_id($url);
        $returned = self::jstor_stable_id($result->url);
        return $requested !== null && $returned !== null && $requested !== $returned;
    }

    /**
     * Compare like citation fields, not a journal name against an article title.
     * For a book section, cite book's title is the book title, not the chapter.
     */
    private static function citoid_title_field_matches(Template $template, string $field, string $candidate): bool {
        $existing = safe_preg_replace(
            '~# # # CITATION_BOT_PLACEHOLDER_TEMPLATE \d+ # # #~i',
            '�',
            $template->get($field)
        );
        return titles_are_similar($existing, $candidate);
    }

    private static function response_title_matches_template(stdClass $result, Template $template): bool {
        $original_title_matched = false;
        if ($template->has('title') && !self::jstor_title_is_placeholder($template)) {
            $candidate = $result->title ?? '';
            if ($result->itemType === 'bookSection' && $template->wikiname() === 'cite book' && isset($result->bookTitle)) {
                $candidate = $result->bookTitle;
            }
            if ($candidate === '' || !self::citoid_title_field_matches($template, 'title', $candidate)) {
                $native = $template->get('script-title');
                if ($candidate === '' || $result->itemType === 'bookSection' ||
                        !citation_titles_use_romanization($template->get('title'), $native) ||
                        normalize_unicode_nfc(mb_trim(html_entity_decode($candidate, ENT_COMPAT | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'))) !== citation_script_title_text($native)) {
                    return false;
                }
            }
            $original_title_matched = true;
        }
        foreach (['chapter' => 'title', 'contribution' => 'title', 'book-title' => 'bookTitle'] as $existing => $returned) {
            if ($template->has($existing)) {
                if (!isset($result->{$returned}) || !self::citoid_title_field_matches($template, $existing, $result->{$returned})) {
                    return false;
                }
                $original_title_matched = true;
            }
        }
        if (!$original_title_matched && $template->has('script-title')) {
            $script_title = citation_script_title_text($template->get('script-title'));
            if (!isset($result->title) || !titles_are_similar($script_title, (string) $result->title)) {
                return false;
            }
            $original_title_matched = true;
        }
        // A translated title need not match Citoid's original title. Preserve
        // the conservative comparison when it is the only available title.
        if (!$original_title_matched && $template->has('trans-title') &&
            (!isset($result->title) || !self::citoid_title_field_matches($template, 'trans-title', $result->title))) {
            return false;
        }
        // A series name alone cannot verify that an article is the same work.
        if (!$template->has('title') && !$template->has('chapter') && $template->has('series')) {
            return false;
        }
        return true;
    }

    private static function process_zotero_response_unchecked(
        string $zotero_response,
        Template $template,
        string $url,
        int $access_date,
        bool $require_title_match,
        bool $allow_non_profoundly_incomplete,
        bool $skip_doi_expansion,
        bool $title_only
    ): void {
        if ($zotero_response === self::ERROR_DONE) {
            return;  // Error message already printed in zotero_request()
        }

        switch (self::trim_raw_response($zotero_response)) {
            case '':
                report_info("Nothing returned for URL " . echoable($url));
                return;
            case 'Internal Server Error':
                report_info("Internal server error with URL " . echoable($url));
                return;
            case 'Remote page not found':
                report_info("Remote page not found for URL " . echoable($url));
                return;
            case 'No items returned from any translator':
                report_info("Remote page not interpretable for URL " . echoable($url));
                return;
            case 'An error occurred during translation. Please check translation with the Zotero client.':
                report_info("An error occurred during translation for URL " . echoable($url));
                return;
        }

        if (mb_strpos($zotero_response, '502 Bad Gateway', 0, '8bit') !== false) {
            report_warning("Bad Gateway error for URL " . echoable($url));
            return;
        }
        if (mb_strpos($zotero_response, '503 Service Temporarily Unavailable', 0, '8bit') !== false) {
            report_warning("Temporarily Unavailable error for URL " . echoable($url)); // @codeCoverageIgnore
            return;                           // @codeCoverageIgnore
        }
        if (mb_strpos($zotero_response, '<title>Wikimedia Error</title>', 0, '8bit') !== false) {
            report_warning("Temporarily giving an error for URL " . echoable($url)); // @codeCoverageIgnore
            return;                           // @codeCoverageIgnore
        }
        $zotero_data = ExternalApiResponseGuard::decodeJson($zotero_response);
        if (!isset($zotero_data)) {
            report_warning("Could not parse JSON for URL " . echoable($url) . ": " . echoable(self::raw_response_excerpt($zotero_response)));
            return;
        } elseif (!is_array($zotero_data)) {
            if (is_object($zotero_data)) {
                $zotero_data = (array) $zotero_data;
            } else {
                report_warning("JSON did not parse correctly for URL " . echoable($url) . ": " . echoable(self::raw_response_excerpt($zotero_response)));
                return;
            }
        }
        if ($title_only && $zotero_data === []) {
            return; // No item to verify against the cited URL.
        }
        if (!isset($zotero_data[0])) {
            $result = $zotero_data;
        } else {
            $result = $zotero_data[0];
        }
        if (is_array($result)) {
            $result = (object) $result;
        } elseif (!$result instanceof stdClass) {
            report_warning(
                "Zotero JSON item was not an object for URL " . echoable($url) . ": " .
                echoable(self::raw_response_excerpt($zotero_response))
            );
            return;
        }

        if (!self::normalize_zotero_result($result, $url)) {
            return;
        }
        // Citoid problem JSON also has a title, but not a Zotero itemType.
        if ((isset($result->type) && !isset($result->itemType)) ||
            ($require_title_match && (!isset($result->itemType) || $result->itemType === ''))) {
            report_info('Citoid returned no citation itemType for URL ' . echoable($url));
            return;
        }
        if ($require_title_match && self::jstor_result_conflicts_with_url($result, $url)) {
            report_info('Citoid returned metadata for a different JSTOR item: ' . echoable($url));
            return;
        }

        if (empty($result->publicationTitle) && empty($result->bookTitle) && !isset($result->title)) {
            if (!empty($result->subject)) {
                $result->title = $result->subject;
            } elseif (!empty($result->caseName)) {
                $result->title = $result->caseName;
            } elseif (!empty($result->nameOfAct)) {
                $result->title = $result->nameOfAct;
            }
        }
        // Reject interstitials before any response-derived citation changes.
        if (isset($result->title) && is_web_interstitial_title($result->title)) {
            report_info('Received web interstitial title for URL ' . echoable($url));
            return;
        }
        if ($require_title_match && !self::response_title_matches_template($result, $template)) {
            report_info("Citoid/Zotero title did not match existing citation for URL " . echoable($url));
            return;
        }

        // Check each title independently, before adding any response metadata.
        foreach (['title', 'bookTitle'] as $field) {
            $is_chapter = $field === 'title' && isset($result->bookTitle);
            if (isset($result->{$field}) && (is_zotero_exact_bad_title($result->{$field}) ||
                is_nap_reader_placeholder_title($result->{$field}, $url, $is_chapter) ||
                is_newspapers_search_placeholder_title($result->{$field}, $url) ||
                (is_string($result->url ?? null) &&
                    (is_nap_reader_placeholder_title($result->{$field}, $result->url, $is_chapter) ||
                        is_newspapers_search_placeholder_title($result->{$field}, $result->url))))) {
                report_info('Received invalid title data for URL ' . echoable($url));
                return;
            }
        }

        self::apply_verified_cnn_byline($template, $result, $url);

        // CORE aggregates repository records; journalArticle alone is not reliable.
        // Correct the reported record only when its URL and title identify it.
        // Authority: https://etheses.whiterose.ac.uk/id/eprint/456/ (EThOS 403063).
        if (preg_match('~\Ahttps?://(?:www[.])?core[.]ac[.]uk/(?:reader/40102210|download/pdf/40102210[.]pdf)/?(?:[?#].*)?\z~i', $url) === 1 &&
            isset($result->title) &&
            titles_are_similar($result->title, 'The division of Everton Football Club into hostile factions : the development of professional football organisation on Merseyside, 1878-1914') &&
            citation_urls_equivalent($url, $template->get('url')) &&
            ($template->blank('title') || titles_are_similar($template->get('title'), $result->title)) &&
            in_array($template->wikiname(), ['cite web', 'cite journal', 'cite thesis'], true) &&
            $template->blank(['journal', 'periodical', 'magazine', 'newspaper', 'work', 'website', 'volume', 'issue', 'number', 'doi', 'issn', 'isbn', 'chapter'])) {
            $result->itemType = 'thesis';
            $result->university = 'University of Leeds';
            $result->thesisType = 'PhD';
            $result->date = '2003';
            $result->author = [['David', 'Kennedy']];
            unset($result->creators, $result->publicationTitle, $result->bookTitle, $result->publisher,
                  $result->volume, $result->issue, $result->DOI, $result->identifiers->doi, $result->ISBN);
        } elseif (preg_match('~\Ahttps?://(?:www[.])?core[.]ac[.]uk/~i', $url) === 1 &&
            ($result->itemType ?? '') === 'journalArticle' &&
            isset($result->university, $result->thesisType) && mb_trim($result->university) !== '' &&
            in_array(str_replace('.', '', mb_trim($result->thesisType)), THESIS_TYPES, true) &&
            citation_urls_equivalent($url, $template->get('url')) &&
            isset($result->title) && ($template->blank('title') || titles_are_similar($template->get('title'), $result->title)) &&
            in_array($template->wikiname(), ['cite web', 'cite journal', 'cite thesis'], true) &&
            $template->blank(['journal', 'periodical', 'magazine', 'newspaper', 'work', 'website', 'volume', 'issue', 'number', 'doi', 'issn', 'isbn', 'chapter']) &&
            empty($result->DOI) && empty($result->identifiers->doi) && empty($result->publicationTitle) &&
            empty($result->bookTitle) && empty($result->volume) && empty($result->issue) && empty($result->ISBN)) {
            // Independent degree and institution metadata, without journal evidence.
            $result->itemType = 'thesis';
            $result->thesisType = str_replace('.', '', mb_trim($result->thesisType));
        }

        if (!isset($result->title)) {
            $the_url = mb_substr(echoable(mb_substr($url, 0, 500)), 0, 600); // Limit length
            if (mb_strpos($zotero_response, 'unknown_error', 0, '8bit') !== false) { // @codeCoverageIgnoreStart
                report_info("Did not get a title for unknown reason from URL " . $the_url);
            } elseif (mb_strpos($zotero_response, 'The remote document is not in a supported format', 0, '8bit') !== false) {
                report_info("Document type not supported (usually PDF) for URL " . $the_url);
            } elseif (mb_strpos($zotero_response, 'Unable to load URL', 0, '8bit') !== false) {
                report_info("Zotero could not fetch anything for URL " . $the_url);
            } elseif (mb_strpos($zotero_response, 'Invalid host supplied', 0, '8bit') !== false) {
                report_info("DNS lookup failed for URL " . $the_url);
            } elseif (mb_strpos($zotero_response, 'Unknown error', 0, '8bit') !== false) {
                report_info("Did not get a title for unknown reason from URL " . $the_url);
            } elseif (mb_strpos($zotero_response, 'Unable to get any metadata from url', 0, '8bit') !== false) {
                report_info("Did not get a title for unknown meta-data reason from URL " . $the_url);
            } elseif (mb_strpos($zotero_response, 'Maximum number of allowed redirects reached', 0, '8bit') !== false) {
                report_info("Too many redirects for URL " . $the_url);
            } elseif (mb_strpos($zotero_response, 'Unable to retrieve data from ISBN', 0, '8bit') !== false) {
                report_info("ISBN data not found for URL " . $the_url);
            } elseif (mb_strpos($zotero_response, 'Unable to locate resource with pmcid', 0, '8bit') !== false) {
                report_info("PMC data not found for URL " . $the_url);
            } elseif (mb_strpos($zotero_response, 'Unable to locate resource with pmid', 0, '8bit') !== false) {
                report_info("PMID data not found for URL " . $the_url);
            } elseif (mb_strpos($zotero_response, 'reset reason: connection timeout', 0, '8bit') !== false) {
                report_info("Connection timeout for URL" . $the_url);
            } elseif (mb_strpos($zotero_response, 'Invalid URL encoding in request parameters', 0, '8bit') !== false) {
                report_minor_error("This URL cannot be encoded for the Zotero endpoint: " . $the_url); /* See Islam in New Zealand on en.  Also note the wiki output formats work, but give different output.  https://phabricator.wikimedia.org/T413651  TODO: fix it if they do not */
            } elseif (mb_strpos($zotero_response, 'Invalid URL', 0, '8bit') !== false) {
                report_minor_error("This URL (or where it redirected to) was Invalid: " . $the_url);
            } else {
                report_minor_error("For some odd reason (" . echoable(self::raw_response_excerpt($zotero_response)) . ") we did not get a title for URL " . $the_url); // Odd Error
            }
            return;  // @codeCoverageIgnoreEnd
        }
        if (mb_substr(mb_strtolower(mb_trim($result->title)), 0, 9) === 'not found') {
            report_info("Could not resolve URL " . echoable($url));
            return;
        }
        if ($result->title === 'Newstream') {
            report_info("No good meta-data from URL " . echoable($url));
            return;
        }
        $verified_title = isset($result->itemType) && is_string($result->url ?? null) &&
            citation_urls_equivalent($url, $result->url) &&
            citation_urls_equivalent($url, $template->get('url'));
        $rfc_guard = rfc_citoid_guard_required($template, $url, $result);
        $pmlr_guard = pmlr_volume_guard_required($template, $url, $result);

        if ($rfc_guard && !rfc_citoid_identity_agrees($template, $url, $result)) {
            // Quarantine the entire contradictory response before DOI promotion.
            return;
        }

        if ($pmlr_guard && verified_pmlr_volume($template, $url, $result) === '') {
            // A conflicting identity invalidates the entire response.
            return;
        }

        if ($rfc_guard && !$title_only) {
            enrich_rfc_from_citoid($template, $url, $result);
        }

        if ($pmlr_guard) {
            if (!$title_only) {
                enrich_pmlr_volume($template, $url, $result);
            }
            // The generic volume import would otherwise bypass the PMLR identity checks.
            unset($result->volume);
        }
        // Remove unused stuff
        unset($result->abstractNote);
        unset($result->version);
        unset($result->accessDate);
        unset($result->libraryCatalog);
        $result_url = $result->url ?? null;
        unset($result->url);
        unset($result->identifiers->url);
        unset($result->tags);
        unset($result->key);
        unset($result->websiteTitle);
        unset($result->journalAbbreviation);
        unset($result->ISSN);
        unset($result->subject);
        unset($result->caseName);
        unset($result->nameOfAct);
        unset($result->language);
        unset($result->source);
        // Strip non-printable characters from title (e.g. U+FFFC from URL percent-encoding)
        if (isset($result->title)) {
            $result->title = safe_preg_replace('~[\x00-\x08\x0B\x0C\x0E-\x1F\x7F-\x9F\x{FFFC}]~u', '', (string) $result->title);
        }
        /* Different API endpoints */
        if (isset($result->identifiers->doi) && empty($result->DOI)) {
            $result->DOI = $result->identifiers->doi;
        }
        unset($result->identifiers->doi);

        if (isset($result->publicationTitle) && mb_substr($result->publicationTitle, -2) === " |") {
            $result->publicationTitle = mb_substr($result->publicationTitle, 0, -2);
        }
        if (isset($result->publicationTitle) && mb_strpos($result->publicationTitle, ' – ') !== false) {
            $result->publicationTitle = mb_trim(mb_substr($result->publicationTitle, 0, (int) mb_strpos($result->publicationTitle, ' – ')));
        }
        if (isset($result->publicationTitle) && mb_strpos($result->publicationTitle, ' | ') !== false) {
            $result->publicationTitle = mb_trim(mb_substr($result->publicationTitle, 0, (int) mb_strpos($result->publicationTitle, ' | ')));
        }
        if (mb_stripos($url, 'www.royal.uk') !== false || mb_stripos($url, 'astanatimes.com') !== false || mb_stripos($url, 'theyucatantimes.com') !== false) {
            unset($result->creators);  // @codeCoverageIgnore
            unset($result->author);   // @codeCoverageIgnore
        }

        if (mb_stripos($url, 'theathletic.com') !== false) { // Returns NYT
            unset($result->publicationTitle);  // @codeCoverageIgnore
        }
        if (mb_stripos($url, 'music.mthai.com') !== false) { // Returns spamming ad verbiage
            unset($result->publicationTitle);  // @codeCoverageIgnore
        }
        if (mb_stripos($url, 'newsen.com') !== false) { // Includes title of article
            $result->publicationTitle = 'Newsen';
        }
        if (mb_stripos($url, 'sportsworldi.com') !== false) { // Includes title of article
            $result->publicationTitle = '스포츠월드';
        }

        if (mb_stripos($url, '/x.com') !== false || mb_stripos($url, 'twitter.com') !== false) {
            $result->itemType = 'webpage';   // @codeCoverageIgnore
        }

        if (isset($result->publicationTitle) && $result->publicationTitle === 'news') {
            unset($result->publicationTitle);
        }

        if (mb_stripos($url, 'newrepublic.com') !== false) { // Bad data for all but first one
            // Keep only the first entry.  Removing index 1 alone left later entries in place, and they
            // came back whenever the list was re-indexed further down.
            if (isset($result->creators) && is_array($result->creators)) {
                $result->creators = array_slice($result->creators, 0, 1);
            }
            if (isset($result->author) && is_array($result->author)) {
                $result->author = array_slice($result->author, 0, 1);
            }
        }

        if (mb_stripos($url, 'flickr.') !== false) {
            $result->itemType = 'webpage';
            unset($result->publicationTitle); //Flickr is not a work
        }

        if (mb_stripos($url, 'pressbooks.online.ucf.edu') !== false) {
            $result->itemType = 'webpage';
            unset($result->author); // They list themself
        }

        if (mb_stripos($url, '.tumblr.com') !== false) { // Returns tumblr, and it is a sub-domain
            unset($result->publicationTitle);  // @codeCoverageIgnore
        }
        if (mb_stripos($url, 'tumblr.com') !== false) {
            $result->itemType = 'webpage';  // @codeCoverageIgnore
        }
        if (mb_stripos($url, 'tate.org.uk') !== false) {
            $result->itemType = 'webpage';
            unset($result->creators);
            unset($result->author);
        }
        if (mb_stripos($url, 'eatcs.org') !== false) {
            unset($result->creators);
            unset($result->author); // EATCS Joomla CMS records the posting admin as "author", not a content creator
        }
        if (mb_stripos((string) @$result->publicationTitle, 'Extended Abstracts') !== false) { // https://research.vu.nl/en/publications/5a946ccf-5f5b-4cab-b47e-824508c4d709
            unset($result->publicationTitle);
        }

        // Reject if we find more than 5 or more than 10% of the characters are �. This means that character
        // set was not correct in Zotero and nothing is good.  We allow a couple of � for German umlauts that arer easily fixable by humans.
        // We also get a lot of % and $ if the encoding was something like iso-2022-jp and converted wrong
        $bad_count = mb_substr_count($result->title, '�') + mb_substr_count($result->title, '$') + mb_substr_count($result->title, '%');
        $total_count = mb_strlen($result->title);
        if (isset($result->bookTitle)) {
            $bad_count += mb_substr_count($result->bookTitle, '�') + mb_substr_count($result->bookTitle, '$') + mb_substr_count($result->bookTitle, '%');
            $total_count += mb_strlen($result->bookTitle);
        }
        if (($bad_count > 5) || ($total_count > 1 && (($bad_count / $total_count) > 0.1))) {
            report_info("Could parse unicode characters in " . echoable($url));
            return;
        }

        report_info("Retrieved info from " . echoable($url));
        // Verify that Zotero translation server did not think that this was a website and not a journal
        if (mb_strtolower(mb_substr(mb_trim($result->title), -9)) === ' on jstor') {  // Not really "expanded", just add the title without " on jstor"
            $template->add_if_new('title', mb_substr(mb_trim($result->title), 0, -9)); // @codeCoverageIgnore
            return;  // @codeCoverageIgnore
        }

        $test_data = '';
        if (isset($result->bookTitle)) {
            $test_data .= $result->bookTitle . ' ';
        }
        if (isset($result->title)) {
            $test_data .= $result->title;
        }
        foreach (ZOTERO_BAD_TITLES as $bad_title ) {
            if (mb_stripos($test_data, $bad_title) !== false) {
                report_info("Received invalid title data for URL " . echoable($url . ": " . $test_data));
                return;
            }
        }
        if (has_unexpanded_cms_token($test_data)) {
            report_info("Received unexpanded CMS placeholder title for URL " . echoable($url . ": " . $test_data));
            return;
        }
        if ($test_data === '404' || $test_data === '/404') {
            return;
        }
        if (isset($result->bookTitle) && mb_strtolower($result->bookTitle) === 'undefined') {
            unset($result->bookTitle); // S2 without journals
        }
        if (isset($result->publicationTitle) && mb_strtolower($result->publicationTitle) === 'undefined') {
            unset($result->publicationTitle); // S2 without journals
        }
        if (isset($result->bookTitle)) {
            foreach (ZOTERO_LIST_OF_EVIL as $bad_title ) {
                if (str_i_same($result->bookTitle, $bad_title)) {
                    report_info("Received invalid book title data for URL " . echoable($url . ": " . $result->bookTitle));
                    return;
                }
            }
        }
        if (isset($result->title)) {
            foreach (ZOTERO_LIST_OF_EVIL as $bad_title ) {
                if (str_i_same($result->title, $bad_title)) {
                    report_info("Received invalid title data for URL " . echoable($url . ": " . $result->title));
                    return;
                }
            }
        }
        if (isset($result->publicationTitle)) {
            foreach (ZOTERO_LIST_OF_EVIL as $bad_title ) {
                if (str_i_same($result->publicationTitle, $bad_title)) {
                    report_info("Received invalid publication title data for URL " . echoable($url . ": " . $result->publicationTitle));
                    return;
                }
            }
            if (has_unexpanded_cms_token($result->publicationTitle)) {
                report_info("Received unexpanded CMS placeholder publication title for URL " . echoable($url . ": " . $result->publicationTitle));
                unset($result->publicationTitle);
            }
            // Specific bad data that is correctable
            if (!isset($result->publicationTitle)) {
                // Token was just removed above; nothing left to correct
            } else {
                $tester = mb_strtolower($result->publicationTitle);
                if ($tester === 'nationalpost') {
                    $result->publicationTitle = 'National Post';
                } elseif ($tester === 'financialpost') {
                    $result->publicationTitle = 'Financial Post';
                } elseif ($tester === 'bloomberg.com') {
                    $result->publicationTitle = 'Bloomberg';
                } elseif ($tester === 'radiofreeeurope/radioliberty') {
                    $result->publicationTitle = 'Radio Free Europe/Radio Liberty';
                } elseif (mb_strpos($tester, 'the yucatan times') === 0) {
                    $result->publicationTitle = 'The Yucatan Times';
                } elseif ($tester === 'advanced books') {
                    unset($result->issue);
                    unset($result->volume);
                    unset($result->pages);
                    unset($result->publicationTitle);
                }
            }
        }

        if ($title_only ||
            (!$allow_non_profoundly_incomplete && $template->has_missing_title_placeholder() && !$template->profoundly_incomplete($url))
        ) {
            if ($verified_title) {
                $template->add_if_new('title', $result->bookTitle ?? $result->title, verified_title: true);
            }
            return;
        }

        // Ignore junk website names
        if (isset($result->publicationTitle) && preg_match('~^https?://([^/]+)~', $url, $hostname) === 1) {
            $hostname = str_ireplace('www.', '', (string) $hostname[1]);
            $pub_name = str_ireplace('www.', '', (string) $result->publicationTitle);
            if (str_i_same($pub_name, $hostname)) {
                unset($result->publicationTitle);
            }
        }

        if (preg_match('~^([^\]]+)\|([^\]]+)\| ?THE DAILY STAR$~i', (string) @$result->title, $matches)) {
            $result->title = $matches[1];
            $result->publicationTitle = 'The Daily Star';
        }

        if (isset($result->extra)) { // [extra] => DOI: 10.1038/546031a has been seen in the wild
            if (preg_match('~\sdoi:\s?([^\s]+)\s~i', ' ' . $result->extra . ' ', $matches)) {
                if (!isset($result->DOI)) {
                    $result->DOI = mb_trim($matches[1]);
                }
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));
            }
            if (preg_match('~\stype:\s?([^\s]+)\s~i', ' ' . $result->extra . ' ', $matches)) { // [extra] => type: dataset has been seen in the wild
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));
            }
            if (preg_match('~\sPMID: (\d+)\s+PMCID: PMC(\d+)\s~i', ' ' . $result->extra . ' ', $matches)) {
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));
                $template->add_if_new('pmid', $matches[1]);
                $template->add_if_new('pmc', $matches[2]);
            }
            if (preg_match('~\sPMID: (\d+), (\d+)\s~i', ' ' . $result->extra . ' ', $matches)) {
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));
                if ($matches[1] === $matches[2]) {
                    $template->add_if_new('pmid', $matches[1]);
                }
            }
            if (preg_match('~\sPMID: (\d+)\s~i', ' ' . $result->extra . ' ', $matches)) {
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));
                $template->add_if_new('pmid', $matches[1]);
            }
            if (preg_match('~\sOCLC: (?:|ocn|ocm)(\d+)\s~i', ' ' . $result->extra . ' ', $matches)) {
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));
                $template->add_if_new('oclc', $matches[1]);
            }
            if (preg_match('~\sOpen Library ID: OL(\d+M)\s~i', ' ' . $result->extra . ' ', $matches)) {
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));
                $template->add_if_new('ol', $matches[1]);
            }

            // UNUSED stuff goes below

            if (preg_match('~\sFormat: PDF\s~i', ' ' . $result->extra . ' ', $matches)) {
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));
            }
            if (preg_match('~\sIMDb ID: ((?:tt|co|nm)\d+)\s~i', ' ' . $result->extra . ' ', $matches)) { // We don't use it
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));
            }
            // Table-drive unambiguous, unused Zotero extra-field removals.
            // Keep the original pattern order (including both number-of-pages rules).
            foreach ([
                '~\s(original-date: \S+)\s~i',
                '~\s(Google-Books-ID: \S+)\s~i',
                '~\s(ISSN: \S+)\s~i',
                '~\s(Page Version ID: \S+)\s~i',
                '~\s(Citation Key: \S+)\s~i',
                '~\s(number-of-pages: [ivx]+, \d+)\s~i',
                '~\s(number-of-pages: \S+)\s~i',
                '~\s(Version: \S+)\s~i',
                '~\s(RSLID: \S+)\s~i',
                '~\s(QID: \S+)\s~i',
                '~\s(National Archives Identifier: \S+)\s~i',
                '~\s(Catalog Number: \S+)\s~i',
                '~\s(BMCR ID: \S+)\s~i',
                '~\s(PubAg AGID: \S+)\s~i',
                '~\s(IP-\d+)\s~i',
                '~\s(Accession Number: \S+)\s~i',
            ] as $unused_pattern) {
                if (preg_match($unused_pattern, ' ' . $result->extra . ' ', $matches)) {
                    $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));
                }
            }
            if (preg_match('~\sADS Bibcode: (\d{4}\S{15})\s~i', ' ' . $result->extra . ' ', $matches)) {
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));
                $template->add_if_new('bibcode', $matches[1]);
            }
            if (preg_match('~\s(arXiv: \S+)\s~i', ' ' . $result->extra . ' ', $matches)) { // We don't use it - only comes from arXiv DOIs
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra)); // @codeCoverageIgnore
            }
            if (preg_match('~\s(INIS Reference Number: \d+)\s~i', ' ' . $result->extra . ' ', $matches)) { // We don't use it - https://inis.iaea.org
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra)); // @codeCoverageIgnore
            }
            if (preg_match('~\s(ERIC Number: \S+)\s~i', ' ' . $result->extra . ' ', $matches)) { // We don't use it
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra)); // @codeCoverageIgnore
            }
            if (preg_match('~\s(\d+ cm\.)\s~i', ' ' . $result->extra . ' ', $matches)) { // We don't use it - size of book
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra)); // @codeCoverageIgnore
            }
            // These go at end since it is unbound on end often with linefeeds and such
            if (preg_match('~submitted:[\s\S]*$~i', ' ' . $result->extra . ' ', $matches)) { // We don't use it
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));      // @codeCoverageIgnore
            }
            if (preg_match('~event\-location:[\s\S]*$~i', ' ' . $result->extra . ' ', $matches)) { // We don't use it and it is long verbose
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));      // @codeCoverageIgnore
            }
            if (preg_match('~Translated title:[\s\S]*$~i', ' ' . $result->extra . ' ', $matches)) {  // We don't use it
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));      // @codeCoverageIgnore
            }
            if (preg_match('~reviewed\-title:[\s\S]*$~i', ' ' . $result->extra . ' ', $matches)) { // We don't use it
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));      // @codeCoverageIgnore
            }
            if (preg_match('~Physical Description:[\s\S]*$~i', ' ' . $result->extra . ' ', $matches)) {  // We don't use it
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));      // @codeCoverageIgnore
            }
            if (preg_match('~BBK:[\s\S]*$~i', ' ' . $result->extra . ' ', $matches)) { // We don't use it
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));      // @codeCoverageIgnore
            }
            if (preg_match('~Place Manufactured: [\s\S]*$~i', ' ' . $result->extra . ' ', $matches)) { // We don't use it
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));      // @codeCoverageIgnore
            }
            if (preg_match('~Dimensions: [\s\S]*$~i', ' ' . $result->extra . ' ', $matches)) { // We don't use it
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));      // @codeCoverageIgnore
            }
            if (preg_match('~Category: [\s\S]*$~i', ' ' . $result->extra . ' ', $matches)) { // We don't use it
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));      // @codeCoverageIgnore
            }
            if (preg_match('~Credit: [\s\S]*$~i', ' ' . $result->extra . ' ', $matches)) { // We don't use it
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));      // @codeCoverageIgnore
            }
            if (preg_match('~Manufacturer: [\s\S]*$~i', ' ' . $result->extra . ' ', $matches)) { // We don't use it
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));      // @codeCoverageIgnore
            }
            if (preg_match('~pl., cartes, errata.+~i', ' ' . $result->extra . ' ', $matches)) {  // We don't use it
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));      // @codeCoverageIgnore
            }
            if (preg_match('~Post URL:.+~i', ' ' . $result->extra . ' ', $matches)) {  // We don't use it
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));      // @codeCoverageIgnore
            }
            if (preg_match('~Reference Number:.+~i', ' ' . $result->extra . ' ', $matches)) {  // We don't use it
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));      // @codeCoverageIgnore
            }
            if (preg_match('~jurisdiction:.+~i', ' ' . $result->extra . ' ', $matches)) {  // We don't use it
                $result->extra = mb_trim(str_replace(mb_trim($matches[0]), '', $result->extra));      // @codeCoverageIgnore
            }
            $result->extra = mb_trim($result->extra);
        }

        if (isset($result->DOI) && $template->blank('doi')) {
            if (preg_match('~^(?:https://|http://|)(?:dx\.|)doi\.org/(.+)$~i', $result->DOI, $matches)) {
                    $result->DOI = $matches[1];
            }
            $possible_doi = $skip_doi_expansion
                ? mb_trim(safe_preg_replace('~^(?:https?://(?:dx\.)?doi\.org/|doi:)~i', '', $result->DOI))
                : sanitize_doi($result->DOI);
            // SSRN Zotero translator returns DOIs under the SSRN prefix (10.2139/...).
            // The ssrn= parameter is the canonical identifier; the DOI is redundant,
            // and {{cite SSRN}} doesn't support the doi parameter.
            if (($template->has('ssrn') && !$template->blank('ssrn') && preg_match('~^10\.2139~i', $possible_doi)) ||
                $template->wikiname() === 'cite ssrn') {
                $possible_doi = '';
            }
            // Citoid already supplied the DOI. For JSTOR do not depend on a
            // second live doi.org request; still require structural validity.
            if ($skip_doi_expansion) {
                // Both sanitize_doi() and add_if_new('doi') can call the live
                // DOI resolver. Accept only a clean, structurally valid DOI
                // from this already checked Citoid record, without either call.
                if (doi_valid($possible_doi) && !doi_is_bad($possible_doi) &&
                    mb_strlen($possible_doi) <= HandleCache::MAX_HDL_SIZE &&
                    preg_match('~[|{}<>\x00-\x1F]~', $possible_doi) === 0) {
                    $template->set('doi', $possible_doi);
                }
            } elseif (doi_works($possible_doi)) {
                $template->add_if_new('doi', $possible_doi);
                expand_by_doi($template);
                if (mb_stripos($url, 'jstor')) {
                    check_doi_for_jstor($template->get('doi'), $template);
                }
                if (!$allow_non_profoundly_incomplete && !$template->profoundly_incomplete()) {
                    return;
                }
            }
        }

        if (isset($result->date)) {
            foreach (NO_DATE_WEBSITES as $bad_website ) {
                if (mb_stripos($url, $bad_website) !== false) {
                    unset($result->date);
                    break;
                }
            }
        }

        if (isset($result->ISBN)) {
            $template->add_if_new('isbn', $result->ISBN);
        }
        if (isset($result->date)) {
            // Unqualified epoch dates in Zotero feeds can be missing-date sentinels.
            // An explicit textual publication date can still be imported.
            $source_date = mb_trim((string) $result->date);
            if (preg_match('~\A(?:1969-12-31|1970-01-01)(?:[T ](?:00:00(?::00)?|23:59:59)(?:\.0+)?(?:Z|[+-]\d{2}:?\d{2})?)?\z~i', $source_date) === 1) {
                unset($result->date);
            } else {
                // ADB's print publication year is exposed as January 1 by Citoid.
                // Restrict this to biography URLs, not other ANU or ADB pages.
                if (preg_match('~\Ahttps?://(?:www[.])?adb[.]anu[.]edu[.]au/biography/[^/?#]+(?:[/?#]|$)~i', $url) === 1 &&
                    preg_match('~\A([0-9]{4})-01-01\z~', $source_date, $adb_date) === 1) {
                    $result->date = $adb_date[1];
                    $source_date = $adb_date[1];
                }
                // Future publication dates from Zotero/Citoid are unreliable.
                // Ignore only the date; keep the rest of the returned metadata.
                // tidy_date() still allows future cover dates from other sources.
                $localized_date = WIKI_BASE === 'en' ? localized_citation_date($source_date) : null;
                $normalized_date = tidy_date($localized_date ?? $source_date);
                // strtotime('2027') means 20:27, not the calendar year 2027.
                $date_time = preg_match('~^[0-9]{4}$~D', $normalized_date) === 1
                    ? strtotime($normalized_date . '-01-01')
                    : strtotime($normalized_date);
                // Compare to the start of today, not 'now', so today's date
                // remains valid and tomorrow is rejected (no 3-day grace).
                if ($date_time !== false && $date_time > strtotime('today')) {
                    report_info('Ignoring future publication date from Zotero: ' . echoable($source_date));
                    unset($result->date);
                }
            }
        }
        // Some callers pass zero even when the template has an access/archive
        // date. Recover the earliest valid event date for the stale-URL check.
        $has_access_date = $access_date !== 0;
        if (!$has_access_date && isset($result->date)) {
            foreach (['access-date', 'accessdate', 'archive-date', 'archivedate'] as $param) {
                $event_date = tidy_date($template->get($param), false);
                if ($event_date === '') {
                    continue;
                }
                // A year-only date must not be read as a time of day.
                $event_time = preg_match('~^[0-9]{4}$~D', $event_date) === 1
                    ? strtotime($event_date . '-01-01')
                    : strtotime($event_date);
                if ($event_time === false) {
                    continue;
                }
                if (!$has_access_date || $event_time < $access_date) {
                    $access_date = $event_time;
                    $has_access_date = true;
                }
            }
        }
        if ($has_access_date && isset($result->date)) {
            $source_date = (string) $result->date;
            $localized_date = WIKI_BASE === 'en' ? localized_citation_date($source_date) : null;
            $tidied_result_date = tidy_date($localized_date ?? $source_date);
            if (preg_match('~^\d{4}$~', $tidied_result_date) === 1) {
                $new_date = strtotime('1 January ' . $tidied_result_date); // strtotime('2015') is a time of day: 8:15pm today
            } else {
                $new_date = strtotime($tidied_result_date);
            }
            if ($new_date !== false && $new_date > $access_date) {
                report_info("URL appears to have changed since access-date " . echoable($url));
                return;
            }
        }
        if (str_i_same(mb_substr((string) @$result->publicationTitle, 0, 4), 'http') ||
                str_i_same(mb_substr((string) @$result->bookTitle, 0, 4), 'http') ||
                str_i_same(mb_substr((string) @$result->title, 0, 4), 'http')) {
            report_info("URL returned in Journal/Newpaper/Title/Chapter field for " . echoable($url));
            return;
        }

        foreach (['title', 'bookTitle'] as $field) {
            if (isset($result->{$field})) {
                $result->{$field} = clean_citoid_title((string) $result->{$field});
            }
        }

        if (mb_strpos($url, 'biodiversitylibrary.org') !== false) {
            unset($result->publisher); // Not reliably set
        }
        if (isset($result->title) && $result->title === 'Cultural Advice' && mb_strpos($url, 'edu.au') !== false) {
            unset($result->title); // A warning, not a title
        }

        // website= usually names the delivery site.  The OpenEdition report is
        // different: Zotero independently identifies website= as bookTitle and
        // the existing title as the bookSection title.  Only that corroborated
        // shape is strong enough to reinterpret the existing fields.
        if (
            $template->wikiname() === 'cite web' &&
            $template->has('website') &&
            $template->has('title') &&
            $template->blank(CHAPTER_ALIASES) &&
            isset($result->bookTitle, $result->title, $result->itemType) &&
            $result->itemType === 'bookSection' &&
            // Do not reinterpret fields when this looks like a review of the
            // book rather than a chapter of it (same guard as the itemType
            // switch below) - see the "Book review confusion" reports.
            mb_stripos($url . (string) $result->title . (string) $result->bookTitle, 'review') === false &&
            str_equivalent($template->get('website'), (string) $result->bookTitle) &&
            titles_are_similar($template->get('title'), (string) $result->title) &&
            $template->blank(['journal', 'newspaper', 'magazine', 'periodical', 'encyclopedia', 'encyclopaedia']) &&
            $template->blank(ISSUE_ALIASES) &&
            $template->blank(['trans-title', 'script-title', 'trans-website', 'script-website', 'trans-work', 'script-work']) &&
            $template->blank(TITLE_LINK_ALIASES) &&
            ($template->blank('work') || str_equivalent($template->get('work'), $template->get('website')))
        ) {
            if ($template->has('work')) {
                $template->forget('work');
            }
            $template->rename('title', 'chapter');
            $template->rename('website', 'title');
            $template->change_name_to('cite book');
            // add_if_new() refused this ISBN before the conversion above.
            if (isset($result->ISBN) && $template->blank('isbn')) {
                $template->add_if_new('isbn', $result->ISBN);
            }
        }

        // Discard only known invalid JSTOR placeholders once Zotero's item has
        // passed validation. Never overwrite an unrelated, meaningful title.
        if ($require_title_match && self::jstor_title_is_placeholder($template)) {
            $template->forget('title');
        }
        if ($require_title_match && str_i_same(mb_trim($template->get('journal')), 'JSTOR')) {
            $template->forget('journal');
        }
        $preserve_spie_locator = ($result->itemType ?? null) === 'conferencePaper' &&
            is_string($result->DOI ?? null) &&
            doi_metadata_identifiers_match($result->DOI, $template->get_without_comments_and_placeholders('doi')) &&
            spie_use_provider_locator(
                $template, $result->DOI, $result->publisher ?? null, $result_url,
                is_string($result->title ?? null) ? $result->title : '',
                is_string($result->proceedingsTitle ?? null) ? $result->proceedingsTitle : '',
                $result->volume ?? null, $result->pages ?? null
            );
        if ($template->has('title')) {
            if (isset($result->title) && titles_are_similar($template->get('title'), (string) $result->title)) {
                unset($result->title);
            }
        }
        if ($template->has('chapter')) {
            if (isset($result->title) && titles_are_similar($template->get('chapter'), (string) $result->title)) {
                unset($result->title);
            }
        }
        if (isset($result->bookTitle)) {
            $template->add_if_new('title', (string) $result->bookTitle, verified_title: $verified_title);
            if (isset($result->title)) {
                $template->add_if_new('chapter', (string) $result->title);
            }
            if (isset($result->publisher)) {
                $template->add_if_new('publisher', (string) $result->publisher);
            }
        } else {
            if (isset($result->title)) {
                $template->add_if_new('title', (string) $result->title, verified_title: $verified_title);
            }
            if (isset($result->itemType) && ($result->itemType === 'book' || $result->itemType === 'bookSection')) {
                if (isset($result->publisher)) {
                    $template->add_if_new('publisher', (string) $result->publisher);
                }
            }
        }

        if (isset($result->issue)) {
            $the_issue = clean_volume((string) $result->issue);
            if (mb_strlen($the_issue) < 10) { // Sometimes issues are full on phrases
                $template->add_if_new('issue', $the_issue);
            }
            unset($the_issue);
        }
        if (!$preserve_spie_locator && isset($result->pages) &&
            !whole_book_supplies_chapter_pages($template, (string) ($result->itemType ?? ''))) {
            $pos_pages = (string) $result->pages;
            if (preg_match('~\p{Nd}~u', $pos_pages) && !preg_match('~\p{Nd}+\.\p{Nd}+.\p{Nd}+~u', $pos_pages)) { // At least one number but not a dotted number from medRxiv
                $pos_pages = safe_preg_replace('~σελ\.?\s*|pages?\s*:?\s*~iu', ' ', $pos_pages);
                $pos_pages = mb_trim($pos_pages);
                $pos_pages = str_ireplace(['  ', '  ', '  '], [' ', ' ', ' '], $pos_pages);
                $template->add_if_new('pages', $pos_pages);
            }
        }
        if (isset($result->itemType) && $result->itemType === 'newspaperArticle') {
            if (isset($result->publicationTitle)) {
                $new_title = (string) $result->publicationTitle;
                if (in_array(mb_strtolower($new_title), WORKS_ARE_PUBLISHERS, true)) {
                    $template->add_if_new('publisher', $new_title);
                } elseif ($template->blank(WORK_ALIASES)) {
                    $template->add_if_new('work', $new_title);
                } else {
                    $use_it = false;
                    foreach (WORK_ALIASES as $work_type) {
                        $test_it = mb_substr($template->get($work_type), -4);
                        if (str_i_same($test_it, '.com') || str_i_same($test_it, '.org') || str_i_same($test_it, '.net')) {
                            $use_it = true;
                        }
                    }
                    if ($use_it) {
                        $template->add_if_new('work', $new_title);
                    }
                }
            }
        } else {
            if (isset($result->publicationTitle)) {
                if ((!$template->has('title') || !$template->has('chapter')) && // Do not add if already has title and chapter
                    (mb_stripos((string) $result->publicationTitle, ' edition') === false)) { // Do not add if "journal" includes "edition"
                    if (str_replace(NON_JOURNALS, '', (string) $result->publicationTitle) === (string) $result->publicationTitle) {
                        if (
                            $require_title_match && ($result->itemType ?? '') === 'journalArticle' &&
                            $template->wikiname() === 'cite web' && self::jstor_stable_id($url) !== null &&
                            ($template->blank('website') || str_equivalent($template->get('website'), $result->publicationTitle))
                        ) {
                            // A validated JSTOR article supplies the venue independently of its archive URL.
                            if ($template->add_if_new('journal', $result->publicationTitle)) {
                                $template->change_name_to('cite journal');
                            }
                        } elseif (str_ireplace(NON_JOURNAL_WEBSITES, '', $url) === $url || $template->wikiname() === 'cite journal') {
                            if (str_ireplace(CANONICAL_PUBLISHER_URLS, '', $url) === $url && str_ireplace(JOURNAL_ARCHIVES_SITES, '', $url) === $url) {
                                if ($url !== '' && $url !== 'X' && str_ireplace(['digitalcommons', 'repository', 'scholarship', 'digitalcollection', 'dialnet.', 'handle.net', '.library.', 'dx.doi.org'], '', $url) === $url && str_ireplace(NON_JOURNAL_WEBSITES, '', $url) === $url) { // '' and 'X" are only in test suite
                                    bot_debug_log('Possible journal URL: ' . $url);
                                }
                                $template->add_if_new('work', (string) $result->publicationTitle);
                            } else {
                                $template->add_if_new('journal', (string) $result->publicationTitle);
                            }
                        } else {
                            $template->add_if_new('work', (string) $result->publicationTitle);
                        }
                    }
                }
            }
        }
        if (isset($result->volume)) {
            $template->add_if_new('volume', clean_volume((string) $result->volume));
        }
        if (isset($result->date) && mb_strlen((string) $result->date) > 3) {
            $source_date = (string) $result->date;
            $localized_date = WIKI_BASE === 'en' ? localized_citation_date($source_date) : null;
            $new_date = tidy_date($localized_date ?? $source_date);
            if (preg_match('~^[0-9]{4}$~D', $new_date) === 1 &&
                mb_trim($source_date) !== $new_date &&
                (preg_match('~\p{L}~u', $source_date) === 1 ||
                 preg_match_all('~(?<![0-9])[0-9]{4}(?![0-9])~', $source_date) > 1)) {
                // A localized month or a date range must not be silently
                // replaced with a year that means something different.
                $new_date = '';
            }
            if (mb_stripos($url, 'indiatimes') !== false) { // "re-posted" website all at once
                $maybe_date = (int) strtotime($new_date);
                $end_date1 = strtotime('10 January 2017');
                $end_date2 = strtotime('21 January 2017');
                if ($maybe_date > $end_date1 && $maybe_date < $end_date2) {
                    $new_date = '';
                }
            }
            if ($new_date) {
                if (preg_match('~\A[0-9]{4}\z~', $new_date) === 1 &&
                    preg_match('~\Ahttps?://(?:www[.])?adb[.]anu[.]edu[.]au/biography/[^/?#]+(?:[/?#]|$)~i', $url) === 1 &&
                    citation_urls_equivalent($url, $template->get('url')) && $template->blank('year')) {
                    $existing_date = mb_trim($template->get('date'));
                    if (in_array($existing_date, [$new_date . '-01-01', '1 January ' . $new_date, 'January 1, ' . $new_date], true)) {
                        $template->set('date', $new_date);
                    }
                }
                $template->add_if_new('date', $new_date);
            }
        }
        if (isset($result->series) && mb_stripos($url, '.acm.org') === false) {
            $template->add_if_new('series', (string) $result->series);
        }
        // Do not add authors if this is an interview: people in metadata are already identified as interviewer/subject via interviewer fields.
        if (!$template->blank(['interviewer-last', 'interviewer-first', 'interviewer-surname', 'interviewer-given', 'interviewer'])) {
            unset($result->author);
            unset($result->creators);
        }
        $creator_host = parse_url($url, PHP_URL_HOST);
        $creator_host = is_string($creator_host) ? mb_strtolower($creator_host) : '';
        // The old NPR translator emits each letter of a string byline as a separate author.
        if (
            in_array($creator_host, ['npr.org', 'www.npr.org'], true) &&
            count($result->author ?? []) >= 4 &&
            array_all($result->author, static fn (array $name): bool =>
                mb_trim($name[0] ?? '') === '' && preg_match('~\A[A-Za-z]\z~', mb_trim($name[1] ?? '')) === 1)
        ) {
            unset($result->author);
        }
        // CalMatters supplies this collective byline as two parts of a person's name.
        $is_calmatters = in_array($creator_host, ['calmatters.org', 'www.calmatters.org'], true);
        if ($is_calmatters) {
            $result->author = array_values(array_filter(
                $result->author ?? [],
                static fn (array $name): bool => !str_i_same('Guest Commentary', mb_trim(mb_trim($name[0] ?? '') . ' ' . mb_trim($name[1] ?? '')))
            ));
        }
        // Filter out bad author name components and remove entirely empty author entries
        $i = 0;
        while (isset($result->author[$i])) {
            if (is_bad_author((string) @$result->author[$i][1])) {
                unset($result->author[$i][1]);
            }
            if (is_bad_author((string) @$result->author[$i][0])) {
                unset($result->author[$i][0]);
            }
            // If both given and family names are missing, bad, or empty, remove the entire author entry
            $first_name = isset($result->author[$i][0]) ? mb_trim((string) $result->author[$i][0]) : '';
            $last_name = isset($result->author[$i][1]) ? mb_trim((string) $result->author[$i][1]) : '';
            if ($first_name === '' && $last_name === '') {
                unset($result->author[$i]);
            }
            $i++;
        }
        unset($i);
        // Re-index array to eliminate gaps in numeric indices caused by unsetting elements
        // This ensures author numbering will be contiguous (1, 2, 3...) instead of (1, 3, 5...)
        if (isset($result->author) && is_array($result->author)) {
            $result->author = array_values($result->author);
        }

        // Use a dedicated counter for author numbering to ensure contiguous numbering
        // Do not rely on array indices, as they may have gaps if authors were filtered
        // Citoid sometimes returns the same author more than once. Skip exact duplicates
        // so that for example authors 1-2 are not repeated as authors 3-4.
        $author_number = 0;
        $seen_zotero_authors = [];
        $i = 0;
        while (isset($result->author[$i])) {
            $full_name = mb_trim(($result->author[$i][0] ?? '') . ' ' . ($result->author[$i][1] ?? ''));
            $institution = mb_trim($result->author[$i][0] ?? '') === '' && is_institutional_author_name($full_name);
            if ($institution && self::creator_is_site_name($full_name, $url, $result)) {
                ++$i;
                continue;
            }
            if ($institution || author_is_human($full_name)) {
                $author_key = mb_strtolower(mb_trim((string) @$result->author[$i][0])) . '|' . mb_strtolower(mb_trim((string) @$result->author[$i][1]));
                if (isset($seen_zotero_authors[$author_key])) {
                    $i++;
                    continue;
                }
                $seen_zotero_authors[$author_key] = true;
                ++$author_number;  // Pre-increment before adding
                $template->validate_and_add('author' . (string) $author_number, (string) @$result->author[$i][1], (string) @$result->author[$i][0],
                                                                isset($result->rights) ? (string) $result->rights : '', false);
                // Break if nothing was added (e.g., template already has authors)
                if ($template->blank(['author' . (string) $author_number, 'first' . (string) $author_number, 'last' . (string) $author_number])) {
                    if (!$institution || $template->had_initial_author() || $template->had_initial_editor()) {
                        break;
                    }
                    --$author_number;
                }
            }
            $i++;
        }
        unset($i);
        unset($seen_zotero_authors);

        if ((mb_stripos($url, '/sfdb.org') !== false || mb_stripos($url, '.sfdb.org') !== false) && $template->blank(WORK_ALIASES)) {
                $template->add_if_new('website', 'sfdb.org');
        }

        // see https://www.mediawiki.org/wiki/Citoid/itemTypes
        if (isset($result->itemType)) {
            switch ($result->itemType) {
                case 'book':
                case 'bookSection':
                    // Too much bad data to risk switching journal to book or vice versa.
                    // also reject 'review'
                    if ($template->wikiname() === 'cite web' &&
                            $template->can_auto_convert_web_to_cite_book() &&
                            mb_stripos($url . @$result->title . @$result->bookTitle . @$result->publicationTitle, 'review') === false &&
                            mb_stripos($url, 'archive.org') === false && !preg_match('~^https?://[^/]*journal~', $url) &&
                            mb_stripos($url, 'booklistonline') === false &&
                            mb_stripos($url, 'catalogue.bnf') === false &&
                            mb_stripos($url, 'finna.fi') === false &&
                            mb_stripos($url, 'planetebd.com') === false &&
                            mb_stripos($url, 'data.bnf.fr') === false &&
                            mb_stripos($url, 'audible.com') === false &&
                            mb_stripos($url, 'elonet.fi') === false
                        ) {
                        $template->change_name_to('cite book');
                    }
                    break;
                case 'journalArticle':
                case 'conferencePaper':
                case 'report': // ssrn uses this
                    $originalName = $template->wikiname();
                    if ($template->has('ssrn')) {
                        if ($originalName === 'cite web') {
                            $template->change_name_to('cite ssrn');
                        }
                    } elseif (($template->wikiname() === 'cite web') &&
                            (str_ireplace(NON_JOURNAL_WEBSITES, '', $url) === $url) &&
                            !$template->blank(WORK_ALIASES) &&
                            (str_ireplace('breakingnews', '', $url) === $url) &&
                            (str_ireplace('/blog/', '', $url) === $url)) {
                        $template->change_name_to('cite journal');
                    }
                    break;
                case 'magazineArticle':
                    if ($template->wikiname() === 'cite web') {
                        $template->change_name_to('cite magazine');
                    }
                    break;
                case 'newspaperArticle':  // Many things get called "news" in error
                    /* if ($template->wikiname() === 'cite web') {
                        $test_data = $template->get('work') . $template->get('website') .
                            $template->get('url') . $template->get('chapter-url') .
                            $template->get('title') . $template->get('encyclopedia') .
                            $template->get('encyclopædia') . $url;
                        if (str_ireplace(['.gov', 'encyclopedia', 'encyclopædia'], '', $test_data) === $test_data) {
                            $template->change_name_to('cite news');
                        }
                    } */
                    break;
                case 'thesis':
                    $template->change_name_to('cite thesis');
                    if (isset($result->university)) {
                        $template->add_if_new('publisher', $result->university);
                    }
                    if (isset($result->thesisType) && $template->blank(['type', 'medium', 'degree'])) {
                        $type = (string) $result->thesisType;
                        $type = str_replace('.', '', $type);
                        if (in_array($type, THESIS_TYPES, true)) {
                            $template->add_if_new('type', $type); // Prefer type since it exists in cite journal too
                        }
                    }
                    break;

                case 'email': // Often uses subject, not title
                case 'webpage':
                case 'blogPost':
                case 'document':// Could be a journal article or a genuine web page.
                case 'preprint':
                case 'entry':
                case 'videoRecording':
                case 'film':
                case 'map':   // @codeCoverageIgnore
                case 'bill':  // @codeCoverageIgnore
                case 'manuscript':  // @codeCoverageIgnore
                case 'audioRecording':  // @codeCoverageIgnore
                case 'presentation':   // @codeCoverageIgnore
                case 'computerProgram':  // @codeCoverageIgnore
                case 'forumPost':    // @codeCoverageIgnore
                case 'tvBroadcast':    // @codeCoverageIgnore
                case 'podcast':    // @codeCoverageIgnore
                case 'artwork':    // @codeCoverageIgnore
                case 'case':    // @codeCoverageIgnore
                case 'statute':    // @codeCoverageIgnore
                case 'interview':  // @codeCoverageIgnore
                case 'letter':  // @codeCoverageIgnore
                case 'dataset':  // @codeCoverageIgnore
                case 'radioBroadcast':  // @codeCoverageIgnore
                        // Do not change type. Would need to think about parameters
                case 'patent':    // @codeCoverageIgnore
                        // Do not change type. This seems to include things that will just make people angry if we change type to encyclopedia
                case 'encyclopediaArticle':  // @codeCoverageIgnore
                        // Probably tick people off too
                case 'dictionaryEntry':  // @codeCoverageIgnore
                    // Nothing special that we know of yet
                    break;

                default:                                     // @codeCoverageIgnore
                    report_minor_error("Unhandled itemType: " . echoable($result->itemType) . " for " . echoable($url)); // @codeCoverageIgnore
            }

            // Generic book-page creators are unreliable. Only canonical JSTOR
            // stable URL responses may supply book or chapter creators.
            $jstor_book_creators = $require_title_match &&
                preg_match('~^https://www[.]jstor[.]org/stable/~i', $url) === 1 &&
                in_array($result->itemType, ['book', 'bookSection'], true);
            if (in_array($result->itemType, ['journalArticle', 'newspaperArticle', 'report', 'magazineArticle', 'thesis'], true) ||
                $jstor_book_creators) {
                // Websites often have non-authors listed in metadata
                // Citoid sometimes returns the same creator more than once. Skip exact duplicates
                // so that for example authors 1-2 are not repeated as authors 3-4.
                $seen_creators = [];
                $i = 0;
                $author_i = 0;
                $editor_i = 0;
                $translator_i = 0;
                while (isset($result->creators[$i])) {
                    $creator = $result->creators[$i];
                    $creatorType = $creator->creatorType ?? 'author';
                    $given_name = (string) ($creator->firstName ?? '');
                    $family_name = (string) ($creator->lastName ?? '');
                    $single_field = mb_trim((string) ($creator->name ?? ''));
                    $literal_name = $single_field !== '' ||
                        (in_array($creator->fieldMode ?? null, [1, '1'], true) && mb_trim($given_name) === '');
                    if ($single_field !== '') {
                        $given_name = '';
                        $family_name = $single_field;
                    }
                    if ($literal_name || isset($creator->firstName, $creator->lastName)) {
                        // Skip creators whose name is really the site or publication name.
                        $creator_name = mb_trim(mb_trim($given_name) . ' ' . mb_trim($family_name));
                        if (($is_calmatters && str_i_same('Guest Commentary', $creator_name)) ||
                            self::creator_is_site_name($creator_name, $url, $result)) {
                            $i++;
                            continue;
                        }
                        $creator_first = mb_strtolower(normalize_unicode_nfc(mb_trim($given_name)));
                        $creator_last = mb_strtolower(normalize_unicode_nfc(mb_trim($family_name)));
                        $creator_role = mb_strtolower(mb_trim((string) $creatorType));
                        $creator_key = $creator_first . '|' . $creator_last . '|' . $creator_role;
                        if (isset($seen_creators[$creator_key])) {
                            $i++;
                            continue;
                        }
                        $seen_creators[$creator_key] = true;
                        if ($literal_name || author_is_human($creator_name) ||
                            (mb_trim($given_name) === '' && is_institutional_author_name($family_name))) {
                            // Increment counter only after validation passes, based on creator type
                            switch ($creatorType) {
                                case 'author':
                                case 'contributor':
                                case 'artist':
                                    // Only omit JSTOR contributors; preserve other author roles.
                                    if ($creatorType === 'contributor' && $require_title_match) {
                                        $authorParam = '';
                                        break;
                                    }
                                    ++$author_i;
                                    $authorParam = 'author' . (string) $author_i;
                                    break;
                                case 'bookAuthor': // Not necessarily the chapter author.
                                    $authorParam = '';
                                    break;
                                case 'editor':
                                    ++$editor_i;
                                    $authorParam = 'editor' . (string) $editor_i;
                                    break;
                                case 'translator':
                                    ++$translator_i;
                                    $authorParam = 'translator' . (string) $translator_i;
                                    break;
                                case 'reviewedAuthor':  // @codeCoverageIgnore
                                    $authorParam = '';   // @codeCoverageIgnore
                                    break;         // @codeCoverageIgnore
                                case 'performer': // http://catalog.nypl.org/search/o77059475
                                    $authorParam = '';
                                    break;
                                case 'presenter': // https://zenodo.org/records/4249971
                                    $authorParam = '';
                                    break;
                                case 'seriesEditor': // https://www.jstor.org/stable/10.3138/9781442689039
                                    $authorParam = '';
                                    break;
                                case 'programmer': // https://zenodo.org/record/7768344
                                    $authorParam = '';
                                    break;
                                default:                                // @codeCoverageIgnore
                                    report_minor_error("Unrecognized creator type: " . echoable($creatorType) . ' FROM ' . echoable($url));   // @codeCoverageIgnore
                                    $authorParam = '';                          // @codeCoverageIgnore
                            }
                            if ($authorParam) {
                                if (is_bad_author($family_name)) {
                                    $family_name = '';
                                }
                                if (is_bad_author($given_name)) {
                                    $given_name = '';
                                }
                                // SSRN Zotero translator (Citoid) returns names in wrong fields.
                                // This is a known upstream translator bug:
                                //   firstName contains the full comma-separated name (e.g. "Alesina, Alberto")
                                //   lastName contains only the trailing fragment (e.g. "F.")
                                // or for single-word names:
                                //   firstName ends with a comma (e.g. "Zeira,")
                                //   lastName is the given name (e.g. "Joseph")
                                // A comma in firstName is the reliable signal of this broken format.
                                // We reconstruct the full name by concatenating both fields,
                                // producing e.g. "Alesina, Alberto F." or "Zeira, Joseph",
                                // then let format_author() parse it correctly into last/first.
                                if (!$literal_name && $template->has('ssrn') && mb_strpos($given_name, ',') !== false) {
                                    $fullName = mb_trim($given_name) . ' ' . mb_trim($family_name);
                                    $template->validate_and_add($authorParam, $fullName, '', isset($result->rights) ? (string) $result->rights : '', false);
                                } else {
                                    $template->validate_and_add($authorParam, $family_name, $given_name,
                                    isset($result->rights) ? (string) $result->rights : '', false, $literal_name);
                                }
                                if ($literal_name || (mb_trim($given_name) === '' && is_institutional_author_name($family_name))) {
                                    if ($template->had_initial_author() || $template->had_initial_editor()) {
                                        break;
                                    }
                                    // A rejected or reclassified creator does not consume a slot.
                                    $creator_params = str_starts_with($authorParam, 'author')
                                        ? [$authorParam, 'first' . $author_i, 'last' . $author_i]
                                        : [$authorParam];
                                    if ($template->blank($creator_params)) {
                                        if (str_starts_with($authorParam, 'author')) {
                                            --$author_i;
                                        } elseif (str_starts_with($authorParam, 'editor')) {
                                            --$editor_i;
                                        } else {
                                            --$translator_i;
                                        }
                                    }
                                } elseif (
                                    (str_starts_with($authorParam, 'author') && $template->blank([$authorParam, 'first' . $author_i, 'last' . $author_i])) ||
                                    (!str_starts_with($authorParam, 'author') && $template->blank($authorParam))
                                ) {
                                    break;
                                }
                            }
                        }
                    }
                    $i++;
                }
                unset($i);
                unset($seen_creators);
            }
            if (mb_stripos(mb_trim($template->get('publisher')), 'Associated Press') !== false &&
                mb_stripos($url, 'ap.org') === false  ) {
                if ($template->wikiname() === 'cite news') {
                    $template->rename('publisher', 'agency'); // special template parameter just for them
                }
                if (mb_stripos(mb_trim($template->get('author')), 'Associated Press') === 0) {
                    $template->forget('author'); // all too common
                }
            }
            if (mb_stripos(mb_trim($template->get('publisher')), 'Reuters') !== false &&
                mb_stripos($url, 'reuters.org') === false ) {
                if ($template->wikiname() === 'cite news') {
                    $template->rename('publisher', 'agency'); // special template parameter just for them
                }
                if (mb_stripos(mb_trim($template->get('author')), 'Reuters') === 0) {
                    $template->forget('author'); // all too common
                }
            }
        }
        if ($template->wikiname() === 'cite web') {
            if (mb_stripos($url, 'businesswire.com/news') !== false ||
                mb_stripos($url, 'prnewswire.com/') !== false ||
                mb_stripos($url, 'globenewswire.com/') !== false ||
                mb_stripos($url, 'newswire.com/') !== false) {
                $template->change_name_to('cite press release');
            }
        }
        return;
    }

} // End of CLASS
