<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\ActivityLogger;
use App\Libraries\DataTablesQuery;
use App\Libraries\SettingsService;
use App\Models\CampaignContactModel;
use App\Models\CampaignModel;
use App\Models\ContactModel;
use App\Models\EmailBuilderModel;
use App\Models\EmailHtmlCampaignModel;
use App\Models\EmailLogModel;
use App\Models\MessageQueueModel;
use App\Models\TagModel;
use App\Models\TemplateModel;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Campaign lifecycle controllers — delegates to CampaignService.
 */
class Campaigns extends BaseController
{
    public function index(): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.view')) {
            return $denied;
        }

        $status  = strtolower(trim((string) ($this->request->getGet('status') ?? '')));
        $channel = strtolower(trim((string) ($this->request->getGet('channel') ?? 'whatsapp')));
        if ($channel === '') {
            $channel = 'whatsapp';
        }
        $search  = trim((string) ($this->request->getGet('q') ?? ''));
        $sort    = strtolower(trim((string) ($this->request->getGet('sort') ?? 'latest')));

        $settings = new SettingsService();

        return $this->render('campaigns/index', [
            'pageTitle'       => 'Recent Campaigns',
            'filterStatus'    => $status,
            'filterChannel'   => $channel,
            'filterSearch'    => $search,
            'filterSort'      => $sort,
            'canCreateWa'     => function_exists('can') && can('campaigns.create'),
            'canCreateEmail'  => function_exists('can') && can('emails.send'),
            'openChannel'     => strtolower(trim((string) ($this->request->getGet('new') ?? ''))),
            'presetLabel'     => (int) $this->request->getGet('label'),
            'isCheerioEmail'  => $settings->getEmailProvider() === SettingsService::EMAIL_PROVIDER_CHEERIO,
            'waHealth'        => service('whatsAppConsent')->getHealth(),
        ]);
    }

    /**
     * Operator confirms the Meta quality / restriction warning was reviewed.
     */
    public function acknowledgeHealth(): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.start')) {
            return $denied;
        }

        service('whatsAppConsent')->acknowledgeHealth();

        return $this->okOrRedirect('/campaigns', 'Marked as reviewed. Keep sending only to opted-in customers.');
    }

    public function create(): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.create')) {
            return $denied;
        }

        $channel = strtolower(trim((string) ($this->request->getGet('channel') ?? 'whatsapp')));
        if (! in_array($channel, ['whatsapp', 'email'], true)) {
            $channel = 'whatsapp';
        }

        return redirect()->to('/campaigns?new=' . $channel);
    }

    public function store(): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.create')) {
            return $denied;
        }

        $rules = [
            'name'         => 'required|max_length[191]',
            'message_type' => 'permit_empty|in_list[template,text,image,document]',
            'template_id'  => 'permit_empty|is_natural_no_zero',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $payload   = $this->parsePayloadFromRequest();
            $variables = $this->parseVariablesFromRequest();
            $audience  = $this->parseAudienceFromRequest();
            $payload['_audience'] = $audience;

            $id = service('campaignService')->create([
                'name'         => $this->request->getPost('name'),
                'template_id'  => $this->request->getPost('template_id') ?: null,
                'message_type' => $this->request->getPost('message_type') ?: 'template',
                'payload'      => $payload,
                'variables'    => $variables,
                'created_by'   => $this->userId(),
            ]);

            return $this->applyFormAction($id, $audience);
        } catch (Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function show(int $id): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.view')) {
            return $denied;
        }

        if ($this->request->getGet('channel') === 'email') {
            return $this->showEmail((int) $id);
        }

        $campaign = model(CampaignModel::class)->find($id);
        if ($campaign === null) {
            $emailCamp = model(EmailHtmlCampaignModel::class)->find($id);
            if ($emailCamp !== null) {
                return $this->showEmail((int) $id);
            }

            if ($this->request->isAJAX()) {
                return $this->jsonResponse(false, null, 'Campaign not found.', [], 404);
            }

            return redirect()->to('/campaigns')->with('error', 'Campaign not found.');
        }

        if (($campaign['status'] ?? '') === 'running') {
            service('campaignService')->completeIfFinished($id);
            try {
                (new \App\Libraries\QueueService())->processBatch(10);
                service('campaignService')->completeIfFinished($id);
            } catch (Throwable $e) {
                // Ignore queue batch error on show page
            }
        }

        $aligned = (new \App\Libraries\WhatsAppDeliveryStatus())->syncCampaign($id);
        if ($aligned > 0) {
            $this->logActivity('update', 'campaigns', 'Aligned recipient status with WhatsApp delivery receipts', [
                'campaign_id' => $id,
                'updated'     => $aligned,
            ]);
        }

        model(CampaignModel::class)->updateStats($id);
        $campaign = model(CampaignModel::class)->find($id);

        // Recipients are loaded page by page by recipientsData() (server-side DataTable).
        $recipients = [];

        if ($this->request->isAJAX()) {
            return $this->progressResponse($campaign, $recipients);
        }

        $template = null;
        if (! empty($campaign['template_id'])) {
            $template = model(TemplateModel::class)->find((int) $campaign['template_id']);
        }

        return $this->render('campaigns/show', [
            'pageTitle'  => 'Campaign: ' . $campaign['name'],
            'campaign'   => $campaign,
            'template'   => $template,
            'tags'       => model(TagModel::class)->orderBy('name', 'ASC')->findAll(),
        ]);
    }

    public function showEmail(int $id): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.view')) {
            return $denied;
        }

        $detail = $this->emailCampaignDetail($id);
        if ($detail === null) {
            if ($this->request->isAJAX()) {
                return $this->jsonResponse(false, null, 'Email campaign not found.', [], 404);
            }

            return redirect()->to('/campaigns?channel=email')->with('error', 'Email campaign not found.');
        }

        return $this->render('campaigns/show_email', $detail);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function emailCampaignDetail(int $id): ?array
    {
        $campaign = model(EmailHtmlCampaignModel::class)->find($id);
        if ($campaign === null) {
            return null;
        }

        $recipients = $this->resolveEmailRecipients($campaign);

        // Engagement totals come from one aggregate query over every log row (no row cap).
        $agg = db_connect()->table('email_logs')
            ->select('SUM(open_count) AS opens, SUM(click_count) AS clicks, '
                . \App\Models\EmailLogModel::SUM_OPENED . ' AS u_opens, '
                . \App\Models\EmailLogModel::SUM_CLICKED . ' AS u_clicks, '
                . \App\Models\EmailLogModel::SUM_DELIVERED . ' AS delivered, '
                . \App\Models\EmailLogModel::SUM_BOUNCED . ' AS bounced', false)
            ->where('html_campaign_id', $id);
        model(\App\Models\EmailLogModel::class)->joinRecipientCounts($agg);
        $agg = $agg->get()->getRowArray() ?: [];

        $sentCount   = (int) ($campaign['sent_count'] ?? 0);
        $failedCount = (int) ($campaign['failed_count'] ?? 0);
        $totalTarget = max(count($recipients), $sentCount);

        $totalOpens   = (int) ($agg['opens'] ?? 0);
        $totalClicks  = (int) ($agg['clicks'] ?? 0);
        $uniqueOpens  = (int) ($agg['u_opens'] ?? 0);
        $uniqueClicks = (int) ($agg['u_clicks'] ?? 0);

        $openRate  = $sentCount > 0 ? round(($uniqueOpens / $sentCount) * 100, 1) : 0;
        $clickRate = $sentCount > 0 ? round(($uniqueClicks / $sentCount) * 100, 1) : 0;

        $settings      = new SettingsService();
        $provider      = $settings->getEmailProvider();
        $providerLabel = match ($provider) {
            SettingsService::EMAIL_PROVIDER_CHEERIO  => 'External AI',
            SettingsService::EMAIL_PROVIDER_SENDGRID => 'SendGrid',
            SettingsService::EMAIL_PROVIDER_SES      => 'Amazon SES',
            default                                  => 'SMTP',
        };

        $builder = null;
        if (! empty($campaign['builder_id'])) {
            $builder = model(EmailBuilderModel::class)->find((int) $campaign['builder_id']);
        }

        return [
            'pageTitle'      => 'Campaign: ' . ($campaign['name'] ?? ('#' . $id)),
            'campaign'       => $campaign,
            'id'             => $id,
            'recipients'     => $recipients,
            'builder'        => $builder,
            'provider'       => $provider,
            'providerLabel'  => $providerLabel,
            'totalTarget'    => $totalTarget,
            'sentCount'      => $sentCount,
            'failedCount'    => $failedCount,
            'deliveredCount' => (int) ($agg['delivered'] ?? 0),
            'bouncedCount'   => (int) ($agg['bounced'] ?? 0),
            'totalOpens'     => $totalOpens,
            'uniqueOpens'    => $uniqueOpens,
            'openRate'       => $openRate,
            'totalClicks'    => $totalClicks,
            'uniqueClicks'   => $uniqueClicks,
            'clickRate'      => $clickRate,
            'canSend'        => function_exists('can') && can('emails.send'),
        ];
    }

    public function progress(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.view')) {
            return $denied;
        }

        $campaign = model(CampaignModel::class)->find($id);
        if ($campaign === null) {
            return $this->emailProgress($id);
        }

        if (($campaign['status'] ?? '') === 'running') {
            service('campaignService')->completeIfFinished($id);
            try {
                (new \App\Libraries\QueueService())->processBatch(10);
                service('campaignService')->completeIfFinished($id);
            } catch (Throwable $e) {
                // Ignore queue batch error on live poll
            }
        }

        (new \App\Libraries\WhatsAppDeliveryStatus())->syncCampaign($id);
        model(CampaignModel::class)->updateStats($id);
        $campaign = model(CampaignModel::class)->find($id);

        // Recipients are loaded page by page by recipientsData() (server-side DataTable).
        $recipients = [];

        return $this->progressResponse($campaign, $recipients);
    }

    protected function emailProgress(int $id): ResponseInterface
    {
        $detail = $this->emailCampaignDetail($id);
        if ($detail === null) {
            return $this->jsonResponse(false, null, 'Campaign not found.', [], 404);
        }

        $campaign = $detail['campaign'];
        $status   = (string) ($campaign['status'] ?? 'draft');
        $sent     = (int) $detail['sentCount'];
        $target   = (int) $detail['totalTarget'];
        return $this->jsonResponse(true, [
            'channel'       => 'email',
            'status'        => $status,
            'status_badge'  => view('partials/status_badge', ['status' => $status]),
            'is_active'     => in_array($status, ['queued', 'sending', 'running'], true),
            'can_send'      => ! empty($detail['canSend']) && in_array($status, ['draft', 'failed'], true),
            'sent_at'       => ! empty($campaign['sent_at']) ? format_app_datetime($campaign['sent_at']) : 'Not dispatched yet',
            'last_error'    => (string) ($campaign['last_error'] ?? ''),
            'total_target'  => $target,
            'sent_count'    => $sent,
            'sent_rate'     => $target > 0 ? round(($sent / $target) * 100, 1) : 0,
            'failed_count'  => (int) $detail['failedCount'],
            'delivered_count' => (int) $detail['deliveredCount'],
            'bounced_count'   => (int) $detail['bouncedCount'],
            'unique_opens'  => (int) $detail['uniqueOpens'],
            'total_opens'   => (int) $detail['totalOpens'],
            'open_rate'     => $detail['openRate'],
            'unique_clicks' => (int) $detail['uniqueClicks'],
            'total_clicks'  => (int) $detail['totalClicks'],
            'click_rate'    => $detail['clickRate'],
        ]);
    }

    /**
     * @param array<string, mixed> $campaign
     * @param list<array<string, mixed>> $recipients
     */
    protected function progressResponse(array $campaign, array $recipients): ResponseInterface
    {
        $total = max(1, (int) ($campaign['total_contacts'] ?? 1));
        $sent  = (int) ($campaign['sent_count'] ?? 0);
        $pct   = min(100, (int) round(($sent / $total) * 100));

        $recipientsData = [];
        foreach ($recipients as $r) {
            $recipientsData[] = [
                'id'           => (int) ($r['id'] ?? 0),
                'name'         => (string) ($r['name'] ?? ''),
                'mobile'       => (string) ($r['mobile'] ?? ''),
                'status'       => (string) ($r['status'] ?? ''),
                'status_badge' => view('partials/status_badge', ['status' => $r['status'] ?? '']),
                'sent_at'      => ! empty($r['sent_at']) ? format_app_datetime($r['sent_at']) : (! empty($r['processed_at']) ? format_app_datetime($r['processed_at']) : '—'),
                'delivered_at' => ! empty($r['delivered_at']) ? format_app_datetime($r['delivered_at']) : '—',
                'read_at'      => ! empty($r['read_at']) ? format_app_datetime($r['read_at']) : '—',
                'error'        => (string) ($r['error_message'] ?? ''),
            ];
        }

        return $this->jsonResponse(true, [
            'id'              => (int) $campaign['id'],
            'name'            => (string) ($campaign['name'] ?? ''),
            'status'          => (string) ($campaign['status'] ?? 'draft'),
            'status_badge'    => view('partials/status_badge', ['status' => $campaign['status'] ?? 'draft']),
            'total_contacts'  => (int) ($campaign['total_contacts'] ?? 0),
            'sent_count'      => $sent,
            'delivered_count' => (int) ($campaign['delivered_count'] ?? 0),
            'read_count'      => (int) ($campaign['read_count'] ?? 0),
            'failed_count'    => (int) ($campaign['failed_count'] ?? 0),
            'reply_count'     => (int) ($campaign['reply_count'] ?? 0),
            'percentage'      => $pct,
            'started_at'      => ! empty($campaign['started_at']) ? format_app_datetime($campaign['started_at']) : '—',
            'completed_at'    => ! empty($campaign['completed_at']) ? format_app_datetime($campaign['completed_at']) : '—',
            'recipients'      => $recipientsData,
        ]);
    }

    public function edit(int $id): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.edit')) {
            return $denied;
        }

        $campaign = model(CampaignModel::class)->find($id);
        if ($campaign === null) {
            return redirect()->to('/campaigns')->with('error', 'Campaign not found.');
        }

        if (! in_array($campaign['status'], ['draft', 'paused', 'scheduled'], true)) {
            return redirect()->to('/campaigns/' . $id)->with('error', 'Only draft, paused, or scheduled campaigns can be edited.');
        }

        $campaign = $this->hydrateAudienceFields($campaign);

        return $this->render('campaigns/form', [
            'pageTitle' => 'Edit Campaign',
            'campaign'  => $campaign,
            'templates' => model(TemplateModel::class)->getApproved(),
            'tags'      => model(TagModel::class)->orderBy('name', 'ASC')->findAll(),
            'contacts'  => model(ContactModel::class)->where('status', 'active')->orderBy('name', 'ASC')->findAll(2000),
            'attributeFields' => service('contactAttributes')->pickerFields(),
        ]);
    }

    public function update(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.edit')) {
            return $denied;
        }

        $model    = model(CampaignModel::class);
        $campaign = $model->find($id);

        if ($campaign === null) {
            return redirect()->to('/campaigns')->with('error', 'Campaign not found.');
        }

        if (! in_array($campaign['status'], ['draft', 'paused', 'scheduled'], true)) {
            return redirect()->to('/campaigns/' . $id)->with('error', 'Campaign cannot be edited in its current status.');
        }

        $rules = [
            'name'         => 'required|max_length[191]',
            'message_type' => 'permit_empty|in_list[template,text,image,document]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $payload   = $this->parsePayloadFromRequest();
            if ($payload === null || $payload === []) {
                $payload = is_array($campaign['payload'] ?? null) ? $campaign['payload'] : [];
            }
            $variables = $this->parseVariablesFromRequest();
            $audience  = $this->parseAudienceFromRequest();
            $payload['_audience'] = $audience;

            $model->update($id, [
                'name'         => $this->request->getPost('name'),
                'template_id'  => $this->request->getPost('template_id') ?: null,
                'message_type' => $this->request->getPost('message_type') ?: $campaign['message_type'],
                'payload'      => $payload,
                'variables'    => $variables,
            ]);

            (new ActivityLogger())->log('update', 'campaigns', 'Campaign updated', ['campaign_id' => $id]);

            return $this->applyFormAction($id, $audience);
        } catch (Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function preview(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.view')) {
            return $denied;
        }

        $audience   = $this->parseAudienceFromRequest();
        $contactIds = $audience['contact_ids'] !== [] ? $audience['contact_ids'] : null;
        $tagIds     = $audience['tag_ids'] !== [] ? $audience['tag_ids'] : null;

        try {
            $preview = service('campaignService')->preview(
                $id,
                $contactIds,
                $tagIds,
                $audience['all']
            );

            return $this->jsonResponse(true, $preview);
        } catch (Throwable $e) {
            return $this->jsonResponse(false, null, $e->getMessage(), [], 400);
        }
    }

    public function schedule(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.start')) {
            return $denied;
        }

        $scheduledAt = (string) ($this->request->getPost('scheduled_at')
            ?? ($this->requestJson()['scheduled_at'] ?? ''));

        if (app_local_to_storage($scheduledAt) === null) {
            return $this->failOrRedirect('A valid scheduled_at datetime is required.');
        }

        try {
            $audience = $this->parseAudienceFromRequest();
            service('campaignService')->saveAudience($id, $audience);
            service('campaignService')->schedule($id, $scheduledAt);

            return $this->okOrRedirect('/campaigns/' . $id, 'Campaign scheduled.');
        } catch (Throwable $e) {
            return $this->failOrRedirect($e->getMessage());
        }
    }

    public function sendNow(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.start')) {
            return $denied;
        }

        try {
            $campaign = model(CampaignModel::class)->find($id);
            if ($campaign === null) {
                return $this->failOrRedirect('Campaign not found.');
            }

            $audience = $this->parseAudienceFromRequest();
            if ($audience['contact_ids'] === [] && $audience['tag_ids'] === [] && ! $audience['all']) {
                $audience = $this->audienceFromCampaignPayload($campaign);
            } else {
                service('campaignService')->saveAudience($id, $audience);
            }

            $contactIds = $audience['contact_ids'] !== [] ? $audience['contact_ids'] : null;
            $tagIds     = $audience['tag_ids'] !== [] ? $audience['tag_ids'] : null;
            $result     = service('campaignService')->start($id, $contactIds, $tagIds, $audience['all']);

            log_activity('run', 'campaigns', 'WhatsApp broadcast launched: ' . ($campaign['name'] ?? ('#' . $id)), ['campaign_id' => $id, 'result' => $result]);

            return $this->okOrRedirect('/campaigns/' . $id, 'Campaign started. Sent '
                . (int) ($result['sent'] ?? 0) . ' / queued ' . (int) ($result['queued'] ?? 0)
                . (! empty($result['failed']) ? (', failed ' . (int) $result['failed']) : '')
                . '.' . (! empty($result['excluded_summary']) ? ' ' . $result['excluded_summary'] . '.' : ''));
        } catch (Throwable $e) {
            return $this->failOrRedirect($e->getMessage());
        }
    }

    public function pause(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.start')) {
            return $denied;
        }

        try {
            service('campaignService')->pause($id);
            log_activity('pause', 'campaigns', 'Campaign #' . $id . ' paused', ['campaign_id' => $id]);

            return $this->okOrRedirect('/campaigns/' . $id, 'Campaign paused.');
        } catch (Throwable $e) {
            return $this->failOrRedirect($e->getMessage());
        }
    }

    public function resume(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.start')) {
            return $denied;
        }

        try {
            service('campaignService')->resume($id);
            log_activity('resume', 'campaigns', 'Campaign #' . $id . ' resumed', ['campaign_id' => $id]);

            return $this->okOrRedirect('/campaigns/' . $id, 'Campaign resumed.');
        } catch (Throwable $e) {
            return $this->failOrRedirect($e->getMessage());
        }
    }

    public function cancel(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.start')) {
            return $denied;
        }

        try {
            service('campaignService')->cancel($id);
            log_activity('cancel', 'campaigns', 'Campaign #' . $id . ' cancelled', ['campaign_id' => $id]);

            return $this->okOrRedirect('/campaigns/' . $id, 'Campaign cancelled.');
        } catch (Throwable $e) {
            return $this->failOrRedirect($e->getMessage());
        }
    }

    public function analytics(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.view')) {
            return $denied;
        }

        $campaign = model(CampaignModel::class)->find($id);
        if ($campaign === null) {
            return $this->jsonResponse(false, null, 'Campaign not found.', [], 404);
        }

        model(CampaignModel::class)->updateStats($id);
        $campaign = model(CampaignModel::class)->find($id);

        $byStatus = db_connect()->table('campaign_contacts')
            ->select('status, COUNT(*) AS total')
            ->where('campaign_id', $id)
            ->groupBy('status')
            ->get()
            ->getResultArray();

        $timeline = db_connect()->table('messages')
            ->select("DATE(created_at) AS day, COUNT(*) AS total")
            ->where('campaign_id', $id)
            ->groupBy('day')
            ->orderBy('day', 'ASC')
            ->get()
            ->getResultArray();

        return $this->jsonResponse(true, [
            'campaign'  => $campaign,
            'by_status' => $byStatus,
            'timeline'  => $timeline,
        ]);
    }

    public function queueStatus(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.view')) {
            return $denied;
        }

        $rows = model(MessageQueueModel::class)
            ->select('status, COUNT(*) AS total')
            ->where('campaign_id', $id)
            ->groupBy('status')
            ->findAll();

        $stats = [
            'pending'    => 0,
            'processing' => 0,
            'sent'       => 0,
            'failed'     => 0,
            'cancelled'  => 0,
        ];

        foreach ($rows as $row) {
            $stats[(string) $row['status']] = (int) $row['total'];
        }

        return $this->jsonResponse(true, $stats);
    }

    public function delete(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.delete')) {
            return $denied;
        }

        $campaign = model(CampaignModel::class)->find($id);
        if ($campaign === null) {
            return $this->failOrRedirect('Campaign not found.');
        }

        $status = (string) ($campaign['status'] ?? '');
        if (in_array($status, ['running', 'scheduled'], true)) {
            return $this->failOrRedirect('Pause or cancel the campaign before deleting.');
        }

        db_connect()->table('message_queue')->where('campaign_id', $id)->delete();
        db_connect()->table('campaign_contacts')->where('campaign_id', $id)->delete();
        model(CampaignModel::class)->delete($id);

        (new ActivityLogger())->log('delete', 'campaigns', 'Campaign deleted', ['campaign_id' => $id]);

        return $this->okOrRedirect('/campaigns', 'Campaign deleted.');
    }

    public function wizardData(): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.view')) {
            return $denied;
        }

        $templates = model(TemplateModel::class)->getApproved();
        $templateCards = [];
        foreach ($templates as $tpl) {
            $headerType = strtolower((string) ($tpl['header_type'] ?? 'none'));
            $isMediaHeader = in_array($headerType, ['image', 'video', 'document'], true);
            $sampleMedia = trim((string) ($tpl['header_content'] ?? $tpl['header'] ?? ''));
            // Meta/WhatsApp approval samples (scontent.whatsapp.net) are often not reusable at send time.
            $hasReusableSample = $isMediaHeader && $this->isReusableTemplateSampleMedia($sampleMedia);
            $needsMedia = $isMediaHeader && ! $hasReusableSample;
            $variableDefinitions = \App\Libraries\WhatsAppTemplateVariables::definitionsForTemplate(
                $tpl['variables'] ?? null,
                (string) ($tpl['body'] ?? ''),
                $tpl['raw_payload'] ?? null
            );
            $templateCards[] = [
                'id'               => (int) $tpl['id'],
                'name'             => (string) ($tpl['name'] ?? ''),
                'language'         => (string) ($tpl['language'] ?? 'en_US'),
                'category'         => strtoupper((string) ($tpl['category'] ?? '')),
                'status'           => strtoupper((string) ($tpl['status'] ?? '')),
                'body'             => (string) ($tpl['body'] ?? ''),
                'footer'           => (string) ($tpl['footer'] ?? ''),
                'header_type'      => $headerType !== '' ? $headerType : 'none',
                'header'           => $sampleMedia,
                'has_sample_media' => $sampleMedia !== '' && $isMediaHeader,
                'has_reusable_sample' => $hasReusableSample,
                'needs_media'      => $needsMedia,
                'media_optional'   => $isMediaHeader && $hasReusableSample,
                'media_accept'     => \App\Libraries\WhatsAppTemplateMedia::acceptAttribute($headerType),
                'media_expected'   => \App\Libraries\WhatsAppTemplateMedia::expectedLabel($headerType),
                'variables'        => array_column($variableDefinitions, 'key'),
                'variable_definitions' => $variableDefinitions,
            ];
        }

        $builders = [];
        if (function_exists('can') && can('emails.send')) {
            foreach (model(EmailBuilderModel::class)->orderBy('name', 'ASC')->findAll(200) as $b) {
                $builders[] = [
                    'id'                 => (int) $b['id'],
                    'name'               => (string) ($b['name'] ?? ''),
                    'subject'            => (string) ($b['subject'] ?? ''),
                    'html_content'       => (string) ($b['html_content'] ?? ''),
                    'cheerio_builder_id' => (string) ($b['cheerio_builder_id'] ?? ''),
                ];
            }
        }

        $labels = [];
        foreach (model(TagModel::class)->listWithContactCounts() as $tag) {
            $labels[] = [
                'id'            => (int) $tag['id'],
                'name'          => (string) ($tag['name'] ?? ''),
                'color'         => (string) ($tag['color'] ?? '#6B7280'),
                'contact_count' => (int) ($tag['contact_count'] ?? 0),
            ];
        }

        $settings = new SettingsService();

        return $this->jsonResponse(true, [
            'labels'           => $labels,
            'templates'        => $templateCards,
            'email_builders'   => $builders,
            'email_senders'    => function_exists('can') && can('emails.send')
                ? (new \App\Libraries\EmailSenderService($settings))->campaignSenderOptions()
                : ['enabled' => false, 'default' => ['email' => '', 'name' => ''], 'senders' => []],
            'attribute_fields' => service('contactAttributes')->pickerFields(),
            'conditions' => [
                ['value' => 'equals', 'label' => 'Equals'],
                ['value' => 'contains', 'label' => 'Contains'],
                ['value' => 'starts_with', 'label' => 'Starts with'],
                ['value' => 'not_equals', 'label' => 'Not equals'],
            ],
            'can_create_wa'    => function_exists('can') && can('campaigns.create'),
            'can_create_email' => function_exists('can') && can('emails.send'),
            'can_start_wa'     => function_exists('can') && can('campaigns.start'),
            'is_cheerio_email' => $settings->getEmailProvider() === SettingsService::EMAIL_PROVIDER_CHEERIO,
            'contacts_import_url' => site_url('contacts'),
        ]);
    }

    public function audiencePreview(): ResponseInterface
    {
        $canView = function_exists('can') && (can('campaigns.view') || can('emails.send'));
        if (! $canView) {
            return $this->jsonResponse(false, null, 'Permission denied.', [], 403);
        }

        $input      = $this->requestInput();
        $attributes = $this->parseAttributesFromInput($input);
        $tagIds     = $this->audienceTagIds($input);

        if ($tagIds === []) {
            return $this->jsonResponse(false, null, 'Select a contact group first.', [], 422);
        }

        try {
            $preview = service('campaignService')->previewAudience($tagIds, [], $attributes, false);

            return $this->jsonResponse(true, [
                'total'             => $preview['total'],
                'phone_count'       => $preview['phone_count'],
                'email_count'       => $preview['email_count'],
                'contact_ids'       => $preview['contact_ids'],
                'sample'            => $preview['sample'],
                'attributes'        => $attributes,
                'wa_eligible_count' => $preview['wa_eligible_count'],
                'wa_excluded'       => $preview['wa_excluded'],
                'wa_excluded_text'  => $preview['wa_excluded_text'],
                'wa_eligible_list'  => $preview['wa_eligible_list'] ?? [],
                'wa_excluded_list'  => $preview['wa_excluded_list'] ?? [],
            ]);
        } catch (Throwable $e) {
            return $this->jsonResponse(false, null, $e->getMessage(), [], 400);
        }
    }

    public function createLabel(): ResponseInterface
    {
        $canWa = function_exists('can') && can('campaigns.create');
        $canEmail = function_exists('can') && can('emails.send');
        if (! $canWa && ! $canEmail) {
            return $this->jsonResponse(false, null, 'Permission denied.', [], 403);
        }

        $input = $this->requestInput();
        $name  = trim((string) ($input['name'] ?? ''));
        $color = trim((string) ($input['color'] ?? '#6B7280'));

        if ($name === '' || mb_strlen($name) > 100) {
            return $this->jsonResponse(false, null, 'Label name is required (max 100 characters).', [], 422);
        }

        $tagModel = model(TagModel::class);
        $existing = $tagModel->where('name', $name)->first();
        if (is_array($existing)) {
            return $this->jsonResponse(true, [
                'id'            => (int) $existing['id'],
                'name'          => (string) $existing['name'],
                'color'         => (string) ($existing['color'] ?? '#6B7280'),
                'contact_count' => $tagModel->contactCount((int) $existing['id']),
                'created'       => false,
            ], 'Label already exists.');
        }

        $id = (int) $tagModel->insert([
            'name'  => $name,
            'color' => $color !== '' ? $color : '#6B7280',
        ]);

        if ($id <= 0) {
            $errors = $tagModel->errors();

            return $this->jsonResponse(false, null, (string) (reset($errors) ?: 'Unable to create label.'), $errors ?: [], 422);
        }

        log_activity('create', 'tags', 'Label "' . $name . '" created from a campaign', ['tag_id' => $id]);

        return $this->jsonResponse(true, [
            'id'            => $id,
            'name'          => $name,
            'color'         => $color !== '' ? $color : '#6B7280',
            'contact_count' => 0,
            'created'       => true,
        ], 'Label created.');
    }

    public function wizardStore(): ResponseInterface
    {
        $input   = $this->requestInput();
        $channel = strtolower(trim((string) ($input['channel'] ?? 'whatsapp')));

        if ($channel === 'email') {
            return $this->wizardStoreEmail($input);
        }

        return $this->wizardStoreWhatsApp($input);
    }

    public function wizardRun(string $channel, int $id): ResponseInterface
    {
        $channel = strtolower($channel);
        if ($channel === 'email') {
            return $this->wizardRunEmail($id);
        }

        return $this->wizardRunWhatsApp($id);
    }

    public function wizardSchedule(string $channel, int $id): ResponseInterface
    {
        $channel = strtolower($channel);
        $input   = $this->requestInput();
        $scheduledAt = trim((string) ($input['scheduled_at'] ?? ''));
        $storageAt   = app_local_to_storage($scheduledAt);
        if ($storageAt === null) {
            return $this->jsonResponse(false, null, 'A valid scheduled_at datetime is required.', [], 422);
        }

        if ($channel === 'email') {
            return $this->wizardScheduleEmail($id, $storageAt);
        }

        return $this->wizardScheduleWhatsApp($id, $scheduledAt, $input);
    }

    /**
     * @param array<string, mixed> $input
     */
    protected function wizardStoreWhatsApp(array $input): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.create')) {
            return $denied;
        }

        $name       = trim((string) ($input['name'] ?? ''));
        $templateId = (int) ($input['template_id'] ?? 0);
        $tagIds     = $this->audienceTagIds($input);
        $attributes = $this->parseAttributesFromInput($input);
        $variables  = is_array($input['variables'] ?? null) ? $input['variables'] : [];
        $mediaUrl   = trim((string) ($input['header_media_url'] ?? $input['media_url'] ?? ''));
        $mediaId    = trim((string) ($input['header_media_id'] ?? $input['wa_media_id'] ?? ''));
        $mediaMime  = strtolower(trim((string) ($input['header_media_mime'] ?? '')));

        if ($name === '' || mb_strlen($name) > 30) {
            return $this->jsonResponse(false, null, 'Campaign name is required (max 30 characters).', [], 422);
        }
        if ($templateId <= 0) {
            return $this->jsonResponse(false, null, 'Select a WhatsApp template.', [], 422);
        }
        if ($tagIds === []) {
            return $this->jsonResponse(false, null, 'Select at least one contact group.', [], 422);
        }

        $template = model(TemplateModel::class)->find($templateId);
        if ($template === null) {
            return $this->jsonResponse(false, null, 'Template not found.', [], 404);
        }

        $variableDefinitions = \App\Libraries\WhatsAppTemplateVariables::definitionsForTemplate(
            $template['variables'] ?? null,
            (string) ($template['body'] ?? ''),
            $template['raw_payload'] ?? null
        );
        $variables = \App\Libraries\WhatsAppTemplateVariables::applyMappingDefaults(
            $variables,
            $variableDefinitions
        );
        $missingVariables = array_values(array_diff(
            array_column($variableDefinitions, 'key'),
            array_keys($variables)
        ));
        if ($missingVariables !== []) {
            return $this->jsonResponse(
                false,
                null,
                'Map every template variable before continuing: {{'
                    . implode('}}, {{', $missingVariables) . '}}.',
                ['variables' => 'Select a contact field or enter a custom value for every variable.'],
                422
            );
        }

        $preview = service('campaignService')->previewAudience($tagIds, [], $attributes, false);
        if ($preview['total'] === 0) {
            return $this->jsonResponse(false, null, 'No contacts matched these groups/filters.', [], 422);
        }
        if ((int) ($preview['wa_eligible_count'] ?? 0) === 0) {
            return $this->jsonResponse(false, null, 'No contact in this audience can receive a WhatsApp campaign. '
                . ($preview['wa_excluded_text'] !== '' ? $preview['wa_excluded_text'] . '. ' : '')
                . 'Record WhatsApp opt-in on the contacts first.', [], 422);
        }

        $labelName = $this->tagNames($tagIds);
        $payload = [
            'template_name' => (string) ($template['name'] ?? ''),
            'language'      => (string) ($template['language'] ?? 'en_US'),
            'name'          => (string) ($template['name'] ?? ''),
            '_audience'     => [
                'all'         => false,
                'contact_ids' => $preview['contact_ids'],
                'tag_ids'     => $tagIds,
                'label_id'    => $tagIds[0] ?? null,
                'label_name'  => $labelName,
                'attributes'  => $attributes,
            ],
        ];

        $headerType = strtolower(trim((string) ($template['header_type'] ?? '')));
        $isMediaHeader = in_array($headerType, ['image', 'video', 'document'], true);
        $sampleMedia = trim((string) ($template['header_content'] ?? $template['header'] ?? ''));
        $needsUpload = $isMediaHeader && ! $this->isReusableTemplateSampleMedia($sampleMedia);

        // Block drafts that would fail at send (Meta CDN samples are not reusable).
        if ($needsUpload && $mediaUrl === '' && $mediaId === '') {
            return $this->jsonResponse(
                false,
                null,
                'Template "' . ($template['name'] ?? '') . '" requires a '
                . strtoupper($headerType) . ' header upload. The Meta approval sample cannot be reused at send time.',
                [],
                422
            );
        }

        // Only IMAGE/VIDEO/DOCUMENT headers accept a media link at send time.
        // TEXT/NONE templates must not get a header component (breaks External/Meta).
        if (($mediaUrl !== '' || $mediaId !== '') && $isMediaHeader) {
            if ($mediaId === '' && $mediaUrl !== '') {
                $resolved = $this->resolveCampaignHeaderMedia($mediaUrl);
                $mediaId   = (string) ($resolved['wa_media_id'] ?? '');
                $mediaMime = $mediaMime !== '' ? $mediaMime : (string) ($resolved['mime_type'] ?? '');
                if ($mediaUrl === '' && ! empty($resolved['url'])) {
                    $mediaUrl = (string) $resolved['url'];
                }
            }

            if (! \App\Libraries\WhatsAppTemplateMedia::matchesHeaderType($headerType, $mediaMime)) {
                return $this->jsonResponse(
                    false,
                    null,
                    \App\Libraries\WhatsAppTemplateMedia::mismatchMessage(
                        (string) ($template['name'] ?? ''),
                        $headerType,
                        $mediaMime
                    ),
                    [],
                    422
                );
            }

            $payload['header_media_url'] = $mediaUrl;
            if ($mediaId !== '') {
                $payload['header_media_id'] = $mediaId;
                $payload['components']      = [[
                    'type'       => 'header',
                    'parameters' => [[
                        'type'      => $headerType,
                        $headerType => ['id' => $mediaId],
                    ]],
                ]];
            } elseif ($mediaUrl !== '' && ! $this->isLocalMediaUrl($mediaUrl)) {
                $payload['components'] = [[
                    'type'       => 'header',
                    'parameters' => [[
                        'type'      => $headerType,
                        $headerType => ['link' => $mediaUrl],
                    ]],
                ]];
            } else {
                return $this->jsonResponse(
                    false,
                    null,
                    'Header media must be uploaded so WhatsApp can fetch it. Localhost URLs cannot be delivered.',
                    [],
                    422
                );
            }
        }

        try {
            $id = service('campaignService')->create([
                'name'         => $name,
                'template_id'  => $templateId,
                'message_type' => 'template',
                'payload'      => $payload,
                'variables'    => $variables !== [] ? $variables : null,
                'created_by'   => $this->userId(),
            ]);

            service('campaignService')->saveAudience($id, [
                'all'         => false,
                'contact_ids' => $preview['contact_ids'],
                'tag_ids'     => $tagIds,
                'label_id'    => $tagIds[0] ?? null,
                'label_name'  => $labelName,
                'attributes'  => $attributes,
            ]);

            log_activity('create', 'campaigns', 'WhatsApp broadcast draft created: ' . $name, [
                'campaign_id' => $id,
                'channel'     => 'whatsapp',
                'name'        => $name,
            ]);

            return $this->jsonResponse(true, [
                'id'           => $id,
                'channel'      => 'whatsapp',
                'name'         => $name,
                'status'       => 'draft',
                'total'        => $preview['total'],
                'phone_count'  => $preview['phone_count'],
                'email_count'  => $preview['email_count'],
                'label_name'   => $labelName,
                'template'     => [
                    'id'   => $templateId,
                    'name' => (string) ($template['name'] ?? ''),
                    'body' => (string) ($template['body'] ?? ''),
                ],
                'redirect'     => site_url('campaigns/' . $id),
            ], 'WhatsApp campaign draft saved.');
        } catch (Throwable $e) {
            return $this->jsonResponse(false, null, $e->getMessage(), [], 400);
        }
    }

    /**
     * @param array<string, mixed> $input
     */
    protected function wizardStoreEmail(array $input): ResponseInterface
    {
        if ($denied = $this->requirePermission('emails.send')) {
            return $denied;
        }

        $name       = trim((string) ($input['name'] ?? ''));
        $subject    = trim((string) ($input['subject'] ?? ''));
        $html       = (string) ($input['html_content'] ?? '');
        $builderId  = (int) ($input['builder_id'] ?? 0);
        $tagIds     = $this->audienceTagIds($input);
        $attributes = $this->parseAttributesFromInput($input);
        $cheerioBuilderId = trim((string) ($input['cheerio_builder_id'] ?? ''));

        if ($name === '' || mb_strlen($name) > 30) {
            return $this->jsonResponse(false, null, 'Campaign name is required (max 30 characters).', [], 422);
        }
        if ($tagIds === []) {
            return $this->jsonResponse(false, null, 'Select at least one contact group.', [], 422);
        }

        try {
            $senderId = (new \App\Libraries\EmailSenderService())->assertSelectable((int) ($input['sender_id'] ?? 0));
        } catch (\InvalidArgumentException $e) {
            return $this->jsonResponse(false, null, $e->getMessage(), ['sender_id' => $e->getMessage()], 422);
        }

        if ($builderId > 0) {
            $builder = model(EmailBuilderModel::class)->find($builderId);
            if ($builder) {
                if ($subject === '' && ! empty($builder['subject'])) {
                    $subject = (string) $builder['subject'];
                }
                if ($html === '' && ! empty($builder['html_content'])) {
                    $html = (string) $builder['html_content'];
                }
                if ($cheerioBuilderId === '' && ! empty($builder['cheerio_builder_id'])) {
                    $cheerioBuilderId = (string) $builder['cheerio_builder_id'];
                }
            }
        }

        if ($subject === '') {
            return $this->jsonResponse(false, null, 'Email subject is required.', [], 422);
        }

        $preview = service('campaignService')->previewAudience($tagIds, [], $attributes, false);
        $emails  = [];
        foreach ($preview['contacts'] as $contact) {
            $email = strtolower(trim((string) ($contact['email'] ?? '')));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $emails[] = $email;
            }
        }
        $emails = array_values(array_unique($emails));

        if ($emails === []) {
            return $this->jsonResponse(false, null, 'No contacts with email matched these groups/filters.', [], 422);
        }

        $labelName = $this->tagNames($tagIds);
        $settings = new SettingsService();
        $isCheerio = $settings->getEmailProvider() === SettingsService::EMAIL_PROVIDER_CHEERIO;

        // Prefer recipients list from filtered contacts so SMTP/SendGrid and External both work.
        $row = [
            'name'               => $name,
            'subject'            => $subject,
            'html_content'       => $html,
            'builder_id'         => $builderId > 0 ? $builderId : null,
            'cheerio_builder_id' => $cheerioBuilderId !== '' ? $cheerioBuilderId : null,
            'sender_id'          => $senderId,
            'mode'               => 'recipients',
            'label_name'         => $labelName,
            'recipients_json'    => $emails,
            'status'             => 'draft',
            'created_by'         => $this->userId(),
        ];

        // Optional External label mode when user asks and provider supports it.
        if ($isCheerio && ! empty($input['use_cheerio_label'])) {
            $row['mode'] = 'label';
            $row['recipients_json'] = [];
        }

        try {
            $id = (int) model(EmailHtmlCampaignModel::class)->insert($row, true);
            if ($id <= 0) {
                return $this->jsonResponse(false, null, 'Failed to save email campaign.', [], 500);
            }

            log_activity('create', 'campaigns', 'Email campaign draft created: ' . $name, [
                'campaign_id' => $id,
                'channel'     => 'email',
                'name'        => $name,
                'subject'     => $subject,
                'sender_id'   => $senderId,
            ]);

            return $this->jsonResponse(true, [
                'id'          => $id,
                'channel'     => 'email',
                'name'        => $name,
                'status'      => 'draft',
                'total'       => count($emails),
                'email_count' => count($emails),
                'phone_count' => $preview['phone_count'],
                'label_name'  => $labelName,
                'subject'     => $subject,
                'redirect'    => site_url('email-manager?tab=campaigns'),
            ], 'Email campaign draft saved.');
        } catch (Throwable $e) {
            return $this->jsonResponse(false, null, $e->getMessage(), [], 400);
        }
    }

    /**
     * @param array<string, mixed> $input
     */
    protected function wizardScheduleWhatsApp(int $id, string $scheduledAt, array $input): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.start')) {
            return $denied;
        }

        try {
            $campaign = model(CampaignModel::class)->find($id);
            if ($campaign === null) {
                return $this->jsonResponse(false, null, 'Campaign not found.', [], 404);
            }

            $audience = $this->audienceFromCampaignPayload($campaign);
            if ($audience['contact_ids'] === [] && $audience['tag_ids'] === []) {
                return $this->jsonResponse(false, null, 'Campaign has no audience.', [], 422);
            }

            service('campaignService')->saveAudience($id, $audience);
            service('campaignService')->schedule($id, $scheduledAt);

            log_activity('schedule', 'campaigns', 'WhatsApp broadcast scheduled: ' . ($campaign['name'] ?? ('#' . $id)) . ' for ' . $scheduledAt, [
                'campaign_id'  => $id,
                'scheduled_at' => $scheduledAt,
            ]);

            return $this->jsonResponse(true, [
                'id'           => $id,
                'channel'      => 'whatsapp',
                'status'       => 'scheduled',
                'scheduled_at' => $scheduledAt,
                'redirect'     => site_url('campaigns/' . $id),
            ], 'Campaign scheduled.');
        } catch (Throwable $e) {
            return $this->jsonResponse(false, null, $e->getMessage(), [], 400);
        }
    }

    protected function wizardScheduleEmail(int $id, string $scheduledAt): ResponseInterface
    {
        if ($denied = $this->requirePermission('emails.send')) {
            return $denied;
        }

        $model = model(EmailHtmlCampaignModel::class);
        $camp  = $model->find($id);
        if ($camp === null) {
            return $this->jsonResponse(false, null, 'Email campaign not found.', [], 404);
        }

        if (! in_array((string) ($camp['status'] ?? ''), ['draft', 'queued', 'failed'], true)) {
            return $this->jsonResponse(false, null, 'Only draft email campaigns can be scheduled.', [], 422);
        }

        $this->ensureEmailScheduledAtColumn();

        $model->update($id, [
            'status'       => 'queued',
            'scheduled_at' => $scheduledAt,
            'last_error'   => null,
        ]);

        log_activity('schedule', 'campaigns', 'Email campaign scheduled: ' . ($camp['name'] ?? ('#' . $id)) . ' for ' . $scheduledAt, [
            'campaign_id'  => $id,
            'scheduled_at' => $scheduledAt,
        ]);

        return $this->jsonResponse(true, [
            'id'           => $id,
            'channel'      => 'email',
            'status'       => 'queued',
            'scheduled_at' => $scheduledAt,
            'redirect'     => site_url('campaigns'),
        ], 'Email campaign scheduled.');
    }

    protected function wizardRunWhatsApp(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.start')) {
            return $denied;
        }

        try {
            $campaign = model(CampaignModel::class)->find($id);
            if ($campaign === null) {
                return $this->jsonResponse(false, null, 'Campaign not found.', [], 404);
            }

            $audience   = $this->audienceFromCampaignPayload($campaign);
            $contactIds = $audience['contact_ids'] !== [] ? $audience['contact_ids'] : null;
            $tagIds     = $audience['tag_ids'] !== [] ? $audience['tag_ids'] : null;
            service('campaignService')->saveAudience($id, $audience);
            $result = service('campaignService')->start($id, $contactIds, $tagIds, false);

            log_activity('run', 'campaigns', 'WhatsApp broadcast launched: ' . ($campaign['name'] ?? ('#' . $id)), [
                'campaign_id' => $id,
                'result'      => $result,
            ]);

            return $this->jsonResponse(true, [
                'id'        => $id,
                'channel'   => 'whatsapp',
                'status'    => (string) ($result['status'] ?? 'running'),
                'queued'    => $result['queued'] ?? 0,
                'sent'      => $result['sent'] ?? 0,
                'failed'    => $result['failed'] ?? 0,
                'completed' => ! empty($result['completed']),
                'contacts'  => $result['contacts'] ?? 0,
                'redirect'  => site_url('campaigns/' . $id),
            ], (! empty($result['completed'])
                ? ('Campaign completed. Sent ' . (int) ($result['sent'] ?? 0) . '.')
                : ('Campaign started. Sent ' . (int) ($result['sent'] ?? 0)
                    . ' / queued ' . (int) ($result['queued'] ?? 0)
                    . (! empty($result['failed']) ? (', failed ' . (int) $result['failed']) : '')
                    . '.'))
                . (! empty($result['excluded_summary']) ? ' ' . $result['excluded_summary'] . '.' : ''));
        } catch (Throwable $e) {
            return $this->jsonResponse(false, null, $e->getMessage(), [], 400);
        }
    }

    protected function wizardRunEmail(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('emails.send')) {
            return $denied;
        }

        $model = model(EmailHtmlCampaignModel::class);
        $camp  = $model->find($id);
        if ($camp === null) {
            return $this->jsonResponse(false, null, 'Email campaign not found.', [], 404);
        }

        try {
            $result = (new \App\Libraries\EmailCampaignService())->dispatch($camp, $this->userId());
            $ok     = (bool) ($result['ok'] ?? false);

            if (! empty($result['busy'])) {
                return $this->jsonResponse(false, ['id' => $id, 'channel' => 'email', 'status' => 'sending'], (string) $result['message'], [], 409);
            }

            log_activity('run', 'campaigns', 'Email campaign launched:' . ($camp['name'] ?? ('#' . $id)), [
                'campaign_id' => $id,
                'ok'          => $ok,
                'sent'        => (int) ($result['sent'] ?? 0),
            ]);

            return $this->jsonResponse($ok, [
                'id'       => $id,
                'channel'  => 'email',
                'status'   => $ok ? 'sent' : 'failed',
                'sent'     => (int) ($result['sent'] ?? 0),
                'redirect' => site_url('campaigns'),
            ], $ok ? 'Email campaign sent.' : (string) ($result['message'] ?? 'Send failed.'), [], $ok ? 200 : 400);
        } catch (Throwable $e) {
            $model->update($id, [
                'status'     => 'failed',
                'last_error' => $e->getMessage(),
            ]);

            return $this->jsonResponse(false, null, $e->getMessage(), [], 400);
        }
    }

    /**
     * Delivery numbers for email campaign rows; they are counted outside the list query.
     *
     * @param list<array<string,mixed>> $rows
     *
     * @return list<array<string,mixed>>
     */
    private function emailRowStats(array $rows): array
    {
        $ids      = array_column($rows, 'id');
        $service  = new \App\Libraries\ReportService();
        $stats    = $service->emailCampaignStats($ids);
        $contacts = $service->emailContactCounts($ids);
        $skipped  = $service->emailSkippedCounts($ids);

        foreach ($rows as &$row) {
            $mine             = $stats[$row['id']] ?? [];
            $row['contacts']  = $contacts[$row['id']] ?? 0;
            $row['sent_date'] = format_app_datetime($mine['first_sent_at'] ?? null, 'd-M-Y', '—');
            $row['delivered'] = $mine['delivered'] ?? 0;
            $row['bounced']   = $mine['bounced'] ?? 0;
            $row['skipped']   = $skipped[$row['id']] ?? null;
            $row['tracked']   = $mine['tracked'] ?? false;
            $row['opened']    = $mine['opened'] ?? 0;
            $row['clicked']   = $mine['clicked'] ?? 0;
            $row['open_rate'] = $row['sent'] > 0 ? round(($row['opened'] / $row['sent']) * 100, 1) : 0.0;
        }
        unset($row);

        return $rows;
    }

    /**
     * Adds a Total row over every email campaign that matches the search box and status filter.
     *
     * @param array<string,mixed> $table
     *
     * @return array<string,mixed>
     */
    private function withEmailStats(array $table, callable $statusFilter): array
    {
        $builder = db_connect()->table('email_html_campaigns c')->select('c.id, c.sent_count, c.failed_count');
        $statusFilter($builder, $this->request->getGet() ?? []);
        $search = $this->request->getGet('search');
        $search = is_array($search) && is_scalar($search['value'] ?? null) ? mb_substr(trim((string) $search['value']), 0, 200) : '';
        if ($search !== '') {
            $builder->groupStart()->like('c.name', $search)->orLike('c.label_name', $search)->orLike('c.subject', $search)->groupEnd();
        }
        $all = $builder->get()->getResultArray();
        $ids = array_map('intval', array_column($all, 'id'));

        $service  = new \App\Libraries\ReportService();
        $stats    = $service->emailCampaignStats($ids);
        $contacts = $service->emailContactCounts($ids);
        $skipped  = $service->emailSkippedCounts($ids);

        $totals = [
            'contacts'  => array_sum($contacts),
            'sent'      => (int) array_sum(array_column($all, 'sent_count')),
            'delivered' => array_sum(array_column($stats, 'delivered')),
            'bounced'   => array_sum(array_column($stats, 'bounced')),
            'skipped'   => array_sum($skipped),
            'failed'    => (int) array_sum(array_column($all, 'failed_count')),
            'opened'    => array_sum(array_column($stats, 'opened')),
            'clicked'   => array_sum(array_column($stats, 'clicked')),
        ];
        $totals['open_rate'] = $totals['sent'] > 0 ? round(($totals['opened'] / $totals['sent']) * 100, 1) : 0.0;
        $table['totals']     = $totals;

        return $table;
    }

    /**
     * Server-side rows for the campaigns hub table (one channel at a time: whatsapp | email).
     */
    public function data(): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.view')) {
            return $denied;
        }

        $chParam  = $this->request->getGet('channel');
        $channel  = is_string($chParam) && strtolower(trim($chParam)) === 'email' ? 'email' : 'whatsapp';
        $canEdit = function_exists('can') && can('campaigns.edit');
        $canDel  = function_exists('can') && can('campaigns.delete');

        $statusFilter = static function (string $col): callable {
            return static function ($b, array $get) use ($col): void {
                $st = strtolower(trim((string) ($get['status'] ?? '')));
                if ($st !== '' && preg_match('/^[a-z_]{1,20}$/', $st) === 1) {
                    $b->where($col, $st);
                }
            };
        };

        if ($channel === 'email') {
            if (! db_connect()->tableExists('email_html_campaigns')) {
                return $this->response->setJSON(['draw' => (int) ($this->request->getGet('draw') ?? 0), 'recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => []]);
            }

            $table = DataTablesQuery::respond($this->request, [
                'builder' => static function () {
                    $db      = db_connect();
                    $builder = $db->table('email_html_campaigns c')
                        ->select("c.id, c.name, c.label_name, c.subject, c.status, c.sent_count, c.failed_count, c.created_at,"
                            . " CASE WHEN c.recipients_json IS NULL OR c.recipients_json IN ('', '[]', 'null') THEN 0"
                            . " ELSE LENGTH(c.recipients_json) - LENGTH(REPLACE(c.recipients_json, ',', '')) + 1 END AS contacts", false);

                    // sort_date: first send of the campaign, or its created date while nothing was sent.
                    if (! $db->tableExists('email_logs')) {
                        return $builder->select('c.created_at AS sort_date', false);
                    }
                    $logs = $db->prefixTable('email_logs');

                    return $builder->select('COALESCE(f.first_at, c.created_at) AS sort_date', false)
                        ->join(
                            "(SELECT html_campaign_id, MIN(created_at) AS first_at FROM {$logs} WHERE html_campaign_id > 0 GROUP BY html_campaign_id) f",
                            'f.html_campaign_id = c.id',
                            'left',
                            false
                        );
                },
                'enrich'   => fn (array $rows): array => $this->emailRowStats($rows),
                'rowSort'  => [
                    6  => static fn (array $r): int => $r['contacts'],
                    8  => static fn (array $r): int => $r['tracked'] ? $r['delivered'] : -1,
                    9  => static fn (array $r): int => $r['skipped'] ?? -1,
                    10 => static fn (array $r): int => $r['tracked'] ? $r['bounced'] : -1,
                    12 => static fn (array $r): int => $r['opened'],
                    13 => static fn (array $r): int => $r['clicked'],
                    14 => static fn (array $r): float => $r['open_rate'],
                ],
                'columns'  => [0 => 'c.name', 1 => 'sort_date', 2 => 'c.label_name', 3 => 'c.subject', 5 => 'c.status', 6 => 'contacts', 7 => 'c.sent_count', 11 => 'c.failed_count', 16 => 'c.created_at'],
                'search'   => ['c.name', 'c.label_name', 'c.subject'],
                'filters'  => $statusFilter('c.status'),
                'order'    => [1, 'desc'],
                'tiebreak' => 'c.id',
                'map'      => static fn (array $r): array => [
                    'id'           => (int) $r['id'],
                    'channel'      => 'email',
                    'name'         => (string) $r['name'],
                    'label'        => trim((string) ($r['label_name'] ?? '')),
                    'type'         => (string) (($r['subject'] ?? '') !== '' ? $r['subject'] : 'Email'),
                    'status'       => (string) $r['status'],
                    'status_badge' => view('partials/status_badge', ['status' => $r['status']]),
                    'contacts'     => (int) $r['contacts'],
                    'sent'         => (int) $r['sent_count'],
                    'failed'       => (int) $r['failed_count'],
                    'created_at'   => ! empty($r['created_at']) ? format_app_datetime($r['created_at']) : '',
                    'view_url'     => site_url('campaigns/email/' . (int) $r['id']),
                    'can_edit'     => false,
                    'can_delete'   => false,
                ],
            ]);

            return $this->response->setJSON($this->withEmailStats($table, $statusFilter('c.status')));
        }

        $tags = [];
        foreach (model(TagModel::class)->findAll() as $t) {
            $tags[(int) $t['id']] = (string) $t['name'];
        }

        return $this->response->setJSON(DataTablesQuery::respond($this->request, [
            'builder' => static fn () => db_connect()->table('campaigns c')
                ->select('c.id, c.name, c.status, c.total_contacts, c.sent_count, c.created_at, c.payload, t.name AS template_name')
                ->join('templates t', 't.id = c.template_id', 'left'),
            'columns'  => [0 => 'c.name', 2 => 't.name', 4 => 'c.status', 5 => 'c.total_contacts', 6 => 'c.sent_count', 8 => 'c.created_at'],
            // The label lives inside the payload JSON (_audience.label_name), so it is matched there.
            'search'   => ['c.name', 't.name', 'c.payload'],
            'filters'  => $statusFilter('c.status'),
            'order'    => [8, 'desc'],
            'tiebreak' => 'c.id',
            'map'      => function (array $r) use ($tags, $canEdit, $canDel): array {
                $payload  = is_string($r['payload'] ?? null) ? json_decode((string) $r['payload'], true) : null;
                $audience = is_array($payload) && is_array($payload['_audience'] ?? null) ? $payload['_audience'] : [];
                $label    = trim((string) ($audience['label_name'] ?? ''));
                if ($label === '') {
                    $tagId = (int) ($audience['label_id'] ?? ($audience['tag_ids'][0] ?? 0));
                    if ($tagId > 0 && isset($tags[$tagId])) {
                        $label = $tags[$tagId];
                    } elseif (! empty($audience['all'])) {
                        $label = 'All Contacts';
                    }
                }

                return [
                    'id'           => (int) $r['id'],
                    'channel'      => 'whatsapp',
                    'name'         => (string) $r['name'],
                    'label'        => $label,
                    'type'         => (string) (($r['template_name'] ?? '') !== '' ? $r['template_name'] : 'WhatsApp'),
                    'status'       => (string) $r['status'],
                    'status_badge' => view('partials/status_badge', ['status' => $r['status']]),
                    'contacts'     => (int) $r['total_contacts'],
                    'sent'         => (int) $r['sent_count'],
                    'created_at'   => ! empty($r['created_at']) ? format_app_datetime($r['created_at']) : '',
                    'view_url'     => site_url('campaigns/' . (int) $r['id']),
                    'edit_url'     => site_url('campaigns/' . (int) $r['id'] . '/edit'),
                    'delete_url'   => site_url('campaigns/' . (int) $r['id'] . '/delete'),
                    'can_edit'     => $canEdit && in_array((string) $r['status'], ['draft', 'scheduled', 'paused'], true),
                    'can_delete'   => $canDel,
                ];
            },
        ]));
    }

    /**
     * Server-side rows for the WhatsApp campaign recipients table.
     */
    public function recipientsData(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.view')) {
            return $denied;
        }

        $dash = static fn ($v): string => ! empty($v) ? format_app_datetime($v) : '—';

        return $this->response->setJSON(DataTablesQuery::respond($this->request, [
            'builder' => static fn () => db_connect()->table('campaign_contacts cc')
                ->select('cc.id, cc.status, cc.sent_at, cc.delivered_at, cc.read_at, cc.error_message, ct.name, ct.mobile')
                ->join('contacts ct', 'ct.id = cc.contact_id', 'left')
                ->where('cc.campaign_id', $id),
            'columns'  => [0 => 'ct.name', 1 => 'ct.mobile', 2 => 'cc.status', 3 => 'cc.sent_at', 4 => 'cc.delivered_at', 5 => 'cc.read_at'],
            'search'   => ['ct.name', 'ct.mobile', 'cc.status', 'cc.error_message'],
            'order'    => [3, 'desc'],
            'tiebreak' => 'cc.id',
            'map'      => static fn (array $r): array => [
                'id'           => (int) $r['id'],
                'name'         => (string) ($r['name'] ?? ''),
                'mobile'       => (string) ($r['mobile'] ?? ''),
                'status'       => (string) $r['status'],
                'status_badge' => view('partials/status_badge', ['status' => $r['status']]),
                'sent_at'      => $dash($r['sent_at']),
                'delivered_at' => $dash($r['delivered_at']),
                'read_at'      => $dash($r['read_at']),
                'error'        => (string) ($r['error_message'] ?? ''),
            ],
        ]));
    }

    /**
     * Server-side rows for the email campaign recipients table. The recipient list is stored as JSON on the
     * campaign (or comes from a label), so search and paging run on that list; contact names and engagement
     * are then fetched for the current page only (two queries, no per-row lookups).
     */
    public function emailRecipientsData(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('campaigns.view')) {
            return $denied;
        }

        $get   = $this->request->getGet() ?? [];
        $draw  = (int) ($get['draw'] ?? 0);
        $start = max(0, (int) ($get['start'] ?? 0));
        $len   = max(1, min(100, (int) ($get['length'] ?? 25)));
        $qRaw  = is_array($get['search'] ?? null) ? ($get['search']['value'] ?? '') : '';
        $q     = is_scalar($qRaw) ? mb_strtolower(mb_substr(trim((string) $qRaw), 0, 200)) : '';
        $ord0  = is_array($get['order'][0] ?? null) ? $get['order'][0] : [];

        $campaign = model(EmailHtmlCampaignModel::class)->find($id);
        if ($campaign === null) {
            return $this->response->setStatusCode(404)->setJSON(['draw' => $draw, 'recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => [], 'error' => 'Email campaign not found.']);
        }

        $all   = $this->resolveEmailRecipients($campaign);
        $total = count($all);

        if ($q !== '' && $all !== []) {
            $byName = [];
            $rows   = db_connect()->table('contacts')->select('email')
                ->where('deleted_at', null)->like('name', $q)->where('email !=', '')->limit(5000)->get()->getResultArray();
            foreach ($rows as $r) {
                $byName[strtolower(trim((string) $r['email']))] = true;
            }
            $all = array_values(array_filter($all, static fn (string $e): bool => str_contains($e, $q) || isset($byName[$e])));
        }

        if (is_scalar($ord0['column'] ?? null) && (int) $ord0['column'] === 0) {
            strtolower(is_scalar($ord0['dir'] ?? null) ? (string) $ord0['dir'] : 'asc') === 'desc' ? rsort($all) : sort($all);
        }

        $filtered = count($all);
        $sortCol  = is_scalar($ord0['column'] ?? null) ? (int) $ord0['column'] : 0;
        $sortKey  = [1 => 'status', 2 => 'opens', 3 => 'clicks'][$sortCol] ?? null;
        $page     = $sortKey !== null ? $all : array_slice($all, $start, $len);

        $contacts = [];
        $logs     = [];
        $events   = [];
        $tracked  = false;
        if ($page !== []) {
            foreach (db_connect()->table('contacts')->select('name, email, mobile')->where('deleted_at', null)->whereIn('email', $page)->get()->getResultArray() as $c) {
                $contacts[strtolower(trim((string) $c['email']))] ??= $c;
            }
            foreach (db_connect()->table('email_logs')->select('to_email, status, open_count, click_count')
                ->where('html_campaign_id', $id)->whereIn('to_email', $page)->orderBy('id', 'DESC')->get()->getResultArray() as $l) {
                $logs[strtolower(trim((string) $l['to_email']))] ??= $l;
            }

            // A campaign log holds many addresses, so who opened is read from the per-recipient events.
            $db = db_connect();
            if ($db->tableExists('email_recipient_events')) {
                $eventTable = $db->prefixTable('email_recipient_events');
                $logTable   = $db->prefixTable('email_logs');
                $tracked    = $db->table('email_recipient_events')
                    ->join('email_logs', "{$logTable}.id = {$eventTable}.log_id", '', false)
                    ->where('email_logs.html_campaign_id', $id)
                    ->countAllResults() > 0;
                $rows = $db->table('email_recipient_events')
                    ->select("{$eventTable}.email, event_type, event_count", false)
                    ->join('email_logs', "{$logTable}.id = {$eventTable}.log_id", '', false)
                    ->where('email_logs.html_campaign_id', $id)
                    ->whereIn("{$eventTable}.email", $page)
                    ->get()->getResultArray();
                foreach ($rows as $r) {
                    $email = strtolower((string) $r['email']);
                    $type  = (string) $r['event_type'];
                    $events[$email][$type] = ($events[$email][$type] ?? 0) + (int) $r['event_count'];
                }
            }
        }

        $campStatus = (string) ($campaign['status'] ?? 'draft');
        $data       = [];
        foreach ($page as $email) {
            $log    = $logs[$email] ?? null;
            $status = $campStatus === 'sent' ? 'sent' : ($campStatus === 'failed' ? 'failed' : 'queued');
            if ($log !== null && ! empty($log['status'])) {
                $status = (string) $log['status'];
            }
            $opens  = $log !== null ? (int) ($log['open_count'] ?? 0) : 0;
            $clicks = $log !== null ? (int) ($log['click_count'] ?? 0) : 0;
            if ($tracked) {
                $mine   = $events[$email] ?? [];
                $opens  = $mine['open'] ?? 0;
                $clicks = $mine['click'] ?? 0;
                if (isset($mine['bounce'])) {
                    $status = 'bounced';
                } elseif (isset($mine['failed'])) {
                    $status = 'failed';
                } elseif (isset($mine['delivery'])) {
                    $status = 'delivered';
                } elseif (isset($mine['sent'])) {
                    $status = 'sent';
                } elseif ($campStatus === 'sent') {
                    $status = 'skipped'; // on the list but not mailed, e.g. unsubscribed or bounced earlier
                }
            }
            $data[] = [
                'email'        => $email,
                'name'         => (string) ($contacts[$email]['name'] ?? ''),
                'mobile'       => (string) ($contacts[$email]['mobile'] ?? ''),
                'status'       => $status,
                'status_badge' => view('partials/status_badge', ['status' => $status]),
                'opens'        => $opens,
                'clicks'       => $clicks,
            ];
        }

        if ($sortKey !== null) {
            $desc = is_scalar($ord0['dir'] ?? null) && strtolower((string) $ord0['dir']) === 'desc';
            usort($data, static fn (array $a, array $b): int => $desc ? $b[$sortKey] <=> $a[$sortKey] : $a[$sortKey] <=> $b[$sortKey]);
            $data = array_slice($data, $start, $len);
        }

        return $this->response->setJSON([
            'draw'            => $draw,
            'recordsTotal'    => $total,
            'recordsFiltered' => $filtered,
            'data'            => $data,
        ]);
    }

    /**
     * Unique lower-cased recipient emails of an email campaign (stored list, or the contacts of its label).
     *
     * @param array<string, mixed> $campaign
     *
     * @return list<string>
     */
    protected function resolveEmailRecipients(array $campaign): array
    {
        return (new \App\Libraries\ReportService())->emailContactList($campaign);
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return list<array{name:string,condition:string,value:string}>
     */
    protected function parseAttributesFromInput(array $input): array
    {
        $raw = $input['attributes'] ?? $input['attribute_filters'] ?? [];
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw     = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? $row['attribute'] ?? ''));
            $value = trim((string) ($row['value'] ?? ''));
            $condition = strtolower(trim((string) ($row['condition'] ?? 'equals')));
            if ($name === '' || $value === '') {
                continue;
            }
            if (! in_array($condition, ['equals', 'contains', 'starts_with', 'not_equals'], true)) {
                $condition = 'equals';
            }
            $out[] = [
                'name'      => $name,
                'condition' => $condition,
                'value'     => $value,
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $campaign
     *
     * @return array{all: bool, contact_ids: list<int>, tag_ids: list<int>}
     */
    protected function audienceFromCampaignPayload(array $campaign): array
    {
        $payload = is_array($campaign['payload'] ?? null) ? $campaign['payload'] : [];
        if ($payload === [] && ! empty($campaign['payload']) && is_string($campaign['payload'])) {
            $decoded = json_decode($campaign['payload'], true);
            $payload = is_array($decoded) ? $decoded : [];
        }
        $audience = is_array($payload['_audience'] ?? null) ? $payload['_audience'] : [];

        return [
            'all'         => ! empty($audience['all']),
            'contact_ids' => array_values(array_map('intval', $audience['contact_ids'] ?? [])),
            'tag_ids'     => array_values(array_map('intval', $audience['tag_ids'] ?? [])),
            'label_id'    => isset($audience['label_id']) ? (int) $audience['label_id'] : null,
            'label_name'  => (string) ($audience['label_name'] ?? ''),
            'attributes'  => $audience['attributes'] ?? [],
        ];
    }

    /**
     * @param mixed $variables
     *
     * @return list<string>
     */
    protected function normalizeTemplateVariables(mixed $variables, string $body = ''): array
    {
        return array_column(
            \App\Libraries\WhatsAppTemplateVariables::definitionsForTemplate($variables, $body),
            'key'
        );
    }

    protected function ensureEmailScheduledAtColumn(): void
    {
        $db = db_connect();
        if (! $db->tableExists('email_html_campaigns')) {
            return;
        }
        if (! $db->fieldExists('scheduled_at', 'email_html_campaigns')) {
            $db->query('ALTER TABLE email_html_campaigns ADD COLUMN scheduled_at DATETIME NULL');
        }
    }

    /**
     * JSON body only when the request is actually JSON.
     * A normal Send form is form-urlencoded; parsing that as JSON throws.
     *
     * @return array<string, mixed>
     */
    protected function requestJson(): array
    {
        $contentType = strtolower($this->request->getHeaderLine('Content-Type'));
        if (! str_contains($contentType, 'application/json')) {
            return [];
        }

        try {
            $json = $this->request->getJSON(true);

            return is_array($json) ? $json : [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return list<int>|null
     */
    protected function optionalIdList(string $key): ?array
    {
        $json = $this->requestJson();
        $raw  = $this->request->getPost($key)
            ?? (is_array($json) ? ($json[$key] ?? ($json['audience'][$key] ?? null)) : null);
        if ($raw === null || $raw === '') {
            return null;
        }
        if (! is_array($raw)) {
            $raw = explode(',', (string) $raw);
        }

        return array_values(array_filter(array_map('intval', $raw)));
    }

    /**
     * @return array{all: bool, contact_ids: list<int>, tag_ids: list<int>}
     */
    protected function parseAudienceFromRequest(): array
    {
        $json = $this->requestJson();
        $all  = (string) ($this->request->getPost('audience_all')
            ?? (is_array($json) ? ($json['audience_all'] ?? $json['audience']['all_active'] ?? $json['all_active'] ?? '0') : '0'));

        return [
            'all'          => in_array($all, ['1', 'true', 'on', 'yes'], true),
            'contact_ids'  => $this->optionalIdList('contact_ids') ?? [],
            'tag_ids'      => $this->optionalIdList('tag_ids') ?? [],
        ];
    }

    /**
     * One or more audience group (label/tag) ids from a wizard request.
     * Accepts tag_ids (array or CSV) and falls back to a single tag_id/label_id.
     *
     * @param array<string, mixed> $input
     *
     * @return list<int>
     */
    protected function audienceTagIds(array $input): array
    {
        $raw = $input['tag_ids'] ?? null;
        if ($raw === null || $raw === '') {
            $single = (int) ($input['tag_id'] ?? $input['label_id'] ?? 0);

            return $single > 0 ? [$single] : [];
        }
        if (! is_array($raw)) {
            $raw = explode(',', (string) $raw);
        }

        return array_values(array_filter(
            array_unique(array_map('intval', $raw)),
            static fn (int $id): bool => $id > 0
        ));
    }

    /**
     * Comma-joined group names for the audience summary chip.
     *
     * @param list<int> $tagIds
     */
    protected function tagNames(array $tagIds): string
    {
        if ($tagIds === []) {
            return '';
        }
        $rows  = model(TagModel::class)->whereIn('id', $tagIds)->findAll();
        $names = array_filter(array_map(static fn ($r): string => (string) ($r['name'] ?? ''), $rows));

        return implode(', ', $names);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function parsePayloadFromRequest(): ?array
    {
        $payload = $this->request->getPost('payload');
        if (is_string($payload) && $payload !== '') {
            $decoded = json_decode($payload, true);

            return is_array($decoded) ? $decoded : ['text' => $payload];
        }
        if (is_array($payload)) {
            return $payload;
        }

        $text = (string) ($this->request->getPost('message_text') ?? '');

        return $text !== '' ? ['text' => $text] : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function parseVariablesFromRequest(): ?array
    {
        $variables = $this->request->getPost('variables');
        if (is_string($variables) && $variables !== '') {
            $decoded   = json_decode($variables, true);
            $variables = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($variables)) {
            $variables = [];
        }

        $custom = $this->request->getPost('variables_custom');
        if (is_array($custom)) {
            foreach ($custom as $key => $value) {
                $src = $variables[$key] ?? null;
                if ($src === null || $src === '' || $src === 'custom') {
                    $variables[$key] = (string) $value;
                }
            }
        }

        return $variables === [] ? null : $variables;
    }

    /**
     * @param array{all: bool, contact_ids: list<int>, tag_ids: list<int>} $audience
     */
    protected function applyFormAction(int $id, array $audience): ResponseInterface
    {
        $action = (string) ($this->request->getPost('action') ?? 'draft');

        if ($action === 'schedule') {
            $scheduledAt = (string) ($this->request->getPost('scheduled_at') ?? '');
            $ts          = app_local_to_storage($scheduledAt);
            if ($ts === null) {
                return redirect()->to('/campaigns/' . $id)->with('error', 'A valid scheduled_at datetime is required to schedule.');
            }
            // datetime-local is wall time in Settings timezone → store UTC
            service('campaignService')->schedule($id, $scheduledAt);

            return redirect()->to('/campaigns/' . $id)->with('success', 'Campaign scheduled.');
        }

        if ($action === 'send_now') {
            $contactIds = $audience['contact_ids'] !== [] ? $audience['contact_ids'] : null;
            $tagIds     = $audience['tag_ids'] !== [] ? $audience['tag_ids'] : null;
            $result     = service('campaignService')->start($id, $contactIds, $tagIds, $audience['all']);

            return redirect()->to('/campaigns/' . $id)->with(
                'success',
                'Campaign started. Sent ' . (int) ($result['sent'] ?? 0)
                . ' / queued ' . (int) ($result['queued'] ?? 0)
                . (! empty($result['failed']) ? (', failed ' . (int) $result['failed']) : '')
                . '.'
            );
        }

        return redirect()->to('/campaigns/' . $id)->with('success', 'Campaign saved as draft.');
    }

    /**
     * @param array<string, mixed> $campaign
     *
     * @return array<string, mixed>
     */
    protected function hydrateAudienceFields(array $campaign): array
    {
        $payload  = is_array($campaign['payload'] ?? null) ? $campaign['payload'] : [];
        $audience = is_array($payload['_audience'] ?? null) ? $payload['_audience'] : [];

        $campaign['audience_all'] = ! empty($audience['all']);
        $campaign['contact_ids']  = array_map('intval', $audience['contact_ids'] ?? []);
        $campaign['tag_ids']      = array_map('intval', $audience['tag_ids'] ?? []);

        return $campaign;
    }

    /**
     * Resolve a campaign header media URL (often localhost /media/serve/…) to a stored media row.
     *
     * @return array{wa_media_id?: string, mime_type?: string, url?: string}
     */
    protected function resolveCampaignHeaderMedia(string $mediaUrl): array
    {
        $mediaUrl = trim($mediaUrl);
        if ($mediaUrl === '') {
            return [];
        }

        $filename = \App\Libraries\LocalMediaUrl::filenameFromUrl($mediaUrl);

        $model = model(\App\Models\MediaModel::class);
        $row   = null;
        if ($filename !== '') {
            $row = $model->where('filename', $filename)->orderBy('id', 'DESC')->first();
        }
        if ($row === null) {
            $row = $model->where('url', $mediaUrl)->orderBy('id', 'DESC')->first();
        }
        if (! is_array($row)) {
            return [];
        }

        $waId = trim((string) ($row['wa_media_id'] ?? ''));
        if ($waId === '') {
            $path = WRITEPATH . ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) ($row['path'] ?? '')), DIRECTORY_SEPARATOR);
            if (is_file($path)) {
                try {
                    $uploaded = service('whatsApp')->uploadMedia($path, (string) ($row['mime_type'] ?? 'application/octet-stream'));
                    $waId     = trim((string) ($uploaded['id'] ?? $uploaded['media_id'] ?? ''));
                    if ($waId !== '') {
                        $model->update((int) $row['id'], ['wa_media_id' => $waId]);
                    }
                } catch (Throwable $e) {
                    log_message('warning', 'Campaign header media re-upload failed: {msg}', ['msg' => $e->getMessage()]);
                }
            }
        }

        return [
            'wa_media_id' => $waId,
            'mime_type'   => (string) ($row['mime_type'] ?? ''),
            'url'         => (string) ($row['url'] ?? $mediaUrl),
        ];
    }

    protected function isLocalMediaUrl(string $url): bool
    {
        return \App\Libraries\LocalMediaUrl::isLocalHost($url);
    }

    /**
     * Approval-sample URLs from Meta CDN/localhost cannot be relied on at send time.
     * Only stable public HTTPS samples (or empty → force upload) are treated as reusable.
     */
    protected function isReusableTemplateSampleMedia(string $sample): bool
    {
        $sample = trim($sample);
        if ($sample === '' || ! filter_var($sample, FILTER_VALIDATE_URL)) {
            return false;
        }
        if ($this->isLocalMediaUrl($sample)) {
            return false;
        }

        $host = strtolower((string) (parse_url($sample, PHP_URL_HOST) ?: ''));
        if ($host === '') {
            return false;
        }

        // Meta template example handles expire / are not fetchable by External send.
        foreach (['whatsapp.net', 'fbcdn.net', 'facebook.com', 'scontent.'] as $blocked) {
            if (str_contains($host, $blocked)) {
                return false;
            }
        }

        $scheme = strtolower((string) (parse_url($sample, PHP_URL_SCHEME) ?: ''));

        return $scheme === 'https';
    }

    protected function okOrRedirect(string $url, string $message): ResponseInterface
    {
        if ($this->request->isAJAX()) {
            return $this->jsonResponse(true, null, $message);
        }

        return redirect()->to($url)->with('success', $message);
    }

    protected function failOrRedirect(string $message): ResponseInterface
    {
        if ($this->request->isAJAX()) {
            return $this->jsonResponse(false, null, $message, [], 400);
        }

        return redirect()->back()->with('error', $message);
    }
}
