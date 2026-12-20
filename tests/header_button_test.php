<?php
declare(strict_types=1);

// The owner's own header button (Header and footer screen) replaces the kind of site's button.

test('header button: the owner’s text and link replace the kind’s button; unsafe links are ignored', function (): void {
    [$label, $url] = [setting('header.cta_label', ''), setting('header.cta_url', '')];
    try {
        setting_set('header.cta_label', '');
        setting_set('header.cta_url', '');
        $kind = kind_cta();
        setting_set('header.cta_label', 'Learner login');
        setting_set('header.cta_url', 'https://portal.example.test/');
        same(['label' => 'Learner login', 'href' => 'https://portal.example.test/', 'long' => 'Learner login'], kind_cta());
        setting_set('header.cta_url', 'javascript:alert(1)');
        same($kind, kind_cta(), 'an unsafe link falls back to the kind’s button');
        setting_set('header.cta_url', '');
        same($kind, kind_cta(), 'text without a link falls back too');
    } finally {
        setting_set('header.cta_label', $label);
        setting_set('header.cta_url', $url);
    }
});
