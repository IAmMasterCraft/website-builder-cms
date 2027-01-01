<?php /** @var ?array $form @var array $values @var array $questions @var array $errors */
$v = static fn (string $k): string => (string) ($values[$k] ?? '');
$f = static fn (string $k, string $label, string $type = 'text', array $o = []): string => field_html($k, $label, $type, $v($k), $errors[$k] ?? null, $o);
$action = '/admin/forms' . ($form !== null ? '/' . (int) $form['id'] : '');
$contact = (string) setting('contact.email', '');
?>
<div class="page-head"><div><p class="crumbs"><a href="/admin/forms">Forms</a> /</p><h1><?= $form !== null ? e($form['title']) : 'New form' ?></h1></div>
  <?php if ($form !== null): ?><div class="actions"><a class="btn ghost" href="<?= $action ?>/answers"><?= icon('inbox') ?> Answers</a><a class="btn ghost" href="<?= e(form_url($form)) ?>" target="_blank" rel="noopener"><?= icon('external') ?> Open the form</a></div><?php endif ?></div>
<?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?><span><?= e($errors['questions'] ?? 'Nothing is saved yet. Please fix the highlighted fields.') ?></span></div><?php endif ?>
<form method="post" action="<?= $action ?>" novalidate>
  <?= csrf_field() ?>
  <div class="form-layout">
    <div class="stack">
      <section class="panel"><div class="panel-body fields">
        <?= $f('title', 'Title', 'text', ['max' => 160, 'required' => true]) ?>
        <?= $f('intro', 'Introduction', 'textarea', ['max' => 2000, 'rows' => 3, 'hint' => 'Shown above the questions: what the form is for, and how long it takes.']) ?>
      </div></section>
      <section class="panel" aria-labelledby="fq-title"><div class="panel-head"><h2 id="fq-title">Questions</h2></div>
        <div class="panel-body form-q-list" data-form-rows data-max="<?= FORM_MAX_FIELDS ?>">
          <?php $n = 0; foreach ($questions as $i => $q): $n++; ?><?= view('admin/form_question_row', ['i' => (string) $i, 'n' => $n, 'q' => $q, 'errors' => $errors]) ?><?php endforeach ?>
          <noscript><?php for ($s = 1, $spare = 0; $spare < 3; $s++): if (isset($questions['s' . $s])) { continue; /* still holds a row sent a moment ago */ } $spare++; ?><?= view('admin/form_question_row', ['i' => 's' . $s, 'n' => $n + $spare, 'q' => [], 'errors' => []]) ?><?php endfor ?><p class="hint">Rows left empty are ignored. Save the form to get three more.</p></noscript>
        </div>
        <div class="panel-body form-q-add" data-form-add-wrap hidden><button class="btn" type="button" data-form-add><?= icon('plus') ?> Add a question</button><p class="sr-only" role="status" data-form-status></p></div>
        <template data-form-template><?= view('admin/form_question_row', ['i' => 'new__N__', 'n' => 0, 'q' => [], 'errors' => []]) ?></template>
      </section>
      <section class="panel"><div class="panel-head"><h2>Words around the form</h2></div><div class="panel-body fields">
        <?= $f('submit_label', 'Button text', 'text', ['max' => 40, 'placeholder' => 'Send']) ?>
        <?= $f('success_message', 'Message after sending', 'textarea', ['max' => 500, 'rows' => 2, 'placeholder' => 'Thank you, your answers have been sent.']) ?>
        <?= $f('privacy_note', 'Note under the button', 'textarea', ['max' => 500, 'rows' => 2, 'hint' => 'Say what you use the answers for, in line with your privacy policy.']) ?>
      </div></section>
    </div>
    <div class="side">
      <section class="panel"><div class="panel-body fields">
        <button class="btn accent" type="submit"><?= icon('check') ?> Save form</button>
        <?= $f('status', 'State', 'select', ['options' => ['open' => 'Open: takes answers', 'closed' => 'Closed']]) ?>
        <?= $f('closes_on', 'Last day for answers', 'date', ['hint' => 'Leave empty to keep it open.']) ?>
        <?= $f('closed_message', 'Message when closed', 'textarea', ['max' => 300, 'rows' => 2, 'placeholder' => 'This form is closed.']) ?>
        <?= $f('access', 'Who may answer', 'select', ['options' => ['public' => 'Everyone', 'members' => 'Members who are logged in']]) ?>
        <?= $f('slug', 'Address', 'text', ['max' => 100, 'hint' => 'The end of /forms/… Leave empty to make it from the title.']) ?>
      </div></section>
      <section class="panel"><div class="panel-head"><h2>Answers</h2></div><div class="panel-body fields">
        <?= $f('notify', 'Email us when an answer arrives', 'checkbox', ['hint' => 'The email links to the answer and does not repeat it.']) ?>
        <?= $f('notify_email', 'Send it to', 'email', ['max' => 190, 'hint' => $contact !== '' ? 'Empty: ' . $contact . '.' : 'Empty: nobody, because Site settings has no contact email yet.']) ?>
        <?= $f('retention_months', 'Keep answers for', 'select', ['options' => FORM_RETENTION_CHOICES, 'hint' => 'Older answers and their files are deleted every night.']) ?>
      </div></section>
    </div>
  </div>
</form>
<?php if ($form !== null): ?>
<form class="panel panel-body" method="post" action="<?= $action ?>/delete" data-confirm="Delete this form with every answer and file sent with it? This cannot be undone.">
  <?= csrf_field() ?><h2>Delete</h2><p class="muted">Removes the form, its answers and their files. Pages that show it simply leave it out.</p>
  <button class="btn danger-ghost small" type="submit"><?= icon('trash') ?> Delete form</button>
</form>
<?php endif ?>
<script type="module" src="<?= e(asset('assets/js/form-editor.js')) ?>"></script>
