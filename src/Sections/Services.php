<?php
declare(strict_types=1);

namespace Sections;

/** E2: services from Content → Services, as cards or a list, with prices and Book buttons. */
final class Services extends Section
{
    public const KEY = 'services';
    public const LABEL = 'Services';
    public const DESCRIPTION = 'Your services with image, summary, price and duration, as cards or a list, each with a Book button.';
    public const GROUP = 'Business';

    public static function schema(): array
    {
        return array_merge(self::headerFields('What we do'), [
            self::headLayoutField('split'),
            ['key' => 'layout', 'type' => 'select', 'label' => 'Layout', 'options' => ['grid' => 'Cards', 'list' => 'List'], 'default' => 'grid'],
            ['key' => 'category', 'type' => 'select', 'label' => 'Category', 'options' => 'service_category_any_options', 'default' => ''],
            ['key' => 'show_prices', 'type' => 'checkbox', 'label' => 'Show prices and durations', 'default' => true],
            self::countField(6, 24),
        ], self::linkFields('All services', '/services'));
    }

    public static function data(array $settings, array $ctx): array
    {
        return ['services' => services_published((string) $settings['category'], (int) $settings['count'], true)];
    }
}
