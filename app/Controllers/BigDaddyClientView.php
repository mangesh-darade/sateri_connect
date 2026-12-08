<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\BigDaddyClientService;
use App\Libraries\BigDaddyReportService;
use App\Libraries\BigDaddyService;
use App\Libraries\BigDaddyWebsiteService;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Client page for the agency client, opened with a secret link code (no login): the report, and, only when the admin allowed it, listing, adding and editing that client's websites.
 * Never shows IDs, tokens, settings or error details.
 */
class BigDaddyClientView extends Controller
{
    public function show(string $token): string
    {
        $clients  = new BigDaddyClientService();
        $clientId = $clients->idForShareToken($token);
        if ($clientId === null) {
            $this->response->setStatusCode(404);

            return view('bigdaddy/client_view', ['found' => false, 'clientName' => '', 'days' => 7, 'report' => null, 'token' => '', 'canEdit' => false, 'websites' => []]);
        }

        $days = (int) $this->request->getGet('days');
        if (! in_array($days, [7, 14, 30, 90], true)) {
            $days = 7;
        }
        $cacheKey = 'bd_cview_' . md5($clientId . '|' . $days);
        $report   = cache($cacheKey);
        if (! is_array($report)) {
            $report = (new BigDaddyReportService())->build(new BigDaddyService(null, $clientId), $clients->limits($clientId), $days);
            cache()->save($cacheKey, $report, 900);
        }
        $client   = $clientId === '' ? null : $clients->find($clientId);
        $canEdit  = $client !== null && $clients->portalEdit($clientId);
        $websites = [];
        if ($client !== null) {
            foreach ((new BigDaddyWebsiteService())->all() as $row) {
                if (strtolower($row['client']) === strtolower($client['name'])) {
                    $websites[] = ['id' => $row['id'], 'name' => $row['name'], 'url' => $row['url'], 'measurement_id' => $row['measurement_id']];
                }
            }
        }

        return view('bigdaddy/client_view', [
            'found'      => true,
            'clientName' => $client === null ? 'Report' : $client['name'],
            'days'       => $days,
            'report'     => $report,
            'token'      => $token,
            'canEdit'    => $canEdit,
            'websites'   => $websites,
        ]);
    }

    /** POST: the client adds a website to its own list (only when the admin allowed it). */
    public function websiteAdd(string $token): ResponseInterface
    {
        $client = $this->allowedClient($token);
        if ($client === null) {
            return $this->response->setStatusCode(404)->setBody('Not found.');
        }
        $result = (new BigDaddyWebsiteService())->add($client['name'], (string) $this->request->getPost('name'), (string) $this->request->getPost('url'), (string) $this->request->getPost('measurement_id'));
        if ($result['ok']) {
            log_activity('create', 'platform', 'BigDaddy client added a website from its link', ['client_id' => $client['id']]);
        }

        return redirect()->to(site_url('client-view/' . $token))->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    /** POST: the client edits one of its own websites. */
    public function websiteEdit(string $token): ResponseInterface
    {
        $client = $this->allowedClient($token);
        if ($client === null) {
            return $this->response->setStatusCode(404)->setBody('Not found.');
        }
        $result = (new BigDaddyWebsiteService())->update((string) $this->request->getPost('id'), (string) $this->request->getPost('name'), (string) $this->request->getPost('url'), (string) $this->request->getPost('measurement_id'), $client['name']);
        if ($result['ok']) {
            log_activity('update', 'platform', 'BigDaddy client edited a website from its link', ['client_id' => $client['id']]);
        }

        return redirect()->to(site_url('client-view/' . $token))->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    /** The client for a link code when the admin allowed website changes, else null. */
    private function allowedClient(string $token): ?array
    {
        $clients  = new BigDaddyClientService();
        $clientId = $clients->idForShareToken($token);
        if ($clientId === null || $clientId === '' || ! $clients->portalEdit($clientId)) {
            return null;
        }

        return $clients->find($clientId);
    }
}
