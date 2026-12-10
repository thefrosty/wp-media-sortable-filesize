<?php

declare(strict_types=1);

namespace TheFrosty\WpMediaSortableFilesize\WpAdmin;

use TheFrosty\WpMediaSortableFilesize\WpAdmin\Columns\FileSize;
use TheFrosty\WpUtilities\Api\WpQueryTrait;
use TheFrosty\WpUtilities\Plugin\AbstractContainerProvider;
use function get_attached_file;
use function get_post_meta;
use function is_readable;
use function is_string;
use function set_time_limit;
use function set_transient;
use function time;
use function update_post_meta;
use function wp_filesize;
use function wp_next_scheduled;
use function wp_schedule_single_event;
use const WEEK_IN_SECONDS;

/**
 * Class Cron
 * @package TheFrosty\WpMediaSortableFilesize\WpAdmin
 */
class Cron extends AbstractContainerProvider
{

    use WpQueryTrait;

    final public const string HOOK_UPDATE_META = 'wp_media_sortable_filesize';
    final public const string HOOK_UPDATE_COUNT = 'wp_media_sortable_filesize_count';
    final public const string HOOK_UPDATE_ID = 'wp_media_sortable_filesize_id';

    final public const string TRANSIENT = 'wp_media_sortable_filesize_count';

    /**
     * Seconds the indexing event asks PHP for (`set_time_limit()`).
     */
    final public const int TIME_LIMIT = 60;

    /**
     * Seconds the indexing event works for before it stops and schedules the rest, leaving headroom under TIME_LIMIT.
     */
    final public const int TIME_BUDGET = 45;

    private const string POST_TYPE = 'attachment';
    private const string POST_STATUS = 'inherit';

    /**
     * Helper method to trigger a re-count event.
     */
    public static function scheduleSingleEventCount(): void
    {
        self::scheduleSingleEvent(self::HOOK_UPDATE_COUNT);
    }

    /**
     * Helper method to trigger the indexing event for every attachment missing the filesize meta.
     * @return bool Whether the event is scheduled (now, or already).
     */
    public static function scheduleSingleEventUpdateMeta(): bool
    {
        return self::scheduleSingleEvent(self::HOOK_UPDATE_META);
    }

    /**
     * Helper method to trigger a single attachment's filesize refresh.
     * @param int $attachment_id
     * @return bool Whether the event is scheduled (now, or already).
     */
    public static function scheduleSingleEventUpdateId(int $attachment_id): bool
    {
        return self::scheduleSingleEvent(self::HOOK_UPDATE_ID, [$attachment_id]);
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction(self::HOOK_UPDATE_META, [$this, 'updateAllAttachmentsPostMeta']);
        $this->addAction(self::HOOK_UPDATE_COUNT, [$this, 'updateAttachmentCount']);
        $this->addAction(self::HOOK_UPDATE_ID, [$this, 'updateAttachmentIdMeta']);
    }

    /**
     * Store the filesize meta of every attachment missing it, then cache the count of the ones left.
     * When the time budget runs out, the rest are left to another indexing event.
     */
    protected function updateAllAttachmentsPostMeta(): void
    {
        set_time_limit(self::TIME_LIMIT);
        $start = time();

        foreach ($this->getAttachmentIdsMissingMeta() as $attachment_id) {
            if (time() - $start >= self::TIME_BUDGET) {
                self::scheduleSingleEventUpdateMeta();
                break;
            }
            $this->updateFilesizeMeta($attachment_id);
        }

        $this->updateAttachmentCount();
    }

    /**
     * Cache the count of attachments missing the filesize meta.
     */
    protected function updateAttachmentCount(): void
    {
        $query = $this->wpQuery(self::POST_TYPE, [
            ...$this->getMissingMetaQueryArgs(),
            'fields' => 'ids',
            'no_found_rows' => false,
            'posts_per_page' => 1,
        ]);
        set_transient(self::TRANSIENT, $query->found_posts, WEEK_IN_SECONDS);
    }

    /**
     * Update the attachment filesize post meta.
     * @param int|string $attachment_id Cron event args come back as stored, so older events may hold a string.
     */
    protected function updateAttachmentIdMeta(int|string $attachment_id): void
    {
        $this->updateFilesizeMeta((int)$attachment_id);
        self::scheduleSingleEventCount();
    }

    /**
     * Schedule a single event to run now, unless the same event is already scheduled.
     * @param string $hook
     * @param array $args
     * @return bool Whether the event is scheduled (now, or already).
     */
    private static function scheduleSingleEvent(string $hook, array $args = []): bool
    {
        if (wp_next_scheduled($hook, $args) !== false) {
            return true;
        }

        return wp_schedule_single_event(time(), $hook, $args) === true;
    }

    /**
     * Store an attachment's filesize meta from the file on disk.
     * @param int $attachment_id
     * @return bool Whether the file was found.
     */
    private function updateFilesizeMeta(int $attachment_id): bool
    {
        $file = get_attached_file($attachment_id);
        // Make sure it's readable (on file-system).
        if (!is_string($file) || !is_readable($file)) {
            return false;
        }
        update_post_meta($attachment_id, FileSize::META_KEY, wp_filesize($file));

        return true;
    }

    /**
     * Get the IDs of all attachments missing the filesize meta (uncached, so counts aren't stale after indexing).
     * @return int[]
     */
    private function getAttachmentIdsMissingMeta(): array
    {
        return $this->wpQueryGetAllIds(self::POST_TYPE, $this->getMissingMetaQueryArgs());
    }

    /**
     * WP_Query args for attachments without the filesize meta.
     * @return array
     */
    private function getMissingMetaQueryArgs(): array
    {
        return [
            'post_status' => self::POST_STATUS,
            'meta_query' => [
                [
                    'key' => FileSize::META_KEY,
                    'compare' => 'NOT EXISTS',
                ],
            ],
        ];
    }
}
