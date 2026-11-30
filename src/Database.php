<?php
namespace MastodonTermWatch;

use PDO;

// SQLite connection and schema setup.
class Database {
	private static ?PDO $pdo = null;

	// The shared PDO connection.
	public static function connection(): PDO {
		if (self::$pdo === null) {
			$path = Config::dbPath();
			self::$pdo = new PDO('sqlite:' . $path);
			self::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
			self::$pdo->exec('PRAGMA journal_mode = WAL;');
		}
		return self::$pdo;
	}

	// Creates any missing tables and indexes.
	public static function migrate(): void {
		$pdo = self::connection();

		$pdo->exec(
			'CREATE TABLE IF NOT EXISTS collections (
				id INTEGER PRIMARY KEY AUTOINCREMENT,
				name TEXT NOT NULL UNIQUE,
				match_type TEXT DEFAULT \'word\',
				scope TEXT DEFAULT \'both\',
				created_at TEXT
			)'
		);
		$stmt = $pdo->prepare(
			"INSERT OR IGNORE INTO collections (id, name, match_type, scope, created_at) VALUES (1, 'Default', 'word', 'both', ?)"
		);
		$stmt->execute([date('c')]);

		$pdo->exec(
			'CREATE TABLE IF NOT EXISTS terms (
				id INTEGER PRIMARY KEY AUTOINCREMENT,
				phrase TEXT NOT NULL,
				match_type TEXT DEFAULT \'word\',
				scope TEXT DEFAULT \'both\',
				collection_id INTEGER DEFAULT 1 REFERENCES collections(id),
				created_by TEXT,
				created_at TEXT
			)'
		);

		// Case-insensitive so Foo and foo can't both be added.
		$pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_terms_phrase ON terms (phrase COLLATE NOCASE);');
		$pdo->exec('CREATE INDEX IF NOT EXISTS idx_terms_collection ON terms (collection_id);');

		$pdo->exec(
			'CREATE TABLE IF NOT EXISTS login_attempts (
				id INTEGER PRIMARY KEY AUTOINCREMENT,
				identifier TEXT NOT NULL,
				attempted_at INTEGER NOT NULL
			)'
		);
		$pdo->exec('CREATE INDEX IF NOT EXISTS idx_login_attempts_identifier ON login_attempts (identifier);');

		$pdo->exec(
			'CREATE TABLE IF NOT EXISTS flagged_posts (
				id INTEGER PRIMARY KEY AUTOINCREMENT,
				mastodon_status_id TEXT UNIQUE,
				account_acct TEXT,
				content_text TEXT,
				status_url TEXT,
				matched_terms TEXT DEFAULT \'[]\',
				posted_at TEXT,
				flagged_at TEXT,
				reviewed_by TEXT,
				reviewed_at TEXT
			)'
		);
		$pdo->exec('CREATE INDEX IF NOT EXISTS idx_flagged_reviewed ON flagged_posts (reviewed_at);');
	}
}
