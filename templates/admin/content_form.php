<?php /** @var array $type @var array $values @var array $errors @var ?array $row */
$key = $type['key'];
$isBuilderPage = $key === 'pages' && $row !== null && $row['sections'] !== null;
// E2: fields of a switched-off feature (e.g. a person's services) are left out.
$fieldsOn = array_filter($type['fields'], static fn ($f) => !isset($f['feature']) || feature_on((string) $f['feature']));
// G9: fields shown only in some cases (a national chapter's currency).
$fieldsOn = array_filter($fieldsOn, static fn ($f) => !isset($f['show_fn']) || ($f['show_fn'] === 'chapter_currency_field_shown' && chapter_currency_field_shown($values)));
// K2: the short name is fixed once links use it; the panel below the form shows the link.
$fieldsOn = array_filter($fieldsOn, static fn ($f) => !($row && $key === 'listings' && $f['name'] === 'slug'));
$private = array_filter($fieldsOn, static fn ($f) => !empty($f['private']));
$fieldsOn = array_filter($fieldsOn, static fn ($f) => empty($f['private']));
$main = array_filter($fieldsOn, static fn ($f) => empty($f['side']) && empty($f['seo']) && !($isBuilderPage && $f['name'] === 'body'));
$side = array_filter($fieldsOn, static fn ($f) => !empty($f['side']));
$seo = array_filter($type['fields'], static fn ($f) => !empty($f['seo']));
$fieldData = ['values' => $values, 'errors' => $errors, 'options' => $options, 'datalists' => $datalists];
?>
<div class="page-head">
  <div>
    <p class="crumbs"><a href="/admin/<?= e($key) ?>"><?= e($type['plural']) ?></a> /</p>
    <h1><?= $row ? e((string) $row[$type['title']]) : 'New ' . e(content_label_lower($type)) ?></h1>
    <?php if ($row && demo_row((string) $type['table'], (int) $row['id'])): ?><p><span class="badge sample">Sample</span> Demo content. Edit it to make it yours, or remove all demo content under System → Demo content.</p><?php endif ?>
    <?php if ($row && $key === 'posts' && feature_on('proposals') && ($fromProposal = proposal_for_post((int) $row['id'])) !== null): ?><p class="muted"><?= icon('sprout') ?> Made from the project proposal <?php if (user_can(current_user(), 'proposals') && scope_allows_chapter($fromProposal['chapter_id'] !== null ? (int) $fromProposal['chapter_id'] : null)): ?><a href="/admin/proposals/<?= (int) $fromProposal['id'] ?>">“<?= e($fromProposal['title']) ?>”</a><?php else: ?>“<?= e($fromProposal['title']) ?>”<?php endif ?>.</p><?php endif ?>
  </div>
  <div class="actions">
    <?php if ($row && $key === 'events'): ?><a class="btn ghost" href="/admin/events/<?= (int) $row['id'] ?>/registrations"><?= icon('ticket') ?> Registrations</a><?php endif ?>
    <?php if ($row && $key === 'albums'): ?><a class="btn ghost" href="/admin/albums/<?= (int) $row['id'] ?>/photos"><?= icon('image') ?> Manage photos</a><?php endif ?>
    <?php if ($row && $key === 'portfolio'): ?><a class="btn ghost" href="/admin/portfolio/<?= (int) $row['id'] ?>/gallery"><?= icon('images') ?> Gallery (images and videos)</a><?php endif ?>
    <?php if ($row && $key === 'issues'): ?><a class="btn ghost" href="#issue-contents"><?= icon('pen') ?> Contents</a><?php endif ?>
    <?php if ($row && $key === 'podcast-shows'): ?><a class="btn ghost" href="/admin/episodes/new?show=<?= (int) $row['id'] ?>"><?= icon('plus') ?> Add episode</a><a class="btn ghost" href="<?= e(podcast_feed_url($row)) ?>" target="_blank" rel="noopener"><?= icon('rss') ?> Feed</a><?php endif ?>
    <?php if ($row && $key === 'leader-groups'): ?><a class="btn ghost" href="/admin/leaders/new?group=<?= (int) $row['id'] ?>"><?= icon('plus') ?> Add leader</a><?php endif ?>
    <?php if ($row && $key === 'pages'): ?><a class="btn accent" href="/admin/pages/<?= (int) $row['id'] ?>/builder"><?= icon('layers') ?> <?= $isBuilderPage ? 'Open page builder' : 'Build with sections' ?></a><?php endif ?>
    <?php if ($public_url): ?><a class="btn ghost" href="<?= e($public_url) ?>" target="_blank" rel="noopener"><?= icon('eye') ?> View</a><?php endif ?>
    <?php if (!empty($impersonate_user)): ?><a class="btn ghost" href="/admin/impersonate/<?= (int) $impersonate_user ?>"><?= icon('eye') ?> Log in as this group</a><?php endif ?>
  </div>
</div>
<?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?><span>Please fix the <?= e(pluralise(count($errors), 'problem')) ?> below.</span></div><?php endif ?>
<form method="post" action="/admin/<?= e($key) ?><?= $row ? '/' . (int) $row['id'] : '' ?>" enctype="multipart/form-data" novalidate>
  <?= csrf_field() ?>
  <?php if ($row && $key === 'pages'): ?><input type="hidden" name="revision" value="<?= (int) $row['revision'] ?>"><?php endif ?>
  <div class="form-layout">
    <div class="panel"><div class="panel-body fields">
      <?php foreach ($main as $f): ?><?= view('admin/_field', ['f' => $f] + $fieldData) ?><?php endforeach ?>
      <?php if ($isBuilderPage): ?><div class="notice"><p><strong>This page is built from sections.</strong> Edit its content in the page builder; this form holds the title, address, visibility and search settings.</p><a class="btn small" href="/admin/pages/<?= (int) $row['id'] ?>/builder"><?= icon('layers') ?> Open page builder</a></div><?php endif ?>
      <?php if ($key === 'pages' && $row === null): ?>
        <div class="field"><label for="f-start_template">Start from</label>
          <select id="f-start_template" name="start_template" aria-describedby="f-start_template-hint"><?php foreach (builder_template_choices() as $tv => $tl): ?><option value="<?= e($tv) ?>"<?= (string) ($values['start_template'] ?? '') === $tv ? ' selected' : '' ?>><?= e($tl) ?></option><?php endforeach ?></select>
          <p class="hint" id="f-start_template-hint">A starter layout opens the new page in the page builder with ready-made sections. “Blank page” gives a simple text page (you can switch it to sections later). To have a page built from your existing content, use <a href="/admin/pages/structures">Page structures</a>.</p></div>
      <?php endif ?>
      <?php if ($private): /* K3 */ ?>
        <fieldset class="private-fields"><legend><?= icon('lock') ?> Never shown on the website</legend><div class="fields">
          <input type="hidden" name="case_private" value="1">
          <p class="hint">Only for admins. To publish, a case study needs its type, a permission of “given” or “anonymised”, an approver and a review date.</p>
          <?php foreach ($private as $f): ?><?= view('admin/_field', ['f' => $f] + $fieldData) ?><?php endforeach ?>
        </div></fieldset>
      <?php endif ?>
      <?php if ($seo): ?>
        <details class="seo"<?= isset($errors['seo_title']) || isset($errors['seo_description']) ? ' open' : '' ?>><summary>Search engine settings</summary><div class="fields">
          <?php foreach ($seo as $f): ?><?= view('admin/_field', ['f' => $f] + $fieldData) ?><?php endforeach ?>
          <?php $sv = static fn (string $k): string => is_scalar($values[$k] ?? null) ? trim((string) $values[$k]) : ''; if ($key !== 'downloads'): ?><?= view('admin/_seo_preview', [
              'site' => (string) setting('site.name'), 'url' => base_url($public_url ?: '/'),
              'title' => $sv('seo_title') ?: ($sv('title') ?: $sv('name')), 'description' => excerpt($sv('seo_description') ?: ($sv('summary') ?: $sv('body')), 300),
          ]) ?><?php endif ?>
        </div></details>
      <?php endif ?>
    </div></div>
    <div class="side">
      <div class="panel"><div class="panel-body fields">
        <?php foreach ($side as $f): ?><?= view('admin/_field', ['f' => $f] + $fieldData) ?><?php endforeach ?>
        <div class="form-actions">
          <button class="btn accent" type="submit"><?= icon('check') ?> <?= $row ? 'Save changes' : 'Create ' . e(content_label_lower($type)) ?></button>
          <a class="btn ghost" href="/admin/<?= e($key) ?>">Cancel</a>
        </div>
        <?php if ($row): ?><p class="hint muted">Last saved <?= e(fmt_datetime($row['updated_at'])) ?></p><?php endif ?>
      </div></div>
    </div>
  </div>
</form>
<?php if ($row && $key === 'listings'): /* K2 */ $isSuper = user_can(current_user(), 'super_admin'); $typed = (string) ($row['website_url'] ?? ''); $live = (string) ($row['approved_url'] ?? ''); ?>
  <section class="panel" id="website" aria-labelledby="listing-web-h"><div class="panel-head"><h2 id="listing-web-h">Website visitors get</h2></div><div class="panel-body fields">
    <?php if ($live !== ''): ?>
      <p><span class="badge ok">Approved</span> <a href="<?= e(safe_url($live)) ?>" target="_blank" rel="noopener noreferrer"><?= e($live) ?></a></p>
      <p class="hint">Approved <?= e(fmt_datetime($row['approved_at'])) ?><?= $row['approved_by'] !== null ? ' by ' . e(enquiry_staff_name((int) $row['approved_by'])) : '' ?>.</p>
    <?php else: ?><p>None yet. Cards, menus and buttons <?= $row['without_url'] === 'enquiry' ? 'lead to the enquiry form' : 'show no link' ?>.</p><?php endif ?>
    <?php if ($typed !== $live && $typed !== ''): ?>
      <p><span class="badge warn">Waiting for approval</span> <a href="<?= e(safe_url($typed)) ?>" target="_blank" rel="noopener noreferrer"><?= e($typed) ?></a></p>
      <?php if ($isSuper): ?><form method="post" action="/admin/listings/<?= (int) $row['id'] ?>/approve"><?= csrf_field() ?><input type="hidden" name="address" value="<?= e($typed) ?>"><button class="btn" type="submit"><?= icon('check') ?> Approve this address</button></form>
      <?php else: ?><p class="hint">A super admin has to approve it before visitors get it.</p><?php endif ?>
    <?php elseif ($typed === '' && $live !== ''): ?><p class="hint">The address was removed from the record. Visitors keep getting the approved one until a super admin withdraws it.</p><?php endif ?>
    <?php if ($isSuper && $live !== ''): ?><form method="post" action="/admin/listings/<?= (int) $row['id'] ?>/withdraw" data-confirm="Stop sending visitors to this website?"><?= csrf_field() ?><button class="btn danger-ghost" type="submit">Withdraw the approval</button></form><?php endif ?>
    <p class="hint">Link for buttons and texts: <code>/go/<?= e($row['slug']) ?></code></p>
  </div></section>
<?php endif ?>
<?php if ($row && $key === 'issues'): ?>
  <section class="panel panel-body" id="issue-contents" aria-labelledby="issue-contents-h">
    <h2 id="issue-contents-h">Contents</h2>
    <?php if ($issue_posts): ?>
      <ol class="plain-list">
        <?php foreach ($issue_posts as $ip): ?><li><span class="tabular muted"><?= $ip['issue_order'] !== null ? (int) $ip['issue_order'] : '–' ?></span> <a href="/admin/posts/<?= (int) $ip['id'] ?>/edit"><?= e($ip['title']) ?></a> <span class="badge"><?= e($ip['status']) ?></span></li><?php endforeach ?>
      </ol>
    <?php else: ?><p class="muted">No posts yet.</p><?php endif ?>
    <p class="hint">To add a post, open it and choose this issue under “Magazine issue”; its “Position in the issue” sets the order.</p>
  </section>
<?php endif ?>
<?php if ($row && $key === 'branches' && feature_on('certificates') && user_can(current_user(), 'members')): $chapterCerts = certificates_for_chapter((int) $row['id']); $canIssue = !admin_is_scoped(); ?>
  <section class="panel panel-body" id="certificates" aria-labelledby="chapter-certs-h">
    <h2 id="chapter-certs-h">Inauguration certificate</h2>
    <?php if ($chapterCerts): ?>
      <ul class="plain-list wrap-list">
        <?php foreach ($chapterCerts as $cc): ?><li><a href="/admin/certificates/<?= (int) $cc['id'] ?>"><?= e($cc['number']) ?></a> <span class="muted"><?= e($cc['level']) ?>, <?= e(certificate_date_words((string) $cc['issued_on'])) ?></span> <span class="badge <?= $cc['status'] === 'current' ? 'ok' : 'draft' ?>"><?= $cc['status'] === 'current' ? 'Current' : 'Replaced' ?></span><?php if ($cc['status'] === 'current'): ?><span class="btn-row"><a class="btn small ghost" href="/admin/certificates/<?= (int) $cc['id'] ?>/print" target="_blank" rel="noopener"><?= icon('file') ?> Print</a><?php if ($canIssue): ?> <a class="btn small ghost" href="/admin/certificates/<?= (int) $cc['id'] ?>/reissue">Reissue</a><?php endif ?></span><?php endif ?></li><?php endforeach ?>
      </ul>
    <?php else: ?>
      <p class="muted">No inauguration certificate yet.</p>
      <?php if ($canIssue): ?><a class="btn small" href="/admin/certificates/new?chapter=<?= (int) $row['id'] ?>"><?= icon('award') ?> Issue a certificate</a><?php endif ?>
    <?php endif ?>
  </section>
<?php endif ?>
<?php if ($row): ?>
  <form method="post" action="/admin/<?= e($key) ?>/<?= (int) $row['id'] ?>/delete" class="panel panel-body" data-confirm="Delete this <?= e(content_label_lower($type)) ?>? This cannot be undone.">
    <?= csrf_field() ?>
    <h2>Delete</h2>
    <p class="muted">Removes this <?= e(content_label_lower($type)) ?> permanently.</p>
    <button class="btn danger-ghost" type="submit"><?= icon('trash') ?> Delete <?= e(content_label_lower($type)) ?></button>
  </form>
<?php endif ?>
<?= view('admin/_picker_template') ?>
