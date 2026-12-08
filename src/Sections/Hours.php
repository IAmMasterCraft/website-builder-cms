<?php
declare(strict_types=1);

namespace Sections;

/** E2: opening hours, "Open now", exceptions, address and a map link for one or every location. */
final class Hours extends Section
{
    public const KEY = 'hours';
    public const LABEL = 'Hours and location';
    public const DESCRIPTION = 'Opening hours with “Open now”, holidays and special hours, the address and a map link.';
    public const GROUP = 'Business';

    public static function schema(): array
    {
        return array_merge(self::headerFields('Opening hours'), [
            self::headLayoutField('stacked'),
            ['key' => 'location_id', 'type' => 'select', 'label' => 'Location', 'options' => 'business_location_any_options', 'default' => ''],
            ['key' => 'show_exceptions', 'type' => 'checkbox', 'label' => 'Show holidays and special hours (next 60 days)', 'default' => true],
        ]);
    }

    public static function data(array $settings, array $ctx): array
    {
        $id = (int) $settings['location_id'];
        $locations = $id > 0 ? array_values(array_filter(business_locations(), static fn (array $l): bool => (int) $l['id'] === $id)) : business_locations();
        $now = $ctx['now'] ?? null;
        $now = $now instanceof \DateTimeImmutable ? $now : null;
        $out = [];
        foreach ($locations as $l) {
            $lid = (int) $l['id'];
            $out[] = [
                'location' => $l,
                'status' => location_status($lid, $now),
                'week' => location_week_rows($lid),
                'exceptions' => $settings['show_exceptions'] ? location_upcoming_exceptions($lid, 60, $now) : [],
            ];
        }
        if ($out !== []) {
            business_jsonld_request(true);
        }
        $today = ($now ?? new \DateTimeImmutable('now'))->setTimezone(site_tz());
        return ['locations' => $out, 'today' => (int) $today->format('N')];
    }
}
