<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\PlatformMcpTokenService;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Throwable;

/**
 * OAuth 2.1 (authorization code + PKCE S256) so claude.ai, ChatGPT and other URL based AI tools can connect to the
 * platform MCP without pasting a token. The person who allows the connection is a signed in platform admin, who also
 * picks the access (read only, or read, add and update). The access token is a platform MCP token (pm_...) shown on
 * Platform > AI connect (MCP), so it can be revoked alone. Stateless: the client id, the pending request and the one
 * minute code are signed tokens.
 */
class PlatformOAuth extends Controller
{
    private const REDIRECTS = [
        'https://chatgpt.com/connector',
        'https://chatgpt.com/connector_platform_oauth_redirect',
        'https://platform.openai.com/apps-manage/oauth',
        'https://claude.ai/api/mcp/auth_callback',
        'https://claude.com/api/mcp/auth_callback',
    ];

    private const CODE_TTL = 60;

    private const TOKEN_TTL = 90 * 86400;

    /** GET /.well-known/oauth-protected-resource/api/v1/platform/mcp */
    public function protectedResource(): ResponseInterface
    {
        return $this->json([
            'resource'                 => site_url('api/v1/platform/mcp'),
            'authorization_servers'    => [$this->issuer()],
            'bearer_methods_supported' => ['header'],
        ]);
    }

    /** GET /.well-known/oauth-authorization-server/platform-oauth */
    public function metadata(): ResponseInterface
    {
        return $this->json([
            'issuer'                                => $this->issuer(),
            'authorization_endpoint'                => site_url('platform/mcp/oauth/authorize'),
            'token_endpoint'                        => site_url('platform-oauth/token'),
            'registration_endpoint'                 => site_url('platform-oauth/register'),
            'response_types_supported'              => ['code'],
            'grant_types_supported'                 => ['authorization_code'],
            'code_challenge_methods_supported'      => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
        ]);
    }

    /** POST /platform-oauth/register: dynamic client registration; the client id is a signed token holding the redirect URIs. */
    public function register(): ResponseInterface
    {
        try {
            $in = $this->request->getJSON(true);
        } catch (Throwable $e) {
            $in = [];
        }
        $in   = is_array($in) ? $in : [];
        $uris = array_values(array_filter((array) ($in['redirect_uris'] ?? []), 'is_string'));
        if ($uris === [] || count($uris) > 5) {
            return $this->json(['error' => 'invalid_redirect_uri', 'error_description' => 'Send 1 to 5 redirect_uris.'], 400);
        }
        foreach ($uris as $uri) {
            if (! $this->redirectAllowed($uri)) {
                return $this->json(['error' => 'invalid_redirect_uri', 'error_description' => 'This redirect URI is not allowed.'], 400);
            }
        }
        $name = mb_substr(trim(strip_tags(is_string($in['client_name'] ?? null) ? $in['client_name'] : 'AI client')), 0, 40);
        if ($name === '') {
            $name = 'AI client';
        }

        return $this->json([
            'client_id'                  => $this->sign(['typ' => 'client', 'uris' => $uris, 'name' => $name]),
            'client_name'                => $name,
            'redirect_uris'              => $uris,
            'grant_types'                => ['authorization_code'],
            'response_types'             => ['code'],
            'token_endpoint_auth_method' => 'none',
        ], 201);
    }

    /** GET /platform/mcp/oauth/authorize: the platform sign in filter runs first, then the consent screen. */
    public function authorize(): string|ResponseInterface
    {
        $client = $this->decode((string) $this->request->getGet('client_id'), 'client');
        $uri    = (string) $this->request->getGet('redirect_uri');
        if ($client === null || ! in_array($uri, (array) $client['uris'], true)) {
            return $this->fail('This connection request is not valid.');
        }
        $challenge = (string) $this->request->getGet('code_challenge');
        if ($this->request->getGet('response_type') !== 'code' || $this->request->getGet('code_challenge_method') !== 'S256' || preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge) !== 1) {
            return $this->denyTo($uri, (string) $this->request->getGet('state'), 'invalid_request');
        }
        if ((int) session('platform_admin_id') < 1) {
            return $this->fail('Sign in as a platform admin to connect an AI tool.');
        }

        $this->response->setHeader('X-Frame-Options', 'DENY')->setHeader('Cache-Control', 'no-store');

        return view('platform/mcp/oauth_consent', [
            'client' => $client['name'],
            'host'   => (string) parse_url($uri, PHP_URL_HOST),
            'req'    => $this->sign(['typ' => 'req', 'cid' => (string) $this->request->getGet('client_id'), 'uri' => $uri, 'ch' => $challenge, 'state' => (string) $this->request->getGet('state'), 'aid' => (int) session('platform_admin_id')], 600),
        ]);
    }

    /** POST /platform/mcp/oauth/authorize: Allow or Deny. */
    public function decide(): ResponseInterface
    {
        $req = $this->decode((string) $this->request->getPost('req'), 'req');
        if ($req === null || (int) session('platform_admin_id') !== (int) $req['aid']) {
            return $this->fail('This request expired. Start the connection again.');
        }
        if ($this->request->getPost('decision') !== 'allow') {
            return $this->denyTo((string) $req['uri'], (string) $req['state'], 'access_denied');
        }

        $mode = (string) $this->request->getPost('mode') === 'write' ? 'write' : 'read';
        $code = $this->sign(['typ' => 'code', 'jti' => bin2hex(random_bytes(16)), 'cid' => $req['cid'], 'uri' => $req['uri'], 'ch' => $req['ch'], 'aid' => (int) $req['aid'], 'mode' => $mode], self::CODE_TTL);
        $name = $this->decode((string) $req['cid'], 'client')['name'] ?? '';
        log_activity('create', 'platform', 'Platform MCP AI tool allowed: ' . $name, ['platform_admin_id' => (int) $req['aid'], 'mode' => $mode]);

        return redirect()->to($this->withQuery((string) $req['uri'], ['code' => $code, 'state' => (string) $req['state']]));
    }

    /** POST /platform-oauth/token: code + PKCE verifier for an access token (a platform MCP token). */
    public function token(): ResponseInterface
    {
        $this->response->setHeader('Cache-Control', 'no-store')->setHeader('Pragma', 'no-cache');
        if ($this->request->getPost('grant_type') !== 'authorization_code') {
            return $this->json(['error' => 'unsupported_grant_type'], 400);
        }

        $code     = $this->decode((string) $this->request->getPost('code'), 'code');
        $verifier = (string) $this->request->getPost('code_verifier');
        $client   = $this->decode((string) $this->request->getPost('client_id'), 'client');
        $valid    = $code !== null && $client !== null
            && hash_equals((string) $code['cid'], (string) $this->request->getPost('client_id'))
            && hash_equals((string) $code['uri'], (string) $this->request->getPost('redirect_uri'))
            && preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier) === 1
            && hash_equals((string) $code['ch'], rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='));
        // A code works once: remember it until it would have expired anyway.
        if ($valid && cache()->get('pm_oauth_code_' . $code['jti']) !== null) {
            $valid = false;
        }
        if (! $valid) {
            return $this->json(['error' => 'invalid_grant'], 400);
        }
        cache()->save('pm_oauth_code_' . $code['jti'], 1, self::CODE_TTL * 2);

        // Signing in again from the same tool replaces its old token, so repeated sign ins do not fill the 20 token limit.
        $service   = new PlatformMcpTokenService();
        $tokenName = $client['name'] . ' (sign in)';
        foreach ($service->listForAdmin((int) $code['aid']) as $row) {
            if ($row['name'] === $tokenName && $row['revoked_at'] === null) {
                $service->revoke((int) $code['aid'], (int) $row['id']);
            }
        }
        $token = $service->make((int) $code['aid'], $tokenName, [], (int) (self::TOKEN_TTL / 86400), (string) $code['mode']);
        if ($token === '') {
            return $this->json(['error' => 'server_error'], 500);
        }

        return $this->json(['access_token' => $token, 'token_type' => 'Bearer', 'expires_in' => self::TOKEN_TTL]);
    }

    private function issuer(): string
    {
        return site_url('platform-oauth');
    }

    private function redirectAllowed(string $uri): bool
    {
        $parts = parse_url($uri);
        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['fragment'])) {
            return false;
        }
        foreach (self::REDIRECTS as $allowed) {
            // Only the ChatGPT connector callback has a changing part (its id); the others are fixed addresses.
            if ($uri === $allowed || ($allowed === 'https://chatgpt.com/connector' && str_starts_with($uri, $allowed . '/'))) {
                return true;
            }
        }

        return false;
    }

    private function key(): string
    {
        $secret = (string) config('Encryption')->key;
        if ($secret === '') {
            throw new \RuntimeException('Encryption key is not set.'); // a public constant key would let anyone forge a code
        }

        return hash('sha256', 'platform-oauth|' . $secret, true);
    }

    /** @param array<string, mixed> $claims */
    private function sign(array $claims, int $ttl = 0): string
    {
        $claims['iat'] = time();
        if ($ttl > 0) {
            $claims['exp'] = time() + $ttl;
        }

        return JWT::encode($claims, $this->key(), 'HS256');
    }

    /** @return array<string, mixed>|null */
    private function decode(string $jwt, string $type): ?array
    {
        try {
            $claims = (array) JWT::decode($jwt, new Key($this->key(), 'HS256'));
        } catch (Throwable $e) {
            return null;
        }

        return ($claims['typ'] ?? '') === $type ? json_decode((string) json_encode($claims), true) : null;
    }

    /** @param array<string, string> $query */
    private function withQuery(string $uri, array $query): string
    {
        return $uri . (str_contains($uri, '?') ? '&' : '?') . http_build_query(array_filter($query, static fn (string $value): bool => $value !== ''));
    }

    private function denyTo(string $uri, string $state, string $error): ResponseInterface
    {
        return redirect()->to($this->withQuery($uri, ['error' => $error, 'state' => $state]));
    }

    private function fail(string $message): ResponseInterface
    {
        return $this->response->setStatusCode(400)->setBody('<!doctype html><meta charset="utf-8"><title>Connection failed</title><p style="font:16px sans-serif;margin:3rem auto;max-width:28rem">' . esc($message) . '</p>');
    }

    /** @param array<string, mixed> $data */
    private function json(array $data, int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON($data);
    }
}
