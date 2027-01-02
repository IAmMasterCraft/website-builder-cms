<?php
declare(strict_types=1);

/** Fallback main menu used until a menu is assigned to "main". */
function default_main_menu(): array
{
    $out = [];
    foreach (['home', 'news', 'events', 'gallery', 'leaders', 'downloads'] as $k) {
        [$label, $href] = menu_list_targets()[$k];
        if (!feature_path_on($href)) {
            continue; // E1
        }
        $out[] = ['label' => $label, 'href' => $href, 'new_tab' => false, 'active' => menu_is_active($href, request_path()), 'children' => []];
    }
    return $out;
}

/** Everything the public layout prints around the page (header, footer). */
function site_chrome(): array
{
    $path = request_path();
    [$theme, $themePreview] = request_theme();
    $main = menu_tree('main', $path);
    $hasMainMenu = q_val("SELECT id FROM menus WHERE location = 'main'") !== null;
    $social = [];
    foreach ((array) setting('social', []) as $network => $url) {
        if (is_string($url) && preg_match('#^https://#i', $url)) {
            $social[(string) $network] = $url;
        }
    }
    return [
        'site_name' => (string) setting('site.name', 'Gather'),
        'tagline' => (string) setting('site.tagline', ''),
        'logo' => media_find((int) setting('site.logo_media_id', 0) ?: null),
        'topbar' => (bool) setting('header.topbar', true),
        'show_auth' => (bool) setting('header.show_auth', true),
        'sticky' => (bool) setting('header.sticky', true),
        'phone' => (string) setting('contact.phone', ''),
        'email' => (string) setting('contact.email', ''),
        'address' => (string) setting('contact.address', ''),
        'charity_number' => (string) setting('org.charity_number', ''),
        'registration_label' => (string) setting('org.registration_label', 'Registered charity'),
        'social' => $social,
        'topbar_menu' => menu_tree('topbar', $path),
        'main_menu' => $hasMainMenu ? $main : default_main_menu(),
        'footer_blocks' => footer_blocks($path, $social),
        'listen_live' => listen_live_visible(),
        // G6: "Choose your country" (Design setting, off by default; null when off or no country has chapters).
        'country' => country_chooser_view(),
        'footer_about' => (string) setting('site.footer_about', ''),
        'footer_cta' => footer_cta_settings(),
        'donate_links' => feature_on('donations') ? donate_links() : [],
        // E1: the header call to action and log-in link follow the kind and features.
        'cta' => header_cta(),
        'show_login' => public_login_visible(),
        'user' => current_user(),
        'path' => $path,
        'flash' => flash(),
        'theme_css' => theme_css_url($theme, !$themePreview),
        // No analytics inside the builder/design preview frames.
        'analytics' => $themePreview || str_starts_with($path, '/admin') ? null : analytics_config(),
        'year' => (new DateTimeImmutable('now', site_tz()))->format('Y'),
        // Addendum F: header and footer styles and the motion preset.
        'layout' => $layout = layout_effective(),
        'header_style' => layout_header_style($layout, (bool) setting('header.sticky', true)),
        'footer_style' => layout_footer_style($layout),
    ];
}

/** F1: every footer link in one flat list (footer menus, then the standard links), for the one-line footers. @return list<array{label:string, href:string, new_tab:bool}> */
function footer_links_flat(array $blocks): array
{
    $out = [];
    $seen = [];
    foreach ($blocks as $b) {
        foreach ($b['widget'] === 'menu' ? $b['items'] : [] as $item) {
            foreach (array_merge([$item], $item['children'] ?? []) as $node) {
                $href = (string) $node['href'];
                if (!isset($seen[$href])) {
                    $seen[$href] = true;
                    $out[] = ['label' => (string) $node['label'], 'href' => $href, 'new_tab' => (bool) ($node['new_tab'] ?? false)];
                }
            }
        }
    }
    return $out;
}

/** F1 letter close: when the site's published content last changed (a real date, never invented). */
function site_last_updated(): ?string
{
    $a = q_val("SELECT MAX(updated_at) FROM pages WHERE status = 'published'");
    $b = q_val("SELECT MAX(updated_at) FROM posts WHERE status = 'published'");
    $max = max((string) ($a ?? ''), (string) ($b ?? ''));
    return $max !== '' ? $max : null;
}

/** The footer's call-to-action strip and big wordmark (Header and footer screen). */
function footer_cta_settings(): array
{
    return [
        'footer_cta' => (bool) setting('footer.cta', true),
        'footer_word' => (bool) setting('footer.wordmark', true),
        'footer_cta_heading' => (string) setting('footer.cta_heading', footer_cta_defaults()[0]),
        'footer_cta_text' => (string) setting('footer.cta_text', footer_cta_defaults()[1]),
    ];
}

/** E5: the footer strip's default heading and text follow the kind of site. @return array{0:string,1:string} */
function footer_cta_defaults(): array
{
    return match (site_kind()) {
        'business' => ['Ready when you are.', 'Send a request with the dates that suit you, and we will confirm by email.'],
        'creator' => ['Follow along.', 'New work, issues and episodes, sent by email when they are out.'],
        default => ['Be part of what happens next.', 'Join as a member, volunteer an afternoon or simply come along to the next event.'],
    };
}

/**
 * Admin sidebar (B1): groups of links visible to the current user. Each
 * group has a key (for remembering its open state), a label and an icon
 * (shown alone when the sidebar is folded to icons). Links the user may
 * not open are left out; empty groups disappear.
 * @return list<array{key:string,label:string,icon:string,links:list<array{0:string,1:string,2:string}>}>
 */
function admin_nav(?array $user): array
{
    $groups = [
        ['site', 'Site', 'globe', [
            ['/admin', 'Overview', 'home', null],
            ['/admin/pages', 'Pages', 'file', 'pages_menus'],
            ['/admin/templates', 'Templates', 'layout-template', 'pages_menus'],
            ['/admin/menus', 'Menus', 'menu', 'pages_menus'],
            ['/admin/layout', 'Header and footer', 'panels', 'pages_menus'],
            ['/admin/redirects', 'Redirects', 'external', 'pages_menus'],
            ['/admin/visibility', 'Search and AI', 'search', 'pages_menus'],
            ['/admin/media', 'Media library', 'image', 'gallery_media'],
        ]],
        // Who sees these: Agent\Setup::allowed() ('assistant' below).
        ['assistant', 'Assistant', 'sparkles', [
            ['/admin/assistant', 'Assistant', 'message', 'assistant'],
            ['/admin/assistant/changes', 'Proposed changes', 'inbox', 'assistant'],
            ['/admin/assistant/regular', 'Regular tasks', 'clock', 'assistant'],
            ['/admin/assistant/history', 'History', 'history', 'assistant'],
        ]],
        ['content', 'Content', 'layers', [
            ['/admin/posts', 'Posts', 'pen', 'content'],
            ['/admin/categories', 'Categories', 'tag', 'content'],
            ['/admin/events', 'Events', 'calendar', 'events'],
            ['/admin/albums', 'Gallery', 'images', 'gallery_media'],
            ['/admin/downloads', 'Downloads', 'file-down', 'content'],
            ['/admin/leaders', 'Leaders', 'users', 'content'],
            ['/admin/leader-groups', 'Leader groups', 'network', 'content'],
            ['/admin/awards', 'Awards', 'award', 'content'],
            ['/admin/faqs', 'FAQ', 'help', 'content'],
            ['/admin/testimonials', 'Testimonials', 'quote', 'content'],
            ['/admin/listings', 'Businesses and products', 'building', 'content'],
            ['/admin/branches', chapter_word(), 'pin', 'content'],
            ['/admin/settings/chapters', chapter_word() . ' settings', 'settings', 'super_admin'],
        ]],
        ['business', 'Bookings and services', 'calendar-check', [
            ['/admin/bookings', 'Bookings', 'inbox', 'bookings'],
            ['/admin/services', 'Services', 'tag', 'content'],
            ['/admin/hours', 'Opening hours', 'clock', 'content'],
            ['/admin/settings/bookings', 'Booking settings', 'settings', 'super_admin'],
        ]],
        // E3: creators and publishers.
        ['creator', 'Portfolio and publishing', 'book-open', [
            ['/admin/portfolio', 'Portfolio', 'briefcase', 'content'],
            ['/admin/disciplines', 'Disciplines', 'tag', 'content'],
            ['/admin/authors', 'Authors', 'users', 'content'],
            ['/admin/series', 'Series', 'layers', 'content'],
            ['/admin/issues', 'Magazine issues', 'book-open', 'content'],
            ['/admin/podcast-shows', 'Podcast shows', 'mic', 'content'],
            ['/admin/episodes', 'Episodes', 'play', 'content'],
        ]],
        ['members', 'Members', 'id-card', [
            ['/admin/members', 'Members', 'users', 'members'],
            ['/admin/groups', 'Groups', 'building', 'members'],
            // H7: partner tools (members permission; admins of the whole site only).
            ['/admin/partners', 'Partner offers', 'handshake', 'members'],
            ['/admin/partners/openings', 'Partner openings', 'briefcase', 'members'],
            ['/admin/programmes', 'Programmes', 'layers', 'members'],
            ['/admin/members/birthdays', 'Birthdays', 'gift', 'members'],
            ['/admin/members/tier-requests', 'Type changes', 'badge-check', 'members'],
            ['/admin/custom-fields', 'Custom fields', 'text-input', 'super_admin'],
            ['/admin/locations', 'Location lists', 'globe', 'super_admin'],
            ['/admin/certificates', 'Certificates', 'award', 'members'],
            ['/admin/settings/membership', 'Membership settings', 'settings', 'super_admin'],
            ['/admin/settings/certificates', 'Certificate settings', 'settings', 'super_admin'],
            ['/admin/settings/birthdays', 'Birthday notices', 'bell', 'super_admin'],
        ]],
        ['community', 'Community', 'heart-handshake', [
            ['/admin/jobs', 'Jobs', 'briefcase', 'jobs'],
            ['/admin/volunteers', 'Volunteers', 'hand-heart', 'volunteers'],
            ['/admin/volunteers/areas', 'Volunteering areas', 'tag', 'volunteers'],
            ['/admin/proposals', 'Proposals', 'sprout', 'proposals'],
            ['/admin/reports', 'Reports', 'file', 'reports'],
            ['/admin/reports/mine', 'My reports', 'pen', 'report_writer'],
            ['/admin/reports/types', 'Report types', 'tag', 'reports'],
            ['/admin/settings/reports', 'Report settings', 'settings', 'super_admin'],
            ['/admin/comments', 'Comments', 'message', 'content'],
        ]],
        ['messages', 'Messages', 'message', [
            ['/admin/messages', 'My messages', 'message', null],
            ['/admin/messages/team', 'Team inbox', 'inbox', 'messages'],
            ['/admin/messages/reports', 'Reported messages', 'flag', 'messages'],
            ['/admin/settings/messages', 'Message settings', 'settings', 'super_admin'],
        ]],
        ['payments', 'Payments', 'landmark', [
            ['/admin/payments', 'Pending', 'inbox', 'payments'],
            ['/admin/payments/all', 'All payments', 'history', 'payments'],
            ['/admin/payments/items', 'Dues and items', 'tag', 'payments'],
            ['/admin/payments/record', 'Record a payment', 'plus', 'payments'],
            ['/admin/payments/reports', 'Reports', 'activity', 'payments'],
            ['/admin/settings/payments', 'Payment settings', 'settings', 'super_admin'],
            // H6: expense claims (any admin claims; handling needs `expenses`).
            ['/admin/expenses', 'Expense claims', 'ticket', 'expenses'],
            ['/admin/expenses/mine', 'My expense claims', 'pen', 'report_writer'],
            ['/admin/settings/expenses', 'Expense settings', 'settings', 'super_admin'],
        ]],
        ['communications', 'Communications', 'mail', [
            ['/admin/campaigns', 'Campaigns', 'send', 'communications'],
            ['/admin/subscribers', 'Subscribers', 'users', 'communications'],
            ['/admin/newsletter-topics', 'Newsletter topics', 'tag', 'communications'],
            ['/admin/notices', 'Notices', 'bell', 'communications'],
            ['/admin/inbox', 'Inbox', 'inbox', 'enquiries'],
            ['/admin/settings/enquiries', 'Enquiry settings', 'settings', 'super_admin'],
            ['/admin/forms', 'Forms', 'text-input', 'communications'],
            ['/admin/email-templates', 'Email templates', 'file', 'communications'],
            ['/admin/email-log', 'Delivery log', 'activity', 'communications'],
            ['/admin/email-suppressions', 'Suppression list', 'mail-x', 'communications'],
            ['/admin/settings/email', 'Email settings', 'settings', 'super_admin'],
        ]],
        ['radio', 'Radio', 'radio', [
            ['/admin/radio', 'Library', 'music', 'radio'],
            ['/admin/radio/playlists', 'Playlists', 'list-music', 'radio'],
            ['/admin/radio/schedule', 'Schedule', 'calendar-days', 'radio'],
        ]],
        ['system', 'System', 'settings', [
            ['/admin/design', 'Design', 'palette', 'super_admin'],
            ['/admin/settings', 'Site settings', 'settings', 'super_admin'],
            ['/admin/settings/visibility', 'Search and AI settings', 'search', 'super_admin'],
            ['/admin/settings/features', 'Site kind and features', 'layers', 'super_admin'],
            ['/admin/settings/assistant', 'AI assistant', 'message', 'super_admin'],
            ['/admin/settings/demo', 'Demo content', 'sparkles', 'super_admin'],
            ['/admin/users', 'Users and roles', 'shield', 'super_admin'],
            ['/admin/two-step', 'Two-step login', 'shield', 'super_admin'],
            ['/admin/audit', 'Audit log', 'history', 'super_admin'],
            ['/admin/backups', 'Backups', 'hard-drive', 'super_admin'],
            ['/admin/health', 'System health', 'activity', 'super_admin'],
            ['/admin/updates', 'Updates', 'download', 'super_admin'],
        ]],
    ];
    $out = [];
    $scoped = admin_is_scoped($user);
    foreach ($groups as [$key, $label, $groupIcon, $links]) {
        $visible = [];
        foreach ($links as [$href, $text, $icon, $perm]) {
            if ($href === '/admin/assistant/changes' && !Admin\Assistant::live()) {
                continue; // on a local draft site nothing waits for approval
            }
            if ($href === '/admin/settings/enquiries' && !feature_on('enquiries') && !feature_on('listings')) {
                continue;
            }
            // E1: links of switched-off features disappear (their pages answer 404).
            // G5: a chapter admin sees only the screens that work inside a chapter.
            // H3/H6: every admin writes reports and claims expenses ('report_writer' = any staff account).
            if (($perm === null || ($perm === 'assistant' ? Agent\Setup::allowed($user) : ($perm === 'report_writer' ? is_staff($user) : user_can($user, $perm)))) && feature_path_on($href) && (!$scoped || scope_route_allowed($href))) {
                // D2: the pending payments count shows as a badge on its link.
                $badge = match ($href) {
                    '/admin/payments' => payment_pending_count(), '/admin/bookings' => bookings_new_count(),
                    '/admin/volunteers' => volunteer_pending_count($user), '/admin/members/tier-requests' => tier_pending_count($user), // H1, H5
                    '/admin/proposals' => proposal_new_count($user), '/admin/reports' => report_new_count($user), // H2, H3
                    '/admin/expenses' => expense_waiting_count($user), // H6
                    '/admin/partners' => partner_offer_pending_count($user), // H7
                    '/admin/forms' => form_unread_count($user), // J1
                    '/admin/assistant/changes' => Agent\Proposals::waiting($user),
                    default => 0,
                };
                $visible[] = $badge > 0 ? [$href, $text, $icon, $badge] : [$href, $text, $icon];
            }
        }
        if ($visible !== []) {
            $out[] = ['key' => $key, 'label' => $label, 'icon' => $groupIcon, 'links' => $visible];
        }
    }
    return $out;
}

/** The most specific sidebar link for a path ('' when none matches), and its group key. */
function admin_nav_active(array $nav, string $path): array
{
    // Screens without their own link highlight the link they belong to.
    foreach (['/admin/impersonate' => '/admin/members', '/admin/payments/member' => '/admin/payments/all'] as $prefix => $owner) {
        if (str_starts_with($path, $prefix . '/')) {
            $path = $owner;
        }
    }
    $href = '';
    $group = '';
    foreach ($nav as $g) {
        foreach ($g['links'] as [$h]) {
            $match = $h === '/admin' ? $path === '/admin' : ($path === $h || str_starts_with($path, $h . '/') || str_starts_with($path, $h . '.'));
            if ($match && strlen($h) > strlen($href)) {
                $href = $h;
                $group = $g['key'];
            }
        }
    }
    return [$href, $group];
}

/** Confidential concerns (contact section set to "concerns") are for super admins only: SQL for the inbox's visible rows. */
function inbox_kind_sql(?array $user): string
{
    return user_can($user, 'super_admin') ? '1=1' : (user_can($user, 'enquiries') ? "kind = 'message'" : '1=0');
}

function admin_chrome(): array
{
    $user = current_user();
    $scoped = admin_is_scoped($user);
    // G5: a chapter admin's bell counts only their chapters' contact messages.
    [$scopeCond, $scopeParams] = scope_sql('chapter_id', $user);
    $unread = user_can($user, 'enquiries') ? (int) q_val('SELECT COUNT(*) FROM contact_messages WHERE read_at IS NULL AND ' . inbox_kind_sql($user) . " AND $scopeCond", $scopeParams) : 0;
    // E1: switched-off features add nothing to the bell.
    $pendingComments = feature_on('comments') && !$scoped ? comments_reported_count() : 0;
    $pendingJobs = feature_on('jobs') && !$scoped ? (int) q_val("SELECT COUNT(*) FROM jobs WHERE status = 'pending'") : 0;
    $messageReports = user_can($user, 'messages') && feature_on('messages') ? msg_reports_open_count() : 0;
    // D1: "N birthdays today" for the people who receive the birthday notices.
    $birthdays = feature_on('birthdays') && !$scoped && birthday_is_recipient($user) ? birthday_count('today') : 0;
    // D2: payment reports waiting for review (one indexed COUNT per request).
    $payments = user_can($user, 'payments') && feature_on('payments') ? payment_pending_count() : 0;
    // E2: booking requests waiting for a first answer.
    $bookings = user_can($user, 'bookings') && feature_on('bookings') ? bookings_new_count() : 0;
    // H1 / H5: volunteer applications and membership type requests waiting (a chapter admin's chapters only).
    $volunteers = volunteer_pending_count($user);
    $tiers = tier_pending_count($user);
    // H2 / H3: new proposals and reports waiting for a reviewer (a chapter admin's chapters only).
    $proposals = proposal_new_count($user);
    $reports = report_new_count($user);
    // H6: expense claims to check or to pay (a chapter admin's chapters only; their own claims left out).
    $expenses = expense_waiting_count($user);
    // H7: partner products and services waiting for approval (admins of the whole site with the members permission).
    $partnerOffers = partner_offer_pending_count($user);
    $detail = ['unread' => $unread, 'comments' => $pendingComments, 'jobs' => $pendingJobs, 'message_reports' => $messageReports, 'birthdays' => $birthdays, 'payments' => $payments, 'bookings' => $bookings, 'volunteers' => $volunteers, 'tier_requests' => $tiers, 'proposals' => $proposals, 'reports' => $reports, 'expenses' => $expenses, 'partner_offers' => $partnerOffers, 'form_entries' => form_unread_count($user)];
    return [
        'site_name' => (string) setting('site.name', 'Gather'),
        'tile_url' => favicon_tile_url(), // C2: the site's icon tile next to its name
        'user' => $user,
        'nav' => $nav = admin_nav($user),
        'nav_active' => admin_nav_active($nav, request_path()),
        'path' => request_path(),
        'flash' => flash(),
        'notifications' => array_sum($detail),
        'notification_detail' => $detail,
        'notification_label' => admin_notification_label($detail),
        // C3: unread direct messages (own, plus the Team inbox with the messages permission).
        'messages_unread' => $user !== null && feature_on('messages') && !$scoped ? msg_admin_badge($user) : 0,
        // G5: the message centre is not open to chapter admins.
        'messages_link' => feature_on('messages') && !$scoped,
    ];
}

/** Text for the bell: "3 items need attention: 2 birthdays today, 1 payment report to review". */
function admin_notification_label(array $d): string
{
    $parts = array_filter([
        ($d['unread'] ?? 0) > 0 ? pluralise((int) $d['unread'], 'unread contact message') : '',
        ($d['comments'] ?? 0) > 0 ? pluralise((int) $d['comments'], 'reported comment') : '',
        ($d['jobs'] ?? 0) > 0 ? pluralise((int) $d['jobs'], 'job', 'jobs') . ' awaiting approval' : '',
        ($d['message_reports'] ?? 0) > 0 ? pluralise((int) $d['message_reports'], 'reported message') : '',
        ($d['birthdays'] ?? 0) > 0 ? pluralise((int) $d['birthdays'], 'birthday') . ' today' : '',
        ($d['payments'] ?? 0) > 0 ? pluralise((int) $d['payments'], 'payment report') . ' to review' : '',
        ($d['bookings'] ?? 0) > 0 ? pluralise((int) $d['bookings'], 'booking request') . ' to answer' : '',
        ($d['volunteers'] ?? 0) > 0 ? pluralise((int) $d['volunteers'], 'volunteer application') . ' to review' : '',
        ($d['tier_requests'] ?? 0) > 0 ? pluralise((int) $d['tier_requests'], 'membership type request') . ' to decide' : '',
        ($d['proposals'] ?? 0) > 0 ? pluralise((int) $d['proposals'], 'new project proposal') . ' to review' : '',
        ($d['reports'] ?? 0) > 0 ? pluralise((int) $d['reports'], 'report') . ' to acknowledge' : '',
        ($d['expenses'] ?? 0) > 0 ? pluralise((int) $d['expenses'], 'expense claim') . ' to handle' : '',
        ($d['partner_offers'] ?? 0) > 0 ? pluralise((int) $d['partner_offers'], 'partner item') . ' to approve' : '',
        ($d['form_entries'] ?? 0) > 0 ? pluralise((int) $d['form_entries'], 'unread form answer') : '',
    ]);
    $total = (int) array_sum($d);
    return $total === 0 ? 'Nothing needs attention' : pluralise($total, 'item') . ' need' . ($total === 1 ? 's' : '') . ' attention: ' . implode(', ', $parts);
}

/** Footer widgets a column can show (§3.2). */
function footer_widgets(): array
{
    return [
        'about' => 'About text and social icons',
        'menu' => 'A footer menu',
        'contact' => 'Contact details',
        'latest_posts' => 'Latest news',
        'social' => 'Social links',
        'donate' => 'Donate',
        'join' => '“Join us” button',
    ];
}

/** Up to four configured footer columns (defaults until the admin saves some). */
function footer_columns(): array
{
    $saved = setting('footer.columns');
    if (!is_array($saved)) {
        return [
            ['widget' => 'about', 'title' => '', 'menu' => 'footer_1', 'text' => ''],
            ['widget' => 'menu', 'title' => '', 'menu' => 'footer_1', 'text' => ''],
            ['widget' => 'menu', 'title' => '', 'menu' => 'footer_2', 'text' => ''],
            ['widget' => 'contact', 'title' => '', 'menu' => 'footer_1', 'text' => ''],
        ];
    }
    $out = [];
    foreach (array_slice($saved, 0, 4) as $c) {
        if (is_array($c) && array_key_exists((string) ($c['widget'] ?? ''), footer_widgets())) {
            $out[] = ['widget' => (string) $c['widget'], 'title' => (string) ($c['title'] ?? ''), 'menu' => (string) ($c['menu'] ?? 'footer_1'), 'text' => (string) ($c['text'] ?? '')];
        }
    }
    return $out;
}

/** Footer columns with the data each widget prints; empty widgets are dropped. */
function footer_blocks(string $path, array $social): array
{
    $blocks = [];
    foreach (footer_columns() as $c) {
        $b = $c + ['items' => [], 'posts' => [], 'links' => []];
        switch ($c['widget']) {
            case 'menu':
                $b['items'] = menu_tree($c['menu'], $path);
                if ($b['items'] === []) {
                    continue 2;
                }
                $b['title'] = $c['title'] !== '' ? $c['title'] : (string) q_val('SELECT name FROM menus WHERE location = ?', [$c['menu']]);
                break;
            case 'latest_posts':
                $b['posts'] = posts_latest(3, current_user());
                if ($b['posts'] === []) {
                    continue 2;
                }
                $b['title'] = $c['title'] !== '' ? $c['title'] : 'Latest news';
                break;
            case 'social':
                if ($social === []) {
                    continue 2;
                }
                $b['title'] = $c['title'] !== '' ? $c['title'] : 'Follow us';
                break;
            case 'donate':
                if (!feature_on('donations')) {
                    continue 2; // E1
                }
                $b['links'] = donate_links();
                $b['title'] = $c['title'] !== '' ? $c['title'] : 'Support us';
                $b['text'] = $c['text'] !== '' ? $c['text'] : 'Your donation keeps our community activities going.';
                break;
            case 'join':
                if (!feature_on('membership')) {
                    continue 2; // E1
                }
                $b['title'] = $c['title'] !== '' ? $c['title'] : 'Become a member';
                $b['text'] = $c['text'] !== '' ? $c['text'] : 'Join us for events, news and a digital member card.';
                break;
            case 'contact':
                $b['title'] = $c['title'] !== '' ? $c['title'] : 'Contact';
                break;
            case 'about':
                $b['text'] = $c['text'] !== '' ? $c['text'] : (string) setting('site.footer_about', '');
                break;
        }
        $blocks[] = $b;
    }
    return $blocks;
}

/** "Listen live" header button: setting on and the station switched on and on air (§3.2, §6). */
function listen_live_visible(): bool
{
    return (bool) setting('header.listen_live', true) && radio_on_air();
}