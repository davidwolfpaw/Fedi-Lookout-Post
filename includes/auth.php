<?php
use MastodonTermWatch\Config;
use MastodonTermWatch\Session;

// Let's get dangerous.
Session::start();

// You shall not pass.
if (empty($_SESSION['admin_user'])) {
	header('Location: ' . Config::url('/login.php'));
	exit;
}
