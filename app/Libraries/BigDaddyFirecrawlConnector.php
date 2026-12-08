<?php

declare(strict_types=1);

namespace App\Libraries;

class BigDaddyFirecrawlConnector extends BigDaddyBaseConnector
{
    private const API = 'https://api.firecrawl.dev/v2';

    public function key(): string
    {
        return 'firecrawl';
    }

    public function definition(): array
    {
        return [
            'label'  => 'Firecrawl',
            'help'   => 'Shows the credits left on your Firecrawl account. Log in at firecrawl.dev, open API Keys and copy a key.',
            'needed' => ['api_key'],
            'fields' => [
                ['name' => 'api_key', 'label' => 'API key', 'secret' => true, 'max' => 200, 'pattern' => '/^[A-Za-z0-9_\-]+$/', 'help' => 'Starts with fc-. Paste it without spaces.'],
            ],
        ];
    }

    public function reports(): array
    {
        return ['credits' => 'Credit usage'];
    }

    public function report(string $key, int $days): array
    {
        if ($key !== 'credits') {
            return $this->fail(404, 'Unknown report.');
        }
        $api_key = $this->value('api_key');
        if ($api_key === '') {
            return $this->fail(422, 'Save the Firecrawl API key first.');
        }
        try {
            [$status, $body] = $this->call('GET', self::API . '/team/credit-usage', [
                'headers' => ['Authorization' => 'Bearer ' . $api_key],
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'BigDaddy Firecrawl report failed: {class}', ['class' => get_class($e)]);

            return $this->fail(502, 'Could not reach Firecrawl.');
        }
        if ($status !== 200) {
            return $this->explain($status);
        }
        $data = $body['data'] ?? [];
        $rows = [
            ['Credits left', number_format((int) ($data['remainingCredits'] ?? 0))],
            ['Plan credits', number_format((int) ($data['planCredits'] ?? 0))],
        ];
        if (! empty($data['billingPeriodStart'])) {
            $rows[] = ['Billing period start', substr((string) $data['billingPeriodStart'], 0, 10)];
        }
        if (! empty($data['billingPeriodEnd'])) {
            $rows[] = ['Billing period end', substr((string) $data['billingPeriodEnd'], 0, 10)];
        }

        return $this->table(['Item', 'Value'], $rows);
    }

    public function summary(int $days): array
    {
        $key = $this->value('api_key');
        if ($key === '') {
            return $this->fail(422, 'Save the Firecrawl API key first.');
        }
        try {
            [$status, $body] = $this->call('GET', self::API . '/team/credit-usage', [
                'headers' => ['Authorization' => 'Bearer ' . $key],
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'BigDaddy Firecrawl request failed: {class}', ['class' => get_class($e)]);

            return $this->fail(502, 'Could not reach Firecrawl.');
        }
        if ($status !== 200) {
            return $this->explain($status);
        }
        $data      = $body['data'] ?? [];
        $remaining = (int) ($data['remainingCredits'] ?? 0);
        $plan      = (int) ($data['planCredits'] ?? 0);
        $tiles     = [['Credits left', $remaining, 'int']];
        if ($plan > 0) {
            $tiles[] = ['Plan credits', $plan, 'int'];
        }

        return $this->ok('Firecrawl connected. ' . $remaining . ' credits left.', $tiles);
    }
}
