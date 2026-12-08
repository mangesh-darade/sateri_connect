<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= csrf_hash() ?>">
    <meta name="csrf-header" content="<?= csrf_header() ?>">
    <?php
    $appName = function_exists('setting') ? (string) setting('app_name', 'WhatsApp Automation') : 'WhatsApp Automation';

    $currentUri = trim(uri_string(), '/');
    $renderIcon = static function (string $name): string {
        $name = trim($name);
        if ($name === '') {
            $name = 'circle';
        }
        if (str_starts_with($name, 'fa') || str_contains($name, ' ')) {
            return '<i class="bd-icon ' . esc($name) . '" aria-hidden="true"></i>';
        }

        return '<i class="bd-icon" data-lucide="' . esc($name, 'attr') . '" aria-hidden="true"></i>';
    };
    ?>
    <title><?= esc($title ?? $pageTitle ?? 'BigDaddy') ?> | <?= esc($appName) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.5.2/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.min.css">
    <link rel="stylesheet" href="<?= asset_url('assets/css/app.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('assets/css/bigdaddy.css') ?>">
</head>
<body class="bd-body">
<header class="bd-topbar">
    <button type="button" class="btn btn-sm btn-outline-secondary d-lg-none" id="bdMenuToggle" aria-label="Toggle menu"><i class="fas fa-bars"></i></button>
    <a href="<?= site_url('platform/bigdaddy') ?>" class="bd-brand"><i class="fas fa-crown me-2"></i>BigDaddy</a>
    <div class="bd-search">
        <input type="search" id="bdMenuSearch" class="form-control form-control-sm" placeholder="Search menu..." aria-label="Search menu" autocomplete="off">
    </div>
    <?php
    $bdClients  = (new \App\Libraries\BigDaddyClientService())->all();
    $bdActiveId = (new \App\Libraries\BigDaddyService())->clientId();
    ?>
    <form method="post" action="<?= site_url('platform/bigdaddy/clients/switch') ?>" class="ms-auto d-flex align-items-center gap-2">
        <?= csrf_field() ?>
        <label for="bdClientSwitch" class="small text-muted mb-0">Client</label>
        <select name="id" id="bdClientSwitch" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">Default setup</option>
            <?php foreach ($bdClients as $bdClient): ?>
                <option value="<?= esc($bdClient['id'], 'attr') ?>"<?= $bdClient['id'] === $bdActiveId ? ' selected' : '' ?>><?= esc($bdClient['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <div>
        <a href="<?= site_url('platform/clients') ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Back to platform</a>
    </div>
</header>

<div class="bd-shell">
    <aside class="bd-menu" id="bdMenu">
        <ul class="bd-list">
            <li data-menu-label="main dashboard">
                <a href="<?= site_url('platform/bigdaddy') ?>" class="bd-link<?= $currentUri === 'platform/bigdaddy' ? ' active' : '' ?>"><?= $renderIcon('layout-dashboard') ?><span>Main Dashboard</span></a>
            </li>
            <li data-menu-label="clients">
                <a href="<?= site_url('platform/bigdaddy/clients') ?>" class="bd-link<?= $currentUri === 'platform/bigdaddy/clients' ? ' active' : '' ?>"><i class="bd-icon fas fa-users" aria-hidden="true"></i><span>Clients</span></a>
            </li>
            <li data-menu-label="client report">
                <a href="<?= site_url('platform/bigdaddy/client-report') ?>" class="bd-link<?= $currentUri === 'platform/bigdaddy/client-report' ? ' active' : '' ?>"><i class="bd-icon fas fa-chart-line" aria-hidden="true"></i><span>Client report</span></a>
            </li>
            <li data-menu-label="connect ai">
                <a href="<?= site_url('platform/bigdaddy/connect') ?>" class="bd-link<?= $currentUri === 'platform/bigdaddy/connect' ? ' active' : '' ?>"><i class="bd-icon fas fa-plug" aria-hidden="true"></i><span>Connect AI</span></a>
            </li>
            <li data-menu-label="websites">
                <a href="<?= site_url('platform/bigdaddy/websites') ?>" class="bd-link<?= $currentUri === 'platform/bigdaddy/websites' ? ' active' : '' ?>"><i class="bd-icon fas fa-globe" aria-hidden="true"></i><span>Websites</span></a>
            </li>
            <?php foreach (($menuPillars ?? []) as $pillarKey => $pillarItem): ?>
                <?php $collapseId = 'bdp' . $pillarKey; ?>
                <li data-menu-label="<?= esc(strtolower($pillarItem['title']), 'attr') ?>">
                    <a href="<?= site_url('platform/bigdaddy/' . $pillarKey) ?>" class="bd-link<?= $currentUri === 'platform/bigdaddy/' . $pillarKey ? ' active' : '' ?>"><i class="bd-icon fas <?= esc($pillarItem['icon'], 'attr') ?>" aria-hidden="true"></i><span><?= esc($pillarItem['title']) ?></span></a>
                    <ul class="bd-sublist">
                        <?php foreach ($pillarItem['modules'] as $module): ?>
                            <li data-menu-label="<?= esc(strtolower($module['name']), 'attr') ?>">
                                <?php if ($module['connection'] !== ''): ?>
                                    <a href="<?= site_url('platform/bigdaddy/tool/' . $module['connection']) ?>" class="bd-link<?= $currentUri === 'platform/bigdaddy/tool/' . $module['connection'] ? ' active' : '' ?>"><i class="bd-icon <?= esc($module['icon'], 'attr') ?>" aria-hidden="true"></i><span><?= esc($module['name']) ?></span></a>
                                <?php else: ?>
                                    <span class="bd-link bd-muted"><i class="bd-icon <?= esc($module['icon'], 'attr') ?>" aria-hidden="true"></i><span><?= esc($module['name']) ?></span></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </li>
            <?php endforeach; ?>
        </ul>
    </aside>

    <main class="bd-main">
        <?php if (session()->getFlashdata('error')): ?>
            <div class="alert alert-danger"><?= esc(session()->getFlashdata('error')) ?></div>
        <?php endif; ?>
        <?php if (session()->getFlashdata('success')): ?>
            <div class="alert alert-success"><?= esc(session()->getFlashdata('success')) ?></div>
        <?php endif; ?>
        <?= $this->renderSection('content') ?>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/lucide@0.469.0/dist/umd/lucide.min.js"></script>
<script src="<?= asset_url('assets/js/bigdaddy.js') ?>"></script>
</body>
</html>
