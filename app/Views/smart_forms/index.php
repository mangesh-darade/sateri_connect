<?= $this->extend('layouts/main') ?>

<?= $this->section('header_actions') ?>
<?php if (function_exists('can') && can('settings.edit')): ?>
    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="collapse" data-bs-target="#sfCaptcha" aria-controls="sfCaptcha"><i class="fas fa-shield-alt me-1"></i> reCAPTCHA</button>
<?php endif; ?>
<?php if (function_exists('can') && can('contacts.import') && can('contacts.create')): ?>
    <form method="post" action="<?= site_url('smart-forms/import') ?>" enctype="multipart/form-data" class="d-inline">
        <?= csrf_field() ?>
        <label class="btn btn-outline-secondary btn-sm mb-0"><i class="fas fa-file-import me-1"></i> Import
            <input type="file" name="form_file" accept=".json" class="d-none" id="sfImportFile">
        </label>
    </form>
<?php endif; ?>
<?php if (function_exists('can') && can('contacts.create')): ?>
    <a href="<?= site_url('smart-forms/create') ?>" class="btn btn-wa btn-sm"><i class="fas fa-plus me-1"></i> New form</a>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$canExport = function_exists('can') && can('contacts.export');
$canDelete = function_exists('can') && can('contacts.delete');
?>
<div class="page-list">
    <div class="page-hint">
        <i class="fas fa-info-circle" aria-hidden="true"></i>
        <span>Share a link. When someone submits, their mobile is saved as a contact and any <strong>New form response</strong> workflow runs. A new contact also gets WhatsApp opt-in. A contact already saved is not changed; only its empty details are filled. Every public form asks visitors to tick Google’s “I’m not a robot” box.</span>
    </div>
    <?php if (function_exists('can') && can('settings.edit')): ?>
    <div class="collapse <?= $captchaReady ? '' : 'show' ?>" id="sfCaptcha">
        <div class="card">
            <div class="card-header"><h2 class="card-title mb-0">Google reCAPTCHA</h2></div>
            <div class="card-body">
                <p class="text-muted small">Forms accept no answers until both keys are saved. Use the checkbox type (reCAPTCHA v2, “I’m not a robot”) from the <a href="https://www.google.com/recaptcha/admin" target="_blank" rel="noopener">Google reCAPTCHA admin</a> and add your site’s domain there.</p>
                <form method="post" action="<?= site_url('smart-forms/captcha') ?>" class="row g-3">
                    <?= csrf_field() ?>
                    <div class="col-md-6">
                        <label class="form-label" for="recaptchaSite">Site key</label>
                        <input class="form-control" id="recaptchaSite" name="recaptcha_site_key" value="<?= esc($captchaSiteKey) ?>" autocomplete="off" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="recaptchaSecret">Secret key</label>
                        <input class="form-control" id="recaptchaSecret" name="recaptcha_secret_key" type="password" autocomplete="new-password" placeholder="<?= $captchaReady ? 'Saved. Paste a new key to replace it.' : '' ?>" <?= $captchaReady ? '' : 'required' ?>>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-wa btn-sm" type="submit">Save captcha</button>
                        <?php if ($captchaReady): ?>
                            <span class="text-success small ms-2">Checkbox is on.</span>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <h2 class="card-title mb-0 me-auto">Smart Forms</h2>
            <div class="d-none" id="sfBulkBar">
            <div class="d-flex align-items-center gap-2">
                <span class="small text-muted" id="sfBulkCount"></span>
                <?php if ($canExport): ?>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="sfBulkExport" data-url="<?= site_url('smart-forms/export') ?>"><i class="fas fa-file-export me-1"></i> Export</button>
                <?php endif; ?>
                <?php if ($canDelete): ?>
                    <button type="button" class="btn btn-outline-danger btn-sm" id="sfBulkDelete"><i class="fas fa-trash me-1"></i> Delete</button>
                <?php endif; ?>
            </div>
            </div>
        </div>
        <div class="card-body p-0">
            <?php if (empty($hasForms)): ?>
                <div class="page-hint m-3">No forms yet. Click <strong>New form</strong> to make one.</div>
            <?php else: ?>
                <div class="table-responsive p-3">
                    <table class="table table-hover align-middle mb-0 w-100" id="smartFormsTable"
                           data-url="<?= site_url('smart-forms/data') ?>"
                           data-can-export="<?= $canExport ? 1 : 0 ?>"
                           data-can-delete="<?= $canDelete ? 1 : 0 ?>">
                        <thead>
                            <tr>
                                <th class="dt-check-col align-middle"><input type="checkbox" class="form-check-input" id="sfCheckAll" aria-label="Select all forms"></th>
                                <th>Name</th>
                                <th>Status</th>
                                <th>Responses</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <form method="post" action="<?= site_url('smart-forms/delete') ?>" id="sfDeleteForm" class="d-none">
        <?= csrf_field() ?>
        <input type="hidden" name="ids" value="">
    </form>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/smart-forms-list.js') ?>?v=<?= @filemtime(FCPATH . 'assets/js/smart-forms-list.js') ?>"></script>
<?= $this->endSection() ?>
