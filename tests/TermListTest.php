<?php
namespace MastodonTermWatch\Tests;

use InvalidArgumentException;
use MastodonTermWatch\Collection;
use MastodonTermWatch\Database;
use MastodonTermWatch\Term;
use MastodonTermWatch\TermList;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TermListTest extends TestCase {
	protected function setUp(): void {
		$pdo = Database::connection();
		$pdo->exec('DELETE FROM terms');
		$pdo->exec('DELETE FROM collections WHERE id != ' . Collection::DEFAULT_ID);
		$pdo->exec("UPDATE collections SET match_type = 'word', scope = 'both' WHERE id = " . Collection::DEFAULT_ID);
	}

	// Phrase/match_type/scope/watch for every stored term, sorted by phrase.
	private function storedTerms(): array {
		$names = array_column(Collection::all(), 'name', 'id');
		$rows = [];
		foreach (Term::all() as $term) {
			$rows[] = [
				'phrase' => $term['phrase'],
				'match_type' => $term['match_type'],
				'scope' => $term['scope'],
				'watch' => $names[(int) $term['collection_id']]
			];
		}
		return $rows;
	}

	private function seed(): void {
		Collection::create('Slurs');
		$slursId = Collection::idByName('Slurs');
		Term::add('badword', 'word', 'both', 'tester');
		Term::add('nastyphrase here', 'substring', 'local', 'tester', $slursId);
		Term::add('comma, "quoted"', 'word', 'remote', 'tester', $slursId);
	}

	public static function structuredFormats(): array {
		return [
			'csv' => ['csv', false],
			'json' => ['json', false],
			'csv encoded' => ['csv', true],
			'json encoded' => ['json', true]
		];
	}

	#[DataProvider('structuredFormats')]
	public function testStructuredFormatsRoundTrip(string $format, bool $encode): void {
		$this->seed();
		$before = $this->storedTerms();
		$exported = TermList::export($format, null, $encode);

		$this->setUp();
		$result = TermList::import($exported, Collection::DEFAULT_ID, 'tester');

		$this->assertSame(['added' => 3, 'skipped' => 0], $result);
		$this->assertSame($before, $this->storedTerms());
	}

	public function testTextExportIsOnePhrasePerLine(): void {
		$this->seed();

		$this->assertSame("badword\ncomma, \"quoted\"\nnastyphrase here\n", TermList::export('text', null, false));
	}

	public function testStructuredExportsNameTheWatchListColumn(): void {
		$this->seed();

		$this->assertStringStartsWith("phrase,match_type,scope,watch_list\n", TermList::export('csv', null, false));
		$json = json_decode(TermList::export('json', null, false), true);
		$this->assertSame(['phrase', 'match_type', 'scope', 'watch_list'], array_keys($json['terms'][0]));
	}

	public function testExportCanBeLimitedToOneWatch(): void {
		$this->seed();

		$this->assertSame("badword\n", TermList::export('text', Collection::DEFAULT_ID, false));
	}

	public function testEncodedExportContainsNoPlainPhrases(): void {
		$this->seed();

		foreach (['csv', 'json', 'text'] as $format) {
			$exported = TermList::export($format, null, true);
			$this->assertStringStartsWith(TermList::ENCODED_MARKER . "\n", $exported);
			foreach (['badword', 'nastyphrase', 'quoted', 'Slurs'] as $plain) {
				$this->assertStringNotContainsStringIgnoringCase($plain, $exported);
			}
		}
	}

	public function testTextImportSkipsBlankLinesAndCommentsAndUsesFallbackWatchDefaults(): void {
		Collection::create('Mods');
		$modsId = Collection::idByName('Mods');
		Collection::update($modsId, 'Mods', 'substring', 'local');

		$result = TermList::import("\xEF\xBB\xBF# a comment\n\n  alpha  \r\nbeta\n", $modsId, 'tester');

		$this->assertSame(['added' => 2, 'skipped' => 0], $result);
		$this->assertSame([
			['phrase' => 'alpha', 'match_type' => 'substring', 'scope' => 'local', 'watch' => 'Mods'],
			['phrase' => 'beta', 'match_type' => 'substring', 'scope' => 'local', 'watch' => 'Mods']
		], $this->storedTerms());
	}

	public function testEncodedTextImportIsDetected(): void {
		$encoded = TermList::ENCODED_MARKER . "\n" . base64_encode("alpha\nbeta\n");

		TermList::import($encoded, Collection::DEFAULT_ID, 'tester');

		$this->assertSame(['alpha', 'beta'], array_column(Term::all(), 'phrase'));
	}

	public function testCsvImportCreatesMissingWatchAndFallsBackOnInvalidValues(): void {
		$csv = "phrase,match_type,scope,watch\nalpha,bogus,nowhere,New Watch\nbeta,,,\n";

		TermList::import($csv, Collection::DEFAULT_ID, 'tester');

		$this->assertSame([
			['phrase' => 'alpha', 'match_type' => 'word', 'scope' => 'both', 'watch' => 'New Watch'],
			['phrase' => 'beta', 'match_type' => 'word', 'scope' => 'both', 'watch' => 'Default']
		], $this->storedTerms());
	}

	public function testCsvImportAcceptsWatchListColumn(): void {
		$csv = "phrase,match_type,scope,watch_list\nalpha,,,Staff\n";

		TermList::import($csv, Collection::DEFAULT_ID, 'tester');

		$this->assertSame('Staff', $this->storedTerms()[0]['watch']);
	}

	public function testJsonImportAcceptsWatchListKey(): void {
		TermList::import('[{"phrase": "alpha", "watch_list": "Staff"}]', Collection::DEFAULT_ID, 'tester');

		$this->assertSame('Staff', $this->storedTerms()[0]['watch']);
	}

	public function testJsonImportAcceptsPlainListOfStrings(): void {
		TermList::import('["alpha", "beta"]', Collection::DEFAULT_ID, 'tester');

		$this->assertSame(['alpha', 'beta'], array_column(Term::all(), 'phrase'));
	}

	public function testDuplicatesAreSkippedAndCounted(): void {
		Term::add('Alpha', 'word', 'both', 'tester');

		$result = TermList::import("alpha\nbeta\nbeta\n", Collection::DEFAULT_ID, 'tester');

		$this->assertSame(['added' => 1, 'skipped' => 2], $result);
	}

	public static function invalidImports(): array {
		return [
			'malformed json' => ['{"terms": ['],
			'json without terms' => ['{"nope": 1}'],
			'empty' => ["  \n# only a comment\n"],
			'bad encoding' => [TermList::ENCODED_MARKER . "\n!!!not base64!!!"]
		];
	}

	#[DataProvider('invalidImports')]
	public function testInvalidImportIsRejectedAndChangesNothing(string $contents): void {
		Term::add('existing', 'word', 'both', 'tester');

		try {
			TermList::import($contents, Collection::DEFAULT_ID, 'tester');
			$this->fail('Expected InvalidArgumentException');
		} catch (InvalidArgumentException) {
			$this->assertSame(['existing'], array_column(Term::all(), 'phrase'));
		}
	}

	public function testTermAddReportsWhetherItInserted(): void {
		$this->assertTrue(Term::add('alpha', 'word', 'both', 'tester'));
		$this->assertFalse(Term::add('ALPHA', 'word', 'both', 'tester'));
		$this->assertFalse(Term::add('   ', 'word', 'both', 'tester'));
	}
}
