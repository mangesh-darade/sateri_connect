<?= $this->extend('layouts/main') ?>

<?php
$canExport = function_exists('can') && can('ads.export');
$money     = static function (?int $minor, string $currency): string {
    return $minor === null ? '-' : $currency . ' ' . number_format($minor / 100, 2);
};
$exportUrl = static function (string $format) use ($query): string {
    return site_url('ads/reports') . '?' . http_build_query($query + ['export' => $format]);
};
$data     = $result['ok'] ? $result['data'] : ['rows' => [], 'totals' => [], 'currency' => 'INR'];
$currency = (string) $data['currency'];
$split    = $query['breakdown'] !== '';
?>

<?= $this->section('header_actions') ?>
<a href="<?= site_url('ads') ?>" class="btn btn-outline-secondary btn-sm">Back to campaigns</a>
<?php if ($canExport && $result['ok']): ?>
    <a href="<?= esc($exportUrl('csv'), 'attr') ?>" class="btn btn-outline-secondary btn-sm">CSV</a>
    <a href="<?= esc($exportUrl('excel'), 'attr') ?>" class="btn btn-outline-secondary btn-sm">Excel</a>
    <a href="<?= esc($exportUrl('pdf'), 'attr') ?>" target="_blank" rel="noopener" class="btn btn-wa btn-sm">Print / PDF</a>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="page-list" id="adsReportsPage">
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="get" action="<?= site_url('ads/reports') ?>" class="row g-2 align-items-end">
            <div class="col-md-2"><label class="form-label small" for="repFrom">From</label><input type="date" class="form-control form-control-sm" id="repFrom" name="from" value="<?= esc($query['from'], 'attr') ?>"></div>
            <div class="col-md-2"><label class="form-label small" for="repTo">To</label><input type="date" class="form-control form-control-sm" id="repTo" name="to" value="<?= esc($query['to'], 'attr') ?>"></div>
            <div class="col-md-2">
                <label class="form-label small" for="repLevel">Show by</label>
                <select class="form-select form-select-sm" id="repLevel" name="level">
                    <?php foreach (\App\Libraries\AdsReportService::LEVELS as $key => $label): ?>
                        <option value="<?= esc($key, 'attr') ?>"<?= $query['level'] === $key ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small" for="repBreakdown">Breakdown</label>
                <select class="form-select form-select-sm" id="repBreakdown" name="breakdown">
                    <?php foreach (\App\Libraries\AdsReportService::BREAKDOWNS as $key => $label): ?>
                        <option value="<?= esc($key, 'attr') ?>"<?= $query['breakdown'] === $key ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2"><button type="submit" class="btn btn-outline-secondary btn-sm w-100">Show</button></div>
        </form>
        <p class="small text-muted mt-2 mb-0">Numbers come live from Meta (refreshed every 15 minutes by Meta, kept here for one hour). Breakdown numbers are Meta estimates. Reach and frequency are for the whole period and are not added up in the total, because one person can be in several rows.</p>
    </div>
</div>

<?php if (! $result['ok']): ?>
    <div class="alert alert-warning"><?= esc($result['message']) ?></div>
<?php else: ?>
<div class="card">
    <div class="card-header"><h2 class="card-title mb-0"><?= esc(\App\Libraries\AdsReportService::LEVELS[$query['level']]) ?> performance</h2></div>
    <div class="card-body py-3">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th><?= esc(\App\Libraries\AdsReportService::LEVELS[$query['level']]) ?></th>
                        <?php if ($split): ?><th><?= esc(\App\Libraries\AdsReportService::BREAKDOWNS[$query['breakdown']]) ?></th><?php endif; ?>
                        <th class="text-end">Spend</th>
                        <th class="text-end">Impressions</th>
                        <th class="text-end">Reach</th>
                        <th class="text-end">Frequency</th>
                        <th class="text-end">Clicks</th>
                        <th class="text-end">CTR</th>
                        <th class="text-end">CPC</th>
                        <th class="text-end">CPM</th>
                        <th class="text-end">Leads</th>
                        <th class="text-end">Cost per lead</th>
                        <th class="text-end">Chats started</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($data['rows'])): ?>
                    <tr><td colspan="<?= $split ? 13 : 12 ?>" class="text-center text-muted py-4">Meta has no numbers for these dates.</td></tr>
                <?php endif; ?>
                <?php foreach ($data['rows'] as $r): ?>
                    <tr>
                        <td class="fw-medium">
                            <?= esc($r['name'] !== '' ? $r['name'] : '-') ?>
                            <?php if ($query['level'] !== 'campaign' && $r['campaign_name'] !== ''): ?><div class="small text-muted"><?= esc($r['campaign_name']) ?></div><?php endif; ?>
                        </td>
                        <?php if ($split): ?><td class="small"><?= esc($r['segment']) ?></td><?php endif; ?>
                        <td class="text-end"><?= esc($money($r['spend_minor'], $r['currency'])) ?></td>
                        <td class="text-end"><?= number_format($r['impressions']) ?></td>
                        <td class="text-end"><?= number_format($r['reach']) ?></td>
                        <td class="text-end"><?= esc((string) $r['frequency']) ?></td>
                        <td class="text-end"><?= number_format($r['clicks']) ?></td>
                        <td class="text-end"><?= $r['ctr'] === null ? '-' : esc($r['ctr'] . '%') ?></td>
                        <td class="text-end"><?= esc($money($r['cpc_minor'], $r['currency'])) ?></td>
                        <td class="text-end"><?= esc($money($r['cpm_minor'], $r['currency'])) ?></td>
                        <td class="text-end"><?= number_format($r['leads']) ?></td>
                        <td class="text-end"><?= esc($money($r['cpl_minor'], $r['currency'])) ?></td>
                        <td class="text-end"><?= number_format($r['chats']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <?php if (! empty($data['rows'])): ?>
                    <?php $t = $data['totals']; ?>
                    <tfoot>
                        <tr class="fw-semibold">
                            <td>Total</td>
                            <?php if ($split): ?><td></td><?php endif; ?>
                            <td class="text-end"><?= esc($money($t['spend_minor'], $currency)) ?></td>
                            <td class="text-end"><?= number_format($t['impressions']) ?></td>
                            <td class="text-end">-</td>
                            <td class="text-end">-</td>
                            <td class="text-end"><?= number_format($t['clicks']) ?></td>
                            <td class="text-end"><?= $t['ctr'] === null ? '-' : esc($t['ctr'] . '%') ?></td>
                            <td class="text-end"><?= esc($money($t['cpc_minor'], $currency)) ?></td>
                            <td class="text-end"><?= esc($money($t['cpm_minor'], $currency)) ?></td>
                            <td class="text-end"><?= number_format($t['leads']) ?></td>
                            <td class="text-end"><?= esc($money($t['cpl_minor'], $currency)) ?></td>
                            <td class="text-end"><?= number_format($t['chats']) ?></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>
</div>
<?= $this->endSection() ?>
