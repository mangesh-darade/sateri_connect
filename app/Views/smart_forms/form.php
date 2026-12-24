<?= $this->extend('layouts/main') ?>

<?= $this->section('header_actions') ?>
<a href="<?= site_url('smart-forms') ?>" class="btn btn-outline-secondary btn-sm">Back</a>
<?php if (! empty($form['id']) && function_exists('can') && can('contacts.export')): ?>
    <a href="<?= site_url('smart-forms/' . (int) $form['id'] . '/export') ?>" class="btn btn-outline-secondary btn-sm">Export form</a>
    <a href="<?= site_url('smart-forms/' . (int) $form['id'] . '/responses-export') ?>" class="btn btn-outline-secondary btn-sm">Export responses</a>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$id = (int) ($form['id'] ?? 0);
$action = $id > 0 ? site_url('smart-forms/' . $id) : site_url('smart-forms');
$share = $id > 0 ? \App\Libraries\SmartFormService::publicUrl((string) ($form['slug'] ?? '')) : '';
// After a validation error, show the fields as they were typed, not as last saved.
$typed = old('field_label', null, false);
if (is_array($typed)) {
    $types  = (array) old('field_type', [], false);
    $keys   = (array) old('field_key', [], false);
    $req    = (array) old('field_required', [], false);
    $values = (array) old('field_options', [], false);
    $fields = [];
    foreach ($typed as $i => $label) {
        $fields[] = [
            'label'    => $label,
            'type'     => $types[$i] ?? 'text',
            'key'      => $keys[$i] ?? '',
            'required' => ($req[$i] ?? '') === '1',
            'options'  => \App\Libraries\SmartFormService::normalizeOptions($values[$i] ?? ''),
            'placeholder' => ((array) old('field_placeholder', [], false))[$i] ?? '',
            'width'    => ((array) old('field_width', [], false))[$i] ?? '',
        ];
    }
}
?>
<div class="page-list">
    <div class="card">
        <div class="card-header"><h2 class="card-title mb-0"><?= $id > 0 ? 'Edit form' : 'New form' ?></h2></div>
        <div class="card-body">
            <form method="post" action="<?= esc($action) ?>">
                <?= csrf_field() ?>
                <div class="row g-3">
                    <?php if ($id === 0): ?>
                        <div class="col-md-3">
                            <label class="form-label" for="sfTemplate">Start from</label>
                            <select class="form-select" id="sfTemplate" data-url="<?= site_url('smart-forms/create') ?>">
                                <option value="">Blank form</option>
                                <option value="demo_booking" <?= service('request')->getGet('template') === 'demo_booking' ? 'selected' : '' ?>>Demo booking</option>
                            </select>
                        </div>
                        <div class="col-12 m-0"></div>
                    <?php endif; ?>
                    <div class="col-md-6">
                        <label class="form-label" for="sfName">Name</label>
                        <input class="form-control" id="sfName" name="name" required maxlength="120" value="<?= esc(old('name', $form['name'] ?? '')) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="sfSlug">Link slug</label>
                        <input class="form-control" id="sfSlug" name="slug" maxlength="80" value="<?= esc(old('slug', $form['slug'] ?? '')) ?>" placeholder="auto from name">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="sfStatus">Status</label>
                        <select class="form-select" id="sfStatus" name="status">
                            <?php $status = (string) old('status', $form['status'] ?? 'active'); ?>
                            <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="paused" <?= $status === 'paused' ? 'selected' : '' ?>>Paused</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="sfDesign">Design</label>
                        <select class="form-select" id="sfDesign" name="design">
                            <?php $design = (string) old('design', $form['design'] ?? 'classic'); ?>
                            <?php foreach (\App\Libraries\SmartFormService::DESIGNS as $value => $label): ?>
                                <option value="<?= esc($value) ?>" <?= $design === $value ? 'selected' : '' ?>><?= esc($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-9">
                        <label class="form-label" for="sfThanks">Thank-you message</label>
                        <input class="form-control" id="sfThanks" name="success_message" maxlength="255" value="<?= esc(old('success_message', $form['success_message'] ?? 'Thank you. We have received your details.')) ?>">
                    </div>
                    <?php
                    $settings = \App\Libraries\SmartFormService::normalizeSettings($form['settings'] ?? []);
                    $useColor = is_array($typed) ? old('use_color') !== null : isset($settings['color']);
                    ?>
                    <div class="col-md-6">
                        <label class="form-label" for="sfSubtitle">Text under the title</label>
                        <input class="form-control" id="sfSubtitle" name="subtitle" maxlength="255" value="<?= esc(old('subtitle', $settings['subtitle'] ?? '')) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="sfButton">Button text</label>
                        <input class="form-control" id="sfButton" name="button_text" maxlength="40" placeholder="Submit" value="<?= esc(old('button_text', $settings['button_text'] ?? '')) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="sfColor">Colour</label>
                        <div class="d-flex align-items-center gap-2">
                            <input class="form-control form-control-color" type="color" id="sfColor" name="color" value="<?= esc(old('color', $settings['color'] ?? '#198754')) ?>">
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" id="sfUseColor" name="use_color" value="1" <?= $useColor ? 'checked' : '' ?>>
                                <label class="form-check-label" for="sfUseColor">Use this colour</label>
                            </div>
                        </div>
                    </div>
                </div>

                <h3 class="h6 mt-4">Fields</h3>
                <p class="text-muted small">Drag the grip icon to change the order. Mobile is always required. Extra text fields are saved on the contact as attributes.</p>
                <div id="sfFields">
                    <?php foreach ($fields as $i => $field): ?>
                        <?= view('smart_forms/_field', ['i' => (int) $i, 'field' => $field], ['saveData' => false]) ?>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="sfAddField">Add field</button>
                <template id="sfFieldTpl"><?= view('smart_forms/_field', ['i' => '__i__', 'field' => ['type' => 'text']], ['saveData' => false]) ?></template>
                <template id="sfOptionTpl"><?= view('smart_forms/_option', ['option' => []], ['saveData' => false]) ?></template>

                <h3 class="h6 mt-4">Auto fill from JSON or HTML</h3>
                <p class="text-muted small">Paste an exported form (JSON) or the HTML of any form, then click Fill form. Fields, dropdown values, button text and CSS are picked up.</p>
                <textarea class="form-control font-monospace" id="sfSource" rows="5" aria-label="JSON or HTML" placeholder='{"name": "Demo", "fields": [{"label": "City", "type": "select", "options": ["Pune", "Mumbai"]}]}'></textarea>
                <button type="button" class="btn btn-outline-secondary btn-sm mt-2" id="sfFill">Fill form</button>

                <h3 class="h6 mt-4">Custom CSS</h3>
                <p class="text-muted small">Applied only to the public page of this form. Useful classes: <code>.sf-page</code> (background), <code>.card</code>, <code>.form-label</code>, <code>.form-control</code>, <code>.sf-submit</code> (button).</p>
                <textarea class="form-control font-monospace" id="sfCss" name="custom_css" rows="5" maxlength="10000" aria-label="Custom CSS" placeholder=".sf-submit { border-radius: 30px; }"><?= esc(old('custom_css', $settings['css'] ?? '')) ?></textarea>

                <div class="mt-4">
                    <button class="btn btn-wa" type="submit">Save</button>
                </div>
            </form>
            <?php if ($id > 0 && function_exists('can') && can('contacts.delete')): ?>
                <form method="post" action="<?= site_url('smart-forms/' . $id . '/delete') ?>" class="mt-2">
                    <?= csrf_field() ?>
                    <button class="btn btn-outline-danger btn-sm" type="submit" data-confirm="Delete this form?">Delete</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($share !== ''): ?>
        <div class="card">
            <div class="card-header"><h2 class="card-title mb-0">Share</h2></div>
            <div class="card-body">
                <label class="form-label">Public link</label>
                <input class="form-control" readonly value="<?= esc($share) ?>">
                <label class="form-label mt-3">Embed</label>
                <textarea class="form-control" rows="2" readonly><?= esc('<iframe src="' . $share . '" width="100%" height="640" style="border:0"></iframe>') ?></textarea>
            </div>
        </div>
    <?php endif; ?>

    <?php if (! empty($bookings)): ?>
        <div class="card">
            <div class="card-header"><h2 class="card-title mb-0">Upcoming bookings</h2></div>
            <div class="card-body p-0">
                <table class="table mb-0">
                    <thead><tr><th>Booked time</th><th>Contact</th><th>Answers</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($bookings as $booking): ?>
                        <tr>
                            <td><?= esc(substr((string) $booking['slot_at'], 0, 16)) ?></td>
                            <td>
                                <?php if (! empty($booking['contact_id'])): ?>
                                    <a href="<?= site_url('contacts/' . (int) $booking['contact_id']) ?>">#<?= (int) $booking['contact_id'] ?></a>
                                <?php endif; ?>
                            </td>
                            <td class="small"><?= esc((string) ($booking['payload'] ?? '')) ?></td>
                            <td class="text-end">
                                <?php if (function_exists('can') && can('contacts.edit')): ?>
                                    <form method="post" action="<?= site_url('smart-forms/' . $id . '/bookings/' . (int) $booking['id'] . '/cancel') ?>">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-outline-danger btn-sm" type="submit" data-confirm="Cancel this booking? The time will be open again. The visitor is not informed, and the contact record still shows the old time.">Cancel booking</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($responses !== []): ?>
        <div class="card">
            <div class="card-header"><h2 class="card-title mb-0">Recent responses</h2></div>
            <div class="card-body p-0">
                <table class="table mb-0">
                    <thead><tr><th>When</th><th>Contact</th><th>Answers</th></tr></thead>
                    <tbody>
                    <?php foreach ($responses as $response): ?>
                        <tr>
                            <td><?= esc((string) ($response['created_at'] ?? '')) ?></td>
                            <td>
                                <?php if (! empty($response['contact_id'])): ?>
                                    <a href="<?= site_url('contacts/' . (int) $response['contact_id']) ?>">#<?= (int) $response['contact_id'] ?></a>
                                <?php endif; ?>
                            </td>
                            <td class="small"><?= esc((string) ($response['payload'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.6/Sortable.min.js"></script>
<script src="<?= base_url('assets/js/smart-form-builder.js') ?>?v=<?= @filemtime(FCPATH . 'assets/js/smart-form-builder.js') ?>"></script>
<script src="<?= base_url('assets/js/smart-form-fill.js') ?>?v=<?= @filemtime(FCPATH . 'assets/js/smart-form-fill.js') ?>"></script>
<?= $this->endSection() ?>
