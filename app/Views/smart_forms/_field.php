<?php
$type     = (string) ($field['type'] ?? 'text');
$isMobile = $type === 'mobile';
$types    = $isMobile ? ['mobile' => 'Mobile'] : ['name' => 'Name', 'email' => 'Email', 'text' => 'Text', 'select' => 'Dropdown', 'slot' => 'Date & time', 'textarea' => 'Long text', 'number' => 'Number', 'url' => 'Website'];
?>
<div class="row g-2 align-items-end mb-3 sf-field">
    <div class="col-auto pb-2"><span class="sf-field-handle text-muted" style="cursor: move" title="Drag to reorder"><i class="fas fa-grip-vertical"></i></span></div>
    <div class="col-md-3">
        <label class="form-label">Label</label>
        <input class="form-control" name="field_label[<?= esc((string) $i, 'attr') ?>]" value="<?= esc((string) ($field['label'] ?? '')) ?>" required>
    </div>
    <div class="col-md-3">
        <label class="form-label">Type</label>
        <select class="form-select sf-type" name="field_type[<?= esc((string) $i, 'attr') ?>]">
            <?php foreach ($types as $value => $label): ?>
                <option value="<?= $value ?>" <?= $type === $value ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-3">
        <label class="form-label">Key</label>
        <input class="form-control" name="field_key[<?= esc((string) $i, 'attr') ?>]" value="<?= esc((string) ($field['key'] ?? '')) ?>" placeholder="auto">
    </div>
    <div class="col-md-2">
        <input type="hidden" name="field_required[<?= esc((string) $i, 'attr') ?>]" value="0">
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="checkbox" name="field_required[<?= esc((string) $i, 'attr') ?>]" value="1" <?= ! empty($field['required']) ? 'checked' : '' ?>>
            <label class="form-check-label">Required</label>
        </div>
        <?php if (! $isMobile): ?>
            <button type="button" class="btn btn-outline-danger btn-sm sf-remove-field" aria-label="Remove field">&times;</button>
        <?php endif; ?>
    </div>
    <div class="col-md-6 offset-md-1">
        <input class="form-control form-control-sm" name="field_placeholder[<?= esc((string) $i, 'attr') ?>]" maxlength="120" placeholder="Placeholder (hint inside the box)" aria-label="Placeholder" value="<?= esc((string) ($field['placeholder'] ?? '')) ?>">
    </div>
    <div class="col-md-3">
        <select class="form-select form-select-sm" name="field_width[<?= esc((string) $i, 'attr') ?>]" aria-label="Width">
            <option value="full">Full width</option>
            <option value="half" <?= ($field['width'] ?? '') === 'half' ? 'selected' : '' ?>>Half width</option>
        </select>
    </div>
    <div class="col-md-10 offset-md-1 sf-options <?= in_array($type, ['select', 'slot'], true) ? '' : 'd-none' ?>">
        <div class="sf-days mb-2 <?= $type === 'slot' ? '' : 'd-none' ?>">
            <label class="form-label d-block">Open days</label>
            <?php $days = \App\Libraries\SmartFormService::slotDays($field['days'] ?? []); ?>
            <?php foreach ([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $day => $dayName): ?>
                <label class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" name="field_days[<?= esc((string) $i, 'attr') ?>][]" value="<?= $day ?>" <?= in_array($day, $days, true) ? 'checked' : '' ?>>
                    <span class="form-check-label"><?= $dayName ?></span>
                </label>
            <?php endforeach; ?>
            <div class="form-text">Times below are slots in your Settings timezone, for example 10:00 or 2:00 PM.</div>
        </div>
        <label class="form-label sf-options-title"><?= $type === 'slot' ? 'Time slots' : 'Dropdown options' ?></label>
        <input type="hidden" class="sf-options-json" name="field_options[<?= esc((string) $i, 'attr') ?>]">
        <div class="sf-option-list">
            <?php foreach (\App\Libraries\SmartFormService::normalizeOptions($field['options'] ?? []) as $option): ?>
                <?= view('smart_forms/_option', ['option' => $option], ['saveData' => false]) ?>
            <?php endforeach; ?>
        </div>
        <button type="button" class="btn btn-outline-secondary btn-sm sf-add-option">Add option</button>
    </div>
</div>
