<div class="row g-2 align-items-center mb-1 sf-option">
    <div class="col-auto"><span class="sf-option-handle text-muted" style="cursor: move" title="Drag to reorder"><i class="fas fa-grip-vertical"></i></span></div>
    <div class="col"><input class="form-control form-control-sm sf-option-key" maxlength="100" placeholder="Key (saved)" aria-label="Option key" value="<?= esc((string) ($option['key'] ?? '')) ?>"></div>
    <div class="col"><input class="form-control form-control-sm sf-option-value" maxlength="100" placeholder="Value (shown)" aria-label="Option value" value="<?= esc((string) ($option['value'] ?? '')) ?>"></div>
    <div class="col-auto"><button type="button" class="btn btn-outline-danger btn-sm sf-remove-option" aria-label="Remove option">&times;</button></div>
</div>
