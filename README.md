# Backup Checks for VitoDeploy

[![tests](https://github.com/stanleykinkelaar/vito-backup-checks/actions/workflows/tests.yml/badge.svg)](https://github.com/stanleykinkelaar/vito-backup-checks/actions/workflows/tests.yml)

A [VitoDeploy](https://vitodeploy.com) 4.x plugin that adds one page, **Backup checks**, answering a single
question for every database and every backed-up path: *if I needed a backup right now, would I have a recent one
that works?*

Vito lists backups per schedule. A database usually has a few of them (hourly, daily, monthly), and a database
with no backup at all simply never shows up on the Backups page. This plugin turns that around: it lists **every
database** on your servers, with or without backups, and puts the ones that need attention at the top.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshot-dark.png">
  <img alt="The Backup checks page with ten example databases: three without a working backup, four that need attention and three that are fine" src="docs/screenshot.png">
</picture>

## What it checks

| Status | When |
|---|---|
| **No backup** | The database has no backup schedule in Vito. |
| **All off** | It has schedules, but they are all turned off, so nothing runs. |
| **Failing** | The newest run failed, or started more than 2 hours ago and never finished, and no other schedule makes good backups. |
| **Schedule failing** | One schedule fails (often a monthly one whose first run failed) while another one keeps making good backups. |
| **Backup late** | A schedule should have made a file by now (30 minutes after its run time) and did not. This catches a stopped scheduler or queue, which Vito's own "backup failed" notification can't. |
| **Size dropped** | The newest file is less than half the median size of the 5 before it, so the dump may be empty or cut short. Files under 1 KB are not compared. |
| **Schedule off** | Other schedules run, but one is turned off. |
| **Restore failed** | The last restore of one of its files failed in Vito. |
| **OK** | Every schedule that is on made its last file on time and at a normal size. |

Each row also shows the schedules in your own timezone, when the newest good file was made, its size compared with
the usual size, and when a file was last **restored**.

That last column matters most. A backup only proves itself when you restore it. Until the plugin can run restore
tests by itself, restore a file into a spare database now and then (**Backups → file → Restore**) and the page
will show the date.

## Where to find it

- **`/backup-checks`** shows all servers of the current project: problems first, then the rest alphabetically,
  with databases above file backups. Each row links to that server's Backups page.
- **Server → Features → Backup checks → Backup status** shows a one-line summary for that server, such as
  `18 databases: 17 OK, 1 needs attention`, lists the problems by name and links to the page.

Vito 4.x has no way for plugins to add menu items, so the page lives outside Vito's sidebar. Bookmark
`/backup-checks`.

## Safety

The plugin only reads. It looks at Vito's own `backups` and `backup_files` records, never connects to a server or
a storage provider, changes nothing and has no migrations. You only see servers whose backups you are allowed to
view. The summary in the Features tab is cached for 5 minutes, because Vito builds it every time it lists servers.

## Installation

Requires Vito 4.x. Tested with 4.3.0.

1. In Vito, go to **Admin → Plugins**, click **Install** and paste
   `https://github.com/stanleykinkelaar/vito-backup-checks`. Vito downloads the latest release and installs it.
2. Enable **Backup Checks** in the **Installed** tab.
3. Open `/backup-checks`.

To install by hand instead, put this repository in `app/Vito/Plugins/Stanleykinkelaar/VitoBackupChecks`, run
`composer dump-autoload -o && php artisan optimize:clear && php artisan optimize` as the `vito` user in the Vito
directory, then install and enable it under **Admin → Plugins → Discovered**.

New releases show up under **Admin → Plugins** as an update. To remove the plugin, disable and uninstall it there.

## Development

The tests run inside a Vito checkout. Copy the plugin to `app/Vito/Plugins/Stanleykinkelaar/VitoBackupChecks`
(a symlink won't do, Pest rejects the resolved path) and run:

```bash
vendor/bin/pest app/Vito/Plugins/Stanleykinkelaar/VitoBackupChecks/tests
vendor/bin/pest --testsuite=Arch
```

## License

MIT
