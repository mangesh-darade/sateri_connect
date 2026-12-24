<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\ActivityLogger;
use App\Models\MediaModel;
use App\Models\TemplateModel;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * WhatsApp message templates — list, create/submit via Cheerio, sync, preview, delete.
 */
class Templates extends BaseController
{
    protected string $uploadPath = WRITEPATH . 'uploads/media/';

    public function index(): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('templates.view')) {
            return $denied;
        }

        $channel = strtolower(trim((string) ($this->request->getGet('channel') ?? 'whatsapp')));
        if ($channel === 'email') {
            return $this->emailTemplates();
        }

        $status = (string) ($this->request->getGet('status') ?? '');
        $model  = model(TemplateModel::class);
        $wabaId = trim((string) (service('settingsService')->getMetaConfig()['waba_id'] ?? ''));

        $showDeleted = $this->request->getGet('deleted') === '1' && function_exists('can') && can('templates.delete');
        if ($showDeleted) {
            $model->onlyDeleted();
        }

        if ($status !== '') {
            $model->where('status', $status);
        }
        // Strict: only templates for the active WABA (hide leftover rows from old accounts).
        if ($wabaId !== '' && $model->db->fieldExists('waba_id', 'templates')) {
            $model->where('waba_id', $wabaId);
        }

        $templates = $model->orderBy('name', 'ASC')->findAll();
        $counts    = model(TemplateModel::class)->countByStatus($wabaId !== '' ? $wabaId : null);

        return $this->render('templates/index', [
            'pageTitle'     => 'Templates',
            'templates'     => $templates,
            'filterStatus'  => $status,
            'showDeleted'   => $showDeleted,
            'statusCounts'  => $counts,
            'wabaId'        => $wabaId,
            'phoneNumberId' => (string) (service('settingsService')->getMetaConfig()['phone_number_id'] ?? ''),
            'lastSyncedAt'  => $this->latestSyncedAt($templates),
            'channel'       => 'whatsapp',
        ]);
    }

    public function emailTemplates(): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('templates.view')) {
            return $denied;
        }

        $search = trim((string) ($this->request->getGet('q') ?? ''));
        $status = strtolower(trim((string) ($this->request->getGet('status') ?? '')));

        $model = model(\App\Models\EmailBuilderModel::class);
        if ($search !== '') {
            $model->groupStart()
                ->like('name', $search)
                ->orLike('subject', $search)
            ->groupEnd();
        }
        if ($status !== '' && in_array($status, ['active', 'draft', 'archived'], true)) {
            $model->where('status', $status);
        }

        $templates = $model->orderBy('id', 'DESC')->findAll(100);

        $counts = [
            'total'    => model(\App\Models\EmailBuilderModel::class)->countAllResults(),
            'active'   => model(\App\Models\EmailBuilderModel::class)->where('status', 'active')->countAllResults(),
            'draft'    => model(\App\Models\EmailBuilderModel::class)->where('status', 'draft')->countAllResults(),
            'archived' => model(\App\Models\EmailBuilderModel::class)->where('status', 'archived')->countAllResults(),
        ];

        return $this->render('templates/email_index', [
            'pageTitle'    => 'Email Templates',
            'templates'    => $templates,
            'filterSearch' => $search,
            'filterStatus' => $status,
            'statusCounts' => $counts,
            'canCreate'    => function_exists('can') && can('emails.send'),
            'channel'      => 'email',
        ]);
    }

    /**
     * @param list<array<string, mixed>> $templates
     */
    protected function latestSyncedAt(array $templates): ?string
    {
        $latest = null;
        foreach ($templates as $tpl) {
            $synced = (string) ($tpl['synced_at'] ?? '');
            if ($synced !== '' && ($latest === null || $synced > $latest)) {
                $latest = $synced;
            }
        }

        return $latest;
    }

    /**
     * Send a test template message using tenant WABA credentials only.
     */
    public function sendTest(int $id): ResponseInterface
    {
        if ($denied = $this->requireAnyPermission(['templates.sync', 'chat.send', 'templates.create'])) {
            return $denied;
        }

        $input = $this->request->getJSON(true);
        if (! is_array($input)) {
            $input = $this->request->getPost() ?: [];
        }

        $to = normalize_phone((string) ($input['to'] ?? $input['mobile'] ?? ''));
        if ($to === '') {
            return $this->jsonResponse(false, null, 'Recipient phone number is required.', [], 422);
        }

        $variables = [];
        if (is_array($input['variables'] ?? null)) {
            $variables = $input['variables'];
        } elseif (is_array($input['vars'] ?? null)) {
            $variables = $input['vars'];
        }

        try {
            service('whatsAppConsent')->assertTestRecipientAllowed($to);

            $guard = new \App\Libraries\WhatsAppTemplateSendGuard();
            $guard->assertPhoneNumberId(isset($input['phone_number_id']) ? (string) $input['phone_number_id'] : null);
            $guard->assertWabaId(isset($input['waba_id']) ? (string) $input['waba_id'] : null);

            $tpl = $guard->resolveApprovedTemplate($id, null, null);
            $components = $guard->buildBodyComponents($tpl, $variables);

            // Optional header media from request
            if (is_array($input['components'] ?? null) && $input['components'] !== []) {
                $components = array_merge($input['components'], $components);
            }

            $api = service('whatsApp');
            $result = $api->sendTemplate(
                $to,
                (string) $tpl['name'],
                (string) ($tpl['language'] ?? 'en_US'),
                $components
            );

            (new ActivityLogger())->log('send_test', 'templates', 'Sent test template ' . $tpl['name'], [
                'template_id' => $tpl['meta_id'] ?? null,
                'to'          => $to,
            ]);

            return $this->jsonResponse(true, [
                'wa_message_id' => $result['messages'][0]['id'] ?? null,
                'template'      => [
                    'id'       => (int) $tpl['id'],
                    'name'     => $tpl['name'],
                    'language' => $tpl['language'] ?? '',
                    'status'   => $tpl['status'] ?? '',
                ],
            ], 'Test template sent.');
        } catch (Throwable $e) {
            $code = (int) $e->getCode();
            $status = $code >= 400 && $code < 600 ? $code : 500;

            return $this->jsonResponse(false, null, $e->getMessage(), [], $status);
        }
    }

    public function sync(): ResponseInterface
    {
        if ($denied = $this->requirePermission('templates.sync')) {
            return $denied;
        }

        try {
            $result = (new \App\Libraries\TemplateSyncService())->sync();
            $provider = $result['provider'] ?? service('settingsService')->getWhatsAppProvider();
            $synced = (int) ($result['synced'] ?? 0);
            $disabled = (int) ($result['disabled'] ?? 0);
            $msg = "Synced {$synced} template(s) from {$provider}.";
            if ($disabled > 0) {
                $msg .= " Disabled {$disabled} not returned by provider.";
            }
            if (! empty($result['hello_world']['exists'])) {
                $hw = $result['hello_world']['template'] ?? [];
                $msg .= ' hello_world is present on this WABA (' . ($hw['status'] ?? '') . ').';
            } else {
                $msg .= ' hello_world is NOT available on this WABA (Meta API Setup sample is not a production template).';
            }

            (new ActivityLogger())->log('sync', 'templates', $msg, [
                'waba_id'        => $result['waba_id'] ?? null,
                'status_counts'  => $result['status_counts'] ?? null,
                'last_synced_at' => $result['last_synced_at'] ?? null,
            ]);

            if ($this->request->isAJAX()) {
                return $this->jsonResponse(true, $result, $msg);
            }

            return redirect()->to('/templates')->with('success', $msg);
        } catch (Throwable $e) {
            log_message('error', 'Template sync failed: {msg}', ['msg' => $e->getMessage()]);
            $code = (int) $e->getCode();
            $status = $code >= 400 && $code < 600 ? $code : 500;

            if ($this->request->isAJAX()) {
                return $this->jsonResponse(false, null, $e->getMessage(), [], $status);
            }

            return redirect()->to('/templates')->with('error', $e->getMessage());
        }
    }

    /**
     * Re-submits approved templates that belong to an old WABA to the current WABA.
     * Meta reviews them again, so they stay PENDING until approved.
     */
    public function migrateOld(): ResponseInterface
    {
        if ($denied = $this->requirePermission('templates.create')) {
            return $denied;
        }

        $isMeta = service('settingsService')->getWhatsAppProvider() === \App\Libraries\SettingsService::PROVIDER_META;
        $wabaId = trim((string) (service('settingsService')->getMetaConfig()['waba_id'] ?? ''));
        if ($isMeta && $wabaId === '') {
            return $this->jsonResponse(false, null, 'Connect the new WhatsApp account first.', [], 422);
        }

        set_time_limit(300);

        $model     = model(TemplateModel::class);
        $startedAt = date('Y-m-d H:i:s');

        try {
            // Adopt templates that already exist on the new account, so only real leftovers are re-submitted.
            (new \App\Libraries\TemplateSyncService())->sync();
        } catch (Throwable $e) {
            log_message('error', 'Template migrate: sync failed: {msg}', ['msg' => $e->getMessage()]);

            return $this->jsonResponse(false, null, 'Could not read templates from the new account. Try again.', [], 502);
        }

        if ($isMeta) {
            $rows = $model->groupStart()
                ->where('waba_id IS NULL')
                ->orWhere('waba_id !=', $wabaId)
                ->groupEnd()
                ->where('status', 'APPROVED')
                ->findAll();
        } else {
            // External: the sync stamps every template the account returned. Templates it did not touch
            // (still approved, or disabled by an earlier sync) are not on this account. A failed move
            // keeps its error in rejected_reason, so it is not tried again on every click.
            $rows = $model->whereIn('status', ['APPROVED', 'DISABLED'])
                ->groupStart()
                ->where('rejected_reason IS NULL')
                ->orWhereIn('rejected_reason', ['', 'NONE'])
                ->groupEnd()
                ->groupStart()
                ->where('synced_at IS NULL')
                ->orWhere('synced_at <', $startedAt)
                ->groupEnd()
                ->findAll();
        }

        // Small batches keep one request under the web server timeout; click again for the rest.
        $left = max(0, count($rows) - 15);
        $rows = array_slice($rows, 0, 15);

        $api       = service('whatsApp');
        $submitted = 0;
        $failed    = [];

        foreach ($rows as $row) {
            $payload = $row['raw_payload'] ?? [];
            if (is_string($payload)) {
                $payload = json_decode($payload, true);
            }
            $components = is_array($payload) ? ($payload['components'] ?? []) : [];
            if (! is_array($components) || $components === []) {
                $failed[] = $row['name'] . ': no saved content';
                continue;
            }

            try {
                $response     = $api->createTemplate([
                    'name'                  => $row['name'],
                    'language'              => $row['language'],
                    'category'              => $row['category'],
                    'components'            => $components,
                ]);
                $responseData = is_array($response['data'] ?? null) ? $response['data'] : $response;
                $metaId       = (string) ($responseData['id'] ?? '');
                $status       = strtoupper((string) ($responseData['status'] ?? 'PENDING'));

                $model->update((int) $row['id'], [
                    'waba_id'         => $wabaId !== '' ? $wabaId : null,
                    'meta_id'         => $metaId !== '' ? $metaId : null,
                    'category'        => \App\Libraries\MetaCloudAPI::createdCategory($response, (string) $row['category']),
                    'status'          => $status !== '' ? $status : 'PENDING',
                    'rejected_reason' => null,
                    'synced_at'       => date('Y-m-d H:i:s'),
                ]);
                $submitted++;
            } catch (Throwable $e) {
                log_message('error', 'Template migrate failed for {name}: {msg}', ['name' => $row['name'], 'msg' => $e->getMessage()]);
                $reason   = \App\Libraries\MetaApiErrorMapper::humanize($e->getMessage(), (int) $e->getCode());
                $failed[] = $row['name'] . ': ' . $reason;
                // Out of the queue, so the next click moves on to the other templates.
                $model->update((int) $row['id'], ['status' => 'DISABLED', 'rejected_reason' => mb_substr($reason, 0, 250)]);
            }
        }

        (new ActivityLogger())->log('create', 'templates', "Moved {$submitted} old template(s) to the new account", [
            'waba_id' => $wabaId,
            'failed'  => count($failed),
        ]);

        $target  = $isMeta ? 'Meta' : 'the connected External account';
        $message = "Submitted {$submitted} template(s) to {$target} for approval.";
        if ($rows === [] && $left === 0) {
            $message = 'Nothing new to move.';
            $stuck   = $model->where('status', 'DISABLED')->countAllResults();
            if ($stuck > 0) {
                $message .= " {$stuck} disabled template(s) were rejected or failed to move earlier: open one to see the reason.";
            }
        }
        if ($failed !== []) {
            $message .= ' Failed: ' . count($failed) . ' (' . implode('; ', array_slice($failed, 0, 5)) . ').';
        }

        if ($left > 0) {
            $message .= " {$left} more left: click the button again.";
        }

        return $this->jsonResponse(true, ['submitted' => $submitted, 'failed' => count($failed), 'left' => $left], $message);
    }

    public function show(int $id): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('templates.view')) {
            return $denied;
        }

        $template = model(TemplateModel::class)->find($id);
        if ($template === null) {
            return redirect()->to('/templates')->with('error', 'Template not found.');
        }

        return $this->render('templates/show', [
            'pageTitle' => 'Template: ' . $template['name'],
            'template'  => $template,
        ]);
    }

    public function create(): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('templates.create')) {
            return $denied;
        }

        $prefillButtons = [];
        $from           = (int) $this->request->getGet('from');
        if ($from > 0) {
            $source = model(TemplateModel::class)->find($from);
            if ($source === null) {
                return redirect()->to('/templates')->with('error', 'Template not found.');
            }
            if (($source['template_type'] ?? '') === 'carousel') {
                return redirect()->to('/templates/' . $from)->with('error', 'Carousel templates cannot be edited here. Create a new one.');
            }

            $headerType = strtolower((string) ($source['header_type'] ?? ''));
            session()->setFlashdata('_ci_old_input', ['post' => [
                'name'          => (string) $source['name'],
                'category'      => strtoupper((string) ($source['category'] ?? 'MARKETING')),
                'template_type' => 'default',
                'language'      => (string) ($source['language'] ?? 'en'),
                'header_type'   => in_array($headerType, ['text', 'image', 'video', 'document'], true) ? $headerType : 'none',
                'header'        => $headerType === 'text' ? (string) ($source['header_content'] ?? '') : '',
                'body'          => (string) ($source['body'] ?? ''),
                'footer'        => (string) ($source['footer'] ?? ''),
            ]]);

            $payload = $source['raw_payload'] ?? [];
            if (is_string($payload)) {
                $payload = json_decode($payload, true);
            }
            foreach ((is_array($payload) ? ($payload['components'] ?? []) : []) as $component) {
                if (strtoupper((string) ($component['type'] ?? '')) !== 'BUTTONS') {
                    continue;
                }
                foreach ((array) ($component['buttons'] ?? []) as $button) {
                    $type = strtoupper((string) ($button['type'] ?? ''));
                    if ($type === 'URL') {
                        $kind = 'url';
                    } elseif ($type === 'PHONE_NUMBER') {
                        $kind = 'phone_number';
                    } elseif ($type === 'QUICK_REPLY') {
                        $kind = 'quick_reply';
                    } else {
                        continue;
                    }
                    $prefillButtons[] = [
                        'type'         => $kind,
                        'text'         => (string) ($button['text'] ?? ''),
                        'url'          => (string) ($button['url'] ?? ''),
                        'url_example'  => '',
                        'phone_number' => (string) ($button['phone_number'] ?? ''),
                    ];
                }
            }
        }

        $html = $this->render('templates/create', [
            'pageTitle'      => 'Create Template',
            'prefillButtons' => $prefillButtons,
            'editingFrom'    => $from,
        ]);
        // The copied values were only for this page: do not let them fill the next form that reads old().
        if ($from > 0) {
            session()->remove('_ci_old_input');
        }

        return $html;
    }

    public function store(): ResponseInterface
    {
        if ($denied = $this->requirePermission('templates.create')) {
            return $denied;
        }

        $input = $this->normalizeTemplateInput();
        if ($input['error'] !== null) {
            return $this->templateCreateErrorResponse($input['error']);
        }

        try {
            $components = $this->buildSubmitComponents($input);
            $api        = service('whatsApp');
            $response   = $api->createTemplate([
                'name'                  => $input['name'],
                'language'              => $input['language'],
                'category'              => $input['category'],
                'components'            => $components,
            ]);

            $responseData = is_array($response['data'] ?? null) ? $response['data'] : $response;
            $metaId = (string) ($responseData['id'] ?? '');
            $status = strtoupper((string) ($responseData['status'] ?? $response['status'] ?? 'PENDING'));
            $category = \App\Libraries\MetaCloudAPI::createdCategory($response, (string) $input['category']);
            $parsed = $this->parseComponents($components);
            $storedPayload = is_array($responseData) ? $responseData : [];
            $storedPayload['name'] = $input['name'];
            $storedPayload['language'] = $input['language'];
            $storedPayload['category'] = $category;
            $storedPayload['components'] = $components;
            $wabaId = trim((string) (service('settingsService')->getMetaConfig()['waba_id'] ?? ''));

            // Editing a rejected/disabled template: the old row with this name is replaced by the new one.
            $templateModel = model(TemplateModel::class);
            $replaced      = $templateModel->where('name', $input['name'])
                ->where('language', $input['language'])
                ->whereIn('status', ['REJECTED', 'DISABLED'])
                ->findAll();
            foreach ($replaced as $oldRow) {
                $templateModel->softDelete((int) $oldRow['id']);
            }

            model(TemplateModel::class)->insert([
                'waba_id'        => $wabaId !== '' ? $wabaId : null,
                'meta_id'        => $metaId !== '' ? $metaId : null,
                'name'           => $input['name'],
                'language'       => $input['language'],
                'category'       => $category,
                'template_type'  => $input['template_type'],
                'status'         => $status !== '' ? $status : 'PENDING',
                'header_type'    => $parsed['header_type'],
                'header_content' => $parsed['header_content'],
                'body'           => $parsed['body'],
                'footer'         => $parsed['footer'],
                'buttons'        => $parsed['buttons'],
                'variables'      => $parsed['variables'],
                'raw_payload'    => $storedPayload,
                'synced_at'      => date('Y-m-d H:i:s'),
            ]);

            (new ActivityLogger())->log('create', 'templates', "Submitted template {$input['name']}", [
                'meta_id' => $metaId,
                'status'  => $status,
                'waba_id' => $wabaId,
            ]);

            $message = "Template \"{$input['name']}\" submitted ({$status}). Sync again after Meta approves it.";
            if ($this->request->isAJAX()) {
                return $this->jsonResponse(true, [
                    'redirect' => site_url('templates'),
                    'status'   => $status,
                    'name'     => $input['name'],
                ], $message);
            }

            return redirect()->to('/templates')->with('success', $message);
        } catch (Throwable $e) {
            log_message('error', 'Template create failed: {msg}', ['msg' => $e->getMessage()]);

            return $this->templateCreateErrorResponse($e->getMessage());
        }
    }

    public function delete(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('templates.delete')) {
            return $denied;
        }

        $model    = model(TemplateModel::class);
        $template = $model->find($id);
        if ($template === null) {
            return redirect()->to('/templates')->with('error', 'Template not found.');
        }

        $usage = $model->usageOf($template);
        if ($usage !== []) {
            return redirect()->to('/templates/' . $id)->with('error', 'This template is in use and cannot be deleted: ' . implode(', ', $usage) . '.');
        }

        try {
            $api = service('whatsApp');
            $api->deleteTemplate(
                (string) $template['name'],
                ! empty($template['meta_id']) ? (string) $template['meta_id'] : null
            );
        } catch (Throwable $e) {
            // Still allow local delete if Cheerio already removed it.
            log_message('warning', 'External template delete: {msg}', ['msg' => $e->getMessage()]);
        }

        $model->softDelete($id);
        (new ActivityLogger())->log('delete', 'templates', 'Deleted template ' . ($template['name'] ?? $id));

        return redirect()->to('/templates')->with('success', 'Template deleted.');
    }

    /** Grid view: delete the ticked templates (soft delete, the names can be used again). */
    public function bulkDelete(): ResponseInterface
    {
        if ($denied = $this->requirePermission('templates.delete')) {
            return $denied;
        }

        $ids = $this->request->getPost('ids');
        if (! is_array($ids)) {
            $ids = [];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return $this->jsonResponse(false, null, 'Select at least one template.', [], 422);
        }
        if (count($ids) > 50) {
            return $this->jsonResponse(false, null, 'Select at most 50 templates at a time.', [], 422);
        }

        set_time_limit(120);
        $model   = model(TemplateModel::class);
        $api     = service('whatsApp');
        $deleted = 0;

        $inUse = [];
        foreach ($ids as $id) {
            $template = $model->find($id);
            if ($template === null) {
                continue;
            }

            $usage = $model->usageOf($template);
            if ($usage !== []) {
                $inUse[] = $template['name'] . ' (' . $usage[0] . ')';
                continue;
            }

            try {
                $api->deleteTemplate(
                    (string) $template['name'],
                    ! empty($template['meta_id']) ? (string) $template['meta_id'] : null
                );
            } catch (Throwable $e) {
                // Same as a single delete: still remove it here if the provider already dropped it.
                log_message('warning', 'Template bulk delete: {msg}', ['msg' => $e->getMessage()]);
            }

            if ($model->softDelete($id)) {
                $deleted++;
                (new ActivityLogger())->log('delete', 'templates', 'Deleted template ' . ($template['name'] ?? $id));
            }
        }

        $message = "Deleted {$deleted} template(s).";
        if ($inUse !== []) {
            $message .= ' Not deleted, still in use: ' . implode('; ', array_slice($inUse, 0, 5)) . (count($inUse) > 5 ? '…' : '') . '.';
        }

        return $this->jsonResponse(true, ['count' => $deleted], $message);
    }

    /** Deleted templates view: bring the ticked templates back. */
    public function bulkRestore(): ResponseInterface
    {
        if ($denied = $this->requirePermission('templates.delete')) {
            return $denied;
        }

        $ids = $this->request->getPost('ids');
        if (! is_array($ids)) {
            $ids = [];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return $this->jsonResponse(false, null, 'Select at least one template.', [], 422);
        }
        if (count($ids) > 50) {
            return $this->jsonResponse(false, null, 'Select at most 50 templates at a time.', [], 422);
        }

        $model    = model(TemplateModel::class);
        $restored = 0;
        $skipped  = [];

        foreach ($ids as $id) {
            $template = $model->onlyDeleted()->find($id);
            if ($template === null) {
                continue;
            }

            try {
                if ($model->restoreTemplate($id)) {
                    $restored++;
                    (new ActivityLogger())->log('update', 'templates', 'Restored template ' . ($template['name'] ?? $id));
                } else {
                    $skipped[] = (string) $template['name'];
                }
            } catch (Throwable $e) {
                return $this->jsonResponse(false, ['count' => $restored], 'Could not restore templates. Please try again.', [], 500);
            }
        }

        $message = "Restored {$restored} template(s).";
        if ($skipped !== []) {
            $message .= ' Not restored (a template with the same name already exists): ' . implode(', ', array_slice($skipped, 0, 5)) . '.';
        }

        return $this->jsonResponse(true, ['count' => $restored], $message);
    }

    public function preview(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('templates.view')) {
            return $denied;
        }

        $template = model(TemplateModel::class)->find($id);
        if ($template === null) {
            return $this->jsonResponse(false, null, 'Template not found.', [], 404);
        }

        $vars = $this->request->getGet('vars') ?? $this->request->getJSON(true)['vars'] ?? [];
        if (is_string($vars)) {
            $decoded = json_decode($vars, true);
            $vars = is_array($decoded) ? $decoded : [];
        }

        $body = (string) ($template['body'] ?? '');
        $i    = 1;
        foreach ((array) $vars as $value) {
            $body = str_replace('{{' . $i . '}}', (string) $value, $body);
            $i++;
        }

        $variableDefinitions = \App\Libraries\WhatsAppTemplateVariables::definitionsForTemplate(
            $template['variables'] ?? null,
            (string) ($template['body'] ?? ''),
            $template['raw_payload'] ?? null
        );
        foreach ($variableDefinitions as &$definition) {
            $definition['label'] = \App\Libraries\WhatsAppTemplateVariables::labelFor($definition);
        }
        unset($definition);
        $variables = array_column($variableDefinitions, 'key');

        return $this->jsonResponse(true, [
            'id'           => (int) $template['id'],
            'name'         => $template['name'],
            'language'     => $template['language'],
            'header'       => $template['header_content'],
            'header_type'  => $template['header_type'] ?? null,
            'needs_header_upload' => $this->templateNeedsHeaderUpload($template),
            'body'         => $body,
            'body_raw'     => $template['body'] ?? '',
            'footer'       => $template['footer'],
            'buttons'      => $template['buttons'],
            'status'       => $template['status'],
            'sendable'     => strtoupper((string) ($template['status'] ?? '')) === 'APPROVED',
            'variables'    => $variables,
            'variable_definitions' => $variableDefinitions,
        ]);
    }

    /**
     * IMAGE/VIDEO/DOCUMENT headers need a real send-time media file when the
     * stored sample is a Meta CDN / localhost URL (not fetchable by WhatsApp).
     *
     * @param array<string, mixed> $template
     */
    protected function templateNeedsHeaderUpload(array $template): bool
    {
        $headerType = strtolower(trim((string) ($template['header_type'] ?? '')));
        if (! in_array($headerType, ['image', 'video', 'document'], true)) {
            return false;
        }

        $sample = trim((string) ($template['header_content'] ?? ''));
        if ($sample === '') {
            return true;
        }

        $host = strtolower((string) (parse_url($sample, PHP_URL_HOST) ?: ''));
        if (
            $host === ''
            || $host === 'localhost'
            || $host === '127.0.0.1'
            || str_ends_with($host, '.local')
            || str_contains($host, 'whatsapp.net')
            || str_contains($host, 'fbcdn.net')
            || str_contains($host, 'facebook.com')
            || str_contains($host, 'scontent.')
        ) {
            return true;
        }

        return false;
    }

    public function uploadHeaderMedia(): ResponseInterface
    {
        // Chat agents send media headers without templates.create.
        if ($denied = $this->requireAnyPermission(['templates.create', 'chat.send'])) {
            return $denied;
        }

        $file = $this->request->getFile('file') ?? $this->request->getFile('media');
        if ($file === null || ! $file->isValid()) {
            return $this->jsonResponse(false, null, 'No valid media file uploaded.', [], 422);
        }

        $mime = (string) $file->getMimeType();
        // WhatsApp accepts only JPG/PNG as an image header; a WEBP or GIF sample is refused as "missing sample".
        if (in_array($mime, ['image/webp', 'image/gif'], true)) {
            return $this->jsonResponse(false, null, 'WhatsApp header images must be JPG or PNG. Save this image as JPG or PNG and upload it again.', [], 422);
        }

        $allowed = [
            'image/jpeg', 'image/png',
            'application/pdf',
            'video/mp4', 'video/3gpp',
        ];
        if (! in_array($mime, $allowed, true)) {
            return $this->jsonResponse(false, null, 'Unsupported file type for template header: ' . $mime, [], 422);
        }

        if ($file->getSize() > 16 * 1024 * 1024) {
            return $this->jsonResponse(false, null, 'File exceeds 16MB limit.', [], 422);
        }

        if (! is_dir($this->uploadPath)) {
            mkdir($this->uploadPath, 0755, true);
        }

        $newName = $file->getRandomName();
        try {
            $file->move($this->uploadPath, $newName);
        } catch (Throwable $e) {
            return $this->jsonResponse(false, null, 'Upload failed: ' . $e->getMessage(), [], 500);
        }

        $fullPath  = $this->uploadPath . $newName;
        $publicUrl = site_url('media/serve/' . $newName);
        $waMediaId = '';
        $providerUploadError = '';

        try {
            $uploaded = service('whatsApp')->uploadMedia($fullPath, $mime);
            $waMediaId = trim((string) ($uploaded['id'] ?? $uploaded['media_id'] ?? ''));
        } catch (Throwable $e) {
            $providerUploadError = $e->getMessage();
            log_message('warning', 'Template header media provider upload failed: {msg}', ['msg' => $providerUploadError]);
        }

        $id = model(MediaModel::class)->insert([
            'filename'      => $newName,
            'original_name' => $file->getClientName(),
            'mime_type'     => $mime,
            'size'          => $file->getSize(),
            'path'          => 'uploads/media/' . $newName,
            'wa_media_id'   => $waMediaId !== '' ? $waMediaId : null,
            'url'           => $publicUrl,
            'uploaded_by'   => $this->userId(),
        ]);

        if (! $id) {
            return $this->jsonResponse(false, null, 'Failed to save uploaded media.', [], 500);
        }

        // Meta (and local serve URLs) cannot use localhost links at send time — require a provider media ID.
        $provider = strtolower((string) service('settingsService')->getWhatsAppProvider());
        if ($waMediaId === '' && ($provider === 'meta' || \App\Libraries\LocalMediaUrl::isLocalHost($publicUrl))) {
            return $this->jsonResponse(
                false,
                [
                    'id'          => (int) $id,
                    'url'         => $publicUrl,
                    'preview_url' => $publicUrl,
                    'filename'    => $file->getClientName(),
                ],
                $providerUploadError !== ''
                    ? ('Media saved locally, but WhatsApp upload failed: ' . $providerUploadError)
                    : 'Media saved locally, but WhatsApp did not return a media ID. Check Meta Phone Number ID / Access Token, then upload again.',
                [],
                422
            );
        }

        return $this->jsonResponse(true, [
            'id'          => (int) $id,
            'url'         => $publicUrl,
            'mime_type'   => $mime,
            // Prefer public HTTPS URL for template samples; media IDs fail on Cheerio create.
            'source'      => $this->resolveUploadedTemplateSource($waMediaId, $publicUrl),
            'preview_url' => $publicUrl,
            'wa_media_id' => $waMediaId !== '' ? $waMediaId : null,
            'filename'    => $file->getClientName(),
        ], 'Header media uploaded.');
    }

    protected function resolveUploadedTemplateSource(string $waMediaId, string $publicUrl): string
    {
        if ($publicUrl !== ''
            && preg_match('#^https?://#i', $publicUrl)
            && ! preg_match('#^https?://(localhost|127\.0\.0\.1)(:|/|$)#i', $publicUrl)
        ) {
            return $publicUrl;
        }

        return $waMediaId !== '' ? $waMediaId : $publicUrl;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return list<array<string, mixed>>
     */
    protected function buildSubmitComponents(array $input): array
    {
        $templateType = (string) ($input['template_type'] ?? 'default');
        $body         = (string) ($input['body'] ?? '');
        $examplesCsv  = (string) ($input['body_examples'] ?? '');

        if (($input['category'] ?? '') === 'AUTHENTICATION') {
            return [
                ['type' => 'BODY', 'add_security_recommendation' => (bool) ($input['otp_security'] ?? true)],
                ['type' => 'FOOTER', 'code_expiration_minutes' => (int) ($input['otp_expiry'] ?? 10)],
                ['type' => 'BUTTONS', 'buttons' => [['type' => 'OTP', 'otp_type' => 'COPY_CODE', 'text' => (string) ($input['otp_button_text'] ?? 'Copy code')]]],
            ];
        }

        $bodyComponent = [
            'type' => 'BODY',
            'text' => $body,
        ];
        $bodyVars = $this->extractPlaceholders($body);
        if ($bodyVars !== []) {
            $exampleValues = array_values(array_filter(array_map('trim', explode(',', $examplesCsv)), static fn ($v) => $v !== ''));
            if (count($exampleValues) < count($bodyVars)) {
                foreach ($bodyVars as $idx => $num) {
                    if (! isset($exampleValues[$idx])) {
                        $exampleValues[$idx] = 'Sample' . $num;
                    }
                }
            }
            $bodyComponent['example'] = [
                'body_text' => [array_slice($exampleValues, 0, count($bodyVars))],
            ];
        }

        if ($templateType === 'carousel') {
            return [
                $bodyComponent,
                [
                    'type'  => 'CAROUSEL',
                    'cards' => $this->buildCarouselCards(is_array($input['carousel_cards'] ?? null) ? $input['carousel_cards'] : []),
                ],
            ];
        }

        $components = [];
        $headerType = (string) ($input['header_type'] ?? 'none');
        $header     = (string) ($input['header'] ?? '');
        // Uploaded samples sit behind a login (/media/serve); the provider needs a link it can fetch.
        $headerMediaSource = \App\Libraries\LocalMediaUrl::signedSampleUrl((string) ($input['header_media_source'] ?? ''));
        $headerMediaPreviewUrl = \App\Libraries\LocalMediaUrl::signedSampleUrl((string) ($input['header_media_preview_url'] ?? ''));
        $footer = (string) ($input['footer'] ?? '');

        if ($headerType === 'text' && $header !== '') {
            $headerComponent = [
                'type'   => 'HEADER',
                'format' => 'TEXT',
                'text'   => $header,
            ];
            $headerVars = $this->extractPlaceholders($header);
            if ($headerVars !== []) {
                $headerComponent['example'] = [
                    'header_text' => array_map(static fn ($n) => 'Sample' . $n, $headerVars),
                ];
            }
            $components[] = $headerComponent;
        } elseif (in_array($headerType, ['image', 'video', 'document'], true) && $headerMediaSource !== '') {
            $handle = $this->resolveTemplateMediaHandle($headerMediaSource, $headerMediaPreviewUrl);
            $components[] = [
                'type'    => 'HEADER',
                'format'  => strtoupper($headerType),
                'example' => [
                    'header_handle' => [$handle],
                    'header_url'    => $headerMediaPreviewUrl !== '' ? $headerMediaPreviewUrl : $handle,
                    'link'          => $headerMediaPreviewUrl !== '' ? $headerMediaPreviewUrl : $handle,
                ],
            ];
        }

        $components[] = $bodyComponent;

        if ($footer !== '') {
            $components[] = [
                'type' => 'FOOTER',
                'text' => $footer,
            ];
        }

        $buttons = $this->buildButtonsFromInput(is_array($input['template_buttons'] ?? null) ? $input['template_buttons'] : []);
        if ($buttons !== []) {
            $components[] = [
                'type'    => 'BUTTONS',
                'buttons' => $buttons,
            ];
        }

        return $components;
    }

    /**
     * @param list<array<string, mixed>> $cards
     *
     * @return list<array<string, mixed>>
     */
    protected function buildCarouselCards(array $cards): array
    {
        $out = [];

        foreach ($cards as $card) {
            if (! is_array($card)) {
                continue;
            }

            $mediaType = strtolower(trim((string) ($card['media_type'] ?? 'image')));
            $mediaSource = \App\Libraries\LocalMediaUrl::signedSampleUrl(trim((string) ($card['media_source'] ?? '')));
            $mediaPreview = \App\Libraries\LocalMediaUrl::signedSampleUrl(trim((string) ($card['media_preview_url'] ?? $mediaSource)));
            $cardBody = trim((string) ($card['body'] ?? ''));
            $handle = $this->resolveTemplateMediaHandle($mediaSource, $mediaPreview);

            $cardComponents = [[
                'type'    => 'HEADER',
                'format'  => strtoupper($mediaType),
                'example' => [
                    'header_handle' => [$handle],
                    'header_url'    => $mediaPreview !== '' ? $mediaPreview : $handle,
                    'link'          => $mediaPreview !== '' ? $mediaPreview : $handle,
                ],
            ]];

            if ($cardBody !== '') {
                $cardBodyComponent = [
                    'type' => 'BODY',
                    'text' => $cardBody,
                ];
                $cardVars = $this->extractPlaceholders($cardBody);
                if ($cardVars !== []) {
                    $examples = array_values(array_filter(array_map('trim', explode(',', (string) ($card['body_examples'] ?? ''))), static fn ($v) => $v !== ''));
                    foreach ($cardVars as $idx => $num) {
                        if (! isset($examples[$idx])) {
                            $examples[$idx] = 'Sample' . $num;
                        }
                    }
                    $cardBodyComponent['example'] = [
                        'body_text' => [array_slice($examples, 0, count($cardVars))],
                    ];
                }
                $cardComponents[] = $cardBodyComponent;
            }

            $buttons = $this->buildCtaButtons(
                strtolower(trim((string) ($card['cta_type'] ?? ''))),
                trim((string) ($card['cta_button_text'] ?? '')),
                trim((string) ($card['cta_url'] ?? '')),
                trim((string) ($card['cta_url_example'] ?? '')),
                trim((string) ($card['cta_phone_number'] ?? ''))
            );
            if ($buttons !== []) {
                $cardComponents[] = [
                    'type'    => 'BUTTONS',
                    'buttons' => $buttons,
                ];
            }

            $out[] = ['components' => $cardComponents];
        }

        return $out;
    }

    /**
     * Build Meta/Cheerio BUTTONS payload from the multi-button create form.
     *
     * @param list<array<string, mixed>> $items
     *
     * @return list<array<string, mixed>>
     */
    protected function buildButtonsFromInput(array $items): array
    {
        $buttons = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $type = strtolower(trim((string) ($item['type'] ?? '')));
            $text = trim((string) ($item['text'] ?? ''));
            if ($type === '' || $text === '') {
                continue;
            }

            if ($type === 'quick_reply') {
                $buttons[] = [
                    'type' => 'QUICK_REPLY',
                    'text' => $text,
                ];
                continue;
            }

            $built = $this->buildCtaButtons(
                $type,
                $text,
                trim((string) ($item['url'] ?? '')),
                trim((string) ($item['url_example'] ?? '')),
                trim((string) ($item['phone_number'] ?? ''))
            );
            if ($built !== []) {
                $buttons[] = $built[0];
            }
        }

        return $buttons;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function buildCtaButtons(
        string $ctaType,
        string $ctaButtonText,
        string $ctaUrl,
        string $ctaUrlExample,
        string $ctaPhoneNumber
    ): array {
        if ($ctaType === '' || $ctaButtonText === '') {
            return [];
        }

        if ($ctaType === 'quick_reply') {
            return [[
                'type' => 'QUICK_REPLY',
                'text' => $ctaButtonText,
            ]];
        }

        if ($ctaType === 'url') {
            $button = [
                'type' => 'URL',
                'text' => $ctaButtonText,
                'url'  => $ctaUrl,
            ];
            if ($ctaUrlExample !== '') {
                $button['example'] = [$ctaUrlExample];
            }

            return [$button];
        }

        if ($ctaType === 'phone_number') {
            return [[
                'type'         => 'PHONE_NUMBER',
                'text'         => $ctaButtonText,
                'phone_number' => $ctaPhoneNumber,
            ]];
        }

        return [];
    }

    /**
     * @return array{
     *     error: ?string,
     *     name: string,
     *     language: string,
     *     category: string,
     *     template_type: string,
     *     header_type: string,
     *     header: string,
     *     header_media_source: string,
     *     header_media_preview_url: string,
     *     body: string,
     *     footer: string,
     *     body_examples: string,
     *     template_buttons: list<array<string, mixed>>,
     *     carousel_cards: list<array<string, mixed>>
     * }
     */
    protected function normalizeTemplateInput(): array
    {
        $name         = strtolower(trim((string) $this->request->getPost('name')));
        $language     = trim((string) ($this->request->getPost('language') ?: 'en_US'));
        $category     = strtoupper(trim((string) ($this->request->getPost('category') ?? '')));
        $templateType = strtolower(trim((string) ($this->request->getPost('template_type') ?: 'default')));
        $headerType   = strtolower(trim((string) ($this->request->getPost('header_type') ?: 'text')));
        $header       = trim((string) $this->request->getPost('header'));
        $headerMediaSource = trim((string) $this->request->getPost('header_media_source'));
        $headerMediaPreviewUrl = trim((string) $this->request->getPost('header_media_preview_url'));
        $body         = trim((string) $this->request->getPost('body'));
        $footer       = trim((string) $this->request->getPost('footer'));
        $examples     = trim((string) $this->request->getPost('body_examples'));
        $templateButtons = $this->parseTemplateButtonsInput($this->request->getPost('template_buttons'));
        $carouselCards = $this->parseCarouselCardsInput($this->request->getPost('carousel_cards'));

        // Backward compatibility for older single-CTA posts.
        if ($templateButtons === []) {
            $legacyType = strtolower(trim((string) $this->request->getPost('cta_type')));
            $legacyText = trim((string) $this->request->getPost('cta_button_text'));
            if ($legacyType !== '' && $legacyText !== '') {
                $templateButtons[] = [
                    'type'         => $legacyType,
                    'text'         => $legacyText,
                    'url'          => trim((string) $this->request->getPost('cta_url')),
                    'url_example'  => trim((string) $this->request->getPost('cta_url_example')),
                    'phone_number' => trim((string) $this->request->getPost('cta_phone_number')),
                ];
            }
        }

        // Authentication templates have no body of their own: WhatsApp writes the text, we only send the options.
        if ($category === 'AUTHENTICATION') {
            return $this->normalizeAuthenticationInput($name, $language, $templateType);
        }

        if ($name === '' || $body === '') {
            return $this->invalidTemplateInput('Name and body are required.');
        }

        if (! preg_match('/^[a-z0-9_]+$/', $name)) {
            return $this->invalidTemplateInput('Name must be lowercase letters, numbers, and underscores only.');
        }

        if (! preg_match('/^[a-z]{2}(?:_[A-Z]{2})?$/', $language)) {
            return $this->invalidTemplateInput('Language must be in `en` or `en_US` format.');
        }

        $bodyPlaceholders = $this->extractPlaceholders($body);
        if ($bodyPlaceholders !== []) {
            $exampleValues = array_values(array_map('trim', explode(',', $examples)));
            foreach ($bodyPlaceholders as $idx => $placeholder) {
                if (! isset($exampleValues[$idx]) || $exampleValues[$idx] === '') {
                    return $this->invalidTemplateInput('Please enter sample text for variable {{' . $placeholder . '}}.');
                }
            }

            $placementError = $this->validateBodyVariablePlacement($body);
            if ($placementError !== null) {
                return $this->invalidTemplateInput($placementError);
            }

            $ratioError = $this->validateBodyVariableRatio($body);
            if ($ratioError !== null) {
                return $this->invalidTemplateInput($ratioError);
            }
        }

        if (! in_array($category, ['UTILITY', 'MARKETING', 'AUTHENTICATION'], true)) {
            return $this->invalidTemplateInput('Choose a template category. Offers, promotions or re-engagement must be MARKETING — Meta penalises utility templates that carry marketing content.');
        }

        if (! in_array($templateType, ['default', 'carousel'], true)) {
            return $this->invalidTemplateInput('Invalid template type.');
        }

        if ($templateType === 'carousel') {
            if ($category !== 'MARKETING') {
                return $this->invalidTemplateInput('Carousel templates must use the Marketing category.');
            }

            $cardError = $this->validateCarouselCards($carouselCards);
            if ($cardError !== null) {
                return $this->invalidTemplateInput($cardError);
            }

            // Carousel templates use message body + card media; top-level header/footer/CTA are not used.
            $headerType = 'none';
            $header = '';
            $headerMediaSource = '';
            $headerMediaPreviewUrl = '';
            $footer = '';
            $templateButtons = [];
        } else {
            $carouselCards = [];

            if (! in_array($headerType, ['none', 'text', 'image', 'video', 'document'], true)) {
                return $this->invalidTemplateInput('Invalid header type.');
            }

            if ($headerType === 'text' && $header === '') {
                return $this->invalidTemplateInput('Header text is required when text header is selected.');
            }

            if (in_array($headerType, ['image', 'video', 'document'], true)) {
                if ($headerMediaSource === '') {
                    return $this->invalidTemplateInput('Upload a media file or provide a sample media URL for the header.');
                }
                $header = '';
            }

            if ($headerType === 'none') {
                $header = '';
                $headerMediaSource = '';
                $headerMediaPreviewUrl = '';
            }

            $buttonError = $this->validateTemplateButtons($templateButtons);
            if ($buttonError !== null) {
                return $this->invalidTemplateInput($buttonError);
            }
        }

        return [
            'error'         => null,
            'name'          => $name,
            'language'      => $language,
            'category'      => $category,
            'template_type' => $templateType,
            'header_type'   => $headerType,
            'header'        => $header,
            'header_media_source' => $headerMediaSource,
            'header_media_preview_url' => $headerMediaPreviewUrl,
            'body'          => $body,
            'footer'        => $footer,
            'body_examples' => $examples,
            'template_buttons' => $templateButtons,
            'carousel_cards' => $carouselCards,
        ];
    }

    /**
     * One time password template: fixed text, optional security line, expiry footer and a Copy code button.
     *
     * @return array<string, mixed>
     */
    protected function normalizeAuthenticationInput(string $name, string $language, string $templateType): array
    {
        if ($name === '' || ! preg_match('/^[a-z0-9_]+$/', $name)) {
            return $this->invalidTemplateInput('Name must be lowercase letters, numbers, and underscores only.');
        }
        if (! preg_match('/^[a-z]{2}(?:_[A-Z]{2})?$/', $language)) {
            return $this->invalidTemplateInput('Language must be in `en` or `en_US` format.');
        }
        if ($templateType !== 'default') {
            return $this->invalidTemplateInput('Authentication templates cannot be carousels.');
        }

        $expiry = (int) $this->request->getPost('otp_expiry');
        if ($expiry < 1 || $expiry > 90) {
            return $this->invalidTemplateInput('Code expiry must be between 1 and 90 minutes.');
        }

        $buttonText = trim((string) $this->request->getPost('otp_button_text'));
        if ($buttonText === '') {
            $buttonText = 'Copy code';
        }
        if (mb_strlen($buttonText) > 25) {
            return $this->invalidTemplateInput('Button text cannot exceed 25 characters.');
        }

        return [
            'error'         => null,
            'name'          => $name,
            'language'      => $language,
            'category'      => 'AUTHENTICATION',
            'template_type' => 'default',
            'header_type'   => 'none',
            'header'        => '',
            'header_media_source'      => '',
            'header_media_preview_url' => '',
            'body'          => '',
            'footer'        => '',
            'body_examples' => '',
            'template_buttons' => [],
            'carousel_cards'   => [],
            'otp_security'     => (string) $this->request->getPost('otp_security') === '1',
            'otp_expiry'       => $expiry,
            'otp_button_text'  => $buttonText,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function parseTemplateButtonsInput(mixed $raw): array
    {
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }
            $type = strtolower(trim((string) ($item['type'] ?? '')));
            $text = trim((string) ($item['text'] ?? ''));
            if ($type === '' && $text === '') {
                continue;
            }
            $out[] = [
                'type'         => $type,
                'text'         => $text,
                'url'          => trim((string) ($item['url'] ?? '')),
                'url_example'  => trim((string) ($item['url_example'] ?? '')),
                'phone_number' => trim((string) ($item['phone_number'] ?? '')),
            ];
        }

        return $out;
    }

    /**
     * WhatsApp Cloud API limits: max 10 buttons, 2 URL, 1 phone number.
     *
     * @param list<array<string, mixed>> $buttons
     */
    protected function validateTemplateButtons(array $buttons): ?string
    {
        if (count($buttons) > 10) {
            return 'You can add at most 10 buttons.';
        }

        $urlCount = 0;
        $phoneCount = 0;

        foreach ($buttons as $index => $button) {
            $n = $index + 1;
            $type = strtolower(trim((string) ($button['type'] ?? '')));
            $text = trim((string) ($button['text'] ?? ''));

            if (! in_array($type, ['quick_reply', 'url', 'phone_number'], true)) {
                return "Button {$n}: invalid button type.";
            }
            if ($text === '') {
                return "Button {$n}: button text is required.";
            }
            if (mb_strlen($text) > 25) {
                return "Button {$n}: button text must be 25 characters or fewer.";
            }

            if ($type === 'url') {
                $urlCount++;
                $url = trim((string) ($button['url'] ?? ''));
                $urlExample = trim((string) ($button['url_example'] ?? ''));
                if ($url === '' || ! filter_var(str_replace('{{1}}', 'sample', $url), FILTER_VALIDATE_URL)) {
                    return "Button {$n}: a valid CTA URL is required.";
                }
                if (preg_match('/\{\{\s*\d+\s*\}\}/', $url) && $urlExample === '') {
                    return "Button {$n}: CTA URL example is required when the URL has a placeholder.";
                }
            }

            if ($type === 'phone_number') {
                $phoneCount++;
                $phone = trim((string) ($button['phone_number'] ?? ''));
                if ($phone === '' || ! preg_match('/^\+?[0-9]{7,15}$/', $phone)) {
                    return "Button {$n}: a valid CTA phone number is required.";
                }
            }
        }

        if ($urlCount > 2) {
            return 'WhatsApp allows at most 2 Visit Website buttons.';
        }
        if ($phoneCount > 1) {
            return 'WhatsApp allows at most 1 Call Phone Number button.';
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function parseCarouselCardsInput(mixed $raw): array
    {
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($raw)) {
            return [];
        }

        $cards = [];
        foreach ($raw as $card) {
            if (! is_array($card)) {
                continue;
            }
            $cards[] = [
                'media_type' => strtolower(trim((string) ($card['media_type'] ?? 'image'))),
                'media_source' => trim((string) ($card['media_source'] ?? '')),
                'media_preview_url' => trim((string) ($card['media_preview_url'] ?? '')),
                'body' => trim((string) ($card['body'] ?? '')),
                'body_examples' => trim((string) ($card['body_examples'] ?? '')),
                'cta_type' => strtolower(trim((string) ($card['cta_type'] ?? ''))),
                'cta_button_text' => trim((string) ($card['cta_button_text'] ?? '')),
                'cta_url' => trim((string) ($card['cta_url'] ?? '')),
                'cta_url_example' => trim((string) ($card['cta_url_example'] ?? '')),
                'cta_phone_number' => trim((string) ($card['cta_phone_number'] ?? '')),
            ];
        }

        return $cards;
    }

    /**
     * @param list<array<string, mixed>> $cards
     */
    protected function validateCarouselCards(array $cards): ?string
    {
        $count = count($cards);
        if ($count < 2 || $count > 10) {
            return 'Carousel templates need between 2 and 10 cards.';
        }

        $hasBody = null;
        $hasButton = null;
        $mediaType = null;

        foreach ($cards as $index => $card) {
            $cardNo = $index + 1;
            $type = (string) ($card['media_type'] ?? '');
            if (! in_array($type, ['image', 'video'], true)) {
                return "Card {$cardNo}: media type must be image or video.";
            }
            if (trim((string) ($card['media_source'] ?? '')) === '') {
                return "Card {$cardNo}: upload media or provide a sample media URL.";
            }

            $cardHasBody = trim((string) ($card['body'] ?? '')) !== '';
            $ctaType = (string) ($card['cta_type'] ?? '');
            $cardHasButton = $ctaType !== '';

            if ($mediaType === null) {
                $mediaType = $type;
            } elseif ($mediaType !== $type) {
                return 'All carousel cards must use the same media type.';
            }

            if ($hasBody === null) {
                $hasBody = $cardHasBody;
            } elseif ($hasBody !== $cardHasBody) {
                return 'All carousel cards must either include body text or omit it.';
            }

            if ($hasButton === null) {
                $hasButton = $cardHasButton;
            } elseif ($hasButton !== $cardHasButton) {
                return 'All carousel cards must either include a CTA button or omit it.';
            }

            if ($cardHasButton) {
                if (! in_array($ctaType, ['url', 'phone_number'], true)) {
                    return "Card {$cardNo}: invalid CTA type.";
                }
                if (trim((string) ($card['cta_button_text'] ?? '')) === '') {
                    return "Card {$cardNo}: CTA button text is required.";
                }
            }
        }

        foreach ($cards as $index => $card) {
            $cardNo = $index + 1;
            $ctaType = (string) ($card['cta_type'] ?? '');
            if ($ctaType === '') {
                continue;
            }
            if ($ctaType === 'url') {
                $ctaUrl = (string) ($card['cta_url'] ?? '');
                if ($ctaUrl === '' || ! filter_var(str_replace('{{1}}', 'sample', $ctaUrl), FILTER_VALIDATE_URL)) {
                    return "Card {$cardNo}: a valid CTA URL is required.";
                }
                if (preg_match('/\{\{\s*\d+\s*\}\}/', $ctaUrl) && trim((string) ($card['cta_url_example'] ?? '')) === '') {
                    return "Card {$cardNo}: CTA URL example is required when the URL has a placeholder.";
                }
            }
            if ($ctaType === 'phone_number') {
                $phone = (string) ($card['cta_phone_number'] ?? '');
                if ($phone === '' || ! preg_match('/^\+?[0-9]{7,15}$/', $phone)) {
                    return "Card {$cardNo}: a valid CTA phone number is required.";
                }
            }
        }

        return null;
    }

    /**
     * @return array{
     *     error: string,
     *     name: string,
     *     language: string,
     *     category: string,
     *     template_type: string,
     *     header_type: string,
     *     header: string,
     *     header_media_source: string,
     *     header_media_preview_url: string,
     *     body: string,
     *     footer: string,
     *     body_examples: string,
     *     template_buttons: list<array<string, mixed>>,
     *     carousel_cards: list<array<string, mixed>>
     * }
     */
    protected function invalidTemplateInput(string $message): array
    {
        return [
            'error'         => $message,
            'name'          => '',
            'language'      => '',
            'category'      => '',
            'template_type' => 'default',
            'header_type'   => 'text',
            'header'        => '',
            'header_media_source' => '',
            'header_media_preview_url' => '',
            'body'          => '',
            'footer'        => '',
            'body_examples' => '',
            'template_buttons' => [],
            'carousel_cards' => [],
        ];
    }

    protected function templateCreateErrorResponse(string $message): ResponseInterface
    {
        if ($this->request->isAJAX()) {
            return $this->jsonResponse(false, null, $message, [], 422);
        }

        return redirect()->back()->withInput()->with('error', $message);
    }

    /**
     * @return list<string>
     */
    protected function extractPlaceholders(string $body): array
    {
        if ($body === '' || ! preg_match_all('/\{\{\s*(\d+)\s*\}\}/', $body, $matches)) {
            return [];
        }

        $nums = array_map('intval', $matches[1]);
        sort($nums);
        $out = [];
        foreach (array_unique($nums) as $n) {
            $out[] = (string) $n;
        }

        return $out;
    }

    /**
     * WhatsApp rejects bodies where variables are too dense vs fixed words
     * (error_subcode 2388293 / "Parameters words ratio exceeds limit").
     *
     * Meta counts whitespace-separated tokens and requires
     * words + parameters >= (3 x parameters) + 1. A variable glued to a word
     * (`order{{1}}`) counts as one token, so it does not help the ratio.
     */
    protected function validateBodyVariableRatio(string $body): ?string
    {
        $varCount = count($this->extractPlaceholders($body));
        if ($varCount === 0) {
            return null;
        }

        $tokenCount = $this->countBodyTokens($body);
        $required   = ($varCount * 3) + 1;

        if ($tokenCount < $required) {
            return sprintf(
                'This template has too many variables for its length. WhatsApp needs at least %d words for %d variable%s, but this body has %d. Add more text or use fewer variables.',
                $required,
                $varCount,
                $varCount === 1 ? '' : 's',
                $tokenCount
            );
        }

        return null;
    }

    protected function countBodyTokens(string $body): int
    {
        $normalized = trim(preg_replace('/\s+/', ' ', $body) ?? $body);
        if ($normalized === '') {
            return 0;
        }

        $tokens = preg_split('/\s+/', $normalized, -1, PREG_SPLIT_NO_EMPTY);

        return is_array($tokens) ? count($tokens) : 0;
    }

    /**
     * Meta rejects templates that open or close with a variable
     * (error_subcode 2388299 / "Leading or trailing parameters not allowed").
     */
    protected function validateBodyVariablePlacement(string $body): ?string
    {
        $trimmed = trim($body);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^\{\{\s*\d+\s*\}\}/', $trimmed)) {
            return 'The message body cannot start with a variable. Add some text before it.';
        }

        if (preg_match('/\{\{\s*\d+\s*\}\}$/', $trimmed)) {
            return 'The message body cannot end with a variable. Add some text after it.';
        }

        return null;
    }

    /**
     * @param list<array<string, mixed>> $components
     *
     * @return array{
     *     header_type: ?string,
     *     header_content: ?string,
     *     body: ?string,
     *     footer: ?string,
     *     buttons: ?array,
     *     variables: ?array
     * }
     */
    protected function parseComponents(array $components): array
    {
        $result = [
            'header_type'    => null,
            'header_content' => null,
            'body'           => null,
            'footer'         => null,
            'buttons'        => null,
            'variables'      => [],
        ];

        foreach ($components as $component) {
            $type = strtoupper((string) ($component['type'] ?? ''));

            switch ($type) {
                case 'HEADER':
                    $result['header_type']    = strtolower((string) ($component['format'] ?? 'text'));
                    $result['header_content'] = $component['text']
                        ?? ($component['example']['header_text'][0] ?? null)
                        ?? ($component['example']['header_url'] ?? null)
                        ?? ($component['example']['link'] ?? null)
                        ?? ($component['example']['header_handle'][0] ?? null);
                    break;
                case 'BODY':
                    $result['body'] = $component['text'] ?? (array_key_exists('add_security_recommendation', $component)
                        ? '{{1}} is your verification code.' . (! empty($component['add_security_recommendation']) ? ' For your security, do not share this code.' : '')
                        : null);
                    // Store placeholder identities, never provider example values.
                    $result['variables'] = \App\Libraries\WhatsAppTemplateVariables::identitiesFromComponents([$component]);
                    break;
                case 'FOOTER':
                    $result['footer'] = $component['text'] ?? (isset($component['code_expiration_minutes'])
                        ? 'This code expires in ' . (int) $component['code_expiration_minutes'] . ' minutes.'
                        : null);
                    break;
                case 'BUTTONS':
                    $result['buttons'] = $component['buttons'] ?? null;
                    break;
                case 'CAROUSEL':
                    $cards = is_array($component['cards'] ?? null) ? $component['cards'] : [];
                    $result['buttons'] = ['carousel_cards' => count($cards)];
                    if ($result['header_type'] === null && isset($cards[0]['components']) && is_array($cards[0]['components'])) {
                        foreach ($cards[0]['components'] as $cardComponent) {
                            if (! is_array($cardComponent)) {
                                continue;
                            }
                            if (strtoupper((string) ($cardComponent['type'] ?? '')) !== 'HEADER') {
                                continue;
                            }
                            $result['header_type'] = strtolower((string) ($cardComponent['format'] ?? 'image'));
                            $result['header_content'] = $cardComponent['example']['header_url']
                                ?? $cardComponent['example']['link']
                                ?? ($cardComponent['example']['header_handle'][0] ?? null);
                            break;
                        }
                    }
                    break;
            }
        }

        if ($result['variables'] === []) {
            $result['variables'] = null;
        }

        return $result;
    }

    /**
     * @param array<string, mixed>       $tpl
     * @param list<array<string, mixed>> $components
     */
    protected function detectTemplateTypeFromComponents(array $tpl, array $components): string
    {
        $explicit = strtolower(trim((string) ($tpl['template_type'] ?? '')));
        if (in_array($explicit, ['default', 'carousel'], true)) {
            return $explicit;
        }

        foreach ($components as $component) {
            if (! is_array($component)) {
                continue;
            }
            if (strtoupper((string) ($component['type'] ?? '')) === 'CAROUSEL') {
                return 'carousel';
            }
        }

        return 'default';
    }

    /**
     * Cheerio rejects messaging media IDs as template header_handle samples.
     * Prefer a public HTTPS preview URL when available.
     */
    protected function resolveTemplateMediaHandle(string $source, string $previewUrl = ''): string
    {
        $source = trim($source);
        $previewUrl = trim($previewUrl);

        $isPublicHttp = static function (string $url): bool {
            if (! preg_match('#^https?://#i', $url)) {
                return false;
            }

            return ! preg_match('#^https?://(localhost|127\.0\.0\.1)(:|/|$)#i', $url);
        };

        if ($previewUrl !== '' && $isPublicHttp($previewUrl)) {
            return $previewUrl;
        }

        if ($source !== '' && $isPublicHttp($source)) {
            return $source;
        }

        return $source !== '' ? $source : $previewUrl;
    }
}
