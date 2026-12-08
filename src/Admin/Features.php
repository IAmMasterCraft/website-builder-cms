<?php
declare(strict_types=1);

namespace Admin;

/**
 * Addendum E1: Super admin → Site kind and features. The kind sets defaults;
 * each feature can be switched on or off. Switching off hides a feature and
 * never deletes its content.
 */
final class Features
{
    public static function edit(array $p): void
    {
        require_permission('super_admin');
        render('admin/features', [
            'title' => 'Site kind and features',
            'kinds' => site_kinds(),
            'kind' => site_kind(),
            'features' => array_filter(feature_registry(), static fn (array $f): bool => $f['built']),
            'switches' => feature_switches(),
            'defaults' => kind_default_features(site_kind()),
        ], 'admin');
    }

    public static function kind(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        $kind = input('kind');
        if (!array_key_exists($kind, site_kinds())) {
            flash('Choose one of the three site kinds.', 'error');
            redirect('/admin/settings/features');
        }
        $withDefaults = input('apply_defaults') === '1';
        $before = site_kind();
        site_kind_apply($kind, $withDefaults);
        audit('update', 'settings', null, 'site kind ' . $before . ' to ' . $kind . ($withDefaults ? ' with its default features' : ''));
        flash('Site kind saved: ' . site_kinds()[$kind]['label'] . '.' . ($withDefaults ? ' Features were set to its defaults; no content was deleted.' : ' Your feature switches were kept.'));
        redirect('/admin/settings/features');
    }

    public static function update(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        $built = array_keys(array_filter(feature_registry(), static fn (array $f): bool => $f['built']));
        if (input('reset') === '1') {
            setting_set('features', kind_default_features(site_kind()));
            audit('update', 'settings', null, 'features reset to the ' . site_kind() . ' defaults');
            flash('Features reset to the defaults for this kind of site.');
            redirect('/admin/settings/features');
        }
        $chosen = array_intersect(input_list('features'), $built);
        $next = feature_switches();
        foreach ($built as $k) {
            $next[$k] = in_array($k, $chosen, true);
        }
        $before = feature_switches();
        setting_set('features', $next);
        $on = array_keys(array_filter($next, static fn (bool $v, string $k): bool => $v && !$before[$k], ARRAY_FILTER_USE_BOTH));
        $off = array_keys(array_filter($next, static fn (bool $v, string $k): bool => !$v && $before[$k], ARRAY_FILTER_USE_BOTH));
        audit('update', 'settings', null, 'features' . ($on ? ' on: ' . implode(', ', $on) : '') . ($off ? ' off: ' . implode(', ', $off) : '') . (!$on && !$off ? ' unchanged' : ''));
        $blocked = array_filter($built, static fn (string $k): bool => $next[$k] && !feature_on($k));
        flash('Features saved.' . ($blocked ? ' Some stay hidden until the feature they need is on: ' . implode(', ', array_map(static fn (string $k): string => feature_registry()[$k]['label'], $blocked)) . '.' : ''));
        redirect('/admin/settings/features');
    }
}
