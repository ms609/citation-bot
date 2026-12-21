<?php

declare(strict_types=1);

const GITPULL_MAX_COMMAND_OUTPUT_BYTES = 64 * 1024;

/**
 * Build the deliberately small environment inherited by Git subprocesses.
 *
 * env.php populates the PHP process with OAuth credentials, API keys, and the
 * deployment token. Git does not need those values, so do not pass the parent
 * environment through wholesale.
 *
 * @return array<string, string>
 */
function gitpull_process_environment(): array {
    $environment = [
        'PATH' => '/usr/bin:/bin',
        'LC_CTYPE' => 'en_US.UTF-8',
        'LC_ALL' => 'en_US.UTF-8',
        'LANG' => 'en_US.UTF-8',
        'TMPDIR' => '/tmp',
        'GIT_TERMINAL_PROMPT' => '0',
    ];
    return $environment;
}

/**
 * Run Git without a shell and without inheriting application credentials.
 *
 * @param array<int, string> $arguments
 * @param string $repository
 * @return array{output: string, status: int}
 */
function gitpull_run_git(array $arguments, string $repository): array {
    return gitpull_run_git_with_timeout($arguments, $repository, 120);
}

/**
 * GNU timeout supervises the whole process group, including Git transport helpers.
 * @param array<int, string> $arguments
 * @return array{output: string, status: int}
 */
function gitpull_run_git_with_timeout(array $arguments, string $repository, int $seconds): array {
    if ($seconds < 1 || $seconds > 120 || !is_executable('/usr/bin/timeout')) {
        return ['output' => 'Git command deadline unavailable.', 'status' => 1];
    }
    $command = ['/usr/bin/git', '-C', $repository, ...$arguments];
    $command = ['/usr/bin/timeout', '--signal=KILL', (string) $seconds, ...$command];
    $output_pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    if ($output_pair === false) {
        return ['output' => 'Unable to create Git command output stream.', 'status' => 1];
    }
    [$output_stream, $child_output] = $output_pair;
    // A descendant may retain the output socket after Git itself exits.
    $deadline = hrtime(true) + ($seconds + 1) * 1000000000;
    $pipes = [];

    /** @psalm-suppress ForbiddenCode */
    $process = proc_open( // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found
        $command,
        [
            0 => ['file', '/dev/null', 'r'],
            1 => $child_output,
            2 => $child_output,
        ],
        $pipes,
        null,
        gitpull_process_environment()
    );

    fclose($child_output);
    if (!is_resource($process)) {
        fclose($output_stream);
        return ['output' => 'Unable to start Git command.', 'status' => 1];
    }

    $output = '';
    $remaining = GITPULL_MAX_COMMAND_OUTPUT_BYTES;
    $truncated = false;
    $read_failed = false;
    try {
        // Keep draining after the cap so Git can finish without blocking on
        // a full pipe. Only the retained prefix is allocated as one string.
        while (!feof($output_stream)) {
            $remaining_us = (int) ceil(($deadline - hrtime(true)) / 1000);
            if ($remaining_us <= 0 || !stream_set_timeout($output_stream, intdiv($remaining_us, 1000000), $remaining_us % 1000000)) {
                $read_failed = true;
                break;
            }
            $chunk = fread($output_stream, 8192);
            if ($chunk === false || ($chunk === '' && !feof($output_stream)) || hrtime(true) >= $deadline) {
                $read_failed = true;
                break;
            }
            $length = mb_strlen($chunk, '8bit');
            if ($length > $remaining) {
                $truncated = true;
            }
            if ($remaining > 0) {
                $output .= mb_substr($chunk, 0, $remaining, '8bit');
                $remaining -= min($remaining, $length);
            }
        }
    } finally {
        fclose($output_stream);
        $status = proc_close($process);
    }

    // Strip ASCII and UTF-8 C1 control characters. Preserve normal Git
    // whitespace and leave HTML escaping to the response renderer.
    $output = mb_scrub($output, 'UTF-8');
    $output = preg_replace('~[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]|\xc2[\x80-\x9f]~', '', $output) ?? '';
    if ($truncated) {
        $output .= "\n[Git output truncated]\n";
    }
    if ($status === 9 || $status === 137) {
        $output .= "\n[Git command killed or timed out]\n";
    }
    if ($read_failed) {
        $status = 1;
        $output .= "\n[Unable to read all Git output]\n";
    }

    return [
        'output' => $output,
        'status' => $status,
    ];
}

/**
 * An interrupted reset may leave a mixed tree. Keep ordinary requests out
 * until a successful deployment clears the mark under the exclusive lock.
 *
 * @param resource $lock
 * @return array{output: string, status: int}
 */
function gitpull_reset_under_lock($lock, string $repository): array {
    if (!rewind($lock) || fwrite($lock, 'reset') !== 5 || !fflush($lock)) {
        return ['status' => 1, 'output' => 'Cannot record reset state.'];
    }
    $reset = gitpull_run_git(['reset', '--hard', 'origin/master'], $repository);
    if ($reset['status'] === 0 && !ftruncate($lock, 0)) {
        return ['status' => 1, 'output' => 'Cannot clear reset state.'];
    }
    return $reset;
}
