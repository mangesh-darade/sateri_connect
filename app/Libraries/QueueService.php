<?php

namespace App\Libraries;

use App\Models\CampaignContactModel;
use App\Models\CampaignModel;
use App\Models\ContactModel;
use App\Models\MessageModel;
use App\Models\MessageQueueModel;
use RuntimeException;
use Throwable;

/**
 * Outbound message queue processor for Cheerio Direct API sends.
 */
class QueueService
{
    protected MessageQueueModel $queue;
    protected MessageModel $messages;
    protected ContactModel $contacts;
    protected CampaignModel $campaigns;
    protected CampaignContactModel $campaignContacts;
    protected WhatsAppCloudAPI $api;
    protected ActivityLogger $logger;

    protected ?ChannelSender $channelSender = null;

    public function __construct(
        ?MessageQueueModel $queue = null,
        ?WhatsAppCloudAPI $api = null,
        ?MessageModel $messages = null,
        ?ContactModel $contacts = null,
        ?CampaignModel $campaigns = null,
        ?CampaignContactModel $campaignContacts = null,
        ?ActivityLogger $logger = null
    ) {
        $this->queue            = $queue ?? model(MessageQueueModel::class);
        $this->api              = $api ?? (function_exists('service') ? service('whatsApp') : new WhatsAppCloudAPI());
        $this->messages         = $messages ?? model(MessageModel::class);
        $this->contacts         = $contacts ?? model(ContactModel::class);
        $this->campaigns        = $campaigns ?? model(CampaignModel::class);
        $this->campaignContacts = $campaignContacts ?? model(CampaignContactModel::class);
        $this->logger           = $logger ?? new ActivityLogger();
    }

    /**
     * Enqueue an outbound message.
     *
     * @param array<string, mixed> $payload
     */
    public function enqueue(
        int $contactId,
        string $messageType,
        array $payload,
        ?int $campaignId = null,
        int $priority = 5,
        ?string $scheduledAt = null
    ): int {
        $data = [
            'campaign_id'  => $campaignId,
            'contact_id'   => $contactId,
            'message_type' => $messageType,
            'payload'      => json_encode($payload),
            'priority'     => $priority,
            'status'       => 'pending',
            'attempts'     => 0,
            'max_attempts' => 3,
            'scheduled_at' => $scheduledAt ?? date('Y-m-d H:i:s'),
        ];

        $id = $this->queue->insert($data);
        if (! $id) {
            throw new RuntimeException('Failed to enqueue message: ' . implode(', ', $this->queue->errors()));
        }

        return (int) $id;
    }

    /**
     * Process the next batch of pending queue items (priority ordered).
     *
     * @return array{processed: int, sent: int, failed: int}
     */
    public function processBatch(int $limit = 50): array
    {
        $limit = max(1, min(500, $limit));
        $stats = ['processed' => 0, 'sent' => 0, 'failed' => 0, 'deferred' => 0];

        // Check and resume any due delayed automation jobs
        try {
            (new AutomationEngine())->processDelayedJobs();
        } catch (Throwable $de) {
            // non-blocking
        }

        $items = $this->claimBatch($limit);

        // Always use the currently active provider credentials
        try {
            $this->api->loadCredentials();
        } catch (Throwable $e) {
            log_message('warning', 'QueueService credential refresh: {msg}', ['msg' => $e->getMessage()]);
        }

        $cfg           = config('WhatsApp');
        $minInterval   = ((int) ($cfg->queueMaxPerSecond ?? 0)) > 0 ? 1 / (int) $cfg->queueMaxPerSecond : 0.0;
        $lastSendAt    = 0.0;
        $quietUntil    = (new WhatsAppSendWindow())->deferUntil();
        $throttleUntil = null;

        foreach ($items as $item) {
            $id = (int) $item['id'];

            // Claiming already spent an attempt; give it back when the row is only postponed.
            $unspent = max(0, ((int) ($item['attempts'] ?? 1)) - 1);
            if ($throttleUntil !== null) {
                $this->queue->releaseClaimed($id, $unspent, $throttleUntil, 'WhatsApp rate limit reached — retrying at ' . $throttleUntil);
                $stats['deferred']++;
                continue;
            }
            if ($quietUntil !== null && ! empty($item['campaign_id'])) {
                $this->queue->releaseClaimed($id, $unspent, $quietUntil, WhatsAppSendWindow::DEFER_PREFIX . ' Marketing send postponed until ' . $quietUntil);
                $stats['deferred']++;
                continue;
            }

            if ($minInterval > 0 && $lastSendAt > 0) {
                $wait = $minInterval - (microtime(true) - $lastSendAt);
                if ($wait > 0) {
                    usleep((int) ($wait * 1_000_000));
                }
            }
            $lastSendAt = microtime(true);

            // Another worker took the row over, or it was cancelled, while this batch was running.
            if (! $this->markSending($item)) {
                continue;
            }
            $stats['processed']++;
            $accepted = false;
            $waId     = null;

            try {
                $result   = $this->dispatch($item);
                $accepted = true;
                $waId   = $this->extractMessageId($result);

                if (method_exists($this->queue, 'markSent')) {
                    $this->queue->markSent($id, $waId);
                } else {
                    $this->queue->update($id, [
                        'status'        => 'sent',
                        'wa_message_id' => $waId,
                        'processed_at'  => date('Y-m-d H:i:s'),
                        'error_message' => null,
                    ]);
                }

                $this->storeOutboundMessage($item, $result, $waId);
                $this->updateCampaignOnSuccess($item, $waId);
                $stats['sent']++;
            } catch (Throwable $e) {
                if ($accepted) {
                    // The provider took the message; only our own bookkeeping failed. Never send it again.
                    log_message('error', 'Queue item {id} was sent but could not be recorded: {msg}', ['id' => $id, 'msg' => $e->getMessage()]);
                    // The campaign must still move on, or it stays "sending" for ever.
                    try {
                        $this->updateCampaignOnSuccess($item, $waId);
                    } catch (Throwable $again) {
                        log_message('error', 'Campaign of queue item {id} could not be updated: {msg}', ['id' => $id, 'msg' => $again->getMessage()]);
                    }
                    $stats['sent']++;
                    continue;
                }

                // Count this attempt before deciding retry vs final failure.
                $attempts    = ((int) ($item['attempts'] ?? 0)) + 1;
                $max         = (int) ($item['max_attempts'] ?? 3);
                $httpStatus  = (int) $e->getCode();
                $rateLimited = WhatsAppConsentService::isRateLimitError($e->getMessage(), $httpStatus);
                if ($rateLimited) {
                    $max = max($max, (int) ($cfg->rateLimitMaxAttempts ?? 6));
                }
                $retry   = WhatsAppConsentService::isRetryableError($e->getMessage());
                $status  = ($retry && $attempts < $max) ? 'pending' : 'failed';
                // A failure that can never succeed (outside the window, no recipient, template not approved,
                // Meta codes 131026 / 131047 / 131051 ...) is final at once and is never retried later.
                $failureType = $status === 'failed' ? ($retry ? 'retryable' : 'permanent') : null;
                if ($failureType === 'permanent') {
                    $attempts = max($attempts, $max);
                }
                $retryAt = $status === 'pending'
                    ? date('Y-m-d H:i:s', time() + WhatsAppConsentService::retryDelaySeconds($e->getMessage(), $attempts, $httpStatus))
                    : null;
                if ($retryAt !== null && WhatsAppConsentService::isAccountRateLimit($e->getMessage(), $httpStatus)) {
                    $throttleUntil = $retryAt;
                }

                $code = WhatsAppConsentService::extractErrorCode($e->getMessage());
                if ($code !== null && ! empty($item['contact_id'])) {
                    try {
                        service('whatsAppConsent')->applyDeliveryFailure((int) $item['contact_id'], $code, $e->getMessage());
                    } catch (Throwable $ignored) {
                    }
                }

                if (method_exists($this->queue, 'markFailed')) {
                    $this->queue->markFailed($id, $e->getMessage(), $status, $attempts, $retryAt, $failureType);
                } else {
                    $this->queue->update($id, array_filter([
                        'status'        => $status,
                        'attempts'      => $attempts,
                        'error_message' => $e->getMessage(),
                        'processed_at'  => date('Y-m-d H:i:s'),
                        'scheduled_at'  => $retryAt,
                        'failure_type'  => $failureType,
                    ], static fn ($v) => $v !== null));
                }

                // Always surface the real send error on the campaign recipient row.
                if (! empty($item['campaign_id'])) {
                    $this->updateCampaignContactStatus(
                        (int) $item['campaign_id'],
                        (int) $item['contact_id'],
                        $status === 'failed' ? 'failed' : 'queued',
                        null,
                        $e->getMessage()
                    );
                }

                if ($status === 'failed' && ! empty($item['campaign_id'])) {
                    if (method_exists($this->campaigns, 'updateStats')) {
                        $this->campaigns->updateStats((int) $item['campaign_id']);
                    }
                    service('campaignService')->completeIfFinished((int) $item['campaign_id']);
                }

                log_message('error', 'Queue item {id} failed: {msg}', [
                    'id'  => $id,
                    'msg' => $e->getMessage(),
                ]);
                $stats['failed']++;
            }
        }

        return $stats;
    }

    /**
     * Re-queue failed items for another attempt.
     *
     * @return int Number of items reset to pending
     */
    public function retryFailed(int $limit = 20): int
    {
        $limit = max(1, min(500, $limit));

        $failed = $this->queue
            ->where('status', 'failed')
            ->orderBy('updated_at', 'ASC')
            ->findAll($limit * 5);

        $count = 0;
        foreach ($failed as $item) {
            if ($count >= $limit) {
                break;
            }
            // Policy blocks, opt-outs, 131049/131050/131026 etc. must never be resent.
            if (($item['failure_type'] ?? '') === 'permanent'
                || ! WhatsAppConsentService::isRetryableError((string) ($item['error_message'] ?? ''))) {
                continue;
            }
            $ok = $this->queue->update((int) $item['id'], [
                'status'        => 'pending',
                'attempts'      => 0,
                'error_message' => null,
                'scheduled_at'  => date('Y-m-d H:i:s'),
            ]);
            if ($ok) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Queue status counters.
     *
     * @return array<string, int>
     */
    public function getStats(): array
    {
        $db = db_connect();
        $rows = $db->table('message_queue')
            ->select('status, COUNT(*) AS total')
            ->groupBy('status')
            ->get()
            ->getResultArray();

        $stats = [
            'pending'     => 0,
            'processing'  => 0,
            'sent'        => 0,
            'failed'      => 0,
            'cancelled'   => 0,
            'total'       => 0,
        ];

        foreach ($rows as $row) {
            $status = (string) $row['status'];
            $total  = (int) $row['total'];
            if (isset($stats[$status])) {
                $stats[$status] = $total;
            }
            $stats['total'] += $total;
        }

        return $stats;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function claimBatch(int $limit): array
    {
        $this->failInterruptedSends();

        if (method_exists($this->queue, 'claimPending')) {
            return $this->queue->claimPending($limit);
        }

        $items = $this->fetchPending($limit);
        foreach ($items as &$item) {
            $id = (int) ($item['id'] ?? 0);
            if (method_exists($this->queue, 'markProcessing')) {
                $this->queue->markProcessing($id);
            } else {
                $this->queue->update($id, ['status' => 'processing']);
            }
            $item['attempts'] = ((int) ($item['attempts'] ?? 0)) + 1;
            $item['status']   = 'processing';
        }
        unset($item);

        return $items;
    }

    /**
     * Stamp a claimed row just before its send, so a worker that dies mid-send leaves a trace
     * (processed_at not older than updated_at). False when the row is no longer ours.
     *
     * @param array<string, mixed> $item
     */
    protected function markSending(array $item): bool
    {
        $db  = db_connect();
        $now = date('Y-m-d H:i:s');
        $db->table('message_queue')
            ->where('id', (int) $item['id'])
            ->where('status', 'processing')
            ->where('attempts', (int) ($item['attempts'] ?? 0))
            ->update(['processed_at' => $now, 'updated_at' => $now]);

        return $db->affectedRows() > 0;
    }

    /**
     * Rows whose worker died during the send: the customer may have the message, so they fail instead of
     * going back to pending. Rows that were claimed but never started are still reclaimed by claimPending().
     */
    protected function failInterruptedSends(int $stuckSeconds = 900): void
    {
        try {
            $db   = db_connect();
            $rows = $db->table('message_queue')
                ->select('id, campaign_id, contact_id')
                ->where('status', 'processing')
                ->where('updated_at <', date('Y-m-d H:i:s', time() - $stuckSeconds))
                ->where('processed_at >= updated_at', null, false)
                ->limit(500)
                ->get()->getResultArray();

            foreach ($rows as $row) {
                $db->table('message_queue')
                    ->where('id', (int) $row['id'])
                    ->where('status', 'processing')
                    ->update([
                        'status'        => 'failed',
                        'failure_type'  => 'permanent',
                        'error_message' => WhatsAppConsentService::UNCONFIRMED_MESSAGE,
                        'updated_at'    => date('Y-m-d H:i:s'),
                    ]);
                if ($db->affectedRows() < 1 || empty($row['campaign_id'])) {
                    continue;
                }
                $this->updateCampaignContactStatus((int) $row['campaign_id'], (int) $row['contact_id'], 'failed', null, WhatsAppConsentService::UNCONFIRMED_MESSAGE);
                $this->campaigns->updateStats((int) $row['campaign_id']);
                service('campaignService')->completeIfFinished((int) $row['campaign_id']);
            }
        } catch (Throwable $e) {
            log_message('error', 'QueueService::failInterruptedSends failed: {msg}', ['msg' => $e->getMessage()]);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function fetchPending(int $limit): array
    {
        if (method_exists($this->queue, 'getPending')) {
            return $this->queue->getPending($limit);
        }

        $now = date('Y-m-d H:i:s');

        return $this->queue
            ->where('status', 'pending')
            ->groupStart()
                ->where('scheduled_at <=', $now)
                ->orWhere('scheduled_at', null)
            ->groupEnd()
            ->orderBy('priority', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll($limit);
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    protected function dispatch(array $item): array
    {
        $contact = $this->contacts->find((int) $item['contact_id']);
        if ($contact === null) {
            throw new RuntimeException('Contact not found: ' . $item['contact_id']);
        }

        $payload = $this->decodePayload($item['payload'] ?? null);
        $type    = (string) ($item['message_type'] ?? ($payload['type'] ?? 'text'));

        // Instagram / Messenger contacts have no mobile number: send through the Page API.
        if (ChannelSender::isPageChannel(ChannelSender::channelOf($contact))) {
            return $this->channelSender()->send($contact, $type, $payload);
        }

        $to = $this->api->normalizePhone((string) ($contact['mobile'] ?? ''));
        if ($to === '') {
            throw new RuntimeException('Contact has no valid mobile number.');
        }

        // WhatsApp policy: free-form outbound only inside the 24h customer-care window.
        $withinWindow = contact_within_24h_window($contact, true);
        if ($type !== 'template' && ! $withinWindow) {
            throw new RuntimeException(
                'Outside the 24-hour messaging window. Only template messages can be sent.'
            );
        }

        // Meta can pause or disable a template after it was queued — re-check right before sending.
        $template = null;
        if ($type === 'template') {
            try {
                $template = (new WhatsAppTemplateSendGuard())->assertSendableByName(
                    (string) ($payload['template_name'] ?? $payload['name'] ?? ''),
                    (string) ($payload['language'] ?? '')
                );
            } catch (RuntimeException $e) {
                throw new RuntimeException(WhatsAppConsentService::POLICY_PREFIX . ' ' . $e->getMessage(), 422);
            }
        }

        $consent = service('whatsAppConsent');
        $kind    = (! empty($item['campaign_id']) || $consent->isMarketingTemplate($template))
            ? WhatsAppConsentService::KIND_CAMPAIGN
            : ($type === 'template' ? WhatsAppConsentService::KIND_TEMPLATE : WhatsAppConsentService::KIND_SESSION);
        $check   = $consent->eligibility($contact, $kind, $withinWindow);
        if (! $check['ok']) {
            throw new RuntimeException(
                WhatsAppConsentService::POLICY_PREFIX . ' ' . $consent->denialWithConsentRequest($contact, $check),
                422
            );
        }

        // Opt-in was checked above; this adds the marketing frequency cap.
        if ($template !== null) {
            $consent->assertTemplateSendAllowed(
                $contact,
                $template,
                $withinWindow,
                ! empty($item['campaign_id']) ? (int) $item['campaign_id'] : null
            );
        }

        return match ($type) {
            'text' => $this->api->sendText(
                $to,
                (string) ($payload['text'] ?? $payload['body'] ?? ''),
                (bool) ($payload['preview_url'] ?? false)
            ),
            'template' => $this->api->sendTemplate(
                $to,
                (string) ($payload['template_name'] ?? $payload['name'] ?? ''),
                (string) ($payload['language'] ?? 'en'),
                (array) ($payload['components'] ?? [])
            ),
            'image' => $this->api->sendImage(
                $to,
                (string) ($payload['link'] ?? $payload['id'] ?? ''),
                $payload['caption'] ?? null,
                isset($payload['id']) && ! isset($payload['link'])
            ),
            'document' => $this->api->sendDocument(
                $to,
                (string) ($payload['link'] ?? $payload['id'] ?? ''),
                $payload['caption'] ?? null,
                (string) ($payload['filename'] ?? 'document'),
                isset($payload['id']) && ! isset($payload['link'])
            ),
            'video' => $this->api->sendVideo(
                $to,
                (string) ($payload['link'] ?? $payload['id'] ?? ''),
                $payload['caption'] ?? null,
                isset($payload['id']) && ! isset($payload['link'])
            ),
            'audio' => $this->api->sendAudio(
                $to,
                (string) ($payload['link'] ?? $payload['id'] ?? ''),
                isset($payload['id']) && ! isset($payload['link'])
            ),
            'location' => $this->api->sendLocation(
                $to,
                (float) ($payload['latitude'] ?? 0),
                (float) ($payload['longitude'] ?? 0),
                (string) ($payload['name'] ?? ''),
                (string) ($payload['address'] ?? '')
            ),
            'interactive_buttons', 'buttons', 'quick_reply' => $this->api->sendInteractiveButtons(
                $to,
                (string) ($payload['body'] ?? ''),
                (array) ($payload['buttons'] ?? []),
                $payload['header'] ?? null,
                $payload['footer'] ?? null
            ),
            'interactive_list', 'list' => $this->api->sendInteractiveList(
                $to,
                (string) ($payload['body'] ?? ''),
                (string) ($payload['button_text'] ?? 'Options'),
                (array) ($payload['sections'] ?? []),
                $payload['header'] ?? null,
                $payload['footer'] ?? null
            ),
            default => throw new RuntimeException('Unsupported queue message type: ' . $type),
        };
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, mixed> $result
     */
    protected function storeOutboundMessage(array $item, array $result, ?string $waId): void
    {
        $payload = $this->decodePayload($item['payload'] ?? null);
        $contact = $this->contacts->find((int) $item['contact_id']);
        $channel = is_array($contact) ? ChannelSender::channelOf($contact) : 'whatsapp';

        $row = [
            'campaign_id'  => $item['campaign_id'] ?? null,
            'message_type' => $item['message_type'] ?? 'text',
            'content'      => $payload['text'] ?? $payload['body'] ?? ($payload['template_name'] ?? null),
            'payload'      => json_encode(['request' => $payload, 'response' => $result]),
        ];
        if ($channel === 'whatsapp') {
            $row['wa_message_id'] = $waId;
            $row['wamid']         = $waId;
        }

        if (! is_array($contact)) {
            $this->messages->insert($row + ['contact_id' => (int) $item['contact_id'], 'direction' => 'outbound', 'status' => 'sent', 'is_read' => 0]);

            return;
        }

        $this->channelSender()->recordOutbound($contact, $row, $waId);
    }

    protected function channelSender(): ChannelSender
    {
        return $this->channelSender ??= new ChannelSender();
    }

    /**
     * @param array<string, mixed> $item
     */
    protected function updateCampaignOnSuccess(array $item, ?string $waId): void
    {
        if (empty($item['campaign_id'])) {
            return;
        }

        $campaignId = (int) $item['campaign_id'];
        $contactId  = (int) $item['contact_id'];

        $this->updateCampaignContactStatus($campaignId, $contactId, 'sent', $waId);

        $campaign = $this->campaigns->find($campaignId);
        if ($campaign !== null) {
            $this->campaigns->update($campaignId, [
                'sent_count' => ((int) ($campaign['sent_count'] ?? 0)) + 1,
            ]);
        }

        if (method_exists($this->campaigns, 'updateStats')) {
            $this->campaigns->updateStats($campaignId);
        }

        service('campaignService')->completeIfFinished($campaignId);
    }

    protected function updateCampaignContactStatus(
        int $campaignId,
        int $contactId,
        string $status,
        ?string $waId = null,
        ?string $error = null
    ): void {
        $row = $this->campaignContacts
            ->where('campaign_id', $campaignId)
            ->where('contact_id', $contactId)
            ->first();

        if ($row === null) {
            return;
        }

        $data = ['status' => $status];
        if ($waId !== null) {
            $data['wa_message_id'] = $waId;
        }
        if ($status === 'sent') {
            $data['sent_at'] = date('Y-m-d H:i:s');
        }
        if ($error !== null) {
            $data['error_message'] = $error;
        }

        $this->campaignContacts->update((int) $row['id'], $data);
    }

    /**
     * @param array<string, mixed> $result
     */
    protected function extractMessageId(array $result): ?string
    {
        $id = $result['messages'][0]['id']
            ?? $result['data']['messages'][0]['id']
            ?? $result['message_id']
            ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function decodePayload(mixed $payload): array
    {
        if (is_array($payload)) {
            return $payload;
        }

        if (is_string($payload) && $payload !== '') {
            $decoded = json_decode($payload, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }
}
