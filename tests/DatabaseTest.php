<?php
namespace MastodonTermWatch\Tests;

use MastodonTermWatch\Database;
use MastodonTermWatch\Term;
use PDO;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

// Runs migrate() against an empty SQLite file per test.
class DatabaseTest extends TestCase {
	private ReflectionProperty $pdoProperty;
	private ?PDO $originalPdo;
	private string $originalDbPath;
	private string $freshDbPath;

	protected function setUp(): void {
		$this->pdoProperty = new ReflectionProperty(Database::class, 'pdo');
		$this->originalPdo = $this->pdoProperty->getValue();
		$this->originalDbPath = (string) getenv('DB_PATH');

		$this->freshDbPath = sys_get_temp_dir() . '/mtw-fresh-' . bin2hex(random_bytes(6)) . '.sqlite';
		putenv('DB_PATH=' . $this->freshDbPath);
		$this->pdoProperty->setValue(null, null);
	}

	protected function tearDown(): void {
		$this->pdoProperty->setValue(null, $this->originalPdo);
		putenv('DB_PATH=' . $this->originalDbPath);
		foreach ([$this->freshDbPath, $this->freshDbPath . '-shm', $this->freshDbPath . '-wal'] as $file) {
			if (is_file($file)) {
				unlink($file);
			}
		}
	}

	public function testFreshInstallMigratesWithForeignKeysEnabled(): void {
		Database::connection()->exec('PRAGMA foreign_keys = ON');
		Database::migrate();

		$columns = Database::connection()->query('PRAGMA table_info(terms)')->fetchAll(PDO::FETCH_COLUMN, 1);
		$this->assertContains('scope', $columns);
		$this->assertContains('collection_id', $columns);
	}

	public function testDefaultCollectionTimestampIsIso8601(): void {
		Database::migrate();

		$createdAt = Database::connection()->query('SELECT created_at FROM collections WHERE id = 1')->fetchColumn();
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $createdAt);
	}

	public function testPhraseUniquenessIgnoresCase(): void {
		Database::migrate();
		Term::add('Foo', 'word', 'both', 'tester');
		Term::add('foo', 'word', 'both', 'tester');

		$this->assertSame(['Foo'], array_column(Term::all(), 'phrase'));
	}
}
