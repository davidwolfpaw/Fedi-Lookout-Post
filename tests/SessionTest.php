<?php
namespace MastodonTermWatch\Tests;

use MastodonTermWatch\Session;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

// ipInCidr() decides who can set X-Forwarded-Proto. Too loose allows spoofed HTTPS. Too strict causes redirect loops in production.
class SessionTest extends TestCase {
	private static ReflectionMethod $ipInCidr;

	public static function setUpBeforeClass(): void {
		self::$ipInCidr = new ReflectionMethod(Session::class, 'ipInCidr');
	}

	private function cidrMatches(string $ip, string $cidr): bool {
		return self::$ipInCidr->invoke(null, $ip, $cidr);
	}

	public function testExactIpv4MatchesItselfAsBareAddress(): void {
		$this->assertTrue($this->cidrMatches('10.0.0.1', '10.0.0.1'));
	}

	public function testDifferentIpv4DoesNotMatchBareAddress(): void {
		$this->assertFalse($this->cidrMatches('10.0.0.2', '10.0.0.1'));
	}

	public function testIpv4InsideCidrRangeMatches(): void {
		$this->assertTrue($this->cidrMatches('172.18.4.200', '172.18.0.0/16'));
	}

	public function testIpv4OutsideCidrRangeDoesNotMatch(): void {
		$this->assertFalse($this->cidrMatches('172.19.0.1', '172.18.0.0/16'));
	}

	public function testIpv4CidrOnNonByteAlignedBoundary(): void {
		// 192.168.1.0/22 covers 192.168.0.0-192.168.3.255.
		$this->assertTrue($this->cidrMatches('192.168.3.255', '192.168.0.0/22'));
		$this->assertFalse($this->cidrMatches('192.168.4.0', '192.168.0.0/22'));
	}

	public function testIpv6CidrMatches(): void {
		$this->assertTrue($this->cidrMatches('2001:db8::1', '2001:db8::/32'));
		$this->assertFalse($this->cidrMatches('2001:db9::1', '2001:db8::/32'));
	}

	public function testIpv4AddressNeverMatchesIpv6Cidr(): void {
		$this->assertFalse($this->cidrMatches('10.0.0.1', '::1/128'));
	}

	public function testGarbageInputNeverMatches(): void {
		$this->assertFalse($this->cidrMatches('not-an-ip', '10.0.0.0/8'));
		$this->assertFalse($this->cidrMatches('10.0.0.1', 'not-a-cidr'));
	}

	// A typo like "/" or "/abc" used to cast to /0, which trusts every address.
	public function testInvalidPrefixLengthNeverMatches(): void {
		foreach (['10.0.0.0/', '10.0.0.0/abc', '10.0.0.0/8x', '10.0.0.0/-1', '10.0.0.0/33'] as $cidr) {
			$this->assertFalse($this->cidrMatches('10.0.0.1', $cidr), $cidr);
		}
		$this->assertFalse($this->cidrMatches('::1', '::/129'));
	}

	public function testMaxPrefixLengthStillMatchesExactAddress(): void {
		$this->assertTrue($this->cidrMatches('10.0.0.1', '10.0.0.1/32'));
		$this->assertTrue($this->cidrMatches('::1', '::1/128'));
	}
}
