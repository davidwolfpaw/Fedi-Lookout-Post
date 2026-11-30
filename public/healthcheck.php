<?php
// Health check, no post content or credentials passed.
require __DIR__ . '/../includes/bootstrap.php';

use MastodonTermWatch\Config;
use MastodonTermWatch\Heartbeat;

header('Content-Type: application/json');

// Calculates heartbeat.
$threshold = Config::heartbeatStaleSeconds();
$lastSeen = Heartbeat::lastSeen();
$ageSeconds = $lastSeen === null ? null : (time() - $lastSeen);
$streamerOk = $ageSeconds !== null && $ageSeconds <= $threshold;

if (!$streamerOk) {
	http_response_code(503);
}

echo json_encode([
	'status' => $streamerOk ? 'ok' : 'degraded',
	'streamer_last_seen_at' => $lastSeen === null ? null : date('c', $lastSeen),
	'streamer_last_seen_seconds_ago' => $ageSeconds,
]);
