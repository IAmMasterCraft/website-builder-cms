<?php /** @var array $values @var array $errors @var array $types @var array $chapters @var array $links */ ?>
<p><a href="/account/reports"><?= icon('chevron-left') ?> Reports</a></p>
<section class="dash-card" id="report-form" aria-labelledby="rep-new">
  <div class="dash-card-head"><h2 id="rep-new">Write a report</h2></div>
  <?php if ($errors): ?><div class="flash error" role="alert"><?= icon('alert') ?> Please fix the highlighted fields. If you chose files, choose them again.</div><?php endif ?>
  <form class="form" method="post" action="/account/reports" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <?= view('account/_report_fields', ['values' => $values, 'errors' => $errors, 'types' => $types, 'chapters' => $chapters, 'links' => $links, 'files' => [], 'prefix' => 'rep', 'officer_form' => true]) ?>
    <p class="btn-row"><button class="btn accent" type="submit"><?= icon('send') ?> Send the report</button> <a class="btn ghost" href="/account/reports">Cancel</a></p>
  </form>
</section>
<script type="module" src="<?= e(asset('assets/js/account-rt.js')) ?>"></script>
