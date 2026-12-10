<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\ContactTasks;
use App\Libraries\Deals;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Sales pipeline board. pipeline.view to see, pipeline.manage to add, edit, move and delete deals.
 */
class Pipeline extends BaseController
{
    public function index(): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('pipeline.view')) {
            return $denied;
        }

        return $this->render('pipeline/index', [
            'pageTitle' => 'Pipeline',
            'canManage' => can('pipeline.manage'),
            'assignees' => (new ContactTasks())->assignees(),
            'stages'    => Deals::STAGES,
        ]);
    }

    /** Board JSON: every stage with its count, value and cards. */
    public function board(): ResponseInterface
    {
        if ($denied = $this->requirePermission('pipeline.view')) {
            return $denied;
        }

        model(\App\Models\DealModel::class);

        return $this->jsonResponse(true, (new Deals())->board(), 'OK');
    }

    public function store(): ResponseInterface
    {
        return $this->save(null);
    }

    public function update(int $id): ResponseInterface
    {
        return $this->save($id);
    }

    public function move(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('pipeline.manage')) {
            return $denied;
        }
        $stage = (string) $this->request->getPost('stage');
        $res   = (new Deals())->move($id, $stage);
        if (! $res['ok']) {
            return $this->jsonResponse(false, null, $res['message'], [], $res['status']);
        }
        $this->logActivity('update', 'pipeline', 'Deal moved to ' . $stage, ['deal_id' => $id]);

        return $this->jsonResponse(true, null, $res['message']);
    }

    public function delete(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('pipeline.manage')) {
            return $denied;
        }
        if (! (new Deals())->delete($id)) {
            return $this->jsonResponse(false, null, 'Deal not found.', [], 404);
        }
        $this->logActivity('delete', 'pipeline', 'Deal deleted', ['deal_id' => $id]);

        return $this->jsonResponse(true, null, 'Deal deleted.');
    }

    private function save(?int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('pipeline.manage')) {
            return $denied;
        }

        $res = (new Deals())->save($this->requestInput(), $id, $this->userId());
        if (! $res['ok']) {
            return $this->jsonResponse(false, null, $res['message'], [], $res['status']);
        }
        $this->logActivity($id === null ? 'create' : 'update', 'pipeline', 'Deal saved', ['deal_id' => (int) $res['data']['id']]);

        return $this->jsonResponse(true, $res['data'], $id === null ? 'Deal added.' : 'Deal updated.');
    }
}
