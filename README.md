# WebPulse

WebPulse is a self-hosted website monitoring application for PHP and SQLite. It checks public HTTP/HTTPS services, tracks response times and TLS expiry, and queues email and Telegram alerts.

## Requirements

- PHP 8.2 or newer with pdo_sqlite, curl, mbstring, openssl and sodium.
- The PHP zip extension is required for automatic updates.
- HTTPS, a local writable filesystem and a hosting scheduler.
- A PHP CLI executable with the same required extensions as web PHP.

## Installation

1. Extract the installer into an empty application directory.
2. Set the website document root to public/. Apache users can also use the project-root entry point when every bundled .htaccess file is installed and honored.
3. Allow PHP to write to the application directory and var/ during installation.
4. Open the HTTPS address and create the initial owner account.
5. Follow the scheduler instructions shown after installation. Create both jobs using the absolute commands generated for your installation. The default schedule runs every five minutes.
6. Allow routine writes to var/. Restrict source-code writes until you choose to install an update.

Complete initial setup before making the URL publicly available. Do not create config.local.php before the installer runs.

## Scheduler

The monitor worker checks due sites. The mail worker sends queued email and Telegram notifications. Both must run through local PHP CLI or a supported local CGI context.

Example commands, with paths replaced for your hosting account:

    /usr/bin/php /home/account/webpulse/bin/worker.php
    /usr/bin/php /home/account/webpulse/bin/mail-worker.php

Use */5 in the minute field and * in the remaining cron fields. Match scheduler_interval_min in config.local.php to the actual schedule. Stale worker activity is displayed on the dashboard.

Optional local cron creation is available when the hosting provider allows proc_open and /usr/bin/crontab. Set cron_manager_user_id to a trusted installation administrator's account ID and cron_php_binary to the correct PHP CLI path. The process must run as the intended hosting account. Settings contains commands for manual setup when local cron management is unavailable.

## Updating

The sidebar checks the version whenever an authenticated application page opens. A successful check is green, an available update is yellow, and a failed check is red with a link to GitHub releases. The monitor worker checks the official GitHub release once daily when it runs. The installation administrator can also check manually and install an available release from the version panel.

The trusted update administrator is selected by update_admin_user_id in config.local.php. Existing installations default to user ID 1. Confirm this account ID before enabling updates.

Updates display server-reported stage percentages in a circular indicator with a pulsing halo. File installation advances the percentage by completed files. The final 100% state requires a successful installation. Some shared-hosting proxies buffer streaming responses and deliver progress in larger batches. Reduced-motion preferences disable the halo animation.

Automatic updates require PHP zip, outbound HTTPS access to GitHub and writable application files. WebPulse validates archive and file SHA-256 checksums, permits only application paths, backs up the SQLite database and replaced files under var/update-*/, and waits for exclusive application access before replacing files. Requests receive a temporary busy response during installation. A handled file-installation failure restores the original files. Power loss or forced process termination may require manual restoration.

Automatic updates preserve config.local.php and runtime data. Keep backups private and copy important backups off the hosting account. The current updater accepts releases targeting the existing compatible schema.

For a manual update, back up the database and config.local.php, then extract webpulse-update.zip over the application directory. Access-control tables are added automatically on the next database connection. Open the application and verify the installed version and both scheduled jobs.

## Users and site access

Organizations isolate monitors, settings and history. The Users page lets owners assign organization roles and site permissions. Select an organization you belong to, then edit a member.

- Owner has access to every site and manages membership.
- Administrator and Operator can manage sites allowed by their role and assignment.
- Viewer can read assigned sites.
- All sites preserves organization-wide role permissions.
- Only selected sites assigns No access, View or Manage per monitor.

Restricted members cannot create or delete monitors. Hidden sites are excluded from charts, aggregate statistics, notification history and direct monitor access. Add an existing user to another organization through an invitation accepted by that user.

## Monitor navigation

Click a monitor card or table row to open Charts. The gear opens the monitor page with Check now, Edit, Pause/Resume and, for eligible accounts, Delete monitor. View, layout and theme preferences are independent and stored in the browser.

## Email and Telegram

Configure SMTP in config.local.php or use an available host mail transport. A hosting plan without email can use an external SMTP server. Confirm mail-worker runs before testing verification, invitations or password recovery. Alert settings apply per organization.

Telegram credentials are encrypted with encryption_key. Preserve that key when backing up or moving an installation.

## Maintenance and backup

    php bin/console.php check
    php bin/console.php backup /private/path/webpulse.sqlite
    php bin/console.php migrate-legacy /private/path/old.sqlite UTC

Legacy import requires a fresh installation with one owner and no monitors. The source database is opened read-only. Imported accounts require email binding and verification. Imported observations are labeled manual because the old schema cannot distinguish check origins.

Checks, terminal outbox messages and audit data are cleaned according to retention_days. Monitor website permissions and PHP logs after a hosting migration.

## Languages and development

The interface supports English, Russian and Ukrainian. Translations live in locales/*.json. Source identifiers, comments, release notes and documentation use English.

See LANGUAGES.md for catalog conventions and CHANGELOG.md for release history. The application uses no mandatory framework or build step.

## License

GNU General Public License v3. See LICENSE.

## Building a release

From a clean checkout, run:

    python tools/build_release.py
    python tests/check_release.py
    node tests/version_ui.cjs

Publish the resulting webpulse-installer.zip, webpulse-update.zip, update-manifest.json and SHA256SUMS from dist/ as assets of a GitHub release tagged v<version>. The tag must match version.json and the update manifest. Create a new version for each published change.

Install version 1.0.0 manually on existing unversioned deployments to enable future in-app updates.
