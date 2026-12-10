<?php

declare(strict_types=1);

namespace TheFrosty\WpMediaSortableFilesize\WpAdmin;

use TheFrosty\WpMediaSortableFilesize\FileSizeMeta;
use TheFrosty\WpUtilities\Plugin\AbstractContainerProvider;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestInterface;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestTrait;
use function __;

/**
 * Class BulkActions
 * @package TheFrosty\WpMediaSortableFilesize\WpAdmin
 */
class BulkActions extends AbstractContainerProvider implements HttpFoundationRequestInterface
{

    use HttpFoundationRequestTrait;

    final public const ACTION = 'generate_filesize';

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addFilter('bulk_actions-upload', [$this, 'bulkActions']);
        $this->addFilter('handle_bulk_actions-upload', [$this, 'handleBulkActions'], 10, 3);
    }

    /**
     * Add our bulk action to the Media Library bulk actions dropdown.
     * @param array $actions
     * @return array
     */
    protected function bulkActions(array $actions): array
    {
        $actions[self::ACTION] = __('Generate filesize meta', 'wp-media-sortable-filesize');

        return $actions;
    }

    /**
     * Handle bulk action on upload.php (Media Library)
     * @param string $location
     * @param string $action
     * @param array $post_ids
     * @return string
     */
    protected function handleBulkActions(string $location, string $action, array $post_ids): string
    {
        if ($action !== self::ACTION) {
            return $location;
        }

        foreach ($post_ids as $post_id) {
            FileSizeMeta::update((int)$post_id);
        }

        // Schedule a cron event to update the cache count.
        Cron::scheduleSingleEventCount();

        return $location;
    }
}
