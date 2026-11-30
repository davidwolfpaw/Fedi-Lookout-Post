<?php
namespace MastodonTermWatch;

// Locks out an IP after MAX_ATTEMPTS failed logins within WINDOW_SECONDS.
class LoginThrottle {
	private const MAX_ATTEMPTS = 5;
	private const WINDOW_SECONDS = 900;

	// Whether this identifier has hit MAX_ATTEMPTS failures within WINDOW_SECONDS. Prunes expired attempts first.
	public static function isLocked(string $identifier): bool {
		self::prune();
		$pdo = Database::connection();
		$stmt = $pdo->prepare(
			'SELECT COUNT(*) FROM login_attempts WHERE identifier = ? AND attempted_at >= ?'
		);
		$stmt->execute([$identifier, time() - self::WINDOW_SECONDS]);
		return (int) $stmt->fetchColumn() >= self::MAX_ATTEMPTS;
	}

	// Records one failed login attempt against this identifier.
	public static function recordFailure(string $identifier): void {
		$pdo = Database::connection();
		$stmt = $pdo->prepare('INSERT INTO login_attempts (identifier, attempted_at) VALUES (?, ?)');
		$stmt->execute([$identifier, time()]);
	}

	// Wipes this identifier's recorded failures. Called on successful login.
	public static function clear(string $identifier): void {
		$pdo = Database::connection();
		$stmt = $pdo->prepare('DELETE FROM login_attempts WHERE identifier = ?');
		$stmt->execute([$identifier]);
	}

	// Deletes attempts older than the lockout window, so the table doesn't grow forever.
	private static function prune(): void {
		$pdo = Database::connection();
		$stmt = $pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < ?');
		$stmt->execute([time() - self::WINDOW_SECONDS]);
	}
}
