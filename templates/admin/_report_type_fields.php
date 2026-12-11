<?php /** @var array $values @var array $errors */
$v = static fn (string $k): string => is_scalar($values[$k] ?? null) ? (string) $values[$k] : '';
?>
<?= field_html('name', 'Name', 'text', $v('name'), $errors['name'] ?? null, ['required' => true, 'max' => 120, 'prefix' => 'rtp']) ?>
<?= field_html('sort', 'Order', 'number', $v('sort') !== '' ? $v('sort') : '0', $errors['sort'] ?? null, ['prefix' => 'rtp', 'hint' => 'Lower numbers come first.']) ?>
<?= field_html('is_active', 'Offered for new reports', 'checkbox', $v('is_active') === '1' ? '1' : '0', null, ['prefix' => 'rtp', 'hint' => 'Retired types stay on the reports that use them.']) ?>
