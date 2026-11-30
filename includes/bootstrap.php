<?php
// Autoloads MastodonTermWatch classes, loads .env, sets security headers and enforces HTTPS in production.

// Autoloader for MastodonTermWatch classes.
spl_autoload_register(function (string $class): void {
	$prefix = 'MastodonTermWatch\\';
	if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
		return;
	}

	$relative = substr($class, strlen($prefix));
	$path = __DIR__ . '/../src/' . str_replace('\\', '/', $relative) . '.php';

	if (is_file($path)) {
		require $path;
	}
});

// .env loader.
if (is_file(__DIR__ . '/../.env')) {
	$lines = file(__DIR__ . '/../.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
	foreach ($lines as $line) {
		if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
			continue;
		}

		[$key, $value] = explode('=', $line, 2);
		$key = trim($key);

		if (getenv($key) !== false) {
			continue;
		}

		putenv($key . '=' . trim($value));
	}
}

// CREATE TABLE IF NOT EXISTS / column-existence-checked ALTER TABLE.
\MastodonTermWatch\Database::migrate();

// Send headers on web view.
if (PHP_SAPI !== 'cli') {
	header("Content-Security-Policy: default-src 'self'; style-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
	header('X-Content-Type-Options: nosniff');
	header('X-Frame-Options: DENY');
	header('Referrer-Policy: same-origin');

	// Production behind a proxy only. The localhost container healthcheck is exempt.
	if (
		\MastodonTermWatch\Config::isProduction()
		&& !\MastodonTermWatch\Session::isHttps()
		&& !str_starts_with($_SERVER['REQUEST_URI'] ?? '/', '/healthcheck.php')
	) {
		header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? '') . \MastodonTermWatch\Config::url($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
		exit;
	}
}
