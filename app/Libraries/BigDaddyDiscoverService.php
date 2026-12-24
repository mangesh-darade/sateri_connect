<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\MetaGraph;
use Config\Services;
use Throwable;

/**
 * BigDaddy: find the account IDs of a tool from the saved login, so the admin does not type them.
 * find() returns ['ok', 'status', 'message', 'data' => ['items' => [['label' => string, 'fields' => [field name => value]]]]].
 */
class BigDaddyDiscoverService
{
    /** @var array<string, array> access token result per scope, reused inside one request */
    private array $tokens = [];

    public function __construct(private ?BigDaddyService $service = null)
    {
        $this->service = $service ?? new BigDaddyService();
    }

    public function supported(): array
    {
        return ['gsc', 'gtm', 'merchant', 'gads', 'meta_ads', 'sheets'];
    }

    public function find(string $module): array
    {
        if (! in_array($module, $this->supported(), true)) {
            return ['ok' => false, 'status' => 404, 'message' => 'This tool cannot find its accounts automatically.'];
        }
        if ($module !== 'meta_ads' && ! $this->service->isConfigured('google')) {
            return ['ok' => false, 'status' => 422, 'message' => 'Save the Google service account first.'];
        }

        try {
            if ($module === 'gsc') {
                return $this->findSearchConsole();
            }
            if ($module === 'gtm') {
                return $this->findTagManager();
            }
            if ($module === 'merchant') {
                return $this->findMerchant();
            }
            if ($module === 'gads') {
                return $this->findGoogleAds();
            }
            if ($module === 'meta_ads') {
                return $this->findMeta();
            }

            return $this->findSheets();
        } catch (Throwable $e) {
            log_message('error', 'BigDaddyDiscoverService {module} failed: {class}', ['module' => $module, 'class' => get_class($e)]);

            return ['ok' => false, 'status' => 502, 'message' => 'Could not reach the service. Try again.'];
        }
    }

    private function findSearchConsole(): array
    {
        $got = $this->googleList('https://www.googleapis.com/auth/webmasters.readonly', 'https://searchconsole.googleapis.com/webmasters/v3/sites');
        if (! $got['ok']) {
            return $got;
        }
        $items = [];
        foreach (($got['data']['siteEntry'] ?? []) as $row) {
            if (($row['permissionLevel'] ?? '') === 'siteUnverifiedUser') {
                continue;
            }
            $items[] = ['label' => (string) ($row['siteUrl'] ?? ''), 'fields' => ['site_url' => (string) ($row['siteUrl'] ?? '')]];
        }

        return $this->done($items);
    }

    private function findTagManager(): array
    {
        $scope    = 'https://www.googleapis.com/auth/tagmanager.readonly';
        $accounts = $this->googleList($scope, 'https://tagmanager.googleapis.com/tagmanager/v2/accounts');
        if (! $accounts['ok']) {
            return $accounts;
        }
        $items = [];
        $count = 0;
        foreach (($accounts['data']['account'] ?? []) as $account) {
            if (++$count > 10) {
                break;
            }
            $accountId  = (string) ($account['accountId'] ?? '');
            $containers = $this->googleList($scope, 'https://tagmanager.googleapis.com/tagmanager/v2/accounts/' . rawurlencode($accountId) . '/containers');
            if (! $containers['ok']) {
                continue;
            }
            foreach (($containers['data']['container'] ?? []) as $container) {
                $items[] = [
                    'label'  => (string) ($account['name'] ?? '') . ' / ' . (string) ($container['name'] ?? '') . ' (' . (string) ($container['publicId'] ?? '') . ')',
                    'fields' => ['account_id' => $accountId, 'container_id' => (string) ($container['containerId'] ?? '')],
                ];
            }
        }

        return $this->done($items);
    }

    private function findMerchant(): array
    {
        $got = $this->googleList('https://www.googleapis.com/auth/content', 'https://merchantapi.googleapis.com/accounts/v1/accounts');
        if (! $got['ok']) {
            return $got;
        }
        $items = [];
        foreach (($got['data']['accounts'] ?? []) as $row) {
            $id = preg_replace('/\D+/', '', (string) ($row['name'] ?? '')) ?? '';
            if ($id === '') {
                continue;
            }
            $items[] = ['label' => (string) ($row['accountName'] ?? '') . ' (' . $id . ')', 'fields' => ['merchant_id' => $id]];
        }

        return $this->done($items);
    }

    private function findGoogleAds(): array
    {
        $developerToken = $this->service->value('gads', 'developer_token');
        if ($developerToken === '') {
            return ['ok' => false, 'status' => 422, 'message' => 'Save the Google Ads developer token first.'];
        }
        $version = $this->service->value('gads', 'api_version');
        if ($version === '') {
            $version = 'v20';
        }
        $got = $this->googleList('https://www.googleapis.com/auth/adwords', 'https://googleads.googleapis.com/' . $version . '/customers:listAccessibleCustomers', ['developer-token' => $developerToken]);
        if (! $got['ok']) {
            return $got;
        }
        if (! isset($this->tokens['https://www.googleapis.com/auth/adwords'])) {
            $this->tokens['https://www.googleapis.com/auth/adwords'] = $this->service->googleToken('https://www.googleapis.com/auth/adwords');
        }
        $token = $this->tokens['https://www.googleapis.com/auth/adwords'];
        $items = [];
        $count = 0;
        foreach (($got['data']['resourceNames'] ?? []) as $name) {
            $id = preg_replace('/\D+/', '', (string) $name) ?? '';
            if ($id === '' || ++$count > 10) {
                continue;
            }
            $label = 'Customer ' . $id;
            [$status, $body] = $this->service->googlePost(
                'https://googleads.googleapis.com/' . $version . '/customers/' . $id . '/googleAds:search',
                $token['data']['token'],
                ['query' => 'SELECT customer.descriptive_name, customer.manager FROM customer LIMIT 1'],
                ['developer-token' => $developerToken]
            );
            if ($status === 200) {
                $customer = $body['results'][0]['customer'] ?? [];
                if (! empty($customer['manager'])) {
                    continue;
                }
                if (! empty($customer['descriptiveName'])) {
                    $label = (string) $customer['descriptiveName'] . ' (' . $id . ')';
                }
            }
            $items[] = ['label' => $label, 'fields' => ['customer_id' => $id]];
        }

        return $this->done($items);
    }

    private function findMeta(): array
    {
        $token = $this->service->value('meta_ads', 'access_token');
        if ($token === '') {
            return ['ok' => false, 'status' => 422, 'message' => 'Save the Meta access token first.'];
        }
        $client   = Services::curlrequest(['timeout' => 30, 'http_errors' => false], null, null, false);
        $response = $client->request('GET', MetaGraph::base() . '/me/adaccounts', [
            'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
            'query'   => ['fields' => 'account_id,name', 'limit' => 100],
        ]);
        $status = $response->getStatusCode();
        $body   = json_decode((string) $response->getBody(), true);
        if ($status !== 200 || ! is_array($body)) {
            log_message('error', 'BigDaddy Meta discover HTTP {code}', ['code' => $status]);

            return ['ok' => false, 'status' => 502, 'message' => 'Meta did not accept the token. It needs the ads_read permission.'];
        }
        $items = [];
        foreach (($body['data'] ?? []) as $row) {
            $id = preg_replace('/\D+/', '', (string) ($row['account_id'] ?? '')) ?? '';
            if ($id !== '') {
                $items[] = ['label' => (string) ($row['name'] ?? '') . ' (' . $id . ')', 'fields' => ['ad_account_id' => $id]];
            }
        }

        return $this->done($items);
    }

    private function findSheets(): array
    {
        $query = rawurlencode("mimeType='application/vnd.google-apps.spreadsheet'");
        $got   = $this->googleList('https://www.googleapis.com/auth/drive.metadata.readonly', 'https://www.googleapis.com/drive/v3/files?pageSize=50&fields=files(id,name)&q=' . $query, [], 'Access denied. Turn on the Google Drive API in the Google Cloud project, and share the sheet with the service account email.');
        if (! $got['ok']) {
            return $got;
        }
        $items = [];
        foreach (($got['data']['files'] ?? []) as $row) {
            $items[] = ['label' => (string) ($row['name'] ?? ''), 'fields' => ['spreadsheet_id' => (string) ($row['id'] ?? '')]];
        }

        return $this->done($items);
    }

    /** GET one Google list URL with the service account token. */
    private function googleList(string $scope, string $url, array $headers = [], string $deniedMessage = ''): array
    {
        if (! isset($this->tokens[$scope])) {
            $this->tokens[$scope] = $this->service->googleToken($scope);
        }
        $token = $this->tokens[$scope];
        if (! $token['ok']) {
            return $token;
        }
        [$status, $body] = $this->service->googleGet($url, $token['data']['token'], $headers);
        if ($status === 403 && $deniedMessage !== '') {
            return ['ok' => false, 'status' => 403, 'message' => $deniedMessage];
        }
        if ($status !== 200) {
            return $this->service->googleError($status);
        }

        return ['ok' => true, 'status' => 200, 'message' => '', 'data' => $body];
    }

    private function done(array $items): array
    {
        if ($items === []) {
            return ['ok' => true, 'status' => 200, 'message' => 'Nothing found. Add the service account email (or give the token access) in that product first.', 'data' => ['items' => []]];
        }

        return ['ok' => true, 'status' => 200, 'message' => count($items) . ' found.', 'data' => ['items' => $items]];
    }
}
