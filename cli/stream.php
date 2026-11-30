<?php
require __DIR__ . '/../includes/bootstrap.php';

use MastodonTermWatch\Config;
use MastodonTermWatch\FlaggedPost;
use MastodonTermWatch\Heartbeat;
use MastodonTermWatch\StreamClient;
use MastodonTermWatch\TermMatcher;

echo 'Watching ' . Config::instanceUrl() . Config::streamPath() . "\n";

while (true) {
	// Mark alive before connecting so a slow connect doesn't look stale after a restart.
	Heartbeat::touch();

	// Reloaded periodically since one connection can stay open for hours and term edits should apply now.
	$matcher = new TermMatcher();
	$lastTermsReload = time();
	$client = new StreamClient(Config::instanceUrl(), Config::accessToken(), Config::streamPath());

	$onHeartbeat = function () use (&$matcher, &$lastTermsReload): void {
		Heartbeat::touch();
		if (time() - $lastTermsReload >= 30) {
			$matcher = new TermMatcher();
			$lastTermsReload = time();
		}
	};

	try {
		$client->listen(function (array $status) use (&$matcher): void {
			// Boosts have empty content, so check the original post. Repeat boosts won't add duplicates.
			$target = $status['reblog'] ?? $status;

			$statusId = (string) ($target['id'] ?? '');
			if ($statusId === '') {
				return;
			}

			$content = html_entity_decode(strip_tags((string) ($target['content'] ?? '')), ENT_QUOTES);
			// Include the content warning in stream.
			$spoilerText = html_entity_decode((string) ($target['spoiler_text'] ?? ''), ENT_QUOTES);

			// Remote accounts look like "user@domain", local ones like "user". Used for term scope.
			$isRemote = str_contains((string) ($target['account']['acct'] ?? ''), '@');

			$matched = array_values(array_unique(array_merge(
				$matcher->match($content, $isRemote),
				$spoilerText !== '' ? $matcher->match($spoilerText, $isRemote) : []
			)));
			if ($matched === []) {
				return;
			}

			$contentText = $spoilerText !== '' ? "[CW: {$spoilerText}] {$content}" : $content;

			$id = FlaggedPost::upsert([
				'mastodon_status_id' => $statusId,
				'account_acct' => (string) ($target['account']['acct'] ?? ''),
				'content_text' => $contentText,
				'status_url' => (string) ($target['url'] ?? ''),
				'matched_terms' => $matched,
				'posted_at' => (string) ($target['created_at'] ?? date('c')),
			]);

			if ($id !== null) {
				echo "Flagged status {$statusId} - matched: " . implode(', ', $matched) . "\n";
			}
		}, $onHeartbeat);
	} catch (\Throwable $e) {
		error_log('stream.php: ' . $e->getMessage());
	}

	$delay = Config::reconnectDelaySeconds();
	echo "Stream connection ended, reconnecting in {$delay}s...\n";
	sleep($delay);
}
