<?php
namespace MastodonTermWatch\Tests;

use MastodonTermWatch\Database;
use MastodonTermWatch\Term;
use MastodonTermWatch\TermMatcher;
use PHPUnit\Framework\TestCase;

class TermMatcherTest extends TestCase {
	protected function setUp(): void {
		Database::connection()->exec('DELETE FROM terms');
	}

	public function testWholeWordModeDoesNotMatchInsideAnotherWord(): void {
		Term::add('ass', 'word', 'both', 'tester');
		$matcher = new TermMatcher();

		$this->assertSame([], $matcher->match('what a classy move'));
		$this->assertSame(['ass'], $matcher->match('kick ass energy'));
	}

	public function testSubstringModeMatchesInsideAnotherWord(): void {
		Term::add('ass', 'substring', 'both', 'tester');
		$matcher = new TermMatcher();

		$this->assertSame(['ass'], $matcher->match('what a classy move'));
	}

	public function testMatchIsCaseInsensitive(): void {
		Term::add('spam', 'word', 'both', 'tester');
		$matcher = new TermMatcher();

		$this->assertSame(['spam'], $matcher->match('this is SPAM content'));
	}

	public function testScopeLocalOnlyAppliesToLocalAccounts(): void {
		Term::add('watchword', 'word', 'local', 'tester');
		$matcher = new TermMatcher();

		$this->assertSame(['watchword'], $matcher->match('a post with watchword', false));
		$this->assertSame([], $matcher->match('a post with watchword', true));
	}

	public function testScopeRemoteOnlyAppliesToRemoteAccounts(): void {
		Term::add('watchword', 'word', 'remote', 'tester');
		$matcher = new TermMatcher();

		$this->assertSame([], $matcher->match('a post with watchword', false));
		$this->assertSame(['watchword'], $matcher->match('a post with watchword', true));
	}

	public function testMultipleTermsCanMatchTheSamePost(): void {
		Term::add('foo', 'word', 'both', 'tester');
		Term::add('bar', 'word', 'both', 'tester');
		$matcher = new TermMatcher();

		// Term::all() sorts by phrase, so compare matches as sets.
		$this->assertEqualsCanonicalizing(['foo', 'bar'], $matcher->match('foo and bar together'));
	}

	public function testNoTermsMatchesNothing(): void {
		$matcher = new TermMatcher();

		$this->assertSame([], $matcher->match('completely unrelated text'));
	}
}
