<?php
namespace MastodonTermWatch;

use PDO;

// CRUD for the watched term list.
class Term {
	// Every watched term, alphabetical. What TermMatcher loads at construction.
	public static function all(): array {
		$pdo = Database::connection();
		return $pdo->query('SELECT * FROM terms ORDER BY phrase ASC')->fetchAll(PDO::FETCH_ASSOC);
	}

	// Adds a term and returns whether it was inserted (false for blank or duplicate phrases). Invalid match_type/scope/collection_id fall back to their defaults.
	public static function add(
		string $phrase,
		string $matchType,
		string $scope,
		string $createdBy,
		int $collectionId = Collection::DEFAULT_ID
	): bool {
		$phrase = trim($phrase);
		if ($phrase === '') {
			return false;
		}
		$scope = in_array($scope, ['local', 'remote', 'both'], true) ? $scope : 'both';
		$collectionId = Collection::exists($collectionId) ? $collectionId : Collection::DEFAULT_ID;
		$pdo = Database::connection();
		$stmt = $pdo->prepare(
			'INSERT OR IGNORE INTO terms (phrase, match_type, scope, created_by, created_at, collection_id) VALUES (?, ?, ?, ?, ?, ?)'
		);
		$stmt->execute([
			$phrase,
			$matchType === 'substring' ? 'substring' : 'word',
			$scope,
			$createdBy,
			date('c'),
			$collectionId,
		]);
		return $stmt->rowCount() > 0;
	}

	// Updates a term in place. Same validation/fallback rules as add().
	public static function update(int $id, string $phrase, string $matchType, string $scope, int $collectionId): void {
		$phrase = trim($phrase);
		if ($phrase === '') {
			return;
		}
		$scope = in_array($scope, ['local', 'remote', 'both'], true) ? $scope : 'both';
		$collectionId = Collection::exists($collectionId) ? $collectionId : Collection::DEFAULT_ID;
		$pdo = Database::connection();
		$stmt = $pdo->prepare(
			'UPDATE OR IGNORE terms SET phrase = ?, match_type = ?, scope = ?, collection_id = ? WHERE id = ?'
		);
		$stmt->execute([$phrase, $matchType === 'substring' ? 'substring' : 'word', $scope, $collectionId, $id]);
	}

	// Removes a term.
	public static function delete(int $id): void {
		$pdo = Database::connection();
		$stmt = $pdo->prepare('DELETE FROM terms WHERE id = ?');
		$stmt->execute([$id]);
	}
}
