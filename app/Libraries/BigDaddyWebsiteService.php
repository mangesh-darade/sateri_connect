<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\Services;
use Throwable;

/**
 * BigDaddy website list (platform level): which client owns which website and its GA4 Measurement ID.
 * Kept as one JSON list in the master platform setting bd_websites. Methods return
 * ['ok' => bool, 'status' => int, 'message' => string, 'data'? => array].
 */
class BigDaddyWebsiteService
{
    private const KEY = 'bd_websites';

    private const MAX = 300;

    /** @return list<array{id: string, client: string, name: string, url: string, measurement_id: string}> */
    public function all(): array
    {
        $list = json_decode((new MasterTenantRepository())->getPlatformSetting(self::KEY), true);

        return is_array($list) ? $list : [];
    }

    public function add(string $client, string $name, string $url, string $measurementId): array
    {
        $client        = trim($client);
        $name          = trim($name);
        $url           = rtrim(trim($url), '/');
        $measurementId = strtoupper(trim($measurementId));
        if ($client === '' || strlen($client) > 100) {
            return ['ok' => false, 'status' => 422, 'message' => 'Client name is required (up to 100 characters).'];
        }
        if ($name === '' || strlen($name) > 100) {
            return ['ok' => false, 'status' => 422, 'message' => 'Website name is required (up to 100 characters).'];
        }
        if (strlen($url) > 200 || preg_match('#^https?://[A-Za-z0-9.-]+\.[A-Za-z]{2,}(/[^\s]*)?$#', $url) !== 1) {
            return ['ok' => false, 'status' => 422, 'message' => 'Enter the website address like https://www.example.com'];
        }
        if ($measurementId !== '' && preg_match('/^G-[A-Z0-9]{4,20}$/', $measurementId) !== 1) {
            return ['ok' => false, 'status' => 422, 'message' => 'Measurement ID looks like G-XXXXXXXXXX.'];
        }

        $list = $this->all();
        if (count($list) >= self::MAX) {
            return ['ok' => false, 'status' => 422, 'message' => 'The website list is full.'];
        }
        foreach ($list as $row) {
            if (strtolower($row['url']) === strtolower($url)) {
                return ['ok' => false, 'status' => 422, 'message' => 'This website is already in the list.'];
            }
        }
        $list[] = ['id' => bin2hex(random_bytes(4)), 'client' => $client, 'name' => $name, 'url' => $url, 'measurement_id' => $measurementId];
        $this->save($list);

        return ['ok' => true, 'status' => 200, 'message' => 'Website saved.'];
    }

    /**
     * Create a Tag Manager web container for one listed website, in the selected client's GTM account,
     * and keep its public ID (GTM-XXXX) on the website row.
     */
    public function createGtmContainer(string $id, BigDaddyService $service): array
    {
        $list  = $this->all();
        $index = null;
        foreach ($list as $i => $row) {
            if ($row['id'] === $id) {
                $index = $i;
            }
        }
        if ($index === null) {
            return ['ok' => false, 'status' => 404, 'message' => 'Website not found.'];
        }
        if (! empty($list[$index]['gtm_id'])) {
            return ['ok' => false, 'status' => 422, 'message' => 'This website already has a Tag Manager container.'];
        }
        $account = $service->value('gtm', 'account_id');
        if ($account === '' || ! $service->isConfigured('google')) {
            return ['ok' => false, 'status' => 422, 'message' => 'Save the Google service account and this client\'s Tag Manager account ID first (Tag Manager page, Find my account).'];
        }

        try {
            $token = $service->googleToken('https://www.googleapis.com/auth/tagmanager.edit.containers');
            if (! $token['ok']) {
                return $token;
            }
            [$status, $body] = $service->googlePost(
                'https://tagmanager.googleapis.com/tagmanager/v2/accounts/' . rawurlencode($account) . '/containers',
                $token['data']['token'],
                ['name' => $list[$index]['name'], 'usageContext' => ['web']]
            );
        } catch (Throwable $e) {
            log_message('error', 'BigDaddyWebsiteService GTM create failed: {class}', ['class' => get_class($e)]);

            return ['ok' => false, 'status' => 502, 'message' => 'Could not reach Google. Try again.'];
        }
        $publicId = (string) ($body['publicId'] ?? '');
        if ($status === 403 || $status === 401) {
            return ['ok' => false, 'status' => 403, 'message' => 'Google refused. The service account needs Publish or Edit access on this Tag Manager account.'];
        }
        if ($status !== 200 || preg_match('/^GTM-[A-Z0-9]+$/', $publicId) !== 1) {
            return ['ok' => false, 'status' => 502, 'message' => 'Google did not create the container (HTTP ' . $status . ').'];
        }

        $list[$index]['gtm_id'] = $publicId;
        $this->save($list);

        return ['ok' => true, 'status' => 200, 'message' => 'Tag Manager container ' . $publicId . ' created.'];
    }

    /**
     * Add one listed website to Search Console and verify it. Verification tries the Tag Manager container,
     * then the GA4 Measurement ID, then a meta tag. When it needs the meta tag, the tag is returned in the message.
     */
    public function searchConsoleSetup(string $id, BigDaddyService $service): array
    {
        $list  = $this->all();
        $index = null;
        foreach ($list as $i => $row) {
            if ($row['id'] === $id) {
                $index = $i;
            }
        }
        if ($index === null) {
            return ['ok' => false, 'status' => 404, 'message' => 'Website not found.'];
        }
        if (! empty($list[$index]['gsc'])) {
            return ['ok' => false, 'status' => 422, 'message' => 'This website is already verified in Search Console.'];
        }
        if (! $service->isConfigured('google')) {
            return ['ok' => false, 'status' => 422, 'message' => 'Save the Google service account first.'];
        }

        $site = $list[$index]['url'] . '/';
        try {
            $add = $service->googleToken('https://www.googleapis.com/auth/webmasters');
            if (! $add['ok']) {
                return $add;
            }
            $client   = Services::curlrequest(['timeout' => 30, 'http_errors' => false], null, null, false);
            $response = $client->request('PUT', 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode($site), ['headers' => ['Authorization' => 'Bearer ' . $add['data']['token']]]);
            if ($response->getStatusCode() >= 300) {
                log_message('error', 'BigDaddy Search Console add HTTP {code}', ['code' => $response->getStatusCode()]);

                return ['ok' => false, 'status' => 403, 'message' => 'Google refused. Turn on the Search Console API for the Google Cloud project.'];
            }

            $verify = $service->googleToken('https://www.googleapis.com/auth/siteverification');
            if (! $verify['ok']) {
                return $verify;
            }
            $methods = [];
            if (! empty($list[$index]['gtm_id'])) {
                $methods[] = 'TAG_MANAGER';
            }
            if ($list[$index]['measurement_id'] !== '') {
                $methods[] = 'ANALYTICS';
            }
            $methods[] = 'META';
            $body      = ['site' => ['type' => 'SITE', 'identifier' => $site]];
            foreach ($methods as $method) {
                [$status] = $service->googlePost('https://www.googleapis.com/siteVerification/v1/webResource?verificationMethod=' . $method, $verify['data']['token'], $body);
                if ($status === 200) {
                    $list[$index]['gsc'] = 'verified';
                    $this->save($list);

                    return ['ok' => true, 'status' => 200, 'message' => 'Added to Search Console and verified (' . $method . ').'];
                }
            }
            [$status, $token] = $service->googlePost('https://www.googleapis.com/siteVerification/v1/token', $verify['data']['token'], ['site' => $body['site'], 'verificationMethod' => 'META']);
        } catch (Throwable $e) {
            log_message('error', 'BigDaddyWebsiteService Search Console setup failed: {class}', ['class' => get_class($e)]);

            return ['ok' => false, 'status' => 502, 'message' => 'Could not reach Google. Try again.'];
        }
        $tag = (string) ($token['token'] ?? '');
        if ($status === 200 && $tag !== '' && strlen($tag) <= 500) {
            return ['ok' => false, 'status' => 200, 'message' => 'Added to Search Console but not verified yet. Put this in the head of the home page, then click again: ' . $tag];
        }

        return ['ok' => false, 'status' => 403, 'message' => 'Added to Search Console but it could not be verified. Turn on the Site Verification API in the Google Cloud project.'];
    }

    /**
     * Change the name, address or Measurement ID of a listed website. An empty name or address keeps the saved one;
     * a null Measurement ID keeps it, an empty one clears it.
     * $onlyClient (a client name) limits the change to that client's websites.
     */
    public function update(string $id, string $name, string $url, ?string $measurementId, string $onlyClient = ''): array
    {
        $name          = trim($name);
        $url           = rtrim(trim($url), '/');
        $measurementId = $measurementId === null ? null : strtoupper(trim($measurementId));
        $list          = $this->all();
        $index         = null;
        foreach ($list as $i => $row) {
            if ($row['id'] === $id && ($onlyClient === '' || strtolower($row['client']) === strtolower($onlyClient))) {
                $index = $i;
            }
        }
        if ($index === null) {
            return ['ok' => false, 'status' => 404, 'message' => 'Website not found.'];
        }
        if ($name === '') {
            $name = $list[$index]['name'];
        }
        if ($url === '') {
            $url = $list[$index]['url'];
        }
        if (strlen($name) > 100) {
            return ['ok' => false, 'status' => 422, 'message' => 'Website name can be up to 100 characters.'];
        }
        if (strlen($url) > 200 || preg_match('#^https?://[A-Za-z0-9.-]+\.[A-Za-z]{2,}(/[^\s]*)?$#', $url) !== 1) {
            return ['ok' => false, 'status' => 422, 'message' => 'Enter the website address like https://www.example.com'];
        }
        if ($measurementId !== null && $measurementId !== '' && preg_match('/^G-[A-Z0-9]{4,20}$/', $measurementId) !== 1) {
            return ['ok' => false, 'status' => 422, 'message' => 'Measurement ID looks like G-XXXXXXXXXX.'];
        }
        foreach ($list as $i => $row) {
            if ($i !== $index && strtolower($row['url']) === strtolower($url)) {
                return ['ok' => false, 'status' => 422, 'message' => 'This website is already in the list.'];
            }
        }
        if (strtolower($url) !== strtolower($list[$index]['url'])) {
            unset($list[$index]['gsc']);
        }
        $list[$index]['name']           = $name;
        $list[$index]['url']            = $url;
        if ($measurementId !== null) {
            $list[$index]['measurement_id'] = $measurementId;
        }
        $this->save($list);

        return ['ok' => true, 'status' => 200, 'message' => 'Website saved.'];
    }

    /** Keep the websites of a renamed client together. */
    public function renameClient(string $old, string $new): void
    {
        $list    = $this->all();
        $changed = false;
        foreach ($list as $i => $row) {
            if (strtolower($row['client']) === strtolower($old)) {
                $list[$i]['client'] = $new;
                $changed            = true;
            }
        }
        if ($changed) {
            $this->save($list);
        }
    }

    public function remove(string $id): array
    {
        $list = $this->all();
        $kept = [];
        foreach ($list as $row) {
            if ($row['id'] !== $id) {
                $kept[] = $row;
            }
        }
        if (count($kept) === count($list)) {
            return ['ok' => false, 'status' => 404, 'message' => 'Website not found.'];
        }
        $this->save($kept);

        return ['ok' => true, 'status' => 200, 'message' => 'Website removed from the list. The GA4 website is not deleted.'];
    }

    /** Copy the websites of every GA4 property the service account can see into the list (client = GA4 account name), skipping addresses already listed. */
    public function importFromGa4(BigDaddyService $service): array
    {
        $accounts = $service->ga4Accounts(true);
        if (! $accounts['ok']) {
            return $accounts;
        }
        $added      = 0;
        $properties = 0;
        foreach ($accounts['data']['accounts'] as $account) {
            $client = $account['name'] !== '' ? $account['name'] : 'Not assigned';
            foreach ($account['properties'] as $property) {
                if (++$properties > 50) {
                    break 2;
                }
                $streams = $service->ga4Streams(true, $property['property_id']);
                if (! $streams['ok']) {
                    continue;
                }
                foreach ($streams['data']['streams'] as $stream) {
                    $result = $this->add($client, $stream['name'] !== '' ? $stream['name'] : $stream['url'], $stream['url'], $stream['measurement_id']);
                    if ($result['ok']) {
                        $added++;
                    }
                }
            }
        }

        return ['ok' => true, 'status' => 200, 'message' => $added . ' websites imported from ' . $properties . ' GA4 properties. The GA4 account name is used as the client.'];
    }

    /** Look for the Measurement ID in the home page of one listed website. */
    public function checkInstalled(string $id): array
    {
        $site = null;
        foreach ($this->all() as $row) {
            if ($row['id'] === $id) {
                $site = $row;
            }
        }
        if ($site === null) {
            return ['ok' => false, 'status' => 404, 'message' => 'Website not found.'];
        }
        if ($site['measurement_id'] === '') {
            return ['ok' => false, 'status' => 422, 'message' => 'This website has no Measurement ID yet.'];
        }

        $url  = $site['url'];
        $body = '';
        try {
            $client = Services::curlrequest(['timeout' => 10, 'http_errors' => false, 'allow_redirects' => false], null, null, false);
            for ($hop = 0; $hop < 3; $hop++) {
                if (! $this->isPublicHost($url)) {
                    return ['ok' => false, 'status' => 422, 'message' => 'The website address is not a public address.'];
                }
                $response = $client->request('GET', $url, ['headers' => ['User-Agent' => 'BigDaddy-CodeCheck']]);
                $status   = $response->getStatusCode();
                if ($status >= 300 && $status < 400 && $response->getHeaderLine('Location') !== '') {
                    $next = $response->getHeaderLine('Location');
                    if (str_starts_with($next, '/')) {
                        $next = (string) parse_url($url, PHP_URL_SCHEME) . '://' . (string) parse_url($url, PHP_URL_HOST) . $next;
                    }
                    $url = $next;
                    continue;
                }
                $body = substr((string) $response->getBody(), 0, 500000);
                break;
            }
        } catch (Throwable $e) {
            log_message('error', 'BigDaddyWebsiteService check failed: {class}', ['class' => get_class($e)]);

            return ['ok' => false, 'status' => 502, 'message' => 'Could not open the website.'];
        }

        if ($body !== '' && strpos($body, $site['measurement_id']) !== false) {
            return ['ok' => true, 'status' => 200, 'message' => 'Tracking code found on the home page.'];
        }

        return ['ok' => false, 'status' => 200, 'message' => 'Code not found on the home page. It may be added through Tag Manager, or not added yet.'];
    }

    private function save(array $list): void
    {
        (new MasterTenantRepository())->setPlatformSetting(self::KEY, (string) json_encode(array_values($list)));
    }

    private function isPublicHost(string $url): bool
    {
        if (preg_match('#^https?://#i', $url) !== 1) {
            return false;
        }
        $host = (string) parse_url($url, PHP_URL_HOST);
        if ($host === '') {
            return false;
        }
        $ips = gethostbynamel($host);
        if ($ips === false || $ips === []) {
            return false;
        }
        $v6 = dns_get_record($host, DNS_AAAA);
        if (is_array($v6)) {
            foreach ($v6 as $record) {
                $ips[] = (string) ($record['ipv6'] ?? '');
            }
        }
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }
}
