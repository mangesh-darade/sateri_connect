<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

class ApiRequestLogModel extends Model
{
    use SelfHealingSchema;

    protected $table            = 'api_request_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'token_id',
        'token_name',
        'user_id',
        'method',
        'endpoint',
        'action',
        'target',
        'detail',
        'changes',
        'request_id',
        'status_code',
        'ip_address',
        'client_ip',
        'user_agent',
        'duration_ms',
        'created_at',
    ];

    protected $useTimestamps = false;

    /** Real caller IP: the one a proxy forwards (Cloudflare, load balancer), else the connecting address. */
    public static function clientIp(\CodeIgniter\HTTP\RequestInterface $request): string
    {
        // Forwarded headers are believed only when the connection comes from a private (internal proxy) address.
        $remote = (string) $request->getIPAddress();
        if (filter_var($remote, FILTER_VALIDATE_IP) === false || filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
            return $remote;
        }

        $forwarded = trim((string) $request->getHeaderLine('CF-Connecting-IP'));
        if (filter_var($forwarded, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
            return $forwarded;
        }

        // X-Forwarded-For: the caller can write the left side; each proxy adds the address it saw on the right.
        // So read from the right and take the first public address.
        $chain = array_reverse(array_map('trim', explode(',', (string) $request->getHeaderLine('X-Forwarded-For'))));
        foreach ($chain as $candidate) {
            if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                return $candidate;
            }
        }

        return $remote;
    }

    /** The record an MCP tool works on: the first of these arguments that is filled. */
    public static function targetOf(array $args): string
    {
        foreach (['phone', 'mobile', 'to', 'id', 'contact_id', 'q', 'name', 'template_name', 'conversation_id'] as $field) {
            if (isset($args[$field]) && is_scalar($args[$field]) && trim((string) $args[$field]) !== '') {
                return mb_substr(trim((string) $args[$field]), 0, 191);
            }
        }

        return '';
    }

    /** Switched on by the API filter for the length of one API request; models add their field changes to $changes. */
    public static bool $capture = false;

    /** @var array<string, array{0: string, 1: string}> field => [old value, new value] of the record this API call changed */
    public static array $changes = [];

    /**
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     */
    public static function recordChanges(array $old, array $new): void
    {
        if (! self::$capture) {
            return;
        }
        foreach ($new as $field => $value) {
            if (count(self::$changes) >= 30 || in_array($field, ['created_at', 'updated_at'], true) || (! is_scalar($value) && $value !== null)) {
                continue;
            }
            $before = isset($old[$field]) && is_scalar($old[$field]) ? (string) $old[$field] : '';
            if ($before !== (string) $value) {
                self::$changes[(string) $field] = [mb_substr($before, 0, 80), mb_substr((string) $value, 0, 80)];
            }
        }
    }

    /** One id for this PHP request, shared by the MCP row and the REST row the MCP call makes. */
    public static function requestId(): string
    {
        static $id = null;
        $id ??= bin2hex(random_bytes(8));

        return $id;
    }

    /**
     * What the caller sent, as short "field: value" text. Secrets are hidden.
     *
     * @param array<string, mixed> $args
     */
    /**
     * Hides secret fields and message text at every level of a nested value.
     *
     * @param array<mixed> $value
     *
     * @return array<mixed>
     */
    protected static function maskDeep(array $value): array
    {
        foreach ($value as $field => $item) {
            if (preg_match('/pass|token|secret|key|otp|pin|auth/i', (string) $field) === 1) {
                $value[$field] = '***';
            } elseif (preg_match('/text|message|body|content|caption|note/i', (string) $field) === 1) {
                $value[$field] = '(' . mb_strlen(is_array($item) ? (string) json_encode($item) : (string) $item) . ' chars)';
            } elseif (is_array($item)) {
                $value[$field] = self::maskDeep($item);
            }
        }

        return $value;
    }

    public static function detailOf(array $args): string
    {
        $parts = [];
        foreach ($args as $field => $value) {
            if (! is_scalar($value) && ! is_array($value)) {
                continue;
            }
            $text = is_array($value) ? (string) json_encode(self::maskDeep($value)) : (string) $value;
            if (preg_match('/pass|token|secret|key|otp|pin|auth/i', (string) $field) === 1) {
                $shown = '***';
            } elseif (preg_match('/text|message|body|content|caption|note/i', (string) $field) === 1) {
                $shown = '(' . mb_strlen($text) . ' chars)'; // message text can hold personal data: only its length is kept
            } else {
                $shown = mb_substr($text, 0, 80);
            }
            $parts[] = $field . ': ' . $shown;
        }

        return mb_substr(implode('; ', $parts), 0, 500);
    }

    /**
     * Headers the MCP endpoint adds to its own call to the REST API, so that call is logged with the real caller.
     * Signed with the app key: a caller cannot forge them on a direct request.
     *
     * @param array{ip: string, ua: string, action: string, target: string, detail: string, rid: string} $trace
     *
     * @return array<string, string>
     */
    public static function traceHeaders(array $trace): array
    {
        $key = self::traceKey();
        if ($key === '') {
            return []; // an empty key would make the signature guessable
        }
        $json = (string) json_encode($trace + ['ts' => time()]);

        return ['X-Sateri-Trace' => base64_encode($json), 'X-Sateri-Trace-Sig' => hash_hmac('sha256', $json, $key)];
    }

    /** Signing key for the trace headers, derived so the raw app key is never used as an HMAC key directly. */
    protected static function traceKey(): string
    {
        $key = (string) config('Encryption')->key;

        return $key === '' ? '' : hash_hmac('sha256', 'api-usage-trace', $key);
    }

    /** @return array{ip: string, ua: string, action: string, target: string, detail: string, rid: string}|null */
    public static function readTrace(\CodeIgniter\HTTP\RequestInterface $request): ?array
    {
        $key = self::traceKey();
        if ($key === '') {
            return null;
        }
        $json = base64_decode((string) $request->getHeaderLine('X-Sateri-Trace'), true);
        $sig  = (string) $request->getHeaderLine('X-Sateri-Trace-Sig');
        if ($json === false || $sig === '' || ! hash_equals(hash_hmac('sha256', $json, $key), $sig)) {
            return null;
        }
        $trace = json_decode($json, true);
        if (! is_array($trace) || abs(time() - (int) ($trace['ts'] ?? 0)) > 60) {
            return null; // a captured trace cannot be replayed later
        }

        return is_array($trace) ? $trace + ['ip' => '', 'ua' => '', 'action' => '', 'target' => '', 'detail' => '', 'rid' => ''] : null;
    }

    /**
     * Per-key usage over the last $days days: total calls, failed calls, last call, distinct IPs.
     *
     * @return array<int, array<string, mixed>> keyed by token_id
     */
    public function usageByToken(int $days = 30): array
    {
        $rows = $this->db->table($this->table)
            ->select('token_id, COUNT(*) AS total, SUM(status_code >= 400) AS failed, MAX(created_at) AS last_call, COUNT(DISTINCT COALESCE(NULLIF(client_ip, \'\'), ip_address)) AS ips', false)
            ->where('created_at >=', date('Y-m-d H:i:s', strtotime('-' . $days . ' days')))
            ->groupBy('token_id')
            ->get()
            ->getResultArray();

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['token_id']] = $row;
        }

        return $out;
    }

    /**
     * Day + actual API totals for the last $days days.
     *
     * @return list<array<string, mixed>>
     */
    public function dailyApis(int $days = 30): array
    {
        $since = date('Y-m-d 00:00:00', strtotime('-' . max(1, $days - 1) . ' days'));

        return $this->db->table($this->table)
            ->select("DATE(created_at) AS day, method, endpoint, COUNT(*) AS total, SUM(CASE WHEN status_code >= 400 THEN 1 ELSE 0 END) AS failed", false)
            ->where('created_at >=', $since)
            ->groupBy('DATE(created_at)', false)
            ->groupBy('method')
            ->groupBy('endpoint')
            ->orderBy('DATE(created_at)', 'DESC', false)
            ->orderBy('total', 'DESC')
            ->get()
            ->getResultArray();
    }

    /**
     * One page of real calls for a day, optionally one API and one outcome.
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function callsFor(string $day, string $outcome = 'all', string $method = '', string $endpoint = '', int $limit = 30, int $offset = 0, string $search = ''): array
    {
        $from = $day !== '' ? $day . ' 00:00:00' : date('Y-m-d 00:00:00', strtotime('-29 days')); // no day = the last 30 days
        $to   = $day !== '' ? $day . ' 23:59:59' : date('Y-m-d 23:59:59');
        $builder = $this->db->table($this->table . ' l')
            ->select('l.*, u.name AS user_name, u.email AS user_email')
            ->join('users u', 'u.id = l.user_id', 'left')
            ->where('l.created_at >=', $from)
            ->where('l.created_at <=', $to);

        if ($search !== '') {
            $builder->groupStart();
            foreach (['l.action', 'l.target', 'l.detail', 'l.token_name', 'l.client_ip', 'l.ip_address', 'l.user_agent', 'u.name', 'u.email'] as $column) {
                $builder->orLike($column, $search);
            }
            $builder->groupEnd();
        }

        if ($outcome === 'failed') {
            $builder->where('l.status_code >=', 400);
        } elseif ($outcome === 'ok') {
            $builder->where('l.status_code <', 400);
        }
        if ($method !== '') {
            $builder->where('l.method', $method);
        }
        if ($endpoint !== '') {
            $builder->where('l.endpoint', $endpoint);
        }

        $total = (int) $builder->countAllResults(false);
        $rows  = $builder->orderBy('l.id', 'DESC')->limit($limit, $offset)->get()->getResultArray();

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Ids of the first call of each (key, IP) pair, to flag an IP a key used for the first time.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return array<string, int> "tokenId|ip" => first log id
     */
    public function firstSeen(array $rows): array
    {
        $tokens = array_values(array_unique(array_filter(array_map(static fn (array $r): int => (int) ($r['token_id'] ?? 0), $rows))));
        $ips    = array_values(array_unique(array_filter(array_map(static fn (array $r): string => (string) (($r['client_ip'] ?? '') !== '' ? $r['client_ip'] : ($r['ip_address'] ?? '')), $rows))));
        if ($tokens === [] || $ips === []) {
            return [];
        }

        $found = $this->db->table($this->table)
            ->select("token_id, COALESCE(NULLIF(client_ip, ''), ip_address) AS ip, MIN(id) AS first_id", false)
            ->whereIn('token_id', $tokens)
            ->groupStart()->whereIn('client_ip', $ips)->orWhereIn('ip_address', $ips)->groupEnd()
            ->groupBy('token_id')
            ->groupBy("COALESCE(NULLIF(client_ip, ''), ip_address)", false)
            ->get()
            ->getResultArray();
        $out = [];
        foreach ($found as $row) {
            $out[(int) $row['token_id'] . '|' . $row['ip']] = (int) $row['first_id'];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recent(int $limit = 50): array
    {
        return $this->orderBy('id', 'DESC')->findAll($limit);
    }
}
