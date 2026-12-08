<?= $this->extend('layouts/bigdaddy') ?>

<?= $this->section('content') ?>
<?php
$pillars     = $pillars ?? [];
$modules     = $modules ?? [];
$connections = $connections ?? [];
$active      = (string) ($active ?? 'all');

$total     = 0;
$connected = 0;
foreach ($pillars as $pillar) {
    foreach ($pillar['modules'] as $module) {
        $total++;
        if ($module['connection'] !== '' && ! empty($connections[$module['connection']]['configured'])) {
            $connected++;
        }
    }
}

// One connection form (fields, Save and Test) for a key from BigDaddyService::modules().
$renderForm = static function (string $key) use ($modules, $connections): void {
    echo view('bigdaddy/_form', ['key' => $key, 'modules' => $modules, 'connections' => $connections]);
};
?>
<div class="page-list">
<div class="bd-tool-head">
    <h2 class="bd-tool-title"><?= esc((string) ($active === 'all' ? 'Main Dashboard' : $pillars[$active]['title'])) ?></h2>
</div>
    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card"><div class="card-body">
                <div class="text-muted small">Sub-modules</div>
                <div class="fs-3 fw-semibold"><?= $total ?></div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card"><div class="card-body">
                <div class="text-muted small">Connected</div>
                <div class="fs-3 fw-semibold"><?= $connected ?> <span class="text-muted fs-6">of <?= $total ?></span></div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card"><div class="card-body">
                <div class="text-muted small">Pillars shown</div>
                <div class="fs-3 fw-semibold"><?= count($pillars) ?></div>
            </div></div>
        </div>
    </div>

    <?php
    $liveTiles = [];
    foreach ($pillars as $pillarForLive) {
        foreach ($pillarForLive['modules'] as $moduleForLive) {
            $liveKey = (string) $moduleForLive['connection'];
            if ($liveKey !== '' && ! empty($connections[$liveKey]['configured'])) {
                $liveTiles[$liveKey] = $moduleForLive['name'];
            }
        }
    }
    ?>
    <?php if ($active !== 'all'): ?>
        <div class="card mb-3" id="bdLive" data-url="<?= site_url('platform/bigdaddy/data') ?>">
            <div class="card-header d-flex align-items-center justify-content-between">
                <strong>Live overview</strong>
                <select class="form-select form-select-sm w-auto" id="bdDays" aria-label="Period">
                    <option value="7">Last 7 days</option>
                    <option value="14">Last 14 days</option>
                    <option value="30">Last 30 days</option>
                    <option value="90">Last 90 days</option>
                </select>
            </div>
            <div class="card-body">
                <?php if ($liveTiles === []): ?>
                    <div class="text-muted small">Connect at least one tool below to see live numbers here.</div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($liveTiles as $liveKey => $liveName): ?>
                            <div class="col-sm-6 col-xl-3 bd-tile" data-module="<?= esc($liveKey, 'attr') ?>">
                                <div class="border rounded p-3 h-100">
                                    <div class="text-muted small"><?= esc($liveName) ?></div>
                                    <div class="bd-tile-body small text-muted">Loading...</div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php foreach ($pillars as $key => $pillar): ?>
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span><i class="fas <?= esc($pillar['icon'], 'attr') ?> me-2"></i><strong><?= esc($pillar['title']) ?></strong></span>
                <?php if ($active === 'all'): ?>
                    <a href="<?= site_url('platform/bigdaddy/' . $key) ?>" class="btn btn-sm btn-outline-secondary">Open pillar</a>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if (! empty($pillar['shared']) && $active !== 'all'): ?>
                    <?php $sharedKey = (string) $pillar['shared']; ?>
                    <div class="border rounded p-3 mb-3">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <strong><?= esc($modules[$sharedKey]['label']) ?></strong>
                            <?php if (! empty($connections[$sharedKey]['configured'])): ?>
                                <span class="badge bg-success">Saved</span>
                            <?php else: ?>
                                <span class="badge bg-light text-dark border">Not set</span>
                            <?php endif; ?>
                        </div>
                        <div class="text-muted small mb-2"><?= esc($modules[$sharedKey]['help']) ?></div>
                        <?php $renderForm($sharedKey); ?>
                    </div>
                <?php endif; ?>

                <div class="row g-3">
                    <?php foreach ($pillar['modules'] as $module): ?>
                        <?php
                        $connKey = (string) $module['connection'];
                        $hasForm = $connKey !== '' && isset($modules[$connKey]);
                        $isOn    = $hasForm && ! empty($connections[$connKey]['configured']);
                        ?>
                        <div class="<?= ($hasForm && $active !== 'all') ? 'col-md-6' : 'col-sm-6 col-lg-4 col-xl-3' ?>">
                            <div class="border rounded p-3 h-100">
                                <div class="d-flex align-items-center mb-1">
                                    <i class="<?= esc($module['icon'], 'attr') ?> me-2 text-muted"></i>
                                    <strong><?= esc($module['name']) ?></strong>
                                    <span class="ms-auto">
                                        <?php if ($isOn): ?>
                                            <span class="badge bg-success">Saved</span>
                                        <?php elseif ($hasForm): ?>
                                            <span class="badge bg-light text-dark border">Not set</span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-dark border">Coming soon</span>
                                        <?php endif; ?>
                                    </span>
                                </div>
                                <div class="text-muted small mb-2"><?= esc($module['note']) ?></div>
                                <?php if ($hasForm && $active !== 'all'): ?>
                                    <div class="text-muted small mb-2"><?= esc($modules[$connKey]['help']) ?></div>
                                    <?php $renderForm($connKey); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?= $this->endSection() ?>
