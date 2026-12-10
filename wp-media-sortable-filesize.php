<?php

declare(strict_types=1);

/**
 * Plugin Name: Media Sortable Filesize
 * Description: Improve your Media Library functionality by introducing a new column that showcases the sizes of files.
 * Author: Austin Passy
 * Author URI: https://austin.passy.co/
 * Version: 2.0.0
 * Requires at least: 6.7
 * Tested up to: 7.2.0
 * Requires PHP: 8.4
 * Plugin URI: https://github.com/thefrosty/wp-media-sortable-filesize
 * GitHub Plugin URI: https://github.com/thefrosty/wp-media-sortable-filesize
 * Update URI: https://github.com/thefrosty/wp-media-sortable-filesize
 * Primary Branch: main
 * Release Asset: true
 * Text Domain: wp-media-sortable-filesize
 */

namespace TheFrosty\WpMediaSortableFilesize;

defined('ABSPATH') || exit;

use TheFrosty\WpUtilities\Plugin\PluginFactory;
use TheFrosty\WpUtilities\Utils\Composer;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginAutoUpdates;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginUpdateCheck;
use TheFrosty\WpUtilities\WpAdmin\GitHubUpdateChecker;
use function add_action;
use function defined;
use function is_readable;

if (is_readable(__DIR__ . '/vendor/autoload.php')) {
    include_once __DIR__ . '/vendor/autoload.php';
}

$plugin = PluginFactory::create('media-sortable-filesize', __FILE__);
$plugin->addServiceProvider(new ServiceProvider());
$plugin
    ->add(new FileSizeMeta())
    ->add(new WpAdmin\Cron())
    // Installed with the site's Composer (no bundled vendor/): Composer owns updates, not WordPress.
    ->addIfCondition(DisablePluginUpdateCheck::class, Composer::isComposerInstall($plugin))
    ->addIfCondition(DisablePluginAutoUpdates::class, Composer::isComposerInstall($plugin))
    ->addOnHook(
        GitHubUpdateChecker::class,
        'plugins_loaded',
        admin_only: true,
        args: ['thefrosty/wp-media-sortable-filesize']
    )
    ->addOnHook(WpAdmin\BulkActions::class, 'init', admin_only: true)
    ->addOnHook(WpAdmin\Columns\FileSize::class, 'init', admin_only: true)
    ->addOnHook(WpAdmin\Meta\Attachment::class, 'admin_init', args: [$plugin->getContainer()]);

add_action('plugins_loaded', $plugin->initialize(...));
