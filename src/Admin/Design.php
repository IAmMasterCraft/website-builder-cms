<?php
declare(strict_types=1);

namespace Admin;

/**
 * Super admin Design screen (§8, E4): the theme gallery (genre filter, search,
 * suggestions, live preview on the site's own pages, one-click apply and revert),
 * then brand/accent colours, fonts, corner radius and button style on top of the
 * chosen theme, with a live preview and contrast checks. Only values that differ
 * from the theme's defaults are stored, so switching theme later starts from that
 * theme's own look.
 */
final class Design
{
    public static function edit(array $p): void
    {
        require_permission('super_admin');
        $active = active_theme();
        $try = query_param('try');
        $theme = array_key_exists($try, theme_list()) ? $try : $active;
        self::form($theme, $theme === $active ? design_effective($theme) : theme_design_defaults($theme), []);
    }

    private static function form(string $theme, array $values, array $errors, int $status = 200): void
    {
        $themes = theme_list();
        $genre = query_param('genre');
        $genre = array_key_exists($genre, theme_genres()) ? $genre : '';
        $search = mb_substr(query_param('q'), 0, 80);
        $pages = theme_preview_pages();
        $page = query_param('page', '/');
        $page = array_key_exists($page, $pages) ? $page : '/';
        $active = active_theme();
        $defaults = theme_design_defaults($theme);
        render('admin/design', [
            'title' => 'Design',
            'themes' => $themes,
            'gallery' => theme_gallery($genre, $search),
            'genres' => theme_genres(),
            'genre' => $genre,
            'search' => $search,
            'suggested' => array_column(theme_suggest(), 'key'),
            'previous' => theme_previous(),
            'active' => $active,
            'theme' => $theme,
            'pages' => $pages,
            'page' => $page,
            'values' => $values,
            'errors' => $errors,
            'fonts' => design_fonts(),
            'radii' => design_radius_scales(),
            'buttons' => design_button_styles(),
            'report' => design_contrast_report($values + ['surface' => $defaults['surface']]),
            'config' => ['defaults' => [$theme => $defaults], 'fonts' => array_map(static fn (array $f): string => $f['stack'], design_fonts()),
                'radii' => array_map(static fn (array $r): array => $r['values'], design_radius_scales()),
                'scales' => array_map('design_display_scale', array_combine(array_keys(design_fonts()), array_keys(design_fonts())))],
            'body_class' => 'design-mode',
        ], 'admin', $status);
    }

    /** Gallery "Apply": the theme with its own colours and fonts (the theme in use is kept for Revert). */
    public static function apply(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        $theme = input('theme');
        if (!array_key_exists($theme, theme_list())) {
            self::form(active_theme(), design_effective(), ['theme' => 'Choose an installed theme.'], 422);
            return;
        }
        $from = active_theme();
        $hadCustom = (array) setting('design', []) !== [];
        theme_switch($theme, []);
        audit('update', 'design', null, 'theme ' . $from . ' to ' . $theme);
        $name = theme_list()[$theme]['name'];
        flash($theme === $from
            ? 'The ' . $name . ' theme is back to its own colours, fonts and shapes.'
            : $name . ' is now the site’s theme.' . ($hadCustom ? ' Your colour and font changes were set aside with the previous theme; Revert brings them back.' : ''));
        redirect('/admin/design');
    }

    /** Back to the theme in use before the last switch, with its customisations (Revert again swaps back). */
    public static function revert(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        $previous = theme_previous();
        if ($previous === null) {
            flash('There is no previous theme to go back to.', 'error');
            redirect('/admin/design');
        }
        $from = active_theme();
        theme_switch($previous['theme'], $previous['design']);
        audit('update', 'design', null, 'revert theme ' . $from . ' to ' . $previous['theme']);
        flash('Back to the ' . theme_list()[$previous['theme']]['name'] . ' theme. Revert again to return to ' . theme_list()[$from]['name'] . '.');
        redirect('/admin/design');
    }

    public static function update(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        $theme = input('theme');
        if (!array_key_exists($theme, theme_list())) {
            self::form(active_theme(), design_effective(), ['theme' => 'Choose an installed theme.'], 422);
            return;
        }
        if (input('reset') === '1') {
            theme_switch($theme, []);
            audit('update', 'design', null, 'reset to ' . $theme . ' defaults');
            flash('Design reset to the ' . theme_list()[$theme]['name'] . ' theme’s defaults.');
            redirect('/admin/design');
        }
        [$values, $errors] = design_validate($_POST);
        if ($errors) {
            self::form($theme, $values + theme_design_defaults($theme), $errors, 422);
            return;
        }
        $defaults = theme_design_defaults($theme);
        $custom = array_filter($values, static fn (string $v, string $k): bool => ($defaults[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH);
        theme_switch($theme, $custom);
        audit('update', 'design', null, $theme . ($custom ? ' + ' . implode(', ', array_keys($custom)) : ''));
        $failing = array_filter(design_contrast_report(design_effective($theme)), static fn (array $r): bool => !$r['ok']);
        if ($failing) {
            flash('Design saved, but ' . pluralise(count($failing), 'colour pair') . ' fall below the 4.5:1 contrast needed for readable text (' . implode('; ', array_column($failing, 'label')) . '). Consider a darker colour.', 'error');
        } else {
            flash('Design saved. All checked colour pairs meet WCAG AA contrast.');
        }
        redirect('/admin/design');
    }
}
