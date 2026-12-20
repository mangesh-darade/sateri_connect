<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\ContactModel;
use App\Models\ConversationModel;
use App\Models\MessageModel;
use RuntimeException;

/**
 * Sends an automated message (queue, keyword bot) to a contact on Instagram or Messenger, and stores
 * outbound messages with their channel and conversation for every channel.
 * WhatsApp sending stays in QueueService / KeywordBot; they call this class only for other channels.
 */
class ChannelSender
{
    /** Messages starting with this text can never succeed on a retry, so the queue fails them at once. */
    public const BLOCKED_PREFIX = 'Channel send blocked:';

    private ?SettingsService $settings;
    private ?MetaPageMessagingAPI $pageApi;
    private bool $pageApiGiven;

    public function __construct(?SettingsService $settings = null, ?MetaPageMessagingAPI $pageApi = null)
    {
        $this->settings     = $settings;
        $this->pageApi      = $pageApi;
        $this->pageApiGiven = $pageApi !== null;
    }

    /**
     * The Page API for this contact: the Page the conversation came from when the client connected
     * several Pages, else the default Page. A separate object, the shared default one is never changed.
     *
     * @param array<string, mixed> $contact
     */
    private function pageApiFor(array $contact): MetaPageMessagingAPI
    {
        $default = $this->pageApi();
        if ($this->pageApiGiven) {
            return $default;
        }

        $pageId = trim((string) ($contact['page_id'] ?? ''));
        if ($pageId === '') {
            try {
                $conversation = model(ConversationModel::class)->findByContact((int) ($contact['id'] ?? 0), self::channelOf($contact));
                $pageId       = trim((string) ($conversation['page_id'] ?? ''));
            } catch (\Throwable) {
                $pageId = '';
            }
        }
        if ($pageId === '' || $pageId === $default->currentPageId()) {
            return $default;
        }

        $own = new MetaPageMessagingAPI();

        return $own->usePage($pageId) ? $own : $default;
    }

    private function settings(): SettingsService
    {
        return $this->settings ??= service('settingsService');
    }

    private function pageApi(): MetaPageMessagingAPI
    {
        return $this->pageApi ??= service('pageMessaging');
    }

    public static function channelOf(array $contact): string
    {
        $channel = strtolower(trim((string) ($contact['channel'] ?? '')));

        return $channel !== '' ? $channel : 'whatsapp';
    }

    public static function isPageChannel(string $channel): bool
    {
        return in_array($channel, ['instagram', 'messenger'], true);
    }

    /**
     * @param array<string, mixed> $contact
     * @param array<string, mixed> $payload text, body, link, caption
     *
     * @return array<string, mixed> the Meta response
     *
     * @throws RuntimeException BLOCKED_PREFIX message when this can never work, else a normal (retryable) error
     */
    public function send(array $contact, string $type, array $payload): array
    {
        $channel = self::channelOf($contact);
        if (! self::isPageChannel($channel)) {
            throw new RuntimeException(self::BLOCKED_PREFIX . ' ' . $channel . ' is not an Instagram or Messenger contact.');
        }
        if (! $this->pageApi()->isConfigured()) {
            throw new RuntimeException(self::BLOCKED_PREFIX . ' Page ID and Page Access Token are not set in Settings.');
        }
        if ($channel === 'instagram' && ! $this->settings()->isInstagramInboxEnabled()) {
            throw new RuntimeException(self::BLOCKED_PREFIX . ' Instagram inbox is disabled in Settings.');
        }
        if ($channel === 'messenger' && ! $this->settings()->isMessengerInboxEnabled()) {
            throw new RuntimeException(self::BLOCKED_PREFIX . ' Messenger inbox is disabled in Settings.');
        }

        $recipient = trim((string) ($contact['external_id'] ?? ''));
        if ($recipient === '') {
            throw new RuntimeException(self::BLOCKED_PREFIX . ' Contact has no ' . $channel . ' id.');
        }

        $api = $this->pageApiFor($contact);

        if (! contact_within_24h_window($contact, true)) {
            throw new RuntimeException('Outside the 24-hour messaging window on ' . $channel . '.');
        }

        if ($type === 'text') {
            $text = (string) ($payload['text'] ?? $payload['body'] ?? '');
            if (trim($text) === '') {
                throw new RuntimeException(self::BLOCKED_PREFIX . ' The message text is empty.');
            }

            return $api->sendText($recipient, $text, $channel);
        }

        if (in_array($type, ['image', 'video', 'audio', 'document'], true)) {
            $link = trim((string) ($payload['link'] ?? ''));
            // A link to this app's own /media/serve/ needs a login; Meta gets a signed one-hour link instead.
            $local = LocalMediaUrl::filenameFromUrl($link);
            if ($local !== '' && ! LocalMediaUrl::isLocalHost($link) && strtolower((string) parse_url($link, PHP_URL_HOST)) === strtolower((string) parse_url(site_url(), PHP_URL_HOST))) {
                $link = LocalMediaUrl::signedPublicUrl($local);
            }
            if (preg_match('#^https://#i', $link) !== 1) {
                throw new RuntimeException(self::BLOCKED_PREFIX . ' ' . $channel . ' needs a public https link for ' . $type . '.');
            }
            $caption = isset($payload['caption']) && trim((string) $payload['caption']) !== '' ? (string) $payload['caption'] : null;

            return $api->sendAttachment($recipient, $type === 'document' ? 'file' : $type, $link, $caption);
        }

        throw new RuntimeException(self::BLOCKED_PREFIX . ' ' . $type . ' messages are not available on ' . $channel . '.');
    }

    /** @param array<string, mixed> $result */
    public function messageId(array $result): ?string
    {
        $id = $this->pageApi()->extractMessageId($result);

        return $id !== null && $id !== '' ? $id : null;
    }

    /**
     * Stores an outbound message in the contact's thread (all channels) and moves the conversation forward.
     *
     * @param array<string, mixed> $contact
     * @param array<string, mixed> $fields  message_type, content, payload, campaign_id, wa_message_id ...
     */
    public function recordOutbound(array $contact, array $fields, ?string $externalId): int
    {
        $channel   = self::channelOf($contact);
        $contactId = (int) $contact['id'];

        $conversation = model(ConversationModel::class)->findOrCreateForContact($contactId, $channel);
        $row          = $fields + [
            'contact_id'          => $contactId,
            'conversation_id'     => (int) $conversation['id'],
            'channel'             => $channel,
            'direction'           => 'outbound',
            'external_message_id' => $externalId,
            'status'              => 'sent',
            'is_read'             => 0,
        ];

        $messageId = (int) model(MessageModel::class)->insert($row);
        if ($messageId > 0) {
            $now = date('Y-m-d H:i:s');
            model(ConversationModel::class)->update((int) $conversation['id'], [
                'last_message_id' => $messageId,
                'last_message_at' => $now,
            ]);
            model(ContactModel::class)->update($contactId, ['last_message_at' => $now]);
        }

        return $messageId;
    }
}
