<?php /** The proposal form's fields. @var array $values @var array $errors @var array $files @var ?string $currency @var bool $is_group */
$fv = ['values' => array_map(static fn ($v) => is_scalar($v) ? (string) $v : '', $values), 'errors' => $errors];
?>
<?= view('partials/ffield', ['name' => 'title', 'label' => 'Title', 'required' => true, 'extra' => ' maxlength="200"', 'hint' => 'A short name for the project, for example “Clean water for Ward 4”.'] + $fv) ?>
<?= view('partials/ffield', ['name' => 'problem', 'label' => 'The problem or need', 'type' => 'textarea', 'required' => true, 'extra' => ' maxlength="5000"', 'hint' => 'What is wrong today, and why it matters.'] + $fv) ?>
<div id="place"><?= view('partials/location_field', ['prefix' => 'pl', 'cfg' => proposal_place_config(), 'values' => $values, 'errors' => $errors, 'suggest' => null]) ?></div>
<?php if (!empty($is_group) && feature_on('branches')): ?><p class="hint">The <?= e(chapter_word(false, true)) ?> for this place reviews your proposal.</p><?php endif ?>
<?= view('partials/ffield', ['name' => 'people_affected', 'label' => 'People affected', 'required' => true, 'extra' => ' maxlength="300"', 'hint' => 'Who it would help and roughly how many, for example “about 300 families”.'] + $fv) ?>
<?= view('partials/ffield', ['name' => 'outcomes', 'label' => 'Expected outcomes', 'type' => 'textarea', 'required' => true, 'extra' => ' maxlength="5000"', 'hint' => 'What will be different when the project is done.'] + $fv) ?>
<?= view('partials/ffield', ['name' => 'cost', 'label' => 'Rough cost' . ($currency !== null ? ' (' . $currency . ')' : ''), 'extra' => ' inputmode="decimal" maxlength="20"', 'hint' => 'Optional: a rough figure is fine' . ($currency !== null ? ', in ' . (currency_info($currency)[0] ?? $currency) : ', in the currency of the ' . chapter_word(false, true) . ' that reviews it') . '.'] + $fv) ?>
<?= view('partials/attachments_input', ['files' => $files ?? [], 'error' => $errors['files'] ?? null, 'prefix' => 'prop']) ?>
