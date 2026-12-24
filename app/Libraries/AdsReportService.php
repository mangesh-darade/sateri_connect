<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Ads > Reports: performance of the client's Meta ad account for a period, read live from the Insights API
 * (GET act_<id>/insights) at campaign, ad set or ad level, with one optional breakdown.
 * Read only: it never changes an ad or a budget. Results are cached for an hour per client and question.
 * Reach and frequency come from Meta for the whole period; they are never added up from daily rows.
 */
class AdsReportService
{
    public const LEVELS = ['campaign' => 'Campaign', 'adset' => 'Ad set', 'ad' => 'Ad'];

    /** Breakdowns Meta allows on their own or in these pairs (Insights breakdowns page). */
    public const BREAKDOWNS = [
        ''                                   => 'No breakdown',
        'age'                                => 'Age',
        'gender'                             => 'Gender',
        'age,gender'                         => 'Age and gender',
        'country'                            => 'Country',
        'region'                             => 'Region (state)',
        'publisher_platform'                 => 'Platform (Facebook, Instagram ...)',
        'publisher_platform,platform_position' => 'Placement',
    ];

    /** Lead counts in the "actions" list, first match wins (same list as MetaInsightsService). */
    private const LEAD_ACTIONS = ['lead', 'onsite_conversion.lead_grouped', 'leadgen_grouped'];

    /** WhatsApp / Messenger chats started from an ad. */
    private const CHAT_ACTIONS = ['onsite_conversion.messaging_conversation_started_7d'];

    private const MAX_PAGES = 10;

    private SettingsService $settings;

    public function __construct(?SettingsService $settings = null)
    {
        $this->settings = $settings ?? service('settingsService');
    }

    /**
     * @param array{from: string, to: string, level: string, breakdown: string} $q
     *
     * @return array{ok: bool, status: int, message: string, data?: array{rows: list<array<string, mixed>>, totals: array<string, mixed>, currency: string}}
     */
    public function build(array $q): array
    {
        $digits = preg_replace('/\D+/', '', (string) $this->settings->get('ads_meta_ad_account_id', '')) ?? '';
        $token  = trim((string) $this->settings->get('ads_meta_access_token', ''));
        if ($digits === '' || $token === '') {
            return ['ok' => false, 'status' => 422, 'message' => 'Connect the ad account and save the Meta access token in Ad settings. Reports read the numbers live from Meta; campaigns launched in test mode have no numbers.'];
        }

        $cacheKey = 'ads_rep_' . md5(db_connect()->getDatabase() . '|' . $digits . '|' . json_encode($q));
        $cached   = cache($cacheKey);
        if (is_array($cached)) {
            return ['ok' => true, 'status' => 200, 'message' => 'OK', 'data' => $cached];
        }

        $level  = $q['level'];
        $fields = 'account_currency,spend,impressions,reach,frequency,clicks,inline_link_clicks,actions,campaign_id,campaign_name';
        if ($level === 'adset' || $level === 'ad') {
            $fields .= ',adset_id,adset_name';
        }
        if ($level === 'ad') {
            $fields .= ',ad_id,ad_name';
        }

        $params = [
            'level'      => $level,
            'time_range' => json_encode(['since' => $q['from'], 'until' => $q['to']]),
            'fields'     => $fields,
            'limit'      => '200',
        ];
        if ($q['breakdown'] !== '') {
            $params['breakdowns'] = $q['breakdown'];
        }

        $ads  = new AdsService($this->settings);
        $rows = [];
        $after = '';
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            if ($after !== '') {
                $params['after'] = $after;
            }
            $res = $ads->read('act_' . $digits . '/insights', $token, $params);
            if (empty($res['ok'])) {
                return ['ok' => false, 'status' => (int) ($res['status'] ?? 502), 'message' => (string) ($res['message'] ?? 'Meta did not return the report. Try a shorter date range.')];
            }
            foreach ((array) ($res['data']['data'] ?? []) as $raw) {
                if (is_array($raw)) {
                    $rows[] = self::mapRow($raw, $level, $q['breakdown']);
                }
            }
            $after = (string) ($res['data']['paging']['cursors']['after'] ?? '');
            if ($after === '' || empty($res['data']['paging']['next'])) {
                break;
            }
            // Never show (or keep) a cut report: its totals would be wrong
            if ($page === self::MAX_PAGES - 1) {
                return ['ok' => false, 'status' => 422, 'message' => 'This report has too many rows. Choose a shorter date range, a higher level or no breakdown.'];
            }
        }

        usort($rows, static function (array $a, array $b): int {
            return $b['spend_minor'] <=> $a['spend_minor'];
        });

        $data = [
            'rows'     => $rows,
            'totals'   => self::totals($rows),
            'currency' => $rows !== [] ? (string) $rows[0]['currency'] : 'INR',
        ];
        cache()->save($cacheKey, $data, 3600);

        return ['ok' => true, 'status' => 200, 'message' => 'OK', 'data' => $data];
    }

    /* ---------- Pure helpers (tested without Meta) ---------- */

    /**
     * The report question from the page, with safe defaults: last 30 days, campaign level, no breakdown.
     * Meta keeps 37 months of insights; a range is at most 400 days here to keep the call small.
     *
     * @param array<string, mixed> $in
     *
     * @return array{from: string, to: string, level: string, breakdown: string}
     */
    public static function query(array $in, string $today): array
    {
        $to   = (string) ($in['to'] ?? '');
        $from = (string) ($in['from'] ?? '');
        $to   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1 && strtotime($to) !== false ? $to : $today;
        if ($to > $today) {
            $to = $today;
        }
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1 && strtotime($from) !== false ? $from : date('Y-m-d', (int) strtotime($to . ' -29 days'));
        if ($from > $to) {
            $from = $to;
        }
        $oldest = date('Y-m-d', (int) strtotime($to . ' -399 days'));
        if ($from < $oldest) {
            $from = $oldest;
        }

        $level     = (string) ($in['level'] ?? 'campaign');
        $breakdown = (string) ($in['breakdown'] ?? '');

        return [
            'from'      => $from,
            'to'        => $to,
            'level'     => isset(self::LEVELS[$level]) ? $level : 'campaign',
            'breakdown' => isset(self::BREAKDOWNS[$breakdown]) ? $breakdown : '',
        ];
    }

    /**
     * One Insights row in the report's shape. Money is in minor units.
     *
     * @param array<string, mixed> $raw
     *
     * @return array<string, mixed>
     */
    public static function mapRow(array $raw, string $level, string $breakdown): array
    {
        $name = (string) ($raw[$level . '_name'] ?? '');
        if ($name === '') {
            $name = (string) ($raw[$level . '_id'] ?? '');
        }

        $parts = [];
        if ($breakdown !== '') {
            foreach (explode(',', $breakdown) as $key) {
                $parts[] = self::breakdownValue($key, (string) ($raw[$key] ?? ''));
            }
        }

        $spend       = (int) round(((float) ($raw['spend'] ?? 0)) * 100);
        $impressions = (int) ($raw['impressions'] ?? 0);
        $clicks      = (int) ($raw['clicks'] ?? 0);
        $leads       = self::actionCount((array) ($raw['actions'] ?? []), self::LEAD_ACTIONS);
        $chats       = self::actionCount((array) ($raw['actions'] ?? []), self::CHAT_ACTIONS);

        return [
            'name'          => mb_substr($name, 0, 191),
            'campaign_name' => (string) ($raw['campaign_name'] ?? ''),
            'adset_name'    => (string) ($raw['adset_name'] ?? ''),
            'segment'       => implode(' / ', $parts),
            'currency'      => preg_match('/^[A-Z]{3}$/', (string) ($raw['account_currency'] ?? '')) === 1 ? (string) $raw['account_currency'] : 'INR',
            'spend_minor'   => $spend,
            'impressions'   => $impressions,
            'reach'         => (int) ($raw['reach'] ?? 0),
            'frequency'     => round((float) ($raw['frequency'] ?? 0), 2),
            'clicks'        => $clicks,
            'link_clicks'   => (int) ($raw['inline_link_clicks'] ?? 0),
            'leads'         => $leads,
            'chats'         => $chats,
            'ctr'           => $impressions > 0 ? round($clicks * 100 / $impressions, 2) : null,
            'cpc_minor'     => $clicks > 0 ? (int) round($spend / $clicks) : null,
            'cpm_minor'     => $impressions > 0 ? (int) round($spend * 1000 / $impressions) : null,
            'cpl_minor'     => $leads > 0 ? (int) round($spend / $leads) : null,
        ];
    }

    /**
     * Totals of the rows. Reach and frequency are left out: Meta counts a person once per row,
     * so adding rows up would count the same person several times.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return array<string, mixed>
     */
    public static function totals(array $rows): array
    {
        $t = ['spend_minor' => 0, 'impressions' => 0, 'clicks' => 0, 'link_clicks' => 0, 'leads' => 0, 'chats' => 0];
        foreach ($rows as $row) {
            foreach (array_keys($t) as $key) {
                $t[$key] += (int) ($row[$key] ?? 0);
            }
        }
        $t['ctr']       = $t['impressions'] > 0 ? round($t['clicks'] * 100 / $t['impressions'], 2) : null;
        $t['cpc_minor'] = $t['clicks'] > 0 ? (int) round($t['spend_minor'] / $t['clicks']) : null;
        $t['cpm_minor'] = $t['impressions'] > 0 ? (int) round($t['spend_minor'] * 1000 / $t['impressions']) : null;
        $t['cpl_minor'] = $t['leads'] > 0 ? (int) round($t['spend_minor'] / $t['leads']) : null;

        return $t;
    }

    /**
     * Column titles and plain cell values of the export (CSV / Excel / print).
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return array{0: list<string>, 1: list<list<scalar|null>>}
     */
    public static function exportTable(array $rows, string $level, string $breakdown): array
    {
        $headers = [self::LEVELS[$level] ?? 'Name'];
        if ($breakdown !== '') {
            $headers[] = self::BREAKDOWNS[$breakdown] ?? 'Breakdown';
        }
        $headers = array_merge($headers, ['Currency', 'Spend', 'Impressions', 'Reach', 'Frequency', 'Clicks', 'Link clicks', 'CTR %', 'CPC', 'CPM', 'Leads', 'Cost per lead', 'Chats started']);

        $money = static function (?int $minor): string {
            return $minor === null ? '' : number_format($minor / 100, 2, '.', '');
        };

        $out = [];
        foreach ($rows as $r) {
            $line = [$r['name']];
            if ($breakdown !== '') {
                $line[] = $r['segment'];
            }
            $out[] = array_merge($line, [
                $r['currency'], $money($r['spend_minor']), $r['impressions'], $r['reach'], $r['frequency'], $r['clicks'], $r['link_clicks'],
                $r['ctr'] === null ? '' : $r['ctr'], $money($r['cpc_minor']), $money($r['cpm_minor']), $r['leads'], $money($r['cpl_minor']), $r['chats'],
            ]);
        }

        return [$headers, $out];
    }

    /** @param list<mixed> $actions */
    private static function actionCount(array $actions, array $types): int
    {
        foreach ($types as $type) {
            foreach ($actions as $action) {
                if (is_array($action) && ($action['action_type'] ?? '') === $type) {
                    return (int) ($action['value'] ?? 0);
                }
            }
        }

        return 0;
    }

    private static function breakdownValue(string $key, string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return 'Unknown';
        }
        if ($key === 'gender' || $key === 'publisher_platform' || $key === 'platform_position') {
            return ucfirst(str_replace('_', ' ', $value));
        }

        return mb_substr($value, 0, 80);
    }
}
