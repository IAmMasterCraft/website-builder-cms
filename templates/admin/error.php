<div class="page-head"><div><h1><?= e(\Core\HttpException::reason($status)) ?> <span class="muted tabular">(<?= (int) $status ?>)</span></h1><p><?= e($status === 403 ? 'Your account does not have permission for this area. Ask a super admin if you need access.' : $message) ?></p></div></div>
<p><a class="btn" href="/admin">Back to the overview</a></p>
