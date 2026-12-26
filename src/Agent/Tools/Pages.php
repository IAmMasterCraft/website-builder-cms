<?php
declare(strict_types=1);

namespace Agent\Tools;

use Agent\Changes;
use Agent\Context;
use Agent\Facts;
use Agent\Result;
use Agent\Sections;
use Agent\Tool;
use Agent\ToolError;

/** Pages and their sections. */
final class Pages
{
    private const NOT_OURS = 'Somebody has unpublished changes on this page. Ask them to publish or discard those first.';
    /** @return list<Tool> */
    public static function tools(): array
    {
        $id = ['type' => 'integer', 'minimum' => 1];
        $section = ['type' => 'object', 'additionalProperties' => false, 'required' => ['type', 'settings'], 'properties' => [
            'type' => ['type' => 'string', 'maxLength' => 40], 'settings' => ['type' => 'object', 'description' => 'Settings of this section type (see section_schema). Settings left out are blank.'],
            'style' => ['type' => 'object', 'description' => 'background, spacing, width, anchor, bg_media_id'], 'hidden' => ['type' => 'boolean']]];
        $sections = ['type' => 'array', 'maxItems' => BUILDER_MAX_SECTIONS, 'items' => $section];
        $meta = [
            'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200], 'address' => ['type' => 'string', 'maxLength' => 120, 'description' => 'The page\'s address without the slash, e.g. about-us. Left out: made from the title'],
            'search_title' => ['type' => 'string', 'maxLength' => 200], 'search_description' => ['type' => 'string', 'maxLength' => 300, 'description' => 'One or two sentences for search results'],
            'status' => ['type' => 'string', 'enum' => ['published', 'draft']], 'is_home' => ['type' => 'boolean'],
        ];
        return [
            new Tool('section_types', 'List the section types a page can use, with what each is for.', [], [], 'pages_menus', false, self::sectionTypes(...)),
            new Tool('section_schema', 'The settings of one or more section types. Read it before first using a type.', ['types' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 8, 'items' => ['type' => 'string', 'maxLength' => 40]]], ['types'], 'pages_menus', false,
                static fn (array $in, Context $c): Result => new Result(['types' => array_map(Sections::describe(...), $in['types'])])),
            new Tool('page_read', 'Read a page: its details and sections with their ids.', ['page_id' => $id], ['page_id'], 'pages_menus', false, self::read(...)),
            new Tool('page_create', 'Create a page with its sections. Pages for list features (news, events, services, portfolio, FAQ, team) already exist at their built-in address: do not create those.', $meta + ['sections' => $sections], ['title', 'search_description', 'status', 'sections'], 'pages_menus', true, self::create(...)),
            new Tool('page_update', 'Change a page\'s title, address, search texts, status, or make it the home page. Only send what changes.', ['page_id' => $id] + $meta, ['page_id'], 'pages_menus', true, self::update(...)),
            new Tool('sections_replace', 'Replace all sections of a page.', ['page_id' => $id, 'sections' => $sections], ['page_id', 'sections'], 'pages_menus', true,
                static fn (array $in, Context $c): Result => self::save($c, 'sections_replace', $in['page_id'], $in['sections'], 'all sections')),
            new Tool('section_add', 'Add one section. position 0 is the top; left out: at the end.', ['page_id' => $id, 'section' => $section, 'position' => ['type' => 'integer', 'minimum' => 0]], ['page_id', 'section'], 'pages_menus', true, static function (array $in, Context $c): Result {
                $all = self::stored($in['page_id']);
                array_splice($all, min($in['position'] ?? count($all), count($all)), 0, [$in['section']]);
                return self::save($c, 'section_add', $in['page_id'], $all, 'added ' . self::called($in['section']['type']));
            }),
            new Tool('section_update', 'Change settings or style of one section. Only send the settings that change; a list setting is replaced as a whole.', ['page_id' => $id, 'section_id' => ['type' => 'string', 'maxLength' => 20], 'settings' => ['type' => 'object'], 'style' => ['type' => 'object'], 'hidden' => ['type' => 'boolean']], ['page_id', 'section_id'], 'pages_menus', true, static function (array $in, Context $c): Result {
                [$all, $n] = self::at($in);
                foreach (['settings', 'style'] as $k) {
                    $all[$n][$k] = ($in[$k] ?? []) + $all[$n][$k];
                }
                $all[$n]['hidden'] = $in['hidden'] ?? $all[$n]['hidden'] ?? false;
                return self::save($c, 'section_update', $in['page_id'], $all, 'changed ' . self::called($all[$n]['type']));
            }),
            new Tool('section_move', 'Move a section to another position (0 is the top).', ['page_id' => $id, 'section_id' => ['type' => 'string', 'maxLength' => 20], 'position' => ['type' => 'integer', 'minimum' => 0]], ['page_id', 'section_id', 'position'], 'pages_menus', true, static function (array $in, Context $c): Result {
                [$all, $n] = self::at($in);
                $s = array_splice($all, $n, 1);
                array_splice($all, $in['position'], 0, $s);
                return self::save($c, 'section_move', $in['page_id'], $all, 'moved ' . self::called($s[0]['type']));
            }),
            new Tool('page_publish', 'Make the prepared draft of a page visible to visitors. On a live site a person approves it first.', ['page_id' => $id], ['page_id'], 'pages_menus', true, self::publish(...)),
            new Tool('section_remove', 'Remove a section from a page.', ['page_id' => $id, 'section_id' => ['type' => 'string', 'maxLength' => 20]], ['page_id', 'section_id'], 'pages_menus', true, static function (array $in, Context $c): Result {
                [$all, $n] = self::at($in);
                $s = array_splice($all, $n, 1);
                return self::save($c, 'section_remove', $in['page_id'], $all, 'removed ' . self::called($s[0]['type']));
            }),
        ];
    }

    private static function sectionTypes(array $in, Context $ctx): Result
    {
        $out = [];
        foreach (builder_section_types() as $k => $c) {
            $out[] = ['type' => $k, 'label' => $c::LABEL, 'what' => $c::DESCRIPTION] + (section_available($k) ? [] : ['off' => 'needs the feature ' . feature_for_section($k)]);
        }
        return new Result(['types' => $out]);
    }

    private static function page(int $id): array
    {
        return q_one('SELECT * FROM pages WHERE id = ?', [$id]) ?? throw new ToolError("There is no page $id (see site_overview).");
    }

    /** The sections being edited. @return list<array> */
    public static function stored(int $pageId): array
    {
        return builder_draft_sections(self::page($pageId));
    }

    /** @return array{0:list<array>,1:int} */
    private static function at(array $in): array
    {
        $all = self::stored($in['page_id']);
        $n = array_search($in['section_id'], array_column($all, 'id'), true);
        return $n === false ? throw new ToolError('That section is not on this page (see page_read).') : [$all, $n];
    }

    private static function read(array $in, Context $ctx): Result
    {
        $p = self::page($in['page_id']);
        return new Result(['id' => (int) $p['id'], 'title' => $p['title'], 'address' => content_public_url('page', $p), 'status' => $p['status'], 'visibility' => $p['visibility'] ?? 'public', 'search_title' => $p['seo_title'], 'search_description' => $p['seo_description'],
            'is_home' => (int) setting('home.page_id', 0) === (int) $p['id'], 'sections' => self::stored((int) $p['id'])]);
    }

    private static function form(array $in): array
    {
        $map = ['title' => 'title', 'address' => 'slug', 'search_title' => 'seo_title', 'search_description' => 'seo_description', 'status' => 'status'];
        $form = [];
        foreach ($map as $arg => $field) {
            if (isset($in[$arg])) {
                $form[$field] = $in[$arg];
            }
        }
        if (isset($in['is_home'])) {
            $form['is_home'] = $in['is_home'] ? '1' : '';
        }
        return $form;
    }

    private static function create(array $in, Context $ctx): Result
    {
        $sections = Sections::build($in['sections']);
        $slug = slugify($in['address'] ?? $in['title']);
        if (q_val('SELECT id FROM pages WHERE slug = ?', [$slug]) !== null) {
            throw new ToolError("A page with the address /$slug exists already. Change that page instead.");
        }
        $ctx->spend('pages');
        [$id] = Content::store($ctx, 'page_create', 'pages', self::form($in), null, static function (int $id) use ($sections, $ctx): void {
            $rev = (int) q_val('SELECT revision FROM pages WHERE id = ?', [$id]);
            $status = (string) q_val('SELECT status FROM pages WHERE id = ?', [$id]);
            $rev = builder_save_draft($id, $sections, $rev, $ctx->userId);
            if ($status === 'published') {
                builder_publish($id, $rev, $ctx->userId);
            }
        });
        return self::done($id);
    }

    private static function update(array $in, Context $ctx): Result
    {
        $p = self::page($in['page_id']);
        $form = self::form($in);
        // Going live also publishes the sections prepared while it was a draft.
        $publish = ($in['status'] ?? '') === 'published' && $p['status'] !== 'published';
        if ($publish && !$ctx->approved && !self::ours((int) $p['id'])) {
            throw new ToolError(self::NOT_OURS);
        }
        Content::store($ctx, 'page_update', 'pages', $form, (int) $p['id'], $publish ? static function (int $id) use ($ctx): void {
            builder_publish($id, (int) q_val('SELECT revision FROM pages WHERE id = ?', [$id]), $ctx->userId);
        } : null);
        return self::done((int) $p['id']);
    }

    /** The sections now on a page are ones the agent wrote or put back, not a person's unpublished work. */
    private static function ours(int $id): bool
    {
        $now = json_encode(self::stored($id));
        foreach (q_all("SELECT kind, before_json, after_json FROM agent_changes WHERE item_type = 'page' AND item_id = ? ORDER BY id DESC", [$id]) as $c) {
            foreach ([$c['after_json'], $c['before_json']] as $json) {
                $v = json_decode((string) $json, true);
                if ($now === json_encode($c['kind'] === 'sections' ? $v : ($v['_sections'] ?? null))) {
                    return true;
                }
            }
        }
        return $now === '[]';
    }

    /** A section type by the name people see. */
    private static function called(string $type): string
    {
        $class = builder_section_class($type);
        return '“' . ($class !== null ? $class::LABEL : $type) . '”';
    }

    private static function save(Context $ctx, string $tool, int $pageId, array $sections, string $what): Result
    {
        $page = self::page($pageId);
        $before = self::stored($pageId);
        self::put($page, Sections::build($sections), $ctx);
        Changes::record($ctx, $tool, 'sections', 'page', $pageId, $page['title'] . ': ' . $what, $before, self::stored($pageId));
        return self::done($pageId);
    }

    private static function put(array $page, array $sections, Context $ctx): void
    {
        // On a draft site the agent publishes its own edits at once, so a waiting draft is a person's.
        if (builder_has_unpublished($page) && ($ctx->live ? !self::ours((int) $page['id']) : $page['status'] === 'published')) {
            throw new ToolError(self::NOT_OURS);
        }
        $rev = builder_save_draft((int) $page['id'], $sections, (int) $page['revision'], $ctx->userId);
        if ($page['status'] === 'published' && !$ctx->live) {
            builder_publish((int) $page['id'], $rev, $ctx->userId);
        }
    }

    private static function publish(array $in, Context $ctx): Result
    {
        $p = self::page($in['page_id']);
        if (!builder_has_unpublished($p)) {
            throw new ToolError('This page has no unpublished draft.' . ($p['status'] === 'draft' ? ' Make the page visible with page_update, status published.' : ''));
        }
        // Once approved, what the person was shown is compared instead (Proposals::approve).
        if (!$ctx->approved && !self::ours((int) $p['id'])) {
            throw new ToolError(self::NOT_OURS);
        }
        $before = self::published((int) $p['id']);
        builder_publish((int) $p['id'], (int) $p['revision'], $ctx->userId);
        Changes::record($ctx, 'page_publish', 'publish', 'page', (int) $p['id'], 'publish ' . $p['title'], $before, self::published((int) $p['id']));
        return self::done((int) $p['id']);
    }

    /** What visitors see of a page. @return array{status:string, sections:list<array>} */
    public static function published(int $id): array
    {
        $p = self::page($id);
        $sections = builder_draft_sections(['draft_revision_id' => null] + $p);
        if ($p['sections'] === null && $sections) {
            $sections[0]['id'] = 'body'; // an old page without sections: always the same id
        }
        return ['status' => $p['status'], 'sections' => $sections];
    }

    public static function restorePublished(int $id, array $before, Context $ctx): void
    {
        $p = self::page($id);
        if (builder_has_unpublished($p)) {
            throw new ToolError('This page has unpublished changes. Publish or discard those first.');
        }
        $rev = builder_save_draft($id, $before['sections'], (int) $p['revision'], $ctx->userId);
        builder_publish($id, $rev, $ctx->userId);
        if ($before['status'] === 'draft') {
            q("UPDATE pages SET status = 'draft' WHERE id = ?", [$id]);
        }
    }

    public static function restore(int $pageId, array $sections, Context $ctx): void
    {
        self::put(self::page($pageId), $sections, $ctx);
    }

    private static function done(int $id): Result
    {
        $p = self::page($id);
        $sections = self::stored($id);
        $out = ['page_id' => $id, 'address' => content_public_url('page', $p), 'status' => $p['status'], 'sections' => array_map(static fn (array $s): array => ['id' => $s['id'], 'type' => $s['type']], $sections)];
        if ($w = array_column(layout_warnings($sections), 'message')) {
            $out['design_warnings'] = $w;
        }
        $missing = Facts::placeholders(implode("\n", array_map(Sections::text(...), $sections)));
        return new Result($out + ($missing ? ['to_confirm' => $missing] : []));
    }
}
