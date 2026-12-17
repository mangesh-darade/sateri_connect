<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Libraries\McpToolCatalog;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Remote MCP endpoint (JSON-RPC over HTTP) for ChatGPT and other URL-based MCP clients.
 * POST /api/v1/mcp with the same API key as the REST API (Bearer token from OAuth, or X-API-Key); the route sits under apiAuth. URL-based clients add ?tenant= when the host does not identify the client. Each tool call is forwarded to the matching
 * /api/v1 endpoint with that key, so permissions, consent and tenant rules stay where they already live.
 * The stdio connectors in tools/ expose the same tools for desktop clients.
 */
class McpController extends BaseV1Controller
{
    private const PROTOCOL = '2025-03-26';

    /** Versions we can speak; the client's own choice is echoed back when it is one of these. */
    private const VERSIONS = ['2024-11-05', '2025-03-26', '2025-06-18'];

    /** GET /api/v1/mcp: this server has no event stream; the spec allows 405. */
    public function stream(): ResponseInterface
    {
        return $this->response->setStatusCode(405)->setHeader('Allow', 'POST')->setJSON(['error' => 'Use POST.']);
    }

    /** POST /api/v1/mcp */
    public function handle(): ResponseInterface
    {
        if ($this->apiKey() === '') {
            return $this->response->setStatusCode(401)->setJSON(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32001, 'message' => 'Missing API key.']]);
        }
        $msg    = $this->request->getJSON(true);
        $method = is_array($msg) ? (string) ($msg['method'] ?? '') : '';
        if ($method === '') {
            return $this->rpcError(null, -32600, 'Invalid request.');
        }
        $id = $msg['id'] ?? null;
        if ($id === null) { // notification: no reply body
            return $this->response->setStatusCode(202);
        }
        $catalog = new McpToolCatalog();

        return match ($method) {
            'initialize' => $this->rpcResult($id, [
                'protocolVersion' => in_array((string) ($msg['params']['protocolVersion'] ?? ''), self::VERSIONS, true) ? (string) $msg['params']['protocolVersion'] : self::PROTOCOL,
                'capabilities'    => ['tools' => (object) []],
                'serverInfo'      => ['name' => 'sateri-connect', 'version' => '1.0.0'],
            ]),
            'ping'       => $this->rpcResult($id, (object) []),
            'tools/list' => $this->rpcResult($id, ['tools' => $catalog->toolList($catalog->tools())]),
            'tools/call' => $this->callTool($id, (array) ($msg['params'] ?? [])),
            default      => $this->rpcError($id, -32601, 'Method not found.'),
        };
    }

    /** @param array<string, mixed> $params */
    private function callTool(mixed $id, array $params): ResponseInterface
    {
        $catalog = new McpToolCatalog();
        $name    = (string) ($params['name'] ?? '');
        $tool    = $catalog->tools()[$name] ?? null;
        if ($tool === null) {
            return $this->rpcError($id, -32602, 'Unknown tool.');
        }

        $headers = ['X-API-Key' => $this->apiKey()];
        $tenant  = trim((string) ($this->request->getHeaderLine('X-Tenant-Key') ?: $this->request->getGet('tenant')));
        if ($tenant !== '') {
            $headers['X-Tenant-Key'] = $tenant;
        }
        $headers += \App\Models\ApiRequestLogModel::traceHeaders([
            'ip'     => \App\Models\ApiRequestLogModel::clientIp($this->request),
            'ua'     => (string) $this->request->getHeaderLine('User-Agent'),
            'action' => $name,
            'target' => \App\Models\ApiRequestLogModel::targetOf((array) ($params['arguments'] ?? [])),
            'detail' => \App\Models\ApiRequestLogModel::detailOf((array) ($params['arguments'] ?? [])),
            'rid'    => \App\Models\ApiRequestLogModel::requestId(),
        ]);
        $result = $catalog->call($name, $tool, (array) ($params['arguments'] ?? []), $headers);

        return $this->rpcResult($id, ['isError' => ! $result['ok'], 'content' => [['type' => 'text', 'text' => $result['body']]]]);
    }

    private function apiKey(): string
    {
        $key = trim((string) $this->request->getHeaderLine('X-API-Key'));
        if ($key === '' && preg_match('/Bearer\s+(\S+)/i', (string) $this->request->getHeaderLine('Authorization'), $m) === 1) {
            $key = $m[1];
        }

        return $key;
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
