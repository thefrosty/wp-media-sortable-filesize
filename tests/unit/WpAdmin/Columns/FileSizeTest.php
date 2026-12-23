<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpMediaSortableFilesize\WpAdmin\Columns;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\Tests\WpMediaSortableFilesize\RedirectException;
use TheFrosty\Tests\WpMediaSortableFilesize\TestCase;
use TheFrosty\WpMediaSortableFilesize\FileSizeMeta;
use TheFrosty\WpMediaSortableFilesize\WpAdmin\Columns\FileSize;
use TheFrosty\WpMediaSortableFilesize\WpAdmin\Cron;
use WP_Query;
use function apply_filters;
use function delete_post_meta;
use function do_action;
use function get_post;
use function ob_get_clean;
use function ob_start;
use function set_current_screen;
use function size_format;
use function update_post_meta;
use function wp_create_nonce;
use function wp_next_scheduled;
use function wp_set_current_user;

/**
 * Class FileSizeTest
 * @package TheFrosty\Tests\WpMediaSortableFilesize\WpAdmin\Columns
 */
#[CoversClass(FileSize::class)]
#[UsesClass(Cron::class)]
#[UsesClass(FileSizeMeta::class)]
class FileSizeTest extends TestCase
{

    private const int FILESIZE = 2048;
    private const string UPLOAD_PHP = '/wp-admin/upload.php';

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        $file_size = new FileSize();
        $file_size->setPlugin($this->plugin);
        $file_size->addHooks();
    }

    public function testManageMediaColumnsAddsTheColumn(): void
    {
        $columns = apply_filters('manage_media_columns', ['title' => 'File']);

        $this->assertArrayHasKey(FileSize::META_KEY, $columns);
        $this->assertArrayHasKey('title', $columns);
    }

    public function testManageUploadSortableColumnsSortsByTheMetaKey(): void
    {
        $columns = apply_filters('manage_upload_sortable_columns', []);

        $this->assertSame([FileSize::META_KEY => FileSize::META_KEY], $columns);
    }

    public function testMediaRowActionsAddsTheRefreshLink(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $attachment_id = self::factory()->attachment->create();
        $actions = apply_filters('media_row_actions', [], get_post($attachment_id), false);

        $this->assertArrayHasKey('refresh_filesize', $actions);
        $this->assertStringContainsString('attachment_id=' . $attachment_id, $actions['refresh_filesize']);
        $this->assertStringContainsString(FileSize::NONCE_NAME . '=', $actions['refresh_filesize']);
    }

    public function testMediaRowActionsHidesTheRefreshLinkWithoutAccess(): void
    {
        $attachment_id = self::factory()->attachment->create();
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));

        $this->assertSame([], apply_filters('media_row_actions', [], get_post($attachment_id), false));
    }

    public function testCustomColumnShowsTheStoredSize(): void
    {
        $attachment_id = $this->createImageAttachment();
        update_post_meta($attachment_id, FileSize::META_KEY, self::FILESIZE);

        $output = $this->renderColumn(FileSize::META_KEY, $attachment_id);

        $this->assertStringStartsWith(size_format(self::FILESIZE), $output);
        $this->assertStringNotContainsString('dashicons-warning', $output);
    }

    public function testCustomColumnFallsBackToTheFileWithAWarning(): void
    {
        $attachment_id = $this->createImageAttachment();
        delete_post_meta($attachment_id, FileSize::META_KEY);

        $output = $this->renderColumn(FileSize::META_KEY, $attachment_id);

        $this->assertStringContainsString('dashicons-warning', $output);
    }

    public function testCustomColumnWithAMissingFile(): void
    {
        $attachment_id = self::factory()->attachment->create_object(
            ['file' => 'missing.png', 'post_mime_type' => 'image/png']
        );

        $output = $this->renderColumn(FileSize::META_KEY, $attachment_id);

        $this->assertStringContainsString('File not found', $output);
    }

    public function testCustomColumnIgnoresOtherColumns(): void
    {
        $attachment_id = self::factory()->attachment->create();

        $this->assertSame('', $this->renderColumn('title', $attachment_id));
    }

    public function testRefreshRequestSchedulesTheAttachmentEvent(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $attachment_id = self::factory()->attachment->create();
        $this->setIndexRequest([FileSize::QUERY_ATTACHMENT_ID => (string)$attachment_id]);

        $location = $this->loadUploadPhp();

        $this->assertIsInt(wp_next_scheduled(Cron::HOOK_UPDATE_ID, [$attachment_id]));
        $this->assertStringContainsString(FileSize::QUERY_SCHEDULED . '=1', $location);
        $this->assertStringNotContainsString(FileSize::NONCE_NAME . '=', $location);
    }

    public function testRefreshRequestNeedsEditPost(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        $attachment_id = self::factory()->attachment->create();
        $this->setIndexRequest([FileSize::QUERY_ATTACHMENT_ID => (string)$attachment_id]);

        $this->assertNull($this->loadUploadPhp());
        $this->assertFalse(wp_next_scheduled(Cron::HOOK_UPDATE_ID, [$attachment_id]));
    }

    public function testIndexRequestSchedulesTheMetaEvent(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'author']));
        $this->setIndexRequest();

        $location = $this->loadUploadPhp();

        $this->assertIsInt(wp_next_scheduled(Cron::HOOK_UPDATE_META));
        $this->assertStringContainsString(FileSize::QUERY_SCHEDULED . '=1', $location);
    }

    public function testIndexRequestNeedsAValidNonce(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $this->setIndexRequest([FileSize::NONCE_NAME => 'invalid']);

        $this->assertNull($this->loadUploadPhp());
        $this->assertFalse(wp_next_scheduled(Cron::HOOK_UPDATE_META));
    }

    public function testSortingAscendingKeepsAttachmentsWithoutTheMeta(): void
    {
        [$small, $big, $none] = $this->createSortableAttachments();

        $this->assertSame([$none, $small, $big], $this->querySortedAttachments(FileSize::ORDER_ASC));
    }

    public function testSortingDescendingPutsAttachmentsWithoutTheMetaLast(): void
    {
        [$small, $big, $none] = $this->createSortableAttachments();

        $this->assertSame([$big, $small, $none], $this->querySortedAttachments('desc'));
    }

    public function testSortingWithAnInvalidOrderFallsBackToDescending(): void
    {
        [$small, $big, $none] = $this->createSortableAttachments();

        $this->assertSame([$big, $small, $none], $this->querySortedAttachments('sideways'));
    }

    /**
     * Create three attachments: a small and a big one with the filesize meta, and one without it.
     * @return int[]
     */
    private function createSortableAttachments(): array
    {
        $small = self::factory()->attachment->create();
        $big = self::factory()->attachment->create();
        $none = self::factory()->attachment->create();
        update_post_meta($small, FileSize::META_KEY, self::FILESIZE);
        update_post_meta($big, FileSize::META_KEY, self::FILESIZE * self::FILESIZE);

        return [$small, $big, $none];
    }

    /**
     * Run the Media Library main query sorted by the File Size column.
     * @param string $order
     * @return int[]
     */
    private function querySortedAttachments(string $order): array
    {
        global $pagenow, $wp_the_query;

        $previous_pagenow = $pagenow;
        $previous_query = $wp_the_query;
        $pagenow = 'upload.php';
        set_current_screen('upload');
        $this->setRequest(
            FileSize::class,
            Request::create(self::UPLOAD_PHP, Request::METHOD_GET, ['orderby' => FileSize::META_KEY, 'order' => $order])
        );
        do_action('load-upload.php');

        $wp_the_query = new WP_Query();
        $ids = $wp_the_query->query([
            'fields' => 'ids',
            'post_status' => 'inherit',
            'post_type' => 'attachment',
            'posts_per_page' => -1,
        ]);

        $pagenow = $previous_pagenow;
        $wp_the_query = $previous_query;
        set_current_screen('front');

        return $ids;
    }

    /**
     * Set the FileSize request to an "Index Media" request (with a valid nonce, unless overridden).
     * @param array $query Additional query args.
     */
    private function setIndexRequest(array $query = []): void
    {
        $this->setRequest(
            FileSize::class,
            Request::create(self::UPLOAD_PHP, Request::METHOD_GET, [
                'action' => FileSize::NONCE_ACTION,
                FileSize::NONCE_NAME => wp_create_nonce(FileSize::NONCE_ACTION),
                ...$query,
            ])
        );
    }

    /**
     * Fire `load-upload.php`, returning the redirect location (or null when it didn't redirect).
     * @return string|null
     */
    private function loadUploadPhp(): ?string
    {
        $this->throwOnRedirect();
        try {
            do_action('load-upload.php');
        } catch (RedirectException $exception) {
            return $exception->location;
        }

        return null;
    }

    /**
     * Render the custom column for an attachment.
     * @param string $column_name
     * @param int $attachment_id
     * @return string
     */
    private function renderColumn(string $column_name, int $attachment_id): string
    {
        ob_start();
        do_action('manage_media_custom_column', $column_name, $attachment_id);

        return (string)ob_get_clean();
    }
}
