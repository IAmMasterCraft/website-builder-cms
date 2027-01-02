<?php
declare(strict_types=1);

/*
 * Addendum E1: site kinds and switchable features.
 *
 * The site kind (charity, business, creator) only sets defaults: which features
 * are on, the wording of a few public labels and the suggested themes. A feature
 * that is off hides its routes (404), menu items, admin sidebar links, builder
 * sections, permissions, dashboard cards, email templates and cron jobs. Its data
 * stays in the database and comes back when the feature is switched on again.
 *
 * Settings: 'site.kind' (string) and 'features' (feature key => bool; a key
 * missing from the stored map takes the kind's default).
 */

/** @return array<string, array{label:string, summary:string}> */
function site_kinds(): array
{
    return [
        'charity' => ['label' => 'Charity or association', 'summary' => 'Members, ID cards, dues, events, news, radio and a community around them.'],
        'business' => ['label' => 'Business or service', 'summary' => 'Services, bookings and enquiries, your team, a gallery, FAQs and testimonials.'],
        'creator' => ['label' => 'Creator or publisher', 'summary' => 'A portfolio, publishing with authors and issues, a podcast and a newsletter.'],
    ];
}

function site_kind(): string
{
    $k = (string) setting('site.kind', 'charity');
    return array_key_exists($k, site_kinds()) ? $k : 'charity';
}

/**
 * Every feature. 'built' => false marks features of later stages (E2, E3): they
 * are registered so kinds can name them, but stay off and hidden until built.
 * 'paths' are URL prefixes (public, account and admin) the feature owns; the
 * longest matching prefix decides, so /admin/members/birthdays belongs to
 * birthdays although /admin/members belongs to membership. 'requires' names
 * features that must be on as well.
 * @return array<string, array{label:string, help:string, built:bool, paths:list<string>, requires?:list<string>, sections?:list<string>, permissions?:list<string>, cron?:list<string>, emails?:list<string>}>
 */
function feature_registry(): array
{
    return [
        'membership' => [
            'label' => 'Membership and ID cards', 'built' => true,
            'help' => 'Sign-up, member numbers, digital ID cards and the public card check, members admin, custom fields, notices to members, and logging in as a member.',
            'paths' => ['/join', '/verify', '/account/card', '/account/notices', '/admin/members', '/admin/custom-fields', '/admin/locations', '/admin/settings/membership', '/admin/impersonate', '/admin/notices'],
            'permissions' => ['members', 'impersonate', 'essential_notices'],
            'cron' => ['purge_unverified'],
            'emails' => ['verify_email', 'welcome_', 'signup_existing', 'impersonation_notice'],
        ],
        'payments' => [
            'label' => 'Payments and dues', 'built' => true, 'requires' => ['membership'],
            'help' => 'Members report payments, admins confirm them; dues items, receipts and reports.',
            'paths' => ['/account/payments', '/verify-receipt', '/admin/payments', '/admin/settings/payments'],
            'permissions' => ['payments'],
            'cron' => ['payment_charges', 'payment_notices', 'payment_reminders', 'payment_retention', 'payment_reconcile'],
            'emails' => ['payment_'],
        ],
        'birthdays' => [
            'label' => 'Birthdays', 'built' => true, 'requires' => ['membership'],
            'help' => 'Birthday greetings to members, birthday notices for admins and the birthday celebrants section.',
            'paths' => ['/admin/members/birthdays', '/admin/settings/birthdays'],
            'sections' => ['birthdays'],
            'cron' => ['birthdays'],
            'emails' => ['birthday_'],
        ],
        'messages' => [
            'label' => 'Messages', 'built' => true, 'requires' => ['membership'],
            'help' => 'Direct messages between members and with the team, the Team inbox and reported messages.',
            'paths' => ['/account/messages', '/admin/messages', '/admin/settings/messages'],
            'permissions' => ['messages'],
            'cron' => ['message_digests', 'message_retention'],
            'emails' => ['message_'],
        ],
        'jobs' => [
            'label' => 'Jobs', 'built' => true, 'requires' => ['membership'],
            'help' => 'A jobs board members can post to, with approval and expiry. It can also find vacancies on employers’ own job lists.',
            'paths' => ['/jobs', '/account/jobs', '/admin/jobs'],
            'permissions' => ['jobs'],
            'cron' => ['job_expiry', 'job_finder'],
            'emails' => ['job_'],
        ],
        'radio' => [
            'label' => 'Radio', 'built' => true,
            'help' => 'An online radio station with a schedule, playlists and an on-demand library.',
            'paths' => ['/radio', '/api/radio', '/admin/radio'],
            'sections' => ['radio_player'],
            'permissions' => ['radio'],
        ],
        'events' => [
            'label' => 'Events', 'built' => true,
            'help' => 'Events with registration, tickets, a calendar and calendar files.',
            'paths' => ['/events', '/account/events', '/admin/events'],
            'sections' => ['upcoming_events', 'event_calendar'],
            'permissions' => ['events'],
            'emails' => ['event_'],
        ],
        'gallery' => [
            'label' => 'Gallery', 'built' => true,
            'help' => 'Photo albums and the gallery section. The media library itself is always on.',
            'paths' => ['/gallery', '/admin/albums'],
            'sections' => ['gallery'],
        ],
        'downloads' => [
            'label' => 'Downloads', 'built' => true,
            'help' => 'Files visitors or members can download, with counters.',
            'paths' => ['/downloads', '/account/downloads', '/admin/downloads'],
            'sections' => ['downloads'],
        ],
        'team' => [
            'label' => 'Team and leaders', 'built' => true,
            'help' => 'People profiles in groups, past leaders, and the leaders or team section.',
            'paths' => ['/leaders', '/admin/leaders', '/admin/leader-groups'],
            'sections' => ['leaders'],
        ],
        'awards' => [
            'label' => 'Awards', 'built' => true,
            'help' => 'Awards by year and the awards section.',
            'paths' => ['/awards', '/admin/awards'],
            'sections' => ['awards'],
        ],
        'branches' => [
            'label' => 'Chapters (branches) and groups', 'built' => true,
            'help' => 'Chapters or branches (national, state and local, with their own pages, content and members), affiliated groups with their own logins, and the directory, chapters and chapter news sections.',
            'paths' => ['/branches', '/chapters', '/groups', '/join/group', '/admin/branches', '/admin/groups', '/admin/settings/chapters'],
            'sections' => ['directory', 'chapters', 'chapter_feed'],
            'cron' => ['chapters_recalc'],
        ],
        'donations' => [
            'label' => 'Donations', 'built' => true,
            'help' => 'Donation details, the donate section and the donate footer widget.',
            'paths' => [],
            'sections' => ['donate'],
        ],
        'campaigns' => [
            'label' => 'Campaigns and newsletter', 'built' => true,
            'help' => 'Email campaigns to members and newsletter subscribers, the newsletter sign-up with double opt-in, topics and a preference centre, and the subscribe section.',
            'paths' => ['/admin/campaigns', '/account/newsletter', '/newsletter', '/admin/subscribers', '/admin/newsletter-topics'],
            'sections' => ['subscribe'],
            'cron' => ['campaigns_due'], // newsletter_cleanup runs even while this is off (L7: retention)
            'emails' => ['newsletter_'],
        ],
        'comments' => [
            'label' => 'Comments and likes', 'built' => true,
            'help' => 'Likes on posts and downloads, comments on posts, and the comment reports queue. Without memberships, readers sign in with an email link to comment.',
            'paths' => ['/like', '/comments', '/admin/comments'],
            // readers_cleanup runs even while comments are off (L7: retention).
            'emails' => ['comment_', 'reader_'],
        ],
        'services' => [
            'label' => 'Services and opening hours', 'built' => true,
            'help' => 'Services with prices and durations, the services list and pages, opening hours with exceptions, and the services, price list and hours sections.',
            'paths' => ['/services', '/admin/services', '/admin/hours'],
            'sections' => ['services', 'price_list', 'hours'],
        ],
        'bookings' => [
            'label' => 'Bookings and enquiries', 'built' => true,
            'help' => 'Booking and enquiry requests that the business confirms by email: the request form, the bookings inbox, confirmations with a calendar file, and the export.',
            'paths' => ['/book', '/admin/bookings', '/admin/settings/bookings'],
            'permissions' => ['bookings'],
            'cron' => ['booking_notices'], // booking_retention runs even while this is off (L7)
            'emails' => ['booking_'],
        ],
        'portfolio' => [
            'label' => 'Portfolio', 'built' => true,
            'help' => 'Projects and case studies with a gallery of images and videos, the portfolio grid with discipline filters, project pages and the portfolio section.',
            'paths' => ['/portfolio', '/admin/portfolio', '/admin/disciplines'],
            'sections' => ['portfolio'],
        ],
        'publishing' => [
            'label' => 'Publishing (issues, authors)', 'built' => true,
            'help' => 'Author profiles with bylines, author pages and feeds, series, magazine issues with ordered contents, and category feeds.',
            'paths' => ['/authors', '/issues', '/series', '/feed/category', '/admin/authors', '/admin/series', '/admin/issues'],
            'sections' => ['latest_issue'],
        ],
        'podcast' => [
            'label' => 'Podcast', 'built' => true,
            'help' => 'Podcast shows and episodes with audio uploads or links, episode pages, a podcast feed per show for Apple Podcasts and Spotify, and the latest episodes section.',
            'paths' => ['/podcast', '/admin/podcast-shows', '/admin/episodes'],
            'sections' => ['latest_episodes'],
        ],
        // Addendum H1: off by default for every kind.
        'volunteering' => [
            'label' => 'Volunteering', 'built' => true, 'requires' => ['membership'],
            'help' => 'Members apply to volunteer in the areas you list; admins approve or decline with a note, and members see their applications in their account.',
            'paths' => ['/account/volunteering', '/admin/volunteers'],
            'permissions' => ['volunteers'],
            'emails' => ['volunteer_'],
        ],
        // Addendum H5: off by default for every kind (admins can always change a type directly).
        'tier_changes' => [
            'label' => 'Membership type changes', 'built' => true, 'requires' => ['membership'],
            'help' => 'Members ask to move to another membership type from their account; an admin with the members permission approves or declines.',
            'paths' => ['/account/membership', '/admin/members/tier-requests'],
            'emails' => ['tier_change_'],
        ],
        // Addendum H2: off by default for every kind (members and group accounts propose; chapter admins review theirs).
        'proposals' => [
            'label' => 'Project proposals', 'built' => true, 'requires' => ['membership'],
            'help' => 'Members and group accounts send project proposals with up to three private files; admins review them with a note, and an approved proposal becomes a draft project in one click.',
            'paths' => ['/account/proposals', '/admin/proposals'],
            'permissions' => ['proposals'],
            'emails' => ['proposal_'],
        ],
        // Addendum H3: off by default for every kind (admins and Officers write; chapter admins acknowledge theirs).
        'reports' => [
            'label' => 'Reports', 'built' => true, 'requires' => ['membership'],
            'help' => 'Admins and members marked Officer send minutes, activity, project and financial reports with private files; admins acknowledge them or return them for changes.',
            'paths' => ['/account/reports', '/admin/reports', '/admin/settings/reports'],
            'permissions' => ['reports'],
            'emails' => ['report_'],
        ],
        // Addendum H4: off by default for every kind (issuing needs an unscoped admin with the members permission).
        'certificates' => [
            'label' => 'Certificates', 'built' => true, 'requires' => ['membership'],
            'help' => 'A membership certificate for every active member, beside the card, and inauguration certificates you issue to chapters; A4 print pages saved as PDF from the browser, checked with a QR code.',
            'paths' => ['/account/certificate', '/verify/certificate', '/admin/certificates', '/admin/settings/certificates'],
        ],
        // Addendum H6: off by default for every kind (Officers and admins claim; groups when the owner allows it; chapter admins handle theirs).
        // The bank-details cron (expense_privacy) is not listed: it runs even while the feature is off.
        'expenses' => [
            'label' => 'Expense claims', 'built' => true, 'requires' => ['membership'],
            'help' => 'Officers and admins (and partner groups, if you allow it) claim back what they spent, with receipts and bank details; admins ask questions, approve and mark claims paid, with totals per currency.',
            'paths' => ['/account/expenses', '/admin/expenses', '/admin/settings/expenses'],
            'permissions' => ['expenses'],
            'emails' => ['expense_'],
        ],
        // Addendum H7: off by default for every kind; group accounts live under branches. Reuses the members permission
        // (groups are site-wide, so chapter admins never reach these screens). The group page /groups/{slug} stays with branches.
        'partner_tools' => [
            'label' => 'Partner tools', 'built' => true, 'requires' => ['membership', 'branches'],
            'help' => 'Partner groups list products and services (shown once an admin approves them), post openings members can express interest in, share a sign-up link and see their programmes; programme pages list the groups taking part.',
            'paths' => ['/account/partner', '/account/offers', '/account/openings', '/programmes', '/admin/partners', '/admin/programmes'],
            'emails' => ['partner_'],
        ],
        // Addendum J1: on for every kind. /forms is not listed under paths: a page may already have that address, and
        // Site\Forms checks the switch itself. form_retention runs even while this is off.
        'forms' => [
            'label' => 'Forms', 'built' => true,
            'help' => 'Build your own forms with text, choice, date and file questions; show them on a page or share their address, and read or export the answers.',
            'paths' => ['/admin/forms'],
            'sections' => ['form'],
            'emails' => ['form_'],
        ],
        // Addendum K: off by default for every kind, so that an update changes nothing. The inbox itself belongs to no
        // feature; enquiry_retention runs even while this is off. Enquiry settings also serve K2 (Admin\Enquiries).
        'enquiries' => [
            'label' => 'Enquiry pipeline', 'built' => true,
            'help' => 'Turns the inbox into a small CRM: stages, a responsible person, notes, follow-up dates with reminders, filters, duplicate protection and an export.',
            'paths' => ['/admin/inbox.csv', '/admin/inbox/preferences'],
            'permissions' => ['enquiries_export'],
            'cron' => ['enquiry_follow_ups'],
            'emails' => ['enquiry_'],
        ],
        'listings' => [
            'label' => 'Businesses and products', 'built' => true,
            'help' => 'Records of your businesses, products or partners, with an official website that a super admin approves. Cards, menus and buttons follow the record.',
            'paths' => ['/admin/listings'], // not /go: a site may have a page of that name (listing_public() answers for /go/…)
            'sections' => ['listings'],
        ],
        'case_studies' => [
            'label' => 'Case studies', 'built' => true, 'requires' => ['portfolio'],
            'help' => 'Portfolio projects get case study fields, private evidence and permission notes, and cannot be published without permission.',
            'paths' => [],
        ],
        // The assistant (docs/agent.md): off by default for every kind. Its settings page stays open while it is off,
        // so the owner can finish setting it up first. Who may use it is decided in Agent\Setup::allowed().
        'agent' => [
            'label' => 'AI assistant', 'built' => true,
            'help' => 'Ask for changes in your own words. The assistant prepares drafts, and everything visitors would see waits for your approval. Needs your own account and key with an AI company, set up under System, AI assistant.',
            'paths' => ['/admin/assistant'],
            'cron' => ['agent'],
        ],
    ];
}

/** The features on by default for a kind (E1). @return array<string,bool> */
function kind_default_features(string $kind): array
{
    $on = match ($kind) {
        // Business: services, bookings, team, gallery, campaigns, downloads (FAQ and
        // testimonials are always available); events and every membership-type feature off.
        'business' => ['services', 'bookings', 'team', 'gallery', 'campaigns', 'downloads', 'forms'],
        // Creator: portfolio, publishing, podcast, newsletter, gallery, comments.
        'creator' => ['portfolio', 'publishing', 'podcast', 'campaigns', 'gallery', 'comments', 'forms'],
        // Charity or association: everything Gather did before Addendum E (later
        // features such as services and bookings stay off until switched on).
        default => ['membership', 'payments', 'birthdays', 'messages', 'jobs', 'radio', 'events', 'gallery', 'downloads', 'team', 'awards', 'branches', 'donations', 'campaigns', 'comments', 'forms'],
    };
    $out = [];
    foreach (array_keys(feature_registry()) as $k) {
        $out[$k] = in_array($k, $on, true);
    }
    return $out;
}

/** The stored switches over the kind's defaults (what the Features screen shows). @return array<string,bool> */
function feature_switches(): array
{
    $stored = setting('features', []);
    $out = kind_default_features(site_kind());
    foreach (is_array($stored) ? $stored : [] as $k => $v) {
        if (is_string($k) && array_key_exists($k, $out) && is_bool($v)) {
            $out[$k] = $v;
        }
    }
    return $out;
}

/** Save the switches. Everything that changes them comes through here. */
function features_store(array $switches): void
{
    $before = feature_on('enquiries');
    setting_set('features', $switches);
    if (!$before && feature_on('enquiries')) {
        enquiry_stages_place(); // K1: older messages get a stage
    }
}

/** Is a feature usable right now: built, switched on, and what it needs is on too. */
function feature_on(string $key): bool
{
    $reg = feature_registry();
    if (!isset($reg[$key]) || !$reg[$key]['built']) {
        return false;
    }
    $sw = feature_switches();
    if (!($sw[$key] ?? false)) {
        return false;
    }
    foreach ($reg[$key]['requires'] ?? [] as $dep) {
        if (!feature_on($dep)) {
            return false;
        }
    }
    return true;
}

/** The feature that owns a URL path (longest prefix), or null when it is always on. */
function feature_for_path(string $path): ?string
{
    $best = null;
    $len = 0;
    foreach (feature_registry() as $key => $f) {
        foreach ($f['paths'] as $p) {
            if (($path === $p || str_starts_with($path, $p . '/') || str_starts_with($path, $p . '.')) && strlen($p) > $len) {
                $best = $key;
                $len = strlen($p);
            }
        }
    }
    return $best;
}

/** Is this path reachable (its feature on, or it belongs to none)? /join/group needs membership too. */
function feature_path_on(string $path): bool
{
    $f = feature_for_path($path);
    if ($f === null) {
        return true;
    }
    if ($f === 'branches' && str_starts_with($path, '/join/') && !feature_on('membership')) {
        return false;
    }
    return feature_on($f);
}

/** Front controller check: a switched-off feature's routes answer 404. */
function feature_guard(string $path): void
{
    if (!feature_path_on($path)) {
        throw new Core\HttpException(404);
    }
}

/** Builder section type => feature (types not listed are always available). */
function feature_for_section(string $type): ?string
{
    foreach (feature_registry() as $key => $f) {
        if (in_array($type, $f['sections'] ?? [], true)) {
            return $key;
        }
    }
    return null;
}

function section_available(string $type): bool
{
    $f = feature_for_section($type);
    return $f === null || feature_on($f);
}

/** Admin permission key => feature that must be on for it to show. */
function permission_available(string $perm): bool
{
    foreach (feature_registry() as $key => $f) {
        if (in_array($perm, $f['permissions'] ?? [], true)) {
            return feature_on($key);
        }
    }
    return true;
}

/** Cron job => is its feature on? */
function cron_job_available(string $job): bool
{
    foreach (feature_registry() as $key => $f) {
        if (in_array($job, $f['cron'] ?? [], true)) {
            return feature_on($key);
        }
    }
    return true;
}

/** Email template key => is its feature on? Entries ending in "_" are prefixes. */
function email_template_available(string $templateKey): bool
{
    foreach (feature_registry() as $key => $f) {
        foreach ($f['emails'] ?? [] as $e) {
            if ($templateKey === $e || (str_ends_with($e, '_') && str_starts_with($templateKey, $e))) {
                return feature_on($key);
            }
        }
    }
    return true;
}

/**
 * Public wording that follows the site kind (E1). Admin labels stay plain.
 */
function kind_word(string $key): string
{
    $words = [
        'leaders' => ['charity' => 'Leaders', 'business' => 'Team', 'creator' => 'Team'],
        'leaders_heading' => ['charity' => 'Our leaders', 'business' => 'Our team', 'creator' => 'The team'],
        'leaders_intro' => ['charity' => 'The volunteers who guide the organisation, elected by members every year.', 'business' => 'The people you will work with.', 'creator' => 'The people behind the work.'],
        'past_leaders' => ['charity' => 'past leaders', 'business' => 'former team', 'creator' => 'former team'],
    ];
    return $words[$key][site_kind()] ?? $words[$key]['charity'] ?? $key;
}

/**
 * The header's call to action for the kind: "Join us" (sign-up), "Book" (the
 * booking form; the contact page while bookings are off), "Subscribe" (from the
 * newsletter sign-up, E3). Null when the kind has nothing to point at.
 * @return array{label:string, href:string, long:string}|null
 */
function kind_cta(): ?array
{
    // The owner's own header button (Header and footer) replaces the kind's.
    return owner_cta() ?? match (site_kind()) {
        'business' => feature_on('bookings') ? ['label' => 'Book', 'href' => '/book', 'long' => 'Book or ask us']
            : (q_val("SELECT id FROM pages WHERE slug = 'contact' AND status = 'published'") !== null ? ['label' => 'Book', 'href' => '/contact', 'long' => 'Book or ask us'] : null),
        'creator' => feature_on('campaigns') ? ['label' => 'Subscribe', 'href' => '/newsletter', 'long' => 'Get the newsletter'] : null,
        default => feature_on('membership') ? ['label' => 'Join us', 'href' => '/join', 'long' => 'Become a member'] : null,
    };
}

/**
 * The owner's own header button (Header and footer), or null when none is set.
 * @return array{label:string, href:string, long:string}|null
 */
function owner_cta(): ?array
{
    $label = trim((string) setting('header.cta_label', ''));
    $href = safe_url(listing_resolve_link((string) setting('header.cta_url', ''))); // K2
    return $label !== '' && $href !== '' ? ['label' => $label, 'href' => $href, 'long' => $label] : null;
}

/**
 * The button the header and footer show signed-out visitors: the owner's own
 * always; the kind's only while the log-in and standard buttons are switched on.
 * @return array{label:string, href:string, long:string}|null
 */
function header_cta(): ?array
{
    return (bool) setting('header.show_auth', true) ? kind_cta() : owner_cta();
}

/** Show the public "Log in" link: members can sign up, or readers comment. */
function public_login_visible(): bool
{
    return feature_on('membership') || feature_on('comments');
}

/**
 * Apply a kind: store it and (optionally) its default features. Content is never
 * deleted; switching features off only hides them.
 */
function site_kind_apply(string $kind, bool $withDefaults): void
{
    if (!array_key_exists($kind, site_kinds())) {
        throw new InvalidArgumentException('Unknown site kind');
    }
    setting_set('site.kind', $kind);
    if ($withDefaults) {
        features_store(kind_default_features($kind));
    }
}

/** Themes suggested for a kind (E4 gallery): Hallmark keywords that fit it. @return list<string> */
function kind_theme_words(string $kind): array
{
    return match ($kind) {
        'business' => ['service', 'studio', 'clinic', 'shop', 'booking', 'local', 'consulting', 'agency', 'restaurant', 'cafe', 'salon', 'trades', 'practice', 'pricing'],
        'creator' => ['magazine', 'journal', 'podcast', 'portfolio', 'writer', 'publisher', 'newsletter', 'essay', 'artist', 'photographer', 'studio', 'blog', 'editorial', 'music'],
        default => ['community', 'charity', 'association', 'nonprofit', 'volunteer', 'members', 'club', 'neighbourhood', 'festival', 'events', 'church', 'school', 'union', 'society'],
    };
}

/**
 * Should a link the owner placed (a section button) still show? Links to this
 * site's pages of a switched-off feature are hidden with it; other links stay.
 */
function link_available(string $url): bool
{
    if (!str_starts_with($url, '/') || str_starts_with($url, '//')) {
        return true;
    }
    return feature_path_on((string) parse_url($url, PHP_URL_PATH));
}
