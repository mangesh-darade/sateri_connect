<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\BigDaddyAdsService;
use App\Libraries\BigDaddyAutoSetupService;
use App\Libraries\BigDaddyClientService;
use App\Libraries\BigDaddyReportService;
use App\Libraries\BigDaddyService;
use App\Libraries\BigDaddyTokenService;
use App\Libraries\BigDaddyWebsiteService;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * BigDaddy MCP endpoint (JSON-RPC over HTTP) for ChatGPT, Gemini, Antigravity and other URL-based MCP clients.
 * POST /bigdaddy-mcp with "Authorization: Bearer <BigDaddy token>". The token is made on the BigDaddy Connect AI
 * page and only its hash is stored. Platform level: it reads the BigDaddy connections, never a client database.
 */
class BigDaddyMcp extends Controller
{
    private const PROTOCOL = '2025-03-26';

    /** Name of the token used in this request, written to the activity log. */
    private string $tokenName = '';

    private const VERSIONS = ['2024-11-05', '2025-03-26', '2025-06-18'];

    /** GET: this server has no event stream; the spec allows 405. */
    public function stream(): ResponseInterface
    {
        return $this->response->setStatusCode(405)->setHeader('Allow', 'POST')->setJSON(['error' => 'Use POST.']);
    }

    public function handle(): ResponseInterface
    {
        if (! $this->tokenIsValid()) {
            return $this->response->setStatusCode(401)->setHeader('WWW-Authenticate', 'Bearer resource_metadata="' . site_url('.well-known/oauth-protected-resource/bigdaddy-mcp') . '"')->setJSON(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32001, 'message' => 'Missing or wrong BigDaddy token.']]);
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
                'serverInfo'      => ['name' => 'bigdaddy', 'version' => '1.0.0'],
            ]),
            'ping'       => $this->rpcResult($id, (object) []),
            'tools/list' => $this->rpcResult($id, ['tools' => $this->toolList()]),
            'tools/call' => $this->callTool($id, (array) ($msg['params'] ?? [])),
            default      => $this->rpcError($id, -32601, 'Method not found.'),
        };
    }

    private function tokenIsValid(): bool
    {
        $token = '';
        if (preg_match('/Bearer\s+(\S+)/i', $this->request->getHeaderLine('Authorization'), $m) === 1) {
            $token = $m[1];
        }
        if ($token === '') {
            $token = trim($this->request->getHeaderLine('X-API-Key'));
        }
        $entry = (new BigDaddyTokenService())->use($token);
        if ($entry === null) {
            return false;
        }
        $this->tokenName = $entry['name'];

        return true;
    }

    /** @return list<array<string, mixed>> */
    private function toolList(): array
    {
        $str = ['type' => 'string'];
        $int = ['type' => 'integer'];

        $tools = [
            [
                'name'        => 'bigdaddy_clients',
                'description' => 'List the agency clients (id and name). Every other tool takes an optional client id; leave it out for the default setup.',
                'inputSchema' => ['type' => 'object', 'properties' => (object) []],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
            ],
            [
                'name'        => 'bigdaddy_status',
                'description' => 'List every BigDaddy tool connection (GA4, Google Ads, Meta Ads, Search Console, Tag Manager, Merchant Center, Sheets, Gmail, WordPress, Shopify, Clarity, Amazon, Firecrawl, Apify, ElintOm LMS, Ubersuggest) with its key and whether it is configured. Call this first to learn the module keys.',
                'inputSchema' => ['type' => 'object', 'properties' => (object) []],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
            ],
            [
                'name'        => 'bigdaddy_summary',
                'description' => 'Live numbers from one configured BigDaddy tool for the last 7, 14, 30 or 90 days (for example spend and clicks for meta_ads, users and sessions for ga4). Use a module key from bigdaddy_status.',
                'inputSchema' => ['type' => 'object', 'properties' => ['module' => $str, 'days' => $int], 'required' => ['module']],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
            ],
            [
                'name'        => 'bigdaddy_ads_list',
                'description' => 'List the ad campaigns (id, name, status) of the connected ad account. platform is meta_ads or gads. Use this to find a campaign id.',
                'inputSchema' => ['type' => 'object', 'properties' => ['platform' => $str], 'required' => ['platform']],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
            ],
            [
                'name'        => 'bigdaddy_report',
                'description' => 'One detailed report table of a configured tool (rows and columns), for example campaigns, pages, keywords or tags. module from bigdaddy_status, report is the report key, days 7, 14, 30 or 90.',
                'inputSchema' => ['type' => 'object', 'properties' => ['module' => $str, 'report' => $str, 'days' => $int], 'required' => ['module', 'report']],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
            ],
            [
                'name'        => 'bigdaddy_client_report',
                'description' => 'The full marketing report of one client: numbers, alerts against the client limits, and advice (what to do). days 7, 14, 30 or 90.',
                'inputSchema' => ['type' => 'object', 'properties' => ['days' => $int]],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
            ],
            [
                'name'        => 'bigdaddy_connection_test',
                'description' => 'Check that one tool connection of a client works and return its live numbers.',
                'inputSchema' => ['type' => 'object', 'properties' => ['module' => $str], 'required' => ['module']],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
            ],
            [
                'name'        => 'bigdaddy_client_add',
                'description' => 'Add a new agency client by name. Returns its id for the client argument of the other tools.',
                'inputSchema' => ['type' => 'object', 'properties' => ['name' => $str], 'required' => ['name']],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false],
            ],
            [
                'name'        => 'bigdaddy_client_limits',
                'description' => 'Set the alert limits of a client (client argument required): max_spend alerts when ad spend for the period is above it, min_sessions alerts when website sessions are below it. 0 means no limit.',
                'inputSchema' => ['type' => 'object', 'properties' => ['max_spend' => ['type' => 'number'], 'min_sessions' => $int], 'required' => ['max_spend', 'min_sessions']],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false],
            ],
            [
                'name'        => 'bigdaddy_client_share_link',
                'description' => 'Make (or show) the read only report link of a client (client argument required). Anyone with the link sees that client report only.',
                'inputSchema' => ['type' => 'object', 'properties' => (object) []],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false],
            ],
            [
                'name'        => 'bigdaddy_websites_list',
                'description' => 'List the websites of a client (id, name, url, GA4 Measurement ID, Tag Manager ID, Search Console state). Without client it lists every website.',
                'inputSchema' => ['type' => 'object', 'properties' => (object) []],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
            ],
            [
                'name'        => 'bigdaddy_website_add',
                'description' => 'Add a website to a client (client argument required). url like https://www.example.com. measurement_id (G-XXXX) is optional. create_in_ga4=true also creates it in GA4.',
                'inputSchema' => ['type' => 'object', 'properties' => ['name' => $str, 'url' => $str, 'measurement_id' => $str, 'create_in_ga4' => ['type' => 'boolean']], 'required' => ['name', 'url']],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false],
            ],
            [
                'name'        => 'bigdaddy_client_rename',
                'description' => 'Rename a client (client argument required). Its websites follow the new name.',
                'inputSchema' => ['type' => 'object', 'properties' => ['name' => $str], 'required' => ['name']],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true],
            ],
            [
                'name'        => 'bigdaddy_website_update',
                'description' => 'Change the name, url or GA4 Measurement ID of a listed website (client argument required). Leave a field out to keep it; send measurement_id as an empty string to clear it. website_id from bigdaddy_websites_list.',
                'inputSchema' => ['type' => 'object', 'properties' => ['website_id' => $str, 'name' => $str, 'url' => $str, 'measurement_id' => $str], 'required' => ['website_id']],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true],
            ],
            [
                'name'        => 'bigdaddy_connection_get',
                'description' => 'List the saved IDs of one tool for a client (secret fields show only filled or empty). module from bigdaddy_status.',
                'inputSchema' => ['type' => 'object', 'properties' => ['module' => $str], 'required' => ['module']],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
            ],
            [
                'name'        => 'bigdaddy_connection_save',
                'description' => 'Change the saved IDs of one tool for a client (for example GA4 property_id, Search Console site_url). fields is an object of field name and value. Secret fields (tokens, keys, passwords) cannot be set here. Leave the client out for the default setup.',
                'inputSchema' => ['type' => 'object', 'properties' => ['module' => $str, 'fields' => ['type' => 'object']], 'required' => ['module', 'fields']],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true],
            ],
            [
                'name'        => 'bigdaddy_website_check_code',
                'description' => 'Check that the GA4 tracking code is on the home page of a listed website. website_id from bigdaddy_websites_list.',
                'inputSchema' => ['type' => 'object', 'properties' => ['website_id' => $str], 'required' => ['website_id']],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
            ],
            [
                'name'        => 'bigdaddy_website_create_gtm',
                'description' => 'Create a Tag Manager web container for a listed website in the client Tag Manager account (client argument required). Returns the GTM-XXXX id.',
                'inputSchema' => ['type' => 'object', 'properties' => ['website_id' => $str], 'required' => ['website_id']],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false],
            ],
            [
                'name'        => 'bigdaddy_website_add_search_console',
                'description' => 'Add a listed website to Search Console and verify it (Tag Manager, GA4 or meta tag).',
                'inputSchema' => ['type' => 'object', 'properties' => ['website_id' => $str], 'required' => ['website_id']],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false],
            ],
            [
                'name'        => 'bigdaddy_auto_setup',
                'description' => 'Make clients from the GA4 accounts and fill their GA4, Search Console, Meta Ads and Google Ads IDs by matching names. Only empty fields are filled.',
                'inputSchema' => ['type' => 'object', 'properties' => (object) []],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false],
            ],
            [
                'name'        => 'bigdaddy_ads_resume',
                'description' => 'Start a paused ad campaign again (meta_ads or gads). This STARTS ad spend. The client argument is required (an id from bigdaddy_clients, or default). The first call WITHOUT confirm only shows the campaign; tell the user its name and that spend will start, ask for a clear yes, then call again with confirm=true and the confirm_token from the first reply.',
                'inputSchema' => ['type' => 'object', 'properties' => ['platform' => $str, 'campaign_id' => $str, 'confirm' => ['type' => 'boolean'], 'confirm_token' => $str], 'required' => ['platform', 'campaign_id']],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true],
            ],
            [
                'name'        => 'bigdaddy_ads_pause',
                'description' => 'Pause one ad campaign (meta_ads or gads). This stops ad spend. The client argument is required (an id from bigdaddy_clients, or default). The first call WITHOUT confirm only shows the campaign; tell the user its name and ask for a clear yes, then call again with confirm=true and the confirm_token from the first reply.',
                'inputSchema' => ['type' => 'object', 'properties' => ['platform' => $str, 'campaign_id' => $str, 'confirm' => ['type' => 'boolean'], 'confirm_token' => $str], 'required' => ['platform', 'campaign_id']],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true],
            ],
        ];

        foreach ($tools as $i => $tool) {
            if ($tool['name'] === 'bigdaddy_clients') {
                continue;
            }
            $props = (array) $tool['inputSchema']['properties'];
            $props['client'] = $str;
            $tools[$i]['inputSchema']['properties'] = $props;
        }

        return $tools;
    }

    /** @param array<string, mixed> $params */
    private function callTool(mixed $id, array $params): ResponseInterface
    {
        $name = (string) ($params['name'] ?? '');
        $args = (array) ($params['arguments'] ?? []);

        try {
            $service = new BigDaddyService(null, '');
            if ($name === 'bigdaddy_clients') {
                $list = [['id' => '', 'name' => 'Default setup']];
                foreach ((new BigDaddyClientService())->all() as $client) {
                    $list[] = $client;
                }

                return $this->toolText($id, true, (string) json_encode(['status' => 'success', 'clients' => $list]));
            }
            $clientId = is_string($args['client'] ?? '') ? trim((string) ($args['client'] ?? '')) : '';
            if ($clientId === '' && in_array($name, ['bigdaddy_ads_pause', 'bigdaddy_ads_resume'], true)) {
                return $this->toolText($id, false, (string) json_encode(['status' => 'error', 'message' => 'Say which client. Pass client with an id from bigdaddy_clients, or default for the default setup.']));
            }
            if ($clientId === 'default') {
                $clientId = '';
            }
            if ($clientId !== '') {
                $service->setClient($clientId);
                if ($service->clientId() === '') {
                    return $this->toolText($id, false, (string) json_encode(['status' => 'error', 'message' => 'Unknown client. Call bigdaddy_clients for the ids.']));
                }
            }
            if ($name === 'bigdaddy_status') {
                $list = [];
                foreach ($service->modules() as $key => $module) {
                    if ($key === 'google') {
                        continue;
                    }
                    $list[] = ['module' => $key, 'name' => $module['label'], 'configured' => $service->isConfigured($key)];
                }

                return $this->toolText($id, true, (string) json_encode(['status' => 'success', 'modules' => $list]));
            }
            if ($name === 'bigdaddy_summary') {
                $module = (string) ($args['module'] ?? '');
                if ($module === '' || $module === 'google' || ! isset($service->modules()[$module])) {
                    return $this->toolText($id, false, (string) json_encode(['status' => 'error', 'message' => 'Unknown module. Call bigdaddy_status for the keys.']));
                }
                $result = $service->summary($module, (int) ($args['days'] ?? 7));
                $body   = ['status' => $result['ok'] ? 'success' : 'error', 'message' => $result['message']];
                if ($result['ok']) {
                    $body['tiles'] = $result['data']['tiles'] ?? [];
                }

                return $this->toolText($id, $result['ok'], (string) json_encode($body));
            }
            $more = $this->extraTool($name, $args, $service);
            if ($more !== null) {
                $body = ['status' => $more['ok'] ? 'success' : 'error', 'message' => $more['message']];
                if ($more['ok']) {
                    $body += $more['data'] ?? [];
                }

                return $this->toolText($id, $more['ok'], (string) json_encode($body));
            }
            if (in_array($name, ['bigdaddy_ads_list', 'bigdaddy_ads_pause', 'bigdaddy_ads_resume'], true)) {
                $ads      = new BigDaddyAdsService($service);
            $ads->setActor($this->tokenName);
                $platform = (string) ($args['platform'] ?? '');
                if ($name === 'bigdaddy_ads_list') {
                    $result = $ads->listCampaigns($platform);
                } elseif ($name === 'bigdaddy_ads_resume') {
                    $result = $ads->resumeCampaign($platform, (string) ($args['campaign_id'] ?? ''), ($args['confirm'] ?? false) === true, (string) ($args['confirm_token'] ?? ''));
                } else {
                    $result = $ads->pauseCampaign($platform, (string) ($args['campaign_id'] ?? ''), ($args['confirm'] ?? false) === true, (string) ($args['confirm_token'] ?? ''));
                }
                $body = ['status' => $result['ok'] ? 'success' : 'error', 'message' => $result['message']];
                if ($result['ok']) {
                    $body += $result['data'] ?? [];
                }

                return $this->toolText($id, $result['ok'], (string) json_encode($body));
            }
        } catch (Throwable $e) {
            log_message('error', 'BigDaddyMcp tool {tool} failed: {class}', ['tool' => $name, 'class' => get_class($e)]);

            return $this->toolText($id, false, '{"status":"error","message":"The tool could not finish."}');
        }

        return $this->rpcError($id, -32602, 'Unknown tool.');
    }

    /**
     * Tools for reports, clients, websites, tracking and setup. There is no delete tool on purpose.
     * Returns null when the name is not one of these tools.
     *
     * @param array<string, mixed> $args
     */
    private function extraTool(string $name, array $args, BigDaddyService $service): ?array
    {
        $needsClient = ['bigdaddy_client_limits', 'bigdaddy_client_share_link', 'bigdaddy_website_add', 'bigdaddy_website_create_gtm', 'bigdaddy_client_rename', 'bigdaddy_website_update'];
        if (in_array($name, $needsClient, true) && $service->clientId() === '') {
            return ['ok' => false, 'status' => 422, 'message' => 'Say which client. Pass client with an id from bigdaddy_clients.'];
        }
        $clients  = new BigDaddyClientService();
        $websites = new BigDaddyWebsiteService();
        $days     = (int) ($args['days'] ?? 7);
        $siteId   = (string) ($args['website_id'] ?? '');
        $module   = (string) ($args['module'] ?? '');

        if ($name === 'bigdaddy_report') {
            if ($module === '' || $module === 'google' || ! isset($service->modules()[$module])) {
                return ['ok' => false, 'status' => 422, 'message' => 'Unknown module. Call bigdaddy_status for the keys.'];
            }

            return $service->report($module, (string) ($args['report'] ?? ''), $days);
        }
        if ($name === 'bigdaddy_connection_test') {
            if ($module === '' || $module === 'google' || ! isset($service->modules()[$module])) {
                return ['ok' => false, 'status' => 422, 'message' => 'Unknown module. Call bigdaddy_status for the keys.'];
            }
            $result = $service->test($module);

            return ['ok' => $result['ok'], 'message' => $result['message'], 'data' => ['tiles' => $result['data']['tiles'] ?? []]];
        }
        if ($name === 'bigdaddy_client_report') {
            if (! in_array($days, [7, 14, 30, 90], true)) {
                $days = 7;
            }
            $report = (new BigDaddyReportService())->build($service, $clients->limits($service->clientId()), $days);

            return ['ok' => true, 'message' => 'Report for the last ' . $days . ' days.', 'data' => ['kpis' => $report['kpis'], 'alerts' => $report['alerts'], 'advice' => $report['insights'], 'problems' => $report['notes']]];
        }
        if ($name === 'bigdaddy_client_add') {
            $result = $clients->add((string) ($args['name'] ?? ''));
            if ($result['ok']) {
                $this->logAi('create', 'platform', 'BigDaddy client added by AI', []);
            }

            return $result;
        }
        if ($name === 'bigdaddy_client_limits') {
            $clients->saveLimits($service->clientId(), (float) ($args['max_spend'] ?? 0), (int) ($args['min_sessions'] ?? 0));
            $this->logAi('update', 'platform', 'BigDaddy client limits saved by AI', ['client_id' => $service->clientId()]);

            return ['ok' => true, 'message' => 'Limits saved.'];
        }
        if ($name === 'bigdaddy_client_share_link') {
            $token = $clients->shareToken($service->clientId());
            if ($token === '') {
                $token = $clients->makeShareToken($service->clientId());
                $this->logAi('update', 'platform', 'BigDaddy client link made by AI', ['client_id' => $service->clientId()]);
            }

            return ['ok' => true, 'message' => 'Read only link.', 'data' => ['url' => site_url('client-view/' . $token)]];
        }
        if ($name === 'bigdaddy_websites_list') {
            $selected = $clients->find($service->clientId());
            $rows     = [];
            foreach ($websites->all() as $row) {
                if ($selected !== null && strtolower($row['client']) !== strtolower($selected['name'])) {
                    continue;
                }
                $rows[] = ['id' => $row['id'], 'client' => $row['client'], 'name' => $row['name'], 'url' => $row['url'], 'measurement_id' => $row['measurement_id'], 'gtm_id' => (string) ($row['gtm_id'] ?? ''), 'search_console' => (string) ($row['gsc'] ?? '')];
            }

            return ['ok' => true, 'message' => count($rows) . ' websites.', 'data' => ['websites' => $rows]];
        }
        if ($name === 'bigdaddy_website_add') {
            $client = $clients->find($service->clientId());
            $url    = (string) ($args['url'] ?? '');
            $mid    = (string) ($args['measurement_id'] ?? '');
            if (($args['create_in_ga4'] ?? false) === true) {
                foreach ($websites->all() as $row) {
                    if (strtolower($row['url']) === strtolower(rtrim(trim($url), '/'))) {
                        return ['ok' => false, 'status' => 422, 'message' => 'This website is already in the list.'];
                    }
                }
                $created = $service->ga4AddStream((string) ($args['name'] ?? ''), $url);
                if (! $created['ok']) {
                    return $created;
                }
                $mid = (string) ($created['data']['measurement_id'] ?? '');
            }
            $result = $websites->add($client['name'], (string) ($args['name'] ?? ''), $url, $mid);
            if ($result['ok']) {
                $this->logAi('create', 'platform', 'BigDaddy website added by AI', ['client_id' => $service->clientId()]);
            }

            return $result;
        }
        if ($name === 'bigdaddy_client_rename') {
            $result = $clients->rename($service->clientId(), (string) ($args['name'] ?? ''));
            if ($result['ok']) {
                $this->logAi('update', 'platform', 'BigDaddy client renamed by AI', ['client_id' => $service->clientId()]);
            }

            return $result;
        }
        if ($name === 'bigdaddy_website_update') {
            $selected = $clients->find($service->clientId());
            $result   = $websites->update($siteId, (string) ($args['name'] ?? ''), (string) ($args['url'] ?? ''), isset($args['measurement_id']) ? (string) $args['measurement_id'] : null, $selected === null ? '' : $selected['name']);
            if ($result['ok']) {
                $this->logAi('update', 'platform', 'BigDaddy website edited by AI', ['client_id' => $service->clientId()]);
            }

            return $result;
        }
        if ($name === 'bigdaddy_connection_get' || $name === 'bigdaddy_connection_save') {
            if ($module === '' || ! isset($service->modules()[$module])) {
                return ['ok' => false, 'status' => 422, 'message' => 'Unknown module. Call bigdaddy_status for the keys.'];
            }
            if ($module === 'google') {
                return ['ok' => false, 'status' => 422, 'message' => 'The Google service account key is saved on the BigDaddy page only.'];
            }
            $fields = [];
            foreach ($service->modules()[$module]['fields'] as $def) {
                $fields[$def['name']] = ! empty($def['secret']);
            }
            if ($name === 'bigdaddy_connection_get') {
                $out = [];
                foreach ($fields as $field => $isSecret) {
                    $out[$field] = $isSecret ? ($service->value($module, $field) !== '' ? 'filled' : 'empty') : $service->value($module, $field);
                }

                return ['ok' => true, 'message' => 'Saved values.', 'data' => ['fields' => $out]];
            }
            $input = [];
            foreach ((array) ($args['fields'] ?? []) as $field => $value) {
                if (! isset($fields[$field]) || $fields[$field] || ! is_scalar($value)) {
                    return ['ok' => false, 'status' => 422, 'message' => 'Field "' . (string) $field . '" cannot be set here. Secret fields are saved on the BigDaddy page only.'];
                }
                $input[$field] = (string) $value;
            }
            foreach ($fields as $field => $isSecret) {
                if (! $isSecret && ! isset($input[$field])) {
                    $input[$field] = $service->value($module, $field);
                }
            }
            $result = $service->save($module, $input);
            if ($result['ok']) {
                $this->logAi('update', 'platform', 'BigDaddy connection edited by AI: ' . $module, ['client_id' => $service->clientId()]);
            }

            return $result;
        }
        if ($name === 'bigdaddy_website_check_code') {
            return $websites->checkInstalled($siteId);
        }
        if ($name === 'bigdaddy_website_create_gtm') {
            $result = $websites->createGtmContainer($siteId, $service);
            if ($result['ok']) {
                $this->logAi('create', 'platform', 'BigDaddy Tag Manager container created by AI', ['client_id' => $service->clientId()]);
            }

            return $result;
        }
        if ($name === 'bigdaddy_website_add_search_console') {
            $result = $websites->searchConsoleSetup($siteId, $service);
            if ($result['ok']) {
                $this->logAi('update', 'platform', 'BigDaddy website added to Search Console by AI', []);
            }

            return $result;
        }
        if ($name === 'bigdaddy_auto_setup') {
            $result = (new BigDaddyAutoSetupService())->run();
            if ($result['ok']) {
                $this->logAi('update', 'platform', 'BigDaddy auto setup run by AI', []);
            }

            return $result;
        }

        return null;
    }

    /** @param array<string, mixed> $metadata */
    private function logAi(string $action, string $module, string $description, array $metadata = []): void
    {
        $metadata['ai_token'] = $this->tokenName;
        log_activity($action, $module, $description, $metadata);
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
