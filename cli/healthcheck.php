<?php
// Docker healthcheck fails if the streamer heartbeat is missing or stale.
require __DIR__ . '/../includes/bootstrap.php';

use MastodonTermWatch\Config;
use MastodonTermWatch\Heartbeat;

$threshold = Config::heartbeatStaleSeconds();
if (Heartbeat::isStale($threshold)) {
	fwrite(STDERR, "streamer heartbeat stale or missing (threshold {$threshold}s)\n");
	exit(1);
}
exit(0);
