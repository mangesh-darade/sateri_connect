<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= esc($found ? $clientName . ' report' : 'Report not found') ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.5.2/css/all.min.css">
    <link rel="stylesheet" href="<?= asset_url('assets/css/bigdaddy.css') ?>">
</head>
<body class="bg-light">
<div class="container py-4" style="max-width: 900px;">
<?php if (! $found): ?>
    <div class="alert alert-warning">This report link is not valid or has been turned off.</div>
<?php else: ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h2 class="h4 mb-0"><?= esc($clientName) ?>: marketing report</h2>
        <div class="btn-group btn-group-sm" role="group" aria-label="Period">
            <?php foreach ([7, 14, 30, 90] as $option): ?>
                <a href="<?= site_url('client-view/' . $token) ?>?days=<?= $option ?>" class="btn btn-outline-secondary<?= $option === $days ? ' active' : '' ?>"><?= $option ?> days</a>
            <?php endforeach; ?>
        </div>
    </div>

    <?php foreach ($report['alerts'] as $alert): ?>
        <div class="alert alert-warning"><i class="fas fa-triangle-exclamation me-2"></i><?= esc($alert) ?></div>
    <?php endforeach; ?>

    <?php if ($report['kpis'] === []): ?>
        <div class="text-muted mb-3">No numbers are available yet.</div>
    <?php else: ?>
        <div class="bd-kpi-grid mb-3">
            <?php foreach ($report['kpis'] as $kpi): ?>
                <div class="bd-kpi">
                    <div class="bd-kpi-label"><?= esc($kpi[0]) ?></div>
                    <div class="bd-kpi-value"><?= esc($kpi[1]) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($report['insights'] !== []): ?>
        <div class="card mb-3">
            <div class="card-header"><strong>What we suggest</strong></div>
            <ul class="list-group list-group-flush">
                <?php foreach ($report['insights'] as $insight): ?>
                    <li class="list-group-item"><?= esc($insight) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
    <?php if ($canEdit): ?>
        <div class="card mb-3">
            <div class="card-header"><strong>Your websites</strong></div>
            <div class="card-body">
                <?php if (session()->getFlashdata('error')): ?><div class="alert alert-danger py-2"><?= esc(session()->getFlashdata('error')) ?></div><?php endif; ?>
                <?php if (session()->getFlashdata('success')): ?><div class="alert alert-success py-2"><?= esc(session()->getFlashdata('success')) ?></div><?php endif; ?>
                <?php foreach ($websites as $site): ?>
                    <form method="post" action="<?= site_url('client-view/' . $token . '/website/edit') ?>" class="row g-2 align-items-end mb-2">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= esc($site['id'], 'attr') ?>">
                        <div class="col-md-3"><input type="text" class="form-control form-control-sm" name="name" maxlength="100" value="<?= esc($site['name'], 'attr') ?>" aria-label="Website name"></div>
                        <div class="col-md-4"><input type="text" class="form-control form-control-sm" name="url" maxlength="200" value="<?= esc($site['url'], 'attr') ?>" aria-label="Website address"></div>
                        <div class="col-md-3"><input type="text" class="form-control form-control-sm" name="measurement_id" maxlength="30" value="<?= esc($site['measurement_id'], 'attr') ?>" placeholder="G-XXXXXXXXXX" aria-label="Measurement ID"></div>
                        <div class="col-md-2"><button type="submit" class="btn btn-sm btn-outline-secondary w-100">Save</button></div>
                    </form>
                <?php endforeach; ?>
                <?php if ($websites === []): ?><div class="text-muted small mb-2">No websites yet.</div><?php endif; ?>
                <hr>
                <form method="post" action="<?= site_url('client-view/' . $token . '/website/add') ?>" class="row g-2 align-items-end">
                    <?= csrf_field() ?>
                    <div class="col-md-3"><input type="text" class="form-control form-control-sm" name="name" maxlength="100" placeholder="Website name" required aria-label="Website name"></div>
                    <div class="col-md-4"><input type="text" class="form-control form-control-sm" name="url" maxlength="200" placeholder="https://www.example.com" required aria-label="Website address"></div>
                    <div class="col-md-3"><input type="text" class="form-control form-control-sm" name="measurement_id" maxlength="30" placeholder="G-XXXXXXXXXX (optional)" aria-label="Measurement ID"></div>
                    <div class="col-md-2"><button type="submit" class="btn btn-sm btn-wa w-100">Add</button></div>
                </form>
            </div>
        </div>
    <?php endif; ?>
    <div class="small text-muted">Numbers are refreshed every 15 minutes.</div>
<?php endif; ?>
</div>
</body>
</html>
