<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpMediaSortableFilesize;

use ReflectionProperty;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpUtilities\Plugin\Plugin;
use TheFrosty\WpUtilities\Plugin\PluginFactory;
use WP_UnitTestCase;
use function add_filter;
use function dirname;
use function get_attached_file;
use function is_string;
use function wp_filesize;

/**
 * Class TestCase
 * @package TheFrosty\Tests\WpMediaSortableFilesize
 */
abstract class TestCase extends WP_UnitTestCase
{

    public const string PLUGIN_SLUG = 'media-sortable-filesize';

    /** @var Plugin $plugin */
    protected Plugin $plugin;

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->plugin = PluginFactory::getInstance(self::PLUGIN_SLUG);
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        $this->remove_added_uploads();
        parent::tearDown();
    }

    /**
     * Upload the test image as a new attachment (with its generated intermediate sizes).
     * @return int Attachment ID.
     */
    protected function createImageAttachment(): int
    {
        return self::factory()->attachment->create_upload_object(dirname(__DIR__) . '/assets/image.png');
    }

    /**
     * The attachment's file size, read from disk.
     * @param int $attachment_id
     * @return int
     */
    protected function getFileSizeFromDisk(int $attachment_id): int
    {
        $file = get_attached_file($attachment_id);
        $this->assertTrue(is_string($file));

        return (int)wp_filesize($file);
    }

    /**
     * Make `wp_redirect()` throw a RedirectException, so redirect-and-exit code paths can be tested.
     */
    protected function throwOnRedirect(): void
    {
        add_filter('wp_redirect', static function (string $location): never {
            throw new RedirectException($location);
        });
    }

    /**
     * Replace the Request a class that uses HttpFoundationRequestTrait holds (its setRequest() only sets it once).
     * @param class-string $class_name
     * @param Request $request
     */
    protected function setRequest(string $class_name, Request $request): void
    {
        new ReflectionProperty($class_name, 'request')->setValue(null, $request);
    }
}
