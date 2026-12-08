<?php

declare(strict_types=1);

namespace App\Libraries;

/** Shopify store: order and product counts through the Admin API. */
class BigDaddyShopifyConnector extends BigDaddyBaseConnector
{
    private const DEFAULT_VERSION = '2026-10';

    public function key(): string
    {
        return 'shopify';
    }

    public function definition(): array
    {
        return [
            'label'  => 'Shopify',
            'help'   => 'In Shopify admin go to Settings > Apps and sales channels > Develop apps, create an app, open Configuration and give the Admin API scopes read_orders and read_products. Install the app, then copy the Admin API access token (shown once).',
            'needed' => ['shop_domain', 'access_token'],
            'fields' => [
                ['name' => 'shop_domain', 'label' => 'Shop domain', 'secret' => false, 'help' => 'Your myshopify address, for example my-store.myshopify.com (not your custom domain).', 'pattern' => '/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/'],
                ['name' => 'access_token', 'label' => 'Admin API access token', 'secret' => true, 'help' => 'Starts with shpat_. Needs read_orders and read_products.'],
                ['name' => 'api_version', 'label' => 'API version', 'secret' => false, 'help' => 'Optional, like ' . self::DEFAULT_VERSION . '. Leave blank to use ' . self::DEFAULT_VERSION . '.', 'pattern' => '/^\d{4}-\d{2}$/'],
            ],
        ];
    }

    public function reports(): array
    {
        return ['orders' => 'Recent orders', 'products' => 'Products and stock'];
    }

    public function report(string $key, int $days): array
    {
        if ($key !== 'orders' && $key !== 'products') {
            return $this->fail(404, 'Unknown report.');
        }
        $version = $this->value('api_version');
        if ($version === '') {
            $version = self::DEFAULT_VERSION;
        }
        $base    = 'https://' . $this->value('shop_domain') . '/admin/api/' . $version;
        $options = ['headers' => ['X-Shopify-Access-Token' => $this->value('access_token')]];
        if ($key === 'orders') {
            $options['query'] = [
                'limit'          => 50,
                'status'         => 'any',
                'created_at_min' => gmdate('Y-m-d\TH:i:s\Z', time() - $days * 86400),
                'fields'         => 'name,created_at,total_price,currency,financial_status,fulfillment_status',
            ];
            $url = $base . '/orders.json';
        } else {
            $options['query'] = ['limit' => 50, 'fields' => 'title,status,vendor,variants'];
            $url = $base . '/products.json';
        }
        try {
            [$status, $body] = $this->call('GET', $url, $options);
        } catch (\Throwable $e) {
            log_message('error', 'BigDaddy shopify report failed: {class}', ['class' => get_class($e)]);

            return $this->fail(502, 'Could not reach Shopify.');
        }
        if ($status !== 200) {
            return $this->explain($status);
        }
        $rows = [];
        if ($key === 'orders') {
            foreach (($body['orders'] ?? []) as $order) {
                $fulfillment = (string) ($order['fulfillment_status'] ?? '');
                if ($fulfillment === '') {
                    $fulfillment = 'unfulfilled';
                }
                $rows[] = [
                    (string) ($order['name'] ?? ''),
                    substr((string) ($order['created_at'] ?? ''), 0, 10),
                    number_format((float) ($order['total_price'] ?? 0), 2) . ' ' . (string) ($order['currency'] ?? ''),
                    (string) ($order['financial_status'] ?? ''),
                    $fulfillment,
                ];
            }

            return $this->table(['Order', 'Date', 'Total', 'Payment', 'Fulfilment'], $rows);
        }
        foreach (($body['products'] ?? []) as $product) {
            $stock = 0;
            foreach (($product['variants'] ?? []) as $variant) {
                $stock += (int) ($variant['inventory_quantity'] ?? 0);
            }
            $rows[] = [
                (string) ($product['title'] ?? ''),
                (string) ($product['status'] ?? ''),
                (string) ($product['vendor'] ?? ''),
                number_format($stock),
            ];
        }

        return $this->table(['Product', 'Status', 'Vendor', 'Stock'], $rows);
    }

    public function summary(int $days): array
    {
        $shop    = $this->value('shop_domain');
        $version = $this->value('api_version');
        if ($version === '') {
            $version = self::DEFAULT_VERSION;
        }
        $base    = 'https://' . $shop . '/admin/api/' . $version;
        $options = ['headers' => ['X-Shopify-Access-Token' => $this->value('access_token')]];

        $options['query'] = ['created_at_min' => gmdate('Y-m-d\TH:i:s\Z', time() - $days * 86400), 'status' => 'any'];
        [$status, $orders] = $this->call('GET', $base . '/orders/count.json', $options);
        if ($status !== 200) {
            return $this->explain($status);
        }

        $options['query'] = [];
        [$status, $products] = $this->call('GET', $base . '/products/count.json', $options);
        if ($status !== 200) {
            return $this->explain($status);
        }
        $order_count   = (int) ($orders['count'] ?? 0);
        $product_count = (int) ($products['count'] ?? 0);

        return $this->ok('Shopify connected. ' . $order_count . ' orders in the last ' . $days . ' days, ' . $product_count . ' products.', [
            ['Orders in last ' . $days . ' days', $order_count, 'int'],
            ['Products', $product_count, 'int'],
        ]);
    }
}
