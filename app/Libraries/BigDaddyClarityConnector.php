<?php

declare(strict_types=1);

namespace App\Libraries;

/** Microsoft Clarity: headline numbers from the Data Export API (max 10 calls per project per day). */
class BigDaddyClarityConnector extends BigDaddyBaseConnector
{
    private const URL = 'https://www.clarity.ms/export-data/api/v1/project-live-insights';

    public function key(): string
    {
        return 'clarity';
    }

    public function definition(): array
    {
        return [
            'label'  => 'Microsoft Clarity',
            'help'   => 'Open your project in Clarity, go to Settings > Data Export > Generate new API token (project admin only). Copy the token. Clarity gives only the last 1 to 3 days and allows about 10 calls per project per day, so results are kept for 60 minutes.',
            'needed' => ['api_token'],
            'fields' => [
                ['name' => 'api_token', 'label' => 'Data Export API token', 'secret' => true, 'help' => 'Long token from Settings > Data Export.', 'max' => 4000],
            ],
        ];
    }

    public function summary(int $days): array
    {
        $note = '';
        if ($days > 3) {
            $days = 3;
            $note = ' Clarity only gives 1 to 3 days, so 3 days are shown.';
        }
        if ($days < 1) {
            $days = 1;
        }
        $token     = $this->value('api_token');
        $cache_key = 'bigdaddy_clarity_' . md5($token) . '_' . $days;

        $numbers = cache($cache_key);
        if (! is_array($numbers)) {
            [$status, $body] = $this->call('GET', self::URL, [
                'headers' => ['Authorization' => 'Bearer ' . $token],
                'query'   => ['numOfDays' => $days],
            ]);
            if ($status !== 200) {
                return $this->explain($status);
            }
            $numbers = $this->readNumbers($body);
            cache()->save($cache_key, $numbers, 3600);
        }

        return $this->ok('Clarity connected. Last ' . $days . ' days.' . $note, [
            ['Sessions', $numbers['sessions'], 'int'],
            ['Bot sessions', $numbers['bots'], 'int'],
            ['Distinct users', $numbers['users'], 'int'],
            ['Rage clicks', $numbers['rage'], 'int'],
            ['Dead clicks', $numbers['dead'], 'int'],
        ]);
    }

    public function reports(): array
    {
        return [
            'source'   => 'Traffic by source',
            'device'   => 'Traffic by device',
            'country'  => 'Traffic by country',
            'behavior' => 'Behaviour signals',
        ];
    }

    public function report(string $key, int $days): array
    {
        $dimensions = ['source' => 'Source', 'device' => 'Device', 'country' => 'Country/Region'];
        if ($key !== 'behavior' && ! isset($dimensions[$key])) {
            return $this->fail(404, 'Unknown report.');
        }
        if ($days > 3) {
            $days = 3;
        }
        if ($days < 1) {
            $days = 1;
        }
        $query = ['numOfDays' => $days];
        if ($key !== 'behavior') {
            $query['dimension1'] = $dimensions[$key];
        }
        $token     = $this->value('api_token');
        $cache_key = 'bigdaddy_clarity_rep_' . md5($token) . '_' . $key . '_' . $days;
        $body      = cache($cache_key);
        if (! is_array($body)) {
            try {
                [$status, $body] = $this->call('GET', self::URL, [
                    'headers' => ['Authorization' => 'Bearer ' . $token],
                    'query'   => $query,
                ]);
            } catch (\Throwable $e) {
                log_message('error', 'BigDaddy Clarity report failed: {class}', ['class' => get_class($e)]);

                return $this->fail(502, 'Could not reach Clarity.');
            }
            if ($status !== 200) {
                return $this->explain($status);
            }
            cache()->save($cache_key, $body, 86400);
        }
        if ($key === 'behavior') {
            return $this->behaviorTable($body);
        }

        return $this->trafficTable($body, $dimensions[$key]);
    }

    private function trafficTable(array $body, string $dimension): array
    {
        $rows = [];
        foreach ($body as $metric) {
            if (($metric['metricName'] ?? '') !== 'Traffic') {
                continue;
            }
            foreach (($metric['information'] ?? []) as $row) {
                $label = (string) ($row[$dimension] ?? '');
                if ($label === '' && $dimension === 'Country/Region') {
                    $label = (string) ($row['Country'] ?? '');
                }
                if ($label === '') {
                    $label = '(not set)';
                }
                $rows[] = [
                    $label,
                    number_format((int) ($row['totalSessionCount'] ?? 0)),
                    number_format((int) ($row['totalBotSessionCount'] ?? 0)),
                    number_format((int) ($row['distantUserCount'] ?? 0)),
                ];
            }
        }

        return $this->table([$dimension, 'Sessions', 'Bot sessions', 'Distinct users'], $rows);
    }

    private function behaviorTable(array $body): array
    {
        $rows = [];
        foreach ($body as $metric) {
            $name = (string) ($metric['metricName'] ?? '');
            if ($name === '' || $name === 'Traffic') {
                continue;
            }
            $total = 0;
            $found = false;
            foreach (($metric['information'] ?? []) as $row) {
                if (isset($row['subTotal'])) {
                    $total += (int) $row['subTotal'];
                    $found = true;
                }
            }
            if ($found) {
                $rows[] = [$name, number_format($total)];
            }
        }

        return $this->table(['Metric', 'Total'], $rows);
    }

    /** Add up the rows of the metrics we show. Clarity sends numbers as strings. */
    private function readNumbers(array $body): array
    {
        $numbers = ['sessions' => 0, 'bots' => 0, 'users' => 0, 'rage' => 0, 'dead' => 0];
        foreach ($body as $metric) {
            $name = (string) ($metric['metricName'] ?? '');
            foreach (($metric['information'] ?? []) as $row) {
                if ($name === 'Traffic') {
                    $numbers['sessions'] += (int) ($row['totalSessionCount'] ?? 0);
                    $numbers['bots']     += (int) ($row['totalBotSessionCount'] ?? 0);
                    $numbers['users']    += (int) ($row['distantUserCount'] ?? 0);
                } elseif ($name === 'RageClickCount') {
                    $numbers['rage'] += (int) ($row['subTotal'] ?? 0);
                } elseif ($name === 'DeadClickCount') {
                    $numbers['dead'] += (int) ($row['subTotal'] ?? 0);
                }
            }
        }

        return $numbers;
    }
}
