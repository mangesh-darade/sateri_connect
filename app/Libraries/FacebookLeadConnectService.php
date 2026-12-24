<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\MetaGraph;
use Config\Services;
use RuntimeException;
use Throwable;

/**
 * Facebook Login for the Lead workflow: profile, business portfolio, ad account, then Page.
 * The Page token is saved in Settings so lead webhooks can load the form answers.
 */
class FacebookLeadConnectService
{
    private bool $tokenScopesRead = false;

    private const SESSION_TOKEN = 'fb_lead_user_token';

    private const SESSION_PAGES = 'fb_lead_profile_pages';

    /** One Facebook login for Social Scheduler, Ads and Lead Ads: every permission the three need. */
    public const LOGIN_SCOPES = 'pages_show_list,pages_read_engagement,pages_manage_posts,pages_manage_metadata,pages_manage_ads,leads_retrieval,instagram_basic,instagram_content_publish,instagram_manage_insights,business_management,ads_management,ads_read';

    /** @var array{app_id: string, secret: string, version: string, config_id: string, verify_token: string, source: string}|null */
    private ?array $leadApp = null;

    public function appId(): string
    {
        return $this->credentials()['app_id'];
    }

    public function apiVersion(): string
    {
        return $this->credentials()['version'];
    }

    public function leadConfigId(): string
    {
        return $this->leadApp()['config_id'];
    }

    /**
     * The Meta app behind the whole Lead Ads connect flow: login, token exchange and leadgen subscribe.
     * A Login for Business configuration belongs to one app, so app and configuration are picked together.
     *
     * The platform app wins unless the tenant runs its own app with its own configuration. WhatsApp keeps
     * using the tenant's app, only Lead Ads move to the platform app.
     *
     * @return array{app_id: string, secret: string, version: string, config_id: string, verify_token: string, source: string}
     */
    public function leadApp(): array
    {
        if ($this->leadApp !== null) {
            return $this->leadApp;
        }

        $meta   = (new SettingsService())->getMetaConfig();
        $tenant = [
            'app_id'    => trim((string) ($meta['app_id'] ?? '')),
            'secret'    => trim((string) ($meta['app_secret'] ?? '')),
            'config_id' => trim((string) ($meta['lead_config_id'] ?? '')),
            'version'   => (string) ($meta['api_version'] ?? ''),
        ];
        $platform = ['app_id' => '', 'secret' => '', 'config_id' => '', 'version' => '', 'verify_token' => ''];

        if (MasterTenantRepository::masterConfigured()) {
            try {
                $tech     = (new MasterTenantRepository())->getPlatformMetaTechProvider();
                $platform = [
                    'app_id'       => trim((string) ($tech['app_id'] ?? '')),
                    'secret'       => trim((string) ($tech['app_secret'] ?? '')),
                    'config_id'    => trim((string) ($tech['lead_config_id'] ?? '')),
                    'version'      => trim((string) ($tech['api_version'] ?? '')),
                    'verify_token' => trim((string) ($tech['webhook_verify_token'] ?? '')),
                ];
            } catch (Throwable) {
                // platform values stay empty
            }
        }
        return $this->leadApp = self::pickLeadApp($tenant, $platform);
    }

    /**
     * Pure choice between the tenant's own Meta app and the platform app for Lead Ads.
     *
     * @param array{app_id: string, secret: string, config_id: string, version: string}                          $tenant
     * @param array{app_id: string, secret: string, config_id: string, version: string, verify_token: string}    $platform
     *
     * @return array{app_id: string, secret: string, version: string, config_id: string, verify_token: string, source: string}
     */
    public static function pickLeadApp(array $tenant, array $platform): array
    {
        $isConfigId = static fn (string $id): bool => preg_match('/^\d{5,32}$/', $id) === 1;
        $version    = static fn (string $v): string => MetaGraph::usable($v);

        $tenantConfig   = $isConfigId($tenant['config_id']) ? $tenant['config_id'] : '';
        $platformConfig = $isConfigId($platform['config_id']) ? $platform['config_id'] : '';

        $platformReady = $platform['app_id'] !== '' && $platform['secret'] !== '' && $platformConfig !== '';
        // A tenant configuration equal to the platform one is a platform configuration, not a tenant app of its own.
        $tenantOwn = $tenant['app_id'] !== '' && $tenant['secret'] !== '' && $tenantConfig !== ''
            && $tenantConfig !== $platformConfig;

        if ($platformReady && ! $tenantOwn) {
            return [
                'app_id'       => $platform['app_id'],
                'secret'       => $platform['secret'],
                'version'      => $version($platform['version'] !== '' ? $platform['version'] : $tenant['version']),
                'config_id'    => $platformConfig,
                'verify_token' => $platform['verify_token'],
                'source'       => 'platform',
            ];
        }

        $useTenantApp = $tenant['app_id'] !== '' && $tenant['secret'] !== '';

        return [
            'app_id'       => $useTenantApp ? $tenant['app_id'] : $platform['app_id'],
            'secret'       => $useTenantApp ? $tenant['secret'] : $platform['secret'],
            'version'      => $version(! $useTenantApp && $platform['version'] !== '' ? $platform['version'] : $tenant['version']),
            'config_id'    => $tenantConfig !== '' ? $tenantConfig : $platformConfig,
            'verify_token' => $useTenantApp ? '' : $platform['verify_token'],
            'source'       => $useTenantApp ? 'tenant' : 'platform',
        ];
    }

    /**
     * The Facebook login saved for this client and shared by Social Scheduler, Ads and Lead Ads.
     * Only the name: the token never leaves the server. Empty when there is none, it expired or another Meta app made it.
     *
     * @return array{name?: string}
     */
    public function savedLogin(): array
    {
        $settings = new SettingsService();
        $row      = [
            'token'      => (string) $settings->get('meta_login_token', ''),
            'app_id'     => (string) $settings->get('meta_login_app_id', ''),
            'expires_at' => (int) $settings->get('meta_login_expires_at', 0),
        ];
        if (! self::loginUsable($row, $this->appId(), time())) {
            return [];
        }

        return ['name' => (string) $settings->get('meta_login_name', '')];
    }

    /**
     * @param array{token: string, app_id: string, expires_at: int} $row
     */
    public static function loginUsable(array $row, string $appId, int $now): bool
    {
        if ($row['token'] === '' || $appId === '' || $row['app_id'] !== $appId) {
            return false;
        }

        // 0 means Meta set no end date. Keep an hour spare so a picker does not expire half way.
        return $row['expires_at'] === 0 || $row['expires_at'] > $now + 3600;
    }

    /**
     * Keep a long-lived login so the other screens need no new Facebook login. When it may publish,
     * its Pages and Instagram accounts are also added to Social Scheduler.
     */
    public function rememberLogin(string $longToken, bool $addSocialPages = true): bool
    {
        helper('permission');
        // A Lead Ads user may save the first login, but not replace the one Ads or Social Scheduler use.
        if ($this->savedLogin() !== [] && ! can('ads.accounts') && ! can('social.accounts') && ! can('settings.edit')) {
            return false;
        }

        try {
            $info = $this->tokenInfo($longToken);
            if (! $info['is_valid']) {
                return false;
            }
            $me = $this->graph('me', ['fields' => 'name'], $longToken);
        } catch (Throwable $e) {
            log_message('warning', 'Facebook login not kept for reuse: {cls}', ['cls' => $e::class]);

            return false;
        }

        $settings = new SettingsService();
        $settings->set('meta_login_token', $longToken, 'meta', true);
        $settings->set('meta_login_app_id', $this->appId(), 'meta', false);
        $settings->set('meta_login_name', $this->safeLabel((string) ($me['name'] ?? ''), ''), 'meta', false);
        $settings->set('meta_login_expires_at', (string) $info['expires_at'], 'meta', false);
        $settings->set('meta_login_scopes', implode(',', $info['scopes']), 'meta', false);
        log_activity('connect', 'facebook', 'Facebook login saved for Ads, Social Scheduler and Lead Ads', []);

        if ($addSocialPages && can('social.accounts') && in_array('pages_manage_posts', $info['scopes'], true)) {
            $userId = session()->get('user_id') !== null ? (int) session()->get('user_id') : null;
            (new SocialAccountService())->connectFromUserToken($longToken, $userId);
        }

        return true;
    }

    /**
     * Settings > Facebook login: exchange the browser login and save it for all three screens.
     *
     * @return array{ok: bool, status: int, message: string, data?: array{name: string}}
     */
    public function saveLogin(string $userToken, string $code = '', string $redirectUri = ''): array
    {
        try {
            if (trim($code) !== '') {
                $userToken = $this->exchangeAuthorizationCode($code, $redirectUri);
            }
            $userToken = $this->assertUserToken($userToken);
            $long      = $this->exchangeToken($userToken, $this->requireCredentials());
        } catch (Throwable $e) {
            log_message('error', 'FacebookLeadConnectService::saveLogin {cls}', ['cls' => $e::class]);

            return ['ok' => false, 'status' => 502, 'message' => 'Facebook login could not be saved. Try again.'];
        }

        if (! $this->rememberLogin($long)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Facebook did not accept this login. Log in with Facebook again.'];
        }
        $saved = $this->savedLogin();

        return ['ok' => true, 'status' => 200, 'message' => 'Facebook login saved for Ads, Social Scheduler and Lead Ads.', 'data' => ['name' => (string) ($saved['name'] ?? '')]];
    }

    /**
     * What each screen can do with the saved login, from the permissions granted at login.
     *
     * @return list<array{label: string, ok: bool, missing: list<string>}>
     */
    public static function permissionGroups(string $granted): array
    {
        $have   = array_filter(array_map('trim', explode(',', $granted)));
        $groups = [
            'Ads'              => ['ads_management', 'ads_read', 'business_management', 'pages_show_list', 'pages_manage_ads'],
            'Social Scheduler' => ['pages_show_list', 'pages_read_engagement', 'pages_manage_posts', 'instagram_basic', 'instagram_content_publish', 'instagram_manage_insights'],
            'Lead Ads'         => ['pages_show_list', 'pages_manage_metadata', 'pages_manage_ads', 'leads_retrieval'],
        ];
        $rows = [];
        foreach ($groups as $label => $needed) {
            $missing = array_values(array_diff($needed, $have));
            $rows[]  = ['label' => $label, 'ok' => $missing === [], 'missing' => $missing];
        }

        return $rows;
    }

    /**
     * Where the one Facebook login is used, for the "Facebook login" card. Names and counts only.
     *
     * @return array{saved: bool, name: string, ads: string, social: int, lead_flows: int, expires_at: int, scopes: string}
     */
    public function loginSummary(): array
    {
        $saved    = $this->savedLogin();
        $settings = new SettingsService();
        $ads      = '';
        if ((string) $settings->get('ads_meta_access_token', '') !== '') {
            $ads = trim((string) $settings->get('ads_meta_account_name', ''));
            $act = trim((string) $settings->get('ads_meta_ad_account_id', ''));
            if ($ads === '' && $act !== '') {
                $ads = 'act_' . $act;
            }
        }
        $social = 0;
        $leads  = 0;
        try {
            $social = model(\App\Models\SocialAccountModel::class)->whereIn('platform', ['facebook', 'instagram'])->where('status', 'active')->countAllResults();
            $leads  = model(\App\Models\AutomationModel::class)->where('trigger_type', 'facebook_lead')->countAllResults();
        } catch (Throwable $e) {
            log_message('warning', 'Facebook login summary: {cls}', ['cls' => $e::class]);
        }

        $expires = (int) $settings->get('meta_login_expires_at', 0);

        return [
            'saved'      => $saved !== [],
            'name'       => (string) ($saved['name'] ?? ''),
            'ads'        => $ads,
            'social'     => $social,
            'lead_flows' => $leads,
            'expires_at' => $saved !== [] ? $expires : 0,
            'scopes'     => $saved !== [] ? (string) $settings->get('meta_login_scopes', '') : '',
        ];
    }

    public function forgetLogin(): void
    {
        $settings = new SettingsService();
        foreach (['meta_login_token', 'meta_login_app_id', 'meta_login_name', 'meta_login_expires_at', 'meta_login_scopes'] as $key) {
            $settings->set($key, '', 'meta', false);
        }
    }

    /** The saved login, used in place of a new Facebook login. */
    protected function savedLoginToken(): string
    {
        if ($this->savedLogin() === []) {
            throw new RuntimeException('The saved Facebook login has expired. Log in with Facebook again.');
        }
        $token = (string) (new SettingsService())->get('meta_login_token', '');
        // Removed in Facebook or the password changed: forget it, so no screen offers it again.
        if (! $this->tokenInfo($token)['is_valid']) {
            $this->forgetLogin();
            throw new RuntimeException('The saved Facebook login is no longer valid. Log in with Facebook again.');
        }

        return $token;
    }

    /**
     * Exchange the browser login token (or take the saved login) and list business portfolios.
     *
     * @return array{user_name: string, businesses: list<array{id: string, name: string}>, profile_pages: int, missing_permissions: list<string>}
     */
    public function start(string $userToken, string $code = '', string $redirectUri = '', bool $reuse = false): array
    {
        if ($reuse) {
            $sessionToken = $this->savedLoginToken();
        } else {
            if (trim($code) !== '') {
                $userToken = $this->exchangeAuthorizationCode($code, $redirectUri);
            }
            $userToken = $this->assertUserToken($userToken);

            $long = $this->exchangeToken($userToken, $this->requireCredentials());
            $sessionToken = $this->tokenForLeadAds($userToken, $long);
            $this->rememberLogin($long);
        }
        session()->set(self::SESSION_TOKEN, $sessionToken);

        $me = $this->graph('me', ['fields' => 'id,name'], $sessionToken);
        $businesses = $this->listBusinesses($sessionToken);
        $profilePages = $this->listProfilePages($sessionToken);
        session()->set(self::SESSION_PAGES, $profilePages);

        if ($profilePages !== []) {
            $hasProfile = false;
            foreach ($businesses as $b) {
                if (($b['id'] ?? '') === 'profile') {
                    $hasProfile = true;
                    break;
                }
            }
            if (! $hasProfile) {
                $businesses[] = ['id' => 'profile', 'name' => 'Pages on this Facebook profile'];
            }
        }

        return [
            'user_name'           => trim((string) ($me['name'] ?? '')),
            'businesses'          => $businesses,
            'profile_pages'       => count($profilePages),
            'missing_permissions' => $this->missingLeadPermissions($this->permissionStatus($sessionToken)),
        ];
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    public function adAccounts(string $businessId): array
    {
        $businessId = trim($businessId);
        if ($businessId === 'profile') {
            return [['id' => 'none', 'name' => 'No ad account']];
        }
        $this->assertId($businessId, 'Portfolio');

        $token = $this->userToken();
        $rows  = array_merge(
            $this->collect($businessId . '/owned_ad_accounts', ['fields' => 'id,name,account_id', 'limit' => '100'], $token),
            $this->collect($businessId . '/client_ad_accounts', ['fields' => 'id,name,account_id', 'limit' => '100'], $token)
        );

        $options = $this->uniqueOptions($rows, static function (array $row): array {
            $id = trim((string) ($row['id'] ?? ''));
            if ($id !== '' && ! str_starts_with($id, 'act_')) {
                $id = 'act_' . $id;
            }

            return [
                'id'   => $id,
                'name' => trim((string) ($row['name'] ?? $id)),
            ];
        });

        // If the portfolio has no ad accounts, provide a fallback so the user can still select pages
        if ($options === []) {
            return [['id' => 'none', 'name' => 'No ad account (Pages only)']];
        }

        $options[] = ['id' => 'none', 'name' => 'None / All Pages (No ad account)'];

        return $options;
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    public function pages(string $businessId, string $adAccountId): array
    {
        $businessId  = trim($businessId);
        $adAccountId = trim($adAccountId);
        $token       = $this->userToken();

        if ($businessId === 'profile') {
            $stored = session(self::SESSION_PAGES);
            $stored = is_array($stored) ? $stored : [];

            return $this->uniqueOptions($stored, static fn (array $row): array => [
                'id'   => trim((string) ($row['id'] ?? '')),
                'name' => trim((string) ($row['name'] ?? '')),
            ]);
        }

        $this->assertId($businessId, 'Portfolio');
        $rows = array_merge(
            $this->collect($businessId . '/owned_pages', ['fields' => 'id,name', 'limit' => '100'], $token),
            $this->collect($businessId . '/client_pages', ['fields' => 'id,name', 'limit' => '100'], $token)
        );

        if ($adAccountId !== '' && $adAccountId !== 'none') {
            $act = $this->assertAdAccount($adAccountId);
            try {
                $rows = array_merge($rows, $this->collect($act . '/promote_pages', ['fields' => 'id,name', 'limit' => '100'], $token));
            } catch (Throwable) {
                // Some ad accounts cannot list promote_pages. Business pages still work.
            }
        }

        return $this->uniqueOptions($rows, static fn (array $row): array => [
            'id'   => trim((string) ($row['id'] ?? '')),
            'name' => trim((string) ($row['name'] ?? '')),
        ]);
    }

    /**
     * Save the Page token and return that Page's lead forms.
     *
     * @return array{page_id: string, page_name: string, forms: list<array{id: string, name: string}>, warning: string}
     */
    public function connectPage(string $pageId, string $businessId, string $adAccountId): array
    {
        $this->assertId($pageId, 'Lead page');
        $token = $this->userToken();
        $page  = $this->graph($pageId, ['fields' => 'id,name,access_token'], $token);
        $pageToken = trim((string) ($page['access_token'] ?? ''));
        $pageName  = $this->safeLabel((string) ($page['name'] ?? ''), $pageId);
        if ($pageToken === '') {
            throw new RuntimeException('Facebook did not give a Page token. Login again and allow access to this Page.');
        }

        $pageRow = $this->resolvePage($pageId, $businessId, $token);
        $tasks   = $this->taskNames($pageRow['tasks'] ?? []);
        $resolvedToken = trim((string) ($pageRow['access_token'] ?? ''));
        if ($resolvedToken !== '') {
            $pageToken = $resolvedToken;
        }
        if (trim((string) ($pageRow['name'] ?? '')) !== '') {
            $pageName = $this->safeLabel((string) $pageRow['name'], $pageId);
        }

        // Every connected Page is kept in meta_pages. The first one is also the default Page in Settings
        // (Messenger / Instagram replies, the Page test); connecting another Page does not replace it.
        $instagramId = $this->linkedInstagramId($pageId, $pageToken);
        model(\App\Models\MetaPageModel::class)->savePage($pageId, $pageName, $pageToken, $instagramId !== '' ? $instagramId : null);

        $settings      = new SettingsService();
        $defaultPageId = trim((string) $settings->get('meta_page_id', ''));
        if ($defaultPageId === '' || $defaultPageId === $pageId) {
            $payload = [
                'page_id'           => $pageId,
                'page_access_token' => $pageToken,
            ];
            if ($instagramId !== '') {
                $payload['instagram_account_id'] = $instagramId;
            }
            if ($businessId !== '' && $businessId !== 'profile') {
                $this->assertId($businessId, 'Portfolio');
                $payload['business_id'] = $businessId;
            }
            $settings->setMetaConfig($payload);
        }

        $warning = '';
        try {
            $pageApi = new MetaPageMessagingAPI();
            $pageApi->usePage($pageId); // subscribe this Page, not only the default one
            $pageApi->ensureLeadgenSubscription();
            model(\App\Models\MetaPageModel::class)->markSubscribed($pageId);
        } catch (Throwable $e) {
            $warning = 'Page saved, but the lead webhook could not be subscribed yet. ' . $e->getMessage();
            log_message('warning', 'Facebook lead page subscribe failed: {msg}', ['msg' => $e->getMessage()]);
        }

        $forms = [];
        $lastError = '';
        $tokens = array_values(array_unique(array_filter([$pageToken, $token])));
        foreach ($tokens as $tryToken) {
            try {
                $forms = $this->leadForms($pageId . '/leadgen_forms', $tryToken);
                $lastError = '';
                break;
            } catch (Throwable $e) {
                $lastError = $e->getMessage();
            }
        }
        if ($forms === [] && $lastError !== '' && $adAccountId !== '' && $adAccountId !== 'none') {
            try {
                $act = $this->assertAdAccount($adAccountId);
            } catch (Throwable) {
                $act = '';
            }
            if ($act !== '') {
                foreach ($tokens as $tryToken) {
                    try {
                        $forms = $this->leadForms($act . '/leadgen_forms', $tryToken);
                        $lastError = '';
                        break;
                    } catch (Throwable $e) {
                        $lastError = $e->getMessage();
                    }
                }
            }
        }
        if ($lastError !== '' && $warning === '') {
            $warning = $this->leadFormsWarning($lastError, $this->permissionStatus($token), $tasks);
        }

        log_activity('update', 'automations', 'Connected Facebook lead page ' . $pageName, [
            'page_id'       => $pageId,
            'business_id'   => $businessId,
            'ad_account_id' => $adAccountId,
            'forms'         => count($forms),
        ]);

        return [
            'page_id'   => $pageId,
            'page_name' => $pageName,
            'forms'     => $forms,
            'warning'   => $warning,
        ];
    }

    /**
     * Instagram account linked to this Page: Instagram webhooks carry its id instead of the Page id.
     * Asked on its own, so a missing instagram_basic permission never blocks connecting the Page.
     */
    protected function linkedInstagramId(string $pageId, string $pageToken): string
    {
        try {
            $page = $this->graph($pageId, ['fields' => 'instagram_business_account'], $pageToken);
            $id   = trim((string) ($page['instagram_business_account']['id'] ?? ''));
        } catch (Throwable $e) {
            log_message('warning', 'Instagram account of Page {page} could not be read: {msg}', ['page' => $pageId, 'msg' => $e->getMessage()]);

            return '';
        }

        return preg_match('/^\d{5,32}$/', $id) === 1 ? $id : '';
    }

    /**
     * Prefer a Page token that includes the Advertise task. Business pages often
     * omit that token on the plain Page node.
     *
     * @return array{id?: string, name?: string, access_token?: string, tasks?: list<string>}
     */
    protected function resolvePage(string $pageId, string $businessId, string $userToken): array
    {
        $fallback = null;
        foreach ($this->pageCandidates($pageId, $businessId, $userToken) as $row) {
            if (trim((string) ($row['id'] ?? '')) !== $pageId) {
                continue;
            }
            $access = trim((string) ($row['access_token'] ?? ''));
            if ($access === '') {
                continue;
            }
            $tasks = $this->taskNames($row['tasks'] ?? []);
            $row['access_token'] = $access;
            $row['tasks'] = $tasks;
            if (in_array('ADVERTISE', $tasks, true) || in_array('MANAGE', $tasks, true)) {
                return $row;
            }
            $fallback ??= $row;
        }

        return $fallback ?? ['id' => $pageId, 'access_token' => '', 'tasks' => []];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function pageCandidates(string $pageId, string $businessId, string $userToken): array
    {
        $rows = [];
        try {
            $rows = $this->collect('me/accounts', ['fields' => 'id,name,access_token,tasks', 'limit' => '100'], $userToken);
        } catch (Throwable) {
            $rows = [];
        }

        if ($businessId !== '' && $businessId !== 'profile' && preg_match('/^\d{5,32}$/', $businessId) === 1) {
            foreach (['owned_pages', 'client_pages'] as $edge) {
                try {
                    $rows = array_merge($rows, $this->collect($businessId . '/' . $edge, ['fields' => 'id,name,access_token,tasks', 'limit' => '100'], $userToken));
                } catch (Throwable) {
                    try {
                        $rows = array_merge($rows, $this->collect($businessId . '/' . $edge, ['fields' => 'id,name,access_token', 'limit' => '100'], $userToken));
                    } catch (Throwable) {
                    }
                }
            }
        }

        try {
            $rows[] = $this->graph($pageId, ['fields' => 'id,name,access_token,tasks'], $userToken);
        } catch (Throwable) {
        }

        return $rows;
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    protected function leadForms(string $path, string $token): array
    {
        $forms = [];
        foreach ($this->collect($path, ['fields' => 'id,name,status', 'limit' => '100'], $token) as $row) {
            $status = strtoupper(trim((string) ($row['status'] ?? 'ACTIVE')));
            if ($status !== '' && $status !== 'ACTIVE') {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '' || preg_match('/^\d+$/', $id) !== 1) {
                continue;
            }
            $forms[] = [
                'id'   => $id,
                'name' => $this->safeLabel((string) ($row['name'] ?? ''), $id),
            ];
        }

        return $forms;
    }

    /**
     * @param array<string, string> $permissions
     * @param list<string> $tasks
     */
    protected function leadFormsWarning(string $graphMessage, array $permissions, array $tasks): string
    {
        if ($this->missingLeadPermissions($permissions) !== []) {
            return 'This Facebook login is still missing pages_manage_ads. Click Login with Facebook, choose Edit settings, then Save. The Lead configuration already includes that permission.';
        }
        if ($tasks !== [] && ! in_array('ADVERTISE', $tasks, true) && ! in_array('MANAGE', $tasks, true)) {
            return 'This Facebook user can see the Page, but does not have the Advertise task. In Meta Business Settings, assign the Advertise task on this Page, then log in again.';
        }

        return 'Page connected. Lead forms could not be listed yet. ' . $graphMessage;
    }

    /**
     * @return array<string, string>
     */
    protected function tokenForLeadAds(string $short, string $long): string
    {
        if ($this->hasPagesManageAds($long)) {
            return $long;
        }
        if ($short !== $long && $this->hasPagesManageAds($short)) {
            return $short;
        }

        return $long !== '' ? $long : $short;
    }

    protected function hasPagesManageAds(string $token): bool
    {
        if ($token === '') {
            return false;
        }

        $status = $this->permissionStatus($token);

        return ($status['pages_manage_ads'] ?? '') === 'granted';
    }

    /**
     * debug_token with the app token: validity, expiry and granted scopes.
     *
     * @return array{is_valid: bool, expires_at: int, data_access_expires_at: int, scopes: list<string>}
     */
    protected function tokenInfo(string $token): array
    {
        $creds = $this->requireCredentials();
        $data  = $this->graph('debug_token', ['input_token' => $token], $creds['app_id'] . '|' . $creds['secret']);
        $data  = is_array($data['data'] ?? null) ? $data['data'] : [];

        return [
            'is_valid'               => (bool) ($data['is_valid'] ?? false),
            'expires_at'             => (int) ($data['expires_at'] ?? 0),
            'data_access_expires_at' => (int) ($data['data_access_expires_at'] ?? 0),
            'scopes'                 => array_values(array_filter(array_map('strval', (array) ($data['scopes'] ?? [])))),
        ];
    }

    protected function permissionStatus(string $token): array
    {
        $this->tokenScopesRead = false;
        $status = [];
        try {
            $rows = $this->collect('me/permissions', ['limit' => '200'], $token);
            foreach ($rows as $row) {
                $name = trim((string) ($row['permission'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $status[$name] = trim((string) ($row['status'] ?? ''));
            }
        } catch (Throwable) {
            $status = [];
        }

        $scopes = $this->tokenScopes($token);
        if ($scopes !== null) {
            $this->tokenScopesRead = true;
            foreach ($scopes as $scope) {
                $status[$scope] = 'granted';
            }
        }

        return $status;
    }

    /**
     * Business Login often omits pages_manage_ads from /me/permissions and puts it on the token scopes.
     *
     * @return list<string>|null Null when Facebook did not return the token scopes.
     */
    protected function tokenScopes(string $token): ?array
    {
        try {
            $creds = $this->requireCredentials();
            $decoded = $this->graph('debug_token', ['input_token' => $token], $creds['app_id'] . '|' . $creds['secret']);
        } catch (Throwable) {
            return null;
        }

        $data = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        $names = [];
        foreach (is_array($data['scopes'] ?? null) ? $data['scopes'] : [] as $scope) {
            if (is_string($scope) && $scope !== '') {
                $names[] = $scope;
            }
        }
        foreach (is_array($data['granular_scopes'] ?? null) ? $data['granular_scopes'] : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $scope = trim((string) ($row['scope'] ?? ''));
            if ($scope !== '') {
                $names[] = $scope;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @param array<string, string> $status
     *
     * @return list<string>
     */
    protected function missingLeadPermissions(array $status): array
    {
        if (($status['pages_manage_ads'] ?? '') === 'granted' || ! $this->tokenScopesRead) {
            return [];
        }

        return ['pages_manage_ads'];
    }

    /**
     * @return list<string>
     */
    protected function taskNames(mixed $tasks): array
    {
        if (! is_array($tasks)) {
            return [];
        }

        $names = [];
        foreach ($tasks as $task) {
            if (is_string($task) && $task !== '') {
                $names[] = strtoupper($task);
            }
        }

        return $names;
    }

    /**
     * @return array{app_id: string, secret: string, version: string}
     */
    protected function credentials(): array
    {
        $app = $this->leadApp();

        return [
            'app_id'  => $app['app_id'],
            'secret'  => $app['secret'],
            'version' => MetaGraph::usable($app['version']),
        ];
    }

    /**
     * @return array{app_id: string, secret: string, version: string}
     */
    protected function requireCredentials(): array
    {
        $creds = $this->credentials();
        if ($creds['app_id'] === '' || $creds['secret'] === '') {
            throw new RuntimeException('Set the Meta App ID and App Secret in Settings before connecting Facebook.');
        }

        return $creds;
    }

    protected function exchangeAuthorizationCode(string $code, string $redirectUri = ''): string
    {
        $code = trim($code);
        $length = strlen($code);
        if ($length < 20 || $length > 2048 || preg_match('/^[A-Za-z0-9_\-\.]+$/', $code) !== 1) {
            throw new RuntimeException('Facebook login code is not valid. Login again.');
        }

        $creds = $this->requireCredentials();
        $url = 'https://graph.facebook.com/' . $creds['version'] . '/oauth/access_token';

        $query = [
            'client_id'     => $creds['app_id'],
            'client_secret' => $creds['secret'],
            'code'          => $code,
        ];
        if ($redirectUri !== '') {
            $query['redirect_uri'] = $redirectUri;
        }

        try {
            $client = Services::curlrequest([
                'timeout'     => 20,
                'http_errors' => false,
            ], null, null, false);
            $response = $client->get($url, [
                'query' => $query,
            ]);
        } catch (Throwable) {
            throw new RuntimeException('Facebook could not be reached. Try again.');
        }

        $decoded = json_decode((string) $response->getBody(), true);
        $token = is_array($decoded) ? trim((string) ($decoded['access_token'] ?? '')) : '';
        if ($token !== '') {
            return $token;
        }

        $message = is_array($decoded['error'] ?? null) ? (string) ($decoded['error']['message'] ?? '') : '';
        throw new RuntimeException($message !== '' ? mb_substr($message, 0, 300) : 'Facebook login could not be completed. Login again.');
    }

    protected function exchangeToken(string $userToken, array $creds): string
    {
        $url = 'https://graph.facebook.com/' . $creds['version'] . '/oauth/access_token';

        try {
            $client = Services::curlrequest([
                'timeout'     => 20,
                'http_errors' => false,
            ], null, null, false);
            $response = $client->post($url, [
                'form_params' => [
                    'grant_type'        => 'fb_exchange_token',
                    'client_id'         => $creds['app_id'],
                    'client_secret'     => $creds['secret'],
                    'fb_exchange_token' => $userToken,
                ],
            ]);
            $decoded = json_decode((string) $response->getBody(), true);
            $long = is_array($decoded) ? trim((string) ($decoded['access_token'] ?? '')) : '';
            if ($long !== '') {
                return $long;
            }
            $message = is_array($decoded['error'] ?? null) ? (string) ($decoded['error']['message'] ?? '') : '';
            if ($message !== '') {
                log_message('warning', 'Facebook token exchange failed, using the login token: {msg}', ['msg' => $message]);
            }
        } catch (Throwable $e) {
            log_message('warning', 'Facebook token exchange failed, using the login token: {msg}', ['msg' => $e->getMessage()]);
        }

        return $userToken;
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    protected function listBusinesses(string $token): array
    {
        $rows = $this->collect('me/businesses', ['fields' => 'id,name', 'limit' => '100'], $token);

        return $this->uniqueOptions($rows, static fn (array $row): array => [
            'id'   => trim((string) ($row['id'] ?? '')),
            'name' => trim((string) ($row['name'] ?? '')),
        ]);
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    protected function listProfilePages(string $token): array
    {
        $rows = $this->collect('me/accounts', ['fields' => 'id,name', 'limit' => '100'], $token);

        return $this->uniqueOptions($rows, static fn (array $row): array => [
            'id'   => trim((string) ($row['id'] ?? '')),
            'name' => trim((string) ($row['name'] ?? '')),
        ]);
    }

    protected function userToken(): string
    {
        $token = trim((string) (session(self::SESSION_TOKEN) ?: ''));
        if ($token === '') {
            throw new RuntimeException('Login with Facebook again, then pick the portfolio.');
        }

        return $token;
    }

    protected function assertId(string $id, string $label): void
    {
        if (preg_match('/^\d{5,32}$/', $id) !== 1) {
            throw new RuntimeException($label . ' is not a valid Facebook id.');
        }
    }

    protected function assertAdAccount(string $id): string
    {
        $id = trim($id);
        if (preg_match('/^\d{5,32}$/', $id) === 1) {
            return 'act_' . $id;
        }
        if (preg_match('/^act_\d{5,32}$/', $id) === 1) {
            return $id;
        }

        throw new RuntimeException('Ad account is not a valid Facebook id.');
    }

    protected function assertUserToken(string $token): string
    {
        $token = trim($token);
        $length = strlen($token);
        if ($length < 20 || $length > 4096 || preg_match('/^[A-Za-z0-9_\-\.]+$/', $token) !== 1) {
            throw new RuntimeException('Facebook login token is not valid. Login again.');
        }

        return $token;
    }

    protected function apiVersionOrDefault(string $version): string
    {
        return MetaGraph::usable($version);
    }

    protected function safeLabel(string $label, string $fallback): string
    {
        $label = trim(strip_tags($label));
        if ($label === '') {
            return $fallback;
        }

        return mb_substr($label, 0, 150);
    }

    /**
     * @param array<string, scalar> $query
     *
     * @return array<string, mixed>
     */
    protected function graph(string $path, array $query, string $token): array
    {
        $creds = $this->credentials();
        $path  = ltrim($path, '/');
        if (preg_match('#^[A-Za-z0-9_./-]+$#', $path) !== 1 || str_contains($path, '..')) {
            throw new RuntimeException('Facebook request was rejected.');
        }
        $url = 'https://graph.facebook.com/' . $creds['version'] . '/' . $path;
        $headers = ['Accept' => 'application/json'];
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        try {
            $client = Services::curlrequest([
                'timeout'     => 20,
                'http_errors' => false,
            ], null, null, false);
            $response = $client->get($url, ['query' => $query, 'headers' => $headers]);
        } catch (Throwable $e) {
            throw new RuntimeException('Facebook could not be reached. Try again.');
        }

        $decoded = json_decode((string) $response->getBody(), true);
        if (! is_array($decoded)) {
            throw new RuntimeException('Facebook returned an unexpected response.');
        }
        if ($response->getStatusCode() >= 400 || isset($decoded['error'])) {
            $message = is_array($decoded['error'] ?? null)
                ? (string) ($decoded['error']['message'] ?? 'Facebook request failed.')
                : 'Facebook request failed.';
            throw new RuntimeException(mb_substr($message, 0, 300));
        }

        return $decoded;
    }

    /**
     * @param array<string, scalar> $query
     *
     * @return list<array<string, mixed>>
     */
    protected function collect(string $path, array $query, string $token): array
    {
        $rows = [];
        $page = 0;
        $next = null;

        do {
            $decoded = $next === null
                ? $this->graph($path, $query, $token)
                : $this->graphUrl($next);
            $batch = $decoded['data'] ?? [];
            if (is_array($batch)) {
                foreach ($batch as $row) {
                    if (is_array($row)) {
                        $rows[] = $row;
                    }
                }
            }
            $next = is_array($decoded['paging'] ?? null) ? ($decoded['paging']['next'] ?? null) : null;
            $next = is_string($next) && $next !== '' ? $next : null;
            $page++;
        } while ($next !== null && $page < 5);

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    protected function graphUrl(string $url): array
    {
        $parts = parse_url($url);
        $host  = strtolower((string) ($parts['host'] ?? ''));
        if (($parts['scheme'] ?? '') !== 'https' || $host !== 'graph.facebook.com') {
            throw new RuntimeException('Facebook returned an unexpected page link.');
        }

        try {
            $client = Services::curlrequest([
                'timeout'     => 20,
                'http_errors' => false,
            ], null, null, false);
            $response = $client->get($url);
        } catch (Throwable) {
            throw new RuntimeException('Facebook could not be reached. Try again.');
        }

        $decoded = json_decode((string) $response->getBody(), true);
        if (! is_array($decoded)) {
            throw new RuntimeException('Facebook returned an unexpected response.');
        }
        if ($response->getStatusCode() >= 400 || isset($decoded['error'])) {
            $message = is_array($decoded['error'] ?? null)
                ? (string) ($decoded['error']['message'] ?? 'Facebook request failed.')
                : 'Facebook request failed.';
            throw new RuntimeException(mb_substr($message, 0, 300));
        }

        return $decoded;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param callable(array<string, mixed>): array{id: string, name: string} $map
     *
     * @return list<array{id: string, name: string}>
     */
    protected function uniqueOptions(array $rows, callable $map): array
    {
        $out = [];
        $seen = [];
        foreach ($rows as $row) {
            $item = $map($row);
            $id   = trim((string) ($item['id'] ?? ''));
            $name = $this->safeLabel((string) ($item['name'] ?? ''), $id);
            if ($id === '' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $out[] = ['id' => $id, 'name' => $name !== '' ? $name : $id];
        }

        return $out;
    }

    /**
     * Trigger a real test lead on Meta for this specific instant form.
     * Meta generates the lead and dispatches real-time webhook to Sateri Connect.
     *
     * @return array{lead_id: string, form_id: string, page_id: string}
     */
    public function sendTestLead(string $formId, string $pageId = '', string $businessId = ''): array
    {
        $this->assertId($formId, 'Lead form');
        $pageId     = trim($pageId);
        $businessId = trim($businessId);
        if ($pageId !== '') {
            $this->assertId($pageId, 'Lead page');
        }

        $pageToken = '';
        $settings  = new SettingsService();
        $meta      = $settings->getMetaConfig();

        // 1. If page matches current settings and token is saved, use it
        if ($pageId !== '' && ($meta['page_id'] ?? '') === $pageId && ! empty($meta['page_access_token'])) {
            $pageToken = trim((string) $meta['page_access_token']);
        }

        // 2. Try resolving via user session token
        if ($pageToken === '') {
            $userToken = session()->get(self::SESSION_TOKEN);
            if ($userToken && $pageId !== '') {
                // Direct Page node query with user token
                try {
                    $pageObj = $this->graph($pageId, ['fields' => 'id,name,access_token'], $userToken);
                    $tok     = trim((string) ($pageObj['access_token'] ?? ''));
                    if ($tok !== '') {
                        $pageToken = $tok;
                    }
                } catch (\Throwable) {
                }

                // If direct query didn't give token, search portfolio/user pages
                if ($pageToken === '') {
                    try {
                        $pageRow = $this->resolvePage($pageId, $businessId, $userToken);
                        $tok     = trim((string) ($pageRow['access_token'] ?? ''));
                        if ($tok !== '') {
                            $pageToken = $tok;
                        }
                    } catch (\Throwable) {
                    }
                }

                // If resolved, update settings so future requests are instant
                if ($pageToken !== '') {
                    try {
                        $payload = [
                            'page_id'           => $pageId,
                            'page_access_token' => $pageToken,
                        ];
                        if ($businessId !== '' && $businessId !== 'profile') {
                            $payload['business_id'] = $businessId;
                        }
                        $settings->setMetaConfig($payload);
                    } catch (\Throwable) {
                    }
                }
            }
        }

        if ($pageToken === '') {
            throw new \RuntimeException(
                'Facebook authorization required for this page (' . ($pageId ?: 'selected') . '). Please click "Login with Facebook" above first, or use the Meta Lead Testing Tool below.'
            );
        }

        // Meta allows only 1 active test lead per form, and a lead is deleted by its own id.
        $this->deleteTestLeads($formId, $pageToken);

        // Create new test lead on Meta
        $res = $this->graphPost($formId . '/test_leads', [], $pageToken);
        $leadId = trim((string) ($res['id'] ?? ''));
        if ($leadId === '') {
            throw new \RuntimeException('Meta did not return a lead ID.');
        }

        log_activity('create', 'automations', 'Sent Facebook test lead for form ' . $formId, [
            'lead_id' => $leadId,
            'form_id' => $formId,
            'page_id' => $pageId,
        ]);

        return [
            'lead_id' => $leadId,
            'form_id' => $formId,
            'page_id' => $pageId,
        ];
    }

    /** Deletes the test lead(s) that already exist on the form. Only ids listed under test_leads are touched. */
    protected function deleteTestLeads(string $formId, string $pageToken): void
    {
        try {
            $rows = $this->graph($formId . '/test_leads', ['fields' => 'id'], $pageToken);
        } catch (\Throwable $e) {
            log_message('warning', 'Facebook test leads of form {form} could not be read: {msg}', ['form' => $formId, 'msg' => $e->getMessage()]);

            return;
        }
        foreach ((array) ($rows['data'] ?? []) as $row) {
            $leadId = is_array($row) ? trim((string) ($row['id'] ?? '')) : '';
            if (preg_match('/^\d{5,32}$/', $leadId) !== 1) {
                continue;
            }
            $result = $this->graphDelete($leadId, $pageToken);
            if (empty($result['success'])) {
                log_message('error', 'Facebook test lead {lead} could not be deleted: {msg}', [
                    'lead' => $leadId,
                    'msg'  => mb_substr((string) ($result['error']['message'] ?? 'no answer'), 0, 300),
                ]);

                throw new \RuntimeException('The earlier test lead of this form could not be deleted. Delete it in the Meta Lead Ads Testing Tool, then try again.');
            }
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function graphPost(string $path, array $data, string $token): array
    {
        $creds = $this->credentials();
        $path  = ltrim($path, '/');
        if (preg_match('#^[A-Za-z0-9_./-]+$#', $path) !== 1 || str_contains($path, '..')) {
            throw new \RuntimeException('Facebook request was rejected.');
        }
        $url = 'https://graph.facebook.com/' . $creds['version'] . '/' . $path;
        $headers = ['Accept' => 'application/json'];
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        try {
            $client = \Config\Services::curlrequest([
                'timeout'     => 20,
                'http_errors' => false,
            ], null, null, false);
            $response = $client->post($url, [
                'form_params' => $data,
                'headers'     => $headers,
            ]);
        } catch (\Throwable) {
            throw new \RuntimeException('Facebook could not be reached. Try again.');
        }

        $decoded = json_decode((string) $response->getBody(), true);
        if (! is_array($decoded)) {
            throw new \RuntimeException('Facebook returned an unexpected response.');
        }
        if ($response->getStatusCode() >= 400 || isset($decoded['error'])) {
            $message = is_array($decoded['error'] ?? null)
                ? (string) ($decoded['error']['message'] ?? 'Facebook request failed.')
                : 'Facebook request failed.';
            throw new \RuntimeException(mb_substr($message, 0, 300));
        }

        return $decoded;
    }

    /**
     * @return array<string, mixed>
     */
    protected function graphDelete(string $path, string $token): array
    {
        $creds = $this->credentials();
        $path  = ltrim($path, '/');
        if (preg_match('#^[A-Za-z0-9_./-]+$#', $path) !== 1 || str_contains($path, '..')) {
            throw new \RuntimeException('Facebook request was rejected.');
        }
        $url = 'https://graph.facebook.com/' . $creds['version'] . '/' . $path;
        $headers = ['Accept' => 'application/json'];
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        try {
            $client = \Config\Services::curlrequest([
                'timeout'     => 15,
                'http_errors' => false,
            ], null, null, false);
            $response = $client->delete($url, [
                'headers' => $headers,
            ]);

            return (array) json_decode((string) $response->getBody(), true);
        } catch (\Throwable) {
            return [];
        }
    }
}
