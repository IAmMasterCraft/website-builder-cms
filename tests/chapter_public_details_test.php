<?php
declare(strict_types=1);

// Chapters: the owner chooses which contact details the public sees (helpers from addendum_g_test.php).

test('chapter details: hidden ones never reach the public, the contact form still works', function (): void {
    g_reset();
    g_chapter('Accra', 'national', ['country' => 'GH'], [
        'slug' => 'accra', 'contact_person' => 'Ama Mensah', 'email' => 'accra-coord@example.org', 'phone' => '+233 20 000 0000',
        'meeting_venue' => 'Community hall', 'address' => '12 Private Road, Accra',
        'show_email' => '', 'show_phone' => '1', 'show_coordinator' => '1', 'show_meeting' => '1', 'show_address' => '',
    ]);
    $html = g_page(\Site\Chapters::class, 'show', '/chapters/accra', ['slug' => 'accra']);
    not_contains('accra-coord@example.org', $html, 'hidden email is not printed');
    not_contains('12 Private Road', $html, 'the address is hidden by default');
    contains('Ama Mensah', $html);
    contains('+233 20 000 0000', $html);
    contains('name="chapter"', $html, 'the contact form is still there');
    $list = g_page(\Site\Chapters::class, 'index', '/chapters');
    not_contains('accra-coord@example.org', $list, 'hidden in the list too');

    q("UPDATE branches SET show_address = 1, show_coordinator = 0, show_phone = 0 WHERE slug = 'accra'");
    chapters_reset();
    $html = g_page(\Site\Chapters::class, 'show', '/chapters/accra', ['slug' => 'accra']);
    contains('12 Private Road, Accra', $html, 'shown once ticked');
    not_contains('Ama Mensah', $html, 'hidden coordinator');
    not_contains('+233 20 000 0000', $html);
});

test('chapter details: older rows without the flags show what they always showed', function (): void {
    $c = chapter_public(['contact_person' => 'A', 'coordinator_leader_id' => 3, 'email' => 'e@example.org', 'phone' => '1', 'meeting_venue' => 'Hall', 'address' => 'Road']);
    same('e@example.org', $c['email']);
    same(3, $c['coordinator_leader_id']);
    same('Hall', $c['meeting_venue']);
    same('', $c['address'], 'an address is never shown unless ticked');
});

test('post lists: the heading follows the base category name set in the admin', function (): void {
    $old = (string) q_val("SELECT name FROM categories WHERE base = 'blog' AND is_base = 1");
    q("UPDATE categories SET name = 'Shared articles' WHERE base = 'blog' AND is_base = 1");
    same('Shared articles', \Site\Posts::label('blog'));
    q('UPDATE categories SET name = ? WHERE base = ? AND is_base = 1', [$old, 'blog']);
    same($old !== '' ? $old : 'Blog', \Site\Posts::label('blog'));
});
