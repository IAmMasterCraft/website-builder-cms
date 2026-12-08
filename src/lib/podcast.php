<?php
declare(strict_types=1);

/*
 * Addendum E3 (DE3): the podcast. Shows and episodes; an episode's audio is a
 * file in the media library or an external URL. Each show has an RSS 2.0
 * feed with the iTunes namespace (Apple Podcasts, Spotify and most apps read
 * it): enclosure with byte length and type, itunes:duration, a guid that is
 * set when the episode is created and never changes.
 */

const PODCAST_AUDIO_TYPES = ['audio/mpeg' => 'MP3 (audio/mpeg)', 'audio/mp4' => 'M4A / AAC (audio/mp4)', 'audio/ogg' => 'Ogg (audio/ogg)'];

/** Apple Podcasts top-level categories. @return array<string,string> */
function podcast_category_options(): array
{
    $cats = ['Arts', 'Business', 'Comedy', 'Education', 'Fiction', 'Government', 'Health & Fitness', 'History', 'Kids & Family', 'Leisure', 'Music', 'News',
        'Religion & Spirituality', 'Science', 'Society & Culture', 'Sports', 'Technology', 'True Crime', 'TV & Film'];
    return array_combine($cats, $cats);
}

/** @return array<string,string> */
function podcast_show_options(): array
{
    $out = [];
    foreach (q_all('SELECT id, title FROM podcast_shows ORDER BY sort, title') as $s) {
        $out[(string) $s['id']] = (string) $s['title'];
    }
    return $out;
}

/** Section option: every show, or one. @return array<string,string> */
function podcast_show_any_options(): array
{
    return ['' => 'All shows'] + podcast_show_options();
}

/** @return list<array> */
function podcast_shows_published(): array
{
    $rows = q_all("SELECT * FROM podcast_shows WHERE status = 'published' ORDER BY sort, title");
    media_preload(array_column($rows, 'cover_media_id'));
    return $rows;
}

function podcast_show_url(array $show): string
{
    return '/podcast/' . rawurlencode((string) $show['slug']);
}

function podcast_feed_url(array $show): string
{
    return '/podcast/' . rawurlencode((string) $show['slug']) . '/feed.xml';
}

function episode_url(array $episode, ?array $show = null): string
{
    $slug = $show['slug'] ?? $episode['show_slug'] ?? (string) q_val('SELECT slug FROM podcast_shows WHERE id = ?', [(int) $episode['show_id']]);
    return '/podcast/' . rawurlencode((string) $slug) . '/' . rawurlencode((string) $episode['slug']);
}

/**
 * Published episodes, newest first, of one show (or every published show).
 * @return array{rows:list<array>, total:int}
 */
function episodes_published(?int $showId, int $limit, int $offset = 0): array
{
    $where = "e.status IN ('published','scheduled') AND (e.publish_at IS NULL OR e.publish_at <= UTC_TIMESTAMP()) AND s.status = 'published'";
    $params = [];
    if ($showId !== null) {
        $where .= ' AND e.show_id = ?';
        $params[] = $showId;
    }
    $from = ' FROM podcast_episodes e JOIN podcast_shows s ON s.id = e.show_id WHERE ' . $where;
    $total = (int) q_val('SELECT COUNT(*)' . $from, $params);
    $rows = q_all('SELECT e.*, s.title AS show_title, s.slug AS show_slug, s.cover_media_id AS show_cover_media_id' . $from
        . ' ORDER BY COALESCE(e.publish_at, e.created_at) DESC, e.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset, $params);
    media_preload(array_merge(array_column($rows, 'cover_media_id'), array_column($rows, 'show_cover_media_id')));
    return ['rows' => $rows, 'total' => $total];
}

/**
 * The audio of an episode: absolute URL, byte length and MIME type.
 * @return array{url:string, length:int, type:string}|null
 */
function episode_audio(array $ep): ?array
{
    if (!empty($ep['audio_media_id'])) {
        $m = media_find((int) $ep['audio_media_id']);
        if ($m !== null && $m['kind'] === 'audio') {
            return ['url' => base_url(media_original_url($m)), 'length' => (int) $m['size'], 'type' => (string) $m['mime'] === 'audio/x-m4a' ? 'audio/mp4' : (string) $m['mime']];
        }
    }
    $url = trim((string) ($ep['audio_url'] ?? ''));
    if ($url !== '' && preg_match('#^https://[^\s"<>]+$#i', $url)) { // podcast apps need https
        return ['url' => $url, 'length' => (int) ($ep['audio_length'] ?? 0), 'type' => (string) ($ep['audio_type'] ?: 'audio/mpeg')];
    }
    return null;
}

/** "1:02:03" or "42:10" from seconds; '' when unknown. */
function podcast_duration_label(?int $seconds): string
{
    if ($seconds === null || $seconds <= 0) {
        return '';
    }
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    $s = $seconds % 60;
    return $h > 0 ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s);
}

/** "42 min" style for listings. */
function podcast_duration_words(?int $seconds): string
{
    if ($seconds === null || $seconds <= 0) {
        return '';
    }
    $min = (int) round($seconds / 60);
    return $min >= 60 ? intdiv($min, 60) . ' hr ' . ($min % 60 > 0 ? ($min % 60) . ' min' : '') : max(1, $min) . ' min';
}

/** Parse "1:02:03", "62:03" or "3723" into seconds; null when invalid. */
function podcast_parse_duration(string $raw): ?int
{
    $raw = trim($raw);
    if (preg_match('/^\d{1,6}$/', $raw)) {
        return (int) $raw;
    }
    if (preg_match('/^(?:(\d{1,3}):)?([0-5]?\d):([0-5]\d)$/', $raw, $m)) {
        return (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3];
    }
    return null;
}

/**
 * Content-type hook: an episode needs audio (an upload or an external link),
 * a duration that parses, and keeps its guid for ever.
 */
function episode_validate(array $data, array $input, array &$errors, ?array $existing): array
{
    $hasUpload = !empty($data['audio_media_id']);
    $hasUrl = !empty($data['audio_url']);
    if ($hasUrl && !preg_match('#^https://[^\s"<>]+$#i', trim((string) $data['audio_url']))) {
        $errors['audio_url'] = 'Use a secure link that starts with https:// (podcast apps refuse plain http).';
    }
    if (!$hasUpload && !$hasUrl && in_array($data['status'] ?? 'draft', ['published', 'scheduled'], true)) {
        $errors['audio_media_id'] = 'Upload the episode’s audio or paste a link to it before publishing.';
    }
    $raw = trim((string) ($input['duration'] ?? ''));
    $data['duration_seconds'] = null;
    if ($raw !== '') {
        $sec = podcast_parse_duration($raw);
        if ($sec === null || $sec > 86400) {
            $errors['duration'] = 'Enter the length as hours:minutes:seconds, for example 42:10 or 1:02:03.';
        } else {
            $data['duration_seconds'] = $sec;
        }
    }
    if ($hasUpload) {
        // The feed reads the length and type from the uploaded file itself.
        $m = media_find((int) $data['audio_media_id']);
        if ($m !== null) {
            $data['audio_length'] = (int) $m['size'];
            $data['audio_type'] = (string) $m['mime'] === 'audio/x-m4a' ? 'audio/mp4' : (string) $m['mime'];
            if ($data['duration_seconds'] === null && $m['duration'] !== null) {
                $data['duration_seconds'] = (int) round((float) $m['duration']);
            }
        }
    }
    $data['guid'] = $existing['guid'] ?? ('gather-episode-' . bin2hex(random_bytes(12)));
    return $data;
}

/** For the episode form: the duration as text. */
function episode_load_extra(array $row): array
{
    $row['duration'] = podcast_duration_label($row['duration_seconds'] !== null ? (int) $row['duration_seconds'] : null);
    return $row;
}

/**
 * Cover art for the feed. Podcast apps accept JPEG or PNG (1400 to 3000 px),
 * so the uploaded original is used when it is one; otherwise the largest variant.
 */
function podcast_cover_url(?int $mediaId): string
{
    $m = $mediaId ? media_find($mediaId) : null;
    if ($m === null || $m['kind'] !== 'image' || $m['visibility'] !== 'public') {
        return '';
    }
    return base_url(in_array((string) $m['mime'], ['image/jpeg', 'image/png'], true) ? media_original_url($m) : media_url($m, 3000));
}

/** RSS 2.0 + iTunes namespace feed for one show. */
function podcast_feed_xml(array $show, array $episodes): string
{
    $base = base_url();
    $link = $base . podcast_show_url($show);
    $cover = podcast_cover_url($show['cover_media_id'] !== null ? (int) $show['cover_media_id'] : null);
    $desc = trim((string) ($show['summary'] ?: excerpt((string) $show['description'], 4000)));
    $author = (string) ($show['author_name'] ?: setting('site.name'));
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<rss version="2.0" xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:atom="http://www.w3.org/2005/Atom">' . "\n<channel>\n"
        . '<title>' . xml_e((string) $show['title']) . "</title>\n"
        . '<link>' . xml_e($link) . "</link>\n"
        . '<atom:link href="' . xml_e($base . podcast_feed_url($show)) . '" rel="self" type="application/rss+xml"/>' . "\n"
        . '<language>' . xml_e((string) ($show['language'] ?: 'en')) . "</language>\n"
        . '<description>' . xml_e($desc !== '' ? $desc : (string) $show['title']) . "</description>\n"
        . '<copyright>' . xml_e('© ' . gmdate('Y') . ' ' . setting('site.name')) . "</copyright>\n"
        . '<itunes:author>' . xml_e($author) . "</itunes:author>\n"
        . '<itunes:summary>' . xml_e($desc) . "</itunes:summary>\n"
        . '<itunes:type>' . xml_e((string) ($show['show_type'] ?: 'episodic')) . "</itunes:type>\n"
        . '<itunes:explicit>' . ((int) $show['explicit'] === 1 ? 'true' : 'false') . "</itunes:explicit>\n"
        . '<itunes:category text="' . xml_e((string) $show['category']) . '"/>' . "\n";
    if (!empty($show['owner_email'])) {
        $x .= '<itunes:owner><itunes:name>' . xml_e($author) . '</itunes:name><itunes:email>' . xml_e((string) $show['owner_email']) . "</itunes:email></itunes:owner>\n";
    }
    if ($cover !== '') {
        $x .= '<itunes:image href="' . xml_e($cover) . '"/>' . "\n"
            . '<image><url>' . xml_e($cover) . '</url><title>' . xml_e((string) $show['title']) . '</title><link>' . xml_e($link) . "</link></image>\n";
    }
    foreach ($episodes as $ep) {
        $audio = episode_audio($ep);
        if ($audio === null) {
            continue; // an episode without audio cannot be listed in a podcast feed
        }
        $url = $base . episode_url($ep, $show);
        $notes = (string) ($ep['show_notes'] ?? '');
        $plain = trim((string) ($ep['summary'] ?: excerpt($notes, 4000)));
        $x .= "<item>\n"
            . '<title>' . xml_e((string) $ep['title']) . "</title>\n"
            . '<guid isPermaLink="false">' . xml_e((string) $ep['guid']) . "</guid>\n"
            . '<link>' . xml_e($url) . "</link>\n"
            . '<pubDate>' . gmdate(DATE_RSS, strtotime((string) ($ep['publish_at'] ?: $ep['created_at']) . ' UTC')) . "</pubDate>\n"
            . '<enclosure url="' . xml_e($audio['url']) . '" length="' . max(0, $audio['length']) . '" type="' . xml_e($audio['type']) . '"/>' . "\n"
            . '<description>' . xml_e($plain) . "</description>\n"
            . ($notes !== '' ? '<content:encoded>' . xml_cdata($notes) . "</content:encoded>\n" : '')
            . ($ep['duration_seconds'] !== null ? '<itunes:duration>' . (int) $ep['duration_seconds'] . "</itunes:duration>\n" : '')
            . ($ep['season'] !== null ? '<itunes:season>' . (int) $ep['season'] . "</itunes:season>\n" : '')
            . ($ep['episode_number'] !== null ? '<itunes:episode>' . (int) $ep['episode_number'] . "</itunes:episode>\n" : '')
            . '<itunes:episodeType>' . xml_e((string) $ep['episode_type']) . "</itunes:episodeType>\n"
            . '<itunes:explicit>' . ((int) $ep['explicit'] === 1 ? 'true' : 'false') . "</itunes:explicit>\n";
        $epCover = podcast_cover_url($ep['cover_media_id'] !== null ? (int) $ep['cover_media_id'] : null);
        if ($epCover !== '') {
            $x .= '<itunes:image href="' . xml_e($epCover) . '"/>' . "\n";
        }
        $x .= "</item>\n";
    }
    return $x . "</channel>\n</rss>\n";
}

/** Content-type hook: a language code podcast apps understand. */
function podcast_show_validate(array $data, array $input, array &$errors, ?array $existing): array
{
    $lang = strtolower(trim((string) ($data['language'] ?? '')));
    if ($lang === '') {
        $lang = 'en';
    }
    if (!preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/', $lang)) {
        $errors['language'] = 'Use a language code such as en, en-gb or yo.';
    }
    $data['language'] = $lang;
    return $data;
}
