<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\MetaGraph;
use Config\Services;
use Config\WhatsApp as WhatsAppConfig;
use RuntimeException;
use Throwable;

/**
 * Meta Page Messaging API for Instagram DMs and Facebook Messenger.
 *
 * Uses Page Access Token (not WhatsApp Cloud token).
 */
class MetaPageMessagingAPI
{
    protected SettingsService $settings;
    protected WhatsAppConfig $config;

    protected string $pageAccessToken = '';
    protected string $pageId = '';
    protected string $apiVersion = '';
    protected string $graphBaseUrl = 'https://graph.facebook.com';

    public function __construct(?SettingsService $settings = null, ?WhatsAppConfig $config = null)
    {
        $this->settings = $settings ?? new SettingsService();
        $this->config   = $config ?? config(WhatsAppConfig::class);
        $this->loadCredentials();
    }

    public function loadCredentials(): void
    {
        $meta = $this->settings->getMetaConfig();

        $this->pageAccessToken = (string) ($meta['page_access_token'] ?? '');
        $this->pageId          = (string) ($meta['page_id'] ?? '');
        $this->apiVersion      = MetaGraph::usable((string) ($meta['api_version'] ?? ''));
        $this->graphBaseUrl    = rtrim((string) ($meta['graph_base_url'] ?? 'https://graph.facebook.com'), '/');
    }

    /**
     * Work as one of the connected Pages (meta_pages), e.g. the Page a lead or message came from.
     * Returns false when this client has no such Page; the default Page from Settings stays in use then.
     * The Page of Settings is the default, so single-Page clients behave as before.
     * An Instagram account id also works (Instagram chats store it): its linked Page is used.
     */
    public function usePage(string $pageId): bool
    {
        $pageId = trim($pageId);
        if ($pageId === '' || $pageId === $this->pageId) {
            return $pageId !== '';
        }

        try {
            $db = db_connect();
            if (! $db->tableExists('meta_pages')) {
                return false;
            }
            $pages = model(\App\Models\MetaPageModel::class);
            $page  = $pages->findByPageId($pageId);
            if ($page === null) {
                $linked = $db->table('meta_pages')->select('page_id')->where('instagram_account_id', $pageId)->where('status', 'active')->get(2)->getResultArray();
                if (count($linked) === 1) {
                    $pageId = (string) $linked[0]['page_id'];
                    if ($pageId === $this->pageId) {
                        return true;
                    }
                    $page   = $pages->findByPageId($pageId);
                }
            }
        } catch (Throwable $e) {
            log_message('warning', 'Page lookup failed: {msg}', ['msg' => $e->getMessage()]);

            return false;
        }
        if ($page === null || ($page['status'] ?? 'active') !== 'active' || (string) ($page['access_token'] ?? '') === '') {
            return false;
        }

        $this->pageId          = $pageId;
        $this->pageAccessToken = (string) $page['access_token'];

        return true;
    }

    public function currentPageId(): string
    {
        return $this->pageId;
    }

    public function isConfigured(): bool
    {
        return $this->pageAccessToken !== '' && $this->pageId !== '';
    }

    /**
     * Lead Ads form submission. The webhook only sends the lead id.
     *
     * @return array<string, mixed>
     */
    public function fetchLead(string $leadId): array
    {
        $this->ensureConfigured();
        $leadId = trim($leadId);
        if (preg_match('/^\d{5,32}$/', $leadId) !== 1) {
            throw new RuntimeException('Facebook lead id is not valid.');
        }

        return $this->request('GET', $leadId, [
            'fields' => 'id,created_time,ad_id,ad_name,form_id,field_data,campaign_id,campaign_name,platform',
        ]);
    }

    /**
     * Keep the Page subscribed to leadgen without dropping Messenger or Instagram fields.
     */
    public function ensureLeadgenSubscription(): void
    {
        $this->ensureConfigured();

        $fields = ['leadgen'];
        try {
            foreach ($this->ownSubscribedFields() as $field) {
                if (! in_array($field, $fields, true)) {
                    $fields[] = $field;
                }
            }
        } catch (Throwable $e) {
            log_message('warning', 'Could not read Page webhook fields before leadgen subscribe: {msg}', ['msg' => $e->getMessage()]);
        }

        $this->request('POST', $this->pageId . '/subscribed_apps', [
            'subscribed_fields' => implode(',', $fields),
        ]);

        // App-level Page webhook (object=page, field=leadgen). Without this Meta never
        // delivers leadgen POSTs even when the Page is subscribed to the app.
        // Lead Ads run on the platform app when the tenant has no app and configuration of its own.
        $leadApp = (new FacebookLeadConnectService())->leadApp();
        $appSub  = (new MetaCloudAPI($this->settings))->ensurePageLeadgenAppSubscription(
            null,
            null,
            $leadApp['source'] === 'platform' ? $leadApp : null
        );
        if (empty($appSub['ok'])) {
            $detail = trim((string) ($appSub['error'] ?? $appSub['detail'] ?? 'leadgen app subscribe failed'));
            throw new RuntimeException($detail !== '' ? $detail : 'Could not subscribe Page leadgen on the Meta app.');
        }
    }

    /**
     * True when the Page is subscribed to the "leadgen" field, so every lead form on the Page
     * (including forms created later) is delivered to the webhook.
     */
    public function isLeadgenSubscribed(): bool
    {
        $this->ensureConfigured();

        return in_array('leadgen', $this->ownSubscribedFields(), true);
    }

    /**
     * Page webhook fields of our own app. subscribed_apps can list other apps of the Page too (a CRM, a chat tool).
     *
     * @return list<string>
     */
    protected function ownSubscribedFields(): array
    {
        $current = $this->request('GET', $this->pageId . '/subscribed_apps');
        $rows    = is_array($current['data'] ?? null) ? $current['data'] : [];

        return $rows === [] ? [] : self::fieldsOfApp($rows, $this->tokenAppId());
    }

    /**
     * @param array<int, mixed> $rows subscribed_apps rows
     *
     * @return list<string>
     */
    public static function fieldsOfApp(array $rows, string $appId): array
    {
        $fields = [];
        foreach ($rows as $row) {
            if (! is_array($row) || $appId === '' || (string) ($row['id'] ?? '') !== $appId) {
                continue;
            }
            foreach ((array) ($row['subscribed_fields'] ?? []) as $field) {
                $field = trim((string) $field);
                if ($field !== '' && ! in_array($field, $fields, true)) {
                    $fields[] = $field;
                }
            }
        }

        return $fields;
    }

    /** The app the Page token was made with: a subscribe call always acts for that app. */
    protected function tokenAppId(): string
    {
        try {
            $app = $this->request('GET', 'app', ['fields' => 'id']);
            $id  = trim((string) ($app['id'] ?? ''));
            if ($id !== '') {
                return $id;
            }
        } catch (Throwable $e) {
            log_message('warning', 'Could not read the app of the Page token: {msg}', ['msg' => $e->getMessage()]);
        }

        return (string) (new FacebookLeadConnectService())->leadApp()['app_id'];
    }

    /**
     * Instagram account linked to the Page this token belongs to. "me" is the Page itself only for a real
     * Page token, so an id typed in Settings cannot pass as owned. Empty when none is linked.
     */
    public function linkedInstagramId(): string
    {
        $this->ensureConfigured();
        $page = $this->request('GET', 'me', ['fields' => 'id,instagram_business_account']);
        if ((string) ($page['id'] ?? '') !== $this->pageId) {
            return '';
        }

        return trim((string) ($page['instagram_business_account']['id'] ?? ''));
    }

    /**
     * @return array<string, mixed>
     */
    public function testConnection(): array
    {
        $this->ensureConfigured();

        return $this->request('GET', $this->pageId . '?fields=id,name,instagram_business_account');
    }

    /**
     * Send a text message to Instagram or Messenger recipient.
     *
     * @return array<string, mixed>
     */
    public function sendText(string $recipientId, string $text, string $channel = 'messenger'): array
    {
        $this->ensureConfigured();
        $recipientId = trim($recipientId);
        $text        = trim($text);
        if ($recipientId === '' || $text === '') {
            throw new RuntimeException('Recipient and text are required.');
        }

        $payload = [
            'recipient' => ['id' => $recipientId],
            'messaging_type' => 'RESPONSE',
            'message' => ['text' => $text],
        ];

        // Instagram Messaging uses the same Page messages endpoint with Page PAT.
        return $this->request('POST', $this->pageId . '/messages', $payload);
    }

    /**
     * @param array<string, mixed>|null $attachmentPayload
     *
     * @return array<string, mixed>
     */
    public function sendAttachment(string $recipientId, string $type, string $url, ?string $caption = null): array
    {
        $this->ensureConfigured();
        $recipientId = trim($recipientId);
        $url         = trim($url);
        $type        = strtolower(trim($type)) ?: 'file';

        if ($recipientId === '' || $url === '') {
            throw new RuntimeException('Recipient and media URL are required.');
        }

        $message = [
            'attachment' => [
                'type'    => in_array($type, ['image', 'video', 'audio', 'file'], true) ? $type : 'file',
                'payload' => [
                    'url'         => $url,
                    'is_reusable' => true,
                ],
            ],
        ];

        if ($caption !== null && trim($caption) !== '') {
            // Graph attachment messages do not always support caption; send text first if needed by caller.
        }

        return $this->request('POST', $this->pageId . '/messages', [
            'recipient'      => ['id' => $recipientId],
            'messaging_type' => 'RESPONSE',
            'message'        => $message,
        ]);
    }

    /**
     * Mark messages as seen.
     *
     * @return array<string, mixed>
     */
    public function markSeen(string $recipientId): array
    {
        $this->ensureConfigured();

        return $this->request('POST', $this->pageId . '/messages', [
            'recipient' => ['id' => trim($recipientId)],
            'sender_action' => 'mark_seen',
        ]);
    }

    /**
     * Extract outbound message id from Graph response.
     *
     * @param array<string, mixed> $result
     */
    public function extractMessageId(array $result): ?string
    {
        $id = $result['message_id'] ?? $result['id'] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * @param array<string, mixed>|null $data
     *
     * @return array<string, mixed>
     */
    public function request(string $method, string $endpoint, ?array $data = null): array
    {
        $this->ensureConfigured();

        $method   = strtoupper($method);
        $url      = $this->buildUrl($endpoint);
        $attempts = 0;
        $lastError = 'Unknown Meta Page Messaging API error';

        while ($attempts <= $this->config->maxRetries) {
            $attempts++;

            try {
                $client = Services::curlrequest([
                    'timeout'     => $this->config->defaultTimeout,
                    'http_errors' => false,
                ], null, null, false);

                $options = [
                    'headers' => [
                        'Authorization' => 'Bearer ' . $this->pageAccessToken,
                        'Accept'        => 'application/json',
                    ],
                ];

                if ($method === 'GET') {
                    if ($data !== null && $data !== []) {
                        $options['query'] = $data;
                    }
                } else {
                    $options['headers']['Content-Type'] = 'application/json';
                    $options['json'] = $data ?? [];
                }

                $response = $client->request($method, $url, $options);
                $status   = $response->getStatusCode();
                $body     = (string) $response->getBody();
                $decoded  = json_decode($body, true);
                if (! is_array($decoded)) {
                    $decoded = ['raw' => $body];
                }

                if ($status >= 200 && $status < 300) {
                    $decoded['provider'] = 'meta_page';
                    $decoded['channel_transport'] = 'page_messaging';

                    return $decoded;
                }

                $lastError = $this->formatError($decoded, $status);

                // A send that got no clear answer is not repeated: Meta may already have delivered it.
                $retryable = $status === 429 || ($method === 'GET' && in_array($status, [500, 502, 503, 504], true));
                if (! $retryable || $attempts > $this->config->maxRetries) {
                    throw new RuntimeException($lastError);
                }

                usleep((int) (250000 * $attempts));
            } catch (RuntimeException $e) {
                throw $e;
            } catch (Throwable $e) {
                $lastError = $e->getMessage();
                if ($method !== 'GET' || $attempts > $this->config->maxRetries) {
                    throw new RuntimeException('Meta Page Messaging request failed: ' . $lastError, 0, $e);
                }
                usleep((int) (250000 * $attempts));
            }
        }

        throw new RuntimeException($lastError);
    }

    protected function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException(
                'Meta Page Messaging is not configured. Set Page ID + Page Access Token under Settings → Meta.'
            );
        }
    }

    protected function buildUrl(string $endpoint): string
    {
        $endpoint = ltrim($endpoint, '/');

        return $this->graphBaseUrl . '/' . $this->apiVersion . '/' . $endpoint;
    }

    /**
     * @param array<string, mixed> $decoded
     */
    protected function formatError(array $decoded, int $status): string
    {
        $error = $decoded['error'] ?? null;
        if (is_array($error)) {
            $message = (string) ($error['message'] ?? 'Graph API error');
            $code    = (string) ($error['code'] ?? '');
            $sub     = (string) ($error['error_subcode'] ?? '');

            return trim('Meta Page API ' . $status . ': ' . $message . ($code !== '' ? " [{$code}]" : '') . ($sub !== '' ? "/{$sub}" : ''));
        }

        return 'Meta Page API HTTP ' . $status;
    }
}
