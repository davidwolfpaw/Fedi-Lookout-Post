<?php
namespace MastodonTermWatch;

use DateTime;
use DateTimeZone;
use Exception;

// Shows stored timestamps in the admin's timezone and format. Display only.
class DateFormatter {
	public static function format(?string $iso): string {
		if ($iso === null || $iso === '') {
			return '';
		}
		try {
			$dt = new DateTime($iso);
			$dt->setTimezone(new DateTimeZone(Config::displayTimezone()));
			return $dt->format(Config::dateFormat());
		} catch (Exception $e) {
			return $iso;
		}
	}
}
