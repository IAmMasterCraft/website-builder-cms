<?php /** @var array $s @var array $d @var string $h @var array $ctx */
$err = $d['errors'];
$old = $d['old'];
$val = static fn (string $k): string => (string) ($old[$k] ?? '');
$page = $ctx['page'] ?? null;
$concern = ($s['purpose'] ?? 'message') === 'concern';
$field = static function (string $k, string $label, string $type = 'text', bool $req = true, string $auto = '', string $hint = '') use ($err, $val): string {
    $id = 'cf-' . $k;
    $e = $err[$k] ?? null;
    $about = trim(($hint !== '' ? $id . '-hint ' : '') . ($e ? $id . '-err' : ''));
    $about = ($e ? ' aria-invalid="true"' : '') . ($about !== '' ? ' aria-describedby="' . $about . '"' : '');
    $control = $type === 'textarea'
        ? '<textarea id="' . $id . '" name="' . $k . '" rows="5" maxlength="5000"' . ($req ? ' required' : '') . $about . '>' . e($val($k)) . '</textarea>'
        : '<input type="' . $type . '" id="' . $id . '" name="' . $k . '" value="' . e($val($k)) . '" maxlength="190"' . ($auto !== '' ? ' autocomplete="' . $auto . '"' : '') . ($req ? ' required' : '') . $about . '>';
    return '<div class="field"><label for="' . $id . '">' . e($label) . ($req ? '' : ' <span class="muted">(optional)</span>') . '</label>' . $control
        . ($hint !== '' ? '<p class="hint muted" id="' . $id . '-hint">' . nl2br(e($hint)) . '</p>' : '')
        . ($e ? '<p class="error" id="' . $id . '-err">' . e($e) . '</p>' : '') . '</div>';
}; ?>
<div class="container">
  <div class="contact-grid<?= $s['show_form'] ? '' : ' no-form' ?>">
    <div>
      <<?= $h ?> class="<?= e(fit_cls((string) $s['heading'])) ?>"><?= fit_in((string) $s['heading']) ?></<?= $h ?>>
      <?php if ($s['intro'] !== ''): ?><p class="lede"><?= e($s['intro']) ?></p><?php endif ?>
      <?php if ($s['show_details']): ?>
        <ul class="event-facts contact-facts">
          <?php if ($d['address'] !== ''): ?><li><?= icon('pin') ?><div><strong>Address</strong><?= e($d['address']) ?></div></li><?php endif ?>
          <?php if ($d['phone'] !== ''): ?><li><?= icon('phone') ?><div><strong>Phone</strong><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $d['phone'])) ?>"><?= e($d['phone']) ?></a></div></li><?php endif ?>
          <?php if ($d['email'] !== ''): ?><li><?= icon('mail') ?><div><strong>Email</strong><a href="mailto:<?= e($d['email']) ?>"><?= e($d['email']) ?></a></div></li><?php endif ?>
        </ul>
      <?php endif ?>
      <?php if ($d['map_src'] !== ''): ?>
        <div class="embed ratio-4x3 contact-map"><iframe src="<?= e($d['map_src']) ?>" title="Map: <?= e($s['map_query'] !== '' ? $s['map_query'] : $d['address']) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe></div>
      <?php endif ?>
    </div>
    <?php if ($s['show_form']): ?>
      <div class="form-card">
        <?php if ($d['sent']): ?>
          <div class="flash success" role="status"><?= icon('check') ?><span><?= $concern ? 'Thank you. Your concern has reached the people who handle safeguarding.' : e((string) ($s['success_message'] ?? '') !== '' ? (string) $s['success_message'] : 'Thank you, your message has been sent. We will reply by email.') ?></span></div>
        <?php endif ?>
        <?php if (isset($err['form'])): ?><div class="flash error" role="alert"><?= icon('alert') ?><span><?= e($err['form']) ?></span></div>
        <?php elseif ($err && !$concern && (string) ($s['error_message'] ?? '') !== ''): ?><div class="flash error" role="alert"><?= icon('alert') ?><span><?= e((string) $s['error_message']) ?></span></div><?php endif ?>
        <form class="form" method="post" action="/contact" novalidate>
          <?= csrf_field() ?>
          <?= form_guard_fields('contact') ?>
          <input type="hidden" name="return" value="<?= e(request_path()) ?>">
          <?php if ($page): ?><input type="hidden" name="page_id" value="<?= (int) $page['id'] ?>"><?php endif ?>
          <?php if (($ctx['section_id'] ?? '') !== ''): ?><input type="hidden" name="section" value="<?= e((string) $ctx['section_id']) ?>"><?php endif ?>
          <?php if ($concern): ?>
            <input type="hidden" name="purpose" value="concern">
            <?= $field('message', 'What happened', 'textarea') ?>
            <?= $field('subject', 'Where and when, if you know', 'text', false) ?>
            <div class="form-row"><?= $field('name', 'Your name', 'text', false, 'name') ?><?= $field('email', 'Email, if you want a reply', 'email', false, 'email') ?></div>
            <?= $field('phone', 'Phone', 'tel', false, 'tel') ?>
            <p><button class="btn accent" type="submit"><?= icon('shield-check') ?> Send in confidence</button></p>
            <p class="hint muted">Only the people who handle safeguarding read this. You can leave your name and email out, but then we cannot reply to you.</p>
          <?php else: ?>
            <?php
            $lbl = static fn (string $k, string $fallback): string => trim((string) ($s[$k] ?? '')) !== '' ? (string) $s[$k] : $fallback;
            // Optional fields, laid out two to a row in the order the form asks for them.
            $extra = [];
            if (!empty($s['show_phone'])) { $extra[] = $field('phone', $lbl('phone_label', 'Phone'), 'tel', false, 'tel'); }
            if (!empty($s['show_subject'])) { $extra[] = $field('subject', 'Subject', 'text', false); }
            if (!empty($s['show_organisation'])) { $extra[] = $field('organisation', $lbl('organisation_label', 'Organisation'), 'text', false, 'organization'); }
            if (!empty($s['show_role'])) { $extra[] = $field('role', $lbl('role_label', 'Your role'), 'text', false, 'organization-title'); }
            ?>
            <div class="form-row"><?= $field('name', $lbl('name_label', 'Your name'), 'text', true, 'name') ?><?= $field('email', $lbl('email_label', 'Email'), 'email', true, 'email') ?></div>
            <?php foreach (array_chunk($extra, 2) as $pair): ?><div class="form-row"><?= implode('', $pair) ?></div><?php endforeach ?>
            <?php if ($d['listings'] !== []): ?>
              <div class="field"><label for="cf-about"><?= e($lbl('listing_label', 'Business or product')) ?> <span class="muted">(optional)</span></label>
                <select id="cf-about" name="about">
                  <option value="">Choose one</option>
                  <?php foreach ($d['listings'] as $l): ?><option value="<?= e($l['slug']) ?>"<?= $d['about'] !== null && $l['slug'] === $d['about']['slug'] ? ' selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach ?>
                </select></div>
            <?php elseif ($d['about'] !== null): ?>
              <p class="contact-about">About: <strong><?= e($d['about']['name']) ?></strong><input type="hidden" name="about" value="<?= e($d['about']['slug']) ?>"></p>
            <?php endif ?>
            <?php foreach ($d['questions'] as $qi => $q):
                $qk = 'q' . $qi; $qid = 'cf-' . $qk; $qe = $err[$qk] ?? null;
                $chosen = \Sections\Contact::preselect($q, $val($qk), (string) $d['interest']); ?>
              <div class="field"><label for="<?= $qid ?>"><?= e($q['label']) ?><?= $q['required'] ? '' : ' <span class="muted">(optional)</span>' ?></label>
                <select id="<?= $qid ?>" name="<?= $qk ?>"<?= $q['required'] ? ' required' : '' ?><?= $qe ? ' aria-invalid="true" aria-describedby="' . $qid . '-err"' : '' ?>>
                  <option value="">Choose one</option>
                  <?php foreach ($q['options'] as $o): ?><option<?= $o['label'] === $chosen ? ' selected' : '' ?>><?= e($o['label']) ?></option><?php endforeach ?>
                </select>
                <?php if ($qe): ?><p class="error" id="<?= $qid ?>-err"><?= e($qe) ?></p><?php endif ?>
              </div>
            <?php endforeach ?>
            <?= $field('message', $lbl('message_label', 'Message'), 'textarea', true, '', trim((string) ($s['message_hint'] ?? ''))) ?>
            <?php if (!empty($s['show_copy'])): ?><div class="field"><label class="check-line"><input type="checkbox" id="cf-send_copy" name="send_copy" value="1"<?= $val('send_copy') === '1' ? ' checked' : '' ?>> <span>Email me a confirmation that you received my message</span></label></div><?php endif ?>
            <p><button class="btn accent" type="submit"><?= icon('mail') ?> <?= e($lbl('submit_label', 'Send message')) ?></button></p>
            <?php
            $note = e($lbl('privacy_note', ''));
            $words = trim((string) ($s['privacy_link_text'] ?? ''));
            $href = safe_url((string) ($s['privacy_url'] ?? ''));
            if ($words !== '' && $href !== '' && str_contains($note, e($words))) {
                $note = preg_replace('/' . preg_quote(e($words), '/') . '/', '<a href="' . e($href) . '">' . e($words) . '</a>', $note, 1);
            }
            ?>
            <?php if ($note !== ''): ?><p class="hint muted"><?= $note ?></p><?php endif ?>
          <?php endif ?>
        </form>
      </div>
    <?php endif ?>
  </div>
</div>
