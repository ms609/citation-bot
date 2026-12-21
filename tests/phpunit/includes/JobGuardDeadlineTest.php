<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class JobGuardDeadlineTest extends PHPUnit\Framework\TestCase {
    public function testContendedGuardIsDistinctFromNoActiveJob(): void {
        require_once dirname(__DIR__, 3) . '/src/includes/big_jobs.php';
        $saved = $_SESSION ?? null;
        $_SESSION = ['citation_bot_user_id' => 'cb-test-' . bin2hex(random_bytes(12))];
        try {
            $guard = big_jobs_open_guard();
            $this->assertIsResource($guard);
            if ($guard === false) {
                return;
            }
            try {
                $this->assertTrue(flock($guard, LOCK_EX | LOCK_NB));
                $start = hrtime(true);
                $this->assertNull(big_jobs_kill());
                $this->assertLessThan(2000000000, hrtime(true) - $start);
                $this->assertTrue(flock($guard, LOCK_UN));
                $this->assertFalse(big_jobs_kill());
            } finally {
                fclose($guard);
                unlink(big_jobs_guard_name());
            }
        } finally {
            if ($saved === null) {
                unset($_SESSION);
            } else {
                $_SESSION = $saved;
            }
        }
    }
}
