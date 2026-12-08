<?php
declare(strict_types=1);

namespace Sections;

/** E2: a price list: each service on a hairline row, its price at the right edge. */
final class PriceList extends Section
{
    public const KEY = 'price_list';
    public const LABEL = 'Price list';
    public const DESCRIPTION = 'Services and prices in rows, grouped by category, the price at the right edge.';
    public const GROUP = 'Business';

    public static function schema(): array
    {
        return array_merge(self::headerFields('Prices'), [
            self::headLayoutField('stacked'),
            ['key' => 'category', 'type' => 'select', 'label' => 'Category', 'options' => 'service_category_any_options', 'default' => ''],
            ['key' => 'show_summary', 'type' => 'checkbox', 'label' => 'Show each service’s summary', 'default' => true],
            ['key' => 'note', 'type' => 'textarea', 'label' => 'Note under the list (optional)', 'max' => 300, 'default' => ''],
        ], self::linkFields('', ''));
    }

    public static function data(array $settings, array $ctx): array
    {
        return ['groups' => services_by_category((string) $settings['category'])];
    }
}
