<?php

namespace App\Filters;

use App\Libraries\JwtService;
use App\Models\ApiTokenModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * REST API Authentication Filter.
 * Supports:
 * 1. Permanent external developer API Keys (via X-API-Key header or Bearer token) matched against api_tokens table.
 * 2. Short-lived JWT Bearer tokens for authenticated frontend clients.
 */
class ApiAuthFilter implements FilterInterface
{
    /**
     * API key that authenticated the current request; static because CI may build separate
     * filter instances for before() and after().
     *
     * @var array{token_id: int, token_name: string, user_id: int}|null
     */
    private static ?array $apiKeyCaller = null;

    /**
     * Why a token was refused, by its shape only (never echoes the token): a login token, one of our own
     * API keys, or something else pasted into the key field (most often the WhatsApp provider's key).
     */
    public static function invalidTokenMessage(string $rawToken): string
    {
        $rawToken = trim($rawToken);
        if (str_starts_with($rawToken, 'sc_live_')) {
            return 'API key not recognised: it was deleted, has expired, or belongs to another workspace. Create a new key under Developer REST API & Secret Keys.';
        }
        if (substr_count($rawToken, '.') === 2) {
            return 'Invalid or expired API token / JWT.';
        }

        return 'This is not an API key of this app. Use a key created under Developer REST API & Secret Keys (it starts with "sc_live_"); the WhatsApp provider key does not work here.';
    }

    public function before(RequestInterface $request, $arguments = null)
    {
        self::$apiKeyCaller = null;
        \App\Models\ApiRequestLogModel::$capture = false; // a flag left over from an earlier request must not leak into this one
        \App\Models\ApiRequestLogModel::$changes = [];

        // The router decodes the path once more and trims spaces, so it could run another endpoint than the one
        // the permission checks below see (l%2561unch, launch%20). Such a path is refused.
        $path = (string) $request->getUri()->getPath();
        if (preg_match('/%[0-9A-Fa-f]{2}/', $path) === 1 || trim($path, '/') !== trim($path, "/ \t\r\n\0\x0B")) {
            return service('response')
                ->setStatusCode(400)
                ->setJSON(['status' => 'error', 'success' => false, 'message' => 'Invalid characters in the URL.']);
        }

        if (str_ends_with((string) $request->getUri()->getPath(), 'api/v1/mcp')) {
            // URL-based MCP clients follow this hint to OAuth when they get a 401 (removed again on success in after()).
            service('response')->setHeader('WWW-Authenticate', 'Bearer resource_metadata="' . site_url('.well-known/oauth-protected-resource') . '"');
        }

        // Multi-tenant resolution:
        // 1. If session tenant exists (e.g. testing from browser API docs console)
        \App\Libraries\TenantResolver::ensureFromSession();

        // 2. Explicit header X-Tenant-Key / X-Tenant
        $tenantHeader = trim((string) ($request->getHeaderLine('X-Tenant-Key') ?: $request->getHeaderLine('X-Tenant')));
        if ($tenantHeader === '' && str_ends_with((string) $request->getUri()->getPath(), 'api/v1/mcp')) {
            $tenantHeader = trim((string) $request->getGet('tenant')); // URL-based MCP clients cannot send headers
        }
        if ($tenantHeader !== '') {
            (new \App\Libraries\TenantConnection())->apply($tenantHeader, 'api_header');
        } elseif (\App\Libraries\MasterTenantRepository::masterConfigured() && ! \App\Libraries\TenantContext::has()) {
            $hostKey = \App\Libraries\SubdomainDatabase::detectSubdomain();
            if ($hostKey !== 'localhost' && $hostKey !== '') {
                (new \App\Libraries\TenantConnection())->apply($hostKey, 'subdomain');
            }
        }

        $apiKey = trim((string) $request->getHeaderLine('X-API-Key'));
        $header = (string) $request->getHeaderLine('Authorization');
        $bearerToken = '';

        if (preg_match('/Bearer\s+(\S+)/i', $header, $matches)) {
            $bearerToken = $matches[1];
        }

        $rawToken = $apiKey !== '' ? $apiKey : $bearerToken;

        if ($rawToken === '') {
            return service('response')
                ->setStatusCode(401)
                ->setJSON([
                    'status'  => 'error',
                    'success' => false,
                    'message' => 'Missing API authentication. Provide X-API-Key header or Authorization: Bearer token.',
                ]);
        }

        // Rate limiting: max 60 requests per minute per token & IP
        $throttler   = service('throttler');
        $throttleKey = 'api_throttle_' . md5($rawToken . '_' . $request->getIPAddress());
        if ($throttler->check($throttleKey, 60, MINUTE) === false) {
            return service('response')
                ->setStatusCode(429)
                ->setHeader('Retry-After', '60')
                ->setJSON([
                    'status'  => 'error',
                    'success' => false,
                    'message' => 'Rate limit exceeded. Maximum 60 requests per minute allowed.',
                    'data'    => [
                        'retry_after_seconds' => 60,
                        'limit_per_minute'    => 60,
                    ],
                ]);
        }

        // 1. Verify against api_tokens table (permanent external developer keys)
        $tokenModel  = model(ApiTokenModel::class);
        $apiTokenRow = $tokenModel->findValidByPlainText($rawToken);

        // If not found in currently active DB and master multi-tenant routing is active, scan active tenants
        if ($apiTokenRow === null && str_starts_with($rawToken, 'sc_live_') && \App\Libraries\MasterTenantRepository::masterConfigured()) {
            // Cross-tenant key scan is expensive: cap failed scans per IP so random keys cannot hammer every tenant DB.
            $scanFailKey = 'api_scan_fail_' . md5($request->getIPAddress());
            if ((int) cache($scanFailKey) >= 20) {
                return service('response')
                    ->setStatusCode(429)
                    ->setHeader('Retry-After', '60')
                    ->setJSON([
                        'status'  => 'error',
                        'success' => false,
                        'message' => 'Too many API key lookups. Try again in a minute.',
                    ]);
            }

            $master     = new \App\Libraries\MasterTenantRepository();
            $connection = new \App\Libraries\TenantConnection($master);
            foreach ($master->listActiveTenants() as $tenant) {
                $tKey = (string) ($tenant['key'] ?? '');
                if ($tKey !== '' && $connection->apply($tKey, 'api_token_lookup')) {
                    // Fresh (non-shared) model: a shared one stays bound to the previous tenant's connection.
                    $candidateRow = model(ApiTokenModel::class, false)->findValidByPlainText($rawToken);
                    if ($candidateRow !== null) {
                        $apiTokenRow = $candidateRow;
                        break;
                    }
                }
            }

            if ($apiTokenRow === null) {
                cache()->save($scanFailKey, (int) cache($scanFailKey) + 1, MINUTE);
            }
        }

        if ($apiTokenRow !== null) {
            // The scan above may have switched tenants; make sure the models below use the matched one.
            \CodeIgniter\Config\Factories::reset('models');
            $userId = (int) ($apiTokenRow['user_id'] ?? 0);
            $user   = model(UserModel::class)->find($userId);

            if ($user === null || ($user['status'] ?? '') !== 'active') {
                return service('response')
                    ->setStatusCode(401)
                    ->setJSON([
                        'status'  => 'error',
                        'success' => false,
                        'message' => 'API Token owner account is inactive or not found.',
                    ]);
            }

            $role        = model(RoleModel::class)->find((int) ($user['role_id'] ?? 0));
            $permissions = [];
            $roleSlug    = '';

            if ($role !== null) {
                $roleSlug    = (string) ($role['slug'] ?? '');
                $permissions = array_values(array_filter(array_map(
                    static fn (array $p): string => (string) ($p['slug'] ?? ''),
                    model(RoleModel::class)->getPermissions((int) $role['id'])
                )));

                if (in_array($roleSlug, ['super-admin', 'super_admin'], true)) {
                    $permissions = ['*'];
                }
            }

            // The key owner's role must allow this v1 endpoint, exactly like a logged-in user.
            $denied = $this->deniedPermission($request, $permissions);
            if ($denied !== null) {
                return $this->forbidden($denied);
            }

            // If token has specific abilities, enforce least-privilege scope check
            $abilities = $apiTokenRow['abilities'] ?? ['*'];
            if (! is_array($abilities)) {
                $abilities = ['*'];
            }

            $requiredAbility = $this->resolveRequiredAbility($request);
            $scoped          = ! in_array('*', $abilities, true);
            if ($scoped && $requiredAbility === '' && ! $this->isAbilityExempt($request)) {
                // Deny by default: a scoped key may only reach endpoints that map to an ability (legacy /api too).
                return service('response')
                    ->setStatusCode(403)
                    ->setJSON([
                        'status'  => 'error',
                        'success' => false,
                        'message' => 'Forbidden: This API token is not scoped for this endpoint.',
                    ]);
            }
            if ($requiredAbility !== '' && $scoped && ! in_array($requiredAbility, $abilities, true)) {
                return service('response')
                    ->setStatusCode(403)
                    ->setJSON([
                        'status'  => 'error',
                        'success' => false,
                        'message' => "Forbidden: This API token lacks the required ability [{$requiredAbility}].",
                    ]);
            }

            if (! in_array('*', $abilities, true)) {
                $permissions = array_values(array_intersect($permissions, $abilities));
            }

            session()->set([
                'api_user_id'     => $userId,
                'api_role_id'     => $user['role_id'] ?? null,
                'api_role_slug'   => $roleSlug,
                'api_permissions' => $permissions,
                'api_token_id'    => (int) $apiTokenRow['id'],
                'api_user'        => [
                    'id'      => $userId,
                    'name'    => $user['name'] ?? '',
                    'email'   => $user['email'] ?? '',
                    'role_id' => $user['role_id'] ?? null,
                    'status'  => $user['status'] ?? null,
                ],
            ]);

            self::$apiKeyCaller = [
                'token_id'   => (int) $apiTokenRow['id'],
                'token_name' => (string) ($apiTokenRow['name'] ?? ''),
                'user_id'    => $userId,
            ];
            \App\Models\ApiRequestLogModel::$capture = true;
            \App\Models\ApiRequestLogModel::$changes = [];

            return null;
        }

        // 2. Fall back to JWT validation
        $jwt     = new JwtService();
        $payload = $jwt->validate($rawToken);

        if ($payload === null) {
            return service('response')
                ->setStatusCode(401)
                ->setJSON([
                    'status'  => 'error',
                    'success' => false,
                    'message' => self::invalidTokenMessage($rawToken),
                ]);
        }

        $tenantClaim = isset($payload->tenant) ? trim((string) $payload->tenant) : '';
        // A JWT without a tenant claim must never be replayed into a workspace chosen by header/host/session
        // (same numeric user id would resolve to a different user in another tenant DB).
        if ($tenantClaim === '' && \App\Libraries\TenantContext::has()) {
            return service('response')
                ->setStatusCode(401)
                ->setJSON([
                    'status'  => 'error',
                    'success' => false,
                    'message' => 'Token is not valid for this workspace. Log in again.',
                ]);
        }
        if ($tenantClaim !== '') {
            if (! \App\Libraries\TenantResolver::ensureFromJwtClaim($tenantClaim)) {
                return service('response')
                    ->setStatusCode(503)
                    ->setJSON([
                        'status'  => 'error',
                        'success' => false,
                        'message' => 'Unable to connect to workspace.',
                    ]);
            }
        }

        $userId = (int) ($payload->uid ?? $payload->sub ?? 0);
        if ($userId <= 0) {
            return service('response')
                ->setStatusCode(401)
                ->setJSON([
                    'status'  => 'error',
                    'success' => false,
                    'message' => 'Invalid token subject.',
                ]);
        }

        \CodeIgniter\Config\Factories::reset('models');
        $user = model(UserModel::class)->find($userId);
        if ($user === null || ($user['status'] ?? '') !== 'active') {
            return service('response')
                ->setStatusCode(401)
                ->setJSON([
                    'status'  => 'error',
                    'success' => false,
                    'message' => 'User not found or inactive.',
                ]);
        }

        // A password change/reset signs out older tokens (same rule the web session uses).
        $changedAt = (int) cache(UserModel::passwordChangedCacheKey($userId));
        if ($changedAt > 0 && (int) ($payload->iat ?? 0) < $changedAt) {
            return service('response')
                ->setStatusCode(401)
                ->setJSON([
                    'status'  => 'error',
                    'success' => false,
                    'message' => 'Password was changed. Log in again.',
                ]);
        }

        $role        = model(RoleModel::class)->find((int) ($user['role_id'] ?? 0));
        $permissions = [];
        $roleSlug    = '';
        if ($role !== null) {
            $roleSlug    = (string) ($role['slug'] ?? '');
            $permissions = array_values(array_filter(array_map(
                static fn (array $p): string => (string) ($p['slug'] ?? ''),
                model(RoleModel::class)->getPermissions((int) $role['id'])
            )));
            if (in_array($roleSlug, ['super-admin', 'super_admin'], true)) {
                $permissions = ['*'];
            }
        }

        $denied = $this->deniedPermission($request, $permissions);
        if ($denied !== null) {
            return $this->forbidden($denied);
        }

        session()->set([
            'api_user_id'     => $userId,
            'api_role_id'     => $user['role_id'] ?? null,
            'api_role_slug'   => $roleSlug,
            'api_permissions' => $permissions,
            'api_user'        => [
                'id'      => $userId,
                'name'    => $user['name'] ?? '',
                'email'   => $user['email'] ?? '',
                'role_id' => $user['role_id'] ?? null,
                'status'  => $user['status'] ?? null,
            ],
        ]);

        // A call made by the platform MCP (a platform admin token acting as the client's super admin) is logged too.
        if ((string) ($payload->via ?? '') === 'platform_mcp') {
            self::$apiKeyCaller = [
                'token_id'   => 0,
                'token_name' => mb_substr('Platform MCP: ' . (string) ($payload->tn ?? ''), 0, 150),
                'user_id'    => $userId,
            ];
            \App\Models\ApiRequestLogModel::$capture = true;
            \App\Models\ApiRequestLogModel::$changes = [];
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        if ($response->getStatusCode() !== 401) {
            $response->removeHeader('WWW-Authenticate');
        }

        $caller = self::$apiKeyCaller;
        self::$apiKeyCaller = null;

        if ($caller === null) {
            return null;
        }

        // Usage logging must never break the API response.
        try {
            $started = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));
            $logModel = model(\App\Models\ApiRequestLogModel::class);
            $who      = $this->callerTrace($request, $logModel);
            $changes  = $logModel::$changes;
            $logModel::$capture = false;
            $logModel::$changes = [];
            $this->alertOnOddUse($caller, $response->getStatusCode(), $who['ip'], $logModel);
            $logModel->insert([
                'token_id'    => $caller['token_id'],
                'token_name'  => mb_substr($caller['token_name'], 0, 150),
                'user_id'     => $caller['user_id'],
                'method'      => strtoupper($request->getMethod()),
                'endpoint'    => mb_substr((string) $request->getUri()->getPath(), 0, 255),
                'action'      => $who['action'] !== '' ? mb_substr($who['action'], 0, 120) : null,
                'target'      => $who['target'] !== '' ? $who['target'] : null,
                'detail'      => $who['detail'] !== '' ? $who['detail'] : null,
                'changes'     => $changes !== [] ? mb_substr((string) json_encode($changes, JSON_UNESCAPED_UNICODE), 0, 2000) : null,
                'request_id'  => $who['rid'] !== '' ? $who['rid'] : null,
                'status_code' => $response->getStatusCode(),
                'ip_address'  => $request->getIPAddress(),
                'client_ip'   => $who['ip'],
                'user_agent'  => mb_substr($who['ua'], 0, 255),
                'duration_ms' => max(0, (int) round((microtime(true) - $started) * 1000)),
                'created_at'  => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'API request log failed: {msg}', ['msg' => $e->getMessage()]);
        }

        return null;
    }

    /**
     * Tells the admins when a key is used from an IP it never used before, or fails 10 times in a minute.
     * The first call of a brand new key is not an alert.
     *
     * @param array{token_id: int, token_name: string, user_id: int} $caller
     */
    protected function alertOnOddUse(array $caller, int $status, string $ip, \App\Models\ApiRequestLogModel $logModel): void
    {
        $cache = cache();
        $token = (int) $caller['token_id'];
        $name  = (string) $caller['token_name'];
        // Key ids repeat in every client database, so the cache keys carry the client.
        $scope = md5((string) \App\Libraries\TenantContext::get() . '|' . db_connect()->getDatabase()) . '_' . $token;

        if ($status >= 400) {
            $fail_key = 'api_fail_' . $scope;
            $fails    = (int) $cache->get($fail_key) + 1;
            $cache->save($fail_key, $fails, 60);
            if ($fails === 10) {
                $this->notifyAdmins('API key failing', 'API key "' . $name . '" had 10 failed calls in one minute (last IP ' . $ip . ').');
            }
        }

        // An internal address is a proxy, not a caller worth an alert. Platform MCP calls (token 0) have no key of their own.
        if ($token === 0 || $ip === '' || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return;
        }
        $seen_key = 'api_ip_' . $scope . '_' . md5($ip);
        if ($cache->get($seen_key)) {
            return;
        }
        $cache->save($seen_key, 1, 30 * 86400);

        // At most 3 new-IP alerts per key per day, so a caller who keeps changing IP cannot flood the admins.
        $alert_key = 'api_ip_alerts_' . $scope . '_' . date('Ymd');
        if ((int) $cache->get($alert_key) >= 3) {
            return;
        }

        $used_before = $logModel->where('token_id', $token)->countAllResults();
        $same_ip     = $used_before === 0 ? 0 : $logModel->where('token_id', $token)->groupStart()->where('client_ip', $ip)->orWhere('ip_address', $ip)->groupEnd()->countAllResults();
        if ($used_before > 0 && $same_ip === 0) {
            $cache->save($alert_key, (int) $cache->get($alert_key) + 1, 86400);
            $this->notifyAdmins('API key used from a new IP', 'API key "' . $name . '" was used from IP ' . $ip . ((string) \App\Libraries\IpLocation::lookup($ip) !== '' ? ' (' . \App\Libraries\IpLocation::lookup($ip) . ')' : '') . ' for the first time.');
        }
    }

    protected function notifyAdmins(string $title, string $message): void
    {
        $admins = db_connect()->table('users u')
            ->select('u.id')
            ->join('roles r', 'r.id = u.role_id')
            ->whereIn('r.slug', ['admin', 'super-admin'])
            ->where('u.status', 'active')
            ->limit(20)
            ->get()
            ->getResultArray();
        foreach ($admins as $admin) {
            model(\App\Models\NotificationModel::class)->push((int) $admin['id'], $title, $message, 'danger', site_url('settings'));
        }
    }

    /**
     * Who really made the call: the signed trace of the MCP endpoint (its own call to this API), else the request itself.
     *
     * @return array{ip: string, ua: string, action: string, target: string, detail: string, rid: string}
     */
    protected function callerTrace(RequestInterface $request, \App\Models\ApiRequestLogModel $logModel): array
    {
        $trace = $logModel::readTrace($request);
        if ($trace !== null) {
            return $trace;
        }

        $who = [
            'ip'     => $logModel::clientIp($request),
            'ua'     => (string) $request->getHeaderLine('User-Agent'),
            'action' => '',
            'target' => '',
            'detail' => '',
            'rid'    => '',
        ];
        $rawBody = (string) $request->getBody();
        if (strlen($rawBody) > 200000) {
            $rawBody = ''; // a large body (file upload) is not read for the log
        }
        if (strtoupper($request->getMethod()) !== 'GET' && ! str_ends_with(rtrim((string) $request->getUri()->getPath(), '/'), 'api/v1/mcp')) {
            $body          = json_decode($rawBody, true);
            $who['detail'] = $logModel::detailOf(is_array($body) ? $body : []);
        }
        if (str_ends_with(rtrim((string) $request->getUri()->getPath(), '/'), 'api/v1/mcp')) {
            $msg = json_decode($rawBody, true);
            if (is_array($msg)) {
                $who['action'] = (string) ($msg['method'] ?? '');
                if ($who['action'] === 'tools/call') {
                    $who['action'] = (string) ($msg['params']['name'] ?? 'tools/call');
                    $who['target'] = $logModel::targetOf((array) ($msg['params']['arguments'] ?? []));
                    $who['detail'] = $logModel::detailOf((array) ($msg['params']['arguments'] ?? []));
                    $who['rid']    = $logModel::requestId();
                }
            }
        }

        return $who;
    }

    protected function isV1Path(RequestInterface $request): bool
    {
        return str_contains((string) $request->getUri()->getPath(), 'api/v1/');
    }

    /** Endpoints any valid key may call regardless of scope. */
    protected function isAbilityExempt(RequestInterface $request): bool
    {
        $uri = rtrim((string) $request->getUri()->getPath(), '/');

        // The MCP endpoint itself does no work: each tool call is forwarded to its /api/v1 endpoint with the
        // same key, and the scope and role checks run there.
        return str_ends_with($uri, '/health') || str_ends_with($uri, 'api/v1/mcp') || str_ends_with($uri, 'api/auth/me');
    }

    protected function forbidden(string $slug): ResponseInterface
    {
        return service('response')
            ->setStatusCode(403)
            ->setJSON([
                'status'  => 'error',
                'success' => false,
                'message' => 'Permission denied: ' . $slug,
            ]);
    }

    /**
     * Role permission an `/api/v1` endpoint needs (null = none required). Legacy `/api` routes carry their
     * own `permission:` filters, so this only covers v1.
     */
    protected function resolveRequiredPermission(RequestInterface $request): ?string
    {
        if (! $this->isV1Path($request)) {
            return null;
        }

        // Routes also match with a trailing slash, so it is cut before any path check
        $uri    = rtrim((string) $request->getUri()->getPath(), '/');
        $method = strtoupper($request->getMethod());
        $read   = in_array($method, ['GET', 'HEAD'], true);

        if (str_contains($uri, '/team/')) {
            return 'users.view';
        }
        if (str_contains($uri, '/agent/')) {
            return 'reports.view';
        }
        if (str_contains($uri, '/inbox/')) {
            if ($read) {
                return 'chat.view';
            }
            if (str_ends_with($uri, '/assign')) {
                return 'chat.assign';
            }
            if (str_ends_with($uri, '/status')) {
                return 'chat.close';
            }

            return str_ends_with($uri, '/reply') ? 'chat.send' : 'chat.view';
        }
        if (str_contains($uri, '/lms/')) {
            return 'contacts.view';
        }
        if (str_contains($uri, '/forms')) {
            return $read ? 'contacts.view' : 'contacts.create';
        }
        if (str_contains($uri, '/contacts')) {
            if ($read) {
                return 'contacts.view';
            }

            return str_contains($uri, '/consent') ? 'contacts.edit' : 'contacts.create';
        }
        if (str_contains($uri, '/messages')) {
            return $read ? 'chat.view' : 'chat.send';
        }
        if (str_contains($uri, '/reports')) {
            return 'reports.view';
        }
        if (str_contains($uri, '/ads')) {
            if ($read) {
                if (str_ends_with($uri, '/ads/targeting')) {
                    return 'ads.audiences';
                }

                return preg_match('#/ads/(lead-forms|posts)$#', $uri) === 1 ? 'ads.create' : 'ads.view';
            }
            if (str_contains($uri, '/ads/audiences')) {
                return 'ads.audiences';
            }
            if (str_contains($uri, '/ads/rules')) {
                return 'ads.rules';
            }

            // Making and changing drafts needs ads.create; launch, pause and end need ads.activate
            return preg_match('#/ads(/builder|/\d+/(duplicate|submit))?$#', $uri) === 1 ? 'ads.create' : 'ads.activate';
        }
        if (str_contains($uri, '/campaigns')) {
            if ($read) {
                return 'campaigns.view';
            }

            return preg_match('#/campaigns/\d+/#', $uri) === 1 ? 'campaigns.start' : 'campaigns.create';
        }
        if (str_contains($uri, '/templates')) {
            return $read ? 'templates.view' : 'templates.create';
        }
        if (str_contains($uri, '/automations')) {
            if ($read) {
                return 'automations.view';
            }

            return preg_match('#/automations(/\d+/duplicate)?$#', $uri) === 1 ? 'automations.create' : 'automations.edit';
        }
        if (str_contains($uri, '/files')) {
            return $read ? 'chat.view' : 'chat.send'; // files that a message or workflow will send
        }
        if (str_contains($uri, '/knowledge-base') || str_contains($uri, '/voice/')) {
            return 'ai.use';
        }
        if (str_contains($uri, '/email/identities')) {
            return $read ? 'emails.view' : 'emails.send';
        }
        if (str_contains($uri, '/social/')) {
            return $read ? 'social.view' : 'social.create';
        }
        if (str_contains($uri, '/customer-groups')) {
            return $read ? 'contacts.view' : 'contacts.create';
        }
        if (str_contains($uri, '/attributes')) {
            return $read ? 'contacts.view' : 'contacts.edit';
        }
        if (str_contains($uri, '/quick-replies')) {
            return $read ? 'chat.view' : 'chat.send';
        }
        if (str_contains($uri, '/keywords')) {
            return $read ? 'keywords.view' : 'keywords.create';
        }

        return null; // account / health: any authenticated caller
    }

    /**
     * @param list<string> $permissions role permissions (before any API-key ability narrowing)
     *
     * @return string|null missing permission slug, or null when allowed
     */
    protected function deniedPermission(RequestInterface $request, array $permissions): ?string
    {
        $needed = $this->resolveRequiredPermission($request);
        if ($needed === null || in_array('*', $permissions, true) || in_array($needed, $permissions, true)) {
            return null;
        }

        return $needed;
    }

    /**
     * Map request endpoint and HTTP method to required token ability scope.
     */
    protected function resolveRequiredAbility(RequestInterface $request): string
    {
        // Routes also match with a trailing slash, so it is cut before any path check
        $uri    = rtrim((string) $request->getUri()->getPath(), '/');
        $method = strtoupper($request->getMethod());

        if (str_contains($uri, '/team/')) {
            return 'team:read';
        }
        if (str_contains($uri, '/agent/')) {
            return 'agent:write';
        }
        if (str_contains($uri, '/inbox/')) {
            if ($method === 'GET') {
                return 'messages:read';
            }

            return str_ends_with($uri, '/reply') ? 'messages:send' : 'inbox:manage'; // assign, status, note, read
        }
        if (str_contains($uri, 'contacts') && in_array($method, ['POST', 'PUT', 'DELETE'], true)) {
            return 'contacts:write';
        }
        if (str_contains($uri, 'contacts') && $method === 'GET') {
            return 'contacts:read';
        }
        // Legacy /api routes that send a message
        if (preg_match('#api/(messages/(text|template)|whatsapp/templates/\d+/send-test)$#', $uri) === 1 && $method === 'POST') {
            return 'messages:send';
        }
        if (str_contains($uri, 'messages/send') && $method === 'POST') {
            return 'messages:send';
        }
        if (str_contains($uri, 'messages') && $method === 'GET') {
            return 'messages:read';
        }
        if (str_contains($uri, 'templates') && $method === 'GET') {
            return 'templates:read';
        }
        if (str_contains($uri, 'templates') && $method === 'POST') {
            return 'templates:write';
        }
        if (str_contains($uri, 'reports')) {
            return 'reports:read';
        }
        if (str_contains($uri, '/ads')) {
            if ($method === 'POST' && preg_match('#/ads/\d+/launch$#', $uri) === 1) {
                return 'ads:launch'; // spends money, so a key needs this ability on its own
            }

            return $method === 'GET' ? 'ads:read' : 'ads:write';
        }
        if (str_contains($uri, 'campaigns')) {
            return $method === 'GET' ? 'campaigns:read' : 'campaigns:write';
        }
        if (str_contains($uri, 'automations/trigger') && $method === 'POST') {
            return 'automations:trigger';
        }
        if (str_contains($uri, 'automations') && $method === 'GET') {
            return 'automations:read';
        }
        if (str_contains($uri, 'automations') && $method === 'POST') {
            return 'automations:write';
        }
        if (str_contains($uri, 'email/identities')) {
            return $method === 'GET' ? 'email_identities:read' : 'email_identities:write';
        }
        if (str_contains($uri, '/files')) {
            return $method === 'GET' ? 'files:read' : 'files:write';
        }
        if (str_contains($uri, '/knowledge-base')) {
            return $method === 'GET' ? 'knowledge:read' : 'knowledge:write';
        }
        if (str_contains($uri, '/voice/')) {
            return $method === 'GET' ? 'voice:read' : 'voice:write';
        }
        if (str_contains($uri, '/social/')) {
            return $method === 'GET' ? 'social:read' : 'social:write';
        }
        if (str_contains($uri, 'account') && $method === 'GET') {
            return 'account:read';
        }
        if (str_contains($uri, '/customer-groups') || str_contains($uri, '/attributes') || str_contains($uri, '/forms')) {
            return $method === 'GET' ? 'contacts:read' : 'contacts:write';
        }
        if (str_contains($uri, '/quick-replies') || str_contains($uri, '/keywords')) {
            return $method === 'GET' ? 'workspace:read' : 'workspace:write';
        }

        return '';
    }
}
