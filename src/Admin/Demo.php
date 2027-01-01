<?php
declare(strict_types=1);

namespace Admin;

/**
 * Addendum E5: Super admin → Demo content. Shows what the demo added and
 * removes all of it in one step (only rows and files the demo created; any
 * the site's own content still uses are kept and listed).
 */
final class Demo
{
    /** Friendly names for the tables demo content lives in. */
    private const LABELS = [
        'posts' => 'Posts', 'pages' => 'Pages', 'page_revisions' => 'Page versions', 'media' => 'Photos and files', 'events' => 'Events',
        'event_tickets' => 'Event tickets', 'albums' => 'Albums', 'album_photos' => 'Album photos', 'downloads' => 'Downloads', 'leaders' => 'Leaders and team',
        'leader_groups' => 'Leader and team groups', 'leader_services' => 'Services each person offers', 'awards' => 'Awards', 'faqs' => 'Questions (FAQ)',
        'branches' => 'Branches', 'groups_orgs' => 'Groups', 'users' => 'Accounts (demo members)', 'members' => 'Member records', 'menus' => 'Menus',
        'menu_items' => 'Menu items', 'services' => 'Services', 'business_locations' => 'Locations', 'opening_hours' => 'Opening hours', 'listings' => 'Businesses and products',
        'hours_exceptions' => 'Holiday and special hours', 'bookings' => 'Booking requests', 'booking_events' => 'Booking history',
        'testimonials' => 'Testimonials (samples)', 'portfolio_projects' => 'Portfolio projects', 'portfolio_items' => 'Portfolio gallery items',
        'portfolio_disciplines' => 'Disciplines', 'authors' => 'Authors', 'series' => 'Series', 'issues' => 'Magazine issues',
        'podcast_shows' => 'Podcast shows', 'podcast_episodes' => 'Podcast episodes', 'subscribers' => 'Newsletter subscribers',
        'newsletter_topics' => 'Newsletter topics', 'tags' => 'Tags', 'post_tags' => 'Post tags', 'post_authors' => 'Bylines',
    ];

    public static function label(string $table): string
    {
        return self::LABELS[$table] ?? ucfirst(str_replace('_', ' ', $table));
    }

    public static function show(array $p): void
    {
        require_permission('super_admin');
        $counts = demo_counts();
        $rows = [];
        foreach ($counts as $t => $n) {
            $rows[] = ['label' => self::label($t), 'count' => $n];
        }
        usort($rows, static fn (array $a, array $b): int => strcmp($a['label'], $b['label']));
        $kind = demo_loaded_kind();
        render('admin/demo', [
            'title' => 'Demo content', 'rows' => $rows, 'total' => array_sum($counts),
            'kind' => $kind !== null ? (demo_kinds()[$kind]['label'] ?? $kind) : null,
            'settings' => (int) q_val('SELECT COUNT(*) FROM demo_settings'),
        ], 'admin');
    }

    public static function remove(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        if (input('confirm') !== '1') {
            flash('Tick the box to confirm that the demo content should be deleted.', 'error');
            redirect('/admin/settings/demo');
        }
        if (!demo_present()) {
            flash('There is no demo content on this site.');
            redirect('/admin/settings/demo');
        }
        $r = demo_remove();
        $kept = array_sum($r['kept']);
        audit('delete', 'demo', null, sprintf('removed demo content: %d rows, %d files, %d settings restored%s', $r['removed'], $r['files'], $r['settings'], $kept > 0 ? ', ' . $kept . ' kept because the site uses them' : ''));
        flash('Demo content removed: ' . pluralise($r['removed'], 'record') . ' and ' . pluralise($r['files'], 'file') . '.'
            . ($kept > 0 ? ' ' . pluralise($kept, 'demo record') . ' were kept because your own content uses them; they stay marked as samples.' : ''));
        redirect('/admin/settings/demo');
    }
}
