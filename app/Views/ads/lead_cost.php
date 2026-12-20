<?= $this->extend('layouts/main') ?>

<?= $this->section('header_actions') ?>
<a href="<?= site_url('ads') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i> Ads</a>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="page-list">
    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="get" action="<?= site_url('ads/lead-cost') ?>" class="row g-2 align-items-end">
                <div class="col-auto">
                    <label class="form-label small mb-0">From</label>
                    <input type="date" name="from" class="form-control form-control-sm" value="<?= esc($from) ?>">
                </div>
                <div class="col-auto">
                    <label class="form-label small mb-0">To</label>
                    <input type="date" name="to" class="form-control form-control-sm" value="<?= esc($to) ?>">
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-wa btn-sm">Show</button>
                </div>
            </form>
            <p class="small text-muted mt-2 mb-0">Spend comes from Meta (run <code>php spark ads:insights-sync</code>, every 6 hours). Leads are the contacts that arrived from Facebook / Instagram lead forms. A contact is counted once, for its newest lead. Cost per lead = spend / leads received.</p>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title mb-0">Campaigns</h2></div>
        <div class="card-body py-3">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Campaign</th>
                            <th class="text-end">Spend</th>
                            <th class="text-end">Clicks</th>
                            <th class="text-end">Leads (Meta)</th>
                            <th class="text-end">Leads received</th>
                            <th class="text-end">Cost per lead</th>
                            <th class="text-end">Replied on WhatsApp</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">No data for these dates. Save the ad account in Ad settings and run the insights sync.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td class="fw-medium"><?= esc($r['campaign_name'] ?: $r['campaign_id']) ?></td>
                            <td class="text-end"><?= $r['spend_minor'] > 0 ? esc($r['currency']) . ' ' . number_format($r['spend_minor'] / 100, 2) : '-' ?></td>
                            <td class="text-end"><?= $r['clicks'] > 0 ? (int) $r['clicks'] : '-' ?></td>
                            <td class="text-end"><?= $r['meta_leads'] > 0 ? (int) $r['meta_leads'] : '-' ?></td>
                            <td class="text-end"><?= $r['leads'] > 0 ? (int) $r['leads'] : '-' ?></td>
                            <td class="text-end"><?= $r['cost_per_lead_minor'] !== null ? esc($r['currency']) . ' ' . number_format($r['cost_per_lead_minor'] / 100, 2) : '-' ?></td>
                            <td class="text-end"><?= $r['reply_percent'] !== null ? (int) $r['replied'] . ' (' . (int) $r['reply_percent'] . '%)' : '-' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
