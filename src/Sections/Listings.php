<?php
declare(strict_types=1);

namespace Sections;

/** K2: businesses and products as cards, each with a button to its approved website or to the enquiry form. */
final class Listings extends Section
{
    public const KEY = 'listings';
    public const LABEL = 'Businesses and products';
    public const DESCRIPTION = 'Your businesses, products or partners as cards, each with a button to its official website or to your enquiry form.';
    public const GROUP = 'Business';

    public static function schema(): array
    {
        return array_merge(self::headerFields('Our businesses and products'), [
            self::headLayoutField('split'),
            ['key' => 'category', 'type' => 'select', 'label' => 'Category', 'options' => 'listing_category_any_options', 'default' => ''],
            ['key' => 'show_readiness', 'type' => 'checkbox', 'label' => 'Show how far each one is (available, pilot …)', 'default' => true],
            self::countField(12, 48),
        ], self::linkFields());
    }

    public static function data(array $settings, array $ctx): array
    {
        $rows = listings_public((string) $settings['category'], (int) $settings['count']);
        media_preload(array_merge(array_column($rows, 'cover_media_id'), array_column($rows, 'logo_media_id')));
        return ['listings' => $rows];
    }
}
