<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\AdCampaignHistoryModel;
use App\Models\AdRuleHitModel;
use App\Models\AdRuleModel;
use App\Models\NotificationModel;
use Throwable;

/**
 * Ads > Rules: "tell me when ..." checks on the Meta numbers stored by ads:insights-sync (ad_insights_daily).
 * A rule only sends a notification with a suggestion. It never pauses, edits or changes the budget of an ad.
 * The cron command ads:rules runs every hour; one alert per rule, campaign and day (ad_rule_hits).
 */
class AdsRuleService
{
    /** metric => [label, unit]. Money metrics are typed in main units (rupees) and compared in minor units. */
    public const METRICS = [
        'cost_per_lead' => ['Cost per lead', 'money'],
        'cpc'           => ['Cost per click', 'money'],
        'cpm'           => ['Cost per 1,000 impressions', 'money'],
        'spend'         => ['Spend', 'money'],
        'ctr'           => ['Click-through rate (%)', 'percent'],
        'leads'         => ['Leads', 'count'],
        'clicks'        => ['Clicks', 'count'],
    ];

    public const OPERATORS = ['gt' => 'is above', 'lt' => 'is below'];

    public const PERIODS = [1 => 'Today', 3 => 'Last 3 days', 7 => 'Last 7 days', 14 => 'Last 14 days', 30 => 'Last 30 days'];

    public const MAX_RULES = 50;

    /** @return list<array<string, mixed>> */
    public function list(): array
    {
        return (new AdRuleModel())->orderBy('id', 'DESC')->findAll(self::MAX_RULES);
    }

    /**
     * Meta campaigns seen in the stored insights, for the rule's campaign picker.
     *
     * @return list<array{campaign_id: string, campaign_name: string}>
     */
    public function campaigns(): array
    {
        $db = db_connect();
        if (! $db->tableExists('ad_insights_daily')) {
            return [];
        }

        return $db->query(
            'SELECT campaign_id, MAX(campaign_name) AS campaign_name FROM ad_insights_daily
              WHERE campaign_id IS NOT NULL AND insight_date >= ?
              GROUP BY campaign_id ORDER BY MAX(insight_date) DESC LIMIT 200',
            [date('Y-m-d', time() - 90 * 86400)]
        )->getResultArray();
    }

    /**
     * Last alerts sent, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function hits(int $limit = 30): array
    {
        new AdRuleHitModel();

        return db_connect()->query(
            'SELECT h.created_at, h.message, r.name AS rule_name
               FROM ad_rule_hits h LEFT JOIN ad_rules r ON r.id = h.rule_id
              ORDER BY h.id DESC LIMIT ' . max(1, min(100, $limit))
        )->getResultArray();
    }

    /**
     * @param array<string, mixed> $in id (0 = new), name, metric, operator, threshold, period_days, meta_campaign_id
     *
     * @return array{ok: bool, status: int, message: string, errors?: array<string, string>, data?: array<string, mixed>}
     */
    public function save(array $in, ?int $userId): array
    {
        [$row, $errors] = self::clean($in);
        if ($errors !== []) {
            return ['ok' => false, 'status' => 422, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors];
        }

        $model = new AdRuleModel();
        $id    = (int) ($in['id'] ?? 0);
        if ($id > 0) {
            if (! $model->find($id)) {
                return ['ok' => false, 'status' => 404, 'message' => 'Rule not found.'];
            }
            $model->update($id, $row);
            log_activity('update', 'ads', 'Ad rule updated', ['rule_id' => $id, 'metric' => $row['metric']]);
        } else {
            if ($model->countAllResults() >= self::MAX_RULES) {
                return ['ok' => false, 'status' => 422, 'message' => 'You can keep up to ' . self::MAX_RULES . ' rules. Delete one first.'];
            }
            $row['status']     = 'active';
            $row['created_by'] = $userId;
            $id = (int) $model->insert($row);
            if ($id <= 0) {
                return ['ok' => false, 'status' => 500, 'message' => 'The rule could not be saved.'];
            }
            log_activity('create', 'ads', 'Ad rule created', ['rule_id' => $id, 'metric' => $row['metric']]);
        }

        return ['ok' => true, 'status' => 200, 'message' => 'Rule saved.', 'data' => ['id' => $id]];
    }

    /** @return array{ok: bool, status: int, message: string} */
    public function toggle(int $id): array
    {
        $model = new AdRuleModel();
        $rule  = $model->find($id);
        if (! $rule) {
            return ['ok' => false, 'status' => 404, 'message' => 'Rule not found.'];
        }
        $status = $rule['status'] === 'active' ? 'paused' : 'active';
        $model->update($id, ['status' => $status]);
        log_activity('update', 'ads', 'Ad rule ' . $status, ['rule_id' => $id]);

        return ['ok' => true, 'status' => 200, 'message' => $status === 'active' ? 'Rule turned on.' : 'Rule paused.'];
    }

    /** @return array{ok: bool, status: int, message: string} */
    public function delete(int $id): array
    {
        $model = new AdRuleModel();
        if (! $model->find($id)) {
            return ['ok' => false, 'status' => 404, 'message' => 'Rule not found.'];
        }
        $db = db_connect();
        $db->transStart();
        (new AdRuleHitModel())->where('rule_id', $id)->delete();
        $model->delete($id);
        $db->transComplete();
        if (! $db->transStatus()) {
            return ['ok' => false, 'status' => 500, 'message' => 'The rule could not be deleted.'];
        }
        log_activity('delete', 'ads', 'Ad rule deleted', ['rule_id' => $id]);

        return ['ok' => true, 'status' => 200, 'message' => 'Rule deleted.'];
    }

    /**
     * Cron: checks every active rule against the stored Meta numbers and sends the alerts due today.
     *
     * @return array{rules: int, alerts: int}
     */
    public function run(?string $today = null): array
    {
        $out   = ['rules' => 0, 'alerts' => 0];
        $db    = db_connect();
        $rules = (new AdRuleModel())->where('status', 'active')->findAll(self::MAX_RULES);
        if ($rules === [] || ! $db->tableExists('ad_insights_daily')) {
            return $out;
        }

        // The client's own day: Meta stores insight_date in the ad account's day, not in UTC.
        $today = $today ?? AppDateTime::todayYmd();
        new AdRuleHitModel();
        foreach ($rules as $rule) {
            $out['rules']++;
            $days  = isset(self::PERIODS[(int) $rule['period_days']]) ? (int) $rule['period_days'] : 7;
            $since = date('Y-m-d', (int) strtotime($today . ' -' . ($days - 1) . ' days'));

            $sql    = 'SELECT campaign_id, MAX(campaign_name) AS campaign_name, MAX(currency) AS currency, SUM(spend_minor) AS spend_minor,
                              SUM(impressions) AS impressions, SUM(clicks) AS clicks, SUM(leads) AS leads
                         FROM ad_insights_daily
                        WHERE insight_date >= ? AND insight_date <= ? AND campaign_id IS NOT NULL';
            $params = [$since, $today];
            if (! empty($rule['meta_campaign_id'])) {
                $sql     .= ' AND campaign_id = ?';
                $params[] = (string) $rule['meta_campaign_id'];
            }
            $rows = $db->query($sql . ' GROUP BY campaign_id', $params)->getResultArray();
            if ($rule['operator'] === 'lt' && $days > 1 && in_array($rule['metric'], ['spend', 'leads', 'clicks'], true)) {
                $rows = array_merge($rows, $this->silentCampaigns($rule, $since, array_column($rows, 'campaign_id')));
            }

            foreach ($rows as $row) {
                $value = self::metricValue((string) $rule['metric'], $row);
                if ($value === null || ! self::isHit($value, (string) $rule['operator'], self::thresholdUnits($rule))) {
                    continue;
                }
                $message = self::message($rule, $row, $value);
                try {
                    // The unique key (rule, campaign, day) keeps it to one alert a day, also when two runs overlap.
                    $db->table('ad_rule_hits')->ignore(true)->insert([
                        'rule_id'          => (int) $rule['id'],
                        'meta_campaign_id' => (string) $row['campaign_id'],
                        'hit_date'         => $today,
                        'value'            => $value,
                        'message'          => mb_substr($message, 0, 255),
                        'created_at'       => date('Y-m-d H:i:s'),
                    ]);
                    if ($db->affectedRows() < 1) {
                        continue;
                    }
                    model(NotificationModel::class)->notifyChatUsers(
                        'Ad rule: ' . $rule['name'],
                        $message,
                        site_url('ads/reports'),
                        ! empty($rule['created_by']) ? (int) $rule['created_by'] : null,
                        'warning'
                    );
                    $out['alerts']++;
                    (new AdRuleModel())->update((int) $rule['id'], ['last_triggered_at' => date('Y-m-d H:i:s')]);
                } catch (Throwable $e) {
                    log_message('error', 'AdsRuleService::run ' . $e::class . ' rule ' . (int) $rule['id']);
                }
            }
            (new AdRuleModel())->update((int) $rule['id'], ['last_checked_at' => date('Y-m-d H:i:s')]);
        }
        return $out;
    }

    /**
     * Running campaigns Meta sent no numbers for in the whole period: they stopped delivering, so their
     * value is 0. Nothing when the insights sync itself has not brought any numbers lately.
     *
     * @param array<string, mixed> $rule
     * @param list<string>         $seen campaign ids that do have numbers
     *
     * @return list<array<string, mixed>>
     */
    private function silentCampaigns(array $rule, string $since, array $seen): array
    {
        $db   = db_connect();
        $last = $db->query('SELECT MAX(insight_date) AS d FROM ad_insights_daily')->getRowArray();
        if ((string) ($last['d'] ?? '') < date('Y-m-d', (int) strtotime($since . ' -7 days'))) {
            return [];
        }

        new AdCampaignHistoryModel();
        $rows = $db->query(
            "SELECT c.meta_campaign_id AS campaign_id, c.name AS campaign_name, c.currency
               FROM ad_campaigns c
              WHERE c.status = 'active' AND c.is_mock = 0 AND c.meta_campaign_id IS NOT NULL
                AND (c.starts_at IS NULL OR c.starts_at <= ?)
                AND (SELECT MAX(h.created_at) FROM ad_campaign_history h WHERE h.campaign_id = c.id AND h.event = 'launched') <= ?",
            [$since . ' 00:00:00', $since . ' 00:00:00']
        )->getResultArray();

        $out = [];
        foreach ($rows as $row) {
            if (in_array($row['campaign_id'], $seen, true)) {
                continue;
            }
            if (! empty($rule['meta_campaign_id']) && $rule['meta_campaign_id'] !== $row['campaign_id']) {
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    /* ---------- Pure helpers (tested without a database) ---------- */

    /**
     * @param array<string, mixed> $in
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    public static function clean(array $in): array
    {
        $errors = [];
        $name   = trim(strip_tags((string) ($in['name'] ?? '')));
        if ($name === '') {
            $errors['name'] = 'Give the rule a name.';
        }
        $metric = (string) ($in['metric'] ?? '');
        if (! isset(self::METRICS[$metric])) {
            $errors['metric'] = 'Choose what to watch.';
        }
        $operator = (string) ($in['operator'] ?? 'gt');
        if (! isset(self::OPERATORS[$operator])) {
            $errors['operator'] = 'Choose above or below.';
        }
        $raw = str_replace(',', '', trim((string) ($in['threshold'] ?? '')));
        if ($raw === '' || ! is_numeric($raw) || (float) $raw < 0 || (float) $raw > 10000000) {
            $errors['threshold'] = 'Enter a number between 0 and 1,00,00,000.';
        } elseif ($metric === 'ctr' && (float) $raw > 100) {
            $errors['threshold'] = 'A percentage cannot be above 100.';
        }
        $period = (int) ($in['period_days'] ?? 7);
        if (! isset(self::PERIODS[$period])) {
            $errors['period_days'] = 'Choose a period.';
        }
        $campaign = trim((string) ($in['meta_campaign_id'] ?? ''));
        if ($campaign !== '' && preg_match('/^\d{5,40}$/', $campaign) !== 1) {
            $errors['meta_campaign_id'] = 'Choose a campaign from the list.';
        }

        return [[
            'name'             => mb_substr($name, 0, 120),
            'metric'           => $metric,
            'operator'         => $operator,
            'threshold'        => round((float) $raw, 2),
            'period_days'      => $period,
            'meta_campaign_id' => $campaign !== '' ? $campaign : null,
        ], $errors];
    }

    /**
     * The metric of one campaign's summed numbers, in the unit it is compared in (money in minor units).
     * Null when it cannot be worked out (no leads for cost per lead, no clicks for cost per click ...).
     *
     * @param array<string, mixed> $row spend_minor, impressions, clicks, leads
     */
    public static function metricValue(string $metric, array $row): ?float
    {
        $spend       = (int) ($row['spend_minor'] ?? 0);
        $impressions = (int) ($row['impressions'] ?? 0);
        $clicks      = (int) ($row['clicks'] ?? 0);
        $leads       = (int) ($row['leads'] ?? 0);

        if ($metric === 'spend') {
            return (float) $spend;
        }
        if ($metric === 'leads') {
            return (float) $leads;
        }
        if ($metric === 'clicks') {
            return (float) $clicks;
        }
        if ($metric === 'cost_per_lead') {
            return $leads > 0 ? round($spend / $leads, 2) : null;
        }
        if ($metric === 'cpc') {
            return $clicks > 0 ? round($spend / $clicks, 2) : null;
        }
        if ($metric === 'cpm') {
            return $impressions > 0 ? round($spend * 1000 / $impressions, 2) : null;
        }
        if ($metric === 'ctr') {
            return $impressions > 0 ? round($clicks * 100 / $impressions, 2) : null;
        }

        return null;
    }

    /** The rule's threshold in the same unit as metricValue(). */
    public static function thresholdUnits(array $rule): float
    {
        $threshold = (float) ($rule['threshold'] ?? 0);
        $unit      = self::METRICS[(string) ($rule['metric'] ?? '')][1] ?? 'count';

        return $unit === 'money' ? $threshold * 100 : $threshold;
    }

    public static function isHit(float $value, string $operator, float $threshold): bool
    {
        return $operator === 'lt' ? $value < $threshold : $value > $threshold;
    }

    /**
     * The alert text with a suggestion. It never says the ad was changed, because rules do not change ads.
     *
     * @param array<string, mixed> $rule
     * @param array<string, mixed> $row
     */
    public static function message(array $rule, array $row, float $value): string
    {
        $metric = (string) $rule['metric'];
        $unit   = self::METRICS[$metric][1] ?? 'count';
        $cur    = (string) ($row['currency'] ?? 'INR');
        if ($unit === 'money') {
            $shown = $cur . ' ' . number_format($value / 100, 2);
            $limit = $cur . ' ' . number_format((float) $rule['threshold'], 2);
        } elseif ($unit === 'percent') {
            $shown = number_format($value, 2) . '%';
            $limit = number_format((float) $rule['threshold'], 2) . '%';
        } else {
            $shown = number_format($value);
            $limit = number_format((float) $rule['threshold']);
        }

        $tips = [
            'cost_per_lead' => 'Check the audience and the ad text, or move budget to a cheaper ad set.',
            'cpc'           => 'Try a new image or headline, or a wider audience.',
            'cpm'           => 'The audience may be too small or the competition high; try a wider audience or other placements.',
            'spend'         => 'Check the budget in Meta Ads Manager if this is more than planned.',
            'ctr'           => 'People are not clicking: try a new image or a clearer offer.',
            'leads'         => 'Check that the lead form or WhatsApp button works and the ad is still running.',
            'clicks'        => 'Check that the ad is still running and the audience is not too small.',
        ];

        $period = self::PERIODS[(int) $rule['period_days']] ?? 'the period';

        return (string) ($row['campaign_name'] ?: $row['campaign_id']) . ': ' . (self::METRICS[$metric][0] ?? $metric) . ' '
            . strtolower($period) . ' is ' . $shown . ' (' . (self::OPERATORS[(string) $rule['operator']] ?? '') . ' ' . $limit . '). '
            . ($tips[$metric] ?? '') . ' Nothing was changed automatically.';
    }
}
