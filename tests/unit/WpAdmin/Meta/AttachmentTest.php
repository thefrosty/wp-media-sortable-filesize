<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpMediaSortableFilesize\WpAdmin\Meta;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\Tests\WpMediaSortableFilesize\TestCase;
use TheFrosty\WpMediaSortableFilesize\FileSizeMeta;
use TheFrosty\WpMediaSortableFilesize\ServiceProvider;
use TheFrosty\WpMediaSortableFilesize\WpAdmin\Meta\Attachment;
use WP_Post;
use function do_action;
use function get_post;
use function is_array;
use function ob_get_clean;
use function ob_start;
use function size_format;
use function wp_get_attachment_metadata;

/**
 * Class AttachmentTest
 * @package TheFrosty\Tests\WpMediaSortableFilesize\WpAdmin\Meta
 */
#[CoversClass(Attachment::class)]
#[UsesClass(FileSizeMeta::class)]
#[UsesClass(ServiceProvider::class)]
class AttachmentTest extends TestCase
{

    private const string CONTEXT = 'side';
    private const string PRIORITY = 'default';
    private const string SCREEN = 'attachment';

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        require_once ABSPATH . 'wp-admin/includes/template.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
        require_once ABSPATH . 'wp-admin/includes/screen.php';
        $attachment = new Attachment($this->plugin->getContainer());
        $attachment->setPlugin($this->plugin);
        $attachment->addHooks();
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        unset($GLOBALS['wp_meta_boxes']);
        parent::tearDown();
    }

    public function testMetaBoxIsAddedForImages(): void
    {
        $post = get_post($this->createImageAttachment());
        do_action('add_meta_boxes_attachment', $post);

        $this->assertIsArray($this->getMetaBox());
    }

    public function testMetaBoxIsNotAddedForOtherAttachments(): void
    {
        $post = get_post(
            self::factory()->attachment->create_object(['file' => 'file.pdf', 'post_mime_type' => 'application/pdf'])
        );
        do_action('add_meta_boxes_attachment', $post);

        $this->assertNull($this->getMetaBox());
    }

    public function testMetaBoxListsTheGeneratedSizes(): void
    {
        $post = get_post($this->createImageAttachment());
        $metadata = wp_get_attachment_metadata($post->ID);
        $this->assertNotEmpty($metadata['sizes']);

        $output = $this->renderMetaBox($post);

        foreach ($metadata['sizes'] as $size => $data) {
            $this->assertStringContainsString($size . ':', $output);
            $this->assertStringContainsString(size_format($data['filesize']), $output);
        }
        // Registered sizes larger than the 400×300 test image aren't generated, so they aren't listed.
        $this->assertStringNotContainsString('large:', $output);
    }

    public function testMetaBoxWithoutSizes(): void
    {
        $post = get_post(
            self::factory()->attachment->create_object(['file' => 'image.png', 'post_mime_type' => 'image/png'])
        );

        $this->assertStringContainsString('No intermediate sizes.', $this->renderMetaBox($post));
    }

    /**
     * Get our registered meta box.
     * @return array|null
     */
    private function getMetaBox(): ?array
    {
        global $wp_meta_boxes;

        $box = $wp_meta_boxes[self::SCREEN][self::CONTEXT][self::PRIORITY][Attachment::META_BOX_ID] ?? null;

        return is_array($box) ? $box : null;
    }

    /**
     * Register and render the meta box for an attachment.
     * @param WP_Post $post
     * @return string
     */
    private function renderMetaBox(WP_Post $post): string
    {
        do_action('add_meta_boxes_attachment', $post);
        $box = $this->getMetaBox();
        $this->assertIsArray($box);

        ob_start();
        $box['callback']($post);

        return (string)ob_get_clean();
    }
}
