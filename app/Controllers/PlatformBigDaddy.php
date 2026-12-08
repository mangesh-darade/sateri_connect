<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\BigDaddyAutoSetupService;
use App\Libraries\BigDaddyClientService;
use App\Libraries\BigDaddyDiscoverService;
use App\Libraries\BigDaddyReportService;
use App\Libraries\BigDaddyService;
use App\Libraries\BigDaddyTokenService;
use App\Libraries\BigDaddyWebsiteService;
use App\Libraries\MasterTenantRepository;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Platform super admin: BigDaddy hub. One page per pillar, with the connection forms.
 */
class PlatformBigDaddy extends BaseController
{
    public function index(): string|ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        return $this->showPage('all', 'BigDaddy');
    }

    public function pillar(string $key): string|ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $pillars = $this->pillars();
        if (! isset($pillars[$key])) {
            return redirect()->to(site_url('platform/bigdaddy'))->with('error', 'Pillar not found.');
        }

        return $this->showPage($key, 'BigDaddy: ' . $pillars[$key]['title']);
    }

    public function clients(): string|ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $rows = [['id' => '', 'name' => 'Default setup']];
        foreach ((new BigDaddyClientService())->all() as $client) {
            $rows[] = $client;
        }
        $total = 0;
        foreach ((new BigDaddyService())->modules() as $key => $def) {
            if ($key !== 'google') {
                $total++;
            }
        }
        foreach ($rows as $i => $row) {
            $service = new BigDaddyService(null, $row['id']);
            $count   = 0;
            foreach ($service->modules() as $key => $def) {
                if ($key !== 'google' && $service->isConfigured($key)) {
                    $count++;
                }
            }
            $rows[$i]['connected'] = $count;
        }

        return view('bigdaddy/clients', [
            'pageTitle'   => 'BigDaddy: Clients',
            'menuPillars' => $this->pillars(),
            'clients'     => $rows,
            'total'       => $total,
            'activeId'    => (new BigDaddyService())->clientId(),
        ]);
    }

    public function clientAdd(): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $result = (new BigDaddyClientService())->add((string) $this->request->getPost('name'));
        if ($result['ok']) {
            session()->set('bd_client_id', $result['data']['id']);
            log_activity('create', 'platform', 'BigDaddy client added', ['platform_admin_id' => (int) session('platform_admin_id')]);
        }

        return redirect()->to(site_url('platform/bigdaddy/clients'))->with($result['ok'] ? 'success' : 'error', $result['ok'] ? 'Client added and selected. Connect its tools from the menu.' : $result['message']);
    }

    /** Make clients from the GA4 accounts and fill their GA4, Search Console and Ads IDs. */
    public function clientAutoSetup(): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $result = (new BigDaddyAutoSetupService())->run();
        if (! $result['ok']) {
            return redirect()->to(site_url('platform/bigdaddy/clients'))->with('error', $result['message']);
        }
        log_activity('update', 'platform', 'BigDaddy auto setup run', ['platform_admin_id' => (int) session('platform_admin_id')]);

        return redirect()->to(site_url('platform/bigdaddy/clients'))->with('success', 'Auto setup finished.')->with('bd_auto_lines', $result['data']['lines']);
    }

    /** Key numbers of one client (GA4, Search Console, Google Ads, Meta Ads), loaded row by row from the Clients page. */
    public function clientNumbers(string $id): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        if ($id !== '' && (new BigDaddyClientService())->find($id) === null) {
            return $this->jsonResponse(false, [], 'Client not found.', [], 404);
        }
        $service = new BigDaddyService(null, $id);
        $days    = (int) $this->request->getGet('days');
        $out     = [];
        foreach (['ga4' => 'GA4', 'gsc' => 'Search Console', 'gads' => 'Google Ads', 'meta_ads' => 'Meta Ads'] as $module => $label) {
            if (! $service->isConfigured($module)) {
                continue;
            }
            $result = $service->summary($module, $days);
            $out[]  = ['module' => $label, 'ok' => $result['ok'], 'text' => $result['ok'] ? $result['data']['tiles'] : $result['message']];
        }

        return $this->jsonResponse(true, ['rows' => $out], 'OK');
    }

    public function clientReport(): string|ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $days = (int) $this->request->getGet('days');
        if (! in_array($days, [7, 14, 30, 90], true)) {
            $days = 7;
        }
        $service  = new BigDaddyService();
        $clients  = new BigDaddyClientService();
        $selected = $clients->find($service->clientId());
        $limits   = $clients->limits($service->clientId());

        return view('bigdaddy/client_report', [
            'pageTitle'   => 'BigDaddy: Client report',
            'menuPillars' => $this->pillars(),
            'clientName'  => $selected === null ? 'Default setup' : $selected['name'],
            'days'        => $days,
            'limits'      => $limits,
            'report'      => (new BigDaddyReportService())->build($service, $limits, $days),
            'shareUrl'    => $clients->shareToken($service->clientId()) === '' ? '' : site_url('client-view/' . $clients->shareToken($service->clientId())),
            'alertEmail'  => (new MasterTenantRepository())->getPlatformSetting('bd_alert_email'),
            'portalEdit'  => $clients->portalEdit($service->clientId()),
            'isClient'    => $selected !== null,
        ]);
    }

    public function clientLimitsSave(): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $clientId = (new BigDaddyService())->clientId();
        (new BigDaddyClientService())->saveLimits($clientId, (float) $this->request->getPost('max_spend'), (int) $this->request->getPost('min_sessions'));
        log_activity('update', 'platform', 'BigDaddy client alert limits saved', ['platform_admin_id' => (int) session('platform_admin_id'), 'client_id' => $clientId]);

        return redirect()->to(site_url('platform/bigdaddy/client-report'))->with('success', 'Limits saved.');
    }

    public function clientShare(): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $clients  = new BigDaddyClientService();
        $clientId = (new BigDaddyService())->clientId();
        if ((string) $this->request->getPost('action') === 'portal') {
            if ($clientId === '') {
                return redirect()->to(site_url('platform/bigdaddy/client-report'))->with('error', 'Choose a client first.');
            }
            $clients->setPortalEdit($clientId, (string) $this->request->getPost('portal_edit') === '1');
            log_activity('update', 'platform', 'BigDaddy client link website editing changed', ['platform_admin_id' => (int) session('platform_admin_id'), 'client_id' => $clientId]);

            return redirect()->to(site_url('platform/bigdaddy/client-report'))->with('success', 'Saved.');
        }
        if ((string) $this->request->getPost('action') === 'revoke') {
            $clients->revokeShareToken($clientId);
            log_activity('update', 'platform', 'BigDaddy client report link turned off', ['platform_admin_id' => (int) session('platform_admin_id'), 'client_id' => $clientId]);

            return redirect()->to(site_url('platform/bigdaddy/client-report'))->with('success', 'Link turned off. The old link no longer works.');
        }
        $clients->makeShareToken($clientId);
        log_activity('update', 'platform', 'BigDaddy client report link made', ['platform_admin_id' => (int) session('platform_admin_id'), 'client_id' => $clientId]);

        return redirect()->to(site_url('platform/bigdaddy/client-report'))->with('success', 'New link made. Any older link stopped working.');
    }

    public function alertEmailSave(): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $email = trim((string) $this->request->getPost('alert_email'));
        if ($email !== '' && (strlen($email) > 150 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            return redirect()->to(site_url('platform/bigdaddy/client-report'))->with('error', 'Enter a valid email address.');
        }
        (new MasterTenantRepository())->setPlatformSetting('bd_alert_email', $email);
        log_activity('update', 'platform', 'BigDaddy alert email saved', ['platform_admin_id' => (int) session('platform_admin_id')]);

        return redirect()->to(site_url('platform/bigdaddy/client-report'))->with('success', 'Alert email saved.');
    }

    public function clientRemove(): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $id     = (string) $this->request->getPost('id');
        $result = (new BigDaddyClientService())->remove($id);
        if ($result['ok']) {
            if ((string) session('bd_client_id') === $id) {
                session()->remove('bd_client_id');
            }
            log_activity('delete', 'platform', 'BigDaddy client removed', ['platform_admin_id' => (int) session('platform_admin_id')]);
        }

        return redirect()->to(site_url('platform/bigdaddy/clients'))->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function clientSwitch(): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $id = (string) $this->request->getPost('id');
        if ($id === '' || (new BigDaddyClientService())->find($id) === null) {
            session()->remove('bd_client_id');
        } else {
            session()->set('bd_client_id', $id);
        }

        return redirect()->to(site_url('platform/bigdaddy'));
    }

    public function connect(): string|ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        return view('bigdaddy/connect', [
            'pageTitle'   => 'BigDaddy: Connect AI',
            'menuPillars' => $this->pillars(),
            'mcpUrl'      => site_url('bigdaddy-mcp'),
            'tokens'      => (new BigDaddyTokenService())->all(),
            'newToken'    => (string) session()->getFlashdata('bd_new_token'),
        ]);
    }

    /** Make a named MCP token (shown once, only its hash is kept) or revoke one. */
    public function mcpToken(): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $tokens = new BigDaddyTokenService();
        if ((string) $this->request->getPost('action') === 'revoke') {
            if (! $tokens->revoke((string) $this->request->getPost('id'))) {
                return redirect()->to(site_url('platform/bigdaddy/connect'))->with('error', 'Token not found.');
            }
            log_activity('update', 'platform', 'BigDaddy MCP token revoked', ['platform_admin_id' => (int) session('platform_admin_id')]);

            return redirect()->to(site_url('platform/bigdaddy/connect'))->with('success', 'Token revoked. The AI tool that used it can no longer connect.');
        }

        $name = trim((string) $this->request->getPost('name'));
        if ($name === '' || strlen($name) > 60) {
            return redirect()->to(site_url('platform/bigdaddy/connect'))->with('error', 'Give the token a name (for example ChatGPT or Gemini), up to 60 characters.');
        }
        $token = $tokens->make($name);
        if ($token === '') {
            return redirect()->to(site_url('platform/bigdaddy/connect'))->with('error', 'Could not make the token. The list may be full; revoke one you do not use.');
        }
        log_activity('update', 'platform', 'BigDaddy MCP token made', ['platform_admin_id' => (int) session('platform_admin_id')]);

        return redirect()->to(site_url('platform/bigdaddy/connect'))->with('bd_new_token', $token)->with('success', 'Token made. Copy it now.');
    }

    public function save(string $module): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $service = new BigDaddyService();
        $result  = $service->save($module, $this->request->getPost());
        if ($result['ok']) {
            log_activity('update', 'platform', 'BigDaddy connection saved: ' . $module, ['platform_admin_id' => (int) session('platform_admin_id')]);
        }

        return redirect()->back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function test(string $module): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $result = (new BigDaddyService())->test($module);

        return redirect()->back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    /** JSON numbers for the live overview: ?days=7|14|30|90 */
    public function data(string $module): ResponseInterface
    {
        if (! (new MasterTenantRepository())->isPrimaryPlatformAdmin((int) session('platform_admin_id'))) {
            return $this->jsonResponse(false, null, 'Not allowed.', [], 403);
        }

        $result = (new BigDaddyService())->summary($module, (int) $this->request->getGet('days'));

        return $this->jsonResponse($result['ok'], $result['data'] ?? null, $result['message'], [], $result['ok'] ? 200 : (int) $result['status']);
    }

    /** JSON table for one report of one tool: ?days=7|14|30|90 */
    public function report(string $module, string $report): ResponseInterface
    {
        if (! (new MasterTenantRepository())->isPrimaryPlatformAdmin((int) session('platform_admin_id'))) {
            return $this->jsonResponse(false, null, 'Not allowed.', [], 403);
        }

        $result = (new BigDaddyService())->report($module, $report, (int) $this->request->getGet('days'));

        return $this->jsonResponse($result['ok'], $result['data'] ?? null, $result['message'], [], $result['ok'] ? 200 : (int) $result['status']);
    }

    /** Add a website to the GA4 property (needs Editor access for the service account). */
    public function addWebsite(): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $result = (new BigDaddyService())->ga4AddStream((string) $this->request->getPost('name'), (string) $this->request->getPost('url'));
        if ($result['ok']) {
            log_activity('update', 'platform', 'BigDaddy GA4 website added', ['platform_admin_id' => (int) session('platform_admin_id')]);
        }

        return redirect()->to(site_url('platform/bigdaddy/tool/ga4'))->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    /** Client-wise website list with the GA4 tracking code. */
    public function websites(): string|ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $service  = new BigDaddyService();
        $selected = (new BigDaddyClientService())->find($service->clientId());
        $websites = [];
        foreach ((new BigDaddyWebsiteService())->all() as $row) {
            if ($selected === null || strtolower($row['client']) === strtolower($selected['name'])) {
                $websites[] = $row;
            }
        }

        return view('bigdaddy/websites', [
            'pageTitle'   => 'BigDaddy: Websites',
            'menuPillars' => $this->pillars(),
            'websites'    => $websites,
            'clientName'  => $selected === null ? '' : $selected['name'],
            'ga4Ready'    => $service->isConfigured('google'),
            'ga4Property' => $service->value('ga4', 'property_id'),
        ]);
    }

    public function websiteAdd(): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $selected   = (new BigDaddyClientService())->find((new BigDaddyService())->clientId());
        $clientName = $selected === null ? trim((string) $this->request->getPost('client')) : $selected['name'];
        $name          = (string) $this->request->getPost('name');
        $url           = (string) $this->request->getPost('url');
        $measurementId = (string) $this->request->getPost('measurement_id');
        if ((string) $this->request->getPost('create_in_ga4') === '1') {
            $listed = trim($url);
            if ($clientName === '') {
                return redirect()->to(site_url('platform/bigdaddy/websites'))->with('error', 'Client name is required.');
            }
            foreach ((new BigDaddyWebsiteService())->all() as $row) {
                if (strtolower($row['url']) === strtolower(rtrim($listed, '/'))) {
                    return redirect()->to(site_url('platform/bigdaddy/websites'))->with('error', 'This website is already in the list.');
                }
            }
            $created = (new BigDaddyService())->ga4AddStream($name, $url);
            if (! $created['ok']) {
                return redirect()->to(site_url('platform/bigdaddy/websites'))->with('error', $created['message'])->withInput();
            }
            $measurementId = (string) $created['data']['measurement_id'];
        }

        $result = (new BigDaddyWebsiteService())->add($clientName, $name, $url, $measurementId);
        if ($result['ok']) {
            log_activity('update', 'platform', 'BigDaddy website added', ['platform_admin_id' => (int) session('platform_admin_id')]);
        }

        return redirect()->to(site_url('platform/bigdaddy/websites'))->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function websiteGsc(): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $result = (new BigDaddyWebsiteService())->searchConsoleSetup((string) $this->request->getPost('id'), new BigDaddyService());
        if ($result['ok']) {
            log_activity('update', 'platform', 'BigDaddy website added to Search Console', ['platform_admin_id' => (int) session('platform_admin_id')]);
        }

        return redirect()->to(site_url('platform/bigdaddy/websites'))->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function websiteGtm(): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $result = (new BigDaddyWebsiteService())->createGtmContainer((string) $this->request->getPost('id'), new BigDaddyService());
        if ($result['ok']) {
            log_activity('create', 'platform', 'BigDaddy Tag Manager container created', ['platform_admin_id' => (int) session('platform_admin_id')]);
        }

        return redirect()->to(site_url('platform/bigdaddy/websites'))->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function websiteRemove(): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $result = (new BigDaddyWebsiteService())->remove((string) $this->request->getPost('id'));
        if ($result['ok']) {
            log_activity('delete', 'platform', 'BigDaddy website removed', ['platform_admin_id' => (int) session('platform_admin_id')]);
        }

        return redirect()->to(site_url('platform/bigdaddy/websites'))->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function websiteImport(): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $result = (new BigDaddyWebsiteService())->importFromGa4(new BigDaddyService());
        if ($result['ok']) {
            log_activity('update', 'platform', 'BigDaddy websites imported from GA4', ['platform_admin_id' => (int) session('platform_admin_id')]);
        }

        return redirect()->to(site_url('platform/bigdaddy/websites'))->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    /** JSON: is the tracking code on the home page of one listed website. */
    public function websiteCheck(string $id): ResponseInterface
    {
        if (! (new MasterTenantRepository())->isPrimaryPlatformAdmin((int) session('platform_admin_id'))) {
            return $this->jsonResponse(false, null, 'Not allowed.', [], 403);
        }

        $result = (new BigDaddyWebsiteService())->checkInstalled($id);

        return $this->jsonResponse($result['ok'], null, $result['message'], [], 200);
    }

    /** Use one of the GA4 properties found for the service account as the saved GA4 property. */
    public function useGa4Property(): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $result = (new BigDaddyService())->save('ga4', ['property_id' => (string) $this->request->getPost('property_id')]);
        if ($result['ok']) {
            log_activity('update', 'platform', 'BigDaddy GA4 property chosen', ['platform_admin_id' => (int) session('platform_admin_id')]);
        }

        return redirect()->to(site_url('platform/bigdaddy/tool/ga4'))->with($result['ok'] ? 'success' : 'error', $result['ok'] ? 'GA4 property saved.' : $result['message']);
    }

    /** Save the account IDs the admin picked from the "found for you" list (only that tool's own non-secret fields). */
    public function useFound(string $module): ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $service = new BigDaddyService();
        $def     = $service->modules()[$module] ?? null;
        if ($def === null || ! in_array($module, (new BigDaddyDiscoverService($service))->supported(), true)) {
            return redirect()->to(site_url('platform/bigdaddy'))->with('error', 'Tool not found.');
        }

        $picked = (array) $this->request->getPost('f');
        $input  = [];
        foreach ($def['fields'] as $field) {
            if (! empty($field['secret'])) {
                continue;
            }
            $input[$field['name']] = $service->value($module, $field['name']);
            if (isset($picked[$field['name']])) {
                $input[$field['name']] = (string) $picked[$field['name']];
            }
        }
        if ($module === 'sheets' && $input['range'] === '') {
            $input['range'] = 'Sheet1!A:A';
        }
        $result = $service->save($module, $input);
        if ($result['ok']) {
            log_activity('update', 'platform', 'BigDaddy account picked: ' . $module, ['platform_admin_id' => (int) session('platform_admin_id')]);
        }

        return redirect()->to(site_url('platform/bigdaddy/tool/' . $module))->with($result['ok'] ? 'success' : 'error', $result['ok'] ? 'Saved.' : $result['message']);
    }

    /** One tool page: connection form, test, live numbers and reports. */
    public function tool(string $module): string|ResponseInterface
    {
        if ($denied = $this->denyUnlessPrimary()) {
            return $denied;
        }

        $service = new BigDaddyService();
        if ($module === 'google' || ! isset($service->modules()[$module])) {
            return redirect()->to(site_url('platform/bigdaddy'))->with('error', 'Tool not found.');
        }

        $connections = [];
        foreach (['google', $module] as $key) {
            $connections[$key] = ['configured' => $service->isConfigured($key), 'filled' => $service->filled($key)];
            foreach ($service->modules()[$key]['fields'] as $field) {
                if (empty($field['secret'])) {
                    $connections[$key]['values'][$field['name']] = $service->value($key, $field['name']);
                }
            }
        }
        $def = $service->modules()[$module];

        return view('bigdaddy/tool', [
            'pageTitle'   => 'BigDaddy: ' . $def['label'],
            'menuPillars' => $this->pillars(),
            'modules'     => $service->modules(),
            'connections' => $connections,
            'module'      => $module,
            'needsGoogle' => ! empty($def['needs_google']),
            'reports'     => $service->reportList($module),
            'streams'     => ($module === 'ga4' && $connections['ga4']['configured'] && $connections['google']['configured']) ? $service->ga4Streams() : null,
            'accounts'    => ($module === 'ga4' && $connections['google']['configured']) ? $service->ga4Accounts() : null,
            'canFind'     => in_array($module, (new BigDaddyDiscoverService($service))->supported(), true),
            'found'       => ((string) $this->request->getGet('find') === '1') ? (new BigDaddyDiscoverService($service))->find($module) : null,
            'finding'     => (string) $this->request->getGet('find') === '1',
        ]);
    }

    private function showPage(string $active, string $title): string
    {
        $service = new BigDaddyService();
        $pillars = $this->pillars();

        $connections = [];
        foreach ($service->modules() as $key => $module) {
            $connections[$key] = [
                'configured' => $service->isConfigured($key),
                'filled'     => $service->filled($key),
            ];
            foreach ($module['fields'] as $field) {
                if (empty($field['secret'])) {
                    $connections[$key]['values'][$field['name']] = $service->value($key, $field['name']);
                }
            }
        }

        return view('bigdaddy/index', [
            'pageTitle'   => $title,
            'menuPillars' => $pillars,
            'pillars'     => $active === 'all' ? $pillars : [$active => $pillars[$active]],
            'active'      => $active,
            'modules'     => $service->modules(),
            'connections' => $connections,
        ]);
    }

    /**
     * Pillars and their modules. 'connection' is the key in BigDaddyService::modules(); empty means not built yet.
     */
    private function pillars(): array
    {
        return [
            'paid' => [
                'title'   => 'Paid, Analytics & Tags',
                'icon'    => 'fa-chart-line',
                'shared'  => 'google',
                'modules' => [
                    ['name' => 'Meta Ads', 'icon' => 'fas fa-bullhorn', 'connection' => 'meta_ads', 'note' => 'Ad spend, clicks and impressions'],
                    ['name' => 'GA4', 'icon' => 'fas fa-chart-pie', 'connection' => 'ga4', 'note' => 'Website users and sessions'],
                    ['name' => 'Google Ads', 'icon' => 'fas fa-ad', 'connection' => 'gads', 'note' => 'Clicks and spend'],
                    ['name' => 'Search Console', 'icon' => 'fas fa-search', 'connection' => 'gsc', 'note' => 'Search clicks and impressions'],
                    ['name' => 'Merchant Center', 'icon' => 'fas fa-shopping-bag', 'connection' => 'merchant', 'note' => 'Product feed'],
                    ['name' => 'Tag Manager (GTM)', 'icon' => 'fas fa-tags', 'connection' => 'gtm', 'note' => 'Containers, tags and triggers'],
                ],
            ],
            'cms' => [
                'title'   => 'CMS & Store',
                'icon'    => 'fa-store',
                'modules' => [
                    ['name' => 'WordPress', 'icon' => 'fab fa-wordpress', 'connection' => 'wordpress', 'note' => 'Website content'],
                    ['name' => 'Shopify', 'icon' => 'fab fa-shopify', 'connection' => 'shopify', 'note' => 'Products and orders'],
                    ['name' => 'Microsoft Clarity', 'icon' => 'fas fa-mouse-pointer', 'connection' => 'clarity', 'note' => 'Heatmaps and recordings'],
                    ['name' => 'Amazon SP-API', 'icon' => 'fab fa-amazon', 'connection' => 'amazon', 'note' => 'Amazon seller data'],
                ],
            ],
            'leads' => [
                'title'   => 'Prospect & Lead Intel',
                'icon'    => 'fa-bullseye',
                'modules' => [
                    ['name' => 'Ubersuggest', 'icon' => 'fas fa-key', 'connection' => 'ubersuggest', 'note' => 'SEO keyword metrics'],
                    ['name' => 'Firecrawl', 'icon' => 'fas fa-spider', 'connection' => 'firecrawl', 'note' => 'Website scraping'],
                    ['name' => 'Apify', 'icon' => 'fas fa-robot', 'connection' => 'apify', 'note' => 'Automation and scraping robots'],
                ],
            ],
            'ops' => [
                'title'   => 'Ops, LMS & Reporting',
                'icon'    => 'fa-clipboard-list',
                'shared'  => 'google',
                'modules' => [
                    ['name' => 'Google Sheets', 'icon' => 'fas fa-file-excel', 'connection' => 'sheets', 'note' => 'Report sheets'],
                    ['name' => 'Gmail', 'icon' => 'fas fa-envelope-open', 'connection' => 'gmail', 'note' => 'Mailbox'],
                    ['name' => 'ElintOm LMS', 'icon' => 'fas fa-graduation-cap', 'connection' => 'lms', 'note' => 'Learning platform data'],
                ],
            ],
        ];
    }

    protected function denyUnlessPrimary(): ?ResponseInterface
    {
        if ((new MasterTenantRepository())->isPrimaryPlatformAdmin((int) session('platform_admin_id'))) {
            return null;
        }

        return redirect()->to('/platform/clients')->with('error', 'Only the main platform super admin can open BigDaddy.');
    }
}
