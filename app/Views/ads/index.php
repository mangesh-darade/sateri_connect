<?= $this->extend('layouts/main') ?>

<?php
$canCreate   = function_exists('can') && can('ads.create');
$canActivate = function_exists('can') && can('ads.activate');
$canSettings = function_exists('can') && can('ads.accounts');
$canApprove  = function_exists('can') && can('ads.approve');
$statusText  = ['pending' => 'Waiting for approval'];
$badges      = ['draft' => 'secondary', 'pending' => 'info', 'approved' => 'primary', 'paused' => 'warning', 'active' => 'success', 'ended' => 'dark', 'rejected' => 'danger', 'error' => 'danger'];
?>

<?= $this->section('header_actions') ?>
<a href="<?= site_url('ads/lead-cost') ?>" class="btn btn-outline-secondary btn-sm me-1"><i class="fas fa-chart-line me-1"></i> Lead cost</a>
<?php if ($canSettings): ?>
    <a href="<?= site_url('ads/settings') ?>" class="btn btn-outline-secondary btn-sm me-1"><i class="fas fa-cog me-1"></i> Ad settings</a>
<?php endif; ?>
<?php if ($canCreate): ?>
    <a href="<?= site_url('ads/builder') ?>" class="btn btn-outline-secondary btn-sm me-1"><i class="fas fa-sliders me-1"></i> Advanced campaign</a>
    <a href="<?= site_url('ads/new') ?>" class="btn btn-wa btn-sm"><i class="fas fa-wand-magic-sparkles me-1"></i> New campaign</a>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="page-list" id="adsListPage" data-currency="<?= esc($currency, 'attr') ?>">

<?php if ($tokenEnds !== '' && strtotime($tokenEnds) < strtotime('+7 days')): ?>
    <div class="alert alert-warning small">The Meta login used for ads <?= strtotime($tokenEnds) < time() ? 'expired on' : 'expires on' ?> <?= esc(date('d M Y', strtotime($tokenEnds))) ?>. <?php if ($canSettings): ?>Open <a href="<?= site_url('ads/settings') ?>">Ad settings</a> and click "Reconnect with Facebook".<?php else: ?>Ask an admin to reconnect it in Ad settings.<?php endif; ?></div>
<?php endif; ?>
<?php if ($mode === 'mock'): ?>
    <div class="alert alert-info small">Test mode is on: campaigns are not sent to Meta and no money is spent. A person with ad settings access can switch to live mode in <strong>Ad settings</strong>.</div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h2 class="card-title mb-0">Campaigns</h2></div>
    <div class="card-body py-3">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Name</th><th>Status</th><th class="text-end">Daily budget</th><th class="text-end">Spent</th><th class="text-end">Chats</th><th class="text-end">Cost per chat</th><?php if ($canActivate || $canCreate): ?><th class="text-end">Actions</th><?php endif; ?></tr></thead>
                <tbody>
                <?php if (empty($campaigns)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No campaigns yet. Click <strong>New campaign</strong> and the AI will build one from your website.</td></tr>
                <?php endif; ?>
                <?php foreach ($campaigns as $c): ?>
                    <?php
                    $chats = (int) $c['conversations'];
                    $spend = (int) $c['spend_minor'];
                    ?>
                    <tr>
                        <td class="fw-medium">
                            <?= esc($c['name']) ?>
                            <?php if ((int) $c['is_mock'] === 1): ?><span class="badge bg-light text-dark border ms-1">Test</span><?php endif; ?>
                            <?php if (! empty($c['last_error'])): ?><div class="small text-danger"><?= esc($c['last_error']) ?></div><?php endif; ?>
                        </td>
                        <td><span class="badge bg-<?= $badges[$c['status']] ?? 'secondary' ?>"><?= esc($statusText[$c['status']] ?? ucfirst($c['status'])) ?></span></td>
                        <td class="text-end"><?= esc($c['currency']) ?> <?= number_format((int) $c['daily_budget_minor'] / 100, 2) ?></td>
                        <td class="text-end"><?= $spend > 0 ? number_format($spend / 100, 2) : '-' ?></td>
                        <td class="text-end"><?= $chats > 0 ? $chats : '-' ?></td>
                        <td class="text-end"><?= $chats > 0 && $spend > 0 ? number_format($spend / 100 / $chats, 2) : '-' ?></td>
                        <?php if ($canActivate || $canCreate): ?>
                        <td class="text-end text-nowrap">
                            <?php if ($canCreate && ($c['builder'] ?? 'simple') === 'advanced'): ?>
                                <a href="<?= site_url('ads/builder/' . (int) $c['id']) ?>" class="btn btn-sm btn-outline-secondary"><?= \App\Libraries\AdsBuilderService::isEditable($c) ? 'Edit' : 'View' ?></a>
                            <?php endif; ?>
                            <?php if ($canCreate): ?>
                                <button type="button" class="btn btn-sm btn-outline-secondary js-ad-duplicate" data-id="<?= (int) $c['id'] ?>" data-name="<?= esc($c['name'], 'attr') ?>">Duplicate</button>
                            <?php endif; ?>
                            <button type="button" class="btn btn-sm btn-outline-secondary js-ad-history" data-id="<?= (int) $c['id'] ?>" data-name="<?= esc($c['name'], 'attr') ?>">History</button>
                            <?php $canSubmit = \App\Libraries\AdsApprovalService::canSubmit($c); ?>
                            <?php if ($approval && $canCreate && $canSubmit): ?>
                                <button type="button" class="btn btn-sm btn-wa js-ad-submit" data-id="<?= (int) $c['id'] ?>" data-name="<?= esc($c['name'], 'attr') ?>">Send for approval</button>
                            <?php endif; ?>
                            <?php if ($canApprove && $c['status'] === 'pending'): ?>
                                <button type="button" class="btn btn-sm btn-outline-danger js-ad-reject" data-id="<?= (int) $c['id'] ?>" data-name="<?= esc($c['name'], 'attr') ?>">Reject</button>
                                <?php if ((int) ($c['submitted_by'] ?? 0) !== $userId): ?>
                                    <button type="button" class="btn btn-sm btn-wa js-ad-approve" data-id="<?= (int) $c['id'] ?>" data-name="<?= esc($c['name'], 'attr') ?>">Approve</button>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($canActivate && (in_array($c['status'], ['approved', 'paused', 'error'], true) || ($c['status'] === 'draft' && ! $approval)) && ! ($approval && $canSubmit)): ?>
                                <button type="button" class="btn btn-sm btn-wa js-ad-launch" data-id="<?= (int) $c['id'] ?>" data-name="<?= esc($c['name'], 'attr') ?>">Review &amp; launch</button>
                            <?php endif; ?>
                            <?php if ($canActivate && $c['status'] === 'active'): ?>
                                <button type="button" class="btn btn-sm btn-outline-secondary js-ad-pause" data-id="<?= (int) $c['id'] ?>" data-name="<?= esc($c['name'], 'attr') ?>">Pause</button>
                            <?php endif; ?>
                            <?php if ($canActivate && (in_array($c['status'], ['active', 'paused'], true) || ($c['status'] === 'rejected' && ! empty($c['meta_campaign_id'])))): ?>
                                <button type="button" class="btn btn-sm btn-outline-danger js-ad-end" data-id="<?= (int) $c['id'] ?>" data-name="<?= esc($c['name'], 'attr') ?>">End</button>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="small text-muted mt-3 mb-0">Spend and chats come from Meta and refresh every 30 minutes once live ads are running.</p>
    </div>
</div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= asset_url('assets/js/ads.js') ?>"></script>
<?= $this->endSection() ?>
