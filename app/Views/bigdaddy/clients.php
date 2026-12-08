<?= $this->extend('layouts/bigdaddy') ?>

<?= $this->section('content') ?>
<div class="page-list">
<div class="bd-tool-head">
    <h2 class="bd-tool-title">Clients</h2>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-sm btn-outline-secondary" id="bdLoadNumbers" data-url="<?= site_url('platform/bigdaddy/clients/numbers') ?>">Load numbers (7 days)</button>
        <form method="post" action="<?= site_url('platform/bigdaddy/clients/auto') ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-sm btn-wa">Auto setup from Google and Meta</button>
        </form>
    </div>
</div>
<?php $autoLines = session()->getFlashdata('bd_auto_lines'); ?>
<?php if (is_array($autoLines)): ?>
    <div class="alert alert-info">
        <?php foreach ($autoLines as $line): ?><div><?= esc((string) $line) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>
    <div class="card mb-3">
        <div class="card-header"><strong>Add a client</strong></div>
        <div class="card-body">
            <form method="post" action="<?= site_url('platform/bigdaddy/clients/add') ?>" class="row g-2 align-items-end">
                <?= csrf_field() ?>
                <div class="col-md-6">
                    <label class="form-label small mb-1" for="bd-c-name">Client name</label>
                    <input type="text" class="form-control form-control-sm" id="bd-c-name" name="name" maxlength="100" required>
                </div>
                <div class="col-md-6">
                    <button type="submit" class="btn btn-sm btn-wa">Add client</button>
                </div>
            </form>
            <div class="form-text mt-2">Each client has its own GA4, Search Console, Ads, Merchant, Shopify and other IDs. The Google service account key, Ads developer token and Meta token are shared by all clients.</div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><strong>All clients</strong></div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Client</th><th>Tools connected</th><th>Numbers</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($clients as $client): ?>
                        <tr>
                            <td>
                                <?= esc($client['name']) ?>
                                <?php if ($client['id'] === $activeId): ?><span class="badge text-bg-success ms-1">Selected</span><?php endif; ?>
                            </td>
                            <td><?= (int) $client['connected'] ?> of <?= (int) $total ?></td>
                            <td class="small bd-num-cell" data-id="<?= esc($client['id'], 'attr') ?>"></td>
                            <td class="text-end">
                                <form method="post" action="<?= site_url('platform/bigdaddy/clients/switch') ?>" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= esc($client['id'], 'attr') ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Open</button>
                                </form>
                                <?php if ($client['id'] !== ''): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#bd-crm-<?= esc($client['id'], 'attr') ?>">Remove</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php if ($client['id'] !== ''): ?>
                            <tr class="collapse" id="bd-crm-<?= esc($client['id'], 'attr') ?>">
                                <td colspan="4">
                                    <form method="post" action="<?= site_url('platform/bigdaddy/clients/remove') ?>" class="d-flex align-items-center gap-2">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= esc($client['id'], 'attr') ?>">
                                        <span class="small">Remove this client and clear its saved IDs and tokens? Websites stay in the Websites list.</span>
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Yes, remove</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
