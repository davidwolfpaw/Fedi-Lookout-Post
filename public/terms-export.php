<?php
// Downloads the watch list (all watches or one) as CSV, Text or JSON, optionally encoded.
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/auth.php';

use MastodonTermWatch\Collection;
use MastodonTermWatch\Csrf;
use MastodonTermWatch\TermList;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	http_response_code(405);
	header('Allow: POST');
	exit('Method not allowed.');
}

if (!Csrf::verify($_POST['csrf_token'] ?? null)) {
	http_response_code(403);
	exit('Invalid CSRF token.');
}

$format = (string) ($_POST['format'] ?? '');
if (!in_array($format, TermList::FORMATS, true)) {
	http_response_code(400);
	exit('Unknown export format.');
}

$collectionId = null;
if (($_POST['collection_id'] ?? '') !== '') {
	$collectionId = (int) $_POST['collection_id'];
	if (!Collection::exists($collectionId)) {
		http_response_code(400);
		exit('Unknown watch list.');
	}
}

$encode = isset($_POST['encode']);
$contents = TermList::export($format, $collectionId, $encode);

$filename = 'fedi-lookout-post-terms-' . date('Y-m-d');
if ($encode) {
	$filename .= '-encoded.txt';
	$contentType = 'text/plain';
} else {
	$filename .= ['csv' => '.csv', 'json' => '.json', 'text' => '.txt'][$format];
	$contentType = ['csv' => 'text/csv', 'json' => 'application/json', 'text' => 'text/plain'][$format];
}

header('Content-Type: ' . $contentType . '; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');
echo $contents;
