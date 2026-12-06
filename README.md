# Fedi Lookout Post

Fedi Lookout Post is a small, self-hosted tool that watches a Mastodon instance's post stream for admin-defined words/phrases and lists matching posts as sightings for a human moderator to review. It takes **no moderation action itself**. No reports are created, modified, or removed by this tool, ever. It only reads posts and writes to its own local queue.

This tool can **only see public posts that federate to the instance** that is hosting this.

![Fedi Lookout Post sightings page showing flagged posts with matched terms, content, post links and log buttons. Account names and links are blurred.](docs/queue-screenshot.png)

![Fedi Lookout Post logged page showing sightings that have been logged, with who logged each. Account names, links and one personal post are blurred.](docs/logged-screenshot.png)

![Fedi Lookout Post terms page showing watch lists (groups of terms), each with an add-term form defaulting to the watch list's match type and check, and a table of its terms.](docs/terms-screenshot.png)

## How it works

- **`cli/stream.php`** connects to Mastodon's streaming API and holds the connection open, reconnecting automatically if it drops. For every new post it decodes, it strips HTML and checks the text against the term list.
- A match inserts a row into the local `flagged_posts` queue - it does not touch Mastodon in any way.
- **`public/index.php`** (Sightings) shows flagged posts to signed-in admins/mods, with a link to open the real post in Mastodon. Sightings can be logged one at a time, a page at a time, or all at once, and logged ones move to the Logged view. Logging a sighting is local only. It is not a moderation action.
- **`public/terms.php`** (Terms) lets admins add/remove terms, each either "whole word" (won't match substrings inside unrelated words) or "substring". Each term also has a scope - local accounts only, remote accounts only, or both. Terms are grouped into watch lists (stored as collections), and editing a watch list's match type/scope applies it to every term in that watch list at once. Phrases are unique regardless of case.
- Timestamps are stored as ISO 8601 UTC and shown in the admin UI using `DISPLAY_TIMEZONE` and `DATE_FORMAT`.

## Setup

1. Copy `.env.example` to `.env` and fill in:
   - `MASTODON_INSTANCE_URL` and `MASTODON_ACCESS_TOKEN` - the token only needs `read:statuses` scope. There is no admin token here, because this tool has no write path to Mastodon at all.
   - `STREAM_PATH` - defaults to `/api/v1/streaming/public/local` (posts from accounts on this instance). Use `/api/v1/streaming/public` to also include remote posts federated into your instance's timelines.
   - `ADMIN_USERS` for the review UI - one or more `user:hash` pairs, comma-separated. Generate each hash with:
     ```
     php -r 'echo str_replace("$", "$$", password_hash("your-password", PASSWORD_BCRYPT)), "\n";'
     ```
   - `APP_ENV` - `development` or `production` (see below).
   - `DISPLAY_TIMEZONE` and `DATE_FORMAT` - how dates appear in the admin UI. Any PHP timezone identifier (e.g. `America/New_York`) and any PHP `date()` format string. Defaults: `UTC` and `M j, Y g:i A`.
   - Optional: `RECONNECT_DELAY_SECONDS` (default 5), `HEARTBEAT_STALE_SECONDS` (default 60), `TRUSTED_PROXIES` (see Production), `BASE_PATH` (subfolder the app is served from, like `/term-watch`; empty for the domain root), `WEB_BIND` (host address/port for the web container, default `8081`; use `127.0.0.1:PORT` behind a same-host proxy).

2. Two containers run from the same image:
   - `web` - the admin UI, on port 8081.
   - `streamer` - the stream watcher.

### Development

```
docker compose up -d --build
```

`docker compose` automatically runs `docker-compose.override.yml` on top of `docker-compose.yml` and sets `APP_ENV=development`.

View at `http://localhost:8081/login.php`.

Plain HTTP is fine for development. The HTTPS redirect only activates when `APP_ENV=production`.

### Production

```
docker compose -f docker-compose.yml up -d --build
```

The explicit `-f docker-compose.yml` skips the dev override. In this host's `.env`, set `APP_ENV=production`.

Plain HTTP requests then get redirected to HTTPS (the container's own health probe on `localhost` is exempted, so it keeps passing).

Put a TLS-terminating reverse proxy in front of the `web` container and have it forward `X-Forwarded-Proto: https`. This app handles an API token and admin credentials and should never be reachable over plain HTTP from outside.

Set `TRUSTED_PROXIES` to that proxy's IP/CIDR. Without it, this app never trusts `X-Forwarded-Proto`.

## Why this is read-only by design

This tool was built specifically to never moderate on its own. It only surfaces posts for a human moderator to look at. The access token only ever needs read scope.

## Tests

Requires PHP 8.5+.

```
composer install
vendor/bin/phpunit
```

## License

MIT. See [LICENSE](LICENSE).
