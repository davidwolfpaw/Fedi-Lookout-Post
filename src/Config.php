<?php
namespace MastodonTermWatch;

// Access to environment variables.
class Config {
	// Raw env var lookup, '' is treated the same as unset.
	public static function get(string $key, ?string $default = null): ?string {
		$value = getenv($key);
		if ($value === false || $value === '') {
			return $default;
		}
		return $value;
	}

	// The Mastodon instance's base URL, trailing slash stripped.
	public static function instanceUrl(): string {
		return rtrim(self::get('MASTODON_INSTANCE_URL', ''), '/');
	}

	// Only needs a read-only token (read:statuses). This tool never writes to Mastodon.
	public static function accessToken(): string {
		return self::get('MASTODON_ACCESS_TOKEN', '');
	}

	// Path StreamClient connects to for the streaming API.
	public static function streamPath(): string {
		return self::get('STREAM_PATH', '/api/v1/streaming/public/local');
	}

	// Seconds cli/stream.php waits before reconnecting after a dropped connection.
	public static function reconnectDelaySeconds(): int {
		return (int) self::get('RECONNECT_DELAY_SECONDS', '5');
	}

	// How long the streamer heartbeat can go before it's considered stale.
	public static function heartbeatStaleSeconds(): int {
		return (int) self::get('HEARTBEAT_STALE_SECONDS', '60');
	}

	// Parses "user:hash,user:hash" into ['user' => 'hash'].
	public static function adminUsers(): array {
		$raw = self::get('ADMIN_USERS', '');
		if ($raw === '') {
			return [];
		}

		$users = [];
		foreach (explode(',', $raw) as $entry) {
			$entry = trim($entry);
			if ($entry === '' || !str_contains($entry, ':')) {
				continue;
			}
			[$username, $hash] = explode(':', $entry, 2);
			$users[trim($username)] = trim($hash);
		}

		return $users;
	}

	// Path to the SQLite database file.
	public static function dbPath(): string {
		return self::get('DB_PATH', __DIR__ . '/../data/flagged.sqlite');
	}

	// Timezone for dates shown in the admin UI (like America/New_York).
	public static function displayTimezone(): string {
		return self::get('DISPLAY_TIMEZONE', 'UTC');
	}

	// PHP date() format string for the admin UI.
	public static function dateFormat(): string {
		return self::get('DATE_FORMAT', 'M j, Y g:i A');
	}

	// Prefixes an app path (like '/terms.php') with BASE_PATH for when the app is served from a subfolder.
	public static function url(string $path): string {
		$base = trim(self::get('BASE_PATH', ''), '/');
		return $base === '' ? $path : '/' . $base . $path;
	}

	// 'development' (default) or 'production'. Only production forces HTTPS.
	public static function appEnv(): string {
		return self::get('APP_ENV', 'development');
	}

	// Whether APP_ENV is 'production'.
	public static function isProduction(): bool {
		return self::appEnv() === 'production';
	}

	// Comma-separated proxy IPs/CIDRs trusted to send X-Forwarded-Proto. Empty means none are trusted.
	public static function trustedProxies(): array {
		$raw = self::get('TRUSTED_PROXIES', '');
		if ($raw === '') {
			return [];
		}
		return array_values(array_filter(
			array_map('trim', explode(',', $raw)),
			static fn (string $entry): bool => $entry !== ''
		));
	}
}
