<?php
declare(strict_types=1);

namespace Sections;

/** Addendum G2: published chapters as cards, an index grouped by country, or rows. */
final class Chapters extends Section
{
    public const KEY = 'chapters';
    public const LABEL = 'Chapters';
    public const DESCRIPTION = 'Your chapters (or branches or groups) as cards, an index by country or rows, with a search box.';
    public const GROUP = 'Community';

    public static function schema(): array
    {
        return array_merge(self::headerFields('Find your nearest chapter'), [
            ['key' => 'country', 'type' => 'select', 'label' => 'Country', 'options' => 'chapter_country_any_options', 'default' => ''],
            ['key' => 'level', 'type' => 'select', 'label' => 'Level', 'options' => 'chapter_level_any_options', 'default' => ''],
            ['key' => 'layout', 'type' => 'select', 'label' => 'Layout', 'options' => ['cards' => 'Cards with details', 'grouped' => 'Names by country', 'rows' => 'Rows with place and coordinator'], 'default' => 'cards'],
            self::countField(12, 60),
            ['key' => 'show_search', 'type' => 'checkbox', 'label' => 'Show a search box (opens the full list)', 'default' => true],
        ], self::linkFields('See all', '/chapters'));
    }

    public static function data(array $settings, array $ctx): array
    {
        $groups = chapters_by_country('', (string) $settings['country'], (string) $settings['level']);
        $left = (int) $settings['count'];
        foreach ($groups as $k => $g) {
            $groups[$k]['rows'] = array_slice($g['rows'], 0, max(0, $left));
            $left -= count($groups[$k]['rows']);
            if ($groups[$k]['rows'] === []) {
                unset($groups[$k]);
            }
        }
        return ['groups' => $groups, 'word' => chapter_word(), 'single' => chapter_word(false, true)];
    }
}
