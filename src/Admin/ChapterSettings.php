<?php
declare(strict_types=1);

namespace Admin;

/**
 * Addendum G: Super admin → Chapter settings. The public word (Branches,
 * Chapters or Groups), member counts on chapter pages, global content on
 * chapter pages, and the background recalculation of members' chapters.
 */
final class ChapterSettings
{
    public static function edit(array $p): void
    {
        require_permission('super_admin');
        $state = chapters_recalc_state();
        render('admin/chapter_settings', [
            'title' => chapter_word() . ' settings',
            'settings' => chapter_settings(),
            'state' => $state,
            'pending' => $state['gen'] > $state['done'],
            'members_total' => (int) q_val('SELECT COUNT(*) FROM members'),
            'members_with' => (int) q_val('SELECT COUNT(*) FROM members WHERE chapter_id IS NOT NULL'),
            'members_override' => (int) q_val('SELECT COUNT(*) FROM members WHERE chapter_override = 1 AND chapter_id IS NOT NULL'),
        ], 'admin');
    }

    public static function update(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        $word = input('word');
        if (!isset(CHAPTER_WORDS[$word])) {
            flash('Choose what the website calls them.', 'error');
            redirect('/admin/settings/chapters');
        }
        $next = ['word' => $word, 'member_count' => input('member_count') === '1', 'global_content' => input('global_content') === '1'];
        $before = chapter_settings();
        setting_set('chapters', $next);
        $changes = [];
        foreach ($next as $k => $v) {
            if ($before[$k] !== $v) {
                $changes[] = $k . ' ' . (is_bool($v) ? ($v ? 'on' : 'off') : $v);
            }
        }
        audit('update', 'settings', null, 'chapters: ' . ($changes ? implode(', ', $changes) : 'no change'));
        flash('Settings saved.');
        redirect('/admin/settings/chapters');
    }

    /** Recalculate every member's chapter now (in the background, a batch each minute). */
    public static function recalculate(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        chapters_reset();
        chapters_recalc_request();
        audit('update', 'settings', null, 'chapters: members’ ' . chapter_word(true, true) . ' recalculation requested');
        flash('Recalculation started. It runs in the background in batches of ' . CHAPTER_RECALC_BATCH . ' members; reload this page to follow it.');
        redirect('/admin/settings/chapters');
    }
}
