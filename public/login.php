<?php
// Admin sign-in, checked against ADMIN_USERS and throttled per IP.
require __DIR__ . '/../includes/bootstrap.php';

use MastodonTermWatch\Config;
use MastodonTermWatch\Csrf;
use MastodonTermWatch\LoginThrottle;
use MastodonTermWatch\Session;

Session::start();
$error = null;
$identifier = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!Csrf::verify($_POST['csrf_token'] ?? null)) {
		$error = 'Your session expired. Please try again.';
	} elseif (LoginThrottle::isLocked($identifier)) {
		$error = 'Too many failed attempts. Try again in a few minutes.';
	} else {
		$username = $_POST['username'] ?? '';
		$password = $_POST['password'] ?? '';

		$hash = Config::adminUsers()[$username] ?? null;
		if ($hash !== null && password_verify($password, $hash)) {
			LoginThrottle::clear($identifier);
			Session::regenerate();
			$_SESSION['admin_user'] = $username;
			header('Location: ' . Config::url('/index.php'));
			exit;
		}

		LoginThrottle::recordFailure($identifier);
		$error = 'Invalid username or password.';
	}
}
?>
<!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8" />
	<title>Sign in - Fedi Lookout Post</title>
	<link rel="stylesheet" href="<?= Config::url('/assets/style.css') ?>" />
	<link rel="icon" href="<?= Config::url('/assets/icon.svg') ?>" type="image/svg+xml" />
</head>
<body>
	<main class="login">
		<h1 class="brand"><img src="<?= Config::url('/assets/icon.svg') ?>" alt="" class="brand-icon" width="32" height="32" /> Fedi Lookout Post</h1>
		<?php if ($error !== null) { ?>
			<p class="error"><?= htmlspecialchars($error) ?></p>
		<?php } ?>
		<form method="post">
			<?= Csrf::field() ?>

			<label for="username">Username</label>
			<input type="text" id="username" name="username" autocomplete="username" required />

			<label for="password">Password</label>
			<input type="password" id="password" name="password" autocomplete="current-password" required />

			<button type="submit">Sign in</button>
		</form>
	</main>
</body>
</html>
