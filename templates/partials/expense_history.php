<?php /** H6: a claim's history. @var list<array> $history (owner view: 'by'; admin view: actor_name) @var bool $admin */
$admin ??= false;
$words = ['submitted' => 'Sent', 'queried' => 'Question asked', 'approved' => 'Approved', 'paid' => 'Paid', 'declined' => 'Declined', 'withdrawn' => 'Withdrawn'];
$label = static function (array $h) use ($words): string {
    if ($h['status_from'] === $h['status_to']) {
        return 'Updated';
    }
    return $h['status_from'] === 'queried' && $h['status_to'] === 'submitted' ? 'Answered and sent back' : ($words[$h['status_to']] ?? (string) $h['status_to']);
};
?>
<ol class="<?= $admin ? 'booking-history' : 'history-list' ?>">
  <?php foreach ($history as $h): ?>
    <li><<?= $admin ? 'p' : 'span' ?>><strong><?= e($label($h)) ?></strong> <span class="muted"><time datetime="<?= e(iso_date((string) $h['created_at'])) ?>"><?= e(fmt_datetime((string) $h['created_at'])) ?></time>, <?= e($admin ? (string) ($h['actor_name'] ?? 'former account') : (string) $h['by']) ?></span></<?= $admin ? 'p' : 'span' ?>>
      <?php if ((string) $h['note'] !== ''): ?><?= $admin ? '<p class="message-body">' : '<br><span class="message-body">' ?><?= nl2br(e((string) $h['note']), false) ?><?= $admin ? '</p>' : '</span>' ?><?php endif ?></li>
  <?php endforeach ?>
</ol>
