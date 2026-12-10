# AGENTS.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Package Overview

WordPress Media Sortable Filesize adds a sortable "File Size" column to the Media Library list view (`upload.php`). It
stores each attachment's file size in the `_filesize` post meta key so the column can be sorted with a meta query, and
indexes existing media with WP-Cron. It uses a plugin architecture pattern with the `TheFrosty\WpUtilities` framework.

## Development Commands

```bash
# Run all tests (PHP_CodeSniffer)
composer tests

# Run PHP_CodeSniffer only (lints the files changed against the default branch, or $CHANGED_FILES)
composer phpcs

# Run PHP Code Beautifier and Fixer only
composer phpcs:fix

# Run Rector (use "composer test:refactor" to dry-run first)
composer refactor
```

The `phpcs.sh`/`phpcbf.sh` scripts come from the `thefrosty/wp-utilities-dev` dev dependency (`vendor/bin`).

## Architecture Overview

### Entry Point

- `wp-media-sortable-filesize.php` - Main plugin file that bootstraps the plugin using `PluginFactory`
- All hook providers are registered via `$plugin->add()` and `$plugin->addOnHook()`, then initialized on
  `plugins_loaded`
- The container gets `ServiceProvider`, which extends wp-utilities' `DefaultServiceProvider` (the current request as
  `DefaultServiceProvider::REQUEST`, and a shared `View` with `src/resources/views/` added)

### Plugin Components (registered in wp-media-sortable-filesize.php)

| Component                    | Path                               | Purpose                                                                    |
|------------------------------|------------------------------------|----------------------------------------------------------------------------|
| `WpAdmin\Cron`               | `src/WpAdmin/Cron.php`             | WP-Cron events that index missing `_filesize` meta and cache the count     |
| `WpAdmin\BulkActions`        | `src/WpAdmin/BulkActions.php`      | "Generate filesize meta" bulk action on the Media Library                  |
| `WpAdmin\Columns\FileSize`   | `src/WpAdmin/Columns/FileSize.php` | The sortable column, row action, "Index Media" button and sort query       |
| `WpAdmin\Meta\Attachment`    | `src/WpAdmin/Meta/Attachment.php`  | "Intermediate File Sizes" meta box on the attachment edit screen           |
| `ServiceProvider`            | `src/ServiceProvider.php`          | Container entries (request, shared View with the plugin's views)           |

### Key Constants

- `FileSize::META_KEY = '_filesize'` - Post meta key (and column ID) holding the attachment's file size in bytes
- `Cron::TRANSIENT` - Cached count of attachments still missing the meta key

## Coding Standards

- PHP 8.4+ with strict types
- PSR-12 formatting
- WordPress coding standards (via WPCS)
- Slevomat coding standards (additional rules)
- Text domain: `wp-media-sortable-filesize`
- Run `composer phpcs` to validate
- Run `composer phpcs:fix` to auto resolve phpcs issues with phpcbf command.

## Dependencies

- `thefrosty/wp-utilities` - Plugin framework (v4, PSR-11 container)
- `php-di/php-di` - The container `PluginFactory` uses
- `symfony/http-foundation` - Request object
- `thefrosty/wp-utilities-dev` (dev) - Shared lint scripts and the `ci-setup`/`typos` GitHub Actions

## GitHub Workflows

- `main.yml` - CI (PHP_CodeSniffer on PHP 8.4 and 8.5)
- `publish.yml` - Build release artifact on GitHub releases
- `security.yml` - PHP security checker
- `typos.yml` - Typos check

## Release Process

Releases are automatically triggered on GitHub release creation:

1. Build plugin ZIP (excludes dev files)
2. Upload as release asset
3. Duplicate asset for GitHub Updater compatibility

Release zips bundle `vendor/`, so they update from GitHub releases (`GitHubUpdateChecker`). Composer installs have no
bundled `vendor/autoload.php`, so WordPress update checks and auto-updates are disabled for them.
