<?php
/**
 * Addendum G2: one chapter's page.
 * @var array $c @var string $word @var string $plural @var string $place @var ?array $parent @var array $coordinator @var array $pub
 * @var ?array $desk_photo @var array $leaders @var array $posts @var array $events @var array $children
 * @var ?int $member_count @var ?string $join_url @var int $own_posts @var int $own_events @var array $contact
 */
$crumbs = [$plural => '/chapters'];
if ($parent !== null) {
    $crumbs[$parent['name']] = chapter_url($parent);
}
$crumbs[$c['name']] = null;
// G8: a plain sentence ("A local branch in North Shore."), not a dot-joined meta string.
$levelWords = ['national' => 'national', 'state' => 'state or regional', 'local' => 'local'];
// Country names that read with "the" ("in the United Kingdom") when the place is the country alone.
$the = in_array((string) $c['country_code'], ['GB', 'US', 'NL', 'PH', 'AE', 'CZ', 'DO', 'BS', 'GM', 'CF', 'KM', 'MV', 'MH', 'SB', 'VA', 'CD', 'CG'], true) && chapter_place_depth($c) === 1;
$intro = 'A ' . ($levelWords[$c['level']] ?? 'local') . ' ' . strtolower($word) . ($place !== '' ? ' in ' . ($the ? 'the ' : '') . $place : '') . '.';
$err = $contact['errors'];
$old = $contact['old'];
$val = static fn (string $k): string => (string) ($old[$k] ?? '');
$field = static function (string $k, string $label, string $type = 'text', bool $req = true, string $auto = '') use ($err, $val): string {
    $id = 'cf-' . $k;
    $e = $err[$k] ?? null;
    $control = $type === 'textarea'
        ? '<textarea id="' . $id . '" name="' . $k . '" rows="5" maxlength="5000"' . ($req ? ' required' : '') . ($e ? ' aria-invalid="true" aria-describedby="' . $id . '-err"' : '') . '>' . e($val($k)) . '</textarea>'
        : '<input type="' . $type . '" id="' . $id . '" name="' . $k . '" value="' . e($val($k)) . '" maxlength="190"' . ($auto !== '' ? ' autocomplete="' . $auto . '"' : '') . ($req ? ' required' : '') . ($e ? ' aria-invalid="true" aria-describedby="' . $id . '-err"' : '') . '>';
    return '<div class="field"><label for="' . $id . '">' . e($label) . ($req ? '' : ' <span class="muted">(optional)</span>') . '</label>' . $control
        . ($e ? '<p class="error" id="' . $id . '-err">' . e($e) . '</p>' : '') . '</div>';
};
$hasDesk = trim(strip_tags((string) $c['desk_body'])) !== '' || $desk_photo !== null;
?>
<?= view('partials/page_hero', ['heading' => $c['name'], 'intro' => $intro, 'crumbs' => $crumbs]) ?>
<section class="section chapter-page">
  <div class="container layout-with-aside">
    <div class="chapter-main">
      <?php if (trim(strip_tags((string) $c['description'])) !== ''): ?><div class="prose"><?= rich($c['description']) ?></div><?php endif ?>

      <?php if ($hasDesk): ?>
        <section class="chapter-block chapter-desk" aria-labelledby="desk-h">
          <h2 id="desk-h">Coordinator’s desk</h2>
          <div class="desk<?= $desk_photo ? ' has-photo' : '' ?>">
            <?php if ($desk_photo): ?><?= img_html($desk_photo, '(min-width: 40rem) 12rem, 40vw', $coordinator['name'] !== '' ? $coordinator['name'] : '', 'desk-photo', true, 400) ?><?php endif ?>
            <div>
              <?php if (trim(strip_tags((string) $c['desk_body'])) !== ''): ?><div class="prose"><?= rich($c['desk_body']) ?></div><?php endif ?>
              <?php if ($coordinator['name'] !== ''): ?><p class="desk-sign">— <?php if ($coordinator['url'] !== null): ?><a href="<?= e($coordinator['url']) ?>"><?= e($coordinator['name']) ?></a><?php else: ?><?= e($coordinator['name']) ?><?php endif ?>, coordinator</p><?php endif ?>
            </div>
          </div>
        </section>
      <?php endif ?>

      <?php if ($leaders): ?>
        <section class="chapter-block" aria-labelledby="leaders-h">
          <h2 id="leaders-h"><?= e(kind_word('leaders')) ?></h2>
          <div class="grid cols-3 people" data-reveal-group>
            <?php foreach ($leaders as $l): ?><?= view('partials/person_card', ['leader' => $l, 'groupSlug' => $l['group_slug'], 'headingTag' => 'h3']) ?><?php endforeach ?>
          </div>
        </section>
      <?php endif ?>

      <?php /* G8: blocks with nothing to show are left out (visitors gain nothing from "none yet"). */ ?>
      <?php if ($events): ?>
      <section class="chapter-block" aria-labelledby="events-h">
        <h2 id="events-h">Upcoming events</h2>
        <ul class="event-list"><?php foreach ($events as $ev): ?><?= view('partials/event_row', ['event' => $ev]) ?><?php endforeach ?></ul>
        <?php if ($own_events > 0): ?><p><a class="link-arrow" href="/events?chapter=<?= e(rawurlencode((string) $c['slug'])) ?>">All events of this <?= e(strtolower($word)) ?></a></p><?php endif ?>
      </section>
      <?php endif ?>

      <?php if ($posts): ?>
      <section class="chapter-block" aria-labelledby="news-h">
        <h2 id="news-h">Latest news</h2>
        <div class="grid cols-2" data-reveal-group><?php foreach ($posts as $post): ?><?= view('partials/post_card', ['post' => $post, 'headingTag' => 'h3']) ?><?php endforeach ?></div>
        <?php if ($own_posts > 0): ?><p><a class="link-arrow" href="/news?chapter=<?= e(rawurlencode((string) $c['slug'])) ?>">All news of this <?= e(strtolower($word)) ?></a></p><?php endif ?>
      </section>
      <?php endif ?>

      <?php if (!empty($member_reports)): ?>
        <section class="chapter-block" aria-labelledby="reports-h">
          <h2 id="reports-h">Reports</h2>
          <p class="muted">Acknowledged reports of this <?= e(strtolower($word)) ?>, shown only to its members.</p>
          <ul class="people-list">
            <?php foreach ($member_reports as $rp): ?><li><a href="/account/reports/<?= (int) $rp['id'] ?>"><strong><?= e($rp['title']) ?></strong></a><span class="muted"><?= e($rp['type_name']) ?>, <time datetime="<?= e((string) $rp['activity_date']) ?>"><?= e(report_date((string) $rp['activity_date'])) ?></time></span></li><?php endforeach ?>
          </ul>
          <p><a class="link-arrow" href="/account/reports">All reports you can read</a></p>
        </section>
      <?php endif ?>

      <?php if ($children): ?>
        <section class="chapter-block" aria-labelledby="children-h">
          <h2 id="children-h">Local <?= e(strtolower($plural)) ?></h2>
          <ul class="people-list">
            <?php foreach ($children as $k): ?><li><a href="<?= e(chapter_url($k)) ?>"><strong><?= e($k['name']) ?></strong></a><span class="muted"><?= e(chapter_place_label($k)) ?></span></li><?php endforeach ?>
          </ul>
        </section>
      <?php endif ?>

      <?php if ((string) $c['email'] !== ''): ?>
        <section class="chapter-block" aria-labelledby="contact-h">
          <h2 id="contact-h">Contact this <?= e(strtolower($word)) ?></h2>
          <div class="form-card">
            <?php if ($contact['sent']): ?><div class="flash success" role="status"><?= icon('check') ?><span>Thank you, your message has been sent. The <?= e(strtolower($word)) ?> will reply by email.</span></div><?php endif ?>
            <?php if (isset($err['form'])): ?><div class="flash error" role="alert"><?= icon('alert') ?><span><?= e($err['form']) ?></span></div><?php endif ?>
            <form class="form" method="post" action="/contact" novalidate>
              <?= csrf_field() ?>
              <?= form_guard_fields('contact') ?>
              <input type="hidden" name="return" value="<?= e(chapter_url($c)) ?>">
              <input type="hidden" name="chapter" value="<?= (int) $c['id'] ?>">
              <div class="form-row"><?= $field('name', 'Your name', 'text', true, 'name') ?><?= $field('email', 'Email', 'email', true, 'email') ?></div>
              <div class="form-row"><?= $field('phone', 'Phone', 'tel', false, 'tel') ?><?= $field('subject', 'Subject', 'text', false) ?></div>
              <?= $field('message', 'Message', 'textarea') ?>
              <div class="field"><label class="check-line"><input type="checkbox" id="cf-send_copy" name="send_copy" value="1"<?= $val('send_copy') === '1' ? ' checked' : '' ?>> <span>Email me a confirmation that you received my message</span></label></div>
              <p><button class="btn accent" type="submit"><?= icon('mail') ?> Send message</button></p>
              <p class="hint muted">Your message goes to the <?= e(strtolower($word)) ?>’s coordinators. We use your details only to reply to you.</p>
            </form>
          </div>
        </section>
      <?php endif ?>
    </div>
    <aside class="side-col" aria-label="About this <?= e(strtolower($word)) ?>">
      <div class="aside-box">
        <ul class="event-facts">
          <?php if ($place !== ''): ?><li><?= icon('pin') ?><div><strong>Where</strong><?= e($place) ?></div></li><?php endif ?>
          <?php if ($parent !== null): ?><li><?= icon('network') ?><div><strong>Part of</strong><a href="<?= e(chapter_url($parent)) ?>"><?= e($parent['name']) ?></a></div></li><?php endif ?>
          <?php if ($coordinator['name'] !== ''): ?><li><?= icon('user') ?><div><strong>Coordinator</strong><?php if ($coordinator['url'] !== null): ?><a href="<?= e($coordinator['url']) ?>"><?= e($coordinator['name']) ?></a><?php else: ?><?= e($coordinator['name']) ?><?php endif ?></div></li><?php endif ?>
          <?php if ((string) $pub['meeting_venue'] !== ''): ?><li><?= icon('calendar') ?><div><strong>Meets</strong><?= e((string) $pub['meeting_venue']) ?></div></li><?php endif ?>
          <?php if ((string) $pub['address'] !== ''): ?><li><?= icon('pin') ?><div><strong>Address</strong><?= e((string) $pub['address']) ?></div></li><?php endif ?>
          <?php if ((string) $pub['email'] !== ''): ?><li><?= icon('mail') ?><div><strong>Email</strong><a href="mailto:<?= e((string) $pub['email']) ?>"><?= e((string) $pub['email']) ?></a></div></li><?php endif ?>
          <?php if ((string) $pub['phone'] !== ''): ?><li><?= icon('phone') ?><div><strong>Phone</strong><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) $pub['phone'])) ?>"><?= e((string) $pub['phone']) ?></a></div></li><?php endif ?>
          <?php if ($member_count !== null): ?><li><?= icon('users') ?><div><strong>Members</strong><span class="tabular"><?= e(number_format($member_count)) ?></span></div></li><?php endif ?>
        </ul>
        <?php if ($join_url !== null): ?><p class="chapter-join"><a class="btn accent" href="<?= e($join_url) ?>"><?= icon('id-card') ?> Join this <?= e(strtolower($word)) ?></a></p><?php endif ?>
      </div>
    </aside>
  </div>
</section>
