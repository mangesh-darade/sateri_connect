<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\AiService;
use App\Libraries\BusinessHours;
use App\Libraries\CsatSurvey;
use App\Libraries\InboxRules;
use App\Libraries\InboxStatus;
use App\Libraries\OutgoingWebhooks;
use App\Libraries\WebhookValidator;
use App\Libraries\WhatsAppConsentService;
use App\Models\CampaignContactModel;
use App\Models\CampaignModel;
use App\Models\ContactModel;
use App\Models\ConversationModel;
use App\Models\MessageModel;
use App\Models\NotificationModel;
use App\Models\WebhookLogModel;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Public Cheerio / WhatsApp webhook endpoint (verification + inbound events).
 * Payload shape matches the WhatsApp Cloud API webhook format that Cheerio delivers.
 * No session auth — signature validated on POST when a webhook secret is configured.
 */
class Webhooks extends Controller
{
    /**
     * @var list<string>
     */
    protected $helpers = ['whatsapp', 'url'];

    public function index(): ResponseInterface|string
    {
        if (strtolower($this->request->getMethod()) === 'get') {
            return $this->verify();
        }

        return $this->receive();
    }

    /**
     * Webhook subscription challenge (hub.verify_token).
     */
    protected function verify(): ResponseInterface|string
    {
        // Vanity host (elintomreach) → correct tenant before reading verify token from settings.
        (new \App\Libraries\TenantConnection())->applyFromRequestHost();

        $mode      = $this->request->getGet('hub_mode') ?? $this->request->getGet('hub.mode');
        $token     = $this->request->getGet('hub_verify_token') ?? $this->request->getGet('hub.verify_token');
        $challenge = $this->request->getGet('hub_challenge') ?? $this->request->getGet('hub.challenge');

        $validator = new WebhookValidator();
        $result    = $validator->verifyChallenge(
            $mode !== null ? (string) $mode : null,
            $token !== null ? (string) $token : null,
            $challenge !== null ? (string) $challenge : null
        );

        if ($result === false) {
            return $this->response
                ->setStatusCode(403)
                ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->setBody('Verification failed');
        }

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->setBody($result);
    }

    /**
     * Process inbound webhook payload from Cheerio / WABA.
     */
    protected function receive(): ResponseInterface
    {
        $rawBody = $this->request->getBody();
        if ($rawBody === null || $rawBody === '') {
            $rawBody = $this->request->getRawInput() ?: '';
        }
        if (! is_string($rawBody)) {
            $rawBody = (string) $rawBody;
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            $payload = [];
        }

        $signature     = $this->request->getHeaderLine('X-Hub-Signature-256');
        $allowUnsigned = $this->allowUnsignedWebhooks();
        $tenantConn    = new \App\Libraries\TenantConnection();

        // Meta may batch several WABAs / Pages into one POST. Each entry is routed to its own tenant,
        // verified with that tenant's credentials, processed, and the previous tenant is restored.
        $accepted = 0;
        $rejected = 0;
        foreach ($this->splitIntoEntryPayloads($payload) as $shard) {
            $snapshot = $tenantConn->capture();
            try {
                $result = $this->receiveShard($shard, $rawBody, $signature, $tenantConn, $allowUnsigned);
            } catch (Throwable $e) {
                log_message('error', 'Webhook shard failed: {msg}', ['msg' => $e->getMessage()]);
                $result = 'error';
            } finally {
                $tenantConn->restoreIfChanged($snapshot);
            }

            if ($result === 'accepted') {
                $accepted++;
            } elseif ($result === 'rejected') {
                $rejected++;
            }
        }

        if ($accepted === 0 && $rejected > 0) {
            return $this->response->setStatusCode(403)->setJSON([
                'success' => false,
                'message' => 'Invalid signature',
            ]);
        }

        return $this->response->setStatusCode(200)->setJSON(['success' => true]);
    }

    /**
     * One payload per `entry`, so every entry can be routed and verified on its own.
     *
     * @param array<string, mixed> $payload
     *
     * @return list<array<string, mixed>>
     */
    protected function splitIntoEntryPayloads(array $payload): array
    {
        $entries = $payload['entry'] ?? null;
        if (! is_array($entries) || $entries === []) {
            return [$payload];
        }

        $shards = [];
        foreach ($entries as $entry) {
            if (is_array($entry)) {
                $shards[] = array_merge($payload, ['entry' => [$entry]]);
            }
        }

        return $shards !== [] ? $shards : [$payload];
    }

    /**
     * Unsigned payloads are accepted only when `webhook.allowUnsigned = true` is set in .env AND the
     * environment is not production. Default: never (a server left on "development" stays protected).
     */
    protected function allowUnsignedWebhooks(): bool
    {
        if (! defined('ENVIRONMENT') || ENVIRONMENT === 'production') {
            return false;
        }

        return filter_var((string) env('webhook.allowUnsigned', ''), FILTER_VALIDATE_BOOLEAN);
    }

    /** Setting webhook_allow_unsigned of the tenant that is loaded now (default off, ignored in production). */
    protected function tenantAllowsUnsigned(): bool
    {
        if (! defined('ENVIRONMENT') || ENVIRONMENT === 'production') {
            return false;
        }
        try {
            return (string) service('settingsService')->get('webhook_allow_unsigned', '0') === '1';
        } catch (Throwable) {
            return false;
        }
    }

    /** Shared portal / tunnel hosts carry no tenant of their own, so routing must come from the payload. */
    protected function isSharedPortalRequest(): bool
    {
        $host = \App\Libraries\TenantResolver::requestHost();

        return config(\Config\Tenancy::class)->isPortalHost($host)
            || \App\Libraries\SubdomainDatabase::isLocalTunnelHost($host);
    }

    /**
     * @param array<string, mixed> $shard
     *
     * @return string accepted|rejected|skipped
     */
    protected function receiveShard(
        array $shard,
        string $rawBody,
        string $signature,
        \App\Libraries\TenantConnection $tenantConn,
        bool $allowUnsigned
    ): string {
        $phoneNumberId = $this->extractPhoneNumberId($shard);
        $signatureOrNull = $signature !== '' ? $signature : null;

        // Platform = one shared Meta webhook URL for all tenants.
        // Route by payload identity first (not by hostname):
        // 1) WhatsApp → phone_number_id (master tenant_phone_routes)
        // 2) Page / leadgen → page_id (tenant Settings meta_page_id)
        // 3) Fallback → host route / discover (vanity domain only)
        if (\App\Libraries\MasterTenantRepository::masterConfigured()) {
            $masterSigned = $signatureOrNull !== null
                && (new WebhookValidator())->signedByMasterSecret($rawBody, $signatureOrNull, $phoneNumberId);

            $routed = false;
            if ($phoneNumberId !== '') {
                $routed = $tenantConn->applyFromPhoneNumberId($phoneNumberId);
                if (! $routed) {
                    // External-only number: no route was ever published for it, match its display number once.
                    $routed = (new \App\Libraries\WhatsAppWebhookTenantFinder())
                        ->useTenantForDisplayPhone($this->extractDisplayPhone($shard));
                }
            } else {
                $pageId = $this->extractPageId($shard);
                if ($pageId !== '') {
                    $routed = (new \App\Libraries\FacebookLeadService())->useTenantForPage($pageId, $masterSigned);
                }
                if (! $routed) {
                    $routed = $tenantConn->applyFromRequestHost(null, $masterSigned);
                }
            }

            // On the shared host a payload we cannot route must never land in whatever tenant happens to be loaded.
            if (! $routed && $this->isSharedPortalRequest()) {
                $this->logRefused('no client found for this number or page', $shard);

                return 'skipped';
            }
        } else {
            $tenantConn->applyFromRequestHost();
        }

        // Built after routing so it reads the routed tenant's credentials.
        $validator       = new WebhookValidator();
        $matchedProvider = $validator->matchSignatureProvider($rawBody, $signatureOrNull, $phoneNumberId);
        $valid           = $matchedProvider !== null;

        $keyState = 'no key';
        // External callback URL carries ?key=... of the routed client. WhatsApp payloads only.
        $urlKey = $this->request->getGet('key');
        if (! $valid && is_string($urlKey) && $urlKey !== '') {
            $keyState = 'wrong key for this client';
            if ($validator->matchesExternalUrlKey($urlKey)) {
                $valid    = $validator->externalPayloadAllowed($shard);
                $keyState = 'key ok, but not a WhatsApp message for the saved External number';
            }
        }

        // The routed client's own switch (Settings, Webhooks tab) counts too; never in production.
        if (! $valid && ! $allowUnsigned && $this->tenantAllowsUnsigned()) {
            $allowUnsigned = true;
        }
        if (! $valid && ! $allowUnsigned) {
            $this->logRefused('no valid signature, ' . $keyState, $shard);

            return 'rejected';
        }

        $logId = model(WebhookLogModel::class)->insert([
            'event_type'      => $this->detectEventType($shard),
            'payload'         => $shard,
            'headers'         => [
                'X-Hub-Signature-256' => $signature,
                'Content-Type'        => $this->request->getHeaderLine('Content-Type'),
            ],
            'signature_valid' => $valid ? 1 : 0,
            'processed'       => 0,
        ]);

        if (! $valid) {
            log_message('warning', 'Webhook accepted without valid signature (unsigned webhooks enabled). Check Meta App Secret in Settings.');
            if ($logId) {
                model(WebhookLogModel::class)->update((int) $logId, [
                    'error_message' => 'Accepted without valid signature (unsigned webhooks enabled)',
                ]);
            }
        }

        try {
            $this->processPayload($shard);
            if ($logId) {
                model(WebhookLogModel::class)->markProcessed((int) $logId);
            }
        } catch (Throwable $e) {
            log_message('error', 'Webhook processing error: {msg}', ['msg' => $e->getMessage()]);
            if ($logId) {
                model(WebhookLogModel::class)->markProcessed((int) $logId, $e->getMessage());
            }
        }

        return 'accepted';
    }

    /**
     * Why an incoming webhook was not processed. Error level, so production keeps it. Only field
     * names are written, never values (no phone numbers, message text or keys).
     *
     * @param array<string, mixed> $shard
     */
    protected function logRefused(string $reason, array $shard): void
    {
        $secret = '';
        $saved  = '';
        try {
            $settings = service('settingsService');
            $secret   = (string) $settings->get('cheerio_webhook_secret', '');
            $saved    = preg_replace('/\D+/', '', (string) $settings->get('cheerio_display_phone', ''));
        } catch (Throwable $e) {
            // No client database loaded: the log line is still written.
        }
        $received = preg_replace('/\D+/', '', $this->extractDisplayPhone($shard));

        log_message('error', 'Webhook not processed: {reason}. Client: {client}. Webhook secret saved: {secret}. External number matches: {number}. Signature header: {sig}. Content type: {type}. Fields: {fields}', [
            'client' => (string) \App\Libraries\TenantContext::get() !== '' ? \App\Libraries\TenantContext::get() : 'none',
            'secret' => $secret !== '' ? 'yes' : 'no',
            'number' => $saved !== '' && $saved === $received ? 'yes' : 'no',
            'reason' => $reason,
            'sig'    => $this->request->getHeaderLine('X-Hub-Signature-256') !== '' ? 'present' : 'missing',
            'type'   => substr($this->request->getHeaderLine('Content-Type'), 0, 60),
            'fields' => substr(implode(', ', $this->fieldNames($shard)), 0, 800),
        ]);
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<string>
     */
    protected function fieldNames(array $data, string $prefix = ''): array
    {
        $names = [];
        foreach ($data as $key => $value) {
            $name = $prefix;
            if (! is_int($key)) {
                $clean   = preg_match('/^[A-Za-z_]{1,40}$/', $key) === 1 ? $key : '?';
                $name    = $prefix === '' ? $clean : $prefix . '.' . $clean;
                $names[] = $name;
            }
            if (is_array($value) && substr_count($name, '.') < 5) {
                $names = array_merge($names, $this->fieldNames($value, $name));
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected function extractPhoneNumberId(array $payload): string
    {
        $entries = $payload['entry'] ?? [];
        if (! is_array($entries)) {
            return '';
        }

        foreach ($entries as $entry) {
            $changes = is_array($entry) ? ($entry['changes'] ?? []) : [];
            if (! is_array($changes)) {
                continue;
            }
            foreach ($changes as $change) {
                $value = is_array($change) ? ($change['value'] ?? []) : [];
                if (! is_array($value)) {
                    continue;
                }
                $meta = $value['metadata'] ?? null;
                if (is_array($meta) && ! empty($meta['phone_number_id'])) {
                    return trim((string) $meta['phone_number_id']);
                }
            }
        }

        return '';
    }

    /**
     * Business display number (metadata.display_phone_number) of a WhatsApp webhook payload.
     *
     * @param array<string, mixed> $payload
     */
    protected function extractDisplayPhone(array $payload): string
    {
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) (is_array($entry) ? ($entry['changes'] ?? []) : []) as $change) {
                $meta = is_array($change) && is_array($change['value'] ?? null) ? ($change['value']['metadata'] ?? null) : null;
                if (is_array($meta) && ! empty($meta['display_phone_number'])) {
                    return trim((string) $meta['display_phone_number']);
                }
            }
        }

        return '';
    }

    /**
     * Facebook Page id from Messenger / Lead Ads webhook payloads.
     *
     * @param array<string, mixed> $payload
     */
    protected function extractPageId(array $payload): string
    {
        $object = strtolower((string) ($payload['object'] ?? ''));
        if ($object !== 'page' && $object !== 'instagram') {
            return '';
        }

        $entries = $payload['entry'] ?? [];
        if (! is_array($entries)) {
            return '';
        }

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $pageId = trim((string) ($entry['id'] ?? ''));
            if ($pageId !== '') {
                return $pageId;
            }
            $changes = $entry['changes'] ?? [];
            if (! is_array($changes)) {
                continue;
            }
            foreach ($changes as $change) {
                $value = is_array($change) ? ($change['value'] ?? []) : [];
                if (! is_array($value)) {
                    continue;
                }
                $fromValue = trim((string) ($value['page_id'] ?? ''));
                if ($fromValue !== '') {
                    return $fromValue;
                }
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected function processPayload(array $payload): void
    {
        $object = strtolower((string) ($payload['object'] ?? ''));

        // Messenger / Instagram Messaging (Page webhooks)
        if ($object === 'page' || $object === 'instagram') {
            $this->processPageMessagingPayload($payload, $object === 'instagram' ? 'instagram' : null);

            return;
        }

        // Default: WhatsApp Cloud API / Cheerio WABA shape
        $this->processWhatsAppPayload($payload);
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected function processWhatsAppPayload(array $payload): void
    {
        $entries = $payload['entry'] ?? [];
        if (! is_array($entries)) {
            return;
        }

        foreach ($entries as $entry) {
            $changes = $entry['changes'] ?? [];
            if (! is_array($changes)) {
                continue;
            }

            foreach ($changes as $change) {
                $value = $change['value'] ?? [];
                if (! is_array($value)) {
                    continue;
                }

                $field = (string) ($change['field'] ?? '');
                if (in_array($field, [
                    'phone_number_quality_update',
                    'business_capability_update',
                    'account_update',
                    'message_template_quality_update',
                    'message_template_status_update',
                    'template_category_update',
                ], true)) {
                    try {
                        service('whatsAppConsent')->handleAccountWebhook($field, $value);
                    } catch (Throwable $e) {
                        log_message('error', 'WABA {field} webhook failed: {msg}', ['field' => $field, 'msg' => $e->getMessage()]);
                    }
                    continue;
                }

                if (! empty($value['messages']) && is_array($value['messages'])) {
                    $contactsMeta = $value['contacts'] ?? [];
                    $metadata     = is_array($value['metadata'] ?? null) ? $value['metadata'] : [];
                    foreach ($value['messages'] as $message) {
                        if (is_array($message)) {
                            $this->handleInboundMessage(
                                $message,
                                is_array($contactsMeta) ? $contactsMeta : [],
                                $metadata
                            );
                        }
                    }
                }

                if (! empty($value['statuses']) && is_array($value['statuses'])) {
                    foreach ($value['statuses'] as $status) {
                        if (is_array($status)) {
                            $this->handleStatusUpdate($status);
                        }
                    }
                }
            }
        }
    }

    /**
     * Page / Instagram Messaging webhook shape: entry[].messaging[].
     *
     * @param array<string, mixed> $payload
     */
    protected function processPageMessagingPayload(array $payload, ?string $forcedChannel = null): void
    {
        $entries = $payload['entry'] ?? [];
        if (! is_array($entries)) {
            return;
        }

        $settings    = new \App\Libraries\SettingsService();
        $failedLeads = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $pageId      = (string) ($entry['id'] ?? '');
            $failedLeads = array_merge($failedLeads, $this->processFacebookLeadChanges($entry, $pageId));

            $events = $entry['messaging'] ?? [];
            if (! is_array($events)) {
                continue;
            }

            foreach ($events as $event) {
                if (! is_array($event)) {
                    continue;
                }

                $this->handlePageMessagingEvent($event, $pageId, $forcedChannel, $settings);
            }
        }

        // Meta does not retry a 200 response: flag the log row so `facebook:retry-leads` can replay it.
        // Raised after every entry and messaging event is handled, so a failed lead never drops a message.
        if ($failedLeads !== []) {
            throw new \RuntimeException(\App\Commands\FacebookRetryLeads::ERROR_PREFIX . ' ' . implode(',', $failedLeads));
        }
    }

    /**
     * Facebook Lead Ads use entry.changes with field "leadgen", not entry.messaging.
     *
     * @param array<string, mixed> $entry
     *
     * @return list<string> leadgen ids whose lead could not be loaded and can be retried
     */
    protected function processFacebookLeadChanges(array $entry, string $pageId): array
    {
        $changes = $entry['changes'] ?? [];
        if (! is_array($changes)) {
            return [];
        }

        $leads  = new \App\Libraries\FacebookLeadService();
        $failed = [];
        foreach ($changes as $change) {
            if (! is_array($change) || (string) ($change['field'] ?? '') !== 'leadgen') {
                continue;
            }
            $value = is_array($change['value'] ?? null) ? $change['value'] : [];
            if ($pageId !== '' && trim((string) ($value['page_id'] ?? '')) === '') {
                $value['page_id'] = $pageId;
            }
            try {
                $result = $leads->ingest($value);
                if (empty($result['ok']) && ! empty($result['retryable'])) {
                    $failed[] = (string) ($value['leadgen_id'] ?? '?');
                }
            } catch (Throwable $e) {
                log_message('error', 'Facebook lead webhook failed: {msg}', ['msg' => $e->getMessage()]);
                $failed[] = (string) ($value['leadgen_id'] ?? '?');
            }
        }

        return $failed;
    }

    /**
     * @param array<string, mixed> $event
     */
    protected function handlePageMessagingEvent(
        array $event,
        string $pageId,
        ?string $forcedChannel,
        \App\Libraries\SettingsService $settings
    ): void {
        $senderId    = (string) ($event['sender']['id'] ?? '');
        $recipientId = (string) ($event['recipient']['id'] ?? '');
        if ($senderId === '') {
            return;
        }

        // Echo of our own outbound — skip creating duplicate inbound
        if (! empty($event['message']['is_echo'])) {
            $mid = (string) ($event['message']['mid'] ?? '');
            if ($mid !== '') {
                $existing = model(MessageModel::class)->findByExternalMessageId($mid);
                if ($existing !== null && ($existing['status'] ?? '') === 'sent') {
                    model(MessageModel::class)->update((int) $existing['id'], ['status' => 'delivered']);
                }
            }

            return;
        }

        // Delivery / read receipts
        if (! empty($event['delivery']['mids']) && is_array($event['delivery']['mids'])) {
            foreach ($event['delivery']['mids'] as $mid) {
                $this->handleStatusUpdate(['id' => (string) $mid, 'status' => 'delivered']);
            }

            return;
        }
        if (! empty($event['read'])) {
            // Mark latest outbound as read is approximate; skip bulk without mids
            return;
        }

        $message = $event['message'] ?? null;
        if (! is_array($message)) {
            return;
        }

        $channel = $forcedChannel;
        if ($channel === null) {
            // Heuristic: Instagram events often include message.reply_to.story or attachments of type story
            $channel = 'messenger';
            if (! empty($message['reply_to']['story']) || ($settings->getMetaConfig()['instagram_account_id'] ?? '') === $recipientId) {
                $channel = 'instagram';
            }
            // Prefer explicit enable flags: if only one channel enabled and page matches, use that
            if ($channel === 'messenger' && $settings->isInstagramInboxEnabled() && ! $settings->isMessengerInboxEnabled()) {
                $channel = 'instagram';
            }
        }

        if ($channel === 'instagram' && ! $settings->isInstagramInboxEnabled()) {
            log_message('notice', 'Instagram inbound ignored — inbox_instagram_enabled is off.');

            return;
        }
        if ($channel === 'messenger' && ! $settings->isMessengerInboxEnabled()) {
            log_message('notice', 'Messenger inbound ignored — inbox_messenger_enabled is off.');

            return;
        }

        $mid = (string) ($message['mid'] ?? '');
        $messages = model(MessageModel::class);
        if ($mid !== '' && $messages->findByExternalMessageId($mid) !== null) {
            return;
        }

        $text = (string) ($message['text'] ?? '');
        $type = 'text';
        $mediaUrl = null;
        $mediaId  = null;

        $attachments = $this->pageAttachments($message);
        if ($attachments !== []) {
            $type     = $attachments[0]['type'];
            $mediaUrl = $attachments[0]['url'];
            if ($text === '' && $mediaUrl !== '') {
                $text = '[' . $type . ']';
            }
        }

        $contactModel = model(ContactModel::class);
        $contact      = $contactModel->findOrCreateForChannel($channel, $senderId, [
            'name' => null,
        ]);
        $contactId = (int) $contact['id'];
        $now       = date('Y-m-d H:i:s');

        $conversation = model(ConversationModel::class)->findOrCreateForContact(
            $contactId,
            $channel,
            $pageId !== '' ? $pageId : null
        );

        try {
            $messageId = $messages->insert([
                'contact_id'          => $contactId,
                'conversation_id'     => (int) $conversation['id'],
                'channel'             => $channel,
                'direction'           => 'inbound',
                'message_type'        => $type,
                'external_message_id' => $mid !== '' ? $mid : null,
                'wa_message_id'       => $mid !== '' ? $mid : null,
                'wamid'               => $mid !== '' ? $mid : null,
                'content'             => $text !== '' ? $text : null,
                'media_url'           => $mediaUrl !== '' ? $mediaUrl : null,
                'media_id'            => $mediaId,
                'payload'             => $event,
                'status'              => 'received',
                'is_read'             => 0,
            ]);
        } catch (Throwable $e) {
            if ($mid !== '' && $messages->findByExternalMessageId($mid) !== null) {
                return;
            }

            throw $e;
        }
        if (! $messageId) {
            return;
        }

        // Further files of the same message get their own bubble; bots and automations run once, for the first row.
        $lastMessageId = $messageId;
        foreach (array_slice($attachments, 1) as $extra) {
            try {
                $extraId = $messages->insert([
                    'contact_id'      => $contactId,
                    'conversation_id' => (int) $conversation['id'],
                    'channel'         => $channel,
                    'direction'       => 'inbound',
                    'message_type'    => $extra['type'],
                    'content'         => $extra['url'] !== '' ? '[' . $extra['type'] . ']' : null,
                    'media_url'       => $extra['url'] !== '' ? $extra['url'] : null,
                    'payload'         => ['parent_message_id' => (int) $messageId],
                    'status'          => 'received',
                    'is_read'         => 0,
                ]);
                if ($extraId) {
                    $lastMessageId = $extraId;
                }
            } catch (Throwable $e) {
                log_message('error', 'Page messaging extra attachment not stored: {msg}', ['msg' => $e->getMessage()]);
            }
        }

        model(ConversationModel::class)->update((int) $conversation['id'], [
            'last_message_id' => $lastMessageId,
            'last_message_at' => $now,
            'status'          => 'open',
        ]);
        model(ConversationModel::class)->incrementUnread((int) $conversation['id']);

        $contactModel->update($contactId, [
            'last_message_at' => $now,
            'last_reply_at'   => $now,
        ]);

        try {
            $preview = trim(mb_substr($text, 0, 80));
            $name    = (string) ($contact['name'] ?? $senderId);
            $assign  = ! empty($contact['assigned_to']) ? (int) $contact['assigned_to'] : null;
            model(NotificationModel::class)->notifyChatUsers(
                $name !== '' ? $name : $senderId,
                trim(($senderId !== '' && $senderId !== $name ? $senderId . ' · ' : '') . ($preview !== '' ? $preview : '(' . $type . ')')),
                site_url('chat?contact_id=' . $contactId . '&channel=' . $channel),
                $assign
            );
        } catch (Throwable $e) {
            log_message('warning', 'Page messaging notification failed: {msg}', ['msg' => $e->getMessage()]);
        }

        // Keyword bot, same as the WhatsApp path (text only here).
        if ($type === 'text' && trim($text) !== '') {
            try {
                service('keywordBot')->matchAndReply($contactId, $text);
            } catch (Throwable $e) {
                log_message('error', 'Keyword bot error ({channel}): {msg}', ['channel' => $channel, 'msg' => $e->getMessage()]);
            }
        }

        try {
            service('automationEngine')->processTrigger($channel, [
                'contact_id'   => $contactId,
                'message_id'   => $messageId,
                'message_type' => $type,
                'content'      => $text,
                'from'         => $senderId,
                'channel'      => $channel,
                'source'       => $channel,
            ]);
            service('automationEngine')->processTrigger('message_received', [
                'contact_id'   => $contactId,
                'message_id'   => $messageId,
                'message_type' => $type,
                'content'      => $text,
                'from'         => $senderId,
                'channel'      => $channel,
                'source'       => $channel,
            ]);
            try {
                (new \App\Libraries\SequenceService())->onContactReply($contactId);
            } catch (\Throwable $e) {
                log_message('error', 'Sequence exit-on-reply failed: {msg}', ['msg' => $e->getMessage()]);
            }
        } catch (Throwable $e) {
            log_message('error', 'Page messaging automation error: {msg}', ['msg' => $e->getMessage()]);
        }
    }

    /**
     * Every file of a Messenger / Instagram message, in order.
     *
     * @param array<string, mixed> $message
     *
     * @return list<array{type: string, url: string}>
     */
    protected function pageAttachments(array $message): array
    {
        $list = [];
        foreach ((array) ($message['attachments'] ?? []) as $att) {
            if (! is_array($att) || $att === []) {
                continue;
            }
            $list[] = [
                'type' => strtolower((string) ($att['type'] ?? 'file')),
                'url'  => (string) ($att['payload']['url'] ?? ''),
            ];
        }

        return $list;
    }

    /**
     * @param array<string, mixed> $message
     * @param list<array<string, mixed>> $contactsMeta
     * @param array<string, mixed> $metadata Webhook value.metadata (phone_number_id, display_phone_number)
     */
    protected function handleInboundMessage(array $message, array $contactsMeta, array $metadata = []): void
    {
        $from = normalize_phone((string) ($message['from'] ?? ''));
        if ($from === '') {
            // A user who hides the number behind a username comes with from_user_id only. Contacts are keyed by
            // mobile number, so this message cannot be stored yet.
            log_message('error', 'Inbound WhatsApp message dropped: no sender phone number (type={type}, from_user_id={uid}, pnid={pnid}).', [
                'type' => (string) ($message['type'] ?? ''),
                'uid'  => ! empty($message['from_user_id']) ? 'present' : 'missing',
                'pnid' => (string) ($metadata['phone_number_id'] ?? ''),
            ]);

            return;
        }

        // An emoji reaction is not a customer message: no opt-in, no bots, no 24h window. It is not stored,
        // because any inbound row counts as a customer reply for the window and the response-time reports.
        if (($message['type'] ?? '') === 'reaction') {
            $this->handleReaction($message);

            return;
        }

        $settings      = new \App\Libraries\SettingsService();
        $pnid          = (string) ($metadata['phone_number_id'] ?? '');
        $displayPhone  = (string) ($metadata['display_phone_number'] ?? '');
        $sourceProvider = $settings->resolveProviderFromPhoneNumberId(
            $pnid !== '' ? $pnid : null,
            $displayPhone !== '' ? $displayPhone : null
        );
        $activeProvider = $settings->getWhatsAppProvider();
        // Auto-replies (keywords + workflows) ONLY for Settings → active provider's number.
        $autoReplyAllowed = ($sourceProvider === $activeProvider);

        $waMessageId = (string) ($message['id'] ?? '');
        $messages    = model(MessageModel::class);

        if ($waMessageId !== '' && $messages->findByWaMessageId($waMessageId) !== null) {
            return; // idempotent
        }

        $profileName = null;
        foreach ($contactsMeta as $c) {
            if (normalize_phone((string) ($c['wa_id'] ?? '')) === $from) {
                $profileName = $c['profile']['name'] ?? null;
                break;
            }
        }

        $contactModel = model(ContactModel::class);
        $isNewContact = false;

        try {
            // Also matches soft-deleted rows and revives them, so a number that was removed
            // from Contacts still lands back in the inbox when it messages again.
            $contact = $contactModel->findOrCreateForChannel('whatsapp', $from, [
                'name'   => $profileName,
                'mobile' => $from,
            ], $isNewContact);
        } catch (Throwable $e) {
            log_message('error', 'Inbound contact resolve failed for {from}: {msg}', [
                'from' => $from,
                'msg'  => $e->getMessage(),
            ]);

            return;
        }

        $contactId = (int) ($contact['id'] ?? 0);
        if ($contactId <= 0) {
            return;
        }

        if ($isNewContact && $autoReplyAllowed) {
            try {
                service('automationEngine')->processTrigger('contact_created', [
                    'contact_id' => $contactId,
                    'contact'    => $contact,
                    'from'       => $from,
                    'source'     => 'whatsapp',
                    'channel'    => 'whatsapp',
                    'provider'   => $activeProvider,
                ]);
            } catch (Throwable $e) {
                log_message('error', 'contact_created automation error: {msg}', ['msg' => $e->getMessage()]);
            }
        }

        $parsed = $this->extractMessageContent($message);
        $now    = date('Y-m-d H:i:s');

        $mediaUrl = null;
        if (! empty($parsed['media_id'])) {
            $mediaUrl = $this->storeInboundMedia((string) $parsed['media_id'], $sourceProvider);
        }

        // Ad / product image from a click-to-WhatsApp referral expires on Meta's CDN: keep our own copy.
        if (! empty($message['referral']['image_url'])) {
            $localRef = $this->storeReferralImage((string) $message['referral']['image_url']);
            if ($localRef !== null) {
                $message['referral']['source_image_url'] = $message['referral']['image_url'];
                $message['referral']['image_url']        = $localRef;
            }
        }

        $conversation = model(ConversationModel::class)->findOrCreateForContact($contactId, 'whatsapp');

        try {
            $messageId = $messages->insert([
                'contact_id'          => $contactId,
                'conversation_id'     => (int) $conversation['id'],
                'channel'             => 'whatsapp',
                'direction'           => 'inbound',
                'message_type'        => $parsed['type'],
                'wa_message_id'       => $waMessageId !== '' ? $waMessageId : null,
                'wamid'               => $waMessageId !== '' ? $waMessageId : null,
                'external_message_id' => $waMessageId !== '' ? $waMessageId : null,
                'content'             => $parsed['content'],
                'media_url'           => $mediaUrl,
                'media_id'            => $parsed['media_id'],
                'payload'             => [
                    'message'  => $message,
                    'metadata' => $metadata,
                    'provider' => $sourceProvider,
                ],
                'status'              => 'received',
                'is_read'             => 0,
            ]);
        } catch (Throwable $e) {
            // A parallel Meta retry stored the same wa_message_id first (unique index): skip automations.
            if ($waMessageId !== '' && $messages->findByWaMessageId($waMessageId) !== null) {
                log_message('notice', 'Duplicate inbound WhatsApp message {id} skipped.', ['id' => $waMessageId]);

                return;
            }

            throw $e;
        }
        if (! $messageId) {
            return;
        }

        $convUpdate = [
            'last_message_id' => $messageId,
            'last_message_at' => $now,
            'status'          => 'open',
        ];
        // Click-to-WhatsApp ad: Meta adds `referral` to the first message after the click.
        // First touch wins. The key exists only when the column does, so older databases are skipped.
        $adId = is_array($message['referral'] ?? null) ? trim((string) ($message['referral']['source_id'] ?? '')) : '';
        if ($adId !== '' && array_key_exists('ctwa_referral', $conversation) && trim((string) $conversation['ctwa_referral']) === '') {
            $convUpdate['ctwa_referral'] = mb_substr($adId, 0, 255);
        }
        // The click id Meta needs for the Conversions API (first touch wins, same as the ad id).
        $clickId = is_array($message['referral'] ?? null) ? trim((string) ($message['referral']['ctwa_clid'] ?? '')) : '';
        if ($clickId !== '' && array_key_exists('ctwa_clid', $conversation) && trim((string) $conversation['ctwa_clid']) === '') {
            $convUpdate['ctwa_clid'] = mb_substr($clickId, 0, 255);
        }

        // First-response target: start the clock when nobody is waiting yet; any reply clears it (MessageModel).
        $inboxRules = new InboxRules();
        $slaMinutes = $inboxRules->slaMinutes();
        if ($slaMinutes > 0 && array_key_exists('frt_due_at', $conversation) && empty($conversation['frt_due_at'])) {
            $convUpdate['frt_due_at'] = InboxStatus::defaultFrtDueAt($slaMinutes);
        }

        // Auto-assign: a chat nobody owns goes to the least busy agent in the pool.
        if (empty($conversation['assigned_to']) && empty($contact['assigned_to'])) {
            $agentId = $inboxRules->pickAgent();
            if ($agentId !== null) {
                $convUpdate['assigned_to'] = $agentId;
                $contactModel->update($contactId, ['assigned_to' => $agentId]);
                $contact['assigned_to'] = $agentId;
            }
        }

        model(ConversationModel::class)->update((int) $conversation['id'], $convUpdate);
        model(ConversationModel::class)->incrementUnread((int) $conversation['id']);
        try {
            $scoring = new \App\Libraries\LeadScoring();
            $scoring->add($contactId, 'message');
            if (isset($convUpdate['ctwa_referral'])) {
                $scoring->add($contactId, 'ad_lead');
            }
            if (isset($convUpdate['ctwa_clid'])) {
                // First message after an ad click: tell Meta a lead came in (queued, sent by capi:send).
                (new \App\Libraries\MetaConversionsService())->queue('Lead', $contactId, 'c' . (int) $conversation['id']);
            }
        } catch (Throwable $e) {
            log_message('warning', 'Lead scoring / CAPI queue failed: {msg}', ['msg' => $e->getMessage()]);
        }

        $contactModel->update($contactId, [
            'last_message_at' => $now,
            'last_reply_at'   => $now,
        ]);

        if ($adId !== '') {
            $this->markAdContact($contactId);
        }

        (new OutgoingWebhooks())->dispatch('message.received', [
            'message_id'      => (int) $messageId,
            'conversation_id' => (int) $conversation['id'],
            'channel'         => 'whatsapp',
            'type'            => (string) ($parsed['type'] ?? ''),
            'text'            => (string) ($parsed['content'] ?? ''),
            'media_url'       => $mediaUrl,
            'received_at'     => $now,
            'contact'         => [
                'id'     => $contactId,
                'name'   => (string) ($contact['name'] ?? ''),
                'mobile' => $from,
            ],
        ]);

        // Header bell — notify assigned agent or chat staff
        try {
            $preview = trim(mb_substr((string) ($parsed['content'] ?? ''), 0, 80));
            $name    = (string) ($contact['name'] ?? $from);
            $assign  = ! empty($contact['assigned_to']) ? (int) $contact['assigned_to'] : null;
            model(NotificationModel::class)->notifyChatUsers(
                $name !== '' ? $name : $from,
                trim(($from !== '' && $from !== $name ? $from . ' · ' : '') . ($preview !== '' ? $preview : '(' . ($parsed['type'] ?? 'message') . ')')),
                site_url('chat?contact_id=' . $contactId),
                $assign
            );
        } catch (Throwable $e) {
            log_message('warning', 'Inbound notification failed: {msg}', ['msg' => $e->getMessage()]);
        }

        // WhatsApp policy: STOP / START win over every bot and automation.
        $consent       = service('whatsAppConsent');
        $isButtonTap   = in_array((string) ($parsed['type'] ?? ''), ['button', 'interactive'], true);
        $buttonPayload = (string) ($parsed['reply_id'] ?? '');
        $consentText   = trim((string) ($parsed['content'] ?? ''));
        $consentIntent = $isButtonTap
            ? $consent->detectButtonIntent($consentText, $buttonPayload)
            : $consent->detectIntent($consentText);
        if (in_array($consentIntent, [WhatsAppConsentService::INTENT_OPT_OUT, WhatsAppConsentService::INTENT_OPT_IN], true)) {
            $consent->handleConsentKeyword(
                $contact,
                $consentText,
                $activeProvider,
                $autoReplyAllowed,
                $isButtonTap,
                $buttonPayload
            );

            return;
        }

        // Any other inbound WhatsApp message from the customer records opt-in
        // (new or existing contact). STOP / opted-out contacts are left alone.
        if ($consent->optInFromInboundMessage($contact, 'whatsapp_inbound')) {
            $fresh = $contactModel->find($contactId);
            if (is_array($fresh)) {
                $contact = $fresh;
            }
        }

        // CSAT: a bare 1-5 right after the satisfaction question is the answer, not a new request for the bots.
        if ($autoReplyAllowed && ($parsed['type'] ?? '') === 'text'
            && (new CsatSurvey())->tryRecord($contactId, (string) ($parsed['content'] ?? '')) !== null) {
            return;
        }

        // Reply to an open workflow "Ask question": continue that flow instead of starting new ones.
        if ($autoReplyAllowed) {
            try {
                $wa = service('whatsApp');
                $wa->forceProvider($activeProvider);
                if (($parsed['type'] ?? '') === 'image' && service('automationEngine')->handleAwaitedImage($contactId, [
                    'message_id' => (int) $messageId,
                    'media_id'   => (string) ($parsed['media_id'] ?? ''),
                    'media_url'  => (string) ($parsed['media_url'] ?? ''),
                ])) {
                    return;
                }
                if (service('automationEngine')->handleAwaitedReply($contactId, [
                    'content'      => (string) ($parsed['content'] ?? ''),
                    'reply_id'     => (string) ($parsed['reply_id'] ?? ''),
                    'message_type' => (string) ($parsed['type'] ?? ''),
                    'message_id'   => (int) $messageId,
                ])) {
                    service('queueService')->processBatch(30);

                    return;
                }
            } catch (Throwable $e) {
                log_message('error', 'Workflow question reply error: {msg}', ['msg' => $e->getMessage()]);
            }
        }

        // Only when the tenant enabled automatic opt-in requests; at most once per contact.
        if ($autoReplyAllowed) {
            $consent->requestConsentIfPending($contactModel->find($contactId) ?? $contact, $activeProvider);
        }

        // Keyword bot — only when inbound number matches Settings → active provider
        $keywordText = trim((string) ($parsed['content'] ?? ''));
        $replyId     = (string) ($parsed['reply_id'] ?? '');
        $msgType     = (string) ($parsed['type'] ?? '');
        $captionTypes = ['text', 'image', 'video', 'document'];
        $runKeywordMatch = $keywordText !== '' && in_array($msgType, $captionTypes, true);

        if (! $autoReplyAllowed) {
            log_message('notice', 'Skip keyword/automation reply: inbound via {source} but Settings active is {active} (pnid={pnid} phone={phone}).', [
                'source' => $sourceProvider,
                'active' => $activeProvider,
                'pnid'   => $pnid,
                'phone'  => (string) ($metadata['display_phone_number'] ?? ''),
            ]);
        }

        $botMatched = false;
        if ($autoReplyAllowed && ($replyId !== '' || $runKeywordMatch)) {
            try {
                $bot = service('keywordBot');
                // Always send with Settings → active provider (not the other WABA).
                $bot->setSendProvider($activeProvider);
                if ($replyId !== '' && preg_match('/^kw_(\d+)$/', $replyId, $m)) {
                    $botMatched = ! empty($bot->replyByKeywordId($contactId, (int) $m[1])['matched']);
                } elseif ($runKeywordMatch) {
                    $botMatched = ! empty($bot->matchAndReply($contactId, $keywordText)['matched']);
                }
            } catch (Throwable $e) {
                log_message('error', 'Keyword bot error ({provider}): {msg}', [
                    'provider' => $activeProvider,
                    'msg'      => $e->getMessage(),
                ]);
            }
        }

        // Automation triggers — same gate: active provider number only
        if (! $autoReplyAllowed) {
            return;
        }

        // Policy: automated chats must offer a direct path to a person.
        if (! $botMatched && $consentIntent === WhatsAppConsentService::INTENT_HUMAN) {
            $consent->escalateToHuman($contact, $activeProvider);

            return;
        }

        (new \App\Libraries\CampaignReplies())->onInbound($contactId, [
            'message_id'   => $messageId,
            'message_type' => $msgType,
            'content'      => $parsed['content'],
            'from'         => $from,
            'provider'     => $activeProvider,
        ]);

        try {
            $wa = service('whatsApp');
            $wa->forceProvider($activeProvider);

            $autoRes1 = service('automationEngine')->processTrigger('message_received', [
                'contact_id'   => $contactId,
                'message_id'   => $messageId,
                'message_type' => $msgType,
                'content'      => $parsed['content'],
                'caption'      => $keywordText,
                'from'         => $from,
                'provider'     => $activeProvider,
            ]);
            try {
                (new \App\Libraries\SequenceService())->onContactReply($contactId);
            } catch (\Throwable $e) {
                log_message('error', 'Sequence exit-on-reply failed: {msg}', ['msg' => $e->getMessage()]);
            }

            log_message('info', 'Inbound WhatsApp automation: contact {c} text "{t}" matched={m} executed={x} errors={e} (source={s}, active={a})', [
                'c' => $contactId,
                't' => mb_substr($keywordText, 0, 60),
                'm' => (int) ($autoRes1['matched'] ?? 0),
                'x' => (int) ($autoRes1['executed'] ?? 0),
                'e' => json_encode($autoRes1['errors'] ?? []),
                's' => $sourceProvider,
                'a' => $activeProvider,
            ]);

            $autoRes2 = ['matched' => 0, 'executed' => 0];
            // Keyword bot already answered — a second keyword-flow reply is a duplicate.
            if ($runKeywordMatch && ! $botMatched) {
                $autoRes2 = service('automationEngine')->processTrigger('keyword', [
                    'contact_id'   => $contactId,
                    'content'      => $keywordText,
                    'text'         => $keywordText,
                    'caption'      => $keywordText,
                    'message_type' => $msgType,
                    'provider'     => $activeProvider,
                ]);
            }

            // Flush automation replies and process due delays immediately so WhatsApp users get answers without waiting for cron
            try {
                service('automationEngine')->processDelayedJobs();
                service('queueService')->processBatch(30);
            } catch (Throwable $qe) {
                log_message('error', 'Post-automation queue flush failed: {msg}', ['msg' => $qe->getMessage()]);
            }

            // AI Smart Assistant / Fallback:
            // When neither Keyword Bot nor Automation workflows triggered, invoke AI
            $hasExecutedAction = ($autoRes1['executed'] ?? 0) > 0 || ($autoRes2['executed'] ?? 0) > 0;

            // Outside business hours: one away message per conversation, sent instead of the AI fallback.
            $awaySent = false;
            if (! $botMatched && ! $hasExecutedAction) {
                $hours = new BusinessHours();
                if ($hours->shouldSendAway((int) $conversation['id'])) {
                    $this->sendAutoReplyText($contactId, (int) $conversation['id'], $from, 'whatsapp', $activeProvider, $hours->awayMessage());
                    $awaySent = true;
                }
            }

            if (! $awaySent && ! $botMatched && ! $hasExecutedAction && $runKeywordMatch) {
                $this->handleAiAutoReply($contactId, (int) $conversation['id'], $keywordText, $from, 'whatsapp', $activeProvider);
            }
        } catch (Throwable $e) {
            log_message('error', 'Automation trigger error: {msg}', ['msg' => $e->getMessage()]);
        } finally {
            try {
                service('whatsApp')->clearForcedProvider();
            } catch (Throwable $ignored) {
            }
        }
    }

    /** Customer's emoji reaction, kept on the message it reacts to. An empty emoji means it was removed. */
    protected function handleReaction(array $message): void
    {
        $targetId = (string) ($message['reaction']['message_id'] ?? '');
        if ($targetId === '') {
            return;
        }

        $messages = model(MessageModel::class);
        $target   = $messages->findByWaMessageId($targetId);
        if ($target === null) {
            return;
        }

        $payload             = is_array($target['payload'] ?? null) ? $target['payload'] : [];
        $payload['reaction'] = (string) ($message['reaction']['emoji'] ?? '');
        $messages->update((int) $target['id'], ['payload' => $payload]);
    }

    /**
     * @param array<string, mixed> $status
     */
    protected function handleStatusUpdate(array $status): void
    {
        $waId   = (string) ($status['id'] ?? '');
        $state  = strtolower((string) ($status['status'] ?? ''));
        $errors = $status['errors'] ?? null;

        if ($waId === '' || $state === '') {
            return;
        }

        $map = [
            'sent'      => 'sent',
            'delivered' => 'delivered',
            'read'      => 'read',
            'failed'    => 'failed',
        ];

        if (! isset($map[$state])) {
            return;
        }

        try {
            (new \App\Libraries\WalletService())->settleFromStatus($status);
        } catch (Throwable $e) {
            log_message('error', 'Wallet settle failed: {msg}', ['msg' => $e->getMessage()]);
        }

        $newStatus = $map[$state];
        $messages  = model(MessageModel::class);
        $message   = $messages->findByWaMessageId($waId);
        if ($message === null) {
            $message = $messages->findByExternalMessageId($waId);
        }

        if ($message !== null && \App\Libraries\WhatsAppDeliveryStatus::shouldAdvance((string) ($message['status'] ?? ''), $newStatus)) {
            $update = ['status' => $newStatus];
            if ($newStatus === 'failed' && is_array($errors) && isset($errors[0])) {
                $update['error_code']    = (string) ($errors[0]['code'] ?? '');
                $update['error_message'] = (string) ($errors[0]['title'] ?? $errors[0]['message'] ?? 'Failed');
            }
            $messages->update((int) $message['id'], $update);

            (new OutgoingWebhooks())->dispatch('message.status', [
                'message_id'    => (int) $message['id'],
                'wa_message_id' => $waId,
                'contact_id'    => (int) $message['contact_id'],
                'campaign_id'   => ! empty($message['campaign_id']) ? (int) $message['campaign_id'] : null,
                'status'        => $newStatus,
                'error'         => $newStatus === 'failed' ? ($update['error_message'] ?? null) : null,
            ]);

            if (! empty($message['campaign_id'])) {
                model(CampaignModel::class)->updateStats((int) $message['campaign_id']);
            }
        }

        $ccModel = model(CampaignContactModel::class);

        // External (Cheerio) bulk campaigns return no per-message id, so the recipient row has no
        // wa_message_id yet. Link the first status of a message to the recipient's latest open campaign row.
        // A status for a message we stored ourselves (chat, automation, API) is never a bulk campaign send.
        if ($message === null && $ccModel->where('wa_message_id', $waId)->countAllResults() === 0) {
            try {
                $recipient = normalize_phone((string) ($status['recipient_id'] ?? ''));
                $contact   = $recipient !== '' ? model(ContactModel::class)->findByMobile($recipient) : null;
                if (is_array($contact) && ! empty($contact['id'])) {
                    $open = $ccModel->where('contact_id', (int) $contact['id'])
                        ->whereIn('status', ['sent', 'delivered'])
                        ->groupStart()->where('wa_message_id', null)->orWhere('wa_message_id', '')->groupEnd()
                        ->where('updated_at >=', date('Y-m-d H:i:s', time() - 3 * 86400))
                        ->orderBy('id', 'DESC')
                        ->first();
                    if (is_array($open)) {
                        $ccModel->update((int) $open['id'], ['wa_message_id' => $waId]);
                    }
                }
            } catch (Throwable $e) {
                log_message('warning', 'Campaign status link failed: {msg}', ['msg' => $e->getMessage()]);
            }
        }

        $ccModel->updateStatusByWaMessageId($waId, $newStatus);

        // Also update by joining if wa_message_id was set on send
        $cc = $ccModel->where('wa_message_id', $waId)->first();
        if ($cc !== null && ! empty($cc['campaign_id'])) {
            if ($newStatus === 'failed'
                && strtolower((string) ($cc['status'] ?? '')) === 'failed'
                && is_array($errors)
                && isset($errors[0])
            ) {
                $ccModel->update((int) $cc['id'], [
                    'error_message' => (string) ($errors[0]['title'] ?? 'Failed'),
                ]);
            }
            model(CampaignModel::class)->updateStats((int) $cc['campaign_id']);
        }

        // Keep message_queue status accurate on delivery failure
        if ($newStatus === 'failed') {
            $errText = (string) ($errors[0]['title'] ?? $errors[0]['message'] ?? 'Delivery failed');
            db_connect()->table('message_queue')->where('wa_message_id', $waId)->update([
                'status'        => 'failed',
                'error_message' => $errText,
                'updated_at'    => date('Y-m-d H:i:s'),
            ]);
        }

        if ($newStatus === 'failed' && is_array($errors) && isset($errors[0]['code'])) {
            $contactId = (int) ($message['contact_id'] ?? $cc['contact_id'] ?? 0);
            if ($contactId > 0) {
                try {
                    service('whatsAppConsent')->applyDeliveryFailure(
                        $contactId,
                        (string) $errors[0]['code'],
                        (string) ($errors[0]['title'] ?? $errors[0]['message'] ?? '')
                    );
                } catch (Throwable $e) {
                    log_message('error', 'Delivery failure policy update failed: {msg}', ['msg' => $e->getMessage()]);
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $message
     *
     * @return array{type: string, content: string, media_id: ?string}
     */
    protected function extractMessageContent(array $message): array
    {
        $type = (string) ($message['type'] ?? 'text');

        return match ($type) {
            'text' => [
                'type'     => 'text',
                'content'  => (string) ($message['text']['body'] ?? ''),
                'media_id' => null,
            ],
            'image' => [
                'type'     => 'image',
                'content'  => (string) ($message['image']['caption'] ?? ''),
                'media_id' => $message['image']['id'] ?? null,
            ],
            'document' => [
                'type'     => 'document',
                'content'  => (string) ($message['document']['filename'] ?? $message['document']['caption'] ?? ''),
                'media_id' => $message['document']['id'] ?? null,
            ],
            'audio' => [
                'type'     => 'audio',
                'content'  => '',
                'media_id' => $message['audio']['id'] ?? null,
            ],
            'video' => [
                'type'     => 'video',
                'content'  => (string) ($message['video']['caption'] ?? ''),
                'media_id' => $message['video']['id'] ?? null,
            ],
            'location' => [
                'type'     => 'location',
                'content'  => $this->locationContent((array) ($message['location'] ?? [])),
                'media_id' => null,
            ],
            'button' => [
                'type'     => 'button',
                'content'  => (string) ($message['button']['text'] ?? $message['button']['payload'] ?? ''),
                'media_id' => null,
                'reply_id' => (string) ($message['button']['payload'] ?? ''),
            ],
            'interactive' => [
                'type'     => 'interactive',
                'content'  => (string) (
                    $message['interactive']['button_reply']['title']
                    ?? $message['interactive']['list_reply']['title']
                    ?? ''
                ),
                'media_id' => null,
                'reply_id' => (string) (
                    $message['interactive']['button_reply']['id']
                    ?? $message['interactive']['list_reply']['id']
                    ?? ''
                ),
            ],
            default => [
                'type'     => $type,
                'content'  => '',
                'media_id' => null,
                'reply_id' => null,
            ],
        };
    }

    /**
     * Text for a shared location: place name, address and a Google Maps link.
     *
     * @param array<string, mixed> $location
     */
    protected function locationContent(array $location): string
    {
        if (! is_numeric($location['latitude'] ?? null) || ! is_numeric($location['longitude'] ?? null)) {
            return '';
        }

        $lines = [];
        foreach (['name', 'address'] as $key) {
            $value = trim((string) ($location[$key] ?? ''));
            if ($value !== '') {
                $lines[] = $value;
            }
        }
        $lines[] = 'https://www.google.com/maps?q=' . sprintf('%.7F', (float) $location['latitude']) . ',' . sprintf('%.7F', (float) $location['longitude']);

        return implode("\n", $lines);
    }

    /**
     * Copy a click-to-WhatsApp ad image (Meta/Facebook CDN only) into local media; return serve URL or null.
     */
    protected function storeReferralImage(string $url): ?string
    {
        $parts = parse_url($url);
        $host  = strtolower((string) ($parts['host'] ?? ''));
        if (($parts['scheme'] ?? '') !== 'https' || $host === ''
            || ! preg_match('/(^|\.)(fbcdn\.net|facebook\.com|fb\.com|cdninstagram\.com)$/', $host)) {
            return null;
        }

        try {
            $res = service('curlrequest')->get($url, ['timeout' => 10, 'http_errors' => false, 'allow_redirects' => false]);
            $body = (string) $res->getBody();
            if ($res->getStatusCode() !== 200 || $body === '' || strlen($body) > 5 * 1024 * 1024) {
                return null;
            }
            $mime = strtolower((string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($body));
            $ext  = match ($mime) {
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
                'image/avif' => 'avif',
                default => '',
            };
            if ($ext === '') {
                return null;
            }
            $dir = WRITEPATH . 'uploads/media/';
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $filename = 'ref_' . bin2hex(random_bytes(8)) . '.' . $ext;

            return file_put_contents($dir . $filename, $body) === false ? null : site_url('media/serve/' . $filename);
        } catch (Throwable $e) {
            log_message('warning', 'Referral image download failed: {msg}', ['msg' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Download inbound media (Meta or Cheerio) and store locally; return serve URL or null on failure.
     * Media ids belong to the receiving number's provider, so download through that provider.
     */
    protected function storeInboundMedia(string $mediaId, ?string $provider = null): ?string
    {
        $api = null;
        try {
            $api = service('whatsApp');
            if ($provider !== null && $provider !== '' && method_exists($api, 'forceProvider')) {
                $api->forceProvider($provider);
            }
            $downloaded = $api->downloadMedia($mediaId);
            $body       = (string) ($downloaded['content'] ?? $downloaded['contents'] ?? '');
            if ($body === '') {
                log_message('warning', 'Inbound media {id} downloaded empty.', ['id' => $mediaId]);

                return null;
            }
            $mime = strtolower((string) ($downloaded['mime_type'] ?? 'application/octet-stream'));
            $ext  = match (true) {
                str_contains($mime, 'jpeg'), str_contains($mime, 'jpg') => 'jpg',
                str_contains($mime, 'png') => 'png',
                str_contains($mime, 'webp') => 'webp',
                str_contains($mime, 'gif') => 'gif',
                str_contains($mime, 'pdf') => 'pdf',
                str_contains($mime, 'mp4') => 'mp4',
                str_contains($mime, '3gpp') => '3gp',
                str_contains($mime, 'ogg') => 'ogg',
                str_contains($mime, 'aac') => 'aac',
                str_contains($mime, 'amr') => 'amr',
                str_contains($mime, 'mpeg'), str_contains($mime, 'mp3') => 'mp3',
                str_contains($mime, 'spreadsheetml') => 'xlsx',
                str_contains($mime, 'wordprocessingml') => 'docx',
                str_contains($mime, 'presentationml') => 'pptx',
                str_contains($mime, 'ms-excel') => 'xls',
                str_contains($mime, 'msword') => 'doc',
                str_contains($mime, 'text/csv') => 'csv',
                str_contains($mime, 'text/plain') => 'txt',
                default => 'bin',
            };

            $dir = WRITEPATH . 'uploads/media/';
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }

            $filename = 'in_' . bin2hex(random_bytes(8)) . '.' . $ext;
            if (file_put_contents($dir . $filename, $body) === false) {
                return null;
            }

            return site_url('media/serve/' . $filename);
        } catch (Throwable $e) {
            log_message('warning', 'Inbound media download failed: {msg}', ['msg' => $e->getMessage()]);

            return null;
        } finally {
            if ($api !== null && $provider !== null && $provider !== '' && method_exists($api, 'clearForcedProvider')) {
                try {
                    $api->clearForcedProvider();
                } catch (Throwable) {
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected function detectEventType(array $payload): string
    {
        $object = (string) ($payload['object'] ?? '');
        if ($object === 'page' || $object === 'instagram') {
            $changes = $payload['entry'][0]['changes'] ?? [];
            if (is_array($changes)) {
                foreach ($changes as $change) {
                    if (is_array($change) && (string) ($change['field'] ?? '') === 'leadgen') {
                        return 'leadgen';
                    }
                }
            }
            $messaging = $payload['entry'][0]['messaging'][0] ?? [];
            if (is_array($messaging) && ! empty($messaging['message'])) {
                return 'page_messages';
            }
            if (is_array($messaging) && ! empty($messaging['delivery'])) {
                return 'page_delivery';
            }
            if (is_array($messaging) && ! empty($messaging['read'])) {
                return 'page_read';
            }

            return $object;
        }

        $entries = $payload['entry'][0]['changes'][0]['value'] ?? [];
        if (! empty($entries['messages'])) {
            return 'messages';
        }
        if (! empty($entries['statuses'])) {
            return 'statuses';
        }

        return $object !== '' ? $object : 'unknown';
    }

    /**
     * AI-powered auto-reply with strict anti-ban, anti-loop, and rate limit guardrails.
     */
    protected function handleAiAutoReply(int $contactId, int $conversationId, string $userMessage, string $from, string $channel, string $activeProvider): void
    {
        try {
            $aiService = service('aiService');
            if (! $aiService->isConfigured()) {
                return;
            }

            $contactModel = model(ContactModel::class);
            $contact = $contactModel->find($contactId);
            if (! is_array($contact)) {
                return;
            }

            $convModel = model(ConversationModel::class);
            $conversation = $convModel->find($conversationId);
            if (! is_array($conversation)) {
                return;
            }

            // Strict anti-ban safety gate (opt-out, 24h window, consecutive limit, agent active)
            $gate = $aiService->canReply($contact, $conversation, $userMessage);
            if (! $gate['allowed']) {
                log_message('notice', 'AI reply skipped for contact #{cid} ({phone}): reason={reason}', [
                    'cid'    => $contactId,
                    'phone'  => $from,
                    'reason' => $gate['reason'],
                ]);

                if ($gate['reason'] === 'human_requested') {
                    // Customer asked for a person: escalateToHuman() notifies and replies; handoff() assigns and pauses the bot.
                    service('whatsAppConsent')->escalateToHuman($contact, $activeProvider);
                    $aiService->handoff($contact, $conversation, 'The customer asked for a person.', false);
                } elseif ($gate['reason'] === 'consecutive_limit_reached') {
                    $aiService->handoff($contact, $conversation, 'The bot reached its reply limit. Please take over.');
                }

                return;
            }

            // Load last 4 messages for conversational context
            $messagesModel = model(MessageModel::class);
            $recent = $messagesModel->where('contact_id', $contactId)
                ->orderBy('id', 'DESC')
                ->findAll(4);
            $recent = array_reverse($recent);

            $reply = $aiService->generateReply($userMessage, $contact, $conversation, $recent);
            if ($reply === null || trim($reply) === '') {
                return;
            }

            // The model could not answer: tell the customer a person will reply and pass the chat on.
            if (str_contains($reply, AiService::HANDOFF_TOKEN)) {
                $handoffText = $aiService->handoffMessage();
                if ($handoffText !== '') {
                    $this->sendAutoReplyText($contactId, $conversationId, $from, $channel, $activeProvider, $handoffText);
                }
                $aiService->handoff($contact, $conversation, 'The bot could not answer this question.');

                return;
            }

            $this->sendAutoReplyText($contactId, $conversationId, $from, $channel, $activeProvider, $reply);
        } catch (Throwable $e) {
            log_message('error', 'AI auto-reply handler failed: {msg}', ['msg' => $e->getMessage()]);
        }
    }

    /**
     * Send a free-text automated reply on the active provider and record it in the inbox.
     * Callers guard against errors; this only runs right after an inbound message (24h window open).
     */
    protected function sendAutoReplyText(int $contactId, int $conversationId, string $from, string $channel, string $activeProvider, string $text): void
    {
        $wa = service('whatsApp');
        $wa->forceProvider($activeProvider);

        $sendRes = $wa->sendText($from, $text);
        $wamid   = (string) ($sendRes['messages'][0]['id'] ?? $sendRes['id'] ?? '');

        $replyMsgId = model(MessageModel::class)->insert([
            'contact_id'          => $contactId,
            'conversation_id'     => $conversationId,
            'channel'             => $channel,
            'direction'           => 'outbound',
            'message_type'        => 'text',
            'external_message_id' => $wamid !== '' ? $wamid : null,
            'wa_message_id'       => $wamid !== '' ? $wamid : null,
            'wamid'               => $wamid !== '' ? $wamid : null,
            'content'             => $text,
            'status'              => 'sent',
            'is_read'             => 1,
        ]);

        model(ConversationModel::class)->update($conversationId, [
            'last_message_id' => $replyMsgId,
            'last_message_at' => date('Y-m-d H:i:s'),
            'status'          => 'open',
        ]);
    }

    /**
     * A contact who wrote from a Click-to-WhatsApp ad is found in Contacts like any other ad lead:
     * by the "WhatsApp Ad Lead" group and, when it has no source yet, by the source filter.
     */
    private function markAdContact(int $contactId): void
    {
        try {
            $contacts = model(ContactModel::class);
            $contact  = $contacts->find($contactId);
            if (! is_array($contact)) {
                return;
            }
            $custom = $contact['custom_fields'] ?? [];
            if (is_string($custom)) {
                $custom = json_decode($custom, true);
            }
            $custom = is_array($custom) ? $custom : [];
            if (trim((string) ($custom['source'] ?? '')) === '') {
                $custom['source'] = 'WhatsApp ad';
                $contacts->update($contactId, ['custom_fields' => $custom]);
            }

            $tagModel = model(\App\Models\TagModel::class);
            $tag      = $tagModel->findOrCreateByName('WhatsApp Ad Lead', '#25D366');
            if (! empty($tag['id'])) {
                $tagModel->attachContact((int) $tag['id'], $contactId);
            }
        } catch (Throwable $e) {
            log_message('warning', 'Marking WhatsApp ad contact failed: {msg}', ['msg' => $e->getMessage()]);
        }
    }

}
