<?php
namespace MastodonTermWatch\Tests;

use MastodonTermWatch\Config;
use PHPUnit\Framework\TestCase;

class ConfigUrlTest extends TestCase {
	protected function tearDown(): void {
		putenv('BASE_PATH');
	}

	public function testNoBasePathLeavesPathUnchanged(): void {
		putenv('BASE_PATH');

		$this->assertSame('/terms.php', Config::url('/terms.php'));
	}

	public function testBasePathIsPrefixed(): void {
		putenv('BASE_PATH=/term-watch');

		$this->assertSame('/term-watch/terms.php', Config::url('/terms.php'));
	}

	public function testBasePathSlashesAreNormalized(): void {
		putenv('BASE_PATH=term-watch/');

		$this->assertSame('/term-watch/index.php?view=reviewed', Config::url('/index.php?view=reviewed'));
	}

	public function testBasePathRootIsTreatedAsNone(): void {
		putenv('BASE_PATH=/');

		$this->assertSame('/login.php', Config::url('/login.php'));
	}

	public function testCookiePathUsesBasePath(): void {
		putenv('BASE_PATH=/term-watch');

		$this->assertSame('/term-watch/', Config::url('/'));
	}
}
