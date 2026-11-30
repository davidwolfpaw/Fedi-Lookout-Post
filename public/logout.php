<?php
// Clears the session and sends the admin back to the sign-in page.
require __DIR__ . '/../includes/bootstrap.php';

use MastodonTermWatch\Config;
use MastodonTermWatch\Session;

Session::start();
$_SESSION = [];
session_destroy();
header('Location: ' . Config::url('/login.php'));
