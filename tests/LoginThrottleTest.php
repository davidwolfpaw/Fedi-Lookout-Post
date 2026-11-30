<?php
namespace MastodonTermWatch\Tests;

use MastodonTermWatch\Database;
use MastodonTermWatch\LoginThrottle;
use PHPUnit\Framework\TestCase;

class LoginThrottleTest extends TestCase {
	private string $identifier;

	protected function setUp(): void {
		// A unique identifier per test keeps tests separate.
		$this->identifier = 'test-' . bin2hex(random_bytes(8));
	}

	public function testFreshIdentifierIsNotLocked(): void {
		$this->assertFalse(LoginThrottle::isLocked($this->identifier));
	}

	public function testLocksAfterFiveFailuresWithinTheWindow(): void {
		for ($i = 0; $i < 4; $i++) {
			LoginThrottle::recordFailure($this->identifier);
		}
		$this->assertFalse(LoginThrottle::isLocked($this->identifier));

		LoginThrottle::recordFailure($this->identifier);
		$this->assertTrue(LoginThrottle::isLocked($this->identifier));
	}

	public function testClearLiftsTheLock(): void {
		for ($i = 0; $i < 5; $i++) {
			LoginThrottle::recordFailure($this->identifier);
		}
		$this->assertTrue(LoginThrottle::isLocked($this->identifier));

		LoginThrottle::clear($this->identifier);
		$this->assertFalse(LoginThrottle::isLocked($this->identifier));
	}

	public function testAttemptsOutsideTheWindowDoNotCountTowardTheLock(): void {
		$pdo = Database::connection();
		$stmt = $pdo->prepare('INSERT INTO login_attempts (identifier, attempted_at) VALUES (?, ?)');
		// 901s ago - one second past LoginThrottle's 900s window.
		for ($i = 0; $i < 5; $i++) {
			$stmt->execute([$this->identifier, time() - 901]);
		}

		$this->assertFalse(LoginThrottle::isLocked($this->identifier));
	}
}
