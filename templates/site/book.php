<?php /** @var array $services @var array $errors @var array $old @var ?string $sent @var ?array $status @var ?array $location @var string $privacy @var string $today */
$val = static fn (string $k): string => (string) ($old[$k] ?? '');
$err = static fn (string $k): string => isset($errors[$k]) ? '<p class="error" id="bk-' . $k . '-err">' . e($errors[$k]) . '</p>' : '';
$aria = static fn (string $k): string => isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="bk-' . $k . '-err"' : '';
$kind = $val('kind') === 'enquiry' ? 'enquiry' : 'booking';
$input = static function (string $k, string $label, string $type, bool $req, string $auto = '', int $max = 190) use ($val, $err, $aria): string {
    return '<div class="field"><label for="bk-' . $k . '">' . e($label) . ($req ? '' : ' <span class="muted">(optional)</span>') . '</label>'
        . '<input type="' . $type . '" id="bk-' . $k . '" name="' . $k . '" value="' . e($val($k)) . '" maxlength="' . $max . '"' . ($auto !== '' ? ' autocomplete="' . $auto . '"' : '') . ($req ? ' required' : '') . $aria($k) . '>' . $err($k) . '</div>';
}; ?>
<?= view('partials/page_hero', ['heading' => 'Book or ask a question', 'intro' => 'Tell us what you would like and when suits you. We reply by email to confirm a time.', 'crumbs' => ['Book' => null]]) ?>
<section class="section">
  <div class="container join-layout">
    <div>
      <?php if ($sent !== null): ?>
        <div class="flash success" role="status"><?= icon('check') ?><span>Thank you, we have your request. Your reference is <strong class="tabular"><?= e($sent) ?></strong>. We will reply by email; nothing is booked until we confirm it.</span></div>
      <?php endif ?>
      <?php if (isset($errors['form'])): ?><div class="flash error" role="alert"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div><?php elseif ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?><span>Please check the highlighted answers below.</span></div><?php endif ?>
      <form class="form join-form" id="book-form" method="post" action="/book" novalidate>
        <?= csrf_field() ?>
        <?= form_guard_fields('booking') ?>
        <fieldset class="form-section"><legend><span class="step-num" aria-hidden="true">1</span> What you would like</legend>
          <div class="field">
            <fieldset class="choice-row"><legend class="sr-only">Type of request</legend>
              <label class="check-line"><input type="radio" name="kind" value="booking"<?= $kind === 'booking' ? ' checked' : '' ?>> <span>Book a time</span></label>
              <label class="check-line"><input type="radio" name="kind" value="enquiry"<?= $kind === 'enquiry' ? ' checked' : '' ?>> <span>Ask a question</span></label>
            </fieldset>
          </div>
          <?php if ($services): ?>
            <div class="field">
              <label for="bk-service">Service <span class="muted">(optional)</span></label>
              <select id="bk-service" name="service"<?= $aria('service') ?>>
                <option value="">Not sure yet, or something else</option>
                <?php foreach ($services as $sv): $pl = service_price_label($sv); ?>
                  <option value="<?= e($sv['slug']) ?>"<?= $val('service') === $sv['slug'] ? ' selected' : '' ?>><?= e($sv['name'] . ($pl !== '' ? ' (' . $pl . ')' : '')) ?></option>
                <?php endforeach ?>
              </select>
              <?= $err('service') ?>
            </div>
          <?php endif ?>
        </fieldset>
        <fieldset class="form-section"><legend><span class="step-num" aria-hidden="true">2</span> Days that suit you</legend>
          <p class="hint muted" id="bk-days-hint">Give up to three days. Needed for a booking; leave empty for a question.</p>
          <?php for ($i = 1; $i <= 3; $i++): ?>
            <div class="form-row">
              <div class="field">
                <label for="bk-date_<?= $i ?>"><?= $i === 1 ? 'First choice' : ($i === 2 ? 'Second choice' : 'Third choice') ?><?= $i > 1 ? ' <span class="muted">(optional)</span>' : '' ?></label>
                <input type="date" id="bk-date_<?= $i ?>" name="date_<?= $i ?>" min="<?= e($today) ?>" value="<?= e($val('date_' . $i)) ?>"<?= isset($errors['date_' . $i]) ? ' aria-invalid="true" aria-describedby="bk-date_' . $i . '-err"' : ($i === 1 ? ' aria-describedby="bk-days-hint"' : '') ?>>
                <?= $err('date_' . $i) ?>
              </div>
              <div class="field">
                <label for="bk-time_<?= $i ?>">Time of day</label>
                <select id="bk-time_<?= $i ?>" name="time_<?= $i ?>">
                  <?php foreach (BOOKING_TIMES as $k => $label): ?><option value="<?= e($k) ?>"<?= $val('time_' . $i) === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?>
                </select>
              </div>
            </div>
          <?php endfor ?>
        </fieldset>
        <fieldset class="form-section"><legend><span class="step-num" aria-hidden="true">3</span> Your details</legend>
          <div class="form-row"><?= $input('name', 'Your name', 'text', true, 'name', 120) ?><?= $input('email', 'Email', 'email', true, 'email') ?></div>
          <?= $input('phone', 'Phone', 'tel', false, 'tel', 40) ?>
          <div class="field">
            <label for="bk-message">Message <span class="muted">(needed for a question)</span></label>
            <textarea id="bk-message" name="message" rows="5" maxlength="5000"<?= $aria('message') ?>><?= e($val('message')) ?></textarea>
            <?= $err('message') ?>
          </div>
          <div class="field">
            <label class="check-line"><input type="checkbox" id="bk-consent" name="consent" value="1"<?= $val('consent') === '1' ? ' checked' : '' ?><?= $aria('consent') ?> required> <span>You may use my details to answer this request.<?php if ($privacy !== ''): ?> See our <a href="<?= e($privacy) ?>">privacy policy</a>.<?php endif ?></span></label>
            <?= $err('consent') ?>
          </div>
          <div class="field"><label class="check-line"><input type="checkbox" name="send_copy" value="1"<?= $val('send_copy') === '1' ? ' checked' : '' ?>> <span>Email me a copy of my request</span></label></div>
        </fieldset>
        <div class="form-submit">
          <button class="btn accent" type="submit"><?= icon('calendar-check') ?> Send request</button>
          <p class="hint muted">We reply by email, usually within a working day.</p>
        </div>
      </form>
    </div>
    <div class="join-aside">
      <div class="form-card book-aside">
        <h2 class="h3">How it works</h2>
        <ol class="book-steps">
          <li>Send this form with the days that suit you.</li>
          <li>We check the diary and reply by email.</li>
          <li>Once we confirm, you get a calendar file for the time.</li>
        </ol>
        <?php if ($status !== null): ?>
          <p class="hours-status<?= $status['open'] ? ' is-open' : '' ?>"><span class="hours-dot" aria-hidden="true"></span><?= e($status['text']) ?></p>
        <?php endif ?>
        <?php if ($location !== null && $location['phone'] !== ''): ?><p>Rather call? <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) $location['phone'])) ?>"><?= e($location['phone']) ?></a></p><?php endif ?>
      </div>
    </div>
  </div>
</section>
