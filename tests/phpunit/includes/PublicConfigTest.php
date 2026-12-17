<?php

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/src/includes/PublicConfig.php';

final class PublicConfigTest extends PHPUnit\Framework\TestCase {
    /** @var array<string, string|false> */
    private array $saved_environment = [];
    private string|false $saved_http_host;

    #[\Override]
    protected function setUp(): void {
        foreach (['PUBLIC_BASE_URL', 'ALLOWED_HOSTS', 'ALLOWED_ORIGINS'] as $name) {
            $this->saved_environment[$name] = getenv($name);
        }
        $this->saved_http_host = is_string($_SERVER['HTTP_HOST'] ?? null) ? $_SERVER['HTTP_HOST'] : false;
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
        if ($this->saved_http_host === false) {
            unset($_SERVER['HTTP_HOST']);
        } else {
            $_SERVER['HTTP_HOST'] = $this->saved_http_host;
        }
    }

    public function testPublicBaseUrlIsNormalized(): void {
        putenv('PUBLIC_BASE_URL=https://Public.Example:8443/tools/');
        $this->assertSame('https://public.example:8443/tools', public_base_url());
        $this->assertSame('public.example:8443', public_base_host());
        $this->assertSame('https://public.example:8443/tools/authenticate.php', public_url('/authenticate.php'));
        $this->assertSame('/tools/authenticate.php', public_url_path('/authenticate.php'));
    }

    public function testPublicBaseUrlRejectsUnusableValues(): void {
        foreach ([
            '',
            'public.example',
            'javascript://public.example',
            'https://user@public.example',
            'https://public.example/?debug=1',
            'https://public.example/#fragment',
            'https://999.999.999.999',
            'https://public.example:0',
            "https://public.example\r\n.invalid",
        ] as $invalid) {
            putenv('PUBLIC_BASE_URL=' . $invalid);
            try {
                public_base_url();
                $this->fail('Invalid PUBLIC_BASE_URL was accepted: ' . $invalid);
            } catch (RuntimeException $exception) {
                $this->assertStringStartsWith('PUBLIC_BASE_URL ', $exception->getMessage());
            }
        }
    }

    public function testHostNormalizationHandlesIpv6AndRejectsMalformedAuthorities(): void {
        $this->assertSame('public.example:443', normalize_public_host('Public.Example:443'));
        $this->assertSame('[2001:db8::1]', normalize_public_host('[2001:DB8::1]'));
        $this->assertSame('[2001:db8::1]:8443', normalize_public_host('[2001:DB8::1]:8443'));

        foreach ([
            ' public.example',
            'public.example ',
            'public.example/path',
            'public.example:0',
            'public.example:65536',
            'public.example:invalid',
            '999.999.999.999',
            '.public.example',
            'public.example.',
            '-public.example',
            'public-.example',
            'public..example',
            '[2001:db8::invalid]',
            '[127.0.0.1]',
            '[2001:db8::1]:65536',
            str_repeat('a', 64) . '.example',
            str_repeat('a', 254),
        ] as $invalid) {
            $this->assertNull(normalize_public_host($invalid), 'Host should be rejected: ' . $invalid);
        }
    }

    public function testConfiguredHostsAreNormalizedAndDeduplicated(): void {
        putenv('ALLOWED_HOSTS=Public.Example, public.example, [2001:DB8::1]:8443');
        $this->assertSame(
            ['public.example', '[2001:db8::1]:8443'],
            configured_allowed_hosts()
        );
        $this->assertFalse(request_host_is_allowed(null));
        $this->assertFalse(request_host_is_allowed('bad host'));
    }

    public function testConfiguredHostsAreRequiredAndMustBeValid(): void {
        putenv('ALLOWED_HOSTS');
        try {
            configured_allowed_hosts();
            $this->fail('A missing ALLOWED_HOSTS value was accepted');
        } catch (RuntimeException $exception) {
            $this->assertSame('ALLOWED_HOSTS is missing', $exception->getMessage());
        }

        putenv('ALLOWED_HOSTS=public.example, bad host');
        $this->expectException(RuntimeException::class);
        configured_allowed_hosts();
    }

    public function testHostsAreExactAndIncludePorts(): void {
        putenv('ALLOWED_HOSTS=public.example, localhost:8081');
        $this->assertTrue(request_host_is_allowed('PUBLIC.EXAMPLE'));
        $this->assertTrue(request_host_is_allowed('localhost:8081'));
        $this->assertFalse(request_host_is_allowed('localhost'));
        $this->assertFalse(request_host_is_allowed('public.example.evil.test'));
        $this->assertFalse(request_host_is_allowed('public.example,evil.test'));
        $this->assertFalse(request_host_is_allowed('public.example/path'));
    }

    public function testBaseHostMustAlsoBeAllowed(): void {
        putenv('PUBLIC_BASE_URL=https://public.example');
        putenv('ALLOWED_HOSTS=public.example,preview.example');
        putenv('ALLOWED_ORIGINS=https://public.example');
        $this->assertTrue(public_request_configuration_is_valid('preview.example'));

        putenv('ALLOWED_HOSTS=preview.example');
        $this->assertFalse(public_request_configuration_is_valid('preview.example'));
    }

    public function testCorsOriginsUseExactOrLeftMostWildcardMatches(): void {
        putenv('ALLOWED_ORIGINS=https://public.example,https://mdwiki.org,https://*.wikipedia.org');
        $this->assertSame('https://public.example', allowed_cors_origin('https://PUBLIC.EXAMPLE'));
        $this->assertSame('https://en.wikipedia.org', allowed_cors_origin('https://en.wikipedia.org'));
        $this->assertSame('https://zh-min-nan.wikipedia.org', allowed_cors_origin('https://zh-min-nan.wikipedia.org'));
        $this->assertNull(allowed_cors_origin('https://wikipedia.org'));
        $this->assertNull(allowed_cors_origin('https://en.wikipedia.org.evil.test'));
        $this->assertNull(allowed_cors_origin('http://en.wikipedia.org'));
        $this->assertNull(allowed_cors_origin('https://en.wikipedia.org/path'));
        $this->assertNull(allowed_cors_origin('https://en.wikipedia.org,https://evil.test'));
    }

    public function testCorsOriginNormalizationHandlesPatternsAndRejectsUnsafeValues(): void {
        $this->assertSame('https://public.example:8443', normalize_cors_origin('HTTPS://Public.Example:8443'));
        $this->assertSame('https://*.wikipedia.org:8443', normalize_cors_origin_pattern('HTTPS://*.Wikipedia.ORG:8443'));

        foreach ([
            '',
            ' https://public.example',
            'https://user@public.example',
            'https://public.example/path',
            'https://public.example?debug=1',
            'https://public.example#fragment',
            'https://public.example;https://evil.example',
            'https://*.127.0.0.1',
            'https://*.-wikipedia.org',
        ] as $invalid) {
            $this->assertNull(normalize_cors_origin_pattern($invalid), 'Origin should be rejected: ' . $invalid);
        }
    }

    public function testConfiguredOriginsAreDeduplicatedAndWildcardPortsMustMatch(): void {
        putenv('ALLOWED_ORIGINS=https://Public.Example, https://public.example, https://*.wikipedia.org:8443');
        $this->assertSame(
            ['https://public.example', 'https://*.wikipedia.org:8443'],
            configured_allowed_origins()
        );
        $this->assertSame('https://en.wikipedia.org:8443', allowed_cors_origin('https://en.wikipedia.org:8443'));
        $this->assertNull(allowed_cors_origin('https://en.wikipedia.org'));
        $this->assertNull(allowed_cors_origin('https://wikipedia.org:8443'));
        $this->assertNull(allowed_cors_origin(null));
    }

    public function testConfiguredOriginsAreRequiredAndMustBeValid(): void {
        putenv('ALLOWED_ORIGINS');
        try {
            configured_allowed_origins();
            $this->fail('A missing ALLOWED_ORIGINS value was accepted');
        } catch (RuntimeException $exception) {
            $this->assertSame('ALLOWED_ORIGINS is missing', $exception->getMessage());
        }

        putenv('ALLOWED_ORIGINS=https://public.example, https://user@invalid.example');
        $this->expectException(RuntimeException::class);
        configured_allowed_origins();
    }

    public function testOAuthCallbackNeverUsesTheRequestHost(): void {
        putenv('PUBLIC_BASE_URL=https://public.example/tools');
        $_SERVER['HTTP_HOST'] = 'attacker.example';

        $this->assertSame(
            'https://public.example/tools/authenticate.php?return=%2Fprocess_page.php%3Fpage%3DExample',
            oauth_callback_url('/process_page.php?page=Example')
        );
    }

    public function testOAuthCallbackRejectsExternalReturnPath(): void {
        putenv('PUBLIC_BASE_URL=https://public.example');
        $this->expectException(InvalidArgumentException::class);
        oauth_callback_url('//attacker.example/callback');
    }

    public function testPublicUrlHelpersRejectUnsafePaths(): void {
        putenv('PUBLIC_BASE_URL=https://public.example');
        $this->assertSame('/authenticate.php', public_url_path('/authenticate.php'));

        foreach (['relative', '//attacker.example', "/line\nbreak", '/back\\slash'] as $invalid) {
            foreach ([
                static fn (string $path): string => public_url($path),
                static fn (string $path): string => public_url_path($path),
            ] as $url_builder) {
                try {
                    $url_builder($invalid);
                    $this->fail('An unsafe public path was accepted: ' . $invalid);
                } catch (InvalidArgumentException $exception) {
                    $this->assertSame('A public URL path must be local and absolute', $exception->getMessage());
                }
            }
        }
    }

    public function testValidatedRedirectTargetPreservesOnlyAllowedTargets(): void {
        putenv('PUBLIC_BASE_URL=https://public.example/tools');
        foreach (['/', '/process_page.php?page=Example&other=1',
                  'https://public.example/tools/index.php',
                  'https://meta.wikimedia.org/w/index.php?title=Special:OAuth/authorize&oauth_token=abc123'] as $valid) {
            $this->assertSame($valid, validated_redirect_target($valid));
        }
        foreach (['', '//example.invalid/', 'https://example.invalid/',
                  'https://public.example.evil.invalid/tools/', 'https://public.example/tools-evil/',
                  'https://meta.wikimedia.org.evil.invalid/w/index.php?title=Special:OAuth/authorize&oauth_token=abc',
                  'javascript:alert(1)', '/back\\slash', "/line\r\nbreak", "/null\0byte", "/del\x7fbyte"] as $invalid) {
            $this->assertNull(validated_redirect_target($invalid));
        }
    }

    public function testOAuthAuthenticationUrlEncodesReturnAsSingleQueryValue(): void {
        putenv('PUBLIC_BASE_URL=https://public.example/tools');
        foreach (['/page?a=1&b=2#fragment', '/page?x=%2F%2Fexample.invalid', '/path+plus?x=a+b',
                  '/path?return=%26admin%3D1'] as $return_path) {
            $url = oauth_authentication_url($return_path);
            $this->assertSame('https://public.example/tools/authenticate.php?return=' . rawurlencode($return_path), $url);
            $this->assertSame($url, validated_redirect_target($url));
        }
    }

    public function testAuthenticationRedirectKeepsReturnDataOutOfEndpointPath(): void {
        putenv('PUBLIC_BASE_URL=https://public.example/tools/subdir/');
        foreach (['/path/../other?x=1&return=other#fragment', '/%2F%2Fevil.invalid?x=%0d%0a',
                  '/page?x=a+b&x=%2526', '/page?x=%3F%23%26'] as $return_path) {
            $url = oauth_authentication_url($return_path);
            $this->assertSame('https', parse_url($url, PHP_URL_SCHEME));
            $this->assertSame('public.example', parse_url($url, PHP_URL_HOST));
            $this->assertSame('/tools/subdir/authenticate.php', parse_url($url, PHP_URL_PATH));
            $this->assertNull(parse_url($url, PHP_URL_FRAGMENT));
            $this->assertSame('return=' . rawurlencode($return_path), parse_url($url, PHP_URL_QUERY));
            $this->assertSame($url, validated_redirect_target($url));
        }
    }

    public function testCompleteRedirectRetainsQueryButRejectsHeaderInjection(): void {
        putenv('PUBLIC_BASE_URL=https://public.example/tools');
        foreach (['/page?x=1&x=2#fragment', 'https://public.example/tools/page?a=1&b=2',
                  'https://meta.wikimedia.org/w/index.php?title=Special:OAuth/authorize&oauth_token=abc'] as $url) {
            $this->assertSame($url, validated_redirect_target($url));
            $this->assertNull(validated_redirect_target($url . "\r\nLocation: https://evil.invalid"));
        }
        $this->assertNull(validated_redirect_target('https://public.example.evil.invalid/tools/page'));
        $this->assertNull(validated_redirect_target('//evil.invalid/page'));
    }

    public function testOauthCallbackWithoutReturnPathUsesConfiguredEndpoint(): void {
        putenv('PUBLIC_BASE_URL=https://public.example/tools/');
        $this->assertSame('https://public.example/tools/authenticate.php', oauth_callback_url(null));
        $this->assertTrue(is_valid_local_return_path('/process_page.php?page=Example'));
        $this->assertFalse(is_valid_local_return_path(''));
        $this->assertFalse(is_valid_local_return_path(' process_page.php'));
        $this->assertFalse(is_valid_local_return_path('//attacker.example'));
        $this->assertFalse(is_valid_local_return_path("/line\nbreak"));
    }

    public function testSafeRedirectTargetsAllowLocalAndSameOriginAndOAuthUrls(): void {
        putenv('PUBLIC_BASE_URL=https://public.example/tools');
        $this->assertTrue(is_safe_redirect_target('/process_page.php?page=Example'));
        $this->assertTrue(is_safe_redirect_target('https://public.example/tools/'));
        $this->assertTrue(is_safe_redirect_target('https://public.example/tools/index.php'));
        $this->assertTrue(is_valid_oauth_authorize_redirect('https://meta.wikimedia.org/w/index.php?title=Special:OAuth/authorize&oauth_token=abc123'));
        $this->assertTrue(is_safe_redirect_target('https://meta.wikimedia.org/w/index.php?title=Special:OAuth/authorize&oauth_token=abc123'));

        $this->assertFalse(is_safe_redirect_target('https://attacker.example/'));
        $this->assertFalse(is_safe_redirect_target('//attacker.example/callback'));
        $this->assertFalse(is_safe_redirect_target("/line\nbreak"));
        $this->assertFalse(is_safe_redirect_target('/back\\slash'));
        $this->assertFalse(is_safe_redirect_target(''));
        $this->assertFalse(is_safe_redirect_target(' https://public.example/tools/'));
        $this->assertFalse(is_safe_redirect_target('https://public.example/tools/ '));
        $this->assertFalse(is_safe_redirect_target('https://public.example/tools-evil/'));
        $this->assertFalse(is_safe_redirect_target('https://public.example/tools'));
        $this->assertFalse(is_safe_redirect_target('https://public.example/tools@evil/'));
        $this->assertFalse(is_safe_redirect_target('javascript:alert(1)'));
        $this->assertFalse(is_valid_oauth_authorize_redirect('https://meta.wikimedia.org/w/index.php?title=Special:OAuth/authorize&oauth_token='));
        $this->assertFalse(is_valid_oauth_authorize_redirect("https://meta.wikimedia.org/w/index.php?title=Special:OAuth/authorize&oauth_token=abc\n123"));
        $this->assertFalse(is_valid_oauth_authorize_redirect("https://meta.wikimedia.org/w/index.php?title=Special:OAuth/authorize&oauth_token=abc\r123"));
        $this->assertFalse(is_valid_oauth_authorize_redirect('https://meta.wikimedia.org/w/index.php?title=Special:OAuth/authorize&oauth_token=abc\\123'));
        $this->assertFalse(is_valid_oauth_authorize_redirect("https://meta.wikimedia.org/w/index.php?title=Special:OAuth/authorize&oauth_token=abc\x7f123"));
        $this->assertFalse(is_valid_oauth_authorize_redirect('https://meta.wikimedia.org/w/index.php?title=Special:OAuth/authorize&oauth_token=abc123 '));
        $this->assertFalse(is_valid_oauth_authorize_redirect('http://meta.wikimedia.org/w/index.php?title=Special:OAuth/authorize&oauth_token=abc123'));
        $this->assertFalse(is_valid_oauth_authorize_redirect('https://attacker.example/callback'));

        putenv('PUBLIC_BASE_URL');
        $this->assertFalse(is_safe_redirect_target('https://public.example/tools/'));
    }

    public function testInvalidPublicRequestConfigurationsReturnFalse(): void {
        putenv('PUBLIC_BASE_URL=https://public.example');
        putenv('ALLOWED_HOSTS=public.example');
        putenv('ALLOWED_ORIGINS');
        $this->assertFalse(public_request_configuration_is_valid('public.example'));

        putenv('ALLOWED_ORIGINS=https://public.example');
        $this->assertFalse(public_request_configuration_is_valid(null));
        $this->assertFalse(public_request_configuration_is_valid('bad host'));
    }
}
