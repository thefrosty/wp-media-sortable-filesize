<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpMediaSortableFilesize;

use RuntimeException;

/**
 * Class RedirectException
 * Thrown from the `wp_redirect` filter in tests, so code that redirects and exits can be asserted on.
 * @package TheFrosty\Tests\WpMediaSortableFilesize
 */
class RedirectException extends RuntimeException
{

    /**
     * RedirectException constructor.
     * @param string $location The redirect location.
     */
    public function __construct(public readonly string $location)
    {
        parent::__construct($location);
    }
}
