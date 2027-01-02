<?php /** @var array $user @var string $active @var bool $is_group @var string $inner @var string $title */
$verified = $user['status'] === 'active';
// [key, address, label, icon, show]. Grouped, so a member finds things by what they are for.
$groups = [
    $is_group ? 'Your group' : 'Your membership' => [
        ['home', '/account', 'Overview', 'home', true],
        ['profile', '/account/profile', $is_group ? 'Group profile' : 'Profile and photo', 'user', true],
        ['card', '/account/card', 'Member card', 'id-card', !$is_group && $verified],
        // H4: the membership certificate, beside the card (members with a number).
        ['certificate', '/account/certificate', 'Certificate', 'award', !$is_group && $verified && !empty($has_number)],
        ['payments', '/account/payments', 'Payments', 'landmark', !$is_group && $verified],
        ['membership', '/account/membership', 'Membership type', 'badge-check', !$is_group && $verified],
    ],
    'Inbox' => [
        ['messages', '/account/messages', 'Messages', 'message', $verified],
        ['notices', '/account/notices', 'Notices', 'bell', $verified],
    ],
    'Take part' => [
        ['events', '/account/events', 'My events', 'calendar', $verified],
        ['volunteering', '/account/volunteering', 'Volunteering', 'hand-heart', !$is_group && $verified],
        ['jobs', '/account/jobs', 'Jobs', 'briefcase', $verified],
        // H7: partner tools for groups; the partner offers and openings for members.
        ['partner', '/account/partner', 'Partner tools', 'handshake', $is_group && $verified],
        ['offers', '/account/offers', 'Partner offers', 'tag', !$is_group && $verified],
        ['openings', '/account/openings', 'Work with a partner', 'handshake', !$is_group && $verified],
        // H2: members and groups send proposals; H3: Officers write reports, members read their chapter's (when allowed).
        ['proposals', '/account/proposals', 'Proposals', 'sprout', $verified],
        ['reports', '/account/reports', 'Reports', 'file', !empty($reports_link)],
        // H6: Officers (and partner groups when allowed) claim expenses.
        ['expenses', '/account/expenses', 'Expense claims', 'ticket', !empty($expenses_link)],
        ['downloads', '/account/downloads', 'Downloads', 'file-down', $verified],
    ],
    'Settings' => [
        ['preferences', '/account/preferences', 'Email preferences', 'mail', $verified],
        ['password', '/account/password', 'Email and password', 'lock', true],
        ['privacy', '/account/privacy', 'Your data', 'shield', true],
        ['help', '/help', 'Help', 'help', true],
    ],
];
$shown = [];
foreach ($groups as $name => $links) {
    $groups[$name] = array_values(array_filter($links, static fn (array $l): bool => $l[4] && feature_path_on($l[1])));
    $shown += array_column($groups[$name], null, 0);
}
// Small screens: the four most used stay in sight; the rest is one tap away.
$short = ['profile' => 'Profile', 'card' => 'Card', 'events' => 'Events', 'partner' => 'Partner'];
$quick = array_slice(array_intersect_key(array_replace(array_flip(['profile', 'card', 'certificate', 'payments', 'messages', 'events', 'partner', 'password']), $shown), $shown), 0, 4);
$unread = (int) ($unread_notices ?? 0) + (int) ($unread_messages ?? 0);
?>
<div class="account-head">
  <div class="container">
    <h1><?= e($title) ?></h1>
    <?= meta_html(['My account', !empty($user['display_name']) ? e($user['display_name']) : ''], 'lead-line meta-row', 'p') ?>
  </div>
</div>
<section class="section account-section">
  <div class="container account-layout">
    <nav class="account-nav" aria-label="Account">
      <ul class="account-quick">
        <?php foreach ($quick as $key => [, $href, $label, $ic]): ?>
          <li><a href="<?= e($href) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= icon($ic) ?> <span><?= e($short[$key] ?? $label) ?></span></a></li>
        <?php endforeach ?>
      </ul>
      <button class="account-menu-toggle" type="button" aria-expanded="false" aria-controls="account-menu"><?= icon('menu') ?> <span>All account options</span><?php if ($unread > 0): ?> <span class="account-menu-new"><?= $unread ?> unread</span><?php endif ?> <?= icon('chevron-down') ?></button>
      <div class="account-menu" id="account-menu">
      <?php foreach ($groups as $name => $links): if (!$links) { continue; } ?>
        <h2 class="account-menu-title"><?= e($name) ?></h2>
        <ul>
        <?php foreach ($links as [$key, $href, $label, $ic]): ?>
          <li><a href="<?= e($href) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= icon($ic) ?> <?= e($label) ?><?php if ($key === 'notices' && !empty($unread_notices)): ?> <span class="count-pill tabular"><?= (int) $unread_notices ?><span class="sr-only"> unread</span></span><?php endif ?><?php if ($key === 'messages'): ?> <span class="count-pill tabular" data-dm-badge data-dm-src="/account/messages/unread"<?= empty($unread_messages) ? ' hidden' : '' ?>><?= (int) ($unread_messages ?? 0) ?></span><span class="sr-only" data-dm-badge-label><?= empty($unread_messages) ? '' : ', ' . e(pluralise((int) $unread_messages, 'unread message')) ?></span><?php endif ?></a></li>
        <?php endforeach ?>
        </ul>
      <?php endforeach ?>
      <form method="post" action="/logout"><?= csrf_field() ?><button class="btn ghost small" type="submit"><?= icon('logout') ?> Log out</button></form>
      </div>
    </nav>
    <div class="account-main">
      <?php if (!empty($bounce_suppression)): ?>
        <div class="notice warn bounce-banner" role="status"><p><?= icon('alert') ?> <strong>Our emails to <?= e($user['email']) ?> are not getting through.</strong>
          <?= $bounce_suppression['reason'] === 'hard_bounce' ? 'The mail server said the address does not exist or cannot receive mail.' : 'They bounced several times (for example because the mailbox is full).' ?>
          We have stopped emailing it. Please <a href="/account/password">update your email address</a>, or contact us once the mailbox works again.</p></div>
      <?php endif ?>
      <?= $inner ?>
    </div>
  </div>
</section>
