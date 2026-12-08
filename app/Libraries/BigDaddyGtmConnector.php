<?php

declare(strict_types=1);

namespace App\Libraries;

/** Google Tag Manager: counts tags, triggers and variables in the container's first workspace. */
class BigDaddyGtmConnector extends BigDaddyBaseConnector
{
    private const API = 'https://tagmanager.googleapis.com/tagmanager/v2';

    public function key(): string
    {
        return 'gtm';
    }

    public function definition(): array
    {
        return [
            'label'        => 'Google Tag Manager',
            'help'         => 'In Tag Manager open Admin, User management and add the service account email as a user with Read access on the account or container. Turn on the Tag Manager API in Google Cloud.',
            'needed'       => ['account_id', 'container_id'],
            'needs_google' => true,
            'fields'       => [
                ['name' => 'account_id', 'label' => 'Account ID', 'secret' => false, 'max' => 20, 'pattern' => '/^[0-9]+$/', 'help' => 'Numbers only, shown in Admin under Account settings.'],
                ['name' => 'container_id', 'label' => 'Container ID', 'secret' => false, 'max' => 20, 'pattern' => '/^[0-9]+$/', 'help' => 'Numbers only, not the GTM-XXXX public ID. It is in the Admin page URL after /containers/.'],
            ],
        ];
    }

    public function summary(int $days): array
    {
        $token = $this->service->googleToken('https://www.googleapis.com/auth/tagmanager.readonly');
        if (! $token['ok']) {
            return $token;
        }
        $headers = ['headers' => ['Authorization' => 'Bearer ' . $token['data']['token']]];
        $parent  = self::API . '/accounts/' . $this->value('account_id') . '/containers/' . $this->value('container_id');

        [$status, $body] = $this->call('GET', $parent . '/workspaces', $headers);
        if ($status !== 200) {
            return $this->explain($status);
        }
        $workspace = $this->pickWorkspace($body['workspace'] ?? []);
        if (empty($workspace['path'])) {
            return $this->fail(422, 'This container has no workspace.');
        }
        $path = self::API . '/' . $workspace['path'];

        $counts = [];
        $lists  = ['tags' => 'tag', 'triggers' => 'trigger', 'variables' => 'variable'];
        foreach ($lists as $part => $field) {
            $all = $this->listAll($path . '/' . $part, $field, $headers);
            if ($all === null) {
                return $this->fail(502, 'Tag Manager did not answer. Try again.');
            }
            $counts[$part] = count($all);
        }

        return $this->ok(
            'Tag Manager connected. Tags: ' . $counts['tags'] . ', triggers: ' . $counts['triggers'] . ', variables: ' . $counts['variables'] . '.',
            [['Tags', $counts['tags'], 'int'], ['Triggers', $counts['triggers'], 'int'], ['Variables', $counts['variables'], 'int']]
        );
    }

    public function reports(): array
    {
        return ['tags' => 'Tags', 'triggers' => 'Triggers', 'variables' => 'Variables'];
    }

    public function report(string $key, int $days): array
    {
        $lists = ['tags' => 'tag', 'triggers' => 'trigger', 'variables' => 'variable'];
        if (! isset($lists[$key])) {
            return $this->fail(404, 'Unknown report.');
        }

        $token = $this->service->googleToken('https://www.googleapis.com/auth/tagmanager.readonly');
        if (! $token['ok']) {
            return $token;
        }
        $headers = ['headers' => ['Authorization' => 'Bearer ' . $token['data']['token']]];
        $parent  = self::API . '/accounts/' . $this->value('account_id') . '/containers/' . $this->value('container_id');

        [$status, $body] = $this->call('GET', $parent . '/workspaces', $headers);
        if ($status !== 200) {
            return $this->explain($status);
        }
        $workspace = $this->pickWorkspace($body['workspace'] ?? []);
        if (empty($workspace['path'])) {
            return $this->fail(422, 'This container has no workspace.');
        }

        $all = $this->listAll(self::API . '/' . $workspace['path'] . '/' . $key, $lists[$key], $headers);
        if ($all === null) {
            return $this->fail(502, 'Tag Manager did not answer. Try again.');
        }
        $rows = [];
        foreach (array_slice($all, 0, 50) as $item) {
            $rows[] = [(string) ($item['name'] ?? ''), (string) ($item['type'] ?? '')];
        }

        return $this->table(['Name', 'Type'], $rows);
    }

    /** The Default Workspace when the container has one, else the first. */
    private function pickWorkspace(array $workspaces): array
    {
        foreach ($workspaces as $workspace) {
            if (($workspace['name'] ?? '') === 'Default Workspace') {
                return $workspace;
            }
        }

        return $workspaces[0] ?? [];
    }

    /** All items of a list URL, following nextPageToken (up to 10 pages). Null when a page fails. */
    private function listAll(string $url, string $field, array $headers): ?array
    {
        $items     = [];
        $pageToken = '';
        for ($page = 0; $page < 10; $page++) {
            $pageUrl = $pageToken === '' ? $url : $url . '?pageToken=' . rawurlencode($pageToken);
            [$status, $body] = $this->call('GET', $pageUrl, $headers);
            if ($status !== 200) {
                return null;
            }
            $items     = array_merge($items, $body[$field] ?? []);
            $pageToken = (string) ($body['nextPageToken'] ?? '');
            if ($pageToken === '') {
                break;
            }
        }

        return $items;
    }
}
