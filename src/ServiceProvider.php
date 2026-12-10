<?php

declare(strict_types=1);

namespace TheFrosty\WpMediaSortableFilesize;

use TheFrosty\WpUtilities\Plugin\DefaultServiceProvider;
use function dirname;

/**
 * Class ServiceProvider
 * Registers wp-utilities' default request & view entries, with the plugin's views added to the shared View.
 * @package TheFrosty\WpMediaSortableFilesize
 */
class ServiceProvider extends DefaultServiceProvider
{

    /**
     * Container ID of the shared View.
     * @deprecated 2.0.0 Use `DefaultServiceProvider::VIEW`.
     */
    public const string WP_UTILITIES_VIEW = self::VIEW;

    /**
     * Directories the shared View loads templates from.
     * @return string[]
     */
    protected function getViewPaths(): array
    {
        return [dirname(__DIR__) . '/src/resources/views/'];
    }
}
