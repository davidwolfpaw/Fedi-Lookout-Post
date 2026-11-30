<?php
namespace MastodonTermWatch;

// Streamer liveness, shared with the web container so it can check status without the database.
class Heartbeat {
	// Path to the heartbeat file, alongside the SQLite db.
	private static function path(): string {
		return dirname(Config::dbPath()) . '/streamer.heartbeat';
	}

	// Records "the streamer is alive right now". Called by cli/stream.php.
	public static function touch(): void {
		file_put_contents(self::path(), (string) time());
	}

	// Unix timestamp of the last touch(), or null if none has happened yet.
	public static function lastSeen(): ?int {
		$path = self::path();
		if (!is_file($path)) {
			return null;
		}
		$value = trim((string) file_get_contents($path));
		return $value === '' ? null : (int) $value;
	}

	// True if there's no heartbeat yet, or the last one is older than the threshold.
	public static function isStale(int $thresholdSeconds): bool {
		$lastSeen = self::lastSeen();
		return $lastSeen === null || (time() - $lastSeen) > $thresholdSeconds;
	}
}
