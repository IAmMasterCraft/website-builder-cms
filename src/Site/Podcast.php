<?php
declare(strict_types=1);

namespace Site;

/** E3 (DE3): podcast shows, episode pages with the site's audio player, and a feed per show for podcast apps. */
final class Podcast
{
    private static function show(string $slug): array
    {
        $show = q_one("SELECT * FROM podcast_shows WHERE slug = ? AND status = 'published'", [$slug]);
        if ($show === null) {
            abort(404);
        }
        return $show;
    }

    public static function index(array $p): void
    {
        $shows = podcast_shows_published();
        if (count($shows) === 1) {
            redirect(podcast_show_url($shows[0]), 302);
        }
        render('site/podcast_index', [
            'title' => 'Podcast', 'meta_description' => 'Listen to ' . setting('site.name') . '.',
            'shows' => $shows, 'latest' => episodes_published(null, 6)['rows'], 'canonical' => '/podcast',
        ]);
    }

    public static function showPage(array $p): void
    {
        $show = self::show((string) $p['show']);
        $pg = paging(12);
        $eps = episodes_published((int) $show['id'], $pg['per'], $pg['offset']);
        $cover = media_find($show['cover_media_id'] ? (int) $show['cover_media_id'] : null);
        render('site/podcast_show', [
            'title' => (string) $show['title'], 'meta_description' => excerpt((string) ($show['summary'] ?: $show['description']), 160),
            'show' => $show, 'cover' => $cover, 'episodes' => $eps['rows'], 'total' => $eps['total'], 'page' => $pg['page'], 'per' => $pg['per'],
            'jsonld' => podcast_jsonld($show, $cover ? media_url($cover, 1600) : null), 'canonical' => podcast_show_url($show), 'og_image' => $cover ? media_url($cover, 1600) : null,
            'feeds' => [$show['title'] . ' (podcast)' => podcast_feed_url($show)],
        ]);
    }

    public static function feed(array $p): void
    {
        $show = self::show((string) $p['show']);
        response_header('Content-Type: application/rss+xml; charset=utf-8');
        response_header('Cache-Control: public, max-age=900');
        echo podcast_feed_xml($show, episodes_published((int) $show['id'], 1000)['rows']);
    }

    public static function episode(array $p): void
    {
        $show = q_one('SELECT * FROM podcast_shows WHERE slug = ?', [(string) $p['show']]);
        $ep = $show !== null ? q_one('SELECT * FROM podcast_episodes WHERE show_id = ? AND slug = ?', [$show['id'], (string) $p['slug']]) : null;
        $live = $ep !== null && $show['status'] === 'published' && in_array($ep['status'], ['published', 'scheduled'], true)
            && ($ep['publish_at'] === null || $ep['publish_at'] <= utc_now());
        $preview = !$live && $ep !== null && staff_can_preview(current_user(), null, false);
        if ($ep === null || (!$live && !$preview)) {
            abort(404);
        }
        $cover = media_find($ep['cover_media_id'] ? (int) $ep['cover_media_id'] : ($show['cover_media_id'] ? (int) $show['cover_media_id'] : null));
        $audio = episode_audio($ep);
        $more = array_values(array_filter(episodes_published((int) $show['id'], 4)['rows'], static fn (array $r): bool => (int) $r['id'] !== (int) $ep['id']));
        render('site/episode_show', [
            'title' => $ep['title'] . ': ' . $show['title'], 'meta_description' => excerpt((string) ($ep['summary'] ?: $ep['show_notes']), 160),
            'show' => $show, 'episode' => $ep, 'cover' => $cover, 'audio' => $audio, 'more' => array_slice($more, 0, 3), 'is_preview' => $preview,
            'noindex' => $preview, 'jsonld' => $preview ? null : episode_jsonld($ep, $show, $audio, $cover ? media_url($cover, 1600) : null), 'canonical' => episode_url($ep, $show), 'og_image' => $cover ? media_url($cover, 1600) : null,
            'feeds' => [$show['title'] . ' (podcast)' => podcast_feed_url($show)],
        ]);
    }
}
