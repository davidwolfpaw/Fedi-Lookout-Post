<?php
namespace MastodonTermWatch;

// Session lifecycle and the hardened cookie settings this app starts its session with.
class Session {
	// Starts the session with hardened cookie params, if one isn't already active.
	public static function start(): void {
		if (session_status() === PHP_SESSION_ACTIVE) {
			return;
		}
		session_set_cookie_params([
			'lifetime' => 0,
			'path' => Config::url('/'),
			'secure' => self::isHttps(),
			'httponly' => true,
			'samesite' => 'Strict',
		]);
		session_start();
	}

	// Rotates the session id.
	public static function regenerate(): void {
		session_regenerate_id(true);
	}

	// Whether the request came in over HTTPS. Behind a proxy, trusts X-Forwarded-Proto only from TRUSTED_PROXIES, since clients can fake it.
	public static function isHttps(): bool {
		if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
			return true;
		}
		if (!self::requestFromTrustedProxy()) {
			return false;
		}
		return ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
	}

	// Whether REMOTE_ADDR matches one of Config::trustedProxies().
	private static function requestFromTrustedProxy(): bool {
		$remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
		if ($remoteAddr === '') {
			return false;
		}
		foreach (Config::trustedProxies() as $cidr) {
			if (self::ipInCidr($remoteAddr, $cidr)) {
				return true;
			}
		}
		return false;
	}

	// Whether $ip is inside $cidr (like 10.0.0.0/8) or equals a bare address. Works for IPv4 and IPv6.
	private static function ipInCidr(string $ip, string $cidr): bool {
		[$subnet, $prefixLength] = str_contains($cidr, '/') ? explode('/', $cidr, 2) : [$cidr, null];

		$ipBinary = @inet_pton($ip);
		$subnetBinary = @inet_pton($subnet);
		if ($ipBinary === false || $subnetBinary === false || strlen($ipBinary) !== strlen($subnetBinary)) {
			return false;
		}
		if ($prefixLength === null) {
			return $ipBinary === $subnetBinary;
		}

		// Reject typos like "/" or "/abc", which would cast to /0 and trust every address.
		if (!ctype_digit($prefixLength) || (int) $prefixLength > strlen($subnetBinary) * 8) {
			return false;
		}

		$bits = (int) $prefixLength;
		$fullBytes = intdiv($bits, 8);
		if ($fullBytes > 0 && substr($ipBinary, 0, $fullBytes) !== substr($subnetBinary, 0, $fullBytes)) {
			return false;
		}

		$remainderBits = $bits % 8;
		if ($remainderBits === 0) {
			return true;
		}
		$mask = chr((0xFF << (8 - $remainderBits)) & 0xFF);
		return (substr($ipBinary, $fullBytes, 1) & $mask) === (substr($subnetBinary, $fullBytes, 1) & $mask);
	}
}
