<?php /** @var bool $members_see @var bool $chapters_on */ ?>
<div class="page-head"><div><h1>Report settings</h1><p>Who besides the admins can read reports.</p></div></div>
<form class="panel settings-form" method="post" action="/admin/settings/reports" novalidate>
  <?= csrf_field() ?>
  <div class="panel-body fields">
    <?= field_html('members_see', 'Members can read their ' . chapter_word(false, true) . '’s acknowledged reports', 'checkbox', $members_see ? '1' : '0', null, ['prefix' => 'rs', 'hint' => 'Logged-in members of a ' . chapter_word(false, true) . ' (and of its local ' . chapter_word(true, true) . ') see its acknowledged reports and their files in their account and on the ' . chapter_word(false, true) . ' page. Reports are never public, and reports for the whole organisation stay with the admins.']) ?>
    <?php if (!$chapters_on): ?><p class="hint">The <?= e(chapter_word(true, true)) ?> feature is off, so no report belongs to a <?= e(chapter_word(false, true)) ?> and this setting has no effect yet.</p><?php endif ?>
    <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save settings</button></div>
  </div>
</form>
