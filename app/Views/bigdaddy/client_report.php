<?= $this->extend('layouts/bigdaddy') ?>

<?= $this->section('content') ?>
<div class="page-list">
<div class="bd-tool-head">
    <h2 class="bd-tool-title">Client report: <?= esc($clientName) ?></h2>
    <form method="get" action="<?= site_url('platform/bigdaddy/client-report') ?>" class="d-flex align-items-center gap-2">
        <label for="bd-r-days" class="small text-muted mb-0">Period</label>
        <select name="days" id="bd-r-days" class="form-select form-select-sm bd-auto-submit">
            <?php foreach ([7, 14, 30, 90] as $option): ?>
                <option value="<?= $option ?>"<?= $option === $days ? ' selected' : '' ?>>Last <?= $option ?> days</option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<?php foreach ($report['alerts'] as $alert): ?>
    <div class="alert alert-warning"><i class="fas fa-triangle-exclamation me-2"></i><?= esc($alert) ?></div>
<?php endforeach; ?>

<?php if ($report['kpis'] === []): ?>
    <div class="text-muted mb-3">No tool is connected for this client yet. Connect GA4, Search Console, Google Ads or Meta Ads from the menu.</div>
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
        <div class="card-header"><strong>What to do</strong></div>
        <ul class="list-group list-group-flush">
            <?php foreach ($report['insights'] as $insight): ?>
                <li class="list-group-item"><?= esc($insight) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php foreach ($report['notes'] as $note): ?>
    <div class="small text-danger mb-1"><?= esc($note) ?></div>
<?php endforeach; ?>

    <div class="card mt-3">
        <div class="card-header"><strong>Share this report with the client</strong></div>
        <div class="card-body">
            <?php if ($shareUrl !== ''): ?>
                <input type="text" class="form-control form-control-sm font-monospace mb-2" readonly value="<?= esc($shareUrl, 'attr') ?>" id="bd-share-url">
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary bd-copy" data-target="#bd-share-url">Copy link</button>
                    <form method="post" action="<?= site_url('platform/bigdaddy/client-report/share') ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-sm btn-outline-secondary">Make a new link</button>
                    </form>
                    <form method="post" action="<?= site_url('platform/bigdaddy/client-report/share') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="revoke">
                        <button type="submit" class="btn btn-sm btn-outline-danger">Turn link off</button>
                    </form>
                </div>
            <?php else: ?>
                <form method="post" action="<?= site_url('platform/bigdaddy/client-report/share') ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-wa">Make a read only link</button>
                </form>
            <?php endif; ?>
            <?php if ($isClient && $shareUrl !== ''): ?>
                <form method="post" action="<?= site_url('platform/bigdaddy/client-report/share') ?>" class="mt-3">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="portal">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="portal_edit" value="1" id="bd-portal-edit"<?= $portalEdit ? ' checked' : '' ?>>
                        <label class="form-check-label small" for="bd-portal-edit">Let the client list, add and edit its own websites from this link</label>
                    </div>
                    <button type="submit" class="btn btn-sm btn-outline-secondary">Save</button>
                </form>
            <?php endif; ?>
            <div class="form-text mt-2">Anyone with the link sees the numbers, alerts and advice of this client only. No IDs, tokens or settings are shown. If you allow it, they can also list, add and edit this client's websites (name, address, Measurement ID), nothing else. Turn it off any time.</div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header"><strong>Daily alert email</strong></div>
        <div class="card-body">
            <form method="post" action="<?= site_url('platform/bigdaddy/client-report/alert-email') ?>" class="row g-2 align-items-end">
                <?= csrf_field() ?>
                <div class="col-md-8">
                    <label class="form-label small mb-1" for="bd-alert-email">Send alerts of all clients to</label>
                    <input type="email" class="form-control form-control-sm" id="bd-alert-email" name="alert_email" maxlength="150" value="<?= esc($alertEmail, 'attr') ?>">
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-sm btn-wa">Save email</button>
                </div>
            </form>
            <div class="form-text mt-2">The server checks every client once a day (cron: php spark bigdaddy:alerts) and sends one email only when something is wrong.</div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header"><strong>Alert limits for this client</strong></div>
        <div class="card-body">
            <form method="post" action="<?= site_url('platform/bigdaddy/client-report/limits') ?>" class="row g-2 align-items-end">
                <?= csrf_field() ?>
                <div class="col-md-4">
                    <label class="form-label small mb-1" for="bd-l-spend">Alert when ad spend is above (for the period)</label>
                    <input type="number" min="0" step="0.01" class="form-control form-control-sm" id="bd-l-spend" name="max_spend" value="<?= esc((string) $limits['max_spend'], 'attr') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small mb-1" for="bd-l-sessions">Alert when website sessions are below (for the period)</label>
                    <input type="number" min="0" step="1" class="form-control form-control-sm" id="bd-l-sessions" name="min_sessions" value="<?= esc((string) $limits['min_sessions'], 'attr') ?>">
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-sm btn-wa">Save limits</button>
                </div>
            </form>
            <div class="form-text mt-2">Zero means no limit. Limits are checked each time this report is opened.</div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
