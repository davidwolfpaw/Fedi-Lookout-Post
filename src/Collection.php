<?php
namespace MastodonTermWatch;

use PDO;

// A named group of terms with shared default match settings. Default (id 1) always exists and can't be deleted.
class Collection {
	public const DEFAULT_ID = 1;

	// All collections, Default first then alphabetical.
	public static function all(): array {
		$pdo = Database::connection();
		return $pdo->query(
			'SELECT * FROM collections ORDER BY (id = ' . self::DEFAULT_ID . ') DESC, name ASC'
		)->fetchAll(PDO::FETCH_ASSOC);
	}

	// Whether a collection with this id exists.
	public static function exists(int $id): bool {
		$pdo = Database::connection();
		$stmt = $pdo->prepare('SELECT 1 FROM collections WHERE id = ?');
		$stmt->execute([$id]);
		return (bool) $stmt->fetchColumn();
	}

	// One collection row by id, or null if it doesn't exist.
	public static function find(int $id): ?array {
		$pdo = Database::connection();
		$stmt = $pdo->prepare('SELECT * FROM collections WHERE id = ?');
		$stmt->execute([$id]);
		$row = $stmt->fetch(PDO::FETCH_ASSOC);
		return $row === false ? null : $row;
	}

	// Id of the collection with this exact name, or null if none.
	public static function idByName(string $name): ?int {
		$pdo = Database::connection();
		$stmt = $pdo->prepare('SELECT id FROM collections WHERE name = ?');
		$stmt->execute([trim($name)]);
		$id = $stmt->fetchColumn();
		return $id === false ? null : (int) $id;
	}

	// Creates a new collection with default match_type/scope ('word'/'both').
	public static function create(string $name): void {
		$name = trim($name);
		if ($name === '') {
			return;
		}
		$pdo = Database::connection();
		$stmt = $pdo->prepare(
			'INSERT OR IGNORE INTO collections (name, match_type, scope, created_at) VALUES (?, ?, ?, ?)'
		);
		$stmt->execute([$name, 'word', 'both', date('c')]);
	}

	// Collection-level update applies to all its terms at once.
	public static function update(int $id, string $name, string $matchType, string $scope): void {
		$name = trim($name);
		if ($name === '') {
			return;
		}
		$matchType = $matchType === 'substring' ? 'substring' : 'word';
		$scope = in_array($scope, ['local', 'remote', 'both'], true) ? $scope : 'both';

		$pdo = Database::connection();
		$pdo->beginTransaction();
		$stmt = $pdo->prepare('UPDATE collections SET name = ?, match_type = ?, scope = ? WHERE id = ?');
		$stmt->execute([$name, $matchType, $scope, $id]);
		$stmt = $pdo->prepare('UPDATE terms SET match_type = ?, scope = ? WHERE collection_id = ?');
		$stmt->execute([$matchType, $scope, $id]);
		$pdo->commit();
	}

	// Deletes a collection, reassigning its terms to the default collection.
	public static function delete(int $id): void {
		if ($id === self::DEFAULT_ID) {
			return;
		}
		$pdo = Database::connection();
		$pdo->beginTransaction();
		$stmt = $pdo->prepare('UPDATE terms SET collection_id = ? WHERE collection_id = ?');
		$stmt->execute([self::DEFAULT_ID, $id]);
		$stmt = $pdo->prepare('DELETE FROM collections WHERE id = ?');
		$stmt->execute([$id]);
		$pdo->commit();
	}
}
