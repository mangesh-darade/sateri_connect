<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\TotpService;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Account > Two-factor login: turn the authenticator-app code on or off for the signed-in user.
 * Turning it off needs the password and a current code, so a stolen open session cannot remove it.
 */
class TwoFactor extends BaseController
{
    public function index(): string|ResponseInterface
    {
        $user = $this->currentUser();
        if ($user === null) {
            return redirect()->to(site_url('login'));
        }

        return $this->render('account/two_factor', $this->pageData($user, null));
    }

    /** Makes a new secret and shows it so the user can add it to the authenticator app. */
    public function start(): string|ResponseInterface
    {
        $user = $this->currentUser();
        if ($user === null) {
            return redirect()->to(site_url('login'));
        }
        if (TotpService::enabled($user)) {
            return redirect()->to(site_url('account/2fa'));
        }

        $this->session->set('totp_setup_secret', (new TotpService())->newSecret());

        return redirect()->to(site_url('account/2fa'));
    }

    /** Checks the first code from the app, then saves the secret and shows the recovery codes once. */
    public function enable(): string|ResponseInterface
    {
        $user = $this->currentUser();
        if ($user === null) {
            return redirect()->to(site_url('login'));
        }
        $secret = (string) $this->session->get('totp_setup_secret');
        if ($secret === '' || TotpService::enabled($user)) {
            return redirect()->to(site_url('account/2fa'));
        }

        $totp = new TotpService();
        $step = $totp->verify($secret, trim((string) $this->request->getPost('code')));
        if ($step === null) {
            return redirect()->to(site_url('account/2fa'))->with('error', 'That code is not right. Check the 6 digits in your app and try again.');
        }

        $codes = $totp->newRecoveryCodes();
        model(UserModel::class)->update((int) $user['id'], [
            'totp_secret'     => (new \App\Libraries\EncryptionService())->encrypt($secret),
            'totp_enabled_at' => date('Y-m-d H:i:s'),
            'totp_recovery'   => $codes['stored'],
            'totp_last_step'  => $step,
        ]);
        $this->session->remove('totp_setup_secret');
        $this->logActivity('update', 'auth', 'Two-factor login turned on', ['user_id' => (int) $user['id']]);

        return $this->render('account/two_factor', $this->pageData($user, $codes['plain']) + ['justEnabled' => true]);
    }

    public function disable(): ResponseInterface
    {
        $user = $this->currentUser();
        if ($user === null) {
            return redirect()->to(site_url('login'));
        }
        if (! TotpService::enabled($user)) {
            return redirect()->to(site_url('account/2fa'));
        }

        if (! password_verify((string) $this->request->getPost('password'), (string) ($user['password'] ?? ''))) {
            return redirect()->to(site_url('account/2fa'))->with('error', 'The password is not right.');
        }
        $result = (new TotpService())->attempt($user, (string) $this->request->getPost('code'));
        if ($result !== 'ok') {
            return redirect()->to(site_url('account/2fa'))->with('error', $result === 'blocked' ? 'Too many wrong codes. Try again in 15 minutes.' : 'That code is not right.');
        }

        model(UserModel::class)->update((int) $user['id'], ['totp_secret' => null, 'totp_enabled_at' => null, 'totp_recovery' => null, 'totp_last_step' => 0]);
        $this->logActivity('update', 'auth', 'Two-factor login turned off', ['user_id' => (int) $user['id']]);

        return redirect()->to(site_url('account/2fa'))->with('success', 'Two-factor login is off.');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function currentUser(): ?array
    {
        $id = (int) $this->session->get('user_id');
        if ($id <= 0) {
            return null;
        }
        $user = model(UserModel::class)->find($id);

        return is_array($user) ? $user : null;
    }

    /**
     * @param array<string, mixed>  $user
     * @param list<string>|null     $recoveryCodes
     *
     * @return array<string, mixed>
     */
    private function pageData(array $user, ?array $recoveryCodes): array
    {
        $setupSecret = (string) $this->session->get('totp_setup_secret');
        $remaining   = json_decode((string) ($user['totp_recovery'] ?? ''), true);

        return [
            'pageTitle'     => 'Two-Factor Login',
            'enabled'       => TotpService::enabled($user),
            'setupSecret'   => $setupSecret,
            'setupUri'      => $setupSecret !== '' ? (new TotpService())->uri($setupSecret, (string) ($user['email'] ?? '')) : '',
            'recoveryCodes' => $recoveryCodes,
            'recoveryLeft'  => is_array($remaining) ? count($remaining) : 0,
            'justEnabled'   => false,
        ];
    }
}
