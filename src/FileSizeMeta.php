<?php

declare(strict_types=1);

namespace TheFrosty\WpMediaSortableFilesize;

use TheFrosty\WpMediaSortableFilesize\WpAdmin\Columns\FileSize;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use function get_attached_file;
use function is_readable;
use function is_string;
use function update_post_meta;
use function wp_filesize;

/**
 * Class FileSizeMeta
 * Keeps the filesize meta in sync with the attached file. Registered on every request (not only in the admin), so
 * uploads through the REST API (the block editor, the media modal) and image edits are covered too.
 * @package TheFrosty\WpMediaSortableFilesize
 */
class FileSizeMeta extends AbstractHookProvider
{

    /**
     * The attachment metadata key WordPress (re)writes after an upload, an image edit or a regenerate.
     */
    final public const string ATTACHMENT_METADATA_KEY = '_wp_attachment_metadata';

    /**
     * Store an attachment's filesize meta from the file on disk.
     * @param int $attachment_id
     * @return bool Whether the file was found.
     */
    public static function update(int $attachment_id): bool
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
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('added_post_meta', [$this, 'syncFilesizeMeta'], 10, 3);
        $this->addAction('updated_post_meta', [$this, 'syncFilesizeMeta'], 10, 3);
    }

    /**
     * Update the filesize meta whenever the attachment metadata is added or updated.
     * `updated_post_meta` passes the meta ID as a string (it comes from a SELECT), so the IDs aren't typed int.
     * @param int|string $meta_id The meta ID after successful update.
     * @param int|string $object_id ID of the object metadata is for.
     * @param string $meta_key Metadata key.
     */
    protected function syncFilesizeMeta(int|string $meta_id, int|string $object_id, string $meta_key): void
    {
        if ($meta_key !== self::ATTACHMENT_METADATA_KEY) {
            return;
        }

        self::update((int)$object_id);
    }
}
