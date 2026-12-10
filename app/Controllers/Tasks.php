<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\AppDateTime;
use App\Libraries\ContactTasks;
use App\Libraries\DataTablesQuery;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Follow-up tasks for the team: what to do, for which contact, by when. tasks.view to see, tasks.manage to change.
 */
class Tasks extends BaseController
{
    public function index(): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('tasks.view')) {
            return $denied;
        }

        return $this->render('tasks/index', [
            'pageTitle' => 'Tasks',
            'canManage' => can('tasks.manage'),
            'assignees' => (new ContactTasks())->assignees(),
        ]);
    }

    /** DataTables JSON. Filters: status (open/done), mine=1 (assigned to me). */
    public function data(): ResponseInterface
    {
        if ($denied = $this->requirePermission('tasks.view')) {
            return $denied;
        }

        model(\App\Models\ContactTaskModel::class);

        return $this->response->setJSON(DataTablesQuery::respond($this->request, [
            'builder'  => static fn () => db_connect()->table('contact_tasks t')
                ->select('t.id, t.title, t.due_at, t.status, t.assigned_to, t.contact_id, c.name AS contact_name, c.mobile AS contact_mobile, u.name AS user_name')
                ->join('contacts c', 'c.id = t.contact_id', 'left')
                ->join('users u', 'u.id = t.assigned_to', 'left'),
            'columns'  => [0 => 't.title', 1 => 'c.name', 2 => 'u.name', 3 => 't.due_at', 4 => 't.status'],
            'search'   => ['t.title', 'c.name', 'c.mobile'],
            'order'    => [3, 'asc'],
            'tiebreak' => 't.id',
            'filters'  => function ($b, array $get): void {
                $status = (string) ($get['status'] ?? '');
                if (in_array($status, ['open', 'done'], true)) {
                    $b->where('t.status', $status);
                }
                if ((string) ($get['mine'] ?? '') === '1') {
                    $b->where('t.assigned_to', (int) $this->userId());
                }
            },
            'map'      => static function (array $r): array {
                $due = (string) ($r['due_at'] ?? '');

                return [
                    'id'             => (int) $r['id'],
                    'title'          => (string) $r['title'],
                    'status'         => (string) $r['status'],
                    'assigned_to'    => (int) $r['assigned_to'],
                    'user_name'      => (string) ($r['user_name'] ?? ''),
                    'contact_id'     => (int) $r['contact_id'],
                    'contact_name'   => (string) ($r['contact_name'] ?? ''),
                    'contact_mobile' => (string) ($r['contact_mobile'] ?? ''),
                    // due_at fills the edit form (datetime-local); due_label is shown in the table.
                    'due_at'         => $due !== '' ? AppDateTime::format($due, 'Y-m-d\TH:i') : '',
                    'due_label'      => $due !== '' ? AppDateTime::format($due) : '',
                    'overdue'        => $due !== '' && $r['status'] === 'open' && strtotime($due . ' UTC') < time(),
                ];
            },
        ]));
    }

    public function store(): ResponseInterface
    {
        return $this->save(null);
    }

    public function update(int $id): ResponseInterface
    {
        return $this->save($id);
    }

    public function done(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('tasks.manage')) {
            return $denied;
        }
        $done = (string) $this->request->getPost('done') !== '0';
        $res  = (new ContactTasks())->setDone($id, $done);
        if (! $res['ok']) {
            return $this->jsonResponse(false, null, $res['message'], [], $res['status']);
        }
        $this->logActivity('update', 'tasks', $done ? 'Task marked done' : 'Task reopened', ['task_id' => $id]);

        return $this->jsonResponse(true, null, $res['message']);
    }

    public function delete(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('tasks.manage')) {
            return $denied;
        }
        if (! (new ContactTasks())->delete($id)) {
            return $this->jsonResponse(false, null, 'Task not found.', [], 404);
        }
        $this->logActivity('delete', 'tasks', 'Task deleted', ['task_id' => $id]);

        return $this->jsonResponse(true, null, 'Task deleted.');
    }

    private function save(?int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('tasks.manage')) {
            return $denied;
        }

        $res = (new ContactTasks())->save($this->requestInput(), $id, $this->userId());
        if (! $res['ok']) {
            return $this->jsonResponse(false, null, $res['message'], [], $res['status']);
        }
        $this->logActivity($id === null ? 'create' : 'update', 'tasks', 'Task saved', ['task_id' => (int) $res['data']['id']]);

        return $this->jsonResponse(true, $res['data'], $id === null ? 'Task added.' : 'Task updated.');
    }
}
