<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpMediaSortableFilesize;

use PHPUnit\Framework\Attributes\CoversClass;
use TheFrosty\WpMediaSortableFilesize\FileSizeMeta;
use TheFrosty\WpMediaSortableFilesize\WpAdmin\Columns\FileSize;
use function get_post_meta;
use function is_admin;
use function update_post_meta;
use function wp_get_attachment_metadata;
use function wp_update_attachment_metadata;

/**
 * Class FileSizeMetaTest
 * The plugin registers FileSizeMeta on every request, so these run with its hooks already added.
 * @package TheFrosty\Tests\WpMediaSortableFilesize
 */
#[CoversClass(FileSizeMeta::class)]
class FileSizeMetaTest extends TestCase
{

    public function testUploadsOutsideTheAdminGetTheFilesizeMeta(): void
    {
        $this->assertFalse(is_admin());
        $attachment_id = $this->createImageAttachment();

        $this->assertSame(
            (string)$this->getFileSizeFromDisk($attachment_id),
            get_post_meta($attachment_id, FileSize::META_KEY, true)
        );
    }

    public function testUpdatedAttachmentMetadataResyncsTheFilesize(): void
    {
        $attachment_id = $this->createImageAttachment();
        update_post_meta($attachment_id, FileSize::META_KEY, 1);

        $metadata = wp_get_attachment_metadata($attachment_id);
        $metadata['image_meta']['title'] = 'Edited';
        wp_update_attachment_metadata($attachment_id, $metadata);

        $this->assertSame(
            (string)$this->getFileSizeFromDisk($attachment_id),
            get_post_meta($attachment_id, FileSize::META_KEY, true)
        );
    }

    public function testOtherMetaKeysAreIgnored(): void
    {
        $attachment_id = $this->createImageAttachment();
        update_post_meta($attachment_id, FileSize::META_KEY, 1);

        update_post_meta($attachment_id, '_wp_attachment_image_alt', 'Alt text');

        $this->assertSame('1', get_post_meta($attachment_id, FileSize::META_KEY, true));
    }

    public function testUpdateWithAMissingFile(): void
    {
        $attachment_id = self::factory()->attachment->create_object(
            ['file' => 'missing.png', 'post_mime_type' => 'image/png']
        );

        $this->assertFalse(FileSizeMeta::update($attachment_id));
        $this->assertSame('', get_post_meta($attachment_id, FileSize::META_KEY, true));
    }
}
