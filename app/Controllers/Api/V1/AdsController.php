<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Libraries\AdsApprovalService;
use App\Libraries\AdsAreaService;
use App\Libraries\AdsAudienceService;
use App\Libraries\AdsBudgetGuard;
use App\Libraries\AdsBuilderService;
use App\Libraries\AdsLeadService;
use App\Libraries\AdsReportService;
use App\Libraries\AdsRuleService;
use App\Libraries\AdsService;
use App\Libraries\AppDateTime;
use App\Libraries\LeadCostReport;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * REST API v1 for the rest of the Ads module (used by the MCP tools): audiences, advanced campaigns,
 * rules, reports. Permissions come from ApiAuthFilter. Approving an ad and the Meta connection
 * (tokens, account settings) are deliberately left to the app screens.
 */
class AdsController extends BaseV1Controller
{
    /** GET /api/v1/ads/{id}: an advanced campaign with its ad sets and ads, in the shape ads/builder takes. */
    public function show(string $id): ResponseInterface
    {
        $campaign = (new AdsBuilderService())->load((int) $id);
        if ($campaign === null) {
            return $this->respondError('Advanced campaign not found. For a simple campaign use ads/{id}/summary.', 404);
        }

        return $this->respondSuccess($campaign, 'Campaign loaded.');
    }

    /** POST /api/v1/ads/builder: create or change an advanced campaign DRAFT. Nothing is sent to Meta. */
    public function save(): ResponseInterface
    {
        return $this->result((new AdsBuilderService())->save($this->getJsonPayload(), $this->currentUserId()));
    }

    /** POST /api/v1/ads/{id}/duplicate */
    public function duplicate(string $id): ResponseInterface
    {
        return $this->result((new AdsBuilderService())->duplicate((int) $id, $this->currentUserId()));
    }

    /** POST /api/v1/ads/{id}/submit: ask for approval. */
    public function submit(string $id): ResponseInterface
    {
        return $this->result((new AdsApprovalService())->submit((int) $id, $this->currentUserId()));
    }

    /** POST /api/v1/ads/{id}/end  {confirm}: an ended campaign cannot be started again. */
    public function end(string $id): ResponseInterface
    {
        if (($this->getJsonPayload()['confirm'] ?? false) !== true) {
            return $this->result((new AdsService())->summary((int) $id), 'Not ended. Ending cannot be undone: ask the user, then call again with confirm=true.');
        }

        return $this->result((new AdsService())->end((int) $id, $this->currentUserId()));
    }

    /** GET /api/v1/ads/{id}/history */
    public function history(string $id): ResponseInterface
    {
        $rows = [];
        foreach ((new AdsApprovalService())->history((int) $id) as $row) {
            $rows[] = [
                'event'      => (string) $row['event'],
                'note'       => (string) ($row['note'] ?? ''),
                'data'       => json_decode((string) ($row['data'] ?? ''), true) ?: [],
                'user'       => (string) ($row['user_name'] ?? ''),
                'created_at' => format_app_datetime($row['created_at']),
            ];
        }

        return $this->respondSuccess(['history' => $rows], 'History loaded.');
    }

    /** GET /api/v1/ads/audiences?archived=1 */
    public function audiences(): ResponseInterface
    {
        $rows = (new AdsAudienceService())->list($this->request->getGet('archived') === '1');
        foreach ($rows as $i => $row) {
            unset($rows[$i]['targeting']);
        }

        return $this->respondSuccess(['audiences' => $rows], 'Audiences loaded.');
    }

    /** GET /api/v1/ads/audiences/{id} */
    public function audience(string $id): ResponseInterface
    {
        $row = (new AdsAudienceService())->find((int) $id);
        if ($row === null) {
            return $this->respondError('Audience not found.', 404);
        }
        unset($row['targeting']);

        return $this->respondSuccess($row, 'Audience loaded.');
    }

    /** POST /api/v1/ads/audiences  {id?, name, audience_type, special_category, spec} */
    public function saveAudience(): ResponseInterface
    {
        $in = $this->getJsonPayload();

        return $this->result((new AdsAudienceService())->save((int) ($in['id'] ?? 0), $in, $this->currentUserId()));
    }

    /** POST /api/v1/ads/audiences/{id}/archive  {restore?} */
    public function archiveAudience(string $id): ResponseInterface
    {
        $status = ($this->getJsonPayload()['restore'] ?? false) ? 'active' : 'archived';

        return $this->result((new AdsAudienceService())->setStatus((int) $id, $status));
    }

    /** GET /api/v1/ads/targeting?type=location|interest|behavior|locale&q=&country= */
    public function targeting(): ResponseInterface
    {
        return $this->result((new AdsAudienceService())->search(
            (string) $this->request->getGet('type'),
            (string) $this->request->getGet('q'),
            (string) $this->request->getGet('country')
        ));
    }

    /** GET /api/v1/ads/areas?country=IN&level=state|district|tahsil&parent[]= */
    public function areas(): ResponseInterface
    {
        $parents = $this->request->getGet('parent');

        return $this->result((new AdsAreaService())->list(
            (string) $this->request->getGet('country'),
            (string) $this->request->getGet('level'),
            is_array($parents) ? $parents : []
        ));
    }

    /** GET /api/v1/ads/posts: published Facebook posts a campaign can run. */
    public function posts(): ResponseInterface
    {
        return $this->respondSuccess(['posts' => (new AdsService())->boostablePosts()], 'Posts loaded.');
    }

    /** GET /api/v1/ads/lead-forms */
    public function leadForms(): ResponseInterface
    {
        return $this->result((new AdsLeadService())->pageForms());
    }

    /** GET /api/v1/ads/report?from=&to=&level=&breakdown= */
    public function report(): ResponseInterface
    {
        $query = AdsReportService::query($this->request->getGet() ?? [], AppDateTime::todayYmd());

        return $this->result((new AdsReportService())->build($query));
    }

    /** GET /api/v1/ads/lead-cost?from=YYYY-MM-DD&to=YYYY-MM-DD (default: last 30 days) */
    public function leadCost(): ResponseInterface
    {
        $to   = $this->day((string) $this->request->getGet('to')) ?? date('Y-m-d');
        $from = $this->day((string) $this->request->getGet('from')) ?? date('Y-m-d', strtotime($to . ' -29 days'));
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return $this->respondSuccess(['from' => $from, 'to' => $to, 'rows' => (new LeadCostReport())->build($from, $to)], 'Lead cost loaded.');
    }

    /** GET /api/v1/ads/rules */
    public function rules(): ResponseInterface
    {
        $svc = new AdsRuleService();

        return $this->respondSuccess([
            'rules'     => $svc->list(),
            'campaigns' => $svc->campaigns(),
            'alerts'    => $svc->hits(),
            'currency'  => (new AdsBudgetGuard())->currency(),
        ], 'Rules loaded.');
    }

    /** POST /api/v1/ads/rules  {id?, name, metric, operator, threshold, period_days, meta_campaign_id?} */
    public function saveRule(): ResponseInterface
    {
        return $this->result((new AdsRuleService())->save($this->getJsonPayload(), $this->currentUserId()));
    }

    /** POST /api/v1/ads/rules/{id}/toggle */
    public function toggleRule(string $id): ResponseInterface
    {
        return $this->result((new AdsRuleService())->toggle((int) $id));
    }

    /** POST /api/v1/ads/rules/{id}/delete */
    public function deleteRule(string $id): ResponseInterface
    {
        return $this->result((new AdsRuleService())->delete((int) $id));
    }

    private function day(string $value): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false ? $value : null;
    }

    /** @param array<string, mixed> $res a service result */
    private function result(array $res, string $message = ''): ResponseInterface
    {
        if (! $res['ok']) {
            return $this->respondError((string) $res['message'], (int) max(400, (int) $res['status']), null, $res['errors'] ?? []);
        }

        return $this->respondSuccess($res['data'] ?? null, $message !== '' ? $message : (string) $res['message']);
    }
}
