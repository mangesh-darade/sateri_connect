<?php

declare(strict_types=1);

namespace App\Libraries;

/** Amazon Selling Partner API (Login With Amazon, no AWS signing): recent order count. */
class BigDaddyAmazonConnector extends BigDaddyBaseConnector
{
    private const TOKEN_URL = 'https://api.amazon.com/auth/o2/token';

    private const HOSTS = [
        'na' => 'https://sellingpartnerapi-na.amazon.com',
        'eu' => 'https://sellingpartnerapi-eu.amazon.com',
        'fe' => 'https://sellingpartnerapi-fe.amazon.com',
    ];

    public function key(): string
    {
        return 'amazon';
    }

    public function definition(): array
    {
        return [
            'label'  => 'Amazon Seller',
            'help'   => 'In Seller Central open Apps and Services > Develop Apps, register a private app with the Orders role and copy the LWA Client ID and Client Secret. Then authorize the app for your own account and copy the Refresh Token. Results are kept for 10 minutes because the orders API has a very low rate limit.',
            'needed' => ['client_id', 'client_secret', 'refresh_token', 'marketplace_id', 'region'],
            'fields' => [
                ['name' => 'client_id', 'label' => 'LWA client ID', 'secret' => false, 'help' => 'Starts with amzn1.application-oa2-client.'],
                ['name' => 'client_secret', 'label' => 'LWA client secret', 'secret' => true, 'help' => 'Shown with the client ID in the app details.', 'max' => 1000],
                ['name' => 'refresh_token', 'label' => 'Refresh token', 'secret' => true, 'help' => 'Starts with Atzr|. Created when you authorize the app.', 'max' => 2000],
                ['name' => 'marketplace_id', 'label' => 'Marketplace ID', 'secret' => false, 'help' => 'Example: A21TJRUUN4KGV for India.', 'pattern' => '/^[A-Z0-9]{8,16}$/'],
                ['name' => 'region', 'label' => 'Region', 'secret' => false, 'help' => 'na, eu or fe. India uses eu.', 'pattern' => '/^(na|eu|fe)$/'],
            ],
        ];
    }

    public function summary(int $days): array
    {
        $region = $this->value('region');
        if (! isset(self::HOSTS[$region])) {
            return $this->fail(422, 'Region must be na, eu or fe.');
        }
        $cache_key = 'bigdaddy_amazon_' . md5($this->value('client_id') . $this->value('refresh_token') . $this->value('marketplace_id')) . '_' . $days;
        $result    = cache($cache_key);
        if (! is_array($result)) {
            $access = $this->accessToken();
            if (! $access['ok']) {
                return $access;
            }
            [$status, $body] = $this->call('GET', self::HOSTS[$region] . '/orders/v0/orders', [
                'headers' => ['x-amz-access-token' => $access['data']['token']],
                'query'   => [
                    'MarketplaceIds'    => $this->value('marketplace_id'),
                    'CreatedAfter'      => gmdate('Y-m-d\TH:i:s\Z', time() - $days * 86400),
                    'MaxResultsPerPage' => 100,
                ],
            ]);
            if ($status !== 200) {
                return $this->explain($status);
            }
            $result = [
                'count' => count($body['payload']['Orders'] ?? []),
                'more'  => ! empty($body['payload']['NextToken']),
            ];
            cache()->save($cache_key, $result, 600);
        }
        $text = (string) $result['count'];
        if ($result['more']) {
            $text = '100+';
        }

        return $this->ok('Amazon connected. Orders in the last ' . $days . ' days: ' . $text . '.', [
            ['Orders in last ' . $days . ' days', $text, 'text'],
        ]);
    }

    public function reports(): array
    {
        return ['orders' => 'Recent orders', 'status' => 'Orders by status'];
    }

    public function report(string $key, int $days): array
    {
        if ($key !== 'orders' && $key !== 'status') {
            return $this->fail(404, 'Unknown report.');
        }
        $region = $this->value('region');
        if (! isset(self::HOSTS[$region])) {
            return $this->fail(422, 'Region must be na, eu or fe.');
        }
        $cache_key = 'bigdaddy_amazon_rep_' . md5($this->value('client_id') . $this->value('refresh_token') . $this->value('marketplace_id')) . '_' . $days;
        $orders    = cache($cache_key);
        if (! is_array($orders)) {
            $access = $this->accessToken();
            if (! $access['ok']) {
                return $access;
            }
            try {
                [$status, $body] = $this->call('GET', self::HOSTS[$region] . '/orders/v0/orders', [
                    'headers' => ['x-amz-access-token' => $access['data']['token']],
                    'query'   => [
                        'MarketplaceIds'    => $this->value('marketplace_id'),
                        'CreatedAfter'      => gmdate('Y-m-d\TH:i:s\Z', time() - $days * 86400),
                        'MaxResultsPerPage' => 100,
                    ],
                ]);
            } catch (\Throwable $e) {
                log_message('error', 'BigDaddy Amazon report failed: {class}', ['class' => get_class($e)]);

                return $this->fail(502, 'Could not reach Amazon.');
            }
            if ($status !== 200) {
                return $this->explain($status);
            }
            $orders = $body['payload']['Orders'] ?? [];
            cache()->save($cache_key, $orders, 600);
        }
        $rows = [];
        if ($key === 'orders') {
            foreach ($orders as $order) {
                $total = '';
                if (isset($order['OrderTotal']['Amount'])) {
                    $total = number_format((float) $order['OrderTotal']['Amount'], 2) . ' ' . (string) ($order['OrderTotal']['CurrencyCode'] ?? '');
                }
                $rows[] = [
                    (string) ($order['AmazonOrderId'] ?? ''),
                    substr((string) ($order['PurchaseDate'] ?? ''), 0, 10),
                    (string) ($order['OrderStatus'] ?? ''),
                    $total,
                ];
            }

            return $this->table(['Order ID', 'Date', 'Status', 'Total'], $rows);
        }
        $counts = [];
        foreach ($orders as $order) {
            $name = (string) ($order['OrderStatus'] ?? 'Unknown');
            if (! isset($counts[$name])) {
                $counts[$name] = 0;
            }
            $counts[$name]++;
        }
        foreach ($counts as $name => $count) {
            $rows[] = [$name, number_format($count)];
        }

        return $this->table(['Status', 'Orders (first 100)'], $rows);
    }

    /** Login With Amazon: swap the refresh token for a short access token. */
    private function accessToken(): array
    {
        [$status, $body] = $this->call('POST', self::TOKEN_URL, [
            'form_params' => [
                'grant_type'    => 'refresh_token',
                'refresh_token' => $this->value('refresh_token'),
                'client_id'     => $this->value('client_id'),
                'client_secret' => $this->value('client_secret'),
            ],
        ]);
        if ($status !== 200 || empty($body['access_token'])) {
            return $this->fail(403, 'Amazon did not accept the client ID, secret or refresh token.');
        }

        return ['ok' => true, 'status' => 200, 'message' => '', 'data' => ['token' => (string) $body['access_token']]];
    }
}
