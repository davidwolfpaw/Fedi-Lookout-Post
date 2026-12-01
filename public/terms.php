<?php
// Admin page for managing watched terms and collections.
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/auth.php';

use MastodonTermWatch\Collection;
use MastodonTermWatch\Config;
use MastodonTermWatch\Csrf;
use MastodonTermWatch\DateFormatter;
use MastodonTermWatch\Term;
use MastodonTermWatch\TermList;

const IMPORT_MAX_BYTES = 1048576;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!Csrf::verify($_POST['csrf_token'] ?? null)) {
		http_response_code(403);
		exit('Invalid CSRF token.');
	}

	$action = $_POST['action'] ?? '';

	if ($action === 'add') {
		Term::add(
			(string) ($_POST['phrase'] ?? ''),
			(string) ($_POST['match_type'] ?? 'word'),
			(string) ($_POST['scope'] ?? 'both'),
			$_SESSION['admin_user'],
			(int) ($_POST['collection_id'] ?? Collection::DEFAULT_ID)
		);
	} elseif ($action === 'update') {
		Term::update(
			(int) ($_POST['term_id'] ?? 0),
			(string) ($_POST['phrase'] ?? ''),
			(string) ($_POST['match_type'] ?? 'word'),
			(string) ($_POST['scope'] ?? 'both'),
			(int) ($_POST['collection_id'] ?? Collection::DEFAULT_ID)
		);
	} elseif ($action === 'delete') {
		Term::delete((int) ($_POST['term_id'] ?? 0));
	} elseif ($action === 'create_collection') {
		Collection::create((string) ($_POST['name'] ?? ''));
	} elseif ($action === 'update_collection') {
		Collection::update(
			(int) ($_POST['collection_id'] ?? 0),
			(string) ($_POST['name'] ?? ''),
			(string) ($_POST['match_type'] ?? 'word'),
			(string) ($_POST['scope'] ?? 'both')
		);
	} elseif ($action === 'delete_collection') {
		Collection::delete((int) ($_POST['collection_id'] ?? 0));
	} elseif ($action === 'import') {
		$upload = $_FILES['list'] ?? null;
		if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
			$_SESSION['flash'] = ['type' => 'error', 'message' => 'Choose a file to import.'];
		} elseif ($upload['size'] > IMPORT_MAX_BYTES) {
			$_SESSION['flash'] = ['type' => 'error', 'message' => 'That file is over the 1 MB import limit.'];
		} else {
			try {
				$result = TermList::import(
					(string) file_get_contents($upload['tmp_name']),
					(int) ($_POST['collection_id'] ?? Collection::DEFAULT_ID),
					$_SESSION['admin_user']
				);
				$_SESSION['flash'] = [
					'type' => 'note',
					'message' => sprintf('Imported %d new term(s). Skipped %d already on the list.', $result['added'], $result['skipped'])
				];
			} catch (InvalidArgumentException $e) {
				$_SESSION['flash'] = ['type' => 'error', 'message' => 'Nothing was imported. ' . $e->getMessage()];
			}
		}
	}

	header('Location: ' . Config::url('/terms.php'));
	exit;
}

$collections = Collection::all();
$terms = Term::all();
$termsByCollection = [];
foreach ($collections as $collection) {
	$termsByCollection[(int) $collection['id']] = [];
}
foreach ($terms as $term) {
	$collectionId = (int) ($term['collection_id'] ?? Collection::DEFAULT_ID);
	if (!isset($termsByCollection[$collectionId])) {
		$collectionId = Collection::DEFAULT_ID;
	}
	$termsByCollection[$collectionId][] = $term;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : null;
$editCollectionId = isset($_GET['edit_collection']) ? (int) $_GET['edit_collection'] : null;
?>
<!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8" />
	<title>Watch list - Fedi Lookout Post</title>
	<link rel="stylesheet" href="<?= Config::url('/assets/style.css') ?>" />
	<link rel="icon" href="<?= Config::url('/assets/icon.svg') ?>" type="image/svg+xml" />
</head>
<body>
	<header>
		<h1 class="brand"><img src="<?= Config::url('/assets/icon.svg') ?>" alt="" class="brand-icon" width="32" height="32" /> Fedi Lookout Post</h1>
		<nav>
			<a href="<?= Config::url('/index.php') ?>">sightings</a>
			<a href="<?= Config::url('/index.php?view=reviewed') ?>">logged</a>
			<a href="<?= Config::url('/terms.php') ?>" aria-current="page">watch list</a>
			<a href="<?= Config::url('/logout.php') ?>">sign out</a>
		</nav>
	</header>
	<main>
		<?php if ($flash !== null) { ?>
			<p class="<?= $flash['type'] === 'error' ? 'error' : 'note' ?>" role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>">
				<?= htmlspecialchars($flash['message']) ?>
			</p>
		<?php } ?>

		<section class="panel" aria-labelledby="import-export-heading">
			<h2 id="import-export-heading">Import and export</h2>

			<form method="post" action="<?= Config::url('/terms-export.php') ?>" class="inline-form">
				<?= Csrf::field() ?>

				<label for="export-collection">Watch list</label>
				<select id="export-collection" name="collection_id">
					<option value="">All watch lists</option>
					<?php foreach ($collections as $option) { ?>
						<option value="<?= (int) $option['id'] ?>"><?= htmlspecialchars($option['name']) ?></option>
					<?php } ?>
				</select>

				<label for="export-format">Format</label>
				<select id="export-format" name="format">
					<option value="csv">CSV</option>
					<option value="text">Text (phrases only)</option>
					<option value="json">JSON</option>
				</select>

				<label class="checkbox-label">
					<input type="checkbox" name="encode" value="1" checked aria-describedby="encode-help" />
					Encode file
				</label>

				<button type="submit">Export</button>
				<p id="encode-help" class="help">Encoded files hide the words so sharing them won't trip filters. This app reads them back automatically. Anyone else can decode them with <code>base64 -d</code>.</p>
			</form>

			<form method="post" enctype="multipart/form-data" class="inline-form">
				<?= Csrf::field() ?>
				<input type="hidden" name="action" value="import" />

				<label for="import-file">File</label>
				<input type="file" id="import-file" name="list" accept=".csv,.txt,.json,text/csv,text/plain,application/json" required aria-describedby="import-help" />

				<label for="import-collection">Watch list for terms with none listed</label>
				<select id="import-collection" name="collection_id">
					<?php foreach ($collections as $option) { ?>
						<option value="<?= (int) $option['id'] ?>"><?= htmlspecialchars($option['name']) ?></option>
					<?php } ?>
				</select>

				<button type="submit">Import</button>
				<p id="import-help" class="help">CSV, Text or JSON, encoded or not, up to 1 MB. The format is detected automatically. Watch lists named in the file are created if missing, and terms already on the list are skipped.</p>
			</form>
		</section>

		<section class="panel" aria-labelledby="new-collection-heading">
			<h2 id="new-collection-heading">New watch list</h2>
			<form method="post" class="inline-form">
				<?= Csrf::field() ?>
				<input type="hidden" name="action" value="create_collection" />
				<label for="collection-name">Watch list name</label>
				<input type="text" id="collection-name" name="name" required />
				<button type="submit">Create watch list</button>
			</form>
		</section>

		<section class="panel" aria-labelledby="collections-heading">
			<h2 id="collections-heading">Watch lists</h2>
			<?php foreach ($collections as $collection) { ?>
				<?php
					$collectionId = (int) $collection['id'];
					$isDefault = $collectionId === Collection::DEFAULT_ID;
				?>
				<section
					class="collection-section"
					<?php if ($editCollectionId === $collectionId) { ?>
						aria-label="Editing <?= htmlspecialchars($collection['name']) ?>"
					<?php } else { ?>
						aria-labelledby="collection-heading-<?= $collectionId ?>"
					<?php } ?>
				>
					<div class="collection-header">
						<?php if ($editCollectionId === $collectionId) { ?>
							<form method="post" class="inline-form">
								<?= Csrf::field() ?>
								<input type="hidden" name="action" value="update_collection" />
								<input type="hidden" name="collection_id" value="<?= $collectionId ?>" />

								<label for="collection-name-<?= $collectionId ?>">Name</label>
								<input
									type="text"
									id="collection-name-<?= $collectionId ?>"
									name="name"
									value="<?= htmlspecialchars($collection['name']) ?>"
									required
								/>

								<label for="collection-match-type-<?= $collectionId ?>">Match type</label>
								<select id="collection-match-type-<?= $collectionId ?>" name="match_type">
									<option value="word" <?= $collection['match_type'] === 'word' ? 'selected' : '' ?>>whole word</option>
									<option value="substring" <?= $collection['match_type'] === 'substring' ? 'selected' : '' ?>>substring</option>
								</select>

								<label for="collection-scope-<?= $collectionId ?>">Check</label>
								<?php $collectionScope = $collection['scope'] ?? 'both'; ?>
								<select id="collection-scope-<?= $collectionId ?>" name="scope">
									<option value="both" <?= $collectionScope === 'both' ? 'selected' : '' ?>>local and remote</option>
									<option value="local" <?= $collectionScope === 'local' ? 'selected' : '' ?>>local only</option>
									<option value="remote" <?= $collectionScope === 'remote' ? 'selected' : '' ?>>remote only</option>
								</select>

								<button type="submit">Save watch list</button>
								<a href="<?= Config::url('/terms.php') ?>">Cancel</a>
							</form>
						<?php } else { ?>
							<h3 id="collection-heading-<?= $collectionId ?>"><?= htmlspecialchars($collection['name']) ?></h3>
							<div class="actions">
								<a href="?edit_collection=<?= $collectionId ?>">Edit watch list</a>
								<?php if (!$isDefault) { ?>
									<form method="post">
										<?= Csrf::field() ?>
										<input type="hidden" name="action" value="delete_collection" />
										<input type="hidden" name="collection_id" value="<?= $collectionId ?>" />
										<button type="submit">Remove watch list</button>
									</form>
								<?php } ?>
							</div>
						<?php } ?>
					</div>

					<form method="post" class="inline-form add-term">
						<?= Csrf::field() ?>
						<input type="hidden" name="action" value="add" />
						<input type="hidden" name="collection_id" value="<?= $collectionId ?>" />

						<label for="phrase-<?= $collectionId ?>">Phrase</label>
						<input type="text" id="phrase-<?= $collectionId ?>" name="phrase" required />

						<?php
							$defaultMatchType = $collection['match_type'] ?? 'word';
							$defaultScope = $collection['scope'] ?? 'both';
						?>
						<label for="match_type-<?= $collectionId ?>">Match type</label>
						<select id="match_type-<?= $collectionId ?>" name="match_type">
							<option value="word" <?= $defaultMatchType === 'word' ? 'selected' : '' ?>>whole word</option>
							<option value="substring" <?= $defaultMatchType === 'substring' ? 'selected' : '' ?>>substring (matches inside other words)</option>
						</select>

						<label for="scope-<?= $collectionId ?>">Check</label>
						<select id="scope-<?= $collectionId ?>" name="scope">
							<option value="both" <?= $defaultScope === 'both' ? 'selected' : '' ?>>local and remote accounts</option>
							<option value="local" <?= $defaultScope === 'local' ? 'selected' : '' ?>>local accounts only</option>
							<option value="remote" <?= $defaultScope === 'remote' ? 'selected' : '' ?>>remote accounts only</option>
						</select>

						<button type="submit">Add term</button>
					</form>

					<?php if ($editId !== null && isset($termsByCollection[$collectionId])) { ?>
						<?php foreach ($termsByCollection[$collectionId] as $term) { ?>
							<?php if ((int) $term['id'] === $editId) { ?>
								<form id="term-edit-<?= $editId ?>" method="post" action="<?= Config::url('/terms.php') ?>">
									<?= Csrf::field() ?>
									<input type="hidden" name="action" value="update" />
									<input type="hidden" name="term_id" value="<?= $editId ?>" />
								</form>
							<?php } ?>
						<?php } ?>
					<?php } ?>

					<div class="table-scroll" role="region" aria-label="Terms in <?= htmlspecialchars($collection['name']) ?>" tabindex="0">
					<table>
						<caption class="visually-hidden">Terms in <?= htmlspecialchars($collection['name']) ?></caption>
						<thead>
							<tr>
								<th scope="col">Phrase</th>
								<th scope="col">Match type</th>
								<th scope="col">Check</th>
								<th scope="col">Watch list</th>
								<th scope="col">Added by</th>
								<th scope="col">Added</th>
								<th scope="col">Actions</th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($termsByCollection[$collectionId] as $term) { ?>
								<?php $id = (int) $term['id']; ?>
								<tr>
									<?php if ($editId === $id) { ?>
										<?php $formId = 'term-edit-' . $id; ?>
										<td>
											<input
												type="text"
												name="phrase"
												form="<?= $formId ?>"
												value="<?= htmlspecialchars($term['phrase']) ?>"
												aria-label="Phrase"
												required
											/>
										</td>
										<td>
											<select name="match_type" form="<?= $formId ?>" aria-label="Match type">
												<option value="word" <?= $term['match_type'] === 'word' ? 'selected' : '' ?>>whole word</option>
												<option value="substring" <?= $term['match_type'] === 'substring' ? 'selected' : '' ?>>substring</option>
											</select>
										</td>
										<td>
											<select name="scope" form="<?= $formId ?>" aria-label="Check">
												<?php $scope = $term['scope'] ?? 'both'; ?>
												<option value="both" <?= $scope === 'both' ? 'selected' : '' ?>>local and remote</option>
												<option value="local" <?= $scope === 'local' ? 'selected' : '' ?>>local only</option>
												<option value="remote" <?= $scope === 'remote' ? 'selected' : '' ?>>remote only</option>
											</select>
										</td>
										<td>
											<select name="collection_id" form="<?= $formId ?>" aria-label="Watch list">
												<?php foreach ($collections as $option) { ?>
													<?php $optionId = (int) $option['id']; ?>
													<option value="<?= $optionId ?>" <?= $optionId === $collectionId ? 'selected' : '' ?>>
														<?= htmlspecialchars($option['name']) ?>
													</option>
												<?php } ?>
											</select>
										</td>
										<td><?= htmlspecialchars($term['created_by'] ?? '') ?></td>
										<td><?= htmlspecialchars(DateFormatter::format($term['created_at'] ?? '')) ?></td>
										<td class="actions">
											<button type="submit" form="<?= $formId ?>">Save</button>
											<a href="<?= Config::url('/terms.php') ?>">Cancel</a>
										</td>
									<?php } else { ?>
										<td><?= htmlspecialchars($term['phrase']) ?></td>
										<td><?= htmlspecialchars($term['match_type']) ?></td>
										<td><?= htmlspecialchars($term['scope'] ?? 'both') ?></td>
										<td><?= htmlspecialchars($collection['name']) ?></td>
										<td><?= htmlspecialchars($term['created_by'] ?? '') ?></td>
										<td><?= htmlspecialchars(DateFormatter::format($term['created_at'] ?? '')) ?></td>
										<td class="actions">
											<a href="?edit=<?= $id ?>">Edit</a>
											<form method="post">
												<?= Csrf::field() ?>
												<input type="hidden" name="action" value="delete" />
												<input type="hidden" name="term_id" value="<?= $id ?>" />
												<button type="submit">Remove</button>
											</form>
										</td>
									<?php } ?>
								</tr>
							<?php } ?>
						</tbody>
					</table>
					</div>
				</section>
			<?php } ?>
		</section>
	</main>
</body>
</html>
