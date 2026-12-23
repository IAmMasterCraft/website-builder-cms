<?php
declare(strict_types=1);

namespace Agent;

/**
 * Page sections as the agent writes them. Built on the page builder's own
 * schema and validation, but strict: unknown settings and any error refuse the
 * whole call, and settings that were left out are blank. They never fall back
 * to the builder's sample wording ("1,200 members and friends"), rule T4.
 */
final class Sections
{
    /** Plain labels and messages of a working form: safe to keep when left out. */
    private const KEEP_DEFAULT = [
        'contact' => ['name_label', 'email_label', 'phone_label', 'organisation_label', 'role_label', 'message_label', 'submit_label', 'success_message'],
        'certificate_check' => ['heading', 'intro', 'fallback', 'field_label', 'button_label', 'submit_label'],
        'embed' => ['title'],
    ];
    /** What a form promises about people's details is the client's to say, not the builder's sample. */
    private const PRIVACY_GAP = '[To confirm: what happens to the details people send]';
    /** Sections that name people, clients or partners: [repeater, name key]. */
    private const NAMES = ['logos' => ['items', 'name'], 'testimonials' => ['items', 'name']];

    /** The schema of one section type, as the model reads it. */
    public static function describe(string $type): array
    {
        $class = builder_section_class($type);
        if ($class === null) {
            throw new ToolError("“{$type}” is not a section type (see section_types).");
        }
        $style = $class::defaultStyle();
        return ['type' => $type, 'label' => $class::LABEL, 'what' => $class::DESCRIPTION, 'settings' => array_map(self::field(...), $class::fields()),
            'style' => ['background' => array_keys(BUILDER_BACKGROUNDS), 'spacing' => array_keys(BUILDER_SPACING), 'width' => array_keys(BUILDER_WIDTHS), 'anchor' => 'lower-case letters, for links such as /page#prices', 'bg_media_id' => 'needed with background "image"', 'default' => array_filter($style, static fn (mixed $v): bool => $v !== null && $v !== '')]];
    }

    private static function field(array $f): array
    {
        $out = ['key' => $f['key'], 'type' => $f['type'], 'label' => $f['label']];
        foreach (['max', 'min', 'help', 'show_if', 'kind'] as $k) {
            if (isset($f[$k])) {
                $out[$k] = $f[$k];
            }
        }
        if (!empty($f['required'])) {
            $out['required'] = true;
        }
        if (in_array($f['type'], ['select', 'variant'], true)) {
            $o = ($f['options'] ?? []) === 'icon_options' || ($f['options'] ?? []) === 'icon_options_none' ? implode(' ', array_keys(icon_options())) : builder_options($f);
            $out['options'] = $o;
            $out['default'] = $f['default'] ?? '';
        }
        if (in_array($f['type'], ['checkbox', 'number'], true) && isset($f['default'])) {
            $out['default'] = $f['default'];
        }
        if ($f['type'] === 'repeater') {
            $out['items'] = array_map(self::field(...), $f['fields']);
        }
        if ($f['type'] === 'media') {
            $out['value'] = 'a media id from media_list or media_add';
        }
        return $out;
    }

    /** Blank for words, links and lists; the builder's default for choices, ticks and numbers. */
    private static function blank(string $type, array $f): mixed
    {
        if (in_array($f['key'], self::KEEP_DEFAULT[$type] ?? [], true)) {
            return $f['default'] ?? '';
        }
        if ($type === 'contact' && $f['key'] === 'privacy_note') {
            return self::PRIVACY_GAP;
        }
        return match ($f['type']) {
            'text', 'textarea', 'richtext', 'url' => '',
            'repeater' => [],
            'media' => null,
            default => $f['default'] ?? null,
        };
    }

    /**
     * Check and complete a list of sections.
     * @param list<array{type:string, settings?:array, style?:array, id?:string, hidden?:bool}> $sections
     * @return list<array> ready to save
     */
    public static function build(array $sections): array
    {
        $errors = [];
        $raw = [];
        $texts = [];
        foreach ($sections as $n => $s) {
            $type = (string) $s['type'];
            $at = "sections.$n ($type)";
            $class = builder_section_class($type);
            if ($class === null) {
                $errors[$at] = 'is not a section type (see section_types)';
                continue;
            }
            if (!section_available($type)) {
                $errors[$at] = 'belongs to a feature that is switched off (' . feature_for_section($type) . ')';
                continue;
            }
            $settings = $s['settings'] ?? [];
            self::unknownKeys($class::fields(), $settings, $at, $errors);
            foreach ($class::fields() as $f) {
                $settings += [$f['key'] => self::blank($type, $f)];
                if ($f['type'] === 'repeater' && is_array($settings[$f['key']])) {
                    foreach ($settings[$f['key']] as $i => $item) {
                        foreach (is_array($item) ? $f['fields'] : [] as $sub) {
                            $settings[$f['key']][$i] += [$sub['key'] => self::blank($type, $sub)];
                        }
                    }
                }
            }
            $style = $s['style'] ?? [];
            foreach (array_diff(array_keys($style), ['background', 'bg_media_id', 'spacing', 'width', 'anchor']) as $k) {
                $errors["$at.style.$k"] = 'is not a style';
            }
            $raw[] = ['id' => $s['id'] ?? builder_new_id(), 'type' => $type, 'hidden' => $s['hidden'] ?? false, 'settings' => $settings, 'style' => $style, '_at' => $at];
        }
        if ($errors) {
            throw ToolError::fields($errors);
        }
        [$clean, $found] = builder_validate_sections($raw);
        foreach ($clean as $n => $s) {
            foreach ($found[$s['id']] ?? [] as $k => $m) {
                $errors[$raw[$n]['_at'] . '.' . $k] = $m;
            }
            if ($sample = self::sample($s)) {
                $errors[$raw[$n]['_at']] = 'still has Gather\'s sample wording: “' . $sample . '”. Write the client\'s own';
            }
            $texts[$raw[$n]['_at']] = self::text($s);
        }
        if (isset($found['_page'])) {
            $errors += $found['_page'];
        }
        if ($errors) {
            throw ToolError::fields($errors);
        }
        Facts::require($texts);
        foreach ($clean as $n => $s) {
            if (isset(self::NAMES[$s['type']])) {
                [$list, $key] = self::NAMES[$s['type']];
                foreach ((array) ($s['settings'][$list] ?? []) as $item) {
                    Facts::requireName($raw[$n]['_at'], (string) ($item[$key] ?? ''));
                }
            }
        }
        return $clean;
    }

    private static function unknownKeys(array $fields, mixed $values, string $at, array &$errors): void
    {
        $known = array_column($fields, null, 'key');
        foreach (is_array($values) ? $values : [] as $k => $v) {
            if (!isset($known[$k])) {
                $errors["$at.$k"] = 'is not a setting of this section (use: ' . implode(', ', array_keys($known)) . ')';
            } elseif ($known[$k]['type'] === 'repeater') {
                if (!is_array($v) || !array_is_list($v)) {
                    $errors["$at.$k"] = 'must be a list of items';
                    continue;
                }
                foreach ($v as $i => $item) {
                    is_array($item) ? self::unknownKeys($known[$k]['fields'], $item, "$at.$k.$i", $errors) : $errors["$at.$k.$i"] = 'must be an object';
                }
            } elseif (is_array($v)) {
                $errors["$at.$k"] = 'must be a single value';
            }
        }
    }

    /** The words of a section that visitors read, and the outside links. */
    public static function text(array $s): string
    {
        $class = builder_section_class((string) ($s['type'] ?? ''));
        return $class === null ? '' : implode("\n", self::words($class::fields(), (array) ($s['settings'] ?? [])));
    }

    /** @return list<string> */
    private static function words(array $fields, array $values): array
    {
        $out = [];
        foreach ($fields as $f) {
            $v = $values[$f['key']] ?? null;
            if ($f['type'] === 'repeater') {
                foreach (is_array($v) ? $v : [] as $item) {
                    $out = array_merge($out, self::words($f['fields'], (array) $item));
                }
            } elseif (is_string($v) && $v !== '') {
                if ($f['type'] === 'url') {
                    $out[] = Tools\Site::external($v);
                } elseif (in_array($f['type'], ['text', 'textarea', 'richtext'], true)) {
                    $out[] = $v;
                    if ($f['type'] === 'richtext') {
                        $out[] = Tools\Site::links($v);
                    }
                }
            }
        }
        return array_values(array_filter($out, static fn (string $t): bool => trim($t) !== ''));
    }

    /** The first piece of the builder's own sample wording still in a section, or null. */
    public static function sample(array $s): ?string
    {
        $type = (string) ($s['type'] ?? '');
        $class = builder_section_class($type);
        if ($class === null) {
            return null;
        }
        $keep = array_flip(self::KEEP_DEFAULT[$type] ?? []);
        $samples = [];
        foreach (self::words($class::fields(), array_diff_key($class::defaults(), $keep)) as $w) {
            if (count(preg_split('/\s+/u', trim(strip_tags($w))) ?: []) >= 5 || in_array($type, ['logos'], true)) {
                $samples[Facts::squash(strip_tags($w))] = $w;
            }
        }
        foreach (self::words($class::fields(), array_diff_key((array) ($s['settings'] ?? []), $keep)) as $w) {
            if (isset($samples[Facts::squash(strip_tags($w))])) {
                return trim(strip_tags($w));
            }
        }
        return null;
    }
}
