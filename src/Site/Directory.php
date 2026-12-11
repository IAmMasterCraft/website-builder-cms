<?php
declare(strict_types=1);

namespace Site;

/** Awards, FAQ and groups: single public list pages (chapters: Site\Chapters). */
final class Directory
{
    public static function awards(array $p): void
    {
        $years = array_map('intval', array_column(q_all('SELECT DISTINCT year FROM awards WHERE ' . published_sql() . ' ORDER BY year DESC'), 'year'));
        $year = input_int('year', 0, true);
        $year = in_array($year, $years, true) ? $year : 0;
        $rows = q_all('SELECT * FROM awards WHERE ' . published_sql() . ($year ? ' AND year = ?' : '') . ' ORDER BY year DESC, sort, id', $year ? [$year] : []);
        media_preload(array_column($rows, 'photo_media_id'));
        $byYear = [];
        foreach ($rows as $r) {
            $byYear[(int) $r['year']][] = $r;
        }
        render('site/awards', ['title' => 'Awards', 'by_year' => $byYear, 'years' => $years, 'year' => $year, 'canonical' => '/awards']);
    }

    public static function faq(array $p): void
    {
        $rows = q_all('SELECT * FROM faqs WHERE ' . published_sql() . ' AND ' . visibility_sql('', current_user()) . ' ORDER BY category, sort, id');
        $groups = [];
        foreach ($rows as $r) {
            $groups[$r['category'] !== '' ? $r['category'] : 'General'][] = $r;
        }
        render('site/faq', ['title' => 'Frequently asked questions', 'groups' => $groups, 'canonical' => '/faq']);
    }

    public static function groups(array $p): void
    {
        $rows = q_all("SELECT * FROM groups_orgs WHERE status = 'active' ORDER BY sort, name");
        media_preload(array_column($rows, 'logo_media_id'));
        render('site/groups', ['title' => 'Affiliated groups', 'rows' => $rows, 'canonical' => '/groups']);
    }

    /** H7: one listed group's page, with its approved products and services and its programmes (partner tools on). */
    public static function group(array $p): void
    {
        $g = partner_group_public((string) $p['slug']);
        if ($g === null) {
            abort(404);
        }
        $partner = feature_on('partner_tools');
        $offers = $partner ? partner_offers_approved((int) $g['id']) : [];
        media_preload(array_merge([$g['logo_media_id']], array_column($offers, 'image_media_id')));
        render('site/group_show', [
            'title' => (string) $g['name'], 'meta_description' => excerpt((string) ($g['description'] ?? ''), 160), 'g' => $g,
            'logo' => media_find($g['logo_media_id'] ? (int) $g['logo_media_id'] : null),
            'offers' => $offers, 'programmes' => $partner ? programmes_of_group((int) $g['id']) : [], 'canonical' => '/groups/' . $g['slug'],
        ]);
    }

    /** H7: published programmes. */
    public static function programmes(array $p): void
    {
        render('site/programmes_index', ['title' => 'Programmes', 'rows' => programmes_published(), 'canonical' => '/programmes', 'meta_description' => 'Our programmes and the partner groups taking part.']);
    }

    /** H7: one published programme and the listed groups taking part. */
    public static function programme(array $p): void
    {
        $row = programme_public((string) $p['slug']);
        if ($row === null) {
            abort(404);
        }
        $groups = programme_groups_public((int) $row['id']);
        media_preload(array_column($groups, 'logo_media_id'));
        render('site/programme_show', [
            'title' => (string) $row['name'], 'meta_description' => excerpt((string) $row['description'], 160), 'programme' => $row, 'groups' => $groups,
            'canonical' => '/programmes/' . $row['slug'],
        ]);
    }
}
