<?php
// Connection form for one tool. Needs $key, $modules, $connections and optional $open (show fields at once).
$open = ! empty($open);
    $def    = $modules[$key];
    $filled = $connections[$key]['filled'] ?? [];
    $values = $connections[$key]['values'] ?? [];
    $consoleLinks = [
        'google'      => 'https://console.cloud.google.com/iam-admin/serviceaccounts',
        'meta_ads'    => 'https://business.facebook.com/settings/system-users',
        'ga4'         => 'https://analytics.google.com/analytics/web/#/admin',
        'gads'        => 'https://ads.google.com/aw/apicenter',
        'gsc'         => 'https://search.google.com/search-console/users',
        'merchant'    => 'https://merchants.google.com/',
        'gtm'         => 'https://tagmanager.google.com/',
        'sheets'      => 'https://console.cloud.google.com/apis/library/sheets.googleapis.com',
        'gmail'       => 'https://admin.google.com/ac/owl/domainwidedelegation',
        'shopify'     => 'https://admin.shopify.com/',
        'clarity'     => 'https://clarity.microsoft.com/projects',
        'amazon'      => 'https://sellercentral.amazon.com/sellingpartner/developerconsole',
        'ubersuggest' => 'https://app.neilpatel.com/',
        'firecrawl'   => 'https://www.firecrawl.dev/app/api-keys',
        'apify'       => 'https://console.apify.com/settings/integrations',
    ];
    $consoleUrl = $consoleLinks[$key] ?? '';
    if ($key === 'wordpress' && preg_match('#^https://#', (string) ($values['site_url'] ?? '')) === 1) {
        $consoleUrl = rtrim((string) $values['site_url'], '/') . '/wp-admin/profile.php#application-passwords';
    }
    $panelId = 'bd-panel-' . $key;
    $isSaved = ! empty($connections[$key]['configured']);
    ?>
    <div class="d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-sm <?= $isSaved ? 'btn-outline-secondary' : 'btn-wa' ?>" data-bs-toggle="collapse" data-bs-target="#<?= esc($panelId, 'attr') ?>" aria-expanded="<?= $open ? 'true' : 'false' ?>" aria-controls="<?= esc($panelId, 'attr') ?>">
        <i class="fas fa-key me-1"></i><?= $isSaved ? 'Edit token &amp; IDs' : 'Add token &amp; IDs' ?>
    </button>
    <?php if ($consoleUrl !== ''): ?>
        <a href="<?= esc($consoleUrl, 'attr') ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary">
            <i class="fas fa-up-right-from-square me-1"></i>Get token &amp; IDs
        </a>
    <?php endif; ?>
    </div>
    <div class="collapse mt-3<?= $open ? ' show' : '' ?>" id="<?= esc($panelId, 'attr') ?>">
    <form method="post" action="<?= site_url('platform/bigdaddy/connection/' . $key) ?>" class="mb-2">
        <?= csrf_field() ?>
        <?php foreach ($def['fields'] as $field): ?>
            <div class="mb-2">
                <label class="form-label small mb-1" for="bd-<?= esc($key . '-' . $field['name'], 'attr') ?>"><?= esc($field['label']) ?></label>
                <?php if (! empty($field['textarea'])): ?>
                    <textarea class="form-control form-control-sm" rows="3" id="bd-<?= esc($key . '-' . $field['name'], 'attr') ?>" name="<?= esc($field['name'], 'attr') ?>" autocomplete="off" placeholder="<?= ! empty($filled[$field['name']]) ? 'Saved. Leave blank to keep it' : '' ?>"></textarea>
                <?php elseif (! empty($field['secret'])): ?>
                    <input type="password" class="form-control form-control-sm" id="bd-<?= esc($key . '-' . $field['name'], 'attr') ?>" name="<?= esc($field['name'], 'attr') ?>" autocomplete="new-password" placeholder="<?= ! empty($filled[$field['name']]) ? 'Saved. Leave blank to keep it' : '' ?>">
                <?php else: ?>
                    <input type="text" class="form-control form-control-sm" id="bd-<?= esc($key . '-' . $field['name'], 'attr') ?>" name="<?= esc($field['name'], 'attr') ?>" value="<?= esc((string) ($values[$field['name']] ?? ''), 'attr') ?>" autocomplete="off">
                <?php endif; ?>
                <?php if (! empty($field['help'])): ?>
                    <div class="form-text"><?= esc($field['help']) ?></div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <button type="submit" class="btn btn-sm btn-wa">Save</button>
    </form>
    <?php if (! empty($connections[$key]['configured'])): ?>
        <form method="post" action="<?= site_url('platform/bigdaddy/connection/' . $key . '/test') ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-sm btn-outline-secondary">Test connection</button>
        </form>
    <?php endif; ?>
    </div>
