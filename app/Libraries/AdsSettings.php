<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\SocialAccountModel;
use Throwable;

/**
 * Ads settings of one client: the daily budget cap, test / live mode and the Meta connection.
 * The access token is stored encrypted and is never sent back to the browser.
 */
class AdsSettings
{
    private const MAX_CAP_UNITS = 10000000;

    private SettingsService $settings;

    public function __construct(?SettingsService $settings = null)
    {
        $this->settings = $settings ?? service('settingsService');
    }

    /**
     * @return array{cap: float, monthly_cap: float, approval: bool, mode: string, account: string, page: string, whatsapp: string, token_saved: bool}
     */
    public function current(): array
    {
        return [
            'cap'         => (float) $this->settings->get(AdsBudgetGuard::SETTING_KEY, 0),
            'monthly_cap' => (float) $this->settings->get(AdsBudgetGuard::MONTHLY_KEY, 0),
            'approval'    => (string) $this->settings->get(AdsApprovalService::SETTING_KEY, '0') === '1',
            'mode'        => strtolower((string) $this->settings->get('ads_mode', 'mock')) === 'live' ? 'live' : 'mock',
            'account'     => (string) $this->settings->get('ads_meta_ad_account_id', ''),
            'page'        => (string) $this->settings->get('ads_meta_page_id', ''),
            'whatsapp'    => (string) $this->settings->get('ads_meta_whatsapp_number', ''),
            'token_saved' => (string) $this->settings->get('ads_meta_access_token', '') !== '',
        ];
    }

    /**
     * What "Connect with Facebook" saved (AdsConnectService). Names and ids only, never the token.
     *
     * @return array<string, string>
     */
    public function connection(): array
    {
        $out = [];
        foreach (['business_id', 'ig_account_id', 'pixel_id', 'catalog_id', 'account_name', 'page_name', 'currency', 'timezone', 'connected_by', 'connected_at', 'token_expires_at'] as $key) {
            $out[$key] = (string) $this->settings->get('ads_meta_' . $key, '');
        }

        return $out;
    }

    /** Page used for ads: the one saved here, else the only Page already connected in Social Scheduler. */
    public function pageId(): string
    {
        $page = preg_replace('/\D+/', '', (string) $this->settings->get('ads_meta_page_id', ''));
        if ($page !== '') {
            return $page;
        }
        $pages = $this->socialAccounts('facebook');

        return count($pages) === 1 ? (string) $pages[0]['external_id'] : '';
    }

    /** Instagram account used for ads. Taken from Social Scheduler only when the Page comes from there too. */
    public function instagramId(): string
    {
        $id = trim((string) $this->settings->get('ads_meta_ig_account_id', ''));
        if ($id !== '' || (string) $this->settings->get('ads_meta_page_id', '') !== '' || count($this->socialAccounts('facebook')) !== 1) {
            return $id;
        }
        $accounts = $this->socialAccounts('instagram');

        return count($accounts) === 1 ? (string) $accounts[0]['external_id'] : '';
    }

    /** WhatsApp number used for ads: the one saved here, else the number of WhatsApp settings. */
    public function whatsappNumber(): string
    {
        $number = preg_replace('/\D+/', '', (string) $this->settings->get('ads_meta_whatsapp_number', ''));

        return $number !== '' ? $number : $this->connectedWhatsappNumber();
    }

    public function connectedWhatsappNumber(): string
    {
        try {
            return preg_replace('/\D+/', '', (string) ($this->settings->getWhatsAppIdentity()['phone'] ?? ''));
        } catch (Throwable $e) {
            return '';
        }
    }

    /**
     * Accounts already connected in Social Scheduler (no tokens).
     *
     * @return list<array<string, mixed>>
     */
    public function socialAccounts(string $platform): array
    {
        try {
            return model(SocialAccountModel::class)->select('external_id, name')
                ->where('platform', $platform)->where('status', 'active')->orderBy('name')->findAll();
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * @param array<string, mixed> $in cap, mode, account, page, whatsapp, token (blank keeps the saved token)
     *
     * @return array{ok: bool, status: int, message: string, errors?: array<string, string>}
     */
    public function save(array $in): array
    {
        $errors = [];

        $cap = (float) str_replace(',', '', (string) ($in['cap'] ?? '0'));
        if ($cap < 0 || $cap > self::MAX_CAP_UNITS) {
            $errors['cap'] = 'Enter a daily limit between 0 and ' . number_format(self::MAX_CAP_UNITS) . '.';
        }

        $monthly = (float) str_replace(',', '', (string) ($in['monthly_cap'] ?? '0'));
        if ($monthly < 0 || $monthly > self::MAX_CAP_UNITS * 31) {
            $errors['monthly_cap'] = 'Enter a monthly limit between 0 and ' . number_format(self::MAX_CAP_UNITS * 31) . '.';
        } elseif ($monthly > 0 && $monthly < $cap) {
            $errors['monthly_cap'] = 'The monthly limit cannot be below the daily limit.';
        }
        $approval = ! empty($in['approval']) ? '1' : '0';

        $mode = strtolower((string) ($in['mode'] ?? 'mock'));
        if (! in_array($mode, ['mock', 'live'], true)) {
            $errors['mode'] = 'Choose test or live mode.';
        }

        $account = trim((string) ($in['account'] ?? ''));
        if ($account !== '' && ! preg_match('/^(act_)?\d{5,30}$/', $account)) {
            $errors['account'] = 'The ad account ID is digits only, for example 1234567890.';
        }
        $page = trim((string) ($in['page'] ?? ''));
        if ($page !== '' && ! preg_match('/^\d{5,30}$/', $page)) {
            $errors['page'] = 'The Facebook Page ID is digits only.';
        }
        $whatsapp = preg_replace('/\D+/', '', (string) ($in['whatsapp'] ?? ''));
        if ($whatsapp !== '' && (strlen($whatsapp) < 8 || strlen($whatsapp) > 15)) {
            $errors['whatsapp'] = 'Enter the WhatsApp number with country code, digits only.';
        }
        $token = trim((string) ($in['token'] ?? ''));
        if (mb_strlen($token) > 1000) {
            $errors['token'] = 'That access token is too long.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'status' => 422, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors];
        }

        $old = $this->current();
        $this->settings->set(AdsBudgetGuard::SETTING_KEY, (string) round($cap, 2), 'ads', false);
        $this->settings->set(AdsBudgetGuard::MONTHLY_KEY, (string) round($monthly, 2), 'ads', false);
        $this->settings->set(AdsApprovalService::SETTING_KEY, $approval, 'ads', false);
        $this->settings->set('ads_mode', $mode, 'ads', false);
        $this->settings->set('ads_meta_ad_account_id', $account, 'ads', false);
        $this->settings->set('ads_meta_page_id', $page, 'ads', false);
        // What "Connect with Facebook" saved for the old account or Page does not belong to the new one.
        $stale = [];
        if (preg_replace('/^act_/', '', $account) !== preg_replace('/^act_/', '', $old['account'])) {
            $stale = ['business_id', 'pixel_id', 'catalog_id', 'account_name', 'currency', 'timezone'];
        }
        if ($page !== $old['page']) {
            $stale[] = 'ig_account_id';
            $stale[] = 'page_name';
        }
        foreach ($stale as $key) {
            $this->settings->set('ads_meta_' . $key, '', 'ads', false);
        }
        $this->settings->set(AdsBudgetGuard::CURRENCY_KEY, (new AdsBudgetGuard($this->settings))->currency(), 'ads', false);
        $this->settings->set('ads_meta_whatsapp_number', $whatsapp, 'ads', false);
        if ($token !== '') {
            $this->settings->set('ads_meta_access_token', $token, 'ads', true);
            // The expiry and "connected by" belong to the Facebook login token this one replaces.
            foreach (['ads_meta_token_expires_at', 'ads_meta_connected_by', 'ads_meta_connected_at'] as $key) {
                $this->settings->set($key, '', 'ads', false);
            }
        }

        log_activity('update', 'ads', 'Ad settings updated', [
            'cap_from'      => $old['cap'],
            'cap_to'        => round($cap, 2),
            'monthly_from'  => $old['monthly_cap'],
            'monthly_to'    => round($monthly, 2),
            'approval'      => $approval,
            'mode'          => $mode,
            'token_changed' => $token !== '',
        ]);

        return ['ok' => true, 'status' => 200, 'message' => 'Ad settings saved.'];
    }

    /**
     * Data for the "Ad account" card (Settings > Connections).
     *
     * @return array<string, mixed>
     */
    public function connectCard(): array
    {
        $facebook = new FacebookLeadConnectService();
        $saved    = $facebook->savedLogin();

        return [
            'fbSaved'   => $saved === [] ? '' : ($saved['name'] !== '' ? $saved['name'] : 'saved account'),
            'fbScopes'  => FacebookLeadConnectService::LOGIN_SCOPES,
            'values'    => $this->current(),
            'conn'      => $this->connection(),
            'pageId'    => $this->pageId(),
            'fbPages'   => $this->socialAccounts('facebook'),
            'fbAppId'   => $facebook->appId(),
            'fbVersion' => $facebook->apiVersion(),
        ];
    }
}
