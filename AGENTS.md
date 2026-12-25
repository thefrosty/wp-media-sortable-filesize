# AGENTS.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Package Overview

WordPress Media Sortable Filesize adds a sortable "File Size" column to the Media Library list view (`upload.php`). It
stores each attachment's file size in the `_filesize` post meta key so the column can be sorted with a meta query, and
indexes existing media with WP-Cron. It uses a plugin architecture pattern with the `TheFrosty\WpUtilities` framework.

## Development Commands

```bash
# Run all tests (PHP_CodeSniffer + PHPUnit)
composer tests

# Run PHP_CodeSniffer only (lints the files changed against the default branch, or $CHANGED_FILES)
composer phpcs

# Run PHP Code Beautifier and Fixer only
composer phpcs:fix

# Run PHPUnit only
composer phpunit

# Run PHPUnit with HTML coverage report
composer phpunit:coverage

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
| `FileSizeMeta`               | `src/FileSizeMeta.php`             | Syncs `_filesize` when attachment metadata is added/updated (all requests) |
| `WpAdmin\Cron`               | `src/WpAdmin/Cron.php`             | WP-Cron events that index missing `_filesize` meta and cache the count     |
| `WpAdmin\BulkActions`        | `src/WpAdmin/BulkActions.php`      | "Generate filesize meta" bulk action on the Media Library                  |
| `WpAdmin\Columns\FileSize`   | `src/WpAdmin/Columns/FileSize.php` | The sortable column, row action, "Index Media" button and sort query       |
| `WpAdmin\Meta\Attachment`    | `src/WpAdmin/Meta/Attachment.php`  | "Intermediate File Sizes" meta box on the attachment edit screen           |
| `ServiceProvider`            | `src/ServiceProvider.php`          | Container entries (request, shared View with the plugin's views)           |

### Key Constants

- `FileSize::META_KEY = '_filesize'` - Post meta key (and column ID) holding the attachment's file size in bytes
- `Cron::TRANSIENT` - Cached count of attachments still missing the meta key

## Testing

Unit tests in `tests/unit/` use `WP_UnitTestCase` with the `TheFrosty\Tests\WpMediaSortableFilesize\TestCase` base
class, and mirror `src/` (`tests/unit/WpAdmin/...`). `TestCase::createImageAttachment()` uploads
`tests/assets/image.png` (with its intermediate sizes), and `TestCase::setRequest()` swaps the static Request that
`HttpFoundationRequestTrait` holds.

Make sure docker is running, and has a database container like "mysql:8.4", or "mariadb:11.5". To check running
containers use the command `docker ps`. If no database is running, run the following command:
`docker run --restart unless-stopped -p 3306:3306 -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=wordpress_test mysql:8.4 --mysql-native-password=ON`

## Coding Standards

- PHP 8.4+ with strict types
- PSR-12 formatting
- WordPress coding standards (via WPCS)
- Slevomat coding standards (additional rules)
- Rules come from the shared `TheFrostyCodingStandard` ([thefrosty/coding-standard](https://github.com/thefrosty/coding-standard)); `phpcs-ruleset.xml` only sets this project's files, PHP and WordPress versions and text domain
- Text domain: `wp-media-sortable-filesize`
- Run `composer phpcs` to validate
- Run `composer phpcs:fix` to auto resolve phpcs issues with phpcbf command.

## Dependencies

- `thefrosty/wp-utilities` - Plugin framework (v4, PSR-11 container)
- `php-di/php-di` - The container `PluginFactory` uses
- `symfony/http-foundation` - Request object (required through `thefrosty/wp-utilities`)
- `thefrosty/wp-utilities-dev` (dev) - Shared lint scripts and the `ci-setup`/`typos` GitHub Actions

## GitHub Workflows

- `main.yml` - CI tests (PHP_CodeSniffer on PHP 8.4 and 8.5, PHPUnit, Codecov coverage)
- `publish.yml` - Releases a version when its release branch is merged, with wp-utilities-dev's `publish-plugin`, `create-release` and `edd-release` actions
- `security.yml` - PHP security checker
- `typos.yml` - Typos check

## Release Process

Set the version in the plugin's header on a branch named `release/<version>`, and merge its pull request. `publish.yml`
then does the rest:

1. Build `wp-media-sortable-filesize.zip`: the files in Git without the `export-ignore`d ones in `.gitattributes`, and the production
   Composer dependencies, in a `wp-media-sortable-filesize` directory
2. Check that the branch's version is the `Version` in the plugin's header
3. Publish the GitHub release and its tag, with generated notes, the zip and a `wp-media-sortable-filesize-<version>.zip`
   copy for Git Updater
4. Update the download on the store

A version with letters, such as `1.2.3-RC1`, is a pre-release and doesn't go to the store. A release can
also be published by hand: then its tag has to be the version in the header.

Release zips bundle `vendor/`, so they update from GitHub releases (`GitHubUpdateChecker`). Composer installs have no
bundled `vendor/autoload.php`, so WordPress update checks and auto-updates are disabled for them.
