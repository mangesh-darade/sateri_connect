<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\EmailLogModel;
use CodeIgniter\Database\BaseBuilder;
use DateTimeImmutable;

/**
 * One source for Analytics / Reports / Delivery numbers.
 *
 * WhatsApp figures are campaign sends only (messages.campaign_id set).
 * Inbox chat is excluded. A reply counts only when it arrives from a contact
 * after that contact was sent the campaign.
 */
class ReportService
{
    public const RECIPIENT_PREVIEW = 100;

    /**
     * @return array{from:string,to:string,from_utc:string,to_utc:string}
     */
    public function dateRange(?string $from, ?string $to): array
    {
        $from = trim((string) $from);
        $to   = trim((string) $to);
        if ($from === '') {
            $from = (new DateTimeImmutable('now', AppDateTime::appZone()))
                ->modify('first day of this month')
                ->format('Y-m-d');
        }
        if ($to === '') {
            $to = function_exists('app_today_ymd') ? app_today_ymd() : date('Y-m-d');
        }

        try {
            $start = new DateTimeImmutable($from, AppDateTime::appZone());
            $end   = new DateTimeImmutable($to, AppDateTime::appZone());
        } catch (\Throwable) {
            $start = (new DateTimeImmutable('now', AppDateTime::appZone()))->modify('first day of this month');
            $end   = new DateTimeImmutable('now', AppDateTime::appZone());
            $from  = $start->format('Y-m-d');
            $to    = $end->format('Y-m-d');
        }

        if ($end < $start) {
            [$from, $to] = [$to, $from];
        }

        [$fromUtc, $toUtc] = AppDateTime::rangeBoundsUtc($from, $to);

        return [
            'from'     => $from,
            'to'       => $to,
            'from_utc' => $fromUtc,
            'to_utc'   => $toUtc,
        ];
    }

    /**
     * Abandoned cart reminders (WooCommerce, Shopify) with the delivery result of each queued WhatsApp message.
     * Carts are picked by their last activity inside the period.
     *
     * @param array{from_utc:string,to_utc:string} $range
     * @return array{rows: list<array<string, mixed>>, totals: array<string, int|float>}
     */
    public function cartReminders(array $range, string $status = ''): array
    {
        model(\App\Models\StoreCartModel::class); // creates the table on first use

        $b = db_connect()->table('store_carts c')
            ->select('c.*, q.status AS delivery_status, q.error_message AS delivery_error')
            ->join('message_queue q', 'q.id = c.queue_id', 'left')
            ->where('c.last_activity_at >=', $range['from_utc'])
            ->where('c.last_activity_at <=', $range['to_utc']);
        if (in_array($status, ['open', 'reminded', 'recovered', 'skipped'], true)) {
            $b->where('c.status', $status);
        }
        $rows = $b->orderBy('c.id', 'DESC')->limit(2000)->get()->getResultArray();

        $t = ['carts' => 0, 'reminded' => 0, 'delivered' => 0, 'failed' => 0, 'recovered' => 0, 'recovered_amount' => 0.0, 'cart_value' => 0.0, 'recovery_rate' => 0.0];
        foreach ($rows as $r) {
            $t['carts']++;
            $t['cart_value'] += (float) $r['amount'];
            if ((int) $r['reminders_sent'] > 0) {
                $t['reminded']++;
            }
            if ($r['delivery_status'] === 'sent') {
                $t['delivered']++;
            } elseif ($r['delivery_status'] === 'failed') {
                $t['failed']++;
            }
            if ($r['status'] === 'recovered') {
                $t['recovered']++;
                $t['recovered_amount'] += (float) $r['amount'];
            }
        }
        $t['recovery_rate'] = $t['reminded'] > 0 ? round($t['recovered'] / $t['reminded'] * 100, 1) : 0.0;

        return ['rows' => $rows, 'totals' => $t];
    }

    /**
     * New inbox conversations that started from a Click-to-WhatsApp ad, grouped by ad (first touch).
     * Headline and link come from the referral Meta attached to the customer's first message.
     *
     * @param array{from_utc:string,to_utc:string} $range
     * @return list<array{ad_id:string,headline:string,source_type:string,source_url:string,conversations:int,answered:int,first_at:?string,last_at:?string,campaign:string,spend_minor:?int,cost_per_conversation_minor:?int}>
     */
    public function ctwaAds(array $range): array
    {
        $db = db_connect();

        $ads = $db->query(
            "SELECT cv.ctwa_referral AS ad_id, COUNT(*) AS conversations,
                    SUM(EXISTS(SELECT 1 FROM messages o WHERE o.conversation_id = cv.id AND o.direction = 'outbound')) AS answered,
                    MIN(cv.created_at) AS first_at, MAX(cv.created_at) AS last_at
               FROM conversations cv
              WHERE cv.ctwa_referral IS NOT NULL AND cv.ctwa_referral <> ''
                AND cv.created_at >= ? AND cv.created_at <= ?
              GROUP BY cv.ctwa_referral
              ORDER BY conversations DESC
              LIMIT 100",
            [$range['from_utc'], $range['to_utc']]
        )->getResultArray();

        if ($ads === []) {
            return [];
        }

        $info = [];
        $rows = $db->table('conversations cv')
            ->select('cv.ctwa_referral AS ad_id, m.payload')
            ->join('messages m', "m.conversation_id = cv.id AND m.direction = 'inbound'")
            ->whereIn('cv.ctwa_referral', array_column($ads, 'ad_id'))
            ->where('cv.created_at >=', $range['from_utc'])
            ->where('cv.created_at <=', $range['to_utc'])
            ->like('m.payload', '"referral"')
            ->orderBy('m.id', 'DESC')
            ->limit(300)
            ->get()
            ->getResultArray();

        foreach ($rows as $r) {
            $adId = (string) $r['ad_id'];
            if (isset($info[$adId])) {
                continue;
            }
            $payload = json_decode((string) $r['payload'], true);
            $ref     = is_array($payload) ? ($payload['message']['referral'] ?? null) : null;
            if (is_array($ref)) {
                $info[$adId] = $ref;
            }
        }

        $out = [];
        foreach ($ads as $a) {
            $ref   = $info[(string) $a['ad_id']] ?? [];
            $url   = (string) ($ref['source_url'] ?? '');
            $out[] = [
                'ad_id'         => (string) $a['ad_id'],
                'headline'      => trim((string) ($ref['headline'] ?? '')),
                'source_type'   => (string) ($ref['source_type'] ?? ''),
                'source_url'    => str_starts_with($url, 'https://') ? $url : '',
                'conversations' => (int) $a['conversations'],
                'answered'      => (int) $a['answered'],
                'first_at'      => $a['first_at'],
                'last_at'       => $a['last_at'],
                'campaign'      => '',
                'spend_minor'   => null,
                'cost_per_conversation_minor' => null,
            ];
        }

        return $this->withAdSpend($out);
    }

    /**
     * Adds campaign name, spend and cost per chat to ads that were created in Ads (ad_campaigns.meta_ad_id
     * matches the ad id Meta sends). Ads made elsewhere keep null. Test-mode campaigns never match: they
     * have no Meta ad id.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function withAdSpend(array $rows): array
    {
        $db = db_connect();
        if ($rows === [] || ! $db->tableExists('ad_campaigns') || ! $db->tableExists('ad_metrics_daily')) {
            return $rows;
        }

        $found = $db->query(
            'SELECT c.meta_ad_id, MAX(c.name) AS name, COALESCE(SUM(m.spend_minor), 0) AS spend_minor
               FROM ad_campaigns c
               LEFT JOIN ad_metrics_daily m ON m.campaign_id = c.id
              WHERE c.is_mock = 0 AND c.meta_ad_id IN (' . implode(',', array_fill(0, count($rows), '?')) . ')
              GROUP BY c.meta_ad_id',
            array_column($rows, 'ad_id')
        )->getResultArray();

        $byAd = [];
        foreach ($found as $f) {
            $byAd[(string) $f['meta_ad_id']] = $f;
        }

        // Campaign builder ads are in ad_creatives. Spend is kept per campaign, not per ad, so only the
        // campaign name is added for them (the spend of the whole campaign would overstate one ad).
        $names = [];
        if ($db->fieldExists('meta_ad_id', 'ad_creatives')) {
            $builderAds = $db->query(
                'SELECT a.meta_ad_id, c.name
                   FROM ad_creatives a
                   JOIN ad_campaigns c ON c.id = a.campaign_id
                  WHERE c.is_mock = 0 AND a.meta_ad_id IN (' . implode(',', array_fill(0, count($rows), '?')) . ')',
                array_column($rows, 'ad_id')
            )->getResultArray();
            foreach ($builderAds as $b) {
                $names[(string) $b['meta_ad_id']] = (string) $b['name'];
            }
        }
        foreach ($rows as &$r) {
            $f = $byAd[$r['ad_id']] ?? null;
            if ($f === null) {
                if (isset($names[$r['ad_id']])) {
                    $r['campaign'] = $names[$r['ad_id']];
                }
                continue;
            }
            $r['campaign']    = (string) $f['name'];
            $r['spend_minor'] = (int) $f['spend_minor'];
            // Cost per chat uses the chats we actually received, not Meta's own count.
            $r['cost_per_conversation_minor'] = $r['conversations'] > 0 && $r['spend_minor'] > 0 ? (int) round($r['spend_minor'] / $r['conversations']) : null;
        }
        unset($r);

        return $rows;
    }

    /**
     * Inbox workload per assigned agent. An agent owns a conversation through
     * conversations.assigned_to, because messages do not record who sent them.
     * First response counts any non-campaign outbound reply, bots included.
     *
     * @param array{from_utc:string,to_utc:string} $range
     * @return list<array{user_id:?int,name:string,conversations:int,answered:int,avg_first_response_sec:?int,replies:int,open_now:int,csat_avg:?float,csat_count:int}>
     */
    public function agentPerformance(array $range): array
    {
        $db = db_connect();
        $p  = [$range['from_utc'], $range['to_utc']];

        $first = $db->query(
            "SELECT t.assigned_to AS user_id,
                    COUNT(*) AS conversations,
                    SUM(t.first_reply_at IS NOT NULL) AS answered,
                    AVG(TIMESTAMPDIFF(SECOND, t.first_in_at, t.first_reply_at)) AS avg_sec
             FROM (
                 SELECT c.assigned_to, fi.first_in_at,
                        (SELECT MIN(o.created_at) FROM messages o
                          WHERE o.conversation_id = c.id AND o.direction = 'outbound'
                            AND o.campaign_id IS NULL AND o.created_at > fi.first_in_at
                            AND o.created_at <= ?) AS first_reply_at
                 FROM (SELECT conversation_id, MIN(created_at) AS first_in_at
                         FROM messages
                        WHERE direction = 'inbound' AND conversation_id IS NOT NULL
                          AND created_at >= ? AND created_at <= ?
                        GROUP BY conversation_id) fi
                 JOIN conversations c ON c.id = fi.conversation_id
             ) t
             GROUP BY t.assigned_to",
            [$range['to_utc'], $range['from_utc'], $range['to_utc']]
        )->getResultArray();

        $replies = $db->query(
            "SELECT c.assigned_to AS user_id, COUNT(*) AS replies
               FROM messages m JOIN conversations c ON c.id = m.conversation_id
              WHERE m.direction = 'outbound' AND m.campaign_id IS NULL
                AND m.created_at >= ? AND m.created_at <= ?
              GROUP BY c.assigned_to",
            $p
        )->getResultArray();

        $open = $db->query(
            'SELECT assigned_to AS user_id, COUNT(*) AS open_now FROM conversations WHERE status IN (?, ?) GROUP BY assigned_to',
            [InboxStatus::OPEN, InboxStatus::PENDING]
        )->getResultArray();

        // CSAT answers by the agent the chat belonged to when the question was sent.
        $csat = [];
        try {
            model(\App\Models\CsatRatingModel::class); // creates the table on first use
            $csat = $db->query(
                'SELECT agent_id AS user_id, COUNT(*) AS csat_count, AVG(rating) AS csat_avg
                   FROM csat_ratings
                  WHERE rating IS NOT NULL AND answered_at >= ? AND answered_at <= ?
                  GROUP BY agent_id',
                $p
            )->getResultArray();
        } catch (\Throwable $e) {
            log_message('warning', 'CSAT report skipped: {msg}', ['msg' => $e->getMessage()]);
        }

        $rows = [];
        $slot = static function (array &$rows, mixed $uid): string {
            $key = $uid === null ? 'none' : (string) (int) $uid;
            $rows[$key] ??= [
                'user_id' => $uid === null ? null : (int) $uid, 'name' => '',
                'conversations' => 0, 'answered' => 0, 'avg_first_response_sec' => null,
                'replies' => 0, 'open_now' => 0, 'csat_avg' => null, 'csat_count' => 0,
            ];

            return $key;
        };

        foreach ($csat as $r) {
            $k = $slot($rows, $r['user_id']);
            $rows[$k]['csat_avg']   = round((float) $r['csat_avg'], 1);
            $rows[$k]['csat_count'] = (int) $r['csat_count'];
        }

        foreach ($first as $r) {
            $k = $slot($rows, $r['user_id']);
            $rows[$k]['conversations']          = (int) $r['conversations'];
            $rows[$k]['answered']               = (int) $r['answered'];
            $rows[$k]['avg_first_response_sec'] = $r['avg_sec'] === null ? null : (int) round((float) $r['avg_sec']);
        }
        foreach ($replies as $r) {
            $rows[$slot($rows, $r['user_id'])]['replies'] = (int) $r['replies'];
        }
        foreach ($open as $r) {
            $rows[$slot($rows, $r['user_id'])]['open_now'] = (int) $r['open_now'];
        }

        $ids   = array_filter(array_column($rows, 'user_id'));
        $names = $ids === [] ? [] : array_column(
            $db->table('users')->select('id, name')->whereIn('id', array_values($ids))->get()->getResultArray(),
            'name',
            'id'
        );
        foreach ($rows as &$row) {
            $row['name'] = $row['user_id'] === null ? 'Unassigned' : (string) ($names[$row['user_id']] ?? ('User #' . $row['user_id']));
        }
        unset($row);

        usort($rows, static fn (array $a, array $b): int => $b['conversations'] <=> $a['conversations']);

        return $rows;
    }

    /**
     * @param array{from:string,to:string,from_utc:string,to_utc:string} $range
     * @return array{
     *   summary:array<string,int|float>,
     *   daily:list<array<string,int|string>>,
     *   campaigns:list<array<string,int|float|string>>,
     *   recipients:list<array<string,mixed>>,
     *   recipient_total:int,
     *   campaign_options:list<array{id:int,name:string}>
     * }
     */
    public function whatsappReport(array $range, ?int $campaignId, bool $tables = true): array
    {
        $campaignId = ($campaignId !== null && $campaignId > 0) ? $campaignId : null;
        $summary    = $this->whatsappSummary($range['from_utc'], $range['to_utc'], $campaignId);
        $replies    = $this->whatsappRepliesByCampaign($range['from_utc'], $range['to_utc'], $campaignId);
        $summary['replies'] = array_sum($replies);

        // $tables = false: the page tables are server-side DataTables (Reports::campaignsData / recipientsData),
        // so the breakdown and recipient lists are not loaded here. Exports keep the default (full data).
        $breakdown  = $tables ? $this->whatsappCampaignBreakdown($range['from_utc'], $range['to_utc'], $campaignId, $replies) : [];
        $recipients = $tables ? $this->whatsappRecipients($range['from_utc'], $range['to_utc'], $campaignId, self::RECIPIENT_PREVIEW) : ['rows' => [], 'total' => 0];

        return [
            'summary'          => $summary,
            'daily'            => $this->whatsappDaily($range['from'], $range['to'], $range['from_utc'], $range['to_utc'], $campaignId),
            'campaigns'        => $breakdown,
            'recipients'       => $recipients['rows'],
            'recipient_total'  => $recipients['total'],
            'campaign_options' => $this->whatsappCampaignOptions(),
        ];
    }

    /**
     * @param array{from:string,to:string,from_utc:string,to_utc:string} $range
     * @return array{
     *   summary:array<string,int|float>,
     *   daily:list<array<string,int|string>>,
     *   campaigns:list<array<string,int|float|string>>,
     *   logs:list<array<string,mixed>>,
     *   unsubscribes:list<array<string,mixed>>,
     *   campaign_options:list<array{id:int,name:string}>
     * }
     */
    public function emailReport(array $range, ?int $campaignId, bool $tables = true): array
    {
        $campaignId = ($campaignId !== null && $campaignId > 0) ? $campaignId : null;
        $summary    = $this->emailSummary($range['from_utc'], $range['to_utc'], $campaignId);
        $unsubs     = $this->emailUnsubscribes($range['from_utc'], $range['to_utc'], $campaignId, 20);
        $summary['unsubscribes'] = $unsubs['count'];

        return [
            'summary'          => $summary,
            'daily'            => $this->emailDaily($range['from'], $range['to'], $range['from_utc'], $range['to_utc'], $campaignId),
            'campaigns'        => $tables ? $this->emailCampaignBreakdown($range['from_utc'], $range['to_utc'], $campaignId) : [],
            'logs'             => $tables ? $this->emailLogs($range['from_utc'], $range['to_utc'], $campaignId, 50) : [],
            'unsubscribes'     => $unsubs['rows'],
            'campaign_options' => $this->emailCampaignOptions(),
        ];
    }

    /**
     * Broadcast results grouped by the WhatsApp template they used. Only template sends that belong to
     * a campaign are counted; template messages sent by automations or one by one are not tracked here.
     *
     * @param array{from:string,to:string,from_utc:string,to_utc:string} $range
     *
     * @return list<array<string, mixed>>
     */
    public function whatsappTemplateReport(array $range): array
    {
        $db = db_connect();
        if (! $db->tableExists('messages') || ! $db->tableExists('campaigns') || ! $db->tableExists('templates')) {
            return [];
        }

        $rows = $db->table('messages m')
            ->select("t.id, t.name, t.language, t.category, t.status AS template_status,
                COUNT(DISTINCT c.id) AS campaigns,
                SUM(CASE WHEN m.status IN ('sent','delivered','read') THEN 1 ELSE 0 END) AS sent,
                SUM(CASE WHEN m.status IN ('delivered','read') THEN 1 ELSE 0 END) AS delivered,
                SUM(CASE WHEN m.status = 'read' THEN 1 ELSE 0 END) AS `read`,
                SUM(CASE WHEN m.status = 'failed' THEN 1 ELSE 0 END) AS failed", false)
            ->join('campaigns c', 'c.id = m.campaign_id')
            ->join('templates t', 't.id = c.template_id')
            ->where('m.direction', 'outbound')
            ->where('m.created_at >=', $range['from_utc'])
            ->where('m.created_at <=', $range['to_utc'])
            ->groupBy('t.id, t.name, t.language, t.category, t.status')
            ->orderBy('sent', 'DESC')
            ->get()->getResultArray();

        foreach ($rows as &$r) {
            $sent  = (int) $r['sent'];
            $total = $sent + (int) $r['failed'];
            $r['delivery_rate'] = $sent > 0 ? round(((int) $r['delivered'] / $sent) * 100, 1) : 0.0;
            $r['read_rate']     = $sent > 0 ? round(((int) $r['read'] / $sent) * 100, 1) : 0.0;
            $r['fail_rate']     = $total > 0 ? round(((int) $r['failed'] / $total) * 100, 1) : 0.0;
        }
        unset($r);

        return $rows;
    }

    /**
     * @return array{sent:int,delivered:int,read:int,failed:int,pending:int,replies:int,sent_only:int,delivered_only:int,delivery_rate:float,read_rate:float,fail_rate:float}
     */
    public function whatsappSummary(string $fromUtc, string $toUtc, ?int $campaignId = null): array
    {
        $builder = db_connect()->table('messages')
            ->select("
                SUM(CASE WHEN status IN ('sent','delivered','read') THEN 1 ELSE 0 END) AS sent,
                SUM(CASE WHEN status IN ('delivered','read') THEN 1 ELSE 0 END) AS delivered,
                SUM(CASE WHEN status = 'read' THEN 1 ELSE 0 END) AS `read`,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent_only,
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) AS delivered_only
            ", false)
            ->where('direction', 'outbound')
            ->where('campaign_id >', 0)
            ->where('created_at >=', $fromUtc)
            ->where('created_at <=', $toUtc);

        if ($campaignId !== null && $campaignId > 0) {
            $builder->where('campaign_id', $campaignId);
        }

        $row  = $builder->get()->getRowArray() ?: [];
        $sent = (int) ($row['sent'] ?? 0);
        $delivered = (int) ($row['delivered'] ?? 0);
        $read = (int) ($row['read'] ?? 0);
        $failed = (int) ($row['failed'] ?? 0);

        return [
            'sent'            => $sent,
            'delivered'       => $delivered,
            'read'            => $read,
            'failed'          => $failed,
            'pending'         => (int) ($row['pending'] ?? 0),
            'replies'         => 0,
            'sent_only'       => (int) ($row['sent_only'] ?? 0),
            'delivered_only'  => (int) ($row['delivered_only'] ?? 0),
            'delivery_rate'   => $this->rate($delivered, $sent),
            'read_rate'       => $this->rate($read, $delivered),
            'fail_rate'       => $this->rate($failed, $sent + $failed),
        ];
    }

    /**
     * @return list<array{date:string,label:string,sent:int,delivered:int,failed:int,pending:int}>
     */
    public function whatsappDaily(string $fromYmd, string $toYmd, string $fromUtc, string $toUtc, ?int $campaignId = null): array
    {
        $offset = $this->sqlOffset($fromYmd);
        $daySql = "DATE(CONVERT_TZ(created_at, '+00:00', " . db_connect()->escape($offset) . '))';

        $builder = db_connect()->table('messages')
            ->select("
                {$daySql} AS day,
                SUM(CASE WHEN status IN ('sent','delivered','read') THEN 1 ELSE 0 END) AS sent,
                SUM(CASE WHEN status IN ('delivered','read') THEN 1 ELSE 0 END) AS delivered,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending
            ", false)
            ->where('direction', 'outbound')
            ->where('campaign_id >', 0)
            ->where('created_at >=', $fromUtc)
            ->where('created_at <=', $toUtc)
            ->groupBy('day');

        if ($campaignId !== null && $campaignId > 0) {
            $builder->where('campaign_id', $campaignId);
        }

        $byDay = [];
        foreach ($builder->get()->getResultArray() as $row) {
            $day = (string) ($row['day'] ?? '');
            if ($day === '') {
                continue;
            }
            $byDay[$day] = [
                'sent'      => (int) ($row['sent'] ?? 0),
                'delivered' => (int) ($row['delivered'] ?? 0),
                'failed'    => (int) ($row['failed'] ?? 0),
                'pending'   => (int) ($row['pending'] ?? 0),
            ];
        }

        return $this->fillDays($fromYmd, $toYmd, $byDay, ['sent', 'delivered', 'failed', 'pending']);
    }

    /**
     * @param array<int,int> $repliesByCampaign
     * @return list<array{id:int,name:string,sent_count:int,delivered_count:int,read_count:int,failed_count:int,pending_count:int,reply_count:int,delivery_rate:float}>
     */
    public function whatsappCampaignBreakdown(string $fromUtc, string $toUtc, ?int $campaignId, array $repliesByCampaign = []): array
    {
        $builder = db_connect()->table('messages')
            ->select("
                campaign_id,
                SUM(CASE WHEN status IN ('sent','delivered','read') THEN 1 ELSE 0 END) AS sent_count,
                SUM(CASE WHEN status IN ('delivered','read') THEN 1 ELSE 0 END) AS delivered_count,
                SUM(CASE WHEN status = 'read' THEN 1 ELSE 0 END) AS read_count,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed_count,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_count
            ", false)
            ->where('direction', 'outbound')
            ->where('campaign_id >', 0)
            ->where('created_at >=', $fromUtc)
            ->where('created_at <=', $toUtc)
            ->groupBy('campaign_id');

        if ($campaignId !== null && $campaignId > 0) {
            $builder->where('campaign_id', $campaignId);
        }

        $live = [];
        foreach ($builder->get()->getResultArray() as $row) {
            $id = (int) ($row['campaign_id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $live[$id] = $row;
        }

        $ids = array_values(array_unique(array_merge(array_keys($live), array_keys($repliesByCampaign))));
        if ($campaignId !== null && $campaignId > 0 && ! in_array($campaignId, $ids, true)) {
            $ids[] = $campaignId;
        }

        $names = $this->namesById('campaigns', $ids);
        $out   = [];
        foreach ($ids as $id) {
            $row = $live[$id] ?? [];
            $sent = (int) ($row['sent_count'] ?? 0);
            $delivered = (int) ($row['delivered_count'] ?? 0);
            $replies = (int) ($repliesByCampaign[$id] ?? 0);
            $failed = (int) ($row['failed_count'] ?? 0);
            $pending = (int) ($row['pending_count'] ?? 0);
            if ($campaignId === null && ($sent + $delivered + $failed + $pending + $replies) === 0) {
                continue;
            }
            $out[] = [
                'id'              => $id,
                'name'            => $names[$id] ?? ('Campaign #' . $id),
                'sent_count'      => $sent,
                'delivered_count' => $delivered,
                'read_count'      => (int) ($row['read_count'] ?? 0),
                'failed_count'    => $failed,
                'pending_count'   => $pending,
                'reply_count'     => $replies,
                'delivery_rate'   => $this->rate($delivered, $sent),
            ];
        }

        usort($out, static fn (array $a, array $b): int => ($b['sent_count'] <=> $a['sent_count']) ?: strcmp($a['name'], $b['name']));

        return $out;
    }

    /**
     * @return array{total:int,rows:list<array<string,mixed>>}
     */
    public function whatsappRecipients(string $fromUtc, string $toUtc, ?int $campaignId, ?int $limit = self::RECIPIENT_PREVIEW, int $offset = 0): array
    {
        $total = (int) $this->recipientBuilder($fromUtc, $toUtc, $campaignId)->countAllResults();

        $builder = $this->recipientBuilder($fromUtc, $toUtc, $campaignId)
            ->select('campaign_contacts.contact_id, campaign_contacts.campaign_id, campaign_contacts.status, campaign_contacts.error_message, campaign_contacts.sent_at, campaign_contacts.delivered_at, campaign_contacts.read_at, contacts.name, contacts.mobile, campaigns.name AS campaign_name')
            ->orderBy('COALESCE(campaign_contacts.sent_at, campaign_contacts.created_at)', 'DESC', false);

        if ($limit !== null && $limit > 0) {
            $builder->limit($limit, max(0, $offset));
        }

        $rows = [];
        foreach ($builder->get()->getResultArray() as $row) {
            $rows[] = [
                'contact_id'    => (int) ($row['contact_id'] ?? 0),
                'campaign_id'   => (int) ($row['campaign_id'] ?? 0),
                'name'          => (string) ($row['name'] ?? ''),
                'mobile'        => (string) ($row['mobile'] ?? ''),
                'status'        => (string) ($row['status'] ?? ''),
                'campaign_name' => (string) ($row['campaign_name'] ?? ''),
                'sent_at'       => $row['sent_at'] ?? null,
                'delivered_at'  => $row['delivered_at'] ?? null,
                'read_at'       => $row['read_at'] ?? null,
                'error_message' => (string) ($row['error_message'] ?? ''),
            ];
        }

        return ['total' => $total, 'rows' => $rows];
    }

    /**
     * @return array{campaign_id:int,campaign_name:string,total:int,page:int,per_page:int,contacts:list<array<string,mixed>>}
     */
    public function campaignContactsPage(int $campaignId, string $fromUtc, string $toUtc, int $page, int $perPage): array
    {
        $page    = max(1, $page);
        $perPage = max(1, min(500, $perPage));
        $bundle  = $this->whatsappRecipients($fromUtc, $toUtc, $campaignId, $perPage, ($page - 1) * $perPage);
        $name    = $this->namesById('campaigns', [$campaignId])[$campaignId] ?? '';

        $contacts = [];
        foreach ($bundle['rows'] as $row) {
            $contacts[] = [
                'contact_id'    => $row['contact_id'],
                'name'          => $row['name'],
                'mobile'        => $row['mobile'],
                'status'        => $row['status'],
                'sent_at'       => format_app_datetime($row['sent_at'] ?? null),
                'delivered_at'  => format_app_datetime($row['delivered_at'] ?? null),
                'read_at'       => format_app_datetime($row['read_at'] ?? null),
                'error_message' => $row['error_message'],
            ];
        }

        return [
            'campaign_id'   => $campaignId,
            'campaign_name' => $name,
            'total'         => $bundle['total'],
            'page'          => $page,
            'per_page'      => $perPage,
            'contacts'      => $contacts,
        ];
    }

    /**
     * @return array{sent:int,failed:int,queued:int,total:int,opened:int,clicked:int,delivered:int,bounced:int,open_rate:float,click_rate:float,ctor:float,fail_rate:float,unsubscribes:int}
     */
    public function emailSummary(string $fromUtc, string $toUtc, ?int $campaignId = null): array
    {
        $row = $this->emailAggregate($fromUtc, $toUtc, $campaignId, false);
        $sent = (int) ($row['sent'] ?? 0);
        $opened = (int) ($row['opened'] ?? 0);
        $clicked = (int) ($row['clicked'] ?? 0);
        $failed = (int) ($row['failed'] ?? 0);

        return [
            'sent'         => $sent,
            'failed'       => $failed,
            'queued'       => (int) ($row['queued'] ?? 0),
            'total'        => (int) ($row['total'] ?? 0),
            'opened'       => $opened,
            'clicked'      => $clicked,
            'delivered'    => (int) ($row['delivered'] ?? 0),
            'bounced'      => (int) ($row['bounced'] ?? 0),
            'open_rate'    => $this->rate($opened, $sent),
            'click_rate'   => $this->rate($clicked, $sent),
            'ctor'         => $this->rate($clicked, $opened),
            'fail_rate'    => $this->rate($failed, $sent + $failed),
            'unsubscribes' => 0,
        ];
    }

    /**
     * @return list<array{date:string,label:string,sent:int,failed:int,queued:int}>
     */
    public function emailDaily(string $fromYmd, string $toYmd, string $fromUtc, string $toUtc, ?int $campaignId = null): array
    {
        if (! db_connect()->tableExists('email_logs')) {
            return $this->fillDays($fromYmd, $toYmd, [], ['sent', 'failed', 'queued']);
        }

        $offset = $this->sqlOffset($fromYmd);
        $daySql = "DATE(CONVERT_TZ(created_at, '+00:00', " . db_connect()->escape($offset) . '))';

        $builder = db_connect()->table('email_logs')
            ->select(
                "{$daySql} AS day, " . EmailLogModel::SUM_SENT . ' AS sent, ' . EmailLogModel::SUM_FAILED . " AS failed,
                SUM(CASE WHEN status = 'queued' THEN 1 ELSE 0 END) AS queued",
                false
            )
            ->where('created_at >=', $fromUtc)
            ->where('created_at <=', $toUtc)
            ->groupBy('day');
        model(EmailLogModel::class)->joinRecipientCounts($builder);

        $this->applyEmailCampaignFilter($builder, $campaignId);

        $byDay = [];
        foreach ($builder->get()->getResultArray() as $row) {
            $day = (string) ($row['day'] ?? '');
            if ($day === '') {
                continue;
            }
            $byDay[$day] = [
                'sent'   => (int) ($row['sent'] ?? 0),
                'failed' => (int) ($row['failed'] ?? 0),
                'queued' => (int) ($row['queued'] ?? 0),
            ];
        }

        return $this->fillDays($fromYmd, $toYmd, $byDay, ['sent', 'failed', 'queued']);
    }

    /**
     * @return list<array{id:int,name:string,sent_count:int,queued_count:int,failed_count:int,opened_count:int,clicked_count:int,open_rate:float}>
     */
    public function emailCampaignBreakdown(string $fromUtc, string $toUtc, ?int $campaignId = null): array
    {
        if (! db_connect()->tableExists('email_logs')) {
            return [];
        }

        $builder = db_connect()->table('email_logs')
            ->select(
                'html_campaign_id, ' . EmailLogModel::SUM_SENT . ' AS sent_count, '
                . "SUM(CASE WHEN status = 'queued' THEN 1 ELSE 0 END) AS queued_count, "
                . EmailLogModel::SUM_FAILED . ' AS failed_count, '
                . EmailLogModel::SUM_OPENED . ' AS opened_count, '
                . EmailLogModel::SUM_CLICKED . ' AS clicked_count, MIN(created_at) AS first_sent_at, '
                . EmailLogModel::SUM_DELIVERED . ' AS delivered_count, ' . EmailLogModel::SUM_BOUNCED . ' AS bounced_count',
                false
            )
            ->where('created_at >=', $fromUtc)
            ->where('created_at <=', $toUtc)
            ->where('html_campaign_id >', 0)
            ->groupBy('html_campaign_id');
        model(EmailLogModel::class)->joinRecipientCounts($builder);

        if ($campaignId !== null && $campaignId > 0) {
            $builder->where('html_campaign_id', $campaignId);
        }

        $live = [];
        $ids  = [];
        foreach ($builder->get()->getResultArray() as $row) {
            $id = (int) ($row['html_campaign_id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $live[$id] = $row;
            $ids[] = $id;
        }

        if ($campaignId !== null && $campaignId > 0 && ! isset($live[$campaignId])) {
            $ids[] = $campaignId;
        }

        $names    = $this->emailNamesById($ids);
        $contacts = $this->emailContactCounts($ids);
        $skipped  = $this->emailSkippedCounts($ids);
        $out      = [];
        foreach ($ids as $id) {
            $row = $live[$id] ?? [];
            $sent = (int) ($row['sent_count'] ?? 0);
            $out[] = [
                'id'            => $id,
                'name'          => $names[$id] ?? ('Campaign #' . $id),
                'contact_count' => $contacts[$id] ?? 0,
                'skipped_count' => $skipped[$id] ?? null,
                'sent_count'    => $sent,
                'queued_count'  => (int) ($row['queued_count'] ?? 0),
                'failed_count'  => (int) ($row['failed_count'] ?? 0),
                'opened_count'  => (int) ($row['opened_count'] ?? 0),
                'clicked_count' => (int) ($row['clicked_count'] ?? 0),
                'open_rate'     => $this->rate((int) ($row['opened_count'] ?? 0), $sent),
                'first_sent_at' => (string) ($row['first_sent_at'] ?? ''),
                'delivered_count' => (int) ($row['delivered_count'] ?? 0),
                'bounced_count'   => (int) ($row['bounced_count'] ?? 0),
            ];
        }

        if ($campaignId === null) {
            $other = $this->emailAggregate($fromUtc, $toUtc, null, true);
            $otherTotal = (int) ($other['total'] ?? 0);
            if ($otherTotal > 0) {
                $sent = (int) ($other['sent'] ?? 0);
                $out[] = [
                    'id'            => 0,
                    'name'          => 'Single, bulk, and drip',
                    'contact_count' => 0,
                    'skipped_count' => null,
                    'sent_count'    => $sent,
                    'queued_count'  => (int) ($other['queued'] ?? 0),
                    'failed_count'  => (int) ($other['failed'] ?? 0),
                    'opened_count'  => (int) ($other['opened'] ?? 0),
                    'clicked_count' => (int) ($other['clicked'] ?? 0),
                    'open_rate'     => $this->rate((int) ($other['opened'] ?? 0), $sent),
                    'first_sent_at' => (string) ($other['first_sent_at'] ?? ''),
                    'delivered_count' => (int) ($other['delivered'] ?? 0),
                    'bounced_count'   => (int) ($other['bounced'] ?? 0),
                ];
            }
        }

        // Newest send first; the stored value is Y-m-d H:i:s, so text order is date order.
        usort($out, static fn (array $a, array $b): int => strcmp($b['first_sent_at'], $a['first_sent_at']) ?: strcmp($a['name'], $b['name']));

        return $out;
    }

    /**
     * All-time delivery and engagement numbers of email campaigns, counted per recipient.
     *
     * @param list<int> $ids
     *
     * @return array<int,array{delivered:int,bounced:int,opened:int,clicked:int,first_sent_at:string,tracked:bool}>
     */
    public function emailCampaignStats(array $ids): array
    {
        if ($ids === [] || ! db_connect()->tableExists('email_logs')) {
            return [];
        }

        $builder = db_connect()->table('email_logs')
            ->select(
                'html_campaign_id, ' . EmailLogModel::SUM_DELIVERED . ' AS delivered, ' . EmailLogModel::SUM_BOUNCED . ' AS bounced, '
                . EmailLogModel::SUM_OPENED . ' AS opened, ' . EmailLogModel::SUM_CLICKED . ' AS clicked, MIN(created_at) AS first_sent_at, MAX(COALESCE(rc.is_tracked, 0)) AS is_tracked',
                false
            )
            ->whereIn('html_campaign_id', $ids)
            ->groupBy('html_campaign_id');
        model(EmailLogModel::class)->joinRecipientCounts($builder);

        $out = [];
        foreach ($builder->get()->getResultArray() as $row) {
            $out[(int) $row['html_campaign_id']] = [
                'delivered'     => (int) $row['delivered'],
                'bounced'       => (int) $row['bounced'],
                'opened'        => (int) $row['opened'],
                'clicked'       => (int) $row['clicked'],
                'first_sent_at' => (string) $row['first_sent_at'],
                'tracked'       => (int) $row['is_tracked'] === 1,
            ];
        }

        return $out;
    }

    /**
     * Unique lower-cased emails chosen for an email campaign: its saved list, or the contacts of its group.
     *
     * @param array<string,mixed> $campaign needs `recipients` and `label_name`
     *
     * @return list<string>
     */
    public function emailContactList(array $campaign): array
    {
        $recipients = is_array($campaign['recipients'] ?? null) ? $campaign['recipients'] : [];
        if ($recipients === [] && ! empty($campaign['label_name'])) {
            $tagModel = model(\App\Models\TagModel::class);
            $tag = $tagModel->where('name', $campaign['label_name'])->first();
            if (! $tag && ctype_digit((string) $campaign['label_name'])) {
                $tag = $tagModel->find((int) $campaign['label_name']);
            }
            if ($tag) {
                foreach ($tagModel->getContacts((int) $tag['id']) as $contact) {
                    $email = strtolower(trim((string) ($contact['email'] ?? '')));
                    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $recipients[] = $email;
                    }
                }
            }
        }

        return array_values(array_unique(array_map(static fn ($e): string => strtolower(trim((string) $e)), $recipients)));
    }

    /**
     * Contacts chosen for each email campaign: its saved recipient list, or the contacts of its group.
     *
     * @param list<int> $ids
     *
     * @return array<int,int> campaign id => number of contacts
     */
    public function emailContactCounts(array $ids): array
    {
        return array_map('count', $this->emailContactLists($ids));
    }

    /**
     * Chosen contacts that were never mailed (bounced earlier, unsubscribed or invalid), same rule as the
     * "skipped" status on the campaign page. Campaigns without per-address tracking are left out.
     *
     * @param list<int> $ids
     *
     * @return array<int,int> campaign id => number skipped
     */
    public function emailSkippedCounts(array $ids): array
    {
        if ($ids === [] || ! db_connect()->tableExists('email_recipient_events')) {
            return [];
        }

        $rows = db_connect()->table('email_recipient_events')
            ->select("campaign_id, email, MAX(event_type = 'sent') AS was_sent", false)
            ->whereIn('campaign_id', $ids)
            ->whereIn('event_type', ['sent', 'failed', 'delivery', 'bounce'])
            ->groupBy('campaign_id, email')
            ->get()->getResultArray();

        $mailed  = [];
        $tracked = [];
        foreach ($rows as $row) {
            $mailed[(int) $row['campaign_id']][strtolower((string) $row['email'])] = true;
            if ((int) $row['was_sent'] === 1) {
                $tracked[(int) $row['campaign_id']] = true;
            }
        }
        $mailed = array_intersect_key($mailed, $tracked);
        if ($mailed === []) {
            return [];
        }

        $sent = db_connect()->table('email_html_campaigns')
            ->select('id')
            ->whereIn('id', array_keys($mailed))
            ->where('status', 'sent')
            ->get()->getResultArray();

        $out = [];
        foreach ($this->emailContactLists(array_map('intval', array_column($sent, 'id'))) as $id => $emails) {
            $out[$id] = count(array_diff($emails, array_keys($mailed[$id])));
        }

        return $out;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int,list<string>> campaign id => chosen emails
     */
    private function emailContactLists(array $ids): array
    {
        if ($ids === [] || ! db_connect()->tableExists('email_html_campaigns')) {
            return [];
        }

        $rows = db_connect()->table('email_html_campaigns')
            ->select('id, recipients_json, label_name')
            ->whereIn('id', $ids)
            ->get()->getResultArray();

        $out = [];
        foreach ($rows as $row) {
            $emails = json_decode((string) ($row['recipients_json'] ?? ''), true);
            $row['recipients'] = is_array($emails) ? $emails : [];
            $out[(int) $row['id']] = $this->emailContactList($row);
        }

        return $out;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function emailLogs(string $fromUtc, string $toUtc, ?int $campaignId, int $limit = 50): array
    {
        if (! db_connect()->tableExists('email_logs')) {
            return [];
        }

        $builder = model(EmailLogModel::class)
            ->where('created_at >=', $fromUtc)
            ->where('created_at <=', $toUtc)
            ->orderBy('id', 'DESC');

        if ($campaignId !== null && $campaignId > 0) {
            $builder->where('html_campaign_id', $campaignId);
        }

        $logs = [];
        foreach ($builder->findAll(max(1, $limit)) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $logs[] = [
                'id'          => (int) ($row['id'] ?? 0),
                'created_at'  => (string) ($row['created_at'] ?? ''),
                'kind'        => (string) ($row['kind'] ?? ''),
                'to_email'    => (string) ($row['to_email'] ?? ''),
                'subject'     => (string) ($row['subject'] ?? ''),
                'provider'    => (string) ($row['provider'] ?? ''),
                'status'      => (string) ($row['status'] ?? ''),
                'open_count'  => (int) ($row['open_count'] ?? 0),
                'click_count' => (int) ($row['click_count'] ?? 0),
            ];
        }

        return $logs;
    }

    // ------------------------------------------------------------------------------------------
    // Server-side DataTables builders. Aggregated tables are a derived table (inner GROUP BY, outer
    // plain SELECT) so DataTablesQuery can count, search, sort and page them in SQL.
    // ------------------------------------------------------------------------------------------

    private function derived(BaseBuilder $inner, string $alias = 'x'): BaseBuilder
    {
        return db_connect()->newQuery()->fromSubquery($inner, $alias);
    }

    /**
     * One row per campaign: id, name, sent_count, delivered_count, read_count, failed_count, pending_count.
     * Replies are attached per page by the controller.
     */
    public function whatsappCampaignTable(string $fromUtc, string $toUtc, ?int $campaignId): BaseBuilder
    {
        $inner = db_connect()->table('messages m')
            ->select("m.campaign_id AS id, COALESCE(MAX(c.name), CONCAT('Campaign #', m.campaign_id)) AS name,
                SUM(CASE WHEN m.status IN ('sent','delivered','read') THEN 1 ELSE 0 END) AS sent_count,
                SUM(CASE WHEN m.status IN ('delivered','read') THEN 1 ELSE 0 END) AS delivered_count,
                SUM(CASE WHEN m.status = 'read' THEN 1 ELSE 0 END) AS read_count,
                SUM(CASE WHEN m.status = 'failed' THEN 1 ELSE 0 END) AS failed_count,
                SUM(CASE WHEN m.status = 'pending' THEN 1 ELSE 0 END) AS pending_count", false)
            ->join('campaigns c', 'c.id = m.campaign_id', 'left')
            ->where('m.direction', 'outbound')
            ->where('m.campaign_id >', 0)
            ->where('m.created_at >=', $fromUtc)
            ->where('m.created_at <=', $toUtc)
            ->groupBy('m.campaign_id');
        if ($campaignId !== null && $campaignId > 0) {
            $inner->where('m.campaign_id', $campaignId);
        }

        return $this->derived($inner);
    }

    /** Campaign recipients in the range, with contact and campaign names. */
    public function whatsappRecipientTable(string $fromUtc, string $toUtc, ?int $campaignId): BaseBuilder
    {
        return $this->recipientBuilder($fromUtc, $toUtc, $campaignId)
            ->select('campaign_contacts.id, campaign_contacts.contact_id, campaign_contacts.campaign_id, campaign_contacts.status, campaign_contacts.error_message, campaign_contacts.sent_at, campaign_contacts.delivered_at, campaign_contacts.read_at, contacts.name, contacts.mobile, campaigns.name AS campaign_name');
    }

    /**
     * One row per email campaign; sends without a campaign (single, bulk, drip) are one row with id 0 when no
     * campaign filter is active. Columns: id, name, sent_count, queued_count, failed_count, opened_count, clicked_count,
     * first_sent_at (first send in the range).
     */
    public function emailCampaignTable(string $fromUtc, string $toUtc, ?int $campaignId): BaseBuilder
    {
        // The campaign table also has a status column, so the log columns carry the alias here.
        $sums = str_replace(
            ['status =', 'open_count', 'click_count'],
            ['l.status =', 'l.open_count', 'l.click_count'],
            [EmailLogModel::SUM_SENT, EmailLogModel::SUM_FAILED, EmailLogModel::SUM_OPENED, EmailLogModel::SUM_CLICKED]
        );

        $inner = db_connect()->table('email_logs l')
            ->select("COALESCE(l.html_campaign_id, 0) AS id,
                CASE WHEN COALESCE(l.html_campaign_id, 0) = 0 THEN 'Single, bulk, and drip'
                     ELSE COALESCE(NULLIF(TRIM(MAX(h.name)), ''), NULLIF(TRIM(MAX(h.subject)), ''), CONCAT('Campaign #', l.html_campaign_id)) END AS name,
                {$sums[0]} AS sent_count,
                SUM(CASE WHEN l.status = 'queued' THEN 1 ELSE 0 END) AS queued_count,
                {$sums[1]} AS failed_count,
                {$sums[2]} AS opened_count,
                {$sums[3]} AS clicked_count,
                MIN(l.created_at) AS first_sent_at,
                " . EmailLogModel::SUM_DELIVERED . ' AS delivered_count, ' . EmailLogModel::SUM_BOUNCED . ' AS bounced_count', false)
            ->join('email_html_campaigns h', 'h.id = l.html_campaign_id', 'left')
            ->where('l.created_at >=', $fromUtc)
            ->where('l.created_at <=', $toUtc)
            ->groupBy('COALESCE(l.html_campaign_id, 0)', false);
        model(EmailLogModel::class)->joinRecipientCounts($inner, 'l');
        if ($campaignId !== null && $campaignId > 0) {
            $inner->where('l.html_campaign_id', $campaignId);
        }

        return $this->derived($inner);
    }

    /** Individual email sends in the range. */
    public function emailLogTable(string $fromUtc, string $toUtc, ?int $campaignId): BaseBuilder
    {
        $b = db_connect()->table('email_logs l')
            ->select('l.id, l.created_at, l.kind, l.to_email, l.subject, l.status, l.open_count, l.click_count')
            ->where('l.created_at >=', $fromUtc)
            ->where('l.created_at <=', $toUtc);
        if ($campaignId !== null && $campaignId > 0) {
            $b->where('l.html_campaign_id', $campaignId);
        }

        return $b;
    }

    /**
     * @param array{from_utc:string,to_utc:string} $range
     */
    private function templateInner(array $range): BaseBuilder
    {
        return db_connect()->table('messages m')
            ->select("t.id, t.name, t.language, t.category, t.status AS template_status,
                COUNT(DISTINCT c.id) AS campaigns,
                SUM(CASE WHEN m.status IN ('sent','delivered','read') THEN 1 ELSE 0 END) AS sent,
                SUM(CASE WHEN m.status IN ('delivered','read') THEN 1 ELSE 0 END) AS delivered,
                SUM(CASE WHEN m.status = 'read' THEN 1 ELSE 0 END) AS `read`,
                SUM(CASE WHEN m.status = 'failed' THEN 1 ELSE 0 END) AS failed", false)
            ->join('campaigns c', 'c.id = m.campaign_id')
            ->join('templates t', 't.id = c.template_id')
            ->where('m.direction', 'outbound')
            ->where('m.created_at >=', $range['from_utc'])
            ->where('m.created_at <=', $range['to_utc'])
            ->groupBy('t.id, t.name, t.language, t.category, t.status');
    }

    /**
     * One row per template, same figures as whatsappTemplateReport() but pageable in SQL.
     *
     * @param array{from_utc:string,to_utc:string} $range
     */
    public function whatsappTemplateTable(array $range): BaseBuilder
    {
        return $this->derived($this->templateInner($range));
    }

    /**
     * Totals for the template report cards, in one query.
     *
     * @param array{from_utc:string,to_utc:string} $range
     *
     * @return array{templates:int,campaigns:int,sent:int,delivered:int,read:int,failed:int}
     */
    public function whatsappTemplateTotals(array $range): array
    {
        $out = ['templates' => 0, 'campaigns' => 0, 'sent' => 0, 'delivered' => 0, 'read' => 0, 'failed' => 0];
        $db  = db_connect();
        if (! $db->tableExists('messages') || ! $db->tableExists('campaigns') || ! $db->tableExists('templates')) {
            return $out;
        }

        $row = $this->derived($this->templateInner($range))
            ->select('COUNT(*) AS templates, COALESCE(SUM(x.campaigns),0) AS campaigns, COALESCE(SUM(x.sent),0) AS sent, COALESCE(SUM(x.delivered),0) AS delivered, COALESCE(SUM(x.`read`),0) AS `read`, COALESCE(SUM(x.failed),0) AS failed', false)
            ->get()->getRowArray() ?: [];
        foreach ($out as $k => $_) {
            $out[$k] = (int) ($row[$k] ?? 0);
        }

        return $out;
    }

    /**
     * Customers who replied, per campaign: each customer counts once however many messages they send.
     * A reply is an inbound message that arrives after the campaign was sent to that customer; it belongs to
     * the latest campaign sent to them before it.
     *
     * @return array<int,int>
     */
    public function whatsappRepliesByCampaign(string $fromUtc, string $toUtc, ?int $campaignId, ?array $ids = null): array
    {
        $sql = "
            SELECT attributed.campaign_id, COUNT(DISTINCT attributed.contact_id) AS reply_count
            FROM (
                SELECT m.id, m.contact_id,
                    (
                        SELECT cc.campaign_id
                        FROM campaign_contacts cc
                        WHERE cc.contact_id = m.contact_id
                          AND cc.sent_at IS NOT NULL
                          AND cc.sent_at <= m.created_at
                        ORDER BY cc.sent_at DESC, cc.id DESC
                        LIMIT 1
                    ) AS campaign_id
                FROM messages m
                WHERE m.direction = 'inbound'
                  AND m.created_at >= ?
                  AND m.created_at <= ?
            ) attributed
            WHERE attributed.campaign_id IS NOT NULL
        ";
        $binds = [$fromUtc, $toUtc];
        if ($campaignId !== null && $campaignId > 0) {
            $sql .= ' AND attributed.campaign_id = ?';
            $binds[] = $campaignId;
        }
        if ($ids !== null) {
            $ids = array_values(array_filter(array_map('intval', $ids)));
            if ($ids === []) {
                return [];
            }
            $sql .= ' AND attributed.campaign_id IN (' . implode(',', $ids) . ')';
        }
        $sql .= ' GROUP BY attributed.campaign_id';

        $out = [];
        foreach (db_connect()->query($sql, $binds)->getResultArray() as $row) {
            $id = (int) ($row['campaign_id'] ?? 0);
            if ($id > 0) {
                $out[$id] = (int) ($row['reply_count'] ?? 0);
            }
        }

        return $out;
    }

    /**
     * @return list<array{id:int,name:string}>
     */
    private function whatsappCampaignOptions(): array
    {
        $out = [];
        foreach (db_connect()->table('campaigns')->select('id, name')->orderBy('name', 'ASC')->get()->getResultArray() as $row) {
            $out[] = ['id' => (int) ($row['id'] ?? 0), 'name' => (string) ($row['name'] ?? '')];
        }

        return $out;
    }

    /**
     * @return list<array{id:int,name:string}>
     */
    private function emailCampaignOptions(): array
    {
        if (! db_connect()->tableExists('email_html_campaigns')) {
            return [];
        }

        $out = [];
        foreach (db_connect()->table('email_html_campaigns')->select('id, name, subject')->orderBy('name', 'ASC')->get()->getResultArray() as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                $name = trim((string) ($row['subject'] ?? ''));
            }
            $out[] = ['id' => (int) ($row['id'] ?? 0), 'name' => $name !== '' ? $name : ('Campaign #' . (int) ($row['id'] ?? 0))];
        }

        return $out;
    }

    /** Recipient statuses behind each retarget segment. Unread means delivered but not read. */
    private const RETARGET_SEGMENTS = [
        'sent'        => ['sent', 'delivered', 'read'],
        'unsent'      => ['pending', 'queued', 'failed'],
        'delivered'   => ['delivered', 'read'],
        'undelivered' => ['pending', 'queued', 'sent', 'failed'],
        'read'        => ['read'],
        'unread'      => ['delivered'],
    ];

    /**
     * Campaign recipient funnel for the period: total, sent, delivered, opened (read).
     *
     * @return array{total:int,sent:int,delivered:int,read:int}
     */
    public function whatsappRecipientFunnel(string $fromUtc, string $toUtc, ?int $campaignId): array
    {
        $row = $this->recipientBuilder($fromUtc, $toUtc, $campaignId)
            ->select("COUNT(*) AS total,
                SUM(CASE WHEN campaign_contacts.status IN ('sent','delivered','read') THEN 1 ELSE 0 END) AS sent,
                SUM(CASE WHEN campaign_contacts.status IN ('delivered','read') THEN 1 ELSE 0 END) AS delivered,
                SUM(CASE WHEN campaign_contacts.status = 'read' THEN 1 ELSE 0 END) AS read_count", false)
            ->get()->getRowArray() ?: [];

        return [
            'total'     => (int) ($row['total'] ?? 0),
            'sent'      => (int) ($row['sent'] ?? 0),
            'delivered' => (int) ($row['delivered'] ?? 0),
            'read'      => (int) ($row['read_count'] ?? 0),
        ];
    }

    /** @return list<int> Distinct contact ids for a retarget segment, or [] for an unknown segment. */
    public function whatsappRetargetContactIds(string $fromUtc, string $toUtc, ?int $campaignId, string $segment): array
    {
        $statuses = self::RETARGET_SEGMENTS[$segment] ?? null;
        if ($statuses === null) {
            return [];
        }

        $rows = $this->recipientBuilder($fromUtc, $toUtc, $campaignId)
            ->select('campaign_contacts.contact_id')
            ->distinct()
            ->whereIn('campaign_contacts.status', $statuses)
            ->where('campaign_contacts.contact_id >', 0)
            ->get()->getResultArray();

        return array_map(static fn (array $r): int => (int) $r['contact_id'], $rows);
    }

    private function recipientBuilder(string $fromUtc, string $toUtc, ?int $campaignId)
    {
        $builder = db_connect()->table('campaign_contacts')
            ->join('contacts', 'contacts.id = campaign_contacts.contact_id', 'left')
            ->join('campaigns', 'campaigns.id = campaign_contacts.campaign_id', 'left')
            ->groupStart()
                ->groupStart()
                    ->where('campaign_contacts.sent_at >=', $fromUtc)
                    ->where('campaign_contacts.sent_at <=', $toUtc)
                ->groupEnd()
                ->orGroupStart()
                    ->where('campaign_contacts.sent_at', null)
                    ->where('campaign_contacts.created_at >=', $fromUtc)
                    ->where('campaign_contacts.created_at <=', $toUtc)
                ->groupEnd()
            ->groupEnd();

        if ($campaignId !== null && $campaignId > 0) {
            $builder->where('campaign_contacts.campaign_id', $campaignId);
        }

        return $builder;
    }

    /**
     * @return array{sent:int,failed:int,queued:int,total:int,opened:int,clicked:int,first_sent_at?:string,delivered?:int,bounced?:int}
     */
    private function emailAggregate(string $fromUtc, string $toUtc, ?int $campaignId, bool $onlyWithoutCampaign): array
    {
        $empty = ['sent' => 0, 'failed' => 0, 'queued' => 0, 'total' => 0, 'opened' => 0, 'clicked' => 0];
        if (! db_connect()->tableExists('email_logs')) {
            return $empty;
        }

        $builder = db_connect()->table('email_logs')
            ->select(
                EmailLogModel::SUM_SENT . ' AS sent, ' . EmailLogModel::SUM_FAILED . " AS failed,
                SUM(CASE WHEN status = 'queued' THEN 1 ELSE 0 END) AS queued, "
                . EmailLogModel::SUM_OPENED . ' AS opened, ' . EmailLogModel::SUM_CLICKED . ' AS clicked, MIN(created_at) AS first_sent_at, '
                . EmailLogModel::SUM_DELIVERED . ' AS delivered, ' . EmailLogModel::SUM_BOUNCED . ' AS bounced',
                false
            )
            ->where('created_at >=', $fromUtc)
            ->where('created_at <=', $toUtc);
        model(EmailLogModel::class)->joinRecipientCounts($builder);

        if ($onlyWithoutCampaign) {
            $builder->groupStart()
                ->where('html_campaign_id', null)
                ->orWhere('html_campaign_id', 0)
            ->groupEnd();
        } else {
            $this->applyEmailCampaignFilter($builder, $campaignId);
        }

        $row = $builder->get()->getRowArray() ?: [];

        return [
            'sent'    => (int) ($row['sent'] ?? 0),
            'failed'  => (int) ($row['failed'] ?? 0),
            'queued'  => (int) ($row['queued'] ?? 0),
            'total'   => (int) ($row['sent'] ?? 0) + (int) ($row['failed'] ?? 0) + (int) ($row['queued'] ?? 0),
            'opened'  => (int) ($row['opened'] ?? 0),
            'clicked' => (int) ($row['clicked'] ?? 0),
            'first_sent_at' => (string) ($row['first_sent_at'] ?? ''),
            'delivered' => (int) ($row['delivered'] ?? 0),
            'bounced'   => (int) ($row['bounced'] ?? 0),
        ];
    }

    private function applyEmailCampaignFilter($builder, ?int $campaignId): void
    {
        if ($campaignId !== null && $campaignId > 0) {
            $builder->where('html_campaign_id', $campaignId);
        }
    }

    /**
     * @return array{count:int,rows:list<array<string,mixed>>}
     */
    private function emailUnsubscribes(string $fromUtc, string $toUtc, ?int $campaignId, int $limit): array
    {
        $db = db_connect();
        if (! $db->tableExists('email_unsubscribes')) {
            return ['count' => 0, 'rows' => []];
        }

        $countBuilder = $db->table('email_unsubscribes')->where('is_deleted', 0)
            ->where('created_at >=', $fromUtc)
            ->where('created_at <=', $toUtc);
        $listBuilder = $db->table('email_unsubscribes')->where('is_deleted', 0)
            ->where('created_at >=', $fromUtc)
            ->where('created_at <=', $toUtc);
        if ($campaignId !== null && $campaignId > 0 && $db->fieldExists('campaign_id', 'email_unsubscribes')) {
            $countBuilder->where('campaign_id', $campaignId);
            $listBuilder->where('campaign_id', $campaignId);
        }

        $count = (int) $countBuilder->countAllResults();
        $rows  = $listBuilder->orderBy('id', 'DESC')->limit($limit)->get()->getResultArray();

        return ['count' => $count, 'rows' => $rows];
    }

    /**
     * @param array<int,array<string,int>> $byDay
     * @param list<string> $fields
     * @return list<array<string,int|string>>
     */
    private function fillDays(string $fromYmd, string $toYmd, array $byDay, array $fields): array
    {
        try {
            $start = new DateTimeImmutable($fromYmd, AppDateTime::appZone());
            $end   = new DateTimeImmutable($toYmd, AppDateTime::appZone());
        } catch (\Throwable) {
            return [];
        }

        $out = [];
        for ($day = $start; $day <= $end; $day = $day->modify('+1 day')) {
            $key = $day->format('Y-m-d');
            $row = ['date' => $key, 'label' => $day->format('M j')];
            foreach ($fields as $field) {
                $row[$field] = (int) ($byDay[$key][$field] ?? 0);
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @param list<int> $ids
     * @return array<int,string>
     */
    private function namesById(string $table, array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === [] || ! db_connect()->tableExists($table)) {
            return [];
        }

        $out = [];
        foreach (db_connect()->table($table)->select('id, name')->whereIn('id', $ids)->get()->getResultArray() as $row) {
            $out[(int) $row['id']] = (string) ($row['name'] ?? '');
        }

        return $out;
    }

    /**
     * @param list<int> $ids
     * @return array<int,string>
     */
    private function emailNamesById(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === [] || ! db_connect()->tableExists('email_html_campaigns')) {
            return [];
        }

        $out = [];
        foreach (db_connect()->table('email_html_campaigns')->select('id, name, subject')->whereIn('id', $ids)->get()->getResultArray() as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                $name = trim((string) ($row['subject'] ?? ''));
            }
            $out[(int) $row['id']] = $name !== '' ? $name : ('Campaign #' . (int) $row['id']);
        }

        return $out;
    }

    private function sqlOffset(string $ymd): string
    {
        try {
            $local = new DateTimeImmutable($ymd . ' 12:00:00', AppDateTime::appZone());
        } catch (\Throwable) {
            $local = new DateTimeImmutable('now', AppDateTime::appZone());
        }

        return $local->format('P');
    }

    private function rate(int $part, int $whole): float
    {
        return $whole > 0 ? round(($part / $whole) * 100, 1) : 0.0;
    }
}
