<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpMediaSortableFilesize\WpAdmin\Columns;

use PHPUnit\Framework\Attributes\CoversClass;
use TheFrosty\Tests\WpMediaSortableFilesize\TestCase;
use TheFrosty\WpMediaSortableFilesize\WpAdmin\Columns\FileSize;
use function apply_filters;
use function delete_post_meta;
use function do_action;
use function get_post;
use function get_post_meta;
use function ob_get_clean;
use function ob_start;
use function size_format;
use function update_post_meta;

/**
 * Class FileSizeTest
 * @package TheFrosty\Tests\WpMediaSortableFilesize\WpAdmin\Columns
 */
#[CoversClass(FileSize::class)]
class FileSizeTest extends TestCase
{

    private const int FILESIZE = 2048;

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
        $attachment_id = self::factory()->attachment->create();
        $actions = apply_filters('media_row_actions', [], get_post($attachment_id), false);

        $this->assertArrayHasKey('refresh_filesize', $actions);
        $this->assertStringContainsString('attachment_id=' . $attachment_id, $actions['refresh_filesize']);
        $this->assertStringContainsString(FileSize::NONCE_NAME . '=', $actions['refresh_filesize']);
    }

    public function testNewUploadsGetTheFilesizeMeta(): void
    {
        $attachment_id = $this->createImageAttachment();

        $this->assertSame(
            (string)$this->getFileSizeFromDisk($attachment_id),
            get_post_meta($attachment_id, FileSize::META_KEY, true)
        );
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
