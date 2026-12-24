<?= $this->extend('layouts/main') ?>

<?php
use App\Libraries\AdsRuleService;

$canManage = function_exists('can') && can('ads.rules');
$names     = [];
foreach ($campaigns as $c) {
    $names[(string) $c['campaign_id']] = (string) ($c['campaign_name'] ?: $c['campaign_id']);
}
?>

<?= $this->section('header_actions') ?>
<a href="<?= site_url('ads/reports') ?>" class="btn btn-outline-secondary btn-sm">Reports</a>
<?php if ($canManage): ?>
    <button type="button" class="btn btn-wa btn-sm" id="ruleNew">New rule</button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="page-list" id="adsRulesPage" data-base="<?= esc(site_url('ads/rules'), 'attr') ?>">
<div class="alert alert-light border small">
    A rule watches the numbers Meta reports for your campaigns and sends you a notification with a suggestion when a limit is crossed, at most once a day per campaign.
    Rules never pause, edit or change the budget of an ad. Numbers are read every 6 hours by the insights sync, and rules are checked every hour.
</div>

<div class="card mb-3 d-none" id="ruleEditor">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h2 class="card-title mb-0" id="ruleEditorTitle">New rule</h2>
        <button type="button" class="btn btn-outline-secondary btn-sm ms-auto" id="ruleClose">Close</button>
    </div>
    <div class="card-body">
        <form id="ruleForm" class="row g-3" novalidate>
            <input type="hidden" name="id" value="0">
            <div class="col-md-4">
                <label class="form-label" for="ruleName">Rule name *</label>
                <input type="text" class="form-control" id="ruleName" name="name" maxlength="120" placeholder="e.g. Lead cost too high">
                <div class="invalid-feedback"></div>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="ruleCampaign">Campaign</label>
                <select class="form-select" id="ruleCampaign" name="meta_campaign_id">
                    <option value="">Every campaign</option>
                    <?php foreach ($names as $id => $name): ?>
                        <option value="<?= esc($id, 'attr') ?>"><?= esc($name) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="invalid-feedback"></div>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="rulePeriod">Period</label>
                <select class="form-select" id="rulePeriod" name="period_days">
                    <?php foreach (AdsRuleService::PERIODS as $days => $label): ?>
                        <option value="<?= (int) $days ?>"<?= $days === 7 ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="invalid-feedback"></div>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="ruleMetric">When</label>
                <select class="form-select" id="ruleMetric" name="metric">
                    <?php foreach (AdsRuleService::METRICS as $key => $info): ?>
                        <option value="<?= esc($key, 'attr') ?>" data-unit="<?= esc($info[1], 'attr') ?>"><?= esc($info[0]) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="invalid-feedback"></div>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="ruleOperator">Condition</label>
                <select class="form-select" id="ruleOperator" name="operator">
                    <?php foreach (AdsRuleService::OPERATORS as $key => $label): ?>
                        <option value="<?= esc($key, 'attr') ?>"><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="invalid-feedback"></div>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="ruleThreshold">Limit <span class="text-muted small" id="ruleUnit" data-currency="<?= esc($currency, 'attr') ?>">(<?= esc($currency) ?>)</span></label>
                <input type="text" inputmode="decimal" class="form-control" id="ruleThreshold" name="threshold" placeholder="e.g. 200">
                <div class="invalid-feedback"></div>
            </div>
            <div class="col-12 d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-outline-secondary" id="ruleCancel">Cancel</button>
                <button type="submit" class="btn btn-wa" id="ruleSave">Save rule</button>
            </div>
        </form>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header"><h2 class="card-title mb-0">Rules</h2></div>
    <div class="card-body py-3">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Name</th><th>Condition</th><th>Campaign</th><th>Status</th><th>Last alert</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                <?php if ($rules === []): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No rules yet. Example: alert me when the cost per lead of the last 7 days is above 200.</td></tr>
                <?php endif; ?>
                <?php foreach ($rules as $r): ?>
                    <?php
                    $metric = AdsRuleService::METRICS[$r['metric']] ?? [$r['metric'], 'count'];
                    $limit  = $metric[1] === 'money' ? $currency . ' ' . number_format((float) $r['threshold'], 2) : ($metric[1] === 'percent' ? number_format((float) $r['threshold'], 2) . '%' : number_format((float) $r['threshold']));
                    $json   = json_encode([
                        'id' => (int) $r['id'], 'name' => $r['name'], 'metric' => $r['metric'], 'operator' => $r['operator'],
                        'threshold' => (float) $r['threshold'], 'period_days' => (int) $r['period_days'], 'meta_campaign_id' => (string) ($r['meta_campaign_id'] ?? ''),
                    ]);
                    ?>
                    <tr>
                        <td class="fw-medium"><?= esc($r['name']) ?></td>
                        <td class="small"><?= esc($metric[0] . ' (' . strtolower(AdsRuleService::PERIODS[(int) $r['period_days']] ?? '') . ') ' . (AdsRuleService::OPERATORS[$r['operator']] ?? '') . ' ' . $limit) ?></td>
                        <td class="small"><?= esc(! empty($r['meta_campaign_id']) ? ($names[(string) $r['meta_campaign_id']] ?? (string) $r['meta_campaign_id']) : 'Every campaign') ?></td>
                        <td><span class="badge <?= $r['status'] === 'active' ? 'bg-success-subtle text-success-emphasis' : 'bg-light text-dark border' ?>"><?= $r['status'] === 'active' ? 'On' : 'Paused' ?></span></td>
                        <td class="small text-nowrap"><?= ! empty($r['last_triggered_at']) ? esc(format_app_datetime($r['last_triggered_at'])) : '-' ?></td>
                        <td class="text-end text-nowrap">
                            <?php if ($canManage): ?>
                                <button type="button" class="btn btn-outline-secondary btn-sm js-rule-edit" data-rule="<?= esc((string) $json, 'attr') ?>">Edit</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm js-rule-toggle" data-id="<?= (int) $r['id'] ?>"><?= $r['status'] === 'active' ? 'Pause' : 'Turn on' ?></button>
                                <button type="button" class="btn btn-outline-danger btn-sm js-rule-delete" data-id="<?= (int) $r['id'] ?>">Delete</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title mb-0">Recent alerts</h2></div>
    <div class="card-body py-3">
        <?php if ($hits === []): ?>
            <p class="text-muted small mb-0">No alerts yet.</p>
        <?php else: ?>
            <ul class="list-unstyled small mb-0">
                <?php foreach ($hits as $h): ?>
                    <li class="mb-2"><span class="text-muted"><?= esc(format_app_datetime($h['created_at'])) ?> · <?= esc((string) ($h['rule_name'] ?? 'Deleted rule')) ?></span><br><?= esc((string) $h['message']) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/ads-rules.js') ?>"></script>
<?= $this->endSection() ?>
