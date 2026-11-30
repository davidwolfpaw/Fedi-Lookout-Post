<?php
namespace MastodonTermWatch;

// One CSRF token per session, checked on every POST handler.
class Csrf {
	// Returns the session's CSRF token. Generate one on first use.
	public static function token(): string {
		Session::start();
		if (empty($_SESSION['csrf_token'])) {
			$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
		}
		return $_SESSION['csrf_token'];
	}

	// A hidden `<input>` carrying the current token.
	public static function field(): string {
		return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(self::token()) . '" />';
	}

	// Check a submitted token against the session.
	public static function verify(?string $token): bool {
		Session::start();
		$expected = $_SESSION['csrf_token'] ?? null;
		return $expected !== null && $token !== null && hash_equals($expected, $token);
	}
}
