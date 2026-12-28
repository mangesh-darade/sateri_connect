<?php
$platformMode = ! empty($platformMode);
$settingsBase = rtrim((string) ($settingsBase ?? site_url('settings')), '/');
$canEditSettings = $platformMode || (function_exists('can') && can('settings.edit'));
?>
<?= $this->extend($layout ?? 'layouts/main') ?>

<?php if ($platformMode): ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="<?= asset_url('assets/css/app.css') ?>">
<style>
    body.platform-body {
        font-family: var(--pf-font);
        background: var(--pf-paper);
        color: var(--pf-ink);
    }
    .platform-sidebar, .platform-topbar, .platform-side-nav, .platform-title, .platform-eyebrow {
        font-family: var(--pf-font);
    }
    .client-settings-host {
        font-family: "DM Sans", system-ui, sans-serif;
        color: var(--text, #1a1228);
    }
    /* platform.css restyles every .row/.col-* inside .platform-content; give this page its Bootstrap grid back. */
    .platform-content .client-settings-host .row { gap: 0; margin-bottom: 0; }
    .platform-content .client-settings-host .col-6 { flex: 0 0 auto; width: 50%; }
    .platform-content .client-settings-host .col-4 { flex: 0 0 auto; width: 33.33333333%; }
    .platform-content .client-settings-host .col-md { flex: 1 0 0%; }
</style>
<?= $this->endSection() ?>
<?php endif; ?>

<?= $this->section('header_actions') ?>
<?php if ($canEditSettings): ?>
<button type="submit" form="settingsForm" class="btn btn-wa btn-sm"><i class="fas fa-save me-1"></i> Save settings</button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$provider = $provider ?? 'cheerio';
$isMeta   = $provider === 'meta';
$emailProvider = $emailProvider ?? 'smtp';
$isSesEmail      = $emailProvider === 'ses';
$isSendGridEmail = $emailProvider === 'sendgrid';
$isCheerioEmail  = $emailProvider === 'cheerio';
$isSmtpEmail     = ! $isSendGridEmail && ! $isCheerioEmail && ! $isSesEmail;
$cheerio  = $cheerio ?? [];
$meta     = $meta ?? [];
$app      = $app ?? [];
$smtp     = $smtp ?? [];
$sendgrid = $sendgrid ?? [];
$ses      = $ses ?? [];
$cheerioEmail = $cheerioEmail ?? [];
$webhook  = $webhook ?? [];
$timezoneOptions = $timezoneOptions ?? [];
$val = static function (array $source, string $key, string $default = '') {
    return esc(old($key) ?? ($source[$key] ?? $default));
};
$providerLabel = $isMeta ? 'Meta Cloud API' : 'External Direct API';
$emailProviderLabel = $isSesEmail ? 'Amazon SES' : ($isSendGridEmail ? 'SendGrid' : ($isCheerioEmail ? 'External Email API' : 'SMTP'));
?>
<div class="<?= $platformMode ? 'client-settings-host' : '' ?>">
<div class="settings-shell page-stack">
    <div class="settings-layout">
        <nav class="settings-nav" aria-label="Settings sections">
            <ul class="nav nav-pills" id="settingsTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabProvider" type="button" role="tab" aria-controls="tabProvider" aria-selected="true">
                        <i class="fas fa-comments" aria-hidden="true"></i>
                        <span>
                            <span class="settings-nav-label">WhatsApp Provider</span>
                            <span class="settings-nav-hint">External or Meta API</span>
                        </span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabGoLive" type="button" role="tab" aria-controls="tabGoLive" aria-selected="false">
                        <i class="fas fa-rocket" aria-hidden="true"></i>
                        <span>
                            <span class="settings-nav-label">Go Live</span>
                            <span class="settings-nav-hint">Launch checklist</span>
                        </span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabApp" type="button" role="tab" aria-controls="tabApp" aria-selected="false">
                        <i class="fas fa-building" aria-hidden="true"></i>
                        <span>
                            <span class="settings-nav-label">Application</span>
                            <span class="settings-nav-hint">Name, logo, timezone</span>
                        </span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabEmail" type="button" role="tab" aria-controls="tabEmail" aria-selected="false">
                        <i class="fas fa-envelope" aria-hidden="true"></i>
                        <span>
                            <span class="settings-nav-label">Email Provider</span>
                            <span class="settings-nav-hint">SMTP · SendGrid · External</span>
                        </span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabWebhooks" type="button" role="tab" aria-controls="tabWebhooks" aria-selected="false">
                        <i class="fas fa-link" aria-hidden="true"></i>
                        <span>
                            <span class="settings-nav-label">Webhooks</span>
                            <span class="settings-nav-hint">Inbound Live Chat</span>
                        </span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabElintOm" type="button" role="tab" aria-controls="tabElintOm" aria-selected="false">
                        <i class="fas fa-cash-register" aria-hidden="true"></i>
                        <span>
                            <span class="settings-nav-label">ElintOm POS</span>
                            <span class="settings-nav-hint">Customer sync</span>
                        </span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabAi" type="button" role="tab" aria-controls="tabAi" aria-selected="false">
                        <i class="fas fa-robot" aria-hidden="true"></i>
                        <span>
                            <span class="settings-nav-label">AI Bot & Copilot</span>
                            <span class="settings-nav-hint">Gemini · Anti-Ban Rules</span>
                        </span>
                    </button>
                </li>
                <li class="nav-item d-none" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabHours" type="button" role="tab" aria-controls="tabHours" aria-selected="false">
                        <i class="fas fa-clock" aria-hidden="true"></i>
                        <span>
                            <span class="settings-nav-label">Inbox Rules</span>
                            <span class="settings-nav-hint">Hours · Assign · SLA</span>
                        </span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabPayments" type="button" role="tab" aria-controls="tabPayments" aria-selected="false">
                        <i class="fas fa-rupee-sign" aria-hidden="true"></i>
                        <span>
                            <span class="settings-nav-label">Payment Links</span>
                            <span class="settings-nav-hint">Razorpay · Inbox</span>
                        </span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabCartReminders" type="button" role="tab" aria-controls="tabCartReminders" aria-selected="false">
                        <i class="fas fa-shopping-cart" aria-hidden="true"></i>
                        <span>
                            <span class="settings-nav-label">Cart Reminders</span>
                            <span class="settings-nav-hint">WooCommerce · Shopify</span>
                        </span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabApiKeys" type="button" role="tab" aria-controls="tabApiKeys" aria-selected="false">
                        <i class="fas fa-key" aria-hidden="true"></i>
                        <span>
                            <span class="settings-nav-label">Developer API Keys</span>
                            <span class="settings-nav-hint">REST API · Integrations</span>
                        </span>
                    </button>
                </li>
            </ul>
        </nav>

        <div class="settings-main">
            <form action="<?= esc($settingsBase) ?>/save" method="post" id="settingsForm" enctype="multipart/form-data" class="settings-card">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="all">

                <div class="settings-body tab-content">
                    <div class="tab-pane fade show active" id="tabProvider" role="tabpanel">
                        <section class="wp-stage" data-provider="<?= esc($provider) ?>" id="wpStage">
                            <div class="wp-switch" role="radiogroup" aria-label="WhatsApp provider">
                                <label class="wp-option <?= ! $isMeta ? 'is-active' : '' ?>" data-tone="cheerio">
                                    <input type="radio" class="visually-hidden" name="whatsapp_provider" value="cheerio" <?= ! $isMeta ? 'checked' : '' ?> data-provider-toggle>
                                    <span class="wp-option-rail"></span>
                                    <span class="wp-option-body">
                                        <span class="wp-option-icon"><i class="fas fa-bolt"></i></span>
                                        <span class="wp-option-text">
                                            <span class="wp-option-name">External Direct API</span>
                                            <span class="wp-option-desc">x-api-key · contact &amp; workflow sync · External WABA</span>
                                        </span>
                                        <span class="wp-option-meta">
                                            <span class="wp-chip">x-api-key</span>
                                            <span class="wp-option-tick"><i class="fas fa-check"></i></span>
                                        </span>
                                    </span>
                                </label>
                                <label class="wp-option <?= $isMeta ? 'is-active' : '' ?>" data-tone="meta">
                                    <input type="radio" class="visually-hidden" name="whatsapp_provider" value="meta" <?= $isMeta ? 'checked' : '' ?> data-provider-toggle>
                                    <span class="wp-option-rail"></span>
                                    <span class="wp-option-body">
                                        <span class="wp-option-icon"><i class="fab fa-meta"></i></span>
                                        <span class="wp-option-text">
                                            <span class="wp-option-name">Meta Cloud API</span>
                                            <span class="wp-option-desc">Bearer token · Phone Number ID · official Graph webhooks</span>
                                        </span>
                                        <span class="wp-option-meta">
                                            <span class="wp-chip">Bearer</span>
                                            <span class="wp-option-tick"><i class="fas fa-check"></i></span>
                                        </span>
                                    </span>
                                </label>
                            </div>

                            <div id="panelCheerioCreds" class="wp-creds <?= $isMeta ? 'd-none' : '' ?>" data-tone="cheerio">
                                <div class="wp-creds-main">
                                    <div class="wp-creds-head">
                                        <div>
                                            <h3>External credentials</h3>
                                            <p>Encrypted at rest. Leave masked fields blank to keep the current value.</p>
                                        </div>
                                        <a class="wp-link" href="https://app.cheerio.in/settings/apikey" target="_blank" rel="noopener">Open API keys <i class="fas fa-arrow-up-right-from-square"></i></a>
                                    </div>
                                    <div class="wp-field">
                                        <label class="form-label" for="cheerio_api_key">API Key</label>
                                        <div class="input-group input-secret">
                                            <input type="password" id="cheerio_api_key" name="cheerio_api_key" class="form-control" value="<?= $val($cheerio, 'api_key') ?>" autocomplete="off" placeholder="x-api-key from External">
                                            <button class="btn btn-outline-secondary toggle-secret" type="button" aria-label="Show API key"><i class="fas fa-eye"></i></button>
                                        </div>
                                    </div>
                                    <div class="wp-field">
                                        <label class="form-label" for="cheerio_display_phone">External / Elintom WhatsApp number</label>
                                        <input type="text" id="cheerio_display_phone" name="cheerio_display_phone" class="form-control" value="<?= esc($cheerio['display_phone'] ?? '') ?>" placeholder="919243959973" inputmode="tel">
                                        <div class="form-text">Customer must message this number when External is active (e.g. +91 92439 59973).</div>
                                    </div>
                                    <div class="wp-field-grid">
                                        <div class="wp-field">
                                            <label class="form-label">Webhook Verify Token</label>
                                            <div class="input-group input-secret">
                                                <input type="password" name="cheerio_webhook_verify_token" class="form-control" value="<?= $val($cheerio, 'verify_token') ?>" autocomplete="off">
                                                <button class="btn btn-outline-secondary toggle-secret" type="button"><i class="fas fa-eye"></i></button>
                                            </div>
                                        </div>
                                        <div class="wp-field">
                                            <label class="form-label">Webhook Secret</label>
                                            <div class="input-group input-secret">
                                                <input type="password" name="cheerio_webhook_secret" class="form-control" value="<?= $val($cheerio, 'webhook_secret') ?>" autocomplete="off">
                                                <button class="btn btn-outline-secondary toggle-secret" type="button"><i class="fas fa-eye"></i></button>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="wp-field">
                                        <label class="form-label">API endpoint</label>
                                        <div class="wp-endpoint">External Direct API (managed by the platform)</div>
                                    </div>
                                </div>
                                <aside class="wp-creds-aside">
                                    <p class="wp-aside-kicker">Setup path</p>
                                    <ol class="wp-steps">
                                        <li><a href="https://app.cheerio.in/settings/apikey" target="_blank" rel="noopener">Create API key</a></li>
                                        <li>Connect a live WABA</li>
                                        <li>Approve at least one template</li>
                                        <li>Paste webhook URL under Webhooks</li>
                                    </ol>
                                    <?php if ($platformMode || (function_exists('can') && can('settings.view'))): ?>
                                        <button type="button" class="btn btn-wa w-100" id="btnTestCheerio">
                                            <i class="fas fa-plug me-1"></i> Test connection
                                        </button>
                                        <div id="cheerioTestResult" class="creds-test-result"></div>
                                    <?php endif; ?>
                                </aside>
                            </div>

                            <div id="panelMetaCreds" class="wp-creds <?= $isMeta ? '' : 'd-none' ?>" data-tone="meta">
                                <div class="wp-creds-main">
                                    <?php
                                    $embedded = $embeddedSignup ?? ['app_id' => '', 'config_id' => '', 'api_version' => \Config\MetaGraph::current(), 'ready' => false, 'managed' => false];
                                    ?>
                                    <?php if (! empty($embedded['managed'])): ?>
                                        <div class="alert alert-light border py-2 px-3 small mb-3">
                                            WhatsApp is connected by the platform admin. This screen does not start Meta signup.
                                        </div>
                                    <?php endif; ?>
                                    <div class="wp-creds-head <?= ! empty($embedded['managed']) ? 'd-none' : '' ?>" id="metaAppCredsHead">
                                        <div>
                                            <h3>Meta app (for Embedded Signup)</h3>
                                            <p>Only needed if platform Tech Provider is not configured. Leave masked secrets blank to keep current values.</p>
                                        </div>
                                        <a class="wp-link" href="https://developers.facebook.com/apps/" target="_blank" rel="noopener">Open Meta Apps <i class="fas fa-arrow-up-right-from-square"></i></a>
                                    </div>
                                    <div class="wp-field-grid <?= ! empty($embedded['managed']) ? 'd-none' : '' ?>" id="metaAppCredsFields">
                                        <div class="wp-field">
                                            <label class="form-label">Meta App ID</label>
                                            <input type="text" name="meta_app_id" id="meta_app_id" class="form-control" value="<?= $val($meta, 'app_id') ?>" placeholder="App Dashboard → App ID" inputmode="numeric">
                                        </div>
                                        <div class="wp-field">
                                            <label class="form-label">Embedded Signup Config ID</label>
                                            <input type="text" name="meta_embedded_config_id" id="meta_embedded_config_id" class="form-control" value="<?= $val($meta, 'embedded_config_id') ?>" placeholder="Facebook Login for Business → Configurations" inputmode="numeric">
                                        </div>
                                    </div>
                                    <div class="wp-field-grid">
                                        <div class="wp-field <?= ! empty($embedded['managed']) ? 'd-none' : '' ?>" id="metaAppSecretField">
                                            <label class="form-label">App Secret</label>
                                            <div class="input-group input-secret">
                                                <input type="password" name="meta_webhook_secret" class="form-control" value="<?= $val($meta, 'app_secret') ?>" autocomplete="off" placeholder="App settings → App secret">
                                                <button class="btn btn-outline-secondary toggle-secret" type="button"><i class="fas fa-eye"></i></button>
                                            </div>
                                        </div>
                                        <div class="wp-field">
                                            <label class="form-label">Two-step PIN (6 digits)</label>
                                            <div class="input-group input-secret">
                                                <input type="password" name="meta_two_step_pin" id="meta_two_step_pin" class="form-control" value="<?= $val($meta, 'two_step_pin') ?>" autocomplete="off" placeholder="••••••" maxlength="6" inputmode="numeric">
                                                <button class="btn btn-outline-secondary toggle-secret" type="button"><i class="fas fa-eye"></i></button>
                                            </div>
                                            <div class="form-text">Used when registering the phone for Cloud API after signup.</div>
                                        </div>
                                    </div>

                                    <hr class="my-3">
                                    <div class="wp-creds-head">
                                        <div>
                                            <h3>Manual credentials (optional)</h3>
                                            <p>Paste a System User token if you are not using Embedded Signup. Leave masked token blank to keep current value.</p>
                                        </div>
                                    </div>
                                    <div class="wp-field">
                                        <label class="form-label">Permanent Access Token</label>
                                        <div class="input-group input-secret">
                                            <input type="password" name="meta_access_token" class="form-control" value="<?= $val($meta, 'access_token') ?>" autocomplete="off" placeholder="EAAG…">
                                            <button class="btn btn-outline-secondary toggle-secret" type="button"><i class="fas fa-eye"></i></button>
                                        </div>
                                    </div>
                                    <div class="wp-field-grid">
                                        <div class="wp-field">
                                            <label class="form-label">Phone Number ID</label>
                                            <input type="text" name="meta_phone_number_id" id="meta_phone_number_id" class="form-control" value="<?= $val($meta, 'phone_number_id') ?>" placeholder="e.g. 1098…">
                                        </div>
                                        <div class="wp-field">
                                            <label class="form-label">WABA ID</label>
                                            <input type="text" name="meta_waba_id" id="meta_waba_id" class="form-control" value="<?= $val($meta, 'waba_id') ?>" placeholder="WhatsApp Business Account ID">
                                        </div>
                                    </div>
                                    <div class="wp-field-grid wp-field-grid-3">
                                        <div class="wp-field">
                                            <label class="form-label">Graph API Version</label>
                                            <input type="text" name="meta_api_version" id="meta_api_version" class="form-control" value="<?= $val($meta, 'api_version', \Config\MetaGraph::current()) ?>" placeholder="<?= esc(\Config\MetaGraph::current()) ?>">
                                        </div>
                                        <div class="wp-field">
                                            <label class="form-label">Webhook Verify Token</label>
                                            <div class="input-group input-secret">
                                                <input type="password" name="meta_webhook_verify_token" class="form-control" value="<?= $val($meta, 'verify_token') ?>" autocomplete="off">
                                                <button class="btn btn-outline-secondary toggle-secret" type="button"><i class="fas fa-eye"></i></button>
                                            </div>
                                        </div>
                                        <div class="wp-field">
                                            <label class="form-label">Graph Base URL</label>
                                            <div class="wp-endpoint"><?= esc($meta['graph_base_url'] ?? 'https://graph.facebook.com') ?></div>
                                        </div>
                                    </div>
                                    <hr class="my-3">
                                    <div class="wp-creds-head">
                                        <div>
                                            <h3>Team Inbox channels (Instagram / Messenger)</h3>
                                            <p>Uses Meta Page Access Token. The same Page token receives Facebook Lead Ads for workflows. Subscribe the Page webhook field <code>leadgen</code> to this app's webhook URL.</p>
                                        </div>
                                    </div>
                                    <div class="wp-field">
                                        <label class="form-label">Lead Login Config ID</label>
                                        <input type="text" name="meta_lead_config_id" class="form-control" value="<?= $val($meta, 'lead_config_id') ?>" placeholder="Facebook Login for Business → Configurations" inputmode="numeric">
                                        <div class="form-text">Optional. Leave this blank to use the Lead Login Config ID saved on Platform → Your Meta app. Fill it only when this client needs a different Facebook configuration.</div>
                                    </div>
                                    <div class="wp-field-grid">
                                        <div class="wp-field">
                                            <label class="form-label">Facebook Page ID</label>
                                            <input type="text" name="meta_page_id" class="form-control" value="<?= $val($meta, 'page_id') ?>" placeholder="Page ID">
                                        </div>
                                        <div class="wp-field">
                                            <label class="form-label">Instagram Account ID</label>
                                            <input type="text" name="meta_instagram_account_id" class="form-control" value="<?= $val($meta, 'instagram_account_id') ?>" placeholder="Optional IG business account id">
                                        </div>
                                    </div>
                                    <div class="wp-field">
                                        <label class="form-label">Page Access Token</label>
                                        <div class="input-group input-secret">
                                            <input type="password" name="meta_page_access_token" class="form-control" value="<?= $val($meta, 'page_access_token') ?>" autocomplete="off" placeholder="Page PAT">
                                            <button class="btn btn-outline-secondary toggle-secret" type="button"><i class="fas fa-eye"></i></button>
                                        </div>
                                    </div>
                                    <div class="form-check form-switch mb-2">
                                        <input class="form-check-input" type="checkbox" role="switch" id="inboxInstagramEnabled" name="inbox_instagram_enabled" value="1" <?= ! empty($meta['inbox_instagram_enabled']) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="inboxInstagramEnabled">Enable Instagram Inbox</label>
                                    </div>
                                    <div class="form-check form-switch mb-2">
                                        <input class="form-check-input" type="checkbox" role="switch" id="inboxMessengerEnabled" name="inbox_messenger_enabled" value="1" <?= ! empty($meta['inbox_messenger_enabled']) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="inboxMessengerEnabled">Enable Messenger Inbox</label>
                                    </div>
                                    <button type="button" class="btn btn-outline-secondary btn-sm mt-1" id="btnTestPageMessaging">
                                        <i class="fas fa-plug me-1"></i> Test Page Messaging
                                    </button>
                                </div>
                                <aside class="wp-creds-aside">
                                    <p class="wp-aside-kicker">Setup path</p>
                                    <ol class="wp-steps">
                                        <li>The platform admin connects this WhatsApp number</li>
                                        <li>Or paste a System User token, Phone Number ID, and WABA ID below</li>
                                        <li>Public HTTPS webhook under Webhooks tab</li>
                                    </ol>
                                    <?php if ($platformMode || (function_exists('can') && can('settings.view'))): ?>
                                        <button type="button" class="btn btn-wa w-100" id="btnTestMeta">
                                            <i class="fas fa-plug me-1"></i> Test connection
                                        </button>
                                        <div id="metaTestResult" class="creds-test-result"></div>
                                    <?php endif; ?>
                                </aside>
                            </div>
                        </section>

                        <div class="border rounded p-3 mt-3" id="fbLeadConnect" data-app-id="<?= esc((string) ($fbLead['appId'] ?? '')) ?>" data-config-id="<?= esc((string) ($fbLead['configId'] ?? '')) ?>" data-version="<?= esc((string) ($fbLead['version'] ?? \Config\MetaGraph::current())) ?>" data-ads-management="<?= ! empty($fbLead['adsManagement']) ? '1' : '0' ?>">
                            <p class="fw-semibold mb-1">Facebook Lead Ads</p>
                            <p class="small text-muted mb-2">Log in with Facebook and pick the Page. Every lead form on that Page (also forms created later) creates a contact automatically. No workflow needed.</p>
                            <button type="button" class="btn btn-wa btn-sm js-fb-login"><i class="fab fa-facebook me-1"></i> Login with Facebook</button>
                            <div class="small text-muted mt-2 js-fb-status">Login, then choose portfolio, ad account and Page.</div>
                            <?php if (! empty($fbLead['canEditScope'])): ?>
                                <input type="hidden" name="fb_ads_management_present" value="1">
                                <div class="form-check form-switch mt-2 small">
                                    <input class="form-check-input" type="checkbox" role="switch" id="fbAdsManagement" name="fb_ads_management" value="1" <?= ! empty($fbLead['adsManagement']) ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="fbAdsManagement">Also ask for <code>ads_management</code> at login (ad and campaign name on leads). Switch on only after Meta approved this permission, otherwise login can fail. Not used when a Config ID is set.</label>
                                </div>
                            <?php endif; ?>
                            <div class="mt-3">
                                <div class="d-flex align-items-center justify-content-between">
                                    <strong class="small">Connected Pages</strong>
                                    <button type="button" class="btn btn-outline-secondary btn-sm js-fb-check"><i class="fas fa-rotate me-1"></i> Check on Meta</button>
                                </div>
                                <div class="small text-muted mt-1 js-fb-pages">Loading...</div>
                                <div class="small text-muted mt-1">A client can connect several Pages. Log in again and pick another Page to add it. The first Page is the default for Messenger and Instagram replies.</div>
                            </div>
                            <div class="row g-2 mt-2">
                                <div class="col-md-4"><select class="form-select form-select-sm js-fb-portfolio" disabled><option value="">1. Portfolio</option></select></div>
                                <div class="col-md-4"><select class="form-select form-select-sm js-fb-account" disabled><option value="">2. Ad account</option></select></div>
                                <div class="col-md-4"><select class="form-select form-select-sm js-fb-page" disabled><option value="">3. Lead Page</option></select></div>
                            </div>
                            <?php
                            $fbApp  = (string) ($fbLead['appId'] ?? '');
                            $fbPage = (string) ($meta['page_id'] ?? '');
                            $fbDev  = $fbApp !== '' ? 'https://developers.facebook.com/apps/' . rawurlencode($fbApp) : '';
                            ?>
                            <details class="small mt-3">
                                <summary class="text-muted">How to set up Facebook leads (steps and direct links)</summary>
                                <ol class="mt-2 mb-2 ps-3">
                                    <li class="mb-2"><strong>Meta app: add the permissions.</strong> Open the app, then App Review &rarr; Permissions and features. Request Advanced Access for:
                                        <code>leads_retrieval</code>, <code>pages_manage_ads</code>, <code>pages_manage_metadata</code>, <code>pages_show_list</code>, <code>pages_read_engagement</code>, <code>business_management</code>, <code>ads_read</code>.
                                        Request <code>ads_management</code> in the same round: it gives the ad and campaign name on each lead.
                                        <?php if ($fbDev !== ''): ?><br><a href="<?= esc($fbDev, 'attr') ?>/app-review/permissions/" target="_blank" rel="noopener noreferrer">Open this app: permissions</a><?php else: ?><br><span class="text-muted">Save the Meta App ID first to get the direct link.</span><?php endif; ?>
                                    </li>
                                    <li class="mb-2"><strong>Facebook Login for Business (if you use a Config ID).</strong> The permissions of the login come from the configuration, not from this panel. In the app dashboard open Facebook Login for Business &rarr; Configurations, edit the one used here and tick the same permissions (add <code>ads_management</code> only after Meta approved it). Without a Config ID the panel asks for the permissions itself.
                                        <?php if ($fbDev !== ''): ?><br><a href="<?= esc($fbDev, 'attr') ?>/settings/basic/" target="_blank" rel="noopener noreferrer">Open this app: dashboard</a><?php endif; ?>
                                    </li>
                                    <li class="mb-2"><strong>Webhook.</strong> App dashboard &rarr; Webhooks &rarr; object <code>Page</code> &rarr; subscribe to <code>leadgen</code>. The callback URL and verify token are on the Webhooks tab of these Settings.
                                        <?php if ($fbDev !== ''): ?><br><a href="<?= esc($fbDev, 'attr') ?>/webhooks/" target="_blank" rel="noopener noreferrer">Open this app: webhooks</a><?php endif; ?>
                                    </li>
                                    <li class="mb-2"><strong>App mode and verification.</strong> Switch the app to Live and finish Business Verification. In Development mode only people with a role in the app can connect.</li>
                                    <li class="mb-2"><strong>Client side.</strong> The Facebook user who logs in must be an admin of the Page (or have "Manage leads" access). Then use "Login with Facebook" above and pick the Page. Every form on it, also new ones, creates contacts.
                                        <br><a href="https://business.facebook.com/latest/instant_forms/forms<?= $fbPage !== '' ? '?asset_id=' . esc($fbPage, 'url') : '' ?>" target="_blank" rel="noopener noreferrer" class="js-fb-forms-link">Open this Page: lead forms</a>
                                    </li>
                                    <li><strong>Test.</strong> Send a test lead with Meta's free tool, then check Contacts. Press "Test Page Messaging" to see "Lead forms: connected".
                                        <br><a href="https://developers.facebook.com/tools/lead-ads-testing" target="_blank" rel="noopener noreferrer">Open the test lead tool</a>
                                    </li>
                                </ol>
                            </details>
                        </div>
                    </div>

                    <div class="tab-pane fade" id="tabGoLive" role="tabpanel">
                        <div class="settings-section-head">
                            <div>
                                <p class="settings-section-kicker">Launch readiness</p>
                                <h3 class="settings-section-title">Go Live checklist</h3>
                            </div>
                        </div>
                        <div class="alert alert-warning border settings-note">
                            <?php if ($isMeta): ?>
                                WABA go-live / template approval Meta Business Manager madhe hote.
                                Active provider: <strong>Meta Cloud API</strong>.
                            <?php else: ?>
                                WABA go-live / template approval <strong>External Dashboard</strong> madhe hote.
                                Active provider: <strong>External</strong>.
                            <?php endif; ?>
                        </div>
                        <div class="row g-3">
                            <div class="col-lg-7">
                                <div class="settings-panel">
                                    <div class="list-group list-group-flush settings-checklist" id="goLiveChecklist" data-provider="<?= esc($provider) ?>">
                                        <div class="list-group-item d-flex justify-content-between align-items-start">
                                            <div>
                                                <div class="fw-semibold">1. <?= esc($providerLabel) ?> credentials saved</div>
                                                <div class="small text-muted"><?= $isMeta ? 'Token + Phone Number ID + WABA ID' : 'x-api-key from External' ?></div>
                                            </div>
                                            <span class="badge text-bg-secondary" data-check="credentials">Check</span>
                                        </div>
                                        <div class="list-group-item d-flex justify-content-between align-items-start">
                                            <div>
                                                <div class="fw-semibold">2. API connection works</div>
                                                <div class="small text-muted"><?= $isMeta ? 'GET phone number info' : 'getAllTemplates responds' ?></div>
                                            </div>
                                            <span class="badge text-bg-secondary" data-check="api">Check</span>
                                        </div>
                                        <div class="list-group-item d-flex justify-content-between align-items-start">
                                            <div>
                                                <div class="fw-semibold">3. Live WABA</div>
                                                <div class="small text-muted"><?= $isMeta ? 'Business verification + live number on Meta' : 'Premium + live number on External' ?></div>
                                            </div>
                                            <span class="badge text-bg-secondary" data-check="production">Check</span>
                                        </div>
                                        <div class="list-group-item d-flex justify-content-between align-items-start">
                                            <div>
                                                <div class="fw-semibold">4. At least one APPROVED template</div>
                                                <div class="small text-muted">Needed for first/cold outbound messages</div>
                                            </div>
                                            <span class="badge text-bg-secondary" data-check="template">Check</span>
                                        </div>
                                        <?php if ($isMeta): ?>
                                        <div class="list-group-item d-flex justify-content-between align-items-start">
                                            <div>
                                                <div class="fw-semibold">4b. Webhook field <code>messages</code></div>
                                                <div class="small text-muted">Without this, customer replies never reach Live Chat</div>
                                            </div>
                                            <span class="badge text-bg-secondary" data-check="webhook_fields">Check</span>
                                        </div>
                                        <?php endif; ?>
                                        <div class="list-group-item">
                                            <div class="fw-semibold">5. Provider dashboard</div>
                                            <div class="small text-muted mb-2">Complete WABA setup outside this app</div>
                                            <?php if ($isMeta): ?>
                                                <a class="btn btn-sm btn-outline-secondary" href="https://business.facebook.com/" target="_blank" rel="noopener">Open Meta Business</a>
                                            <?php else: ?>
                                                <a class="btn btn-sm btn-outline-secondary" href="https://app.cheerio.in/" target="_blank" rel="noopener">Open External</a>
                                            <?php endif; ?>
                                        </div>
                                        <div class="list-group-item">
                                            <div class="fw-semibold">6. Public HTTPS webhook</div>
                                            <div class="small text-muted mb-2">Required for inbound replies &amp; delivery status</div>
                                            <code class="small"><?= esc($webhook['callback_url'] ?? site_url('webhooks')) ?></code>
                                        </div>
                                        <?php $secNo = 7; foreach (($securityChecks ?? []) as $sc): ?>
                                        <div class="list-group-item d-flex justify-content-between align-items-start">
                                            <div>
                                                <div class="fw-semibold"><?= $secNo++ ?>. <?= esc($sc['label']) ?></div>
                                                <div class="small text-muted"><?= esc($sc['detail']) ?></div>
                                            </div>
                                            <span class="badge <?= $sc['ok'] ? 'text-bg-success' : 'text-bg-danger' ?>"><?= $sc['ok'] ? 'OK' : 'Fix' ?></span>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="settings-panel-foot">
                                        <button type="button" class="btn btn-wa" id="btnRefreshGoLive"><i class="fas fa-sync"></i> Refresh checklist</button>
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-5">
                                <div class="settings-panel settings-panel-soft h-100">
                                    <h6 class="mb-2">Message anyone — rules</h6>
                                    <ul class="small mb-0 ps-3">
                                        <li>First message to a new contact must be an <strong>approved template</strong>.</li>
                                        <li>After the customer replies, free text works for ~24 hours.</li>
                                        <li>Templates: approve on <?= $isMeta ? 'Meta' : 'External' ?>, then Sync here.</li>
                                        <li><a href="<?= site_url('templates/create') ?>">Templates → Create</a></li>
                                    </ul>
                                    <pre class="small settings-code-block mt-3 mb-0" id="goLiveDetails">Click Refresh checklist</pre>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="tab-pane fade" id="tabApp" role="tabpanel">
                        <div class="settings-section-head">
                            <div>
                                <p class="settings-section-kicker">Brand &amp; app</p>
                                <h3 class="settings-section-title">Application</h3>
                            </div>
                        </div>
                        <?php
                        $logoUrl    = ! empty($app['site_logo']) ? base_url(ltrim((string) $app['site_logo'], '/')) : '';
                        $faviconUrl = ! empty($app['site_favicon']) ? base_url(ltrim((string) $app['site_favicon'], '/')) : '';
                        ?>
                        <div class="settings-panel mb-3">
                            <h6 class="settings-panel-label">Branding</h6>
                            <div class="row">
                                <div class="col-6 mb-2">
                                    <label class="form-label">Site Name</label>
                                    <input type="text" name="app_name" class="form-control" value="<?= $val($app, 'app_name', 'WhatsApp Automation Platform') ?>" placeholder="Your company or product name">
                                    <div class="form-text">Shown in browser title, sidebar, login, and emails.</div>
                                </div>
                                <div class="col-6 mb-2">
                                    <label class="form-label">Tagline</label>
                                    <input type="text" name="app_tagline" class="form-control" value="<?= $val($app, 'app_tagline', 'Automation console') ?>" placeholder="Automation console">
                                    <div class="form-text">Short line under the site name.</div>
                                </div>
                                <div class="col-6 mb-2">
                                    <label class="form-label">Site Logo</label>
                                    <input type="file" name="site_logo" class="form-control" accept=".png,.jpg,.jpeg,.webp,.gif,image/png,image/jpeg,image/webp,image/gif">
                                    <div class="form-text">PNG, JPG, WebP, SVG or GIF · max 2 MB. Used in sidebar and login.</div>
                                    <?php if ($logoUrl !== ''): ?>
                                        <div class="d-flex align-items-center gap-3 mt-2 branding-preview">
                                            <img src="<?= esc($logoUrl) ?>" alt="Logo preview" class="branding-preview-img">
                                            <div class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" name="remove_site_logo" value="1" id="removeSiteLogo">
                                                <label class="form-check-label" for="removeSiteLogo">Remove logo</label>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="col-6 mb-2">
                                    <label class="form-label">Favicon</label>
                                    <input type="file" name="site_favicon" class="form-control" accept=".ico,.png,.jpg,.jpeg,.webp,.gif,image/png,image/x-icon,image/jpeg,image/webp,image/gif">
                                    <div class="form-text">ICO or PNG · max 512 KB. Browser tab icon. If empty, the first letter of the page title is shown.</div>
                                    <?php if ($faviconUrl !== ''): ?>
                                        <div class="d-flex align-items-center gap-3 mt-2 branding-preview">
                                            <img src="<?= esc($faviconUrl) ?>" alt="Favicon preview" class="branding-preview-favicon">
                                            <div class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" name="remove_site_favicon" value="1" id="removeSiteFavicon">
                                                <label class="form-check-label" for="removeSiteFavicon">Remove favicon</label>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <?php
                        $poweredByLogoUrl = ! empty($app['powered_by_logo']) ? base_url(ltrim((string) $app['powered_by_logo'], '/')) : '';
                        $isPbEnabled      = (string) ($app['powered_by_enabled'] ?? '1') === '1';
                        $pbName           = (string) ($app['powered_by_name'] ?? '');
                        $pbUrl            = (string) ($app['powered_by_url'] ?? '');
                        ?>
                        <div class="settings-panel mb-3">
                            <div class="d-flex align-items-center justify-content-between mb-3">
                                <div>
                                    <h6 class="settings-panel-label mb-0">&quot;Powered By&quot; Attribution</h6>
                                    <div class="form-text mt-0">Display developer, platform, or white-label attribution in footer and sidebar.</div>
                                </div>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" name="powered_by_enabled" value="1" id="tenantPoweredByToggle" <?= $isPbEnabled ? 'checked' : '' ?> style="cursor:pointer">
                                    <label class="form-check-label fw-bold" for="tenantPoweredByToggle">Enable attribution</label>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-6 mb-2">
                                    <label class="form-label">Brand / Provider Name</label>
                                    <input type="text" name="powered_by_name" id="tenantPoweredByName" class="form-control" value="<?= esc($pbName) ?>" placeholder="e.g. Sateri Technologies">
                                    <div class="form-text">Company or product name displayed after &quot;Powered by&quot;. Leave blank to use platform default.</div>
                                </div>
                                <div class="col-6 mb-2">
                                    <label class="form-label">Destination Website Link</label>
                                    <input type="url" name="powered_by_url" id="tenantPoweredByUrl" class="form-control" value="<?= esc($pbUrl) ?>" placeholder="https://sateritechnologies.com">
                                    <div class="form-text">Clickable link for the powered by attribution badge.</div>
                                </div>
                                <div class="col-6 mb-2">
                                    <label class="form-label">Provider Micro-Logo / Icon</label>
                                    <input type="file" name="powered_by_logo" id="tenantPoweredByLogoInput" class="form-control" accept=".png,.jpg,.jpeg,.webp,.gif,image/png,image/jpeg,image/webp,image/gif">
                                    <div class="form-text">Small brand logo (max 1 MB, PNG/JPG/WebP). Displayed next to the provider name.</div>
                                    <?php if ($poweredByLogoUrl !== ''): ?>
                                        <div class="d-flex align-items-center gap-3 mt-2 branding-preview">
                                            <img src="<?= esc($poweredByLogoUrl) ?>" alt="Logo preview" style="max-height:22px;width:auto;border-radius:2px" id="tenantPbLogoPreview">
                                            <div class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" name="remove_powered_by_logo" value="1" id="removePoweredByLogo">
                                                <label class="form-check-label" for="removePoweredByLogo">Remove logo</label>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="col-6 mb-2">
                                    <label class="form-label">Attribution Preview</label>
                                    <div class="p-2 border rounded bg-light d-flex align-items-center gap-2" style="min-height:38px">
                                        <span class="text-muted small">Powered by</span>
                                        <a href="<?= esc($pbUrl !== '' ? $pbUrl : '#') ?>" id="tenantPbPreviewLink" target="_blank" rel="noopener" style="font-weight:600;text-decoration:none">
                                            <img src="<?= esc($poweredByLogoUrl) ?>" alt="Logo" id="tenantPbPreviewImg" style="height:14px;width:auto;vertical-align:middle;<?= $poweredByLogoUrl !== '' ? '' : 'display:none;' ?>">
                                            <span id="tenantPbPreviewText"><?= esc($pbName !== '' ? $pbName : 'Sateri Technologies') ?></span>
                                            <i class="fas fa-external-link-alt ms-1" style="font-size:9px"></i>
                                        </a>
                                    </div>
                                    <div class="form-text">Real-time preview of how attribution appears across the console.</div>
                                </div>
                            </div>
                        </div>

                        <div class="settings-panel">
                            <h6 class="settings-panel-label">Application</h6>
                            <div class="row">
                                <div class="col-6 col-lg-4 mb-2">
                                    <label class="form-label" for="appTimezoneSearch">Timezone</label>
                                    <?php $selectedTimezone = (string) (old('app_timezone') ?? ($app['app_timezone'] ?? 'UTC')); ?>
                                    <?= view('partials/timezone_select', ['selectedTimezone' => $selectedTimezone, 'timezoneOptions' => $timezoneOptions], ['saveData' => false]) ?>
                                    <div class="form-text">All dates/times across the app (chat, campaigns, reports, schedules) use this timezone.</div>
                                </div>
                                <div class="col-6 col-lg-4 mb-2">
                                    <label class="form-label">Support / App Email</label>
                                    <input type="email" name="app_email" class="form-control" value="<?= $val($app, 'app_email') ?>" placeholder="support@yourcompany.com">
                                    <div class="form-text">Shown to customers as the support contact.</div>
                                </div>
                                <div class="col-6 col-lg-4 mb-2">
                                    <label class="form-label">App URL</label>
                                    <input type="url" name="app_url" class="form-control" value="<?= $val($app, 'app_url') ?>" placeholder="https://app.yourcompany.com">
                                    <div class="form-text">Public address of this console.</div>
                                </div>
                            </div>
                        </div>

                        <div class="settings-panel mt-3">
                            <h6 class="settings-panel-label">WhatsApp quiet hours</h6>
                            <div class="row">
                                <div class="col-6 col-lg-3 mb-2">
                                    <label class="form-label" for="waQuietStart">No marketing from</label>
                                    <input type="time" id="waQuietStart" name="wa_quiet_hours_start" class="form-control" value="<?= $val($app, 'wa_quiet_hours_start') ?>">
                                </div>
                                <div class="col-6 col-lg-3 mb-2">
                                    <label class="form-label" for="waQuietEnd">Until</label>
                                    <input type="time" id="waQuietEnd" name="wa_quiet_hours_end" class="form-control" value="<?= $val($app, 'wa_quiet_hours_end') ?>">
                                </div>
                                <div class="col-12">
                                    <div class="form-text">
                                        Broadcast campaign messages are held during these hours (timezone above) and go out automatically when the window ends.
                                        Replies, chat and automations are not affected. Example: 21:00 → 09:00. Leave both empty to turn off.
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="settings-panel mt-3">
                            <h6 class="settings-panel-label">WhatsApp marketing limits</h6>
                            <div class="row">
                                <div class="col-6 col-lg-4 mb-2">
                                    <label class="form-label" for="waMarketingCapDays">Max 1 marketing message per contact every</label>
                                    <div class="input-group">
                                        <input type="number" id="waMarketingCapDays" name="wa_marketing_frequency_cap_days" class="form-control"
                                               min="0" max="30" step="1" required value="<?= $val($app, 'wa_marketing_frequency_cap_days') ?>">
                                        <span class="input-group-text">day(s)</span>
                                    </div>
                                </div>
                                <div class="col-12 col-lg-8 mb-2 d-flex align-items-end">
                                    <div class="form-text mb-1">
                                        Contacts are not skipped for a recent marketing message. Opt-in is still required. Meta can still pause one contact if it hits its own limit (error 131049).
                                    </div>
                                </div>
                                <div class="col-12 border-top pt-3 mt-2">
                                    <input type="hidden" name="wa_auto_consent_request" value="0">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" role="switch" id="waAutoConsent" name="wa_auto_consent_request" value="1"
                                            <?= ($app['wa_auto_consent_request'] ?? '0') === '1' ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="waAutoConsent">Automatically ask new contacts for WhatsApp opt-in (once per contact)</label>
                                    </div>
                                    <div class="form-text">
                                        On (recommended): a customer's first message is not marketing consent, so they get Agree / Stop buttons once, inside the 24h window. Off: ask only from a contact's page with "Request opt-in".
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="tab-pane fade" id="tabEmail" role="tabpanel">
                        <section class="wp-stage" data-email-provider="<?= esc($emailProvider) ?>" id="emailStage">
                            <header class="wp-stage-head">
                                <div class="wp-stage-copy">
                                    <p class="wp-kicker">Outbound email</p>
                                    <h2 class="wp-title">One pipe. Many providers.</h2>
                                    <p class="wp-lead">Password resets, automation alerts, and future email campaigns all use <code>service('emailProvider')</code>. Switch SMTP, External, or Amazon SES without changing app code.</p>
                                </div>
                                <div class="wp-live" aria-live="polite">
                                    <span class="wp-live-dot"></span>
                                    <span class="wp-live-label">Live via</span>
                                    <strong id="emailLiveName"><?= esc($emailProviderLabel) ?></strong>
                                </div>
                            </header>

                            <div class="wp-switch" role="radiogroup" aria-label="Email provider">
                                <label class="wp-option <?= $isSmtpEmail ? 'is-active' : '' ?>" data-tone="smtp">
                                    <input type="radio" class="visually-hidden" name="email_provider" value="smtp" <?= $isSmtpEmail ? 'checked' : '' ?> data-email-provider-toggle>
                                    <span class="wp-option-rail"></span>
                                    <span class="wp-option-body">
                                        <span class="wp-option-icon"><i class="fas fa-server"></i></span>
                                        <span class="wp-option-text">
                                            <span class="wp-option-name">SMTP</span>
                                            <span class="wp-option-desc">Gmail, Office365, custom mail server</span>
                                        </span>
                                        <span class="wp-option-meta">
                                            <span class="wp-chip">Classic</span>
                                            <span class="wp-option-tick"><i class="fas fa-check"></i></span>
                                        </span>
                                    </span>
                                </label>
                                <label class="wp-option <?= $isCheerioEmail ? 'is-active' : '' ?>" data-tone="cheerio">
                                    <input type="radio" class="visually-hidden" name="email_provider" value="cheerio" <?= $isCheerioEmail ? 'checked' : '' ?> data-email-provider-toggle>
                                    <span class="wp-option-rail"></span>
                                    <span class="wp-option-body">
                                        <span class="wp-option-icon"><i class="fas fa-bolt"></i></span>
                                        <span class="wp-option-text">
                                            <span class="wp-option-name">External Email API</span>
                                            <span class="wp-option-desc">Direct API · same x-api-key as WhatsApp</span>
                                        </span>
                                        <span class="wp-option-meta">
                                            <span class="wp-chip">Direct</span>
                                            <span class="wp-option-tick"><i class="fas fa-check"></i></span>
                                        </span>
                                    </span>
                                </label>
                                <label class="wp-option <?= $isSesEmail ? 'is-active' : '' ?>" data-tone="ses">
                                    <input type="radio" class="visually-hidden" name="email_provider" value="ses" <?= $isSesEmail ? 'checked' : '' ?> data-email-provider-toggle>
                                    <span class="wp-option-rail"></span>
                                    <span class="wp-option-body">
                                        <span class="wp-option-icon"><i class="fab fa-aws"></i></span>
                                        <span class="wp-option-text">
                                            <span class="wp-option-name">Amazon SES</span>
                                            <span class="wp-option-desc">API v2 · AWS cloud email delivery</span>
                                        </span>
                                        <span class="wp-option-meta">
                                            <span class="wp-chip">Cloud API</span>
                                            <span class="wp-option-tick"><i class="fas fa-check"></i></span>
                                        </span>
                                    </span>
                                </label>
                            </div>

                            <div id="panelEmailSmtp" class="wp-creds mt-3 <?= ! $isSmtpEmail ? 'd-none' : '' ?>">
                                <h6 class="text-muted text-uppercase small mb-3">SMTP credentials</h6>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">SMTP Host</label>
                                        <input type="text" name="smtp_host" class="form-control" value="<?= $val($smtp, 'smtp_host') ?>" placeholder="smtp.gmail.com">
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">Port</label>
                                        <input type="number" name="smtp_port" class="form-control" value="<?= $val($smtp, 'smtp_port', '587') ?>">
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">Encryption</label>
                                        <select name="smtp_encryption" class="form-select">
                                            <?php foreach (['tls', 'ssl', ''] as $enc): ?>
                                                <?php $label = $enc === '' ? 'NONE' : strtoupper($enc); ?>
                                                <option value="<?= esc($enc) ?>" <?= (($smtp['smtp_encryption'] ?? 'tls') === $enc) ? 'selected' : '' ?>><?= $label ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Username</label>
                                        <input type="text" name="smtp_user" class="form-control" value="<?= $val($smtp, 'smtp_user') ?>" autocomplete="off">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Password</label>
                                        <div class="input-group input-secret">
                                            <input type="password" name="smtp_password" class="form-control" value="<?= $val($smtp, 'smtp_password') ?>" autocomplete="new-password">
                                            <button class="btn btn-outline-secondary toggle-secret" type="button"><i class="fas fa-eye"></i></button>
                                        </div>
                                        <div class="form-text">Leave masked/blank to keep the current password.</div>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">From Email</label>
                                        <input type="email" name="smtp_from_email" class="form-control" value="<?= $val($smtp, 'smtp_from_email') ?>">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">From Name</label>
                                        <input type="text" name="smtp_from_name" class="form-control" value="<?= $val($smtp, 'smtp_from_name') ?>">
                                    </div>
                                </div>
                            </div>

                            <div id="panelEmailCheerio" class="wp-creds mt-3 <?= ! $isCheerioEmail ? 'd-none' : '' ?>">
                                <h6 class="text-muted text-uppercase small mb-3">External Email API</h6>
                                <div class="alert alert-warning border-0 py-2 px-3 small">
                                    Uses the same <strong>External API key</strong> as WhatsApp (Settings → External credentials).
                                    Create a verified <strong>Sender ID</strong> in External Dashboard → Email → Manage Sender ID before sending.
                                    Bulk marketing in External works best via <strong>label-based campaigns</strong> (`label-email/send`).
                                    <a href="https://www.cheerioai.com/getting-started-and-onboarding/how-to-set-up-email-channel-on-cheerio-ai" target="_blank" rel="noopener">Setup guide</a>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <?php $selectedCheerioCampaign = (string) (old('cheerio_email_campaign_name') ?? ($cheerioEmail['default_campaign'] ?? 'app-direct')); ?>
                                        <label class="form-label">Default campaign</label>
                                        <select name="cheerio_email_campaign_name" class="form-select">
                                            <option value="">-- Select campaign --</option>
                                            <?php foreach (($campaigns ?? []) as $campaign): ?>
                                                <option value="<?= esc($campaign['name']) ?>" <?= $selectedCheerioCampaign === (string) $campaign['name'] ? 'selected' : '' ?>>
                                                    <?= esc($campaign['name']) ?><?= ! empty($campaign['status']) ? ' (' . esc($campaign['status']) . ')' : '' ?>
                                                </option>
                                            <?php endforeach; ?>
                                            <?php if ($selectedCheerioCampaign !== '' && ! in_array($selectedCheerioCampaign, array_map(static fn ($campaign) => (string) ($campaign['name'] ?? ''), $campaigns ?? []), true)): ?>
                                                <option value="<?= esc($selectedCheerioCampaign) ?>" selected>
                                                    <?= esc($selectedCheerioCampaign) ?> (saved)
                                                </option>
                                            <?php endif; ?>
                                        </select>
                                        <div class="form-text">External API send sathi campaign name analytics label mhanun vaparla jato.</div>
                                    </div>
                                </div>
                            </div>

                            <div id="panelEmailSes" class="wp-creds mt-3 <?= ! $isSesEmail ? 'd-none' : '' ?>">
                                <h6 class="text-muted text-uppercase small mb-3">Amazon SES Credentials (API v2)</h6>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">AWS Access Key ID</label>
                                        <input type="text" name="ses_access_key" class="form-control" value="<?= $val($ses, 'access_key') ?>" placeholder="AKIAIOSFODNN7EXAMPLE">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">AWS Secret Access Key</label>
                                        <div class="input-group input-secret">
                                            <input type="password" name="ses_secret_key" class="form-control" value="<?= $val($ses, 'secret_key') ?>" autocomplete="off" placeholder="wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY">
                                            <button class="btn btn-outline-secondary toggle-secret" type="button"><i class="fas fa-eye"></i></button>
                                        </div>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">AWS Region</label>
                                        <input type="text" name="ses_region" class="form-control" value="<?= $val($ses, 'region', 'ap-south-1') ?>" placeholder="ap-south-1">
                                        <div class="form-text">e.g. ap-south-1 (Mumbai), us-east-1, eu-west-1</div>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">From Email (Verified Identity)</label>
                                        <input type="email" name="ses_from_email" class="form-control" value="<?= $val($ses, 'from_email') ?>" placeholder="noreply@yourdomain.com">
                                        <div class="form-text">Must be verified in AWS SES console</div>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">From Name</label>
                                        <input type="text" name="ses_from_name" class="form-control" value="<?= $val($ses, 'from_name') ?>" placeholder="Sateri Connect">
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Configuration Set <span class="text-muted">(optional)</span></label>
                                        <input type="text" name="ses_configuration_set" class="form-control" value="<?= $val($ses, 'configuration_set') ?>" placeholder="sateri-campaigns">
                                        <div class="form-text">Enables SES event publishing &amp; per-campaign tags</div>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">Max Send Rate (emails/sec)</label>
                                        <input type="number" name="ses_max_send_rate" class="form-control" min="1" max="1000" step="1" value="<?= $val($ses, 'max_send_rate') ?>" placeholder="Auto (account quota)">
                                        <div class="form-text">Leave blank to use your SES account quota</div>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">SNS Topic ARN</label>
                                        <input type="text" name="ses_sns_topic_arn" class="form-control font-monospace" value="<?= $val($ses, 'sns_topic_arn') ?>" placeholder="Auto-saved on first subscription">
                                        <div class="form-text">Only this topic is accepted. Clear to re-link.</div>
                                    </div>
                                    <div class="col-12 mb-3">
                                        <label class="form-label" for="sesWebhookUrl">Bounce &amp; Complaint Webhook (SNS HTTPS subscription)</label>
                                        <div class="input-group">
                                            <input type="text" class="form-control font-monospace" id="sesWebhookUrl" value="<?= esc(\App\Libraries\EmailTracking::sesWebhookUrl()) ?>" readonly>
                                            <button class="btn btn-outline-secondary" type="button" id="btnCopySesWebhook"><i class="fas fa-copy"></i> Copy</button>
                                        </div>
                                        <div class="form-text">In AWS: create an SNS topic → add an HTTPS subscription with this URL → set it as the Bounce &amp; Complaint notification topic of your SES identity. Hard bounces and complaints are auto-suppressed.</div>
                                    </div>
                                </div>
                            </div>

                            <?php if ($canEditSettings): ?>
                            <button type="button" class="btn btn-wa mt-2" id="btnTestEmail"><i class="fas fa-paper-plane"></i> Test Email Provider</button>
                            <?php endif; ?>
                        </section>
                    </div>

                    <div class="tab-pane fade" id="tabWebhooks" role="tabpanel">
                        <?php
                        $wh = $webhook ?? [];
                        $step1 = ! empty($wh['step1_done']);
                        $step2 = ! empty($wh['step2_done']);
                        $step3 = ! empty($wh['step3_ready']);
                        $whProvider = $wh['provider'] ?? $provider;
                        $isWhMeta = $whProvider === 'meta';
                        ?>
                        <div class="settings-section-head">
                            <div>
                                <p class="settings-section-kicker">Inbound delivery</p>
                                <h3 class="settings-section-title">Webhooks</h3>
                            </div>
                        </div>
                        <div class="alert alert-success border settings-note">
                            <strong>Live Chat inbound setup (3 steps)</strong><br>
                            Customer message → <strong><?= $isWhMeta ? 'Meta' : 'External' ?></strong> → this webhook URL → <a href="<?= site_url('chat') ?>">Live Chat</a>.
                            Localhost needs ngrok HTTPS. Active provider: <code><?= esc($whProvider) ?></code>
                        </div>

                        <?php $uw = $unsignedWebhooks ?? []; ?>
                        <?php if (! empty($uw['allowed']) || ! empty($uw['canEdit'])): ?>
                            <div class="alert alert-danger border settings-note" id="unsignedWebhookBox">
                                <strong>Unsigned webhooks</strong><br>
                                When this is on, anyone who knows the webhook URL can post fake messages and leads. Keep it off on every server. It never works when the environment is production<?= ! empty($uw['production']) ? ' (this server is production, so it is ignored)' : '' ?>.
                                <?php if (! empty($uw['canEdit'])): ?>
                                    <input type="hidden" name="webhook_allow_unsigned_present" value="1">
                                    <div class="form-check form-switch mt-2">
                                        <input class="form-check-input" type="checkbox" role="switch" id="webhookAllowUnsigned" name="webhook_allow_unsigned" value="1" <?= ! empty($uw['allowed']) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="webhookAllowUnsigned">Accept unsigned webhooks (testing only)</label>
                                    </div>
                                <?php else: ?>
                                    <div class="mt-2"><strong>Currently on.</strong> Ask the platform admin to switch it off.</div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <div class="settings-steps" id="webhookSetupWizard"
                             data-setup-url="<?= esc($settingsBase) ?>/setup-webhook"
                             data-provider="<?= esc($whProvider) ?>">
                            <div class="settings-step <?= $step1 ? 'is-done' : 'is-pending' ?>">
                                <div class="settings-step-head">
                                    <span class="settings-step-num">1</span>
                                    <div class="settings-step-copy">
                                        <strong>Verify Token save kara</strong>
                                        <span class="badge <?= $step1 ? 'text-bg-success' : 'text-bg-secondary' ?>" id="badgeStep1">
                                            <?= $step1 ? 'Done' : 'Pending' ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="settings-step-body">
                                    <p class="small text-muted mb-2">
                                        <?php if ($isWhMeta): ?>
                                            This token syncs automatically to your configured Meta App via Graph API when you click Save URL or Save Settings.
                                        <?php else: ?>
                                            Paste this token into the External webhook form. It must be <strong>identical</strong> in both your App and provider settings.
                                        <?php endif; ?>
                                    </p>
                                    <label class="form-label">Webhook Verify Token</label>
                                    <div class="input-group mb-2">
                                        <input type="text" class="form-control font-monospace" id="webhookVerifyToken"
                                               value="<?= esc($wh['verify_token'] ?? '') ?>" readonly>
                                        <button type="button" class="btn btn-outline-secondary" id="btnCopyVerifyToken" title="Copy">
                                            <i class="fas fa-copy"></i>
                                        </button>
                                        <button type="button" class="btn btn-wa" id="btnGenerateVerifyToken">
                                            <i class="fas fa-key me-1"></i> Generate + Save
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="settings-step <?= $step2 ? 'is-done' : '' ?>">
                                <div class="settings-step-head">
                                    <span class="settings-step-num">2</span>
                                    <div class="settings-step-copy">
                                        <strong>Public HTTPS callback
                                            <?php
                                            $whMode = (string) ($wh['mode'] ?? 'local');
                                            $whSource = (string) ($wh['source'] ?? 'none');
                                            ?>
                                            <span class="badge <?= $whMode === 'live' ? 'text-bg-primary' : 'text-bg-warning' ?>" id="webhookModeBadge">
                                                <?= $whMode === 'live' ? 'Live' : 'Local' ?>
                                            </span>
                                            <span class="badge text-bg-secondary" id="webhookSourceBadge"><?= esc($whSource) ?></span>
                                        </strong>
                                        <span class="badge <?= $step2 ? 'text-bg-success' : 'text-bg-secondary' ?>" id="badgeStep2">
                                            <?= $step2 ? 'Done' : 'Pending' ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="settings-step-body">
                                    <p class="small text-muted mb-2" id="webhookAutoHint"><?= esc($wh['hint'] ?? '') ?></p>
                                    <?php if ($whMode === 'local'): ?>
                                        <ol class="small text-muted mb-3 ps-3">
                                            <li>Start tunnel: <code>cloudflared tunnel --url http://127.0.0.1:80</code></li>
                                            <li>Open Settings in browser using the <strong>tunnel HTTPS URL</strong></li>
                                            <li>Click <strong>Auto</strong> → Save (or paste manually)</li>
                                        </ol>
                                    <?php else: ?>
                                        <p class="small text-muted mb-3">
                                            On a live domain, callback URL is <strong>auto-detected and saved</strong> when opening Settings.
                                            Use <strong>Auto</strong> to re-detect anytime. Override only if necessary.
                                        </p>
                                    <?php endif; ?>
                                    <label class="form-label" for="webhookPublicBase">Public HTTPS base</label>
                                    <div class="input-group mb-2">
                                        <input type="url" class="form-control font-monospace" id="webhookPublicBase"
                                               name="webhook_public_base"
                                               placeholder="<?= $whMode === 'live' ? 'https://your-domain.com' : 'https://xxxx.trycloudflare.com' ?>"
                                               value="<?= esc($wh['public_base'] ?? '') ?>"
                                               autocomplete="off">
                                        <button type="button" class="btn btn-outline-secondary" id="btnAutoPublicBase" title="Detect Local tunnel / Live domain">
                                            <i class="fas fa-magic me-1"></i> Auto
                                        </button>
                                        <button type="button" class="btn btn-wa" id="btnSavePublicBase">
                                            <i class="fas fa-save me-1"></i> Save
                                        </button>
                                    </div>
                                    <div class="form-text mb-2">
                                        Auto suggested:
                                        <code id="webhookAutoSuggested"><?= esc(($wh['auto_callback'] ?? '') !== '' ? (string) $wh['auto_callback'] : '—') ?></code>
                                        · Local path: <code><?= esc($wh['callback_url'] ?? site_url('webhooks')) ?></code>
                                    </div>
                                </div>
                            </div>

                            <div class="settings-step <?= $step3 ? 'is-done' : '' ?>">
                                <div class="settings-step-head">
                                    <span class="settings-step-num">3</span>
                                    <div class="settings-step-copy">
                                        <strong><?= $isWhMeta ? 'Meta API sync & test' : 'Paste into provider & test' ?></strong>
                                        <span class="badge <?= $step3 ? 'text-bg-success' : 'text-bg-secondary' ?>" id="badgeStep3">
                                            <?= $step3 ? 'Ready' : 'Waiting' ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="settings-step-body">
                                    <label class="form-label" for="webhookPublicCallback">Callback URL (editable — copy into provider)</label>
                                    <div class="input-group mb-2">
                                        <input type="url" class="form-control font-monospace" id="webhookPublicCallback"
                                               name="webhook_public_callback"
                                               placeholder="https://xxxx.trycloudflare.com/…/webhooks"
                                               value="<?= esc($wh['public_callback'] ?? ($wh['callback_url'] ?? '')) ?>"
                                               autocomplete="off">
                                        <button type="button" class="btn btn-outline-secondary" id="btnCopyPublicCallback" title="Copy">
                                            <i class="fas fa-copy"></i> Copy URL
                                        </button>
                                        <button type="button" class="btn btn-wa" id="btnSavePublicCallback">
                                            <i class="fas fa-save me-1"></i> Save URL
                                        </button>
                                    </div>
                                    <div class="form-text mb-3">
                                        You can edit or paste the full callback URL. Saving updates the host and auto-formats the webhook path.
                                    </div>

                                    <?php if (! $isWhMeta && ($wh['external_key'] ?? '') !== '' && ($wh['public_callback'] ?? '') !== ''): ?>
                                        <label class="form-label" for="webhookExternalUrl">External webhook URL (paste this in the External dashboard)</label>
                                        <div class="input-group mb-1">
                                            <input type="text" class="form-control font-monospace" id="webhookExternalUrl" readonly
                                                   value="<?= esc($wh['public_callback'] . '?key=' . $wh['external_key']) ?>">
                                            <button type="button" class="btn btn-outline-secondary" id="btnCopyExternalUrl" title="Copy">
                                                <i class="fas fa-copy"></i> Copy URL
                                            </button>
                                        </div>
                                        <div class="form-text mb-3">
                                            The key lets this app accept messages from the External platform. Keep the URL private. To change the key, change the Webhook Secret, save, and paste the new URL there.
                                        </div>
                                    <?php endif; ?>

                                    <div class="settings-guide mb-3 small">
                                        <?php if ($isWhMeta): ?>
                                            <div class="alert alert-info border-0 py-2 px-3 small mb-3" role="note">
                                                <strong>Automatic Meta setup:</strong> Clicking <strong>Save URL</strong> or footer
                                                <strong>Save Settings</strong> syncs the Callback URL, Verify Token, <code>messages</code> fields,
                                                and WABA overrides directly to Meta via Graph API.
                                            </div>
                                            <div class="fw-semibold mb-2">Required Meta credentials:</div>
                                            <ol class="mb-2 ps-3">
                                                <li>Access Token, WABA ID, App ID, and App Secret must be saved under Settings → Provider.</li>
                                                <li>Public callback must be a valid HTTPS URL reachable by Meta verification requests.</li>
                                                <li>Use manual fallback in the <a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener">Meta Dashboard</a> only if an API warning appears.</li>
                                            </ol>
                                        <?php else: ?>
                                            <div class="fw-semibold mb-2">External / WABA webhook form:</div>
                                            <ol class="mb-2 ps-3">
                                                <li>Open <a href="https://app.cheerio.in/login" target="_blank" rel="noopener">External Dashboard</a></li>
                                                <li><strong>Callback / Webhook URL</strong> = Copy URL above</li>
                                                <li><strong>Verify Token</strong> = Step 1 token</li>
                                                <li>Subscribe: <code>messages</code></li>
                                                <li>Verify / Save</li>
                                            </ol>
                                        <?php endif; ?>
                                        <div class="text-muted">Phone varun business number la <code>Hi</code> pathava → <a href="<?= site_url('chat') ?>">Live Chat</a>.</div>
                                    </div>

                                    <div class="d-flex flex-wrap gap-2">
                                        <button type="button" class="btn btn-wa" id="btnTestWebhookChallenge">
                                            <i class="fas fa-vial me-1"></i> Test local verify
                                        </button>
                                        <a class="btn btn-outline-secondary" href="<?= site_url('chat') ?>">
                                            <i class="fas fa-comments me-1"></i> Open Live Chat
                                        </a>
                                    </div>
                                    <div id="webhookSetupResult" class="small mt-2"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="tab-pane fade" id="tabElintOm" role="tabpanel">
                        <?php $elintom = $elintom ?? ['base_url' => '', 'private_key' => '', 'enabled' => true]; ?>
                        <div class="settings-section-head">
                            <div>
                                <p class="settings-section-kicker">POS integration</p>
                                <h3 class="settings-section-title">ElintOm POS</h3>
                            </div>
                            <div class="form-check form-switch mb-0">
                                <input type="hidden" name="elintom_enabled" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="elintom_enabled" name="elintom_enabled" value="1" <?= ! empty($elintom['enabled']) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="elintom_enabled" id="elintomEnabledLabel"><?= ! empty($elintom['enabled']) ? 'Active' : 'Inactive' ?></label>
                            </div>
                        </div>
                        <div class="alert alert-light border settings-note">
                            Two-way sync: ElintOm Leads (<code>sma_leads</code> via Api3 <code>sateri_leads</code>) ⇄
                            <a href="<?= site_url('contacts') ?>">Contacts</a> (new/changed contacts also go to ElintOm Leads on save).
                            ElintOm madhe <strong>API access</strong> on asava ani <code>api_privatekey</code> match hova.
                        </div>
                        <div class="row g-3">
                            <div class="col-lg-8">
                                <div class="mb-3">
                                    <label class="form-label" for="elintom_base_url">ElintOm domain URL</label>
                                    <input type="url" name="elintom_base_url" id="elintom_base_url" class="form-control"
                                           value="<?= $val($elintom, 'base_url') ?>"
                                           placeholder="http://localhost/ElintOm">
                                    <div class="form-text">No trailing slash. Example: <code>https://pos.example.com</code></div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="elintom_api_private_key">Api3 private key</label>
                                    <div class="input-group input-secret">
                                        <input type="password" name="elintom_api_private_key" id="elintom_api_private_key"
                                               class="form-control" value="<?= $val($elintom, 'private_key') ?>"
                                               autocomplete="off" placeholder="Same as ElintOm sma_settings.api_privatekey">
                                        <button class="btn btn-outline-secondary toggle-secret" type="button"><i class="fas fa-eye"></i></button>
                                    </div>
                                    <div class="form-text">Leave masked blank to keep the current key.</div>
                                </div>
                                <div class="d-flex flex-wrap gap-2">
                                    <?php if ($canEditSettings): ?>
                                        <button type="button" class="btn btn-outline-secondary" id="btnTestElintOm">
                                            <i class="fas fa-plug me-1"></i> Test connection
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($canEditSettings || (function_exists('can') && can('contacts.import'))): ?>
                                        <button type="button" class="btn btn-wa" id="btnSyncElintOmSettings">
                                            <i class="fas fa-cash-register me-1"></i> Sync leads now
                                        </button>
                                    <?php endif; ?>
                                    <a class="btn btn-outline-secondary" href="<?= site_url('contacts') ?>">
                                        Open Contacts
                                    </a>
                                    <?php if ($canEditSettings && ($val($elintom, 'base_url') !== '' || $val($elintom, 'private_key') !== '')): ?>
                                        <button type="button" class="btn btn-outline-danger" id="btnRemoveElintOm">
                                            <i class="fas fa-trash me-1"></i> Remove connection
                                        </button>
                                    <?php endif; ?>
                                </div>
                                <div id="elintomTestResult" class="creds-test-result mt-2"></div>
                            </div>
                            <div class="col-lg-4">
                                <aside class="wp-creds-aside">
                                    <p class="wp-aside-kicker">Setup path</p>
                                    <ol class="wp-steps">
                                        <li>ElintOm → enable API access + copy private key</li>
                                        <li>Paste domain URL + key here → Save Settings</li>
                                        <li>Test connection</li>
                                        <li>Sync leads (Leads ⇄ Contacts)</li>
                                    </ol>
                                </aside>
                            </div>
                        </div>
                    </div>

                    <div class="tab-pane fade" id="tabAi" role="tabpanel">
                        <div class="settings-pane-header">
                            <div class="d-flex flex-wrap align-items-start gap-2">
                                <div class="me-auto">
                            <h2 class="settings-pane-title"><i class="fas fa-robot text-wa me-2"></i> AI Assistant & Gemini Auto-Bot</h2>
                                <p class="settings-pane-sub">Power your WhatsApp customer support with Google Gemini 1.5 Flash. Built-in anti-ban guardrails, rate limiting, and 24-hour service window awareness.</p>
                                </div>
                                <div class="btn-group btn-group-sm" role="group" aria-label="Sections">
                                    <button type="button" class="btn btn-outline-secondary" id="aiAccExpand"><i class="fas fa-angles-down me-1"></i> Expand all</button>
                                    <button type="button" class="btn btn-outline-secondary" id="aiAccCollapse"><i class="fas fa-angles-up me-1"></i> Collapse all</button>
                                </div>
                            </div>
                        </div>

                        <?php $voiceAgent = $voiceAgent ?? ['enabled' => false, 'url' => '', 'api_key' => '', 'consent_ok' => false, 'max_per_hour' => 50, 'use_platform' => false, 'platform_ready' => false]; ?>
                        <div class="accordion" id="aiAccordion">

                        <div class="accordion-item border-0 shadow-sm rounded mb-3 overflow-hidden">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#aiAccBot" aria-expanded="false" aria-controls="aiAccBot">
                                    <i class="fas fa-robot fa-fw me-3 text-wa" aria-hidden="true"></i>
                                    <span class="me-auto"><span class="fw-bold d-block">AI Auto-Bot (Gemini)</span><span class="small text-muted">Provider, API key, business name and instructions</span></span>
                                    <span class="badge <?= !empty($ai['enabled']) ? 'bg-success' : 'bg-secondary' ?> ms-2 me-3"><?= !empty($ai['enabled']) ? 'Active' : 'Off' ?></span>
                                </button>
                            </h2>
                            <div id="aiAccBot" class="accordion-collapse collapse ai-acc-panel">
                                <div class="accordion-body">
                                        <div class="d-flex align-items-center justify-content-between mb-3 pb-3 border-bottom">
                                            <div>
                                                <h6 class="mb-1 fw-bold">Enable AI Auto-Bot</h6>
                                                <div class="text-muted small">When active, AI answers inbound customer queries when no keyword rules match.</div>
                                            </div>
                                            <div class="form-check form-switch fs-4 mb-0">
                                                <input class="form-check-input" type="checkbox" role="switch" name="ai_enabled" value="1" id="aiEnabled" <?= !empty($ai['enabled']) ? 'checked' : '' ?>>
                                            </div>
                                        </div>

                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label fw-semibold">AI Provider</label>
                                                <select name="ai_provider" class="form-select" id="aiProvider">
                                                    <option value="gemini" selected>Google Gemini (Recommended)</option>
                                                </select>
                                                <div class="form-text">Lowest latency & cost-effective for multi-lingual chats.</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label fw-semibold">Model</label>
                                                <select name="ai_model" class="form-select" id="aiModel">
                                                    <option value="gemini-flash-latest" <?= in_array($ai['model'] ?? '', ['gemini-flash-latest', 'gemini-1.5-flash', ''], true) ? 'selected' : '' ?>>Gemini Flash (Latest & Recommended)</option>
                                                    <option value="gemini-2.5-flash" <?= ($ai['model'] ?? '') === 'gemini-2.5-flash' ? 'selected' : '' ?>>Gemini 2.5 Flash</option>
                                                </select>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label fw-semibold">Gemini API Key</label>
                                                <div class="input-group">
                                                    <input type="password" name="ai_api_key" id="aiApiKey" class="form-control font-monospace" value="<?= esc($ai['api_key'] ?? '') ?>" placeholder="Paste Gemini API Key (e.g. AIza... or AQ...)" autocomplete="new-password" data-lpignore="true" data-1p-ignore="true">
                                                    <button type="button" class="btn btn-outline-secondary toggle-secret"><i class="fas fa-eye"></i></button>
                                                    <button type="button" class="btn btn-outline-secondary" id="btnTestAi"><i class="fas fa-plug me-1"></i> Test Connection</button>
                                                </div>
                                                <div id="aiTestResult" class="mt-2 small"></div>
                                                <div class="form-text">Get your free API key from <a href="https://aistudio.google.com/app/apikey" target="_blank" rel="noopener">Google AI Studio</a>.</div>
                                            </div>
                                            <div class="col-12">
                                                <div class="alert alert-info py-2 px-3 small mb-0">
                                                    <i class="fas fa-wand-magic-sparkles me-1"></i>
                                                    <strong>Want Claude for social posts?</strong> Claude (and OpenAI) for captions, Reel / video scripts and caption rewrites is set up on
                                                    <a href="<?= site_url('settings/connections?tab=setup') . '#soc-ai' ?>">Settings &rarr; Connections &rarr; App setup</a>.
                                                    The auto-bot, suggested replies and summaries on this page use Gemini.
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label fw-semibold">Business / Brand Name</label>
                                                <input type="text" name="ai_business_name" class="form-control" value="<?= esc($ai['business_name'] ?? '') ?>" placeholder="e.g. Sateri Connect">
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label fw-semibold">System Instructions & Business FAQ (Knowledge Base)</label>
                                                <textarea name="ai_system_prompt" class="form-control font-monospace small" rows="5" placeholder="Define your business details, products, working hours, pricing guidelines, etc."><?= esc($ai['system_prompt'] ?? '') ?></textarea>
                                                <div class="form-text">AI strictly follows this prompt to answer queries in Marathi, Hindi, and English. For longer FAQ content use the <a href="<?= site_url('knowledge-base') ?>">Knowledge base</a>: the bot then picks the entries that match each customer message.</div>
                                            </div>
                                        </div>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item border-0 shadow-sm rounded mb-3 overflow-hidden">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#aiAccGuard" aria-expanded="false" aria-controls="aiAccGuard">
                                    <i class="fas fa-shield-alt fa-fw me-3 text-wa" aria-hidden="true"></i>
                                    <span class="me-auto"><span class="fw-bold d-block">Anti-Ban & Loop Guardrails</span><span class="small text-muted">Reply caps, cooldown, human takeover and hand-over</span></span>
                                </button>
                            </h2>
                            <div id="aiAccGuard" class="accordion-collapse collapse  ai-acc-panel">
                                <div class="accordion-body">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label fw-semibold">Max Consecutive AI Replies</label>
                                                <input type="number" min="1" max="10" name="ai_max_consecutive_replies" class="form-control" value="<?= esc($ai['max_consecutive_replies'] ?? 3) ?>">
                                                <div class="form-text">Prevents endless bot-to-bot ping pong loops. Bot pauses and alerts staff after this limit.</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label fw-semibold">Cooldown Between Replies (seconds)</label>
                                                <input type="number" min="2" max="60" name="ai_cooldown_seconds" class="form-control" value="<?= esc($ai['cooldown_seconds'] ?? 3) ?>">
                                                <div class="form-text">Enforces natural human response spacing. Meta blocks instant machine blasts.</div>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label fw-semibold">Human Takeover Keywords (comma separated)</label>
                                                <input type="text" name="ai_human_keywords" class="form-control" value="<?= esc($ai['human_keywords'] ?? '') ?>" placeholder="human,agent,support,representative,manus,madat">
                                                <div class="form-text">When customer types any of these, AI instantly halts and hands over the chat to a human agent.</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label fw-semibold" for="aiHandoffUser">Hand-over agent</label>
                                                <select name="ai_handoff_user_id" id="aiHandoffUser" class="form-select">
                                                    <option value="0">Nobody (notify the team only)</option>
                                                    <?php foreach (($aiAgents ?? []) as $agent): ?>
                                                        <option value="<?= (int) $agent['id'] ?>" <?= (int) ($ai['handoff_user_id'] ?? 0) === (int) $agent['id'] ? 'selected' : '' ?>><?= esc($agent['name']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <div class="form-text">Chats the AI cannot answer, or that hit the reply cap, are assigned to this person unless the contact already has an agent. The AI then stays quiet on that chat for 2 hours.</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label fw-semibold" for="aiHandoffMessage">Hand-over message</label>
                                                <textarea name="ai_handoff_message" id="aiHandoffMessage" class="form-control" rows="3" maxlength="500"><?= esc($ai['handoff_message'] ?? '') ?></textarea>
                                                <div class="form-text">Sent to the customer when the AI cannot answer and passes the chat to a person.</div>
                                            </div>
                                        </div>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item border-0 shadow-sm rounded mb-3 overflow-hidden">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#aiAccVoice" aria-expanded="false" aria-controls="aiAccVoice">
                                    <i class="fas fa-phone-volume fa-fw me-3 text-wa" aria-hidden="true"></i>
                                    <span class="me-auto"><span class="fw-bold d-block">AI Voice Agent</span><span class="small text-muted">Auto-call new contacts through the ElintOm voice agent</span></span>
                                    <span class="badge <?= !empty($voiceAgent['enabled']) ? 'bg-success' : 'bg-secondary' ?> ms-2 me-3"><?= !empty($voiceAgent['enabled']) ? 'Active' : 'Off' ?></span>
                                </button>
                            </h2>
                            <div id="aiAccVoice" class="accordion-collapse collapse  ai-acc-panel">
                                <div class="accordion-body">
                        <div class="settings-section-head">
                            <div>
                                <p class="settings-section-kicker">Voice automation</p>
                                <h3 class="settings-section-title">AI Voice Agent</h3>
                            </div>
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" role="switch" id="voice_agent_enabled" <?= ! empty($voiceAgent['enabled']) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="voice_agent_enabled" id="voiceAgentEnabledLabel"><?= ! empty($voiceAgent['enabled']) ? 'Active' : 'Inactive' ?></label>
                            </div>
                        </div>
                        <div class="alert alert-light border settings-note">
                            When a new contact is created (manual add, Facebook lead, smart form), it is sent to the ElintOm AI voice agent,
                            which calls the contact within minutes during the calling hours set in the voice dashboard.
                            CSV imports and bulk syncs never trigger calls. Contacts who ask not to be called are blocked automatically.
                        </div>
                        <div class="row g-3">
                            <div class="col-lg-8">
                                <div class="col-12">
                                    <div class="form-check form-switch mb-1">
                                        <input class="form-check-input" type="checkbox" role="switch" id="voice_agent_use_platform" <?= ! empty($voiceAgent['use_platform']) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="voice_agent_use_platform">Use the platform's voice agent</label>
                                    </div>
                                    <div class="form-text mb-2">
                                        <?= ! empty($voiceAgent['platform_ready'])
                                            ? 'The platform admin has set up a voice agent. With this on, you can leave the address and key below blank.'
                                            : 'The platform admin has not set up a voice agent yet, so enter your own address and key below.' ?>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="voice_agent_url">Voice agent URL</label>
                                    <input type="url" id="voice_agent_url" class="form-control"
                                           value="<?= $val($voiceAgent, 'url') ?>" placeholder="https://voice.example.com">
                                    <div class="form-text">The address of the voice dashboard server. No trailing slash.</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="voice_agent_api_key">API key</label>
                                    <div class="input-group input-secret">
                                        <input type="password" id="voice_agent_api_key" class="form-control"
                                               value="<?= $val($voiceAgent, 'api_key') ?>" autocomplete="off"
                                               placeholder="Voice dashboard → Settings → Leads API key">
                                        <button class="btn btn-outline-secondary toggle-secret" type="button"><i class="fas fa-eye"></i></button>
                                    </div>
                                    <div class="form-text">Leave masked blank to keep the current key.</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="voice_agent_max_per_hour">Max calls queued per hour</label>
                                    <input type="number" min="1" max="1000" id="voice_agent_max_per_hour" class="form-control"
                                           value="<?= (int) ($voiceAgent['max_per_hour'] ?? 50) ?>">
                                    <div class="form-text">Safety limit: extra new contacts in the same hour are not sent.</div>
                                </div>
                                <div class="form-check mb-3">
                                    <input class="form-check-input" type="checkbox" id="voice_agent_consent_ok" <?= ! empty($voiceAgent['consent_ok']) ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="voice_agent_consent_ok">
                                        I confirm our contacts agreed to receive calls (consent, DND/TRAI rules). The agent will not call until this is ticked.
                                    </label>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="voice_agent_webhook_url">Call results URL</label>
                                    <input type="text" id="voice_agent_webhook_url" class="form-control font-monospace" readonly value="<?= esc((string) ($voiceAgent['webhook_url'] ?? ''), 'attr') ?>">
                                    <div class="form-text">The voice agent POSTs the result of each call here (JSON: call_id, phone, status, outcome, duration_sec, summary, recording_url, called_at). Sign the raw body with HMAC SHA-256 using the secret below and send it in the X-Voice-Signature header.</div>
                                </div>
                                <?php if ($canEditSettings): ?>
                                <div class="mb-3">
                                    <label class="form-label" for="voice_agent_webhook_secret">Signing secret</label>
                                    <input type="text" id="voice_agent_webhook_secret" class="form-control font-monospace" readonly value="<?= esc((string) ($voiceAgent['webhook_secret'] ?? ''), 'attr') ?>">
                                </div>
                                <?php endif; ?>
                                <div class="d-flex flex-wrap gap-2">
                                    <?php if ($canEditSettings): ?>
                                        <button type="button" class="btn btn-wa" id="btnSaveVoiceAgent"><i class="fas fa-save me-1"></i> Save</button>
                                        <button type="button" class="btn btn-outline-secondary" id="btnTestVoiceAgent"><i class="fas fa-plug me-1"></i> Test connection</button>
                                    <?php endif; ?>
                                </div>
                                <div id="voiceAgentResult" class="creds-test-result mt-2"></div>
                            </div>
                            <div class="col-lg-4">
                                <aside class="wp-creds-aside">
                                    <p class="wp-aside-kicker">Setup path</p>
                                    <ol class="wp-steps">
                                        <li>Voice dashboard → Settings → copy the Leads API key</li>
                                        <li>Paste the voice agent URL + key here</li>
                                        <li>Test connection, tick the consent box, switch Active, Save</li>
                                    </ol>
                                </aside>
                            </div>
                        </div>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item border-0 shadow-sm rounded mb-3 overflow-hidden">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#aiAccSafety" aria-expanded="false" aria-controls="aiAccSafety">
                                    <i class="fas fa-circle-info fa-fw me-3 text-wa" aria-hidden="true"></i>
                                    <span class="me-auto"><span class="fw-bold d-block">Meta Safety & Live Chat Copilot</span><span class="small text-muted">Built-in protections and what agents get in the inbox</span></span>
                                </button>
                            </h2>
                            <div id="aiAccSafety" class="accordion-collapse collapse  ai-acc-panel">
                                <div class="accordion-body">
                                    <div class="wp-creds-aside">
                                    <p class="wp-aside-kicker">Built-in Meta Safety</p>
                                    <ul class="list-unstyled small mb-4">
                                        <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i><strong>24h Service Window:</strong> AI only replies within the active service window opened by customer.</li>
                                        <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i><strong>Opt-Out Compliance:</strong> STOP, UNSUBSCRIBE, and CANCEL automatically override and disable AI.</li>
                                        <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i><strong>Anti-Loop Guard:</strong> Cooldown & consecutive reply caps protect number quality rating.</li>
                                        <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i><strong>Content Safety:</strong> Guardrails prevent unauthorized discounts or policy-violating messages.</li>
                                    </ul>
                                    <p class="wp-aside-kicker">Live Chat Copilot</p>
                                    <p class="text-muted small">In Live Chat inbox, agents can click <strong>"AI Suggest"</strong> for 3 instant reply options or <strong>"Summarize Chat"</strong> for quick lead notes.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        </div>
                    </div>

                    <!-- Business Hours Tab -->
                    <div class="tab-pane fade" id="tabHours" role="tabpanel">
                        <?php $bh = $businessHours ?? ['enabled' => false, 'away_message' => '', 'days' => []]; ?>
                        <div class="card border-0 shadow-sm">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <div>
                                        <h6 class="mb-1 fw-bold">Send an away message outside business hours</h6>
                                        <div class="text-muted small">Sent once per conversation every 12 hours, only when no keyword or workflow already replied. Replaces the AI reply for that message. WhatsApp only. Times use the workspace timezone (<?= esc(\App\Libraries\AppDateTime::appZone()->getName()) ?>).</div>
                                    </div>
                                    <div class="form-check form-switch fs-4 mb-0">
                                        <input class="form-check-input" type="checkbox" role="switch" name="bh_enabled" value="1" id="bhEnabled" <?= ! empty($bh['enabled']) ? 'checked' : '' ?>>
                                    </div>
                                </div>
                                <div class="table-responsive mb-3">
                                    <table class="table table-sm align-middle mb-0">
                                        <thead><tr><th>Day</th><th>Open</th><th>From</th><th>To</th></tr></thead>
                                        <tbody>
                                        <?php foreach (($bh['days'] ?? []) as $d => $row): ?>
                                            <tr>
                                                <td class="text-uppercase"><?= esc($d) ?></td>
                                                <td><div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" name="bh_open[<?= esc($d, 'attr') ?>]" value="1" <?= ! empty($row['open']) ? 'checked' : '' ?>></div></td>
                                                <td><input type="time" class="form-control form-control-sm" name="bh_from[<?= esc($d, 'attr') ?>]" value="<?= esc($row['from']) ?>"></td>
                                                <td><input type="time" class="form-control form-control-sm" name="bh_to[<?= esc($d, 'attr') ?>]" value="<?= esc($row['to']) ?>"></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <label class="form-label fw-semibold" for="bhAway">Away message</label>
                                <textarea name="bh_away_message" id="bhAway" class="form-control" rows="3" maxlength="1000"><?= esc($bh['away_message'] ?? '') ?></textarea>
                            </div>
                        </div>

                        <?php $ir = $inboxRules ?? ['auto_assign' => false, 'agent_ids' => [], 'sla_minutes' => 0]; ?>
                        <div class="card border-0 shadow-sm mt-3">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <div>
                                        <h6 class="mb-1 fw-bold">Auto-assign new chats</h6>
                                        <div class="text-muted small">When a customer writes and nobody owns the chat, it goes to the agent in this list with the fewest open chats. Chats you unassign are assigned again on the customer's next message.</div>
                                    </div>
                                    <div class="form-check form-switch fs-4 mb-0">
                                        <input class="form-check-input" type="checkbox" role="switch" name="ir_auto_assign" value="1" id="irAutoAssign" <?= ! empty($ir['auto_assign']) ? 'checked' : '' ?>>
                                    </div>
                                </div>
                                <div class="row g-2">
                                    <?php foreach (($aiAgents ?? []) as $agent): ?>
                                        <div class="col-6 col-md-4">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="ir_agents[]" value="<?= (int) $agent['id'] ?>" id="irAgent<?= (int) $agent['id'] ?>" <?= in_array((int) $agent['id'], $ir['agent_ids'], true) ? 'checked' : '' ?>>
                                                <label class="form-check-label" for="irAgent<?= (int) $agent['id'] ?>"><?= esc($agent['name']) ?></label>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <div class="card border-0 shadow-sm mt-3">
                            <div class="card-body">
                                <h6 class="fw-bold mb-1">Response time target</h6>
                                <div class="text-muted small mb-3">Minutes a customer may wait for the first reply. When it passes, the assigned agent (or the team) gets an "overdue" alert, and the chat shows under the inbox "FRT exceeded" filter. Any reply, including a bot reply, stops the timer. Set 0 to switch it off. The timer runs around the clock, not only in business hours.</div>
                                <div class="col-md-4 px-0">
                                    <label class="form-label fw-semibold" for="irSla">Minutes</label>
                                    <input type="number" min="0" max="1440" class="form-control" name="ir_sla_minutes" id="irSla" value="<?= (int) ($ir['sla_minutes'] ?? 0) ?>">
                                </div>
                            </div>
                        </div>

                        <div class="card border-0 shadow-sm mt-3">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <div>
                                        <h6 class="mb-1 fw-bold">Customer satisfaction (CSAT)</h6>
                                        <div class="text-muted small">When an agent marks a WhatsApp chat as resolved, the customer is asked to reply 1 to 5. Needs an open 24-hour window and is asked at most once a day per chat. A rating of 1 or 2 alerts the assigned agent. Results show in Reports → Agent Performance.</div>
                                    </div>
                                    <div class="form-check form-switch fs-4 mb-0">
                                        <input class="form-check-input" type="checkbox" role="switch" name="ir_csat_enabled" value="1" id="irCsat" <?= ! empty($ir['csat_enabled']) ? 'checked' : '' ?>>
                                    </div>
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold" for="irCsatQ">Question</label>
                                        <textarea class="form-control" name="ir_csat_question" id="irCsatQ" rows="3" maxlength="500"><?= esc($ir['csat_question'] ?? '') ?></textarea>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold" for="irCsatT">Thank-you message</label>
                                        <textarea class="form-control" name="ir_csat_thanks" id="irCsatT" rows="3" maxlength="500"><?= esc($ir['csat_thanks'] ?? '') ?></textarea>
                                        <div class="form-text">Leave empty to send nothing after the rating.</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Payment Links Tab -->
                    <div class="tab-pane fade" id="tabPayments" role="tabpanel">
                        <?php $cp = $customerPayments ?? ['key_id' => '', 'key_secret' => '']; ?>
                        <div class="card border-0 shadow-sm">
                            <div class="card-body">
                                <h6 class="fw-bold mb-1">Collect payments from your customers</h6>
                                <div class="text-muted small mb-3">Add your own Razorpay API keys. Payments go straight to your Razorpay account. Agents then get a "Payment link" button in the inbox, and you are notified when a link is paid. This is separate from the platform wallet recharge. Leave the Key ID empty to switch it off.</div>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold" for="custRzpKeyId">Razorpay Key ID</label>
                                        <input type="text" class="form-control font-monospace" name="customer_rzp_key_id" id="custRzpKeyId" value="<?= esc($cp['key_id']) ?>" placeholder="rzp_live_xxxxxxxxxxxx" autocomplete="off">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold" for="custRzpKeySecret">Razorpay Key Secret</label>
                                        <input type="password" class="form-control font-monospace" name="customer_rzp_key_secret" id="custRzpKeySecret" value="<?= esc($cp['key_secret']) ?>" autocomplete="new-password" data-lpignore="true" data-1p-ignore="true">
                                        <div class="form-text">Stored encrypted. Leave unchanged to keep the saved secret.</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Abandoned cart reminders Tab -->
                    <div class="tab-pane fade" id="tabCartReminders" role="tabpanel">
                        <?= view('settings/_cart_reminders', get_defined_vars()) ?>
                    </div>

                    <!-- Developer API Keys Tab -->
                    <div class="tab-pane fade" id="tabApiKeys" role="tabpanel">
                        <div class="d-flex justify-content-between align-items-center mb-4 pb-2 border-bottom flex-wrap gap-2">
                            <div>
                                <h4 class="fw-bold mb-1"><i class="fas fa-key text-success me-2"></i>Developer REST API &amp; Secret Keys</h4>
                                <p class="text-muted small mb-0">Manage permanent API keys for external systems, WooCommerce, Shopify, CRM, and custom scripts.</p>
                            </div>
                            <a href="<?= site_url('api/docs') ?>" target="_blank" class="btn btn-sm btn-outline-secondary">
                                <i class="fas fa-book-open me-1"></i> Interactive API Docs
                            </a>
                            <?php if (! $platformMode): ?>
                            <a href="<?= site_url('webhook-endpoints') ?>" class="btn btn-sm btn-outline-secondary">
                                <i class="fas fa-share-square me-1"></i> Outgoing webhooks
                            </a>
                            <?php endif; ?>
                        </div>

                        <!-- Live API Base URL Card -->
                        <div class="card p-3 mb-4 border-0 shadow-sm" style="background: linear-gradient(135deg, #0b1329 0%, #1e293b 100%); color: #fff; border-radius: 12px;">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div>
                                    <span class="badge bg-success mb-1" style="font-size: 0.72rem; letter-spacing: 0.05em;">LIVE API BASE ENDPOINT</span>
                                    <div class="font-monospace fw-bold fs-6 text-warning" id="liveApiBaseUrlText"><?= esc(site_url('api/v1')) ?></div>
                                    <p class="small text-light opacity-75 mb-0" style="font-size: 0.8rem;">Use this endpoint URL in your external CRM, billing system, or Postman environment.</p>
                                </div>
                                <div class="d-flex gap-2">
                                    <button class="btn btn-sm btn-outline-light js-copy-api-url" type="button" data-url="<?= esc(site_url('api/v1'), 'attr') ?>">
                                        <i class="fas fa-copy me-1"></i> Copy Base URL
                                    </button>
                                    <a href="<?= site_url('api/v1/postman') ?>" class="btn btn-sm btn-warning text-dark fw-semibold">
                                        <i class="fas fa-file-arrow-down me-1"></i> Postman Collection
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- Generated Key Display Alert (Hidden by default) -->
                        <div id="newKeyAlert" class="alert alert-success d-none mb-4 shadow-sm border-2">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <div class="fw-bold text-success"><i class="fas fa-check-circle me-1"></i> New API Key Generated!</div>
                                <button type="button" class="btn-close" id="btnCloseKeyAlert"></button>
                            </div>
                            <p class="small text-dark mb-2">Make sure to copy your API key now. <strong>You will not be able to see it again!</strong></p>
                            <div class="input-group">
                                <input type="text" id="newKeySecretInput" class="form-control font-monospace fw-bold bg-white" readonly>
                                <button class="btn btn-wa" type="button" id="btnCopyNewKey">
                                    <i class="fas fa-copy me-1"></i> Copy Key
                                </button>
                            </div>
                        </div>

                        <?php if (! $platformMode): ?>
                        <!-- Connect AI (MCP); platform admins use Platform > AI connect (MCP) for all clients -->
                        <div class="card mb-4 border">
                            <button class="btn w-100 d-flex justify-content-between align-items-center text-start p-3" type="button" data-bs-toggle="collapse" data-bs-target="#mcpConnectBody" aria-expanded="false" aria-controls="mcpConnectBody">
                                <span><i class="fas fa-plug me-2"></i><strong>Connect AI (MCP)</strong> <span class="text-muted small ms-1">Claude, ChatGPT, Antigravity, Cursor</span></span>
                                <i class="fas fa-chevron-down small text-muted"></i>
                            </button>
                            <div class="collapse" id="mcpConnectBody">
                                <div class="px-3 pb-3 small">
                                    <p class="text-muted mb-2">For the JSON below, generate a key first; it fills in automatically. The URL needs no key: ChatGPT signs in with OAuth and the access it gets appears under Active API Keys, where you can revoke it.</p>
                                    <div class="fw-semibold mb-1">1. ChatGPT and other URL-based clients <span class="text-muted fw-normal">(Authentication: OAuth. ChatGPT finds the sign-in itself, no key or client id to paste)</span></div>
                                    <div class="input-group input-group-sm mb-3">
                                        <input type="text" class="form-control font-monospace" id="mcpUrlInput" readonly value="<?= esc(site_url('api/v1/mcp'), 'attr') ?>">
                                        <button class="btn btn-outline-secondary js-copy-api-url" type="button" data-url="<?= esc(site_url('api/v1/mcp'), 'attr') ?>"><i class="fas fa-copy me-1"></i> Copy URL</button>
                                    </div>
                                    <div class="fw-semibold mb-1">2. Claude, Antigravity, Cursor (JSON)</div>
                                    <div class="d-flex gap-2 flex-wrap mb-2">
                                        <a class="btn btn-sm btn-outline-secondary" href="<?= site_url('settings/mcp-server') ?>"><i class="fas fa-file-arrow-down me-1"></i> Download connector</a>
                                        <button class="btn btn-sm btn-wa ms-auto" type="button" id="btnCopyMcpConfig"><i class="fas fa-copy me-1"></i> Copy JSON</button>
                                    </div>
                                    <textarea id="mcpConfigJson" class="form-control font-monospace" style="font-size:0.75rem" rows="8" readonly
                                        data-base-url="<?= esc($mcpConnect['base_url'] ?? '', 'attr') ?>" data-tenant="<?= esc($mcpConnect['tenant'] ?? '', 'attr') ?>"></textarea>
                                    <div class="text-muted mt-1">Save the connector as <code>C:/sateri-mcp/sateri-mcp.mjs</code> (or change the path), then restart the client. Needs Node.js.</div>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- Generate Form Card -->
                        <div class="card p-3 mb-4 border bg-light">
                            <div class="row g-2 align-items-center">
                                <div class="col-md-7">
                                    <label class="form-label small fw-semibold mb-1" for="apiKeyNameInput">Key Description / Client Name</label>
                                    <input type="text" class="form-control form-control-sm" id="apiKeyNameInput" placeholder="e.g. WooCommerce Store, CRM Sync, Zapier" value="External API Client">
                                </div>
                                <div class="col-md-5 d-flex align-items-end">
                                    <button type="button" class="btn btn-sm btn-wa w-100" id="btnGenerateApiKey">
                                        <i class="fas fa-plus-circle me-1"></i> Generate Secret Key
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Existing API Keys Table -->
                        <h6 class="fw-bold mb-2">Active API Keys</h6>
                        <div class="table-responsive bg-white border rounded">
                            <table class="table table-hover align-middle mb-0" style="font-size: 0.85rem;" id="apiTokensTable">
                                <thead class="table-light">
                                    <tr>
                                        <th>Name</th>
                                        <th>Token Identifier</th>
                                        <th>Created</th>
                                        <th>Last Used</th>
                                        <th>Calls (30 days)</th>
                                        <th title="Contacts added through this key are sent to ElintOm (LMS) only when this is on">Customer Sync</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $tokens = $apiTokens ?? []; ?>
                                    <?php if (empty($tokens)): ?>
                                        <tr id="noApiTokensRow">
                                            <td colspan="7" class="text-center py-4 text-muted">
                                                <i class="fas fa-key fs-4 d-block mb-1 text-secondary opacity-50"></i>
                                                No API keys generated yet. Click "Generate Secret Key" above.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($tokens as $tk): ?>
                                            <tr id="tokenRow_<?= (int) $tk['id'] ?>">
                                                <td class="fw-semibold text-dark"><?= esc($tk['name']) ?></td>
                                                <td><code class="text-secondary">sc_live_••••<?= substr(hash('crc32', (string) $tk['id']), 0, 6) ?></code></td>
                                                <td class="text-muted"><?= esc($tk['created_at'] ?? '—') ?></td>
                                                <td>
                                                    <?= ! empty($tk['last_used_at']) ? '<span class="badge bg-success-subtle text-success">' . esc($tk['last_used_at']) . '</span>' : '<span class="text-muted">Never</span>' ?>
                                                </td>
                                                <td>
                                                    <?php $use = $apiUsage[(int) $tk['id']] ?? null; ?>
                                                    <?php if ($use): ?>
                                                        <span class="fw-semibold"><?= (int) $use['total'] ?></span>
                                                        <?php if ((int) $use['failed'] > 0): ?><span class="badge bg-danger-subtle text-danger ms-1"><?= (int) $use['failed'] ?> failed</span><?php endif; ?>
                                                        <div class="small text-muted"><?= (int) $use['ips'] ?> IP<?= (int) $use['ips'] === 1 ? '' : 's' ?></div>
                                                    <?php else: ?>
                                                        <span class="text-muted">0</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="form-check form-switch m-0">
                                                        <input class="form-check-input js-token-sync" type="checkbox" role="switch" data-id="<?= (int) $tk['id'] ?>" <?= (int) ($tk['customer_sync'] ?? 0) === 1 ? 'checked' : '' ?> <?= $canEditSettings ? '' : 'disabled' ?>>
                                                    </div>
                                                </td>
                                                <td class="text-end">
                                                    <button type="button" class="btn btn-xs btn-outline-danger js-delete-api-token" data-id="<?= (int) $tk['id'] ?>">
                                                        <i class="fas fa-trash-alt me-1"></i> Revoke
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <h6 class="fw-bold mt-4 mb-1">Recent API Calls</h6>
                        <p class="small text-muted mb-2">Last 50 requests made by external systems with an API key.</p>
                        <div class="table-responsive bg-white border rounded" style="max-height: 360px;">
                            <table class="table table-hover align-middle mb-0" style="font-size: 0.8rem;" id="apiRecentCallsTable">
                                <thead class="table-light">
                                    <tr>
                                        <th>Time</th>
                                        <th>API Key</th>
                                        <th>Request</th>
                                        <th>Status</th>
                                        <th>IP / Client</th>
                                        <th class="text-end">Time taken</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $calls = $apiRecentCalls ?? []; ?>
                                    <?php if (empty($calls)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center py-4 text-muted">No external API calls recorded yet.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($calls as $call): ?>
                                            <?php $code = (int) $call['status_code']; ?>
                                            <tr>
                                                <td class="text-muted text-nowrap"><?= esc($call['created_at'] ?? '') ?></td>
                                                <td class="fw-semibold"><?= esc($call['token_name'] ?: ('#' . (int) $call['token_id'])) ?></td>
                                                <td><span class="badge bg-light text-dark border me-1"><?= esc($call['method']) ?></span><code class="text-secondary"><?= esc($call['endpoint']) ?></code></td>
                                                <td><span class="badge <?= $code >= 400 ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success' ?>"><?= $code ?></span></td>
                                                <td>
                                                    <div><?= esc($call['ip_address'] ?? '') ?></div>
                                                    <div class="small text-muted text-truncate" style="max-width: 220px;" title="<?= esc($call['user_agent'] ?? '', 'attr') ?>"><?= esc($call['user_agent'] ?? '') ?></div>
                                                </td>
                                                <td class="text-end text-muted"><?= (int) $call['duration_ms'] ?> ms</td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="mt-4 p-3 bg-white rounded border">
                            <h6 class="fw-bold text-dark mb-1"><i class="fas fa-terminal text-primary me-2"></i>Quick Example Header</h6>
                            <p class="small text-muted mb-2">Include this header in all HTTP requests to your Sateri Connect endpoints:</p>
                            <pre class="p-2 bg-dark text-white rounded small m-0 code-font">X-API-Key: sc_live_YOUR_API_KEY_HERE</pre>
                        </div>
                    </div>
                </div>

                <?php if ($canEditSettings): ?>
                <div class="settings-footer">
                    <div class="settings-footer-copy">
                        <span class="settings-footer-hint">Changes apply after save</span>
                    </div>
                    <button type="submit" class="btn btn-wa"><i class="fas fa-save"></i> Save Settings</button>
                </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
</div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<?php if ($platformMode): ?>
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.all.min.js"></script>
<meta name="csrf-token" content="<?= csrf_hash() ?>">
<meta name="csrf-header" content="<?= esc(csrf_header()) ?>">
<script>
window.APP = window.APP || {
    baseUrl: <?= json_encode(rtrim(site_url(), '/')) ?>,
    csrfToken: <?= json_encode(csrf_hash()) ?>,
    csrfHeader: <?= json_encode(csrf_header()) ?>,
    csrfName: <?= json_encode(csrf_token()) ?>,
    liveNotif: false
};
</script>
<script src="<?= asset_url('assets/js/app.js') ?>"></script>
<?php endif; ?>
<script src="<?= asset_url('assets/js/cart-recovery.js') ?>"></script>
<script>
var SETTINGS_API = <?= json_encode($settingsBase) ?>;
$(function () {
    $('.toggle-secret').on('click', function () {
        var $input = $(this).closest('.input-group').find('input');
        var type = $input.attr('type') === 'password' ? 'text' : 'password';
        $input.attr('type', type);
        $(this).find('i').toggleClass('fa-eye fa-eye-slash');
    });

    $('#btnCopyExternalUrl').on('click', function () {
        var el = document.getElementById('webhookExternalUrl');
        el.select();
        navigator.clipboard.writeText(el.value).then(function () {
            APP.toast('Webhook URL copied');
        });
    });

    $('#btnCopyWebhook').on('click', function () {
        var el = document.getElementById('webhookUrl');
        if (!el) return;
        el.select();
        navigator.clipboard.writeText(el.value).then(function () {
            APP.toast('Webhook URL copied');
        });
    });

    function copyText(value, label) {
        if (!value) {
            APP.toast('Nothing to copy', 'warning');
            return;
        }
        navigator.clipboard.writeText(value).then(function () {
            APP.toast((label || 'Copied') + ' copied');
        }).catch(function () {
            APP.toast('Copy failed', 'error');
        });
    }

    function setStepBadge(id, done, doneText) {
        var $b = $('#' + id);
        $b.removeClass('text-bg-secondary text-bg-success')
            .addClass(done ? 'text-bg-success' : 'text-bg-secondary')
            .text(done ? (doneText || 'Done') : (doneText || 'Pending'));
        var $step = $b.closest('.settings-step');
        if ($step.length) {
            $step.toggleClass('is-done', !!done).toggleClass('is-pending', !done);
        }
    }

    function webhookSetup(action, extra) {
        var url = $('#webhookSetupWizard').data('setup-url') || (SETTINGS_API + '/setup-webhook');
        var payload = Object.assign({ action: action }, extra || {});
        return APP.post(url, payload);
    }

    $('#btnCopyVerifyToken').on('click', function () {
        copyText($('#webhookVerifyToken').val(), 'Verify token');
    });
    $('#btnCopyPublicCallback').on('click', function () {
        copyText($('#webhookPublicCallback').val(), 'Callback URL');
    });
    $('#btnCopySesWebhook').on('click', function () {
        copyText($('#sesWebhookUrl').val(), 'SES webhook URL');
    });

    $('#btnGenerateVerifyToken').on('click', function () {
        var $btn = $(this).prop('disabled', true);
        webhookSetup('generate_token')
            .done(function (res) {
                var token = (res.data && res.data.verify_token) || '';
                $('#webhookVerifyToken').val(token);
                $('input[name="cheerio_webhook_verify_token"]').val(token);
                $('input[name="meta_webhook_verify_token"]').val(token);
                setStepBadge('badgeStep1', true);
                APP.toast(res.message || 'Token saved', 'success');
            })
            .fail(function (xhr) {
                APP.toast((xhr.responseJSON && xhr.responseJSON.message) || 'Token generate failed', 'error');
            })
            .always(function () { $btn.prop('disabled', false); });
    });

    function savePublicWebhookUrl(raw, $btn) {
        var value = $.trim(raw || '');
        $btn.prop('disabled', true);
        webhookSetup('save_public_url', { webhook_public_base: value })
            .done(function (res) {
                var data = res.data || {};
                var remoteConfigured = data.remote_configured !== false;
                if (data.public_base) $('#webhookPublicBase').val(data.public_base);
                if (data.public_callback) $('#webhookPublicCallback').val(data.public_callback);
                setStepBadge('badgeStep2', true);
                setStepBadge('badgeStep3', remoteConfigured, remoteConfigured ? 'Synced' : 'Warning');
                APP.toast(res.message || 'Public URL saved', remoteConfigured ? 'success' : 'warning');
            })
            .fail(function (xhr) {
                APP.toast((xhr.responseJSON && xhr.responseJSON.message) || 'Save failed', 'error');
            })
            .always(function () { $btn.prop('disabled', false); });
    }

    $('#btnSavePublicBase').on('click', function () {
        savePublicWebhookUrl($('#webhookPublicBase').val(), $(this));
    });

    $('#btnAutoPublicBase').on('click', function () {
        var $btn = $(this).prop('disabled', true);
        webhookSetup('auto_public_url')
            .done(function (res) {
                var data = res.data || {};
                var remoteConfigured = data.remote_configured !== false;
                if (data.public_base) $('#webhookPublicBase').val(data.public_base);
                if (data.public_callback) {
                    $('#webhookPublicCallback').val(data.public_callback);
                    $('#webhookAutoSuggested').text(data.public_callback);
                }
                if (data.mode) {
                    $('#webhookModeBadge')
                        .text(data.mode === 'live' ? 'Live' : 'Local')
                        .toggleClass('text-bg-primary', data.mode === 'live')
                        .toggleClass('text-bg-warning', data.mode !== 'live');
                }
                $('#webhookSourceBadge').text(data.source || 'saved');
                setStepBadge('badgeStep2', true);
                setStepBadge('badgeStep3', remoteConfigured, remoteConfigured ? 'Synced' : 'Warning');
                APP.toast(res.message || 'Callback auto-saved', remoteConfigured ? 'success' : 'warning');
            })
            .fail(function (xhr) {
                var data = (xhr.responseJSON && xhr.responseJSON.data) || {};
                if (data.hint) $('#webhookAutoHint').text(data.hint);
                if (data.auto_callback) $('#webhookAutoSuggested').text(data.auto_callback);
                APP.toast((xhr.responseJSON && xhr.responseJSON.message) || 'Auto-detect failed', 'warning');
            })
            .always(function () { $btn.prop('disabled', false); });
    });

    $('#btnSavePublicCallback').on('click', function () {
        savePublicWebhookUrl($('#webhookPublicCallback').val(), $(this));
    });

    $('#btnTestWebhookChallenge').on('click', function () {
        var $btn = $(this).prop('disabled', true);
        $('#webhookSetupResult').text('Testing…');
        webhookSetup('test_challenge')
            .done(function (res) {
                var ok = !!(res.success || res.data);
                $('#webhookSetupResult').html(
                    '<span class="' + (res.success !== false ? 'text-success' : 'text-danger') + '">' +
                    (res.message || 'Done') + '</span>'
                );
                APP.toast(res.message || 'Test done', res.success === false ? 'error' : 'success');
            })
            .fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Test failed';
                $('#webhookSetupResult').html('<span class="text-danger">' + msg + '</span>');
                APP.toast(msg, 'error');
            })
            .always(function () { $btn.prop('disabled', false); });
    });

    // Deep-link: /settings#tabWebhooks (and other tabs)
    (function openHashTab() {
        var hash = window.location.hash || '';
        if (!hash) return;
        var tabBtn = document.querySelector('[data-bs-target="' + hash + '"]');
        if (tabBtn && window.bootstrap) {
            new bootstrap.Tab(tabBtn).show();
        } else if (tabBtn) {
            $(tabBtn).click();
        }
    })();

    $('#settingsTabs button[data-bs-toggle="tab"]').on('shown.bs.tab', function (e) {
        var target = e.target.getAttribute('data-bs-target');
        if (target && history.replaceState) {
            history.replaceState(null, '', target);
        }
    });

    $('#btnTestEmail').on('click', function () {
        var $btn = $(this);
        APP.prompt({ title: 'Send a test email', text: 'Email address to send it to', inputType: 'email', confirmText: 'Send' }).then(function (r) {
            if (!r.isConfirmed || !r.value) return;
            $btn.prop('disabled', true);
            APP.post(SETTINGS_API + '/test-email', { to: r.value })
                .done(function (res) { APP.toast(res.message || 'Email OK'); })
                .fail(function (xhr) { APP.toast((xhr.responseJSON && xhr.responseJSON.message) || 'Email test failed', 'error'); })
                .always(function () { $btn.prop('disabled', false); });
        });
    });

    function syncEmailProviderPanels() {
        var provider = $('input[name="email_provider"]:checked').val() || 'smtp';
        $('#panelEmailSmtp').toggleClass('d-none', provider !== 'smtp');
        $('#panelEmailCheerio').toggleClass('d-none', provider !== 'cheerio');
        $('#panelEmailSes').toggleClass('d-none', provider !== 'ses');
        $('#emailStage .wp-option').removeClass('is-active');
        $('input[name="email_provider"]:checked').closest('.wp-option').addClass('is-active');
        $('#emailStage').attr('data-email-provider', provider);
        var label = provider === 'ses' ? 'Amazon SES' : (provider === 'cheerio' ? 'External Email API' : 'SMTP');
        $('#emailLiveName').text(label);
    }

    $('input[data-email-provider-toggle]').on('change', syncEmailProviderPanels);
    syncEmailProviderPanels();

    function applyCheerioChecklist(data) {
        var items = (data && data.checklist) ? data.checklist : [];
        var byId = {};
        items.forEach(function (item) { byId[item.id] = item; });

        function setBadge(key, ok, detail) {
            var $b = $('[data-check="' + key + '"]');
            $b.removeClass('text-bg-secondary text-bg-success text-bg-danger text-bg-warning')
                .addClass(ok ? 'text-bg-success' : 'text-bg-danger')
                .text(ok ? 'OK' : 'Fix')
                .attr('title', detail || '');
        }

        setBadge('credentials', !!(byId.api_key && byId.api_key.ok), (byId.api_key && byId.api_key.detail) || '');
        setBadge('api', !!(byId.templates_api && byId.templates_api.ok), (byId.templates_api && byId.templates_api.detail) || '');
        setBadge('production', !!(data && data.ok), 'Live WABA required in provider dashboard');
        setBadge('template', !!(byId.approved_templates && byId.approved_templates.ok), (byId.approved_templates && byId.approved_templates.detail) || '');

        $('#goLiveDetails').text(JSON.stringify({
            ok: !!(data && data.ok),
            provider: 'External',
            templates_reachable: data && data.templates_reachable,
            template_count: data && data.template_count,
            approved_templates: data && data.approved_templates,
            checklist: items
        }, null, 2));
    }

    function applyMetaChecklist(data) {
        function setBadge(key, ok, detail) {
            var $b = $('[data-check="' + key + '"]');
            $b.removeClass('text-bg-secondary text-bg-success text-bg-danger text-bg-warning')
                .addClass(ok ? 'text-bg-success' : 'text-bg-danger')
                .text(ok ? 'OK' : 'Fix')
                .attr('title', detail || '');
        }
        var items = (data && data.checklist) ? data.checklist : [];
        var byId = {};
        items.forEach(function (item) { byId[item.id] = item; });
        var ok = !!(data && data.ok);
        setBadge('credentials', !!(byId.access_token && byId.access_token.ok && byId.phone_number_id && byId.phone_number_id.ok), (data && data.message) || '');
        setBadge('api', !!(byId.graph_api && byId.graph_api.ok), (byId.graph_api && byId.graph_api.detail) || (data && data.message) || '');
        setBadge('production', ok && !!(byId.webhook_fields && byId.webhook_fields.ok), 'Confirm live number + messages webhook field');
        setBadge(
            'template',
            !!(byId.approved_templates && byId.approved_templates.ok),
            (byId.approved_templates && byId.approved_templates.detail)
                || (byId.templates_api && byId.templates_api.detail)
                || 'Sync approved templates from this WABA (do not rely on hello_world sample)'
        );
        if ($('[data-check="webhook_fields"]').length) {
            setBadge(
                'webhook_fields',
                !!(byId.webhook_fields && byId.webhook_fields.ok),
                (byId.webhook_fields && byId.webhook_fields.detail) || 'Subscribe messages in Meta App Dashboard'
            );
        }
        var conn = (data && data.connection) ? data.connection : {};
        var summary = [
            'WhatsApp: ' + (conn.whatsapp || (ok ? 'Connected' : 'Not connected')),
            'WABA: ' + (conn.waba || ((byId.waba_id && byId.waba_id.ok) ? 'Connected' : 'Not connected')),
            'Phone Number: ' + (conn.phone_number || ((byId.phone_number_id && byId.phone_number_id.ok && byId.graph_api && byId.graph_api.ok) ? 'Connected' : 'Not connected')),
            'Templates: ' + (data && data.template_count != null ? data.template_count : '-'),
            'Approved: ' + (data && data.approved_templates != null ? data.approved_templates : '-'),
            'Pending: ' + (data && data.pending_templates != null ? data.pending_templates : '-'),
            'Rejected: ' + (data && data.rejected_templates != null ? data.rejected_templates : '-'),
            'hello_world on WABA: ' + ((data && data.hello_world_exists) ? 'yes' : 'no')
        ].join('\n');
        $('#goLiveDetails').text(summary + '\n\n' + JSON.stringify(data || {}, null, 2));
    }

    function runCheerioTest($btn, toast) {
        if ($btn) $btn.prop('disabled', true);
        $('#cheerioTestResult').text('Testing…');
        APP.post(SETTINGS_API + '/test-cheerio', {})
            .done(function (res) {
                var data = res.data || {};
                applyCheerioChecklist(data);
                var msg = res.message || (data.ok ? 'External OK' : 'Issues found');
                $('#cheerioTestResult').html('<span class="' + (data.ok ? 'text-success' : 'text-warning') + '">' + msg + '</span>');
                if (toast !== false) APP.toast(msg, data.ok ? 'success' : 'warning');
            })
            .fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'External test failed';
                $('#cheerioTestResult').html('<span class="text-danger">' + msg + '</span>');
                if (toast !== false) APP.toast(msg, 'error');
            })
            .always(function () { if ($btn) $btn.prop('disabled', false); });
    }

    function runMetaTest($btn, toast) {
        if ($btn) $btn.prop('disabled', true);
        $('#metaTestResult').text('Testing…');
        APP.post(SETTINGS_API + '/test-meta', {})
            .done(function (res) {
                var data = res.data || {};
                applyMetaChecklist(data);
                var msg = (data && data.message) || res.message || (data.ok ? 'Meta OK' : 'Issues found');
                $('#metaTestResult').html('<span class="' + (data.ok ? 'text-success' : 'text-warning') + '">' + $('<div>').text(msg).html() + '</span>');
                if (toast !== false) APP.toast(msg, data.ok ? 'success' : 'warning');
            })
            .fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Meta test failed';
                $('#metaTestResult').html('<span class="text-danger">' + $('<div>').text(msg).html() + '</span>');
                if (toast !== false) APP.toast(msg, 'error');
            })
            .always(function () { if ($btn) $btn.prop('disabled', false); });
    }

    function syncProviderPanels() {
        var provider = $('input[name="whatsapp_provider"]:checked').val() || 'cheerio';
        var isMeta = provider === 'meta';
        $('#panelCheerioCreds').toggleClass('d-none', isMeta);
        $('#panelMetaCreds').toggleClass('d-none', !isMeta);
        $('#wpStage .wp-option').removeClass('is-active');
        $('input[name="whatsapp_provider"]:checked').closest('.wp-option').addClass('is-active');
        $('#wpStage').attr('data-provider', provider);
        $('#goLiveChecklist').attr('data-provider', provider);
    }

    function updateProviderChrome(provider) {
        var isMeta = provider === 'meta';
        if (window.APP) {
            APP.whatsappProvider = provider;
            APP.whatsappProviderShort = isMeta ? 'Meta' : 'External';
            APP.whatsappProviderLabel = isMeta ? 'Meta Cloud API' : 'External Direct API';
        }
        var $chip = $('.provider-chip').first();
        if ($chip.length) {
            $chip
                .toggleClass('is-meta', isMeta)
                .toggleClass('is-cheerio', !isMeta)
                .attr('title', isMeta ? 'Meta Cloud API' : 'External Direct API')
                .html('<i class="' + (isMeta ? 'fab fa-meta' : 'fas fa-bolt') + '"></i> ' + (isMeta ? 'Meta' : 'External'));
        }
    }

    function persistActiveProvider(provider) {
        APP.post(SETTINGS_API + '/save', {
            section: 'provider',
            whatsapp_provider: provider
        })
            .done(function (res) {
                var data = (res && res.data) || {};
                var saved = data.provider || provider;
                $('input[name="whatsapp_provider"][value="' + saved + '"]').prop('checked', true);
                syncProviderPanels();
                updateProviderChrome(saved);
                if (window.APP && APP.toast) {
                    APP.toast((isMetaLabel(saved)) + ' is now active', 'success');
                }
            })
            .fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not save provider';
                if (window.APP && APP.toast) APP.toast(msg, 'error');
            });
    }

    function isMetaLabel(provider) {
        return provider === 'meta' ? 'Meta Cloud API' : 'External Direct API';
    }

    $('input[data-provider-toggle]').on('change', function () {
        syncProviderPanels();
        persistActiveProvider($(this).val());
    });

    $('#btnTestCheerio').on('click', function () { runCheerioTest($(this), true); });
    $('#btnTestMeta').on('click', function () { runMetaTest($(this), true); });


    $('#btnTestPageMessaging').on('click', function () {
        var $btn = $(this);
        $btn.prop('disabled', true);
        APP.post(SETTINGS_API + '/test-page-messaging', {})
            .done(function (res) {
                APP.toast((res && res.message) || 'Page messaging OK', (res && res.success) ? 'success' : 'error');
            })
            .fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Page messaging test failed';
                APP.toast(msg, 'error');
            })
            .always(function () { $btn.prop('disabled', false); });
    });
    $('#btnRefreshGoLive').on('click', function () {
        var provider = $('input[name="whatsapp_provider"]:checked').val() || 'cheerio';
        if (provider === 'meta') runMetaTest($(this), true);
        else runCheerioTest($(this), true);
    });

    function elintomPayload() {
        return {
            elintom_base_url: ($('#elintom_base_url').val() || '').toString().trim(),
            elintom_api_private_key: ($('#elintom_api_private_key').val() || '').toString(),
            elintom_enabled: $('#elintom_enabled').is(':checked') ? '1' : '0'
        };
    }

    function voiceAgentPayload() {
        return {
            voice_agent_url: ($('#voice_agent_url').val() || '').toString().trim(),
            voice_agent_api_key: ($('#voice_agent_api_key').val() || '').toString(),
            voice_agent_enabled: $('#voice_agent_enabled').is(':checked') ? '1' : '0',
            voice_agent_consent_ok: $('#voice_agent_consent_ok').is(':checked') ? '1' : '0',
            voice_agent_use_platform: $('#voice_agent_use_platform').is(':checked') ? '1' : '0',
            voice_agent_max_per_hour: $('#voice_agent_max_per_hour').val() || '50'
        };
    }

    function voiceAgentShow(ok, msg) {
        $('#voiceAgentResult').html('<span class="' + (ok ? 'text-success' : 'text-danger') + '">' + $('<div>').text(msg).html() + '</span>');
        APP.toast(msg, ok ? 'success' : 'error');
    }

    $('#aiAccExpand, #aiAccCollapse').on('click', function () {
        var open = this.id === 'aiAccExpand';
        $('.ai-acc-panel').each(function () {
            var c = bootstrap.Collapse.getOrCreateInstance(this, {toggle: false});
            open ? c.show() : c.hide();
        });
    });

    $('#voice_agent_enabled').on('change', function () {
        $('#voiceAgentEnabledLabel').text(this.checked ? 'Active' : 'Inactive');
    });

    $('#btnTestVoiceAgent').on('click', function () {
        var $btn = $(this);
        $btn.prop('disabled', true);
        $('#voiceAgentResult').html('<span class="text-muted">Testing…</span>');
        APP.post(SETTINGS_API + '/test-voice-agent', voiceAgentPayload())
            .done(function (res) { voiceAgentShow(!!(res && res.success), (res && res.message) || 'OK'); })
            .fail(function (xhr) { voiceAgentShow(false, (xhr.responseJSON && xhr.responseJSON.message) || 'Voice agent test failed'); })
            .always(function () { $btn.prop('disabled', false); });
    });

    $('#btnSaveVoiceAgent').on('click', function () {
        var $btn = $(this);
        $btn.prop('disabled', true);
        APP.post(SETTINGS_API + '/save', $.extend({ section: 'voiceagent' }, voiceAgentPayload()))
            .done(function (res) { voiceAgentShow(!(res && res.success === false), (res && res.message) || 'Voice agent settings saved'); })
            .fail(function (xhr) { voiceAgentShow(false, (xhr.responseJSON && xhr.responseJSON.message) || 'Could not save voice agent settings'); })
            .always(function () { $btn.prop('disabled', false); });
    });

    $('#elintom_enabled').on('change', function () {
        $('#elintomEnabledLabel').text(this.checked ? 'Active' : 'Inactive');
    });

    $('#btnTestElintOm').on('click', function () {
        var $btn = $(this);
        var $out = $('#elintomTestResult');
        $btn.prop('disabled', true);
        $out.html('<span class="text-muted">Testing ElintOm…</span>');
        APP.post(SETTINGS_API + '/test-elintom', elintomPayload())
            .done(function (res) {
                var ok = !!(res && res.success);
                var msg = (res && res.message) || (ok ? 'OK' : 'Failed');
                $out.html('<span class="' + (ok ? 'text-success' : 'text-danger') + '">' + $('<div>').text(msg).html() + '</span>');
                APP.toast(msg, ok ? 'success' : 'error');
            })
            .fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'ElintOm test failed';
                $out.html('<span class="text-danger">' + $('<div>').text(msg).html() + '</span>');
                APP.toast(msg, 'error');
            })
            .always(function () { $btn.prop('disabled', false); });
    });

    $('#btnRemoveElintOm').on('click', function () {
        var $btn = $(this);
        APP.confirm({
            title: 'Remove ElintOm connection?',
            text: 'The domain URL and private key are deleted and sync stops. Contacts already synced stay.',
            confirmText: 'Yes, remove'
        }).then(function (r) {
            if (!r.isConfirmed) { return; }
            $btn.prop('disabled', true);
            APP.post(SETTINGS_API + '/remove-elintom', {})
                .done(function (res) {
                    APP.toast((res && res.message) || 'ElintOm connection removed.', 'success');
                    window.location.reload();
                })
                .fail(function (xhr) {
                    APP.toast((xhr.responseJSON && xhr.responseJSON.message) || 'Could not remove the ElintOm connection', 'error');
                    $btn.prop('disabled', false);
                });
        });
    });

    $('#btnSyncElintOmSettings').on('click', function () {
        var $btn = $(this);
        var $out = $('#elintomTestResult');
        var html = $btn.html();
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Syncing…');
        $out.html('<span class="text-muted">Saving settings, then syncing…</span>');

        var saveData = $.extend({ section: 'elintom' }, elintomPayload());
        APP.post(SETTINGS_API + '/save', saveData)
            .done(function () {
                APP.post(SETTINGS_API + '/sync-elintom', {})
                    .done(function (res) {
                        var ok = !!(res && res.success);
                        var msg = (res && res.message) || 'Sync complete';
                        $out.html('<span class="' + (ok ? 'text-success' : 'text-danger') + '">' + $('<div>').text(msg).html() + '</span>');
                        APP.toast(msg, ok ? 'success' : 'error');
                    })
                    .fail(function (xhr) {
                        var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'ElintOm sync failed';
                        $out.html('<span class="text-danger">' + $('<div>').text(msg).html() + '</span>');
                        APP.toast(msg, 'error');
                    })
                    .always(function () { $btn.prop('disabled', false).html(html); });
            })
            .fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not save ElintOm settings';
                $out.html('<span class="text-danger">' + $('<div>').text(msg).html() + '</span>');
                APP.toast(msg, 'error');
                $btn.prop('disabled', false).html(html);
            });
    });

    $('#btnTestAi').on('click', function () {
        var $btn = $(this);
        var $out = $('#aiTestResult');
        var apiKey = ($('#aiApiKey').val() || '').toString().trim();
        var model = ($('#aiModel').val() || '').toString().trim();

        $btn.prop('disabled', true);
        $out.html('<span class="text-muted"><i class="fas fa-spinner fa-spin me-1"></i> Testing connection to Gemini API…</span>');

        APP.post(SETTINGS_API + '/test-ai', {
            api_key: apiKey,
            model: model
        })
            .done(function (res) {
                var ok = !!(res && res.success);
                var msg = (res && res.message) || (ok ? 'Connected' : 'Connection failed');
                $out.html('<span class="' + (ok ? 'text-success fw-semibold' : 'text-danger') + '">' + $('<div>').text(msg).html() + '</span>');
                APP.toast(msg, ok ? 'success' : 'error');
            })
            .fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Gemini API test failed';
                $out.html('<span class="text-danger">' + $('<div>').text(msg).html() + '</span>');
                APP.toast(msg, 'error');
            })
            .always(function () { $btn.prop('disabled', false); });
    });

    // MCP config JSON: placeholder until a key is generated, then filled with it.
    function renderMcpConfig(key) {
        var $t = $('#mcpConfigJson');
        if (!$t.length) { return; }
        var env = { SATERI_BASE_URL: $t.data('baseUrl'), SATERI_API_KEY: key || 'PASTE_YOUR_API_KEY' };
        if ($t.data('tenant')) { env.SATERI_TENANT_KEY = String($t.data('tenant')); }
        var url = $t.data('baseUrl') + '/api/v1/mcp' + ($t.data('tenant') ? '?tenant=' + encodeURIComponent($t.data('tenant')) : '');
        $('#mcpUrlInput').val(url);
        $('#mcpUrlInput').next('.js-copy-api-url').attr('data-url', url);
        $t.val(JSON.stringify({ mcpServers: { sateri: { command: 'node', args: ['C:/sateri-mcp/sateri-mcp.mjs'], env: env } } }, null, 2));
    }
    renderMcpConfig('');
    $('#btnCopyMcpConfig').on('click', function () {
        var el = document.getElementById('mcpConfigJson');
        el.select();
        if (navigator.clipboard) { navigator.clipboard.writeText(el.value); } else { document.execCommand('copy'); }
        APP.toast('MCP config copied.', 'success');
    });

    // Developer API Keys Handlers
    $('#btnGenerateApiKey').on('click', function () {
        var $btn = $(this);
        var name = $.trim($('#apiKeyNameInput').val()) || 'External API Client';
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Generating…');

        APP.post(SETTINGS_API + '/api-tokens/generate', { name: name })
            .done(function (res) {
                if (res && res.data && res.data.plain_text) {
                    var token = res.data.plain_text;
                    $('#newKeySecretInput').val(token);
                    renderMcpConfig(token);
                    $('#newKeyAlert').removeClass('d-none');
                    APP.toast('API Key generated! Copy it now.', 'success');

                    // Add row to table
                    $('#noApiTokensRow').remove();
                    var newRow =
                        '<tr id="tokenRow_' + res.data.id + '">' +
                            '<td class="fw-semibold text-dark">' + APP.escapeHtml(name) + '</td>' +
                            '<td><code class="text-secondary">sc_live_••••' + token.slice(-6) + '</code></td>' +
                            '<td class="text-muted">Just now</td>' +
                            '<td><span class="text-muted">Never</span></td>' +
                            '<td><span class="text-muted">0</span></td>' +
                            '<td><div class="form-check form-switch m-0"><input class="form-check-input js-token-sync" type="checkbox" role="switch" data-id="' + res.data.id + '"></div></td>' +
                            '<td class="text-end">' +
                                '<button type="button" class="btn btn-xs btn-outline-danger js-delete-api-token" data-id="' + res.data.id + '">' +
                                    '<i class="fas fa-trash-alt me-1"></i> Revoke' +
                                '</button>' +
                            '</td>' +
                        '</tr>';
                    $('#apiTokensTable tbody').prepend(newRow);
                } else {
                    APP.toast((res && res.message) || 'Failed to generate key', 'error');
                }
            })
            .fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Key generation failed';
                APP.toast(msg, 'error');
            })
            .always(function () {
                $btn.prop('disabled', false).html('<i class="fas fa-plus-circle me-1"></i> Generate Secret Key');
            });
    });

    $('#btnCopyNewKey').on('click', function () {
        var el = document.getElementById('newKeySecretInput');
        if (el) {
            el.select();
            if (navigator.clipboard) {
                navigator.clipboard.writeText(el.value);
            }
            var $b = $(this);
            $b.html('<i class="fas fa-check me-1"></i> Copied!');
            setTimeout(function () {
                $b.html('<i class="fas fa-copy me-1"></i> Copy Key');
            }, 2000);
            APP.toast('API Key copied to clipboard!', 'success');
        }
    });

    $('#btnCloseKeyAlert').on('click', function () {
        $('#newKeyAlert').addClass('d-none');
    });

    $(document).on('click', '.js-copy-api-url', function () {
        var url = $(this).attr('data-url');
        if (navigator.clipboard) {
            navigator.clipboard.writeText(url).then(function () { APP.toast('API base URL copied', 'success'); });
        } else {
            APP.toast(url, 'info');
        }
    });

    $(document).on('change', '.js-token-sync', function () {
        var $box = $(this);
        var on = $box.is(':checked');
        $box.prop('disabled', true);
        APP.post(SETTINGS_API + '/api-tokens/' + $box.attr('data-id') + '/sync', { enabled: on ? 1 : 0 })
            .done(function (res) {
                APP.toast((res && res.message) || 'Saved', 'success');
            })
            .fail(function (xhr) {
                $box.prop('checked', !on);
                APP.toast((xhr.responseJSON && xhr.responseJSON.message) || 'Could not change customer sync', 'error');
            })
            .always(function () { $box.prop('disabled', false); });
    });

    $(document).on('click', '.js-delete-api-token', function () {
        var id = $(this).attr('data-id');
        APP.confirm({
            title: 'Revoke this API key?',
            text: 'Any external systems using it will stop working immediately.',
            confirmText: 'Yes, revoke'
        }).then(function (r) {
            if (!r.isConfirmed) { return; }
            var $row = $('#tokenRow_' + id);
            APP.post(SETTINGS_API + '/api-tokens/' + id + '/delete', {})
                .done(function () {
                    $row.fadeOut(300, function () { $(this).remove(); });
                    APP.toast('API Key revoked', 'success');
                })
                .fail(function (xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to revoke key';
                    APP.toast(msg, 'error');
                });
        });
    });

    // Live update for Tenant Powered By Preview
    $('#tenantPoweredByName').on('input', function () {
        $('#tenantPbPreviewText').text($(this).val().trim() || 'Sateri Technologies');
    });
    $('#tenantPoweredByUrl').on('input', function () {
        $('#tenantPbPreviewLink').attr('href', $(this).val().trim() || '#');
    });
    $('#tenantPoweredByLogoInput').on('change', function (e) {
        if (e.target.files && e.target.files[0]) {
            var reader = new FileReader();
            reader.onload = function (ev) {
                $('#tenantPbPreviewImg').attr('src', ev.target.result).show();
            };
            reader.readAsDataURL(e.target.files[0]);
        }
    });
});
</script>
<script src="<?= base_url('assets/js/settings-facebook-leads.js') ?>"></script>
<?= $this->endSection() ?>
