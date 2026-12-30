<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\ActivityLogger;
use App\Libraries\TimeZoneOptions;
use CodeIgniter\HTTP\ResponseInterface;
use Config\MetaGraph;
use Config\Services;

/**
 * Application & WhatsApp provider (External / Meta) + SMTP settings.
 */
class Settings extends BaseController
{
    private bool $platformMode = false;

    private string $settingsBase = '';

    private string $platformClientKey = '';

    private string $platformClientName = '';

    /**
     * Platform super-admin is editing this client's tenant database.
     */
    public function enablePlatformClientMode(string $key, string $name): void
    {
        $this->platformMode         = true;
        $this->platformClientKey    = strtolower(trim($key));
        $this->platformClientName   = trim($name);
        $this->settingsBase         = rtrim(site_url('platform/clients/' . rawurlencode($this->platformClientKey) . '/settings'), '/');
    }

    /**
     * Safe wrapper: returns decoded JSON body or empty array if body is not JSON.
     */
    private function safeGetJSON(): array
    {
        try {
            $json = $this->request->getJSON(true);
            return is_array($json) ? $json : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Settings belong to the platform admin: a client's own users never open them, whatever role they have.
     * Allowed: the platform admin editing the client (platform mode), or working inside the client workspace.
     * $tenantAllowed lets one client-facing action through (the profile menu's Connect WhatsApp).
     */
    private function guardSettings(string $permission, bool $tenantAllowed = false): ?ResponseInterface
    {
        if ($this->platformMode && (int) session('platform_admin_id') > 0) {
            return null;
        }

        $platformAdminInside = (bool) session('platform_impersonating') && (int) session('platform_admin_id') > 0;
        if (! $platformAdminInside && ! $tenantAllowed) {
            if ($this->request->isAJAX()) {
                return $this->jsonResponse(false, null, 'Settings are managed by your platform administrator.', [], 403);
            }

            return permission_denied_response();
        }

        return $this->requirePermission($permission);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function applyPlatformView(array $data): array
    {
        if (! $this->platformMode) {
            return $data;
        }

        $name = $this->platformClientName !== '' ? $this->platformClientName : $this->platformClientKey;
        $data['layout']             = 'layouts/platform';
        $data['settingsBase']       = $this->settingsBase;
        $data['platformMode']       = true;
        $data['navActive']          = 'clients';
        $data['platformName']       = (string) session('platform_admin_name');
        $data['platformClientKey']  = $this->platformClientKey;
        $data['platformClientName'] = $name;
        $data['pageTitle']          = 'Settings · ' . $name;
        $data['title']              = $data['pageTitle'];

        return $data;
    }

    public function index(): string|ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.view')) {
            return $denied;
        }

        $settings = service('settingsService');
        $provider = $settings->getWhatsAppProvider();
        $emailProvider = $settings->getEmailProvider();
        $cheerio  = $settings->getCheerioConfig();
        $meta     = $settings->getMetaConfig();
        $activeWh = $settings->getActiveWebhookConfig();

        // Ensure active provider always has a verify token for Live Chat webhooks.
        if (trim((string) ($activeWh['verify_token'] ?? '')) === '') {
            $autoToken = 'whstapp_' . bin2hex(random_bytes(12));
            $settings->setActiveVerifyToken($autoToken);
            $activeWh = $settings->getActiveWebhookConfig();
            $cheerio  = $settings->getCheerioConfig();
            $meta     = $settings->getMetaConfig();
        }

        $cheerioDisplay = $cheerio;
        $cheerioDisplay['api_key']        = $this->maskSecret($cheerio['api_key']);
        $cheerioDisplay['webhook_secret'] = $this->maskSecret($cheerio['webhook_secret']);

        $metaDisplay = $meta;
        $metaDisplay['access_token']      = $this->maskSecret($meta['access_token']);
        $metaDisplay['app_secret']        = $this->maskSecret($meta['app_secret']);
        $metaDisplay['page_access_token'] = $this->maskSecret((string) ($meta['page_access_token'] ?? ''));
        $metaDisplay['two_step_pin']      = $this->maskSecret((string) ($meta['two_step_pin'] ?? ''));

        $embeddedSignup = (new \App\Libraries\MetaEmbeddedSignup($settings))->clientConfig();

        $webhookPublic = $settings->ensureLiveWebhookPublicBasePersisted();
        $localCallback = (string) ($webhookPublic['local_callback'] ?? site_url('webhooks'));
        $publicBase    = (string) ($webhookPublic['public_base'] ?? '');
        $publicCallback = (string) ($webhookPublic['public_callback'] ?? $localCallback);

        $sendGrid = $settings->getSendGridConfig();
        $sendGridDisplay = $sendGrid;
        $sendGridDisplay['api_key'] = $this->maskSecret($sendGrid['api_key']);

        $ses = $settings->getSesConfig();
        $sesDisplay = $ses;
        $sesDisplay['secret_key'] = $this->maskSecret($ses['secret_key']);

        $data = [
            'pageTitle' => 'Settings',
            'provider'  => $provider,
            'emailProvider' => $emailProvider,
            'cheerio'   => $cheerioDisplay,
            'meta'      => $metaDisplay,
            'fbLead'    => $this->fbLeadConfig(),
            'securityChecks' => (new \App\Libraries\SecurityChecks())->run(),
            'unsignedWebhooks' => [
                'canEdit'     => $this->canEditUnsignedWebhooks(),
                'allowed'     => (string) service('settingsService')->get('webhook_allow_unsigned', '0') === '1',
                'production'  => ENVIRONMENT === 'production',
            ],
            'embeddedSignup' => $embeddedSignup,
            'sendgrid'  => $sendGridDisplay,
            'ses'       => $sesDisplay,
            'cheerioEmail' => $settings->getCheerioEmailConfig(),
            'campaigns' => model(\App\Models\CampaignModel::class)
                ->select('id, name, status')
                ->orderBy('name', 'ASC')
                ->findAll(),
            'app'       => [
                'app_name'           => (string) $settings->get('app_name', 'WhatsApp Automation'),
                'app_tagline'        => (string) $settings->get('app_tagline', 'Automation console'),
                'app_timezone'       => (string) ($settings->get('app_timezone') ?: $settings->get('timezone', 'UTC')),
                'app_email'          => (string) $settings->get('app_email', ''),
                'app_url'            => (string) $settings->get('app_url', site_url()),
                'site_logo'          => (string) $settings->get('site_logo', ''),
                'site_favicon'       => (string) $settings->get('site_favicon', ''),
                'powered_by_enabled' => (string) $settings->get('powered_by_enabled', '1'),
                'powered_by_name'    => (string) $settings->get('powered_by_name', ''),
                'powered_by_url'     => (string) $settings->get('powered_by_url', ''),
                'powered_by_logo'    => (string) $settings->get('powered_by_logo', ''),
                'wa_quiet_hours_start' => (string) $settings->get('wa_quiet_hours_start', ''),
                'wa_quiet_hours_end'   => (string) $settings->get('wa_quiet_hours_end', ''),
                'wa_marketing_frequency_cap_days' => (string) service('whatsAppConsent')->marketingFrequencyCapDays(),
                'wa_auto_consent_request'         => service('whatsAppConsent')->autoConsentRequestEnabled() ? '1' : '0',
            ],
            'smtp' => [
                'smtp_host'       => (string) $settings->get('smtp_host', ''),
                'smtp_port'       => (string) $settings->get('smtp_port', '587'),
                'smtp_user'       => (string) $settings->get('smtp_user', ''),
                'smtp_password'   => $this->maskSecret((string) ($settings->get('smtp_password') ?: $settings->get('smtp_pass', ''))),
                'smtp_encryption' => (string) $settings->get('smtp_encryption', 'tls'),
                'smtp_from_email' => (string) $settings->get('smtp_from_email', ''),
                'smtp_from_name'  => (string) $settings->get('smtp_from_name', ''),
            ],
            'webhook' => [
                'provider'        => $activeWh['provider'],
                'verify_token'    => (string) $activeWh['verify_token'],
                'callback_url'    => $localCallback,
                'public_base'     => $publicBase,
                'public_callback' => $publicCallback,
                'external_key'    => \App\Libraries\WebhookValidator::externalUrlKey((string) $settings->get('cheerio_webhook_secret', ''), (string) \App\Libraries\TenantContext::get()),
                'mode'            => (string) ($webhookPublic['mode'] ?? 'local'),
                'source'          => (string) ($webhookPublic['source'] ?? 'none'),
                'auto_base'       => (string) ($webhookPublic['auto_base'] ?? ''),
                'auto_callback'   => (string) ($webhookPublic['auto_callback'] ?? ''),
                'hint'            => (string) ($webhookPublic['hint'] ?? ''),
                'step1_done'      => trim((string) $activeWh['verify_token']) !== '',
                'step2_done'      => $publicBase !== '' && str_starts_with($publicBase, 'https://'),
                'step3_ready'     => trim((string) $activeWh['verify_token']) !== ''
                    && $publicBase !== ''
                    && str_starts_with($publicBase, 'https://'),
            ],
            'timezoneOptions' => (new TimeZoneOptions())->grouped(),
        ];

        $elintomCfg = (new \App\Libraries\ElintOmCustomerSyncService($settings))->getConfig();
        $data['elintom'] = [
            'base_url'    => (string) ($elintomCfg['base_url'] ?? ''),
            'private_key' => $this->maskSecret((string) ($elintomCfg['private_key'] ?? '')),
            'enabled'     => ! empty($elintomCfg['enabled']),
        ];

        $voiceCfg = (new \App\Libraries\VoiceAgentLeadService())->getConfig();
        $data['voiceAgent'] = [
            'enabled'      => $voiceCfg['enabled'],
            'url'          => $voiceCfg['url'],
            'api_key'      => $this->maskSecret($voiceCfg['api_key']),
            'consent_ok'   => $voiceCfg['consent_ok'],
            'max_per_hour' => $voiceCfg['max_per_hour'],
            'use_platform' => $voiceCfg['use_platform'],
            'platform_ready' => (new \App\Libraries\VoiceAgentLeadService())->platformReady(),
            'webhook_url'    => site_url('webhooks/voice-agent' . ((string) \App\Libraries\TenantContext::get() !== '' ? '/' . \App\Libraries\TenantContext::get() : '')),
            'webhook_secret' => (new \App\Libraries\VoiceCallService())->secret(),
        ];

        $aiCfg = $settings->getAiConfig();
        $aiDisplay = $aiCfg;
        $aiDisplay['api_key'] = $this->maskSecret((string) $aiCfg['api_key']);
        $data['ai'] = $aiDisplay;
        $data['aiAgents'] = model(\App\Models\UserModel::class)->getActiveUsers();

        $data['businessHours'] = (new \App\Libraries\BusinessHours($settings))->config();
        $data['inboxRules']    = (new \App\Libraries\InboxRules($settings))->config();

        $payCfg = (new \App\Libraries\CustomerPaymentLinks($settings))->config();
        $data['customerPayments'] = [
            'key_id'     => $payCfg['key_id'],
            'key_secret' => $this->maskSecret($payCfg['key_secret']),
        ];

        $data['apiTokens'] = model(\App\Models\ApiTokenModel::class)->orderBy('id', 'DESC')->findAll(30);
        $data['mcpConnect'] = ['base_url' => rtrim(site_url('/'), '/'), 'tenant' => (string) \App\Libraries\TenantContext::get()];
        $apiLogModel = model(\App\Models\ApiRequestLogModel::class);
        $data['apiUsage']       = $apiLogModel->usageByToken(30);
        $data['apiRecentCalls'] = $apiLogModel->recent(50);

        $cart = new \App\Libraries\CartRecoveryService($settings);
        $tenantKey = (string) \App\Libraries\TenantContext::get();
        $data['cartCfg']       = $cart->config();
        $data['cartOverview']  = $cart->overview(50);
        $data['cartSecret']    = $cart->secret();
        $data['cartShopifySet'] = $cart->hasShopifySecret();
        $data['cartHealth']    = $cart->health();
        $data['cartTemplates'] = model(\App\Models\TemplateModel::class)->where('status', 'APPROVED')->orderBy('name', 'ASC')->findAll(200);
        $data['cartUrls']      = [];
        foreach (array_keys(\App\Libraries\CartRecoveryService::PLATFORMS) as $p) {
            $data['cartUrls'][$p] = site_url('webhooks/store/' . $p . ($tenantKey !== '' ? '/' . $tenantKey : ''));
        }

        return $this->render('settings/index', $this->applyPlatformView($data));
    }

    /**
     * Email Settings — sending domains (DNS / verification) and sender emails.
     */
    public function email(): string|ResponseInterface
    {
        // Client users keep Email Settings: the marketing footer address (email compliance) is theirs to set.
        if ($denied = $this->guardSettings('settings.view', true)) {
            return $denied;
        }

        $settings = service('settingsService');
        $provider = $settings->getEmailProvider();
        $ses      = $settings->getSesConfig();
        $rows     = model(\App\Models\EmailSenderModel::class)->orderBy('id', 'DESC')->findAll(300);

        $isSesRow = static fn (array $r): bool => ($r['provider'] ?? '') === \App\Libraries\SesIdentityService::PROVIDER;

        return $this->render('settings/email', $this->applyPlatformView([
            'pageTitle'     => 'Email Settings',
            'subtitle'      => 'Connect your sending domain, publish DNS records and manage From addresses.',
            'breadcrumb'    => [
                ['label' => 'Email Manager', 'url' => site_url('email-manager')],
                ['label' => 'Email Settings'],
            ],
            'isSes'         => $provider === \App\Libraries\SettingsService::EMAIL_PROVIDER_SES,
            'providerLabel' => $settings->emailProviderLabel($provider),
            'sesReady'      => trim($ses['access_key']) !== '' && trim($ses['secret_key']) !== '',
            'sesRegion'     => $ses['region'],
            'bounceTracking' => (new \App\Libraries\SesBounceTrackingService($settings))->status(false),
            'inboundEmail'   => (new \App\Libraries\SesInboundService($settings))->status(false),
            'fromEmail'     => $ses['from_email'],
            'fromName'      => $ses['from_name'],
            'marketingFromEmail' => $ses['marketing_from_email'],
            'marketingFromName'  => $ses['marketing_from_name'],
            'companyAddress' => \App\Libraries\EmailTracking::companyAddress(),
            'reputation'    => (new \App\Libraries\EmailReputationGuard())->status(),
            'domains'       => array_values(array_filter($rows, static fn ($r) => ($r['type'] ?? '') === 'domain' && $isSesRow($r))),
            'senders'       => array_values(array_filter($rows, static fn ($r) => ($r['type'] ?? '') === 'sender' && $isSesRow($r))),
        ]));
    }

    public function save(): ResponseInterface
    {
        // A client user may save only the email compliance address; every other section is the platform admin's.
        $clientSection = (string) ($this->request->getPost('section') ?? '') === 'email_compliance';
        if ($denied = $this->guardSettings('settings.edit', $clientSection)) {
            return $denied;
        }

        $settings = service('settingsService');
        $section  = (string) ($this->request->getPost('section') ?? 'all');
        $metaWebhookSync = null;

        try {
            // Refuse a duplicate ElintOm before any other setting of this save is written.
            if (in_array($section, ['all', 'elintom'], true)) {
                $elintomCheck = ['base_url' => trim((string) $this->request->getPost('elintom_base_url'))];
                $elintomKey   = trim((string) $this->request->getPost('elintom_api_private_key'));
                if ($elintomKey !== '' && ! str_contains($elintomKey, '•')) {
                    $elintomCheck['private_key'] = $elintomKey;
                }
                (new \App\Libraries\ElintOmCustomerSyncService($settings))->assertNotUsedByAnotherClient($elintomCheck);
            }

            if (in_array($section, ['all', 'email', 'provider'], true)) {
                $emailProviderPost = strtolower(trim((string) $this->request->getPost('email_provider')));
                if ($emailProviderPost === '') {
                    $json = $this->safeGetJSON();
                    if (is_array($json)) {
                        $emailProviderPost = strtolower(trim((string) ($json['email_provider'] ?? '')));
                    }
                }
                if (in_array($emailProviderPost, ['smtp', 'sendgrid', 'cheerio', 'ses'], true)) {
                    $settings->setEmailProvider($emailProviderPost);
                } elseif ($section === 'email' && $emailProviderPost !== '') {
                    return $this->jsonResponse(false, null, 'Choose SMTP, SendGrid, External, or Amazon SES.', [], 422);
                }
            }

            if (in_array($section, ['all', 'sendgrid', 'email'], true)) {
                $sendGrid = [
                    'from_email'             => trim((string) $this->request->getPost('sendgrid_from_email')),
                    'from_name'              => trim((string) $this->request->getPost('sendgrid_from_name')),
                    'sender_id'              => trim((string) $this->request->getPost('sendgrid_sender_id')),
                    'suppression_group_id'   => trim((string) $this->request->getPost('sendgrid_suppression_group_id')),
                    'custom_unsubscribe_url' => trim((string) $this->request->getPost('sendgrid_custom_unsubscribe_url')),
                    'ip_pool'                => trim((string) $this->request->getPost('sendgrid_ip_pool')),
                ];

                $apiKey = trim((string) $this->request->getPost('sendgrid_api_key'));
                if ($apiKey !== '' && ! str_contains($apiKey, '•')) {
                    $sendGrid['api_key'] = $apiKey;
                }

                $settings->setSendGridConfig(array_filter(
                    $sendGrid,
                    static fn ($v) => $v !== null && $v !== ''
                ));
            }

            if (in_array($section, ['all', 'ses', 'email'], true)) {
                $ses = [
                    'access_key' => trim((string) $this->request->getPost('ses_access_key')),
                    'region'     => trim((string) $this->request->getPost('ses_region')),
                    'from_email' => trim((string) $this->request->getPost('ses_from_email')),
                    'from_name'  => trim((string) $this->request->getPost('ses_from_name')),
                ];

                $secretKey = trim((string) $this->request->getPost('ses_secret_key'));
                if ($secretKey !== '' && ! str_contains($secretKey, '•')) {
                    $ses['secret_key'] = $secretKey;
                }

                $settings->setSesConfig(array_filter(
                    $ses,
                    static fn ($v) => $v !== null && $v !== ''
                ));

                // Optional fields may be cleared (empty = use account quota / no config set / re-pin topic).
                if ($this->request->getPost('ses_max_send_rate') !== null) {
                    $rate = trim((string) $this->request->getPost('ses_max_send_rate'));
                    $settings->setSesConfig([
                        'configuration_set' => trim((string) $this->request->getPost('ses_configuration_set')),
                        'max_send_rate'     => $rate === '' ? '' : (string) max(1, min(1000, (float) $rate)),
                        'sns_topic_arn'     => trim((string) $this->request->getPost('ses_sns_topic_arn')),
                    ]);
                }
            }

            if (in_array($section, ['all', 'email', 'email_compliance'], true) && $this->request->getPost('email_company_address') !== null) {
                $address = trim(str_replace("\r\n", "\n", (string) $this->request->getPost('email_company_address')));
                $settings->set('email_company_address', mb_substr($address, 0, 500), 'email');
            }

            if (in_array($section, ['all', 'cheerio_email', 'email'], true)) {
                $campaign = trim((string) $this->request->getPost('cheerio_email_campaign_name'));
                if ($campaign !== '') {
                    $settings->setCheerioEmailConfig(['default_campaign' => $campaign]);
                }
            }

            if (in_array($section, ['all', 'provider', 'cheerio', 'meta'], true)) {
                $providerPost = strtolower(trim((string) $this->request->getPost('whatsapp_provider')));
                // JSON body fallback (AJAX provider switch)
                if ($providerPost === '') {
                    $json = $this->safeGetJSON();
                    if (is_array($json)) {
                        $providerPost = strtolower(trim((string) ($json['whatsapp_provider'] ?? '')));
                    }
                }
                if (in_array($providerPost, ['cheerio', 'meta'], true)) {
                    $settings->setWhatsAppProvider($providerPost);
                } elseif ($section === 'provider') {
                    return $this->jsonResponse(false, null, 'Choose External or Meta.', [], 422);
                }
            }

            if (in_array($section, ['all', 'cheerio'], true)) {
                $cheerio = [
                    'verify_token'  => $this->request->getPost('cheerio_webhook_verify_token'),
                    'display_phone' => $this->request->getPost('cheerio_display_phone'),
                ];

                $apiKey = trim((string) $this->request->getPost('cheerio_api_key'));
                if ($apiKey !== '' && ! str_contains($apiKey, '•')) {
                    $cheerio['api_key'] = $apiKey;
                }

                $secret = trim((string) $this->request->getPost('cheerio_webhook_secret'));
                if ($secret !== '' && ! str_contains($secret, '•')) {
                    $cheerio['webhook_secret'] = $secret;
                }

                // Keep only fields actually present in the request. Empty strings are allowed through
                // so the user can clear the display number / verify token; masked secrets (api_key,
                // webhook_secret) are added above only when non-blank, so blanks never overwrite them.
                $settings->setCheerioConfig(array_filter(
                    $cheerio,
                    static fn ($v) => $v !== null
                ));
            }

            if (in_array($section, ['all', 'meta'], true)) {
                $meta = [
                    'phone_number_id'         => trim((string) $this->request->getPost('meta_phone_number_id')),
                    'waba_id'                 => trim((string) $this->request->getPost('meta_waba_id')),
                    'app_id'                  => trim((string) $this->request->getPost('meta_app_id')),
                    'embedded_config_id'      => trim((string) $this->request->getPost('meta_embedded_config_id')),
                    'api_version'             => MetaGraph::usable((string) $this->request->getPost('meta_api_version')),
                    'verify_token'            => $this->request->getPost('meta_webhook_verify_token'),
                    'page_id'                 => trim((string) $this->request->getPost('meta_page_id')),
                    'instagram_account_id'    => trim((string) $this->request->getPost('meta_instagram_account_id')),
                    'inbox_instagram_enabled' => $this->request->getPost('inbox_instagram_enabled') ? '1' : '0',
                    'inbox_messenger_enabled' => $this->request->getPost('inbox_messenger_enabled') ? '1' : '0',
                ];

                $token = trim((string) $this->request->getPost('meta_access_token'));
                if ($token !== '' && ! str_contains($token, '•')) {
                    $meta['access_token'] = $token;
                }

                $secret = trim((string) $this->request->getPost('meta_webhook_secret'));
                if ($secret !== '' && ! str_contains($secret, '•')) {
                    $meta['app_secret'] = $secret;
                }

                $pageToken = trim((string) $this->request->getPost('meta_page_access_token'));
                if ($pageToken !== '' && ! str_contains($pageToken, '•')) {
                    $meta['page_access_token'] = $pageToken;
                }

                $pin = trim((string) $this->request->getPost('meta_two_step_pin'));
                if ($pin !== '' && ! str_contains($pin, '•')) {
                    if (preg_match('/^\d{6}$/', $pin) !== 1) {
                        return $this->jsonResponse(false, null, 'Meta two-step PIN must be exactly 6 digits.', [], 422);
                    }
                    $meta['two_step_pin'] = $pin;
                }

                $settings->setMetaConfig(array_filter(
                    $meta,
                    static fn ($v) => $v !== null && $v !== ''
                ));

                if ($this->request->getPost('meta_lead_config_id') !== null) {
                    $leadConfigId = trim((string) $this->request->getPost('meta_lead_config_id'));
                    if ($leadConfigId !== '' && preg_match('/^\d{5,32}$/', $leadConfigId) !== 1) {
                        return $this->jsonResponse(false, null, 'Lead Login Config ID must be the numeric Facebook configuration ID.', [], 422);
                    }
                    $settings->setMetaConfig(['lead_config_id' => $leadConfigId]);
                    log_activity('update', 'settings', 'Updated Facebook lead login configuration', [
                        'has_config' => $leadConfigId !== '',
                    ]);
                }

                if (trim((string) ($meta['page_id'] ?? '')) !== '') {
                    try {
                        $pageApi = new \App\Libraries\MetaPageMessagingAPI();
                        if ($pageApi->isConfigured()) {
                            $pageApi->ensureLeadgenSubscription();
                            // The default Page is also kept in the list of connected Pages.
                            $freshMeta = $settings->getMetaConfig();
                            $pageModel = model(\App\Models\MetaPageModel::class);
                            $pageModel->savePage((string) $freshMeta['page_id'], '', (string) $freshMeta['page_access_token'], (string) ($freshMeta['instagram_account_id'] ?? ''));
                            $pageModel->markSubscribed((string) $freshMeta['page_id']);
                        }
                    } catch (\Throwable $e) {
                        log_message('warning', 'Facebook Lead Ads subscribe skipped: {msg}', ['msg' => $e->getMessage()]);
                    }
                }
            }

            // Live Chat webhook public HTTPS base (ngrok / production domain)
            if (in_array($section, ['all', 'cheerio', 'meta', 'webhooks'], true)) {
                $publicBase = trim((string) $this->request->getPost('webhook_public_base'));
                if ($publicBase !== '') {
                    $publicBase = $settings->normalizeHttpsOrigin($publicBase);
                    $settings->set('webhook_public_base', $publicBase, 'whatsapp');
                    $settings->syncWebhookHostRoute($publicBase);
                }
            }

            // Accept unsigned webhooks: only a platform admin may change it, and it never works in production.
            if (in_array($section, ['all', 'webhooks'], true)
                && $this->canEditUnsignedWebhooks()
                && $this->request->getPost('webhook_allow_unsigned_present') !== null) {
                $allow = $this->request->getPost('webhook_allow_unsigned') === '1' ? '1' : '0';
                $settings->set('webhook_allow_unsigned', $allow, 'webhooks');
                log_activity('update', 'settings', 'Unsigned webhooks ' . ($allow === '1' ? 'allowed' : 'refused'), ['value' => $allow]);
            }

            // Facebook login also asks for ads_management (ad and campaign name on leads). Only after Meta approved it.
            if (in_array($section, ['all', 'meta', 'webhooks'], true)
                && $this->canEditUnsignedWebhooks()
                && $this->request->getPost('fb_ads_management_present') !== null) {
                $settings->set('fb_login_ads_management', $this->request->getPost('fb_ads_management') === '1' ? '1' : '0', 'meta');
            }

            if (in_array($section, ['all', 'app'], true)) {
                $appKeys = [
                    'app_name'        => 'general',
                    'app_tagline'     => 'general',
                    'app_timezone'    => 'general',
                    'app_email'       => 'general',
                    'app_url'         => 'general',
                    'powered_by_name' => 'general',
                    'powered_by_url'  => 'general',
                ];
                foreach ($appKeys as $key => $group) {
                    $val = $this->request->getPost($key);
                    if ($val !== null) {
                        $settings->set($key, (string) $val, $group);
                        if ($key === 'app_timezone') {
                            $settings->set('timezone', (string) $val, $group);
                        }
                    }
                }

                $quietStart = $this->request->getPost('wa_quiet_hours_start');
                $quietEnd   = $this->request->getPost('wa_quiet_hours_end');
                if ($quietStart !== null || $quietEnd !== null) {
                    $quietStart = substr(trim((string) $quietStart), 0, 5);
                    $quietEnd   = substr(trim((string) $quietEnd), 0, 5);
                    $bothEmpty  = $quietStart === '' && $quietEnd === '';
                    $valid      = \App\Libraries\WhatsAppSendWindow::isValidTime($quietStart)
                        && \App\Libraries\WhatsAppSendWindow::isValidTime($quietEnd)
                        && $quietStart !== $quietEnd;
                    if (! $bothEmpty && ! $valid) {
                        return $this->jsonResponse(false, null, 'WhatsApp quiet hours need both a start and an end time (HH:MM), and they must be different. Leave both empty to turn quiet hours off.', [], 422);
                    }
                    $settings->set('wa_quiet_hours_start', $quietStart, 'whatsapp');
                    $settings->set('wa_quiet_hours_end', $quietEnd, 'whatsapp');
                }

                $capDays = $this->request->getPost('wa_marketing_frequency_cap_days');
                if ($capDays !== null) {
                    $capDays = trim((string) $capDays);
                    if ($capDays === '' || ! ctype_digit($capDays) || (int) $capDays > 30) {
                        return $this->jsonResponse(false, null, 'Marketing frequency cap must be a whole number of days from 0 to 30 (0 turns the cap off).', [], 422);
                    }
                    $settings->set('wa_marketing_frequency_cap_days', (string) (int) $capDays, 'whatsapp');
                }

                $autoConsent = $this->request->getPost('wa_auto_consent_request');
                if ($autoConsent !== null) {
                    $settings->set('wa_auto_consent_request', (string) $autoConsent === '1' ? '1' : '0', 'whatsapp');
                }

                $pbEnabled = $this->request->getPost('powered_by_enabled') ? '1' : '0';
                $settings->set('powered_by_enabled', $pbEnabled, 'general');

                if ((string) $this->request->getPost('remove_site_logo') === '1') {
                    $this->deleteBrandingFile((string) $settings->get('site_logo', ''));
                    $settings->set('site_logo', '', 'general');
                }
                if ((string) $this->request->getPost('remove_site_favicon') === '1') {
                    $this->deleteBrandingFile((string) $settings->get('site_favicon', ''));
                    $settings->set('site_favicon', '', 'general');
                }
                if ((string) $this->request->getPost('remove_powered_by_logo') === '1') {
                    $this->deleteBrandingFile((string) $settings->get('powered_by_logo', ''));
                    $settings->set('powered_by_logo', '', 'general');
                }

                $this->saveBrandingUpload($settings, 'site_logo', [
                    'image/png', 'image/jpeg', 'image/webp', 'image/gif',
                ], 2 * 1024 * 1024);
                $this->saveBrandingUpload($settings, 'site_favicon', [
                    'image/png', 'image/x-icon', 'image/vnd.microsoft.icon', 'image/jpeg', 'image/webp', 'image/gif',
                ], 512 * 1024);
                $this->saveBrandingUpload($settings, 'powered_by_logo', [
                    'image/png', 'image/jpeg', 'image/webp', 'image/gif',
                ], 1024 * 1024);
            }

            if (in_array($section, ['all', 'smtp'], true)) {
                $smtpMap = [
                    'smtp_host'       => false,
                    'smtp_port'       => false,
                    'smtp_user'       => false,
                    'smtp_encryption' => false,
                    'smtp_from_email' => false,
                    'smtp_from_name'  => false,
                    'smtp_password'   => true,
                ];

                foreach ($smtpMap as $key => $encrypted) {
                    $val = $this->request->getPost($key);
                    if ($val === null && $key === 'smtp_password') {
                        $val = $this->request->getPost('smtp_pass');
                    }
                    if ($val === null) {
                        continue;
                    }
                    $val = (string) $val;
                    if ($encrypted && (str_contains($val, '•') || $val === '')) {
                        continue;
                    }
                    $settings->set($key, $val, 'smtp', $encrypted);
                    if ($key === 'smtp_password') {
                        $settings->set('smtp_pass', $val, 'smtp', true);
                    }
                }

                $this->applySmtpConfig();
            }

            if (in_array($section, ['all', 'elintom'], true)) {
                $elintom = new \App\Libraries\ElintOmCustomerSyncService($settings);
                $payload = [
                    'base_url' => trim((string) $this->request->getPost('elintom_base_url')),
                ];
                if ($this->request->getPost('elintom_enabled') !== null) {
                    $payload['enabled'] = (string) $this->request->getPost('elintom_enabled') === '1';
                }
                $privateKey = trim((string) $this->request->getPost('elintom_api_private_key'));
                if ($privateKey !== '' && ! str_contains($privateKey, '•')) {
                    $payload['private_key'] = $privateKey;
                }
                $elintom->setConfig($payload);
            }

            if ($section === 'voiceagent') {
                $voice   = new \App\Libraries\VoiceAgentLeadService();
                $payload = [
                    'url'          => trim((string) $this->request->getPost('voice_agent_url')),
                    'enabled'      => (string) $this->request->getPost('voice_agent_enabled') === '1',
                    'consent_ok'   => (string) $this->request->getPost('voice_agent_consent_ok') === '1',
                    'max_per_hour' => (int) ($this->request->getPost('voice_agent_max_per_hour') ?: 50),
                    'use_platform' => (string) $this->request->getPost('voice_agent_use_platform') === '1',
                ];
                $voiceKey = trim((string) $this->request->getPost('voice_agent_api_key'));
                if ($voiceKey !== '' && ! str_contains($voiceKey, '•')) {
                    $payload['api_key'] = $voiceKey;
                }
                $voice->setConfig($payload);
                log_activity('update', 'settings', 'AI voice agent settings saved', ['enabled' => $payload['enabled']]);
            }

            if (in_array($section, ['all', 'ai'], true)) {
                $aiPayload = [
                    'enabled'                 => $this->request->getPost('ai_enabled') ? '1' : '0',
                    'provider'                => trim((string) $this->request->getPost('ai_provider')) ?: 'gemini',
                    'model'                   => trim((string) $this->request->getPost('ai_model')) ?: 'gemini-flash-latest',
                    'system_prompt'           => trim((string) $this->request->getPost('ai_system_prompt')),
                    'business_name'           => trim((string) $this->request->getPost('ai_business_name')),
                    'max_consecutive_replies' => (int) ($this->request->getPost('ai_max_consecutive_replies') ?? 3),
                    'cooldown_seconds'        => (int) ($this->request->getPost('ai_cooldown_seconds') ?? 3),
                    'human_keywords'          => trim((string) $this->request->getPost('ai_human_keywords')),
                    'handoff_user_id'         => max(0, (int) $this->request->getPost('ai_handoff_user_id')),
                    'handoff_message'         => trim(mb_substr((string) $this->request->getPost('ai_handoff_message'), 0, 500)),
                ];

                $aiKey = trim((string) $this->request->getPost('ai_api_key'));
                if ($aiKey !== '' && ! str_contains($aiKey, '•')) {
                    $aiPayload['api_key'] = $aiKey;
                }

                $settings->setAiConfig($aiPayload);
            }

            if (in_array($section, ['all', 'payments'], true) && $this->request->getPost('customer_rzp_key_id') !== null) {
                $paySecret = trim((string) $this->request->getPost('customer_rzp_key_secret'));
                $payResult = (new \App\Libraries\CustomerPaymentLinks($settings))->saveConfig(
                    (string) $this->request->getPost('customer_rzp_key_id'),
                    str_contains($paySecret, '•') ? '' : $paySecret
                );
                if (! $payResult['ok']) {
                    return $this->jsonResponse(false, null, $payResult['message'], [], $payResult['status']);
                }
                log_activity('update', 'settings', 'Updated customer payment (Razorpay) keys');
            }

            if (in_array($section, ['all', 'inbox_rules'], true)) {
                $rules = (new \App\Libraries\InboxRules($settings))->save([
                    'auto_assign' => $this->request->getPost('ir_auto_assign'),
                    'agent_ids'   => (array) $this->request->getPost('ir_agents'),
                    'sla_minutes' => (int) $this->request->getPost('ir_sla_minutes'),
                    'csat_enabled'  => $this->request->getPost('ir_csat_enabled'),
                    'csat_question' => $this->request->getPost('ir_csat_question'),
                    'csat_thanks'   => $this->request->getPost('ir_csat_thanks'),
                ]);
                if (! $rules['ok']) {
                    return $this->jsonResponse(false, null, $rules['message'], [], $rules['status']);
                }
            }

            if (in_array($section, ['all', 'business_hours'], true)) {
                $hours = (new \App\Libraries\BusinessHours($settings))->save([
                    'enabled'      => $this->request->getPost('bh_enabled'),
                    'away_message' => $this->request->getPost('bh_away_message'),
                    'open'         => (array) $this->request->getPost('bh_open'),
                    'from'         => (array) $this->request->getPost('bh_from'),
                    'to'           => (array) $this->request->getPost('bh_to'),
                ]);
                if (! $hours['ok']) {
                    return $this->jsonResponse(false, null, $hours['message'], [], $hours['status']);
                }
            }

            // Saving Meta/Webhook settings also performs the Graph API equivalent of
            // Meta Dashboard's "Verify and save" for this configured App + WABA.
            if (
                $settings->isMetaProvider()
                && in_array($section, ['all', 'provider', 'meta', 'webhooks'], true)
            ) {
                try {
                    $resolved = $settings->resolveWebhookPublicConfig();
                    $callback = trim((string) ($resolved['public_callback'] ?? ''));
                    $metaWebhookSync = (new \App\Libraries\MetaCloudAPI($settings))
                        ->subscribeWabaWebhook($callback);
                } catch (\Throwable $e) {
                    log_message('warning', 'Settings saved but Meta webhook sync failed: {msg}', [
                        'msg' => $e->getMessage(),
                    ]);
                    $metaWebhookSync = [
                        'ok'               => false,
                        'fully_configured' => false,
                        'error'            => $e->getMessage(),
                    ];
                }
            }

            (new ActivityLogger())->log('update', 'settings', 'Settings updated', [
                'section'  => $section,
                'provider' => $settings->getWhatsAppProvider(),
                'meta_webhook_synced' => is_array($metaWebhookSync)
                    ? ! empty($metaWebhookSync['fully_configured'])
                    : null,
                'tenant_key'        => $this->platformClientKey !== '' ? $this->platformClientKey : null,
                'platform_admin_id' => $this->platformMode ? (int) session('platform_admin_id') : null,
            ]);

            $saveMessage = 'Settings saved successfully.';
            if (is_array($metaWebhookSync)) {
                if (! empty($metaWebhookSync['fully_configured'])) {
                    $saveMessage .= ' Meta callback URL, verify token, webhook fields, and WABA override were synced.';
                } else {
                    $syncError = trim((string) (
                        $metaWebhookSync['error']
                        ?? $metaWebhookSync['webhook_fields']['error']
                        ?? 'Meta did not confirm the complete webhook configuration.'
                    ));
                    $saveMessage .= ' Meta webhook sync warning: ' . $syncError;
                }
            }

            if ($this->request->isAJAX()) {
                return $this->jsonResponse(true, [
                    'provider'       => $settings->getWhatsAppProvider(),
                    'provider_short' => $settings->isMetaProvider() ? 'Meta' : 'External',
                    'provider_label' => $settings->isMetaProvider() ? 'Meta Cloud API' : 'External Direct API',
                    'email_provider' => $settings->getEmailProvider(),
                    'email_provider_label' => $this->emailProviderLabel($settings->getEmailProvider()),
                    'section'        => $section,
                    'meta_webhook_sync' => $metaWebhookSync,
                ], $saveMessage);
            }

            $home = $this->settingsBase !== '' ? $this->settingsBase : '/settings';

            return redirect()->to($home)->with('success', $saveMessage);
        } catch (\Throwable $e) {
            log_message('error', 'Settings save failed: {msg}', ['msg' => $e->getMessage()]);

            if ($this->request->isAJAX()) {
                return $this->jsonResponse(false, null, $e->getMessage(), [], 500);
            }

            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function testSmtp(): ResponseInterface
    {
        return $this->testEmail();
    }

    public function testEmail(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.edit')) {
            return $denied;
        }

        $to = (string) ($this->request->getPost('to') ?: ($this->safeGetJSON()['to'] ?? ''));

        if ($to === '' || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return $this->jsonResponse(false, null, 'A valid recipient email is required.', [], 422);
        }

        try {
            $mailer = service('emailProvider');
            $result = $mailer->testConnection($to);
            $ok     = (bool) ($result['ok'] ?? false);
            $msg    = (string) ($result['message'] ?? ($ok ? 'Test email sent.' : 'Email test failed.'));

            $notice = trim((string) ($result['notice'] ?? ''));
            $okMsg  = 'Test email sent to ' . $to . ' via ' . $this->emailProviderLabel($mailer->getProvider()) . '.' . ($notice !== '' ? ' ' . $notice : '');

            return $this->jsonResponse($ok, $result, $ok ? $okMsg : $msg);
        } catch (\Throwable $e) {
            return $this->jsonResponse(false, null, $e->getMessage(), [], 500);
        }
    }

    public function testAi(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.view')) {
            return $denied;
        }

        $apiKey = trim((string) ($this->request->getPost('api_key') ?: ($this->safeGetJSON()['api_key'] ?? '')));
        if (str_contains($apiKey, '•') || $apiKey === '') {
            $apiKey = null;
        }
        $model = trim((string) ($this->request->getPost('model') ?: ($this->safeGetJSON()['model'] ?? ''))) ?: null;

        $res = service('aiService')->testConnection($apiKey, $model);

        return $this->jsonResponse($res['success'], $res, $res['message']);
    }

    public function generateApiToken(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.edit')) {
            return $denied;
        }

        $name = trim((string) ($this->request->getPost('name') ?: 'External API Client'));
        $userId = $this->resolveApiTokenOwnerId();
        if ($userId <= 0) {
            return $this->jsonResponse(false, null, 'This client has no active admin user to own the API key. Add an active user first.', [], 422);
        }

        $tokenModel = model(\App\Models\ApiTokenModel::class);
        $result = $tokenModel->createToken($userId, $name, ['*']);

        log_activity('create', 'api_tokens', 'API key generated: ' . $name, [
            'token_id' => $result['token']['id'] ?? null,
        ]);

        return $this->jsonResponse(true, [
            'id'         => $result['token']['id'] ?? null,
            'name'       => $name,
            'plain_text' => $result['plain_text'],
            'created_at' => date('Y-m-d H:i:s'),
        ], 'API Key generated successfully.');
    }

    /**
     * The user in this client's database who owns a new API key. A platform admin has no
     * user row in the client database, so the key goes to the client's main admin user
     * (api_tokens.user_id must point at a real users row).
     */
    private function resolveApiTokenOwnerId(): int
    {
        $db = \Config\Database::connect();

        if (! $this->platformMode) {
            $sessionId = (int) session('user_id');
            if ($sessionId > 0 && $db->table('users')->where('id', $sessionId)->where('deleted_at', null)->countAllResults() > 0) {
                return $sessionId;
            }
        }

        $row = $db->table('users u')
            ->select('u.id')
            ->join('roles r', 'r.id = u.role_id', 'left')
            ->where('u.deleted_at', null)
            ->where('u.status', 'active')
            ->orderBy("FIELD(r.slug, 'super-admin', 'super_admin', 'admin') = 0", 'ASC', false)
            ->orderBy("FIELD(r.slug, 'super-admin', 'super_admin', 'admin')", 'ASC', false)
            ->orderBy('u.id', 'ASC')
            ->get(1)
            ->getRowArray();

        return (int) ($row['id'] ?? 0);
    }

    /** Abandoned cart reminders (WooCommerce, Shopify): save the client's reminder settings. */
    public function saveCartReminders(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.edit')) {
            return $denied;
        }

        $res = (new \App\Libraries\CartRecoveryService())->saveConfig($this->request->getPost() ?: []);
        if (! $res['ok']) {
            return $this->jsonResponse(false, null, $res['message'], [], $res['status']);
        }
        log_activity('update', 'cart_recovery', 'Cart reminder settings saved');

        return $this->jsonResponse(true, null, $res['message']);
    }

    /** Live data for the Cart Reminders tab: the alert box, counts and carts table as HTML. */
    public function cartRemindersData(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.view')) {
            return $denied;
        }

        $svc      = new \App\Libraries\CartRecoveryService();
        $overview = $svc->overview(50);
        $canEdit  = true;
        if (! $this->platformMode) {
            $canEdit = function_exists('can') && can('settings.edit');
        }

        return $this->jsonResponse(true, [
            'alerts'  => view('settings/_cart_reminders_alerts', ['cartHealth' => $svc->health()]),
            'summary' => view('settings/_cart_reminders_summary', ['cartOverview' => $overview]),
            'rows'    => view('settings/_cart_reminders_rows', ['cartOverview' => $overview, 'canEdit' => $canEdit]),
            'total'   => (int) array_sum($overview['counts']),
        ], 'OK');
    }

    /** Sends the cart reminder for one cart right now (ignores the delay). */
    public function sendCartReminder(int $id): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.edit')) {
            return $denied;
        }

        $res = (new \App\Libraries\CartRecoveryService())->sendNow($id);
        if (! $res['ok']) {
            return $this->jsonResponse(false, null, $res['message'], [], $res['status']);
        }
        log_activity('send', 'cart_recovery', 'Cart reminder sent manually', ['cart_id' => $id]);

        return $this->jsonResponse(true, null, $res['message']);
    }

    public function rotateCartSecret(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.edit')) {
            return $denied;
        }

        $secret = (new \App\Libraries\CartRecoveryService())->secret(true);
        log_activity('update', 'cart_recovery', 'Cart reminder webhook secret rotated');

        return $this->jsonResponse(true, ['secret' => $secret], 'New secret created. Update it in your stores.');
    }

    /** Download a local MCP connector (Node, no dependencies) for Claude Code, Claude Desktop, Antigravity or Cursor. */
    public function mcpServer(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.view')) {
            return $denied;
        }

        $path = ROOTPATH . 'tools/sateri-mcp/server.mjs';
        if (! is_file($path)) {
            return $this->jsonResponse(false, null, 'Connector file not found.');
        }

        return $this->response
            ->setHeader('Content-Type', 'text/javascript; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="sateri-mcp.mjs"')
            ->setBody((string) file_get_contents($path));
    }

    /** Customer Sync switch of one API key: contacts added through it go to ElintOm (LMS) only while it is on. */
    public function toggleApiTokenSync(int $id): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.edit')) {
            return $denied;
        }

        $tokenModel = model(\App\Models\ApiTokenModel::class);
        if ($tokenModel->find($id) === null) {
            return $this->jsonResponse(false, null, 'API key not found.', [], 404);
        }

        $enabled = (int) $this->request->getPost('enabled') === 1 ? 1 : 0;
        $tokenModel->update($id, ['customer_sync' => $enabled]);

        log_activity('update', 'api_tokens', 'API key customer sync ' . ($enabled === 1 ? 'on' : 'off'), ['token_id' => $id]);

        return $this->jsonResponse(true, ['enabled' => $enabled], $enabled === 1 ? 'Customer sync is on for this key.' : 'Customer sync is off for this key.');
    }

    public function deleteApiToken(int $id): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.edit')) {
            return $denied;
        }

        $tokenModel = model(\App\Models\ApiTokenModel::class);
        $tokenModel->delete($id);

        log_activity('delete', 'api_tokens', 'API key revoked', ['token_id' => $id]);

        return $this->jsonResponse(true, null, 'API Key revoked successfully.');
    }

    protected function emailProviderLabel(string $provider): string
    {
        return match ($provider) {
            'sendgrid' => 'SendGrid',
            'cheerio'  => 'External Email API',
            'ses'      => 'Amazon SES',
            default    => 'SMTP',
        };
    }

    public function testCheerio(): ResponseInterface
    {
        return $this->testProviderConnection('cheerio');
    }

    public function testMeta(): ResponseInterface
    {
        return $this->testProviderConnection('meta');
    }

    public function testElintOm(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.view')) {
            return $denied;
        }

        // Persist posted credentials before testing (optional — same pattern as other tests).
        if ($this->request->getPost('elintom_base_url') !== null || $this->request->getPost('elintom_api_private_key') !== null) {
            if ($deniedEdit = $this->guardSettings('settings.edit')) {
                return $deniedEdit;
            }
            $svc = new \App\Libraries\ElintOmCustomerSyncService();
            $payload = [
                'base_url' => trim((string) $this->request->getPost('elintom_base_url')),
            ];
            $key = trim((string) $this->request->getPost('elintom_api_private_key'));
            if ($key !== '' && ! str_contains($key, '•')) {
                $payload['private_key'] = $key;
            }
            try {
                $svc->setConfig($payload);
            } catch (\RuntimeException $e) {
                return $this->jsonResponse(false, null, $e->getMessage(), [], 422);
            }
        }

        $result = (new \App\Libraries\ElintOmCustomerSyncService())->testConnection();
        $ok = ! empty($result['ok']);

        return $this->jsonResponse($ok, $result, (string) ($result['message'] ?? ($ok ? 'OK' : 'Failed')), [], $ok ? 200 : 422);
    }

    public function testVoiceAgent(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.edit')) {
            return $denied;
        }

        $voice   = new \App\Libraries\VoiceAgentLeadService();
        $payload = ['url' => trim((string) $this->request->getPost('voice_agent_url')), 'use_platform' => (string) $this->request->getPost('voice_agent_use_platform') === '1'];
        $key     = trim((string) $this->request->getPost('voice_agent_api_key'));
        if ($key !== '' && ! str_contains($key, '•')) {
            $payload['api_key'] = $key;
        }
        $voice->setConfig($payload);

        $result = $voice->testConnection();
        $ok     = ! empty($result['ok']);

        return $this->jsonResponse($ok, $result, (string) $result['message'], [], $ok ? 200 : 422);
    }

    public function removeElintOm(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.edit')) {
            return $denied;
        }

        if (! (new \App\Libraries\ElintOmCustomerSyncService())->disconnect()) {
            return $this->jsonResponse(false, null, 'Could not remove the ElintOm connection. Please try again.', [], 500);
        }

        log_activity('delete', 'settings', 'ElintOm connection removed');

        return $this->jsonResponse(true, null, 'ElintOm connection removed.');
    }

    public function syncElintOm(): ResponseInterface
    {
        $platformAdmin = $this->platformMode && (int) session('platform_admin_id') > 0;
        if (! $platformAdmin && ($denied = $this->requireAnyPermission(['contacts.import', 'settings.edit']))) {
            return $denied;
        }

        try {
            $stats = (new \App\Libraries\ElintOmCustomerSyncService())->sync();
            $pulled = $stats['leads_pulled'] ?? [];
            $pushed = $stats['leads_pushed'] ?? [];
            $msg = sprintf(
                'ElintOm sync done. Leads → Contacts: %d created, %d updated, %d failed. Contacts → Leads: %d created, %d updated, %d skipped.',
                (int) ($pulled['created'] ?? 0),
                (int) ($pulled['updated'] ?? 0),
                (int) ($pulled['failed'] ?? 0),
                (int) ($pushed['created'] ?? 0),
                (int) ($pushed['updated'] ?? 0),
                (int) ($pushed['skipped'] ?? 0)
            );
            if (! empty($stats['errors'])) {
                $msg .= ' Errors: ' . implode('; ', array_slice($stats['errors'], 0, 3));
            }

            return $this->jsonResponse(true, $stats, $msg);
        } catch (\Throwable $e) {
            return $this->jsonResponse(false, null, $e->getMessage(), [], 500);
        }
    }

    /**
     * Complete Meta Embedded Signup: exchange code → store token/WABA/phone → register → webhooks.
     */
    public function embeddedSignup(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.edit', true)) {
            return $denied;
        }

        $json = $this->safeGetJSON();
        $code = trim((string) ($this->request->getPost('code') ?? ($json['code'] ?? '')));
        $wabaId = trim((string) ($this->request->getPost('waba_id') ?? ($json['waba_id'] ?? '')));
        $phoneNumberId = trim((string) (
            $this->request->getPost('phone_number_id') ?? ($json['phone_number_id'] ?? '')
        ));
        $businessId = trim((string) (
            $this->request->getPost('business_id') ?? ($json['business_id'] ?? '')
        ));
        $pin = trim((string) ($this->request->getPost('pin') ?? ($json['pin'] ?? '')));
        $redirectUri = trim((string) ($this->request->getPost('redirect_uri') ?? ($json['redirect_uri'] ?? '')));

        if ($code === '') {
            return $this->jsonResponse(false, null, 'Missing Embedded Signup auth code.', [], 422);
        }

        try {
            $signup = new \App\Libraries\MetaEmbeddedSignup(service('settingsService'));

            // Client using the platform Tech Provider app: store its credentials like the platform flow
            // does, so webhook signatures can be verified for this client.
            $launch = $signup->resolveLaunchCredentials();
            $providerCreds = ! empty($launch['managed']) ? [
                'app_id'      => $launch['app_id'],
                'app_secret'  => $launch['app_secret'],
                'api_version' => $launch['api_version'],
                'config_id'   => $launch['config_id'],
            ] : null;

            $result = $signup->complete(
                $code,
                $wabaId,
                $phoneNumberId,
                $businessId !== '' ? $businessId : null,
                preg_match('/^\d{6}$/', $pin) === 1 ? $pin : null,
                $redirectUri !== '' ? $redirectUri : null,
                $providerCreds
            );

            (new ActivityLogger())->log('update', 'settings', 'WhatsApp connected via Meta Embedded Signup', [
                'waba_id'         => $result['waba_id'] ?? '',
                'phone_number_id' => $result['phone_number_id'] ?? '',
                'warnings'        => $result['warnings'] ?? [],
            ]);

            $msg = 'WhatsApp connected. Access token, WABA ID, and Phone Number ID saved.';
            $warnings = $result['warnings'] ?? [];
            if (is_array($warnings) && $warnings !== []) {
                $msg .= ' Notes: ' . implode(' · ', $warnings);
            }

            return $this->jsonResponse(true, $result, $msg);
        } catch (\Throwable $e) {
            log_message('error', 'Settings::embeddedSignup failed: {msg}', ['msg' => $e->getMessage()]);

            return $this->jsonResponse(false, null, \App\Libraries\MetaApiErrorMapper::humanize($e->getMessage()), [], 502);
        }
    }

    /** Platform admin (also while inside a client) only; a client user never changes webhook security. */
    protected function canEditUnsignedWebhooks(): bool
    {
        return (int) session('platform_admin_id') > 0 && ($this->platformMode || (bool) session('platform_impersonating'));
    }

    /**
     * @return array{appId: string, version: string, configId: string, adsManagement: bool, canEditScope: bool}
     */
    protected function fbLeadConfig(): array
    {
        $facebook = new \App\Libraries\FacebookLeadConnectService();

        return [
            'appId'          => $facebook->appId(),
            'version'        => $facebook->apiVersion(),
            'configId'       => $facebook->leadConfigId(),
            'adsManagement'  => (string) service('settingsService')->get('fb_login_ads_management', '0') === '1',
            'canEditScope'   => $this->canEditUnsignedWebhooks(),
        ];
    }

    /**
     * Facebook Lead Ads connect (Login with Facebook). Runs inside the current tenant, also when a
     * platform admin opens a client's settings, so the Page is saved for that client.
     */
    public function fbLogin(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.edit')) {
            return $denied;
        }

        $token = trim((string) $this->request->getPost('access_token'));
        $code  = trim((string) $this->request->getPost('code'));
        if ($token === '' && $code === '') {
            return $this->jsonResponse(false, null, 'Facebook login did not return a token.', [], 422);
        }

        try {
            $data = (new \App\Libraries\FacebookLeadConnectService())->start($token, $code, trim((string) $this->request->getPost('redirect_uri')));
        } catch (\Throwable $e) {
            return $this->jsonResponse(false, null, $e->getMessage(), [], 422);
        }

        return $this->jsonResponse(true, $data, $data['user_name'] !== '' ? ('Logged in as ' . $data['user_name'] . '. Choose a portfolio.') : 'Facebook profile connected. Choose a portfolio.');
    }

    /** The Pages this client connected (no tokens). */
    public function fbPagesList(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.view')) {
            return $denied;
        }

        $pages   = model(\App\Models\MetaPageModel::class)->listPages();
        $default = trim((string) service('settingsService')->get('meta_page_id', ''));
        foreach ($pages as &$page) {
            $page['is_default'] = $default === (string) $page['page_id'];
        }
        unset($page);

        return $this->jsonResponse(true, ['pages' => $pages]);
    }

    /** Checks on Meta that each connected Page is subscribed to lead forms. */
    public function fbPagesCheck(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.view')) {
            return $denied;
        }

        $out = [];
        foreach (model(\App\Models\MetaPageModel::class)->listPages() as $page) {
            $api = new \App\Libraries\MetaPageMessagingAPI();
            $row = ['page_id' => (string) $page['page_id'], 'name' => (string) ($page['name'] ?? ''), 'leads' => false, 'error' => ''];
            try {
                if ($api->usePage((string) $page['page_id'])) {
                    $row['leads'] = $api->isLeadgenSubscribed();
                } else {
                    $row['error'] = 'No token saved for this Page.';
                }
            } catch (\Throwable $e) {
                $row['error'] = mb_substr($e->getMessage(), 0, 200);
            }
            $out[] = $row;
        }

        return $this->jsonResponse(true, ['pages' => $out]);
    }

    public function fbRemovePage(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.edit')) {
            return $denied;
        }

        $pageId = trim((string) $this->request->getPost('page_id'));
        $model  = model(\App\Models\MetaPageModel::class);
        $page   = $pageId !== '' ? $model->where('page_id', $pageId)->first() : null;
        if (! is_array($page)) {
            return $this->jsonResponse(false, null, 'Page not found.', [], 404);
        }

        $model->delete((int) $page['id']);

        // If it was the default Page, the next connected Page takes over (or Settings are cleared).
        $settings = service('settingsService');
        if (trim((string) $settings->get('meta_page_id', '')) === $pageId) {
            $next = model(\App\Models\MetaPageModel::class)->where('status', 'active')->orderBy('id', 'ASC')->first();
            $nextPage = is_array($next) ? model(\App\Models\MetaPageModel::class)->findByPageId((string) $next['page_id']) : null;
            $settings->setMetaConfig([
                'page_id'              => $nextPage['page_id'] ?? '',
                'page_access_token'    => $nextPage['access_token'] ?? '',
                'instagram_account_id' => $nextPage['instagram_account_id'] ?? '',
            ]);
        }

        log_activity('delete', 'settings', 'Removed Facebook Page ' . $pageId, ['page_id' => $pageId]);

        return $this->jsonResponse(true, null, 'Page removed. Leads and messages from it stop arriving here. (Meta keeps the subscription until you remove the app from the Page.)');
    }

    public function fbAccounts(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.edit')) {
            return $denied;
        }

        try {
            $rows = (new \App\Libraries\FacebookLeadConnectService())->adAccounts((string) $this->request->getPost('business_id'));
        } catch (\Throwable $e) {
            return $this->jsonResponse(false, null, $e->getMessage(), [], 422);
        }

        return $this->jsonResponse(true, ['accounts' => $rows]);
    }

    public function fbPages(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.edit')) {
            return $denied;
        }

        try {
            $rows = (new \App\Libraries\FacebookLeadConnectService())->pages(
                (string) $this->request->getPost('business_id'),
                (string) $this->request->getPost('ad_account_id')
            );
        } catch (\Throwable $e) {
            return $this->jsonResponse(false, null, $e->getMessage(), [], 422);
        }

        return $this->jsonResponse(true, ['pages' => $rows]);
    }

    public function fbConnect(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.edit')) {
            return $denied;
        }

        try {
            $data = (new \App\Libraries\FacebookLeadConnectService())->connectPage(
                (string) $this->request->getPost('page_id'),
                (string) $this->request->getPost('business_id'),
                (string) $this->request->getPost('ad_account_id')
            );
        } catch (\Throwable $e) {
            return $this->jsonResponse(false, null, $e->getMessage(), [], 422);
        }

        log_activity('update', 'settings', 'Connected Facebook lead Page', ['page_id' => (string) ($data['page_id'] ?? '')]);

        return $this->jsonResponse(true, $data, $data['warning'] !== '' ? $data['warning'] : ('Lead page connected: ' . $data['page_name'] . '.'));
    }

    public function testPageMessaging(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.view')) {
            return $denied;
        }

        try {
            $api    = service('pageMessaging');
            $result = $api->testConnection();
            $name   = (string) ($result['name'] ?? '');
            $id     = (string) ($result['id'] ?? '');
            $ig     = $result['instagram_business_account']['id'] ?? null;

            $leadsOn = false;
            try {
                $leadsOn = $api->isLeadgenSubscribed();
            } catch (\Throwable $e) {
                log_message('warning', 'Leadgen subscription check failed: {msg}', ['msg' => $e->getMessage()]);
            }

            return $this->jsonResponse(true, $result, 'Page messaging OK'
                . ($name !== '' ? ': ' . $name : '')
                . ($id !== '' ? ' (' . $id . ')' : '')
                . ($ig ? ' · IG linked' : '')
                . ($leadsOn ? ' · Lead forms: connected (all forms on this Page)' : ' · Lead forms: NOT connected, save the Page settings again')
                . '.');
        } catch (\Throwable $e) {
            return $this->jsonResponse(false, null, $e->getMessage(), [], 500);
        }
    }

    /**
     * Test a specific WhatsApp provider connection.
     */
    protected function testProviderConnection(string $provider): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.view')) {
            return $denied;
        }

        try {
            $settings = service('settingsService');
            if ($provider === 'meta') {
                $api   = new \App\Libraries\MetaCloudAPI($settings);
                $label = 'Meta Cloud API';
            } else {
                $api   = new \App\Libraries\CheerioDirectAPI($settings);
                $label = 'External Direct API';
            }

            $result = $api->testConnection();
            $ok     = (bool) ($result['ok'] ?? false);
            $detail = trim((string) ($result['message'] ?? ''));
            if (! $ok && $detail === '') {
                foreach ((array) ($result['checklist'] ?? []) as $item) {
                    if (empty($item['ok'])) {
                        $detail = trim((string) ($item['label'] ?? '') . ' — ' . (string) ($item['detail'] ?? ''), ' —');
                        break;
                    }
                }
            }
            $msg    = $ok
                ? ($detail !== '' ? $detail : ($label . ' connection OK.'))
                : ($detail !== ''
                    ? ($label . ': ' . $detail)
                    : ($label . ' check completed with issues.'));

            return $this->jsonResponse($ok, $result, $msg);
        } catch (\Throwable $e) {
            return $this->jsonResponse(false, null, $e->getMessage(), [], 500);
        }
    }

    /**
     * AJAX helpers for Live Chat webhook 3-step setup.
     */
    public function setupWebhook(): ResponseInterface
    {
        if ($denied = $this->guardSettings('settings.edit')) {
            return $denied;
        }

        $settings = service('settingsService');
        $action   = (string) ($this->request->getPost('action')
            ?? ($this->safeGetJSON()['action'] ?? ''));
        $providerLabel = $settings->isMetaProvider() ? 'Meta App Dashboard' : 'External';

        try {
            if ($action === 'generate_token') {
                $token = 'whstapp_' . bin2hex(random_bytes(12));
                $settings->setActiveVerifyToken($token);

                (new ActivityLogger())->log('update', 'settings', 'Webhook verify token generated', [
                    'provider' => $settings->getWhatsAppProvider(),
                ]);

                return $this->jsonResponse(true, [
                    'verify_token' => $token,
                    'step1_done'   => true,
                    'provider'     => $settings->getWhatsAppProvider(),
                ], 'Step 1 done — verify token saved.');
            }

            if ($action === 'auto_public_url') {
                // Force re-detect from current request; on live, persist immediately.
                $resolved = $settings->ensureLiveWebhookPublicBasePersisted();
                if (($resolved['mode'] ?? '') !== 'live' || empty($resolved['auto_persisted'])) {
                    $resolved = $settings->resolveWebhookPublicConfig();
                    $autoBase = (string) ($resolved['auto_base'] ?? '');
                    if ($autoBase === '' || ! str_starts_with($autoBase, 'https://')) {
                        $mode = (string) ($resolved['mode'] ?? 'local');
                        $msg  = $mode === 'live'
                            ? 'Could not auto-detect live HTTPS domain. Open Settings on your live HTTPS URL, or paste the domain.'
                            : 'Could not auto-detect tunnel. Start cloudflared, open Settings via the trycloudflare HTTPS link, then click Auto again — or paste the tunnel URL.';

                        return $this->jsonResponse(false, $resolved, $msg, [], 422);
                    }
                    $settings->set('webhook_public_base', $autoBase, 'whatsapp');
                    $settings->syncWebhookHostRoute($autoBase);
                    $resolved = $settings->resolveWebhookPublicConfig();
                } else {
                    $pinBase = (string) ($resolved['public_base'] ?? $resolved['auto_base'] ?? '');
                    if ($pinBase !== '') {
                        $settings->syncWebhookHostRoute($pinBase);
                    }
                }

                $callback = (string) ($resolved['public_callback'] ?? '');
                $autoBase = (string) ($resolved['public_base'] ?? '');

                $metaSubscribe = null;
                if ($settings->isMetaProvider() && $callback !== '' && str_starts_with($callback, 'https://')) {
                    try {
                        $metaSubscribe = (new \App\Libraries\MetaCloudAPI($settings))
                            ->subscribeWabaWebhook($callback);
                    } catch (\Throwable $e) {
                        $metaSubscribe = ['ok' => false, 'error' => $e->getMessage()];
                    }
                }

                $modeLabel = (($resolved['mode'] ?? '') === 'live') ? 'Live' : 'Local';
                $remoteConfigured = ! $settings->isMetaProvider()
                    || (is_array($metaSubscribe) && ! empty($metaSubscribe['fully_configured']));
                $message = $modeLabel . ' callback auto-detected: ' . $callback;
                if ($settings->isMetaProvider()) {
                    $message .= $remoteConfigured
                        ? ' Meta callback/token synced automatically.'
                        : ' Meta sync warning: ' . (string) (
                            $metaSubscribe['error']
                            ?? $metaSubscribe['webhook_fields']['error']
                            ?? 'Meta did not confirm the complete webhook configuration.'
                        );
                }

                return $this->jsonResponse(true, [
                    'public_base'     => $autoBase,
                    'public_callback' => $callback,
                    'mode'            => (string) ($resolved['mode'] ?? 'local'),
                    'source'          => (string) ($resolved['source'] ?? 'saved'),
                    'step2_done'      => true,
                    'remote_configured' => $remoteConfigured,
                    'meta_subscribe'  => $metaSubscribe,
                ], $message);
            }

            if ($action === 'save_public_url') {
                $input = (string) ($this->request->getPost('webhook_public_base')
                    ?? ($this->safeGetJSON()['webhook_public_base'] ?? ''));
                $base = $settings->normalizeHttpsOrigin($input);
                if ($base === '' || ! str_starts_with($base, 'https://')) {
                    return $this->jsonResponse(
                        false,
                        null,
                        'Paste HTTPS URL (base or full callback), e.g. https://xxxx.trycloudflare.com',
                        [],
                        422
                    );
                }
                $settings->set('webhook_public_base', $base, 'whatsapp');
                $settings->syncWebhookHostRoute($base);
                $local    = site_url('webhooks');
                $callback = $this->buildPublicWebhookUrl($base, $local);

                $metaSubscribe = null;
                if ($settings->isMetaProvider()) {
                    try {
                        $metaSubscribe = (new \App\Libraries\MetaCloudAPI($settings))
                            ->subscribeWabaWebhook($callback);
                    } catch (\Throwable $e) {
                        log_message('warning', 'Meta WABA webhook subscribe failed: {msg}', [
                            'msg' => $e->getMessage(),
                        ]);
                        $metaSubscribe = ['ok' => false, 'error' => $e->getMessage()];
                    }
                }

                (new ActivityLogger())->log('update', 'settings', 'Webhook public base saved', [
                    'public_base' => $base,
                ]);

                $msg = 'Step 2 done — public webhook URL saved.';
                $remoteConfigured = ! $settings->isMetaProvider()
                    || (is_array($metaSubscribe) && ! empty($metaSubscribe['fully_configured']));
                if (is_array($metaSubscribe) && ! empty($metaSubscribe['fully_configured'])) {
                    $msg .= ' Meta callback URL, verify token, fields, and WABA override synced.';
                } elseif (is_array($metaSubscribe) && isset($metaSubscribe['error'])) {
                    $msg .= ' (Meta subscribe warning: ' . $metaSubscribe['error'] . ')';
                }

                $fields = is_array($metaSubscribe['webhook_fields'] ?? null)
                    ? $metaSubscribe['webhook_fields']
                    : null;
                if (is_array($fields)) {
                    if (! empty($fields['auto_fixed'])) {
                        $msg .= ' Subscribed Meta webhook field: messages.';
                    } elseif (empty($fields['messages_subscribed']) && ! empty($fields['error'])) {
                        $msg .= ' WARNING: ' . $fields['error'];
                    } elseif (! empty($fields['messages_subscribed'])) {
                        $msg .= ' messages field OK.';
                    }
                }

                return $this->jsonResponse(true, [
                    'public_base'     => $base,
                    'public_callback' => $callback,
                    'step2_done'      => true,
                    'remote_configured' => $remoteConfigured,
                    'meta_subscribe'  => $metaSubscribe,
                ], $msg);
            }

            if ($action === 'test_challenge') {
                $active = $settings->getActiveWebhookConfig();
                $token  = (string) ($active['verify_token'] ?? '');
                if ($token === '') {
                    return $this->jsonResponse(false, null, 'Generate verify token first (Step 1).', [], 422);
                }

                $challenge = (string) random_int(100000, 999999999);
                $url       = site_url('webhooks') . '?' . http_build_query([
                    'hub.mode'         => 'subscribe',
                    'hub.verify_token' => $token,
                    'hub.challenge'    => $challenge,
                ]);

                $client = Services::curlrequest([
                    'timeout'     => 10,
                    'http_errors' => false,
                ], null, null, false);
                $response = $client->get($url);
                $status   = $response->getStatusCode();
                $body     = trim((string) $response->getBody());
                $ok       = $status === 200 && $body === $challenge;

                return $this->jsonResponse($ok, [
                    'http_status' => $status,
                    'body'        => mb_substr($body, 0, 200),
                    'expected'    => $challenge,
                    'provider'    => $active['provider'] ?? '',
                ], $ok
                    ? ($settings->isMetaProvider()
                        ? 'Step 3 local test OK — Save URL will sync it to the configured Meta App automatically.'
                        : ('Step 3 local test OK — now paste URL in ' . $providerLabel . '.'))
                    : 'Local verify failed (HTTP ' . $status . '). Check Apache / app URL.');
            }

            return $this->jsonResponse(false, null, 'Unknown action.', [], 422);
        } catch (\Throwable $e) {
            return $this->jsonResponse(false, null, $e->getMessage(), [], 500);
        }
    }

    /**
     * Normalize ngrok / production HTTPS base (host only or full webhook URL).
     * @deprecated Use SettingsService::normalizeHttpsOrigin()
     */
    protected function normalizePublicWebhookBase(string $input): string
    {
        return service('settingsService')->normalizeHttpsOrigin($input);
    }

    /**
     * Build public callback from ngrok/production origin + local /webhooks path.
     */
    protected function buildPublicWebhookUrl(string $publicBase, string $localCallback): string
    {
        $publicBase = rtrim($publicBase, '/');
        if ($publicBase === '') {
            return $localCallback;
        }

        $path = (string) (parse_url($localCallback, PHP_URL_PATH) ?: '/webhooks');

        return $publicBase . $path;
    }

    protected function applySmtpConfig(): void
    {
        $settings = service('settingsService');
        $config   = config('Email');

        $host = (string) $settings->get('smtp_host', '');
        if ($host === '') {
            return;
        }

        $config->protocol    = 'smtp';
        $config->SMTPHost    = $host;
        $config->SMTPPort    = (int) $settings->get('smtp_port', 587);
        $config->SMTPUser    = (string) $settings->get('smtp_user', '');
        $config->SMTPPass    = (string) ($settings->get('smtp_password') ?: $settings->get('smtp_pass', ''));
        $config->SMTPCrypto  = (string) $settings->get('smtp_encryption', 'tls');
        $config->fromEmail   = (string) $settings->get('smtp_from_email', '');
        $config->fromName    = (string) $settings->get('smtp_from_name', '');
    }

    /**
     * Do not leak prefix/suffix of live secrets in HTML forms.
     */
    protected function maskSecret(string $value): string
    {
        if ($value === '') {
            return '';
        }

        return str_repeat('•', min(32, max(8, strlen($value))));
    }

    /**
     * Store logo / favicon under public/uploads/branding and save relative path in settings.
     *
     * @param list<string> $allowedMimes
     */
    protected function saveBrandingUpload(\App\Libraries\SettingsService $settings, string $key, array $allowedMimes, int $maxBytes): void
    {
        $file = $this->request->getFile($key);
        if ($file === null || ! $file->isValid() || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return;
        }

        $mime = (string) $file->getMimeType();
        $ext  = strtolower((string) $file->getExtension());
        // Raster / ICO only — SVG can carry stored XSS when served from /uploads.
        $extOk = in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif', 'ico'], true);

        if (! in_array($mime, $allowedMimes, true) || ! $extOk) {
            throw new \RuntimeException(ucfirst(str_replace('_', ' ', $key)) . ' file type is not allowed.');
        }

        if ($file->getSize() > $maxBytes) {
            throw new \RuntimeException(ucfirst(str_replace('_', ' ', $key)) . ' exceeds size limit.');
        }

        $dir = FCPATH . 'uploads' . DIRECTORY_SEPARATOR . 'branding' . DIRECTORY_SEPARATOR;
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new \RuntimeException('Unable to create branding upload directory.');
        }

        $safeExt = $ext !== '' ? $ext : 'png';
        if ($safeExt === 'jpeg') {
            $safeExt = 'jpg';
        }
        $newName = $key . '-' . bin2hex(random_bytes(8)) . '.' . $safeExt;

        $this->deleteBrandingFile((string) $settings->get($key, ''));

        $file->move($dir, $newName);
        $relative = 'uploads/branding/' . $newName;
        $settings->set($key, $relative, 'general');
        $this->mirrorBrandingToWebroot($relative);
    }

    protected function deleteBrandingFile(string $relativePath): void
    {
        $relativePath = str_replace(['../', '..\\'], '', $relativePath);
        $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($relativePath === '' || ! str_starts_with($relativePath, 'uploads/branding/')) {
            return;
        }

        $full = FCPATH . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        if (is_file($full)) {
            @unlink($full);
        }

        // Plesk/nginx project-root docroot may serve a copied /uploads tree.
        $mirror = rtrim(ROOTPATH, '\\/') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $publicReal = realpath(FCPATH . 'uploads');
        $rootUploads = realpath(rtrim(ROOTPATH, '\\/') . DIRECTORY_SEPARATOR . 'uploads');
        if (
            is_file($mirror)
            && ($publicReal === false || $rootUploads === false || $publicReal !== $rootUploads)
        ) {
            @unlink($mirror);
        }
    }

    /**
     * When DocumentRoot is project root (not public/), nginx serves /uploads from ROOT/uploads.
     * Uploads are written to public/uploads — mirror new branding files so live URLs work.
     */
    protected function mirrorBrandingToWebroot(string $relativePath): void
    {
        $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($relativePath === '' || ! str_starts_with($relativePath, 'uploads/branding/')) {
            return;
        }

        $src = FCPATH . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        if (! is_file($src)) {
            return;
        }

        $publicUploads = realpath(FCPATH . 'uploads');
        $rootUploads   = rtrim(ROOTPATH, '\\/') . DIRECTORY_SEPARATOR . 'uploads';
        $rootReal      = realpath($rootUploads);

        // Same path / symlink already points at public — nothing to copy.
        if ($publicUploads !== false && $rootReal !== false && $publicUploads === $rootReal) {
            return;
        }

        $dest = rtrim(ROOTPATH, '\\/') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $destDir = dirname($dest);
        if (! is_dir($destDir) && ! @mkdir($destDir, 0755, true) && ! is_dir($destDir)) {
            return;
        }

        @copy($src, $dest);
    }
}
