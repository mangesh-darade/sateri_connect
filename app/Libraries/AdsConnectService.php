<?php

declare(strict_types=1);

namespace App\Libraries;

use RuntimeException;
use Throwable;

/**
 * Ads > Ad settings > Meta connection: Facebook login with ads permissions, then pickers for the
 * business portfolio, ad account, Facebook Page (with its Instagram account), pixel / dataset and
 * product catalogue, then a saved connection and a diagnostics check.
 *
 * Reuses the Facebook Login code of the Lead Ads connect flow (same Meta app, token exchange,
 * paging and id checks); only the session key, the permissions and the assets differ.
 * The long-lived user token is kept in the session until Save, then stored encrypted in the
 * client's settings (`ads_meta_access_token`, the key AdsService already reads). It is never sent
 * to the browser. Every call here only reads from Meta; nothing is created and no money is spent.
 */
class AdsConnectService extends FacebookLeadConnectService
{
    private const SESSION = 'ads_meta_user_token';

    /** Permissions the Ads module needs. ads_management is required to create ads. */
    public const NEEDED_SCOPES = ['ads_management', 'ads_read', 'business_management', 'pages_show_list', 'pages_read_engagement'];

    /** Meta ad account status codes (Marketing API, Ad Account `account_status`). */
    public const ACCOUNT_STATUS = [
        1   => 'Active',
        2   => 'Disabled',
        3   => 'Unsettled (payment due)',
        7   => 'Pending risk review',
        8   => 'Pending settlement',
        9   => 'In grace period',
        100 => 'Pending closure',
        101 => 'Closed',
    ];

    private SettingsService $settings;

    public function __construct(?SettingsService $settings = null)
    {
        $this->settings = $settings ?? service('settingsService');
    }

    /**
     * Step 1: exchange the browser login for a long-lived token (or take the saved login) and list portfolios.
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function login(string $userToken, string $code, string $redirectUri, bool $reuse = false): array
    {
        try {
            if ($reuse) {
                $long = $this->savedLoginToken();
            } else {
                if (trim($code) !== '') {
                    $userToken = $this->exchangeAuthorizationCode($code, $redirectUri);
                }
                $userToken = $this->assertUserToken($userToken);
                $long      = $this->exchangeToken($userToken, $this->requireCredentials());
                $this->rememberLogin($long);
            }
            session()->set(self::SESSION, $long);

            $me         = $this->graph('me', ['fields' => 'id,name'], $long);
            $businesses = $this->listBusinesses($long);
            // Ad accounts of the person, outside any portfolio.
            $businesses[] = ['id' => 'me', 'name' => 'Ad accounts on my Facebook profile'];
            $granted      = $this->permissionStatus($long);
        } catch (Throwable $e) {
            return $this->fail('login', $e);
        }

        return $this->ok('Logged in. Choose the portfolio and ad account.', [
            'user_name'           => trim((string) ($me['name'] ?? '')),
            'businesses'          => $businesses,
            'missing_permissions' => self::missingScopes($granted),
        ]);
    }

    /**
     * Step 2: ad accounts of a portfolio (or of the profile, id "me"), with currency and status.
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function accounts(string $businessId): array
    {
        $fields = 'id,name,account_id,currency,timezone_name,account_status';
        try {
            $token = $this->userToken();
            if ($businessId === 'me') {
                $rows = $this->collect('me/adaccounts', ['fields' => $fields, 'limit' => '100'], $token);
            } else {
                $this->assertId($businessId, 'Portfolio');
                $rows = array_merge(
                    $this->collect($businessId . '/owned_ad_accounts', ['fields' => $fields, 'limit' => '100'], $token),
                    $this->collect($businessId . '/client_ad_accounts', ['fields' => $fields, 'limit' => '100'], $token)
                );
            }
        } catch (Throwable $e) {
            return $this->fail('accounts', $e);
        }

        $out  = [];
        $seen = [];
        foreach ($rows as $row) {
            $id = self::accountId((string) ($row['id'] ?? ''));
            if ($id === '' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $status    = (int) ($row['account_status'] ?? 0);
            $out[]     = [
                'id'       => $id,
                'name'     => $this->safeLabel((string) ($row['name'] ?? ''), $id),
                'currency' => preg_match('/^[A-Z]{3}$/', (string) ($row['currency'] ?? '')) ? (string) $row['currency'] : '',
                'timezone' => mb_substr((string) ($row['timezone_name'] ?? ''), 0, 60),
                'status'   => self::ACCOUNT_STATUS[$status] ?? 'Unknown',
                'active'   => $status === 1,
            ];
        }

        return $this->ok($out === [] ? 'No ad account found in this portfolio.' : 'OK', ['accounts' => $out]);
    }

    /**
     * Step 3: Pages (with linked Instagram account), pixels / datasets and catalogues for the choice.
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function assets(string $businessId, string $adAccountId): array
    {
        $pageFields = 'id,name,instagram_business_account{id,username}';
        try {
            $token = $this->userToken();
            $act   = $this->assertAdAccount($adAccountId);
            if ($businessId === 'me') {
                $pageRows    = $this->collect('me/accounts', ['fields' => $pageFields, 'limit' => '100'], $token);
                $catalogRows = [];
            } else {
                $this->assertId($businessId, 'Portfolio');
                $pageRows = array_merge(
                    $this->collect($businessId . '/owned_pages', ['fields' => $pageFields, 'limit' => '100'], $token),
                    $this->collect($businessId . '/client_pages', ['fields' => $pageFields, 'limit' => '100'], $token)
                );
                $catalogRows = $this->optional($businessId . '/owned_product_catalogs', ['fields' => 'id,name', 'limit' => '100'], $token);
            }
            $pixelRows = $this->optional($act . '/adspixels', ['fields' => 'id,name,last_fired_time', 'limit' => '100'], $token);
        } catch (Throwable $e) {
            return $this->fail('assets', $e);
        }

        $pages = [];
        $seen  = [];
        foreach ($pageRows as $row) {
            $id = trim((string) ($row['id'] ?? ''));
            if (! preg_match('/^\d{5,32}$/', $id) || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $ig        = is_array($row['instagram_business_account'] ?? null) ? $row['instagram_business_account'] : [];
            $pages[]   = [
                'id'           => $id,
                'name'         => $this->safeLabel((string) ($row['name'] ?? ''), $id),
                'ig_id'        => preg_match('/^\d{5,32}$/', (string) ($ig['id'] ?? '')) ? (string) $ig['id'] : '',
                'ig_username'  => $this->safeLabel((string) ($ig['username'] ?? ''), ''),
            ];
        }

        $pixels = [];
        foreach ($pixelRows as $row) {
            $id = trim((string) ($row['id'] ?? ''));
            if (preg_match('/^\d{5,32}$/', $id)) {
                $pixels[] = [
                    'id'         => $id,
                    'name'       => $this->safeLabel((string) ($row['name'] ?? ''), $id),
                    'last_fired' => mb_substr((string) ($row['last_fired_time'] ?? ''), 0, 30),
                ];
            }
        }

        return $this->ok('OK', [
            'pages'    => $pages,
            'pixels'   => $pixels,
            'catalogs' => $this->uniqueOptions($catalogRows, static fn (array $row): array => ['id' => (string) ($row['id'] ?? ''), 'name' => (string) ($row['name'] ?? '')]),
        ]);
    }

    /**
     * Step 4: check the choice against Meta with the login token, then store it.
     *
     * @param array<string, mixed> $in business, account, page, instagram, pixel, catalog
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function save(array $in): array
    {
        $business = trim((string) ($in['business'] ?? ''));
        $pixel    = trim((string) ($in['pixel'] ?? ''));
        $catalog  = trim((string) ($in['catalog'] ?? ''));
        foreach (['pixel' => $pixel, 'catalog' => $catalog] as $label => $value) {
            if ($value !== '' && ! preg_match('/^\d{5,32}$/', $value)) {
                return $this->err(422, 'The selected ' . $label . ' is not a valid Meta id.');
            }
        }
        if ($business !== 'me' && $business !== '' && ! preg_match('/^\d{5,32}$/', $business)) {
            return $this->err(422, 'The selected portfolio is not a valid Meta id.');
        }

        try {
            $token   = $this->userToken();
            $act     = $this->assertAdAccount((string) ($in['account'] ?? ''));
            $pageId  = trim((string) ($in['page'] ?? ''));
            $this->assertId($pageId, 'Facebook Page');
            // Everything chosen must be readable with this login, so a tampered id cannot be saved.
            $account = $this->graph($act, ['fields' => 'id,name,currency,timezone_name,account_status'], $token);
            $page    = $this->graph($pageId, ['fields' => 'id,name,instagram_business_account{id,username}'], $token);
            foreach ([$pixel, $catalog] as $optionalId) {
                if ($optionalId !== '') {
                    $this->graph($optionalId, ['fields' => 'id'], $token);
                }
            }
            $expires = $this->tokenInfo($token);
            $me      = $this->graph('me', ['fields' => 'name'], $token);
        } catch (Throwable $e) {
            return $this->fail('save', $e);
        }

        $ig = is_array($page['instagram_business_account'] ?? null) ? (string) ($page['instagram_business_account']['id'] ?? '') : '';
        $values = [
            'ads_meta_access_token'     => $token,
            'ads_meta_ad_account_id'    => substr($act, 4),
            'ads_meta_page_id'          => $pageId,
            'ads_meta_business_id'      => $business === 'me' ? '' : $business,
            'ads_meta_ig_account_id'    => preg_match('/^\d{5,32}$/', $ig) ? $ig : '',
            'ads_meta_pixel_id'         => $pixel,
            'ads_meta_catalog_id'       => $catalog,
            'ads_meta_account_name'     => $this->safeLabel((string) ($account['name'] ?? ''), $act),
            'ads_meta_page_name'        => $this->safeLabel((string) ($page['name'] ?? ''), $pageId),
            'ads_meta_currency'         => preg_match('/^[A-Z]{3}$/', (string) ($account['currency'] ?? '')) ? (string) $account['currency'] : '',
            'ads_meta_timezone'         => mb_substr((string) ($account['timezone_name'] ?? ''), 0, 60),
            'ads_meta_connected_by'     => $this->safeLabel((string) ($me['name'] ?? ''), ''),
            'ads_meta_connected_at'     => date('Y-m-d H:i:s'),
            'ads_meta_token_expires_at' => $expires['expires_at'] > 0 ? date('Y-m-d H:i:s', $expires['expires_at']) : '',
        ];
        foreach ($values as $key => $value) {
            $this->settings->set($key, $value, 'ads', $key === 'ads_meta_access_token');
        }
        session()->remove(self::SESSION);

        log_activity('connect', 'ads', 'Meta ad account connected', [
            'ad_account' => $values['ads_meta_ad_account_id'],
            'page'       => $pageId,
            'pixel'      => $pixel,
        ]);

        return $this->ok('Meta connection saved.', ['account_name' => $values['ads_meta_account_name']]);
    }

    /**
     * Diagnostics of the saved connection: token, permissions, ad account, page and pixel.
     * Each check is ok / warn / fail with a plain message.
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function diagnose(): array
    {
        $token   = trim((string) $this->settings->get('ads_meta_access_token', ''));
        $account = trim((string) $this->settings->get('ads_meta_ad_account_id', ''));
        $pageId  = (new AdsSettings($this->settings))->pageId();
        $pixel   = trim((string) $this->settings->get('ads_meta_pixel_id', ''));
        if ($token === '') {
            return $this->err(422, 'No Meta connection saved yet. Click "Connect with Facebook".');
        }

        $checks = [];

        try {
            $info     = $this->tokenInfo($token);
            $checks[] = self::tokenCheck($info, time());
            $checks[] = self::scopeCheck(self::missingScopes(array_fill_keys($info['scopes'], 'granted')), $info['scopes'] !== []);
        } catch (Throwable $e) {
            $checks[] = ['name' => 'Access token', 'state' => 'fail', 'message' => $this->friendly($e->getMessage())];
        }

        $spend = null;
        if ($account === '') {
            $checks[] = ['name' => 'Ad account', 'state' => 'fail', 'message' => 'No ad account selected.'];
        } else {
            try {
                $row      = $this->graph($this->assertAdAccount($account), ['fields' => 'name,account_status,disable_reason,currency,timezone_name,spend_cap,amount_spent'], $token);
                $checks[] = self::accountCheck($row);
                $spend    = [
                    'currency'           => (string) ($row['currency'] ?? ''),
                    'spend_cap_minor'    => (int) ($row['spend_cap'] ?? 0),
                    'amount_spent_minor' => (int) ($row['amount_spent'] ?? 0),
                    'app_daily_cap'      => (float) $this->settings->get(AdsBudgetGuard::SETTING_KEY, 0),
                ];
            } catch (Throwable $e) {
                $checks[] = ['name' => 'Ad account', 'state' => 'fail', 'message' => $this->friendly($e->getMessage())];
            }
        }

        if ($pageId === '') {
            $checks[] = ['name' => 'Facebook Page', 'state' => 'fail', 'message' => 'No Facebook Page selected.'];
        } else {
            try {
                $page     = $this->graph($pageId, ['fields' => 'name'], $token);
                $checks[] = ['name' => 'Facebook Page', 'state' => 'ok', 'message' => $this->safeLabel((string) ($page['name'] ?? ''), $pageId) . ' can be read.'];
            } catch (Throwable $e) {
                $checks[] = ['name' => 'Facebook Page', 'state' => 'fail', 'message' => $this->friendly($e->getMessage())];
            }
        }

        if ($pixel === '') {
            $checks[] = ['name' => 'Pixel / dataset', 'state' => 'warn', 'message' => 'No pixel selected. Website conversion tracking is off.'];
        } else {
            try {
                $row      = $this->graph($pixel, ['fields' => 'name,last_fired_time'], $token);
                $fired    = trim((string) ($row['last_fired_time'] ?? ''));
                $checks[] = ['name' => 'Pixel / dataset', 'state' => $fired !== '' ? 'ok' : 'warn', 'message' => $fired !== '' ? 'Last event received ' . mb_substr($fired, 0, 19) . '.' : 'The pixel has not received any event yet.'];
            } catch (Throwable $e) {
                $checks[] = ['name' => 'Pixel / dataset', 'state' => 'fail', 'message' => $this->friendly($e->getMessage())];
            }
        }

        log_activity('test', 'ads', 'Meta connection checked', ['failed' => count(array_filter($checks, static fn ($c) => $c['state'] === 'fail'))]);

        return $this->ok('Connection checked.', ['checks' => $checks, 'spend' => $spend]);
    }

    /** @return array{ok: bool, status: int, message: string} */
    public function disconnect(): array
    {
        foreach (['ads_meta_access_token', 'ads_meta_token_expires_at', 'ads_meta_connected_by', 'ads_meta_connected_at'] as $key) {
            $this->settings->set($key, '', 'ads', false);
        }
        session()->remove(self::SESSION);
        // Also forget the shared login, so no screen can use it again without a new Facebook login.
        $this->forgetLogin();
        log_activity('disconnect', 'ads', 'Meta ad account disconnected', []);

        return $this->ok('Meta connection removed. Live campaigns cannot be launched or paused from here until you connect again.');
    }

    /* ---------- Pure helpers (tested without Meta) ---------- */

    /**
     * @param array<string, string> $granted permission => status
     *
     * @return list<string>
     */
    public static function missingScopes(array $granted): array
    {
        $missing = [];
        foreach (self::NEEDED_SCOPES as $scope) {
            if (($granted[$scope] ?? '') !== 'granted') {
                $missing[] = $scope;
            }
        }

        return $missing;
    }

    /**
     * @param array{is_valid: bool, expires_at: int, data_access_expires_at: int, scopes: list<string>} $info
     *
     * @return array{name: string, state: string, message: string}
     */
    public static function tokenCheck(array $info, int $now): array
    {
        if (! $info['is_valid']) {
            return ['name' => 'Access token', 'state' => 'fail', 'message' => 'The token is no longer valid. Connect with Facebook again.'];
        }
        $ends = [];
        foreach (['expires_at', 'data_access_expires_at'] as $field) {
            if ($info[$field] > 0) {
                $ends[] = $info[$field];
            }
        }
        if ($ends === []) {
            return ['name' => 'Access token', 'state' => 'ok', 'message' => 'Valid, does not expire.'];
        }
        $end  = min($ends);
        $days = (int) floor(($end - $now) / 86400);
        if ($end <= $now) {
            return ['name' => 'Access token', 'state' => 'fail', 'message' => 'The token has expired. Connect with Facebook again.'];
        }

        return [
            'name'    => 'Access token',
            'state'   => $days < 7 ? 'warn' : 'ok',
            'message' => 'Valid until ' . date('d M Y', $end) . ($days < 7 ? '. Reconnect soon so live ads keep working.' : '.'),
        ];
    }

    /**
     * @param list<string> $missing
     *
     * @return array{name: string, state: string, message: string}
     */
    public static function scopeCheck(array $missing, bool $known): array
    {
        if (! $known) {
            return ['name' => 'Permissions', 'state' => 'warn', 'message' => 'Meta did not list the token permissions.'];
        }
        if ($missing === []) {
            return ['name' => 'Permissions', 'state' => 'ok', 'message' => 'All needed permissions granted.'];
        }

        return [
            'name'    => 'Permissions',
            'state'   => in_array('ads_management', $missing, true) ? 'fail' : 'warn',
            'message' => 'Missing: ' . implode(', ', $missing) . '. Connect again and allow them' . (in_array('ads_management', $missing, true) ? ' (ads cannot be created without ads_management).' : '.'),
        ];
    }

    /**
     * @param array<string, mixed> $row Meta ad account fields
     *
     * @return array{name: string, state: string, message: string}
     */
    public static function accountCheck(array $row): array
    {
        $status = (int) ($row['account_status'] ?? 0);
        $label  = self::ACCOUNT_STATUS[$status] ?? 'Unknown status';
        $name   = mb_substr(trim(strip_tags((string) ($row['name'] ?? 'Ad account'))), 0, 150);
        $detail = $name . ': ' . $label . ', ' . (string) ($row['currency'] ?? '') . ', ' . (string) ($row['timezone_name'] ?? '') . '.';

        return ['name' => 'Ad account', 'state' => $status === 1 ? 'ok' : 'fail', 'message' => $status === 1 ? $detail : $detail . ' Fix it in Meta Ads Manager before launching.'];
    }

    public static function accountId(string $id): string
    {
        $id = trim($id);
        if (preg_match('/^\d{5,32}$/', $id)) {
            return 'act_' . $id;
        }

        return preg_match('/^act_\d{5,32}$/', $id) ? $id : '';
    }

    /* ---------- Internals ---------- */

    protected function userToken(): string
    {
        $token = trim((string) (session(self::SESSION) ?: ''));
        if ($token === '') {
            throw new RuntimeException('Login with Facebook again, then pick the ad account.');
        }

        return $token;
    }

    /**
     * A list that may be missing because of permissions (pixels, catalogues): empty instead of failing.
     *
     * @param array<string, scalar> $query
     *
     * @return list<array<string, mixed>>
     */
    private function optional(string $path, array $query, string $token): array
    {
        try {
            return $this->collect($path, $query, $token);
        } catch (Throwable $e) {
            log_message('info', 'AdsConnectService optional list skipped: ' . preg_replace('/\d{5,}/', '#', $path));

            return [];
        }
    }

    /** Plain message for a Facebook error; the raw Meta text is only logged. */
    private function friendly(string $raw): string
    {
        $text = strtolower($raw);
        if (str_contains($text, 'login with facebook again') || str_contains($text, 'set the meta app id')) {
            return $raw;
        }
        if (str_contains($text, 'expired') || str_contains($text, 'session') || str_contains($text, 'invalid oauth')) {
            return 'The Facebook login has expired. Connect with Facebook again.';
        }
        if (str_contains($text, 'permission') || str_contains($text, 'not authorized') || str_contains($text, 'does not have')) {
            return 'This Facebook login has no access to that item. Ask an admin of the portfolio to give you access, then connect again.';
        }
        if (str_contains($text, 'limit') || str_contains($text, 'too many')) {
            return 'Meta rate limit reached. Try again in a few minutes.';
        }
        if (str_contains($text, 'not a valid')) {
            return $raw;
        }

        return 'Meta could not complete the request. Try again, or connect with Facebook again.';
    }

    /** @return array{ok: bool, status: int, message: string} */
    private function fail(string $step, Throwable $e): array
    {
        log_message('error', 'AdsConnectService::' . $step . ' ' . $e::class . ': ' . preg_replace('/[A-Za-z0-9_\-]{40,}/', '***', mb_substr($e->getMessage(), 0, 200)));

        return $this->err(422, $this->friendly($e->getMessage()));
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    private function ok(string $message, array $data = []): array
    {
        return ['ok' => true, 'status' => 200, 'message' => $message] + ($data !== [] ? ['data' => $data] : []);
    }

    /** @return array{ok: bool, status: int, message: string} */
    private function err(int $status, string $message): array
    {
        return ['ok' => false, 'status' => $status, 'message' => $message];
    }
}
