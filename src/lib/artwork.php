<?php
declare(strict_types=1);

/*
 * Your own artwork for certificates and member cards: an uploaded picture
 * (the finished design, signatures and all) with text, the member's photo
 * and the QR code placed on top.
 *
 * The setting `artwork` maps each design to its picture and its items:
 *   {"membership": {"media_id": 12, "items": [{"text": "{name}", "x": 10, "y": 42, "w": 80, "size": 3, "align": "center", "weight": "bold", "colour": "dark"}]}}
 * x, w and size are percent of the picture's width, y percent of its height.
 * An item that is only {photo} or {qr} is a square, with x and y its top
 * left corner; for text, y is the middle of the line and a text wider than w
 * is printed smaller. A design without a picture keeps Gather's own look.
 *
 * It is drawn as SVG: positions are attributes, which the site's
 * Content-Security-Policy allows where inline styles are not.
 */

const ARTWORK_DESIGNS = [
    'membership' => ['label' => 'Membership certificate', 'feature' => 'certificates', 'visibility' => 'members', 'folder' => 'certificates',
        'placeholders' => ['name', 'member_number', 'membership_type', 'chapter', 'join_date', 'date', 'certificate_number', 'site', 'qr']],
    // Private: only admins who print inauguration certificates can open it.
    'inauguration' => ['label' => 'Inauguration certificate', 'feature' => 'certificates', 'visibility' => 'private', 'folder' => 'certificates',
        'placeholders' => ['chapter', 'level', 'person_1', 'person_2', 'person_3', 'date', 'certificate_number', 'site', 'qr']],
    'front' => ['label' => 'Member card, front', 'feature' => 'membership', 'visibility' => 'members', 'folder' => 'id-cards',
        'placeholders' => ['name', 'member_number', 'membership_type', 'chapter', 'valid_until', 'site', 'photo', 'qr']],
    'back' => ['label' => 'Member card, back', 'feature' => 'membership', 'visibility' => 'members', 'folder' => 'id-cards',
        'placeholders' => ['name', 'member_number', 'membership_type', 'chapter', 'valid_until', 'site', 'photo', 'qr']],
];
const ARTWORK_MAX_ITEMS = 12;
const ARTWORK_TEXT_MAX = 160;
const ARTWORK_ALIGN = ['left' => 'Left', 'center' => 'Centre', 'right' => 'Right'];
const ARTWORK_WEIGHT = ['normal' => 'Normal', 'bold' => 'Bold'];
const ARTWORK_COLOUR = ['dark' => 'Dark', 'brand' => 'Theme colour', 'white' => 'White'];
const ARTWORK_PEOPLE = 3;

/** One item of a design with every key, in range. */
function artwork_item(array $in): array
{
    $num = static fn (string $k, float $d, float $min, float $max): float => round(max($min, min($max, is_numeric($in[$k] ?? null) ? (float) $in[$k] : $d)), 2);
    $one = static fn (string $k, array $of, string $d): string => is_string($in[$k] ?? null) && isset($of[$in[$k]]) ? $in[$k] : $d;
    return [
        'text' => is_string($in['text'] ?? null) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', $in['text'])), 0, ARTWORK_TEXT_MAX) : '',
        'x' => $num('x', 10, 0, 100), 'y' => $num('y', 50, 0, 100), 'w' => $num('w', 80, 1, 100), 'size' => $num('size', 3, 0.5, 20),
        'align' => $one('align', ARTWORK_ALIGN, 'center'), 'weight' => $one('weight', ARTWORK_WEIGHT, 'normal'), 'colour' => $one('colour', ARTWORK_COLOUR, 'dark'),
    ];
}

/** A starting point for a design, shown until the owner saves their own. @return list<array> */
function artwork_starter(string $design): array
{
    return array_map(artwork_item(...), match ($design) {
        'membership' => [
            ['text' => '{name}', 'y' => 45, 'size' => 4, 'weight' => 'bold'],
            ['text' => 'Member number {member_number}', 'y' => 55, 'size' => 2],
            ['text' => '{date}', 'y' => 62, 'size' => 2],
            ['text' => '{qr}', 'x' => 45, 'y' => 72, 'w' => 10],
        ],
        'inauguration' => [
            ['text' => '{chapter}', 'y' => 45, 'size' => 4, 'weight' => 'bold'],
            ['text' => '{level}', 'y' => 53, 'size' => 2],
            ['text' => '{date}', 'y' => 60, 'size' => 2],
            ['text' => '{qr}', 'x' => 45, 'y' => 72, 'w' => 10],
        ],
        'front' => [
            ['text' => '{photo}', 'x' => 6, 'y' => 30, 'w' => 28],
            ['text' => '{name}', 'x' => 38, 'y' => 40, 'w' => 56, 'size' => 5, 'align' => 'left', 'weight' => 'bold'],
            ['text' => '{member_number}', 'x' => 38, 'y' => 52, 'w' => 56, 'size' => 3.5, 'align' => 'left'],
            ['text' => 'Valid until {valid_until}', 'x' => 38, 'y' => 62, 'w' => 56, 'size' => 3, 'align' => 'left'],
        ],
        default => [['text' => '{qr}', 'x' => 37, 'y' => 30, 'w' => 26]],
    });
}

/** The saved design, or the starter. @return array{media_id:int, items:list<array>} */
function artwork_design(string $design): array
{
    $all = setting('artwork', []);
    $d = is_array($all) && is_array($all[$design] ?? null) ? $all[$design] : [];
    $items = array_values(array_filter(array_map(static fn (mixed $i): array => artwork_item(is_array($i) ? $i : []), is_array($d['items'] ?? null) ? $d['items'] : []),
        static fn (array $i): bool => $i['text'] !== ''));
    return ['media_id' => (int) ($d['media_id'] ?? 0), 'items' => $items !== [] ? array_slice($items, 0, ARTWORK_MAX_ITEMS) : artwork_starter($design)];
}

/** The picture of a design, or null when Gather's own look is used. */
function artwork_picture(string $design): ?array
{
    $m = media_find(artwork_design($design)['media_id'] ?: null);
    return $m !== null && $m['kind'] === 'image' && (int) $m['width'] > 0 && (int) $m['height'] > 0 ? $m : null;
}

/** Problem with an item's text (an unknown placeholder; a photo or QR code with other text), or null. */
function artwork_text_problem(string $design, string $text): ?string
{
    $known = ARTWORK_DESIGNS[$design]['placeholders'];
    preg_match_all('/\{([^{}]*)\}/', $text, $m);
    foreach ($m[1] as $name) {
        if (!in_array(strtolower($name), $known, true) || ($name !== strtolower($name) && $name !== strtoupper($name))) {
            return 'Unknown placeholder {' . $name . '}.';
        }
        if (in_array(strtolower($name), ['photo', 'qr'], true) && $text !== '{' . strtolower($name) . '}') {
            return 'Put {' . strtolower($name) . '} on a line of its own.';
        }
    }
    return null;
}

/** Roughly how wide a text is at font size 1 (the browser's fonts are not known here; errs on the wide side). */
function artwork_text_width(string $text, bool $bold): float
{
    $w = 0.0;
    foreach (mb_str_split($text) as $c) {
        $w += match (true) {
            str_contains(" .,:;'’|!ijlI()[]-\u{00A0}", $c) => 0.33,
            str_contains('mwMW@%', $c) => 0.95,
            mb_strtoupper($c) === $c && mb_strtolower($c) !== $c => 0.74,
            default => 0.58,
        };
    }
    return $w * ($bold ? 1.06 : 1.0);
}

/**
 * A design filled in for one member or chapter, or null without a picture.
 * Units: the picture is 1000 wide. An item whose placeholder has no value is
 * left out (no "Chapter:" with nothing after it).
 * @param array<string,string> $values text placeholders
 * @return null|array{url:string, w:int, h:float, items:list<array>}
 */
function artwork_fill(string $design, array $values, string $verifyUrl = '', ?string $photoUrl = null): ?array
{
    $m = artwork_picture($design);
    if ($m === null) {
        return null;
    }
    $h = round(1000 * (int) $m['height'] / (int) $m['width'], 1);
    $items = [];
    foreach (artwork_design($design)['items'] as $i) {
        $x = $i['x'] * 10;
        $y = round($i['y'] * $h / 100, 1);
        $w = $i['w'] * 10;
        if ($i['text'] === '{photo}' || $i['text'] === '{qr}') {
            $kind = trim($i['text'], '{}');
            $src = $kind === 'qr' ? $verifyUrl : (string) $photoUrl;
            if ($src !== '') {
                $items[] = ['kind' => $kind, 'src' => $src, 'x' => $x, 'y' => $y, 'w' => $w];
            }
            continue;
        }
        $missing = false;
        $text = (string) preg_replace_callback('/\{([A-Za-z_0-9]+)\}/', static function (array $p) use ($values, &$missing): string {
            $v = (string) ($values[strtolower($p[1])] ?? '');
            $missing = $missing || $v === '';
            return $p[1] === strtoupper($p[1]) ? mb_strtoupper($v) : $v;
        }, $i['text']);
        if ($missing || $text === '') {
            continue;
        }
        $bold = $i['weight'] === 'bold';
        $size = min($i['size'] * 10, $w / max(0.1, artwork_text_width($text, $bold)));
        $items[] = ['kind' => 'text', 'text' => $text, 'x' => $x + ['left' => 0, 'center' => $w / 2, 'right' => $w][$i['align']], 'y' => round($y + 0.35 * $size, 1),
            'size' => round($size, 1), 'anchor' => ['left' => 'start', 'center' => 'middle', 'right' => 'end'][$i['align']], 'bold' => $bold, 'colour' => $i['colour']];
    }
    return ['url' => media_original_url($m), 'w' => 1000, 'h' => $h, 'items' => $items];
}

/** A member's card side on the owner's artwork, or null. @param array $card from card_data() */
function artwork_card(string $side, array $card, string $chapter): ?array
{
    return artwork_fill($side, [
        'name' => $card['name'], 'member_number' => $card['number'] !== '' ? $card['number'] : 'Pending', 'membership_type' => $card['type'], 'chapter' => $chapter,
        'valid_until' => $card['valid_until'] . ($card['expired'] ? ' (expired)' : ''), 'site' => $card['org'],
    ], $card['verify_url'], $card['photo']);
}

/** Example values for the preview on the settings screen. */
function artwork_example(string $design): ?array
{
    $today = certificate_date_words((new DateTimeImmutable('now', site_tz()))->format('Y-m-d'));
    return artwork_fill($design, [
        'name' => 'Ada Example', 'member_number' => member_settings()['prefix'] . '-26-0001', 'membership_type' => member_settings()['types'][0] ?? 'Member', 'chapter' => chapter_word(false) . ' name',
        'join_date' => $today, 'date' => $today, 'certificate_number' => 'EXAMPLE-0001', 'site' => (string) setting('site.name', 'Gather'), 'level' => certificate_settings()['levels'][0],
        'person_1' => 'First Person', 'person_2' => 'Second Person', 'person_3' => 'Third Person', 'valid_until' => 'Dec 2030',
    ], base_url('/verify/example/0123456789ab'), '/assets/img/artwork-photo.svg');
}

/** Does the inauguration artwork print names of people (so the issue form asks for them)? */
function artwork_wants_people(): bool
{
    return artwork_picture('inauguration') !== null && str_contains(strtolower(implode(' ', array_column(artwork_design('inauguration')['items'], 'text'))), '{person_');
}
