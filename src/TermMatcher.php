<?php
namespace MastodonTermWatch;

// Matches post text against the admin-maintained term list.
class TermMatcher {
	private readonly array $terms;

	// Builds the current term list.
	public function __construct() {
		$this->terms = array_map(
			static fn (array $term) => [
				'phrase' => $term['phrase'],
				'match_type' => $term['match_type'],
				'scope' => $term['scope'] ?? 'both',
			],
			Term::all()
		);
	}

	// Returns the phrases that match, or an empty array if none do.
	public function match(string $text, bool $isRemote = false): array {
		$matched = [];
		foreach ($this->terms as $term) {
			if (!$this->appliesTo($term['scope'], $isRemote)) {
				continue;
			}
			if ($this->matches($text, $term['phrase'], $term['match_type'])) {
				$matched[] = $term['phrase'];
			}
		}
		return $matched;
	}

	// Whether a term's scope ('both'/'local'/'remote') covers this post's account.
	private function appliesTo(string $scope, bool $isRemote): bool {
		return $scope === 'both'
			|| ($scope === 'remote' && $isRemote)
			|| ($scope === 'local' && !$isRemote);
	}

	// Whether $phrase appears in $text.
	private function matches(string $text, string $phrase, string $matchType): bool {
		$quoted = preg_quote($phrase, '/');

		// 'word' mode avoids matching inside unrelated words ("ass" should not match "class").
		$pattern = $matchType === 'word'
			? '/(?<![\p{L}\p{N}])' . $quoted . '(?![\p{L}\p{N}])/iu'
			: '/' . $quoted . '/iu';

		return (bool) @preg_match($pattern, $text);
	}
}
