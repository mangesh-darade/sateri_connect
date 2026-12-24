<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\AdsApprovalService;
use App\Libraries\AdsAreaService;
use App\Libraries\AdsAudienceService;
use App\Libraries\AdsBriefService;
use App\Libraries\AdsBuilderService;
use App\Libraries\AdsConnectService;
use App\Libraries\AdsLeadService;
use App\Libraries\AdsPlannerService;
use App\Libraries\AdsReportService;
use App\Libraries\AdsRuleService;
use App\Libraries\AdsService;
use App\Libraries\AdsSettings;
use App\Libraries\ReportExporter;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Ads: the guided wizard (brief, generate, launch), the campaign list and ad settings.
 * Permissions: ads.view (list), ads.create (wizard + drafts), ads.activate (launch, pause, end),
 * ads.accounts (settings and the daily budget limit).
 */
class Ads extends BaseController
{
    public function index(): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.view')) {
            return $denied;
        }

        $ads = new AdsService();

        return $this->render('ads/index', [
            'pageTitle' => 'Ads',
            'campaigns' => $ads->listWithMetrics(),
            'mode'      => $ads->isLive() ? 'live' : 'mock',
            'tokenEnds' => (new AdsSettings())->connection()['token_expires_at'],
            'approval'  => (new AdsApprovalService())->required(),
            'userId'    => (int) $this->userId(),
            'currency'  => (new \App\Libraries\AdsBudgetGuard())->currency(),
        ]);
    }

    /** Lead cost per campaign: Meta spend against the leads that arrived and answered. */
    public function leadCost(): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.view')) {
            return $denied;
        }

        $to   = (string) $this->request->getGet('to');
        $from = (string) $this->request->getGet('from');
        $to   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1 && strtotime($to) !== false ? $to : date('Y-m-d');
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1 && strtotime($from) !== false ? $from : date('Y-m-d', strtotime($to . ' -29 days'));
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return $this->render('ads/lead_cost', [
            'pageTitle' => 'Lead cost',
            'from'      => $from,
            'to'        => $to,
            'rows'      => (new \App\Libraries\LeadCostReport())->build($from, $to),
        ]);
    }

    public function create(): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.create')) {
            return $denied;
        }

        $settings = (new AdsSettings())->current();

        return $this->render('ads/wizard', [
            'pageTitle' => 'New ad campaign',
            'mode'      => $settings['mode'],
            'cap'       => $settings['cap'],
            'currency'  => (new \App\Libraries\AdsBudgetGuard())->currency(),
            'audiences' => (new AdsAudienceService())->list(),
            'posts'     => (new AdsService())->boostablePosts(),
        ]);
    }

    /** Step 1: read the website and pre-fill the rest. */
    public function brief(): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.create')) {
            return $denied;
        }

        $res = (new AdsBriefService())->build((string) ($this->requestInput()['url'] ?? ''));

        return $this->respond($res);
    }

    /** Step 2: AI writes the ad variants and the audience. */
    public function generate(): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.create')) {
            return $denied;
        }

        $in   = $this->requestInput();
        $page = json_decode((string) ($in['page'] ?? ''), true);
        $hint = json_decode((string) ($in['audience_hint'] ?? ''), true);

        $res = (new AdsPlannerService())->plan(is_array($page) ? $page : [], [
            'language'      => (string) ($in['language'] ?? ''),
            'city'          => (string) ($in['city'] ?? ''),
            'audience_hint' => is_array($hint) ? $hint : null,
        ]);

        return $this->respond($res);
    }

    /** Save what the user edited as a draft. Nothing is sent to Meta. */
    public function saveDraft(): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.create')) {
            return $denied;
        }

        $in   = $this->requestInput();
        $plan = json_decode((string) ($in['plan'] ?? ''), true);
        $page = json_decode((string) ($in['page'] ?? ''), true);

        // The wizard's end date means until the end of that day.
        $startsAt = $this->date((string) ($in['starts_on'] ?? ''));
        $endsAt   = AdsService::endOfDay($this->date((string) ($in['ends_on'] ?? '')));
        if (AdsService::endTooSoon($startsAt, $endsAt, time())) {
            return $this->respond(['ok' => false, 'status' => 422, 'message' => AdsService::END_TOO_SOON]);
        }
        // A saved audience replaces the typed fields; without one they must be sendable as shown.
        if ((int) ($in['audience_id'] ?? 0) <= 0) {
            $audience = is_array($plan) && is_array($plan['audience'] ?? null) ? $plan['audience'] : [];
            $problem  = AdsService::wizardAudienceProblem($audience, (string) ($plan['special_category'] ?? ''));
            if ($problem !== null) {
                return $this->respond(['ok' => false, 'status' => 422, 'message' => $problem]);
            }
        }

        $res = (new AdsPlannerService())->saveDraft([
            'name'               => (string) ($in['name'] ?? ''),
            'website_url'        => (string) ($in['url'] ?? ''),
            'daily_budget_minor' => (int) round(((float) str_replace(',', '', (string) ($in['daily_budget'] ?? '0'))) * 100),
            'starts_at'          => $startsAt,
            'ends_at'            => $endsAt,
            'audience_id'        => (int) ($in['audience_id'] ?? 0),
            'post_id'            => (string) ($in['post_id'] ?? ''),
            'brief'              => is_array($page) ? ['title' => (string) ($page['title'] ?? ''), 'language' => (string) ($in['language'] ?? ''), 'city' => (string) ($in['city'] ?? '')] : null,
        ], is_array($plan) ? $plan : [], $this->userId());

        return $this->respond($res);
    }

    /** What the review step shows. */
    public function summary(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.view')) {
            return $denied;
        }

        return $this->respond((new AdsService())->summary($id));
    }

    public function launch(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.activate')) {
            return $denied;
        }

        return $this->respond((new AdsService())->launch($id, $this->userId()));
    }

    public function pause(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.activate')) {
            return $denied;
        }

        return $this->respond((new AdsService())->pause($id, $this->userId()));
    }

    public function end(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.activate')) {
            return $denied;
        }

        return $this->respond((new AdsService())->end($id, $this->userId()));
    }

    public function settings(): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.accounts')) {
            return $denied;
        }

        return $this->render('ads/settings', [
            'fbLogin'   => (new \App\Libraries\FacebookLeadConnectService())->loginSummary(),
            'pageTitle' => 'Ad settings',
            'values'    => (new AdsSettings())->current(),
            'currency'  => (new \App\Libraries\AdsBudgetGuard())->currency(),
            'conn'      => (new AdsSettings())->connection(),
            'pageId'    => (new AdsSettings())->pageId(),
            'fbPages'   => (new AdsSettings())->socialAccounts('facebook'),
            'waNumber'  => (new AdsSettings())->connectedWhatsappNumber(),
            'capi'      => (new \App\Libraries\MetaConversionsService())->current(),
            'capiStats' => (new \App\Libraries\MetaConversionsService())->stats(),
        ]);
    }

    public function saveSettings(): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.accounts')) {
            return $denied;
        }

        $res = (new AdsSettings())->save($this->requestInput());

        return $res['ok']
            ? $this->jsonResponse(true, null, $res['message'])
            : $this->jsonResponse(false, null, $res['message'], $res['errors'] ?? [], $res['status']);
    }

    /**
     * @param array{ok: bool, status: int, message: string, data?: mixed} $res service result
     */
    private function respond(array $res): ResponseInterface
    {
        return $res['ok']
            ? $this->jsonResponse(true, $res['data'] ?? null, $res['message'])
            : $this->jsonResponse(false, null, $res['message'], [], $res['status']);
    }

    private function date(string $value): ?string
    {
        $value = trim($value);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false ? $value . ' 00:00:00' : null;
    }

    // ===== Ads > Conversions API (10 Dec 2026): new functions are added here, at the end of the class =====

    public function saveCapi(): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.accounts')) {
            return $denied;
        }

        $res = (new \App\Libraries\MetaConversionsService())->save($this->requestInput());

        return $res['ok']
            ? $this->jsonResponse(true, null, $res['message'])
            : $this->jsonResponse(false, null, $res['message'], $res['errors'] ?? [], $res['status']);
    }

    // ===== Ads > Audience manager (22 Dec 2026) =====

    /** States, districts or tahsils for the area pickers: ?country=IN&level=district&parent[]=<state ids>. */
    public function areas(): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.view')) {
            return $denied;
        }

        $parents = $this->request->getGet('parent');

        return $this->respond((new AdsAreaService())->list(
            (string) $this->request->getGet('country'),
            (string) $this->request->getGet('level'),
            is_array($parents) ? $parents : []
        ));
    }

    public function audiences(): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.view')) {
            return $denied;
        }

        $showArchived = $this->request->getGet('archived') === '1';

        return $this->render('ads/audiences', [
            'pageTitle'    => 'Audiences',
            'audiences'    => (new AdsAudienceService())->list($showArchived),
            'showArchived' => $showArchived,
            'tokenSaved'   => (new AdsSettings())->current()['token_saved'],
            'countries'    => model(\App\Models\CountryModel::class)->getActiveCountries(),
        ]);
    }

    /** One audience with its spec, for the editor. */
    public function audience(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.view')) {
            return $denied;
        }

        $row = (new AdsAudienceService())->find($id);
        if ($row === null) {
            return $this->jsonResponse(false, null, 'Audience not found.', [], 404);
        }
        unset($row['targeting']);

        return $this->jsonResponse(true, $row, 'OK');
    }

    public function saveAudience(): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.audiences')) {
            return $denied;
        }

        $in  = $this->requestInput();
        $res = (new AdsAudienceService())->save((int) ($in['id'] ?? 0), $in, $this->userId());

        return $res['ok']
            ? $this->jsonResponse(true, $res['data'] ?? null, $res['message'])
            : $this->jsonResponse(false, null, $res['message'], $res['errors'] ?? [], $res['status']);
    }

    public function duplicateAudience(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.audiences')) {
            return $denied;
        }

        return $this->respond((new AdsAudienceService())->duplicate($id, $this->userId()));
    }

    public function archiveAudience(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.audiences')) {
            return $denied;
        }

        $status = ($this->requestInput()['restore'] ?? '') === '1' ? 'active' : 'archived';

        return $this->respond((new AdsAudienceService())->setStatus($id, $status));
    }

    /** Meta targeting search: type = location | interest | behavior | locale. */
    public function targetingSearch(): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.audiences')) {
            return $denied;
        }

        $res = (new AdsAudienceService())->search(
            (string) $this->request->getGet('type'),
            (string) $this->request->getGet('q'),
            (string) $this->request->getGet('country')
        );

        return $this->respond($res);
    }

    // ===== Ads > Meta connection V2 (22 Dec 2026): needs ads.accounts =====

    public function connectLogin(): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.accounts')) {
            return $denied;
        }

        $in    = $this->requestInput();
        $reuse = (string) ($in['reuse'] ?? '') === '1';
        if (! $reuse && trim((string) ($in['access_token'] ?? '')) === '' && trim((string) ($in['code'] ?? '')) === '') {
            return $this->jsonResponse(false, null, 'Facebook login did not return a token.', [], 422);
        }

        return $this->respond((new AdsConnectService())->login(
            (string) ($in['access_token'] ?? ''),
            (string) ($in['code'] ?? ''),
            (string) ($in['redirect_uri'] ?? ''),
            $reuse
        ));
    }

    public function connectAccounts(): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.accounts')) {
            return $denied;
        }

        return $this->respond((new AdsConnectService())->accounts((string) ($this->requestInput()['business'] ?? '')));
    }

    public function connectAssets(): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.accounts')) {
            return $denied;
        }

        $in = $this->requestInput();

        return $this->respond((new AdsConnectService())->assets((string) ($in['business'] ?? ''), (string) ($in['account'] ?? '')));
    }

    public function connectSave(): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.accounts')) {
            return $denied;
        }

        return $this->respond((new AdsConnectService())->save($this->requestInput()));
    }

    public function connectTest(): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.accounts')) {
            return $denied;
        }

        return $this->respond((new AdsConnectService())->diagnose());
    }

    public function connectRemove(): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.accounts')) {
            return $denied;
        }

        return $this->respond((new AdsConnectService())->disconnect());
    }

    // ===== Ads > Campaign builder (advanced mode, 22 Dec 2026) =====

    public function builder(?int $id = null): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.create')) {
            return $denied;
        }

        $service  = new AdsBuilderService();
        $campaign = null;
        if ($id !== null) {
            $campaign = $service->load($id);
            if ($campaign === null) {
                return render_app_error(['message' => 'This campaign does not exist or was made with the AI wizard.'], 404);
            }
        }
        $settings = new AdsSettings();
        $conn     = $settings->connection();

        return $this->render('ads/builder', [
            'pageTitle' => $campaign ? 'Edit campaign' : 'New campaign (advanced)',
            'campaign'  => $campaign,
            'audiences' => (new AdsAudienceService())->list(),
            'mode'      => $settings->current()['mode'],
            'cap'       => $settings->current()['cap'],
            'hasPixel'  => $conn['pixel_id'] !== '',
            'hasIg'     => (new AdsSettings())->instagramId() !== '' || $conn['connected_at'] === '',
            'pageName'  => $conn['page_name'],
            'currency'  => AdsBuilderService::currency($conn['currency']),
        ]);
    }

    public function builderSave(): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.create')) {
            return $denied;
        }

        $data = json_decode((string) ($this->requestInput()['campaign'] ?? ''), true);
        if (! is_array($data)) {
            return $this->jsonResponse(false, null, 'The campaign could not be read. Reload the page and try again.', [], 422);
        }

        return $this->respond((new AdsBuilderService())->save($data, $this->userId()));
    }

    public function builderUpload(): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.create')) {
            return $denied;
        }

        return $this->respond((new AdsBuilderService())->uploadImage($this->request->getFile('image')));
    }

    /** Preview of an uploaded ad image of this client. */
    public function builderImage(string $name): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.view')) {
            return $denied;
        }

        $path = (new AdsBuilderService())->imagePath($name);
        if ($path === null) {
            return $this->response->setStatusCode(404);
        }

        return $this->response
            ->setHeader('Content-Type', str_ends_with($name, '.png') ? 'image/png' : 'image/jpeg')
            ->setHeader('Cache-Control', 'private, max-age=86400')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody((string) file_get_contents($path));
    }

    public function duplicate(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.create')) {
            return $denied;
        }

        return $this->respond((new AdsBuilderService())->duplicate($id, $this->userId()));
    }

    // ===== Ads > Approvals, history, leads (Phase 4, 22 Dec 2026) =====

    public function submit(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.create')) {
            return $denied;
        }

        return $this->respond((new AdsApprovalService())->submit($id, $this->userId()));
    }

    public function approve(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.approve')) {
            return $denied;
        }

        return $this->respond((new AdsApprovalService())->approve($id, $this->userId(), (string) ($this->requestInput()['note'] ?? '')));
    }

    public function reject(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.approve')) {
            return $denied;
        }

        return $this->respond((new AdsApprovalService())->reject($id, $this->userId(), (string) ($this->requestInput()['note'] ?? '')));
    }

    /** Approval steps and budget changes of a campaign. */
    public function history(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.view')) {
            return $denied;
        }

        $rows = [];
        foreach ((new AdsApprovalService())->history($id) as $row) {
            $rows[] = [
                'event'      => (string) $row['event'],
                'note'       => (string) ($row['note'] ?? ''),
                'data'       => json_decode((string) ($row['data'] ?? ''), true) ?: [],
                'user'       => (string) ($row['user_name'] ?? ''),
                'created_at' => format_app_datetime($row['created_at']),
            ];
        }

        return $this->jsonResponse(true, ['history' => $rows], 'OK');
    }

    /** Ad leads are contacts: the old Ads > Leads address opens Contacts. */
    public function leads(): ResponseInterface
    {
        return redirect()->to(site_url('contacts'));
    }

    /** Active instant forms of the connected Page, for the builder. */
    public function leadForms(): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.create')) {
            return $denied;
        }

        return $this->respond((new AdsLeadService())->pageForms());
    }

    /** Performance report read live from Meta Insights, with a breakdown, and its export. */
    public function reports(): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.view')) {
            return $denied;
        }

        $query  = AdsReportService::query($this->request->getGet() ?? [], \App\Libraries\AppDateTime::todayYmd());
        $result = (new AdsReportService())->build($query);

        $format = (string) $this->request->getGet('export');
        if ($format !== '') {
            if ($denied = $this->requirePermission('ads.export')) {
                return $denied;
            }
            if (! $result['ok']) {
                return render_app_error(['message' => $result['message']], $result['status']);
            }
            [$headers, $rows] = AdsReportService::exportTable($result['data']['rows'], $query['level'], $query['breakdown']);
            log_activity('export', 'ads', 'Ad report exported', ['format' => ReportExporter::format($format), 'level' => $query['level'], 'breakdown' => $query['breakdown']]);

            return ReportExporter::respond(
                $this->response,
                $format,
                'Ad report',
                'ad-report-' . $query['from'] . '-to-' . $query['to'],
                $headers,
                $rows,
                [],
                [
                    'Period'    => $query['from'] . ' to ' . $query['to'],
                    'Level'     => AdsReportService::LEVELS[$query['level']],
                    'Breakdown' => AdsReportService::BREAKDOWNS[$query['breakdown']],
                ]
            );
        }

        return $this->render('ads/reports', [
            'pageTitle' => 'Ad reports',
            'query'     => $query,
            'result'    => $result,
        ]);
    }

    /** Rules that send an alert when a number crosses a limit. They never change an ad. */
    public function rules(): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.view')) {
            return $denied;
        }

        $service = new AdsRuleService();

        return $this->render('ads/rules', [
            'pageTitle' => 'Ad rules',
            'rules'     => $service->list(),
            'campaigns' => $service->campaigns(),
            'hits'      => $service->hits(),
            'currency'  => (new \App\Libraries\AdsBudgetGuard())->currency(),
        ]);
    }

    public function ruleSave(): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.rules')) {
            return $denied;
        }

        $res = (new AdsRuleService())->save($this->requestInput(), $this->userId());

        return $res['ok']
            ? $this->jsonResponse(true, $res['data'] ?? null, $res['message'])
            : $this->jsonResponse(false, null, $res['message'], $res['errors'] ?? [], $res['status']);
    }

    public function ruleToggle(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.rules')) {
            return $denied;
        }

        return $this->respond((new AdsRuleService())->toggle($id));
    }

    public function ruleDelete(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.rules')) {
            return $denied;
        }

        return $this->respond((new AdsRuleService())->delete($id));
    }

    /** Conversions API health: events per status, last success and the newest failures. */
    public function tracking(): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('ads.accounts')) {
            return $denied;
        }

        $capi = new \App\Libraries\MetaConversionsService();

        return $this->render('ads/tracking', [
            'pageTitle' => 'Ad tracking',
            'capi'      => $capi->current(),
            'diag'      => $capi->diagnostics(),
            'pixel'     => (string) service('settingsService')->get('ads_meta_pixel_id', ''),
        ]);
    }
}
