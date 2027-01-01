<?php
declare(strict_types=1);

namespace Agent\Tools;

use Agent\Changes;
use Agent\Context;
use Agent\Facts;
use Agent\Result;
use Agent\Tool;
use Agent\ToolError;

/** Posts, events, services, team, FAQs and the other public content. People's records have no tool (rule T3). */
final class Content
{
    public const TYPES = ['posts', 'categories', 'events', 'albums', 'downloads', 'leader-groups', 'leaders', 'services', 'testimonials', 'disciplines', 'portfolio', 'authors', 'series', 'issues', 'podcast-shows', 'episodes', 'awards', 'faqs'];
    /** Fields that name a person, client or award: their value must be in the facts. */
    private const NAMES = ['leaders' => ['name', 'role_title'], 'testimonials' => ['quote', 'name', 'role', 'company'], 'authors' => ['name'], 'awards' => ['recipient', 'title'], 'portfolio' => ['client', 'author_name']];
    /** Internal or person-linked fields the agent never sees. */
    private const HIDDEN = ['user_id', 'chapter_id', 'publish_at_utc'];
    /** Fields the agent may fill from the brief but is never shown: people's details and members-only links. */
    private const PRIVATE = ['leaders' => ['email', 'phone'], 'testimonials' => ['source'], 'events' => ['online_url'], 'portfolio' => CASE_PRIVATE];
    /** Undoing "create" would also delete these records, which people added. */
    private const ATTACHED = ['event' => ['event_registrations', 'event_id', 'People have registered for this event.'], 'album' => ['album_photos', 'album_id', 'This album has photos.']];

    /** @return list<Tool> */
    public static function tools(): array
    {
        $type = ['type' => 'string', 'enum' => self::TYPES];
        $fields = ['type' => 'object', 'description' => 'Field names and values (see content_schema). Dates: YYYY-MM-DD. Date and time: YYYY-MM-DDTHH:MM local time. Ticks: true or false. Prices: "45" or "45.00".'];
        $id = ['type' => 'integer', 'minimum' => 1];
        return [
            new Tool('content_schema', 'The fields of one content type.', ['type' => $type], ['type'], '', false, self::schema(...)),
            new Tool('content_list', 'List the items of one type.', ['type' => $type], ['type'], '', false, self::list(...)),
            new Tool('content_read', 'Read the fields of one item.', ['type' => $type, 'id' => $id], ['type', 'id'], '', false, self::read(...)),
            new Tool('content_create', 'Create an item. Always send status where the type has one.', ['type' => $type, 'fields' => $fields], ['type', 'fields'], '', true, static fn (array $in, Context $c): Result => self::write($c, 'content_create', $in, null)),
            new Tool('content_update', 'Change an item. Only send the fields that change.', ['type' => $type, 'id' => $id, 'fields' => $fields], ['type', 'id', 'fields'], '', true, static fn (array $in, Context $c): Result => self::write($c, 'content_update', $in, $in['id'])),
        ];
    }

    /** @return array<string,array> the fields the agent may use, by name */
    private static function fields(array $type): array
    {
        $out = [];
        foreach ($type['fields'] as $f) {
            if (!empty($f['private']) || in_array($f['name'], self::HIDDEN, true) || in_array($f['type'], ['place', 'social', 'tickets'], true) || (isset($f['feature']) && !feature_on((string) $f['feature']))) {
                continue;
            }
            $out[$f['name']] = $f;
        }
        return $out;
    }

    private static function schema(array $in, Context $ctx): Result
    {
        $type = self::allowed($in['type']);
        $out = [];
        foreach (self::fields($type) as $name => $f) {
            $row = ['name' => $name, 'type' => $f['type'], 'label' => $f['label']] + array_intersect_key($f, array_flip(['max', 'min', 'help', 'required', 'kinds']));
            if (in_array($f['type'], ['select', 'checklist'], true)) {
                $o = field_options($f);
                $row['options'] = count($o) <= 40 ? $o : 'a valid ' . $f['label'];
            }
            $out[] = $row;
        }
        return new Result(['type' => $in['type'], 'fields' => $out] + (self::available($in['type']) ? [] : ['note' => 'The feature for this type is switched off.']));
    }

    private static function available(string $key): bool
    {
        return feature_path_on('/admin/' . $key);
    }

    /** Whether the person works with this type, for lists that leave the rest out. */
    public static function mine(string $key): bool
    {
        return user_can(current_user(), content_types()[$key]['permission']);
    }

    /** The words of an item that a search may show: no private fields. @return array<string,string> */
    public static function words(string $key, array $row): array
    {
        $out = [];
        foreach (self::fields(content_types()[$key]) as $name => $f) {
            if (in_array($f['type'], ['text', 'textarea', 'richtext', 'email', 'url'], true) && empty($f['virtual']) && !in_array($name, self::PRIVATE[$key] ?? [], true)) {
                $out[$name] = (string) ($row[$name] ?? '') . ($f['type'] === 'richtext' ? "\n" . Site::links((string) ($row[$name] ?? '')) : '');
            }
        }
        return array_filter($out, static fn (string $v): bool => trim($v) !== '');
    }

    /** The type, if the person may work with it. */
    private static function allowed(string $key): array
    {
        $type = content_types()[$key];
        return user_can(current_user(), $type['permission']) ? $type : throw new ToolError('The person you work for does not have permission for this.');
    }

    private static function read(array $in, Context $ctx): Result
    {
        $fields = self::snapshot(self::allowed($in['type'])['item'], $in['id']) ?? throw new ToolError('There is no such item.');
        return new Result(['id' => $in['id'], 'fields' => array_diff_key($fields, array_flip([...self::HIDDEN, ...self::PRIVATE[$in['type']] ?? []]))]);
    }

    private static function list(array $in, Context $ctx): Result
    {
        $type = self::allowed($in['type']);
        $title = $type['title'];
        $has = content_field($type, 'status') !== null;
        $rows = q_all('SELECT * FROM ' . db_ident($type['table']) . ' ORDER BY ' . $type['order'] . ' LIMIT 200');
        return new Result(['items' => array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'title' => $r[$title]] + ($has ? ['status' => $r['status']] : []) + ['address' => content_public_url($type['item'], $r)], $rows)]);
    }

    /** Form values of an item: what content_validate() reads, so the item can be put back exactly. */
    public static function snapshot(string $item, int $id): ?array
    {
        $type = content_type_by_item($item) ?? throw new \LogicException($item);
        $row = content_find($type, $id);
        if ($row === null) {
            return null;
        }
        $v = content_row_values($type, $row);
        $out = [];
        foreach ($type['fields'] as $f) {
            $n = $f['name'];
            if ($f['type'] === 'social') {
                $out += array_filter($v, static fn (string $k): bool => str_starts_with($k, 'social_'), ARRAY_FILTER_USE_KEY);
            } elseif ($f['type'] === 'tickets') {
                foreach ($row['ticket_rows'] ?? [] as $t) {
                    $out['ticket_id'][] = (string) $t['id'];
                    $out['ticket_name'][] = (string) $t['name'];
                    $out['ticket_price'][] = (string) $t['price_label'];
                }
            } elseif ($f['type'] === 'checklist') {
                $out[$n] = array_map('strval', (array) ($v[$n] ?? []));
                $out[$n . '_present'] = '1';
            } elseif ($n === 'is_home') {
                $out[$n] = (int) setting('home.page_id', 0) === $id ? '1' : '';
            } elseif ($type['table'] === 'pages' && $n === 'body') {
                continue; // search text, made from the sections
            } else {
                $out[$n] = is_array($v[$n] ?? null) ? $v[$n] : (string) ($v[$n] ?? '');
            }
        }
        return $out;
    }

    private static function write(Context $ctx, string $tool, array $in, ?int $id): Result
    {
        $type = self::allowed($in['type']);
        if (!self::available($in['type'])) {
            throw new ToolError('This type belongs to a feature that is switched off (' . feature_for_path('/admin/' . $in['type']) . ').');
        }
        $known = self::fields($type);
        $errors = [];
        $form = [];
        foreach ($in['fields'] as $k => $v) {
            $f = $known[$k] ?? null;
            if ($f === null) {
                $errors[$k] = 'is not a field of this type (use: ' . implode(', ', array_keys($known)) . ')';
            } elseif ($f['type'] === 'checklist') {
                $form[$k] = array_map('strval', array_filter((array) $v, 'is_scalar'));
                $form[$k . '_present'] = '1';
                if (array_diff($form[$k], array_map('strval', array_keys(field_options($f))))) {
                    $errors[$k] = 'has a choice that does not exist';
                }
            } elseif ($k === 'tags' && is_array($v)) {
                $form[$k] = implode(', ', array_filter($v, 'is_string'));
            } elseif (is_array($v)) {
                $errors[$k] = 'must be a single value';
            } else {
                $form[$k] = is_bool($v) ? ($v ? '1' : '') : (string) $v;
            }
        }
        if ($id === null && isset($known['status']) && !isset($form['status'])) {
            $errors['status'] = 'is required';
        }
        if ($errors) {
            throw ToolError::fields($errors);
        }
        foreach (array_intersect(self::NAMES[$in['type']] ?? [], array_keys($form)) as $k) {
            Facts::requireName($k, $form[$k]);
        }
        if (($form['permission'] ?? '') === '1' && !Facts::settled() && !preg_match('/\b(permission|permitted|consent|agreed|happy (for|to)|allowed)\b/i', Facts::consent())) {
            throw ToolError::fields(['permission' => 'the recorded facts do not say this person agreed to be quoted. Leave the testimonial as a draft and use missing_add']);
        }
        [$id, $url] = self::store($ctx, $tool, $in['type'], $form, $id);
        return new Result(['id' => $id, 'address' => $url]);
    }

    /**
     * Validate, check the facts, save and log. $form holds only what changes.
     * @return array{0:int,1:string} id and address
     */
    public static function store(Context $ctx, string $tool, string $key, array $form, ?int $id, ?callable $then = null): array
    {
        $type = content_types()[$key];
        $row = $id !== null ? (content_find($type, $id) ?? throw new ToolError('There is no such item.')) : null;
        $before = $id !== null ? self::snapshot($type['item'], $id) : null;
        $defaults = [];
        foreach ($type['fields'] as $f) {
            $defaults[$f['name']] = in_array($f['type'], ['checklist', 'tickets', 'place', 'social'], true) ? null : (string) field_default($f);
        }
        $input = $form + ($before ?? array_filter($defaults, static fn (?string $v): bool => $v !== null));
        $texts = [];
        foreach ($type['fields'] as $f) {
            $v = $form[$f['name']] ?? null;
            if (is_string($v) && $v !== '' && in_array($f['type'], ['text', 'textarea', 'richtext', 'email', 'url', 'tags'], true)) {
                $texts[$f['name']] = $v . ($f['type'] === 'richtext' ? "\n" . Site::links($v) : '');
            } elseif (is_string($v) && $v !== '' && $f['type'] === 'money') {
                $texts[$f['name']] = currency_info()[1] . $v;
            } elseif (is_string($v) && $v !== '' && ($f['type'] === 'date' || ($f['type'] === 'datetime' && $f['name'] !== 'publish_at'))) {
                self::dateKnown($f['name'], $v);
            } elseif (is_string($v) && $v !== '' && in_array($f['name'], ['year', 'capacity', 'duration_minutes'], true)) {
                $texts[$f['name']] = self::numberText($f['name'], $v);
            }
        }
        Facts::require(array_filter($texts, static fn (string $t): bool => $t !== ''));
        [$data, $errors] = content_validate($type, $input, $row);
        $errors += scope_content_errors($type, $data, $row, current_user());
        if ($errors) {
            throw self::invalid($type, $errors);
        }
        $id = content_save($type, $data, $input, $id, $ctx->userId);
        if ($then !== null) {
            $then($id);
        }
        $after = self::snapshot($type['item'], $id);
        if (($before === null || $then !== null) && $type['item'] === 'page') {
            $after['_sections'] = Pages::stored($id); // undoing must not lose later work on them; and what goes live is shown
        }
        Changes::record($ctx, $tool, 'content', $type['item'], $id, content_label_lower($type) . ': ' . (string) ($data[$type['title']] ?? ''), $before, $after);
        return [$id, content_public_url($type['item'], content_find($type, $id) ?? [])];
    }

    /** What is wrong, without saying what the private fields of an item hold or lack. */
    private static function invalid(array $type, array $errors): ToolError
    {
        $private = array_column(array_filter($type['fields'], static fn (array $f): bool => !empty($f['private'])), 'name');
        $open = array_diff_key($errors, array_flip($private));
        if (count($open) < count($errors)) {
            $open['status'] = 'cannot be published from here; a person has to check it on its own screen first. Leave it as a draft';
        }
        return ToolError::fields($open);
    }

    /** A duration is often written in hours in the brief; then it needs no minutes there. */
    private static function numberText(string $name, string $v): string
    {
        if ($name === 'duration_minutes' && (int) $v % 30 === 0 && isset(Facts::tokens(Facts::text())['number:' . rtrim(rtrim(number_format((int) $v / 60, 1, '.', ''), '0'), '.')])) {
            return '';
        }
        return $v;
    }

    /** The day and month of a date must be in the facts (written any way), and a time too. */
    private static function dateKnown(string $field, string $value): void
    {
        if (Facts::settled()) {
            return;
        }
        $known = Facts::text();
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10));
        if ($d === false) {
            return; // content_validate() explains the format
        }
        $forms = [$d->format('Y-m-d'), $d->format('j F'), $d->format('jS F'), $d->format('F j'), $d->format('F jS'), $d->format('j M'), $d->format('jS M'), $d->format('M j'), $d->format('d/m/Y'), $d->format('j/n/Y'), $d->format('jS \o\f F')];
        $found = array_filter($forms, static fn (string $f): bool => (bool) preg_match('/(?<!\d)' . preg_quote(Facts::squash($f), '/') . '(?!\d)/u', Facts::squash($known)));
        if (!$found) {
            throw ToolError::fields([$field => 'the date ' . $d->format('j F Y') . ' is not in the recorded facts']);
        }
        if (preg_match('/T(\d\d:\d\d)/', $value, $m) && $m[1] !== '00:00') {
            Facts::require([$field => $m[1]]);
        }
    }

    public static function restore(string $item, int $id, ?array $before, Context $ctx): void
    {
        $type = content_type_by_item($item) ?? throw new \LogicException($item);
        if ($before === null) {
            $used = $item === 'category' ? (int) q_val('SELECT COUNT(*) FROM posts WHERE category_id = ?', [$id]) : 0;
            if ($used > 0) {
                throw new ToolError('Posts use this category.');
            }
            [$table, $column, $why] = self::ATTACHED[$item] ?? [null, null, ''];
            if ($table !== null && (int) q_val('SELECT COUNT(*) FROM ' . db_ident($table) . ' WHERE ' . db_ident($column) . ' = ?', [$id]) > 0) {
                throw new ToolError($why . ' Delete it by hand if you are sure.');
            }
            content_delete($type, $id);
            return;
        }
        [$data, $errors] = content_validate($type, $before, content_find($type, $id));
        if ($errors) {
            throw self::invalid($type, $errors);
        }
        content_save($type, $data, $before, $id, $ctx->userId);
    }
}
