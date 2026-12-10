<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\ElintOmCustomerSyncService;
use App\Libraries\MasterTenantRepository;
use App\Libraries\TenantConnection;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Opens Outreach from the ElintOm LMS menu without a second login.
 * ElintOm sends its own URL, the user email, a time and a nonce, signed with the Outreach Sign-in Secret
 * that is saved in Settings > ElintOm POS. The client is the one whose saved ElintOm domain URL matches.
 */
class ElintOmSso extends Auth
{
    protected int $tokenLifetime = 120;

    public function open(): ResponseInterface
    {
        $elintom_url = $this->normalizeUrl((string) $this->request->getPost('u'));
        $email       = strtolower(trim((string) $this->request->getPost('e')));
        $time        = (int) $this->request->getPost('t');
        $nonce       = trim((string) $this->request->getPost('n'));
        $signature   = trim((string) $this->request->getPost('s'));

        if ($elintom_url === '' || $email === '' || $time <= 0 || $nonce === '' || $signature === '') {
            return $this->showError('Invalid Outreach link.', 400);
        }

        if (! self::isFresh($time, $this->tokenLifetime) || preg_match('/^[a-f0-9]{32}$/', $nonce) !== 1 || preg_match('/^[a-f0-9]{64}$/', $signature) !== 1) {
            log_message('warning', 'ElintOm SSO rejected (old or malformed link) from {ip}', ['ip' => $this->request->getIPAddress()]);

            return $this->showError('Outreach link expired. Open Outreach again from ElintOm.', 403);
        }

        $private_key = $this->connectTenantByElintOmUrl($elintom_url);
        if ($private_key === null) {
            return $this->showError('Outreach account not found for this ElintOm URL.', 404);
        }

        if (! hash_equals(self::signLink($elintom_url, $email, $time, $nonce, $private_key), $signature)) {
            log_message('warning', 'ElintOm SSO bad signature for client {key} from {ip}', ['key' => (string) \App\Libraries\TenantContext::get(), 'ip' => $this->request->getIPAddress()]);

            return $this->showError('Outreach link could not be verified.', 403);
        }
        // Creating the file with mode "x" fails when it exists, so only one request can use a link.
        $nonce_file = WRITEPATH . 'cache/elintom_sso_' . $nonce;
        $nonce_handle = is_dir(WRITEPATH . 'cache') ? @fopen($nonce_file, 'x') : false;
        if ($nonce_handle === false) {
            return $this->showError('Outreach link was already used. Open Outreach again from ElintOm.', 403);
        }
        fclose($nonce_handle);
        foreach (glob(WRITEPATH . 'cache/elintom_sso_*') ?: [] as $old_file) {
            if (filemtime($old_file) < time() - $this->tokenLifetime * 2) {
                @unlink($old_file);
            }
        }

        $user = model(UserModel::class)->findByEmail($email);
        if ($user === null) {
            $user = $this->createAgentUser($email);
        }
        if ($user === null) {
            return $this->showError('Could not create an Outreach user for ' . $email . '.', 500);
        }
        $role = model(\App\Models\RoleModel::class)->find((int) ($user['role_id'] ?? 0));
        if (($role['slug'] ?? '') !== 'agent') {
            return $this->showError('This Outreach user has more than agent access. Sign in to Outreach directly.', 403);
        }
        if (($user['status'] ?? '') !== 'active') {
            return $this->showError('Your Outreach account is inactive. Contact an administrator.', 403);
        }

        if (! $this->isEmailVerified($user)) {
            return $this->showError('Verify your Outreach email before signing in.', 403);
        }
        if (\App\Libraries\TotpService::enabled($user)) {
            return $this->showError('Two-factor login is on for this Outreach user. Sign in to Outreach directly.', 403);
        }

        $this->establishSession($user, \App\Libraries\TenantContext::get());
        log_activity('login', 'auth', 'Signed in from ElintOm (Outreach menu)', ['email' => $email], (int) $user['id']);

        return redirect()->to(site_url(landing_path() ?? 'dashboard'));
    }

    /**
     * Finds the client whose saved ElintOm domain URL equals the given one, connects to that client
     * and returns its saved Outreach sign-in secret. Null when no client matches.
     */
    protected function connectTenantByElintOmUrl(string $elintom_url): ?string
    {
        $connection = new TenantConnection();

        // Client already bound by the request host (legacy subdomain install).
        $private_key = $this->privateKeyIfUrlMatches($elintom_url);
        if ($private_key !== null) {
            return $private_key;
        }

        if (! MasterTenantRepository::masterConfigured()) {
            return null;
        }
        foreach ((new MasterTenantRepository())->listActiveTenants() as $tenant) {
            $tenant_key = (string) ($tenant['key'] ?? '');
            if ($tenant_key === '' || ! $connection->apply($tenant_key, 'elintom_sso')) {
                continue;
            }
            $private_key = $this->privateKeyIfUrlMatches($elintom_url);
            if ($private_key !== null) {
                return $private_key;
            }
        }

        return null;
    }

    protected function privateKeyIfUrlMatches(string $elintom_url): ?string
    {
        try {
            $config = (new ElintOmCustomerSyncService())->getConfig();
        } catch (\Throwable $e) {
            return null;
        }
        if (! $config['enabled'] || $config['sso_secret'] === '' || $this->normalizeUrl($config['base_url']) !== $elintom_url) {
            return null;
        }

        return $config['sso_secret'];
    }

    /** Lower case, no scheme, no "www.", no trailing slash: http://Localhost/ElintOm/ = localhost/elintom */
    protected function normalizeUrl(string $url): string
    {
        $url = strtolower(trim($url));
        $url = preg_replace('#^https?://#', '', $url);
        $url = preg_replace('#^www\.#', '', (string) $url);

        return rtrim((string) $url, '/');
    }

    /** First SSO sign-in of an ElintOm user: a new Outreach user with the lowest role (agent), email already verified by ElintOm. */
    protected function createAgentUser(string $email): ?array
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        $role = model(\App\Models\RoleModel::class)->findBySlug('agent');
        if ($role === null) {
            return null;
        }

        $users   = model(UserModel::class);
        $user_id = $users->insert([
            'name'              => ucfirst(explode('@', $email)[0]),
            'email'             => $email,
            'password'          => bin2hex(random_bytes(16)),
            'role_id'           => (int) $role['id'],
            'status'            => 'active',
            'email_verified_at' => date('Y-m-d H:i:s'),
        ]);
        if (! $user_id) {
            return null;
        }
        log_activity('create', 'users', 'Outreach user created from ElintOm sign-in', ['email' => $email], (int) $user_id);

        return $users->find((int) $user_id);
    }

    /** Signature the ElintOm side must send: HMAC SHA-256 over a purpose word, URL, email, time and nonce. */
    public static function signLink(string $elintom_url, string $email, int $time, string $nonce, string $secret): string
    {
        return hash_hmac('sha256', 'outreach-sso|' . $elintom_url . '|' . $email . '|' . $time . '|' . $nonce, $secret);
    }

    public static function isFresh(int $time, int $lifetime, ?int $now = null): bool
    {
        return abs(($now ?? time()) - $time) <= $lifetime;
    }

    protected function showError(string $message, int $status): ResponseInterface
    {
        return render_app_error(['message' => $message], $status);
    }
}
