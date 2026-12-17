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
 * ElintOm sends its own URL, the user email, a time and a one-time token. Sateri asks that ElintOm to confirm
 * the token (Api3 action outreach_sso_verify, with the Api3 private key saved in Settings > ElintOm POS). The client is the one whose saved ElintOm domain URL matches.
 */
class ElintOmSso extends Auth
{
    protected int $tokenLifetime = 120;

    public function open(): ResponseInterface
    {
        $elintom_url = $this->normalizeUrl((string) $this->request->getPost('u'));
        $email       = strtolower(trim((string) $this->request->getPost('e')));
        $time        = (int) $this->request->getPost('t');
        $token       = trim((string) $this->request->getPost('k'));

        if ($elintom_url === '' || $email === '' || $time <= 0 || $token === '') {
            return $this->showError('Invalid Outreach link.', 400);
        }

        if (! self::isFresh($time, $this->tokenLifetime) || preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            log_message('warning', 'ElintOm SSO rejected (old or malformed link) from {ip}', ['ip' => $this->request->getIPAddress()]);

            return $this->showError('Outreach link expired. Open Outreach again from ElintOm.', 403);
        }

        // After 5 failed tries in 10 minutes an IP is stopped before any client is looked up or ElintOm is called.
        $fail_key = 'elintom_sso_fail_' . md5((string) $this->request->getIPAddress());
        if ((int) cache($fail_key) >= 5) {
            return $this->showError('Too many Outreach sign-in tries. Wait a few minutes and open Outreach again from ElintOm.', 429);
        }

        if (! $this->connectTenantByElintOmUrl($elintom_url)) {
            cache()->save($fail_key, (int) cache($fail_key) + 1, 600);

            return $this->showError('Outreach account not found for this ElintOm URL.', 404);
        }

        // ElintOm confirms the token once and deletes it, so a link cannot be used twice.
        $verified = (new ElintOmCustomerSyncService())->verifySsoToken($token, $email);
        if (! $verified['ok'] && ! empty($verified['timeout'])) {
            // A slow ElintOm is not a wrong try: it does not count towards the limit.
            return $this->showError('ElintOm is slow to answer. Open Outreach again from ElintOm.', 504);
        }
        if (! $verified['ok']) {
            cache()->save($fail_key, (int) cache($fail_key) + 1, 600);
            log_message('warning', 'ElintOm SSO not confirmed for client {key} from {ip}: {msg}', ['key' => (string) \App\Libraries\TenantContext::get(), 'ip' => $this->request->getIPAddress(), 'msg' => $verified['message']]);

            return $this->showError('Outreach link could not be verified. Open Outreach again from ElintOm.', 403);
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
        // TotpService comes with the two-factor feature; without it no user has two-factor login turned on
        if (class_exists(\App\Libraries\TotpService::class) && \App\Libraries\TotpService::enabled($user)) {
            return $this->showError('Two-factor login is on for this Outreach user. Sign in to Outreach directly.', 403);
        }

        $this->establishSession($user, \App\Libraries\TenantContext::get());
        log_activity('login', 'auth', 'Signed in from ElintOm (Outreach menu)', ['email' => $email], (int) $user['id']);

        return redirect()->to(site_url(landing_path() ?? 'dashboard'));
    }

    /**
     * Finds the client whose saved ElintOm domain URL equals the given one, connects to that client
     * and returns true. False when no client matches.
     */
    protected function connectTenantByElintOmUrl(string $elintom_url): bool
    {
        $connection = new TenantConnection();

        // Client already bound by the request host (legacy subdomain install).
        if ($this->urlMatches($elintom_url)) {
            return true;
        }

        if (! MasterTenantRepository::masterConfigured()) {
            return false;
        }
        // The client that claimed this URL is the owner: connect to it only, not to every client.
        $owner = (new MasterTenantRepository())->findElintOmOwner($elintom_url);
        if ($owner !== '' && $connection->apply($owner, 'elintom_sso') && $this->urlMatches($elintom_url)) {
            return true;
        }

        $matches = [];
        foreach ((new MasterTenantRepository())->listActiveTenants() as $tenant) {
            $tenant_key = (string) ($tenant['key'] ?? '');
            if ($tenant_key === '' || ! $connection->apply($tenant_key, 'elintom_sso')) {
                continue;
            }
            if ($this->urlMatches($elintom_url)) {
                $matches[] = $tenant_key;
            }
        }

        // Same ElintOm URL saved by two clients: do not guess, a wrong guess signs the user in to the wrong client.
        if (count($matches) !== 1) {
            if (count($matches) > 1) {
                log_message('warning', 'ElintOm SSO refused: {url} is saved by {n} clients', ['url' => $elintom_url, 'n' => count($matches)]);
            }

            return false;
        }

        return $connection->apply($matches[0], 'elintom_sso');
    }

    protected function urlMatches(string $elintom_url): bool
    {
        try {
            $config = (new ElintOmCustomerSyncService())->getConfig();
        } catch (\Throwable $e) {
            return false;
        }

        return $config['enabled'] && $config['private_key'] !== '' && $this->normalizeUrl($config['base_url']) === $elintom_url;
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

    public static function isFresh(int $time, int $lifetime, ?int $now = null): bool
    {
        return abs(($now ?? time()) - $time) <= $lifetime;
    }

    protected function showError(string $message, int $status): ResponseInterface
    {
        return render_app_error(['message' => $message], $status);
    }
}
