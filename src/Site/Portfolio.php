<?php
declare(strict_types=1);

namespace Site;

/** E3: the portfolio grid (discipline filters are plain links) and one page per project. */
final class Portfolio
{
    public static function index(array $p): void
    {
        $disciplines = [];
        foreach (portfolio_disciplines(true) as $d) {
            $disciplines[(string) $d['slug']] = (string) $d['name'];
        }
        $discipline = query_param('discipline');
        if ($discipline !== '' && !isset($disciplines[$discipline])) {
            $discipline = '';
        }
        render('site/portfolio_index', [
            'title' => $discipline !== '' ? 'Portfolio: ' . $disciplines[$discipline] : 'Portfolio',
            'meta_description' => 'Selected work and case studies.',
            'projects' => portfolio_published($discipline), 'disciplines' => $disciplines, 'discipline' => $discipline,
            'canonical' => '/portfolio' . ($discipline !== '' ? '?discipline=' . rawurlencode($discipline) : ''),
        ]);
    }

    public static function show(array $p): void
    {
        $project = q_one("SELECT * FROM portfolio_projects WHERE slug = ? AND status = 'published'", [$p['slug']]);
        $preview = false;
        if ($project === null && staff_can_preview(current_user(), null, false)) {
            $project = q_one('SELECT * FROM portfolio_projects WHERE slug = ?', [$p['slug']]);
            $preview = $project !== null;
        }
        if ($project === null) {
            abort(404);
        }
        $project = portfolio_attach_disciplines([$project])[0];
        $case = portfolio_case($project); // K3
        $cover = media_find($project['cover_media_id'] ? (int) $project['cover_media_id'] : null);
        [$prev, $next] = portfolio_neighbours($project);
        render('site/portfolio_show', [
            'title' => trim((string) ($project['seo_title'] ?? '')) !== '' ? (string) $project['seo_title'] : (string) $project['title'],
            'meta_description' => excerpt(trim((string) ($project['seo_description'] ?? '')) !== '' ? (string) $project['seo_description'] : (string) ($project['summary'] ?? ''), 160),
            'project' => $project, 'case' => $case, 'cover' => $cover, 'items' => portfolio_items((int) $project['id']), 'prev' => $prev, 'next' => $next,
            'is_preview' => $preview, 'noindex' => $preview || !empty($project['noindex']), 'jsonld' => $preview ? null : project_jsonld($project, media_share_url($cover)), 'canonical' => portfolio_url($project), 'og_image' => media_share_url($cover),
        ]);
    }
}
