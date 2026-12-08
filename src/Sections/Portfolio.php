<?php
declare(strict_types=1);

namespace Sections;

/** E3: portfolio projects as a grid, optionally one discipline or featured work only. */
final class Portfolio extends Section
{
    public const KEY = 'portfolio';
    public const LABEL = 'Portfolio';
    public const DESCRIPTION = 'Projects from Content → Portfolio as a grid of cover images, with client and year.';
    public const GROUP = 'Creator';

    public static function schema(): array
    {
        return array_merge(self::headerFields('Selected work'), [
            self::headLayoutField('split'),
            ['key' => 'discipline', 'type' => 'select', 'label' => 'Discipline', 'options' => 'discipline_any_options', 'default' => ''],
            ['key' => 'featured_only', 'type' => 'checkbox', 'label' => 'Featured projects only', 'default' => true],
            self::countField(6, 24),
        ], self::linkFields('All work', '/portfolio'));
    }

    public static function data(array $settings, array $ctx): array
    {
        $projects = portfolio_published((string) $settings['discipline'], (int) $settings['count'], !empty($settings['featured_only']));
        if ($projects === [] && !empty($settings['featured_only'])) {
            // Nothing marked as featured yet: show the latest work rather than an empty band.
            $projects = portfolio_published((string) $settings['discipline'], (int) $settings['count']);
        }
        return ['projects' => $projects];
    }
}
