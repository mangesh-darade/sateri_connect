<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\Services;
use Config\WhatsApp as WhatsAppConfig;
use RuntimeException;

/**
 * Meta WhatsApp Embedded Signup onboarding (Tech Provider / Solution Partner).
 *
 * Flow: Connect WhatsApp → FB.login (config_id) → code + WABA/phone IDs →
 * exchange code for business token → store credentials → register phone → subscribe webhooks.
 *
 * @see https://developers.facebook.com/docs/whatsapp/embedded-signup/implementation/
 */
class MetaEmbeddedSignup
{
    protected SettingsService $settings;
    protected WhatsAppConfig $config;

    public function __construct(?SettingsService $settings = null, ?WhatsAppConfig $config = null)
    {
        $this->settings = $settings ?? new SettingsService();
        $this->config   = $config ?? config(WhatsAppConfig::class);
    }

    /**
     * Resolve Tech Provider launch credentials:
     * tenant settings → platform_settings → env.
     *
     * @return array{app_id: string, config_id: string, app_secret: string, api_version: string, ready: bool, managed: bool, source: string}
     */
    public function resolveLaunchCredentials(): array
    {
        $meta = $this->settings->getMetaConfig();
        $appId = trim((string) ($meta['app_id'] ?? ''));
        $configId = trim((string) ($meta['embedded_config_id'] ?? ''));
        $appSecret = trim((string) ($meta['app_secret'] ?? ''));
        $apiVersion = trim((string) ($meta['api_version'] ?? $this->config->graphApiVersion ?? 'v26.0')) ?: 'v26.0';
        $source = 'tenant';
        $managed = false;

        $tenantReady = $appId !== '' && $configId !== '' && $appSecret !== '';
        if (! $tenantReady) {
            try {
                $platform = (new MasterTenantRepository())->getPlatformMetaTechProvider();
            } catch (\Throwable $e) {
                $platform = [
                    'app_id' => '', 'config_id' => '', 'app_secret' => '',
                    'api_version' => $apiVersion, 'ready' => false, 'source' => 'none',
                ];
            }

            $fromPlatform = false;
            if ($appId === '' && trim((string) ($platform['app_id'] ?? '')) !== '') {
                $appId = trim((string) $platform['app_id']);
                $fromPlatform = true;
            }
            if ($configId === '' && trim((string) ($platform['config_id'] ?? '')) !== '') {
                $configId = trim((string) $platform['config_id']);
                $fromPlatform = true;
            }
            if ($appSecret === '' && trim((string) ($platform['app_secret'] ?? '')) !== '') {
                $appSecret = trim((string) $platform['app_secret']);
                $fromPlatform = true;
            }
            if (! empty($platform['api_version'])) {
                $apiVersion = trim((string) $platform['api_version']) ?: $apiVersion;
            }
            if ($fromPlatform) {
                $managed = true;
                $source = (string) ($platform['source'] ?? 'platform');
            }
        }

        return [
            'app_id'      => $appId,
            'config_id'   => $configId,
            'app_secret'  => $appSecret,
            'api_version' => $apiVersion,
            'ready'       => $appId !== '' && $configId !== '' && $appSecret !== '',
            'managed'     => $managed,
            'source'      => $source,
        ];
    }

    /**
     * Whether Settings has enough Meta app credentials to launch Embedded Signup.
     */
    public function isLaunchReady(): bool
    {
        return $this->resolveLaunchCredentials()['ready'];
    }

    /**
     * Public values safe to expose to the Settings page for FB.init / FB.login.
     *
     * @return array{app_id: string, config_id: string, api_version: string, ready: bool, managed: bool, source: string}
     */
    public function clientConfig(): array
    {
        $creds = $this->resolveLaunchCredentials();

        return [
            'app_id'      => $creds['app_id'],
            'config_id'   => $creds['config_id'],
            'api_version' => $creds['api_version'],
            'ready'       => $creds['ready'],
            'managed'     => $creds['managed'],
            'source'      => $creds['source'],
        ];
    }

    /**
     * Exchange Embedded Signup code, persist token + IDs, register phone, subscribe webhooks.
     *
     * @param array{app_id?: string, app_secret?: string, api_version?: string, config_id?: string}|null $providerCreds
     *
     * @return array<string, mixed>
     */
    public function complete(
        string $code,
        string $wabaId,
        string $phoneNumberId,
        ?string $businessId = null,
        ?string $pin = null,
        ?string $redirectUri = null,
        ?array $providerCreds = null
    ): array {
        $code          = trim($code);
        $wabaId        = trim($wabaId);
        $phoneNumberId = trim($phoneNumberId);
        $businessId    = $businessId !== null ? trim($businessId) : '';

        if ($code === '') {
            throw new RuntimeException('Embedded Signup auth code is missing. Retry Connect WhatsApp.');
        }
        if ($wabaId === '') {
            throw new RuntimeException('WABA ID was not returned by Embedded Signup.');
        }
        if ($phoneNumberId === '') {
            throw new RuntimeException(
                'Phone Number ID was not returned. Complete the phone verification step in Meta, then try again.'
            );
        }

        // A number already routed to another active client must not be taken over: its webhooks would
        // keep going to that client while this one saves a token for it.
        $currentKey = (string) TenantContext::get();
        if ($currentKey !== '' && MasterTenantRepository::masterConfigured()) {
            $master = new MasterTenantRepository();
            $route  = $master->findPhoneRoute($phoneNumberId);
            $owner  = is_array($route) ? strtolower(trim((string) ($route['tenant_key'] ?? ''))) : '';
            if ($owner !== '' && $owner !== strtolower($currentKey) && $master->findActiveTenant($owner) !== null) {
                throw new RuntimeException('This WhatsApp number is already connected to another workspace.');
            }
        }

        $tokenResult = $this->exchangeCodeForToken($code, (string) $redirectUri, $providerCreds);
        $accessToken = trim((string) ($tokenResult['access_token'] ?? ''));
        if ($accessToken === '') {
            throw new RuntimeException('Meta did not return an access token for the Embedded Signup code.');
        }

        $metaUpdate = [
            'access_token'    => $accessToken,
            'waba_id'         => $wabaId,
            'phone_number_id' => $phoneNumberId,
        ];
        if ($businessId !== '') {
            $metaUpdate['business_id'] = $businessId;
        }
        if ($pin !== null && preg_match('/^\d{6}$/', $pin) === 1) {
            $metaUpdate['two_step_pin'] = $pin;
        }
        if (is_array($providerCreds)) {
            $providerAppId = trim((string) ($providerCreds['app_id'] ?? ''));
            $providerSecret = trim((string) ($providerCreds['app_secret'] ?? ''));
            $providerVersion = trim((string) ($providerCreds['api_version'] ?? ''));
            $providerConfig = trim((string) ($providerCreds['config_id'] ?? ''));
            if ($providerAppId !== '') {
                $metaUpdate['app_id'] = $providerAppId;
            }
            if ($providerSecret !== '') {
                $metaUpdate['app_secret'] = $providerSecret;
            }
            if ($providerVersion !== '') {
                $metaUpdate['api_version'] = $providerVersion;
            }
            if ($providerConfig !== '') {
                $metaUpdate['embedded_config_id'] = $providerConfig;
            }
        }

        $this->settings->setMetaConfig($metaUpdate);
        $this->settings->setWhatsAppProvider(SettingsService::PROVIDER_META);

        $warnings = [];
        $register = null;
        $subscribe = null;

        $effectivePin = $pin;
        if ($effectivePin === null || preg_match('/^\d{6}$/', $effectivePin) !== 1) {
            $stored = (string) ($this->settings->getMetaConfig()['two_step_pin'] ?? '');
            $effectivePin = $stored;
        }
        $newPin = '';
        if (preg_match('/^\d{6}$/', $effectivePin) !== 1) {
            $newPin       = $this->randomPin();
            $effectivePin = $newPin;
        }

        try {
            $register = $this->registerPhoneNumber($phoneNumberId, $accessToken, $effectivePin);
            if ($newPin !== '' && ! empty($register['success'])) {
                $this->settings->setMetaConfig(['two_step_pin' => $newPin]);
            }
        } catch (\Throwable $e) {
            $warnings[] = 'Phone register: ' . $e->getMessage();
            log_message('warning', 'MetaEmbeddedSignup register failed: {msg}', ['msg' => $e->getMessage()]);
        }

        try {
            $api = new MetaCloudAPI($this->settings);
            $subscribe = $api->subscribeWabaWebhook();
        } catch (\Throwable $e) {
            $warnings[] = 'Webhook subscribe: ' . $e->getMessage();
            log_message('warning', 'MetaEmbeddedSignup webhook subscribe failed: {msg}', [
                'msg' => $e->getMessage(),
            ]);
        }

        $displayPhone = '';
        $verifiedName = '';
        $profilePic   = '';
        try {
            $identity = (new WhatsAppIdentityService($this->settings))->refreshFromMeta(true);
            $displayPhone = (string) ($identity['phone'] ?? '');
            $verifiedName = (string) ($identity['display_name'] ?? '');
            $profilePic   = (string) ($identity['profile_picture_url'] ?? '');
        } catch (\Throwable $e) {
            $warnings[] = 'Identity refresh: ' . $e->getMessage();
            try {
                $api  = new MetaCloudAPI($this->settings);
                $info = $api->getPhoneNumberInfo();
                $displayPhone = (string) ($info['display_phone'] ?? '');
                $verifiedName = (string) ($info['verified_name'] ?? '');
            } catch (\Throwable $e2) {
                $warnings[] = 'Phone info: ' . $e2->getMessage();
            }
        }

        $templateSummary  = null;
        $standardTemplate = null;
        try {
            $templateSummary = (new TemplateSyncService(new WhatsAppCloudAPI($this->settings), $this->settings))->sync($wabaId);
        } catch (\Throwable $e) {
            $warnings[] = 'Template sync: ' . $e->getMessage();
            MetaGraphLogger::log('onboarding.templates.sync_failed', [
                'waba_id'         => $wabaId,
                'phone_number_id' => $phoneNumberId,
                'detail'          => $e->getMessage(),
            ], 'warning');
        }

        try {
            $standardTemplate = (new StandardTemplateOnboarding(
                new WhatsAppCloudAPI($this->settings),
                $this->settings
            ))->ensureOrderConfirmation();
            if (($standardTemplate['action'] ?? '') === 'failed') {
                $warnings[] = 'Standard template: ' . ($standardTemplate['message'] ?? 'failed');
            }
        } catch (\Throwable $e) {
            $warnings[] = 'Standard template: ' . $e->getMessage();
        }

        MetaGraphLogger::log('onboarding.complete', [
            'waba_id'         => $wabaId,
            'phone_number_id' => $phoneNumberId,
            'detail'          => 'app_connected=1',
        ]);

        return [
            'ok'                => true,
            'provider'          => 'meta',
            'waba_id'           => $wabaId,
            'phone_number_id'   => $phoneNumberId,
            'business_id'       => $businessId,
            'display_phone'     => $displayPhone,
            'verified_name'     => $verifiedName,
            'profile_picture_url' => $profilePic,
            'token_type'        => (string) ($tokenResult['token_type'] ?? 'bearer'),
            'registered'        => is_array($register) && ! empty($register['success']),
            'webhook'           => $subscribe,
            'warnings'          => $warnings,
            'templates'         => $templateSummary,
            'standard_template' => $standardTemplate,
        ];
    }

    /**
     * GET /oauth/access_token — exchange Embedded Signup code (TTL ~30s) for business token.
     *
     * FB.login binds the code to the dialog redirect_uri. Send that URI only when it was
     * captured from the popup. A guessed URI is rejected with the same error as a missing one.
     *
     * @param array{app_id?: string, app_secret?: string, api_version?: string, config_id?: string}|null $providerCreds
     *
     * @return array<string, mixed>
     */
    public function exchangeCodeForToken(string $code, string $redirectUri = '', ?array $providerCreds = null): array
    {
        $creds      = $this->resolveLaunchCredentials();
        $appId      = $creds['app_id'];
        $appSecret  = $creds['app_secret'];
        $apiVersion = $creds['api_version'];
        if (is_array($providerCreds)) {
            $overrideId = trim((string) ($providerCreds['app_id'] ?? ''));
            $overrideSecret = trim((string) ($providerCreds['app_secret'] ?? ''));
            $overrideVersion = trim((string) ($providerCreds['api_version'] ?? ''));
            if ($overrideId !== '' && $overrideSecret !== '') {
                $appId = $overrideId;
                $appSecret = $overrideSecret;
                if ($overrideVersion !== '') {
                    $apiVersion = $overrideVersion;
                }
            }
        }
        $meta       = $this->settings->getMetaConfig();

        if ($appId === '' || $appSecret === '') {
            throw new RuntimeException(
                'Meta Tech Provider App ID / App Secret missing. Ask platform admin to save Embedded Signup credentials.'
            );
        }

        $base = rtrim((string) ($meta['graph_base_url'] ?? $this->config->graphBaseUrl), '/');
        $url  = $base . '/' . $apiVersion . '/oauth/access_token';

        $client = Services::curlrequest([
            'timeout'         => $this->config->defaultTimeout,
            'http_errors'     => false,
            'connect_timeout' => 15,
            'verify'          => $this->resolveSslVerify(),
        ], null, null, false);

        // The popup's redirect_uri carries a per-login fragment the browser cannot always hand over,
        // so after a redirect_uri rejection the exchange is tried once more without it (Meta's own
        // Embedded Signup token call sends none).
        $redirectUri = $this->oauthRedirectUri($redirectUri);
        $attempts    = $redirectUri !== '' ? [$redirectUri, ''] : [''];

        $msg = '';
        foreach ($attempts as $i => $attemptRedirect) {
            $query = [
                'client_id'     => $appId,
                'client_secret' => $appSecret,
                'code'          => $code,
            ];
            if ($attemptRedirect !== '') {
                $query['redirect_uri'] = $attemptRedirect;
            }

            $response = $client->request('POST', $url, [
                'headers'     => ['Accept' => 'application/json'],
                'form_params' => $query,
            ]);

            $status  = $response->getStatusCode();
            $body    = (string) $response->getBody();
            $decoded = json_decode($body, true);
            if (! is_array($decoded)) {
                $decoded = ['raw' => $body];
            }

            if ($status >= 200 && $status < 300 && ! empty($decoded['access_token'])) {
                return $decoded;
            }

            $msg = $this->extractError($decoded) ?: ('HTTP ' . $status);
            $isLast = $i === array_key_last($attempts);
            if ($isLast || preg_match('/redirect_uri|verification code/i', $msg) !== 1) {
                break;
            }
            log_message('warning', 'Embedded Signup token exchange rejected the redirect_uri, retrying without it.');
        }

        throw new RuntimeException('Token exchange failed: ' . $msg);
    }

    /**
     * POST /{phone-number-id}/register — enable Cloud API for the onboarded number.
     *
     * @return array<string, mixed>
     */
    public function registerPhoneNumber(string $phoneNumberId, string $accessToken, string $pin): array
    {
        $phoneNumberId = trim($phoneNumberId);
        $pin           = trim($pin);
        if ($phoneNumberId === '') {
            throw new RuntimeException('Phone Number ID is required to register.');
        }
        if (preg_match('/^\d{6}$/', $pin) !== 1) {
            throw new RuntimeException('Two-step PIN must be exactly 6 digits.');
        }

        $meta       = $this->settings->getMetaConfig();
        $apiVersion = (string) ($meta['api_version'] ?? $this->config->graphApiVersion ?? 'v26.0') ?: 'v26.0';
        $base       = rtrim((string) ($meta['graph_base_url'] ?? $this->config->graphBaseUrl), '/');
        $url        = $base . '/' . $apiVersion . '/' . $phoneNumberId . '/register';

        $client = Services::curlrequest([
            'timeout'         => $this->config->defaultTimeout,
            'http_errors'     => false,
            'connect_timeout' => 15,
            'verify'          => $this->resolveSslVerify(),
        ], null, null, false);

        $response = $client->request('POST', $url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $accessToken,
                'Accept'        => 'application/json',
                'Content-Type'  => 'application/json',
            ],
            'json' => [
                'messaging_product' => 'whatsapp',
                'pin'               => $pin,
            ],
        ]);

        $status  = $response->getStatusCode();
        $body    = (string) $response->getBody();
        $decoded = json_decode($body, true);
        if (! is_array($decoded)) {
            $decoded = ['raw' => $body];
        }

        if ($status < 200 || $status >= 300) {
            $msg = $this->extractError($decoded) ?: ('HTTP ' . $status);
            throw new RuntimeException($msg);
        }

        return $decoded;
    }

    /**
     * Only the Facebook JS SDK redirect is accepted. Anything else is ignored.
     */
    protected function oauthRedirectUri(string $redirectUri): string
    {
        $redirectUri = trim($redirectUri);
        if ($redirectUri === '' || strlen($redirectUri) > 2048) {
            return '';
        }

        $parts = parse_url($redirectUri);
        if (! is_array($parts)) {
            return '';
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host   = strtolower((string) ($parts['host'] ?? ''));
        $allowedHost = $host === 'facebook.com'
            || str_ends_with($host, '.facebook.com')
            || $host === 'facebook.net'
            || str_ends_with($host, '.facebook.net');
        if ($scheme !== 'https' || ! $allowedHost) {
            return '';
        }

        return $redirectUri;
    }

    /** Two-step PIN for a number that has none saved yet. Never log it. */
    protected function randomPin(): string
    {
        return str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * @param array<string, mixed> $decoded
     */
    protected function extractError(array $decoded): string
    {
        if (isset($decoded['error']['message']) && is_string($decoded['error']['message'])) {
            return $decoded['error']['message'];
        }
        if (isset($decoded['error_message']) && is_string($decoded['error_message'])) {
            return $decoded['error_message'];
        }
        if (isset($decoded['message']) && is_string($decoded['message'])) {
            return $decoded['message'];
        }

        return '';
    }

    /**
     * @return bool|string
     */
    protected function resolveSslVerify(): bool|string
    {
        $configured = $this->config->sslVerify;

        if (is_bool($configured)) {
            return $configured;
        }
        if (is_string($configured) && $configured !== '' && is_file($configured)) {
            return $configured;
        }

        $ini = (string) (ini_get('curl.cainfo') ?: ini_get('openssl.cafile') ?: '');
        if ($ini !== '' && is_file($ini)) {
            return $ini;
        }

        $env = (string) (getenv('SSL_CERT_FILE') ?: getenv('CURL_CA_BUNDLE') ?: '');
        if ($env !== '' && is_file($env)) {
            return $env;
        }

        $local = WRITEPATH . 'certs/cacert.pem';
        if (is_file($local)) {
            return $local;
        }

        return true;
    }
}
