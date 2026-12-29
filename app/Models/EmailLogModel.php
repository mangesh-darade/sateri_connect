<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

class EmailLogModel extends Model
{
    use SelfHealingSchema;

    protected $table            = 'email_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'kind',
        'provider',
        'to_email',
        'subject',
        'status',
        'opened_at',
        'open_count',
        'clicked_at',
        'first_opened_at',
        'campaign_id',
        'click_count',
        'builder_id',
        'html_campaign_id',
        'drip_id',
        'message',
        'meta_json',
        'created_by',
    ];
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    public function recordOpen(int $logId): bool
    {
        return $this->recordEngagement($logId, 'open_count', 'opened_at');
    }

    public function recordClick(int $logId): bool
    {
        return $this->recordEngagement($logId, 'click_count', 'clicked_at');
    }

    protected function recordEngagement(int $logId, string $countCol, string $atCol): bool
    {
        if ($logId <= 0) {
            return false;
        }

        $now = date('Y-m-d H:i:s');

        return (bool) $this->db->table($this->table)
            ->where('id', $logId)
            ->set($countCol, "{$countCol} + 1", false)
            ->set($atCol, "COALESCE({$atCol}, '{$now}')", false)
            ->set('updated_at', $now)
            ->update();
    }

    /**
     * @param array<string, mixed> $meta
     */
    public function record(
        string $kind,
        string $status,
        string $subject,
        ?string $toEmail = null,
        ?string $provider = null,
        ?string $message = null,
        array $meta = [],
        ?int $userId = null,
        ?int $builderId = null,
        ?int $campaignId = null,
        ?int $dripId = null
    ): int {
        return (int) $this->insert([
            'kind'             => $kind,
            'provider'         => $provider,
            'to_email'         => $toEmail,
            'subject'          => $subject,
            'status'           => $status,
            'builder_id'       => $builderId,
            'html_campaign_id' => $campaignId,
            'drip_id'          => $dripId,
            'message'          => $message,
            'meta_json'        => $meta !== [] ? json_encode($meta) : null,
            'created_by'       => $userId,
        ], true);
    }

    /*
     * One send log can hold many recipients, so email numbers are counted per recipient from
     * email_recipient_events. An old campaign send with no recipient rows takes the number saved on the
     * campaign; any other log without rows counts as one email.
     * Use these sums only on a query that went through joinRecipientCounts().
     */
    private const TRACKED = 'COALESCE(rc.n_sent, 0) + COALESCE(rc.n_failed, 0) > 0';

    public const SUM_SENT    = 'SUM(CASE WHEN ' . self::TRACKED . " THEN rc.n_sent WHEN status = 'sent' THEN 1 ELSE 0 END)";
    public const SUM_FAILED  = 'SUM(CASE WHEN ' . self::TRACKED . " THEN rc.n_failed WHEN status = 'failed' THEN 1 ELSE 0 END)";
    public const SUM_OPENED  = 'SUM(CASE WHEN rc.n_open > 0 THEN rc.n_open WHEN open_count > 0 THEN 1 ELSE 0 END)';
    public const SUM_CLICKED = 'SUM(CASE WHEN rc.n_click > 0 THEN rc.n_click WHEN click_count > 0 THEN 1 ELSE 0 END)';

    // Delivery and bounce come only from Amazon SES notifications, so sends without them count as zero.
    public const SUM_DELIVERED = 'SUM(COALESCE(rc.n_delivery, 0))';
    public const SUM_BOUNCED   = 'SUM(COALESCE(rc.n_bounce, 0))';

    public function joinRecipientCounts($builder, ?string $alias = null): void
    {
        $events = $this->db->prefixTable('email_recipient_events');

        $counts = "SELECT log_id, SUM(event_type = 'sent') AS n_sent, SUM(event_type = 'failed') AS n_failed,"
            . " SUM(event_type = 'open') AS n_open, SUM(event_type = 'click') AS n_click,"
            . " SUM(event_type = 'delivery') AS n_delivery, SUM(event_type = 'bounce') AS n_bounce,"
            . " MAX(event_type = 'sent') AS is_tracked"
            . " FROM {$events} GROUP BY log_id";

        // A client without the recipient table yet keeps the old one-per-log numbers.
        if (! $this->db->tableExists('email_recipient_events')) {
            $counts = 'SELECT 0 AS log_id, 0 AS n_sent, 0 AS n_failed, 0 AS n_open, 0 AS n_click, 0 AS n_delivery, 0 AS n_bounce, 0 AS is_tracked';
        } elseif ($this->db->tableExists('email_html_campaigns')) {
            $logs      = $this->db->prefixTable($this->table);
            $campaigns = $this->db->prefixTable('email_html_campaigns');
            // Only when the campaign has a single send log, otherwise its saved number cannot be split.
            $old = "SELECT l.id AS log_id, h.sent_count AS n_sent, h.failed_count AS n_failed, 0 AS n_open, 0 AS n_click,"
                . " 0 AS n_delivery, 0 AS n_bounce, 0 AS is_tracked"
                . " FROM {$logs} l JOIN {$campaigns} h ON h.id = l.html_campaign_id"
                . " JOIN (SELECT MAX(id) AS id FROM {$logs} WHERE html_campaign_id IS NOT NULL"
                . " GROUP BY html_campaign_id HAVING COUNT(*) = 1) one ON one.id = l.id"
                . " WHERE l.status = 'sent' AND h.sent_count > 0"
                . " AND NOT EXISTS (SELECT 1 FROM {$events} e WHERE e.log_id = l.id AND e.event_type IN ('sent', 'failed'))";
            $counts = 'SELECT log_id, SUM(n_sent) AS n_sent, SUM(n_failed) AS n_failed, SUM(n_open) AS n_open,'
                . ' SUM(n_click) AS n_click, SUM(n_delivery) AS n_delivery, SUM(n_bounce) AS n_bounce,'
                . " MAX(is_tracked) AS is_tracked FROM ({$counts} UNION ALL {$old}) u GROUP BY log_id";
        }

        $builder->join(
            "({$counts}) rc",
            'rc.log_id = ' . ($alias ?? $this->db->prefixTable($this->table)) . '.id',
            'left',
            false
        );
    }

    /**
     * @return array{sent:int,failed:int,queued:int,total:int,opened:int,clicked:int,open_rate:float,click_rate:float}
     */
    public function summary(?string $from = null, ?string $to = null): array
    {
        $builder = $this->db->table($this->table)
            ->select(
                self::SUM_SENT . ' AS sent, ' . self::SUM_FAILED . " AS failed,
                SUM(CASE WHEN status = 'queued' THEN 1 ELSE 0 END) AS queued, "
                . self::SUM_OPENED . ' AS opened, ' . self::SUM_CLICKED . ' AS clicked',
                false
            );
        $this->joinRecipientCounts($builder);

        if ($from !== null && $from !== '') {
            $builder->where('created_at >=', $from);
        }
        if ($to !== null && $to !== '') {
            $builder->where('created_at <=', $to);
        }

        $row = $builder->get()->getRowArray() ?? [];
        $sent    = (int) ($row['sent'] ?? 0);
        $opened  = (int) ($row['opened'] ?? 0);
        $clicked = (int) ($row['clicked'] ?? 0);

        return [
            'sent'       => $sent,
            'failed'     => (int) ($row['failed'] ?? 0),
            'queued'     => (int) ($row['queued'] ?? 0),
            'total'      => $sent + (int) ($row['failed'] ?? 0) + (int) ($row['queued'] ?? 0),
            'opened'     => $opened,
            'clicked'    => $clicked,
            'open_rate'  => $sent > 0 ? round(($opened / $sent) * 100, 1) : 0.0,
            'click_rate' => $sent > 0 ? round(($clicked / $sent) * 100, 1) : 0.0,
        ];
    }

    /**
     * @return list<array{date:string,sent:int,failed:int}>
     */
    public function daily(string $from, string $to): array
    {
        try {
            $start = new \DateTimeImmutable($from, \App\Libraries\AppDateTime::appZone());
            $end   = new \DateTimeImmutable($to, \App\Libraries\AppDateTime::appZone());
        } catch (\Throwable $e) {
            return [];
        }

        if ($end < $start) {
            return [];
        }

        [$rangeStart, $rangeEnd] = \App\Libraries\AppDateTime::rangeBoundsUtc($from, $to);

        $rows = $this->db->table($this->table)
            ->select('created_at, status')
            ->where('created_at >=', $rangeStart)
            ->where('created_at <=', $rangeEnd)
            ->get()
            ->getResultArray();

        $byDay = [];
        foreach ($rows as $row) {
            $day = \App\Libraries\AppDateTime::format($row['created_at'] ?? null, 'Y-m-d', '');
            if ($day === '') {
                continue;
            }
            if (! isset($byDay[$day])) {
                $byDay[$day] = ['sent' => 0, 'failed' => 0];
            }
            $status = (string) ($row['status'] ?? '');
            if ($status === 'sent') {
                $byDay[$day]['sent']++;
            } elseif ($status === 'failed') {
                $byDay[$day]['failed']++;
            }
        }

        $out = [];
        for ($d = $start; $d <= $end; $d = $d->modify('+1 day')) {
            $day = $d->format('Y-m-d');
            $out[] = [
                'date'   => $day,
                'sent'   => $byDay[$day]['sent'] ?? 0,
                'failed' => $byDay[$day]['failed'] ?? 0,
            ];
        }

        return $out;
    }
}
