<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\DataTablesQuery;
use App\Libraries\MasterTenantRepository;
use App\Libraries\TenantConnection;
use App\Models\ApiRequestLogModel;
use App\Models\ApiTokenModel;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Platform super-admin: which external systems call each client's API (keys, call counts, recent calls).
 */
class PlatformApiUsage extends BaseController
{
    public function index(): string
    {
        return view('platform/api_usage', [
            'pageTitle'    => 'API Usage',
            'navActive'    => 'api-usage',
            'platformName' => (string) session('platform_admin_name'),
            'clients'      => (new MasterTenantRepository())->listActiveTenants((int) session('platform_admin_id')),
        ]);
    }

    /**
     * GET platform/api-usage/data — server-side page of the active clients this admin owns (DataTables protocol).
     * Per-client usage is still loaded per row from client().
     */
    public function clientsData(): ResponseInterface
    {
        $repo    = new MasterTenantRepository();
        $adminId = (int) session('platform_admin_id');
        $repo->ensureTenantOwnerColumn();
        $all = $repo->isPrimaryPlatformAdmin($adminId);

        $out = DataTablesQuery::respond($this->request, [
            'builder'  => static function () use ($adminId, $all) {
                $b = MasterTenantRepository::masterConnection()->table('tenants')->select('`key`, name')->where('status', 'active');
                if (! $all) {
                    $b->where('platform_admin_id', $adminId);
                }

                return $b;
            },
            'columns'  => [0 => 'name'],
            'search'   => ['name', '`key`'],
            'order'    => [0, 'asc'],
            'tiebreak' => '`key`',
            'map'      => static fn (array $t): array => ['key' => (string) $t['key'], 'name' => (string) ($t['name'] !== '' ? $t['name'] : $t['key'])],
        ]);

        return $this->response->setJSON($out);
    }

    /**
     * GET platform/api-usage/{key} — API keys + 30-day usage + latest calls of one client.
     */
    public function client(string $key): ResponseInterface
    {
        $repo = new MasterTenantRepository();
        if ($repo->findActiveTenant($key) === null
            || ! $repo->platformAdminOwnsTenant((int) session('platform_admin_id'), $key)
            || ! (new TenantConnection())->apply($key, 'platform')) {
            return $this->response->setStatusCode(404)->setJSON(['success' => false, 'message' => 'Client not found or inactive.']);
        }

        try {
            $logModel = new ApiRequestLogModel();
            $usage    = $logModel->usageByToken(30);
            $keys     = [];
            $tokens = (new ApiTokenModel())->orderBy('id', 'DESC')->findAll(50);
            $owners = [];
            $userIds = array_values(array_unique(array_filter(array_map(static fn (array $t): int => (int) ($t['user_id'] ?? 0), $tokens))));
            if ($userIds !== []) {
                foreach (model(\App\Models\UserModel::class)->select('id, name, email')->whereIn('id', $userIds)->findAll() as $u) {
                    $owners[(int) $u['id']] = (string) (($u['name'] ?? '') !== '' ? $u['name'] : $u['email']);
                }
            }
            foreach ($tokens as $tk) {
                $use    = $usage[(int) $tk['id']] ?? [];
                $keys[] = [
                    'name'         => (string) $tk['name'],
                    'owner'        => (string) ($owners[(int) ($tk['user_id'] ?? 0)] ?? ''),
                    'tools'        => is_array($abilities = json_decode((string) ($tk['abilities'] ?? ''), true)) && $abilities !== [] ? count($abilities) : 0, // 0 = no limit set
                    'created_at'   => $tk['created_at'] ?? null,
                    'last_used_at' => $tk['last_used_at'] ?? null,
                    'calls'        => (int) ($use['total'] ?? 0),
                    'failed'       => (int) ($use['failed'] ?? 0),
                    'ips'          => (int) ($use['ips'] ?? 0),
                ];
            }

            $days = $this->groupDailyApis($logModel->dailyApis(30));
            $calls = array_sum(array_column($days, 'total'));
            $failed = array_sum(array_column($days, 'failed'));
            $last = '';
            foreach ($keys as $keyRow) {
                $used = (string) ($keyRow['last_used_at'] ?? '');
                if ($used !== '' && $used > $last) {
                    $last = $used;
                }
            }

            return $this->response->setJSON([
                'success' => true,
                'data'    => [
                    'keys'   => $keys,
                    'calls'  => $calls,
                    'failed' => $failed,
                    'ok'     => $calls - $failed,
                    'last'   => $last,
                    'days'   => $days,
                ],
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Platform API usage for {key} failed: {msg}', ['key' => $key, 'msg' => $e->getMessage()]);

            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Cannot read this client database.']);
        }
    }

    /** Short device text from a User-Agent: app or tool name, else "Browser on OS". */
    protected static function deviceLabel(string $ua): string
    {
        if ($ua === '') {
            return '';
        }
        foreach (['openai' => 'ChatGPT', 'chatgpt' => 'ChatGPT', 'claude' => 'Claude', 'postman' => 'Postman', 'curl' => 'curl', 'python' => 'Python script', 'guzzle' => 'PHP script', 'okhttp' => 'Android app'] as $needle => $label) {
            if (stripos($ua, $needle) !== false) {
                return $label;
            }
        }
        $os = '';
        foreach (['Windows' => 'Windows', 'Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Mac OS X' => 'Mac', 'Linux' => 'Linux'] as $needle => $label) {
            if (stripos($ua, $needle) !== false) {
                $os = $label;
                break;
            }
        }
        $browser = '';
        foreach (['Edg' => 'Edge', 'OPR' => 'Opera', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari'] as $needle => $label) {
            if (stripos($ua, $needle) !== false) {
                $browser = $label;
                break;
            }
        }

        return $browser !== '' || $os !== '' ? trim($browser . ($os !== '' ? ' on ' . $os : '')) : mb_substr($ua, 0, 60);
    }

    /**
     * GET platform/api-usage/{key}/calls — one page of real calls for a day and API.
     */
    public function calls(string $key): ResponseInterface
    {
        $repo = new MasterTenantRepository();
        if ($repo->findActiveTenant($key) === null
            || ! $repo->platformAdminOwnsTenant((int) session('platform_admin_id'), $key)
            || ! (new TenantConnection())->apply($key, 'platform')) {
            return $this->response->setStatusCode(404)->setJSON(['success' => false, 'message' => 'Client not found or inactive.']);
        }

        $date   = (string) $this->request->getGet('date');
        $search = trim(mb_substr((string) $this->request->getGet('q'), 0, 100));
        // A search looks at the last 30 days; without a search a valid day is needed.
        if ($search === '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $this->response->setStatusCode(422)->setJSON(['success' => false, 'message' => 'Pick a valid day.']);
        }
        if ($search !== '') {
            $date = '';
        }

        $status   = (string) ($this->request->getGet('status') ?: 'all');
        $status   = in_array($status, ['all', 'ok', 'failed'], true) ? $status : 'all';
        $method   = strtoupper(substr((string) $this->request->getGet('method'), 0, 10));
        $endpoint = substr((string) $this->request->getGet('endpoint'), 0, 255);
        $page     = max(1, (int) $this->request->getGet('page'));
        $perPage  = 30;

        try {
            $logModel = new ApiRequestLogModel();
            $result   = $logModel->callsFor($date, $status, $method, $endpoint, $perPage, ($page - 1) * $perPage, $search);
            $seen     = $logModel->firstSeen($result['rows']);
            $rows     = array_map(fn (array $r): array => $this->callRow($r, $seen), $result['rows']);

            return $this->response->setJSON([
                'success' => true,
                'data'    => [
                    'rows'  => $rows,
                    'total' => $result['total'],
                    'page'  => $page,
                    'pages' => max(1, (int) ceil($result['total'] / $perPage)),
                ],
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Platform API call list for {key} failed: {msg}', ['key' => $key, 'msg' => $e->getMessage()]);

            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Cannot read this client database.']);
        }
    }

    /**
     * GET platform/api-usage/{key}/export — the calls of the last 30 days (or of a search) as a CSV file.
     */
    public function export(string $key): ResponseInterface
    {
        $repo = new MasterTenantRepository();
        if ($repo->findActiveTenant($key) === null
            || ! $repo->platformAdminOwnsTenant((int) session('platform_admin_id'), $key)
            || ! (new TenantConnection())->apply($key, 'platform')) {
            return $this->response->setStatusCode(404)->setJSON(['success' => false, 'message' => 'Client not found or inactive.']);
        }

        $search = trim(mb_substr((string) $this->request->getGet('q'), 0, 100));
        try {
            $logModel = new ApiRequestLogModel();
            $result   = $logModel->callsFor('', 'all', '', '', 5000, 0, $search);
            $seen     = $logModel->firstSeen($result['rows']);
        } catch (Throwable $e) {
            log_message('error', 'Platform API export for {key} failed: {msg}', ['key' => $key, 'msg' => $e->getMessage()]);

            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Cannot read this client database.']);
        }

        $out = fopen('php://temp', 'w+');
        fputcsv($out, ['Time', 'Method', 'API', 'Action', 'Record', 'Details', 'Changed', 'Result', 'User', 'API key', 'Device', 'IP', 'Location', 'New IP', 'Time taken (ms)']);
        foreach ($result['rows'] as $raw) {
            $r = $this->callRow($raw, $seen);
            // A cell that starts with = + - @ would run as a formula in Excel.
            $cells = [$r['created_at'], $r['method'], $r['endpoint'], $r['action'], $r['target'], $r['detail'], $r['changes'], $r['status_code'], $r['user'], $r['key'], $r['device'], $r['ip_address'], $r['location'], $r['new_ip'] ? 'yes' : '', $r['duration_ms']];
            fputcsv($out, array_map(static fn ($cell): string => preg_match('/^[=+\-@\t\r]/', (string) $cell) === 1 ? "'" . $cell : (string) $cell, $cells));
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="api-usage-' . preg_replace('/[^A-Za-z0-9_-]/', '', $key) . '-' . date('Ymd') . ($result['total'] > 5000 ? '-latest-5000-of-' . $result['total'] : '') . '.csv"')
            ->setBody("\xEF\xBB\xBF" . $csv);
    }

    /** "name: Ravi -> Ravi K; status: active -> blocked" from the stored changes. */
    protected function changesText(string $json): string
    {
        $changes = json_decode($json, true);
        if (! is_array($changes)) {
            return '';
        }
        $parts = [];
        foreach ($changes as $field => $pair) {
            if (is_array($pair) && count($pair) === 2) {
                $parts[] = $field . ': ' . ($pair[0] !== '' ? $pair[0] : '(empty)') . ' -> ' . ($pair[1] !== '' ? $pair[1] : '(empty)');
            }
        }

        return implode('; ', $parts);
    }

    /**
     * @param array<string, mixed> $r
     * @param array<string, int>   $seen first log id of each key + IP pair
     *
     * @return array<string, mixed>
     */
    protected function callRow(array $r, array $seen): array
    {
        $code = (int) ($r['status_code'] ?? 0);
        $ip   = (string) (($r['client_ip'] ?? '') !== '' ? $r['client_ip'] : ($r['ip_address'] ?? ''));

        return [
            'created_at'  => $r['created_at'] ?? '',
            'key'         => (string) (($r['token_name'] ?? '') !== '' ? $r['token_name'] : ('#' . ($r['token_id'] ?? ''))),
            'method'      => (string) ($r['method'] ?? ''),
            'endpoint'    => (string) ($r['endpoint'] ?? ''),
            'status_code' => $code,
            'outcome'     => $code >= 400 ? 'failed' : 'ran',
            'ip_address'  => $ip,
            'location'    => \App\Libraries\IpLocation::lookup($ip),
            'new_ip'      => $ip !== '' && ($seen[(int) ($r['token_id'] ?? 0) . '|' . $ip] ?? 0) === (int) ($r['id'] ?? -1),
            'action'      => (string) ($r['action'] ?? ''),
            'target'      => (string) ($r['target'] ?? ''),
            'detail'      => (string) ($r['detail'] ?? ''),
            'changes'     => $this->changesText((string) ($r['changes'] ?? '')),
            'via_mcp'     => ($r['action'] ?? '') !== '' && ! str_ends_with((string) ($r['endpoint'] ?? ''), '/mcp'),
            'user'        => (string) (($r['user_name'] ?? '') !== '' ? $r['user_name'] : ($r['user_email'] ?? '')),
            'device'      => self::deviceLabel((string) ($r['user_agent'] ?? '')),
            'duration_ms' => (int) ($r['duration_ms'] ?? 0),
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function groupDailyApis(array $rows): array
    {
        $days = [];
        foreach ($rows as $row) {
            $day = (string) ($row['day'] ?? '');
            if ($day === '') {
                continue;
            }
            if (! isset($days[$day])) {
                $days[$day] = ['date' => $day, 'total' => 0, 'failed' => 0, 'ok' => 0, 'apis' => []];
            }
            $total  = (int) ($row['total'] ?? 0);
            $failed = (int) ($row['failed'] ?? 0);
            $ok     = max(0, $total - $failed);
            $days[$day]['total']  += $total;
            $days[$day]['failed'] += $failed;
            $days[$day]['ok']     += $ok;
            $days[$day]['apis'][] = [
                'method'   => (string) ($row['method'] ?? ''),
                'endpoint' => (string) ($row['endpoint'] ?? ''),
                'total'    => $total,
                'failed'   => $failed,
                'ok'       => $ok,
            ];
        }

        return array_values($days);
    }
}
