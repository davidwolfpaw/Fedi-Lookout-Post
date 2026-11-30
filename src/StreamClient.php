<?php
namespace MastodonTermWatch;

// Reads Mastodon's streaming API over a long-lived cURL connection.
class StreamClient {
	private string $buffer = '';
	private string $eventType = '';
	private string $eventData = '';

	public function __construct(
		private readonly string $instanceUrl,
		private readonly string $accessToken,
		private readonly string $streamPath
	) {
	}

	// Blocks for the lifetime of one connection, calling $onStatus for every update event with the decoded status array.
	public function listen(callable $onStatus, ?callable $onHeartbeat = null): void {
		$this->buffer = '';
		$this->eventType = '';
		$this->eventData = '';

		$curl = curl_init($this->instanceUrl . $this->streamPath);
		curl_setopt_array($curl, [
			CURLOPT_HTTPHEADER => [
				'Authorization: Bearer ' . $this->accessToken,
				'Accept: text/event-stream',
			],
			CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use ($onStatus, $onHeartbeat): int {
				if ($onHeartbeat !== null) {
					$onHeartbeat();
				}
				$this->consumeChunk($chunk, $onStatus);
				return strlen($chunk);
			},
			CURLOPT_TIMEOUT => 0,
			CURLOPT_CONNECTTIMEOUT => 15,
		]);

		curl_exec($curl);
		$error = curl_error($curl);

		if ($error !== '') {
			error_log("StreamClient: connection error: {$error}");
		}
	}

	// Splits a raw chunk into lines and handles each.
	private function consumeChunk(string $chunk, callable $onStatus): void {
		$this->buffer .= $chunk;

		while (($pos = strpos($this->buffer, "\n")) !== false) {
			$line = substr($this->buffer, 0, $pos);
			$this->buffer = substr($this->buffer, $pos + 1);
			$this->handleLine(rtrim($line, "\r"), $onStatus);
		}
	}

	// Handles one line of the event stream.
	private function handleLine(string $line, callable $onStatus): void {
		if ($line === '') {
			if ($this->eventType === 'update' && $this->eventData !== '') {
				$status = json_decode($this->eventData, true);
				if (is_array($status)) {
					$onStatus($status);
				}
			}
			$this->eventType = '';
			$this->eventData = '';
			return;
		}

		if (str_starts_with($line, 'event:')) {
			$this->eventType = trim(substr($line, strlen('event:')));
		} elseif (str_starts_with($line, 'data:')) {
			$this->eventData .= trim(substr($line, strlen('data:')));
		}
	}
}
