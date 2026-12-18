# CoreStock24 update server

The small service behind the daily update check (`App\Services\UpdateCheck`). It answers with the latest version and
keeps one row per installation, so CodeFoTech can see how many installations are active and which versions they run.
It is published with the product so that anyone can see what happens to the data.

| File | Purpose |
| --- | --- |
| `public/corestock24/check.php` | Receives the check (POST JSON) and answers with `data/latest.json` |
| `public/corestock24/stats.php` | Private overview: active installations, versions, registrations |
| `data/latest.json` | The version to announce; edit it at every release |
| `data/installs.sqlite` | Created automatically; never in git |

## What is stored

Per installation: the random installation ID, CoreStock24, PHP and Laravel versions, database type, default language,
first and last check time, and number of checks. Company and email only when the installation ticked "Register this
installation". IP addresses are not stored (the web server's own access log may still record them; keep its
retention short).

## Deploy (any host with PHP 8.1+ and pdo_sqlite)

1. Point a subdomain such as `updates.codefotech.com` at `public/`. `data/` must be **outside** the web root and writable
   by PHP.
2. Copy `data/config.example.php` to `data/config.php` and set a long random `stats_key`.
3. Check it: `curl https://updates.codefotech.com/corestock24/check.php` returns the latest version.
4. Installations use `https://updates.codefotech.com/corestock24/check.php` by default (`CORESTOCK_UPDATE_URL`).

## At every release

1. Raise `version` in `config/corestock.php`, tag the release on GitHub (`v1.0.1`) and write release notes.
2. Set `latest_version` (and `security: true` for a security fix, plus an optional short `message`) in
   `data/latest.json`. Installations show the notice after their next daily check.

## Seeing usage

Open `https://updates.codefotech.com/corestock24/stats.php?key=<stats_key>`: active installations in the last 30 days,
versions in use, new installations per day, and registered contacts. Installations that turned the check off, or have
no internet, are not counted, so treat the numbers as a minimum.
