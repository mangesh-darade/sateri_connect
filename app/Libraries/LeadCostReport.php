<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Lead cost per campaign: what Meta says was spent (ad_insights_daily) against the leads that really arrived as
 * contacts (custom fields fb_campaign_id / fb_lead_at), and how many of those leads wrote back on WhatsApp.
 * Cost per lead = spend / leads received. Money is in minor units.
 */
class LeadCostReport
{
    /**
     * @return list<array<string, mixed>> one row per campaign, newest spend first
     */
    public function build(string $from, string $to): array
    {
        $spend = $this->spendByCampaign($from, $to);
        $leads = $this->leadsByCampaign($from, $to);

        $rows = [];
        foreach ($spend as $id => $s) {
            $l = $leads[$id] ?? ['leads' => 0, 'replied' => 0];
            unset($leads[$id]);
            $rows[] = self::row($id, (string) $s['name'], (string) $s['currency'], (int) $s['spend_minor'], (int) $s['impressions'], (int) $s['clicks'], (int) $s['meta_leads'], (int) $l['leads'], (int) $l['replied']);
        }
        // Leads from campaigns Meta has no spend for in this period (old campaign, sync not run yet).
        foreach ($leads as $id => $l) {
            $rows[] = self::row($id, (string) ($l['name'] ?: $id), '', 0, 0, 0, 0, (int) $l['leads'], (int) $l['replied']);
        }

        usort($rows, static fn (array $a, array $b): int => $b['spend_minor'] <=> $a['spend_minor']);

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(string $id, string $name, string $currency, int $spendMinor, int $impressions, int $clicks, int $metaLeads, int $leads, int $replied): array
    {
        return [
            'campaign_id'     => $id,
            'campaign_name'   => $name,
            'currency'        => $currency,
            'spend_minor'     => $spendMinor,
            'impressions'     => $impressions,
            'clicks'          => $clicks,
            'meta_leads'      => $metaLeads,
            'leads'           => $leads,
            'replied'         => $replied,
            // null when there is nothing to divide by
            'cost_per_lead_minor' => $leads > 0 && $spendMinor > 0 ? (int) round($spendMinor / $leads) : null,
            'reply_percent'   => $leads > 0 ? (int) round($replied * 100 / $leads) : null,
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private function spendByCampaign(string $from, string $to): array
    {
        $db = db_connect();
        if (! $db->tableExists('ad_insights_daily')) {
            return [];
        }
        $rows = $db->table('ad_insights_daily')
            ->select('campaign_id, MAX(campaign_name) AS name, MAX(currency) AS currency, SUM(spend_minor) AS spend_minor, SUM(impressions) AS impressions, SUM(clicks) AS clicks, SUM(leads) AS meta_leads')
            ->where('insight_date >=', $from)
            ->where('insight_date <=', $to)
            ->groupBy('campaign_id')
            ->get()
            ->getResultArray();

        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['campaign_id']] = $row;
        }

        return $out;
    }

    /** @return array<string, array{leads: int, replied: int, name: string}> */
    private function leadsByCampaign(string $from, string $to): array
    {
        $rows = db_connect()->query(
            "SELECT JSON_UNQUOTE(JSON_EXTRACT(c.custom_fields, '$.fb_campaign_id')) AS campaign_id,
                    MAX(JSON_UNQUOTE(JSON_EXTRACT(c.custom_fields, '$.fb_campaign_name'))) AS name,
                    COUNT(*) AS leads,
                    SUM(EXISTS (SELECT 1 FROM messages m WHERE m.contact_id = c.id AND m.direction = 'inbound'
                                AND m.created_at >= JSON_UNQUOTE(JSON_EXTRACT(c.custom_fields, '$.fb_lead_at')))) AS replied
               FROM contacts c
              WHERE c.deleted_at IS NULL
                AND JSON_UNQUOTE(JSON_EXTRACT(c.custom_fields, '$.fb_campaign_id')) IS NOT NULL
                AND JSON_UNQUOTE(JSON_EXTRACT(c.custom_fields, '$.fb_lead_at')) >= ?
                AND JSON_UNQUOTE(JSON_EXTRACT(c.custom_fields, '$.fb_lead_at')) <= ?
              GROUP BY campaign_id",
            [$from . ' 00:00:00', $to . ' 23:59:59']
        )->getResultArray();

        $out = [];
        foreach ($rows as $row) {
            if (trim((string) $row['campaign_id']) === '') {
                continue;
            }
            $out[(string) $row['campaign_id']] = ['leads' => (int) $row['leads'], 'replied' => (int) $row['replied'], 'name' => (string) ($row['name'] ?? '')];
        }

        return $out;
    }
}
