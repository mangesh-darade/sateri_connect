<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\MetaGraph;
use Config\Services;
use Throwable;

/**
 * BigDaddy ad actions for the AI (MCP): list campaigns and pause one, on Meta Ads or Google Ads.
 * Uses the connections saved in BigDaddy. The token or service account needs write rights on the ad account.
 * Methods return ['ok' => bool, 'status' => int, 'message' => string, 'data'? => array].
 */
class BigDaddyAdsService
{
    /** Name of the AI token that asked, written to the activity log. */
    private string $actor = '';

    public function __construct(private BigDaddyService $service)
    {
    }

    public function setActor(string $actor): void
    {
        $this->actor = $actor;
    }

    public function platforms(): array
    {
        return ['meta_ads', 'gads'];
    }

    /** Campaigns of the configured ad account: id, name, status. */
    public function listCampaigns(string $platform): array
    {
        if (! $this->checkPlatform($platform)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Platform must be meta_ads or gads, and it must be set up in BigDaddy.'];
        }

        try {
            if ($platform === 'meta_ads') {
                return $this->metaList();
            }

            return $this->googleList();
        } catch (Throwable $e) {
            log_message('error', 'BigDaddyAdsService list {platform} failed: {class}', ['platform' => $platform, 'class' => get_class($e)]);

            return ['ok' => false, 'status' => 502, 'message' => 'Could not reach the ad platform. Try again.'];
        }
    }

    /** Pause one campaign. Without $confirm nothing changes: the campaign is returned so the user can agree. */
    public function pauseCampaign(string $platform, string $campaignId, bool $confirm, string $token = ''): array
    {
        return $this->changeStatus($platform, $campaignId, true, $confirm, $token);
    }

    /** Start a paused campaign again (ad spend starts). Without $confirm nothing changes. */
    public function resumeCampaign(string $platform, string $campaignId, bool $confirm, string $token = ''): array
    {
        return $this->changeStatus($platform, $campaignId, false, $confirm, $token);
    }

    /** Confirm code for one campaign and one action, valid for 5 to 10 minutes. It proves the preview step was done. */
    private function confirmToken(string $platform, string $campaignId, bool $pause, int $window): string
    {
        $data = $platform . '|' . $campaignId . '|' . $this->service->clientId() . '|' . ($pause ? 'pause' : 'resume') . '|' . $window;

        return substr(hash_hmac('sha256', $data, (string) config('Encryption')->key), 0, 24);
    }

    private function changeStatus(string $platform, string $campaignId, bool $pause, bool $confirm, string $token = ''): array
    {
        if (! $this->checkPlatform($platform)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Platform must be meta_ads or gads, and it must be set up in BigDaddy.'];
        }
        if (preg_match('/^\d{1,20}$/', $campaignId) !== 1) {
            return ['ok' => false, 'status' => 422, 'message' => 'Campaign id must be numbers only.'];
        }

        try {
            $lookup = $platform === 'meta_ads' ? $this->metaFind($campaignId) : $this->googleFind($campaignId);
        } catch (Throwable $e) {
            log_message('error', 'BigDaddyAdsService find {platform} failed: {class}', ['platform' => $platform, 'class' => get_class($e)]);

            return ['ok' => false, 'status' => 502, 'message' => 'Could not reach the ad platform. Try again.'];
        }
        if (! $lookup['ok']) {
            return $lookup;
        }
        $found = $lookup['data']['campaign'];
        if ($found === null) {
            return ['ok' => false, 'status' => 404, 'message' => 'That campaign is not in the connected ad account.'];
        }

        $word       = $pause ? 'pause' : 'resume';
        $liveStatus = $platform === 'meta_ads' ? 'ACTIVE' : 'ENABLED';
        $target     = $pause ? 'PAUSED' : $liveStatus;
        if ($found['status'] === $target) {
            return ['ok' => true, 'status' => 200, 'message' => 'Campaign "' . $found['name'] . '" is already ' . ($pause ? 'paused' : 'running') . '.', 'data' => ['campaign' => $found]];
        }
        if (in_array($found['status'], ['ARCHIVED', 'DELETED', 'REMOVED'], true)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Campaign "' . $found['name'] . '" is ' . strtolower($found['status']) . ' and cannot be changed.'];
        }
        $window = (int) floor(time() / 300);
        $valid  = $token !== '' && (hash_equals($this->confirmToken($platform, $campaignId, $pause, $window), $token) || hash_equals($this->confirmToken($platform, $campaignId, $pause, $window - 1), $token));
        if (! $confirm || ! $valid) {
            $note = $pause ? '' : ' This starts ad spend.';

            return [
                'ok'      => true,
                'status'  => 200,
                'message' => 'Not changed yet. Ask the user to confirm, then call again with confirm=true and confirm_token from this reply to ' . $word . ' "' . $found['name'] . '" (now ' . $found['status'] . ').' . $note,
                'data'    => ['campaign' => $found, 'needs_confirm' => true, 'confirm_token' => $this->confirmToken($platform, $campaignId, $pause, $window)],
            ];
        }

        try {
            if ($platform === 'meta_ads') {
                $result = $this->metaSetStatus($campaignId, $pause ? 'PAUSED' : 'ACTIVE');
            } else {
                $result = $this->googleSetStatus($campaignId, $pause ? 'PAUSED' : 'ENABLED');
            }
        } catch (Throwable $e) {
            log_message('error', 'BigDaddyAdsService {word} {platform} failed: {class}', ['word' => $word, 'platform' => $platform, 'class' => get_class($e)]);

            return ['ok' => false, 'status' => 502, 'message' => 'Could not reach the ad platform. Try again.'];
        }
        if ($result['ok']) {
            try {
                log_activity('update', 'platform', 'BigDaddy AI ' . ($pause ? 'paused' : 'resumed') . ' ad campaign ' . $campaignId . ' on ' . $platform, ['campaign' => $found['name'], 'client_id' => $this->service->clientId(), 'ai_token' => $this->actor]);
            } catch (Throwable $e) {
                log_message('error', 'BigDaddyAdsService activity log failed: {class}', ['class' => get_class($e)]);
            }
            $result['message'] = ($pause ? 'Paused' : 'Resumed') . ' campaign "' . $found['name'] . '".';
        }

        return $result;
    }

    private function checkPlatform(string $platform): bool
    {
        return in_array($platform, $this->platforms(), true) && $this->service->isConfigured($platform) && ($platform !== 'gads' || $this->service->isConfigured('google'));
    }

    /** True only when Meta says it has no such object for this token (deleted, mistyped or another account's). */
    public static function isMissingObject(array $body, int $status): bool
    {
        $code = (int) ($body['error']['code'] ?? 0);

        return $status === 404 || $code === 803 || ($code === 100 && (int) ($body['error']['error_subcode'] ?? 0) === 33);
    }

    /** What to tell the user about a failed Meta call. The connection used here is the one saved in BigDaddy. */
    public static function metaError(array $body, int $status): array
    {
        $code = (int) ($body['error']['code'] ?? 0);
        if ($status === 401 || $code === 190) {
            return ['ok' => false, 'status' => 502, 'message' => 'The Meta access token is invalid or expired. Update it in BigDaddy.'];
        }
        if (in_array($code, [4, 17, 32, 613, 80004], true)) {
            return ['ok' => false, 'status' => 429, 'message' => 'Meta rate limit reached. Nothing was changed. Try again in a few minutes.'];
        }

        $permission = $status === 403 || in_array($code, [10, 200, 294], true);
        if (AdsService::userMessage($body) !== '') {
            $message = 'Meta says: ' . AdsService::userMessage($body);
        } elseif ($permission) {
            $message = 'Meta refused the request. The token needs ads_management permission and access to this ad account.';
        } else {
            $message = 'Meta did not accept the request' . ($code > 0 ? ' (error ' . $code . ')' : '') . '. Check the token and ad account in BigDaddy and try again.';
        }

        return ['ok' => false, 'status' => $permission ? 403 : 502, 'message' => $message];
    }

    private function metaList(): array
    {
        $account   = $this->service->value('meta_ads', 'ad_account_id');
        $campaigns = [];
        $after     = '';
        for ($page = 0; $page < 10; $page++) {
            $params = ['fields' => 'id,name,effective_status', 'limit' => 200];
            if ($after !== '') {
                $params['after'] = $after;
            }
            [$status, $body] = $this->metaCall('GET', '/act_' . $account . '/campaigns', $params);
            if ($status !== 200) {
                return self::metaError($body, $status);
            }
            foreach (($body['data'] ?? []) as $row) {
                $campaigns[] = ['id' => (string) ($row['id'] ?? ''), 'name' => (string) ($row['name'] ?? ''), 'status' => strtoupper((string) ($row['effective_status'] ?? ''))];
            }
            $after = isset($body['paging']['next']) ? (string) ($body['paging']['cursors']['after'] ?? '') : '';
            if ($after === '') {
                break;
            }
        }

        return ['ok' => true, 'status' => 200, 'message' => count($campaigns) . ' campaigns.', 'data' => ['campaigns' => $campaigns]];
    }

    /** One campaign by id, only if it belongs to the configured ad account. data.campaign is null when not found. */
    private function metaFind(string $campaignId): array
    {
        [$status, $body] = $this->metaCall('GET', '/' . $campaignId, ['fields' => 'id,name,effective_status,account_id']);
        if (self::isMissingObject($body, $status)) {
            return ['ok' => true, 'status' => 200, 'message' => '', 'data' => ['campaign' => null]];
        }
        if ($status !== 200) {
            return self::metaError($body, $status);
        }
        $account = preg_replace('/\D+/', '', (string) ($body['account_id'] ?? '')) ?? '';
        if ($account !== $this->service->value('meta_ads', 'ad_account_id')) {
            return ['ok' => true, 'status' => 200, 'message' => '', 'data' => ['campaign' => null]];
        }
        $campaign = ['id' => (string) ($body['id'] ?? ''), 'name' => (string) ($body['name'] ?? ''), 'status' => strtoupper((string) ($body['effective_status'] ?? ''))];

        return ['ok' => true, 'status' => 200, 'message' => '', 'data' => ['campaign' => $campaign]];
    }

    private function metaSetStatus(string $campaignId, string $newStatus): array
    {
        [$status, $body] = $this->metaCall('POST', '/' . $campaignId, ['status' => $newStatus]);
        if ($status !== 200) {
            return self::metaError($body, $status);
        }

        return ['ok' => true, 'status' => 200, 'message' => ''];
    }

    private function metaCall(string $method, string $path, array $params): array
    {
        $client   = Services::curlrequest(['timeout' => 30, 'http_errors' => false], null, null, false);
        $options  = ['headers' => ['Authorization' => 'Bearer ' . $this->service->value('meta_ads', 'access_token'), 'Accept' => 'application/json']];
        $options[$method === 'GET' ? 'query' : 'form_params'] = $params;
        $response = $client->request($method, MetaGraph::base() . $path, $options);
        $status   = $response->getStatusCode();
        $body     = json_decode((string) $response->getBody(), true);
        if ($status >= 400) {
            log_message('error', 'BigDaddy Meta ads HTTP {http} code {code} subcode {subcode}', ['http' => $status, 'code' => (int) ($body['error']['code'] ?? 0), 'subcode' => (int) ($body['error']['error_subcode'] ?? 0)]);
        }

        return [$status, is_array($body) ? $body : []];
    }

    private function googleHeaders(): array
    {
        $headers = ['developer-token' => $this->service->value('gads', 'developer_token')];
        $login   = $this->service->value('gads', 'login_customer_id');
        if ($login !== '') {
            $headers['login-customer-id'] = $login;
        }

        return $headers;
    }

    private function googleBase(): string
    {
        $version = $this->service->value('gads', 'api_version');
        if ($version === '') {
            $version = 'v20';
        }

        return 'https://googleads.googleapis.com/' . $version . '/customers/' . $this->service->value('gads', 'customer_id');
    }

    private function googleList(): array
    {
        $token = $this->service->googleToken('https://www.googleapis.com/auth/adwords');
        if (! $token['ok']) {
            return $token;
        }
        $campaigns = [];
        $pageToken = '';
        for ($page = 0; $page < 10; $page++) {
            $query = ['query' => "SELECT campaign.id, campaign.name, campaign.status FROM campaign WHERE campaign.status != 'REMOVED'"];
            if ($pageToken !== '') {
                $query['pageToken'] = $pageToken;
            }
            [$status, $body] = $this->service->googlePost($this->googleBase() . '/googleAds:search', $token['data']['token'], $query, $this->googleHeaders());
            if ($status !== 200) {
                return $this->service->googleError($status);
            }
            foreach (($body['results'] ?? []) as $row) {
                $campaigns[] = [
                    'id'     => (string) ($row['campaign']['id'] ?? ''),
                    'name'   => (string) ($row['campaign']['name'] ?? ''),
                    'status' => strtoupper((string) ($row['campaign']['status'] ?? '')),
                ];
            }
            $pageToken = (string) ($body['nextPageToken'] ?? '');
            if ($pageToken === '') {
                break;
            }
        }

        return ['ok' => true, 'status' => 200, 'message' => count($campaigns) . ' campaigns.', 'data' => ['campaigns' => $campaigns]];
    }

    private function googleFind(string $campaignId): array
    {
        $token = $this->service->googleToken('https://www.googleapis.com/auth/adwords');
        if (! $token['ok']) {
            return $token;
        }
        [$status, $body] = $this->service->googlePost(
            $this->googleBase() . '/googleAds:search',
            $token['data']['token'],
            ['query' => 'SELECT campaign.id, campaign.name, campaign.status FROM campaign WHERE campaign.id = ' . $campaignId . " AND campaign.status != 'REMOVED'"],
            $this->googleHeaders()
        );
        if ($status !== 200) {
            return $this->service->googleError($status);
        }
        $row = $body['results'][0]['campaign'] ?? null;
        if ($row === null) {
            return ['ok' => true, 'status' => 200, 'message' => '', 'data' => ['campaign' => null]];
        }
        $campaign = ['id' => (string) ($row['id'] ?? ''), 'name' => (string) ($row['name'] ?? ''), 'status' => strtoupper((string) ($row['status'] ?? ''))];

        return ['ok' => true, 'status' => 200, 'message' => '', 'data' => ['campaign' => $campaign]];
    }

    private function googleSetStatus(string $campaignId, string $newStatus): array
    {
        $token = $this->service->googleToken('https://www.googleapis.com/auth/adwords');
        if (! $token['ok']) {
            return $token;
        }
        $customer = $this->service->value('gads', 'customer_id');
        [$status] = $this->service->googlePost(
            $this->googleBase() . '/campaigns:mutate',
            $token['data']['token'],
            ['operations' => [['updateMask' => 'status', 'update' => ['resourceName' => 'customers/' . $customer . '/campaigns/' . $campaignId, 'status' => $newStatus]]]],
            $this->googleHeaders()
        );
        if ($status !== 200) {
            return ['ok' => false, 'status' => 403, 'message' => 'Google refused the change. The service account needs Standard or Admin access on the ad account.'];
        }

        return ['ok' => true, 'status' => 200, 'message' => ''];
    }
}
