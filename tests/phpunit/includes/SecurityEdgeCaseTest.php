<?php

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/src/includes/PublicConfig.php';
require_once dirname(__DIR__, 3) . '/src/includes/request_security.php';
require_once dirname(__DIR__, 3) . '/src/includes/big_jobs.php';

final class SecurityEdgeCaseTest extends PHPUnit\Framework\TestCase {
    /** @var array<string, string|false> */
    private array $saved_environment = [];
    private bool $session_was_set;
    private string $saved_session;

    #[\Override]
    protected function setUp(): void {
        foreach (['PUBLIC_BASE_URL', 'ALLOWED_HOSTS', 'ALLOWED_ORIGINS'] as $name) {
            $this->saved_environment[$name] = getenv($name);
        }
        $this->session_was_set = isset($_SESSION);
        if ($this->session_was_set) {
            $this->saved_session = serialize($_SESSION);
        }

        putenv('PUBLIC_BASE_URL=https://public.example/tools');
        putenv('ALLOWED_HOSTS=public.example');
        putenv('ALLOWED_ORIGINS=https://public.example,https://*.example.org');
        $_SESSION = [];
    }

    #[\Override]
    protected function tearDown(): void {
        foreach ($this->saved_environment as $name => $value) {
            if ($value === false) {
                putenv($name);
            } else {
                putenv($name . '=' . $value);
            }
        }

        if ($this->session_was_set) {
            $_SESSION = unserialize($this->saved_session);
        } else {
            unset($_SESSION);
        }
    }

    public function testHostNormalizationRejectsHeaderAndAuthorityConfusion(): void {
        foreach ([
            "public.example\r\nX-Injected: yes",
            "public.example\n",
            "public.example\t",
            "public.example\x00evil.example",
            "public.example\x1fevil.example",
            "public.example\x7fevil.example",
            'user@public.example',
            'public.example,evil.example',
            'public.example#evil.example',
            'public.example?next=evil.example',
            'public.example\\evil.example',
        ] as $host) {
            $this->assertNull(normalize_public_host($host), 'Host should be rejected: ' . bin2hex($host));
        }
    }

    public function testHostNormalizationRejectsUnicodeAndIpv6ZoneIdentifiers(): void {
        foreach ([
            'paypał.example',
            'раypal.example',
            "public\u{FF0E}example",
            '[fe80::1%25eth0]',
            '[fe80::1%eth0]',
        ] as $host) {
            $this->assertNull(normalize_public_host($host), 'Ambiguous host should be rejected: ' . $host);
        }
    }

    public function testHostPortSecurityBoundariesAreExact(): void {
        $this->assertSame('public.example:1', normalize_public_host('public.example:1'));
        $this->assertSame('public.example:65535', normalize_public_host('public.example:65535'));
        $this->assertNull(normalize_public_host('public.example:0'));
        $this->assertNull(normalize_public_host('public.example:65536'));
    }

    public function testRequestHostAllowlistRejectsHeaderInjectionAndSuffixConfusion(): void {
        putenv('ALLOWED_HOSTS=public.example');

        foreach ([
            'public.example.evil.test',
            'evilpublic.example',
            "public.example\r\nHost: evil.test",
            'public.example@evil.test',
            'public.example:443',
        ] as $host) {
            $this->assertFalse(request_host_is_allowed($host), 'Request host should be rejected: ' . $host);
        }
    }

    public function testConfiguredHostAllowlistFailsClosedOnEmptyEntries(): void {
        foreach (['public.example,', ',public.example', 'public.example,,preview.example'] as $configured) {
            putenv('ALLOWED_HOSTS=' . $configured);
            try {
                configured_allowed_hosts();
                $this->fail('Malformed ALLOWED_HOSTS was accepted: ' . $configured);
            } catch (RuntimeException $exception) {
                $this->assertSame('ALLOWED_HOSTS contains an invalid host', $exception->getMessage());
            }
        }
    }

    public function testCorsOriginRejectsOpaqueNetworkAndHeaderInjectionForms(): void {
        foreach ([
            'null',
            '//evil.example',
            'file://public.example',
            'data:text/html,hello',
            'https://public.example/',
            "https://public.example\r\nAccess-Control-Allow-Origin: https://evil.example",
            "https://public.example\x00.evil.example",
            'https://public.example@evil.example',
        ] as $origin) {
            $this->assertNull(normalize_cors_origin($origin), 'Origin should be rejected: ' . bin2hex($origin));
        }
    }

    public function testCorsWildcardRequiresRealSubdomainMatchingSchemeAndPort(): void {
        putenv('ALLOWED_ORIGINS=https://*.example.org:8443');

        $this->assertSame(
            'https://a.b.example.org:8443',
            allowed_cors_origin('https://a.b.example.org:8443')
        );
        foreach ([
            'https://example.org:8443',
            'https://evilexample.org:8443',
            'https://example.org.evil.test:8443',
            'http://a.example.org:8443',
            'https://a.example.org',
            'https://a.example.org:443',
        ] as $origin) {
            $this->assertNull(allowed_cors_origin($origin), 'Wildcard origin should not match: ' . $origin);
        }
    }

    public function testExactCorsOriginDoesNotAliasExplicitDefaultPort(): void {
        putenv('ALLOWED_ORIGINS=https://public.example');

        $this->assertSame('https://public.example', allowed_cors_origin('https://PUBLIC.EXAMPLE'));
        $this->assertNull(allowed_cors_origin('https://public.example:443'));
    }

    public function testConfiguredOriginAllowlistFailsClosedOnEmptyEntries(): void {
        foreach ([
            'https://public.example,',
            ',https://public.example',
            'https://public.example,,https://preview.example',
        ] as $configured) {
            putenv('ALLOWED_ORIGINS=' . $configured);
            try {
                configured_allowed_origins();
                $this->fail('Malformed ALLOWED_ORIGINS was accepted: ' . $configured);
            } catch (RuntimeException $exception) {
                $this->assertSame('ALLOWED_ORIGINS contains an invalid origin', $exception->getMessage());
            }
        }
    }

    public function testPublicUrlHelpersRejectEveryRawControlCharacterClass(): void {
        foreach (["\x00", "\x09", "\x0a", "\x0d", "\x1f", "\x20", "\x7f"] as $control) {
            $path = '/safe' . $control . 'unsafe';
            foreach ([
                static fn (string $value): string => public_url($value),
                static fn (string $value): string => public_url_path($value),
            ] as $builder) {
                try {
                    $builder($path);
                    $this->fail('Control character was accepted in public path: ' . bin2hex($control));
                } catch (InvalidArgumentException $exception) {
                    $this->assertSame('A public URL path must be local and absolute', $exception->getMessage());
                }
            }
        }
    }

    public function testOAuthReturnPathRejectsHeaderAndNetworkPathTricks(): void {
        foreach ([
            '//evil.example/callback',
            '///evil.example/callback',
            '/\\evil.example/callback',
            "/safe\r\nLocation: https://evil.example",
            "/safe\tvalue",
            '/safe path',
            'https://evil.example/callback',
        ] as $return_path) {
            $this->assertFalse(is_valid_local_return_path($return_path));
            try {
                oauth_authentication_url($return_path);
                $this->fail('Unsafe OAuth return path was accepted: ' . bin2hex($return_path));
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('OAuth return path is invalid', $exception->getMessage());
            }
        }
    }

    public function testOAuthReturnPathQueryCannotEscapeOuterAuthenticationQuery(): void {
        $return_path = '/process_page.php?page=Example&return=https://evil.example/#fragment';
        $url = oauth_authentication_url($return_path);

        $this->assertStringStartsWith('https://public.example/tools/authenticate.php?', $url);
        $query = parse_url($url, PHP_URL_QUERY);
        $this->assertIsString($query);
        parse_str($query, $params);
        $this->assertSame(['return' => $return_path], $params);
        $this->assertSame('public.example', parse_url($url, PHP_URL_HOST));
    }

    public function testHttpsSessionOptionsKeepDefensiveCookieSettingsEnabled(): void {
        putenv('PUBLIC_BASE_URL=https://public.example/tools');

        $this->assertSame([
            'use_strict_mode' => true,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => true,
        ], public_session_start_options());
        $this->assertSame([
            'use_strict_mode' => true,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => true,
            'read_and_close' => true,
        ], public_session_start_options(true));
    }

    public function testHttpSessionOptionsDisableOnlySecureCookieFlag(): void {
        putenv('PUBLIC_BASE_URL=http://public.example/tools');

        $options = public_session_start_options();
        $this->assertTrue($options['use_strict_mode']);
        $this->assertTrue($options['cookie_httponly']);
        $this->assertSame('Lax', $options['cookie_samesite']);
        $this->assertFalse($options['cookie_secure']);
    }

    public function testCsrfComparisonIsExactCaseSensitiveAndBinarySafe(): void {
        $server = ['REQUEST_METHOD' => 'POST'];
        $session = ['csrf_token' => 'AbCd0123-token'];

        $this->assertTrue(request_has_valid_post_csrf($server, ['csrf_token' => 'AbCd0123-token'], $session));
        foreach ([
            'abcd0123-token',
            'AbCd0123-TOKEN',
            ' AbCd0123-token',
            'AbCd0123-token ',
            'AbCd0123-token-extra',
            "AbCd0123-token\x00",
            '',
        ] as $posted_token) {
            $this->assertFalse(
                request_has_valid_post_csrf($server, ['csrf_token' => $posted_token], $session),
                'Altered CSRF token should be rejected: ' . bin2hex($posted_token)
            );
        }
    }

    public function testCsrfValidationFailsClosedOnMethodVariants(): void {
        $post = ['csrf_token' => 'token'];
        $session = ['csrf_token' => 'token'];

        foreach (['', 'GET', 'PUT', 'PATCH', 'DELETE', 'post', 'POST '] as $method) {
            $this->assertFalse(
                request_has_valid_post_csrf(['REQUEST_METHOD' => $method], $post, $session),
                'Method should not be treated as POST: ' . bin2hex($method)
            );
        }
    }

    public function testConfirmationFieldBuildersStripSecuritySensitiveAndUnknownInput(): void {
        $query = [
            'edit' => 'toolbar',
            'wiki_base' => 'en',
            'pcre' => '1',
            'slow' => '0',
            'csrf_token' => 'attacker-controlled',
            'return' => '//evil.example',
            'redirect' => 'https://evil.example',
            'extended_limit' => '999999',
            'PHP_ADSABSAPIKEY' => 'secret',
            'unexpected' => '<script>alert(1)</script>',
        ];

        $this->assertSame([
            'page' => 'Example',
            'edit' => 'toolbar',
            'wiki_base' => 'en',
            'pcre' => '1',
            'slow' => '1',
        ], process_page_confirmation_fields('Example', $query));

        $this->assertSame([
            'cat' => 'Maintenance',
            'extended_limit' => '1',
            'edit' => 'toolbar',
            'wiki_base' => 'en',
            'pcre' => '1',
            'slow' => '1',
        ], category_confirmation_fields('Maintenance', $query));
    }

    public function testCategoryConfirmationCannotOverrideServerControlledExtendedLimit(): void {
        foreach (['0', '-1', '999999999', 'attacker'] as $value) {
            $fields = category_confirmation_fields('Maintenance', ['extended_limit' => $value]);
            $this->assertSame('1', $fields['extended_limit']);
        }
    }

    public function testPublicRequestConfigurationFailsClosedOnMalformedSecurityConfig(): void {
        putenv('PUBLIC_BASE_URL=https://public.example');
        putenv('ALLOWED_HOSTS=public.example');
        putenv('ALLOWED_ORIGINS=https://public.example');
        $this->assertTrue(public_request_configuration_is_valid('public.example'));

        putenv('ALLOWED_HOSTS=public.example,');
        $this->assertFalse(public_request_configuration_is_valid('public.example'));

        putenv('ALLOWED_HOSTS=public.example');
        putenv('ALLOWED_ORIGINS=https://public.example,');
        $this->assertFalse(public_request_configuration_is_valid('public.example'));

        putenv('ALLOWED_ORIGINS=https://public.example');
        $this->assertFalse(public_request_configuration_is_valid("public.example\r\nHost: evil.example"));
    }

    public function testBigJobLockNameCannotEscapeSharedMemoryDirectory(): void {
        $_SESSION['citation_bot_user_id'] = "../../../../etc/passwd\x00\xff\r\n";
        $path = big_jobs_name();

        $this->assertSame(big_jobs_state_directory(), dirname($path));
        $this->assertMatchesRegularExpression('~\A[A-Za-z0-9+_]*_1\z~D', basename($path));
        $this->assertStringNotContainsString('..', basename($path));
        $this->assertStringNotContainsString('/', basename($path));
        $this->assertStringNotContainsString('\\', basename($path));
        $this->assertStringNotContainsString("\x00", basename($path));
    }

    public function testDebugLogUsesRepositoryRootOutsideSourceTree(): void {
        $repository_root = realpath(dirname(__DIR__, 3));
        $source_root = realpath(dirname(__DIR__, 3) . '/src');
        $this->assertIsString($repository_root);
        $this->assertIsString($source_root);
        if (!is_string($repository_root) || !is_string($source_root)) {
            throw new RuntimeException('Unable to resolve Citation Bot paths.');
        }

        $log_path = bot_debug_log_path();
        $this->assertSame(
            $repository_root . DIRECTORY_SEPARATOR . 'DebugLog.txt',
            $log_path
        );
        $this->assertFalse(
            str_starts_with($log_path, $source_root . DIRECTORY_SEPARATOR)
        );
    }

    public function testDebugLogOmitsAuthenticatedUsername(): void {
        $source = file_get_contents(dirname(__DIR__, 3) . '/src/includes/setup.php');
        $this->assertIsString($source);
        if (!is_string($source)) {
            throw new RuntimeException('Unable to read setup.php.');
        }

        $start = mb_strpos($source, 'function bot_debug_log(string $log_this): void');
        $this->assertIsInt($start);
        if (!is_int($start)) {
            throw new RuntimeException('Unable to locate bot_debug_log.');
        }
        $body = mb_substr($source, $start, 2000);

        $this->assertStringNotContainsString(
            'get_last_user',
            $body,
            'DebugLog must not persist the authenticated Wikipedia username.'
        );
        $this->assertStringContainsString('get_last_title', $body);
        $this->assertStringContainsString('WIKI_BASE', $body);
    }

    public function testExecutionControlsDoNotReadFromMergedRequestSuperglobal(): void {
        $source_root = dirname(__DIR__, 3) . '/src';
        foreach ([
            'includes/setup.php',
            'process_page.php',
            'category.php',
        ] as $relative_path) {
            $source = file_get_contents(
                $source_root . DIRECTORY_SEPARATOR . $relative_path
            );
            $this->assertIsString($source);
            if (!is_string($source)) {
                throw new RuntimeException('Unable to read ' . $relative_path . '.');
            }

            $this->assertStringNotContainsString(
                '$_REQUEST[',
                $source,
                $relative_path . ' must not use PHP\'s merged request input'
            );
        }

        $setup = file_get_contents($source_root . '/includes/setup.php');
        $process_page = file_get_contents($source_root . '/process_page.php');
        $category = file_get_contents($source_root . '/category.php');
        $this->assertIsString($setup);
        $this->assertIsString($process_page);
        $this->assertIsString($category);
        if (!is_string($setup) || !is_string($process_page) || !is_string($category)) {
            throw new RuntimeException('Unable to read request-processing sources.');
        }

        $this->assertStringContainsString(
            "if (isset(\$_POST[\$name]))",
            $setup
        );
        $this->assertStringContainsString(
            "if (isset(\$_GET[\$name]))",
            $setup
        );
        $this->assertStringContainsString(
            'process_page_confirmation_fields($pages, $_GET)',
            $process_page
        );
        $this->assertStringContainsString("\$_POST['edit'] ?? null", $process_page);
        $this->assertStringContainsString("\$_POST['edit'] ?? null", $category);
    }

    public function testEnvironmentConfigurationIsLoadedFromRepositoryRoot(): void {
        $repository_root = realpath(dirname(__DIR__, 3));
        $source_root = realpath(dirname(__DIR__, 3) . '/src');
        $this->assertIsString($repository_root);
        $this->assertIsString($source_root);
        if (!is_string($repository_root) || !is_string($source_root)) {
            throw new RuntimeException('Unable to resolve Citation Bot paths.');
        }

        foreach ([
            'src/index.php',
            'src/process_page.php',
            'src/authenticate.php',
            'src/kill_big_job.php',
            'tools/update_statistics.php',
            'src/gitpull.php',
            'src/reset_big_run_state.php',
        ] as $entry_point) {
            $source = file_get_contents(
                $repository_root . DIRECTORY_SEPARATOR . $entry_point
            );
            $this->assertIsString($source);
            if (!is_string($source)) {
                throw new RuntimeException('Unable to read ' . $entry_point . '.');
            }
            $this->assertStringContainsString(
                "dirname(__DIR__) . '/env.php'",
                $source
            );
            $this->assertStringNotContainsString(
                "__DIR__ . '/env.php'",
                $source
            );
        }

        $setup = file_get_contents($source_root . '/includes/setup.php');
        $this->assertIsString($setup);
        if (!is_string($setup)) {
            throw new RuntimeException('Unable to read setup.php.');
        }
        $this->assertStringContainsString(
            "dirname(__DIR__, 2) . '/env.php'",
            $setup
        );

        $harness = file_get_contents($repository_root . '/tools/cs1_harness.php');
        $this->assertIsString($harness);
        if (!is_string($harness)) {
            throw new RuntimeException('Unable to read CS1 harness.');
        }
        $this->assertStringContainsString(
            "dirname(__DIR__) . '/env.php'",
            $harness
        );
    }

    public function testStatisticsJobRejectsWebRequestsBeforeBootstrap(): void {
        $repository_root = dirname(__DIR__, 3);
        $this->assertFileDoesNotExist($repository_root . '/src/update_statistics.php');
        $source = file_get_contents($repository_root . '/tools/update_statistics.php');
        $this->assertIsString($source);
        if (!is_string($source)) {
            throw new RuntimeException('Unable to read statistics job.');
        }
        $guard = <<<'PHP'
<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(0);
}
PHP;
        $this->assertStringStartsWith($guard, $source);
        $this->assertStringContainsString(
            "require_once dirname(__DIR__) . '/src/includes/setup.php';",
            $source
        );
    }

    public function testGitpullSubprocessDoesNotInheritApplicationSecrets(): void {
        $source = file_get_contents(__DIR__ . '/../../../src/includes/DeploymentGit.php');
        $this->assertIsString($source);
        if (!is_string($source)) {
            throw new RuntimeException('Unable to read DeploymentGit.php.');
        }

        $this->assertStringNotContainsString('shell_exec(', $source);
        $this->assertStringContainsString(
            "\$command = ['/usr/bin/git', '-C', \$repository, ...\$arguments];",
            $source
        );
        $this->assertStringContainsString('proc_open(', $source);

        $environment_start = mb_strpos(
            $source,
            'function gitpull_process_environment(): array'
        );
        $runner_start = mb_strpos(
            $source,
            'function gitpull_run_git(array $arguments, string $repository): array'
        );
        $this->assertIsInt($environment_start);
        $this->assertIsInt($runner_start);
        if (!is_int($environment_start) || !is_int($runner_start)) {
            throw new RuntimeException('Unable to locate Git subprocess helpers.');
        }

        $environment_source = mb_substr(
            $source,
            $environment_start,
            $runner_start - $environment_start
        );

        foreach ([
            'DEPLOY_TOKEN',
            'PHP_ADSABSAPIKEY',
            'PHP_OAUTH_CONSUMER_TOKEN',
            'PHP_OAUTH_CONSUMER_SECRET',
            'PHP_OAUTH_ACCESS_TOKEN',
            'PHP_OAUTH_ACCESS_SECRET',
            'PHP_WP_OAUTH_CONSUMER',
            'PHP_WP_OAUTH_SECRET',
            'PHP_S2APIKEY',
            'NLM_APIKEY',
            'NLM_EMAIL',
        ] as $secret_name) {
            $this->assertStringNotContainsString($secret_name, $environment_source);
        }
    }

    public function testGitOutputIsBoundedAndSafeToDisplay(): void {
        require_once dirname(__DIR__, 3) . '/src/includes/DeploymentGit.php';
        if (!is_executable('/usr/bin/git')) {
            $this->markTestSkipped('Deployment uses /usr/bin/git');
        }
        $directory = dirname(__DIR__, 3);
        $value = "Résumé\t東京\x1b\x07\x7f\xc2\x9b\x9b" . str_repeat('x', 1024);
        $output = gitpull_run_git(['-c', 'test.value=' . $value, 'config', '--get', 'test.value'], $directory);
        $this->assertSame(0, $output['status']);
        $this->assertStringStartsWith("Résumé\t東京", $output['output']);
        $this->assertTrue(mb_check_encoding($output['output'], 'UTF-8'));
        $this->assertDoesNotMatchRegularExpression('~[\x00-\x08\x0b\x0c\x0e-\x1f\x7f-\x9f]~u', $output['output']);

        // Git appends a newline, bringing the captured output to exactly the limit.
        $value = str_repeat('x', GITPULL_MAX_COMMAND_OUTPUT_BYTES - 1);
        $exact = gitpull_run_git(['-c', 'test.value=' . $value, 'config', '--get', 'test.value'], $directory);
        $this->assertSame(0, $exact['status']);
        $this->assertSame($value . "\n", $exact['output']);

        $value = str_repeat('x', GITPULL_MAX_COMMAND_OUTPUT_BYTES + 4096);
        $long = gitpull_run_git(['-c', 'test.value=' . $value, 'config', '--get', 'test.value'], $directory);
        $this->assertSame(0, $long['status']);
        $this->assertSame(str_repeat('x', GITPULL_MAX_COMMAND_OUTPUT_BYTES) . "\n[Git output truncated]\n", $long['output']);

        $failure = gitpull_run_git(['--unknown-option-for-test'], $directory);
        $this->assertNotSame(0, $failure['status']);
        $this->assertStringContainsString('--unknown-option-for-test', $failure['output']);
    }

    public function testGitpullUsesAdvisoryLockAndPropagatesGitFailures(): void {
        $gitpull = file_get_contents(__DIR__ . '/../../../src/gitpull.php');
        $setup = file_get_contents(__DIR__ . '/../../../src/includes/setup.php');
        $this->assertIsString($gitpull);
        $this->assertIsString($setup);
        if (!is_string($gitpull) || !is_string($setup)) {
            throw new RuntimeException('Unable to read deployment sources.');
        }

        $this->assertStringContainsString("const LOCK_FILE = __DIR__ . '/../git_pull.lock';", $gitpull);
        $this->assertStringContainsString("\$git_pull_lock = dirname(__DIR__, 2) . '/git_pull.lock';", $setup);
        $this->assertStringContainsString('flock($lockHandle, LOCK_EX | LOCK_NB, $would_block)', $gitpull);
        $this->assertStringNotContainsString('@mkdir(LOCK_DIR', $gitpull);
        $this->assertStringContainsString('$git_status = 500;', $gitpull);
        $this->assertStringContainsString(
            'gitpull_result($git_hub, $git_status, $browserSubmission);',
            $gitpull
        );

        $this->assertStringContainsString(
            'flock($git_pull_lock_handle, LOCK_SH | LOCK_NB)',
            $setup
        );
        $this->assertStringNotContainsString('flock($git_pull_lock_handle, LOCK_UN)', $setup);
        $this->assertStringContainsString("\$GLOBALS['citation_bot_deployment_read_lock'] = \$git_pull_lock_handle;", $setup);
        $this->assertStringNotContainsString('sleep(5);', $setup);
        $this->assertStringContainsString('http_response_code(503);', $setup);
        $this->assertStringContainsString("header('Retry-After: 5')", $setup);
    }
}
