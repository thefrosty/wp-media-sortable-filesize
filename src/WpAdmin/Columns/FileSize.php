<?php

declare(strict_types=1);

namespace TheFrosty\WpMediaSortableFilesize\WpAdmin\Columns;

use TheFrosty\WpMediaSortableFilesize\WpAdmin\Cron;
use TheFrosty\WpUtilities\Plugin\AbstractContainerProvider;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestInterface;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestTrait;
use WP_Post;
use WP_Query;
use function __;
use function absint;
use function add_query_arg;
use function current_user_can;
use function esc_attr;
use function esc_attr__;
use function esc_html;
use function esc_html__;
use function esc_html_e;
use function esc_url;
use function get_attached_file;
use function get_post_meta;
use function get_transient;
use function in_array;
use function is_admin;
use function is_int;
use function is_numeric;
use function is_readable;
use function is_string;
use function printf;
use function remove_query_arg;
use function size_format;
use function sprintf;
use function strtoupper;
use function wp_count_posts;
use function wp_filesize;
use function wp_get_attachment_metadata;
use function wp_get_original_image_path;
use function wp_nonce_url;
use function wp_safe_redirect;
use function wp_verify_nonce;

/**
 * Class FileSize
 * @package TheFrosty\WpMediaSortableFilesize\WpAdmin\Columns
 */
class FileSize extends AbstractContainerProvider implements HttpFoundationRequestInterface
{

    use HttpFoundationRequestTrait;

    final public const META_KEY = '_filesize';
    final public const NONCE_ACTION = '_wp_attachment_metadata_filesize';
    final public const NONCE_NAME = 'nonce';
    final public const string ORDER_ASC = 'ASC';
    final public const string ORDER_DESC = 'DESC';
    final public const string QUERY_ATTACHMENT_ID = 'attachment_id';
    final public const string QUERY_SCHEDULED = 'scheduled';
    final public const string QUERY_VAR_ORDER = 'media_sortable_filesize_order';
    final public const string SORT_JOIN_ALIAS = 'media_sortable_filesize';

    /**
     * Get the attachment filesize.
     * @param int $attachment_id
     * @param string|null $message
     */
    public static function getFileSize(int $attachment_id, ?string $message = null): void
    {
        $metadata = wp_get_attachment_metadata($attachment_id);
        if (isset($metadata['filesize']) && is_int($metadata['filesize'])) {
            echo $message ?? '';
            echo esc_html(size_format($metadata['filesize']));
            return;
        }

        // If empty, try to read the attached file filesize via PHP.
        $file = get_attached_file($attachment_id);
        // Make sure it's readable (on file-system).
        if (!is_string($file) || !is_readable($file)) {
            esc_html_e('File not found', 'wp-media-sortable-filesize');
            return;
        }

        echo $message ?? '';
        echo esc_html(size_format(wp_filesize($file)));
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addFilter('media_row_actions', [$this, 'mediaRowActions'], 10, 2);
        $this->addFilter('manage_media_columns', [$this, 'manageMediaColumns']);
        $this->addFilter('manage_upload_sortable_columns', [$this, 'manageUploadSortableColumns']);
        $this->addAction('manage_media_custom_column', [$this, 'manageMediaCustomColumn'], 10, 2);
        $this->addAction('load-upload.php', [$this, 'loadUploadPhp']);
    }

    /**
     * Add a new refresh filesize to the media row actions.
     * This allows users to refresh the custom post meta value if the file was changed externally or by a 3rd party.
     * @param array $actions
     * @param WP_Post $post
     * @return array
     */
    protected function mediaRowActions(array $actions, WP_Post $post): array
    {
        if (!current_user_can('edit_post', $post->ID)) {
            return $actions;
        }

        $actions['refresh_filesize'] = sprintf(
            '<a href="%1$s">%2$s</a>',
            esc_url(
                wp_nonce_url(
                    add_query_arg(['action' => self::NONCE_ACTION, self::QUERY_ATTACHMENT_ID => $post->ID]),
                    self::NONCE_ACTION,
                    self::NONCE_NAME
                )
            ),
            esc_html__('Refresh filesize', 'wp-media-sortable-filesize')
        );

        return $actions;
    }

    /**
     * Add our column to the media columns array.
     * @param array $columns
     * @return array
     */
    protected function manageMediaColumns(array $columns): array
    {
        $columns[self::META_KEY] = __('File Size', 'wp-media-sortable-filesize');

        return $columns;
    }

    /**
     * Add our column to the media columns sortable array.
     * @param array $columns
     * @return array
     */
    protected function manageUploadSortableColumns(array $columns): array
    {
        $columns[self::META_KEY] = self::META_KEY;

        return $columns;
    }

    /**
     * Display our custom column data.
     * @param string $column_name
     * @param int $attachment_id
     */
    protected function manageMediaCustomColumn(string $column_name, int $attachment_id): void
    {
        if ($column_name === self::META_KEY) {
            // First, try to get our attachment custom key value.
            $filesize = get_post_meta($attachment_id, self::META_KEY, true);
            $has_meta = is_numeric($filesize);

            if ($has_meta) {
                echo esc_html($this->sizeFormat($filesize));
                $this->getIntermediateFilesizeHtml($attachment_id);
                return;
            }

            $warning = sprintf(
                '<span class="dashicons dashicons-warning" title="%1$s" aria-hidden="true"></span>' .
                '<span class="screen-reader-text">%1$s</span>&nbsp;',
                esc_attr__('Missing attachment meta key, reading from meta or file.', 'wp-media-sortable-filesize')
            );

            // Second, try to get the attachment metadata filesize.
            self::getFileSize($attachment_id, $warning);
        }
    }

    /**
     * Additional class hooks that should only trigger on the current page "upload.php".
     */
    protected function loadUploadPhp(): void
    {
        $this->addAction('restrict_manage_posts', [$this, 'restrictManagePosts']);
        $this->addAction('admin_print_styles', [$this, 'adminPrintStyles']);
        $this->addAction('pre_get_posts', [$this, 'preGetPosts']);
        $this->addFilter('posts_clauses', [$this, 'postsClauses'], 10, 2);
        $this->addAction('load-upload.php', [$this, 'handleIndexRequest'], 20);
    }

    /**
     * Schedule the indexing cron event (all attachments, or one with `attachment_id`) from the "Index Media" button or
     * the "Refresh filesize" row action, then redirect back to the Media Library.
     */
    protected function handleIndexRequest(): void
    {
        $query = $this->getRequest()->query;
        if (
            $query->get('action') !== self::NONCE_ACTION ||
            !wp_verify_nonce((string)$query->get(self::NONCE_NAME, ''), self::NONCE_ACTION)
        ) {
            return;
        }

        // Single attachment cron event.
        if ($query->has(self::QUERY_ATTACHMENT_ID)) {
            $attachment_id = absint($query->get(self::QUERY_ATTACHMENT_ID));
            if ($attachment_id === 0 || !current_user_can('edit_post', $attachment_id)) {
                return;
            }
            $this->safeRedirect(Cron::scheduleSingleEventUpdateId($attachment_id));
        }

        // All attachment's cron event.
        if (!current_user_can('upload_files')) {
            return;
        }
        $this->safeRedirect(Cron::scheduleSingleEventUpdateMeta());
    }

    /**
     * Add our button to the upload list view page.
     */
    protected function restrictManagePosts(): void
    {
        $total = wp_count_posts('attachment')->inherit;
        $count = get_transient(Cron::TRANSIENT);
        if ($count === false) {
            Cron::scheduleSingleEventCount();
        }
        printf(
            '<a href="%1$s" title="%3$s" class="button hide-if-no-js" style="margin-right:8px">%2$s</a>',
            esc_url(
                wp_nonce_url(
                    add_query_arg('action', self::NONCE_ACTION),
                    self::NONCE_ACTION,
                    self::NONCE_NAME
                )
            ),
            sprintf(
                '%1$s %2$s',
                esc_html__('Index Media', 'wp-media-sortable-filesize'),
                !is_numeric($count) ? '' : esc_html(
                    sprintf(
                        /* translators: 1: attachments missing the filesize meta, 2: total attachments. */
                        __('(Total: %1$d/%2$d)', 'wp-media-sortable-filesize'),
                        $count,
                        $total
                    )
                )
            ),
            esc_attr__('Schedule the media filesize meta index cron to run now', 'wp-media-sortable-filesize')
        );
    }

    /**
     * Print our column style.
     */
    protected function adminPrintStyles(): void
    {
        $column = esc_attr(self::META_KEY);
        echo <<<STYLE
        <style>.fixed .column-$column {width: 10%}</style>
STYLE;
    }

    /**
     * Filter the attachments by filesize.
     * @param WP_Query $query
     */
    protected function preGetPosts(WP_Query $query): void
    {
        global $pagenow;

        if (
            !is_admin() ||
            $pagenow !== 'upload.php' ||
            !$query->is_main_query() ||
            !$this->getRequest()->query->has('orderby') ||
            $this->getRequest()->query->get('orderby') !== self::META_KEY
        ) {
            return;
        }

        $order = strtoupper((string)$this->getRequest()->query->get('order', self::ORDER_DESC));
        $order = in_array($order, [self::ORDER_ASC, self::ORDER_DESC], true) ? $order : self::ORDER_DESC;
        $query->set(self::QUERY_VAR_ORDER, $order);
    }

    /**
     * Sort by the filesize meta with a LEFT JOIN, so attachments that aren't indexed yet stay in the list (sorted
     * together at the end, largest first; at the start for ascending). `meta_key` with `orderby` would INNER JOIN and
     * hide them.
     * @param array $clauses
     * @param WP_Query $query
     * @return array
     */
    protected function postsClauses(array $clauses, WP_Query $query): array
    {
        global $wpdb;

        $order = $query->get(self::QUERY_VAR_ORDER);
        if (!in_array($order, [self::ORDER_ASC, self::ORDER_DESC], true)) {
            return $clauses;
        }

        $alias = self::SORT_JOIN_ALIAS;
        $clauses['join'] .= $wpdb->prepare(
            " LEFT JOIN {$wpdb->postmeta} AS {$alias}" .
            " ON ({$alias}.post_id = {$wpdb->posts}.ID AND {$alias}.meta_key = %s)",
            self::META_KEY
        );
        $clauses['orderby'] = "CAST({$alias}.meta_value AS UNSIGNED) {$order}, {$wpdb->posts}.ID {$order}";

        return $clauses;
    }

    /**
     * Calculates the total generated sizes of all intermediate image sizes.
     * @param int $attachment_id
     * @return int
     */
    private function getIntermediateFilesize(int $attachment_id): int
    {
        $meta = wp_get_attachment_metadata($attachment_id);
        $size = 0;
        if (isset($meta['sizes'])) {
            foreach ($meta['sizes'] as $sizes) {
                $size += $sizes['filesize'] ?? 0;
            }
        }
        if (isset($meta['original_image']) && wp_get_original_image_path($attachment_id)) {
            $size += wp_filesize(wp_get_original_image_path($attachment_id));
        }

        return absint($size);
    }

    /**
     * Get the intermediate image sizes HTML output.
     * @param int $attachment_id
     */
    private function getIntermediateFilesizeHtml(int $attachment_id): void
    {
        $size = $this->getIntermediateFilesize($attachment_id);
        if ($size > 0) {
            printf(
                '<br><small title="%2$s">&plus; %1$s<span class="screen-reader-text"> %2$s</span></small>',
                esc_html($this->sizeFormat($size)),
                esc_attr__('Additional intermediate image sizes added together.', 'wp-media-sortable-filesize')
            );
        }
    }

    /**
     * Redirect back to the Media Library without our query args, then exit.
     * @param bool $scheduled Whether the cron event is scheduled.
     * @return never
     */
    private function safeRedirect(bool $scheduled): never
    {
        wp_safe_redirect(
            add_query_arg(
                self::QUERY_SCHEDULED,
                (int)$scheduled,
                remove_query_arg(
                    ['action', self::QUERY_ATTACHMENT_ID, self::NONCE_NAME, self::QUERY_SCHEDULED],
                    $this->getRequest()->getRequestUri()
                )
            )
        );
        exit;
    }

    /**
     * Helper to get the size format with 2 decimals.
     * @param int|string $bytes
     * @return string
     */
    private function sizeFormat(int | string $bytes): string
    {
        return size_format($bytes);
    }
}
