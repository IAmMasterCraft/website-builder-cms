<?php
declare(strict_types=1);

/*
 * Addendum F: layout variety. The vocabulary (header and footer styles, hero
 * postures, the seventeen section compositions, page shapes and motion
 * character) follows the Hallmark skill's layout references (MIT), rebuilt
 * for Gather's page builder.
 *
 * One setting, "layout", holds the site's chrome and motion:
 *   header   edge | pill | masthead | slab | search | banner | rail
 *   footer   columns | mast | statement | colophon | newsletter | letter
 *   hero     classic | a posture (what a hero set to "Theme's choice" uses)
 *   motion   classic | still | subtle | lively
 *   sections classic | a theme key (whose composition preferences the
 *            sections set to "Theme's choice" follow)
 *   density  classic | airy | standard | compact (the negative-space scale:
 *            section padding, gutters; the measure and grids never change)
 * "classic" is how Gather looked before Addendum F: every hero and section
 * keeps its own Layout setting, and motion is what the theme always did.
 * Existing sites get the classic values (migration 032), so they look exactly
 * as before until the owner applies a theme's layout or changes a style.
 */

const LAYOUT_CLASSIC = ['header' => 'edge', 'footer' => 'columns', 'hero' => 'classic', 'motion' => 'classic', 'sections' => 'classic', 'density' => 'classic'];

/** @return array<string, array{0:string,1:string}> key => [label, one line] */
function layout_header_styles(): array
{
    return [
        'edge' => ['Edge-aligned', 'Name at the left edge, menu and actions at the right (Gather classic).'],
        'pill' => ['Floating pill', 'The bar floats as a rounded pill over the page.'],
        'masthead' => ['Masthead', 'A large centred name over a rule, the menu beneath.'],
        'slab' => ['Slab', 'A heavy full-width bar in the brand colour.'],
        'search' => ['Search-led', 'A visible search field in the bar.'],
        'banner' => ['Banner over a bar', 'A banner with the name and tagline; it scrolls away and the bar stays.'],
        'rail' => ['Side rail', 'On wide screens the menu stands in a rail at the left. Needs the sticky header.'],
    ];
}

/** @return array<string, array{0:string,1:string}> */
function layout_footer_styles(): array
{
    return [
        'columns' => ['Index columns', 'Your footer columns side by side (Gather classic).'],
        'mast' => ['Mast', 'The site name large over the links.'],
        'statement' => ['Statement', 'One closing sentence large, the links beneath.'],
        'colophon' => ['Colophon', 'Credits and address as one paragraph, then a single line.'],
        'newsletter' => ['Newsletter first', 'The sign-up form leads. Only while the newsletter is on.'],
        'letter' => ['Letter close', 'A short sign-off with the site name and the date it was last updated.'],
    ];
}

/** Hero postures (the "Theme's choice" of a hero and the hero's own Posture setting). */
function layout_hero_postures(): array
{
    return [
        'settled' => ['Settled', 'Text and picture side by side, centred in the first screen.'],
        'stage' => ['Stage', 'Shorter text beside a large picture that runs to the edge.'],
        'banner' => ['Banner', 'A shorter photo band, so the next section shows above the fold.'],
        'ledge' => ['Ledge', 'A tall photo with the heading resting on its lower edge.'],
        'corridor' => ['Corridor', 'One centred column of large type, no picture.'],
        'poster' => ['Poster', 'A full-screen photo with the text on its calmest part.'],
        'counter' => ['Counter', 'The action is the picture: the sign-up, booking or next event, set large.'],
        'index' => ['Index', 'A list of your events, work, issues or services is the hero.'],
    ];
}

/** @return array<string, array{0:string,1:string}> */
function layout_motion_presets(): array
{
    return [
        'still' => ['Still', 'Nothing moves but state: hover colours and focus. Like print.'],
        'subtle' => ['Subtle', 'One quiet fade as each section arrives, and hover feedback.'],
        'lively' => ['Lively', 'Reveals as you scroll, pinned sections that change as you read, sliding rails.'],
    ];
}

/** @return array<string, array{0:string,1:string}> */
function layout_densities(): array
{
    return [
        'airy' => ['Airy', 'More room between sections and wider gutters.'],
        'standard' => ['Standard', 'The usual spacing.'],
        'compact' => ['Compact', 'Tighter sections for long pages and dense content.'],
    ];
}

/** Hallmark's seventeen compositions (plus Gather's plain text and spacer), for labels and checks. */
function layout_compositions(): array
{
    return [
        'split' => 'Split', 'showcase' => 'Showcase', 'grid' => 'Grid', 'bento' => 'Bento', 'rows' => 'Rows', 'table' => 'Table',
        'figures' => 'Figures', 'steps' => 'Steps', 'statement' => 'Statement', 'band' => 'Band', 'form' => 'Form', 'rail' => 'Rail',
        'pinned' => 'Pinned', 'switcher' => 'Switcher', 'index' => 'Index', 'schedule' => 'Schedule', 'offer' => 'Offer',
        'prose' => 'Text', 'hero' => 'Hero', 'spacer' => 'Spacer',
    ];
}

/** The site's saved layout (classic values for anything missing or unknown). */
function layout_saved(): array
{
    return layout_clean((array) setting('layout', []));
}

/** Keep known values only; the rest falls back to classic. */
function layout_clean(array $in): array
{
    $out = LAYOUT_CLASSIC;
    $allowed = [
        'header' => layout_header_styles(),
        'footer' => layout_footer_styles(),
        'hero' => ['classic' => 1] + layout_hero_postures(),
        'motion' => ['classic' => 1] + layout_motion_presets(),
        'sections' => ['classic' => 1] + theme_list(),
        'density' => ['classic' => 1] + layout_densities(),
    ];
    foreach ($allowed as $k => $opts) {
        $v = $in[$k] ?? null;
        if (is_string($v) && array_key_exists($v, $opts)) {
            $out[$k] = $v;
        }
    }
    return $out;
}

/**
 * A theme's own layout (F1/F4): theme.json "layout" (header, footer, hero,
 * motion, prefer). Its sections follow that theme's composition preferences.
 */
function layout_theme_defaults(string $theme): array
{
    $l = (array) (theme_list()[$theme]['layout'] ?? []);
    $density = $l['density'] ?? match ((string) (theme_list()[$theme]['genre'] ?? '')) { 'editorial', 'atmospheric' => 'airy', 'playful' => 'compact', default => 'standard' };
    $out = layout_clean(['header' => $l['header'] ?? 'edge', 'footer' => $l['footer'] ?? 'columns', 'hero' => $l['hero'] ?? 'settled', 'motion' => $l['motion'] ?? 'subtle', 'sections' => $theme, 'density' => $density]);
    if ($out['density'] === 'classic') {
        $out['density'] = 'standard';
    }
    if ($out['hero'] === 'classic') {
        $out['hero'] = 'settled';
    }
    if ($out['motion'] === 'classic') {
        $out['motion'] = 'subtle';
    }
    return $out;
}

/** A theme's ordered composition preferences (most wanted first). @return list<string> */
function layout_theme_prefer(string $theme): array
{
    $p = (array) (theme_list()[$theme]['layout']['prefer'] ?? []);
    return array_values(array_filter($p, static fn ($c): bool => is_string($c) && array_key_exists($c, layout_compositions())));
}

/**
 * The layout this request renders with. Staff previewing a theme on the Design
 * screen with its layout (?theme_preview=<key>&layout_preview=1) see that
 * theme's layout; ?layout_try= lets staff try single values (dev render checks
 * and the Design screen's layout preview). Visitors always get the saved one.
 */
function layout_effective(): array
{
    $layout = layout_saved();
    if (is_staff(current_user())) {
        [$theme, $preview] = request_theme();
        if ($preview && (string) ($_GET['layout_preview'] ?? '') === '1') {
            $layout = layout_theme_defaults($theme);
        }
        $try = (string) ($_GET['layout_try'] ?? '');
        if ($try !== '' && strlen($try) < 300) {
            $pairs = [];
            foreach (explode(',', $try) as $pair) {
                [$k, $v] = array_pad(explode(':', $pair, 2), 2, '');
                $pairs[$k] = $v;
            }
            $layout = layout_clean($pairs + $layout);
        }
    }
    return $layout;
}

/** The header style in use: the side rail needs the sticky header (it is the sticky object). */
function layout_header_style(array $layout, bool $sticky): string
{
    return $layout['header'] === 'rail' && !$sticky ? 'edge' : $layout['header'];
}

/** The footer style in use: newsletter-first only while the newsletter is on. */
function layout_footer_style(array $layout): string
{
    return $layout['footer'] === 'newsletter' && !newsletter_on() ? 'columns' : $layout['footer'];
}

/** Validate the Design screen's layout form. @return array{0:array,1:array<string,string>} */
function layout_validate(array $input): array
{
    $out = [];
    $errors = [];
    $allowed = [
        'header' => layout_header_styles(),
        'footer' => layout_footer_styles(),
        'hero' => ['classic' => 1] + layout_hero_postures(),
        'motion' => ['classic' => 1] + layout_motion_presets(),
        'sections' => ['classic' => 1] + theme_list(),
        'density' => ['classic' => 1] + layout_densities(),
    ];
    foreach ($allowed as $k => $opts) {
        $v = (string) ($input[$k] ?? '');
        if (!array_key_exists($v, $opts)) {
            $errors[$k] = 'Choose one of the options.';
            $v = LAYOUT_CLASSIC[$k];
        }
        $out[$k] = $v;
    }
    return [$out, $errors];
}

// ---- Section compositions (F2) -----------------------------------------------

/**
 * The compositions each section type offers: key => [label, composition,
 * legacy settings it sets, photo-led]. A section's "Theme's choice" follows
 * the theme's preferences; "classic" keeps the section's own Layout setting.
 * @return array<string, array<string, array{label:string, comp:string, set:array, photo:bool}>>
 */
function layout_variant_table(): array
{
    static $t = null;
    if ($t !== null) {
        return $t;
    }
    $v = static fn (string $label, string $comp, array $set = [], bool $photo = false): array => ['label' => $label, 'comp' => $comp, 'set' => $set, 'photo' => $photo];
    $t = [
        'hero' => [
            'settled' => $v('Settled: text beside a picture', 'hero', ['layout' => 'split'], true),
            'stage' => $v('Stage: a large picture to the edge', 'hero', ['layout' => 'split'], true),
            'banner' => $v('Banner: a shorter photo band', 'hero', ['layout' => 'fullscreen', 'height' => 'tall'], true),
            'ledge' => $v('Ledge: heading on the photo’s lower edge', 'hero', ['layout' => 'fullscreen', 'height' => 'full'], true),
            'corridor' => $v('Corridor: one column of large type', 'hero', ['layout' => 'centered']),
            'poster' => $v('Poster: a full-screen photo', 'hero', ['layout' => 'fullscreen', 'height' => 'full'], true),
            'counter' => $v('Counter: the action is the picture', 'hero', ['layout' => 'centered']),
            'index' => $v('Index: your list is the hero', 'hero', ['layout' => 'centered']),
        ],
        'rich_text' => [
            'prose' => $v('A column of text', 'prose'),
            'split' => $v('Heading beside the text', 'split'),
            'statement' => $v('Statement: the opening set large', 'statement'),
        ],
        'text_image' => [
            'split' => $v('Text beside the picture', 'split', [], true),
            'showcase' => $v('Showcase: a wide picture under the text', 'showcase', [], true),
            'pinned' => $v('Pinned: the picture stays while the text scrolls', 'pinned', [], true),
        ],
        'features' => [
            'grid' => $v('Grid of cards', 'grid', ['style' => 'cards']),
            'rows' => $v('Rows with the icon inline', 'rows', ['style' => 'minimal']),
            'bento' => $v('Bento: mixed sizes, the first leads', 'bento', ['style' => 'cards']),
        ],
        'stats' => [
            'figures' => $v('Figures: large numbers with rules', 'figures', ['layout' => 'rules']),
            'band' => $v('Band with icon tiles', 'band', ['layout' => 'band']),
            'grid' => $v('Grid of cards', 'grid', ['layout' => 'cards']),
        ],
        'cta' => [
            'band' => $v('Band', 'band'),
            'statement' => $v('Statement: one large sentence', 'statement', ['tone' => 'soft']),
        ],
        'spacer' => [
            'space' => $v('Space', 'spacer', ['divider' => 'none']),
            'rule' => $v('Space with a hairline', 'spacer', ['divider' => 'line']),
        ],
        'split_metrics' => [
            'split' => $v('Picture beside the text', 'split', [], true),
            'figures' => $v('Figures: the numbers set large', 'figures'),
        ],
        'about_band' => [
            'showcase' => $v('Showcase: text over a wide picture', 'showcase', [], true),
            'split' => $v('Text beside the picture', 'split', [], true),
            'statement' => $v('Statement: the opening set large', 'statement'),
        ],
        'process' => [
            'steps' => $v('Steps across', 'steps', ['layout' => 'horizontal']),
            'timeline' => $v('Timeline down the page', 'rows', ['layout' => 'vertical']),
            'pinned' => $v('Pinned: the intro stays while the steps pass', 'pinned', ['layout' => 'vertical']),
        ],
        'points' => [
            'rows' => $v('Text beside the list', 'rows'),
            'grid' => $v('Grid under the heading', 'grid'),
        ],
        'showcase' => [
            'pinned' => $v('Pinned: the list stays while the cards pass', 'pinned', [], true),
            'rail' => $v('Rail: cards side by side', 'rail', [], true),
            'grid' => $v('Grid of cards', 'grid', [], true),
        ],
        'testimonials' => [
            'rail' => $v('Rail: one quote at a time', 'rail', ['layout' => 'slider']),
            'grid' => $v('Grid of quotes', 'grid', ['layout' => 'grid']),
            'statement' => $v('Statement: one quote large', 'statement', ['layout' => 'grid']),
        ],
        'tiers' => [
            'grid' => $v('Cards side by side', 'offer'),
            'table' => $v('Table: one row per option', 'table'),
        ],
        'logos' => [
            'band' => $v('Band: a moving row', 'band', ['style' => 'marquee']),
            'grid' => $v('Still grid', 'grid', ['style' => 'grid']),
        ],
        'latest_posts' => [
            'grid' => $v('Grid of cards', 'grid', ['layout' => 'grid'], true),
            'lead' => $v('Lead story and a grid', 'bento', ['layout' => 'magazine'], true),
            'index' => $v('Index: titles and dates', 'index', ['layout' => 'list']),
            'rail' => $v('Rail: swipe sideways', 'rail', ['layout' => 'carousel'], true),
        ],
        'upcoming_events' => [
            'grid' => $v('Grid of photo cards', 'grid', ['layout' => 'cards'], true),
            'schedule' => $v('Schedule: dates down the side', 'schedule', ['layout' => 'list']),
            'index' => $v('Index: dated rows in two columns', 'index', ['layout' => 'grid']),
            'rail' => $v('Rail: swipe sideways', 'rail', ['layout' => 'cards'], true),
        ],
        'event_calendar' => [
            'schedule' => $v('Month calendar', 'schedule'),
            'index' => $v('Index: the month’s events in a list', 'index'),
        ],
        'gallery' => [
            'grid' => $v('Square grid', 'grid', ['layout' => 'grid'], true),
            'bento' => $v('Bento: mixed sizes', 'bento', ['layout' => 'mosaic'], true),
            'rail' => $v('Rail: swipe sideways', 'rail', ['layout' => 'strip'], true),
            'showcase' => $v('Showcase: one wide photo, two beneath', 'showcase', ['layout' => 'grid'], true),
        ],
        'faq' => [
            'rows' => $v('Heading beside the questions', 'rows', ['layout' => 'split']),
            'grid' => $v('Two columns of questions', 'grid', ['layout' => 'stacked']),
        ],
        'downloads' => [
            'table' => $v('Table of files', 'table'),
            'grid' => $v('Grid of file cards', 'grid'),
        ],
        'leaders' => [
            'grid' => $v('Grid of photo cards', 'grid', ['layout' => 'cards'], true),
            'rows' => $v('Rows: names and roles', 'rows', ['layout' => 'list']),
            'rail' => $v('Rail: swipe sideways', 'rail', ['layout' => 'cards'], true),
        ],
        'awards' => [
            'grid' => $v('Grid of cards', 'grid'),
            'rows' => $v('Rows: recipient and award', 'rows'),
        ],
        'directory' => [
            'grid' => $v('Cards with details', 'grid', ['layout' => 'cards']),
            'index' => $v('Index: names only', 'index', ['layout' => 'list']),
        ],
        // Addendum G2.
        'chapters' => [
            'grid' => $v('Cards with details', 'grid', ['layout' => 'cards']),
            'index' => $v('Index: names by country', 'index', ['layout' => 'grouped']),
            'rows' => $v('Rows: place and coordinator', 'rows', ['layout' => 'rows']),
        ],
        'chapter_feed' => [
            'split' => $v('News beside events', 'split', ['layout' => 'split']),
            'rows' => $v('Rows: one list under the other', 'rows', ['layout' => 'list']),
        ],
        'birthdays' => [
            'grid' => $v('Grid of names', 'grid'),
            'rail' => $v('Rail: swipe sideways', 'rail'),
        ],
        'radio_player' => [
            'band' => $v('Band: the player across the page', 'band'),
            'split' => $v('Player beside the schedule link', 'split'),
        ],
        'services' => [
            'grid' => $v('Grid of cards', 'grid', ['layout' => 'grid'], true),
            'rows' => $v('Rows with price and booking', 'rows', ['layout' => 'list']),
            'table' => $v('Price-list table', 'table', ['layout' => 'list']),
        ],
        'price_list' => [
            'table' => $v('Price-list table', 'table'),
            'rows' => $v('Heading beside the price rows', 'rows'),
        ],
        'hours' => [
            'schedule' => $v('Week cards', 'schedule'),
            'split' => $v('Open now beside the week', 'split'),
        ],
        'portfolio' => [
            'grid' => $v('Grid of projects', 'grid', [], true),
            'index' => $v('Index: title, client and year', 'index'),
            'bento' => $v('Bento: the first project leads', 'bento', [], true),
            'rail' => $v('Rail: swipe sideways', 'rail', [], true),
        ],
        'listings' => [ // K2
            'grid' => $v('Grid of cards', 'grid', [], true),
            'rail' => $v('Rail: swipe sideways', 'rail', [], true),
        ],
        'subscribe' => [
            'form' => $v('Form beside the text', 'form', ['layout' => 'split']),
            'band' => $v('Band: centred', 'band', ['layout' => 'center']),
        ],
        'latest_episodes' => [
            'index' => $v('Index: one row per episode', 'index'),
            'grid' => $v('Grid of episodes', 'grid'),
        ],
        'latest_issue' => [
            'split' => $v('Cover beside the contents', 'split', [], true),
            'index' => $v('Index: the contents lead', 'index'),
        ],
        'donate' => [
            'split' => $v('Text beside the bank details', 'split'),
            'band' => $v('Band: centred on the brand colour', 'band'),
        ],
        'contact' => [
            'form' => $v('Details beside the form', 'form'),
            'rows' => $v('Details in rows, the form beneath', 'rows'),
        ],
        'form' => [
            'form' => $v('The heading over the form', 'form'),
            'split' => $v('Heading beside the form', 'split'),
        ],
        'embed' => [
            'showcase' => $v('Showcase: across the page', 'showcase'),
            'split' => $v('Heading beside the embed', 'split'),
        ],
        'certificate_check' => [
            'form' => $v('The heading over the form', 'form'),
            'split' => $v('Heading beside the form', 'split'),
        ],
    ];
    return $t;
}

/** @return array<string, array{label:string, comp:string, set:array, photo:bool}> */
function layout_section_variants(string $type): array
{
    return layout_variant_table()[$type] ?? [];
}

/** The builder field for a section's composition ('' = the theme's choice). */
function layout_variant_field(string $type): ?array
{
    $variants = layout_section_variants($type);
    if ($variants === []) {
        return null;
    }
    $options = ['' => $type === 'hero' ? 'Theme’s choice (the Design screen’s hero posture)' : 'Theme’s choice'];
    foreach ($variants as $k => $v) {
        $options[$k] = $v['label'];
    }
    return ['key' => 'variant', 'type' => 'variant', 'label' => $type === 'hero' ? 'Hero posture' : 'Composition', 'options' => $options, 'default' => '',
        'help' => 'The neighbouring sections should not share a composition; the builder warns when they do.'];
}

/**
 * Which composition a section has under the classic layout (its own Layout
 * setting): the variant whose legacy settings match, or null.
 */
function layout_classic_variant(string $type, array $settings): ?string
{
    $class = builder_section_class($type);
    if ($type === 'hero') {
        return null; // postures add their own markup; a classic hero keeps its Layout
    }
    $defaults = $class !== null ? $class::defaults() : [];
    foreach (layout_section_variants($type) as $k => $v) {
        if ($v['set'] === []) {
            continue;
        }
        $match = true;
        foreach ($v['set'] as $f => $want) {
            if ((string) ($settings[$f] ?? $defaults[$f] ?? '') !== (string) $want) {
                $match = false;
                break;
            }
        }
        if ($match) {
            return $k; // the first variant in order whose settings match (grid before rail, rows before table)
        }
    }
    return null;
}

/** The composition name of a section under the classic layout (for the builder's checks). */
function layout_classic_comp(string $type, array $settings): string
{
    $k = layout_classic_variant($type, $settings);
    if ($k !== null) {
        return layout_section_variants($type)[$k]['comp'];
    }
    // Classic sections whose own layout no variant names.
    return match ($type) {
        'hero' => 'hero', 'rich_text' => 'prose', 'spacer' => 'spacer', 'text_image', 'split_metrics', 'latest_issue', 'donate', 'radio_player' => 'split',
        'about_band', 'embed' => 'showcase', 'points' => 'rows', 'showcase' => 'pinned', 'tiers' => 'offer', 'event_calendar', 'hours' => 'schedule',
        'downloads' => 'table', 'price_list' => 'table', 'latest_episodes' => 'index', 'subscribe', 'contact', 'form' => 'form', 'cta' => 'band',
        'upcoming_events', 'directory' => 'index', 'chapter_feed' => 'split', 'faq' => 'rows', 'process' => 'rows',
        default => 'grid',
    };
}

/** Is a classic section photo-led? */
function layout_classic_photo(string $type, array $settings): bool
{
    return match ($type) {
        'gallery', 'text_image', 'split_metrics', 'about_band', 'showcase' => true,
        'latest_posts' => ($settings['layout'] ?? 'grid') !== 'list',
        'upcoming_events', 'leaders' => ($settings['layout'] ?? 'cards') === 'cards',
        'services' => ($settings['layout'] ?? 'grid') === 'grid',
        'portfolio', 'latest_issue' => true,
        'features' => ($settings['style'] ?? 'cards') === 'reveal',
        'cta' => ($settings['tone'] ?? '') === 'image',
        default => false,
    };
}

/**
 * Resolve every section's composition, in page order (F2): an explicit
 * choice wins; "Theme's choice" follows the layout's theme preferences and
 * never repeats the previous section's composition when another fits; under
 * the classic layout each section keeps its own Layout setting.
 * @return array<string, array{variant:?string, comp:string, photo:bool, explicit:bool}> by section id
 */
function layout_resolve(array $sections, ?array $layout = null): array
{
    $layout ??= layout_effective();
    $prefer = $layout['sections'] === 'classic' ? null : layout_theme_prefer($layout['sections']);
    $out = [];
    $prev = '';
    foreach ($sections as $s) {
        $type = (string) ($s['type'] ?? '');
        $id = (string) ($s['id'] ?? '');
        $class = builder_section_class($type);
        if ($class === null) {
            continue;
        }
        $settings = (is_array($s['settings'] ?? null) ? $s['settings'] : []) + $class::defaults();
        $variants = layout_section_variants($type);
        $chosen = (string) ($settings['variant'] ?? '');
        $explicit = $chosen !== '' && isset($variants[$chosen]);
        $variant = null;
        if ($explicit) {
            $variant = $chosen;
        } elseif ($type === 'hero') {
            $variant = $layout['hero'] !== 'classic' && isset($variants[$layout['hero']]) ? $layout['hero'] : null;
        } elseif ($prefer !== null && $variants !== []) {
            $rank = static function (string $k) use ($variants, $prefer): int {
                $i = array_search($variants[$k]['comp'], $prefer, true);
                return $i === false ? 99 : (int) $i;
            };
            $keys = array_keys($variants);
            usort($keys, static fn (string $a, string $b): int => [$rank($a), array_search($a, array_keys($variants), true)] <=> [$rank($b), array_search($b, array_keys($variants), true)]);
            $variant = $keys[0];
            foreach ($keys as $k) {
                if ($variants[$k]['comp'] !== $prev) {
                    $variant = $k;
                    break;
                }
            }
        }
        $comp = $variant !== null ? $variants[$variant]['comp'] : layout_classic_comp($type, $settings);
        $photo = $variant !== null ? $variants[$variant]['photo'] : layout_classic_photo($type, $settings);
        $out[$id] = ['variant' => $variant, 'comp' => $comp, 'photo' => $photo, 'explicit' => $explicit];
        if (empty($s['hidden']) && $comp !== 'spacer') {
            $prev = $comp;
        }
    }
    return $out;
}

/** Settings as a section renders them with its resolved composition (legacy settings set, `_variant` added). */
function layout_apply_variant(string $type, array $settings, ?string $variant): array
{
    $v = $variant !== null ? (layout_section_variants($type)[$variant] ?? null) : null;
    if ($v === null) {
        $settings['_variant'] = '';
        return $settings;
    }
    return array_merge($settings, $v['set'], ['_variant' => $variant]);
}

/**
 * Builder warnings (F2, Hallmark's page rules): neighbouring sections with the
 * same composition, and photographs taking more than a third of the page
 * below the hero.
 * @return list<array{kind:string, ids:list<string>, message:string}>
 */
function layout_warnings(array $sections, ?array $layout = null): array
{
    $resolved = layout_resolve($sections, $layout);
    $labels = layout_compositions();
    $visible = [];
    foreach ($sections as $s) {
        $id = (string) ($s['id'] ?? '');
        if (!empty($s['hidden']) || !isset($resolved[$id]) || !section_available((string) $s['type']) || $resolved[$id]['comp'] === 'spacer') {
            continue;
        }
        $visible[] = ['id' => $id, 'type' => (string) $s['type']] + $resolved[$id];
    }
    $out = [];
    for ($i = 1, $n = count($visible); $i < $n; $i++) {
        $a = $visible[$i - 1];
        $b = $visible[$i];
        if ($a['comp'] === $b['comp'] && !in_array($a['comp'], ['hero', 'prose'], true)) {
            $la = (builder_section_class($a['type']))::LABEL;
            $lb = (builder_section_class($b['type']))::LABEL;
            $out[] = ['kind' => 'neighbours', 'ids' => [$a['id'], $b['id']],
                'message' => '“' . $la . '” and “' . $lb . '” are next to each other with the same composition (' . $labels[$a['comp']] . '). Choose another composition for one of them.'];
        }
    }
    $body = array_values(array_filter($visible, static fn (array $x): bool => $x['type'] !== 'hero'));
    $photos = array_values(array_filter($body, static fn (array $x): bool => $x['photo']));
    if (count($body) >= 3 && count($photos) * 3 > count($body)) {
        $out[] = ['kind' => 'photos', 'ids' => array_column($photos, 'id'),
            'message' => count($photos) . ' of the ' . count($body) . ' sections below the hero are led by photographs. Keep photos to about a third of the page: set one of them as rows, an index or a statement.'];
    }
    return $out;
}

/** A built section set to an explicit composition (with the classic settings it stands for); used by the starters and demos. */
function layout_with_variant(array $section, string $variant): array
{
    $v = layout_section_variants((string) $section['type'])[$variant] ?? null;
    if ($v === null) {
        throw new InvalidArgumentException('Unknown composition ' . $section['type'] . '.' . $variant);
    }
    $section['settings'] = array_merge((array) ($section['settings'] ?? []), $v['set'], ['variant' => $variant]);
    return $section;
}

// ---- F6: display heads and figures sized by their column ----------------------

/** Length of the longest run a line may not break inside (words break only at spaces, hyphens, dashes and slashes). */
function fit_longest(string $text): int
{
    $max = 0;
    foreach (preg_split('/[\s\x{2010}-\x{2014}\/-]+/u', $text) ?: [] as $word) {
        $max = max($max, mb_strlen($word));
    }
    return max(2, min(24, $max));
}

/**
 * Classes for a display head or figure: layout.css shrinks its text when the
 * column is too narrow for the longest word at the display size, so a word
 * never breaks across lines. Pair with fit_in() for the text.
 */
function fit_cls(string $text, bool $figure = false): string
{
    return 'fit' . ($figure ? ' fit-figure' : '') . ' lw-' . fit_longest($text);
}

/** The text of a fitted element, escaped, in its sizing span. */
function fit_in(string $text, string $attrs = ''): string
{
    return '<span class="fit-t"' . $attrs . '>' . e($text) . '</span>';
}
