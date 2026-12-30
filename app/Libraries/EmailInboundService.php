<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\ContactModel;
use App\Models\ConversationModel;
use App\Models\MessageModel;
use App\Models\NotificationModel;
use Throwable;

/**
 * Saves an email that Amazon SES received (SNS "Received" notification) as an inbound Inbox message.
 * Each sender address is one contact on the `email` channel, like Instagram / Messenger senders.
 */
class EmailInboundService
{
    public const CHANNEL = 'email';

    protected const MAX_TEXT = 20000;
    protected const MAX_DEPTH = 6;

    /** Files an agent may attach to one reply, and their total size. */
    public const MAX_REPLY_FILES = 5;
    public const MAX_REPLY_BYTES = 10 * 1024 * 1024;

    /** Office and archive files that email allows on top of the chat media list. */
    public const EXTRA_FILE_MIMES = [
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'application/vnd.ms-powerpoint',
        'application/vnd.ms-office',
        'application/vnd.oasis.opendocument.text',
        'application/vnd.oasis.opendocument.spreadsheet',
        'application/rtf',
        'text/rtf',
        'application/zip',
        'image/heic',
        'audio/x-m4a',
    ];

    /**
     * @param array<string, mixed> $event decoded SES notification (notificationType Received)
     *
     * @return array{status: int, message: string}
     */
    public function receive(array $event): array
    {
        $inbound = new SesInboundService();
        $domain  = $inbound->domain();
        if (! $inbound->isConnected()) {
            return ['status' => 200, 'message' => 'Email receiving is not set up for this client; ignored.'];
        }

        $receipt = (array) ($event['receipt'] ?? []);
        $mail    = (array) ($event['mail'] ?? []);

        // Only mail for this client's own reply domain.
        $recipient = '';
        foreach ((array) ($receipt['recipients'] ?? []) as $address) {
            $address = strtolower(trim((string) $address));
            if (str_ends_with($address, '@' . $domain)) {
                $recipient = $address;
                break;
            }
        }
        if ($recipient === '') {
            return ['status' => 200, 'message' => 'Not addressed to this client; ignored.'];
        }

        if (($receipt['virusVerdict']['status'] ?? '') === 'FAIL' || ($receipt['spamVerdict']['status'] ?? '') === 'FAIL') {
            log_message('notice', 'Inbound email dropped: spam or virus verdict.');

            return ['status' => 200, 'message' => 'Spam or virus; dropped.'];
        }

        // A forged From would land in a real customer's chat: drop mail that fails sender checks.
        $spfFail  = ($receipt['spfVerdict']['status'] ?? '') === 'FAIL';
        $dkimFail = ($receipt['dkimVerdict']['status'] ?? '') === 'FAIL';
        if (($receipt['dmarcVerdict']['status'] ?? '') === 'FAIL' || ($spfFail && $dkimFail)) {
            log_message('notice', 'Inbound email dropped: sender checks failed.');

            return ['status' => 200, 'message' => 'Sender checks failed; dropped.'];
        }

        $raw = base64_decode((string) ($event['content'] ?? ''), true);
        if ($raw === false || $raw === '') {
            return ['status' => 200, 'message' => 'No email content (larger than 150 KB?); ignored.'];
        }

        $parsed = $this->parse($raw);
        $common = (array) ($mail['commonHeaders'] ?? []);

        [$fromName, $fromEmail] = $this->splitAddress((string) ($common['from'][0] ?? $parsed['headers']['from'] ?? ''));
        if ($fromEmail === '') {
            return ['status' => 200, 'message' => 'No sender address; ignored.'];
        }
        if (preg_match('/^(mailer-daemon|postmaster|no-?reply)@/i', $fromEmail) === 1 || str_ends_with($fromEmail, '@' . $domain)) {
            return ['status' => 200, 'message' => 'System or own address; ignored.'];
        }
        // Out-of-office and other automatic answers would only fill the Inbox (and could loop with auto-replies).
        $autoSubmitted = strtolower(trim((string) ($parsed['headers']['auto-submitted'] ?? 'no')));
        if ($autoSubmitted !== '' && $autoSubmitted !== 'no') {
            return ['status' => 200, 'message' => 'Automatic reply; ignored.'];
        }

        $messageIdHeader = trim((string) ($common['messageId'] ?? $parsed['headers']['message-id'] ?? ''));
        $externalId      = 'email:' . mb_substr($messageIdHeader !== '' ? $messageIdHeader : (string) ($mail['messageId'] ?? sha1($raw)), 0, 180);

        $messages = model(MessageModel::class);
        if ($messages->findByExternalMessageId($externalId) !== null) {
            return ['status' => 200, 'message' => 'Already saved.'];
        }

        $subject = trim((string) ($common['subject'] ?? $parsed['headers']['subject'] ?? ''));
        $text    = $parsed['text'] !== '' ? $parsed['text'] : $this->htmlToText($parsed['html']);
        $text    = $this->normalizeText($text);
        $reply   = $this->stripQuoted($text);
        $content = $reply !== '' ? $reply : $text;

        $now       = date('Y-m-d H:i:s');
        $wasNew    = false;
        $contactModel = model(ContactModel::class);
        $contact   = $contactModel->findOrCreateForChannel(self::CHANNEL, $fromEmail, [
            'name'  => $fromName !== '' ? mb_substr($fromName, 0, 150) : null,
            'email' => $fromEmail,
        ], $wasNew);
        $contactId = (int) ($contact['id'] ?? 0);
        if ($contactId <= 0) {
            return ['status' => 500, 'message' => 'Could not save the sender.'];
        }

        $attachments = $this->storeAttachments($parsed['attachments']);
        $conversation = model(ConversationModel::class)->findOrCreateForContact($contactId, self::CHANNEL);

        try {
            $messageId = (int) $messages->insert([
                'contact_id'          => $contactId,
                'conversation_id'     => (int) $conversation['id'],
                'channel'             => self::CHANNEL,
                'direction'           => 'inbound',
                'message_type'        => 'text',
                'external_message_id' => $externalId,
                'content'             => mb_substr($content !== '' ? $content : '(no text)', 0, self::MAX_TEXT),
                'payload'             => [
                    'subject'           => mb_substr($subject, 0, 500),
                    'from'              => $fromEmail,
                    'to'                => $recipient,
                    'cc'                => mb_substr(trim((string) ($parsed['headers']['cc'] ?? '')), 0, 500),
                    'message_id'        => $messageIdHeader,
                    'references'        => mb_substr(trim((string) ($parsed['headers']['references'] ?? '')), 0, 900),
                    'email_campaign_id' => SesInboundService::campaignIdFromAddress($recipient),
                    'full_text'         => $text !== $content ? mb_substr($text, 0, self::MAX_TEXT) : '',
                    'attachments'       => $attachments,
                    'verdicts'          => [
                        'spf'  => (string) ($receipt['spfVerdict']['status'] ?? ''),
                        'dkim' => (string) ($receipt['dkimVerdict']['status'] ?? ''),
                    ],
                ],
                'status'              => 'received',
                'is_read'             => 0,
            ]);
        } catch (Throwable $e) {
            // SNS retried and a parallel request stored it first.
            if ($messages->findByExternalMessageId($externalId) !== null) {
                return ['status' => 200, 'message' => 'Already saved.'];
            }
            log_message('error', 'Inbound email save failed: {msg}', ['msg' => $e->getMessage()]);

            return ['status' => 500, 'message' => 'Could not save the email.'];
        }

        $convUpdate = [
            'last_message_id' => $messageId,
            'last_message_at' => $now,
            'status'          => 'open',
        ];
        $inboxRules = new InboxRules();
        $slaMinutes = $inboxRules->slaMinutes();
        if ($slaMinutes > 0 && array_key_exists('frt_due_at', $conversation) && empty($conversation['frt_due_at'])) {
            $convUpdate['frt_due_at'] = InboxStatus::defaultFrtDueAt($slaMinutes);
        }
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
        $contactModel->update($contactId, ['last_message_at' => $now, 'last_reply_at' => $now]);

        log_activity('email_received', 'chat', 'Email received from ' . $fromEmail, [
            'contact_id' => $contactId,
            'message_id' => $messageId,
            'new_contact' => $wasNew,
        ]);

        try {
            $name = (string) ($contact['name'] ?? '');
            model(NotificationModel::class)->notifyChatUsers(
                $name !== '' ? $name : $fromEmail,
                trim(($subject !== '' ? $subject . ' · ' : '') . mb_substr($content, 0, 80)),
                site_url('chat?channel=email&contact_id=' . $contactId),
                ! empty($contact['assigned_to']) ? (int) $contact['assigned_to'] : null
            );
        } catch (Throwable $e) {
            log_message('warning', 'Inbound email notification failed: {msg}', ['msg' => $e->getMessage()]);
        }

        try {
            (new OutgoingWebhooks())->dispatch('message.received', [
                'message_id'      => $messageId,
                'conversation_id' => (int) $conversation['id'],
                'channel'         => self::CHANNEL,
                'type'            => 'text',
                'text'            => $content,
                'media_url'       => null,
                'received_at'     => $now,
                'contact'         => [
                    'id'     => $contactId,
                    'name'   => (string) ($contact['name'] ?? ''),
                    'email'  => $fromEmail,
                ],
            ]);
        } catch (Throwable $e) {
            log_message('warning', 'Inbound email webhook dispatch failed: {msg}', ['msg' => $e->getMessage()]);
        }

        return ['status' => 200, 'message' => 'Email saved to the Inbox.'];
    }

    /**
     * Inbox reply to an email contact: "Re: <last subject>", threaded with In-Reply-To / References.
     *
     * @param array<string, mixed>                          $contact
     * @param list<array{path: string, name: string, mime: string, url?: string, size?: int}> $attachments
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function reply(array $contact, string $text, array $attachments, ?int $userId): array
    {
        $to = strtolower(trim((string) ($contact['email'] ?? $contact['external_id'] ?? '')));
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => false, 'status' => 422, 'message' => 'This contact has no valid email address.'];
        }
        if (trim($text) === '') {
            return ['ok' => false, 'status' => 422, 'message' => 'Type a message.'];
        }
        // SendGrid and the external provider here send no files: refuse instead of dropping them.
        $provider = service('settingsService')->getEmailProvider();
        if ($attachments !== [] && ! in_array($provider, [\App\Libraries\SettingsService::EMAIL_PROVIDER_SES, \App\Libraries\SettingsService::EMAIL_PROVIDER_SMTP], true)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Attachments need Amazon SES or SMTP as the email provider. Send the reply without files.'];
        }

        // They wrote to us, so an unsubscribe does not stop a direct answer; a bounce or spam report does.
        $reason = (new EmailSuppressionService())->reasonFor($to);
        if (in_array($reason, [EmailSuppressionService::BOUNCED, EmailSuppressionService::COMPLAINED], true)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Not sent: ' . $to . ' ' . EmailSuppressionService::reasonLabel((string) $reason) . '.'];
        }

        $last = model(MessageModel::class)
            ->where('contact_id', (int) $contact['id'])
            ->where('channel', self::CHANNEL)
            ->where('direction', 'inbound')
            ->orderBy('id', 'DESC')
            ->first();
        $payload = is_array($last['payload'] ?? null) ? $last['payload'] : [];
        $subject = trim((string) ($payload['subject'] ?? ''));
        if ($subject === '') {
            $subject = 'Reply from ' . (string) (setting('business_name', '') ?: 'us');
        } elseif (preg_match('/^re:/i', $subject) !== 1) {
            $subject = 'Re: ' . $subject;
        }

        $options = [
            'purpose' => \App\Models\EmailSenderModel::PURPOSE_TRANSACTIONAL,
            'headers' => [],
        ];
        $replyTo = (new SesInboundService())->replyAddress();
        if ($replyTo !== '') {
            $options['reply_to'] = $replyTo;
        }
        $parentId = trim((string) ($payload['message_id'] ?? ''));
        if ($parentId !== '') {
            $options['headers']['In-Reply-To'] = $parentId;
            $options['headers']['References']  = trim((string) ($payload['references'] ?? '') . ' ' . $parentId);
        }
        if ($attachments !== []) {
            $options['attachments'] = $attachments;
        }

        $html = '<div style="font-family: Arial, sans-serif; font-size: 14px;">'
            . nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'), false) . '</div>';
        // Quote the customer's last email under the answer, like a mail client does.
        $quoted = trim((string) ($last['content'] ?? ''));
        if ($quoted !== '' && $quoted !== '(no text)') {
            $who = trim((string) ($contact['name'] ?? '')) ?: $to;
            $when = date('D, j M Y \a\t H:i', strtotime((string) ($last['created_at'] ?? 'now')) ?: time());
            $html .= '<br><div style="font-family: Arial, sans-serif; font-size: 13px; color: #555;">On ' . htmlspecialchars($when . ', ' . $who, ENT_QUOTES, 'UTF-8') . ' wrote:</div>'
                . '<blockquote style="margin: 4px 0 0 4px; padding-left: 10px; border-left: 2px solid #ccc; color: #555; font-family: Arial, sans-serif; font-size: 13px;">'
                . nl2br(htmlspecialchars(mb_substr($quoted, 0, 5000), ENT_QUOTES, 'UTF-8'), false) . '</blockquote>';
        }

        try {
            $result = service('emailProvider')->sendHtml($to, $subject, $html, $options);
        } catch (Throwable $e) {
            log_message('error', 'Inbox email reply failed: {msg}', ['msg' => $e->getMessage()]);

            return ['ok' => false, 'status' => 502, 'message' => 'The email could not be sent. Please try again.'];
        }
        $ok = (bool) ($result['ok'] ?? false);

        model(\App\Models\EmailLogModel::class)->record(
            'single',
            $ok ? 'sent' : 'failed',
            $subject,
            $to,
            (string) ($result['provider'] ?? ''),
            (string) ($result['message'] ?? ''),
            ['source' => 'inbox', 'contact_id' => (int) $contact['id']],
            $userId
        );

        if (! $ok) {
            log_message('error', 'Inbox email reply rejected by {provider}: {msg}', [
                'provider' => (string) ($result['provider'] ?? ''),
                'msg'      => mb_substr((string) ($result['message'] ?? ''), 0, 300),
            ]);

            return ['ok' => false, 'status' => 502, 'message' => 'The email could not be sent. Check Email Settings and try again.'];
        }

        return [
            'ok'      => true,
            'status'  => 200,
            'message' => 'Email sent.',
            'data'    => [
                'subject'     => $subject,
                'to'          => $to,
                'provider'    => (string) ($result['provider'] ?? ''),
                'attachments' => array_map(static fn (array $file): array => [
                    'name' => (string) $file['name'],
                    'url'  => (string) ($file['url'] ?? ''),
                    'mime' => (string) $file['mime'],
                    'size' => (int) ($file['size'] ?? 0),
                ], $attachments),
            ],
        ];
    }

    /**
     * Headers (lower-case names, decoded), first text and html body, and attachments of a raw MIME email.
     *
     * @return array{headers: array<string, string>, text: string, html: string, attachments: list<array{name: string, data: string}>}
     */
    public function parse(string $raw): array
    {
        $out = ['headers' => [], 'text' => '', 'html' => '', 'attachments' => []];
        [$headers] = $this->splitPart($raw);
        $out['headers'] = $headers;
        $this->walk($raw, $out, 0);

        return $out;
    }

    /**
     * @param array{headers: array<string, string>, text: string, html: string, attachments: list<array{name: string, data: string}>} $out
     */
    protected function walk(string $raw, array &$out, int $depth): void
    {
        if ($depth > self::MAX_DEPTH) {
            return;
        }
        [$headers, $body] = $this->splitPart($raw);
        $type = strtolower(trim(explode(';', $headers['content-type'] ?? 'text/plain')[0]));

        if (str_starts_with($type, 'multipart/')) {
            $boundary = $this->param($headers['content-type'] ?? '', 'boundary');
            if ($boundary === '') {
                return;
            }
            $parts = explode('--' . $boundary, $body);
            array_shift($parts); // text before the first boundary
            foreach ($parts as $part) {
                if (str_starts_with($part, '--')) {
                    break; // closing boundary
                }
                $this->walk(ltrim($part, "\r\n"), $out, $depth + 1);
            }

            return;
        }

        if ($type === 'message/rfc822') {
            return; // forwarded email inside: its text stays in the quoted part
        }

        $data        = $this->decodeBody($body, strtolower(trim($headers['content-transfer-encoding'] ?? '')));
        $disposition = strtolower(trim(explode(';', $headers['content-disposition'] ?? '')[0]));
        $filename    = $this->param($headers['content-disposition'] ?? '', 'filename') ?: $this->param($headers['content-type'] ?? '', 'name');

        if ($disposition === 'attachment' || ($filename !== '' && ! in_array($type, ['text/plain', 'text/html'], true))) {
            $out['attachments'][] = ['name' => $filename !== '' ? $this->decodeHeader($filename) : 'attachment', 'data' => $data];

            return;
        }

        $charset = $this->param($headers['content-type'] ?? '', 'charset') ?: 'UTF-8';
        if ($type === 'text/plain' && $out['text'] === '') {
            $out['text'] = $this->toUtf8($data, $charset);
        } elseif ($type === 'text/html' && $out['html'] === '') {
            $out['html'] = $this->toUtf8($data, $charset);
        }
    }

    /**
     * @return array{0: array<string, string>, 1: string}
     */
    protected function splitPart(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        $pos = strpos($raw, "\n\n");
        $head = $pos === false ? $raw : substr($raw, 0, $pos);
        $body = $pos === false ? '' : substr($raw, $pos + 2);

        // Unfold continued header lines.
        $head    = (string) preg_replace("/\n[ \t]+/", ' ', $head);
        $headers = [];
        foreach (explode("\n", $head) as $line) {
            $colon = strpos($line, ':');
            if ($colon === false) {
                continue;
            }
            $name = strtolower(trim(substr($line, 0, $colon)));
            if ($name !== '' && ! isset($headers[$name])) {
                $value          = trim(substr($line, $colon + 1));
                $headers[$name] = in_array($name, ['subject', 'from'], true) ? $this->decodeHeader($value) : $value;
            }
        }

        return [$headers, $body];
    }

    protected function param(string $header, string $name): string
    {
        if (preg_match('/(?:^|;)\s*' . preg_quote($name, '/') . '\*?\s*=\s*(?:"([^"]*)"|([^;\s]+))/i', $header, $m) === 1) {
            $value = $m[1] !== '' ? $m[1] : ($m[2] ?? '');
            // RFC 2231: charset''percent-encoded
            if (preg_match("/^[A-Za-z0-9_-]+''(.*)$/", $value, $enc) === 1) {
                $value = rawurldecode($enc[1]);
            }

            return trim($value);
        }

        return '';
    }

    protected function decodeBody(string $body, string $encoding): string
    {
        if ($encoding === 'base64') {
            return (string) base64_decode((string) preg_replace('/\s+/', '', $body));
        }
        if ($encoding === 'quoted-printable') {
            return quoted_printable_decode($body);
        }

        return $body;
    }

    protected function decodeHeader(string $value): string
    {
        $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        return $decoded !== false ? trim($decoded) : trim($value);
    }

    protected function toUtf8(string $data, string $charset): string
    {
        $charset = strtoupper(trim($charset, " \"'"));
        if ($charset === '' || $charset === 'UTF-8' || $charset === 'US-ASCII') {
            return mb_check_encoding($data, 'UTF-8') ? $data : mb_convert_encoding($data, 'UTF-8', 'ISO-8859-1');
        }
        $converted = @iconv($charset, 'UTF-8//IGNORE', $data);

        return $converted !== false ? $converted : mb_convert_encoding($data, 'UTF-8', 'ISO-8859-1');
    }

    public function htmlToText(string $html): string
    {
        if ($html === '') {
            return '';
        }
        $html = (string) preg_replace('#<(head|style|script)\b[^>]*>.*?</\1>#is', '', $html);
        $html = (string) preg_replace('#<blockquote\b[^>]*>.*?</blockquote>#is', "\n", $html);
        $html = (string) preg_replace('#<br\s*/?>#i', "\n", $html);
        $html = (string) preg_replace('#</(p|div|tr|li|h[1-6])>#i', "\n", $html);

        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    protected function normalizeText(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);
        $text = (string) preg_replace("/[ \t]+\n/", "\n", $text);
        $text = (string) preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }

    /**
     * The customer's new text without the quoted earlier email ("On ... wrote:", "> ..." lines, Outlook header block).
     */
    public function stripQuoted(string $text): string
    {
        $patterns = [
            '/\n[^\n]*\bOn\b[^\n]{5,250}(\n[^\n]{0,250})?\bwrote:\s*\n/i',
            '/\n-{2,}\s*Original Message\s*-{2,}/i',
            '/\n_{5,}\s*\nFrom:/i',
            '/\nFrom:\s[^\n]+\n(Sent|Date):\s/i',
        ];
        $cut = strlen($text);
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, "\n" . $text . "\n", $m, PREG_OFFSET_CAPTURE) === 1) {
                $cut = min($cut, max(0, (int) $m[0][1] - 1));
            }
        }
        $text = substr($text, 0, $cut);

        $lines = [];
        foreach (explode("\n", $text) as $line) {
            if (! str_starts_with(ltrim($line), '>')) {
                $lines[] = $line;
            }
        }

        return trim(implode("\n", $lines));
    }

    /**
     * @return array{0: string, 1: string} name, lower-case email ('' when not valid)
     */
    public function splitAddress(string $value): array
    {
        $value = $this->decodeHeader($value);
        $name  = '';
        $email = $value;
        if (preg_match('/^\s*"?([^"<]*?)"?\s*<([^>]+)>/', $value, $m) === 1) {
            $name  = trim($m[1]);
            $email = $m[2];
        }
        $email = strtolower(trim($email));

        return [$name, filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : ''];
    }

    /**
     * Error text when an email file is not allowed, null when it is fine:
     * the chat media types plus office and zip files, up to 10 MB.
     */
    public static function fileProblem(string $mime, int $sizeBytes): ?string
    {
        $mime = strtolower(trim(explode(';', $mime)[0]));
        if ($sizeBytes > self::MAX_REPLY_BYTES) {
            return 'File exceeds ' . (int) (self::MAX_REPLY_BYTES / 1048576) . 'MB limit.';
        }
        if (in_array($mime, self::EXTRA_FILE_MIMES, true)) {
            return null;
        }

        return MediaPolicy::check($mime, $sizeBytes);
    }

    /**
     * Saves allowed attachments (types of fileProblem, type checked from the content).
     *
     * @param list<array{name: string, data: string}> $files
     *
     * @return list<array{name: string, url: string, mime: string}>
     */
    protected function storeAttachments(array $files): array
    {
        $saved = [];
        $dir   = WRITEPATH . 'uploads/media/';
        foreach (array_slice($files, 0, 10) as $file) {
            $data = $file['data'];
            if ($data === '') {
                continue;
            }
            if (class_exists(\finfo::class)) {
                $mime = (string) ((new \finfo(FILEINFO_MIME_TYPE))->buffer($data) ?: 'application/octet-stream');
            } else {
                // PHP without the fileinfo extension: go by the file extension.
                $mime = (string) (\Config\Mimes::guessTypeFromExtension((string) pathinfo($file['name'], PATHINFO_EXTENSION)) ?: 'application/octet-stream');
            }
            if (self::fileProblem($mime, strlen($data)) !== null) {
                $saved[] = ['name' => mb_substr($file['name'], 0, 150), 'url' => '', 'mime' => $mime, 'size' => strlen($data)];

                continue; // listed by name only
            }
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $ext  = (string) (pathinfo($file['name'], PATHINFO_EXTENSION) ?: 'bin');
            $ext  = strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', $ext)) ?: 'bin';
            $name = bin2hex(random_bytes(16)) . '.' . substr($ext, 0, 8);
            if (file_put_contents($dir . $name, $data) === false) {
                continue;
            }
            $saved[] = ['name' => mb_substr($file['name'], 0, 150), 'url' => site_url('media/serve/' . $name), 'mime' => $mime, 'size' => strlen($data)];
        }

        return $saved;
    }
}
