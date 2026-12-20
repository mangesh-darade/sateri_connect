<?php

declare(strict_types=1);

namespace App\Libraries;

use Throwable;

/**
 * Security checks for one client installation. Shown in Settings, Go Live checklist,
 * and printed by `php spark health:report`.
 */
class SecurityChecks
{
    /** The login of the installer's first admin; must be changed before real use. */
    public const DEFAULT_ADMIN_EMAIL = 'admin@apiwa.admin';

    private SettingsService $settings;

    public function __construct(?SettingsService $settings = null)
    {
        $this->settings = $settings ?? service('settingsService');
    }

    /**
     * @return list<array{key: string, label: string, ok: bool, detail: string}>
     */
    public function run(): array
    {
        $checks   = [];
        $isProd   = defined('ENVIRONMENT') && ENVIRONMENT === 'production';
        $checks[] = [
            'key'    => 'environment',
            'label'  => 'Server environment is production',
            'ok'     => $isProd,
            'detail' => $isProd ? 'production' : 'CI_ENVIRONMENT is "' . (defined('ENVIRONMENT') ? ENVIRONMENT : '?') . '". Set CI_ENVIRONMENT = production in .env.',
        ];

        $secret   = $this->webhookSecret();
        $checks[] = [
            'key'    => 'app_secret',
            'label'  => 'Webhook app secret is saved',
            'ok'     => $secret !== '',
            'detail' => $secret !== '' ? 'Webhook signatures can be checked.' : 'Empty. Save the Meta App Secret (or External webhook secret) so fake webhooks are refused.',
        ];

        $unsigned = $this->unsignedWebhooksOn();
        $checks[] = [
            'key'    => 'unsigned_webhooks',
            'label'  => 'Unsigned webhooks are refused',
            'ok'     => ! $unsigned,
            'detail' => $unsigned ? 'Unsigned webhooks are accepted (setting or .env). Turn it off.' : 'Every webhook must carry a valid signature.',
        ];

        $defaultAdmin = $this->defaultAdminStillUsed();
        $checks[]     = [
            'key'    => 'default_admin',
            'label'  => 'Default admin login changed',
            'ok'     => ! $defaultAdmin,
            'detail' => $defaultAdmin ? self::DEFAULT_ADMIN_EMAIL . ' is still an active user. Change the email and password.' : 'The default admin email is not in use.',
        ];

        return $checks;
    }

    public function webhookSecret(): string
    {
        $provider = (string) $this->settings->getWhatsAppProvider();
        $key      = $provider === 'meta' ? 'meta_webhook_secret' : 'cheerio_webhook_secret';

        return trim((string) $this->settings->get($key, ''));
    }

    public function unsignedWebhooksOn(): bool
    {
        if (defined('ENVIRONMENT') && ENVIRONMENT === 'production') {
            return false; // ignored in production
        }
        $env = filter_var((string) env('webhook.allowUnsigned', ''), FILTER_VALIDATE_BOOLEAN);

        return $env || (string) $this->settings->get('webhook_allow_unsigned', '0') === '1';
    }

    public function defaultAdminStillUsed(): bool
    {
        try {
            return model(\App\Models\UserModel::class)
                ->where('email', self::DEFAULT_ADMIN_EMAIL)
                ->where('status', 'active')
                ->countAllResults() > 0;
        } catch (Throwable) {
            return false;
        }
    }
}
