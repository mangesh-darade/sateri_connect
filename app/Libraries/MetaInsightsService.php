<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\AdInsightDailyModel;
use Throwable;

/**
 * Daily spend, impressions, clicks and leads per ad from the Meta Marketing API (Insights), into ad_insights_daily.
 * Uses the ad account and token saved in Ads settings. Read only: it never changes an ad or a budget.
 */
class MetaInsightsService
{
    /** Graph pages read in one run (200 rows each): a safety stop. */
    private const MAX_PAGES = 25;

    /** Lead counts in the "actions" list, first match wins. */
    private const LEAD_ACTIONS = ['lead', 'onsite_conversion.lead_grouped', 'leadgen_grouped'];

    private SettingsService $settings;
    private AdsService $ads;

    public function __construct(?SettingsService $settings = null, ?AdsService $ads = null)
    {
        $this->settings = $settings ?? service('settingsService');
        $this->ads      = $ads ?? new AdsService($this->settings);
    }

    /**
     * Reads the last $days days (today included) and stores them. Safe to run again: rows are updated.
     *
     * @return array{ok: bool, rows: int, message: string}
     */
    public function sync(int $days = 2, ?string $today = null): array
    {
        $account = $this->accountId();
        $token   = trim((string) $this->settings->get('ads_meta_access_token', ''));
        if ($account === '' || $token === '') {
            return ['ok' => false, 'rows' => 0, 'message' => 'Ad account or token is not set in Ads settings.'];
        }

        $days  = max(1, min(90, $days));
        $until = $today ?? date('Y-m-d');
        $since = date('Y-m-d', strtotime($until . ' -' . ($days - 1) . ' days'));

        $model = new AdInsightDailyModel();
        $rows  = 0;
        $after = '';
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $params = [
                'level'          => 'ad',
                'time_increment' => '1',
                'time_range'     => json_encode(['since' => $since, 'until' => $until]),
                'fields'         => 'date_start,account_currency,campaign_id,campaign_name,adset_id,adset_name,ad_id,ad_name,spend,impressions,clicks,actions',
                'limit'          => '200',
            ];
            if ($after !== '') {
                $params['after'] = $after;
            }

            $res = $this->ads->read($account . '/insights', $token, $params);
            if (empty($res['ok'])) {
                // Rate limit or a bad token: stop here, what was saved stays.
                return ['ok' => false, 'rows' => $rows, 'message' => (string) ($res['message'] ?? 'Meta error.')];
            }

            foreach ((array) ($res['data']['data'] ?? []) as $raw) {
                $row = is_array($raw) ? self::mapRow($raw, $account) : null;
                if ($row === null) {
                    continue;
                }
                try {
                    $model->upsertDay($row);
                    $rows++;
                } catch (Throwable $e) {
                    log_message('error', 'ad_insights_daily save failed: {msg}', ['msg' => $e->getMessage()]);
                }
            }

            $after = (string) ($res['data']['paging']['cursors']['after'] ?? '');
            if ($after === '' || empty($res['data']['paging']['next'])) {
                break;
            }
        }

        return ['ok' => true, 'rows' => $rows, 'message' => 'OK'];
    }

    /**
     * One Insights row as a table row. Money becomes minor units; null when the row has no ad or date.
     *
     * @param array<string, mixed> $raw
     *
     * @return array<string, mixed>|null
     */
    public static function mapRow(array $raw, string $account): ?array
    {
        $adId = trim((string) ($raw['ad_id'] ?? ''));
        $day  = trim((string) ($raw['date_start'] ?? ''));
        if ($adId === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1) {
            return null;
        }

        $leads = 0;
        foreach (self::LEAD_ACTIONS as $type) {
            foreach ((array) ($raw['actions'] ?? []) as $action) {
                if (is_array($action) && ($action['action_type'] ?? '') === $type) {
                    $leads = (int) ($action['value'] ?? 0);
                    break 2;
                }
            }
        }

        $name = static fn (string $key): ?string => isset($raw[$key]) && trim((string) $raw[$key]) !== '' ? mb_substr(trim((string) $raw[$key]), 0, 191) : null;

        return [
            'insight_date'  => $day,
            'ad_account_id' => $account,
            'campaign_id'   => $name('campaign_id'),
            'campaign_name' => $name('campaign_name'),
            'adset_id'      => $name('adset_id'),
            'adset_name'    => $name('adset_name'),
            'ad_id'         => $adId,
            'ad_name'       => $name('ad_name'),
            'currency'      => preg_match('/^[A-Z]{3}$/', (string) ($raw['account_currency'] ?? '')) === 1 ? (string) $raw['account_currency'] : 'INR',
            'spend_minor'   => (int) round(((float) ($raw['spend'] ?? 0)) * 100),
            'impressions'   => (int) ($raw['impressions'] ?? 0),
            'clicks'        => (int) ($raw['clicks'] ?? 0),
            'leads'         => $leads,
        ];
    }

    /** act_<digits>, whatever way it was typed. */
    private function accountId(): string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->settings->get('ads_meta_ad_account_id', '')) ?? '';

        return $digits !== '' ? 'act_' . $digits : '';
    }
}
