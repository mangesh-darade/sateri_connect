<?php

declare(strict_types=1);

namespace App\Libraries;

/** Google Merchant Center (Merchant API, Reports sub-API): product counts by status. */
class BigDaddyMerchantConnector extends BigDaddyBaseConnector
{
    private const REPORTS = 'https://merchantapi.googleapis.com/reports/v1/accounts/';

    public function key(): string
    {
        return 'merchant';
    }

    public function definition(): array
    {
        return [
            'label'        => 'Google Merchant Center',
            'help'         => 'In Merchant Center open Settings, Account access and add the service account email as a user with Standard access. Then register the Cloud project for the Merchant API and turn the API on in Google Cloud.',
            'needed'       => ['merchant_id'],
            'needs_google' => true,
            'fields'       => [
                ['name' => 'merchant_id', 'label' => 'Merchant ID', 'secret' => false, 'max' => 20, 'pattern' => '/^[0-9]+$/', 'help' => 'Numbers only, shown at the top right of Merchant Center.'],
            ],
        ];
    }

    public function summary(int $days): array
    {
        $token = $this->service->googleToken('https://www.googleapis.com/auth/content');
        if (! $token['ok']) {
            return $token;
        }

        $url   = self::REPORTS . $this->value('merchant_id') . '/reports:search';
        $query = 'SELECT id, aggregated_reporting_context_status FROM product_view';
        $total = 0;
        $good  = 0;
        $bad   = 0;
        $page  = '';

        // Up to 5 pages of 1000 products
        for ($i = 0; $i < 5; $i++) {
            $request = ['query' => $query, 'pageSize' => 1000];
            if ($page !== '') {
                $request['pageToken'] = $page;
            }
            [$status, $body] = $this->service->googlePost($url, $token['data']['token'], $request);
            if ($status !== 200) {
                return $this->service->googleError($status);
            }
            foreach ($body['results'] ?? [] as $row) {
                $state = $row['productView']['aggregatedReportingContextStatus'] ?? '';
                $total++;
                if ($state === 'ELIGIBLE' || $state === 'ELIGIBLE_LIMITED') {
                    $good++;
                } elseif ($state === 'NOT_ELIGIBLE_OR_DISAPPROVED') {
                    $bad++;
                }
            }
            $page = (string) ($body['nextPageToken'] ?? '');
            if ($page === '') {
                break;
            }
        }

        $message = 'Merchant Center connected. Products: ' . $total . ', approved: ' . $good . ', disapproved: ' . $bad . '.';
        if ($page !== '') {
            $message .= ' Only the first 5000 products were counted.';
        }

        return $this->ok($message, [['Products', $total, 'int'], ['Approved', $good, 'int'], ['Disapproved', $bad, 'int']]);
    }

    public function reports(): array
    {
        return ['status' => 'Product status breakdown', 'disapproved' => 'Disapproved products'];
    }

    public function report(string $key, int $days): array
    {
        if ($key !== 'status' && $key !== 'disapproved') {
            return $this->fail(404, 'Unknown report.');
        }
        $token = $this->service->googleToken('https://www.googleapis.com/auth/content');
        if (! $token['ok']) {
            return $token;
        }
        $url = self::REPORTS . $this->value('merchant_id') . '/reports:search';

        if ($key === 'disapproved') {
            $query   = "SELECT offer_id, title FROM product_view WHERE aggregated_reporting_context_status = 'NOT_ELIGIBLE_OR_DISAPPROVED' LIMIT 50";
            $request = ['query' => $query, 'pageSize' => 50];
            [$status, $body] = $this->service->googlePost($url, $token['data']['token'], $request);
            if ($status !== 200) {
                return $this->service->googleError($status);
            }
            $rows = [];
            foreach ($body['results'] ?? [] as $row) {
                $rows[] = [(string) ($row['productView']['offerId'] ?? ''), (string) ($row['productView']['title'] ?? '')];
            }

            return $this->table(['Offer ID', 'Title'], $rows);
        }

        $counts = [];
        $page   = '';
        for ($i = 0; $i < 5; $i++) {
            $request = ['query' => 'SELECT id, aggregated_reporting_context_status FROM product_view', 'pageSize' => 1000];
            if ($page !== '') {
                $request['pageToken'] = $page;
            }
            [$status, $body] = $this->service->googlePost($url, $token['data']['token'], $request);
            if ($status !== 200) {
                return $this->service->googleError($status);
            }
            foreach ($body['results'] ?? [] as $row) {
                $state = (string) ($row['productView']['aggregatedReportingContextStatus'] ?? '');
                if ($state === '') {
                    $state = 'UNKNOWN';
                }
                $counts[$state] = ($counts[$state] ?? 0) + 1;
            }
            $page = (string) ($body['nextPageToken'] ?? '');
            if ($page === '') {
                break;
            }
        }
        arsort($counts);
        $rows = [];
        foreach ($counts as $state => $count) {
            $rows[] = [$state, number_format($count)];
        }

        return $this->table(['Status', 'Products'], $rows);
    }
}
