<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\MasterTenantRepository;
use App\Libraries\PlatformMcpTokenService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Platform > AI connect (MCP): tokens for the platform MCP (/api/v1/platform/mcp), its connect settings and call log.
 * Every platform admin manages only their own tokens; a token reaches only that admin's clients.
 */
class PlatformMcpConnect extends BaseController
{
    /** Validity choices in days (0 = until revoked). */
    private const DAYS = [30, 90, 365, 0];

    public function index(): string
    {
        $adminId = $this->platformAdminId();
        $tokens  = new PlatformMcpTokenService();

        return view('platform/mcp/index', [
            'pageTitle' => 'AI connect (MCP)',
            'navActive' => 'mcp',
            'mcpUrl'    => site_url('api/v1/platform/mcp'),
            'tokens'    => $tokens->listForAdmin($adminId),
            'clients'   => (new MasterTenantRepository())->listActiveTenants($adminId),
            'log'       => $tokens->recentLog($adminId),
            'days'      => self::DAYS,
            'newToken'  => (string) session()->getFlashdata('pm_new_token'),
        ]);
    }

    /** Make a read or update token (shown once, only its hash is kept). */
    public function makeToken(): ResponseInterface
    {
        $adminId = $this->platformAdminId();
        $name    = trim((string) $this->request->getPost('name'));
        if ($name === '' || strlen($name) > 60) {
            return redirect()->to(site_url('platform/mcp'))->withInput()->with('error', 'Give the token a name (for example Claude Desktop), up to 60 characters.');
        }

        $days = (int) $this->request->getPost('days');
        if (! in_array($days, self::DAYS, true)) {
            $days = 90;
        }

        // Picked clients must be the admin's own active clients; none picked = all of them.
        $owned = [];
        foreach ((new MasterTenantRepository())->listActiveTenants($adminId) as $tenant) {
            $owned[] = strtolower((string) ($tenant['key'] ?? ''));
        }
        $picked = [];
        if ((string) $this->request->getPost('scope') === 'some') {
            foreach ((array) $this->request->getPost('clients') as $key) {
                $key = strtolower(trim((string) $key));
                if (in_array($key, $owned, true) && ! in_array($key, $picked, true)) {
                    $picked[] = $key;
                }
            }
            if ($picked === []) {
                return redirect()->to(site_url('platform/mcp'))->withInput()->with('error', 'Pick at least one client, or choose all my clients.');
            }
        }

        $mode  = (string) $this->request->getPost('mode') === 'write' ? 'write' : 'read';
        $token = (new PlatformMcpTokenService())->make($adminId, $name, $picked, $days, $mode);
        if ($token === '') {
            return redirect()->to(site_url('platform/mcp'))->withInput()->with('error', 'Could not make the token. You may have ' . PlatformMcpTokenService::MAX_PER_ADMIN . ' active tokens already; revoke one you do not use.');
        }
        log_activity('create', 'platform', 'Platform MCP token made: ' . $name, ['platform_admin_id' => $adminId, 'clients' => $picked === [] ? 'all' : $picked, 'days' => $days, 'mode' => $mode]);

        return redirect()->to(site_url('platform/mcp'))->with('pm_new_token', $token)->with('success', 'Token made. Copy it now, it is not shown again.');
    }

    public function revokeToken(): ResponseInterface
    {
        $adminId = $this->platformAdminId();
        $tokenId = (int) $this->request->getPost('id');
        if (! (new PlatformMcpTokenService())->revoke($adminId, $tokenId)) {
            return redirect()->to(site_url('platform/mcp'))->with('error', 'Token not found.');
        }
        log_activity('update', 'platform', 'Platform MCP token revoked', ['platform_admin_id' => $adminId, 'token_id' => $tokenId]);

        return redirect()->to(site_url('platform/mcp'))->with('success', 'Token revoked. The AI tool that used it can no longer connect.');
    }

    protected function platformAdminId(): int
    {
        return (int) session('platform_admin_id');
    }
}
