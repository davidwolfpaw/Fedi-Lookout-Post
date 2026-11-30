<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/auth.php';

use MastodonTermWatch\Config;
use MastodonTermWatch\Csrf;
use MastodonTermWatch\FlaggedPost;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	header('Location: ' . Config::url('/index.php'));
	exit;
}

if (!Csrf::verify($_POST['csrf_token'] ?? null)) {
	http_response_code(403);
	exit('Invalid CSRF token.');
}

// Marks posts reviewed in this tool only.
$action = $_POST['action'] ?? 'single';

if ($action === 'mark_all') {
	FlaggedPost::markAllPendingReviewed($_SESSION['admin_user']);
} elseif ($action === 'mark_page') {
	$ids = array_map('intval', (array) ($_POST['flagged_ids'] ?? []));
	FlaggedPost::markManyReviewed($ids, $_SESSION['admin_user']);
} else {
	$flaggedId = (int) ($_POST['flagged_id'] ?? 0);
	if ($flaggedId > 0) {
		FlaggedPost::markReviewed($flaggedId, $_SESSION['admin_user']);
	}
}

header('Location: ' . Config::url('/index.php'));
