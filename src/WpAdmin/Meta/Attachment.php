<?php

declare(strict_types=1);

namespace TheFrosty\WpMediaSortableFilesize\WpAdmin\Meta;

use TheFrosty\WpMediaSortableFilesize\ServiceProvider;
use TheFrosty\WpUtilities\Plugin\AbstractContainerProvider;
use TheFrosty\WpUtilities\Utils\View;
use TheFrosty\WpUtilities\Utils\Viewable;
use WP_Post;
use function __;
use function add_meta_box;
use function wp_attachment_is_image;
use function wp_get_attachment_metadata;

/**
 * Class Attachment
 * @package TheFrosty\WpMediaSortableFilesize\WpAdmin\Meta
 */
class Attachment extends AbstractContainerProvider
{

    use Viewable;

    final public const string META_BOX_ID = 'media-sortable-filesize-intermediate-sizes';
    final public const string VIEW = 'admin/meta/attachment';

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('add_meta_boxes_attachment', [$this, 'addMetaBoxes']);
    }

    /**
     * Register our attachment meta box, for images only (other attachments have no intermediate sizes).
     * @param WP_Post $post
     */
    protected function addMetaBoxes(WP_Post $post): void
    {
        if (!wp_attachment_is_image($post)) {
            return;
        }

        add_meta_box(
            self::META_BOX_ID,
            __('Intermediate File Sizes', 'wp-media-sortable-filesize'),
            function (WP_Post $post): void {
                $view = $this->getView(ServiceProvider::VIEW);
                if (!$view instanceof View) {
                    return;
                }
                $view->render(self::VIEW, [
                    'metadata' => wp_get_attachment_metadata($post->ID),
                    'post' => $post,
                ]);
            },
            'attachment',
            'side'
        );
    }
}
