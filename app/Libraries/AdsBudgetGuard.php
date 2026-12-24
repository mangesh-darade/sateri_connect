<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Per-client hard cap on the daily ad budget (setting `ads_max_daily_budget`, in whole currency
 * units). Enforced server-side before any campaign is saved or launched; 0 / unset means ads
 * cannot be launched until the client sets a cap.
 */
class AdsBudgetGuard
{
    public const SETTING_KEY = 'ads_max_daily_budget';
    public const MONTHLY_KEY = 'ads_max_monthly_budget';

    /** Currency the limits were typed in. Limits saved before this key existed were in INR. */
    public const CURRENCY_KEY = 'ads_cap_currency';

    /** Meta counts these in whole units, but budgets here are stored x 100, so they would be sent 100 times too high. */
    private const NO_DECIMALS = ['CLP', 'COP', 'CRC', 'HUF', 'IDR', 'ISK', 'JPY', 'KRW', 'PYG', 'TWD', 'VND'];

    public function __construct(private ?SettingsService $settings = null)
    {
        $this->settings ??= service('settingsService');
    }

    /** Currency of the connected ad account; INR until it is known. */
    public function currency(): string
    {
        return AdsBuilderService::currency((string) $this->settings->get('ads_meta_currency', ''));
    }

    /** Why the limits cannot be compared with this ad account's money, or null. */
    public static function currencyProblem(string $accountCurrency, string $capCurrency): ?string
    {
        if (in_array($accountCurrency, self::NO_DECIMALS, true)) {
            return 'Ad accounts in ' . $accountCurrency . ' are not supported yet.';
        }
        if ($accountCurrency !== $capCurrency) {
            return 'Your spending limits were set in ' . $capCurrency . ' but the ad account uses ' . $accountCurrency . '. Check the limits in Ad settings and save them again.';
        }

        return null;
    }

    /** Cap in minor units (paise); 0 when no cap has been set. */
    public function capMinor(): int
    {
        $units = (float) $this->settings->get(self::SETTING_KEY, 0);

        return $units > 0 ? (int) round($units * 100) : 0;
    }

    /**
     * @return array{ok: bool, status: int, message: string, data?: array{cap_minor: int}}
     */
    public function check(int $dailyBudgetMinor): array
    {
        $cap = $this->capMinor();

        if ($dailyBudgetMinor <= 0) {
            return ['ok' => false, 'status' => 422, 'message' => 'Enter a daily budget greater than zero.'];
        }
        if ($cap === 0) {
            return ['ok' => false, 'status' => 422, 'message' => 'Set a maximum daily ad budget in Ads settings before launching.'];
        }
        $currency = self::currencyProblem($this->currency(), AdsBuilderService::currency((string) $this->settings->get(self::CURRENCY_KEY, '')));
        if ($currency !== null) {
            return ['ok' => false, 'status' => 422, 'message' => $currency];
        }
        if ($dailyBudgetMinor > $cap) {
            return [
                'ok'      => false,
                'status'  => 422,
                'message' => 'The daily budget is above your limit of ' . number_format($cap / 100, 2) . '.',
                'data'    => ['cap_minor' => $cap],
            ];
        }

        return ['ok' => true, 'status' => 200, 'message' => 'OK', 'data' => ['cap_minor' => $cap]];
    }

    /** Monthly limit for all campaigns together, setting `ads_max_monthly_budget`; 0 = no monthly limit. */
    public function monthlyCapMinor(): int
    {
        $units = (float) $this->settings->get(self::MONTHLY_KEY, 0);

        return $units > 0 ? (int) round($units * 100) : 0;
    }

    /**
     * Launch check against the monthly limit, for every month the campaign runs in (up to a year ahead):
     * what Meta already reported as spent, plus the most the other campaigns and this one can still spend
     * in that month. Null when it fits (or no monthly limit is set).
     */
    public function monthlyProblem(int $campaignId, int $dailyBudgetMinor, ?string $startsAt, ?string $endsAt): ?string
    {
        $cap = $this->monthlyCapMinor();
        if ($cap === 0) {
            return null;
        }

        $db = db_connect();
        // A rejected campaign runs again by itself when Meta approves it later, so its budget stays reserved.
        // Only money of the ad account's currency is added up; another currency cannot be compared with the limit.
        $currency = $this->currency();
        $others   = $db->query("SELECT daily_budget_minor, starts_at, ends_at FROM ad_campaigns WHERE status IN ('active', 'rejected') AND meta_campaign_id IS NOT NULL AND is_mock = 0 AND COALESCE(currency, ?) = ? AND id <> ?", [$currency, $currency, $campaignId])->getResultArray();
        $row      = $db->query('SELECT COALESCE(SUM(m.spend_minor), 0) AS spent FROM ad_metrics_daily m LEFT JOIN ad_campaigns c ON c.id = m.campaign_id WHERE m.metric_date >= ? AND COALESCE(c.currency, ?) = ?', [date('Y-m-01'), $currency, $currency])->getRowArray();
        $now    = time();
        $from   = self::monthFrom($now, $startsAt);

        for ($i = 0; $i < 12; $i++) {
            $spent   = $from === $now ? (int) ($row['spent'] ?? 0) : 0;
            $running = 0;
            foreach ($others as $other) {
                $running += self::monthlyProjection(0, (int) $other['daily_budget_minor'], $from, $other['starts_at'], $other['ends_at']);
            }
            $own = self::monthlyProjection(0, $dailyBudgetMinor, $from, $startsAt, $endsAt);
            if ($own > 0 && $spent + $running + $own > $cap) {
                return 'Your monthly ad limit is ' . number_format($cap / 100, 2) . '. In ' . date('F Y', $from) . ' this campaign could spend up to ' . number_format($own / 100, 2)
                    . ' and your other campaigns up to ' . number_format($running / 100, 2)
                    . ($spent > 0 ? ', on top of the ' . number_format($spent / 100, 2) . ' already spent' : '') . '. Lower the budget, set an end date or raise the limit.';
            }
            $from = (int) strtotime(date('Y-m-01 00:00:00', $from) . ' +1 month');
        }

        return null;
    }

    /** The moment the monthly check counts from: now, or the first day of the month a later campaign starts in. */
    public static function monthFrom(int $now, ?string $startsAt): int
    {
        $start = $startsAt !== null && $startsAt !== '' ? (int) strtotime($startsAt) : 0;

        return $start > 0 && date('Y-m', $start) > date('Y-m', $now) ? (int) strtotime(date('Y-m-01 00:00:00', $start)) : $now;
    }

    /**
     * Spent this month + daily budget x days left in the month (including today), counted from the start
     * date when it is later and stopping at the end date.
     */
    public static function monthlyProjection(int $spentMinor, int $dailyBudgetMinor, int $now, ?string $startsAt, ?string $endsAt): int
    {
        $monthEnd = (int) strtotime(date('Y-m-t 23:59:59', $now));
        $end      = $monthEnd;
        if ($endsAt !== null && $endsAt !== '') {
            $endTime = (int) strtotime($endsAt);
            if ($endTime > 0 && $endTime < $end) {
                $end = $endTime;
            }
        }
        $from = (int) strtotime(date('Y-m-d 00:00:00', $now));
        if ($startsAt !== null && $startsAt !== '') {
            $startTime = (int) strtotime(date('Y-m-d 00:00:00', (int) strtotime($startsAt)));
            if ($startTime > $from) {
                $from = $startTime;
            }
        }
        $days = $end <= $now || $from > $end ? 0 : (int) ceil(($end - $from) / 86400);

        return $spentMinor + $days * max(0, $dailyBudgetMinor);
    }
}
