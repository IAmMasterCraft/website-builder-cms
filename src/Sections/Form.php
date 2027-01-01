<?php
declare(strict_types=1);

namespace Sections;

/** J1: a form made in Admin, Forms, on a page. */
final class Form extends Section
{
    public const KEY = 'form';
    public const LABEL = 'Form';
    public const DESCRIPTION = 'One of your own forms: sign-ups, surveys, applications and file uploads.';
    public const GROUP = 'Contact & embeds';

    public static function schema(): array
    {
        return [
            ['key' => 'form_id', 'type' => 'select', 'label' => 'Form', 'options' => 'form_options', 'default' => '', 'help' => 'Make and edit forms in Communications, Forms. The questions, button and thank-you text are set there.'],
            ['key' => 'heading', 'type' => 'text', 'label' => 'Heading', 'max' => 160, 'default' => '', 'help' => 'Leave empty to use the form’s title.'],
            ['key' => 'intro', 'type' => 'textarea', 'label' => 'Intro text', 'max' => 500, 'default' => '', 'help' => 'Leave empty to use the form’s own introduction.'],
        ];
    }

    public static function data(array $settings, array $ctx): array
    {
        return ['form' => form_find((int) $settings['form_id'])];
    }
}
