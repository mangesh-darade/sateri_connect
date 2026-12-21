<?php

declare(strict_types=1);

namespace App\Libraries;

class BigDaddyLmsConnector extends BigDaddyBaseConnector
{
    public function key(): string
    {
        return 'lms';
    }

    public function definition(): array
    {
        return [
            'label'  => 'ElintOm LMS',
            'help'   => 'Reads the lead count from your ElintOm site. In ElintOm open Settings, API and copy the API private key. The address is your ElintOm domain.',
            'needed' => ['base_url', 'api_key'],
            'fields' => [
                ['name' => 'base_url', 'label' => 'ElintOm address', 'secret' => false, 'max' => 200, 'pattern' => '#^https://[A-Za-z0-9.\-]+(:\d+)?(/\S*)?$#', 'help' => 'For example https://lms.example.com (must start with https://).'],
                ['name' => 'api_key', 'label' => 'API private key', 'secret' => true, 'max' => 200, 'pattern' => '/^\S+$/', 'help' => 'Same as the API private key in ElintOm settings.'],
            ],
        ];
    }

    public function reports(): array
    {
        return ['leads' => 'Latest leads', 'sources' => 'Leads by source', 'all_leads' => 'All leads (paged)'];
    }

    public function report(string $key, int $days): array
    {
        if ($key !== 'leads' && $key !== 'sources' && $key !== 'all_leads') {
            return $this->fail(404, 'Unknown report.');
        }
        if ($key === 'all_leads') {
            return $this->leadsPage(1, 100);
        }
        $result = $this->fetchLeads();
        if (! $result['ok']) {
            return $result;
        }
        $leads = $result['data']['leads'];

        if ($key === 'sources') {
            $counts = [];
            foreach ($leads as $lead) {
                $source = trim((string) ($lead['source'] ?? ''));
                if ($source === '') {
                    $source = 'Unknown';
                }
                $counts[$source] = ($counts[$source] ?? 0) + 1;
            }
            arsort($counts);
            $rows = [];
            foreach (array_slice($counts, 0, 50, true) as $source => $count) {
                $rows[] = [(string) $source, number_format($count)];
            }

            return $this->table(['Source', 'Leads'], $rows);
        }

        $rows = [];
        foreach (array_slice(array_reverse($leads), 0, 50) as $lead) {
            $mobile = (string) ($lead['mobile'] ?? '');
            if (strlen($mobile) > 4) {
                $mobile = str_repeat('x', strlen($mobile) - 4) . substr($mobile, -4);
            }
            $rows[] = [
                (string) ($lead['id'] ?? ''),
                (string) ($lead['name'] ?? ''),
                (string) ($lead['source'] ?? ''),
                $mobile,
                (string) ($lead['email'] ?? ''),
            ];
        }

        return $this->table(['ID', 'Name', 'Source', 'Mobile', 'Email'], $rows);
    }

    /** All leads, newest first, one page at a time (per_page 1 to 500). */
    public function leadsPage(int $page, int $perPage): array
    {
        $page    = max(1, $page);
        $perPage = min(500, max(1, $perPage));
        $result  = $this->fetchLeads();
        if (! $result['ok']) {
            return $result;
        }
        $leads = array_reverse($result['data']['leads']);
        $total = count($leads);
        $rows  = [];
        foreach (array_slice($leads, ($page - 1) * $perPage, $perPage) as $lead) {
            $mobile = (string) ($lead['mobile'] ?? '');
            if (strlen($mobile) > 4) {
                $mobile = str_repeat('x', strlen($mobile) - 4) . substr($mobile, -4);
            }
            $rows[] = [
                (string) ($lead['id'] ?? ''),
                (string) ($lead['name'] ?? ''),
                (string) ($lead['source'] ?? ''),
                $mobile,
                (string) ($lead['email'] ?? ''),
            ];
        }
        $table            = $this->table(['ID', 'Name', 'Source', 'Mobile', 'Email'], $rows);
        $table['message'] = 'Page ' . $page . ' of ' . max(1, (int) ceil($total / $perPage)) . ', ' . $total . ' leads in total.';

        return $table;
    }

    private function fetchLeads(): array
    {
        $base = rtrim($this->value('base_url'), '/');
        $key  = $this->value('api_key');
        if ($base === '' || $key === '') {
            return $this->fail(422, 'Save the ElintOm address and API key first.');
        }
        if (! $this->isSafeUrl($base)) {
            return $this->fail(422, 'The ElintOm address must be a public https address.');
        }
        if (stripos($base, 'api3/eshop') === false) {
            $base .= '/api3/eshop';
        }
        try {
            [$status, $body] = $this->call('POST', $base, [
                'form_params' => ['privatekey' => $key, 'action' => 'sateri_leads', 'columns' => '[]'],
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'BigDaddy LMS request failed: {class}', ['class' => get_class($e)]);

            return $this->fail(502, 'Could not reach ElintOm.');
        }
        if ($status !== 200) {
            return $this->explain($status);
        }
        $success = ($body['success'] ?? null) === true || strtoupper((string) ($body['status'] ?? '')) === 'SUCCESS';
        if (! $success) {
            return $this->fail(403, 'ElintOm did not accept the API key.');
        }

        return ['ok' => true, 'status' => 200, 'message' => '', 'data' => ['leads' => is_array($body['leads'] ?? null) ? $body['leads'] : []]];
    }

    public function summary(int $days): array
    {
        $result = $this->fetchLeads();
        if (! $result['ok']) {
            return $result;
        }
        $leads = count($result['data']['leads']);

        return $this->ok('ElintOm connected. ' . $leads . ' leads.', [['Leads', $leads, 'int']]);
    }

    private function isSafeUrl(string $url): bool
    {
        if (preg_match('#^https://#i', $url) !== 1) {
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
