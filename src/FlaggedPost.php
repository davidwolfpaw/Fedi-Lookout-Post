<?php
namespace MastodonTermWatch;

use PDO;

// The review queue. Marking a post reviewed only updates this table, not Mastodon.
class FlaggedPost {
	// Queues a matched post. Returns the new row's id, or null if it was already queued.
	public static function upsert(array $data): ?int {
		$pdo = Database::connection();
		// Keyed on the Mastodon status id so repeat boosts don't add duplicate rows.
		$existing = $pdo->prepare('SELECT id FROM flagged_posts WHERE mastodon_status_id = ?');
		$existing->execute([$data['mastodon_status_id']]);
		if ($existing->fetch()) {
			return null;
		}

		$stmt = $pdo->prepare(
			'INSERT INTO flagged_posts (mastodon_status_id, account_acct, content_text, status_url, matched_terms, posted_at, flagged_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
		);
		$stmt->execute([
			$data['mastodon_status_id'],
			$data['account_acct'],
			$data['content_text'],
			$data['status_url'],
			json_encode($data['matched_terms']),
			$data['posted_at'],
			date('c'),
		]);
		return (int) $pdo->lastInsertId();
	}

	// A page of not-yet-reviewed posts, newest first.
	public static function listPending(int $limit = 50, int $offset = 0): array {
		$pdo = Database::connection();
		$stmt = $pdo->prepare(
			'SELECT * FROM flagged_posts WHERE reviewed_at IS NULL ORDER BY flagged_at DESC LIMIT ? OFFSET ?'
		);
		$stmt->bindValue(1, $limit, PDO::PARAM_INT);
		$stmt->bindValue(2, $offset, PDO::PARAM_INT);
		$stmt->execute();
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}

	// A page of already-reviewed posts, most recently reviewed first.
	public static function listReviewed(int $limit = 50, int $offset = 0): array {
		$pdo = Database::connection();
		$stmt = $pdo->prepare(
			'SELECT * FROM flagged_posts WHERE reviewed_at IS NOT NULL ORDER BY reviewed_at DESC LIMIT ? OFFSET ?'
		);
		$stmt->bindValue(1, $limit, PDO::PARAM_INT);
		$stmt->bindValue(2, $offset, PDO::PARAM_INT);
		$stmt->execute();
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}

	// Total not-yet-reviewed posts for pagination.
	public static function countPending(): int {
		$pdo = Database::connection();
		return (int) $pdo->query('SELECT COUNT(*) FROM flagged_posts WHERE reviewed_at IS NULL')->fetchColumn();
	}

	// Total already-reviewed posts for pagination.
	public static function countReviewed(): int {
		$pdo = Database::connection();
		return (int) $pdo->query('SELECT COUNT(*) FROM flagged_posts WHERE reviewed_at IS NOT NULL')->fetchColumn();
	}

	// Marks a single post reviewed.
	public static function markReviewed(int $id, string $reviewedBy): void {
		$pdo = Database::connection();
		$stmt = $pdo->prepare('UPDATE flagged_posts SET reviewed_by = ?, reviewed_at = ? WHERE id = ?');
		$stmt->execute([$reviewedBy, date('c'), $id]);
	}

	// Marks the given posts reviewed. Skips any already reviewed.
	public static function markManyReviewed(array $ids, string $reviewedBy): void {
		if ($ids === []) {
			return;
		}
		$pdo = Database::connection();
		$placeholders = implode(',', array_fill(0, count($ids), '?'));
		$stmt = $pdo->prepare(
			"UPDATE flagged_posts SET reviewed_by = ?, reviewed_at = ? WHERE id IN ({$placeholders}) AND reviewed_at IS NULL"
		);
		$stmt->execute([$reviewedBy, date('c'), ...$ids]);
	}

	// Marks every currently-pending post reviewed in one statement.
	public static function markAllPendingReviewed(string $reviewedBy): void {
		$pdo = Database::connection();
		$stmt = $pdo->prepare('UPDATE flagged_posts SET reviewed_by = ?, reviewed_at = ? WHERE reviewed_at IS NULL');
		$stmt->execute([$reviewedBy, date('c')]);
	}
}
