<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Libraries\AdsBriefService;
use App\Libraries\AdsPlannerService;
use App\Libraries\AdsService;
use App\Libraries\ReportService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * REST API v1 read-only numbers for AI clients: message report and ad campaigns (plus pausing an ad).
 * An ad is made as a draft (nothing is sent to Meta), then launched only with confirm=true because that spends money.
 */
class InsightsController extends BaseV1Controller
{
    /** GET /api/v1/reports/summary?from=YYYY-MM-DD&to=YYYY-MM-DD (default: this month) */
    public function summary(): ResponseInterface
    {
        $svc   = new ReportService();
        $range = $svc->dateRange($this->request->getGet('from'), $this->request->getGet('to'));
        $msgs  = db_connect()->table('messages')
            ->select("SUM(direction = 'outbound') AS outbound, SUM(direction = 'inbound') AS inbound", false)
            ->where('created_at >=', $range['from_utc'])
            ->where('created_at <=', $range['to_utc'])
            ->get()->getRowArray() ?: [];

        return $this->respondSuccess([
            'from'      => $range['from'],
            'to'        => $range['to'],
            'messages'  => ['outbound' => (int) ($msgs['outbound'] ?? 0), 'inbound' => (int) ($msgs['inbound'] ?? 0)],
            'campaigns' => $svc->whatsappSummary($range['from_utc'], $range['to_utc']),
        ], 'Report loaded.');
    }

    /** GET /api/v1/ads */
    public function ads(): ResponseInterface
    {
        $rows = (new AdsService())->listWithMetrics(50);

        return $this->respondSuccess(['ads' => $rows, 'total' => count($rows)], 'Ads loaded.');
    }

    /**
     * POST /api/v1/ads  {url, name?, daily_budget, starts_on?, ends_on?, language?, city?}
     * Reads the page, lets the app AI write the ad variants and audience, and saves a DRAFT. Nothing is sent to Meta.
     */
    public function createAd(): ResponseInterface
    {
        $in     = $this->getJsonPayload();
        $budget = (float) str_replace(',', '', (string) ($in['daily_budget'] ?? '0'));
        if ($budget <= 0) {
            return $this->respondError('daily_budget is required (in the account currency, for example 500).', 422);
        }

        $brief = (new AdsBriefService())->build((string) ($in['url'] ?? ''));
        if (! $brief['ok']) {
            return $this->respondError((string) $brief['message'], (int) max(400, (int) $brief['status']));
        }
        $page = $brief['data']['page'];
        $plan = (new AdsPlannerService())->plan($page, [
            'language'      => (string) ($in['language'] ?? ''),
            'city'          => (string) ($in['city'] ?? ''),
            'audience_hint' => $brief['data']['defaults']['audience'] ?? null,
        ]);
        if (! $plan['ok']) {
            return $this->respondError((string) $plan['message'], (int) max(400, (int) $plan['status']));
        }

        $starts = $this->dayStart((string) ($in['starts_on'] ?? ''));
        $ends   = $this->dayStart((string) ($in['ends_on'] ?? ''));
        if ($starts !== null && $ends !== null && $ends <= $starts) {
            return $this->respondError('ends_on must be after starts_on.', 422);
        }

        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '') {
            $name = (new AdsBriefService())->suggestName((string) ($page['title'] ?? ''));
        }
        $saved = (new AdsPlannerService())->saveDraft([
            'name'               => $name,
            'website_url'        => (string) ($in['url'] ?? ''),
            'daily_budget_minor' => (int) round($budget * 100),
            'starts_at'          => $starts,
            'ends_at'            => $ends,
            'post_id'            => (string) ($in['post_id'] ?? ''),
            'brief'              => ['title' => (string) ($page['title'] ?? ''), 'language' => (string) ($in['language'] ?? ''), 'city' => (string) ($in['city'] ?? '')],
        ], $plan['data'], $this->currentUserId());
        if (! $saved['ok']) {
            return $this->respondError((string) $saved['message'], (int) max(400, (int) $saved['status']));
        }
        log_activity('create', 'ads', 'Ad draft made via API', ['campaign_id' => (int) ($saved['data']['id'] ?? 0)]);

        return $this->respondSuccess($saved['data'] ?? null, 'Ad draft saved. Nothing was sent to Meta. Show it to the user with ads_summary, then launch with ads_launch.');
    }

    /** GET /api/v1/ads/{id}/summary */
    public function adSummary(string $id): ResponseInterface
    {
        $r = (new AdsService())->summary((int) $id);

        return $r['ok'] ? $this->respondSuccess($r['data'] ?? null, 'Ad summary loaded.') : $this->respondError((string) $r['message'], (int) max(400, (int) $r['status']));
    }

    /** POST /api/v1/ads/{id}/launch  {confirm}  spends money: the first call only returns the summary */
    public function launchAd(string $id): ResponseInterface
    {
        $svc = new AdsService();
        if (($this->getJsonPayload()['confirm'] ?? false) !== true) {
            $r = $svc->summary((int) $id);
            if (! $r['ok']) {
                return $this->respondError((string) $r['message'], (int) max(400, (int) $r['status']));
            }

            return $this->respondSuccess($r['data'] ?? null, 'Not launched. This spends money: show the budget to the user, then call again with confirm=true.');
        }
        $r = $svc->launch((int) $id, $this->currentUserId());

        return $r['ok'] ? $this->respondSuccess($r['data'] ?? null, (string) $r['message']) : $this->respondError((string) $r['message'], (int) max(400, (int) $r['status']));
    }

    private function dayStart(string $value): ?string
    {
        $value = trim($value);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false ? $value . ' 00:00:00' : null;
    }

    /** POST /api/v1/ads/{id}/pause */
    public function pauseAd(string $id): ResponseInterface
    {
        $r = (new AdsService())->pause((int) $id);

        return $r['ok'] ? $this->respondSuccess(null, (string) $r['message']) : $this->respondError((string) $r['message'], (int) max(400, (int) $r['status']));
    }
}
