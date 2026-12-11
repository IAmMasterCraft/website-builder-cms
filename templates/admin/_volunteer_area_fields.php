<?php /** @var array $values @var array $errors @var string $prefix */
$v = static fn (string $k): string => is_scalar($values[$k] ?? null) ? (string) $values[$k] : '';
?>
<?= field_html('name', 'Name', 'text', $v('name'), $errors['name'] ?? null, ['required' => true, 'max' => 120, 'prefix' => $prefix]) ?>
<?= field_html('description', 'Description', 'textarea', $v('description'), $errors['description'] ?? null, ['rows' => 3, 'max' => 1000, 'prefix' => $prefix, 'hint' => 'Shown to members when they apply: what volunteers do in this area.']) ?>
<?= field_html('sort', 'Order', 'number', $v('sort') !== '' ? $v('sort') : '0', $errors['sort'] ?? null, ['prefix' => $prefix, 'hint' => 'Lower numbers come first.']) ?>
<?= field_html('is_open', 'Open for applications', 'checkbox', $v('is_open') === '1' ? '1' : '0', null, ['prefix' => $prefix, 'hint' => 'Closed areas stay in the lists and the export, but members cannot apply for them.']) ?>
