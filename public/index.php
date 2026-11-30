<?php
// Admin dashboard pending/reviewed flagged-post queue.
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/auth.php';

use MastodonTermWatch\Config;
use MastodonTermWatch\Csrf;
use MastodonTermWatch\DateFormatter;
use MastodonTermWatch\FlaggedPost;
use MastodonTermWatch\Heartbeat;

// Pagination for posts.
$view = $_GET['view'] ?? 'pending';
$perPage = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));
$offset = ($page - 1) * $perPage;

if ($view === 'reviewed') {
	$posts = FlaggedPost::listReviewed($perPage, $offset);
	$total = FlaggedPost::countReviewed();
} else {
	$posts = FlaggedPost::listPending($perPage, $offset);
	$total = FlaggedPost::countPending();
}
$totalPages = max(1, (int) ceil($total / $perPage));

// Heartbeat and stream for display in header.
$heartbeatThreshold = Config::heartbeatStaleSeconds();
$heartbeatAge = Heartbeat::lastSeen() !== null ? time() - Heartbeat::lastSeen() : null;
$streamerOk = $heartbeatAge !== null && $heartbeatAge <= $heartbeatThreshold;

// Prev/next pagination links for the current view.
function renderPagination(int $page, int $totalPages, string $view): void {
	?>
	<nav class="pagination" aria-label="Sighting pages">
		<?php if ($page > 1) { ?>
			<a href="?view=<?= htmlspecialchars($view) ?>&page=<?= $page - 1 ?>"><span aria-hidden="true">&larr;</span> previous</a>
		<?php } ?>
		<span>page <?= $page ?> of <?= $totalPages ?></span>
		<?php if ($page < $totalPages) { ?>
			<a href="?view=<?= htmlspecialchars($view) ?>&page=<?= $page + 1 ?>">next <span aria-hidden="true">&rarr;</span></a>
		<?php } ?>
	</nav>
	<?php
}
?>
<!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8" />
	<title>Sightings - Fedi Lookout Post</title>
	<link rel="stylesheet" href="<?= Config::url('/assets/style.css') ?>" />
	<link rel="icon" href="<?= Config::url('/assets/icon.svg') ?>" type="image/svg+xml" />
</head>
<body>
	<header>
		<div>
			<h1 class="brand"><img src="<?= Config::url('/assets/icon.svg') ?>" alt="" class="brand-icon" width="32" height="32" /> Fedi Lookout Post</h1>
			<p class="status <?= $streamerOk ? 'status-ok' : 'status-down' ?>">
				Lookout:
				<?php if ($heartbeatAge === null) { ?>
					not reporting yet
				<?php } elseif ($streamerOk) { ?>
					on watch (last seen <?= (int) $heartbeatAge ?>s ago)
				<?php } else { ?>
					gone quiet (last seen <?= (int) $heartbeatAge ?>s ago)
				<?php } ?>
			</p>
		</div>
		<nav>
			<a href="<?= Config::url('/index.php') ?>" <?= $view !== 'reviewed' ? 'aria-current="page"' : '' ?>>sightings</a>
			<a href="<?= Config::url('/index.php?view=reviewed') ?>" <?= $view === 'reviewed' ? 'aria-current="page"' : '' ?>>logged</a>
			<a href="<?= Config::url('/terms.php') ?>">watch list</a>
			<a href="<?= Config::url('/logout.php') ?>">sign out</a>
		</nav>
	</header>

	<main>
		<p class="note">
			Sightings are informational only. Fedi Lookout Post never creates, edits, or removes reports. Use the link to open the post to act on it.
		</p>

		<?php if ($view !== 'reviewed' && $posts !== []) { ?>
			<div class="bulk-actions">
				<form method="post" action="<?= Config::url('/review.php') ?>">
					<?= Csrf::field() ?>
					<input type="hidden" name="action" value="mark_page" />
					<?php foreach ($posts as $post) { ?>
						<!-- Allows locally managing flagged posts via internal id. -->
						<input type="hidden" name="flagged_ids[]" value="<?= (int) $post['id'] ?>" />
					<?php } ?>
					<button type="submit">Log this page</button>
				</form>
				<form method="post" action="<?= Config::url('/review.php') ?>">
					<?= Csrf::field() ?>
					<input type="hidden" name="action" value="mark_all" />
					<button type="submit">Log all <?= (int) $total ?> sightings</button>
				</form>
			</div>
		<?php } ?>

		<?php renderPagination($page, $totalPages, $view); ?>

		<!-- Are we on index or reviewed queue? -->
		<div class="table-scroll" role="region" aria-label="<?= $view === 'reviewed' ? 'Logged sightings' : 'Sightings' ?>" tabindex="0">
		<table>
			<caption class="visually-hidden"><?= $view === 'reviewed' ? 'Logged sightings' : 'Sightings' ?></caption>
			<thead>
				<tr>
					<th scope="col">Posted Time (local)</th>
					<th scope="col">Account</th>
					<th scope="col">Matched terms</th>
					<th scope="col">Content</th>
					<th scope="col">Post Link</th>
					<th scope="col">Logged by</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($posts as $post) { ?>
					<tr>
						<td><?= htmlspecialchars(DateFormatter::format($post['posted_at'] ?? '')) ?></td>
						<td><?= htmlspecialchars($post['account_acct'] ?? '') ?></td>
						<td>
							<?php
								$matched = json_decode($post['matched_terms'] ?? '[]', true) ?: [];
								echo htmlspecialchars(implode(', ', $matched));
							?>
						</td>
						<td><?= htmlspecialchars($post['content_text'] ?? '') ?></td>
						<td>
							<?php if (($post['status_url'] ?? '') !== '') { ?>
								<a href="<?= htmlspecialchars($post['status_url']) ?>" target="_blank" rel="noopener">open</a>
							<?php } ?>
						</td>
						<td>
							<?php if (($post['reviewed_at'] ?? null) === null) { ?>
								<form method="post" action="<?= Config::url('/review.php') ?>">
									<?= Csrf::field() ?>
									<input type="hidden" name="flagged_id" value="<?= (int) $post['id'] ?>" />
									<button type="submit">Log</button>
								</form>
							<?php } else { ?>
								<?= htmlspecialchars($post['reviewed_by'] ?? '') ?>
							<?php } ?>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
		</div>

		<?php renderPagination($page, $totalPages, $view); ?>
	</main>
</body>
</html>
