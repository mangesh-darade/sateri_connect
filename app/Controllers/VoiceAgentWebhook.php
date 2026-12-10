<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\TenantResolver;
use App\Libraries\VoiceCallService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Public endpoint the AI voice agent calls with the result of each call.
 * URL: /webhooks/voice-agent/{tenantKey} (shown in Settings, AI Voice Agent). The signature is checked inside.
 */
class VoiceAgentWebhook extends BaseController
{
    public function receive(?string $tenantKey = null): ResponseInterface
    {
        if (! TenantResolver::ensureFromPublicKey($tenantKey)) {
            return $this->response->setStatusCode(404)->setJSON(['status' => 'error', 'message' => 'Unknown client.']);
        }

        $headers = [];
        foreach ($this->request->headers() as $name => $header) {
            $headers[strtolower((string) $name)] = $header->getValueLine();
        }

        $res = (new VoiceCallService())->handleWebhook((string) $this->request->getBody(), $headers);

        return $this->response
            ->setStatusCode($res['status'])
            ->setJSON(['status' => $res['ok'] ? 'ok' : 'error', 'message' => $res['message']]);
    }
}
