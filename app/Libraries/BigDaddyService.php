<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\Services;
use Throwable;

/**
 * BigDaddy (platform level): connection settings and test calls for Paid, Analytics & Tags.
 * Credentials live in the master platform_settings table, secrets encrypted.
 * Methods return ['ok' => bool, 'status' => int, 'message' => string, 'data'? => array].
 */
class BigDaddyService
{
    private const GRAPH = 'https://graph.facebook.com/v21.0';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    /** Connection key => connector class. A connector class that does not exist yet is skipped. */
    private const CONNECTORS = [
        'gtm'         => BigDaddyGtmConnector::class,
        'merchant'    => BigDaddyMerchantConnector::class,
        'sheets'      => BigDaddySheetsConnector::class,
        'gmail'       => BigDaddyGmailConnector::class,
        'wordpress'   => BigDaddyWordPressConnector::class,
        'shopify'     => BigDaddyShopifyConnector::class,
        'clarity'     => BigDaddyClarityConnector::class,
        'amazon'      => BigDaddyAmazonConnector::class,
        'ubersuggest' => BigDaddyUbersuggestConnector::class,
        'firecrawl'   => BigDaddyFirecrawlConnector::class,
        'apify'       => BigDaddyApifyConnector::class,
        'lms'         => BigDaddyLmsConnector::class,
    ];

    private MasterTenantRepository $repo;

    /** Values read in this request, so a page does not query the master DB for the same setting again. */
    private array $valueCache = [];

    /** Connection forms, built once per request (every connector adds its own). */
    private ?array $modulesCache = null;

    /** Selected client id; '' = the default setup (settings saved before clients existed). */
    private string $clientId = '';

    /**
     * Agency level fields, shared by every client (one Google key, one Ads developer token, one Meta system user token).
     * The Google module is shared as a whole.
     */
    private const SHARED = ['gads.developer_token', 'gads.login_customer_id', 'gads.api_version', 'meta_ads.access_token'];

    public function __construct(?MasterTenantRepository $repo = null, ?string $clientId = null)
    {
        $this->repo = $repo ?? new MasterTenantRepository();
        if ($clientId === null) {
            $clientId = PHP_SAPI === 'cli' ? '' : (string) session('bd_client_id');
        }
        $this->setClient($clientId);
    }

    /** Switch client. An unknown id falls back to the default setup. */
    public function setClient(string $clientId): void
    {
        $this->valueCache = [];
        $this->clientId   = '';
        if ($clientId === '') {
            return;
        }
        if ((new BigDaddyClientService())->find($clientId) !== null) {
            $this->clientId = $clientId;
        } elseif (PHP_SAPI !== 'cli' && (string) session('bd_client_id') === $clientId) {
            session()->remove('bd_client_id');
        }
    }

    public function clientId(): string
    {
        return $this->clientId;
    }

    public function isShared(string $module, string $field): bool
    {
        return $module === 'google' || in_array($module . '.' . $field, self::SHARED, true);
    }

    /**
     * Connection forms. Each field: name, label, secret (stored encrypted), textarea, help.
     */
    public function modules(): array
    {
        if ($this->modulesCache !== null) {
            return $this->modulesCache;
        }

        $modules = $this->builtInModules();
        foreach (self::CONNECTORS as $key => $class) {
            if (class_exists($class)) {
                $modules[$key] = (new $class($this))->definition();
            }
        }
        $this->modulesCache = $modules;

        return $modules;
    }

    private function builtInModules(): array
    {
        return [
            'google' => [
                'label'  => 'Google service account',
                'help'   => 'One service account for GA4, Search Console and Google Ads. Create it in Google Cloud, download the JSON key, then add its email as a viewer in each product.',
                'needed' => ['service_account_json'],
                'fields' => [
                    ['name' => 'service_account_json', 'label' => 'Service account JSON key', 'secret' => true, 'textarea' => true, 'help' => 'Paste the whole JSON file.'],
                ],
            ],
            'ga4' => [
                'label'  => 'GA4',
                'help'   => 'Add the service account email as Viewer in GA4 Admin, Property access management.',
                'needed' => ['property_id'],
                'needs_google' => true,
                'fields' => [
                    ['name' => 'property_id', 'label' => 'GA4 property ID', 'secret' => false, 'help' => 'Numbers only, from GA4 Admin, Property details.'],
                ],
            ],
            'gsc' => [
                'label'  => 'Search Console',
                'help'   => 'Add the service account email as a user in Search Console, Settings, Users and permissions.',
                'needed' => ['site_url'],
                'needs_google' => true,
                'fields' => [
                    ['name' => 'site_url', 'label' => 'Site', 'secret' => false, 'help' => 'Exactly as in Search Console, for example https://example.com/ or sc-domain:example.com'],
                ],
            ],
            'gads' => [
                'label'  => 'Google Ads',
                'help'   => 'Needs a developer token from the Google Ads manager account (API Center). The service account email must be added as a user on the Ads account.',
                'needed' => ['developer_token', 'customer_id'],
                'needs_google' => true,
                'fields' => [
                    ['name' => 'developer_token', 'label' => 'Developer token', 'secret' => true],
                    ['name' => 'customer_id', 'label' => 'Customer ID', 'secret' => false, 'help' => 'The ad account, numbers only (dashes are removed).'],
                    ['name' => 'login_customer_id', 'label' => 'Manager (login) customer ID', 'secret' => false, 'help' => 'Only if the account is reached through a manager account.'],
                    ['name' => 'api_version', 'label' => 'API version', 'secret' => false, 'help' => 'For example v20. Change it when Google retires the version.'],
                ],
            ],
            'meta_ads' => [
                'label'  => 'Meta Ads',
                'help'   => 'System user access token with ads_read, and the ad account id.',
                'needed' => ['access_token', 'ad_account_id'],
                'fields' => [
                    ['name' => 'access_token', 'label' => 'Access token', 'secret' => true],
                    ['name' => 'ad_account_id', 'label' => 'Ad account ID', 'secret' => false, 'help' => 'Numbers only (act_ is removed).'],
                ],
            ],
        ];
    }

    private function settingKey(string $module, string $field): string
    {
        return $this->settingKeyFor($module, $field);
    }

    public function settingKeyFor(string $module, string $field): string
    {
        if ($this->clientId !== '' && ! $this->isShared($module, $field)) {
            return 'bd_' . $this->clientId . '_' . $module . '_' . $field;
        }

        return 'bd_' . $module . '_' . $field;
    }

    public function value(string $module, string $field): string
    {
        $cacheKey = $module . '.' . $field;
        if (isset($this->valueCache[$cacheKey])) {
            return $this->valueCache[$cacheKey];
        }

        $modules = $this->modules();
        foreach ($modules[$module]['fields'] ?? [] as $def) {
            if ($def['name'] !== $field) {
                continue;
            }
            if (! empty($def['secret'])) {
                $this->valueCache[$cacheKey] = $this->repo->getPlatformSecret($this->settingKey($module, $field));
            } else {
                $this->valueCache[$cacheKey] = $this->repo->getPlatformSetting($this->settingKey($module, $field));
            }

            return $this->valueCache[$cacheKey];
        }

        return '';
    }

    /** Which fields of a module have a saved value (secrets are never sent back to the page). */
    public function filled(string $module): array
    {
        $filled = [];
        foreach (($this->modules()[$module]['fields'] ?? []) as $def) {
            $filled[$def['name']] = $this->value($module, $def['name']) !== '';
        }

        return $filled;
    }

    public function isConfigured(string $module): bool
    {
        $def = $this->modules()[$module] ?? null;
        if ($def === null || empty($def['needed'])) {
            return false;
        }
        foreach ($def['needed'] as $field) {
            if ($this->value($module, $field) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Validate and save one module. A blank secret keeps the saved one.
     */
    public function save(string $module, array $input): array
    {
        $modules = $this->modules();
        if (! isset($modules[$module])) {
            return ['ok' => false, 'status' => 404, 'message' => 'Unknown connection.'];
        }

        $clean = [];
        foreach ($modules[$module]['fields'] as $def) {
            $name  = $def['name'];
            $value = trim((string) ($input[$name] ?? ''));
            if ($value === '' && ! empty($def['secret'])) {
                continue;
            }
            $error = $this->checkField($module, $name, $value);
            if ($error !== '') {
                return ['ok' => false, 'status' => 422, 'message' => $error];
            }
            $clean[$name] = $this->normalizeField($module, $name, $value);
        }

        foreach ($clean as $name => $value) {
            $secret = false;
            foreach ($modules[$module]['fields'] as $def) {
                if ($def['name'] === $name) {
                    $secret = ! empty($def['secret']);
                }
            }
            $this->repo->setPlatformSetting($this->settingKey($module, $name), $value, $secret);
            unset($this->valueCache[$module . '.' . $name]);
        }

        return ['ok' => true, 'status' => 200, 'message' => $modules[$module]['label'] . ' settings saved.'];
    }

    private function checkField(string $module, string $name, string $value): string
    {
        if ($value === '') {
            return '';
        }
        foreach (($this->modules()[$module]['fields'] ?? []) as $def) {
            if ($def['name'] !== $name) {
                continue;
            }
            if (strlen($value) > (int) ($def['max'] ?? 500) && $name !== 'service_account_json') {
                return $def['label'] . ' is too long.';
            }
            if (! empty($def['pattern']) && preg_match($def['pattern'], $value) !== 1) {
                return $def['label'] . ' is not valid.';
            }
        }
        if ($name === 'service_account_json') {
            $json = json_decode($value, true);
            if (strlen($value) > 10000 || ! is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
                return 'This is not a valid service account JSON key.';
            }
        }
        if (in_array($name, ['property_id', 'customer_id', 'login_customer_id', 'ad_account_id'], true)) {
            $digits = preg_replace('/\D+/', '', str_replace('act_', '', $value)) ?? '';
            if ($digits === '' || strlen($digits) > 20) {
                return 'The ID must contain numbers only.';
            }
        }
        if ($name === 'site_url' && preg_match('#^(https?://|sc-domain:)\S+$#', $value) !== 1) {
            return 'Site must start with https://, http:// or sc-domain:.';
        }
        if ($module === 'gads' && $name === 'api_version' && preg_match('/^v\d{1,3}$/', $value) !== 1) {
            return 'API version should look like v20.';
        }
        if (in_array($name, ['developer_token', 'access_token'], true) && (strlen($value) > 600 || preg_match('/\s/', $value) === 1)) {
            return 'The token looks wrong. Paste it without spaces.';
        }

        return '';
    }

    private function normalizeField(string $module, string $name, string $value): string
    {
        if (in_array($name, ['property_id', 'customer_id', 'login_customer_id', 'ad_account_id'], true)) {
            return preg_replace('/\D+/', '', str_replace('act_', '', $value)) ?? '';
        }

        return $value;
    }

    /** Run the test call of one module and return a short summary of the last 7 days. */
    public function test(string $module): array
    {
        return $this->summary($module, 7);
    }

    /** Numbers for the last $days days (7, 14, 30 or 90) from one connected module. */
    public function summary(string $module, int $days): array
    {
        if (! in_array($days, [7, 14, 30, 90], true)) {
            $days = 7;
        }
        if (! $this->isConfigured($module)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Save the connection details first.'];
        }

        try {
            if ($module === 'meta_ads') {
                return $this->testMetaAds($days);
            }
            if ($module === 'google') {
                $token = $this->googleToken('https://www.googleapis.com/auth/analytics.readonly');

                return $token['ok'] ? ['ok' => true, 'status' => 200, 'message' => 'Google service account works.'] : $token;
            }
            $def = $this->modules()[$module] ?? [];
            if (! empty($def['needs_google']) && ! $this->isConfigured('google')) {
                return ['ok' => false, 'status' => 422, 'message' => 'Save the Google service account first.'];
            }
            if (isset(self::CONNECTORS[$module]) && class_exists(self::CONNECTORS[$module])) {
                $class = self::CONNECTORS[$module];

                return (new $class($this))->summary($days);
            }
            if ($module === 'ga4') {
                return $this->testGa4($days);
            }
            if ($module === 'gsc') {
                return $this->testSearchConsole($days);
            }
            if ($module === 'gads') {
                return $this->testGoogleAds($days);
            }
        } catch (Throwable $e) {
            log_message('error', 'BigDaddyService::test {module} failed: {msg}', ['module' => $module, 'msg' => get_class($e)]);

            return ['ok' => false, 'status' => 502, 'message' => 'Could not reach the service. Try again.'];
        }

        return ['ok' => false, 'status' => 404, 'message' => 'Unknown connection.'];
    }

    public function googleToken(string $scope, string $subject = ''): array
    {
        $json = json_decode($this->value('google', 'service_account_json'), true);
        if (! is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
            return ['ok' => false, 'status' => 422, 'message' => 'The saved service account key is not valid.'];
        }

        $cacheKey = 'bd_gtoken_' . md5($scope . '|' . $subject . '|' . (string) $json['client_email']);
        $cached   = cache($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return ['ok' => true, 'status' => 200, 'message' => '', 'data' => ['token' => $cached]];
        }

        $now    = time();
        $header = $this->base64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $this->base64Url((string) json_encode([
            'iss'   => $json['client_email'],
            'scope' => $scope,
            'aud'   => self::TOKEN_URL,
            'iat'   => $now,
            'exp'   => $now + 3600,
        ] + ($subject !== '' ? ['sub' => $subject] : [])));
        $signature = '';
        if (! openssl_sign($header . '.' . $claims, $signature, (string) $json['private_key'], OPENSSL_ALGO_SHA256)) {
            return ['ok' => false, 'status' => 422, 'message' => 'The private key in the service account JSON is not valid.'];
        }

        $client   = Services::curlrequest(['timeout' => 30, 'http_errors' => false], null, null, false);
        $response = $client->request('POST', self::TOKEN_URL, [
            'form_params' => [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $header . '.' . $claims . '.' . $this->base64Url($signature),
            ],
        ]);
        $body = json_decode((string) $response->getBody(), true);
        if ($response->getStatusCode() !== 200 || ! is_array($body) || empty($body['access_token'])) {
            log_message('error', 'BigDaddy Google token failed, HTTP {code}', ['code' => $response->getStatusCode()]);

            return ['ok' => false, 'status' => 502, 'message' => 'Google did not accept the service account key.'];
        }

        cache()->save($cacheKey, (string) $body['access_token'], 3000);

        return ['ok' => true, 'status' => 200, 'message' => '', 'data' => ['token' => (string) $body['access_token']]];
    }

    /** Label and value pairs for the live overview. Type: int, money or text. */
    public static function tiles(array $rows): array
    {
        $tiles = [];
        foreach ($rows as $row) {
            $type  = $row[2] ?? 'text';
            $value = $row[1];
            if ($type === 'int') {
                $value = number_format((float) $value, 0);
            } elseif ($type === 'money') {
                $value = number_format((float) $value, 2);
            }
            $tiles[] = [(string) $row[0], (string) $value];
        }

        return $tiles;
    }

    private function base64Url(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /** POST a JSON body to a Google API and return [ok, status, body]. */
    public function googlePost(string $url, string $token, array $body, array $extraHeaders = []): array
    {
        $client   = Services::curlrequest(['timeout' => 30, 'http_errors' => false], null, null, false);
        $response = $client->request('POST', $url, [
            'headers' => array_merge(['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'], $extraHeaders),
            'json'    => $body,
        ]);
        $status  = $response->getStatusCode();
        $decoded = json_decode((string) $response->getBody(), true);
        if ($status >= 400) {
            log_message('error', 'BigDaddy Google API HTTP {code}', ['code' => $status]);
        }

        return [$status, is_array($decoded) ? $decoded : []];
    }

    /** GET a Google API URL and return [status, body]. */
    public function googleGet(string $url, string $token, array $extraHeaders = []): array
    {
        $client   = Services::curlrequest(['timeout' => 30, 'http_errors' => false], null, null, false);
        $response = $client->request('GET', $url, [
            'headers' => array_merge(['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'], $extraHeaders),
        ]);
        $status  = $response->getStatusCode();
        $decoded = json_decode((string) $response->getBody(), true);
        if ($status >= 400) {
            log_message('error', 'BigDaddy Google API GET HTTP {code}', ['code' => $status]);
        }

        return [$status, is_array($decoded) ? $decoded : []];
    }

    public function googleError(int $status): array
    {
        if ($status === 401 || $status === 403) {
            return ['ok' => false, 'status' => 403, 'message' => 'Access denied. Add the service account email as a user in that product and turn the API on.'];
        }
        if ($status === 404 || $status === 400) {
            return ['ok' => false, 'status' => 422, 'message' => 'Not found. Check the ID or site and the API version.'];
        }

        return ['ok' => false, 'status' => 502, 'message' => 'Google returned an error (HTTP ' . $status . ').'];
    }

    private function testGa4(int $days): array
    {
        $token = $this->googleToken('https://www.googleapis.com/auth/analytics.readonly');
        if (! $token['ok']) {
            return $token;
        }
        [$status, $body] = $this->googlePost(
            'https://analyticsdata.googleapis.com/v1beta/properties/' . $this->value('ga4', 'property_id') . ':runReport',
            $token['data']['token'],
            [
                'dateRanges' => [['startDate' => $days . 'daysAgo', 'endDate' => 'today']],
                'metrics'    => [['name' => 'activeUsers'], ['name' => 'sessions']],
            ]
        );
        if ($status !== 200) {
            return $this->googleError($status);
        }
        $row   = $body['rows'][0]['metricValues'] ?? [];
        $users = (int) ($row[0]['value'] ?? 0);
        $sess  = (int) ($row[1]['value'] ?? 0);

        return ['ok' => true, 'status' => 200, 'message' => 'GA4 connected. Last ' . $days . ' days: ' . $users . ' users, ' . $sess . ' sessions.', 'data' => ['days' => $days, 'users' => $users, 'sessions' => $sess, 'tiles' => self::tiles([['Users', $users, 'int'], ['Sessions', $sess, 'int']])]];
    }

    /** Report names for the tool page of one module: key => label. */
    public function reportList(string $module): array
    {
        if ($module === 'ga4') {
            return ['totals' => 'Totals', 'daily' => 'Day by day', 'sources' => 'Where visitors come from', 'campaigns' => 'Campaigns', 'pages' => 'Top pages', 'countries' => 'Countries', 'devices' => 'Devices'];
        }
        if ($module === 'gsc') {
            return ['queries' => 'Search queries', 'pages' => 'Top pages', 'countries' => 'Countries', 'devices' => 'Devices'];
        }
        if ($module === 'gads') {
            return ['campaigns' => 'Campaigns', 'keywords' => 'Keywords', 'daily' => 'Day by day'];
        }
        if ($module === 'meta_ads') {
            return ['campaigns' => 'Campaigns', 'daily' => 'Day by day', 'placements' => 'Where ads showed'];
        }
        if (isset(self::CONNECTORS[$module]) && class_exists(self::CONNECTORS[$module])) {
            $class = self::CONNECTORS[$module];

            return (new $class($this))->reports();
        }

        return [];
    }

    /** One report table for the tool page: ['ok', 'status', 'message', 'data' => ['columns' => [...], 'rows' => [[...]]]]. */
    public function report(string $module, string $report, int $days, array $paging = []): array
    {
        if (! in_array($days, [7, 14, 30, 90], true)) {
            $days = 7;
        }
        if (! isset($this->reportList($module)[$report])) {
            return ['ok' => false, 'status' => 422, 'message' => 'Unknown report.'];
        }
        if (! $this->isConfigured($module)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Save the connection details first.'];
        }
        $def = $this->modules()[$module] ?? [];
        if (! empty($def['needs_google']) && ! $this->isConfigured('google')) {
            return ['ok' => false, 'status' => 422, 'message' => 'Save the Google service account first.'];
        }

        try {
            if ($module === 'ga4') {
                return $this->reportGa4($report, $days);
            }
            if ($module === 'gsc') {
                return $this->reportSearchConsole($report, $days);
            }
            if ($module === 'gads') {
                return $this->reportGoogleAds($report, $days);
            }
            if ($module === 'meta_ads') {
                return $this->reportMetaAds($report, $days);
            }
            $class = self::CONNECTORS[$module];
            if ($module === 'lms' && $report === 'all_leads') {
                return (new $class($this))->leadsPage((int) ($paging['page'] ?? 1), (int) ($paging['per_page'] ?? 100));
            }

            return (new $class($this))->report($report, $days);
        } catch (Throwable $e) {
            log_message('error', 'BigDaddyService::report {module} failed: {class}', ['module' => $module, 'class' => get_class($e)]);

            return ['ok' => false, 'status' => 502, 'message' => 'Could not reach the service. Try again.'];
        }
    }

    private function reportTable(array $columns, array $rows): array
    {
        return ['ok' => true, 'status' => 200, 'message' => count($rows) . ' rows.', 'data' => ['columns' => $columns, 'rows' => $rows]];
    }

    private function reportSearchConsole(string $report, int $days): array
    {
        $dimensions = ['queries' => ['query', 'Search query'], 'pages' => ['page', 'Page'], 'countries' => ['country', 'Country'], 'devices' => ['device', 'Device']];
        $token      = $this->googleToken('https://www.googleapis.com/auth/webmasters.readonly');
        if (! $token['ok']) {
            return $token;
        }
        [$status, $body] = $this->googlePost(
            'https://searchconsole.googleapis.com/webmasters/v3/sites/' . rawurlencode($this->value('gsc', 'site_url')) . '/searchAnalytics/query',
            $token['data']['token'],
            ['startDate' => date('Y-m-d', strtotime('-' . $days . ' days')), 'endDate' => date('Y-m-d', strtotime('-1 day')), 'dimensions' => [$dimensions[$report][0]], 'rowLimit' => 15]
        );
        if ($status !== 200) {
            return $this->googleError($status);
        }
        $rows = [];
        foreach (($body['rows'] ?? []) as $row) {
            $rows[] = [
                (string) ($row['keys'][0] ?? ''),
                number_format((float) ($row['clicks'] ?? 0), 0),
                number_format((float) ($row['impressions'] ?? 0), 0),
                number_format((float) ($row['ctr'] ?? 0) * 100, 2) . '%',
                number_format((float) ($row['position'] ?? 0), 1),
            ];
        }

        return $this->reportTable([$dimensions[$report][1], 'Clicks', 'Impressions', 'CTR', 'Avg position'], $rows);
    }

    private function reportGoogleAds(string $report, int $days): array
    {
        $token = $this->googleToken('https://www.googleapis.com/auth/adwords');
        if (! $token['ok']) {
            return $token;
        }
        $version = $this->value('gads', 'api_version');
        if ($version === '') {
            $version = 'v20';
        }
        $headers = ['developer-token' => $this->value('gads', 'developer_token')];
        $login   = $this->value('gads', 'login_customer_id');
        if ($login !== '') {
            $headers['login-customer-id'] = $login;
        }
        $range   = "segments.date BETWEEN '" . date('Y-m-d', strtotime('-' . $days . ' days')) . "' AND '" . date('Y-m-d') . "'";
        $metrics = 'metrics.clicks, metrics.impressions, metrics.cost_micros, metrics.conversions';
        if ($report === 'campaigns') {
            $query = 'SELECT campaign.name, campaign.status, ' . $metrics . ' FROM campaign WHERE ' . $range . " AND campaign.status != 'REMOVED' ORDER BY metrics.cost_micros DESC LIMIT 15";
        } elseif ($report === 'keywords') {
            $query = 'SELECT ad_group_criterion.keyword.text, ad_group.name, ' . $metrics . ' FROM keyword_view WHERE ' . $range . ' ORDER BY metrics.cost_micros DESC LIMIT 15';
        } else {
            $query = 'SELECT segments.date, ' . $metrics . ' FROM customer WHERE ' . $range . ' ORDER BY segments.date DESC LIMIT 100';
        }
        [$status, $body] = $this->googlePost(
            'https://googleads.googleapis.com/' . $version . '/customers/' . $this->value('gads', 'customer_id') . '/googleAds:search',
            $token['data']['token'],
            ['query' => $query],
            $headers
        );
        if ($status !== 200) {
            return $this->googleError($status);
        }
        $rows = [];
        foreach (($body['results'] ?? []) as $row) {
            $m = $row['metrics'] ?? [];
            if ($report === 'campaigns') {
                $first = [(string) ($row['campaign']['name'] ?? ''), (string) ($row['campaign']['status'] ?? '')];
            } elseif ($report === 'keywords') {
                $first = [(string) ($row['adGroupCriterion']['keyword']['text'] ?? ''), (string) ($row['adGroup']['name'] ?? '')];
            } else {
                $first = [(string) ($row['segments']['date'] ?? '')];
            }
            $rows[] = array_merge($first, [
                number_format((float) ($m['clicks'] ?? 0), 0),
                number_format((float) ($m['impressions'] ?? 0), 0),
                number_format(((float) ($m['costMicros'] ?? 0)) / 1000000, 2),
                number_format((float) ($m['conversions'] ?? 0), 1),
            ]);
        }
        if ($report === 'campaigns') {
            $columns = ['Campaign', 'Status'];
        } elseif ($report === 'keywords') {
            $columns = ['Keyword', 'Ad group'];
        } else {
            $columns = ['Date'];
        }

        return $this->reportTable(array_merge($columns, ['Clicks', 'Impressions', 'Spend', 'Conversions']), $rows);
    }

    private function reportMetaAds(string $report, int $days): array
    {
        $query = [
            'time_range' => json_encode(['since' => date('Y-m-d', strtotime('-' . $days . ' days')), 'until' => date('Y-m-d')]),
            'fields'     => 'spend,impressions,clicks',
            'limit'      => 100,
        ];
        if ($report === 'campaigns') {
            $query['level']  = 'campaign';
            $query['fields'] = 'campaign_name,spend,impressions,clicks';
            $query['limit']  = 15;
        } elseif ($report === 'daily') {
            $query['time_increment'] = 1;
        } else {
            $query['breakdowns'] = 'publisher_platform';
        }
        $client   = Services::curlrequest(['timeout' => 30, 'http_errors' => false], null, null, false);
        $response = $client->request('GET', self::GRAPH . '/act_' . $this->value('meta_ads', 'ad_account_id') . '/insights', [
            'headers' => ['Authorization' => 'Bearer ' . $this->value('meta_ads', 'access_token'), 'Accept' => 'application/json'],
            'query'   => $query,
        ]);
        $status = $response->getStatusCode();
        $body   = json_decode((string) $response->getBody(), true);
        if ($status !== 200 || ! is_array($body)) {
            log_message('error', 'BigDaddy Meta Ads report HTTP {code}', ['code' => $status]);

            return ['ok' => false, 'status' => 502, 'message' => 'Meta did not accept the token or ad account. Check both.'];
        }
        $keys = ['campaigns' => 'campaign_name', 'daily' => 'date_start', 'placements' => 'publisher_platform'];
        $rows = [];
        foreach (($body['data'] ?? []) as $row) {
            $rows[] = [(string) ($row[$keys[$report]] ?? ''), number_format((float) ($row['spend'] ?? 0), 2), number_format((float) ($row['clicks'] ?? 0), 0), number_format((float) ($row['impressions'] ?? 0), 0)];
        }
        $labels = ['campaigns' => 'Campaign', 'daily' => 'Date', 'placements' => 'Placement'];

        return $this->reportTable([$labels[$report], 'Spend', 'Clicks', 'Impressions'], $rows);
    }

    /** GA accounts and properties the service account can see. data.accounts: name, properties[name, property_id]. */
    public function ga4Accounts(bool $fresh = false): array
    {
        if (! $this->isConfigured('google')) {
            return ['ok' => false, 'status' => 422, 'message' => 'Save the Google service account first.'];
        }

        $cache_key = 'bigdaddy_ga4_accounts';
        if (! $fresh) {
            $cached = cache($cache_key);
            if (is_array($cached)) {
                return $cached;
            }
        }

        try {
            $token = $this->googleToken('https://www.googleapis.com/auth/analytics.readonly');
            if (! $token['ok']) {
                return $token;
            }
            $client   = Services::curlrequest(['timeout' => 30, 'http_errors' => false], null, null, false);
            $response = $client->request('GET', 'https://analyticsadmin.googleapis.com/v1beta/accountSummaries?pageSize=200', [
                'headers' => ['Authorization' => 'Bearer ' . $token['data']['token'], 'Accept' => 'application/json'],
            ]);
            $status = $response->getStatusCode();
            $body   = json_decode((string) $response->getBody(), true);
        } catch (Throwable $e) {
            log_message('error', 'BigDaddyService::ga4Accounts failed: {class}', ['class' => get_class($e)]);

            return ['ok' => false, 'status' => 502, 'message' => 'Could not reach Google. Try again.'];
        }
        if ($status !== 200 || ! is_array($body)) {
            log_message('error', 'BigDaddy GA4 accounts HTTP {code}', ['code' => $status]);
            if ($status === 403 || $status === 401) {
                return ['ok' => false, 'status' => 403, 'message' => 'Google refused. Turn on the Google Analytics Admin API in the Google Cloud project.'];
            }

            return ['ok' => false, 'status' => 502, 'message' => 'Google returned an error (HTTP ' . $status . ').'];
        }
        $accounts = [];
        foreach (($body['accountSummaries'] ?? []) as $row) {
            $properties = [];
            foreach (($row['propertySummaries'] ?? []) as $property) {
                $properties[] = [
                    'name'        => (string) ($property['displayName'] ?? ''),
                    'property_id' => preg_replace('/\\D+/', '', (string) ($property['property'] ?? '')) ?? '',
                ];
            }
            $accounts[] = ['name' => (string) ($row['displayName'] ?? ''), 'properties' => $properties];
        }
        $result = ['ok' => true, 'status' => 200, 'message' => count($accounts) . ' accounts.', 'data' => ['accounts' => $accounts]];
        cache()->save($cache_key, $result, 300);

        return $result;
    }

    /** Web data streams (websites) of the saved GA4 property, with their Measurement IDs. data.streams: name, url, measurement_id. */
    public function ga4Streams(bool $fresh = false, string $propertyId = ''): array
    {
        if ($propertyId === '') {
            $propertyId = $this->value('ga4', 'property_id');
        }
        if (! $this->isConfigured('google') || preg_match('/^\d{1,20}$/', $propertyId) !== 1) {
            return ['ok' => false, 'status' => 422, 'message' => 'Save the Google service account and the GA4 property first.'];
        }

        $cache_key = 'bigdaddy_ga4_streams_' . md5($propertyId);
        if (! $fresh) {
            $cached = cache($cache_key);
            if (is_array($cached)) {
                return $cached;
            }
        }

        try {
            $token = $this->googleToken('https://www.googleapis.com/auth/analytics.readonly');
            if (! $token['ok']) {
                return $token;
            }
            $client   = Services::curlrequest(['timeout' => 30, 'http_errors' => false], null, null, false);
            $response = $client->request('GET', 'https://analyticsadmin.googleapis.com/v1beta/properties/' . $propertyId . '/dataStreams', [
                'headers' => ['Authorization' => 'Bearer ' . $token['data']['token'], 'Accept' => 'application/json'],
            ]);
            $status = $response->getStatusCode();
            $body   = json_decode((string) $response->getBody(), true);
        } catch (Throwable $e) {
            log_message('error', 'BigDaddyService::ga4Streams failed: {class}', ['class' => get_class($e)]);

            return ['ok' => false, 'status' => 502, 'message' => 'Could not reach Google. Try again.'];
        }
        if ($status !== 200 || ! is_array($body)) {
            log_message('error', 'BigDaddy GA4 streams HTTP {code}', ['code' => $status]);
            if ($status === 403 || $status === 401) {
                return ['ok' => false, 'status' => 403, 'message' => 'Google refused. Turn on the Google Analytics Admin API and keep the service account as a user on the property.'];
            }

            return ['ok' => false, 'status' => 502, 'message' => 'Google returned an error (HTTP ' . $status . ').'];
        }
        $streams = [];
        foreach (($body['dataStreams'] ?? []) as $row) {
            if (($row['type'] ?? '') !== 'WEB_DATA_STREAM') {
                continue;
            }
            $streams[] = [
                'name'           => (string) ($row['displayName'] ?? ''),
                'url'            => (string) ($row['webStreamData']['defaultUri'] ?? ''),
                'measurement_id' => (string) ($row['webStreamData']['measurementId'] ?? ''),
            ];
        }

        $result = ['ok' => true, 'status' => 200, 'message' => count($streams) . ' websites.', 'data' => ['streams' => $streams]];
        cache()->save($cache_key, $result, 300);

        return $result;
    }

    /** Add a website (web data stream) to the saved GA4 property. Needs Editor access for the service account. */
    public function ga4AddStream(string $name, string $url): array
    {
        $name = trim($name);
        $url  = trim($url);
        if ($name === '' || strlen($name) > 100) {
            return ['ok' => false, 'status' => 422, 'message' => 'Website name is required (up to 100 characters).'];
        }
        if (strlen($url) > 200 || preg_match('#^https?://[A-Za-z0-9.-]+\.[A-Za-z]{2,}(/[^\s]*)?$#', $url) !== 1) {
            return ['ok' => false, 'status' => 422, 'message' => 'Enter the website address like https://www.example.com'];
        }
        if (! $this->isConfigured('ga4') || ! $this->isConfigured('google')) {
            return ['ok' => false, 'status' => 422, 'message' => 'Save the Google service account and the GA4 property first.'];
        }

        $existing = $this->ga4Streams(true);
        if (! $existing['ok']) {
            return $existing;
        }
        foreach ($existing['data']['streams'] as $stream) {
            if (rtrim(strtolower($stream['url']), '/') === rtrim(strtolower($url), '/')) {
                return ['ok' => false, 'status' => 422, 'message' => 'This website is already added. Copy its tracking code from the list.'];
            }
        }

        try {
            $token = $this->googleToken('https://www.googleapis.com/auth/analytics.edit');
            if (! $token['ok']) {
                return $token;
            }
            [$status, $body] = $this->googlePost(
                'https://analyticsadmin.googleapis.com/v1beta/properties/' . $this->value('ga4', 'property_id') . '/dataStreams',
                $token['data']['token'],
                ['type' => 'WEB_DATA_STREAM', 'displayName' => $name, 'webStreamData' => ['defaultUri' => $url]]
            );
        } catch (Throwable $e) {
            log_message('error', 'BigDaddyService::ga4AddStream failed: {class}', ['class' => get_class($e)]);

            return ['ok' => false, 'status' => 502, 'message' => 'Could not reach Google. Try again.'];
        }
        if ($status !== 200) {
            if ($status === 403 || $status === 401) {
                return ['ok' => false, 'status' => 403, 'message' => 'Google refused. Give the service account Editor access on the GA4 property and turn on the Google Analytics Admin API.'];
            }

            return ['ok' => false, 'status' => 422, 'message' => 'Google did not accept this website (HTTP ' . $status . ').'];
        }

        cache()->delete('bigdaddy_ga4_streams_' . md5($this->value('ga4', 'property_id')));

        return ['ok' => true, 'status' => 200, 'message' => 'Website added. Copy its tracking code below and put it on the site.', 'data' => ['measurement_id' => (string) ($body['webStreamData']['measurementId'] ?? '')]];
    }

    /** GA4 totals for the period: one row per number (users, sessions, engagement, key events and so on). */
    private function reportGa4Totals(int $days): array
    {
        $token = $this->googleToken('https://www.googleapis.com/auth/analytics.readonly');
        if (! $token['ok']) {
            return $token;
        }
        $metrics = ['activeUsers', 'newUsers', 'sessions', 'engagedSessions', 'engagementRate', 'averageSessionDuration', 'screenPageViews', 'eventCount', 'keyEvents'];
        $request = [];
        foreach ($metrics as $metric) {
            $request[] = ['name' => $metric];
        }
        [$status, $body] = $this->googlePost(
            'https://analyticsdata.googleapis.com/v1beta/properties/' . $this->value('ga4', 'property_id') . ':runReport',
            $token['data']['token'],
            ['dateRanges' => [['startDate' => $days . 'daysAgo', 'endDate' => 'today']], 'metrics' => $request]
        );
        if ($status === 400) {
            return ['ok' => false, 'status' => 422, 'message' => 'Google did not accept this report. Check the property ID, or try another report.'];
        }
        if ($status !== 200) {
            return $this->googleError($status);
        }
        $values = $body['rows'][0]['metricValues'] ?? [];
        $labels = ['Users', 'New users', 'Sessions', 'Engaged sessions', 'Engagement rate', 'Average session time', 'Page views', 'Events', 'Key events'];
        $rows   = [];
        foreach ($metrics as $i => $metric) {
            $value = (float) ($values[$i]['value'] ?? 0);
            if ($metric === 'engagementRate') {
                $text = number_format($value * 100, 1) . '%';
            } elseif ($metric === 'averageSessionDuration') {
                $text = floor($value / 60) . 'm ' . str_pad((string) ((int) $value % 60), 2, '0', STR_PAD_LEFT) . 's';
            } else {
                $text = number_format($value, 0);
            }
            $rows[] = [$labels[$i], $text];
        }

        return $this->reportTable(['Number', 'Value'], $rows);
    }

    /** GA4 report table: sources, campaigns, pages, countries or devices. */
    private function reportGa4(string $report, int $days): array
    {
        if ($report === 'totals') {
            return $this->reportGa4Totals($days);
        }
        $dimensions = [
            'daily'     => ['date', 'Date'],
            'sources'   => ['sessionSourceMedium', 'Source / medium'],
            'campaigns' => ['sessionCampaignName', 'Campaign'],
            'pages'     => ['pagePath', 'Page'],
            'countries' => ['country', 'Country'],
            'devices'   => ['deviceCategory', 'Device'],
        ];
        if (! isset($dimensions[$report])) {
            return ['ok' => false, 'status' => 422, 'message' => 'Unknown report.'];
        }
        if (! in_array($days, [7, 14, 30, 90], true)) {
            $days = 7;
        }
        if (! $this->isConfigured('ga4') || ! $this->isConfigured('google')) {
            return ['ok' => false, 'status' => 422, 'message' => 'Save the Google service account and the GA4 property first.'];
        }

        try {
            $token = $this->googleToken('https://www.googleapis.com/auth/analytics.readonly');
            if (! $token['ok']) {
                return $token;
            }
            [$status, $body] = $this->googlePost(
                'https://analyticsdata.googleapis.com/v1beta/properties/' . $this->value('ga4', 'property_id') . ':runReport',
                $token['data']['token'],
                [
                    'dateRanges' => [['startDate' => $days . 'daysAgo', 'endDate' => 'today']],
                    'dimensions' => [['name' => $dimensions[$report][0]]],
                    'metrics'    => [['name' => 'activeUsers'], ['name' => 'sessions'], ['name' => 'keyEvents']],
                    'orderBys'   => $report === 'daily' ? [['dimension' => ['dimensionName' => 'date'], 'desc' => true]] : [['metric' => ['metricName' => 'sessions'], 'desc' => true]],
                    'limit'      => $report === 'daily' ? 100 : 15,
                ]
            );
        } catch (Throwable $e) {
            log_message('error', 'BigDaddyService::ga4Report failed: {class}', ['class' => get_class($e)]);

            return ['ok' => false, 'status' => 502, 'message' => 'Could not reach Google. Try again.'];
        }
        if ($status === 400) {
            return ['ok' => false, 'status' => 422, 'message' => 'Google did not accept this report. Check the property ID, or try another report.'];
        }
        if ($status !== 200) {
            return $this->googleError($status);
        }
        $rows = [];
        foreach (($body['rows'] ?? []) as $row) {
            $first = (string) ($row['dimensionValues'][0]['value'] ?? '');
            if ($report === 'daily' && strlen($first) === 8) {
                $first = substr($first, 0, 4) . '-' . substr($first, 4, 2) . '-' . substr($first, 6, 2);
            }
            $rows[] = [
                $first,
                number_format((float) ($row['metricValues'][0]['value'] ?? 0), 0),
                number_format((float) ($row['metricValues'][1]['value'] ?? 0), 0),
                number_format((float) ($row['metricValues'][2]['value'] ?? 0), 0),
            ];
        }

        return ['ok' => true, 'status' => 200, 'message' => count($rows) . ' rows.', 'data' => ['columns' => [$dimensions[$report][1], 'Users', 'Sessions', 'Key events'], 'rows' => $rows]];
    }

    private function testSearchConsole(int $days): array
    {
        $token = $this->googleToken('https://www.googleapis.com/auth/webmasters.readonly');
        if (! $token['ok']) {
            return $token;
        }
        [$status, $body] = $this->googlePost(
            'https://searchconsole.googleapis.com/webmasters/v3/sites/' . rawurlencode($this->value('gsc', 'site_url')) . '/searchAnalytics/query',
            $token['data']['token'],
            ['startDate' => date('Y-m-d', strtotime('-' . $days . ' days')), 'endDate' => date('Y-m-d', strtotime('-1 day'))]
        );
        if ($status !== 200) {
            return $this->googleError($status);
        }
        $clicks      = (int) ($body['rows'][0]['clicks'] ?? 0);
        $impressions = (int) ($body['rows'][0]['impressions'] ?? 0);

        return ['ok' => true, 'status' => 200, 'message' => 'Search Console connected. Last ' . $days . ' days: ' . $clicks . ' clicks, ' . $impressions . ' impressions.', 'data' => ['days' => $days, 'clicks' => $clicks, 'impressions' => $impressions, 'tiles' => self::tiles([['Clicks', $clicks, 'int'], ['Impressions', $impressions, 'int']])]];
    }

    private function testGoogleAds(int $days): array
    {
        $token = $this->googleToken('https://www.googleapis.com/auth/adwords');
        if (! $token['ok']) {
            return $token;
        }
        $version = $this->value('gads', 'api_version');
        if ($version === '') {
            $version = 'v20';
        }
        $headers = ['developer-token' => $this->value('gads', 'developer_token')];
        $login   = $this->value('gads', 'login_customer_id');
        if ($login !== '') {
            $headers['login-customer-id'] = $login;
        }
        [$status, $body] = $this->googlePost(
            'https://googleads.googleapis.com/' . $version . '/customers/' . $this->value('gads', 'customer_id') . '/googleAds:search',
            $token['data']['token'],
            ['query' => "SELECT metrics.clicks, metrics.impressions, metrics.cost_micros FROM customer WHERE segments.date BETWEEN '" . date('Y-m-d', strtotime('-' . $days . ' days')) . "' AND '" . date('Y-m-d') . "'"],
            $headers
        );
        if ($status !== 200) {
            return $this->googleError($status);
        }
        $clicks = 0;
        $micros = 0;
        foreach (($body['results'] ?? []) as $row) {
            $clicks += (int) ($row['metrics']['clicks'] ?? 0);
            $micros += (int) ($row['metrics']['costMicros'] ?? 0);
        }

        return ['ok' => true, 'status' => 200, 'message' => 'Google Ads connected. Last ' . $days . ' days: ' . $clicks . ' clicks, spend ' . number_format($micros / 1000000, 2) . '.', 'data' => ['days' => $days, 'clicks' => $clicks, 'spend' => $micros / 1000000, 'tiles' => self::tiles([['Spend', $micros / 1000000, 'money'], ['Clicks', $clicks, 'int']])]];
    }

    private function testMetaAds(int $days): array
    {
        $client   = Services::curlrequest(['timeout' => 30, 'http_errors' => false], null, null, false);
        $response = $client->request('GET', self::GRAPH . '/act_' . $this->value('meta_ads', 'ad_account_id') . '/insights', [
            'headers' => ['Authorization' => 'Bearer ' . $this->value('meta_ads', 'access_token'), 'Accept' => 'application/json'],
            'query'   => ['time_range' => json_encode(['since' => date('Y-m-d', strtotime('-' . $days . ' days')), 'until' => date('Y-m-d')]), 'fields' => 'spend,impressions,clicks'],
        ]);
        $status = $response->getStatusCode();
        $body   = json_decode((string) $response->getBody(), true);
        if ($status !== 200 || ! is_array($body)) {
            log_message('error', 'BigDaddy Meta Ads HTTP {code}', ['code' => $status]);

            return ['ok' => false, 'status' => 502, 'message' => 'Meta did not accept the token or ad account. Check both.'];
        }
        $row    = $body['data'][0] ?? [];
        $clicks = (int) ($row['clicks'] ?? 0);
        $spend  = (float) ($row['spend'] ?? 0);

        return ['ok' => true, 'status' => 200, 'message' => 'Meta Ads connected. Last ' . $days . ' days: ' . $clicks . ' clicks, spend ' . number_format($spend, 2) . '.', 'data' => ['days' => $days, 'clicks' => $clicks, 'spend' => $spend, 'tiles' => self::tiles([['Spend', $spend, 'money'], ['Clicks', $clicks, 'int']])]];
    }
}
