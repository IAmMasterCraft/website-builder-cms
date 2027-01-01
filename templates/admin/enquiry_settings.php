<?php /** @var array $values @var array $errors @var list<array{topic:string,key:string,owner:string}> $topics @var array $staff @var array $pages @var string $found @var int $expired @var bool $pipeline */
$err = static fn (string $k): ?string => $errors[$k] ?? null;
$people = ['' => 'Nobody'];
foreach ($staff as $id => $u) {
    $people[$id] = (string) $u['display_name'];
} ?>
<div class="page-head"><div><h1>Enquiry settings</h1><p>Who answers what, and how long enquiries are kept.</p></div>
  <div class="actions"><a class="btn ghost" href="/admin/inbox"><?= icon('inbox') ?> Inbox</a></div></div>
<?= form_errors_html($errors) ?>
<form method="post" action="/admin/settings/enquiries" novalidate class="stack">
  <?= csrf_field() ?>
  <?php if ($pipeline): ?>
  <section class="panel"><div class="panel-head"><h2>Who is responsible</h2></div><div class="panel-body fields">
    <p class="hint">A new enquiry goes to the responsible person of its business or product, else to the person for its topic, else to the person for everything else. That person gets an email with a link, not the message. The list shows active admins who may open the whole inbox.</p>
    <?php foreach ($topics as $t): ?><?= field_html($t['key'], $t['topic'], 'select', $t['owner'], $err($t['key']), ['options' => $people]) ?><?php endforeach ?>
    <?php if ($topics === []): ?><p class="hint">Topics are the choices of the first dropdown in your contact form. There are none yet.</p><?php endif ?>
    <?= field_html('default_owner', 'Everything else', 'select', $values['default_owner'], $err('default_owner'), ['options' => $people]) ?>
  </div></section>
  <section class="panel"><div class="panel-head"><h2>How long enquiries are kept</h2></div><div class="panel-body fields">
    <?= field_html('retention_months', 'Delete enquiries this many months after their last activity', 'number', $values['retention_months'], $err('retention_months'), ['min' => 0, 'max' => ENQUIRY_RETENTION_MAX, 'hint' => '6 to 84 months, or 0 to keep them until you delete them. Replies and notes are deleted too. An enquiry with a follow-up date still to come is kept, and confidential concerns are never deleted automatically. Use the period your privacy notice gives.']) ?>
    <?php if ($expired > 0): ?><p class="notice warn"><?= e(pluralise($expired, 'enquiry is', 'enquiries are')) ?> past the saved limit and will be deleted tonight.</p><?php endif ?>
  </div></section>
  <?php endif ?>
  <section class="panel"><div class="panel-head"><h2>Enquiry buttons</h2></div><div class="panel-body fields">
    <?= field_html('page_id', 'Page with the enquiry form', 'select', $values['page_id'], $err('page_id'), ['options' => ['' => 'The first page with a contact form'] + $pages, 'hint' => 'Buttons of businesses and products without an approved website open this page, with the record filled in.']) ?>
    <?php if ($found === ''): ?><p class="notice warn">No published page has a contact form, so enquiry buttons are hidden.</p><?php endif ?>
  </div></section>
  <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save settings</button></div>
</form>
