<?php

namespace App\Libraries;

use App\Models\SettingModel;
use Config\MetaGraph;
use Config\WhatsApp as WhatsAppConfig;
use RuntimeException;

/**
 * Application settings facade with WhatsApp provider (External | Meta) helpers.
 */
class SettingsService
{
    public const PROVIDER_CHEERIO = 'cheerio';
    public const PROVIDER_META    = 'meta';

    public const EMAIL_PROVIDER_SMTP     = 'smtp';
    public const EMAIL_PROVIDER_SENDGRID = 'sendgrid';
    public const EMAIL_PROVIDER_CHEERIO  = 'cheerio';
    public const EMAIL_PROVIDER_SES      = 'ses';

    protected SettingModel $settings;
    protected EncryptionService $encryption;

    /**
     * Per-request memo of decoded setting values (shared service = one page load).
     * Avoids N identical SELECTs from layout setting() / provider helpers.
     *
     * @var array<string, mixed>
     */
    protected array $valueCache = [];

    /** @var list<string> */
    protected array $encryptedKeys = [
        'cheerio_api_key',
        'cheerio_webhook_secret',
        'meta_access_token',
        'meta_webhook_secret',
        'meta_webhook_verify_token',
        'cheerio_webhook_verify_token',
        'meta_page_access_token',
        'meta_two_step_pin',
        'smtp_password',
        'sendgrid_api_key',
        'ses_secret_key',
        'elintom_api_private_key',
        'ai_api_key',
        'recaptcha_secret_key',
    ];

    public function __construct(?SettingModel $settings = null, ?EncryptionService $encryption = null)
    {
        $this->settings   = $settings ?? model(SettingModel::class);
        $this->encryption = $encryption ?? new EncryptionService();
    }

    /**
     * Get a setting value. Decrypts automatically when the setting is flagged encrypted.
     * Results are memoized for the current request (shared SettingsService instance).
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->valueCache)) {
            $cached = $this->valueCache[$key];

            return $cached === $this->cacheMissSentinel() ? $default : $cached;
        }

        $row = $this->settings->where('key', $key)->first();

        if ($row === null) {
            if (method_exists($this->settings, 'getValue')) {
                $value = $this->settings->getValue($key, $default);
                if ($value !== $default && in_array($key, $this->encryptedKeys, true) && is_string($value)) {
                    $value = $this->encryption->decryptIfNeeded($value);
                }
                $this->valueCache[$key] = $value === $default ? $this->cacheMissSentinel() : $value;

                return $value;
            }

            $this->valueCache[$key] = $this->cacheMissSentinel();

            return $default;
        }

        $value       = $row['value'] ?? $default;
        $isEncrypted = (bool) ($row['is_encrypted'] ?? false)
            || in_array($key, $this->encryptedKeys, true);

        if ($isEncrypted && is_string($value) && $value !== '') {
            try {
                $value = $this->encryption->decryptIfNeeded($value);
            } catch (RuntimeException $e) {
                log_message('error', 'SettingsService::get decrypt failed for {key}: {msg}', [
                    'key' => $key,
                    'msg' => $e->getMessage(),
                ]);
                $this->valueCache[$key] = $this->cacheMissSentinel();

                return $default;
            }
        }

        $this->valueCache[$key] = $value;

        return $value;
    }

    /**
     * Sentinel for "key missing" so we still short-circuit repeated misses.
     */
    protected function cacheMissSentinel(): object
    {
        static $sentinel;

        return $sentinel ??= new \stdClass();
    }

    /**
     * Persist a setting. Encrypts sensitive keys automatically.
     */
    public function set(string $key, mixed $value, string $group = 'general', ?bool $encrypt = null): bool
    {
        $shouldEncrypt = $encrypt ?? in_array($key, $this->encryptedKeys, true);
        $storeValue    = is_scalar($value) || $value === null
            ? (string) ($value ?? '')
            : json_encode($value);

        if ($shouldEncrypt && $storeValue !== '') {
            $storeValue = $this->encryption->encryptIfNeeded($storeValue);
        }

        // Drop cache for this key; next get() reloads (or we seed plaintext $value).
        unset($this->valueCache[$key]);

        if (method_exists($this->settings, 'setValue')) {
            $ok = (bool) $this->settings->setValue($key, $storeValue, $group, $shouldEncrypt);
            if ($ok) {
                $this->valueCache[$key] = $value;
            }

            return $ok;
        }

        $existing = $this->settings->where('key', $key)->first();
        $data     = [
            'key'          => $key,
            'value'        => $storeValue,
            'group'        => $group,
            'is_encrypted' => $shouldEncrypt ? 1 : 0,
        ];

        if ($existing !== null) {
            $ok = (bool) $this->settings->update($existing['id'], $data);
        } else {
            $ok = (bool) $this->settings->insert($data);
        }

        if ($ok) {
            $this->valueCache[$key] = $value;
        }

        return $ok;
    }

    public function getWhatsAppProvider(): string
    {
        $provider = strtolower(trim((string) $this->get('whatsapp_provider', self::PROVIDER_CHEERIO)));

        return in_array($provider, [self::PROVIDER_CHEERIO, self::PROVIDER_META], true)
            ? $provider
            : self::PROVIDER_CHEERIO;
    }

    public function setWhatsAppProvider(string $provider): void
    {
        $provider = strtolower(trim($provider));
        if (! in_array($provider, [self::PROVIDER_CHEERIO, self::PROVIDER_META], true)) {
            throw new RuntimeException('Invalid WhatsApp provider. Use External or Meta.');
        }
        $previous = $this->getWhatsAppProvider();
        $this->set('whatsapp_provider', $provider, 'whatsapp', false);

        // Switching to External disconnects Meta (so Meta's phone number id cannot hijack External messages);
        // the id is parked and restored when the user switches back to Meta.
        if ($provider === self::PROVIDER_CHEERIO && $previous !== self::PROVIDER_CHEERIO) {
            $metaPnid = trim((string) $this->get('meta_phone_number_id', ''));
            if ($metaPnid !== '') {
                $this->set('meta_phone_number_id_parked', $metaPnid, 'meta', false);
                $this->set('meta_phone_number_id', '', 'meta', false);
            }
        } elseif ($provider === self::PROVIDER_META) {
            $parked = trim((string) $this->get('meta_phone_number_id_parked', ''));
            if ($parked !== '' && trim((string) $this->get('meta_phone_number_id', '')) === '') {
                $this->set('meta_phone_number_id', $parked, 'meta', false);
            }
            $this->set('meta_phone_number_id_parked', '', 'meta', false);
        }

        $this->syncTenantPhoneRoute();
    }

    public function isCheerioProvider(): bool
    {
        return $this->getWhatsAppProvider() === self::PROVIDER_CHEERIO;
    }

    public function isMetaProvider(): bool
    {
        return $this->getWhatsAppProvider() === self::PROVIDER_META;
    }

    /**
     * Active webhook verify token + signature secret for the selected provider.
     *
     * @return array{provider: string, verify_token: string, webhook_secret: string}
     */
    public function getActiveWebhookConfig(): array
    {
        if ($this->isMetaProvider()) {
            $meta = $this->getMetaConfig();

            return [
                'provider'       => self::PROVIDER_META,
                'verify_token'   => (string) ($meta['verify_token'] ?? ''),
                'webhook_secret' => (string) ($meta['app_secret'] ?? ''),
            ];
        }

        $cheerio = $this->getCheerioConfig();

        return [
            'provider'       => self::PROVIDER_CHEERIO,
            'verify_token'   => (string) ($cheerio['verify_token'] ?? ''),
            'webhook_secret' => (string) ($cheerio['webhook_secret'] ?? ''),
        ];
    }

    /**
     * Save verify token on the active provider bucket.
     */
    public function setActiveVerifyToken(string $token): void
    {
        if ($this->isMetaProvider()) {
            $this->setMetaConfig(['verify_token' => $token]);

            return;
        }

        $this->setCheerioConfig(['verify_token' => $token]);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function setCheerioConfig(array $config): void
    {
        $map = [
            'api_key'         => ['cheerio_api_key', 'cheerio', true],
            'verify_token'    => ['cheerio_webhook_verify_token', 'cheerio', true],
            'webhook_secret'  => ['cheerio_webhook_secret', 'cheerio', true],
            'phone_number_id' => ['cheerio_phone_number_id', 'cheerio', false],
            'display_phone'   => ['cheerio_display_phone', 'cheerio', false],
        ];

        foreach ($map as $inputKey => [$settingKey, $group, $encrypt]) {
            if (! array_key_exists($inputKey, $config)) {
                continue;
            }

            $value = $config[$inputKey];
            if ($inputKey === 'display_phone') {
                $value = preg_replace('/\D+/', '', (string) $value) ?? '';
            }

            $this->set($settingKey, $value, $group, $encrypt);
        }

        if (array_key_exists('display_phone', $config)) {
            $phone = preg_replace('/\D+/', '', (string) $config['display_phone']) ?? '';
            if ($phone !== '') {
                $this->cacheWhatsAppIdentity([
                    'display_name' => trim((string) $this->get('app_name', 'WhatsApp')),
                    'phone'        => $phone,
                ]);
            }
        }

        $this->syncTenantPhoneRoute();
    }

    /**
     * Detect which provider owns an inbound webhook (phone_number_id and/or display phone).
     * Falls back to Settings → active provider when unknown.
     */
    public function resolveProviderFromPhoneNumberId(?string $phoneNumberId, ?string $displayPhone = null): string
    {
        $pnid = trim((string) $phoneNumberId);
        $display = preg_replace('/\D+/', '', (string) $displayPhone) ?? '';

        $metaPnid = trim((string) $this->get('meta_phone_number_id', ''));
        $cheerioPnid = trim((string) $this->get('cheerio_phone_number_id', ''));

        // Same number id saved for both providers: the active provider owns it.
        if ($pnid !== '' && $metaPnid !== '' && $cheerioPnid !== ''
            && hash_equals($metaPnid, $pnid) && hash_equals($cheerioPnid, $pnid)) {
            return $this->getWhatsAppProvider();
        }

        if ($pnid !== '' && $metaPnid !== '' && hash_equals($metaPnid, $pnid)) {
            return self::PROVIDER_META;
        }

        if ($pnid !== '' && $cheerioPnid !== '' && hash_equals($cheerioPnid, $pnid)) {
            return self::PROVIDER_CHEERIO;
        }

        $cheerioDisplay = preg_replace('/\D+/', '', (string) $this->get('cheerio_display_phone', '')) ?? '';
        if ($display !== '' && $cheerioDisplay !== '' && hash_equals($cheerioDisplay, $display)) {
            if ($pnid !== '') {
                $this->set('cheerio_phone_number_id', $pnid, 'cheerio', false);
                $this->syncTenantPhoneRoute(); // later webhooks for this number route straight to this client
            }

            return self::PROVIDER_CHEERIO;
        }

        // Unknown pnid that is not Meta's → treat as External and remember it
        if ($pnid !== '' && $metaPnid !== '' && ! hash_equals($metaPnid, $pnid)) {
            $this->set('cheerio_phone_number_id', $pnid, 'cheerio', false);
            if ($display !== '') {
                $this->set('cheerio_display_phone', $display, 'cheerio', false);
            }
            $this->syncTenantPhoneRoute();

            return self::PROVIDER_CHEERIO;
        }

        return $this->getWhatsAppProvider();
    }

    /**
     * @return array{
     *     api_key: string,
     *     verify_token: string,
     *     webhook_secret: string,
     *     base_url: string,
     *     phone_number_id: string,
     *     display_phone: string
     * }
     */
    public function getCheerioConfig(): array
    {
        $waConfig = config(WhatsAppConfig::class);

        $apiKey = (string) $this->get('cheerio_api_key', '');
        // Legacy: some installs stored External key under meta_access_token before dual-provider.
        // Never hand a real Meta access token (they start with "EAA") to the External API.
        if ($apiKey === '' && $this->isCheerioProvider()) {
            $legacy = trim((string) $this->get('meta_access_token', ''));
            if ($legacy !== '' && stripos($legacy, 'EAA') !== 0) {
                $apiKey = $legacy;
            }
        }

        $verify = (string) $this->get('cheerio_webhook_verify_token', '');
        if ($verify === '' && $this->isCheerioProvider()) {
            $verify = (string) $this->get('meta_webhook_verify_token', '');
        }

        $secret = (string) $this->get('cheerio_webhook_secret', '');
        if ($secret === '' && $this->isCheerioProvider()) {
            $secret = (string) $this->get('meta_webhook_secret', '');
        }

        return [
            'api_key'         => $apiKey,
            'verify_token'    => $verify,
            'webhook_secret'  => $secret,
            'base_url'        => $waConfig->baseUrl,
            'phone_number_id' => (string) $this->get('cheerio_phone_number_id', ''),
            'display_phone'   => (string) $this->get('cheerio_display_phone', ''),
        ];
    }

    public function getMetaConfig(): array
    {
        $waConfig = config(WhatsAppConfig::class);

        return [
            'access_token'            => (string) $this->get('meta_access_token', ''),
            'phone_number_id'         => (string) $this->get('meta_phone_number_id', ''),
            'waba_id'                 => (string) $this->get('meta_waba_id', ''),
            'verify_token'            => (string) $this->get('meta_webhook_verify_token', ''),
            'app_secret'              => (string) $this->get('meta_webhook_secret', ''),
            'app_id'                  => (string) $this->get('meta_app_id', ''),
            'embedded_config_id'      => (string) $this->get('meta_embedded_config_id', ''),
            'lead_config_id'          => (string) $this->get('meta_lead_config_id', ''),
            'business_id'             => (string) $this->get('meta_business_id', ''),
            'two_step_pin'            => (string) $this->get('meta_two_step_pin', ''),
            'api_version'             => MetaGraph::usable((string) $this->get('meta_api_version', $waConfig->graphApiVersion)),
            'graph_base_url'          => (string) ($waConfig->graphBaseUrl ?: 'https://graph.facebook.com'),
            'page_id'                 => (string) $this->get('meta_page_id', ''),
            'page_access_token'       => (string) $this->get('meta_page_access_token', ''),
            'instagram_account_id'    => (string) $this->get('meta_instagram_account_id', ''),
            'inbox_instagram_enabled' => (string) $this->get('inbox_instagram_enabled', '0') === '1',
            'inbox_messenger_enabled' => (string) $this->get('inbox_messenger_enabled', '0') === '1',
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    public function setMetaConfig(array $config): void
    {
        $map = [
            'access_token'            => ['meta_access_token', 'meta', true],
            'phone_number_id'         => ['meta_phone_number_id', 'meta', false],
            'waba_id'                 => ['meta_waba_id', 'meta', false],
            'verify_token'            => ['meta_webhook_verify_token', 'meta', true],
            'app_secret'              => ['meta_webhook_secret', 'meta', true],
            'webhook_secret'          => ['meta_webhook_secret', 'meta', true],
            'app_id'                  => ['meta_app_id', 'meta', false],
            'embedded_config_id'      => ['meta_embedded_config_id', 'meta', false],
            'lead_config_id'          => ['meta_lead_config_id', 'meta', false],
            'business_id'             => ['meta_business_id', 'meta', false],
            'two_step_pin'            => ['meta_two_step_pin', 'meta', true],
            'api_version'             => ['meta_api_version', 'meta', false],
            'page_id'                 => ['meta_page_id', 'meta', false],
            'page_access_token'       => ['meta_page_access_token', 'meta', true],
            'instagram_account_id'    => ['meta_instagram_account_id', 'meta', false],
            'inbox_instagram_enabled' => ['inbox_instagram_enabled', 'meta', false],
            'inbox_messenger_enabled' => ['inbox_messenger_enabled', 'meta', false],
        ];

        foreach ($map as $inputKey => [$settingKey, $group, $encrypt]) {
            if (! array_key_exists($inputKey, $config)) {
                continue;
            }

            $value = $config[$inputKey];
            if (is_bool($value)) {
                $value = $value ? '1' : '0';
            }

            $this->set($settingKey, $value, $group, $encrypt);
        }

        $this->syncTenantPhoneRoute();
    }

    /**
     * Cached WhatsApp business identity for UI (dropdown / header).
     *
     * @return array{
     *     provider: string,
     *     display_name: string,
     *     phone: string,
     *     profile_picture_url: string,
     *     connected: bool
     * }
     */
    public function getWhatsAppIdentity(): array
    {
        $provider = $this->getWhatsAppProvider();
        $name     = '';
        $phone    = '';
        $picture  = '';

        // Each provider shows ONLY its own account. The shared wa_* cache is written by whichever provider
        // last saved/refreshed, so reading it as a fallback leaks the other provider's number and name.
        if ($provider === 'meta') {
            $name    = trim((string) $this->get('meta_verified_name', ''));
            $phone   = trim((string) $this->get('meta_display_phone', ''));
            $picture = trim((string) $this->get('wa_profile_picture_url', '')); // only a Meta refresh ever writes a picture
            $connected = trim((string) $this->get('meta_phone_number_id', '')) !== ''
                && trim((string) $this->get('meta_access_token', '')) !== '';
        } else {
            $phone = trim((string) $this->get('cheerio_display_phone', ''));
            // External has no profile endpoint: show only what was entered by hand, otherwise leave it blank.
            $name  = trim((string) $this->get('cheerio_verified_name', ''));
            $connected = $phone !== '' || trim((string) $this->get('cheerio_api_key', '')) !== '';
        }

        return [
            'provider'             => $provider,
            'display_name'         => $name,
            'phone'                => $phone,
            'profile_picture_url'  => $picture,
            'connected'            => $connected && ($name !== '' || $phone !== ''),
        ];
    }

    /**
     * Persist Meta/External display identity for chrome UI.
     *
     * @param array{display_name?: string, verified_name?: string, phone?: string, display_phone?: string, profile_picture_url?: string} $identity
     */
    public function cacheWhatsAppIdentity(array $identity): void
    {
        $name = trim((string) ($identity['display_name'] ?? $identity['verified_name'] ?? ''));
        $phone = trim((string) ($identity['phone'] ?? $identity['display_phone'] ?? ''));
        $picture = trim((string) ($identity['profile_picture_url'] ?? ''));

        if ($name !== '') {
            $this->set('wa_display_name', $name, 'whatsapp', false);
            if ($this->isMetaProvider()) {
                $this->set('meta_verified_name', $name, 'meta', false);
            } else {
                $this->set('cheerio_verified_name', $name, 'cheerio', false);
            }
        }
        if ($phone !== '') {
            $this->set('wa_display_phone', $phone, 'whatsapp', false);
            if ($this->isMetaProvider()) {
                $this->set('meta_display_phone', $phone, 'meta', false);
            } else {
                $this->set('cheerio_display_phone', $phone, 'cheerio', false);
            }
        }
        if ($picture !== '') {
            $this->set('wa_profile_picture_url', $picture, 'whatsapp', false);
        }
    }

    /**
     * Publish phone_number_id → tenant map for shared-domain webhooks (Meta and External numbers).
     */
    protected function syncTenantPhoneRoute(): void
    {
        $tenantKey = TenantContext::get();
        if ($tenantKey === null || $tenantKey === '') {
            return;
        }
        if (! MasterTenantRepository::masterConfigured()) {
            return;
        }

        try {
            $master = new MasterTenantRepository();
            foreach ($this->phoneRoutesToPublish() as $route) {
                // null = keep what the route already has (an empty value must not wipe a saved token).
                $master->upsertPhoneRoute(
                    $route['phone_number_id'],
                    $tenantKey,
                    $route['secret'] !== '' ? $route['secret'] : null,
                    $route['verify_token'] !== '' ? $route['verify_token'] : null
                );
            }
        } catch (\Throwable $e) {
            log_message('error', 'SettingsService::syncTenantPhoneRoute failed for {key}: {msg}', [
                'key' => $tenantKey,
                'msg' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Number ids this client receives webhooks for, each with the secret and verify token of its provider.
     * Without the External id here, External webhooks (messages and delivered / read statuses) that arrive on
     * the shared host cannot be matched to a client and are dropped. When both providers use the same number
     * id, the active provider's credentials are published.
     *
     * @return list<array{phone_number_id: string, secret: string, verify_token: string, provider: string}>
     */
    public function phoneRoutesToPublish(): array
    {
        $meta    = $this->getMetaConfig();
        $cheerio = $this->getCheerioConfig();
        $sets    = [
            self::PROVIDER_META => [
                'phone_number_id' => trim((string) ($meta['phone_number_id'] ?? '')),
                'secret'          => (string) ($meta['app_secret'] ?? ''),
                'verify_token'    => (string) ($meta['verify_token'] ?? ''),
                'provider'        => self::PROVIDER_META,
            ],
            self::PROVIDER_CHEERIO => [
                'phone_number_id' => trim((string) ($cheerio['phone_number_id'] ?? '')),
                'secret'          => (string) ($cheerio['webhook_secret'] ?? ''),
                'verify_token'    => (string) ($cheerio['verify_token'] ?? ''),
                'provider'        => self::PROVIDER_CHEERIO,
            ],
        ];

        $active = $this->getWhatsAppProvider();
        $other  = $active === self::PROVIDER_META ? self::PROVIDER_CHEERIO : self::PROVIDER_META;
        $routes = [];
        foreach ([$active, $other] as $provider) {
            $id = $sets[$provider]['phone_number_id'];
            if ($id === '' || isset($routes[$id])) {
                continue; // nothing to publish, or the active provider already owns this id
            }
            $routes[$id] = $sets[$provider];
        }

        return array_values($routes);
    }

    public function isInstagramInboxEnabled(): bool
    {
        $meta = $this->getMetaConfig();

        return ! empty($meta['inbox_instagram_enabled'])
            && trim((string) ($meta['page_access_token'] ?? '')) !== ''
            && trim((string) ($meta['page_id'] ?? '')) !== '';
    }

    public function isMessengerInboxEnabled(): bool
    {
        $meta = $this->getMetaConfig();

        return ! empty($meta['inbox_messenger_enabled'])
            && trim((string) ($meta['page_access_token'] ?? '')) !== ''
            && trim((string) ($meta['page_id'] ?? '')) !== '';
    }

    public function isInstalled(): bool
    {
        return (string) $this->get('app_installed', '0') === '1';
    }

    public function getEmailProvider(): string
    {
        $provider = strtolower(trim((string) $this->get('email_provider', self::EMAIL_PROVIDER_SMTP)));

        return in_array($provider, [
            self::EMAIL_PROVIDER_SMTP,
            self::EMAIL_PROVIDER_SENDGRID,
            self::EMAIL_PROVIDER_CHEERIO,
            self::EMAIL_PROVIDER_SES,
        ], true) ? $provider : self::EMAIL_PROVIDER_SMTP;
    }

    public function emailProviderLabel(?string $provider = null): string
    {
        return match ($provider ?? $this->getEmailProvider()) {
            self::EMAIL_PROVIDER_SENDGRID => 'SendGrid',
            self::EMAIL_PROVIDER_CHEERIO  => 'External Email API',
            self::EMAIL_PROVIDER_SES      => 'Amazon SES',
            default                       => 'SMTP',
        };
    }

    /**
     * Whether the active email provider has the minimum credentials needed to send.
     */
    public function isEmailConfigured(): bool
    {
        return match ($this->getEmailProvider()) {
            self::EMAIL_PROVIDER_SENDGRID => trim($this->getSendGridConfig()['api_key']) !== '',
            self::EMAIL_PROVIDER_CHEERIO  => trim($this->getCheerioEmailConfig()['api_key']) !== '',
            self::EMAIL_PROVIDER_SES      => trim($this->getSesConfig()['access_key']) !== ''
                && trim($this->getSesConfig()['secret_key']) !== '',
            default => trim($this->getSmtpConfig()['host']) !== ''
                && trim($this->getSmtpConfig()['from_email']) !== '',
        };
    }

    public function setEmailProvider(string $provider): void
    {
        $provider = strtolower(trim($provider));
        if (! in_array($provider, [
            self::EMAIL_PROVIDER_SMTP,
            self::EMAIL_PROVIDER_SENDGRID,
            self::EMAIL_PROVIDER_CHEERIO,
            self::EMAIL_PROVIDER_SES,
        ], true)) {
            throw new RuntimeException('Invalid email provider. Use SMTP, SendGrid, External, or Amazon SES.');
        }

        $this->set('email_provider', $provider, 'email', false);
    }

    public function isSmtpEmailProvider(): bool
    {
        return $this->getEmailProvider() === self::EMAIL_PROVIDER_SMTP;
    }

    public function isSendGridEmailProvider(): bool
    {
        return $this->getEmailProvider() === self::EMAIL_PROVIDER_SENDGRID;
    }

    public function isCheerioEmailProvider(): bool
    {
        return $this->getEmailProvider() === self::EMAIL_PROVIDER_CHEERIO;
    }

    public function isSesEmailProvider(): bool
    {
        return $this->getEmailProvider() === self::EMAIL_PROVIDER_SES;
    }

    /**
     * @return array{
     *     host: string,
     *     port: string,
     *     user: string,
     *     password: string,
     *     encryption: string,
     *     from_email: string,
     *     from_name: string
     * }
     */
    public function getSmtpConfig(): array
    {
        return [
            'host'       => (string) $this->get('smtp_host', ''),
            'port'       => (string) $this->get('smtp_port', '587'),
            'user'       => (string) $this->get('smtp_user', ''),
            'password'   => (string) ($this->get('smtp_password') ?: $this->get('smtp_pass', '')),
            'encryption' => (string) $this->get('smtp_encryption', 'tls'),
            'from_email' => (string) $this->get('smtp_from_email', ''),
            'from_name'  => (string) $this->get('smtp_from_name', ''),
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    public function setSmtpConfig(array $config): void
    {
        $map = [
            'host'       => ['smtp_host', 'smtp', false],
            'port'       => ['smtp_port', 'smtp', false],
            'user'       => ['smtp_user', 'smtp', false],
            'password'   => ['smtp_password', 'smtp', true],
            'encryption' => ['smtp_encryption', 'smtp', false],
            'from_email' => ['smtp_from_email', 'smtp', false],
            'from_name'  => ['smtp_from_name', 'smtp', false],
        ];

        foreach ($map as $inputKey => [$settingKey, $group, $encrypt]) {
            if (! array_key_exists($inputKey, $config)) {
                continue;
            }

            $this->set($settingKey, $config[$inputKey], $group, $encrypt);
            if ($inputKey === 'password' && $config[$inputKey] !== '') {
                $this->set('smtp_pass', $config[$inputKey], 'smtp', true);
            }
        }
    }

    /**
     * @return array{
     *     api_key: string,
     *     from_email: string,
     *     from_name: string,
     *     sender_id: string,
     *     suppression_group_id: string,
     *     custom_unsubscribe_url: string,
     *     ip_pool: string
     * }
     */
    public function getSendGridConfig(): array
    {
        return [
            'api_key'                => (string) $this->get('sendgrid_api_key', ''),
            'from_email'             => (string) $this->get('sendgrid_from_email', ''),
            'from_name'              => (string) $this->get('sendgrid_from_name', ''),
            'sender_id'              => (string) $this->get('sendgrid_sender_id', ''),
            'suppression_group_id'   => (string) $this->get('sendgrid_suppression_group_id', ''),
            'custom_unsubscribe_url' => (string) $this->get('sendgrid_custom_unsubscribe_url', ''),
            'ip_pool'                => (string) $this->get('sendgrid_ip_pool', ''),
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    public function setSendGridConfig(array $config): void
    {
        $map = [
            'api_key'                => ['sendgrid_api_key', 'email', true],
            'from_email'             => ['sendgrid_from_email', 'email', false],
            'from_name'              => ['sendgrid_from_name', 'email', false],
            'sender_id'              => ['sendgrid_sender_id', 'email', false],
            'suppression_group_id'   => ['sendgrid_suppression_group_id', 'email', false],
            'custom_unsubscribe_url' => ['sendgrid_custom_unsubscribe_url', 'email', false],
            'ip_pool'                => ['sendgrid_ip_pool', 'email', false],
        ];

        foreach ($map as $inputKey => [$settingKey, $group, $encrypt]) {
            if (! array_key_exists($inputKey, $config)) {
                continue;
            }

            $this->set($settingKey, $config[$inputKey], $group, $encrypt);
        }
    }

    /**
     * External email uses the same Direct API key as WhatsApp.
     *
     * @return array{api_key: string, default_campaign: string}
     */
    public function getCheerioEmailConfig(): array
    {
        return [
            'api_key'          => (string) ($this->getCheerioConfig()['api_key'] ?? ''),
            'default_campaign' => (string) $this->get('cheerio_email_campaign_name', 'app-direct'),
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    public function setCheerioEmailConfig(array $config): void
    {
        if (array_key_exists('default_campaign', $config)) {
            $this->set('cheerio_email_campaign_name', $config['default_campaign'], 'email', false);
        }
    }

    /**
     * Amazon SES API v2 credentials and configuration.
     *
     * @return array{access_key: string, secret_key: string, region: string, from_email: string, from_name: string}
     */
    public function getSesConfig(): array
    {
        return [
            'access_key' => (string) $this->get('ses_access_key', ''),
            'secret_key' => (string) $this->get('ses_secret_key', ''),
            'region'     => (string) $this->get('ses_region', 'ap-south-1'),
            'from_email' => (string) $this->get('ses_from_email', ''),
            'from_name'  => (string) $this->get('ses_from_name', ''),
            'configuration_set' => (string) $this->get('ses_configuration_set', ''),
            'max_send_rate'     => (string) $this->get('ses_max_send_rate', ''),
            'sns_topic_arn'     => (string) $this->get('ses_sns_topic_arn', ''),
            'marketing_from_email'        => (string) $this->get('ses_marketing_from_email', ''),
            'marketing_from_name'         => (string) $this->get('ses_marketing_from_name', ''),
            'marketing_configuration_set' => (string) $this->get('ses_marketing_configuration_set', ''),
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    public function setSesConfig(array $config): void
    {
        $map = [
            'access_key' => ['ses_access_key', 'email', false],
            'secret_key' => ['ses_secret_key', 'email', true],
            'region'     => ['ses_region', 'email', false],
            'from_email' => ['ses_from_email', 'email', false],
            'from_name'  => ['ses_from_name', 'email', false],
            'configuration_set' => ['ses_configuration_set', 'email', false],
            'max_send_rate'     => ['ses_max_send_rate', 'email', false],
            'sns_topic_arn'     => ['ses_sns_topic_arn', 'email', false],
            'marketing_from_email'        => ['ses_marketing_from_email', 'email', false],
            'marketing_from_name'         => ['ses_marketing_from_name', 'email', false],
            'marketing_configuration_set' => ['ses_marketing_configuration_set', 'email', false],
        ];

        foreach ($map as $inputKey => [$settingKey, $group, $encrypt]) {
            if (! array_key_exists($inputKey, $config)) {
                continue;
            }

            $this->set($settingKey, $config[$inputKey], $group, $encrypt);
        }
    }

    /**
     * Resolve public webhook base + callback for local (tunnel) vs live (HTTPS domain).
     *
     * Priority: saved override → auto (live site_url / current HTTPS request / tunnel host).
     *
     * @return array{
     *   mode: string,
     *   source: string,
     *   public_base: string,
     *   public_callback: string,
     *   auto_base: string,
     *   auto_callback: string,
     *   saved_base: string,
     *   local_callback: string,
     *   hint: string,
     *   auto_persisted: bool
     * }
     */
    public function resolveWebhookPublicConfig(?string $requestOrigin = null): array
    {
        $localCallback = site_url('webhooks');
        $savedBase     = rtrim((string) $this->get('webhook_public_base', ''), '/');
        $autoBase      = $this->detectAutoWebhookPublicBase($requestOrigin);
        $mode          = $this->resolveWebhookMode($autoBase !== '' ? $autoBase : $savedBase);
        $effectiveBase = $savedBase !== '' ? $savedBase : $autoBase;
        $source        = $savedBase !== '' ? 'saved' : ($autoBase !== '' ? 'auto' : 'none');

        $path = (string) (parse_url($localCallback, PHP_URL_PATH) ?: '/webhooks');
        $build = static function (string $base) use ($localCallback, $path): string {
            $base = rtrim($base, '/');
            if ($base === '') {
                return $localCallback;
            }

            return $base . $path;
        };

        $hint = match (true) {
            $mode === 'live' && $effectiveBase !== '' => 'Live domain detected — callback auto from HTTPS host. Override only if Meta needs a different URL.',
            $mode === 'live' => 'Live: open Settings on your public HTTPS domain so callback can auto-detect.',
            $autoBase !== '' && SubdomainDatabase::isLocalTunnelHost((string) (parse_url($autoBase, PHP_URL_HOST) ?: '')) => 'Local tunnel detected from this page — callback auto-filled. Save / Auto to pin Meta/External.',
            default => 'Local: start Cloudflare/ngrok, open Settings via that HTTPS URL, click Auto — or paste tunnel URL.',
        };

        return [
            'mode'            => $mode,
            'source'          => $source,
            'public_base'     => $effectiveBase,
            'public_callback' => $build($effectiveBase),
            'auto_base'       => $autoBase,
            'auto_callback'   => $build($autoBase),
            'saved_base'      => $savedBase,
            'local_callback'  => $localCallback,
            'hint'            => $hint,
            'auto_persisted'  => false,
        ];
    }

    /**
     * On live HTTPS domain: if webhook base is empty, detect + persist automatically.
     *
     * @return array<string, mixed>
     */
    public function ensureLiveWebhookPublicBasePersisted(?string $requestOrigin = null): array
    {
        $resolved = $this->resolveWebhookPublicConfig($requestOrigin);
        $autoBase = rtrim((string) ($resolved['auto_base'] ?? ''), '/');
        $saved    = rtrim((string) ($resolved['saved_base'] ?? ''), '/');
        $mode     = (string) ($resolved['mode'] ?? 'local');

        if ($mode !== 'live' || $autoBase === '' || ! str_starts_with($autoBase, 'https://')) {
            return $resolved;
        }

        // Persist when empty, or when saved value is a stale local tunnel but we're now on live.
        $savedHost = strtolower((string) (parse_url($saved, PHP_URL_HOST) ?: ''));
        $shouldPersist = $saved === ''
            || ($savedHost !== '' && SubdomainDatabase::isLocalTunnelHost($savedHost));

        if (! $shouldPersist) {
            return $resolved;
        }

        $this->set('webhook_public_base', $autoBase, 'whatsapp');
        $this->syncWebhookHostRoute($autoBase);
        $resolved = $this->resolveWebhookPublicConfig($requestOrigin);
        $resolved['auto_persisted'] = true;
        $resolved['source'] = 'auto';
        $resolved['hint'] = 'Live callback auto-detected and saved from your HTTPS domain.';

        return $resolved;
    }

    /**
     * Pin vanity webhook host → current tenant in master (elintomreach → swasthe_testing).
     */
    public function syncWebhookHostRoute(string $publicBase): void
    {
        $tenantKey = trim((string) (TenantContext::get() ?? ''));
        if ($tenantKey === '' || ! MasterTenantRepository::masterConfigured()) {
            return;
        }

        try {
            (new MasterTenantRepository())->syncHostRoutesFromPublicBase($publicBase, $tenantKey);
        } catch (\Throwable $e) {
            log_message('warning', 'SettingsService::syncWebhookHostRoute failed: {msg}', [
                'msg' => $e->getMessage(),
            ]);
        }
    }

    /**
     * live = production env OR public non-tunnel HTTPS host.
     */
    public function resolveWebhookMode(string $httpsOriginOrEmpty = ''): string
    {
        if (defined('ENVIRONMENT') && ENVIRONMENT === 'production') {
            return 'live';
        }

        $origin = $httpsOriginOrEmpty !== '' ? $httpsOriginOrEmpty : $this->detectAutoWebhookPublicBase();
        $host   = strtolower((string) (parse_url($origin, PHP_URL_HOST) ?: ''));
        if ($host === '' || $this->isLocalDevHost($host) || SubdomainDatabase::isLocalTunnelHost($host)) {
            return 'local';
        }

        return 'live';
    }

    /**
     * Auto HTTPS origin for webhooks (no manual paste when possible).
     */
    public function detectAutoWebhookPublicBase(?string $requestOrigin = null): string
    {
        $candidates = [];

        if (is_string($requestOrigin) && $requestOrigin !== '') {
            $candidates[] = $requestOrigin;
        }

        // Current browser request (live domain or tunnel) — prefer real HTTPS / forwarded proto.
        try {
            $req = service('request');
            if ($req !== null) {
                $host = (string) ($req->getServer('HTTP_HOST') ?: $req->getServer('SERVER_NAME') ?: '');
                if ($host !== '') {
                    $https = $req->isSecure()
                        || strtolower((string) $req->getServer('HTTP_X_FORWARDED_PROTO')) === 'https'
                        || (string) $req->getServer('SERVER_PORT') === '443';
                    // Live servers often terminate TLS at proxy; treat public host as https.
                    if (! $https && ! $this->isLocalDevHost(strtolower($host)) && ! SubdomainDatabase::isLocalTunnelHost(strtolower($host))) {
                        $https = true;
                    }
                    $candidates[] = ($https ? 'https' : 'http') . '://' . $host;
                }
            }
        } catch (\Throwable $e) {
            // CLI / early boot
        }

        if (! empty($_SERVER['HTTP_HOST'])) {
            $https = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (isset($_SERVER['SERVER_PORT']) && (string) $_SERVER['SERVER_PORT'] === '443')
                || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
            $host = (string) $_SERVER['HTTP_HOST'];
            if (! $https && ! $this->isLocalDevHost(strtolower($host)) && ! SubdomainDatabase::isLocalTunnelHost(strtolower($host))) {
                $https = true;
            }
            $candidates[] = ($https ? 'https' : 'http') . '://' . $host;
        }

        $appUrl = trim((string) $this->get('app_url', ''));
        if ($appUrl !== '') {
            $candidates[] = $appUrl;
        }
        $candidates[] = (string) config('App')->baseURL;
        $candidates[] = site_url('/');

        $livePick   = '';
        $tunnelPick = '';

        foreach ($candidates as $raw) {
            $origin = $this->normalizeHttpsOrigin((string) $raw);
            if ($origin === '') {
                continue;
            }
            $host = strtolower((string) (parse_url($origin, PHP_URL_HOST) ?: ''));
            if ($host === '' || $this->isLocalDevHost($host)) {
                continue;
            }
            if (SubdomainDatabase::isLocalTunnelHost($host)) {
                if ($tunnelPick === '') {
                    $tunnelPick = $origin;
                }
                continue;
            }
            // First real public domain wins (live).
            if ($livePick === '') {
                $livePick = $origin;
            }
        }

        if ($livePick !== '') {
            return $livePick;
        }

        // Local lab: tunnel is OK.
        return $tunnelPick;
    }

    protected function isLocalDevHost(string $host): bool
    {
        $host = strtolower(trim($host));

        return $host === ''
            || $host === 'localhost'
            || $host === '127.0.0.1'
            || str_starts_with($host, '192.168.')
            || str_starts_with($host, '10.')
            || preg_match('/^172\.(1[6-9]|2\d|3[0-1])\./', $host) === 1;
    }

    public function normalizeHttpsOrigin(string $input): string
    {
        $input = trim($input);
        if ($input === '') {
            return '';
        }
        if (! preg_match('#^https?://#i', $input)) {
            $input = 'https://' . ltrim($input, '/');
        }
        $parts = parse_url($input);
        if (! is_array($parts) || empty($parts['host'])) {
            return '';
        }
        $host = (string) $parts['host'];
        $port = isset($parts['port']) ? (':' . (int) $parts['port']) : '';

        return 'https://' . $host . $port;
    }

    /**
     * AI Bot & Copilot settings.
     *
     * @return array{
     *     enabled: bool,
     *     provider: string,
     *     api_key: string,
     *     model: string,
     *     system_prompt: string,
     *     business_name: string,
     *     max_consecutive_replies: int,
     *     cooldown_seconds: int,
     *     human_keywords: string
     * }
     */
    public function getAiConfig(): array
    {
        return [
            'enabled'                 => in_array(strtolower(trim((string) $this->get('ai_enabled', '0'))), ['1', 'true', 'yes', 'on'], true),
            'provider'                => (string) ($this->get('ai_provider', 'gemini')),
            'api_key'                 => (string) ($this->get('ai_api_key', '')),
            'model'                   => (string) ($this->get('ai_model', 'gemini-flash-latest')),
            'system_prompt'           => (string) ($this->get('ai_system_prompt', "You are an official, polite WhatsApp AI assistant for our business.\nAnswer customer questions concisely in English, Marathi, or Hindi based on the language they use.\nKeep answers within 2-3 sentences max.")),
            'business_name'           => (string) ($this->get('ai_business_name', (string) ($this->get('app_name', 'Our Business')))),
            'max_consecutive_replies' => (int) ($this->get('ai_max_consecutive_replies', 3)),
            'cooldown_seconds'        => (int) ($this->get('ai_cooldown_seconds', 3)),
            'human_keywords'          => (string) ($this->get('ai_human_keywords', 'human,agent,support,representative,manus,madat,manushya,call')),
            'handoff_user_id'         => (int) ($this->get('ai_handoff_user_id', 0)),
            'handoff_message'         => (string) ($this->get('ai_handoff_message', "Thanks for your question. I've passed it to our team and a representative will reply to you shortly.")),
        ];
    }

    /**
     * Persist AI settings.
     *
     * @param array<string, mixed> $config
     */
    public function setAiConfig(array $config): void
    {
        $map = [
            'enabled'                 => ['ai_enabled', 'ai', false],
            'provider'                => ['ai_provider', 'ai', false],
            'api_key'                 => ['ai_api_key', 'ai', true],
            'model'                   => ['ai_model', 'ai', false],
            'system_prompt'           => ['ai_system_prompt', 'ai', false],
            'business_name'           => ['ai_business_name', 'ai', false],
            'max_consecutive_replies' => ['ai_max_consecutive_replies', 'ai', false],
            'cooldown_seconds'        => ['ai_cooldown_seconds', 'ai', false],
            'human_keywords'          => ['ai_human_keywords', 'ai', false],
            'handoff_user_id'         => ['ai_handoff_user_id', 'ai', false],
            'handoff_message'         => ['ai_handoff_message', 'ai', false],
        ];

        foreach ($map as $inputKey => [$settingKey, $group, $encrypt]) {
            if (! array_key_exists($inputKey, $config)) {
                continue;
            }

            $val = $config[$inputKey];
            if ($inputKey === 'enabled') {
                $val = ! empty($val) ? '1' : '0';
            } elseif ($inputKey === 'api_key') {
                $val = trim((string) $val);
                if ($val === '') {
                    // Don't overwrite existing secret if left blank/masked in UI
                    continue;
                }
            } elseif (is_numeric($val)) {
                $val = (string) $val;
            }

            $this->set($settingKey, $val, $group, $encrypt);
        }
    }
}
