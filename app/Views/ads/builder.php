<?= $this->extend('layouts/main') ?>

<?php
use App\Libraries\AdsAudienceService as A;
use App\Libraries\AdsBuilderService as B;

$editable   = $campaign === null || ! empty($campaign['editable']);
$categories = ['' => 'None', 'housing' => 'Housing', 'employment' => 'Employment', 'credit' => 'Credit / financial products', 'social_issues' => 'Social issues, elections or politics'];
$config     = [
    'objectives'   => B::OBJECTIVES,
    'destinations' => B::DESTINATIONS,
    'events'       => B::CONVERSION_EVENTS,
    'bids'         => B::BID_STRATEGIES,
    'platforms'    => B::PLATFORMS,
    'fbPositions'  => B::FACEBOOK_POSITIONS,
    'igPositions'  => B::INSTAGRAM_POSITIONS,
    'devices'      => B::DEVICES,
    'maxSets'      => B::MAX_AD_SETS,
    'maxAds'       => B::MAX_ADS,
    'audiences'    => array_map(static fn (array $a): array => ['id' => (int) $a['id'], 'name' => (string) $a['name'], 'special' => (string) ($a['special_category'] ?? ''), 'who' => A::describe($a['spec'], ($a['audience_type'] ?? '') === 'advantage')], $audiences),
    'restricted'   => A::RESTRICTED,
    'cap'          => (float) $cap,
    'pageName'     => $pageName,
    'campaign'     => $campaign,
    'editable'     => $editable,
    'hasPixel'     => $hasPixel,
    'hasIg'        => $hasIg,
    'currency'     => $currency,
];
?>

<?= $this->section('header_actions') ?>
<a href="<?= site_url('ads') ?>" class="btn btn-outline-secondary btn-sm me-1">Back to campaigns</a>
<?php if ($editable): ?>
    <button type="button" class="btn btn-wa btn-sm" id="bldSave"><i class="fas fa-save me-1"></i> Save draft</button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="page-list" id="adsBuilderPage">

<?php if ($mode === 'mock'): ?>
    <div class="alert alert-info small">Test mode is on: launching creates nothing on Meta and spends no money.</div>
<?php endif; ?>
<?php if (! $editable): ?>
    <div class="alert alert-warning small">This campaign was already <?= ! empty($campaign['is_mock']) ? 'launched in test mode' : 'sent to Meta' ?>, so it cannot be edited here. Use <strong>Duplicate</strong> on the campaign list to make a changed copy.</div>
<?php endif; ?>
<?php if ($editable && ! empty($campaign['is_mock'])): ?>
    <div class="alert alert-warning small">This campaign was launched in test mode. Saving makes it a draft again; launch it again from the campaign list.</div>
<?php endif; ?>
<?php if (empty($audiences)): ?>
    <div class="alert alert-warning small">Each ad set needs a saved audience. Create one in <a href="<?= site_url('ads/audiences') ?>">Ads &gt; Audiences</a> first.</div>
<?php endif; ?>

<div class="row g-3">
<div class="col-lg-3 col-xl-2">
    <div class="ads-side">
        <div class="card mb-3">
            <div class="card-body p-2">
                <div id="bldTree"></div>
                <?php if ($editable): ?>
                    <button type="button" class="btn btn-outline-secondary btn-sm w-100 mt-2" id="bldAddSet"><i class="fas fa-plus me-1"></i> Add ad set</button>
                <?php endif; ?>
            </div>
        </div>
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center"><h2 class="card-title mb-0">Before you save</h2><span class="small text-muted" id="bldScore"></span></div>
            <div class="card-body py-2 small" id="bldChecks"></div>
        </div>
    </div>
</div>

<div class="col-lg-9 col-xl-7" id="bldMain">
<div class="card mb-3" id="bldCampaign">
    <div class="card-header"><h2 class="card-title mb-0">Campaign</h2></div>
    <div class="card-body py-3">
        <div class="row g-3">
            <div class="col-md-5">
                <label class="form-label" for="bldName">Campaign name</label>
                <input type="text" class="form-control" id="bldName" maxlength="150">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="bldObjective">Objective</label>
                <select class="form-select" id="bldObjective">
                    <?php foreach (B::OBJECTIVES as $key => $o): ?>
                        <option value="<?= esc($key, 'attr') ?>"><?= esc($o['label']) ?></option>
                    <?php endforeach; ?>
                    <?php foreach (B::NOT_SUPPORTED as $label => $why): ?>
                        <option value="" disabled><?= esc($label) ?> (not supported)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="bldSpecial">Special ad category</label>
                <select class="form-select" id="bldSpecial">
                    <?php foreach ($categories as $key => $label): ?>
                        <option value="<?= esc($key, 'attr') ?>"><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-text mt-2">
            Every campaign, ad set and ad is created paused on Meta and only starts after <strong>Review &amp; launch</strong> on the campaign list.
            <?php if ((float) $cap > 0): ?>
                Your daily limit (<?= esc($currency) ?> <?= esc(number_format((float) $cap, 2)) ?>) applies to all ad sets together.
            <?php else: ?>
                Set a daily limit in <a href="<?= site_url('ads/settings') ?>">Ads &gt; Settings</a> before launching.
            <?php endif; ?>
            <?php foreach (B::NOT_SUPPORTED as $label => $why): ?><br><?= esc($label) ?>: <?= esc($why) ?><?php endforeach; ?>
        </div>
    </div>
</div>

<div id="bldSets"></div>
</div>

<div class="col-12 col-xl-3">
    <div class="ads-side">
        <div class="card mb-3">
            <div class="card-header"><h2 class="card-title mb-0">Preview</h2></div>
            <div class="card-body">
                <div class="btn-group btn-group-sm w-100 mb-2" id="bldPreviewTabs">
                    <button type="button" class="btn btn-outline-secondary active" data-mode="fb">FB feed</button>
                    <button type="button" class="btn btn-outline-secondary" data-mode="ig">IG feed</button>
                    <button type="button" class="btn btn-outline-secondary" data-mode="story">Story</button>
                    <button type="button" class="btn btn-outline-secondary" data-mode="reel">Reel</button>
                </div>
                <div id="bldPreview"></div>
                <div class="form-text">An approximate preview. Meta may crop or shorten text.</div>
            </div>
        </div>
        <div class="card mb-3">
            <div class="card-header"><h2 class="card-title mb-0">Summary</h2></div>
            <div class="card-body small" id="bldSummary"></div>
        </div>
    </div>
</div>
</div>

<script type="application/json" id="bldConfig"><?= json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= asset_url('assets/js/ads-builder.js') ?>"></script>
<?= $this->endSection() ?>
