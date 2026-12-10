<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\ActivityLogger;
use App\Libraries\LoginThrottle;
use App\Models\PasswordResetModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Authentication: login, logout, password reset.
 */
class Auth extends BaseController
{
    protected int $maxLoginAttempts = 5;
    protected int $lockoutSeconds   = 900; // 15 minutes

    public function login(): string|ResponseInterface
    {
        if ($this->session->get('user_id')) {
            return redirect()->to(site_url(landing_path() ?? 'dashboard'));
        }
        if ($this->session->get('platform_admin_id')) {
            return redirect()->to('/platform/clients');
        }

        if (strtolower($this->request->getMethod()) === 'post') {
            return $this->attemptLogin();
        }

        // Normal email/password login. Optional: ?tenant=_platform or ?tenant={clientKey}.
        $selectedKey    = strtolower(trim((string) ($this->request->getGet('tenant') ?? '')));
        $selectedTenant = null;

        if ($selectedKey !== '' && $selectedKey !== '_email' && $selectedKey !== '_platform'
            && \App\Libraries\MasterTenantRepository::masterConfigured()) {
            $selectedTenant = (new \App\Libraries\MasterTenantRepository())->findActiveTenant($selectedKey);
            if ($selectedTenant === null) {
                return redirect()->to('/login')->with('error', 'Client not found or inactive.');
            }
        }

        return view('auth/login', [
            'pageTitle'         => 'Login',
            'csrfName'          => csrf_token(),
            'csrfToken'         => csrf_hash(),
            'selectedTenantKey' => $selectedKey,
            'selectedTenant'    => $selectedTenant,
        ]);
    }

    public function signup(): string|ResponseInterface
    {
        if ($this->session->get('user_id')) {
            return redirect()->to(site_url(landing_path() ?? 'dashboard'));
        }

        // Invite-only: accounts are created by a workspace administrator (Users → Add user).
        return redirect()->to('/login')->with(
            'warning',
            'Self sign-up is disabled. Ask your workspace administrator to create your account.'
        );
    }

    protected function attemptLogin(): ResponseInterface
    {
        $ip  = $this->request->getIPAddress() ?: 'unknown';
        $key = 'login_attempts_' . md5($ip);

        if ($this->isRateLimited($key)) {
            return redirect()->back()->withInput()->with(
                'error',
                'Too many login attempts. Please try again in 15 minutes.'
            );
        }

        $rules = [
            'email'    => 'required|valid_email',
            'password' => 'required|min_length[6]',
        ];

        if (! $this->validate($rules)) {
            $this->incrementAttempts($key);

            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $email    = (string) $this->request->getPost('email');
        $password = (string) $this->request->getPost('password');

        // Per email+IP and per-account limits, so a distributed attack still hits a cap while one
        // attacker cannot lock a real user out of their own account.
        if (LoginThrottle::blocked($email, $ip)) {
            return redirect()->back()->withInput()->with(
                'error',
                'Too many login attempts for this account. Please try again in 15 minutes or reset your password.'
            );
        }
        $postedTenant = strtolower(trim((string) $this->request->getPost('tenant_key')));
        // "_platform" is only a login-page mode. If the platform check below does not match, this is a
        // client user who landed on the platform page, so resolve the client from the email as usual.
        if ($postedTenant === '_platform') {
            $postedTenant = '';
        }

        // Platform super admin (master.platform_admins) — manages all clients.
        if (\App\Libraries\MasterTenantRepository::masterConfigured()) {
            $platformAdmin = (new \App\Libraries\MasterTenantRepository())->findPlatformAdminByEmail($email);
            if (
                is_array($platformAdmin)
                && strtolower((string) ($platformAdmin['status'] ?? '')) === 'active'
                && password_verify($password, (string) ($platformAdmin['password'] ?? ''))
            ) {
                $this->clearAttempts($key);
                $this->session->regenerate(true);
                $this->session->set([
                    'platform_admin_id'    => (int) ($platformAdmin['id'] ?? 0),
                    'platform_admin_email' => (string) ($platformAdmin['email'] ?? $email),
                    'platform_admin_name'  => (string) ($platformAdmin['name'] ?? 'Platform Super Admin'),
                    'logged_in'            => true,
                ]);
                (new ActivityLogger())->log('login', 'platform', 'Platform super admin logged in', [
                    'email' => $email,
                ]);

                return redirect()->to('/platform/clients')->with(
                    'success',
                    'Welcome, ' . ($platformAdmin['name'] ?? 'Platform Super Admin') . '!'
                );
            }
        }

        // Portal multi-client: prefer explicit client from list, else email → tenant index.
        $tenantKey = null;
        if (\App\Libraries\MasterTenantRepository::masterConfigured()) {
            $repo = new \App\Libraries\MasterTenantRepository();
            if ($postedTenant !== '') {
                if ($repo->findActiveTenant($postedTenant) === null) {
                    // Same answer as a wrong password, and counted, so tenant keys cannot be enumerated.
                    $this->incrementAttempts($key);
                    LoginThrottle::fail($email, $ip);

                    return redirect()->back()->withInput()->with('error', 'Invalid email or password.');
                }
                $tenantKey = $postedTenant;
            } else {
                $tenantKey = $repo->findTenantKeyByEmail($email);
            }

            if ($tenantKey !== null) {
                if (! (new \App\Libraries\TenantConnection())->apply($tenantKey, 'login')) {
                    return redirect()->back()->withInput()->with(
                        'error',
                        'Unable to connect to your workspace. Contact support.'
                    );
                }
            }
        }

        $users = model(UserModel::class);
        try {
            $user = $users->findByEmail($email);
        } catch (\CodeIgniter\Database\Exceptions\DatabaseException $e) {
            // Stale login index / unregistered tenant leaves us on a DB without `users`.
            log_message('warning', 'Login lookup failed for tenant {tenant}: {msg}', [
                'tenant' => (string) ($tenantKey ?? \App\Libraries\TenantContext::get() ?? ''),
                'msg'    => $e->getMessage(),
            ]);
            $user = null;
        }

        if (! LoginThrottle::verify($password, is_array($user) ? (string) ($user['password'] ?? '') : null)) {
            $this->incrementAttempts($key);
            LoginThrottle::fail($email, $ip);

            return redirect()->back()->withInput()->with('error', 'Invalid email or password.');
        }

        if (($user['status'] ?? '') !== 'active') {
            return redirect()->back()->withInput()->with('error', 'Your account is inactive. Contact an administrator.');
        }

        if (! $this->isEmailVerified($user)) {
            $this->maybeResendVerificationEmail($user);

            return redirect()->to('/resend-verification?email=' . rawurlencode($email))->with(
                'warning',
                'Verify your email before signing in. We sent you a fresh verification link if needed.'
            );
        }

        $oauthReturn = (string) $this->session->get('oauth_return');

        // Password is right but this user has two-factor login: nobody is signed in until the code is checked.
        if (\App\Libraries\TotpService::enabled($user)) {
            $this->session->set('pending_2fa', [
                'user_id'      => (int) $user['id'],
                'tenant_key'   => (string) ($tenantKey ?? \App\Libraries\TenantContext::get() ?? ''),
                'expires'      => time() + 300,
                'oauth_return' => $oauthReturn,
                'redirect'     => (string) $this->session->getFlashdata('redirect_after_login'),
            ]);

            return redirect()->to(site_url('login/2fa'));
        }

        $this->clearAttempts($key);
        LoginThrottle::clear($email, $ip);
        $this->establishSession($user, $tenantKey ?? \App\Libraries\TenantContext::get());

        $users->update((int) $user['id'], ['last_login' => date('Y-m-d H:i:s')]);

        (new ActivityLogger())->log('login', 'auth', 'User logged in', ['user_id' => $user['id']]);

        $redirect = (string) ($this->session->getFlashdata('redirect_after_login') ?: ($oauthReturn !== '' && str_starts_with($oauthReturn, site_url('oauth/authorize')) ? $oauthReturn : site_url(landing_path() ?? 'dashboard')));
        $this->session->remove('oauth_return');

        return redirect()->to($redirect)->with('success', 'Welcome back, ' . ($user['name'] ?? 'User') . '!');
    }

    /**
     * @param array<string, mixed> $user
     */
    protected function establishSession(array $user, ?string $tenantKey = null): void
    {
        \App\Libraries\PermissionDefaults::ensure();

        $roleModel   = model(RoleModel::class);
        $role        = $roleModel->find((int) ($user['role_id'] ?? 0));
        $permissions = [];

        if ($role !== null) {
            $permRows = $roleModel->getPermissions((int) $role['id']);
            $permissions = array_values(array_filter(array_map(
                static fn (array $p): string => (string) ($p['slug'] ?? ''),
                $permRows
            )));

            if (in_array($role['slug'] ?? '', ['super-admin', 'super_admin'], true)) {
                $permissions = ['*'];
            }
        }

        $tenantKey = $tenantKey ?? \App\Libraries\TenantContext::get();

        $this->session->regenerate(true);
        $sessionData = [
            'user_id'     => (int) $user['id'],
            'user_name'   => (string) ($user['name'] ?? ''),
            'user_email'  => (string) ($user['email'] ?? ''),
            'user_avatar' => $user['avatar'] ?? null,
            'role_id'     => $user['role_id'] ?? null,
            'role_name'   => $role['name'] ?? null,
            'role_slug'   => $role['slug'] ?? null,
            'permissions' => $permissions,
            'logged_in'   => true,
            'login_at'    => time(),
        ];
        if ($tenantKey !== null && $tenantKey !== '') {
            $sessionData['tenant_key'] = strtolower($tenantKey);
        }
        $this->session->set($sessionData);
    }

    protected function attemptSignup(): ResponseInterface
    {
        $rules = [
            'name'             => 'required|min_length[2]|max_length[150]',
            'email'            => 'required|valid_email|is_unique[users.email]',
            'password'         => 'required|min_length[8]',
            'password_confirm' => 'required|matches[password]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $role = $this->resolveSignupRole();
        if ($role === null) {
            return redirect()->back()->withInput()->with(
                'error',
                'Signup is not available right now. Please contact an administrator.'
            );
        }

        $users = model(UserModel::class);
        $token = bin2hex(random_bytes(32));
        $id    = $users->insert([
            'name'                    => (string) $this->request->getPost('name'),
            'email'                   => (string) $this->request->getPost('email'),
            'password'                => (string) $this->request->getPost('password'),
            'role_id'                 => (int) $role['id'],
            'status'                  => 'active',
            'email_verification_token'=> $token,
            'email_verification_sent_at' => date('Y-m-d H:i:s'),
            'email_verified_at'       => null,
        ]);

        if (! $id) {
            return redirect()->back()->withInput()->with('errors', $users->errors());
        }

        $user = $users->find((int) $id);
        if (is_array($user)) {
            $this->sendVerificationEmail($user);
        }

        (new ActivityLogger())->log('signup', 'auth', 'User self-registered', ['user_id' => $id]);

        return redirect()->to('/login')->with(
            'success',
            'Account created successfully. Please verify your email before signing in.'
        );
    }

    public function verifyEmail(string $token): ResponseInterface
    {
        $tenantKey = trim((string) $this->request->getGet('t'));
        if ($tenantKey !== '') {
            \App\Libraries\TenantResolver::ensureFromPublicKey($tenantKey);
        }

        $users = model(UserModel::class, false);
        $user  = $users->findByVerificationToken($token);

        if ($user === null) {
            return redirect()->to('/login')->with('error', 'Invalid or expired verification link.');
        }

        if (! $this->isEmailVerified($user)) {
            $users->update((int) $user['id'], [
                'email_verified_at'        => date('Y-m-d H:i:s'),
                'email_verification_token' => null,
            ]);

            (new ActivityLogger())->log('verify_email', 'auth', 'User verified email address', [
                'user_id' => $user['id'],
            ]);
        }

        return redirect()->to('/login')->with('success', 'Email verified successfully. You can now sign in.');
    }

    public function resendVerification(): string|ResponseInterface
    {
        if (strtolower($this->request->getMethod()) === 'post') {
            return $this->processResendVerification();
        }

        return view('auth/resend_verification', [
            'pageTitle' => 'Resend Verification',
            'csrfName'  => csrf_token(),
            'csrfToken' => csrf_hash(),
            'email'     => (string) ($this->request->getGet('email') ?? ''),
        ]);
    }

    public function logout(): string|ResponseInterface
    {
        $loggedIn = $this->session->get('user_id') || $this->session->get('platform_admin_id');

        // GET only confirms: cross-site links/images must not be able to sign the user out.
        if (strtolower($this->request->getMethod()) !== 'post') {
            return $loggedIn
                ? view('auth/logout_confirm', ['pageTitle' => 'Sign out'])
                : redirect()->to('/login');
        }

        if ($loggedIn) {
            (new ActivityLogger())->log('logout', 'auth', 'User logged out');
        }

        $this->session->destroy();

        return redirect()->to('/login')->with('success', 'You have been logged out.');
    }

    public function forgotPassword(): string|ResponseInterface
    {
        if (strtolower($this->request->getMethod()) === 'post') {
            return $this->sendResetLink();
        }

        return view('auth/forgot_password', [
            'pageTitle' => 'Forgot Password',
            'whatsappOtp' => (new \App\Libraries\PlatformOtpService())->isConfigured(),
            'csrfName'  => csrf_token(),
            'csrfToken' => csrf_hash(),
        ]);
    }

    protected function sendResetLink(): ResponseInterface
    {
        if (! $this->validate(['email' => 'required|valid_email'])) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $email = (string) $this->request->getPost('email');
        if ((string) $this->request->getPost('method') === 'whatsapp') {
            return $this->sendResetOtp($email);
        }
        $user  = $this->connectTenantForEmail($email) ? model(UserModel::class)->findByEmail($email) : null;

        // Always show success to avoid email enumeration
        if ($user !== null) {
            $token = model(PasswordResetModel::class)->createToken($email);
            $link  = site_url('reset-password/' . $token) . '?email=' . rawurlencode($email);

            $this->sendPasswordResetEmail($email, (string) ($user['name'] ?? ''), $link);
        }

        return redirect()->to('/login')->with(
            'success',
            'If that email exists in our system, a password reset link has been sent.'
        );
    }

    /** WhatsApp option: a 6 digit OTP goes to the mobile saved on the user. The answer is the same whether or not the account exists. */
    protected function sendResetOtp(string $email): ResponseInterface
    {
        // At most 5 codes per email in 24 hours. Counted for every email, so the answer does not show if the account exists.
        $sentKey = 'reset_otp_sent_' . md5(strtolower($email));
        $sent    = (int) cache($sentKey);
        if ($sent >= 5) {
            return redirect()->to('/forgot-password')->with('error', 'You can request a WhatsApp code only 5 times in 24 hours. Try again later or use email.');
        }
        cache()->save($sentKey, $sent + 1, 86400);

        $otpService = new \App\Libraries\PlatformOtpService();
        if (! $otpService->isConfigured()) {
            cache()->save($sentKey, $sent, 86400);

            return redirect()->to('/forgot-password')->withInput()->with('error', 'The WhatsApp code is not available right now. Use the email option.');
        }

        $user = $this->connectTenantForEmail($email) ? model(UserModel::class)->findByEmail($email) : null;
        if ($user === null) {
            // Unknown email: same answer as a sent code, so the form does not show which emails exist.
            return redirect()->to('/reset-password/otp?email=' . rawurlencode($email))->with(
                'success',
                'If that account has a mobile number, a 6 digit code has been sent on WhatsApp.'
            );
        }

        // A failed send does not use up one of the 5 requests.
        $mobile = trim((string) ($user['phone'] ?? ''));
        if ($mobile === '') {
            cache()->save($sentKey, $sent, 86400);

            return redirect()->to('/forgot-password')->withInput()->with('error', 'No mobile number is saved on this account. Use the email option or ask your admin to add your number.');
        }

        $resets = model(PasswordResetModel::class);
        $otp    = $resets->createOtp($email);
        $result = $otpService->sendOtp($mobile, $otp);
        if (! $result['ok']) {
            $resets->deleteByEmail($email);
            cache()->save($sentKey, $sent, 86400);
            log_message('error', 'Password reset OTP not sent: {msg}', ['msg' => $result['message']]);

            $message = $result['status'] === 422
                ? 'The mobile number saved on your account is not valid. Use the email option or ask your admin to correct it.'
                : 'We could not send the code on WhatsApp. Try again in a minute or use the email option.';

            return redirect()->to('/forgot-password')->withInput()->with('error', $message);
        }
        cache()->delete('reset_otp_try_' . md5(strtolower($email)));

        return redirect()->to('/reset-password/otp?email=' . rawurlencode($email))->with(
            'success',
            'A 6 digit code has been sent on WhatsApp to the number saved on your account.'
        );
    }

    public function resetPasswordOtp(): string|ResponseInterface
    {
        $email = trim((string) ($this->request->getGet('email') ?? $this->request->getPost('email') ?? ''));

        if (strtolower($this->request->getMethod()) !== 'post') {
            return view('auth/reset_otp', [
                'pageTitle' => 'Enter OTP',
                'email'     => $email,
            ]);
        }

        $otp = trim((string) $this->request->getPost('otp'));
        if (! $this->validate(['email' => 'required|valid_email']) || preg_match('/^\d{6}$/', $otp) !== 1) {
            return redirect()->back()->withInput()->with('error', 'Enter your email and the 6 digit code.');
        }

        // 5 wrong codes in 10 minutes and the code is burned: a 6 digit code must not be guessable.
        $tryKey = 'reset_otp_try_' . md5(strtolower($email));
        $tries  = (int) cache($tryKey);
        if ($tries >= 5) {
            if ($this->connectTenantForEmail($email)) {
                model(PasswordResetModel::class)->deleteByEmail($email);
            }

            return redirect()->to('/forgot-password')->with('error', 'Too many wrong codes. Request a new code.');
        }

        $connected = $this->connectTenantForEmail($email);
        $resets    = model(PasswordResetModel::class);
        if (! $connected || ! $resets->verifyToken($email, $otp, 10)) {
            cache()->save($tryKey, $tries + 1, 600);

            return redirect()->back()->withInput()->with('error', 'Invalid or expired code.');
        }

        cache()->delete($tryKey);
        $token = $resets->createToken($email);

        return redirect()->to('/reset-password/' . $token . '?email=' . rawurlencode($email));
    }

    public function resetPassword(string $token): string|ResponseInterface
    {
        $email = (string) ($this->request->getGet('email') ?? $this->request->getPost('email') ?? '');

        if (strtolower($this->request->getMethod()) === 'post') {
            return $this->processReset($token);
        }

        $valid = $this->connectTenantForEmail($email) && model(PasswordResetModel::class)->verifyToken($email, $token);

        return view('auth/reset_password', [
            'pageTitle' => 'Reset Password',
            'token'     => $token,
            'email'     => $email,
            'valid'     => $valid,
            'csrfName'  => csrf_token(),
            'csrfToken' => csrf_hash(),
        ]);
    }

    protected function processReset(string $token): ResponseInterface
    {
        $rules = [
            'email'            => 'required|valid_email',
            'password'         => 'required|min_length[8]',
            'password_confirm' => 'required|matches[password]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $email = (string) $this->request->getPost('email');
        $connected = $this->connectTenantForEmail($email);
        $resets    = model(PasswordResetModel::class);

        if (! $connected || ! $resets->verifyToken($email, $token)) {
            return redirect()->to('/forgot-password')->with('error', 'Invalid or expired reset token.');
        }

        $users = model(UserModel::class);
        $user  = $users->findByEmail($email);

        if ($user === null) {
            return redirect()->to('/forgot-password')->with('error', 'User not found.');
        }

        $users->update((int) $user['id'], [
            'password' => (string) $this->request->getPost('password'),
        ]);

        $resets->deleteByEmail($email);

        (new ActivityLogger())->log('password_reset', 'auth', 'Password reset completed', [
            'user_id' => $user['id'],
        ]);

        return redirect()->to('/login')->with('success', 'Password updated. You can now log in.');
    }

    /**
     * Portal multi-client: password reset must run against the user's workspace DB, not the default.
     */
    /** False when the email belongs to no client: the default connection has no database then, so the caller must not query it. */
    protected function connectTenantForEmail(string $email): bool
    {
        if ($email === '') {
            return false;
        }
        if (! \App\Libraries\MasterTenantRepository::masterConfigured()) {
            return true;
        }

        $tenantKey = (new \App\Libraries\MasterTenantRepository())->findTenantKeyByEmail($email);
        if ($tenantKey === null) {
            return false;
        }

        return (new \App\Libraries\TenantConnection())->apply($tenantKey, 'login');
    }

    protected function sendPasswordResetEmail(string $email, string $name, string $link): void
    {
        try {
            $message = "Hello {$name},\n\n" .
                "Click the link below to reset your password (valid for 60 minutes):\n\n" .
                "{$link}\n\n" .
                "If you did not request this, ignore this email.\n";

            $result = service('emailProvider')->send($email, 'Password Reset Request', $message);

            if (! ($result['ok'] ?? false)) {
                log_message('error', 'Password reset email failed: {msg}', [
                    'msg' => $result['message'] ?? 'unknown',
                ]);
            }
        } catch (\Throwable $e) {
            log_message('error', 'Password reset email exception: {msg}', ['msg' => $e->getMessage()]);
        }
    }

    /**
     * @param array<string, mixed> $user
     */
    protected function sendVerificationEmail(array $user): void
    {
        $token = trim((string) ($user['email_verification_token'] ?? ''));
        $email = trim((string) ($user['email'] ?? ''));

        if ($token === '' || $email === '') {
            return;
        }

        $name = trim((string) ($user['name'] ?? 'there'));
        $link = site_url('verify-email/' . rawurlencode($token));
        // Multi-tenant: the link must say which workspace DB holds this token.
        $tenant = \App\Libraries\TenantContext::get();
        if ($tenant !== null && $tenant !== '') {
            $link .= '?t=' . rawurlencode($tenant);
        }

        try {
            $message = "Hello {$name},\n\n" .
                "Thanks for signing up. Click the link below to verify your email address:\n\n" .
                "{$link}\n\n" .
                "After verification you can sign in to your account.\n";

            $result = service('emailProvider')->send($email, 'Verify Your Email Address', $message);

            if (! ($result['ok'] ?? false)) {
                log_message('error', 'Verification email failed: {msg}', [
                    'msg' => $result['message'] ?? 'unknown',
                    'email' => $email,
                ]);
            }
        } catch (\Throwable $e) {
            log_message('error', 'Verification email exception: {msg}', ['msg' => $e->getMessage()]);
        }
    }

    protected function processResendVerification(): ResponseInterface
    {
        if (! $this->validate(['email' => 'required|valid_email'])) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $users = model(UserModel::class);
        $email = (string) $this->request->getPost('email');
        $user  = $users->findByEmail($email);

        if ($user === null) {
            return redirect()->to('/login')->with('info', 'If that email exists, a verification link has been sent.');
        }

        if ($this->isEmailVerified($user)) {
            return redirect()->to('/login')->with('success', 'This email is already verified. You can sign in.');
        }

        $token = bin2hex(random_bytes(32));
        $users->update((int) $user['id'], [
            'email_verification_token'   => $token,
            'email_verification_sent_at' => date('Y-m-d H:i:s'),
        ]);

        $freshUser = $users->find((int) $user['id']);
        if (is_array($freshUser)) {
            $this->sendVerificationEmail($freshUser);
        }

        return redirect()->to('/login')->with('success', 'Verification email sent. Please check your inbox.');
    }

    /**
     * @param array<string, mixed> $user
     */
    protected function isEmailVerified(array $user): bool
    {
        return trim((string) ($user['email_verified_at'] ?? '')) !== '';
    }

    /**
     * @param array<string, mixed> $user
     */
    protected function maybeResendVerificationEmail(array $user): void
    {
        $lastSent = trim((string) ($user['email_verification_sent_at'] ?? ''));
        if ($lastSent !== '' && strtotime($lastSent) !== false && (time() - (int) strtotime($lastSent)) < 300) {
            return;
        }

        $users = model(UserModel::class);
        $token = trim((string) ($user['email_verification_token'] ?? ''));
        if ($token === '') {
            $token = bin2hex(random_bytes(32));
        }

        $users->update((int) $user['id'], [
            'email_verification_token'   => $token,
            'email_verification_sent_at' => date('Y-m-d H:i:s'),
        ]);

        $freshUser = $users->find((int) $user['id']);
        if (is_array($freshUser)) {
            $this->sendVerificationEmail($freshUser);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveSignupRole(): ?array
    {
        // Self-registration must never fall back to a privileged role (admin / super-admin).
        return model(RoleModel::class)->findBySlug('agent');
    }

    protected function isRateLimited(string $key): bool
    {
        $cache = cache();
        $data  = $cache->get($key);

        if (! is_array($data)) {
            return false;
        }

        $attempts = (int) ($data['attempts'] ?? 0);
        $lockedAt = (int) ($data['locked_at'] ?? 0);

        if ($attempts >= $this->maxLoginAttempts) {
            if ($lockedAt > 0 && (time() - $lockedAt) < $this->lockoutSeconds) {
                return true;
            }
            $cache->delete($key);
        }

        return false;
    }

    protected function incrementAttempts(string $key): void
    {
        $cache    = cache();
        $data     = $cache->get($key);
        $attempts = is_array($data) ? ((int) ($data['attempts'] ?? 0) + 1) : 1;
        $payload  = [
            'attempts'  => $attempts,
            'locked_at' => $attempts >= $this->maxLoginAttempts ? time() : 0,
        ];

        $cache->save($key, $payload, $this->lockoutSeconds);
    }

    protected function clearAttempts(string $key): void
    {
        cache()->delete($key);
    }

    // ===== Auth > Two-factor login (12 Dec 2026): new functions are added here, at the end of the class =====

    /**
     * Second step of the login for users with two-factor login: the 6 digit code or a recovery code.
     */
    public function twoFactor(): string|ResponseInterface
    {
        $pending = $this->session->get('pending_2fa');
        if (! is_array($pending) || (int) ($pending['expires'] ?? 0) < time()) {
            $this->session->remove('pending_2fa');

            return redirect()->to(site_url('login'))->with('error', 'Your sign in timed out. Please sign in again.');
        }

        if (strtolower($this->request->getMethod()) !== 'post') {
            return view('auth/two_factor', ['pageTitle' => 'Two-Factor Code']);
        }

        $tenantKey = (string) ($pending['tenant_key'] ?? '');
        if ($tenantKey !== '' && \App\Libraries\MasterTenantRepository::masterConfigured()
            && ! (new \App\Libraries\TenantConnection())->apply($tenantKey, 'login')) {
            return redirect()->to(site_url('login'))->with('error', 'Unable to connect to your workspace. Contact support.');
        }

        $users = model(UserModel::class);
        $user  = $users->find((int) ($pending['user_id'] ?? 0));
        if (! is_array($user) || ($user['status'] ?? '') !== 'active' || ! \App\Libraries\TotpService::enabled($user)) {
            $this->session->remove('pending_2fa');

            return redirect()->to(site_url('login'))->with('error', 'Please sign in again.');
        }

        $result = (new \App\Libraries\TotpService())->attempt($user, (string) $this->request->getPost('code'));
        if ($result !== 'ok') {
            (new ActivityLogger())->log('login_failed', 'auth', 'Wrong two-factor code', ['user_id' => $user['id']]);
            if ($result === 'blocked') {
                $this->session->remove('pending_2fa');

                return redirect()->to(site_url('login'))->with('error', 'Too many wrong codes. Please try again in 15 minutes.');
            }

            return redirect()->to(site_url('login/2fa'))->with('error', 'That code is not right. Try again.');
        }

        $this->session->remove('pending_2fa');
        $ip = $this->request->getIPAddress() ?: 'unknown';
        $this->clearAttempts('login_attempts_' . md5($ip));
        LoginThrottle::clear((string) $user['email'], $ip);
        $this->establishSession($user, $tenantKey !== '' ? $tenantKey : null);
        $users->update((int) $user['id'], ['last_login' => date('Y-m-d H:i:s')]);
        (new ActivityLogger())->log('login', 'auth', 'User logged in (two-factor)', ['user_id' => $user['id']]);

        $oauthReturn = (string) ($pending['oauth_return'] ?? '');
        $redirect    = (string) ($pending['redirect'] ?? '');
        if ($redirect !== '' && ! str_starts_with($redirect, site_url())) {
            $redirect = '';
        }
        if ($redirect === '') {
            $redirect = $oauthReturn !== '' && str_starts_with($oauthReturn, site_url('oauth/authorize')) ? $oauthReturn : site_url(landing_path() ?? 'dashboard');
        }
        $this->session->remove('oauth_return');

        return redirect()->to($redirect)->with('success', 'Welcome back, ' . ($user['name'] ?? 'User') . '!');
    }
}
