<?php
namespace MastodonTermWatch\Tests;

use MastodonTermWatch\Csrf;
use PHPUnit\Framework\TestCase;

class CsrfTest extends TestCase {
	public function testTokenVerifiesAgainstItself(): void {
		$token = Csrf::token();

		$this->assertTrue(Csrf::verify($token));
	}

	public function testWrongTokenFailsVerification(): void {
		Csrf::token();

		$this->assertFalse(Csrf::verify('not-the-right-token'));
	}

	public function testNullTokenFailsVerification(): void {
		Csrf::token();

		$this->assertFalse(Csrf::verify(null));
	}

	public function testTokenIsStableWithinASession(): void {
		$first = Csrf::token();
		$second = Csrf::token();

		$this->assertSame($first, $second);
	}
}
