<?php
/**
 * Ads: the "Ad account" card (pick ad account, Page, pixel, catalogue). Shown in Settings > Connections.
 * Expected: AdsSettings::connectCard()
 */
$statusOf = static function (string $expires): array {
    if ($expires === '') {
        return ['ok', 'Does not expire (or expiry not reported)'];
    }
    $days = (int) floor((strtotime($expires) - time()) / 86400);
    if ($days < 0) {
        return ['fail', 'Expired on ' . date('d M Y', strtotime($expires))];
    }

    return [$days < 7 ? 'warn' : 'ok', 'Valid until ' . date('d M Y', strtotime($expires))];
};
[$tokenState, $tokenText] = $statusOf($conn['token_expires_at']);
$badge       = ['ok' => 'success', 'warn' => 'warning', 'fail' => 'danger'];
$fbPageNames = array_column($fbPages, 'name', 'external_id');
?>
<div class="card mb-3" id="adsConnectCard" data-saved-login="<?= $fbSaved !== '' ? '1' : '0' ?>" data-scopes="<?= esc($fbScopes, 'attr') ?>" data-page="<?= esc($pageId, 'attr') ?>" data-app-id="<?= esc($fbAppId, 'attr') ?>" data-version="<?= esc($fbVersion, 'attr') ?>">
    <div class="card-header"><h2 class="card-title mb-0">Ad account</h2></div>
    <div class="card-body py-3">
        <?php if ($values['token_saved'] && $values['account'] !== ''): ?>
            <dl class="row small mb-3">
                <dt class="col-sm-4">Ad account</dt><dd class="col-sm-8"><?= esc($conn['account_name'] !== '' ? $conn['account_name'] : 'Entered manually') ?> <span class="text-muted font-monospace">act_<?= esc($values['account']) ?></span></dd>
                <dt class="col-sm-4">Currency / time zone</dt><dd class="col-sm-8"><?= esc($conn['currency'] !== '' ? $conn['currency'] : '-') ?> / <?= esc($conn['timezone'] !== '' ? $conn['timezone'] : '-') ?></dd>
                <dt class="col-sm-4">Facebook Page</dt><dd class="col-sm-8"><?= esc($conn['page_name'] !== '' ? $conn['page_name'] : ($fbPageNames[$pageId] ?? $pageId)) ?></dd>
                <dt class="col-sm-4">Instagram account</dt><dd class="col-sm-8"><?= $conn['ig_account_id'] !== '' ? esc($conn['ig_account_id']) : '<span class="text-muted">None linked to the Page</span>' ?></dd>
                <dt class="col-sm-4">Pixel / dataset</dt><dd class="col-sm-8"><?= $conn['pixel_id'] !== '' ? esc($conn['pixel_id']) : '<span class="text-muted">Not selected</span>' ?></dd>
                <dt class="col-sm-4">Product catalogue</dt><dd class="col-sm-8"><?= $conn['catalog_id'] !== '' ? esc($conn['catalog_id']) : '<span class="text-muted">Not selected</span>' ?></dd>
                <dt class="col-sm-4">Access token</dt><dd class="col-sm-8"><span class="badge bg-<?= $badge[$tokenState] ?>"><?= esc($tokenText) ?></span></dd>
                <?php if ($conn['connected_by'] !== ''): ?>
                    <dt class="col-sm-4">Connected by</dt><dd class="col-sm-8"><?= esc($conn['connected_by']) ?>, <?= esc(format_app_datetime($conn['connected_at'])) ?></dd>
                <?php endif; ?>
            </dl>
        <?php else: ?>
            <p class="small text-muted"><?= $fbSaved !== '' ? 'Choose' : 'Connect with Facebook, then choose' ?> your ad account, Page, Instagram account, pixel and catalogue from Meta instead of typing ids.</p>
        <?php endif; ?>

        <div class="d-flex flex-wrap gap-2">
            <?php if ($values['token_saved']): ?>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="adsConnTest">Test connection</button>
                <button type="button" class="btn btn-outline-danger btn-sm" id="adsConnRemove">Disconnect</button>
            <?php endif; ?>
            <?php if ($fbSaved !== ''): ?>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="adsConnNewLogin">Use another Facebook account</button>
            <?php endif; ?>
            <button type="button" class="btn btn-wa btn-sm" id="adsConnLogin"><i class="fab fa-facebook me-1"></i> <?= $fbSaved !== '' ? ($values['token_saved'] ? 'Change ad account' : 'Choose ad account') : ($values['token_saved'] ? 'Reconnect with Facebook' : 'Connect with Facebook') ?></button>
        </div>
        <div class="small text-muted mt-2" id="adsConnStatus"></div>

        <div class="d-none mt-3" id="adsConnPicker">
            <div class="alert alert-warning small d-none" id="adsConnMissing"></div>
            <div class="row g-3">
                <div class="col-md-6"><label class="form-label" for="adsConnBusiness">Business portfolio</label><select class="form-select" id="adsConnBusiness" disabled></select></div>
                <div class="col-md-6"><label class="form-label" for="adsConnAccount">Ad account</label><select class="form-select" id="adsConnAccount" disabled></select><div class="form-text" id="adsConnAccountNote"></div></div>
                <div class="col-md-6"><label class="form-label" for="adsConnPage">Facebook Page</label><select class="form-select" id="adsConnPage" disabled></select><div class="form-text" id="adsConnIgNote"></div></div>
                <div class="col-md-6"><label class="form-label" for="adsConnPixel">Pixel / dataset <span class="text-muted small">(optional)</span></label><select class="form-select" id="adsConnPixel" disabled></select></div>
                <div class="col-md-6"><label class="form-label" for="adsConnCatalog">Product catalogue <span class="text-muted small">(optional)</span></label><select class="form-select" id="adsConnCatalog" disabled></select></div>
            </div>
            <button type="button" class="btn btn-wa mt-3" id="adsConnSave" disabled>Save connection</button>
        </div>

        <div class="d-none mt-3" id="adsConnChecks">
            <ul class="list-group list-group-flush small" id="adsConnCheckList"></ul>
            <div class="small mt-3" id="adsConnSpend"></div>
        </div>
    </div>
</div>
