<?php
namespace MastodonTermWatch;

use InvalidArgumentException;
use JsonException;
use Throwable;

// Exports the term list as CSV, Text or JSON (optionally encoded), and imports any of those without being told which.
// Encoding is base64 behind a marker line, so a shared list of slurs doesn't trip other filters. It is not encryption.
class TermList {
	public const FORMATS = ['csv', 'json', 'text'];
	public const ENCODED_MARKER = 'fedi-lookout-post:encoded:v1';
	private const CSV_COLUMNS = ['phrase', 'match_type', 'scope', 'watch_list'];

	// Every term (or one watch's terms) in the given format.
	public static function export(string $format, ?int $collectionId, bool $encode): string {
		if (!in_array($format, self::FORMATS, true)) {
			throw new InvalidArgumentException('Unknown export format.');
		}

		$rows = self::rows($collectionId);
		$contents = match ($format) {
			'csv' => self::toCsv($rows),
			'json' => json_encode(
				['format' => 'fedi-lookout-post', 'version' => 1, 'terms' => $rows],
				JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
			) . "\n",
			'text' => $rows === [] ? '' : implode("\n", array_column($rows, 'phrase')) . "\n"
		};

		return $encode ? self::ENCODED_MARKER . "\n" . chunk_split(base64_encode($contents), 76, "\n") : $contents;
	}

	// Adds every term in $contents in one transaction. Terms with no watch go into $fallbackCollectionId.
	// Throws InvalidArgumentException (and writes nothing) if the contents can't be read or hold no terms.
	public static function import(string $contents, int $fallbackCollectionId, string $createdBy): array {
		$rows = self::parse($contents);
		if (!Collection::exists($fallbackCollectionId)) {
			$fallbackCollectionId = Collection::DEFAULT_ID;
		}

		$added = 0;
		$skipped = 0;
		$collections = [];
		$pdo = Database::connection();
		$pdo->beginTransaction();
		try {
			foreach ($rows as $row) {
				$collectionId = $fallbackCollectionId;
				if ($row['watch'] !== null && trim($row['watch']) !== '') {
					$collectionId = Collection::idByName($row['watch']);
					if ($collectionId === null) {
						Collection::create($row['watch']);
						$collectionId = (int) Collection::idByName($row['watch']);
					}
				}
				$collections[$collectionId] ??= Collection::find($collectionId);

				// Blank values take the watch's defaults; anything else goes through Term::add's own validation.
				$inserted = Term::add(
					$row['phrase'],
					($row['match_type'] ?? '') !== '' ? $row['match_type'] : $collections[$collectionId]['match_type'],
					($row['scope'] ?? '') !== '' ? $row['scope'] : $collections[$collectionId]['scope'],
					$createdBy,
					$collectionId
				);
				$inserted ? $added++ : $skipped++;
			}
			$pdo->commit();
		} catch (Throwable $e) {
			$pdo->rollBack();
			throw $e;
		}

		return ['added' => $added, 'skipped' => $skipped];
	}

	// Rows of phrase/match_type/scope/watch, detecting encoded, JSON, CSV or Text.
	private static function parse(string $contents): array {
		$contents = self::stripBom($contents);

		if (str_starts_with($contents, self::ENCODED_MARKER)) {
			$decoded = base64_decode((string) preg_replace('/\s+/', '', substr($contents, strlen(self::ENCODED_MARKER))), true);
			if ($decoded === false) {
				throw new InvalidArgumentException('The encoded list could not be decoded.');
			}
			$contents = self::stripBom($decoded);
		}

		$trimmed = ltrim($contents);
		$firstLine = strtolower(trim(strtok($trimmed, "\r\n") ?: ''));

		if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
			$rows = self::fromJson($trimmed);
		} elseif ($firstLine === 'phrase' || str_starts_with($firstLine, 'phrase,')) {
			$rows = self::fromCsv($trimmed);
		} else {
			$rows = self::fromText($contents);
		}

		$rows = array_values(array_filter($rows, fn (array $row): bool => trim($row['phrase']) !== ''));
		if ($rows === []) {
			throw new InvalidArgumentException('No terms were found in that file.');
		}
		return $rows;
	}

	private static function fromJson(string $contents): array {
		try {
			$data = json_decode($contents, true, 32, JSON_THROW_ON_ERROR);
		} catch (JsonException) {
			throw new InvalidArgumentException('That JSON file could not be read.');
		}

		if (is_array($data) && array_is_list($data)) {
			$items = $data;
		} elseif (is_array($data) && isset($data['terms']) && is_array($data['terms'])) {
			$items = $data['terms'];
		} else {
			throw new InvalidArgumentException('That JSON file has no list of terms.');
		}

		$rows = [];
		foreach ($items as $item) {
			if (is_string($item)) {
				$rows[] = self::row($item);
			} elseif (is_array($item) && is_string($item['phrase'] ?? null)) {
				$rows[] = self::row($item['phrase'], $item['match_type'] ?? null, $item['scope'] ?? null, self::watchName($item));
			}
		}
		return $rows;
	}

	private static function fromCsv(string $contents): array {
		$handle = fopen('php://temp', 'r+');
		fwrite($handle, $contents);
		rewind($handle);

		$header = array_map(fn ($cell): string => strtolower(trim((string) $cell)), fgetcsv($handle, null, ',', '"', '') ?: []);
		$rows = [];
		while (($cells = fgetcsv($handle, null, ',', '"', '')) !== false) {
			$cells = array_pad($cells, count($header), null);
			$record = array_combine($header, array_slice($cells, 0, count($header)));
			$rows[] = self::row(
				(string) ($record['phrase'] ?? ''),
				$record['match_type'] ?? null,
				$record['scope'] ?? null,
				self::watchName($record)
			);
		}
		fclose($handle);
		return $rows;
	}

	// Exports write "watch_list" to match the UI, but files exported before the rename (and
	// hand-made ones) say "watch". Accept both so those terms don't silently land in the fallback list.
	private static function watchName(array $record): mixed {
		return $record['watch_list'] ?? $record['watch'] ?? null;
	}

	// One phrase per line; blank lines and lines starting with # are skipped.
	private static function fromText(string $contents): array {
		$rows = [];
		foreach (preg_split('/\r\n|\n|\r/', $contents) as $line) {
			$line = trim($line);
			if ($line !== '' && !str_starts_with($line, '#')) {
				$rows[] = self::row($line);
			}
		}
		return $rows;
	}

	private static function toCsv(array $rows): string {
		$handle = fopen('php://temp', 'r+');
		fputcsv($handle, self::CSV_COLUMNS, ',', '"', '', "\n");
		foreach ($rows as $row) {
			fputcsv($handle, array_values($row), ',', '"', '', "\n");
		}
		rewind($handle);
		$csv = (string) stream_get_contents($handle);
		fclose($handle);
		return $csv;
	}

	// Stored terms as export rows, alphabetical, optionally for one watch only.
	private static function rows(?int $collectionId): array {
		$names = array_column(Collection::all(), 'name', 'id');
		$rows = [];
		foreach (Term::all() as $term) {
			$termCollectionId = (int) ($term['collection_id'] ?? Collection::DEFAULT_ID);
			if ($collectionId !== null && $termCollectionId !== $collectionId) {
				continue;
			}
			$rows[] = [
				'phrase' => $term['phrase'],
				'match_type' => $term['match_type'],
				'scope' => $term['scope'] ?? 'both',
				'watch_list' => $names[$termCollectionId] ?? $names[Collection::DEFAULT_ID]
			];
		}
		return $rows;
	}

	private static function row(string $phrase, mixed $matchType = null, mixed $scope = null, mixed $watch = null): array {
		return [
			'phrase' => trim($phrase),
			'match_type' => is_string($matchType) ? trim($matchType) : null,
			'scope' => is_string($scope) ? trim($scope) : null,
			'watch' => is_string($watch) ? trim($watch) : null
		];
	}

	private static function stripBom(string $contents): string {
		return str_starts_with($contents, "\xEF\xBB\xBF") ? substr($contents, 3) : $contents;
	}
}
