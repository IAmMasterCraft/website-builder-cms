<?php /** @var ?array $source @var array $values @var array $errors */
$v = static fn (string $k): string => is_scalar($values[$k] ?? null) ? (string) $values[$k] : '';
$how = $source['confirmed_how'] ?? '';
$action = '/admin/jobs/sources' . ($source !== null ? '/' . (int) $source['id'] : '');
?>
<div class="page-head"><div><p class="crumbs"><a href="/admin/jobs">Jobs</a> / <a href="/admin/jobs/sources">Job sources</a></p><h1><?= e($source === null ? 'Add a job source' : $source['name']) ?></h1></div></div>
<?= form_errors_html($errors) ?>
<form class="panel" method="post" action="<?= e($action) ?>" novalidate><?= csrf_field() ?>
  <div class="panel-body fields">
    <?= field_html('name', 'Name', 'text', $v('name'), $errors['name'] ?? null, ['required' => true, 'max' => 160, 'hint' => 'The employer as visitors should see it.']) ?>
    <?= field_html('role', 'Who publishes this list?', 'select', $v('role') ?: 'employer', null, ['options' => ['employer' => 'The employer itself', 'service' => 'Another website that lists jobs']]) ?>
    <?= field_html('address', 'Link to the job list', 'url', $v('address'), $errors['address'] ?? null, ['required' => true, 'max' => 500, 'hint' => 'Open the employer’s careers page, go to its open jobs and copy the address. Lists on Greenhouse, Lever, Ashby, Workable and SmartRecruiters are read in full.']) ?>
    <?= field_html('employer_site', 'Careers page on the employer’s own website', 'url', $v('employer_site'), $errors['employer_site'] ?? null, ['max' => 500, 'hint' => 'Needed for an employer. If this page links to the job list, the source is confirmed automatically.']) ?>
    <?php if ($how !== ''): ?><p class="notice"><?= $how === 'link' ? 'Confirmed: the employer’s website leads to this list.' : 'Confirmed by an administrator.' ?> Changing the links above means confirming it again.</p>
    <?php endif ?><?= field_html('confirmed', 'I went from the employer’s own website to this job list myself', 'checkbox', $how === 'person' ? '1' : '0', null, ['hint' => 'Until the source is confirmed, all its jobs wait under “Needs checking”.']) ?>
    <?= field_html('places', 'Only jobs in these places', 'text', $v('places'), $errors['places'] ?? null, ['max' => 300, 'placeholder' => 'Nigeria, Lagos, Abuja', 'hint' => 'Separate with commas. Empty: everywhere.']) ?>
    <?= field_html('permission_note', 'Permission', 'text', $v('permission_note'), $errors['permission_note'] ?? null, ['max' => 300, 'hint' => 'Needed for another website: who allowed us to use its list, and when.']) ?>
    <?= field_html('is_active', 'Read this source', 'checkbox', $v('is_active') === '1' ? '1' : '0') ?>
    <div class="form-actions"><button class="btn accent" type="submit"><?= icon('check') ?> Save</button></div>
  </div>
</form>
<?php if ($source !== null): ?>
<form class="panel panel-body" method="post" action="<?= e($action) ?>/delete" data-confirm="Delete this source? Its jobs leave the board."><?= csrf_field() ?><button class="btn danger-ghost" type="submit"><?= icon('trash') ?> Delete this source</button></form>
<?php endif ?>
