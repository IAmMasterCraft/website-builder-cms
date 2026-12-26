<?php
declare(strict_types=1);

namespace Agent;

/**
 * What the agent may do alone on a live site (section 6 of the spec): prepare
 * hidden drafts. Everything visitors would see becomes a proposal. The rule is
 * a list of what is allowed, so a new tool that writes is proposed by default.
 */
final class Live
{
    /** Tools of the draft-site workflow: the brief, the plan, and checks that open the local site. */
    public const NOT_HERE = ['brief_read', 'picture_view', 'media_add', 'facts_record', 'facts_list', 'missing_add', 'missing_list', 'plan_submit', 'plan_read', 'site_check', 'page_preview'];
    private const SECTIONS = ['sections_replace', 'section_add', 'section_update', 'section_move', 'section_remove'];
    private const DRAFTED = 'Saved as a hidden draft: nothing on a live site is published without a person. ';

    /** @return array{0:bool, 1:array, 2:string} propose it?, the input to use, a note for the model */
    public static function decide(Tool $tool, array $in): array
    {
        if (in_array($tool->name, self::SECTIONS, true)) {
            $live = q_val('SELECT status FROM pages WHERE id = ?', [$in['page_id']]) !== 'draft';
            return [false, $in, $live ? 'Saved in the page\'s draft. Visitors still see the old version. When all edits of this page are done, ask for them to go live with page_publish.' : ''];
        }
        if ($tool->name === 'page_create') {
            if (!empty($in['is_home'])) {
                throw new ToolError('Create the page first; then ask for it to become the home page with page_update.');
            }
            return [false, ['status' => 'draft'] + $in, $in['status'] === 'draft' ? '' : self::DRAFTED . 'Ask for it to go live with page_update, status published.'];
        }
        if ($tool->name === 'page_update') {
            $alone = empty($in['is_home']) && ($in['status'] ?? 'draft') === 'draft' && self::ownDraft('page', 'pages', $in['page_id']);
            return [!$alone, $in, ''];
        }
        if ($tool->name === 'content_create' || $tool->name === 'content_update') {
            $type = content_types()[$in['type']];
            $wanted = $in['fields']['status'] ?? null;
            if (content_field($type, 'status') === null) {
                return [true, $in, '']; // categories and the like show at once
            }
            if ($tool->name === 'content_update') {
                return [!(($wanted ?? 'draft') === 'draft' && self::ownDraft($type['item'], $type['table'], $in['id'])), $in, ''];
            }
            $in['fields']['status'] = 'draft';
            return [false, $in, $wanted === 'draft' ? '' : self::DRAFTED . 'Ask for it to go live with content_update, status published.'];
        }
        if (in_array($tool->name, ['newsletter_save', 'notice_save'], true)) {
            return [false, $in, '']; // drafts that nobody receives; no tool sends them
        }
        if ($tool->name === 'change_undo') {
            $c = Changes::find($in['id']);
            $alone = $c['kind'] === 'sections' || ($c['kind'] === 'letter' && (int) $c['user_id'] === (int) (current_user()['id'] ?? 0));
            return [!$alone, $in, ''];
        }
        return [true, $in, ''];
    }

    /** A hidden item the agent made itself and nobody has published since. */
    private static function ownDraft(string $item, string $table, int $id): bool
    {
        return q_val('SELECT status FROM ' . db_ident($table) . ' WHERE id = ?', [$id]) === 'draft'
            && q_val("SELECT id FROM agent_changes WHERE kind = 'content' AND item_type = ? AND item_id = ? AND before_json IS NULL AND undone_at IS NULL", [$item, $id]) !== null;
    }
}
