<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\AdsSettings;
use App\Libraries\FacebookLeadConnectService;
use App\Libraries\SocialAccountService;
use App\Libraries\SocialOAuthService;
use App\Models\AutomationModel;
use App\Models\MetaPageModel;
use App\Models\SocialAccountModel;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Settings > Connections: one screen for the Facebook login, the ad account, social accounts,
 * Lead Ads and the app setup, in tabs.
 */
class Connections extends BaseController
{
    /** Who may save or remove the shared Facebook login. */
    private const LOGIN_PERMISSIONS = ['ads.accounts', 'social.accounts', 'settings.edit'];

    public function index(): string|ResponseInterface
    {
        $tabs = $this->tabs();
        if ($tabs === []) {
            return $this->requireAnyPermission(self::LOGIN_PERMISSIONS);
        }
        $tab = (string) $this->request->getGet('tab');
        if (! isset($tabs[$tab])) {
            $tab = array_key_first($tabs);
        }

        $facebook = new FacebookLeadConnectService();
        $summary  = $facebook->loginSummary();
        $data     = [
            'pageTitle' => 'Connections',
            'tabs'      => $tabs,
            'tab'       => $tab,
            'fbLogin'   => $summary,
        ];

        if ($tab === 'login') {
            $data['groups']  = $summary['saved'] ? FacebookLeadConnectService::permissionGroups($summary['scopes']) : [];
            $data['appId']   = $facebook->appId();
            $data['version'] = $facebook->apiVersion();
            $data['scopes']  = FacebookLeadConnectService::LOGIN_SCOPES;
        } elseif ($tab === 'ads') {
            $data = array_merge($data, (new AdsSettings())->connectCard());
        } elseif ($tab === 'social') {
            $svc                = new SocialAccountService();
            $oauth              = new SocialOAuthService();
            $data['accounts']   = $svc->list();
            $data['configured'] = $svc->isConfigured();
            $data['oauth']      = ['youtube' => $oauth->isConfigured('youtube'), 'linkedin' => $oauth->isConfigured('linkedin')];
        } elseif ($tab === 'leads') {
            $data['leadFlows'] = $this->leadFlows();
        } else {
            $data = array_merge($data, SocialSetup::viewData());
        }

        return view('settings/connections', $data);
    }

    public function save(): ResponseInterface
    {
        if ($denied = $this->requireAnyPermission(self::LOGIN_PERMISSIONS)) {
            return $denied;
        }

        $token = trim((string) $this->request->getPost('access_token'));
        $code  = trim((string) $this->request->getPost('code'));
        if ($token === '' && $code === '') {
            return $this->jsonResponse(false, null, 'Facebook login did not return a token.', [], 422);
        }

        // The code was issued for this screen; never take the redirect address from the browser.
        $result = (new FacebookLeadConnectService())->saveLogin($token, $code, site_url('settings/connections'));
        if (! $result['ok']) {
            return $this->jsonResponse(false, null, $result['message'], [], $result['status']);
        }

        return $this->jsonResponse(true, $result['data'], $result['message']);
    }

    public function logout(): ResponseInterface
    {
        if ($denied = $this->requireAnyPermission(self::LOGIN_PERMISSIONS)) {
            return $denied;
        }

        (new FacebookLeadConnectService())->forgetLogin();
        log_activity('disconnect', 'facebook', 'Saved Facebook login removed', []);

        return $this->jsonResponse(true, null, 'Facebook login removed. Pages, ad accounts and lead workflows already connected keep working.');
    }

    /**
     * Tabs this user may open, in order.
     *
     * @return array<string, string>
     */
    private function tabs(): array
    {
        $tabs = [];
        if (can('ads.accounts') || can('social.accounts') || can('settings.edit')) {
            $tabs['login'] = 'Facebook login';
        }
        if (can('ads.accounts')) {
            $tabs['ads'] = 'Ad account';
        }
        if (can('social.accounts')) {
            $tabs['social'] = 'Social accounts';
        }
        if (can('automations.view')) {
            $tabs['leads'] = 'Lead Ads';
        }
        if (can('social.accounts')) {
            $tabs['setup'] = 'App setup';
        }

        return $tabs;
    }

    /**
     * Workflows started by a Facebook lead form, with the Page name.
     *
     * @return list<array{id: int, name: string, active: bool, page: string, form: string}>
     */
    private function leadFlows(): array
    {
        $rows = [];
        try {
            $flows = model(AutomationModel::class)->where('trigger_type', 'facebook_lead')->orderBy('id', 'DESC')->findAll(100);
            $pages = array_column(model(SocialAccountModel::class)->select('external_id, name')->where('platform', 'facebook')->findAll(), 'name', 'external_id');
            $pages = array_column(model(MetaPageModel::class)->select('page_id, name')->findAll(), 'name', 'page_id') + $pages;
        } catch (Throwable $e) {
            log_message('warning', 'Connections lead flows: {cls}', ['cls' => $e::class]);

            return [];
        }
        foreach ($flows as $flow) {
            // The model already decodes trigger_config into an array.
            $config = $flow['trigger_config'] ?? [];
            if (is_string($config)) {
                $config = json_decode($config, true);
            }
            $pageId = is_array($config) ? (string) ($config['page_id'] ?? '') : '';
            $rows[] = [
                'id'     => (int) $flow['id'],
                'name'   => (string) $flow['name'],
                'active' => (int) $flow['is_active'] === 1,
                'page'   => $pageId === '' ? '' : (string) ($pages[$pageId] ?? $pageId),
                'form'   => is_array($config) ? (string) ($config['form_id'] ?? '') : '',
            ];
        }

        return $rows;
    }
}
