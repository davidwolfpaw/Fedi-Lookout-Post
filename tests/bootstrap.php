<?php
// Use a throwaway SQLite file so tests never touch real data. Must run before Database::migrate().
$testDbPath = sys_get_temp_dir() . '/mastodon-term-watch-test-' . getmypid() . '.sqlite';
putenv('DB_PATH=' . $testDbPath);
putenv('ADMIN_USERS=');

register_shutdown_function(static function () use ($testDbPath): void {
	foreach ([$testDbPath, $testDbPath . '-shm', $testDbPath . '-wal'] as $file) {
		if (is_file($file)) {
			unlink($file);
		}
	}
});

require __DIR__ . '/../includes/bootstrap.php';
