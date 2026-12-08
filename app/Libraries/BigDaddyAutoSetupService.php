<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * BigDaddy auto setup for an agency: makes one client per GA4 account, then fills each client's
 * GA4 property, Search Console site, Meta ad account and Google Ads account by matching names and website addresses.
 * Only empty fields are filled; saved values are never replaced.
 * Returns ['ok' => bool, 'status' => int, 'message' => string, 'data' => ['lines' => list<string>]].
 */
class BigDaddyAutoSetupService
{
    public function run(): array
    {
        $shared  = new BigDaddyService(null, '');
        $clients = new BigDaddyClientService();
        $lines   = [];

        $accounts = $shared->ga4Accounts(true);
        if (! $accounts['ok']) {
            return $accounts;
        }

        $created = 0;
        $linked  = 0;
        foreach ($accounts['data']['accounts'] as $account) {
            $name = trim((string) $account['name']);
            if ($name === '' || $account['properties'] === []) {
                continue;
            }
            $client = $this->findClientByName($clients, $name);
            if ($client === null) {
                $client = $this->findClientByProperty($clients, $account['properties']);
            }
            if ($client === null) {
                $added = $clients->add($name);
                if (! $added['ok']) {
                    $lines[] = $name . ': ' . $added['message'];
                    continue;
                }
                $created++;
                $client = $clients->find($added['data']['id']);
            }
            $service = new BigDaddyService(null, $client['id']);
            if ($service->value('ga4', 'property_id') === '') {
                $saved = $service->save('ga4', ['property_id' => (string) $account['properties'][0]['property_id']]);
                if ($saved['ok']) {
                    $linked++;
                }
            }
        }
        $lines[] = $created . ' clients created, GA4 linked for ' . $linked . '.';

        (new BigDaddyWebsiteService())->importFromGa4($shared);

        $finder = new BigDaddyDiscoverService($shared);
        $lines  = array_merge($lines, $this->match($finder->find('gsc'), 'Search Console', 'gsc', 'site_url', $clients, true));
        $lines  = array_merge($lines, $this->match($finder->find('meta_ads'), 'Meta Ads', 'meta_ads', 'ad_account_id', $clients, false));
        $lines  = array_merge($lines, $this->match($finder->find('gads'), 'Google Ads', 'gads', 'customer_id', $clients, false));

        return ['ok' => true, 'status' => 200, 'message' => 'Auto setup finished.', 'data' => ['lines' => $lines]];
    }

    /** Match found accounts to clients and fill the empty field. */
    private function match(array $found, string $label, string $module, string $field, BigDaddyClientService $clients, bool $byWebsite): array
    {
        if (! $found['ok']) {
            return [$label . ': ' . $found['message']];
        }

        $websites = (new BigDaddyWebsiteService())->all();
        $filled   = 0;
        $left     = [];
        foreach ($found['data']['items'] as $item) {
            $matches = [];
            foreach ($clients->all() as $client) {
                $key = $this->normalize($client['name']);
                if ($key !== '' && strlen($key) >= 4 && str_contains($this->normalize($item['label']), $key)) {
                    $matches[$client['id']] = true;
                }
                if ($byWebsite) {
                    foreach ($websites as $site) {
                        if ($site['client'] === $client['name'] && $this->sameHost($site['url'], $item['label'])) {
                            $matches[$client['id']] = true;
                        }
                    }
                }
            }
            if (count($matches) !== 1) {
                $left[] = $item['label'];
                continue;
            }
            $clientId = (string) array_key_first($matches);
            $service  = new BigDaddyService(null, $clientId);
            if ($service->value($module, $field) !== '') {
                continue;
            }
            $saved = $service->save($module, [$field => (string) $item['fields'][$field]]);
            if ($saved['ok']) {
                $filled++;
            } else {
                $left[] = $item['label'];
            }
        }

        $line = $label . ': ' . $filled . ' linked.';
        if ($left !== []) {
            $line .= ' Not matched (set by hand on the client): ' . implode(', ', array_slice($left, 0, 8)) . (count($left) > 8 ? ' and more.' : '.');
        }

        return [$line];
    }

    private function findClientByName(BigDaddyClientService $clients, string $name): ?array
    {
        foreach ($clients->all() as $client) {
            if (strtolower($client['name']) === strtolower($name)) {
                return $client;
            }
        }

        return null;
    }

    /** A client (maybe renamed) that already has one of these GA4 properties saved. */
    private function findClientByProperty(BigDaddyClientService $clients, array $properties): ?array
    {
        $ids = [];
        foreach ($properties as $property) {
            $ids[] = (string) $property['property_id'];
        }
        foreach ($clients->all() as $client) {
            $saved = (new BigDaddyService(null, $client['id']))->value('ga4', 'property_id');
            if ($saved !== '' && in_array($saved, $ids, true)) {
                return $client;
            }
        }

        return null;
    }

    private function normalize(string $text): string
    {
        return strtolower(preg_replace('/[^A-Za-z0-9]+/', '', $text) ?? '');
    }

    /** True when the website host appears in a Search Console site (https://x.com/ or sc-domain:x.com). */
    private function sameHost(string $url, string $siteUrl): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?? '';
        if ($host === '') {
            return false;
        }

        return str_contains(strtolower($siteUrl), $host);
    }
}
