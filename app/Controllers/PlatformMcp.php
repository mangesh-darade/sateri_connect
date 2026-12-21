<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\BigDaddyMcpTools;
use App\Libraries\JwtService;
use App\Libraries\MasterTenantRepository;
use App\Libraries\McpToolCatalog;
use App\Libraries\PlatformMcpTokenService;
use App\Libraries\TenantConnection;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use Throwable;

/**
 * Platform MCP endpoint (JSON-RPC over HTTP): one connection for all clients of a platform admin.
 * POST /api/v1/platform/mcp with "Authorization: Bearer <pm_ token>" made on Platform > AI connect (MCP).
 * Token mode read: clients_list plus the read tools of the client MCP. Token mode write (read and update): every
 * tool except delete. Each tool has a required client argument.
 * The BigDaddy tools (bigdaddy_*, platform level, no client database) are offered too: read tokens get the read ones.
 * Only for tokens that are not limited to some clients. They keep their own optional client argument (a BigDaddy client id), not the client key.
 * A tool call is checked against the token's clients, then forwarded to that client's /api/v1 endpoint with a
 * 2 minute JWT of the client's super admin, so ApiAuthFilter and the client rules still apply.
 */
class PlatformMcp extends Controller
{
    private const PROTOCOL = '2025-03-26';

    private const VERSIONS = ['2024-11-05', '2025-03-26', '2025-06-18'];

    /** Seconds the forwarded JWT is valid. */
    private const JWT_TTL = 120;

    /** Tool calls a token may make a day, and the calls of tools that use the app's paid AI key. */
    private const DAY_CALLS = 20000;

    private const DAY_AI_CALLS = 100;

    private const AI_TOOLS = ['ads_create', 'social_create_image', 'social_suggest_captions', 'social_create_plan', 'social_plan_image'];

    /** @var array<string, mixed>|null */
    private ?array $token = null;

    /** GET: this server has no event stream; the spec allows 405. */
    public function stream(): ResponseInterface
    {
        return $this->response->setStatusCode(405)->setHeader('Allow', 'POST')->setJSON(['error' => 'Use POST.']);
    }

    public function handle(): ResponseInterface
    {
        $plain = '';
        if (preg_match('/Bearer\s+(\S+)/i', $this->request->getHeaderLine('Authorization'), $m) === 1) {
            $plain = $m[1];
        }
        $this->token = (new PlatformMcpTokenService())->use($plain);
        if ($this->token === null) {
            return $this->response->setStatusCode(401)->setHeader('WWW-Authenticate', 'Bearer resource_metadata="' . site_url('.well-known/oauth-protected-resource/api/v1/platform/mcp') . '"')->setJSON(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32001, 'message' => 'Missing, wrong, revoked or expired platform MCP token.']]);
        }
        // Each forwarded call gets a new JWT, so the API's own per-key limit never applies: limit per token here.
        $perMinute = max(1, (int) env('platform.mcpTokenRatePerMinute', 600));
        $rate      = (new PlatformMcpTokenService())->hitRate((int) $this->token['id'], $perMinute, 60);
        if (! $rate['allowed']) {
            return $this->response->setStatusCode(429)->setHeader('Retry-After', (string) $rate['retry_after'])->setJSON(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32029, 'message' => 'Rate limit: at most ' . $perMinute . ' calls a minute per token.']]);
        }

        try {
            $msg = $this->request->getJSON(true);
        } catch (Throwable $e) {
            return $this->rpcError(null, -32700, 'Parse error.');
        }
        $method = is_array($msg) ? (string) ($msg['method'] ?? '') : '';
        if ($method === '') {
            return $this->rpcError(null, -32600, 'Invalid request.');
        }
        $id = $msg['id'] ?? null;
        if ($id === null) { // notification: no reply body
            return $this->response->setStatusCode(202);
        }

        return match ($method) {
            'initialize' => $this->rpcResult($id, [
                'protocolVersion' => in_array((string) ($msg['params']['protocolVersion'] ?? ''), self::VERSIONS, true) ? (string) $msg['params']['protocolVersion'] : self::PROTOCOL,
                'capabilities'    => ['tools' => (object) []],
                'serverInfo'      => ['name' => 'sateri-platform', 'version' => '1.0.0'],
            ]),
            'ping'       => $this->rpcResult($id, (object) []),
            'tools/list' => $this->rpcResult($id, ['tools' => $this->toolList()]),
            'tools/call' => $this->callTool($id, (array) ($msg['params'] ?? [])),
            default      => $this->rpcError($id, -32601, 'Method not found.'),
        };
    }

    /** Count one more call of this token today (cache, resets each day) and return the new count. */
    private function countToday(string $bucket): int
    {
        $key   = 'platform_mcp_' . $bucket . '_' . (int) $this->token['id'] . '_' . date('Ymd');
        $count = (int) cache()->get($key) + 1;
        cache()->save($key, $count, 86400);

        return $count;
    }

    /** @return array<string, array<int, mixed>> */
    private function allowedTools(McpToolCatalog $catalog): array
    {
        return (string) ($this->token['mode'] ?? 'read') === 'write' ? $catalog->updateTools() : $catalog->readTools();
    }

    /**
     * BigDaddy tools this token may use, by name. A read token gets only the ones marked read only.
     *
     * @return array<string, array<string, mixed>>
     */
    private function bigDaddyTools(): array
    {
        $out = [];
        // BigDaddy data is platform wide and only the main platform super admin may open BigDaddy, so only that
        // admin's tokens that are not limited to some clients get these tools.
        if (! empty($this->token['client_keys']) || ! (new MasterTenantRepository())->isPrimaryPlatformAdmin((int) $this->token['platform_admin_id'])) {
            return $out;
        }
        $write = (string) ($this->token['mode'] ?? 'read') === 'write';
        foreach ((new BigDaddyMcpTools(''))->tools() as $tool) {
            if ($write || ($tool['annotations']['readOnlyHint'] ?? false) === true) {
                $props = (array) $tool['inputSchema']['properties'];
                if (isset($props['client'])) {
                    unset($props['client']);
                    $props['bigdaddy_client'] = ['type' => 'string', 'description' => 'Optional BigDaddy client id from bigdaddy_clients (not the Sateri client key). Use default for the default setup.'];
                    $tool['inputSchema']['properties'] = $props;
                }
                $out[(string) $tool['name']] = $tool;
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function toolList(): array
    {
        $catalog = new McpToolCatalog();
        $client  = ['client' => ['type' => 'string', 'description' => 'Client key from clients_list.']];

        $tools   = $catalog->toolList($this->allowedTools($catalog), $client);
        foreach ($this->bigDaddyTools() as $tool) {
            $tools[] = $tool;
        }
        array_unshift($tools, [
            'name'        => 'clients_list',
            'description' => 'List the clients this token can reach (key and name). Call this first; every other tool needs a client key.',
            'inputSchema' => ['type' => 'object', 'properties' => (object) []],
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
        ]);

        return $tools;
    }

    /** @param array<string, mixed> $params */
    private function callTool(mixed $id, array $params): ResponseInterface
    {
        $name    = (string) ($params['name'] ?? '');
        $args    = (array) ($params['arguments'] ?? []);
        $service = new PlatformMcpTokenService();
        $ip      = \App\Models\ApiRequestLogModel::clientIp($this->request);

        if ($name === 'clients_list') {
            $service->log($this->token, '', $name, 200, $ip);

            return $this->toolText($id, true, (string) json_encode(['status' => 'success', 'data' => $service->clientsFor($this->token)]));
        }

        if ($this->countToday('calls') > self::DAY_CALLS) {
            $service->log($this->token, '', $name, 429, $ip);

            return $this->toolText($id, false, '{"status":"error","message":"Daily limit of ' . self::DAY_CALLS . ' tool calls reached for this token. Try again tomorrow."}');
        }
        if (in_array($name, self::AI_TOOLS, true) && $this->countToday('ai') > self::DAY_AI_CALLS) {
            $service->log($this->token, '', $name, 429, $ip);

            return $this->toolText($id, false, '{"status":"error","message":"Daily limit of ' . self::DAY_AI_CALLS . ' AI tool calls reached for this token. Try again tomorrow."}');
        }

        if (str_starts_with($name, 'bigdaddy_')) {
            if (! isset($this->bigDaddyTools()[$name])) {
                return $this->rpcError($id, -32602, 'Unknown tool, or not allowed for this token.');
            }
            if (isset($args['bigdaddy_client'])) {
                $args['client'] = $args['bigdaddy_client'];
                unset($args['bigdaddy_client']);
            }
            $result = (new BigDaddyMcpTools('Platform MCP: ' . (string) $this->token['name']))->call($name, $args);
            $service->log($this->token, '', $name, $result !== null && $result['ok'] ? 200 : 400, $ip);
            if ($result === null) {
                return $this->rpcError($id, -32602, 'Unknown tool.');
            }

            return $this->toolText($id, $result['ok'], $result['text']);
        }

        $catalog = new McpToolCatalog();
        $tool    = $this->allowedTools($catalog)[$name] ?? null;
        if ($tool === null) {
            return $this->rpcError($id, -32602, 'Unknown tool, or not allowed for this token.');
        }

        $clientKey = strtolower(trim((string) ($args['client'] ?? '')));
        unset($args['client']);
        $allowed = false;
        foreach ($service->clientsFor($this->token) as $client) {
            if ($client['key'] === $clientKey) {
                $allowed = true;
            }
        }
        if (! $allowed) {
            $service->log($this->token, $clientKey, $name, 403, $ip);

            return $this->toolText($id, false, '{"status":"error","message":"This token cannot reach that client. Use a key from clients_list."}');
        }

        $userId = $this->clientAdminUserId($clientKey);
        if ($userId < 1) {
            $service->log($this->token, $clientKey, $name, 503, $ip);

            return $this->toolText($id, false, '{"status":"error","message":"This client has no active super admin user, or its database cannot be reached."}');
        }

        try {
            $jwt = (new JwtService())->generate($userId, [
                'tenant' => $clientKey,
                'exp'    => time() + self::JWT_TTL,
                'via'    => 'platform_mcp',
                'tn'     => mb_substr((string) $this->token['name'], 0, 80),
                'pa'     => (int) $this->token['platform_admin_id'],
            ]);
        } catch (Throwable $e) {
            log_message('error', 'PlatformMcp JWT for {client} failed: {msg}', ['client' => $clientKey, 'msg' => $e->getMessage()]);

            return $this->toolText($id, false, '{"status":"error","message":"The tool could not reach the service."}');
        }

        $headers = ['Authorization' => 'Bearer ' . $jwt, 'X-Tenant-Key' => $clientKey] + \App\Models\ApiRequestLogModel::traceHeaders([
            'ip'     => $ip,
            'ua'     => (string) $this->request->getHeaderLine('User-Agent'),
            'action' => $name,
            'target' => \App\Models\ApiRequestLogModel::targetOf($args),
            'detail' => \App\Models\ApiRequestLogModel::detailOf($args),
            'rid'    => \App\Models\ApiRequestLogModel::requestId(),
        ]);
        $result = $catalog->call($name, $tool, $args, $headers, true);
        $service->log($this->token, $clientKey, $name, $result['status'], $ip);

        return $this->toolText($id, $result['ok'], $result['body']);
    }

    /** First active super admin user of the client; calls run with that user's rights. 0 when none. */
    private function clientAdminUserId(string $clientKey): int
    {
        $connection = new TenantConnection();
        $captured   = $connection->capture();
        $userId     = 0;
        try {
            if ($connection->apply($clientKey, 'platform_mcp')) {
                $row = Database::connect()->table('users u')
                    ->select('u.id')
                    ->join('roles r', 'r.id = u.role_id')
                    ->whereIn('r.slug', ['super-admin', 'super_admin'])
                    ->where('u.status', 'active')
                    ->orderBy('u.id', 'ASC')
                    ->limit(1)
                    ->get()
                    ->getRowArray();
                $userId = (int) ($row['id'] ?? 0);
            }
        } catch (Throwable $e) {
            log_message('error', 'PlatformMcp admin user lookup for {client} failed: {msg}', ['client' => $clientKey, 'msg' => $e->getMessage()]);
        }
        $connection->restoreIfChanged($captured);

        return $userId;
    }

    private function toolText(mixed $id, bool $ok, string $text): ResponseInterface
    {
        return $this->rpcResult($id, ['isError' => ! $ok, 'content' => [['type' => 'text', 'text' => $text]]]);
    }

    private function rpcResult(mixed $id, mixed $result): ResponseInterface
    {
        return $this->response->setJSON(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
    }

    private function rpcError(mixed $id, int $code, string $message): ResponseInterface
    {
        return $this->response->setJSON(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]]);
    }
}
