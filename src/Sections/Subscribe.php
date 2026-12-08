<?php
declare(strict_types=1);

namespace Sections;

/** E3 (DE2): newsletter sign-up (email only, double opt-in). */
final class Subscribe extends Section
{
    public const KEY = 'subscribe';
    public const LABEL = 'Subscribe';
    public const DESCRIPTION = 'A newsletter sign-up form: email, optional first name and topics. People confirm by email before anything is sent.';
    public const GROUP = 'Creator';

    public static function schema(): array
    {
        return array_merge(self::headerFields('Get the newsletter', 'New work and writing, straight to your inbox. Unsubscribe with one click.'), [
            ['key' => 'layout', 'type' => 'select', 'label' => 'Layout', 'options' => ['split' => 'Text left, form right', 'center' => 'Centred'], 'default' => 'split'],
            ['key' => 'show_name', 'type' => 'checkbox', 'label' => 'Ask for a first name', 'default' => true],
            ['key' => 'show_topics', 'type' => 'checkbox', 'label' => 'Let people choose topics', 'default' => true],
            ['key' => 'button_label', 'type' => 'text', 'label' => 'Button text', 'max' => 40, 'default' => 'Subscribe'],
        ]);
    }

    public static function data(array $settings, array $ctx): array
    {
        return ['on' => newsletter_on(), 'topics' => newsletter_topics()];
    }
}
