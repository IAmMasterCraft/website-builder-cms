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

/** Run $fn with these settings, then put the old ones back. */
function hb_with(array $settings, callable $fn): void
{
    $old = [];
    foreach ($settings as $k => $v) {
        $old[$k] = setting($k, settings_defaults()[$k] ?? null);
        setting_set($k, $v);
    }
    try {
        $fn();
    } finally {
        foreach ($old as $k => $v) {
            setting_set($k, $v);
        }
        $_SESSION = [];
    }
}

/** A public page through its handler, as a signed-out visitor. */
function hb_page(string $class, string $method, string $uri, array $params = []): string
{
    $_SESSION = [];
    request('GET', $uri);
    ob_start();
    try {
        $class::$method($params);
    } finally {
        $html = (string) ob_get_clean();
    }
    return $html;
}

test('header button: hiding “Log in” keeps the owner’s button in the header, phone menu and every footer', function (): void {
    e_reset();
    $own = ['header.cta_label' => 'Opening times', 'header.cta_url' => '/faq#times', 'footer.cta' => true, 'footer.cta_heading' => 'Come along.'];
    hb_with($own + ['header.show_auth' => false], function (): void {
        $html = hb_page(Site\Directory::class, 'faq', '/faq');
        same(3, substr_count($html, 'href="/faq#times"'), 'phone menu, header and footer strip');
        contains('header-cta" href="/faq#times">Opening times<', $html);
        not_contains('href="/login"', $html);
        not_contains('>Join us</a>', $html);
        setting_set('layout', ['footer' => 'statement'] + LAYOUT_CLASSIC);
        contains('<a class="btn highlight large" href="/faq#times">', hb_page(Site\Directory::class, 'faq', '/faq'));
    });
    hb_with($own + ['header.show_auth' => true], function (): void {
        setting_set('layout', LAYOUT_CLASSIC);
        $html = hb_page(Site\Directory::class, 'faq', '/faq');
        contains('href="/login"', $html);
        contains('header-cta" href="/faq#times"', $html);
    });
});

test('header button: with no button of the owner’s, hiding “Log in” still hides the standard one', function (): void {
    e_reset();
    hb_with(['header.cta_label' => '', 'header.cta_url' => '', 'header.show_auth' => false], function (): void {
        same(null, header_cta());
        $html = hb_page(Site\Directory::class, 'faq', '/faq');
        not_contains('header-cta', $html);
        not_contains('href="/login"', $html);
        setting_set('header.show_auth', true);
        contains('header-cta" href="/join">Join us<', hb_page(Site\Directory::class, 'faq', '/faq'));
    });
});

test('service page: offers the owner’s header button instead of “Contact us”, and booking first', function (): void {
    site_kind_apply('business', true);
    q('DELETE FROM services');
    foreach ([['Plain', 0], ['Booked', 1]] as [$name, $bookable]) {
        q('INSERT INTO services (name, slug, status, bookable) VALUES (?, ?, ?, ?)', [$name, strtolower($name), 'published', $bookable]);
    }
    $show = static fn (string $slug): string => (string) preg_replace('/^.*<main|<\/main>.*$/s', '', hb_page(Site\Services::class, 'show', "/services/$slug", ['slug' => $slug]));
    try {
        hb_with(['header.cta_label' => 'Ring us', 'header.cta_url' => 'tel:01632960552'], function () use ($show): void {
            contains('href="tel:01632960552">Ring us</a>', $show('plain'));
            not_contains('Contact us', $show('plain'));
            contains('/book?service=booked', $show('booked'));
            not_contains('Ring us', $show('booked'));
            setting_set('header.cta_url', '/events'); // switched off for a business
            contains('Contact us', $show('plain'), 'a button to a switched-off feature is not offered');
        });
        hb_with(['header.cta_label' => '', 'header.cta_url' => ''], fn () => contains('href="/contact">Contact us</a>', $show('plain')));
    } finally {
        q('DELETE FROM services');
        e_reset();
    }
});
