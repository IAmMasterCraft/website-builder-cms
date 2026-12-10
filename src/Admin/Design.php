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

    private static function form(string $theme, array $values, array $errors, int $status = 200, array $layoutErrors = []): void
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
        // F5: preview a tried theme with its own layout (header, footer, hero, sections, motion).
        $withLayout = query_param('layout') === '1';
        render('admin/design', [
            'with_layout' => $withLayout,
            'layout' => layout_saved(),
            'layout_errors' => $layoutErrors,
            'theme_layout' => layout_theme_defaults($theme),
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
            'logos' => design_logo_sizes(),
            'photo_styles' => design_photo_styles(),
            'report' => design_contrast_report($values + ['surface' => $defaults['surface']]),
            'config' => ['defaults' => [$theme => $defaults], 'fonts' => array_map(static fn (array $f): string => $f['stack'], design_fonts()),
                'radii' => array_map(static fn (array $r): array => $r['values'], design_radius_scales()),
                'scales' => array_map('design_display_scale', array_combine(array_keys(design_fonts()), array_keys(design_fonts())))],
            'body_class' => 'design-mode',
            // G6
            'country_chooser' => setting('header.country_chooser', false) === true,
            'country_count' => feature_on('branches') ? count(chapter_countries()) : 0,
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
        // F5: "Look only" keeps the layout; "Look and layout" also takes the theme's header, footer, hero, sections and motion.
        $withLayout = input('with') === 'layout';
        // Taking the current theme's layout keeps the owner's colour and font changes.
        theme_switch($theme, $withLayout && $theme === $from ? (array) setting('design', []) : [], $withLayout ? layout_theme_defaults($theme) : null);
        audit('update', 'design', null, 'theme ' . $from . ' to ' . $theme . ($withLayout ? ' (look and layout)' : ' (look only)'));
        $name = theme_list()[$theme]['name'];
        if ($withLayout) {
            flash(($theme === $from ? 'The site now uses ' . $name . '’s own layout:' : $name . ' is now the site’s theme, with its own') . ' header, footer, hero posture, section compositions and motion. Revert brings back the previous look and layout.');
            redirect('/admin/design');
        }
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
        theme_switch($previous['theme'], $previous['design'], $previous['layout']);
        audit('update', 'design', null, 'revert theme ' . $from . ' to ' . $previous['theme'] . ($previous['layout'] !== null ? ' with its layout' : ''));
        flash('Back to the ' . theme_list()[$previous['theme']]['name'] . ' theme. Revert again to return to ' . theme_list()[$from]['name'] . '.');
        redirect('/admin/design');
    }

    /** F1/F4: the site's header, footer, hero posture, section compositions and motion (the owner can change each). */
    public static function layout(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        if (input('reset') === 'classic') {
            $values = LAYOUT_CLASSIC;
        } elseif (input('reset') === 'theme') {
            $values = layout_theme_defaults(active_theme());
        } else {
            [$values, $errors] = layout_validate($_POST);
            if ($errors) {
                self::form(active_theme(), design_effective(), [], 422, $errors);
                return;
            }
        }
        $before = layout_saved();
        if ($values !== $before) {
            setting_set('site.theme_previous', ['theme' => active_theme(), 'design' => (array) setting('design', []), 'layout' => $before]);
        }
        setting_set('layout', $values);
        $changed = array_keys(array_diff_assoc($values, $before));
        audit('update', 'design', null, 'layout' . ($changed ? ': ' . implode(', ', array_map(static fn (string $k): string => $k . ' ' . $values[$k], $changed)) : ' unchanged'));
        flash($changed ? 'Layout saved. Revert brings back the previous one.' : 'Nothing changed in the layout.');
        redirect('/admin/design#layout');
    }

    /** G6: the "Choose your country" header switch (off by default). */
    public static function country(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        $on = input('country_chooser') === '1';
        $was = setting('header.country_chooser', false) === true;
        setting_set('header.country_chooser', $on);
        if ($on !== $was) {
            audit('update', 'design', null, 'country chooser ' . ($on ? 'on' : 'off'));
        }
        flash($on ? '“Choose your country” is now in the header.' : '“Choose your country” is off.');
        redirect('/admin/design#country');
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
