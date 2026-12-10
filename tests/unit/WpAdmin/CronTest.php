<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpMediaSortableFilesize\WpAdmin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\Tests\WpMediaSortableFilesize\TestCase;
use TheFrosty\WpMediaSortableFilesize\FileSizeMeta;
use TheFrosty\WpMediaSortableFilesize\WpAdmin\Columns\FileSize;
use TheFrosty\WpMediaSortableFilesize\WpAdmin\Cron;
use function delete_post_meta;
use function do_action;
use function get_transient;
use function get_post_meta;
use function update_post_meta;
use function wp_next_scheduled;
use function wp_unschedule_hook;

/**
 * Class CronTest
 * @package TheFrosty\Tests\WpMediaSortableFilesize\WpAdmin
 */
#[CoversClass(Cron::class)]
#[UsesClass(FileSizeMeta::class)]
class CronTest extends TestCase
{

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        $cron = new Cron();
        $cron->setPlugin($this->plugin);
        $cron->addHooks();
    }

    public function testScheduleSingleEventCount(): void
    {
        $this->assertFalse(wp_next_scheduled(Cron::HOOK_UPDATE_COUNT));
        Cron::scheduleSingleEventCount();

        $this->assertIsInt(wp_next_scheduled(Cron::HOOK_UPDATE_COUNT));
    }

    public function testUpdateAttachmentIdMeta(): void
    {
        $attachment_id = $this->createImageAttachment();
        update_post_meta($attachment_id, FileSize::META_KEY, 1);

        do_action(Cron::HOOK_UPDATE_ID, $attachment_id);

        $this->assertSame(
            (string)$this->getFileSizeFromDisk($attachment_id),
            get_post_meta($attachment_id, FileSize::META_KEY, true)
        );
    }

    public function testUpdateAllAttachmentsPostMeta(): void
    {
        $attachment_ids = [$this->createImageAttachment(), $this->createImageAttachment()];
        foreach ($attachment_ids as $attachment_id) {
            delete_post_meta($attachment_id, FileSize::META_KEY);
        }

        do_action(Cron::HOOK_UPDATE_META);

        foreach ($attachment_ids as $attachment_id) {
            $this->assertSame(
                (string)$this->getFileSizeFromDisk($attachment_id),
                get_post_meta($attachment_id, FileSize::META_KEY, true)
            );
        }
    }

    public function testHooksAreUnique(): void
    {
        $this->assertNotSame(Cron::HOOK_UPDATE_META, Cron::HOOK_UPDATE_COUNT);
        $this->assertNotSame(Cron::HOOK_UPDATE_META, Cron::HOOK_UPDATE_ID);
    }

    public function testCountEventOnlyCounts(): void
    {
        $attachment_ids = [$this->createImageAttachment(), $this->createImageAttachment()];
        foreach ($attachment_ids as $attachment_id) {
            delete_post_meta($attachment_id, FileSize::META_KEY);
        }

        do_action(Cron::HOOK_UPDATE_COUNT);

        $this->assertSame(2, get_transient(Cron::TRANSIENT));
        foreach ($attachment_ids as $attachment_id) {
            $this->assertSame('', get_post_meta($attachment_id, FileSize::META_KEY, true));
        }
    }

    public function testIndexingUpdatesTheCount(): void
    {
        $attachment_id = $this->createImageAttachment();
        delete_post_meta($attachment_id, FileSize::META_KEY);
        do_action(Cron::HOOK_UPDATE_COUNT);
        $this->assertSame(1, get_transient(Cron::TRANSIENT));

        do_action(Cron::HOOK_UPDATE_META);

        $this->assertSame(0, get_transient(Cron::TRANSIENT));
    }

    public function testUpdateAttachmentIdMetaAcceptsAStringId(): void
    {
        $attachment_id = $this->createImageAttachment();
        delete_post_meta($attachment_id, FileSize::META_KEY);

        do_action(Cron::HOOK_UPDATE_ID, (string)$attachment_id);

        $this->assertSame(
            (string)$this->getFileSizeFromDisk($attachment_id),
            get_post_meta($attachment_id, FileSize::META_KEY, true)
        );
        $this->assertIsInt(wp_next_scheduled(Cron::HOOK_UPDATE_COUNT));
    }

    public function testScheduleSingleEventUpdateIdDoesNotDuplicate(): void
    {
        $this->assertTrue(Cron::scheduleSingleEventUpdateId(1));
        $timestamp = wp_next_scheduled(Cron::HOOK_UPDATE_ID, [1]);
        $this->assertIsInt($timestamp);

        $this->assertTrue(Cron::scheduleSingleEventUpdateId(1));
        $this->assertSame($timestamp, wp_next_scheduled(Cron::HOOK_UPDATE_ID, [1]));
        wp_unschedule_hook(Cron::HOOK_UPDATE_ID);
    }
}
