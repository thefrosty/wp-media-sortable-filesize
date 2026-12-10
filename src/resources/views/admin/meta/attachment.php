<?php

declare(strict_types=1);

/**
 * Intermediate File Sizes meta box.
 * @var WP_Post $post The attachment.
 * @var array|false $metadata The attachment metadata.
 */

$post ??= get_post();
$metadata ??= wp_get_attachment_metadata($post->ID);
$items = [];
$item_format = '<li>%1$s: <a class="image-size-link" href="%2$s">%3$s &times; %4$s</a> (<strong>%5$s</strong>)</li>';

foreach ((is_array($metadata) ? $metadata['sizes'] ?? [] : []) as $size => $data) {
    $image = wp_get_attachment_image_src($post->ID, $size);
    if (!is_array($image)) {
        continue;
    }

    $items[] = sprintf(
        $item_format,
        esc_html((string)$size),
        esc_url($image[0]),
        esc_html((string)($data['width'] ?? $image[1])),
        esc_html((string)($data['height'] ?? $image[2])),
        esc_html(isset($data['filesize']) ? (string)size_format($data['filesize']) : '&mdash;')
    );
}

// This attachment has been "scaled" automatically by WordPress, so list the original upload too.
if (is_array($metadata) && isset($metadata['original_image'])) {
    $original_image = wp_get_original_image_path($post->ID);
    $image_size = is_string($original_image) ? wp_getimagesize($original_image) : false;
    if (is_array($image_size)) {
        $items[] = sprintf(
            $item_format,
            'original_image',
            esc_url((string)wp_get_original_image_url($post->ID)),
            esc_html((string)$image_size[0]),
            esc_html((string)$image_size[1]),
            esc_html((string)size_format((int)wp_filesize($original_image)))
        );
    }
}

if ($items === []) {
    printf('<p>%s</p>', esc_html__('No intermediate sizes.', 'wp-media-sortable-filesize'));

    return;
}

printf('<div><ul>%1$s</ul></div>', implode('', $items));
