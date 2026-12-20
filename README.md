# B2B Besucherradar

[![tests](https://github.com/phoenixseo/b2b-besucherradar/actions/workflows/tests.yml/badge.svg)](https://github.com/phoenixseo/b2b-besucherradar/actions/workflows/tests.yml)

A small self-hosted PHP app that shows **which companies visited your website** – looked up
via the [ipapi.is](https://ipapi.is/) API – and separates the rest of the traffic into bots,
suspicious visitors and noise. No framework, no build step, one SQLite file.

Bring your own ipapi.is account: every installation uses the operator's own lookup key
(1,000 free lookups per day).

![Overview](docs/screenshots/overview.png)

**Status:** `0.1.0-alpha` – works and is tested (158 assertions), running in production on a
handful of sites, but young. See [Known limitations](#known-limitations) before relying on it.
Docs and UI are German-first (the UI ships German and English; this README is English).

## What it does

For every visitor IP the app asks ipapi.is (company name, domain, type, ASN, reverse DNS,
location, flags) and sorts each visitor into exactly one bucket:

| Bucket | Meaning |
| --- | --- |
| **Company** | `company.type` is `business`, `education`, `government` or `banking` – and the visitor is not a bot, VPN, proxy, Tor, mobile or datacenter connection. Reverse DNS can identify a company whose IP block belongs to an ISP. |
| **Bot** | `is_crawler` gives the name; grouped into AI, SEO/search and other (list is editable in the `bot_groups` table). |
| **Suspicious** | Tor, proxy, VPN, abuse feed hit or egress service – always shown with a reason, never as a verdict. |
| **Noise** | Private users, mobile, hosting, unknown. |

The dashboard aggregates per company (name, domain, type, pages, visits, first/last seen),
so you see *"Musterbau AG looked at /pricing and /contact three times this week"* instead of
raw log lines. There is no personal tracking: IPs are processed transiently and hashed with
HMAC-SHA256; stored and displayed are the hashed IP and the company aggregate only.

Screenshots (demo data, entirely fictional – domains on `.example`):
[companies](docs/screenshots/firms.png) ·
[company detail](docs/screenshots/firm-detail.png) ·
[bots](docs/screenshots/bots.png) ·
[import](docs/screenshots/imports.png) ·
[help page](docs/screenshots/help.png)

## Requirements

| Requirement | Value |
| --- | --- |
| PHP | 8.1 or newer (tested on 8.1, 8.2, 8.3) |
| Extensions | `pdo_sqlite`, `sqlite3`, `json`, `mbstring` (`curl` optional) |
| Web server | Apache or LiteSpeed with `.htaccess` (tested on Hostinger shared hosting) |
| Write access | App folder (`config.local.php`, `data/`) |
| Account | Free [ipapi.is](https://ipapi.is/) account with a lookup-only key (`ro_…`) |

No Composer, no npm, no database server.

## Installation

Works in a subdomain (recommended) or a subfolder such as `public_html/radar/`.

1. Upload all files to the web root. Hidden files (`.htaccess.example`, `.user.ini`) must be uploaded too.
2. Copy `.htaccess.example` to `.htaccess` and set `AuthUserFile` to the absolute path of your
   password file. Create the password file with a bcrypt hash:
   `htpasswd -B -c /path/outside/docroot/.htpasswd radar`
   On LiteSpeed/Hostinger the password file must live **outside** the document root; if it sits
   inside, every request returns 401 even with the right password.
3. Open `https://your-domain/bin/install.php` in the browser, enter site name, language and your
   ipapi.is lookup key. **Delete `bin/install.php` afterwards** (the page tells you to).
4. Set up the worker – either cron every 10 minutes
   `*/10 * * * * /usr/bin/php /path/to/app/bin/worker.php`
   or a web cron on `https://your-domain/bin/worker.php?token=<worker-token>` (the token is
   shown on the Settings page, together with a copy-ready command).
5. Import a log file (Import page) or install the collector snippet (Settings page, e.g. as a
   Google Tag Manager tag).

The setup page `bin/install.php` writes `config.local.php` (salt, worker token) and creates the
SQLite database in `data/radar.sqlite`.

## Quick start with demo data

No ipapi.is key or log file needed to look around: the repo ships a deterministic demo seeder
(fictional companies `*.example`, documentation-range IPs).

```bash
# in a checkout without config.local.php: create one first
cat > config.local.php <<'PHP'
<?php
return [
    'db' => __DIR__ . '/data/radar.sqlite',
    'salt' => 'change-me-demo-salt',
    'worker_token' => 'demo',
];
PHP

php scripts/demo/seed.php          # 5,750 hits, 12 fictional companies, 12 days
php -S 127.0.0.1:8080              # open http://127.0.0.1:8080/?view=overview&days=30
```

`php scripts/demo/seed.php --reset` rebuilds the demo data from scratch. The `help` page in the
app (`?view=help`) explains the same steps in German and English.

## Data sources

**Log import** – upload an Apache/nginx combined log (`ip;ts;path;ua` CSV works too) or a
Hostinger access log CSV (`status,ipAddress,host,request,userAgent,…`); columns are detected
from the header row. Files up to 20 MB are accepted and are **not stored** – they are parsed and
discarded. Combined logs without a virtual-host field show `—` for the website; Hostinger CSVs
carry the host.

**Collector** – a cookieless first-party endpoint (`collector/collect.php`) fed by a tiny snippet
(Google Tag Manager custom HTML tag, all pages): `navigator.sendBeacon(url, JSON.stringify({p:
location.pathname, h: location.host}))`. No cookie, no localStorage, no client ID; the server
takes IP and User-Agent from the request and hashes the IP immediately. The snippet is generated
on the Settings page with the real URL of your installation.

Use **only one** of the two sources – running both counts visits twice (the dashboard shows a
warning banner when mixed data is present). The collector only sees JavaScript-capable browsers;
bot statistics come from log imports.

## Storage and data model

One SQLite file (`data/radar.sqlite`), tables: `settings`, `imports`, `hits`, `lookup_queue`,
`ip_cache`, `bot_groups`, `agg_daily`. Daily aggregates (`agg_daily`) are recomputed per day
and updated incrementally for collector hits. Schema changes run automatically and are gated by
a `schema_version` setting. `ipapi.is` responses are cached for 30 days (`ip_cache.expires_at`);
expired IPs are re-queued by the worker. No raw IP address is stored in `hits` – only the
HMAC-SHA256 hash.

## What is supported – and what is not

Supported:

- PHP 8.1–8.3 with SQLite (no MySQL branch)
- Apache/LiteSpeed with `.htaccess` (verified on Hostinger shared hosting)
- Log formats: Apache/nginx combined, simple `ip;ts;path;ua` CSV, Hostinger access-log CSV
- UI German and English, daily boundary is server time
- Bulk lookups in batches of 100 (`POST {"ips":[…]}` to `api.ipapi.is`), quota header tracking,
  automatic stop at 429/403 or when the daily quota is nearly exhausted

Not supported:

- nginx without `.htaccess` (write your own auth/location rules)
- MySQL/MariaDB, Composer, npm, Docker images
- Multi-user accounts or logins (single basic-auth password in front of the app)
- Public display, API, export or uninstall scripts
- Automatic retention of `hits` (the table grows until you prune it)

## Known limitations

- **Only Hostinger/LiteSpeed is verified in production.** Other hostings should work but have
  not been tested; expect to adjust `.htaccess` auth and PHP upload limits.
- **Performance is measured only up to ~20k hits per database.** A 30-day log with hundreds of
  thousands of lines may make the page views slow; aggregate tables help, but there is no
  benchmark beyond ~20k rows in the repo's tests/demo.
- **The collector is a public endpoint with caps, not a hardened gateway:** per-IP limit
  120 hits/hour, global daily cap 5000 (Settings → "Collector daily cap", `0`/empty = default),
  request body max 2 KB, no origin check. Hits above the cap are dropped silently (HTTP 204).
- **Bot detection only knows what ipapi.is reports** (`is_crawler`). User-agent pre-filter on
  import catches the common bots without a lookup; unknown names land in "other".
- **No backup automation:** copy `data/radar.sqlite` and `config.local.php` yourself.
- **ipapi.is terms bind the operator:** internal use by the account holder only, cache at most
  30 days, no resale or public display of API responses (see below).

## Privacy

- IPs are only held transiently and stored as HMAC-SHA256 hashes (salt in `config.local.php`).
- No raw IP, no abuse contact, no individual profiles in the UI or database.
- The collector sets no cookie and stores nothing in the browser.
- Add a note to your privacy policy if you run the collector or import logs.
- Internal use only: do not expose the dashboard publicly and do not resell the data.

## Development

```bash
php tests/run.php
# passes=157 fails=0
```

The suite covers log parsers (combined, CSV, Hostinger), classification order, aggregation
idempotence, cache expiry, worker error paths (stubbed HTTP lookup), collector rate limits,
page/import filters and i18n key parity. It runs on PHP 8.1, 8.2 and 8.3 (CI workflow `.github/workflows/tests.yml`, green on GitHub Actions).

Screenshots in `docs/screenshots/` come from the demo seeder
(`php scripts/demo/seed.php`), rendered at 1280 px width in Chromium.

## License and credits

MIT – see [LICENSE](LICENSE).

© PHOENIXSEO · <https://phoenixseo.de/>

If the radar is useful to you, you can [buy me a coffee on Ko-fi](https://ko-fi.com/phoenixseo) – optional, nothing is gated behind it.

Not affiliated with ipapi.is; ipapi.is is a separate service with its own terms.
