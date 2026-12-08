<?= $this->extend('layouts/bigdaddy') ?>

<?= $this->section('content') ?>
<?php
$def         = $modules[$module];
$isSaved     = ! empty($connections[$module]['configured']);
$googleSaved = ! empty($connections['google']['configured']);
$ready       = $isSaved && (! $needsGoogle || $googleSaved);
$stacked     = $reports !== [];
$startTab    = ($ready && ! $finding) ? 'overview' : 'setup';
$overviewKeys = ['totals', 'daily'];
?>
<div class="page-list bd-tool">
    <div class="bd-tool-head" id="bdLive" data-url="<?= site_url('platform/bigdaddy/data') ?>">
        <div>
            <h2 class="bd-tool-title"><?= esc($def['label']) ?></h2>
            <?php if ($ready): ?>
                <span class="badge bg-success">Connected</span>
            <?php elseif ($isSaved): ?>
                <span class="badge bg-light text-dark border">Google account needed</span>
            <?php else: ?>
                <span class="badge bg-light text-dark border">Not set up</span>
            <?php endif; ?>
        </div>
        <?php if ($ready): ?>
            <select class="form-select form-select-sm w-auto" id="bdDays" aria-label="Period">
                <option value="7">Last 7 days</option>
                <option value="14">Last 14 days</option>
                <option value="30">Last 30 days</option>
                <option value="90">Last 90 days</option>
            </select>
        <?php endif; ?>
    </div>

    <ul class="nav bd-tabs" role="tablist">
        <li class="nav-item"><button type="button" role="tab" class="bd-tab<?= $startTab === 'overview' ? ' active' : '' ?>" data-bs-toggle="tab" data-bs-target="#bd-pane-overview" <?= $ready ? '' : 'disabled' ?>>Overview</button></li>
        <?php if ($stacked): ?>
            <li class="nav-item"><button type="button" role="tab" class="bd-tab" data-bs-toggle="tab" data-bs-target="#bd-pane-reports" <?= $ready ? '' : 'disabled' ?>>Reports</button></li>
        <?php elseif ($reports !== []): ?>
            <li class="nav-item"><button type="button" role="tab" class="bd-tab" data-bs-toggle="tab" data-bs-target="#bd-pane-reports" <?= $ready ? '' : 'disabled' ?>>Reports</button></li>
        <?php endif; ?>
        <?php if ($module === 'ga4'): ?>
            <li class="nav-item"><button type="button" role="tab" class="bd-tab" data-bs-toggle="tab" data-bs-target="#bd-pane-websites" <?= $ready ? '' : 'disabled' ?>>Websites</button></li>
        <?php endif; ?>
        <li class="nav-item"><button type="button" role="tab" class="bd-tab<?= $startTab === 'setup' ? ' active' : '' ?>" data-bs-toggle="tab" data-bs-target="#bd-pane-setup">Setup</button></li>
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade<?= $startTab === 'overview' ? ' show active' : '' ?>" id="bd-pane-overview">
            <?php if ($ready): ?>
                <?php if (! isset($reports['totals'])): ?>
                    <div class="mb-3 bd-tile" data-module="<?= esc($module, 'attr') ?>">
                        <div class="bd-kpi-grid bd-tile-body"></div>
                    </div>
                <?php endif; ?>
                <?php if (isset($reports['totals']) || isset($reports['daily'])): ?>
                    <div id="bdReportAll" data-url="<?= site_url('platform/bigdaddy/report/' . $module) ?>">
                        <?php foreach ($reports as $reportKey => $reportLabel): ?>
                            <?php if (! in_array($reportKey, $overviewKeys, true)) : continue; endif; ?>
                            <?php if ($reportKey === 'totals'): ?>
                                <div class="bd-report mb-3" data-report="totals">
                                    <div class="bd-kpi-grid bd-report-cards"></div>
                                    <div class="small mt-2 bd-report-msg"></div>
                                </div>
                            <?php else: ?>
                                <div class="card mb-3 bd-report" data-report="daily">
                                    <div class="card-header"><strong><?= esc($reportLabel) ?></strong> <span class="text-muted small bd-chart-note"></span></div>
                                    <div class="card-body">
                                        <div class="bd-chart bd-report-chart"></div>
                                        <div class="small mt-2 bd-report-msg"></div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="text-muted">Finish the Setup tab first.</div>
            <?php endif; ?>
        </div>

        <?php if ($reports !== []): ?>
            <div class="tab-pane fade" id="bd-pane-reports">
                <div id="bdReportRest" data-url="<?= site_url('platform/bigdaddy/report/' . $module) ?>">
                    <?php foreach ($reports as $reportKey => $reportLabel): ?>
                        <?php if (in_array($reportKey, $overviewKeys, true)) : continue; endif; ?>
                        <div class="card mb-3 bd-report" data-report="<?= esc($reportKey, 'attr') ?>">
                            <div class="card-header"><strong><?= esc($reportLabel) ?></strong></div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-sm align-middle mb-0">
                                        <thead><tr class="bd-report-head"></tr></thead>
                                        <tbody class="bd-report-body"></tbody>
                                    </table>
                                </div>
                                <div class="small mt-2 bd-report-msg"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($module === 'ga4'): ?>
            <div class="tab-pane fade" id="bd-pane-websites">
                <div class="card mb-3">
                    <div class="card-header"><strong>Websites and tracking code</strong></div>
                    <div class="card-body">
                        <div class="text-muted small mb-3">GA4 shows numbers only for websites that have the tracking code. Copy the code and put it just before &lt;/head&gt; on every page of that site. To keep websites by client, use the Websites page in the left menu.</div>
                        <?php if ($streams !== null && ! $streams['ok']): ?>
                            <div class="text-danger small mb-3"><?= esc($streams['message']) ?></div>
                        <?php endif; ?>
                        <?php foreach ((($streams['data']['streams'] ?? [])) as $stream): ?>
                            <?php $mid = (string) $stream['measurement_id']; ?>
                            <div class="border rounded p-3 mb-3">
                                <div class="d-flex justify-content-between">
                                    <strong><?= esc($stream['name']) ?></strong>
                                    <span class="text-muted small"><?= esc($stream['url']) ?></span>
                                </div>
                                <?php if (preg_match('/^G-[A-Z0-9]+$/', $mid) === 1): ?>
                                    <div class="small text-muted mt-1">Measurement ID: <code><?= esc($mid) ?></code></div>
                                    <textarea class="form-control form-control-sm font-monospace mt-2" rows="8" readonly id="bd-snippet-<?= esc($mid, 'attr') ?>">&lt;!-- Google tag (gtag.js) --&gt;
&lt;script async src="https://www.googletagmanager.com/gtag/js?id=<?= esc($mid) ?>"&gt;&lt;/script&gt;
&lt;script&gt;
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', '<?= esc($mid) ?>');
&lt;/script&gt;</textarea>
                                    <button type="button" class="btn btn-sm btn-outline-secondary mt-2 bd-copy" data-target="#bd-snippet-<?= esc($mid, 'attr') ?>">Copy code</button>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <?php if ($streams !== null && $streams['ok'] && empty($streams['data']['streams'])): ?>
                            <div class="text-muted small mb-3">No website in this property yet.</div>
                        <?php endif; ?>
                        <?php if ($streams !== null): ?>
                            <form method="post" action="<?= site_url('platform/bigdaddy/website/ga4') ?>" class="row g-2 align-items-end">
                                <?= csrf_field() ?>
                                <div class="col-md-4">
                                    <label class="form-label small mb-1" for="bd-site-name">Website name</label>
                                    <input type="text" class="form-control form-control-sm" id="bd-site-name" name="name" maxlength="100" required>
                                </div>
                                <div class="col-md-5">
                                    <label class="form-label small mb-1" for="bd-site-url">Website address</label>
                                    <input type="text" class="form-control form-control-sm" id="bd-site-url" name="url" maxlength="200" placeholder="https://www.example.com" required>
                                </div>
                                <div class="col-md-3">
                                    <button type="submit" class="btn btn-sm btn-wa">Add website</button>
                                </div>
                            </form>
                            <div class="form-text">Adding a website needs the service account to be an Editor on the GA4 property, and the Google Analytics Admin API turned on.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="tab-pane fade<?= $startTab === 'setup' ? ' show active' : '' ?>" id="bd-pane-setup">
            <div class="card mb-3">
                <div class="card-header"><strong>Connection</strong></div>
                <div class="card-body">
                    <div class="text-muted small mb-3"><?= esc($def['help']) ?></div>
                    <?php if ($needsGoogle): ?>
                        <div class="border rounded p-3 mb-3">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <strong><?= esc($modules['google']['label']) ?></strong>
                                <?php if ($googleSaved): ?>
                                    <span class="badge bg-success">Saved</span>
                                <?php else: ?>
                                    <span class="badge bg-light text-dark border">Not set</span>
                                <?php endif; ?>
                            </div>
                            <div class="text-muted small mb-2">Step 1. Needed for this tool.</div>
                            <?= view('bigdaddy/_form', ['key' => 'google', 'modules' => $modules, 'connections' => $connections, 'open' => ! $googleSaved]) ?>
                        </div>
                        <div class="text-muted small mb-2">Step 2. This tool's own details.</div>
                    <?php endif; ?>
                    <?= view('bigdaddy/_form', ['key' => $module, 'modules' => $modules, 'connections' => $connections, 'open' => ! $isSaved]) ?>
                </div>
            </div>

            <?php if ($canFind): ?>
                <div class="card mb-3">
                    <div class="card-header d-flex align-items-center justify-content-between">
                        <strong>Find my account automatically</strong>
                        <a href="<?= site_url('platform/bigdaddy/tool/' . $module . '?find=1') ?>" class="btn btn-sm btn-outline-secondary">Find</a>
                    </div>
                    <div class="card-body">
                        <?php if ($found === null): ?>
                            <div class="text-muted small">Click Find to list the accounts this login can see, then pick one. No need to type the ID.</div>
                        <?php elseif (! $found['ok']): ?>
                            <div class="text-danger small"><?= esc($found['message']) ?></div>
                        <?php elseif (empty($found['data']['items'])): ?>
                            <div class="text-muted small"><?= esc($found['message']) ?></div>
                        <?php else: ?>
                            <?php foreach ($found['data']['items'] as $item): ?>
                                <form method="post" action="<?= site_url('platform/bigdaddy/discover/' . $module) ?>" class="d-flex align-items-center justify-content-between border rounded p-2 mb-2">
                                    <?= csrf_field() ?>
                                    <?php foreach ($item['fields'] as $fieldName => $fieldValue): ?>
                                        <input type="hidden" name="f[<?= esc($fieldName, 'attr') ?>]" value="<?= esc($fieldValue, 'attr') ?>">
                                    <?php endforeach; ?>
                                    <span class="small"><?= esc($item['label']) ?></span>
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Use this</button>
                                </form>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($module === 'ga4' && $accounts !== null): ?>
                <div class="card mb-3">
                    <div class="card-header"><strong>Your GA4 accounts</strong></div>
                    <div class="card-body">
                        <div class="text-muted small mb-2">Found with the Google service account. Only accounts where its email was added as a user are listed. Pick a property to use it here.</div>
                        <?php if (! $accounts['ok']): ?>
                            <div class="text-danger small"><?= esc($accounts['message']) ?></div>
                        <?php elseif (empty($accounts['data']['accounts'])): ?>
                            <div class="text-muted small">No account found. In GA4 Admin, Account access management, add the service account email as Viewer.</div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead><tr><th>Account</th><th>Property</th><th>Property ID</th><th></th></tr></thead>
                                    <tbody>
                                        <?php foreach ($accounts['data']['accounts'] as $account): ?>
                                            <?php foreach ($account['properties'] as $property): ?>
                                                <tr>
                                                    <td><?= esc($account['name']) ?></td>
                                                    <td><?= esc($property['name']) ?></td>
                                                    <td><code><?= esc($property['property_id']) ?></code></td>
                                                    <td class="text-end">
                                                        <?php if ($property['property_id'] === (string) ($connections['ga4']['values']['property_id'] ?? '')): ?>
                                                            <span class="badge bg-success">In use</span>
                                                        <?php else: ?>
                                                            <form method="post" action="<?= site_url('platform/bigdaddy/ga4/property') ?>">
                                                                <?= csrf_field() ?>
                                                                <input type="hidden" name="property_id" value="<?= esc($property['property_id'], 'attr') ?>">
                                                                <button type="submit" class="btn btn-sm btn-outline-secondary">Use this property</button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
