<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * REST API v1 helpers for the 24/7 AI agent: the team members of this client with a phone number (to send them
 * updates on WhatsApp), and a place to save the agent's run report in the client's activity log.
 */
class AgentController extends BaseV1Controller
{
    /**
     * GET /api/v1/team/members?role=manager
     * Active users that have a phone number, with the role and whether their WhatsApp 24 hour window is open
     * (they wrote to the business number in the last 24 hours), so the agent knows to send text or a template.
     */
    public function members(): ResponseInterface
    {
        $role    = strtolower(trim((string) ($this->request->getGet('role') ?? '')));
        $builder = db_connect()->table('users u')
            ->select('u.id, u.name, u.phone, r.slug AS role')
            ->join('roles r', 'r.id = u.role_id', 'left')
            ->where('u.status', 'active')
            ->where('u.deleted_at', null)
            ->where('u.phone IS NOT NULL', null, false)
            ->where('u.phone !=', '');
        if ($role !== '') {
            $builder->where('r.slug', $role);
        }
        $rows = $builder->orderBy('u.name', 'ASC')->limit(200)->get()->getResultArray();

        $list = [];
        foreach ($rows as $row) {
            $digits = preg_replace('/\D+/', '', (string) $row['phone']);
            if (strlen((string) $digits) < 10 || strlen((string) $digits) > 15) {
                continue; // not a usable number with country code
            }
            if (strlen((string) $digits) === 10 && ! str_starts_with(trim((string) $row['phone']), '+')) {
                continue; // 10 digits without a country code: the country is unknown, so it would reach a wrong number
            }
            $contact = db_connect()->table('contacts')->select('id, last_reply_at')->where("REPLACE(mobile, '+', '') =", $digits)->get()->getRowArray();
            $list[]  = [
                'user_id'    => (int) $row['id'],
                'name'       => (string) $row['name'],
                'role'       => (string) ($row['role'] ?? ''),
                'phone'      => '+' . $digits,
                'within_24h' => is_array($contact) && contact_within_24h_window(['id' => (int) $contact['id'], 'last_reply_at' => $contact['last_reply_at'] ?? null], false),
            ];
        }

        return $this->respondSuccess(['members' => $list, 'total' => count($list)], 'Team members with a phone number loaded.');
    }

    /** POST /api/v1/agent/report  {summary, answered, handed_over, problems}: saved in the activity log of this client. */
    public function saveReport(): ResponseInterface
    {
        $in      = $this->getJsonPayload();
        $summary = trim((string) ($in['summary'] ?? ''));
        if ($summary === '') {
            return $this->respondError('summary is required.', 422);
        }
        log_activity('agent_run', 'ai_agent', 'AI agent run report', [
            'summary'     => mb_substr($summary, 0, 1000),
            'answered'    => (int) ($in['answered'] ?? 0),
            'handed_over' => (int) ($in['handed_over'] ?? 0),
            'problems'    => mb_substr(trim((string) ($in['problems'] ?? '')), 0, 500),
        ]);

        return $this->respondSuccess(null, 'Report saved.');
    }
}
