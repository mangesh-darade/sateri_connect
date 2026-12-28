<?php

namespace App\Libraries;

/**
 * Validates WhatsApp webhook verification challenges and signatures.
 * Protocol is Meta-shaped (hub.* + X-Hub-Signature-256) for both Cheerio and Meta.
 *
 * Accepts credentials from either provider so both dashboards can deliver
 * while Settings → active provider controls Chat / default keyword sends.
 */
class WebhookValidator
{
    protected SettingsService $settings;

    public function __construct(?SettingsService $settings = null)
    {
        $this->settings = $settings ?? new SettingsService();
    }

    /**
     * Handle webhook subscription challenge (hub.mode / hub.verify_token / hub.challenge).
     *
     * @return string|false Challenge string on success, false on failure
     */
    public function verifyChallenge(?string $mode, ?string $token, ?string $challenge): string|false
    {
        if ($mode !== 'subscribe' || $token === null || $token === '' || $challenge === null || $challenge === '') {
            return false;
        }

        foreach ($this->webhookCredentialSets() as $set) {
            $verifyToken = (string) ($set['verify_token'] ?? '');
            if ($verifyToken !== '' && hash_equals($verifyToken, $token)) {
                return $challenge;
            }
        }

        // Portal multi-client: accept any active tenant/platform verify token from master.
        if (MasterTenantRepository::masterConfigured()) {
            foreach ((new MasterTenantRepository())->allVerifyTokens() as $masterToken) {
                if ($masterToken !== '' && hash_equals($masterToken, $token)) {
                    return $challenge;
                }
            }
        }

        log_message('warning', 'Webhook challenge failed: verify token mismatch (tried cheerio+meta+master).');

        return false;
    }

    /**
     * Key for the External (Cheerio) callback URL. Cheerio cannot sign with our secret, so the URL
     * carries this key instead. It is derived from the Webhook Secret: the secret itself never appears
     * in a URL, and changing the secret changes the key.
     */
    public static function externalUrlKey(string $webhookSecret, string $tenantKey): string
    {
        if ($webhookSecret === '') {
            return '';
        }

        return hash_hmac('sha256', 'external-webhook-url|' . $tenantKey, $webhookSecret);
    }

    /** True when the URL key belongs to the client that is loaded now. */
    public function matchesExternalUrlKey(string $key): bool
    {
        // The saved External secret only: the config fallback can be the Meta app secret that clients share.
        $expected = self::externalUrlKey((string) $this->settings->get('cheerio_webhook_secret', ''), (string) TenantContext::get());

        return $expected !== '' && hash_equals($expected, $key);
    }

    /**
     * A URL key is weaker than a signature, so it only carries chat messages and their delivery
     * statuses, and only for the WhatsApp number saved for this client.
     *
     * @param array<string, mixed> $payload one-entry payload
     */
    public function externalPayloadAllowed(array $payload): bool
    {
        $object = strtolower((string) ($payload['object'] ?? ''));
        if ($object !== '' && $object !== 'whatsapp_business_account') {
            return false;
        }

        $saved   = preg_replace('/\D+/', '', (string) $this->settings->get('cheerio_display_phone', ''));
        $changes = $payload['entry'][0]['changes'] ?? null;
        if ($saved === '' || ! is_array($changes) || $changes === []) {
            return false;
        }

        $phone_number_id = null;
        foreach ($changes as $change) {
            $metadata = $change['value']['metadata'] ?? [];
            $display  = preg_replace('/\D+/', '', (string) ($metadata['display_phone_number'] ?? ''));
            $id       = (string) ($metadata['phone_number_id'] ?? '');
            if (($change['field'] ?? '') !== 'messages' || $display !== $saved) {
                return false;
            }
            if ($phone_number_id !== null && $id !== $phone_number_id) {
                return false;
            }
            $phone_number_id = $id;
        }

        return true;
    }

    /**
     * Validate X-Hub-Signature-256 HMAC SHA256 signature against Cheerio or Meta secret.
     *
     * @param string $rawBody         Raw request body
     * @param string $signatureHeader Value of X-Hub-Signature-256 (sha256=...)
     */
    public function validateSignature(string $rawBody, ?string $signatureHeader): bool
    {
        return $this->matchSignatureProvider($rawBody, $signatureHeader) !== null;
    }

    /**
     * Which provider secret matched the signature (null if none).
     */
    public function matchSignatureProvider(string $rawBody, ?string $signatureHeader, string $phoneNumberId = ''): ?string
    {
        if ($signatureHeader === null || $signatureHeader === '') {
            log_message('warning', 'Webhook signature missing.');

            return null;
        }

        foreach ($this->webhookCredentialSets() as $set) {
            $appSecret = (string) ($set['webhook_secret'] ?? '');
            if ($appSecret === '') {
                continue;
            }

            $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $appSecret);
            if (hash_equals($expected, $signatureHeader)) {
                return (string) $set['provider'];
            }
        }

        if (MasterTenantRepository::masterConfigured()) {
            foreach ((new MasterTenantRepository())->appSecretsForPhoneNumber($phoneNumberId) as $secret) {
                $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $secret);
                if (hash_equals($expected, $signatureHeader)) {
                    return 'master';
                }
            }
        }

        log_message('warning', 'Webhook signature mismatch (tried cheerio+meta+master secrets).');

        return null;
    }

    /**
     * Signature check that needs no tenant database: the route's own secret plus platform-level secrets.
     * Safe to run before any tenant is selected.
     */
    public function signedByMasterSecret(string $rawBody, ?string $signatureHeader, string $phoneNumberId = ''): bool
    {
        if ($signatureHeader === null || $signatureHeader === '' || ! MasterTenantRepository::masterConfigured()) {
            return false;
        }

        foreach ((new MasterTenantRepository())->appSecretsForPhoneNumber($phoneNumberId) as $secret) {
            if (hash_equals('sha256=' . hash_hmac('sha256', $rawBody, $secret), $signatureHeader)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Active provider first, then the other — so Settings preference wins when both match.
     *
     * @return list<array{provider: string, verify_token: string, webhook_secret: string}>
     */
    protected function webhookCredentialSets(): array
    {
        $active   = $this->settings->getWhatsAppProvider();
        $cheerio  = $this->settings->getCheerioConfig();
        $meta     = $this->settings->getMetaConfig();
        $sets     = [
            SettingsService::PROVIDER_CHEERIO => [
                'provider'       => SettingsService::PROVIDER_CHEERIO,
                'verify_token'   => (string) ($cheerio['verify_token'] ?? ''),
                'webhook_secret' => (string) ($cheerio['webhook_secret'] ?? ''),
            ],
            SettingsService::PROVIDER_META => [
                'provider'       => SettingsService::PROVIDER_META,
                'verify_token'   => (string) ($meta['verify_token'] ?? ''),
                'webhook_secret' => (string) ($meta['app_secret'] ?? ''),
            ],
        ];

        $ordered = [$sets[$active]];
        $other   = $active === SettingsService::PROVIDER_META
            ? SettingsService::PROVIDER_CHEERIO
            : SettingsService::PROVIDER_META;
        $ordered[] = $sets[$other];

        return $ordered;
    }
}
