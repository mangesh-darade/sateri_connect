<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\ContactModel;
use App\Models\VoiceCallModel;
use Throwable;

/**
 * Call results from the AI voice agent. The agent POSTs one JSON per finished call to
 * /webhooks/voice-agent/{tenantKey}, signed with the client's secret (HMAC SHA-256 of the raw body, hex, header
 * X-Voice-Signature). Each call is saved once (call_id), shown on the contact, and raises the lead score
 * when the person answered or showed interest.
 */
class VoiceCallService
{
    private const SECRET_KEY = 'voice_agent_webhook_secret';
    private const STATUSES   = ['completed', 'no_answer', 'busy', 'failed'];
    private const OUTCOMES   = ['interested', 'not_interested', 'callback', 'wrong_number'];

    private SettingsService $settings;

    public function __construct(?SettingsService $settings = null)
    {
        $this->settings = $settings ?? service('settingsService');
    }

    /** Signing secret of this client; created on first use. */
    public function secret(bool $rotate = false): string
    {
        $secret = (string) $this->settings->get(self::SECRET_KEY, '');
        if ($secret === '' || $rotate) {
            $secret = bin2hex(random_bytes(24));
            $this->settings->set(self::SECRET_KEY, $secret, 'voice_agent', true);
        }

        return $secret;
    }

    /**
     * @param array<string, string> $headers lower-case header names
     *
     * @return array{ok: bool, status: int, message: string}
     */
    public function handleWebhook(string $raw, array $headers): array
    {
        $given    = trim((string) ($headers['x-voice-signature'] ?? ''));
        $expected = hash_hmac('sha256', $raw, $this->secret());
        if ($given === '' || ! hash_equals($expected, strtolower($given))) {
            log_message('warning', 'VoiceCallService: webhook rejected, bad signature.');

            return ['ok' => false, 'status' => 401, 'message' => 'Invalid signature.'];
        }

        $in = json_decode($raw, true);
        if (! is_array($in)) {
            return ['ok' => false, 'status' => 422, 'message' => 'The body must be JSON.'];
        }

        $phone = normalize_phone(trim((string) ($in['phone'] ?? '')));
        if ($phone === '' || mb_strlen($phone) > 30) {
            return ['ok' => false, 'status' => 422, 'message' => 'A valid phone is required.'];
        }
        $callId = trim((string) ($in['call_id'] ?? ''));
        // Required: it is what stops a repeated or replayed request from being saved and scored twice.
        if ($callId === '' || mb_strlen($callId) > 80) {
            return ['ok' => false, 'status' => 422, 'message' => 'A call_id of up to 80 characters is required.'];
        }

        $status  = strtolower(trim((string) ($in['status'] ?? '')));
        $outcome = strtolower(trim((string) ($in['outcome'] ?? '')));
        $time    = strtotime((string) ($in['called_at'] ?? ''));
        $url     = trim((string) ($in['recording_url'] ?? ''));

        try {
            $calls = model(VoiceCallModel::class);
            if ($calls->where('call_id', $callId)->countAllResults() > 0) {
                return ['ok' => true, 'status' => 200, 'message' => 'Already saved.'];
            }

            $contact   = model(ContactModel::class)->findByMobile($phone);
            $contactId = is_array($contact) ? (int) $contact['id'] : 0;
            $calls->insert([
                'call_id'       => $callId,
                'contact_id'    => $contactId > 0 ? $contactId : null,
                'phone'         => $phone,
                'status'        => in_array($status, self::STATUSES, true) ? $status : 'other',
                'outcome'       => in_array($outcome, self::OUTCOMES, true) ? $outcome : 'other',
                'duration_sec'  => max(0, min(86400, (int) ($in['duration_sec'] ?? 0))),
                'summary'       => mb_substr(trim((string) ($in['summary'] ?? '')), 0, 1000),
                // Only a web link: anything else (javascript:, file:) is dropped.
                'recording_url' => preg_match('#^https://#i', $url) === 1 ? mb_substr($url, 0, 500) : null,
                'called_at'     => date('Y-m-d H:i:s', $time !== false ? $time : time()),
            ]);

            if ($contactId > 0) {
                $scoring = new LeadScoring();
                if ($status === 'completed') {
                    $scoring->add($contactId, 'call_answered');
                }
                if ($outcome === 'interested') {
                    $scoring->add($contactId, 'call_interested');
                }
            }
        } catch (Throwable $e) {
            log_message('error', 'VoiceCallService::handleWebhook ' . $e::class . ': ' . $e->getMessage());

            return ['ok' => false, 'status' => 500, 'message' => 'Could not save the call.'];
        }

        return ['ok' => true, 'status' => 200, 'message' => 'Saved.'];
    }

    /**
     * Latest calls of one contact, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function recentForContact(int $contactId, int $limit = 10): array
    {
        $rows = model(VoiceCallModel::class)
            ->select('status, outcome, duration_sec, summary, recording_url, called_at')
            ->where('contact_id', $contactId)
            ->orderBy('called_at', 'DESC')
            ->findAll($limit);

        return is_array($rows) ? $rows : [];
    }
}
