# Since for Nextcloud

Personal day counters for Nextcloud 35–36. This is an unsigned development build.
Extract the archive into your instance's custom_apps directory so that
custom_apps/since/appinfo/info.xml exists. Run `php occ app:enable since` as
the web server user. Configure Nextcloud cron for reminders.

Choose Since, Until, Yearly or Last time. The start day is day zero.
Choose **Display as** in the editor to show total days, months and days, or years, months and days. The dashboard uses the same format. Zero units are omitted.
Yearly dates clamp February 29 to February 28 in common years.
Last time records a completion with 15 seconds to undo. Archive before deleting.
The dashboard widget shows the first five pinned counters.
The home-screen manifest requires a session and a network connection.

Reminders use the Nextcloud notification system. The hourly job checks the
current local day only. It can miss dates if cron is down for a whole day.
Since and Last time milestones are 7, 30, 100, 365 days, yearly and an optional
extra day. Until supports a lead time. Yearly uses the anniversary.

JSON exports include notes and history. Import appends new copies. Simple CSV
uses name,date with YYYY-MM-DD and no embedded commas or quoting.
Each account has a 1,000-counter and 1 MB encoded request limit. Changes
update counters and completion events in a revision-checked transaction. Reload after a conflict.
The background job queries accounts with enabled reminders. Large installations
need performance testing before deployment.

## Development

Use Node 24, npm and PHP 8.4. Run `npm ci`, `npm run build` and
`php tests/check.php`. On a disposable instance with Since enabled run
`php tests/integration.php /absolute/path/to/server`. This creates test data
and runs the reminder job. Install Chromium with `npx playwright install chromium`.
Set PLAYWRIGHT_BASE_URL to the server origin, NEXTCLOUD_USER and
NEXTCLOUD_PASSWORD to a test account, then run `npm run playwright`.
Use `make appstore` to validate and build a distribution archive.

AGPL-3.0-or-later

## Upgrading from 1.0

Back up the database, replace the app directory and run `php occ upgrade`.
Version 1.1 migrates each account's JSON data to counter and event tables.
It keeps the per-account revision and clears the old payload. Restoring a
1.0 installation requires the matching database backup.

English is the source language. German translations are in l10n/de.json
and l10n/de.js. Update both files when changing user-facing text.
