<?= $this->extend('layouts/bigdaddy') ?>

<?= $this->section('content') ?>
<?php
$byClient = [];
foreach ($websites as $site) {
    $byClient[$site['client']][] = $site;
}
ksort($byClient);
?>
<div class="page-list">
<div class="bd-tool-head">
    <h2 class="bd-tool-title">Websites</h2>
</div>
    <div class="card mb-3">
        <div class="card-header d-flex align-items-center justify-content-between">
            <strong>Add a website</strong>
            <?php if ($ga4Ready): ?>
                <form method="post" action="<?= site_url('platform/bigdaddy/websites/import') ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-outline-secondary">Import from GA4</button>
                </form>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <form method="post" action="<?= site_url('platform/bigdaddy/websites/add') ?>" class="row g-2 align-items-end">
                <?= csrf_field() ?>
                <div class="col-md-3">
                    <label class="form-label small mb-1" for="bd-w-client">Client</label>
                    <input type="text" class="form-control form-control-sm" id="bd-w-client" name="client" maxlength="100" list="bd-w-clients" required<?= $clientName !== '' ? ' readonly value="' . esc($clientName, 'attr') . '"' : '' ?>>
                    <datalist id="bd-w-clients">
                        <?php foreach ((new \App\Libraries\BigDaddyClientService())->all() as $bdClient): ?>
                            <option value="<?= esc($bdClient['name'], 'attr') ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1" for="bd-w-name">Website name</label>
                    <input type="text" class="form-control form-control-sm" id="bd-w-name" name="name" maxlength="100" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1" for="bd-w-url">Website address</label>
                    <input type="text" class="form-control form-control-sm" id="bd-w-url" name="url" maxlength="200" placeholder="https://www.example.com" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1" for="bd-w-mid">Measurement ID (optional)</label>
                    <input type="text" class="form-control form-control-sm" id="bd-w-mid" name="measurement_id" maxlength="30" placeholder="G-XXXXXXXXXX">
                    <?php
                    $streamsUrl = 'https://analytics.google.com/analytics/web/#/admin';
                    if (preg_match('/^\d{1,20}$/', (string) $ga4Property) === 1) {
                        $streamsUrl = 'https://analytics.google.com/analytics/web/#/p' . $ga4Property . '/admin/streams/table/';
                    }
                    ?>
                    <a href="<?= esc($streamsUrl, 'attr') ?>" target="_blank" rel="noopener noreferrer" class="form-text d-inline-block">
                        <i class="fas fa-up-right-from-square me-1"></i>Find it in GA4 (Admin, Data streams)
                    </a>
                </div>
                <?php if ($ga4Ready): ?>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="create_in_ga4" value="1" id="bd-w-create">
                            <label class="form-check-label small" for="bd-w-create">Also create this website in GA4 and get its Measurement ID (needs Editor access)</label>
                        </div>
                    </div>
                <?php endif; ?>
                <div class="col-12">
                    <button type="submit" class="btn btn-sm btn-wa">Add website</button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($websites === []): ?>
        <div class="text-muted">No websites yet. Add the first one above.</div>
    <?php endif; ?>

    <?php foreach ($byClient as $clientName => $sites): ?>
        <div class="card mb-3">
            <div class="card-header"><strong><?= esc((string) $clientName) ?></strong> <span class="text-muted small">(<?= count($sites) ?>)</span></div>
            <div class="card-body">
                <?php foreach ($sites as $site): ?>
                    <?php
                    $mid    = (string) $site['measurement_id'];
                    $hasMid = preg_match('/^G-[A-Z0-9]+$/', $mid) === 1;
                    $boxId  = 'bd-code-' . $site['id'];
                    ?>
                    <div class="border rounded p-3 mb-2">
                        <div class="d-flex flex-wrap justify-content-between gap-2">
                            <div>
                                <strong><?= esc($site['name']) ?></strong>
                                <a href="<?= esc($site['url'], 'attr') ?>" target="_blank" rel="noopener noreferrer" class="small ms-2"><?= esc($site['url']) ?></a>
                                <div class="small text-muted">Measurement ID: <?= $hasMid ? '<code>' . esc($mid) . '</code>' : 'not set' ?></div>
                            </div>
                            <div class="d-flex flex-wrap gap-2 align-items-start">
                                <?php if (empty($site['gsc'])): ?>
                                    <form method="post" action="<?= site_url('platform/bigdaddy/websites/gsc') ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= esc($site['id'], 'attr') ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">Add to Search Console</button>
                                    </form>
                                <?php else: ?>
                                    <span class="badge text-bg-success align-self-center">Search Console verified</span>
                                <?php endif; ?>
                                <?php if (empty($site['gtm_id'])): ?>
                                    <form method="post" action="<?= site_url('platform/bigdaddy/websites/gtm') ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= esc($site['id'], 'attr') ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">Create Tag Manager container</button>
                                    </form>
                                <?php else: ?>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#bd-gtm-<?= esc($site['id'], 'attr') ?>">Tag Manager code</button>
                                <?php endif; ?>
                                <?php if ($hasMid): ?>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#<?= esc($boxId, 'attr') ?>">Tracking code</button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary bd-check" data-url="<?= site_url('platform/bigdaddy/websites/check/' . $site['id']) ?>">Check code</button>
                                <?php endif; ?>
                                <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#bd-rm-<?= esc($site['id'], 'attr') ?>">Remove</button>
                            </div>
                        </div>
                        <div class="small mt-2 bd-check-msg"></div>
                        <?php if (! empty($site['gtm_id']) && preg_match('/^GTM-[A-Z0-9]+$/', (string) $site['gtm_id']) === 1): ?>
                            <?php $gtm = (string) $site['gtm_id']; ?>
                            <div class="collapse mt-2" id="bd-gtm-<?= esc($site['id'], 'attr') ?>">
                                <textarea class="form-control form-control-sm font-monospace" rows="6" readonly id="bd-gtm-<?= esc($site['id'], 'attr') ?>-text">&lt;!-- Google Tag Manager --&gt;
&lt;script&gt;(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&amp;l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','<?= esc($gtm) ?>');&lt;/script&gt;</textarea>
                                <div class="small text-muted mt-1">Container <?= esc($gtm) ?>. Put this in the head, and the noscript part from Tag Manager right after the opening body tag.</div>
                                <button type="button" class="btn btn-sm btn-outline-secondary mt-2 bd-copy" data-target="#bd-gtm-<?= esc($site['id'], 'attr') ?>-text">Copy code</button>
                            </div>
                        <?php endif; ?>
                        <div class="collapse mt-2" id="bd-rm-<?= esc($site['id'], 'attr') ?>">
                            <form method="post" action="<?= site_url('platform/bigdaddy/websites/remove') ?>" class="d-flex align-items-center gap-2">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= esc($site['id'], 'attr') ?>">
                                <span class="small">Remove this website from the list? The GA4 website stays.</span>
                                <button type="submit" class="btn btn-sm btn-outline-danger">Yes, remove</button>
                            </form>
                        </div>
                        <?php if ($hasMid): ?>
                            <div class="collapse mt-2" id="<?= esc($boxId, 'attr') ?>">
                                <textarea class="form-control form-control-sm font-monospace" rows="8" readonly id="<?= esc($boxId, 'attr') ?>-text">&lt;!-- Google tag (gtag.js) --&gt;
&lt;script async src="https://www.googletagmanager.com/gtag/js?id=<?= esc($mid) ?>"&gt;&lt;/script&gt;
&lt;script&gt;
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', '<?= esc($mid) ?>');
&lt;/script&gt;</textarea>
                                <div class="small text-muted mt-1">Put this just before &lt;/head&gt; on every page of this website.</div>
                                <button type="button" class="btn btn-sm btn-outline-secondary mt-2 bd-copy" data-target="#<?= esc($boxId, 'attr') ?>-text">Copy code</button>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?= $this->endSection() ?>
