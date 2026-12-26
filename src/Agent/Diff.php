<?php
declare(strict_types=1);

namespace Agent;

/**
 * A change in words, for the person who decides on it. Every value that
 * differs gets a row, also those without a proper label: whoever approves must
 * be able to see all of it.
 */
final class Diff
{
    /** Does this put something on the site that visitors could not see? Then all of it has to be read, not only what differs. */
    public static function appears(string $kind, ?array $before, ?array $after): bool
    {
        return $before === null || (in_array($kind, ['content', 'publish'], true) && Proposals::visible($after) && !Proposals::visible($before));
    }

    /** @return list<array{label:string, before:string, after:string, code:bool, picture?:?array, open?:array{0:?array, 1:?array}}> */
    public static function rows(string $kind, string $itemType, ?array $before, ?array $after): array
    {
        $rows = [];
        if (self::appears($kind, $before, $after)) {
            $before = null;
        }
        if ($kind === 'publish') {
            [$bs, $as] = [(string) ($before['status'] ?? ''), (string) ($after['status'] ?? '')];
            $rows = $bs === $as ? [] : [self::row('Status', self::status($bs), self::status($as))];
            return array_merge($rows, self::sections($before['sections'] ?? [], $after['sections'] ?? []));
        }
        if ($kind === 'sections') {
            return self::sections($before ?? [], $after ?? []);
        }
        if ($kind === 'files') {
            // One block per file, with its picture, so that a description can be compared with what it describes.
            foreach ($after ?? [] as $id => $new) {
                $m = media_find((int) $id);
                $old = $before[$id] ?? [];
                $lines = static fn (array $v): string => implode("\n", array_map(static fn (string $k, string $label): string => $label . ': ' . (($v[$k] ?? '') !== '' ? $v[$k] : ($k === 'folder' ? 'no folder' : 'none')),
                    array_keys($show = array_filter(['title' => 'Title', 'alt' => 'Description', 'folder' => 'Folder'], static fn (string $k): bool => ($old[$k] ?? '') !== $new[$k], ARRAY_FILTER_USE_KEY)), $show));
                $rows[] = ['picture' => $m !== null && $m['kind'] === 'image' && media_attachable($m) ? $m : null] + self::row(($m['original_name'] ?? 'A file that is no longer there') . " (number $id)", $lines($old), $lines($new));
            }
            return $rows;
        }
        if ($kind === 'bin') {
            foreach ($after ?? [] as $id => $new) {
                $m = Tools\Media::holding((string) $new['path']);
                $where = static fn (array $v): string => $v['in_bin'] ? 'In the bin: off the site, and erased after ' . MEDIA_BIN_DAYS . ' days unless somebody puts it back' : 'In the media library, not used anywhere on this site';
                $rows[] = ['picture' => $m !== null && $m['kind'] === 'image' ? $m : null, 'open' => [$m, null]] + self::row("{$new['title']} (number $id)", self::file($new) . "\n" . $where($before[$id] ?? $new), $where($new));
            }
            return $rows;
        }
        if ($kind === 'swap') {
            $files = [Tools\Media::holding((string) $before['file']['path']), Tools\Media::holding((string) $after['file']['path'])];
            $rows[] = ['open' => $files] + self::row('The file', self::file($before['file']), self::file($after['file']));
            // Always shown, also when they stay: whoever approves sees whether the old words fit the new file.
            $rows[] = self::row('Title', $before['title'], $after['title']);
            if ($after['kind'] === 'image') {
                $rows[] = self::row('Description', $before['alt'], $after['alt']);
            }
            $links = count($after['was']['links'] ?? $before['was']['links'] ?? []);
            if ($links > 0) {
                $rows[] = self::row('Texts that show the picture', pluralise($links, 'text') . ' with the old picture', 'The same, with the new picture');
            }
            return $rows;
        }
        if (Changes::final($kind)) {
            $state = static fn (?string $s): string => $itemType === 'booking' ? (BOOKING_STATUSES[$s] ?? (string) $s) : ucfirst(str_replace('_', ' ', (string) $s));
            $when = static fn (array $v): string => isset($v['start']) ? fmt_datetime($v['start']) . ', ' . (int) $v['minutes'] . ' minutes' : 'No time set';
            foreach (['status' => ['State', $state], 'start' => ['Time', null]] as $k => [$label, $words]) {
                [$b, $a] = $words !== null ? [$words($before[$k] ?? ''), $words($after[$k] ?? '')] : [$when($before), $when($after)];
                if ($b !== $a) {
                    $rows[] = self::row($label, $b, $a);
                }
            }
            return $rows; // the words are in the email itself, which the page shows
        }
        if ($kind === 'radio') {
            [$b, $a] = [Tools\Station::words($itemType, $before), Tools\Station::words($itemType, $after)];
            foreach ($b + $a as $label => $x) {
                if (($b[$label] ?? '') !== ($a[$label] ?? '')) {
                    $rows[] = self::row($label, $b[$label] ?? '', $a[$label] ?? '');
                }
            }
            return $rows;
        }
        $fields = $kind === 'content' ? self::fields($itemType) : [];
        $skip = $kind === 'content' && $itemType === 'page' && isset($after['_sections']) ? ['_sections'] : [];
        foreach (array_keys(($before ?? []) + ($after ?? [])) as $k) {
            if (in_array($k, $skip, true) || (str_ends_with((string) $k, '_present') && !isset($fields[$k]))) { // a mark of the form, not a value
                continue;
            }
            [$b, $a] = [$before[$k] ?? null, $after[$k] ?? null];
            if ($b === $a || (self::blank($b) && self::blank($a))) {
                continue;
            }
            $label = match (true) {
                isset($fields[$k]) => (string) $fields[$k]['label'],
                $kind === 'settings' => Tools\Site::label((string) $k),
                default => self::human((string) $k),
            };
            if ($k === 'features' && is_array($a)) {
                foreach (feature_registry() as $f => $info) {
                    if (($b[$f] ?? null) !== ($a[$f] ?? null)) {
                        $rows[] = self::row($info['label'], !empty($b[$f]) ? 'On' : 'Off', !empty($a[$f]) ? 'On' : 'Off');
                    }
                }
                continue;
            }
            if ($kind === 'settings' && str_ends_with((string) $k, 'media_id')) {
                $rows[] = self::row($label, $b ? self::picture((int) $b) : '', $a ? self::picture((int) $a) : '');
                continue;
            }
            if (($kind === 'menu' && $k === 'items') || ($kind === 'hours' && $k === 'week')) {
                $words = $kind === 'menu' ? self::menu(...) : self::week(...);
                array_push($rows, ...self::pair($kind === 'menu' ? 'Links' : 'Open', $words((array) $b), $words((array) $a), $b, $a));
                continue;
            }
            array_push($rows, ...self::pair($label, self::show($fields[$k] ?? null, $b), self::show($fields[$k] ?? null, $a), $b, $a));
        }
        if ($skip !== []) {
            array_push($rows, ...self::sections($before['_sections'] ?? [], $after['_sections']));
        }
        return $rows;
    }

    /** One side as HTML, with the lines that the other side does not have marked. Nothing is marked when no line is the same. */
    public static function marked(string $text, string $other): string
    {
        $there = explode("\n", $other);
        $lines = explode("\n", $text);
        $same = array_filter(array_intersect($lines, $there), static fn (string $l): bool => trim($l) !== '');
        return implode("\n", array_map(static fn (string $l): string => $same === [] || trim($l) === '' || in_array($l, $there, true) ? e($l) : '<mark>' . e($l) . '</mark>', $lines));
    }

    /** Pictures the change puts somewhere they were not. @return list<int> */
    public static function pictures(?array $before, ?array $after): array
    {
        $ids = static function (mixed $v) use (&$ids): array {
            $out = [];
            foreach (is_array($v) ? $v : [] as $k => $x) {
                if (is_array($x)) {
                    $out = array_merge($out, $ids($x));
                } elseif ((int) $x > 0 && preg_match('/(^|[._])(media_id|media)$/', (string) $k)) {
                    $out[] = (int) $x;
                }
            }
            return $out;
        };
        return array_values(array_unique(array_diff($ids($after), $ids($before))));
    }

    /** Sections by their id: added, removed, changed, moved. @return list<array> */
    private static function sections(array $before, array $after): array
    {
        $old = array_column($before, null, 'id');
        $new = array_column($after, null, 'id');
        $rows = [];
        $n = 0;
        foreach ($after as $s) {
            $n++;
            $label = "Section $n: " . self::sectionName($s);
            $was = $old[$s['id'] ?? ''] ?? null;
            if ($was === $s) {
                continue;
            }
            $text = $was !== null ? self::text($was) : '';
            if ($was === null || $text !== self::text($s)) {
                $rows[] = self::row($label . ($was === null ? ' (new)' : ''), $text, self::text($s));
            }
            // Everything that is not in the words: links, pictures, layout, raw code.
            $rest = self::changed($was ?? [], $s);
            if ($rest[0] !== '' || $rest[1] !== '') {
                $rows[] = self::row($label . ', settings', $rest[0], $rest[1], true);
            }
        }
        foreach ($before as $s) {
            if (!isset($new[$s['id'] ?? ''])) {
                $rows[] = self::row(self::sectionName($s) . ' (removed)', self::text($s) ?: 'A section without words', '');
            }
        }
        $order = static fn (array $list, array $in): array => array_values(array_filter(array_column($list, 'id'), static fn (string $id): bool => isset($in[$id])));
        if ($order($before, $new) !== $order($after, $old)) {
            $names = static fn (array $l): string => implode("\n", array_map(static fn (array $s): string => self::sectionName($s), $l));
            $rows[] = self::row('Order of the sections', $names($before), $names($after));
        }
        return $rows;
    }

    private static function sectionName(array $s): string
    {
        $class = builder_section_class((string) ($s['type'] ?? ''));
        return $class !== null ? $class::LABEL : (string) ($s['type'] ?? 'section');
    }

    private static function text(array $s): string
    {
        return trim((string) preg_replace("/\n{3,}/", "\n\n", self::plain(Sections::text($s))));
    }

    /** A menu as a list: one link per line, those of a submenu indented. */
    private static function menu(array $items, string $in = ''): string
    {
        $lines = [];
        foreach ($items as $i) {
            $lines[] = $in . $i['label'] . ' → ' . ($i['link'] !== '' ? $i['link'] : 'no link') . (!empty($i['open_new_tab']) ? ' (opens a new tab)' : '') . (!empty($i['is_hidden']) ? ' (hidden)' : '');
            if (!empty($i['children'])) {
                $lines[] = self::menu($i['children'], $in . '    ');
            }
        }
        return implode("\n", $lines);
    }

    /** Opening hours, one line per opening. */
    private static function week(array $rows): string
    {
        $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        return implode("\n", array_map(static fn (array $r): string => ($days[(int) $r['weekday']] ?? $r['weekday']) . ': ' . substr((string) $r['opens'], 0, 5) . ' to ' . substr((string) $r['closes'], 0, 5), $rows));
    }

    /** The settings that differ, as "name: value" lines. @return array{0:string, 1:string} */
    private static function changed(array $before, array $after): array
    {
        $b = self::flat(array_diff_key($before, ['id' => 1]));
        $a = self::flat(array_diff_key($after, ['id' => 1]));
        $lines = static fn (array $x, array $y): string => implode("\n", array_map(static fn (string $k): string => $k . ': ' . $x[$k], array_keys(array_filter($x, static fn (string $v, string $k): bool => $v !== '' && ($y[$k] ?? '') !== $v, ARRAY_FILTER_USE_BOTH))));
        return [$lines($b, $a), $lines($a, $b)];
    }

    /** @return array<string,string> */
    private static function flat(mixed $v, string $at = ''): array
    {
        if (!is_array($v)) {
            return [$at => is_bool($v) ? ($v ? 'yes' : 'no') : (string) $v];
        }
        $out = [];
        foreach ($v as $k => $x) {
            $out += self::flat($x, $at === '' || $at === 'settings' ? (string) $k : $at . ' › ' . (is_int($k) ? $k + 1 : $k));
        }
        return $out;
    }

    /** The words, and the code too where the words do not tell everything. @return list<array> */
    private static function pair(string $label, string $before, string $after, mixed $rawBefore, mixed $rawAfter): array
    {
        $rows = $before !== $after ? [self::row($label, $before, $after)] : [];
        $html = static fn (mixed $v): bool => is_string($v) && preg_match('/<(?!\/?(p|br|strong|em|b|i|ul|ol|li|h[2-4])\s*\/?>)[a-z\/]/i', $v) === 1;
        if ($before === $after || $html($rawBefore) || $html($rawAfter)) {
            $code = static fn (mixed $v): string => is_string($v) ? $v : ($v === null ? '' : (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
            $rows[] = self::row($label . ', exact content', $code($rawBefore), $code($rawAfter), true);
        }
        return $rows;
    }

    private static function show(?array $f, mixed $v): string
    {
        if (self::blank($v)) {
            return '';
        }
        if (is_array($v)) {
            $lines = [];
            foreach (self::flat($v) as $k => $x) {
                if ($x !== '') {
                    $lines[] = ($k !== '' ? $k . ': ' : '') . $x;
                }
            }
            return implode("\n", $lines);
        }
        $s = is_bool($v) ? ($v ? 'Yes' : 'No') : (string) $v;
        return match ($f['type'] ?? '') {
            'checkbox' => $s === '1' || $s === 'Yes' ? 'Yes' : 'No',
            'datetime' => preg_match('/^\d{4}-\d\d-\d\d[ T]\d\d:\d\d$/', $s) ? (new \DateTimeImmutable($s))->format('D j M Y, H:i') : (fmt_datetime($s) ?: $s),
            'select' => (string) (field_options($f)[$s] ?? $s),
            'media', 'file' => self::picture((int) $s),
            default => self::plain($s),
        };
    }

    private static function file(array $f): string
    {
        return $f['name'] . ', ' . Tools\Media::size((int) $f['size']) . ($f['width'] !== null ? ", {$f['width']} × {$f['height']} pixels" : '');
    }

    private static function picture(int $id): string
    {
        $m = media_find($id);
        return $m === null ? "File $id" : trim(($m['title'] ?: ($m['kind'] === 'image' ? 'Picture' : 'File')) . " (number $id" . ($m['kind'] === 'image' ? '' : ', ' . $m['original_name']) . ')');
    }

    /** Words without tags; links keep their address. */
    private static function plain(string $s): string
    {
        $s = (string) preg_replace('#<a\b[^>]*href="([^"]*)"[^>]*>(.*?)</a>#is', '$2 [$1]', $s);
        $s = (string) preg_replace('#<(br|/p|/li|/h[1-6])[^>]*>#i', "\n", $s);
        return trim(html_entity_decode(Facts::untag($s), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** @return array<string,array> */
    private static function fields(string $itemType): array
    {
        $type = $itemType === 'page' ? content_types()['pages'] ?? null : content_type_by_item($itemType);
        return $type === null ? [] : array_column($type['fields'], null, 'name');
    }

    private static function blank(mixed $v): bool
    {
        return $v === null || $v === '' || $v === [];
    }

    private static function status(string $s): string
    {
        return PUBLISH_STATUSES[$s] ?? $s;
    }

    private static function human(string $k): string
    {
        return ucfirst(trim((string) preg_replace('/[._]+/', ' ', $k)));
    }

    /** @return array{label:string, before:string, after:string, code:bool} */
    private static function row(string $label, string $before, string $after, bool $code = false): array
    {
        // Never shortened: whoever approves must be able to read all of it.
        return ['label' => $label, 'before' => $before, 'after' => $after, 'code' => $code];
    }
}
