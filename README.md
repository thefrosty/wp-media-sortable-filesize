# WordPress Media Sortable Filesize

[![PHP from Packagist](https://img.shields.io/packagist/php-v/thefrosty/wp-media-sortable-filesize.svg)]()
[![Latest Stable Version](https://img.shields.io/packagist/v/thefrosty/wp-media-sortable-filesize.svg)](https://packagist.org/packages/thefrosty/wp-media-sortable-filesize)
[![Total Downloads](https://img.shields.io/packagist/dt/thefrosty/wp-media-sortable-filesize.svg)](https://packagist.org/packages/thefrosty/wp-media-sortable-filesize)
[![License](https://img.shields.io/packagist/l/thefrosty/wp-media-sortable-filesize.svg)](https://packagist.org/thefrosty/wp-media-sortable-filesize)
![Build Status](https://github.com/thefrosty/wp-media-sortable-filesize/actions/workflows/main.yml/badge.svg)

Improve your Media Library functionality by introducing a new column that showcases the sizes of files.

## Requirements

- PHP 8.4 or later
- WordPress 6.7 or later

## Installation

### Composer

```bash
composer require thefrosty/wp-media-sortable-filesize:^2.0
```

Composer installs are updated by Composer, so WordPress update checks are disabled for them.

### Release zip

Download `wp-media-sortable-filesize.zip` from the [latest release](https://github.com/thefrosty/wp-media-sortable-filesize/releases/latest)
and upload it under **Plugins → Add New → Upload Plugin**. Release zips include their dependencies and update from
GitHub releases.

## Usage

- **Media → Library** (list view) gets a sortable **File Size** column. Images also show the combined size of their
  generated intermediate sizes.
- **Index Media** schedules a cron event that stores the file size of every attachment that doesn't have it yet. The
  button shows how many attachments are still missing it.
- The **Refresh filesize** row action re-reads one attachment's file size, for files changed outside WordPress.
- The **Generate filesize meta** bulk action stores the file size of the selected attachments right away.
- The attachment edit screen gets an **Intermediate File Sizes** meta box listing each generated image size.
