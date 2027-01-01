<?php
declare(strict_types=1);

/*
 * Addendum E5: demo content for each kind of site. The charity demo is
 * demo_seed() in demo.php; this file adds a fictional services business (a
 * cookery school and caterer) and a fictional creator studio (photography,
 * a magazine and a podcast). Everything is written for this build, uses the
 * credited photos in demo-assets/photos and the locally generated tones in
 * demo-assets/podcast, and states no invented figures: no visitor counts,
 * no "years of experience", no ratings totals. Quotes and partner names are
 * samples and are labelled so in the admin.
 */

/** @return array<string, array{label:string, description:string}> */
function demo_kinds(): array
{
    return [
        'charity' => ['label' => 'Community association', 'description' => 'Harbourside Community Association: news, events, albums, leaders, members, a radio station, menus and a home page.'],
        'business' => ['label' => 'Cookery school and caterer', 'description' => 'Quayside Kitchen: classes and catering with prices, opening hours with a holiday closure, the team and what each offers, booking requests, sample testimonials and a contact page.'],
        'creator' => ['label' => 'Photography and publishing studio', 'description' => 'Tidewater Studio: portfolio projects, two authors and their articles, a magazine issue, a podcast with two short episodes, and newsletter subscribers.'],
    ];
}

/** Load a kind's demo content and record it so it can be removed in one go. */
function demo_load(string $kind, int $userId): void
{
    if (!array_key_exists($kind, demo_kinds())) {
        throw new InvalidArgumentException('Unknown demo kind');
    }
    demo_tracked($kind, static function () use ($kind, $userId): void {
        match ($kind) {
            'business' => demo_seed_business($userId),
            'creator' => demo_seed_creator($userId),
            default => demo_seed($userId),
        };
    });
}

/** Is the site still empty enough for demo content (no pages, posts, services or projects)? */
function demo_site_empty(): bool
{
    foreach (['pages', 'posts', 'services', 'portfolio_projects'] as $t) {
        if ((int) q_val('SELECT COUNT(*) FROM ' . db_ident($t)) > 0) {
            return false;
        }
    }
    return true;
}

/** Store a file from demo-assets through the media pipeline. */
function demo_media_file(string $rel, string $title, int $userId, string $folder): ?int
{
    $src = BASE . '/demo-assets/' . $rel;
    if (!is_file($src)) {
        return null;
    }
    $tmp = tempnam(sys_get_temp_dir(), 'gdemo');
    $copy = $tmp . '.' . pathinfo($src, PATHINFO_EXTENSION);
    rename($tmp, $copy);
    copy($src, $copy);
    $id = media_store($copy, basename($src), (int) filesize($copy), $userId, false, ['folder' => $folder, 'visibility' => 'public', 'title' => $title]);
    is_file($copy) && unlink($copy);
    return $id;
}

/** Main, top bar and footer menus. $items: [label, type, ref|null, id|null, url|null, children]. */
function demo_menus(array $main, array $footer1, array $footer2, string $footer1Name, string $footer2Name): void
{
    $add = static function (int $menu, array $it, ?int $parent = null) use (&$add): void {
        [$label, $type, $ref, $id, $url] = $it;
        $itemId = db_insert('menu_items', ['menu_id' => $menu, 'parent_id' => $parent, 'label' => $label, 'target_type' => $type,
            'target_ref' => $ref, 'target_id' => $id, 'url' => $url, 'sort' => menu_next_sort($menu, $parent)]);
        foreach ($it[5] ?? [] as $child) {
            $add($menu, $child, $itemId);
        }
    };
    foreach ([['Main navigation', 'main', $main], [$footer1Name, 'footer_1', $footer1], [$footer2Name, 'footer_2', $footer2]] as [$name, $location, $items]) {
        if ($items === []) {
            continue;
        }
        $menu = demo_menu_insert($name, $location);
        foreach ($items as $it) {
            $add($menu, $it);
        }
    }
}

// ---- Services business ------------------------------------------------------

function demo_seed_business(int $userId): void
{
    setting_set('site.name', 'Quayside Kitchen');
    setting_set('site.tagline', 'Cookery classes, private dining and event catering by the harbour');
    setting_set('site.footer_about', 'A small cookery school and caterer on the quay. (Demo content: replace it with your own.)');
    setting_set('contact.email', 'hello@example.com');
    setting_set('contact.phone', '01632 960 456');
    setting_set('contact.address', '3 Rope Walk, Harbourside, HS1 4CD');
    setting_set('social', ['facebook' => '', 'x' => '', 'instagram' => 'https://www.instagram.com/', 'youtube' => '', 'linkedin' => '']);

    $ph = demo_photos($userId, ['dining', 'supper', 'aprons', 'picnic', 'festival', 'elder1', 'elder2', 'elder3', 'helpdesk']);

    // Services with each kind of price: fixed, from, a range and on request.
    $services = [
        ['Saturday cookery class', 'Classes', 'A relaxed morning at the stove: three seasonal dishes, cooked by you and eaten together at the long table.', 'fixed', 6500, null, 180, 1, 'dining'],
        ['Knife skills evening', 'Classes', 'Hold, sharpen and use a chef’s knife safely, then put it to work on a simple supper.', 'fixed', 4500, null, 120, 0, null],
        ['Private cookery lesson', 'Classes', 'One to one or for a small group in our kitchen, built around what you want to learn.', 'from', 12000, null, 120, 0, null],
        ['Private dining at home', 'Dining', 'We cook and serve a seasonal menu in your home, then leave the kitchen as we found it.', 'from', 45000, null, null, 1, 'supper'],
        ['Event catering', 'Catering', 'Long-table lunches, buffets and street-food stalls for parties, launches and festivals.', 'range', 1800, 4200, null, 1, 'festival'],
        ['Menu consultation', 'Catering', 'A planning session for your event menu, with tastings arranged separately.', 'request', null, null, 60, 0, null],
    ];
    $sid = [];
    foreach ($services as $i => [$name, $cat, $summary, $pt, $price, $max, $mins, $feat, $photo]) {
        $sid[$name] = db_insert('services', [
            'name' => $name, 'slug' => slugify($name), 'summary' => $summary, 'category' => $cat,
            'body' => demo_html($summary, 'Aprons, ingredients and recipes are included. Tell us about allergies or dietary needs when you book and we will adapt the menu.'),
            'price_type' => $pt, 'price_minor' => $price, 'price_max_minor' => $max, 'duration_minutes' => $mins,
            'featured' => $feat, 'bookable' => 1, 'sort' => $i, 'status' => 'published', 'cover_media_id' => $photo !== null ? $ph[$photo] : null,
        ]);
    }

    // Opening hours with one holiday closure ahead.
    $loc = db_insert('business_locations', ['name' => 'Quayside Kitchen', 'address' => "3 Rope Walk\nHarbourside HS1 4CD", 'phone' => '01632 960 456', 'email' => 'hello@example.com', 'map_url' => 'https://www.openstreetmap.org/', 'sort' => 0]);
    foreach ([2, 3, 4, 5] as $wd) {
        db_insert('opening_hours', ['location_id' => $loc, 'weekday' => $wd, 'opens' => '10:00:00', 'closes' => '18:00:00']);
    }
    db_insert('opening_hours', ['location_id' => $loc, 'weekday' => 6, 'opens' => '09:00:00', 'closes' => '16:00:00']);
    $closed = (new DateTimeImmutable('now', site_tz()))->modify('+12 days')->format('Y-m-d');
    db_insert('hours_exceptions', ['location_id' => $loc, 'start_date' => $closed, 'end_date' => $closed, 'label' => 'Closed for a private event', 'closed' => 1]);

    // The team, and the services each person offers.
    $team = demo_save('leader-groups', ['name' => 'The kitchen team', 'description' => 'The cooks who teach the classes and run the events.', 'sort' => '1'], $userId);
    $people = [
        ['Daniel Mensah', 'Head cook and teacher', 'elder3', ['Saturday cookery class', 'Private cookery lesson', 'Knife skills evening']],
        ['Rafael Costa', 'Private dining', 'elder2', ['Private dining at home', 'Menu consultation']],
        ['Peter Lund', 'Events and catering', 'elder1', ['Event catering', 'Menu consultation']],
    ];
    foreach ($people as $i => [$name, $role, $photo, $offers]) {
        $lid = demo_save('leaders', [
            'name' => $name, 'role_title' => $role, 'group_id' => (string) $team, 'sort' => (string) ($i + 1),
            'bio' => demo_html($name . ' cooks and teaches at Quayside Kitchen. (Fictional person for demo content.)'),
            'email' => 'hello@example.com', 'show_email' => '', 'show_bio' => '1', 'photo_media_id' => (string) $ph[$photo], 'status' => 'published',
            'term_start' => (new DateTimeImmutable('now', site_tz()))->modify('-1 year')->format('Y-m-d'), 'term_end' => '',
        ], $userId);
        foreach ($offers as $s) {
            q('INSERT IGNORE INTO leader_services (leader_id, service_id) VALUES (?, ?)', [$lid, $sid[$s]]);
        }
    }

    // A few booking requests in different states (customers need no account).
    $now = new DateTimeImmutable('now', utc());
    $requests = [
        ['Saturday cookery class', 'Mina Patel', 'mina.patel@example.net', 'new', '+9 days', 'Two places, please. One of us is vegetarian.', null],
        ['Private dining at home', 'Owen Hughes', 'owen.hughes@example.net', 'replied', '+20 days', 'Dinner for eight for a birthday.', null],
        ['Event catering', 'Lena Novak', 'lena.novak@example.net', 'confirmed', '+30 days', 'A long-table lunch for a book launch.', '+30 days 12:30'],
    ];
    foreach ($requests as $i => [$service, $name, $email, $status, $when, $msg, $confirmed]) {
        $date = (new DateTimeImmutable('now', site_tz()))->modify($when)->format('Y-m-d');
        $bid = db_insert('bookings', [
            'ref' => booking_new_ref(), 'kind' => 'booking', 'service_id' => $sid[$service], 'service_name' => $service,
            'name' => $name, 'email' => $email, 'phone' => '', 'preferred' => json_encode([['date' => $date, 'time' => 'morning']], JSON_THROW_ON_ERROR),
            'message' => $msg, 'status' => $status, 'consent_at' => $now->modify('-' . ($i + 1) . ' days')->format('Y-m-d H:i:s'), 'ip' => '',
            'confirmed_start' => $confirmed !== null ? (new DateTimeImmutable('now', site_tz()))->modify($confirmed)->setTimezone(utc())->format('Y-m-d H:i:s') : null,
            'confirmed_minutes' => $confirmed !== null ? 180 : null,
            'replied_at' => $status !== 'new' ? $now->format('Y-m-d H:i:s') : null,
        ]);
        db_insert('booking_events', ['booking_id' => $bid, 'event_type' => 'received', 'subject' => '', 'body' => null]);
        if ($status !== 'new') {
            db_insert('booking_events', ['booking_id' => $bid, 'user_id' => $userId, 'event_type' => $status === 'confirmed' ? 'confirmed' : 'reply', 'subject' => 'Your request', 'body' => 'Thank you for your request. (Demo reply.)']);
        }
    }

    foreach ([
        ['Classes', 'Do I need any experience?', 'No. Classes start from the basics and every cook works at their own pace.'],
        ['Classes', 'Can you cater for allergies?', 'Yes. Tell us when you book and we will adapt the recipes or suggest another class.'],
        ['Dining', 'How far do you travel for private dining?', 'Anywhere in Harbourside and the villages around it. Ask us about further afield.'],
        ['Catering', 'How early should I ask about catering?', 'As soon as you have a date. We confirm every request by email.'],
    ] as $i => [$cat, $q, $a]) {
        demo_save('faqs', ['question' => $q, 'answer' => demo_html($a), 'category' => $cat, 'sort' => (string) $i, 'status' => 'published', 'visibility' => 'public'], $userId);
    }

    $album = demo_save('albums', ['title' => 'In the kitchen', 'summary' => 'Classes, suppers and events.', 'body' => demo_html('Moments from classes and events.'),
        'album_date' => (new DateTimeImmutable('now', site_tz()))->modify('-30 days')->format('Y-m-d'), 'cover_media_id' => (string) $ph['dining'],
        'status' => 'published', 'publish_at' => demo_local('-30 days'), 'visibility' => 'public'], $userId);
    foreach (['dining', 'supper', 'aprons', 'picnic', 'festival', 'helpdesk'] as $p => $key) {
        db_insert('album_photos', ['album_id' => $album, 'media_id' => $ph[$key], 'caption' => DEMO_PHOTOS[$key][1], 'alt' => DEMO_PHOTOS[$key][1], 'sort' => $p]);
    }

    // Pages: home, about, prices and contact.
    $home = demo_save('pages', ['title' => 'Home', 'summary' => 'Cookery classes, private dining and event catering by the harbour.', 'status' => 'published', 'visibility' => 'public', 'is_home' => '1'], $userId);
    builder_initialise($home, demo_business_home_sections($ph), $userId);
    $about = demo_save('pages', ['title' => 'About', 'summary' => 'A small kitchen with a long table.', 'status' => 'published', 'visibility' => 'public'], $userId);
    builder_initialise($about, [
        builder_make('text_image', ['eyebrow' => '', 'heading' => 'A small kitchen with a long table', 'image_position' => 'right', 'media_id' => $ph['supper'],
            'body' => demo_html('Quayside Kitchen is a fictional cookery school and caterer used to show the Gather website builder.', 'Classes end the way a good meal should: everyone sitting down together to eat what they made.'),
            'button_label' => 'See the classes', 'button_url' => '/services']),
        builder_make('leaders', ['eyebrow' => '', 'heading' => 'Meet the cooks', 'head_layout' => 'split', 'count' => 6, 'link_label' => '', 'link_url' => ''], ['background' => 'soft']),
        builder_make('cta', ['eyebrow' => '', 'heading' => 'Cook with us', 'text' => 'Ask about a class, a dinner or an event. We reply by email.', 'button1_label' => 'Send a request', 'button1_url' => '/book', 'button2_label' => '', 'button2_url' => '', 'tone' => 'dark']),
    ], $userId);
    $prices = demo_save('pages', ['title' => 'Prices', 'summary' => 'What our classes, dinners and catering cost.', 'status' => 'published', 'visibility' => 'public'], $userId);
    builder_initialise($prices, [
        builder_make('price_list', ['eyebrow' => '', 'heading' => 'Prices', 'intro' => 'Classes include ingredients, aprons and recipes to take home.', 'note' => 'Catering is priced per guest; we confirm the total with you by email.']),
        builder_make('cta', ['eyebrow' => '', 'heading' => 'Ready to book?', 'text' => 'Choose a date or two and we will confirm by email.', 'button1_label' => 'Send a request', 'button1_url' => '/book', 'button2_label' => '', 'button2_url' => '', 'tone' => 'soft']),
    ], $userId);
    $contact = demo_save('pages', ['title' => 'Contact', 'summary' => 'Questions about classes, dinners or events.', 'status' => 'published', 'visibility' => 'public'], $userId);
    builder_initialise($contact, [
        builder_make('contact', ['heading' => 'Get in touch', 'show_map' => false]),
        builder_make('hours', ['eyebrow' => '', 'heading' => 'When we are open', 'show_exceptions' => true], ['background' => 'soft']),
        builder_make('faq', ['eyebrow' => '', 'heading' => 'Before you write', 'intro' => 'Quick answers to the questions we hear most often.', 'count' => 4]),
    ], $userId);

    demo_menus(
        [['Home', 'list', 'home', null, null], ['Classes and catering', 'url', null, null, '/services'], ['Prices', 'page', null, $prices, null],
            ['About', 'page', null, $about, null, [['About us', 'page', null, $about, null], ['Team', 'list', 'leaders', null, null], ['Gallery', 'list', 'gallery', null, null], ['FAQ', 'list', 'faq', null, null]]],
            ['Contact', 'page', null, $contact, null]],
        [['Classes and catering', 'url', null, null, '/services'], ['Prices', 'page', null, $prices, null], ['Book', 'url', null, null, '/book']],
        [['About us', 'page', null, $about, null], ['Team', 'list', 'leaders', null, null], ['Contact', 'page', null, $contact, null]],
        'Book', 'Kitchen'
    );
}

/** Business starter home: services and hours lead (eight sections). */
function demo_business_home_sections(array $ph): array
{
    return [
        layout_with_variant(builder_make('hero', [
            'layout' => 'split', 'height' => 'tall', 'eyebrow' => '', 'heading' => 'Cook with us',
            'text' => 'Hands-on cookery classes, private dinners at home and catering for the days that matter.',
            'button1_label' => 'Book a class', 'button1_url' => '/book', 'button2_label' => 'See prices', 'button2_url' => '/prices',
            'slides' => [['media_id' => $ph['dining'], 'caption' => '']],
        ]), 'counter'),
        layout_with_variant(builder_make('services', ['eyebrow' => '', 'heading' => 'Classes, dining and catering', 'intro' => 'Every class ends at the long table.', 'layout' => 'grid', 'show_prices' => true, 'count' => 3, 'link_label' => 'Everything we offer', 'link_url' => '/services'], ['background' => 'soft']), 'table'),
        layout_with_variant(builder_make('hours', ['eyebrow' => '', 'heading' => 'Opening hours', 'show_exceptions' => true]), 'split'),
        layout_with_variant(builder_make('price_list', ['eyebrow' => '', 'heading' => 'Prices', 'show_summary' => false, 'intro' => 'Ingredients, aprons and recipes are included in every class.', 'note' => 'Catering is priced per guest.'], ['background' => 'soft']), 'rows'),
        layout_with_variant(builder_make('leaders', ['eyebrow' => '', 'heading' => 'Meet the cooks', 'head_layout' => 'split', 'count' => 3, 'link_label' => 'The team', 'link_url' => '/leaders']), 'rail'),
        layout_with_variant(demo_testimonials_section(['eyebrow' => '', 'heading' => 'What guests say', 'head_layout' => 'split'], [
            ['quote' => 'I finally know how to hold a knife properly, and supper at the end was the best part.', 'name' => 'Sam Ortiz', 'role' => 'Knife skills evening', 'media_id' => null, 'rating' => ''],
            ['quote' => 'They cooked for our anniversary at home and left the kitchen cleaner than they found it.', 'name' => 'Ruth Adebayo', 'role' => 'Private dining', 'media_id' => null, 'rating' => ''],
            ['quote' => 'Our launch lunch was relaxed, generous and exactly on time.', 'name' => 'Northside Books', 'role' => 'Event catering', 'media_id' => null, 'rating' => ''],
        ], ['background' => 'soft']), 'statement'),
        layout_with_variant(builder_make('faq', ['eyebrow' => '', 'heading' => 'Good to know', 'count' => 3]), 'grid'),
        layout_with_variant(builder_make('cta', ['eyebrow' => '', 'heading' => 'Book a class or ask about an event', 'text' => 'Tell us the date and how many are coming. We reply by email.', 'button1_label' => 'Send a request', 'button1_url' => '/book', 'button2_label' => 'Contact us', 'button2_url' => '/contact', 'tone' => 'image', 'media_id' => $ph['supper']]), 'band'),
    ];
}

// ---- Creator studio -----------------------------------------------------------

function demo_seed_creator(int $userId): void
{
    setting_set('site.name', 'Tidewater Studio');
    setting_set('site.tagline', 'Photographs, stories and conversations from a working coast');
    setting_set('site.footer_about', 'A small photography and publishing studio. (Demo content: replace it with your own.)');
    setting_set('contact.email', 'studio@example.com');
    setting_set('contact.phone', '');
    setting_set('contact.address', 'Harbourside');
    setting_set('social', ['facebook' => '', 'x' => '', 'instagram' => 'https://www.instagram.com/', 'youtube' => '', 'linkedin' => '']);

    $ph = demo_photos($userId, ['street', 'porch', 'festival', 'field', 'meeting', 'mic', 'presenter', 'supper', 'dining', 'picnic', 'elder1', 'elder2', 'elder3', 'elder4', 'story']);

    $disc = [];
    foreach (['Photography', 'Editorial design', 'Exhibitions'] as $i => $n) {
        $disc[$n] = demo_save('disciplines', ['name' => $n, 'sort' => (string) $i], $userId);
    }
    $projects = [
        ['Faces of the quay', 'Harbour Trust', 'Portraits', 'Portraits of the people who keep the old quay working, made over one winter.', ['Photography', 'Exhibitions'], 1, 'elder3', ['elder1', 'elder2', 'elder3', 'elder4']],
        ['Festival season', 'City Arts Office', 'Photography and picture editing', 'A summer of outdoor festivals, from the first stall to the last song.', ['Photography'], 1, 'festival', ['festival', 'field', 'picnic']],
        ['The long table', 'Supper Club Press', 'Book design and photography', 'A cookbook built around shared suppers, with recipes from the cooks who made them.', ['Editorial design', 'Photography'], 1, 'supper', ['supper', 'dining']],
        ['City walks', 'Self-published', 'Photographs and words', 'A pocket guide to walking from the harbour to the cathedral.', ['Editorial design'], 0, 'street', []],
        ['Open meeting', 'Harbour Trust', 'Exhibition design', 'An exhibition about how the neighbourhood makes its decisions together.', ['Exhibitions'], 0, 'meeting', []],
    ];
    foreach ($projects as $i => [$title, $client, $role, $summary, $d, $feat, $cover, $gallery]) {
        $pid = demo_save('portfolio', ['title' => $title, 'client' => $client, 'year' => (string) (current_year() - intdiv($i, 2)), 'role' => $role, 'summary' => $summary,
            'body' => demo_html($summary, '<h2>The brief</h2>', 'Make something the client’s own team can keep using, long after the launch.', '<h2>What we made</h2>', 'A set of pictures, a simple layout and a short guide to using both. (Fictional project for demo content.)'),
            'disciplines' => array_map(static fn (string $n): string => (string) $disc[$n], $d), 'disciplines_present' => '1',
            'external_url' => '', 'cover_media_id' => (string) $ph[$cover], 'featured' => (string) $feat, 'status' => 'published', 'sort' => (string) $i,
            // K3: needed only where case studies are on already.
            'case_type' => 'programme', 'case_private' => '1', 'permission_status' => 'anonymised', 'approver' => 'Demo content', 'reviewed_on' => enquiry_today()], $userId);
        foreach ($gallery as $k => $key) {
            db_insert('portfolio_items', ['project_id' => $pid, 'kind' => 'image', 'media_id' => $ph[$key], 'caption' => DEMO_PHOTOS[$key][1], 'alt' => DEMO_PHOTOS[$key][1], 'sort' => $k]);
        }
    }

    // Two authors, their articles, a series and one magazine issue.
    $ada = demo_save('authors', ['name' => 'Ada Obi', 'role_title' => 'Editor', 'bio' => demo_html('Ada edits the magazine and writes about water, work and the coast. (Fictional person for demo content.)'), 'status' => 'published', 'sort' => '0', 'social_website' => 'https://example.com/'], $userId);
    $ben = demo_save('authors', ['name' => 'Ben Lee', 'role_title' => 'Writer and photographer', 'bio' => demo_html('Ben writes about food, markets and the people behind them. (Fictional person for demo content.)'), 'photo_media_id' => (string) $ph['presenter'], 'status' => 'published', 'sort' => '1'], $userId);
    $series = demo_save('series', ['name' => 'Working waters', 'description' => 'A short series about the people who work on the water.'], $userId);
    $issue = demo_save('issues', ['number' => '1', 'title' => 'The water issue', 'issue_date' => (new DateTimeImmutable('now', site_tz()))->format('Y-m-01'), 'cover_media_id' => (string) $ph['field'],
        'editor_note' => demo_html('Welcome to the first issue. This time we follow water: where it comes from, who works on it and what it means to the people who live beside it.'), 'status' => 'published'], $userId);
    $blog = (string) q_val("SELECT id FROM categories WHERE slug = 'blog'");
    $articles = [
        ['The ferry pilot', 'Crossings in every weather, and what the river teaches you.', [$ada], '-2 days', 'porch', 1, 1],
        ['Salt makers', 'How a family turned seawater into a living.', [$ben, $ada], '-6 days', 'picnic', 2, 2],
        ['Night market', 'Behind the stalls of the city’s oldest market.', [$ben], '-10 days', 'dining', null, 3],
        ['Walking to the cathedral', 'An unhurried route from the quay to the dome.', [$ada], '-30 days', 'street', null, null],
        ['Stories in the park', 'An afternoon with a storyteller and a very honest audience.', [$ben], '-50 days', 'story', null, null],
    ];
    foreach ($articles as [$title, $summary, $authors, $when, $photo, $part, $pos]) {
        $postId = demo_save('posts', [
            'title' => $title, 'summary' => $summary, 'category_id' => $blog, 'tags' => 'coast',
            'body' => demo_html($summary, 'This is demo content written for the Gather website builder. It shows how an article looks with bylines, reading time and related reading.', '<h2>On the water</h2>', 'The tide sets the timetable here, and everyone learns to read it.'),
            'cover_media_id' => (string) $ph[$photo], 'status' => 'published', 'publish_at' => demo_local($when), 'visibility' => 'public', 'allow_likes' => '1', 'allow_comments' => '1',
        ], $userId);
        q('DELETE FROM post_authors WHERE post_id = ?', [$postId]);
        foreach ($authors as $sort => $aid) {
            q('INSERT INTO post_authors (post_id, author_id, sort) VALUES (?, ?, ?)', [$postId, $aid, $sort]);
        }
        q('UPDATE posts SET series_id = ?, series_order = ?, issue_id = ?, issue_order = ? WHERE id = ?', [$part !== null ? $series : null, $part, $pos !== null ? $issue : null, $pos, $postId]);
    }

    // The podcast: one show, two short episodes of generated tones (no speech).
    $show = demo_save('podcast-shows', ['title' => 'Harbour Talks', 'summary' => 'Conversations with the people who work on the water.',
        'description' => demo_html('Conversations with the people who work on, under or beside the water. (Demo show: the episodes are short tone sequences, not recordings.)'),
        'author_name' => 'Tidewater Studio', 'owner_email' => 'studio@example.com', 'category' => 'Society & Culture', 'language' => 'en', 'cover_media_id' => (string) $ph['mic'], 'show_type' => 'episodic', 'status' => 'published'], $userId);
    foreach ([['ep1-tide-tables.m4a', 'Tide tables', 'Why the people who work the river still check the printed tables.', 21], ['ep2-night-shift.m4a', 'The night shift', 'What the harbour sounds like after midnight.', 7]] as $i => [$file, $title, $summary, $ago]) {
        $media = demo_media_file('podcast/' . $file, $title, $userId, 'podcast');
        if ($media === null) {
            continue; // a trimmed package without the demo audio
        }
        $seconds = (int) round((float) (demo_mp4_duration(BASE . '/demo-assets/podcast/' . $file) ?? 0));
        q('UPDATE media SET duration = ? WHERE id = ?', [$seconds, $media]);
        demo_save('episodes', ['show_id' => (string) $show, 'title' => $title, 'summary' => $summary, 'audio_media_id' => (string) $media,
            'duration' => (string) $seconds, 'season' => '1', 'episode_number' => (string) ($i + 1), 'episode_type' => 'full',
            'show_notes' => demo_html($summary, 'The audio in this demo episode is a short tone sequence made for Gather, not a recording.'),
            'transcript' => "This demo episode has no speech: it is a short sequence of tones.\n\nReplace it with your own episode and transcript.",
            'status' => 'published', 'publish_at' => demo_local('-' . $ago . ' days')], $userId);
    }

    // Newsletter topics and a few subscribers (not members).
    $topics = [];
    foreach ([['New issues', 1], ['Podcast episodes', 0]] as $i => [$n, $def]) {
        $topics[] = demo_save('newsletter-topics', ['name' => $n, 'is_default' => (string) $def, 'sort' => (string) $i], $userId);
    }
    foreach ([['rita@example.net', 'Rita', 'active', $topics], ['sam@example.net', 'Sam', 'active', [$topics[0]]], ['kofi@example.net', 'Kofi', 'pending', [$topics[1]]]] as [$email, $name, $status, $t]) {
        $sid = db_insert('subscribers', ['email' => $email, 'first_name' => $name, 'status' => $status, 'source' => 'demo content', 'confirmed_at' => $status === 'active' ? utc_now() : null]);
        subscriber_set_topics($sid, $t);
    }

    // Pages: home, about and contact.
    $home = demo_save('pages', ['title' => 'Home', 'summary' => 'Photographs, stories and conversations from a working coast.', 'status' => 'published', 'visibility' => 'public', 'is_home' => '1'], $userId);
    builder_initialise($home, demo_creator_home_sections($ph), $userId);
    $about = demo_save('pages', ['title' => 'About', 'summary' => 'Who we are and how we work.', 'status' => 'published', 'visibility' => 'public'], $userId);
    builder_initialise($about, [
        builder_make('text_image', ['eyebrow' => '', 'heading' => 'A small studio by the water', 'image_position' => 'right', 'media_id' => $ph['porch'],
            'body' => demo_html('Tidewater Studio is a fictional photography and publishing studio used to show the Gather website builder.', 'We make pictures, a magazine and a podcast about the people who live and work on the coast.'),
            'button_label' => 'See the work', 'button_url' => '/portfolio']),
        builder_make('subscribe', ['eyebrow' => '', 'heading' => 'Get the next issue by email', 'intro' => 'One email when a new issue or episode is out. Unsubscribe in one click.'], ['background' => 'soft']),
    ], $userId);
    $contact = demo_save('pages', ['title' => 'Contact', 'summary' => 'Commissions, stories and questions.', 'status' => 'published', 'visibility' => 'public'], $userId);
    builder_initialise($contact, [builder_make('contact', ['heading' => 'Write to the studio', 'show_map' => false])], $userId);

    demo_menus(
        [['Home', 'list', 'home', null, null], ['Work', 'url', null, null, '/portfolio'], ['Journal', 'list', 'blog', null, null],
            ['Magazine', 'url', null, null, '/issues', [['Issues', 'url', null, null, '/issues'], ['Authors', 'url', null, null, '/authors']]],
            ['Podcast', 'url', null, null, '/podcast'], ['About', 'page', null, $about, null], ['Contact', 'page', null, $contact, null]],
        [['Work', 'url', null, null, '/portfolio'], ['Journal', 'list', 'blog', null, null], ['Issues', 'url', null, null, '/issues'], ['Podcast', 'url', null, null, '/podcast']],
        [['About', 'page', null, $about, null], ['Newsletter', 'url', null, null, '/newsletter'], ['Contact', 'page', null, $contact, null]],
        'Read and listen', 'Studio'
    );
}

/** Creator starter home: work and the latest issue and episodes lead (seven sections). */
function demo_creator_home_sections(array $ph): array
{
    return [
        layout_with_variant(builder_make('hero', [
            'layout' => 'split', 'height' => 'tall', 'eyebrow' => '', 'heading' => 'Pictures and stories from a working coast',
            'text' => 'Photography, a magazine and a podcast about the people who live and work by the water.',
            'button1_label' => 'See the work', 'button1_url' => '/portfolio', 'button2_label' => 'Read the latest issue', 'button2_url' => '/issues',
            'slides' => [['media_id' => $ph['street'], 'caption' => '']],
        ]), 'poster'),
        layout_with_variant(builder_make('portfolio', ['eyebrow' => '', 'heading' => 'Selected work', 'featured_only' => true, 'count' => 3, 'link_label' => 'All projects', 'link_url' => '/portfolio'], ['background' => 'soft']), 'bento'),
        layout_with_variant(builder_make('latest_issue', ['eyebrow' => '', 'heading' => 'The latest issue', 'articles' => 3, 'link_label' => 'All issues', 'link_url' => '/issues']), 'index'),
        layout_with_variant(builder_make('latest_episodes', ['eyebrow' => '', 'heading' => 'From the podcast', 'count' => 2, 'link_label' => 'All episodes', 'link_url' => '/podcast'], ['background' => 'soft']), 'grid'),
        layout_with_variant(builder_make('latest_posts', ['eyebrow' => '', 'heading' => 'From the journal', 'count' => 3, 'layout' => 'grid', 'link_label' => 'The journal', 'link_url' => '/blog']), 'index'),
        layout_with_variant(builder_make('text_image', ['eyebrow' => '', 'heading' => 'A small studio by the water', 'image_position' => 'left', 'media_id' => $ph['porch'],
            'body' => demo_html('We take on a few commissions each season, and spend the rest of the time on the magazine and the podcast.'),
            'button_label' => 'About the studio', 'button_url' => '/about'], ['background' => 'soft']), 'split'),
        layout_with_variant(builder_make('subscribe', ['eyebrow' => '', 'heading' => 'Get the next issue by email', 'intro' => 'One email when a new issue or episode is out. Unsubscribe in one click.']), 'form'),
    ];
}
