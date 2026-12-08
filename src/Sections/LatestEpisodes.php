<?php
declare(strict_types=1);

namespace Sections;

/** E3 (DE3): the newest podcast episodes, of one show or all. */
final class LatestEpisodes extends Section
{
    public const KEY = 'latest_episodes';
    public const LABEL = 'Latest episodes';
    public const DESCRIPTION = 'The newest podcast episodes with artwork, length and date. Each opens its page with the player and show notes.';
    public const GROUP = 'Creator';

    public static function schema(): array
    {
        return array_merge(self::headerFields('Latest episodes'), [
            self::headLayoutField('split'),
            ['key' => 'show', 'type' => 'select', 'label' => 'Show', 'options' => 'podcast_show_any_options', 'default' => ''],
            self::countField(3, 12),
        ], self::linkFields('All episodes', '/podcast'));
    }

    public static function data(array $settings, array $ctx): array
    {
        $show = (string) $settings['show'] !== '' ? (int) $settings['show'] : null;
        return ['episodes' => episodes_published($show, (int) $settings['count'])['rows']];
    }
}
