<?php

declare(strict_types=1);

namespace App\Libraries;

class BigDaddyApifyConnector extends BigDaddyBaseConnector
{
    private const API = 'https://api.apify.com/v2';

    public function key(): string
    {
        return 'apify';
    }

    public function definition(): array
    {
        return [
            'label'  => 'Apify',
            'help'   => 'Shows recent actor runs and this month usage. In Apify Console open Settings, Integrations and copy the Personal API token.',
            'needed' => ['api_token'],
            'fields' => [
                ['name' => 'api_token', 'label' => 'API token', 'secret' => true, 'max' => 200, 'pattern' => '/^[A-Za-z0-9_\-]+$/', 'help' => 'Starts with apify_api_. Paste it without spaces.'],
            ],
        ];
    }

    public function reports(): array
    {
        return ['runs' => 'Recent actor runs', 'actors' => 'Runs by actor', 'limits' => 'Account usage and limits'];
    }

    public function report(string $key, int $days): array
    {
        if ($key !== 'runs' && $key !== 'actors' && $key !== 'limits') {
            return $this->fail(404, 'Unknown report.');
        }
        $token = $this->value('api_token');
        if ($token === '') {
            return $this->fail(422, 'Save the Apify API token first.');
        }
        $headers = ['Authorization' => 'Bearer ' . $token];
        try {
            if ($key === 'limits') {
                [$status, $body] = $this->call('GET', self::API . '/users/me/limits', ['headers' => $headers]);
            } else {
                [$status, $body] = $this->call('GET', self::API . '/actor-runs', [
                    'headers' => $headers,
                    'query'   => ['limit' => 1000, 'desc' => 1, 'startedAfter' => gmdate('Y-m-d\TH:i:s\Z', time() - $days * 86400)],
                ]);
            }
        } catch (\Throwable $e) {
            log_message('error', 'BigDaddy Apify report failed: {class}', ['class' => get_class($e)]);

            return $this->fail(502, 'Could not reach Apify.');
        }
        if ($status !== 200) {
            return $this->explain($status);
        }
        if ($key === 'limits') {
            return $this->limitsTable($body);
        }
        $items = $body['data']['items'] ?? [];
        if ($key === 'runs') {
            return $this->runsTable($items);
        }

        return $this->actorsTable($items);
    }

    private function runsTable(array $items): array
    {
        $rows = [];
        foreach (array_slice($items, 0, 50) as $run) {
            $duration = '';
            if (! empty($run['startedAt']) && ! empty($run['finishedAt'])) {
                $seconds  = max(0, strtotime((string) $run['finishedAt']) - strtotime((string) $run['startedAt']));
                $duration = number_format($seconds) . ' s';
            }
            $rows[] = [
                (string) ($run['actId'] ?? ''),
                (string) ($run['status'] ?? ''),
                str_replace('T', ' ', substr((string) ($run['startedAt'] ?? ''), 0, 16)),
                $duration,
                number_format((float) ($run['usageTotalUsd'] ?? 0), 4),
            ];
        }

        return $this->table(['Actor ID', 'Status', 'Started (UTC)', 'Duration', 'Usage (USD)'], $rows);
    }

    private function actorsTable(array $items): array
    {
        $actors = [];
        foreach ($items as $run) {
            $id = (string) ($run['actId'] ?? '');
            if (! isset($actors[$id])) {
                $actors[$id] = ['runs' => 0, 'failed' => 0, 'usage' => 0.0];
            }
            $actors[$id]['runs']++;
            if (($run['status'] ?? '') === 'FAILED') {
                $actors[$id]['failed']++;
            }
            $actors[$id]['usage'] += (float) ($run['usageTotalUsd'] ?? 0);
        }
        $rows = [];
        foreach (array_slice($actors, 0, 50, true) as $id => $row) {
            $rows[] = [(string) $id, number_format($row['runs']), number_format($row['failed']), number_format($row['usage'], 4)];
        }

        return $this->table(['Actor ID', 'Runs', 'Failed', 'Usage (USD)'], $rows);
    }

    private function limitsTable(array $body): array
    {
        $current = $body['data']['current'] ?? [];
        $limits  = $body['data']['limits'] ?? [];
        $rows    = [];
        if (isset($current['monthlyUsageUsd'])) {
            $rows[] = ['Usage this month (USD)', number_format((float) $current['monthlyUsageUsd'], 2)];
        }
        if (isset($limits['maxMonthlyUsageUsd'])) {
            $rows[] = ['Monthly usage limit (USD)', number_format((float) $limits['maxMonthlyUsageUsd'], 2)];
        }
        if (isset($current['activeActorJobCount'])) {
            $rows[] = ['Running actor jobs', number_format((int) $current['activeActorJobCount'])];
        }
        if (isset($limits['maxConcurrentActorJobs'])) {
            $rows[] = ['Max concurrent actor jobs', number_format((int) $limits['maxConcurrentActorJobs'])];
        }

        return $this->table(['Item', 'Value'], $rows);
    }

    public function summary(int $days): array
    {
        $token = $this->value('api_token');
        if ($token === '') {
            return $this->fail(422, 'Save the Apify API token first.');
        }
        $headers = ['Authorization' => 'Bearer ' . $token];
        try {
            [$status, $body] = $this->call('GET', self::API . '/actor-runs', [
                'headers' => $headers,
                'query'   => ['limit' => 1000, 'desc' => 1, 'startedAfter' => gmdate('Y-m-d\TH:i:s\Z', time() - $days * 86400)],
            ]);
            if ($status !== 200) {
                return $this->explain($status);
            }
            $runs      = 0;
            $succeeded = 0;
            $failed    = 0;
            foreach (($body['data']['items'] ?? []) as $run) {
                $runs++;
                if (($run['status'] ?? '') === 'SUCCEEDED') {
                    $succeeded++;
                } elseif (($run['status'] ?? '') === 'FAILED') {
                    $failed++;
                }
            }
            $tiles = [['Runs', $runs, 'int'], ['Succeeded', $succeeded, 'int'], ['Failed', $failed, 'int']];

            [$limitStatus, $limitBody] = $this->call('GET', self::API . '/users/me/limits', ['headers' => $headers]);
            if ($limitStatus === 200 && isset($limitBody['data']['current']['monthlyUsageUsd'])) {
                $tiles[] = ['Usage this month (USD)', (float) $limitBody['data']['current']['monthlyUsageUsd'], 'money'];
            }
        } catch (\Throwable $e) {
            log_message('error', 'BigDaddy Apify request failed: {class}', ['class' => get_class($e)]);

            return $this->fail(502, 'Could not reach Apify.');
        }

        return $this->ok('Apify connected. ' . $runs . ' runs in the last ' . $days . ' days.', $tiles);
    }
}
