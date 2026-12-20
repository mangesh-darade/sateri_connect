<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\TenantResolver;
use App\Models\AutomationModel;
use App\Models\ContactModel;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * POST webhooks/automation/{token}?t=<client key>  (alias: hooks/in/{token})
 * Starts the one active automation whose "Incoming webhook" trigger has this token.
 * The JSON body becomes the automation context ({{field}} placeholders). No login, no CSRF:
 * the secret token is the credential, and the route is rate limited.
 */
class AutomationWebhook extends BaseController
{
    private const MAX_BODY_BYTES = 65536;

    public function receive(string $token = ''): ResponseInterface
    {
        $tenant = strtolower(trim((string) $this->request->getGet('t')));
        if ($tenant !== '' && ! TenantResolver::ensureFromPublicKey($tenant)) {
            return $this->fail(404, 'Unknown client.');
        }

        if (preg_match('/^[A-Za-z0-9_-]{8,128}$/', $token) !== 1) {
            return $this->fail(404, 'Not found.');
        }

        $raw = (string) $this->request->getBody();
        if (strlen($raw) > self::MAX_BODY_BYTES) {
            return $this->fail(413, 'Body too large.');
        }
        $body = $raw !== '' ? json_decode($raw, true) : $this->request->getPost();
        if (! is_array($body)) {
            return $this->fail(422, 'Send a JSON object.');
        }

        $engine     = service('automationEngine');
        $automation = $this->findByToken($token, $engine->triggerAliases('incoming_webhook'));
        if ($automation === null) {
            return $this->fail(404, 'Not found.');
        }

        // Optional second secret, sent as a header.
        $config = $this->triggerConfig($automation);
        $secret = (string) ($config['secret'] ?? '');
        if ($secret !== '' && ! hash_equals($secret, (string) $this->request->getHeaderLine('X-Webhook-Secret'))) {
            return $this->fail(403, 'Invalid secret.');
        }

        $context = $this->buildContext($body);

        try {
            $engine->runAutomation((int) $automation['id'], $context);
        } catch (Throwable $e) {
            log_message('error', 'Incoming webhook automation #{id} failed: {msg}', ['id' => $automation['id'], 'msg' => $e->getMessage()]);

            return $this->fail(500, 'Automation failed.');
        }

        return $this->response->setStatusCode(200)->setJSON(['success' => true]);
    }

    /**
     * @param list<string> $types
     *
     * @return array<string, mixed>|null
     */
    protected function findByToken(string $token, array $types): ?array
    {
        $rows = model(AutomationModel::class)->where('is_active', 1)->whereIn('trigger_type', $types)->findAll();
        foreach ($rows as $row) {
            $saved = (string) ($this->triggerConfig($row)['token'] ?? '');
            if ($saved !== '' && hash_equals($saved, $token)) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $automation
     *
     * @return array<string, mixed>
     */
    protected function triggerConfig(array $automation): array
    {
        $config = $automation['trigger_config'] ?? [];
        if (is_string($config)) {
            $config = json_decode($config, true);
        }

        return is_array($config) ? $config : [];
    }

    /**
     * The body, flattened one level, plus the contact when it carries a phone number.
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    protected function buildContext(array $body): array
    {
        $context = [];
        // Internal keys (starting with _, or used by the engine) can never be set by the caller.
        $reserved = ['contact_id', 'contact', 'automation_id', 'source', 'channel', 'webhook'];
        foreach ($body as $key => $value) {
            if (is_string($key) && preg_match('/^[A-Za-z][\w.-]{0,63}$/', $key) === 1 && ! in_array(strtolower($key), $reserved, true)) {
                $context[$key] = $value;
            }
        }
        $context['webhook'] = $body;
        $context['source']  = 'incoming_webhook';

        $phone = normalize_phone((string) ($body['phone'] ?? $body['mobile'] ?? ''));
        if ($phone !== '') {
            try {
                $contact = model(ContactModel::class)->findOrCreateForChannel('whatsapp', $phone, [
                    'name'   => isset($body['name']) && is_scalar($body['name']) ? (string) $body['name'] : null,
                    'mobile' => $phone,
                ]);
                $context['contact_id'] = (int) ($contact['id'] ?? 0);
            } catch (Throwable $e) {
                log_message('warning', 'Incoming webhook contact resolve failed: {msg}', ['msg' => $e->getMessage()]);
            }
        }

        return $context;
    }

    private function fail(int $status, string $message): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(['success' => false, 'message' => $message]);
    }
}
