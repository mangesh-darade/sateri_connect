<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Libraries\ElintOmLeadPushService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * REST API v1: read the leads of the client's connected ElintOm LMS.
 */
class LmsController extends BaseV1Controller
{
    /**
     * Leads of the ElintOm LMS, newest first, with paging and a text search.
     * GET /api/v1/lms/leads?page=1&per_page=50&q=text
     */
    public function leads(): ResponseInterface
    {
        $page    = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage = min(200, max(1, (int) ($this->request->getGet('per_page') ?? 50)));
        $q       = mb_strtolower(trim(strip_tags((string) $this->request->getGet('q'))));
        if (mb_strlen($q) > 100) {
            $q = mb_substr($q, 0, 100);
        }

        $result = (new ElintOmLeadPushService())->fetchLeadList();
        if (! $result['ok']) {
            return $this->respondError($result['message'], 502);
        }

        $leads = array_reverse($result['leads']);
        if ($q !== '') {
            $found = [];
            foreach ($leads as $lead) {
                if (mb_strpos(mb_strtolower(json_encode($lead, JSON_UNESCAPED_UNICODE)), $q) !== false) {
                    $found[] = $lead;
                }
            }
            $leads = $found;
        }
        $total = count($leads);

        return $this->respondSuccess([
            'leads'    => array_slice($leads, ($page - 1) * $perPage, $perPage),
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
        ], 'Leads loaded.');
    }
}
