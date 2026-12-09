<?php
declare(strict_types=1);

namespace Sections;

/** Addendum G2: news and upcoming events of one chapter (and its local chapters), or of every chapter. */
final class ChapterFeed extends Section
{
    public const KEY = 'chapter_feed';
    public const LABEL = 'Chapter news and events';
    public const DESCRIPTION = 'The latest news and upcoming events of one chapter, or of all your chapters.';
    public const GROUP = 'Community';

    public static function schema(): array
    {
        return array_merge(self::headerFields('News from our chapters'), [
            ['key' => 'chapter', 'type' => 'select', 'label' => 'Chapter', 'options' => 'chapter_any_options', 'default' => ''],
            ['key' => 'include_local', 'type' => 'checkbox', 'label' => 'Include its local chapters', 'default' => true],
            ['key' => 'show', 'type' => 'select', 'label' => 'Show', 'options' => ['both' => 'News and events', 'news' => 'News only', 'events' => 'Events only'], 'default' => 'both'],
            ['key' => 'layout', 'type' => 'select', 'label' => 'Layout', 'options' => ['split' => 'News beside events', 'list' => 'One list under the other'], 'default' => 'split'],
            self::countField(3, 8, 'How many of each'),
        ], self::linkFields('', ''));
    }

    public static function data(array $settings, array $ctx): array
    {
        $viewer = $ctx['viewer'] ?? null;
        $id = (int) $settings['chapter'];
        $chapter = $id > 0 ? chapter_find($id) : null;
        if ($chapter !== null && !chapter_is_published($chapter)) {
            $chapter = null;
        }
        $any = $chapter === null;
        $ids = $chapter === null ? [] : ($settings['include_local'] ? chapter_descendant_ids($id, true) : [$id]);
        $n = (int) $settings['count'];
        $posts = $settings['show'] !== 'events' ? chapter_posts($ids, $viewer, $n, false, $any) : [];
        $events = $settings['show'] !== 'news' ? chapter_events($ids, $viewer, $n, false, $any) : [];
        $names = [];
        foreach (array_merge($posts, $events) as $r) {
            if ($r['chapter_id'] !== null && ($c = chapter_find((int) $r['chapter_id'])) !== null) {
                $names[(int) $r['chapter_id']] = $c['name'];
            }
        }
        return ['chapter' => $chapter, 'posts' => $posts, 'events' => $events, 'names' => $names];
    }
}
