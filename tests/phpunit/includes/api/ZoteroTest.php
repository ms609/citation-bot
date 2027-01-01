<?php
declare(strict_types=1);

/*
 * Tests for APIzotero.php - some of these work even when zotero fails because they check for the absence of bad data
 */

require_once dirname(__DIR__, 3) . '/testBaseClass.php';
use PHPUnit\Framework\Attributes\DataProvider;

final class ZoteroTest extends testBaseClass {

    public function testZoteroRetryDelayUsesBoundedBackoff(): void {
        $this->assertSame(100000, Zotero::retry_delay_microseconds(-1));
        $this->assertSame(100000, Zotero::retry_delay_microseconds(0));
        $this->assertSame(600000, Zotero::retry_delay_microseconds(5));
        $this->assertSame(1000000, Zotero::retry_delay_microseconds(100));
    }

    public function testCitoidHttpStatusRequiresSuccessfulResponse(): void {
        foreach ([0, 199, 300, 400, 403, 404, 429, 500, 520] as $status) {
            $this->assertFalse(Zotero::citoid_http_success($status));
        }
        foreach ([200, 201, 206, 299] as $status) {
            $this->assertTrue(Zotero::citoid_http_success($status));
        }
    }

    /** The private production lock function is invoked with a test-only path. */
    public function testCitoidThrottlePacesSharedState(): void {
        $dir = sys_get_temp_dir() . '/citation-bot-throttle-test-' . bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($dir, 0700));
        try {
            $method = new ReflectionMethod(Zotero::class, 'throttle_citoid_requests');
            $this->assertTrue($method->invoke(null, $dir));
            $begin = microtime(true);
            $this->assertTrue($method->invoke(null, $dir));
            $this->assertGreaterThanOrEqual(0.85, microtime(true) - $begin);
        } finally {
            @unlink($dir . '/rate.state');
            @unlink($dir . '/rate.lock');
            @rmdir($dir);
        }
    }

    public function testCitoidThrottleFailsClosedOnUnsafeDirectoryAndState(): void {
        $dir = sys_get_temp_dir() . '/citation-bot-throttle-test-' . bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($dir, 0700));
        try {
            $method = new ReflectionMethod(Zotero::class, 'throttle_citoid_requests');
            chmod($dir, 0755);
            $this->assertFalse($method->invoke(null, $dir));
            chmod($dir, 0700);
            file_put_contents($dir . '/rate.lock', 'broken-timestamp');
            $this->assertFalse($method->invoke(null, $dir));
            file_put_contents($dir . '/rate.lock', (string) (microtime(true) + 600.0));
            $this->assertFalse($method->invoke(null, $dir));
        } finally {
            @chmod($dir, 0700);
            @unlink($dir . '/rate.state');
            @unlink($dir . '/rate.lock');
            @rmdir($dir);
        }
    }

    public function testCitoidThrottleRejectsSymlinkedLockFile(): void {
        if (!function_exists('symlink') || PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Symlink support required');
        }
        $dir = sys_get_temp_dir() . '/citation-bot-throttle-test-' . bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($dir, 0700));
        $target = tempnam(sys_get_temp_dir(), 'citoid-throttle-target-');
        if ($target === false) {
            throw new RuntimeException('Unable to create Citoid test fixture');
        }
        try {
            file_put_contents($target, 'unchanged');
            if (!@symlink($target, $dir . '/rate.lock')) {
                $this->markTestSkipped('Filesystem does not allow symlinks');
            }
            $method = new ReflectionMethod(Zotero::class, 'throttle_citoid_requests');
            $this->assertFalse($method->invoke(null, $dir));
            $this->assertSame('unchanged', file_get_contents($target));
        } finally {
            @unlink($dir . '/rate.state');
            @unlink($dir . '/rate.lock');
            @unlink($target);
            @rmdir($dir);
        }
    }

    public function testCitoidThrottleLockAcquisitionHasDeadline(): void {
        $dir = sys_get_temp_dir() . '/citation-bot-throttle-test-' . bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($dir, 0700));
        $holder = fopen($dir . '/rate.lock', 'c+');
        if ($holder === false) {
            throw new RuntimeException('Unable to create test lock file');
        }
        try {
            $this->assertTrue(flock($holder, LOCK_EX | LOCK_NB));
            $method = new ReflectionMethod(Zotero::class, 'throttle_citoid_requests');
            $begin = microtime(true);
            $this->assertFalse($method->invoke(null, $dir, 0.2));
            $this->assertLessThan(2.0, microtime(true) - $begin);
        } finally {
            flock($holder, LOCK_UN);
            fclose($holder);
            @unlink($dir . '/rate.state');
            @unlink($dir . '/rate.lock');
            @rmdir($dir);
        }
    }

    public function testCitoidThrottleRejectsReplacedLockInode(): void {
        $dir = sys_get_temp_dir() . '/citation-bot-throttle-test-' . bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($dir, 0700));
        $path = $dir . '/rate.lock';
        $holder = fopen($path, 'c+');
        if ($holder === false) {
            throw new RuntimeException('Unable to create test lock file');
        }
        try {
            $check = new ReflectionMethod(Zotero::class, 'citoid_lock_file_matches_path');
            $this->assertTrue($check->invoke(null, $holder, $path));
            $this->assertTrue(rename($path, $path . '.old'));
            $this->assertNotFalse(file_put_contents($path, ''));
            $this->assertFalse($check->invoke(null, $holder, $path));
        } finally {
            fclose($holder);
            @unlink($path . '.old');
            @unlink($path);
            @rmdir($dir);
        }
    }

    public function testCitoidThrottleRejectsRelativeDirectory(): void {
        $method = new ReflectionMethod(Zotero::class, 'throttle_citoid_requests');
        $this->assertFalse($method->invoke(null, 'citation-bot-relative-lock-test', 0.0));
    }

    public function testCitoidRejectsUnsafeLocalPathSyntaxBeforeOpeningFiles(): void {
        $validate = new ReflectionMethod(Zotero::class, 'citoid_is_local_directory');
        $throttle = new ReflectionMethod(Zotero::class, 'throttle_citoid_requests');
        foreach (['/', '/tmp/citation bot', '/tmp/.hidden', '/tmp/a..b', '/tmp/state/'] as $valid) {
            $this->assertTrue($validate->invoke(null, $valid));
        }
        foreach (['', 'relative', 'file:///tmp/state', 'https://example.invalid/state',
                  'php://memory', '//server/share', '/tmp/../state', '/tmp/./state',
                  "/tmp/a\0b", "/tmp/a\nb", "/tmp/a\x7fb", '/tmp/a\\b'] as $invalid) {
            $this->assertFalse($validate->invoke(null, $invalid));
            $this->assertFalse($throttle->invoke(null, $invalid, 0.0));
        }
    }

    public function testCitoidInvalidConfiguredPathCannotEnableLocalFallback(): void {
        $names = ['CITOID_RATE_LIMIT_DIR', 'CITOID_ALLOW_LOCAL_FALLBACK', 'CITOID_RATE_LIMIT_NAMESPACE_ID'];
        $original = [];
        foreach ($names as $name) {
            $original[$name] = getenv($name, true);
        }
        try {
            putenv('CITOID_ALLOW_LOCAL_FALLBACK=1');
            putenv('CITOID_RATE_LIMIT_NAMESPACE_ID=' . str_repeat('a', 32));
            $resolve = new ReflectionMethod(Zotero::class, 'citoid_rate_limit_directory');
            $throttle = new ReflectionMethod(Zotero::class, 'throttle_citoid_requests');
            foreach (['', 'relative/path', 'file:///tmp/state', '//server/share',
                      '/tmp/../state', "/tmp/a\nb", '/tmp/a\\b'] as $invalid) {
                putenv('CITOID_RATE_LIMIT_DIR=' . $invalid);
                $this->assertNull($resolve->invoke(null));
                $reason = null;
                $args = [null, 0.0, &$reason];
                $this->assertFalse($throttle->invokeArgs(null, $args));
                $this->assertSame('configuration-invalid', $reason);
            }
        } finally {
            foreach ($original as $name => $value) {
                putenv($value === false ? $name : $name . '=' . $value);
            }
        }
    }

    public function testCitoidThrottleRejectsUnconfiguredKubernetesNamespace(): void {
        $names = ['KUBERNETES_SERVICE_HOST', 'CITOID_RATE_LIMIT_DIR', 'CITOID_ALLOW_LOCAL_FALLBACK'];
        $original = [];
        foreach ($names as $name) {
            $original[$name] = getenv($name, true);
        }
        try {
            putenv('KUBERNETES_SERVICE_HOST=cluster.internal');
            putenv('CITOID_RATE_LIMIT_DIR');
            putenv('CITOID_ALLOW_LOCAL_FALLBACK');
            $method = new ReflectionMethod(Zotero::class, 'throttle_citoid_requests');
            $this->assertFalse($method->invoke(null));
        } finally {
            foreach ($original as $name => $value) {
                putenv($value === false ? $name : $name . '=' . $value);
            }
        }
    }

    public function testCitoidThrottleRequiresExplicitLockConfiguration(): void {
        $names = ['KUBERNETES_SERVICE_HOST', 'CITOID_RATE_LIMIT_DIR',
                  'CITOID_RATE_LIMIT_NAMESPACE_ID', 'CITOID_ALLOW_LOCAL_FALLBACK'];
        $original = [];
        foreach ($names as $name) {
            // Preserve only the process-local value that putenv() can change.
            // Ordinary getenv() can return SAPI-provided values on PHP-FPM.
            $original[$name] = getenv($name, true);
        }
        try {
            foreach ($names as $name) {
                putenv($name);
            }
            $resolve = new ReflectionMethod(Zotero::class, 'citoid_rate_limit_directory');
            $config = new ReflectionMethod(Zotero::class, 'citoid_config_value');
            $throttle = new ReflectionMethod(Zotero::class, 'throttle_citoid_requests');

            // Neither setting present: no unsafe default, even without Kubernetes.
            $this->assertNull($resolve->invoke(null));
            $this->assertFalse($throttle->invoke(null));
            putenv('KUBERNETES_SERVICE_HOST=cluster.internal');
            $this->assertNull($resolve->invoke(null));
            $this->assertFalse($throttle->invoke(null));

            // Only the exact value '1' authorizes a single-instance fallback.
            putenv('CITOID_ALLOW_LOCAL_FALLBACK=1');
            $this->assertSame('1', $config->invoke(null, 'CITOID_ALLOW_LOCAL_FALLBACK'));
            $this->assertSame(
                sys_get_temp_dir() . '/citation-bot-citoid-rate-limit',
                $resolve->invoke(null)
            );
            putenv('CITOID_ALLOW_LOCAL_FALLBACK=');
            $this->assertNull($resolve->invoke(null));
            putenv('CITOID_ALLOW_LOCAL_FALLBACK=01');
            $this->assertNull($resolve->invoke(null));
            putenv('CITOID_ALLOW_LOCAL_FALLBACK=true');
            $this->assertNull($resolve->invoke(null));
            putenv('CITOID_ALLOW_LOCAL_FALLBACK=0');
            $this->assertNull($resolve->invoke(null));

            // An explicitly empty directory is invalid, not a fallback request.
            putenv('CITOID_ALLOW_LOCAL_FALLBACK=1');
            putenv('CITOID_RATE_LIMIT_DIR=');
            $this->assertNull($resolve->invoke(null));
            $this->assertFalse($throttle->invoke(null));
            putenv('CITOID_RATE_LIMIT_DIR=relative/path');
            $this->assertFalse($throttle->invoke(null)); // Never fall back from an invalid path.

            // A configured directory is used in production, even without Kubernetes.
            $dir = sys_get_temp_dir() . '/citation-bot-env-test-' . bin2hex(random_bytes(8));
            $this->assertTrue(mkdir($dir, 0700));
            try {
                $id = bin2hex(random_bytes(16));
                $marker = $dir . '/rate.namespace';
                $this->assertNotFalse(file_put_contents($marker, 'CBNS1|' . $id . "\n"));
                $this->assertTrue(chmod($marker, 0600));
                // Configured shared lock files are provisioned, never created by workers.
                $this->assertSame(0, file_put_contents($dir . '/rate.lock', ''));
                $this->assertTrue(chmod($dir . '/rate.lock', 0600));
                putenv('CITOID_RATE_LIMIT_NAMESPACE_ID=' . $id);
                putenv('CITOID_ALLOW_LOCAL_FALLBACK');
                putenv('KUBERNETES_SERVICE_HOST');
                putenv('CITOID_RATE_LIMIT_DIR=' . $dir);
                $this->assertSame($dir, $resolve->invoke(null));
                $this->assertTrue($throttle->invoke(null));
                putenv('CITOID_ALLOW_LOCAL_FALLBACK=1');
                $this->assertSame($dir, $resolve->invoke(null));
                $this->assertSame('/isolated/test', $resolve->invoke(null, '/isolated/test'));
            } finally {
                @unlink($dir . '/rate.namespace');
                @unlink($dir . '/rate.state');
                @unlink($dir . '/rate.lock');
                @rmdir($dir);
            }
        } finally {
            foreach ($original as $name => $value) {
                putenv($value === false ? $name : $name . '=' . $value);
            }
        }
    }

    public function testCitoidExampleDocumentsOptInWithoutChangingExistingConfiguration(): void {
        $example_path = dirname(__DIR__, 4) . '/env.php.example';
        $source = file_get_contents($example_path);
        $this->assertIsString($source, 'Could not read the environment example fixture');
        $this->assertStringContainsString(
            "// @putenv('CITOID_RATE_LIMIT_DIR=/absolute/shared/flock-capable/path');", $source
        );
        $this->assertStringContainsString(
            "// @putenv('CITOID_ALLOW_LOCAL_FALLBACK=1');", $source
        );
        $this->assertStringContainsString(
            "// @putenv('CITOID_RATE_LIMIT_NAMESPACE_ID=0123456789abcdef0123456789abcdef');", $source
        );
        $names = ['PHP_OAUTH_CONSUMER_TOKEN', 'CITOID_ALLOW_LOCAL_FALLBACK',
                  'CITOID_RATE_LIMIT_DIR', 'CITOID_RATE_LIMIT_NAMESPACE_ID'];
        $original = [];
        foreach ($names as $name) {
            $original[$name] = getenv($name, true);
        }
        try {
            putenv('PHP_OAUTH_CONSUMER_TOKEN=citoid-test');
            putenv('CITOID_ALLOW_LOCAL_FALLBACK');
            putenv('CITOID_RATE_LIMIT_DIR');
            putenv('CITOID_RATE_LIMIT_NAMESPACE_ID');
            include $example_path;
            $this->assertFalse(getenv('CITOID_ALLOW_LOCAL_FALLBACK', true));
            $this->assertFalse(getenv('CITOID_RATE_LIMIT_DIR', true));
            $this->assertFalse(getenv('CITOID_RATE_LIMIT_NAMESPACE_ID', true));

            putenv('CITOID_ALLOW_LOCAL_FALLBACK=1');
            putenv('CITOID_RATE_LIMIT_DIR=/configured/shared/path');
            putenv('CITOID_RATE_LIMIT_NAMESPACE_ID=0123456789abcdef0123456789abcdef');
            include $example_path;
            $this->assertSame('1', getenv('CITOID_ALLOW_LOCAL_FALLBACK', true));
            $this->assertSame('/configured/shared/path', getenv('CITOID_RATE_LIMIT_DIR', true));
            $this->assertSame(
                '0123456789abcdef0123456789abcdef', getenv('CITOID_RATE_LIMIT_NAMESPACE_ID', true)
            );
        } finally {
            foreach ($original as $name => $value) {
                putenv($value === false ? $name : $name . '=' . $value);
            }
        }
    }

    public function testCitoidThrottleWaitsAfterEmptyLockFile(): void {
        $dir = sys_get_temp_dir() . '/citation-bot-throttle-test-' . bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($dir, 0700));
        try {
            $this->assertNotFalse(file_put_contents($dir . '/rate.lock', ''));
            $method = new ReflectionMethod(Zotero::class, 'throttle_citoid_requests');
            $begin = microtime(true);
            $this->assertTrue($method->invoke(null, $dir));
            $this->assertGreaterThanOrEqual(0.85, microtime(true) - $begin);
        } finally {
            @unlink($dir . '/rate.state');
            @unlink($dir . '/rate.lock');
            @rmdir($dir);
        }
    }

    public function testCitoidThrottleRejectsNonPositiveAndOversizedState(): void {
        $dir = sys_get_temp_dir() . '/citation-bot-throttle-test-' . bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($dir, 0700));
        try {
            $method = new ReflectionMethod(Zotero::class, 'throttle_citoid_requests');
            foreach (['-1', '0', str_repeat('9', 65)] as $invalid) {
                $this->assertNotFalse(file_put_contents($dir . '/rate.lock', $invalid));
                $this->assertFalse($method->invoke(null, $dir, 0.0));
            }
        } finally {
            @unlink($dir . '/rate.state');
            @unlink($dir . '/rate.lock');
            @rmdir($dir);
        }
    }

    public function testCitoidThrottlePublishesAtomicStateAndPreservesMutex(): void {
        $dir = sys_get_temp_dir() . '/citoid-atomic-' . bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($dir, 0700));
        $lock = $dir . '/rate.lock';
        $state = $dir . '/rate.state';
        try {
            // Upgrade from the previous timestamp-in-lock format without
            // ever replacing or truncating the stable flock inode.
            $legacy = (string) (microtime(true) - 5.0);
            $this->assertNotFalse(file_put_contents($lock, $legacy));
            $inode = fileinode($lock);
            $throttle = new ReflectionMethod(Zotero::class, 'throttle_citoid_requests');
            $this->assertTrue($throttle->invoke(null, $dir));
            clearstatcache(true, $lock);
            $this->assertSame($inode, fileinode($lock));
            $this->assertSame($legacy, file_get_contents($lock));
            $first = file_get_contents($state);
            $this->assertIsString($first, 'Could not read committed Citoid state fixture');
            $this->assertMatchesRegularExpression('/^CB1\|[0-9]{10,12}\.[0-9]{6}\|[0-9a-f]{16}\n$/', $first);
            $this->assertTrue($throttle->invoke(null, $dir));
            $this->assertNotSame($first, file_get_contents($state));
        } finally {
            @unlink($state);
            @unlink($lock);
            @rmdir($dir);
        }
    }

    public function testCitoidThrottleRejectsDamagedPublishedStateAndIgnoresPendingWrites(): void {
        $dir = sys_get_temp_dir() . '/citoid-atomic-' . bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($dir, 0700));
        try {
            $throttle = new ReflectionMethod(Zotero::class, 'throttle_citoid_requests');
            $this->assertTrue($throttle->invoke(null, $dir));
            $state = $dir . '/rate.state';
            $committed = file_get_contents($state);
            // Simulate a SIGTERM/SIGKILL/SIGHUP/SIGSEGV during a temporary
            // write: an orphan is harmless and the committed state survives.
            $orphan = $dir . '/rate.pending.interrupted-test';
            $this->assertNotFalse(file_put_contents($orphan, 'CB1|partial'));
            $this->assertTrue($throttle->invoke(null, $dir));
            $this->assertNotSame($committed, file_get_contents($state));
            $this->assertSame('CB1|partial', file_get_contents($orphan));
            $this->assertNotFalse(file_put_contents($state, 'CB1|bad'));
            $this->assertFalse($throttle->invoke(null, $dir, 0.0));
        } finally {
            @unlink($dir . '/rate.pending.interrupted-test');
            @unlink($dir . '/rate.state');
            @unlink($dir . '/rate.lock');
            @rmdir($dir);
        }
    }

    public function testCitoidThrottleRecoversAfterTerminatingSignals(): void {
        if (PHP_OS_FAMILY === 'Windows' || !function_exists('proc_open') ||
            !function_exists('proc_terminate') || !function_exists('proc_get_status') ||
            !function_exists('posix_kill')) {
            $this->markTestSkipped('POSIX subprocess signals are required');
        }
        foreach (['exit' => 0, 'term' => 15, 'kill' => 9, 'hup' => 1, 'segv' => 11] as $name => $signal) {
            $dir = sys_get_temp_dir() . '/citoid-signal-' . bin2hex(random_bytes(8));
            $this->assertTrue(mkdir($dir, 0700));
            $process = null;
            try {
                $throttle = new ReflectionMethod(Zotero::class, 'throttle_citoid_requests');
                $this->assertTrue($throttle->invoke(null, $dir));
                $committed = file_get_contents($dir . '/rate.state');
                // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- Fixed test fixture subprocess.
                $process = proc_open(
                    [PHP_BINARY, dirname(__DIR__, 3) . '/fixtures/citoidCrashWorker.php', $dir, $name],
                    [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'],
                     2 => ['file', '/dev/null', 'w']], $pipes
                );
                $this->assertTrue(is_resource($process));
                $deadline = microtime(true) + 5.0;
                while (!is_file($dir . '/ready') && microtime(true) < $deadline) {
                    usleep(20000);
                }
                $this->assertFileExists($dir . '/ready');
                // Check the mutex before signalling; both paths must recover.
                $this->assertFalse($throttle->invoke(null, $dir, 0.0));
                $this->assertNotFalse(file_put_contents($dir . '/proceed', 'go'));
                $deadline = microtime(true) + 5.0;
                do {
                    $status = proc_get_status($process);
                    if (!$status['running']) {
                        break;
                    }
                    usleep(20000);
                } while (microtime(true) < $deadline);
                $this->assertFalse($status['running'], $name . ' worker failed to exit');
                if ($signal !== 0) {
                    $this->assertTrue($status['signaled'], $name . ' worker did not die from a signal');
                    $this->assertSame($signal, $status['termsig']);
                }
                $this->assertSame($committed, file_get_contents($dir . '/rate.state'));
                $this->assertTrue($throttle->invoke(null, $dir));
            } finally {
                if (is_resource($process)) {
                    if (proc_get_status($process)['running']) {
                        @proc_terminate($process, 9);
                    }
                    proc_close($process);
                }
                @unlink($dir . '/ready');
                @unlink($dir . '/proceed');
                @unlink($dir . '/rate.pending.crash-fixture');
                @unlink($dir . '/rate.state');
                @unlink($dir . '/rate.lock');
                @rmdir($dir);
            }
        }
    }

    public function testCitoidThrottleSerializesSeparateProcesses(): void {
        if (PHP_OS_FAMILY === 'Windows' || !function_exists('proc_open') ||
            !function_exists('proc_get_status') || !function_exists('proc_terminate')) {
            $this->markTestSkipped('POSIX PHP subprocesses required for cross-process throttle test');
        }
        $dir = sys_get_temp_dir() . '/citation-bot-throttle-test-' . bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($dir, 0700));
        $output = $dir . '/timestamps';
        $processes = [];
        $logs = [];
        try {
            // Forking an active PHPUnit/ParaTest worker inherits its PHP state,
            // signal handlers and open connections. Start fresh interpreters.
            for ($i = 0; $i < 2; ++$i) {
                $log = $dir . '/worker-' . $i . '.stderr';
                $logs[] = $log;
                // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- Fixed-argument test subprocess.
                $process = @proc_open(
                    [PHP_BINARY, dirname(__DIR__, 3) . '/fixtures/citoidThrottleWorker.php', $dir, $output],
                    [
                        0 => ['file', '/dev/null', 'r'],
                        1 => ['file', '/dev/null', 'w'],
                        2 => ['file', $log, 'w'],
                    ],
                    $pipes
                );
                $this->assertTrue(is_resource($process), 'Unable to start Citoid throttle worker');
                $processes[] = $process;
            }

            $remaining = array_keys($processes);
            $exit_codes = [];
            $deadline = microtime(true) + 15.0;
            while ($remaining && microtime(true) < $deadline) {
                foreach ($remaining as $key => $index) {
                    $status = proc_get_status($processes[$index]);
                    if (!$status['running']) {
                        $exit_codes[$index] = $status['exitcode'];
                        unset($remaining[$key]);
                    }
                }
                if ($remaining) {
                    usleep(50000);
                }
            }
            $this->assertSame([], array_values($remaining), 'Citoid throttle subprocess timed out');
            $this->assertSame([0, 0], array_values($exit_codes), 'Citoid throttle subprocess failed');

            $lines = file($output, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines === false) {
                throw new RuntimeException('Citoid throttle workers did not record timestamps');
            }
            $timestamps = array_map('floatval', $lines);
            sort($timestamps);
            $this->assertCount(2, $timestamps, 'Both Citoid workers must complete successfully');
            $this->assertGreaterThanOrEqual(0.85, $timestamps[1] - $timestamps[0]);
        } finally {
            // Even a stalled worker must not keep the test runner alive.
            foreach ($processes as $process) {
                if (proc_get_status($process)['running']) {
                    @proc_terminate($process, 9);
                }
                proc_close($process);
            }
            foreach ($logs as $log) {
                @unlink($log);
            }
            @unlink($output);
            @unlink($dir . '/rate.state');
            @unlink($dir . '/rate.lock');
            @rmdir($dir);
        }
    }

    public function testZoteroUrlEncodingPreservesAuthority(): void {
        $this->assertSame(
            'https%3A%2F%2Fexample-domain.test%2Fpath%2Dsegment%3Fquery%2Dkey%3Dquery%2Dvalue',
            Zotero::encode_url_for_zotero('https://example-domain.test/path-segment?query-key=query-value')
        );
    }

    public function testZoteroExpansion_biorxivChecksTitleSunbeamAnExtensiblePipelineFor(): void {
        $text = '{{Cite journal| biorxiv=326363 }}';
        $expanded = $this->process_citation($text);
        $this->assertSame('Sunbeam: An extensible pipeline for analyzing metagenomic sequencing experiments', $expanded->get2('title'));
    }

    #[DataProvider('alternatePreprintUrlCases')]
    public function testAlternatePreprintLookupChecksPublishedAndPreprintLinks(string $linkedDoi, bool $lookup): void {
        if (!SLOW_MODE || !function_exists('uopz_set_return')) {
            $this->markTestSkipped('Slow mode and uopz are required for the preprint lookup');
        }
        $published = '10.1000/published';
        $preprint = '10.1101/2024.03.20.585939';
        $response = json_encode(['DOI' => $preprint, 'type' => 'posted-content', 'title' => 'An Example Preprint'],
            JSON_THROW_ON_ERROR);
        $requests = 0;
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return(Zotero::class, 'zotero_request', '');
        try {
            $this->with_function_stubs([
                'doi_active' => true, 'doi_works' => true,
                'bot_curl_exec' => static function (CurlHandle $handle) use (&$requests, $preprint, $response): string {
                    if ((string) curl_getinfo($handle, CURLINFO_EFFECTIVE_URL) === 'https://doi.org/' . $preprint) {
                        ++$requests;
                        return $response;
                    }
                    return '';
                },
            ], function () use ($published, $preprint, $linkedDoi, $lookup, &$requests): void {
                $url = 'https://doi.org/' . $linkedDoi;
                $template = $this->make_citation('{{cite journal|doi=' . $published . '|biorxiv=' . $preprint . '|url=' . $url . '}}');
                $templates = [$template];
                Zotero::query_url_api_class($templates);
                $this->assertSame($lookup ? 1 : 0, $requests);
                $this->assertSame($lookup ? 'An Example Preprint' : '', $template->get('title'));
                $this->assertSame($published, $template->get('doi'));
                $this->assertSame($url, $template->get('url'));
            });
        } finally {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return(Zotero::class, 'zotero_request');
        }
    }

    /** @return array<string, array{string, bool}> */
    public static function alternatePreprintUrlCases(): array {
        return [
            'published DOI URL' => ['10.1000/published', true],
            'preprint DOI URL' => ['10.1101/2024.03.20.585939', true],
            'unrelated DOI URL' => ['10.1000/unrelated', false],
        ];
    }

    public function testZoteroDoesNotPromotePreprintIdsWithImpossibleDates(): void {
        if (!SLOW_MODE || !function_exists('uopz_set_return')) {
            $this->markTestSkipped('Slow mode and uopz are required for the preprint lookup');
        }
        $bio = $this->make_citation('{{cite journal |title=X |biorxiv=2021.02.29.123456}}');
        $med = $this->make_citation('{{cite journal |title=Y |medrxiv=10.64898/2025.04.31.12345678v2}}');
        $valid = $this->make_citation('{{cite journal |title=Z |medrxiv=10.1101/2024.02.29.12345678}}');
        $templates = [$bio, $med, $valid];
        $stubs = ['doi_active' => true, 'doi_works' => false, 'expand_by_doi' => null];
        foreach ($stubs as $function => $value) {
            /** @psalm-suppress UnusedFunctionCall */
            uopz_set_return($function, $value);
        }
        try {
            Zotero::query_url_api_class($templates);
            $this->assertNull($bio->get2('doi'));
            $this->assertNull($med->get2('doi'));
            $this->assertSame('2021.02.29.123456', $bio->get2('biorxiv'));
            $this->assertSame('10.64898/2025.04.31.12345678v2', $med->get2('medrxiv'));
            $this->assertSame('10.1101/2024.02.29.12345678', $valid->get2('doi'));
        } finally {
            foreach (array_keys($stubs) as $function) {
                /** @psalm-suppress UnusedFunctionCall */
                uopz_unset_return($function);
            }
        }
    }

    public function testZoteroExpansion_biorxivChecksTitleSunbeamAnExtensiblePipelineForDoi100001RubbishBotFailureTes(): void {
        $text = '{{Cite journal| biorxiv=326363 |doi=10.0001/Rubbish_bot_failure_test}}';
        $expanded = $this->process_citation($text);
        $this->assertSame('Sunbeam: An extensible pipeline for analyzing metagenomic sequencing experiments', $expanded->get2('title'));
    }

    public function testZoteroExpansion_medrxivKeepsTitleCiteJournal(): void {
        $text = '{{Cite journal| medrxiv=2020.04.05.20054502 }}';
        $expanded = $this->process_citation($text);
        $this->assertNotNull($expanded->get2('title'));
    }

    public function testZoteroExpansion_medrxivKeepsTitleDoi100001RubbishBotFailureTes(): void {
        $text = '{{Cite journal| medrxiv=2020.04.05.20054502 |doi=10.0001/Rubbish_bot_failure_test}}';
        $expanded = $this->process_citation($text);
        $this->assertNotNull($expanded->get2('title'));
    }

    public function testDropUrlCode(): void {       // url is same as one doi points to
        $text = '{{cite journal |pmc=XYZ|url=https://pubs.rsc.org/en/Content/ArticleLanding/1999/CP/a808518h|doi=10.1039/A808518H|title=A study of FeCO+ with correlated wavefunctions|journal=Physical Chemistry Chemical Physics|volume=1|issue=6|pages=967–975|year=1999|last1=Glaesemann|first1=Kurt R.|last2=Gordon|first2=Mark S.|last3=Nakano|first3=Haruyuki|bibcode=1999PCCP....1..967G}}';
        $expanded = $this->process_citation($text);
        $this->assertNotNull($expanded->get2('url'));
    }

    public function testDropUrlCodeKeepsUrlLastDeVivoFirstTitleNewConstraintsOnThePyrocla(): void { // URL redirects to URL with the same DOI
        $text = '{{cite journal | last = De Vivo | first = B. | title = New constraints on the pyroclastic eruptive history of the Campanian volcanic Plain (Italy) | url = http://www.springerlink.com/content/8r046aa9t4lmjwxj/ | doi = 10.1007/s007100170010 }}';
        $expanded = $this->process_citation($text);
        $this->assertNotNull($expanded->get2('url'));
    }

    public function testDropUrlCodeKeepsUrlPmcXYZYear1953TitleMolecularStructureOfNuclei(): void { // url is same as one doi points to, except for http vs. https
        $text = '{{cite journal |pmc=XYZ| last1 = Watson | first1 = James D. | last2 = Crick | first2 = Francis H. C. | year = 1953 | title = Molecular Structure of Nucleic Acids: A Structure for Deoxyribose Nucleic Acid | url = http://www.nature.com/articles/171737a0 | doi=10.1038/171737a0 }}';
        $expanded = $this->process_citation($text);
        $this->assertNotNull($expanded->get2('url'));
    }

    public function testMR(): void {
        $text = "{{cite journal | mr = 22222 }}";
        $expanded = $this->process_citation($text);
        $this->assertNull($expanded->get2('doi'));
    }

    public function testAccessDateAndDate(): void {
        $text = "{{cite journal | archive-date=2020 |accessdate=2020|title=X|journal=X|date=2020|issue=X|volume=X|chapter=X|pages=X|last1=X|first1=X|last2=X|first2=X }}";
        $template = $this->make_citation($text);        // Does not do anything other than touch code
        Zotero::expand_by_zotero($template);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testDropSomeProxies(): void {
        $text = "{{cite journal|doi=X|journal=X|title=X|last1=X|first1=X|volume=X|issue=X|year=X|url=proxy.libraries}}";
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNotNull($template->get2('url'));
    }

    public function testDropSomeProxiesA(): void {
        $text = "{{cite journal|doi=X|journal=X|title=X|last1=X|first1=X|volume=X|issue=X|year=X|url=http://www.sciencedirect.com/science/article/B1234-13241234-343242/}}";
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNotNull($template->get2('url'));
    }

    public function testDropSomeProxiesB(): void {
        $text = "{{cite journal|doi=X|journal=X|title=X|last1=X|first1=X|volume=X|issue=X|year=X|url=http://www.sciencedirect.com/science/article/pii/2222}}";
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNotNull($template->get2('url'));
    }

    public function testDropSomeProxiesC(): void {
        $text = "{{cite journal|doi=X|journal=X|title=X|last1=X|first1=X|volume=X|issue=X|year=X|url=http://www.springerlink.com/content/s}}";
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNotNull($template->get2('url'));
    }

    public function testDropSomeProxiesD(): void {
        $text = "{{cite journal|doi=X|journal=X|title=X|last1=X|first1=X|volume=X|issue=X|year=X|url=http://insights.ovid.com/pubmed|pmid=2222}}";
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNull($template->get2('url'));
    }

    public function testDropSomeProxiesE(): void {
        $text = "{{cite journal|doi=X|journal=X|title=X|last1=X|first1=X|volume=X|issue=X|year=X|url=http://cnn.com/|doi-access=free|url-status=dead|doi=10.0001/Rubbish_bot_failure_test}}";
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNull($template->get2('url'));
    }

    public function testDropSomeEquivURLSKeepsUrlPmcXYZDoiJournal(): void {
        $text = "{{cite journal|pmc=XYZ|doi=X|journal=X|title=X|last1=X|first1=X|volume=X|issue=X|year=X|url=http://iopscience.iop.org/324234}}";
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNotNull($template->get2('url'));
    }

    public function testDropSomeProxiesKeepsUrlDoiJournalTitle(): void {
        $text = "{{cite journal|doi=X|journal=X|title=X|last1=X|first1=X|volume=X|issue=X|year=X|url=http://journals.lww.com/3243243}}";
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNotNull($template->get2('url'));
    }

    public function testDropSomeProxiesKeepsUrlDoiJournalTitleFirstVariant(): void {
        $text = "{{cite journal|doi=X|journal=X|title=X|last1=X|first1=X|volume=X|issue=X|year=X|url=http://wkhealth.com/3243243}}";
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNotNull($template->get2('url'));
    }

    public function testDropSomeURLEquivsKeepsUrlPmcXYZDoiJournal(): void {
        $text = "{{cite journal|pmc=XYZ|doi=X|journal=X|title=X|last1=X|first1=X|volume=X|issue=X|year=X|url=http://bmj.com/cgi/pmidlookup/sss|pmid=333}}";
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNotNull($template->get2('url'));
    }

    public function testDropSomeURLEquivsRemovesUrlPmcXYZDoiJournal(): void {
        $text = "{{cite journal|pmc=XYZ|doi=X|journal=X|title=X|last1=X|first1=X|volume=X|issue=X|year=X|url=http://bmj.com/cgi/pmidlookup/sss|pmid=333|pmc=123|doi-access=free}}";
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNull($template->get2('url'));
    }

    public function testDropSomeURLEquivsChecksUrlDxDoiOrgXDOIPmcXYZDoiXDOI(): void {
        $text = "{{cite journal|pmc=XYZ|doi=XDOI|journal=X|title=X|last1=X|first1=X|volume=X|issue=X|year=X|url=http://xyz.serialssolutions.com/cgi/sss|pmid=333}}";
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertSame('https://dx.doi.org/XDOI', $template->get2('url'));
    }

    public function testDropSomeURLEquivsRemovesUrlPmcXYZJournalTitle(): void {
        $text = "{{cite journal|pmc=XYZ|journal=X|title=X|last1=X|first1=X|volume=X|issue=X|year=X|url=http://xyz.serialssolutions.com/cgi/sss|pmid=333}}";
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNull($template->get2('url'));
    }

    public function testDropSomeURLEquivsRemovesUrlUrlPubsAcsOrgDoi101021Doi101021AcsAnalchem804Pmid30741529(): void {
        $text = "{{cite journal|url=https://pubs.acs.org/doi/10.1021/acs.analchem.8b04567|doi=10.1021/acs.analchem.8b04567|doi-access=free|pmid=30741529|pmc=6526953|title=ISiCLE: A Quantum Chemistry Pipeline for Establishing in Silico Collision Cross Section Libraries|journal=Analytical Chemistry|volume=91|issue=7|pages=4346–4356|year=2019|last1=Colby|first1=Sean M.|last2=Thomas|first2=Dennis G.|last3=Nuñez|first3=Jamie R.|last4=Baxter|first4=Douglas J.|last5=Glaesemann|first5=Kurt R.|last6=Brown|first6=Joseph M.|last7=Pirrung|first7=Meg A.|last8=Govind|first8=Niranjan|last9=Teeguarden|first9=Justin G.|last10=Metz|first10=Thomas O.|last11=Renslow|first11=Ryan S.}}";
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNull($template->get2('url'));
    }

    public function testZoteroResponseChecksIdEmptyWeb(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_response = ' ';
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testZoteroResponseChecksIdEmptyWebCiteWebId(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_response = 'Remote page not found';
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testZoteroResponseChecksIdEmptyWebSorryBut502BadGatewayWas(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_response = 'Sorry, but 502 Bad Gateway was found';
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testZoteroResponseChecksIdEmptyWebThisWillNotBeFoundToBe(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_response = 'this will not be found to be valid JSON dude';
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testZoteroResponseRejectsUrlsInTitleFields(): void {
        $input = '{{cite web|title=Existing title}}';
        foreach (['title', 'publicationTitle', 'bookTitle'] as $field) {
            $template = $this->make_citation($input);
            $item = ['title' => 'Fixture title', 'itemType' => 'journalArticle', 'volume' => '10'];
            $item[$field] = 'https://example.test/wrong-title';
            Zotero::process_zotero_response(
                json_encode([$item], JSON_THROW_ON_ERROR),
                $template,
                'https://example.test/article',
                0,
            );
            $this->assertSame($input, $template->parsed_text(), $field);
        }
    }

    public function testZoteroResponseRejectsMalformedScalarField(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $zotero_data = [
            (object) [
                'title' => ['unexpected', 'array'],
                'itemType' => 'webpage',
            ],
        ];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);

        Zotero::process_zotero_response($zotero_response, $template, '', 0);

        $this->assertSame($text, $template->parsed_text());
    }

    #[DataProvider('zoteroScalarArrayItemProvider')]
    public function testZoteroResponseRejectsScalarArrayItem(mixed $item): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $zotero_response = json_encode([$item], JSON_THROW_ON_ERROR);

        Zotero::process_zotero_response(
            $zotero_response,
            $template,
            'https://example.test/article',
            0
        );

        $this->assertSame($text, $template->parsed_text());
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function zoteroScalarArrayItemProvider(): array {
        return [
            'integer' => [42],
            'float' => [12.5],
            'string' => ['unexpected scalar'],
            'boolean true' => [true],
            'boolean false' => [false],
        ];
    }

    public function testZoteroResponseRejectsMalformedCreatorEntry(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $zotero_data = [
            (object) [
                'title' => 'Valid title',
                'itemType' => 'journalArticle',
                'creators' => ['unexpected scalar creator'],
            ],
        ];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);

        Zotero::process_zotero_response($zotero_response, $template, '', 0);

        $this->assertSame($text, $template->parsed_text());
    }

    public function testZoteroResponseChecksIdEmptyWebFirstVariant(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = '';
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testZoteroResponseChecksIdEmptyWebSomeStuffThatShouldBeEncoded(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = 'Some stuff that should be encoded nicely';
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testZoteroResponseChecksIdEmptyWebTitle(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = (object) ['title' => 'not found'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testZoteroResponseChecksIdEmptyWebNOTFOUND(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'NOT FOUND'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testZoteroResponseChecksIdEmptyWebOupAcceptedManuscript(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'oup accepted manuscript', 'itemType' => 'webpage'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testZoteroResponseChecksIdEmptyWebBookTitle(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['bookTitle' => 'oup accepted manuscript', 'itemType' => 'webpage', 'title' => 'this is good stuff'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testZoteroResponseChecksIdEmptyWebPublicationTitle(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['publicationTitle' => 'oup accepted manuscript', 'itemType' => 'webpage', 'title' => 'this is good stuff'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testZoteroResponseChecksChapterCiteBookIdEmpty(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['bookTitle' => '(pdf) This is a Title (pdf)', 'publisher' => 'JoeJoe', 'title' => 'Billy', 'itemType' => 'bookSection'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('cite book', $template->wikiname());
        $this->assertSame('Billy', $template->get2('chapter'));
        $this->assertSame('JoeJoe', $template->get2('publisher'));
        $this->assertSame('This is a Title', $template->get2('title'));
    }

    public function testZoteroResponseChecksTitleCiteWebIdEmpty(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'journalArticle'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('cite web', $template->wikiname()); // Does not change because no work parameter is set
        $this->assertSame('Billy', $template->get2('title'));
    }

    public function testZoteroResponseChecksTitleCiteMagazineIdEmpty(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'magazineArticle'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('cite magazine', $template->wikiname());
        $this->assertSame('Billy', $template->get2('title'));
    }

    public function testZoteroResponseChecksTitleCiteWebIdEmptyCiteWebId(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'blogPost'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('cite web', $template->wikiname());
        $this->assertSame('Billy', $template->get2('title'));
    }

    public function testZoteroResponseChecksTitleCiteWebIdEmptyTitle(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'film'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('cite web', $template->wikiname());
        $this->assertSame('Billy', $template->get2('title'));
    }

    public function testZoteroResponseChecksTitleCiteThesisIdEmpty(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'thesis', 'university' => 'IowaIowa', 'thesisType' => 'M.S.'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('cite thesis', $template->wikiname());
        $this->assertSame('Billy', $template->get2('title'));
        $this->assertSame('IowaIowa', $template->get2('publisher'));
        $this->assertSame('MS', $template->get2('type'));
    }

    public function testZoteroResponseChecksTitleCiteNewsIdEmptyPublisherAssociatedPress(): void {
        $text = '{{cite news|id=|publisher=Associated Press|author=Associated Press}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'http://cnn.com/story';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'webpage'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('cite news', $template->wikiname());
        $this->assertSame('Billy', $template->get2('title'));
        $this->assertSame('Associated Press', $template->get2('agency'));
        $this->assertNull($template->get2('author'));
        $this->assertNull($template->get2('publisher'));
    }

    public function testZoteroResponseChecksTitleCiteNewsIdEmptyPublisherReuters(): void {
        $text = '{{cite news|id=|publisher=Reuters|author=Reuters}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'http://cnn.com/story';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'webpage'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('cite news', $template->wikiname());
        $this->assertSame('Billy', $template->get2('title'));
        $this->assertSame('Reuters', $template->get2('agency'));
        $this->assertNull($template->get2('author'));
        $this->assertNull($template->get2('publisher'));
    }

    public function testZoteroResponseChecksPmid25408617IdEmpty(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'webpage', 'extra' => 'PMID: 25408617 PMCID: PMC4233402'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('25408617', $template->get2('pmid'));
        $this->assertSame('4233402', $template->get2('pmc'));
    }

    public function testZoteroResponseChecksPmid25408617IdEmptyCiteWebId(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'webpage', 'extra' => 'PMID: 25408617, 25408617'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('25408617', $template->get2('pmid'));
    }

    public function testZoteroResponseChecksTitleBillyIdEmpty(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'webpage', 'extra' => 'IMDb ID: nm321432123'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('Billy', $template->get2('title'));
    }

    public function testZoteroResponseRemovesDateIdEmpty(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = NO_DATE_WEBSITES[1];
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'webpage', 'date' => '2010'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertNull($template->get2('date'));
        $this->assertNull($template->get2('year'));
    }

    public function testZoteroResponseNgaGovernorDateBlocked(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'https://www.nga.org/governor/william-calhoun-mcdonald/';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'William Calhoun McDonald', 'itemType' => 'blogPost', 'date' => '2011-01-01'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertNull($template->get2('date'));
        $this->assertNull($template->get2('year'));
    }

    public function testZoteroResponseNgaPressReleaseDateKept(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'https://www.nga.org/news/press-releases/state-local-governments-to-the-president-congress-re-open-the-federal-government-now/';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'STATE & LOCAL GOVERNMENTS TO THE PRESIDENT & CONGRESS', 'itemType' => 'blogPost', 'date' => '2019-01-24'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertNotNull($template->get2('date'));
    }

    public function testZoteroResponseChecksTitleCiteBookIdEmpty(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'bookSection'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('cite book', $template->wikiname());
        $this->assertSame('Billy', $template->get2('title'));
    }

    public function testZoteroResponseChecksTitleBillyIdEmptyCiteWebId(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $author = [];
        $author[0] = [0 => 'This is not a human author by any stretch of the imagination correspondent corporation', 1 => 'correspondent'];
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'webpage', 'author' => $author];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('Billy', $template->get2('title'));
        $this->assertTrue($template->blank(['author', 'author1', 'last1', 'first1', 'first', 'last']));
    }

    public function testZoteroResponseChecksDoi101021AcsAnalchem804IdEmpty(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'webpage', 'DOI' => 'http://dx.doi.org/10.1021/acs.analchem.8b04567' ];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('10.1021/acs.analchem.8b04567', $template->get2('doi'));
    }

    public function testZoteroResponseChecksTitleBillyIdEmptyCreatorType(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $creators = [];
        $creators[0] = (object) ['creatorType' => 'editor', 'firstName' => "Joe", "lastName" => ""];
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'report', 'creators' => $creators];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('Billy', $template->get2('title'));
        $this->assertSame('Joe', $template->get2('editor1'));
    }

    public function testZoteroResponseChecksTitleBillyIdEmptyTranslator(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $creators = [];
        $creators[0] = (object) ['creatorType' => 'translator', 'firstName' => "Joe", "lastName" => ""];
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'report', 'creators' => $creators];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('Billy', $template->get2('title'));
        $this->assertSame('Joe', $template->get2('translator1'));
    }

    public function testZoteroResponseRemovesTitleIdEmpty(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => "������Junk�����������", 'itemType' => 'webpage'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertNull($template->get2('title'));
    }

    public function testZoteroResponseChecksTitleBillyIdEmptyTitle(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'webpage', 'extra' => 'type: dataset'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('Billy', $template->get2('title'));
    }

    public function testZoteroResponseChecksTitleBillyIdEmptyAuthor(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $creators = [];
        $creators[0] = (object) ['creatorType' => 'author', 'firstName' => "Joe", "lastName" => ""];
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'report', 'creators' => $creators];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('Billy', $template->get2('title'));
        $this->assertSame('Joe', $template->get2('author1'));
    }

    public function testSiteNameAsSoleCreatorNotAddedAsAuthor(): void {
        // funntaste.com has no per-article author; Citoid reports the site name
        // "Fun N' Taste" as both the publication and the sole creator. That is not
        // a person, so it must not be added as last1/first1.
        $text = '{{cite web}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'https://funntaste.com/dry-chilli-pan-mee-restoran-kin-kin/';
        $creators = [];
        $creators[0] = (object) ['creatorType' => 'author', 'firstName' => "Fun N'", 'lastName' => 'Taste'];
        $zotero_data = [];
        $zotero_data[0] = (object) [
            'title' => 'Food Review: Chilli Pan Mee @ Restoran Kin Kin, Chow Kit, Kuala Lumpur',
            'itemType' => 'newspaperArticle',
            'publicationTitle' => "Fun N' Taste",
            'creators' => $creators,
        ];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertNull($template->get2('last1'));
        $this->assertNull($template->get2('first1'));
        $this->assertSame("Fun N' Taste", $template->get2('work'));
    }

    public function testHostnameAsSoleCreatorNotAddedAsAuthor(): void {
        // Some sites report their bare domain as the sole creator; that is not a
        // person, so it must not be added as last1/first1.
        $text = '{{cite web}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'https://www.example.com/some/article';
        $creators = [];
        $creators[0] = (object) ['creatorType' => 'author', 'firstName' => '', 'lastName' => 'example.com'];
        $zotero_data = [];
        $zotero_data[0] = (object) [
            'title' => 'Some article',
            'itemType' => 'report',
            'creators' => $creators,
        ];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertNull($template->get2('last1'));
        $this->assertNull($template->get2('first1'));
    }

    public function testZoteroResponseChecksTitleBillyIdEmptySmith(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $author = [];
        $author[0] = [0 => 'Smith', 1 => ''];
        $author[1] = [0 => 'Johnson', 1 => ''];
        $author[2] = [0 => 'Jackson', 1 => ''];
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'webpage', 'author' => $author];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('Billy', $template->get2('title'));
        $this->assertSame('Smith', $template->get2('author1'));
        $this->assertSame('Johnson', $template->get2('author2'));
        $this->assertSame('Jackson', $template->get2('author3'));
    }

    public function testDuplicateCreatorsNotAddedTwice(): void {
        // Citoid sometimes repeats every creator (seen with Reuters newspaperArticle
        // responses).  Each person must only be added once.  Repeats cover the
        // live byte-identical shape plus case/whitespace variants to lock
        // case-insensitive deduplication.
        $text = '{{cite web}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'https://www.reuters.com/world/middle-east/lufthansa-air-india-suspend-flights-riyadh-after-houthi-attacks-2026-10-08/';
        $creators = [];
        $creators[0] = (object) ['creatorType' => 'author', 'firstName' => 'Gianluca Lo', 'lastName' => 'Nostro'];
        $creators[1] = (object) ['creatorType' => 'author', 'firstName' => 'Vallari', 'lastName' => 'Srivastava'];
        $creators[2] = (object) ['creatorType' => 'author', 'firstName' => 'Gianluca Lo', 'lastName' => 'Nostro'];
        $creators[3] = (object) ['creatorType' => 'author', 'firstName' => 'vallari ', 'lastName' => ' srivastava'];
        $zotero_data = [];
        $zotero_data[0] = (object) [
            'title' => 'Lufthansa, Indian airlines suspend flights to Riyadh after Houthi attacks',
            'itemType' => 'newspaperArticle',
            'publicationTitle' => 'Reuters',
            'creators' => $creators,
        ];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('Nostro', $template->get2('last1'));
        $this->assertSame('Gianluca Lo', $template->get2('first1'));
        $this->assertSame('Srivastava', $template->get2('last2'));
        $this->assertSame('Vallari', $template->get2('first2'));
        $this->assertNull($template->get2('last3'));
        $this->assertNull($template->get2('first3'));
        $this->assertNull($template->get2('last4'));
        $this->assertNull($template->get2('first4'));
    }

    public function testDuplicateZoteroAuthorsNotAddedTwice(): void {
        // Same deduplication for the Zotero author array shape.  Repeats cover
        // the byte-identical shape plus case/whitespace variants.  Two-part
        // names land in lastN/firstN (not authorN), so lastN is asserted.
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $author = [];
        $author[0] = [0 => 'Gianluca Lo', 1 => 'Nostro'];
        $author[1] = [0 => 'Vallari', 1 => 'Srivastava'];
        $author[2] = [0 => 'Gianluca Lo', 1 => 'Nostro'];
        $author[3] = [0 => 'vallari ', 1 => ' srivastava'];
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'webpage', 'author' => $author];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('Nostro', $template->get2('last1'));
        $this->assertSame('Gianluca Lo', $template->get2('first1'));
        $this->assertSame('Srivastava', $template->get2('last2'));
        $this->assertSame('Vallari', $template->get2('first2'));
        $this->assertNull($template->get2('last3'));
        $this->assertNull($template->get2('first3'));
        $this->assertNull($template->get2('last4'));
        $this->assertNull($template->get2('first4'));
    }

    #[DataProvider('nprBylineProvider')]
    public function testNprCitoidByline(string $url, string $title, string $date, array $authors, ?string $expected_author): void {
        $template = $this->make_citation('{{cite web|url=' . $url . '|title=' . $title . '}}');
        $response = json_encode([[
            'itemType' => 'newspaperArticle',
            'title' => $title,
            'publicationTitle' => 'NPR',
            'date' => $date,
            'author' => $authors,
        ]], JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($response, $template, $url, 0);

        $this->assertSame(strtotime($date), strtotime($template->get('date')));
        $this->assertSame($title, $template->get2('title'));
        $this->assertSame($expected_author, $template->get2('last1') ?? $template->get2('author1'));
        if ($expected_author === null) {
            $this->assertDoesNotMatchRegularExpression('~\|\s*(?:author|first|last)\d*\s*=~', $template->parsed_text());
        }
    }

    /** @return array<string, array{string, string, string, list<array{string, string}>, ?string}> */
    public static function nprBylineProvider(): array {
        $housing_url = 'https://www.npr.org/2017/05/03/526655831/a-forgotten-history-of-how-the-u-s-government-segregated-america';
        $housing_title = "A 'Forgotten History' Of How The U.S. Government Segregated America";
        $cowboys_url = 'https://www.npr.org/2010/12/05/131761541/we-ve-all-heard-cowboy-songs-but-who-were-the-cowboys';
        $cowboys_title = "Who Were The Cowboys Behind 'Cowboy Songs'?";
        $gross_letters = [['', 'T'], ['', 'e'], ['', 'r'], ['', 'r'], ['', 'y'], ['', 'G'], ['', 'r'], ['', 'o'], ['', 's'], ['', 's']];
        $cannon_letters = [['', 'H'], ['', 'a'], ['', 'l'], ['', 'C'], ['', 'a'], ['', 'n'], ['', 'n'], ['', 'o'], ['', 'n']];
        return [
            'Terry Gross split into letters' => [$housing_url, $housing_title, '2017-05-03', $gross_letters, null],
            'Hal Cannon split into letters' => [$cowboys_url, $cowboys_title, '2010-12-04', $cannon_letters, null],
            'bare NPR hostname' => [str_replace('www.', '', $cowboys_url), $cowboys_title, '2010-12-04', $cannon_letters, null],
            'corrected Terry Gross byline' => [$housing_url, $housing_title, '2017-05-03', [['Terry', 'Gross']], 'Gross'],
            'given names with one-letter surnames' => [$cowboys_url, $cowboys_title, '2010-12-04', [['Hal', 'C'], ['Jo', 'T'], ['Sam', 'V'], ['Kim', 'Y']], 'C'],
            'single one-letter byline' => [$housing_url, $housing_title, '2017-05-03', [['', 'T']], 'T.'],
            'lookalike hostname' => ['https://www.npr.org.example/a', $housing_title, '2017-05-03', $gross_letters, 'T.'],
        ];
    }

    public function testPageExpansionUsesVerifiedCnnBylineWithoutOtherMetadata(): void {
        if (!SLOW_MODE) {
            $this->markTestSkipped('URL lookup is disabled in fast mode');
        }

        $url = 'https://www.cnn.com/2026/11/23/example';
        $response = json_encode([[
            'itemType' => 'newspaperArticle', 'title' => 'Study', 'url' => $url, 'date' => '2026-11-23',
            'creators' => [['creatorType' => 'author', 'name' => 'CNN']],
        ]], JSON_THROW_ON_ERROR);
        $this->assertTrue(uopz_set_return(Zotero::class, 'zotero_request', static function (string $requested) use ($url, $response): string {
            \PHPUnit\Framework\Assert::assertSame($url, $requested);
            return $response;
        }, true));
        try {
            $text = '{{cite news|title=Study|url=' . $url . '|last1=CNN}}';
            $expected = str_replace('|last1=CNN', '|author1=((CNN))', $text);
            $this->assertSame($expected, $this->process_page($text)->parsed_text());
        } finally {
            $this->assertTrue(uopz_unset_return(Zotero::class, 'zotero_request'));
        }
    }

    public function testVerifiedCnnBylineMovesOnlyAnUnambiguousAuthorSlot(): void {
        $url = 'https://www.cnn.com/2026/11/23/example';
        $prefix = '{{cite news|title=Study|url=' . $url;
        $cnn = ['creatorType' => 'author', 'name' => 'CNN'];
        $smith = ['creatorType' => 'author', 'firstName' => 'A', 'lastName' => 'Smith'];
        $metadata = ['itemType' => 'newspaperArticle', 'title' => 'Study', 'url' => $url, 'publicationTitle' => 'CNN'];
        foreach ([
            ['|last1=CNN', [$cnn], [], 'last1', 'author1', '((CNN))'],
            ['|last=CNN', [$cnn], [], 'last', 'author', '((CNN))'],
            ['|last1=Smith|first1=A|last2=CNN', [$smith, $cnn], [], 'last2', 'author2', '((CNN))'],
            ['|last1=CNN', [], [], 'last1', 'author1', null],
            ['|last1=CNN', [$cnn], ['url' => ['href' => $url]], 'last1', 'author1', null],
            ['|last1=CNN', [$cnn + ['lastName' => 'Smith']], [], 'last1', 'author1', null],
            ['|last1=CNN', [$cnn], ['author' => [['Alice', 'Smith']]], 'last1', 'author1', null],
            ['|last1=CNN', [$cnn], ['author' => [['', 'CNN']]], 'last1', 'author1', '((CNN))'],
            ['|last1=CNN', [$cnn], ['url' => $url . '/other'], 'last1', 'author1', null],
            ['|last1=CNN', [$cnn], ['title' => 'Unrelated study'], 'last1', 'author1', null],
            ['|last1=CNN|first1=A', [$cnn], [], 'last1', 'author1', null],
            ['|last1=CNN|author1=Someone Else', [$cnn], [], 'last1', 'author1', 'Someone Else'],
            ['|last1=((CNN))', [$cnn], [], 'last1', 'author1', null],
        ] as [$fields, $creators, $overrides, $surname, $author, $expected]) {
            $template = $this->make_citation($prefix . $fields . '}}');
            $original = $template->get3($surname);
            $response = json_encode([$overrides + $metadata + ['creators' => $creators]], JSON_THROW_ON_ERROR);
            Zotero::process_zotero_response($response, $template, $url, 0);
            $this->assertSame($expected ?? '', $template->get3($author), $fields);
            $this->assertSame($expected === '((CNN))' ? '' : $original, $template->get3($surname), $fields);
        }
    }

    public function testSameNameDifferentRolesPreserved(): void {
        // Same name in different roles must not collapse: author vs editor
        // use separate counters and both must be kept, while a repeat within
        // the same role still collapses.  Author roles land in last1/first1
        // while editors land in editorN.
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $creators = [];
        $creators[0] = (object) ['creatorType' => 'author', 'firstName' => 'John', 'lastName' => 'Smith'];
        $creators[1] = (object) ['creatorType' => 'editor', 'firstName' => 'John', 'lastName' => 'Smith'];
        $creators[2] = (object) ['creatorType' => 'editor', 'firstName' => 'John', 'lastName' => 'Smith'];
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'report', 'creators' => $creators];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('Smith', $template->get2('last1'));
        $this->assertSame('John', $template->get2('first1'));
        $this->assertSame('Smith, John', $template->get2('editor1'));
        $this->assertNull($template->get2('editor2'));
    }

    public function testZoteroResponseChecksIdEmptyWebNoItemsReturnedFromAnyTransl(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_response = 'No items returned from any translator';
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testZoteroResponseChecksIdEmptyWebAnErrorOccurredDuringTransla(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_response = 'An error occurred during translation. Please check translation with the Zotero client.';
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testZoteroResponseChecksIdEmptyWebCreatorType(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $creators = [];
        $creators[0] = (object) ['creatorType' => 'author', 'firstName' => "Joe", "lastName" => ""];
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Central Authentication Service', 'itemType' => 'report', 'creators' => $creators];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testZoteroResponseChecksDoi101038546031IdEmpty(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'webpage', 'extra' => 'DOI: 10.1038/546031a'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('10.1038/546031a', $template->get2('doi'));
    }

    public function testZoteroResponseChecksIdEmptyWebInternalServerError(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_response = 'Internal Server Error';
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testZoteroResponseChecksTitleCiteJournalIdEmpty(): void {
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'journalArticle', 'publicationTitle' => "X"];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        $access_date = 0;
        $text = '{{cite web|id=}}';

        $template = $this->make_citation($text);
        $url = 'zaguan.unizar.es';
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('cite journal', $template->wikiname());
        $this->assertSame('Billy', $template->get2('title'));
        $this->assertSame('X', $template->get2('journal'));

        $template = $this->make_citation($text);
        $url = 'bmj.com/cgi/pmidlookup';
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('cite journal', $template->wikiname());
        $this->assertSame('Billy', $template->get2('title'));
        $this->assertSame('X', $template->get2('journal'));

        $template = $this->make_citation($text);
        $url = 'www.nsw.gov.au/sss';
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('cite web', $template->wikiname());
        $this->assertSame('Billy', $template->get2('title'));
        $this->assertSame('X', $template->get2('work'));

        $template = $this->make_citation($text);
        $url = 'X';
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('cite journal', $template->wikiname());
        $this->assertSame('Billy', $template->get2('title'));
        $this->assertSame('X', $template->get2('work'));
    }

    public function testZoteroResponseChecksTitleCiteWebIdEmptyBilly(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'newspaperArticle', 'publicationTitle' => "X"];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('cite web', $template->wikiname());
        $this->assertSame('Billy', $template->get2('title'));
        $this->assertSame('X', $template->get2('work'));
    }

    public function testZoteroResponseChecksIdEmptyWeb12December2010(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = strtotime('12 December 2010');
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['date' => '12 December 2020', 'title' => 'Billy', 'itemType' => 'newspaperArticle', 'publicationTitle' => "X"];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame($text, $template->parsed_text());
    }

    public function testZoteroResponseKeepsUrl101016Laa201205UrlSciencedirectComScienceArtTitleGeometryOfTheWelchBounds(): void {
        $text = '{{cite journal|url=https://www.sciencedirect.com/science/article/pii/S0024379512004405|title=Geometry of the Welch bounds|journal=Linear Algebra and Its Applications|volume=437|issue=10|pages=2455–2470|year=2012|last1=Datta|first1=S.|last2=Howard|first2=S.|last3=Cochran|first3=D.}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'https://www.sciencedirect.com/science/article/pii/S0024379512004405';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Geometry of the Welch bounds', 'itemType' => 'journalArticle', 'DOI' => '10.1016/j.laa.2012.05.036'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertNotNull($template->get2('url')); // Used to drop when gets doi
        $this->assertSame('10.1016/j.laa.2012.05.036', $template->get2('doi'));
    }

    public function testZoteroResponseChecksJournalNationalPost(): void {
        $text = '{{cite journal}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'This', 'itemType' => 'journalArticle', 'publicationTitle' => 'nationalpost'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('National Post', $template->get2('journal'));
    }

    public function testZoteroResponseChecksJournalFinancialPost(): void {
        $text = '{{cite journal}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'This', 'itemType' => 'journalArticle', 'publicationTitle' => 'financialpost'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('Financial Post', $template->get2('journal'));
    }

    public function testZoteroResponseChecksJournalTheDailyStar(): void {
        $text = '{{cite journal}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Learn New Stuff | Hello theee| THE DAILY STAR', 'itemType' => 'journalArticle'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('The Daily Star', $template->get2('journal'));
        $this->assertSame('Learn New Stuff', $template->get2('title'));
    }

    public function testZoteroResponseRemovesJournal(): void {
        $text = '{{cite journal}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'www.edu.au';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Cultural Advice', 'itemType' => 'journalArticle'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertNull($template->get2('journal'));
        $this->assertNull($template->get2('title'));
    }

    public function testZoteroResponseChecksWebsiteSfdbOrg(): void {
        $text = '{{cite web}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '222.sfdb.org';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'This', 'itemType' => 'webpage', 'pages' => '34-55'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('sfdb.org', $template->get2('website'));
        $this->assertSame('34–55', $template->get2('pages'));
    }

    public function testZoteroResponseChecksBibcode1234Asdfghjklqwerty(): void {
        $text = '{{cite web}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'This', 'itemType' => 'webpage', 'extra' => 'ADS Bibcode: 1234asdfghjklqwerty'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('1234asdfghjklqwerty', $template->get2('bibcode'));
    }

    public function testZoteroResponseChecksPublisherUnitedStatesCensusBureau(): void {
        $text = '{{cite web}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'This', 'itemType' => 'newspaperArticle', 'publicationTitle' => 'United States Census Bureau'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('United States Census Bureau', $template->get2('publisher'));
    }

    public function testZoteroResponseChecksCiteJournalWorkDSfadsfsdf(): void {
        $text = '{{cite web|work=DSfadsfsdf}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'http://nature.com/';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'This', 'itemType' => 'report'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('cite journal', $template->wikiname());
    }

    public function testZoteroResponseChecksCiteWebWorkDSfadsfsdf(): void {
        $text = '{{cite web|work=DSfadsfsdf}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'http://nature.org/';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'This', 'itemType' => 'report'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('cite web', $template->wikiname());
    }

    public function testValidateUserTitleSurvivesOutsideOupChallenge(): void {
        $text = '{{cite web|title=Validate User|url=https://example.test/manual}}';
        $this->with_function_stubs(['bot_curl_exec' => '', 'bot_curl_exec_withFalse' => false], function () use ($text): void {
            $this->assertSame($text, $this->process_page($text)->parsed_text());
        });
    }

    public function testChallengeTitleCanBeReplacedAfterUrlCleanup(): void {
        foreach ([
            ['https://www.bloomberg.com/news/articles/Example', 'https://www.bloomberg.com/news/articles/Example', 'Bloomberg - Are you a robot?'],
            ['https://academic.oup.com/crawlprevention/governor?content=/journal/article/Example', 'https://academic.oup.com/journal/article/Example', 'Validate User'],
        ] as [$original, $url, $title]) {
            $template = $this->prepare_citation('{{cite web|url=' . $original . '|title=' . $title . '}}');
            $this->assertNull($template->get2('title'));
            $this->assertSame($url, $template->get2('url'));
            $response = json_encode([['itemType' => 'webpage', 'title' => 'Verified Study', 'url' => $url]], JSON_THROW_ON_ERROR);
            Zotero::process_zotero_response($response, $template, $url, 0);
            $this->assertSame('Verified Study', $template->get2('title'));
        }
    }

    /** @return array<string, array{string, string, string, bool}> */
    public static function magazinePlaceholderProvider(): array {
        $url = 'https://example.test/Study';
        $citation = '{{cite magazine|title=No Title|url=' . $url . '}}';
        $metadata = ['itemType' => 'magazineArticle', 'url' => $url, 'title' => 'Verified Study', 'date' => '2001', 'pages' => '3-5'];
        $response = static fn (array $changes): string => json_encode([array_merge($metadata, $changes)], JSON_THROW_ON_ERROR);
        $valid = $response([]);
        $fixed = str_replace('No Title', 'Verified Study', $citation);
        $cases = [
            'matching article' => [$citation, $valid, $fixed, true],
            'bracketed placeholder' => [str_replace('No Title', '[No TITLE found]', $citation), $valid, $fixed, true],
            'different article' => [$citation, $response(['url' => $url . '/Other']), $citation, true],
            'case-sensitive path' => [$citation, $response(['url' => 'https://example.test/study']), $citation, true],
            'missing source URL' => [$citation, $response(['url' => null]), $citation, true],
            'malformed source URL' => [$citation, $response(['url' => [$url]]), $citation, true],
            'missing item type' => [$citation, $response(['itemType' => null]), $citation, true],
            'provider repeats placeholder' => [$citation, $response(['title' => '[No title found]']), $citation, true],
            'empty result list' => [$citation, '[]', $citation, true],
            'no items from translator' => [$citation, 'No items returned from any translator', $citation, true],
            'temporary outage' => [$citation, '503 Service Temporarily Unavailable', $citation, true],
        ];
        foreach ([
            'literal title' => '((No Title))',
            'ordinary title' => 'No Title for This Study',
            'editor comment' => 'No Title<!-- keep -->',
        ] as $label => $title) {
            $text = str_replace('No Title', $title, $citation);
            $cases[$label] = [$text, $valid, $text, false];
        }
        $dead = str_replace('}}', '|url-status=dead}}', $citation);
        $cases['dead URL'] = [$dead, $valid, $dead, false];
        return $cases;
    }

    #[DataProvider('magazinePlaceholderProvider')]
    public function testMagazinePlaceholderLookupDuringPageExpansion(string $text, string $response, string $expected, bool $lookup): void {
        $requests = [];
        $this->assertTrue(uopz_set_return(Zotero::class, 'zotero_request', static function (string $requested) use (&$requests, $response): string {
            $requests[] = $requested;
            return $response;
        }, true));
        try {
            $actual = $this->process_page($text)->parsed_text();
            $this->assertSame(SLOW_MODE && $lookup ? ['https://example.test/Study'] : [], $requests);
            $this->assertSame(SLOW_MODE ? $expected : $text, $actual);
        } finally {
            $this->assertTrue(uopz_unset_return(Zotero::class, 'zotero_request'));
        }
    }

    public function testOnlyVerifiedTitleChangesInOtherwiseCompleteCitation(): void {
        $url = 'https://example.test/Study';
        $text = '{{cite journal|title=No Title|journal=Journal|volume=3|year=2001|url=' . $url . '}}';
        foreach ([$url, $url . '/another'] as $returned) {
            $template = $this->make_citation($text);
            $response = json_encode([['url' => $returned, 'itemType' => 'journalArticle', 'title' => 'Verified Study', 'pages' => '1-4']], JSON_THROW_ON_ERROR);
            Zotero::process_zotero_response($response, $template, $url, 0);
            $expected = $returned === $url ? str_replace('No Title', 'Verified Study', $text) : $text;
            $this->assertSame($expected, $template->parsed_text());
        }
    }

    public function testVerifiedZoteroTitleCanReplaceMissingTitlePlaceholder(): void {
        $url = 'https://example.test/Study';
        $response = json_encode([['itemType' => 'webpage', 'title' => 'Verified Study', 'url' => $url]], JSON_THROW_ON_ERROR);
        foreach (['No Title', '[No TITLE found]', 'No Title for This Study', '((No Title))'] as $title) {
            $template = $this->make_citation('{{cite web|url=' . $url . '|title=' . $title . '}}');
            Zotero::process_zotero_response($response, $template, $url, 0);
            $expected = in_array($title, ['No Title', '[No TITLE found]'], true) ? 'Verified Study' : $title;
            $this->assertSame($expected, $template->get3('title'));
        }
        $template = $this->make_citation('{{cite web|url=' . $url . '|title=No Title}}');
        $malformed = json_encode([['itemType' => 'webpage', 'title' => 'Wrong', 'url' => ['href' => $url]]], JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($malformed, $template, $url, 0);
        $this->assertSame('No Title', $template->get3('title'));
        $different = str_replace('/Study', '/Different', $response);
        Zotero::process_zotero_response($different, $template, $url, 0);
        $this->assertSame('No Title', $template->get3('title'));
    }

    public function testZoteroResponseChecksIdEmptyWebTranslator(): void {
        $text = '{{cite web|id=}}';
        $template = $this->prepare_citation($text);
        $access_date = 0;
        $url = '';
        $creators = [];
        $creators[0] = (object) ['creatorType' => 'translator', 'firstName' => "JoeT", "lastName" => "SmithT"];
        $creators[1] = (object) ['creatorType' => 'editor', 'firstName' => "JoeE", "lastName" => "SmithE"];
        $creators[2] = (object) ['creatorType' => 'author', 'firstName' => "JoeA", "lastName" => "SmithA"];
        $creators[3] = (object) ['creatorType' => 'translator', 'firstName' => "JoeTX", "lastName" => "SmithTX"];
        $creators[4] = (object) ['creatorType' => 'editor', 'firstName' => "JoeEX", "lastName" => "SmithEX"];
        $creators[5] = (object) ['creatorType' => 'author', 'firstName' => "JoeAX", "lastName" => "SmithAX"];
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Billy', 'itemType' => 'report', 'creators' => $creators];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('{{cite web|last1=Smitha|first1=Joea|last2=Smithax|first2=Joeax|editor1=Smithe, Joee|editor2=Smithex, Joeex|translator1=Smitht, Joet|translator2=Smithtx, Joetx|title=Billy}}', $template->parsed_text());
    }

    public function testZoteroResponseChecksPages3455TitleChapter(): void {
        $text = '{{cite web|title=X|chapter=Y}}'; // New data for chapter and title match exactly
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'X', 'chapter' => 'Y', 'year', 'pages' => '34-55'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('34–55', $template->get2('pages'));
    }

    public function testZoteroResponseChecksPages3455TitleChapterCiteWebTitleChapter(): void {
        $text = '{{cite web|title=Y|chapter=X}}'; // New data for chapter and title match exactly, but reversed
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'X', 'chapter' => 'Y', 'year', 'pages' => '34-55'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('34–55', $template->get2('pages'));
    }

    public function testZoteroResponseChecksPages3455TitleNoOneSeemsToUnderstandHowTChapterThisIsTheTitleOfTheChapter(): void {
        $text = '{{cite web|title=No one seems to understand how this work|chapter=This is the title of the chapter}}'; // New data for chapter and title match exactly, but reversed
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'This is the title of the chapter', 'year', 'pages' => '34-55'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('34–55', $template->get2('pages'));
    }

    public function testZoteroMapsPmidOclcAndOpenLibraryIdentifiers(): void {
        $text = '{{cite web}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'This is the title of the chapter', 'extra' => 'PMID: 12345 OCLC: 7777 Open Library ID: OL1234M'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('12345', $template->get2('pmid'));
        $this->assertSame('7777', $template->get2('oclc'));
        $this->assertSame('1234M', $template->get2('ol'));
    }

    public function testEnDashTaglineStripped(): void {
        // publicationTitle with an en-dash tagline must be stripped to just the publication name.
        $text = '{{cite web}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'https://e.vnexpress.net/news/travel/places/vietjet-to-launch-new-route-4765004.html';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Vietjet to launch new route', 'itemType' => 'webpage', 'publicationTitle' => 'VnExpress International – Latest news, business, travel and analysis from Vietnam'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('VnExpress International', $template->get2('work'));
    }

    public function testEnDashTaglineOnlyStrippedWhenPresent(): void {
        $text = '{{cite web}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Some article', 'itemType' => 'webpage', 'publicationTitle' => 'Some Magazine'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('Some Magazine', $template->get2('work'));
    }

    public function testPipeTaglineStripped(): void {
        // publicationTitle with a space-pipe-space tagline must be stripped to just the publication name.
        $text = '{{cite web}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'https://www.dispatch.co.kr/2324926';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Enhypen pre-orders', 'itemType' => 'webpage', 'publicationTitle' => '디스패치 | 뉴스는 팩트다!'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('디스패치', $template->get2('work'));
    }

    public function testSportsworldiPublicationTitle(): void {
        // sportsworldi.com publicationTitle includes article title concatenated with the site name which should be stripped
        $text = '{{cite web}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'http://www.sportsworldi.com/newsView/20190219537085';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => '가을로 가는 기차, 25일 컴백…두 번째 싱글 \'다시 이별\' 발표', 'itemType' => 'newspaperArticle', 'publicationTitle' => '가을로 가는 기차, 25일 컴백…두 번째 싱글 "다시 이별" 발표 스포츠월드'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('스포츠월드', $template->get2('work'));
    }

    public function testRemoveURLthatRedirects(): void { // This URL is a redirect -- tests code that does that
        $text = '{{cite journal|doi-access=free|doi=10.1021/acs.analchem.8b04567|url=https://shortdoi.org/gf7sqt|pmid=30741529|pmc=6526953|title=ISiCLE: A Quantum Chemistry Pipeline for Establishing in Silico Collision Cross Section Libraries|journal=Analytical Chemistry|volume=91|issue=7|pages=4346–4356|year=2019|last1=Colby|first1=Sean M.|last2=Thomas|first2=Dennis G.|last3=Nuñez|first3=Jamie R.|last4=Baxter|first4=Douglas J.|last5=Glaesemann|first5=Kurt R.|last6=Brown|first6=Joseph M.|last7=Pirrung|first7=Meg A.|last8=Govind|first8=Niranjan|last9=Teeguarden|first9=Justin G.|last10=Metz|first10=Thomas O.|last11=Renslow|first11=Ryan S.}}';
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNull($template->get2('url'));
    }

    public function testRemoveURLthatRedirectsKeepsUrlDoi101021AcsAnalchem804UrlShortdoiOrgGf7SqtPmid30741529(): void {
        $text = '{{cite journal|doi=10.1021/acs.analchem.8b04567|url=https://shortdoi.org/gf7sqt|pmid=30741529|pmc=6526953|doi-access=free}}';
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNotNull($template->get2('url'));
    }

    public function testRemoveURLwithProxyKeepsUrlDoi101021AcsAnalchem804UrlDeliveryAcmOrg(): void { // PROXY_HOSTS_TO_DROP
        $text = '{{cite journal|doi=10.1021/acs.analchem.8b04567|url=http://delivery.acm.org|doi-access=free}}';
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNotNull($template->get2('url'));
    }

    public function testRemoveURLwithProxyRemovesUrlDoi101021AcsAnalchem804UrlDeliveryAcmOrgIssue1(): void { // PROXY_HOSTS_TO_DROP
        $text = '{{cite journal|doi=10.1021/acs.analchem.8b04567|url=http://delivery.acm.org|doi-access=free|issue=1|volume=1|pages=22-33|year=2022|journal=X|title=Y|author1=Y|author2=X}}';
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNull($template->get2('url'));
    }

    public function testRemoveURLwithProxyKeepsUrlDoi101021AcsAnalchem804UrlJournalsRoyalsocietyOrg(): void { // PROXY_HOSTS_TO_ALWAYS_DROP
        $text = '{{cite journal|doi=10.1021/acs.analchem.8b04567|url=http://journals.royalsociety.org|doi-access=free}}';
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNotNull($template->get2('url'));
    }

    public function testRemoveURLwithProxyRemovesUrlDoi101021AcsAnalchem804UrlJournalsRoyalsocietyOrgIssue1(): void { // PROXY_HOSTS_TO_ALWAYS_DROP
        $text = '{{cite journal|doi=10.1021/acs.analchem.8b04567|url=http://journals.royalsociety.org|doi-access=free|issue=1|volume=1|pages=22-33|year=2022|journal=X|title=Y|author1=Y|author2=X}}';
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNull($template->get2('url'));
    }

    public function testRemoveURLwithProxyKeepsUrlDoi101021AcsAnalchem804UrlPubsGeoscienceworldOrg(): void { // CANONICAL_PUBLISHER_URLS
        $text = '{{cite journal|doi=10.1021/acs.analchem.8b04567|url=http://pubs.geoscienceworld.org|doi-access=free}}';
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNotNull($template->get2('url'));
    }

    public function testRemoveURLwithProxyRemovesUrlDoi101021AcsAnalchem804UrlPubsGeoscienceworldOrgIssue1(): void { // CANONICAL_PUBLISHER_URLS
        $text = '{{cite journal|doi=10.1021/acs.analchem.8b04567|url=http://pubs.geoscienceworld.org|doi-access=free|issue=1|volume=1|pages=22-33|year=2022|journal=X|title=Y|author1=Y|author2=X}}';
        $template = $this->make_citation($text);
        $tmp_array = [$template];
        drop_urls_that_match_dois($tmp_array);
        $this->assertNull($template->get2('url'));
    }

    public function testZoteroExpansion_doi_not_from_crossref(): void {
        $text = '{{Cite journal|doi=.3233/PRM-140291}}';
        $expanded = $this->make_citation($text);
        $expanded->verify_doi();
        $this->assertSame('10.3233/PRM-140291', $expanded->get2('doi'));
        $this->requires_zotero(function (): void {
            $text = '{{Cite journal|doi=10.3233/PRM-140291}}'; // mEDRA DOI - they do not provide RIS information from dx.doi.org
            $expanded = $this->process_citation($text);
            $this->assertNotNull($expanded->get2('journal'));
            $this->assertTrue(mb_strpos($expanded->get('journal'), 'Journal of Pediatric Rehabilitation Medicine') !== false);// Sometimes includes a journal of....
        });
    }

    public function testCitationTemplateWithoutJournalZotero(): void {
        $this->requires_zotero(function (): void {
            $text = '{{citation|url=http://www.word-detective.com/2011/03/mexican-standoff/|title=Mexican standoff|work=The Word Detective|accessdate=2013-03-21}}';
            $expanded = $this->process_citation($text);
            $this->assertNull($expanded->get2('isbn')); // This citation used to crash code in ISBN search
        });
    }

    public function testZoteroExpansionAccessDates(): void {
        $this->requires_zotero(function (): void {
            $text = '{{Cite journal|url=https://www.ncbi.nlm.nih.gov/books/NBK24663/|access-date=1978-12-12}}';     // Access date is too far in past, will not expand
            $expanded = $this->expand_via_zotero($text);
            $this->assertSame($text, $expanded->parsed_text());
        });
    }

    public function testZoteroExpansionCiteseerxSkipped(): void {
        $this->requires_zotero(function (): void {
            $text = '{{Cite journal|url=https://citeseerx.ist.psu.edu/viewdoc/summary?doi=10.1.1.604.9335}}';
            $expanded = $this->expand_via_zotero($text);
            $this->assertSame($text, $expanded->parsed_text());
        });
    }

    public function testZoteroExpansionBibcodeSkipped(): void {
        $this->requires_zotero(function (): void {
            $text = '{{Cite journal|url=https://ui.adsabs.harvard.edu/abs/2015ConPh..56...35D/abstract}}';
            $expanded = $this->expand_via_zotero($text);
            $this->assertSame($text, $expanded->parsed_text());
        });
    }

    public function testZoteroExpansionSumSearchSkipped(): void {
        $this->requires_zotero(function (): void {
            $text = '{{Cite journal|url=https://ncbi.nlm.nih.gov/entrez/eutils/elink.fcgi?X=tool=sumsearch.org&id=342141323}}';
            $expanded = $this->expand_via_zotero($text);
            $this->assertSame($text, $expanded->parsed_text());
        });
    }

    public function testZoteroExpansionNRM(): void {
        $this->requires_zotero(function (): void {
            $text = '{{cite journal | url = http://www.nrm.se/download/18.4e32c81078a8d9249800021554/Bengtson2004ESF.pdf}}';
            $this->process_page($text);
            $this->assertTrue(true); // Gives one fuzzy match.  For now we just check that this doesn't crash PHP.
        });
    }

    public function testNoneAdditionOfAuthor(): void {
        $this->requires_zotero(function (): void {
            // Rubbish author listed in page metadata; do not add.
            $text = "{{cite web |url=http://www.westminster-abbey.org/our-history/people/sir-isaac-newton}}";
            $expanded = $this->process_citation($text);
            $this->assertNull($expanded->get2('last1'));
        });
    }

    public function testDateTidiness(): void {
        $this->requires_zotero(function (): void {
            $text = "{{cite web|title= Gelada| website= nationalgeographic.com |url= http://animals.nationalgeographic.com/animals/mammals/gelada/ |publisher=[[National Geographic Society]]|accessdate=7 March 2012}}";
            $expanded = $this->expand_via_zotero($text);
            $date = $expanded->get('date');
            $date = str_replace('10 May 2011', '', $date); // Sometimes we get no date
            $this->assertSame('', $date);
        });
    }

    public function testZoteroBadVolumes(): void { // has ( and such in it
        $this->requires_zotero(function (): void {
            $text = '{{cite journal|chapterurl=https://biodiversitylibrary.org/page/32550604}}';
            $expanded = $this->expand_via_zotero($text);
            $this->assertTrue($expanded->get2('volume') === null || $expanded->get2('volume') === '4');
        });
    }

    public function testZoteroKoreanLanguage(): void {
        $this->requires_zotero(function (): void {
            $text = '{{cite journal|chapter-url=http://www.newsen.com/news_view.php?uid=201606131737570410}}';
            $expanded = $this->expand_via_zotero($text);
            if ($expanded->get2('title') === '큐브 측 "포미닛 사실상 해체, 팀 존속 어려워"') {
                $this->assertTrue(true);
            } else {
                $this->assertNull($expanded->get2('title'));
            }
        });
    }

    public function testZoteroExpansion_osti(): void {
        $this->requires_zotero(function (): void {
            $text = '{{Cite journal| osti=1406676 }}';
            $expanded = $this->process_citation($text);
            if ($expanded->get2('doi') === null) {
                $this->markTestSkipped('Zotero API did not respond');
            }
            $this->assertSame('10.1016/j.ifacol.2017.08.010', $expanded->get2('doi'));
        });
        $text = '{{Cite journal| osti=1406676 }}';
        $expanded = $this->process_citation($text);
        $this->assertSame($text, $expanded->parsed_text()); // Verify that lack of requires_zotero() blocks zotero
    }

    public function testZoteroExpansion_rfc(): void {
        $this->requires_zotero(function (): void {
            $text = '{{Cite journal| rfc=6679 }}';
            $expanded = $this->process_citation($text);
            if ($expanded->get('title') === '' || $expanded->get('title') === null) {
                $this->markTestSkipped('Zotero API did not respond');
            }
            $this->assertTrue($expanded->get('title') != ''); // Zotero gives different titles from time to time
        });
    }

    public function testZoteroRespectDates(): void {
        $this->requires_zotero(function (): void {
            $text = '{{Use mdy dates}}{{cite web|url=https://pubmed.ncbi.nlm.nih.gov/20443582/ |pmid=<!-- -->|pmc=<!-- -->|doi=<!-- -->|bibcode=<!-- --> |arxiv=<!-- -->|s2cid=<!-- -->}}';
            $page = $this->process_page($text);
            if (mb_strpos($page->parsed_text(), '2010') === false) {
                $this->markTestSkipped('Zotero API did not respond');
            }
            $this->assertTrue((bool) mb_strpos($page->parsed_text(), 'August 26, 2010'));
            $text = '{{Use dmy dates}}{{cite web|url=https://pubmed.ncbi.nlm.nih.gov/20443582/ |pmid=<!-- -->|pmc=<!-- -->|doi=<!-- -->|bibcode=<!-- --> |arxiv=<!-- -->|s2cid=<!-- -->}}';
            $page = $this->process_page($text);
            $this->assertTrue((bool) mb_strpos($page->parsed_text(), '26 August 2010'));
        });
    }

    public function testZoteroExpansionPII(): void {
        $this->requires_zotero(function (): void {
            sleep(8);
            $text = '{{Cite journal|url = https://www.sciencedirect.com/science/article/pii/S0024379512004405}}';
            $expanded = $this->expand_via_zotero($text);
            if ($expanded->get2('doi') === null) {
                sleep(15);
                $expanded = $this->expand_via_zotero($text);
            }
            if ($expanded->get2('doi') === null) {
                $this->markTestSkipped('Zotero API did not respond for PII URL');
            }
            $this->assertSame('10.1016/j.laa.2012.05.036', $expanded->get2('doi'));
        });
    }

    public function testZoteroExpansionNBK(): void {
        $this->requires_zotero(function (): void {
            sleep(2);
            $text = '{{Cite journal|url=https://www.ncbi.nlm.nih.gov/books/NBK24662/|access-date=2099-12-12}}';     // Date is before access-date so will expand
            $expanded = $this->expand_via_zotero($text);
            if ($expanded->get2('title') === null) {
                $this->markTestSkipped('Zotero API did not respond for NBK');
            }
            $this->assertSame('Science, Medicine, and Animals', $expanded->get2('title'));
            $this->assertSame('2004', $expanded->get2('date'));
            $this->assertSame('National Academies Press (US)', $expanded->get2('publisher'));
        });
    }

    public function testZoteroExpansion_hdl(): void {
        $this->requires_zotero(function (): void {
            $text = '{{Cite journal| hdl=10125/20269 }}';
            $expanded = $this->process_citation($text);
            if ($expanded->get2('title') === null) {
                $this->markTestSkipped('Zotero API did not respond for HDL');
            }
            $this->assertSame("Soul searching Singapore's 2011 general election", $expanded->get2('title'));
        });
    }

    public function testHDLSimplerChecksHdl2027Mdp39015064(): void {
        $text = '{{Cite web}}';
        $template = $this->make_citation($text);
        hdl_works('2027/mdp.39015064245429');
        hdl_works('2027/mdp.39015064245429?urlappend=%3Bseq=326');
        hdl_works('2027/mdp.39015064245429?urlappend=%3Bseq=326%3Bownerid=13510798900390116-358');
        $template->get_identifiers_from_url('https://hdl.handle.net/2027/mdp.39015064245429?urlappend=%3Bseq=326%3Bownerid=13510798900390116-358');
        $this->assertSame('2027/mdp.39015064245429?urlappend=%3Bseq=326', $template->get2('hdl'));
        $template->get_identifiers_from_url('https://hdl.handle.net/2027/mdp.39015064245429?urlappend=%3Bseq=326%3Bownerid=13510798900390116urlappend-358');
        $this->assertSame('2027/mdp.39015064245429?urlappend=%3Bseq=326', $template->get2('hdl'));
    }

    public function testHdlValidationReturnsStringForValidHandle(): void {
        new TestPage(); // Fill page name with test name for debugging
        $this->assertIsString(hdl_works('20.1000/100'));
    }

    public function testHdlValidationRejectsUrlappendSequence(): void {
        new TestPage(); // Fill page name with test name for debugging
        $this->assertFalse(hdl_works('20.1000/100?urlappend=%3Bseq=326'));
    }

    public function testHDLSimplerRejects201000100Urlappend3201000100Urlappend3(): void {
        new TestPage(); // Fill page name with test name for debugging
        $this->assertFalse(hdl_works('20.1000/100?urlappend=%3Bseq=326%3Bownerid=13510798900390116-35'));
    }

    public function testZoteroPreservesCanonicalHandleIdentifier(): void {
        $text = '{{Cite web}}';
        $template = $this->make_citation($text);
        hdl_works('20.1000/100');
        hdl_works('20.1000/100?urlappend=%3Bseq=326');
        hdl_works('20.1000/100?urlappend=%3Bseq=326%3Bownerid=13510798900390116-35');
        $template->get_identifiers_from_url('https://hdl.handle.net/20.1000/100?urlappend=%3Bseq=326%3Bownerid=13510798900390116-35');
        $this->assertSame('20.1000/100', $template->get2('hdl'));
    }

    public function testPubMedTermStuffChecksUrlPubmedNcbiNlmNihGovTermDropperUrlStuffNcbiNlmNihGovPubmedTe(): void {
        $text = '{{Cite web|url=https://stuff.ncbi.nlm.nih.gov/pubmed/?term=dropper}}';
        $template = $this->make_citation($text);
        $template->get_identifiers_from_url();
        $this->assertSame('https://pubmed.ncbi.nlm.nih.gov/?term=dropper', $template->get2('url'));
    }

    public function testPubMedTermStuffRemovesUrlUrlStuffNcbiNlmNihGovPubmedTePmid21234(): void {
        $text = '{{Cite web|url=https://stuff.ncbi.nlm.nih.gov/pubmed/?term=dropper|pmid=21234}}';
        $template = $this->make_citation($text);
        $template->get_identifiers_from_url();
        $this->assertNull($template->get2('url'));
    }

    public function testPubMedTermStuffRemovesUrlUrlStuffNcbiNlmNihGovPubmedTePmid21234CiteWebUrlHttpsStuffNcbiNlm(): void {
        $text = '{{Cite web|url=https://stuff.ncbi.nlm.nih.gov/pubmed?term=21234|pmid=21234}}';
        $template = $this->make_citation($text);
        $template->get_identifiers_from_url();
        $this->assertNull($template->get2('url'));
    }

    public function testPubMedTermStuffChecksUrlStuffNcbiNlmNihGovPubmedTermUrlStuffNcbiNlmNihGovPubmedTePmid32412(): void {
        $text = '{{Cite web|url=https://stuff.ncbi.nlm.nih.gov/pubmed?term=12343214|pmid=32412}}';
        $template = $this->make_citation($text);
        $template->get_identifiers_from_url();
        $this->assertSame('https://stuff.ncbi.nlm.nih.gov/pubmed?term=12343214', $template->get2('url'));
    }

    public function testPubMedTermStuffChecksPmid21234UrlStuffNcbiNlmNihGovPubmedTePmidEmpty(): void {
        $text = '{{Cite web|url=https://stuff.ncbi.nlm.nih.gov/pubmed/?term=21234|pmid=}}';
        $template = $this->make_citation($text);
        $template->get_identifiers_from_url();
        $this->assertSame('21234', $template->get2('pmid'));
        $this->assertNull($template->get2('url'));
    }

    public function testPurgePubMedUrlWhenPmidPresent(): void {
        $text = '{{cite journal|url=https://pubmed.ncbi.nlm.nih.gov/12345678|pmid=12345678}}';
        $template = $this->make_citation($text);
        $template->get_identifiers_from_url();
        $this->assertNull($template->get2('url'));
        $this->assertSame('12345678', $template->get2('pmid'));
    }

    public function testPurgePubMedUrlWithTrailingSlashWhenPmidPresent(): void {
        $text = '{{cite journal|url=https://pubmed.ncbi.nlm.nih.gov/12345678/|pmid=12345678}}';
        $template = $this->make_citation($text);
        $template->get_identifiers_from_url();
        $this->assertNull($template->get2('url'));
        $this->assertSame('12345678', $template->get2('pmid'));
    }

    public function testPurgePubMedUrlNotRemovedWhenPmidMismatch(): void {
        $text = '{{cite journal|url=https://pubmed.ncbi.nlm.nih.gov/12345678/|pmid=99999999}}';
        $template = $this->make_citation($text);
        $template->get_identifiers_from_url();
        $this->assertNotNull($template->get2('url'));
        $this->assertSame('99999999', $template->get2('pmid'));
    }

    public function testPurgePubMedUrlOclcException(): void {
        $text = '{{cite web|url=https://pubmed.ncbi.nlm.nih.gov/12345678/|pmid=12345678|work=OCLC}}';
        $template = $this->make_citation($text);
        $template->get_identifiers_from_url();
        $this->assertNotNull($template->get2('url'));
        $this->assertSame('12345678', $template->get2('pmid'));
    }

    // Test for author numbering fix: ensure authors are numbered contiguously after filtering
    public function testAuthorNumberingAfterFilteringChecksLast1AleazizIdEmpty(): void {
        // Test case: Two valid authors with a bad author in between should be numbered 1 and 2
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $author = [];
        $author[0] = [0 => 'Hamed', 1 => 'Aleaziz'];  // [0] = first name, [1] = last name
        $author[1] = [0 => 'Staff', 1 => '|']; // Bad author (pipe character in last name)
        $author[2] = [0 => 'Julie', 1 => 'Bosman'];
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Test Article', 'itemType' => 'webpage', 'author' => $author];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        // Verify authors are numbered 1 and 2, not 1 and 3
        $this->assertSame('Aleaziz', $template->get2('last1'));
        $this->assertSame('Hamed', $template->get2('first1'));
        $this->assertSame('Bosman', $template->get2('last2'));
        $this->assertSame('Julie', $template->get2('first2'));
        $this->assertNull($template->get2('last3')); // Should not exist
    }

    public function testAuthorNumberingAfterFilteringChecksLast1MagidIdEmpty(): void {
        // Test case: First author is bad, second author should become author1
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $author = [];
        $author[0] = [0 => '', 1 => 'Agencies']; // Non-human author (will be filtered)
        $author[1] = [0 => 'Jacob', 1 => 'Magid'];
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Test Article', 'itemType' => 'webpage', 'author' => $author];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        // Verify the remaining author is numbered 1, not 2
        $this->assertSame('Magid', $template->get2('last1'));
        $this->assertSame('Jacob', $template->get2('first1'));
        $this->assertNull($template->get2('last2')); // Should not exist
    }

    public function testAuthorNumberingAfterFilteringChecksLast1DahirIdEmpty(): void {
        // Test case: Multiple bad authors at the start, valid authors should be numbered sequentially
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $author = [];
        $author[0] = [0 => '', 1 => '|']; // Bad author
        $author[1] = [0 => '', 1 => 'published']; // Bad author
        $author[2] = [0 => 'Abdi Latif', 1 => 'Dahir'];
        $author[3] = [0 => 'Kiana', 1 => 'Hayeri'];
        $author[4] = [0 => 'Farnaz', 1 => 'Fassihi'];
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Test Article', 'itemType' => 'webpage', 'author' => $author];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        // Verify authors are numbered 1, 2, 3 (not 3, 4, 5)
        $this->assertSame('Dahir', $template->get2('last1'));
        $this->assertSame('Abdi Latif', $template->get2('first1'));
        $this->assertSame('Hayeri', $template->get2('last2'));
        $this->assertSame('Kiana', $template->get2('first2'));
        $this->assertSame('Fassihi', $template->get2('last3'));
        $this->assertSame('Farnaz', $template->get2('first3'));
        $this->assertNull($template->get2('last4')); // Should not exist
    }

    public function testAuthorNumberingAfterFilteringChecksLast1SmithIdEmpty(): void {
        // Test case: Mix of good and bad authors should result in contiguous numbering
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $author = [];
        $author[0] = [0 => 'John', 1 => 'Smith'];
        $author[1] = [0 => '', 1 => '|']; // Bad author
        $author[2] = [0 => 'Mary', 1 => 'Jones'];
        $author[3] = [0 => '', 1 => 'published']; // Bad author
        $author[4] = [0 => 'Bob', 1 => 'Wilson'];
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Test Article', 'itemType' => 'webpage', 'author' => $author];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        // Verify authors are numbered 1, 2, 3 (contiguously)
        $this->assertSame('Smith', $template->get2('last1'));
        $this->assertSame('John', $template->get2('first1'));
        $this->assertSame('Jones', $template->get2('last2'));
        $this->assertSame('Mary', $template->get2('first2'));
        $this->assertSame('Wilson', $template->get2('last3'));
        $this->assertSame('Bob', $template->get2('first3'));
        $this->assertNull($template->get2('last4')); // Should not exist
    }

    public function testAuthorNumberingAfterFiltering5_RealWorldExampleChecksLast1MagidIdEmpty(): void {
        // Simulate scenario where Zotero filtered out first author, leaving only second
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $author = [];
        $author[0] = [0 => '', 1 => 'Agencies']; // Non-human, will be filtered
        $author[1] = [0 => 'Jacob', 1 => 'Magid']; // Should become author1
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Test Article', 'itemType' => 'webpage', 'author' => $author];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        // Verify the remaining author is numbered 1, not 2
        $this->assertSame('Magid', $template->get2('last1'));
        $this->assertSame('Jacob', $template->get2('first1'));
        $this->assertNull($template->get2('last2')); // Should not exist
    }

    public function testInterviewerFieldBlocksAuthorAddition(): void {
        // When a citation already has interviewer-last/first, Zotero authors (who are the interviewer AND the interview subject listed in repository metadata) should not be added
        $text = '{{citation|title=Elisabeth Drake (interviewed by Anne Marie Atencio)|publisher=Association of MIT Alumnae (AMITA)|hdl=1721.3/74344|date=April 23, 1989|interviewer-last=Atencio|interviewer-first=Anne Marie}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'https://hdl.handle.net/1721.3/74344';
        $author = [];
        $author[0] = [0 => 'Anne Marie', 1 => 'Atencio']; // Interviewer - should not be added as author
        $author[1] = [0 => 'Elisabeth', 1 => 'Drake'];    // Interview subject - should not be added as author
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Elisabeth Drake (interviewed by Anne Marie Atencio)', 'itemType' => 'document', 'author' => $author];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        // Verify no authors were added
        $this->assertNull($template->get2('last1'));
        $this->assertNull($template->get2('first1'));
        $this->assertNull($template->get2('last2'));
        $this->assertNull($template->get2('first2'));
        // Interviewer fields should remain unchanged
        $this->assertSame('Atencio', $template->get2('interviewer-last'));
        $this->assertSame('Anne Marie', $template->get2('interviewer-first'));
    }

    public function testInterviewerSurnameGivenBlocksAuthorAddition(): void {
        $text = '{{citation|title=Test Interview|interviewer-surname=Smith|interviewer-given=John}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'https://example.com/interview';
        $author = [];
        $author[0] = [0 => 'John', 1 => 'Smith'];
        $author[1] = [0 => 'Jane', 1 => 'Doe'];
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Test Interview', 'itemType' => 'document', 'author' => $author];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertNull($template->get2('last1'));
        $this->assertNull($template->get2('first1'));
        $this->assertNull($template->get2('last2'));
        $this->assertNull($template->get2('first2'));
        $this->assertSame('Smith', $template->get2('interviewer-surname'));
        $this->assertSame('John', $template->get2('interviewer-given'));
    }

    public function testInterviewerCombinedFieldBlocksAuthorAddition(): void {
        $text = '{{citation|title=Test Interview|interviewer=Anne Marie Atencio}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'https://example.com/interview';
        $author = [];
        $author[0] = [0 => 'Anne Marie', 1 => 'Atencio'];
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Test Interview', 'itemType' => 'document', 'author' => $author];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertNull($template->get2('last1'));
        $this->assertNull($template->get2('first1'));
        $this->assertSame('Anne Marie Atencio', $template->get2('interviewer'));
    }

    public function testEatcsOrgAuthorSuppressed(): void {
        // eatcs.org records the posting admin as the article "author" in page metadata. The bot must not add that as the author.
        $text = '{{citation|url=https://eatcs.org/index.php/component/content/article/1-news/956-presburger-award-2011|title=Presburger Award 2011|publisher=European Association for Theoretical Computer Science|access-date=2021-05-24}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'https://eatcs.org/index.php/component/content/article/1-news/956-presburger-award-2011';
        $author = [];
        $author[0] = [0 => 'Efi', 1 => 'Chita']; // Site admin listed as author in Joomla metadata
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Presburger Award 2011', 'itemType' => 'webpage', 'author' => $author];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        // Author must NOT have been added
        $this->assertNull($template->get2('last1'));
        $this->assertNull($template->get2('first1'));
    }

    public function testGoogleDriveWorkNotAdded(): void {
        // drive.google.com file URLs must not get work=Google Docs added
        $text = '{{citation|url=https://drive.google.com/file/d/example|title=Curriculum vitae|access-date=2021-07-05|date=June 2018}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = 'https://drive.google.com/file/d/example';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => 'Curriculum vitae', 'itemType' => 'webpage', 'publicationTitle' => 'Google Docs'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertNull($template->get2('work'));
    }

    public function testBookSectionWebsiteMatchingMetadataConvertsToBook(): void {
        $text = '{{cite web |title=The United States of Greater Austria |url=https://books.openedition.org/ceup/2007?lang=en |website=Modernism: The Creation of Nation-States |publisher=Central European University Press |pages=312–318}}';
        $template = $this->make_citation($text);
        $zotero_data = [
            (object) [
                'title' => 'The United States of Greater Austria',
                'bookTitle' => 'Modernism: The Creation of Nation-States',
                'publisher' => 'Central European University Press',
                'pages' => '312-318',
                'ISBN' => '978-615-5211-93-5',
                'itemType' => 'bookSection',
            ],
        ];

        Zotero::process_zotero_response(
            json_encode($zotero_data, JSON_THROW_ON_ERROR),
            $template,
            'https://books.openedition.org/ceup/2007?lang=en',
            0
        );

        $this->assertSame('cite book', $template->wikiname());
        $this->assertNull($template->get2('website'));
        $this->assertNull($template->get2('work'));
        $this->assertSame('Modernism: The Creation of Nation-States', $template->get2('title'));
        $this->assertSame('The United States of Greater Austria', $template->get2('chapter'));
        $this->assertSame('978-615-5211-93-5', $template->get2('isbn'));
    }

    public function testBookSectionWebsiteMismatchDoesNotPromoteDeliverySite(): void {
        $text = '{{cite web |title=Some chapter |url=https://example.com/book/chapter |website=Google Books}}';
        $template = $this->make_citation($text);
        $zotero_data = [
            (object) [
                'title' => 'Some chapter',
                'bookTitle' => 'Actual Book Title',
                'ISBN' => '978-615-5211-93-5',
                'itemType' => 'bookSection',
            ],
        ];

        Zotero::process_zotero_response(
            json_encode($zotero_data, JSON_THROW_ON_ERROR),
            $template,
            'https://example.com/book/chapter',
            0
        );

        $this->assertSame('cite web', $template->wikiname());
        $this->assertSame('Google Books', $template->get2('website'));
        $this->assertSame('Some chapter', $template->get2('title'));
        $this->assertNull($template->get2('chapter'));
        // Cite web with website= cannot become a book: no ISBN.
        $this->assertNull($template->get2('isbn'));
    }

    public function testBookMismatchDoesNotAddIsbnToAmbiguousWebCitation(): void {
        $text = '{{cite web |title=Some book |url=https://example.com/book |website=Guide books |date=February 2000}}';
        $template = $this->make_citation($text);
        $zotero_data = [
            (object) [
                'title' => 'Some book',
                'ISBN' => '978-0-89871-461-6',
                'date' => 'February 2000',
                'itemType' => 'book',
            ],
        ];

        Zotero::process_zotero_response(
            json_encode($zotero_data, JSON_THROW_ON_ERROR),
            $template,
            'https://example.com/book',
            0
        );

        $this->assertSame('cite web', $template->wikiname());
        $this->assertSame('Guide books', $template->get2('website'));
        $this->assertNull($template->get2('isbn'));
    }

    public function testBookSectionWebsiteMatchRequiresSectionTitleAgreement(): void {
        $text = '{{cite web |title=Landing page |url=https://example.com/book/chapter |website=Actual Book Title}}';
        $template = $this->make_citation($text);
        $zotero_data = [
            (object) [
                'title' => 'Actual Chapter',
                'bookTitle' => 'Actual Book Title',
                'ISBN' => '978-615-5211-93-5',
                'itemType' => 'bookSection',
            ],
        ];

        Zotero::process_zotero_response(
            json_encode($zotero_data, JSON_THROW_ON_ERROR),
            $template,
            'https://example.com/book/chapter',
            0
        );

        $this->assertSame('cite web', $template->wikiname());
        $this->assertSame('Actual Book Title', $template->get2('website'));
        $this->assertSame('Landing page', $template->get2('title'));
        $this->assertNull($template->get2('chapter'));
    }

    public function testBookSectionReviewDataDoesNotPromoteWebsite(): void {
        // A review of the book must not be reinterpreted as a chapter of it
        // (the "Book review confusion" failure mode).
        $text = '{{cite web |title=Review of the actual book |url=https://example.com/review |website=Actual Book Title}}';
        $template = $this->make_citation($text);
        $zotero_data = [
            (object) [
                'title' => 'Review of the actual book',
                'bookTitle' => 'Actual Book Title',
                'ISBN' => '978-615-5211-93-5',
                'itemType' => 'bookSection',
            ],
        ];

        Zotero::process_zotero_response(
            json_encode($zotero_data, JSON_THROW_ON_ERROR),
            $template,
            'https://example.com/review',
            0
        );

        $this->assertSame('cite web', $template->wikiname());
        $this->assertSame('Actual Book Title', $template->get2('website'));
        $this->assertSame('Review of the actual book', $template->get2('title'));
        $this->assertNull($template->get2('chapter'));
    }

    public function testUfffcStrippedFromTitle(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => "Clean Title\u{fffc} with Object Replacement Character", 'itemType' => 'webpage'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('Clean Title with Object Replacement Character', $template->get2('title'));
    }

    public function testControlCharsStrippedFromTitle(): void {
        $text = '{{cite web|id=}}';
        $template = $this->make_citation($text);
        $access_date = 0;
        $url = '';
        $zotero_data = [];
        $zotero_data[0] = (object) ['title' => "Title\x00with\x01control\x08chars", 'itemType' => 'webpage'];
        $zotero_response = json_encode($zotero_data, JSON_THROW_ON_ERROR);
        Zotero::process_zotero_response($zotero_response, $template, $url, $access_date);
        $this->assertSame('Titlewithcontrolchars', $template->get2('title'));
    }

    #[DataProvider('urlProvider')]
    public function testEncodeUrlForZotero(
        string $input,
        string $expected
    ): void {
        $this->assertSame(
            $expected,
            Zotero::encode_url_for_zotero($input)
        );
    }

    public static function urlProvider(): array {
        return [
            'simple URL with hyphen in path' => [
                'https://example.com/foo-bar',
                'https%3A%2F%2Fexample.com%2Ffoo%2Dbar',
            ],

            'hyphen in hostname is not specially encoded' => [
                'https://example-domain.com/foo-bar',
                'https%3A%2F%2Fexample-domain.com%2Ffoo%2Dbar',
            ],

            'multiple hyphens in hostname remain unchanged' => [
                'https://sub-domain.example-domain.com/foo-bar',
                'https%3A%2F%2Fsub-domain.example-domain.com%2Ffoo%2Dbar',
            ],

            'multiple hyphens in path are encoded' => [
                'https://example.com/a-b-c',
                'https%3A%2F%2Fexample.com%2Fa%2Db%2Dc',
            ],

            'consecutive hyphens in path are encoded' => [
                'https://example.com/foo--bar',
                'https%3A%2F%2Fexample.com%2Ffoo%2D%2Dbar',
            ],

            'hyphen at beginning of path segment' => [
                'https://example.com/-foo',
                'https%3A%2F%2Fexample.com%2F%2Dfoo',
            ],

            'hyphen at end of path segment' => [
                'https://example.com/foo-',
                'https%3A%2F%2Fexample.com%2Ffoo%2D',
            ],

            'hyphens in several path segments' => [
                'https://example.com/foo-bar/baz-qux',
                'https%3A%2F%2Fexample.com%2Ffoo%2Dbar%2Fbaz%2Dqux',
            ],

            'hyphen in query parameter value' => [
                'https://example.com/foo?bar=baz-qux',
                'https%3A%2F%2Fexample.com%2Ffoo%3Fbar%3Dbaz%2Dqux',
            ],

            'hyphen in query parameter name' => [
                'https://example.com/foo?foo-bar=baz',
                'https%3A%2F%2Fexample.com%2Ffoo%3Ffoo%2Dbar%3Dbaz',
            ],

            'hyphens in multiple query parameters' => [
                'https://example.com/foo?a-b=c-d&e-f=g-h',
                'https%3A%2F%2Fexample.com%2Ffoo%3Fa%2Db%3Dc%2Dd%26e%2Df%3Dg%2Dh',
            ],

            'hyphen in fragment' => [
                'https://example.com/foo#section-one',
                'https%3A%2F%2Fexample.com%2Ffoo%23section%2Done',
            ],

            'hyphens in path query and fragment' => [
                'http://example.com/a-b?x=y-z#frag-ment',
                'http%3A%2F%2Fexample.com%2Fa%2Db%3Fx%3Dy%2Dz%23frag%2Dment',
            ],

            'URL without path' => [
                'https://example.com',
                'https%3A%2F%2Fexample.com',
            ],

            'URL with root path only' => [
                'https://example.com/',
                'https%3A%2F%2Fexample.com%2F',
            ],

            'HTTP URL' => [
                'http://example.com/foo-bar',
                'http%3A%2F%2Fexample.com%2Ffoo%2Dbar',
            ],

            'uppercase HTTPS scheme' => [
                'HTTPS://example.com/foo-bar',
                'HTTPS%3A%2F%2Fexample.com%2Ffoo%2Dbar',
            ],

            'URL with port number' => [
                'https://example-domain.com:8080/foo-bar',
                'https%3A%2F%2Fexample-domain.com%3A8080%2Ffoo%2Dbar',
            ],

            'space uses urlencode plus encoding' => [
                'https://example.com/foo bar-baz',
                'https%3A%2F%2Fexample.com%2Ffoo+bar%2Dbaz',
            ],

            'underscores and periods remain unencoded' => [
                'https://example.com/a_b-c.d',
                'https%3A%2F%2Fexample.com%2Fa_b%2Dc.d',
            ],

            'existing percent encoded hyphen is encoded as percent data' => [
                'https://example.com/foo%2Dbar',
                'https%3A%2F%2Fexample.com%2Ffoo%252Dbar',
            ],

            'hyphen in hostname only' => [
                'https://foo-bar.example.com/',
                'https%3A%2F%2Ffoo-bar.example.com%2F',
            ],

            'hyphen in path only' => [
                'https://foobar.example.com/foo-bar',
                'https%3A%2F%2Ffoobar.example.com%2Ffoo%2Dbar',
            ],

            'hyphens in both hostname and path' => [
                'https://foo-bar.example.com/foo-bar',
                'https%3A%2F%2Ffoo-bar.example.com%2Ffoo%2Dbar',
            ],

            'query without path' => [
                'https://example.com?foo-bar=baz-qux',
                'https%3A%2F%2Fexample.com%3Ffoo%2Dbar%3Dbaz%2Dqux',
            ],

            'fragment without path' => [
                'https://example.com#foo-bar',
                'https%3A%2F%2Fexample.com%23foo%2Dbar',
            ],

            'non-http URL uses normal urlencode behavior' => [
                'ftp://example.com/foo-bar',
                'ftp%3A%2F%2Fexample.com%2Ffoo-bar',
            ],

            'plain string uses normal urlencode behavior' => [
                'not-a-url',
                'not-a-url',
            ],

            'plain string with spaces' => [
                'not a url',
                'not+a+url',
            ],

            'plain string with slash' => [
                'foo/bar-baz',
                'foo%2Fbar-baz',
            ],

            'empty string' => [
                '',
                '',
            ],
        ];
    }

    public function testHyphenIsNotDoubleEncoded(): void {
        $result = Zotero::encode_url_for_zotero(
            'https://example.com/foo-bar'
        );

        $this->assertSame(
            'https%3A%2F%2Fexample.com%2Ffoo%2Dbar',
            $result
        );

        $this->assertStringNotContainsString('%252D', $result);
    }
}
