<?php
declare(strict_types=1);

namespace Agent\Tools;

use Agent\Context;
use Agent\Facts;
use Agent\Result;
use Agent\Sections;
use Agent\Tool;

/** Finding every place that says something: a phone number, a price, a name. */
final class Find
{
    private const MOST = 100;

    /** @return list<Tool> */
    public static function tools(): array
    {
        return [
            new Tool('text_find', 'Find every place on the site that says something: settings, pages, content, menus, opening hours and picture descriptions, drafts included. A telephone number is found however it is written. Use it before changing something that may appear in several places, and again afterwards.',
                ['text' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 200]], ['text'], '', false, self::find(...)),
        ];
    }

    private static function find(array $in, Context $ctx): Result
    {
        $wanted = array_values(array_filter(array_keys(Facts::tokens($in['text'])), static fn (string $k): bool => str_starts_with($k, 'phone:')));
        $found = [];
        $more = 0;
        $look = static function (string $text, array $place) use ($in, $wanted, &$found, &$more): void {
            $plain = html_entity_decode(Facts::untag((string) preg_replace('#<(/p|/li|br)[^>]*>#i', ' ', $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $phone = $wanted !== [] && array_intersect_key(Facts::tokens($plain), array_flip($wanted)) !== [];
            if (!$phone && !Facts::hasPhrase($in['text'], $plain)) {
                return;
            }
            if (count($found) >= self::MOST) {
                $more++;
                return;
            }
            $at = $phone ? 0 : (int) mb_stripos($plain, $in['text']);
            $found[] = $place + ['says' => trim(mb_substr((string) preg_replace('/\s+/u', ' ', $plain), max(0, $at - 60), 200))];
        };
        $user = current_user();
        foreach (Site::texts() as $name => $text) {
            $look($text, ['where' => 'settings', 'setting' => $name]);
        }
        if (user_can($user, 'pages_menus')) {
            foreach (q_all('SELECT * FROM pages ORDER BY id') as $p) {
                $at = ['where' => 'page', 'page_id' => (int) $p['id'], 'title' => $p['title'], 'status' => $p['status']];
                $look($p['title'] . "\n" . $p['seo_title'] . "\n" . $p['seo_description'], $at + ['part' => 'title and search texts']);
                foreach (builder_draft_sections($p) as $s) {
                    $look(Sections::text($s), $at + ['part' => $s['type'], 'section_id' => $s['id']]);
                }
            }
            foreach (array_keys(menu_locations()) as $place) {
                $menu = Site::menuSnapshot($place);
                foreach ($menu['items'] ?? [] as $i) {
                    foreach ([$i, ...$i['children']] as $row) {
                        $look($row['label'] . "\n" . Site::external((string) $row['link']), ['where' => 'menu', 'place' => $place]);
                    }
                }
            }
        }
        foreach (array_filter(Content::TYPES, Content::mine(...)) as $key) {
            $type = content_types()[$key];
            foreach (q_all('SELECT * FROM ' . db_ident($type['table']) . ' ORDER BY id DESC LIMIT 2000') as $r) {
                foreach (Content::words($key, $r) as $field => $text) {
                    $look($text, ['where' => 'content', 'type' => $key, 'id' => (int) $r['id'], 'title' => $r[$type['title']], 'field' => $field] + (isset($r['status']) ? ['status' => $r['status']] : []));
                }
            }
        }
        if (user_can($user, 'content')) {
            foreach (q_all('SELECT id, name, address, phone, email FROM business_locations ORDER BY id') as $l) {
                $look(implode("\n", array_slice(array_map('strval', $l), 1)), ['where' => 'opening hours', 'name' => $l['name']]);
            }
        }
        foreach (q_all("SELECT id, title, alt FROM media WHERE kind = 'image' AND visibility = 'public' ORDER BY id DESC LIMIT 2000") as $m) {
            $look($m['title'] . "\n" . $m['alt'], ['where' => 'picture', 'media_id' => (int) $m['id']]);
        }
        return new Result(['found' => $found] + ($more ? ['and_more' => $more] : []));
    }
}
