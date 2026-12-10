<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpMediaSortableFilesize\WpAdmin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\Tests\WpMediaSortableFilesize\TestCase;
use TheFrosty\WpMediaSortableFilesize\FileSizeMeta;
use TheFrosty\WpMediaSortableFilesize\WpAdmin\BulkActions;
use TheFrosty\WpMediaSortableFilesize\WpAdmin\Columns\FileSize;
use TheFrosty\WpMediaSortableFilesize\WpAdmin\Cron;
use function apply_filters;
use function delete_post_meta;
use function get_post_meta;
use function wp_next_scheduled;

/**
 * Class BulkActionsTest
 * @package TheFrosty\Tests\WpMediaSortableFilesize\WpAdmin
 */
#[CoversClass(BulkActions::class)]
#[UsesClass(FileSizeMeta::class)]
#[UsesClass(Cron::class)]
class BulkActionsTest extends TestCase
{

    private const string LOCATION = 'upload.php';

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        $bulk_actions = new BulkActions();
        $bulk_actions->setPlugin($this->plugin);
        $bulk_actions->addHooks();
    }

    public function testBulkActionsAddsTheAction(): void
    {
        $actions = apply_filters('bulk_actions-upload', []);

        $this->assertArrayHasKey(BulkActions::ACTION, $actions);
    }

    public function testHandleBulkActionsStoresTheFilesize(): void
    {
        $attachment_id = $this->createImageAttachment();
        delete_post_meta($attachment_id, FileSize::META_KEY);

        $location = apply_filters('handle_bulk_actions-upload', self::LOCATION, BulkActions::ACTION, [$attachment_id]);

        $this->assertSame(self::LOCATION, $location);
        $this->assertSame(
            (string)$this->getFileSizeFromDisk($attachment_id),
            get_post_meta($attachment_id, FileSize::META_KEY, true)
        );
        $this->assertIsInt(wp_next_scheduled(Cron::HOOK_UPDATE_COUNT));
    }

    public function testHandleBulkActionsIgnoresOtherActions(): void
    {
        $attachment_id = $this->createImageAttachment();
        delete_post_meta($attachment_id, FileSize::META_KEY);

        $location = apply_filters('handle_bulk_actions-upload', self::LOCATION, 'delete', [$attachment_id]);

        $this->assertSame(self::LOCATION, $location);
        $this->assertSame('', get_post_meta($attachment_id, FileSize::META_KEY, true));
    }
}
