<?php
declare(strict_types=1);

namespace Sections;

/**
 * E2: shows entries from Content → Testimonials (published, with the
 * permission tick). Sample entries (demo content) appear only in the page
 * builder's preview, labelled, never to visitors.
 */
final class Testimonials extends Section
{
    public const KEY = 'testimonials';
    public const LABEL = 'Testimonials';
    public const DESCRIPTION = 'Quotes from Content → Testimonials (only those with permission to publish), as a slider or a grid.';
    public const GROUP = 'Story and highlights';

    public static function schema(): array
    {
        return array_merge(self::headerFields('In their words', ''), [
            self::headLayoutField('split'),
            ['key' => 'layout', 'type' => 'select', 'label' => 'Layout', 'options' => ['slider' => 'Slider', 'grid' => 'Grid'], 'default' => 'slider'],
            ['key' => 'autoplay', 'type' => 'checkbox', 'label' => 'Move the slider on automatically', 'default' => false, 'help' => 'Pauses on hover and focus; off for visitors who prefer reduced motion.'],
            self::countField(6, 12, 'How many quotes to show'),
        ]);
    }

    public static function defaultStyle(): array
    {
        return ['background' => 'dark'] + parent::defaultStyle();
    }

    public static function data(array $settings, array $ctx): array
    {
        $preview = !empty($ctx['preview']);
        $rows = testimonials_for_section((int) $settings['count'], $preview);
        $items = [];
        foreach ($rows as $r) {
            $role = trim(implode(', ', array_filter([(string) $r['role'], (string) $r['company']])));
            $items[] = ['quote' => (string) $r['quote'], 'name' => (string) $r['name'], 'role' => $role, 'rating' => (string) ($r['rating'] ?? ''), 'sample' => (int) $r['is_sample'] === 1, 'media' => media_find($r['photo_media_id'] !== null ? (int) $r['photo_media_id'] : null)];
        }
        return ['items' => $items, 'preview' => $preview];
    }
}
