<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="page-list" id="adsSettingsPage">
<?php
$fbPageNames = array_column($fbPages, 'name', 'external_id');
$pageHint    = $values['page'] === '' && $pageId !== '' ? 'Using ' . ($fbPageNames[$pageId] ?? $pageId) . ' from Social Scheduler' : '';
?>
<div style="max-width: 760px;"><?= view('partials/facebook_login_card', ['fbLogin' => $fbLogin, 'adAccount' => $values['token_saved'] && $values['account'] !== '' ? ($conn['account_name'] !== '' ? $conn['account_name'] : 'act_' . $values['account']) : '']) ?></div>
<div class="card" style="max-width: 760px;">
    <div class="card-header"><h2 class="card-title mb-0">Ad settings</h2></div>
    <div class="card-body py-3">
        <form id="adsSettingsForm" autocomplete="off">
            <h3 class="h6">Spending limit</h3>
            <p class="small text-muted">No campaign can have a daily budget above this limit. Ads cannot be launched until you set it.</p>
            <div class="mb-4" style="max-width: 280px;">
                <label class="form-label" for="adsCap">Maximum daily budget per campaign (<?= esc($currency) ?>)</label>
                <input type="number" min="0" step="1" class="form-control" id="adsCap" name="cap" value="<?= esc((string) ($values['cap'] > 0 ? $values['cap'] : ''), 'attr') ?>" placeholder="e.g. 1000">
                <div class="invalid-feedback"></div>
            </div>
            <div class="mb-3" style="max-width: 280px;">
                <label class="form-label" for="adsMonthlyCap">Maximum spend per month, all campaigns (<?= esc($currency) ?>)</label>
                <input type="number" min="0" step="1" class="form-control" id="adsMonthlyCap" name="monthly_cap" value="<?= esc((string) ($values['monthly_cap'] > 0 ? $values['monthly_cap'] : ''), 'attr') ?>" placeholder="Empty = no monthly limit">
                <div class="invalid-feedback"></div>
                <div class="form-text">A launch is refused when this month's Meta spend, plus the daily budgets of all running campaigns and the new one until month end, would go above it.</div>
            </div>
            <div class="form-check mb-4">
                <input class="form-check-input" type="checkbox" id="adsApproval" name="approval" value="1"<?= $values['approval'] ? ' checked' : '' ?>>
                <label class="form-check-label" for="adsApproval"><strong>Campaigns need approval</strong> <span class="text-muted small">A campaign is sent for approval and someone with "Approve Ads" (not the person who submitted it) approves it before it can be launched.</span></label>
            </div>

            <h3 class="h6">Mode</h3>
            <div class="mb-4">
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="mode" id="adsModeMock" value="mock" <?= $values['mode'] === 'mock' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="adsModeMock"><strong>Test mode</strong> <span class="text-muted small">Builds and launches campaigns without sending anything to Meta. No money is spent.</span></label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="mode" id="adsModeLive" value="live" <?= $values['mode'] === 'live' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="adsModeLive"><strong>Live</strong> <span class="text-muted small">Creates real ads on your Meta ad account. Meta charges your ad account's payment method.</span></label>
                </div>
            </div>

            <h3 class="h6">Meta ids (needed for live mode)</h3>
            <p class="small text-muted">Filled in when you choose the ad account in Settings &gt; Connections. Leave the Page and WhatsApp number empty to use the ones already connected in <a href="<?= site_url('settings/connections?tab=social') ?>">Settings &gt; Connections</a> and WhatsApp settings.</p>
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label class="form-label" for="adsAccount">Ad account ID</label>
                    <input type="text" class="form-control font-monospace" id="adsAccount" name="account" value="<?= esc($values['account'], 'attr') ?>" placeholder="1234567890">
                    <div class="invalid-feedback"></div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="adsPage">Facebook Page ID</label>
                    <input type="text" class="form-control font-monospace" id="adsPage" name="page" list="adsPageList" value="<?= esc($values['page'], 'attr') ?>">
                    <datalist id="adsPageList">
                        <?php foreach ($fbPages as $fbPage): ?>
                            <option value="<?= esc($fbPage['external_id'], 'attr') ?>"><?= esc($fbPage['name']) ?></option>
                        <?php endforeach; ?>
                    </datalist>
                    <?php if ($pageHint !== ''): ?><div class="form-text"><?= esc($pageHint) ?></div><?php endif; ?>
                    <div class="invalid-feedback"></div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="adsWhatsapp">WhatsApp number for the ad</label>
                    <input type="text" class="form-control" id="adsWhatsapp" name="whatsapp" value="<?= esc($values['whatsapp'], 'attr') ?>" placeholder="<?= esc($waNumber !== '' ? $waNumber : '919876543210', 'attr') ?>">
                    <div class="form-text"><?= $values['whatsapp'] === '' && $waNumber !== '' ? 'Using ' . esc($waNumber) . ' from WhatsApp settings' : 'With country code, digits only.' ?></div>
                    <div class="invalid-feedback"></div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="adsToken">Access token</label>
                    <input type="password" class="form-control" id="adsToken" name="token" value="" autocomplete="new-password" placeholder="<?= $values['token_saved'] ? 'Saved. Leave blank to keep it.' : 'Paste the token' ?>">
                    <div class="form-text">Stored encrypted and never shown again.</div>
                    <div class="invalid-feedback"></div>
                </div>
            </div>

            <button type="submit" class="btn btn-wa">Save settings</button>
        </form>
    </div>
<div class="card mt-3" style="max-width: 760px;">
    <div class="card-header"><h2 class="card-title mb-0">Conversions API</h2></div>
    <div class="card-body py-3">
        <p class="small text-muted">Tells Meta which Click-to-WhatsApp chats became a lead and which a sale, so your ads find more customers like them. Only chats that came from an ad are sent, no phone number or name is shared, and contacts who sent STOP are skipped.</p>
        <form id="adsCapiForm" autocomplete="off">
            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" id="adsCapiOn" name="enabled" value="1"<?= $capi['enabled'] ? ' checked' : '' ?>>
                <label class="form-check-label" for="adsCapiOn">Send events to Meta</label>
                <div class="invalid-feedback"></div>
            </div>
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label" for="adsCapiDataset">Dataset ID <span class="text-danger">*</span></label>
                    <input type="text" class="form-control font-monospace" id="adsCapiDataset" name="dataset" value="<?= esc($capi['dataset'], 'attr') ?>" maxlength="30">
                    <div class="invalid-feedback"></div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="adsCapiToken">Access token <span class="text-danger">*</span></label>
                    <input type="password" class="form-control" id="adsCapiToken" name="token" value="" autocomplete="new-password" maxlength="1000" placeholder="<?= $capi['token_saved'] ? 'Saved. Leave blank to keep it.' : 'Paste the token' ?>">
                    <div class="form-text">Stored encrypted and never shown again.</div>
                    <div class="invalid-feedback"></div>
                </div>
            </div>
            <p class="small text-muted mb-3">Last 7 days: <?= (int) $capiStats['sent'] ?> sent, <?= (int) $capiStats['pending'] ?> waiting, <?= (int) $capiStats['failed'] ?> failed.</p>
            <button type="submit" class="btn btn-wa">Save</button>
        </form>
    </div>
</div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= asset_url('assets/js/ads.js') ?>"></script>
<?= $this->endSection() ?>
