<?php /** @var array $form @var array $entry @var array $files attachments by media id */
$list = '/admin/forms/' . (int) $form['id'] . '/answers';
$base = $list . '/' . (int) $entry['id'];
$email = form_entry_email($entry);
?>
<div class="page-head"><div><p class="crumbs"><a href="/admin/forms">Forms</a> / <a href="<?= $list ?>"><?= e($form['title']) ?></a> /</p><h1>Answer <?= (int) $entry['id'] ?></h1>
    <?= meta_html(['<time datetime="' . e(iso_date($entry['created_at'])) . '">' . e(fmt_datetime($entry['created_at'])) . '</time>', $entry['display_name'] !== null ? 'Logged in as ' . e($entry['display_name']) : ''], 'meta-row', 'p') ?></div>
  <div class="actions">
    <?php if ($email !== ''): ?><a class="btn ghost" href="<?= e(mailto_url($email)) ?>"><?= icon('mail') ?> Write an email</a><?php endif ?>
    <?php if ($entry['read_at'] === null): ?>
      <form method="post" action="<?= $base ?>/read" data-auto-read><?= csrf_field() ?><button class="btn ghost" type="submit"><?= icon('check') ?> Mark as read</button></form>
    <?php else: ?>
      <form method="post" action="<?= $base ?>/read"><?= csrf_field() ?><input type="hidden" name="unread" value="1"><button class="btn ghost" type="submit">Mark as unread</button></form>
    <?php endif ?>
    <form method="post" action="<?= $base ?>/delete" data-confirm="Delete this answer and its files? This cannot be undone."><?= csrf_field() ?><button class="btn danger-ghost" type="submit"><?= icon('trash') ?> Delete</button></form>
  </div>
</div>
<section class="panel"><div class="panel-body"><dl class="form-answers">
  <?php foreach (form_entry_answers($entry) as $a): $file = $files[(int) ($a['media'] ?? 0)] ?? null; ?>
    <div><dt><?= e($a['label']) ?></dt>
      <dd><?php if (($a['type'] ?? '') === 'file'): ?><?= $file !== null ? '<a href="' . e(attachment_url($file)) . '">' . e($a['value']) . '</a> <span class="muted">' . e(attachment_meta($file)) . '</span>' : e($a['value']) . ' <span class="muted">(no longer stored)</span>' ?>
        <?php elseif (is_array($a['value'])): ?><ul><?php foreach ($a['value'] as $x): ?><li><?= e((string) $x) ?></li><?php endforeach ?></ul>
        <?php else: ?><?= nl2br(e(form_answer_text($a))) ?><?php endif ?></dd></div>
  <?php endforeach ?>
</dl></div></section>
