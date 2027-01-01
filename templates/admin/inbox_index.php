<?php /** @var array $rows @var array<string,string> $f filters @var int $total @var array $counts @var int $page @var int $per @var bool $pipeline */
$pages = (int) ceil($total / $per);
$keep = array_diff_key($f, ['show' => 1]);
$narrowed = array_filter(array_diff_key($f, ['show' => 1, 'q' => 1]), static fn (string $v): bool => $v !== '') !== []; ?>
<div class="page-head"><div><h1>Inbox</h1><p>Messages sent with the website contact form.</p></div>
  <?php if ($pipeline): ?><div class="actions">
    <?php if ($due > 0): ?><a class="btn ghost" href="/admin/inbox?due=1"><?= icon('clock') ?> Follow-ups due <span class="count tabular"><?= (int) $due ?></span></a><?php endif ?>
    <?php if ($can_export && $total > 0): ?><a class="btn ghost" href="<?= e(url_with('/admin/inbox.csv', $f, [])) ?>"><?= icon('file-down') ?> Export <?= $narrowed || $f['q'] !== '' || $f['show'] !== '' ? 'these' : 'all' ?></a><?php endif ?>
  </div><?php endif ?></div>
<div class="panel">
  <?= tabs_html('/admin/inbox', 'show', $f['show'], ['' => ['All', (int) $counts['total']], 'unread' => ['Unread', (int) $counts['unread']], 'replied' => ['Replied', (int) $counts['replied']]], $keep) ?>
  <form class="toolbar" method="get" action="/admin/inbox" role="search">
    <?php if ($f['show'] !== ''): ?><input type="hidden" name="show" value="<?= e($f['show']) ?>"><?php endif ?>
    <label for="iq" class="sr-only">Search messages</label><input type="search" id="iq" name="q" value="<?= e($f['q']) ?>" placeholder="<?= $pipeline ? 'Name, organisation or text' : 'Name, email or text' ?>" maxlength="100">
    <?php if ($pipeline):
        $select = static function (string $name, string $label, array $options) use ($f): string {
            $html = '<label class="sr-only" for="if-' . $name . '">' . e($label) . '</label><select id="if-' . $name . '" name="' . $name . '">';
            foreach ($options as $v => $l) {
                $html .= '<option value="' . e((string) $v) . '"' . ((string) $v === $f[$name] ? ' selected' : '') . '>' . e((string) $l) . '</option>';
            }
            return $html . '</select>';
        };
        $people = [];
        foreach ($staff as $sid => $u) {
            $people[$sid] = (string) $u['display_name'];
        } ?>
      <?= $select('stage', 'Stage', ['' => 'Any stage', 'open' => 'Not closed'] + ENQUIRY_STAGES) ?>
      <?= $select('owner', 'Responsible person', ['' => 'Anybody’s', 'me' => 'Mine', 'none' => 'Nobody’s'] + $people) ?>
      <?php if ($listings !== []): ?><?= $select('listing', 'Business or product', ['' => 'Any business or product'] + $listings) ?><?php endif ?>
      <?php if ($topics !== []): ?><?= $select('topic', 'Topic', ['' => 'Any topic'] + array_combine($topics, $topics)) ?><?php endif ?>
      <span class="toolbar-dates"><label for="if-from">From</label> <input type="date" id="if-from" name="from" value="<?= e($f['from']) ?>"> <label for="if-to">to</label> <input type="date" id="if-to" name="to" value="<?= e($f['to']) ?>"></span>
      <label class="check"><input type="checkbox" name="due" value="1"<?= $f['due'] === '1' ? ' checked' : '' ?>> Follow-up due</label>
    <?php endif ?>
    <button class="btn small ghost" type="submit"><?= $pipeline ? 'Show' : 'Search' ?></button>
    <?php if ($pipeline && ($narrowed || $f['q'] !== '')): ?><a class="btn small ghost" href="/admin/inbox">Clear</a><?php endif ?>
  </form>
  <ul class="inbox-list">
    <?php if (!$rows): ?><li class="empty-row">No messages here.</li><?php endif ?>
    <?php foreach ($rows as $m):
        $worked = $pipeline && $m['kind'] === 'message';
        $about = $worked ? implode(', ', array_filter([(string) $m['listing_name'], (string) $m['topic']], static fn (string $s): bool => $s !== '')) : '';
        $who = $worked ? ($staff[(int) $m['owner_id']]['display_name'] ?? null) : null;
        $late = $worked && $m['stage'] !== 'closed' && $m['follow_up_on'] !== null && $m['follow_up_on'] <= enquiry_today(); ?>
      <li class="<?= $m['read_at'] === null ? 'unread' : '' ?>">
        <a href="/admin/inbox/<?= (int) $m['id'] ?>">
          <span class="inbox-from"><?php if ($m['read_at'] === null): ?><span class="unread-dot" aria-hidden="true"></span><span class="sr-only">Unread: </span><?php endif ?><?= $m['name'] !== '' ? e($m['name']) : 'Name not given' ?><?php if ($worked && $m['organisation'] !== ''): ?> <span class="muted inbox-org"><?= e($m['organisation']) ?></span><?php endif ?></span>
          <span class="inbox-subject"><?= $m['kind'] === 'concern' ? '<span class="badge warn">Confidential</span> ' : '' ?><?= $worked ? workflow_badge((string) $m['stage'], ENQUIRY_STAGES, ENQUIRY_STAGE_BADGES) . ' ' : '' ?><?= e($m['subject']) ?> <span class="muted">— <?= e(excerpt($m['body'], 90)) ?></span>
            <?php if ($worked): ?><span class="inbox-work muted"><?= e($about !== '' ? $about . ' · ' : '') ?><?= $who !== null ? e($who) : 'Nobody responsible' ?><?php if ($m['follow_up_on'] !== null && $m['stage'] !== 'closed'): ?> · <?= $late ? '<strong class="error-text">Follow-up due ' . e(enquiry_date($m['follow_up_on'])) . '</strong>' : 'Follow up on ' . e(enquiry_date($m['follow_up_on'])) ?><?php endif ?></span><?php endif ?></span>
          <span class="inbox-meta"><?= $m['replied_at'] ? '<span class="badge ok">replied</span> ' : '' ?><time class="tabular" datetime="<?= e(iso_date($m['created_at'])) ?>"><?= e(fmt_date($m['created_at'], 'j M, H:i')) ?></time></span>
        </a>
      </li>
    <?php endforeach ?>
  </ul>
  <?php if ($pages > 1): ?><div class="pager"><span class="tabular">Page <?= (int) $page ?> of <?= $pages ?></span><span class="btn-row">
    <?php if ($page > 1): ?><a class="btn small ghost" href="<?= e(url_with('/admin/inbox', $f, ['page' => $page - 1])) ?>">Previous</a><?php endif ?>
    <?php if ($page < $pages): ?><a class="btn small ghost" href="<?= e(url_with('/admin/inbox', $f, ['page' => $page + 1])) ?>">Next</a><?php endif ?>
  </span></div><?php endif ?>
</div>
<?php if ($pipeline): ?>
<form class="panel panel-body pref-form" method="post" action="/admin/inbox/preferences" id="enquiry-emails">
  <?= csrf_field() ?>
  <?= field_html('enquiry_emails', 'Email me about every new enquiry', 'checkbox', $emails_on ? '1' : '0', null, ['hint' => 'The email has a link, not the message. You always get one when you are the responsible person.']) ?>
  <button class="btn small ghost" type="submit"><?= icon('check') ?> Save</button>
  <p class="hint"><?= $retention > 0 ? 'Enquiries are deleted ' . e(pluralise($retention, 'month')) . ' after their last activity.' : 'Enquiries are kept until you delete them.' ?><?php if (user_can(current_user(), 'super_admin')): ?> Change this in <a href="/admin/settings/enquiries">Enquiry settings</a>.<?php endif ?></p>
</form>
<?php endif ?>
