<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class DeploymentTimeoutTest extends PHPUnit\Framework\TestCase {
    public function testQuietBlockedCommandIsStoppedAndNextCommandSucceeds(): void {
        require_once dirname(__DIR__, 3) . '/src/includes/DeploymentGit.php';
        if (!function_exists('posix_mkfifo') || !is_executable('/usr/bin/timeout') || !is_executable('/usr/bin/git')) {
            $this->markTestSkipped('Requires Linux deployment tools and POSIX support');
        }
        $directory = sys_get_temp_dir();
        $fifo = $directory . '/cb-git-' . bin2hex(random_bytes(12));
        $this->assertTrue(posix_mkfifo($fifo, 0600));
        try {
            $result = gitpull_run_git_with_timeout(['config', '--file', $fifo, '--list'], $directory, 1);
            $this->assertNotSame(0, $result['status']);
            $this->assertStringContainsString('timed out', $result['output']);
            $this->assertSame(0, gitpull_run_git(['--version'], $directory)['status']);
        } finally {
            unlink($fifo);
        }
    }

    public function testInterruptedResetBlocksReadsUntilSuccessfulRetry(): void {
        require_once dirname(__DIR__, 3) . '/src/includes/DeploymentGit.php';
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('Requires uopz to simulate reset outcomes');
        }
        $lock = tmpfile();
        $this->assertIsResource($lock);
        if ($lock === false) {
            return;
        }
        try {
            foreach ([9 => 'reset', 0 => ''] as $status => $expected) {
                /** @psalm-suppress UnusedFunctionCall */
                uopz_set_return('gitpull_run_git', ['status' => $status, 'output' => '']);
                try {
                    $result = gitpull_reset_under_lock($lock, '/nonexistent/citation-bot-test');
                    $this->assertSame($status, $result['status']);
                    rewind($lock);
                    $this->assertSame($expected, fread($lock, 5));
                } finally {
                    /** @psalm-suppress UnusedFunctionCall */
                    uopz_unset_return('gitpull_run_git');
                }
            }
        } finally {
            fclose($lock);
        }
    }

    public function testZeroNeverDisablesTimeout(): void {
        require_once dirname(__DIR__, 3) . '/src/includes/DeploymentGit.php';
        $this->assertNotSame(0, gitpull_run_git_with_timeout(['--version'], sys_get_temp_dir(), 0)['status']);
    }
}
