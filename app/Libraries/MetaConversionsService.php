<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\CapiEventModel;
use App\Models\ContactModel;
use App\Models\ConversationModel;
use Config\MetaGraph;
use Config\Services;
use Throwable;

/**
 * Meta Conversions API for Click-to-WhatsApp ads: tells Meta which chats became a Lead and which a Purchase,
 * so Meta finds more customers like them. Only chats that came from an ad (they carry a ctwa_clid) are sent,
 * and never a contact who sent STOP. No phone number or name leaves the system: Meta matches on the click id.
 * Events are queued here and sent by `capi:send`, so a slow Meta never slows a webhook or a payment.
 */
class MetaConversionsService
{
    public const MAX_ATTEMPTS = 5;
    public const BATCH        = 50;

    private SettingsService $settings;

    public function __construct(?SettingsService $settings = null)
    {
        $this->settings = $settings ?? service('settingsService');
    }

    /**
     * @return array{enabled: bool, dataset: string, token_saved: bool}
     */
    public function current(): array
    {
        return [
            'enabled'     => (string) $this->settings->get('capi_enabled', '0') === '1',
            'dataset'     => (string) $this->settings->get('capi_dataset_id', ''),
            'token_saved' => (string) $this->settings->get('capi_access_token', '') !== '',
        ];
    }

    /**
     * @param array<string, mixed> $in enabled, dataset, token (blank keeps the saved token)
     *
     * @return array{ok: bool, status: int, message: string, errors?: array<string, string>}
     */
    public function save(array $in): array
    {
        $errors  = [];
        $dataset = trim((string) ($in['dataset'] ?? ''));
        if ($dataset !== '' && preg_match('/^\d{5,30}$/', $dataset) !== 1) {
            $errors['dataset'] = 'The dataset ID is digits only.';
        }
        $token = trim((string) ($in['token'] ?? ''));
        if (mb_strlen($token) > 1000) {
            $errors['token'] = 'That access token is too long.';
        }
        $enabled = ! empty($in['enabled']);
        $hasToken = $token !== '' || $this->current()['token_saved'];
        if ($enabled && ($dataset === '' || ! $hasToken)) {
            $errors['enabled'] = 'Enter the dataset ID and the access token before turning this on.';
        }
        if ($errors !== []) {
            return ['ok' => false, 'status' => 422, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors];
        }

        $this->settings->set('capi_enabled', $enabled ? '1' : '0', 'ads', false);
        $this->settings->set('capi_dataset_id', $dataset, 'ads', false);
        if ($token !== '') {
            $this->settings->set('capi_access_token', $token, 'ads', true);
        }
        // Names only: never log the token.
        log_activity('update', 'ads', 'Conversions API settings updated', ['enabled' => $enabled, 'token_changed' => $token !== '']);

        return ['ok' => true, 'status' => 200, 'message' => 'Conversions API settings saved.'];
    }

    /**
     * Queues one event for a contact. Does nothing (and never throws) when the feature is off, the contact
     * did not come from a Click-to-WhatsApp ad, or the contact sent STOP.
     *
     * @param string $key unique per sale or lead, so a repeat call never creates a second event
     */
    public function queue(string $eventName, int $contactId, string $key, ?float $value = null, string $currency = 'INR'): void
    {
        try {
            if (! $this->current()['enabled'] || ! in_array($eventName, ['Lead', 'Purchase'], true)) {
                return;
            }
            $contact = model(ContactModel::class)->find($contactId);
            if (! is_array($contact) || ! empty($contact['wa_opted_out_at'])) {
                return;
            }
            $conversation = model(ConversationModel::class)->findByContact($contactId, 'whatsapp');
            $clid         = is_array($conversation) ? trim((string) ($conversation['ctwa_clid'] ?? '')) : '';
            if ($clid === '') {
                return;
            }

            $now   = date('Y-m-d H:i:s');
            $model = model(CapiEventModel::class);
            $id    = mb_substr($eventName . '-' . $key, 0, 80);
            if ($model->where('event_id', $id)->countAllResults() > 0) {
                return;
            }
            $model->insert([
                'event_id'        => $id,
                'event_name'      => $eventName,
                'contact_id'      => $contactId,
                'ctwa_clid'       => mb_substr($clid, 0, 255),
                'event_time'      => $now,
                'value'           => $value !== null ? round($value, 2) : null,
                'currency'        => $value !== null ? strtoupper(substr($currency, 0, 3)) : null,
                'status'          => 'pending',
                'attempts'        => 0,
                'next_attempt_at' => $now,
            ]);
        } catch (Throwable $e) {
            log_message('warning', 'CAPI queue failed for {event}: {msg}', ['event' => $eventName, 'msg' => $e->getMessage()]);
        }
    }

    /**
     * Sends the events that are due, up to BATCH in one call. Returns how many Meta accepted and how many failed for good.
     *
     * @return array{sent: int, failed: int}
     */
    public function sendDue(): array
    {
        $result = ['sent' => 0, 'failed' => 0];
        $conf   = $this->current();
        $token  = (string) $this->settings->get('capi_access_token', '');
        $waba   = (string) $this->settings->getMetaConfig()['waba_id'];
        if (! $conf['enabled'] || $conf['dataset'] === '' || $token === '' || $waba === '') {
            return $result;
        }

        $model = model(CapiEventModel::class);
        // Sent and failed events are only a log: keep 90 days.
        $model->whereIn('status', ['sent', 'failed'])->where('created_at <', date('Y-m-d H:i:s', time() - 90 * 86400))->delete();
        $rows = $model->where('status', 'pending')->where('next_attempt_at <=', date('Y-m-d H:i:s'))->orderBy('id', 'ASC')->findAll(self::BATCH);
        if (! is_array($rows) || $rows === []) {
            return $result;
        }

        $events = [];
        foreach ($rows as $row) {
            $item = [
                'event_name'       => self::metaEventName((string) $row['event_name']),
                'event_time'       => strtotime((string) $row['event_time'] . ' UTC'),
                'event_id'         => $row['event_id'],
                'action_source'    => 'business_messaging',
                'messaging_channel' => 'whatsapp',
                'user_data'        => ['whatsapp_business_account_id' => $waba, 'ctwa_clid' => $row['ctwa_clid']],
            ];
            if ($row['value'] !== null) {
                $item['custom_data'] = ['value' => (float) $row['value'], 'currency' => (string) $row['currency']];
            }
            $events[] = $item;
        }

        $errors = [];
        $error  = $this->post($conf['dataset'], $token, $events);
        if ($error !== '' && count($rows) > 1) {
            // One bad event must not fail the good ones: send them one by one.
            foreach ($rows as $i => $row) {
                $errors[(int) $row['id']] = $this->post($conf['dataset'], $token, [$events[$i]]);
            }
        } else {
            foreach ($rows as $row) {
                $errors[(int) $row['id']] = $error;
            }
        }
        $now = date('Y-m-d H:i:s');
        foreach ($rows as $row) {
            $error    = $errors[(int) $row['id']];
            $attempts = (int) $row['attempts'] + 1;
            if ($error === '') {
                $model->update((int) $row['id'], ['status' => 'sent', 'attempts' => $attempts, 'sent_at' => $now, 'last_error' => null]);
                $result['sent']++;
            } elseif ($attempts >= self::MAX_ATTEMPTS) {
                $model->update((int) $row['id'], ['status' => 'failed', 'attempts' => $attempts, 'last_error' => $error]);
                $result['failed']++;
            } else {
                // Back-off: 5, 10, 20, 40 minutes.
                $model->update((int) $row['id'], ['attempts' => $attempts, 'last_error' => $error, 'next_attempt_at' => date('Y-m-d H:i:s', time() + 300 * (2 ** ($attempts - 1)))]);
            }
        }

        return $result;
    }

    /**
     * Ads > Tracking: events of the last 30 days per event and status, the last success and the newest failures.
     * The click id is never returned (only the contact id), so nothing here identifies a person outside the app.
     *
     * @return array{by_event: array<string, array<string, int>>, last_sent: ?string, failures: list<array<string, mixed>>, oldest_pending: ?string}
     */
    public function diagnostics(): array
    {
        $model = model(CapiEventModel::class);
        $since = date('Y-m-d H:i:s', time() - 30 * 86400);

        $byEvent = [];
        $rows    = $model->select('event_name, status, COUNT(*) AS n')->where('created_at >=', $since)->groupBy('event_name, status')->findAll();
        foreach (is_array($rows) ? $rows : [] as $r) {
            $byEvent[(string) $r['event_name']][(string) $r['status']] = (int) $r['n'];
        }

        $last    = $model->select('MAX(sent_at) AS t')->where('status', 'sent')->first();
        $pending = $model->select('MIN(created_at) AS t')->where('status', 'pending')->first();

        $failures = $model->select('event_name, contact_id, event_time, attempts, last_error, updated_at')
            ->where('status', 'failed')->orderBy('id', 'DESC')->findAll(20);

        return [
            'by_event'       => $byEvent,
            'last_sent'      => is_array($last) && ! empty($last['t']) ? (string) $last['t'] : null,
            'failures'       => is_array($failures) ? $failures : [],
            'oldest_pending' => is_array($pending) && ! empty($pending['t']) ? (string) $pending['t'] : null,
        ];
    }

    /**
     * Events sent and failed in the last 7 days, and how many wait.
     *
     * @return array{sent: int, failed: int, pending: int}
     */
    public function stats(): array
    {
        $since = date('Y-m-d H:i:s', time() - 7 * 86400);
        $rows  = model(CapiEventModel::class)->select('status, COUNT(*) AS n')->where('created_at >=', $since)->groupBy('status')->findAll();
        $by    = [];
        foreach (is_array($rows) ? $rows : [] as $r) {
            $by[(string) $r['status']] = (int) $r['n'];
        }

        return ['sent' => $by['sent'] ?? 0, 'failed' => $by['failed'] ?? 0, 'pending' => $by['pending'] ?? 0];
    }

    /** Meta's business messaging name for a stored event: our "Lead" is its "LeadSubmitted". */
    public static function metaEventName(string $stored): string
    {
        return $stored === 'Lead' ? 'LeadSubmitted' : $stored;
    }

    /**
     * @param list<array<string, mixed>> $events
     *
     * @return string empty when Meta accepted the call, otherwise a short message (the token is never included)
     */
    private function post(string $dataset, string $token, array $events): string
    {
        try {
            $client   = Services::curlrequest(['timeout' => 30, 'http_errors' => false], null, null, false);
            $response = $client->post(MetaGraph::base() . '/' . $dataset . '/events', [
                'headers' => ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'],
                'body'    => (string) json_encode(['data' => $events], JSON_UNESCAPED_SLASHES),
            ]);
            $status = $response->getStatusCode();
            $body   = json_decode((string) $response->getBody(), true);
            if ($status >= 200 && $status < 300 && is_array($body) && ! isset($body['error'])) {
                return '';
            }
            $code = is_array($body) ? (int) ($body['error']['code'] ?? 0) : 0;
            log_message('error', 'MetaConversionsService http=' . $status . ' code=' . $code);

            return mb_substr('Meta refused the events (HTTP ' . $status . ($code > 0 ? ', code ' . $code : '') . ').', 0, 255);
        } catch (Throwable $e) {
            log_message('error', 'MetaConversionsService::post ' . $e::class);

            return 'Could not reach Meta.';
        }
    }
}
