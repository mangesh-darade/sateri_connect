<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\ContactModel;
use App\Models\ContactTaskModel;
use App\Models\UserModel;

/**
 * Follow-up tasks. Services return ['ok', 'status', 'message'] and never throw to the controller.
 */
class ContactTasks
{
    /**
     * @param array<string, mixed> $input title, due_at (datetime-local), assigned_to, contact_mobile
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function save(array $input, ?int $id, ?int $userId): array
    {
        $model = model(ContactTaskModel::class);
        if ($id !== null && $model->find($id) === null) {
            return ['ok' => false, 'status' => 404, 'message' => 'Task not found.'];
        }

        $title = trim(mb_substr((string) ($input['title'] ?? ''), 0, 191));
        if ($title === '') {
            return ['ok' => false, 'status' => 422, 'message' => 'Write what has to be done.'];
        }

        $due = null;
        $dueInput = trim((string) ($input['due_at'] ?? ''));
        if ($dueInput !== '') {
            $due = AppDateTime::localToStorage(str_replace('T', ' ', $dueInput));
            if ($due === null || $due === '' || strtotime($due . ' UTC') === false) {
                return ['ok' => false, 'status' => 422, 'message' => 'Choose a valid due date and time.'];
            }
        }

        $assignedTo = (int) ($input['assigned_to'] ?? 0);
        if ($assignedTo > 0 && model(UserModel::class)->find($assignedTo) === null) {
            return ['ok' => false, 'status' => 422, 'message' => 'The person you chose was not found.'];
        }

        $contactId = null;
        $mobile    = trim((string) ($input['contact_mobile'] ?? ''));
        if ($mobile !== '') {
            $contact = model(ContactModel::class)->findByMobile(normalize_phone($mobile));
            if (! is_array($contact)) {
                return ['ok' => false, 'status' => 422, 'message' => 'No contact has that mobile number.'];
            }
            $contactId = (int) $contact['id'];
        }

        $data = ['title' => $title, 'due_at' => $due, 'assigned_to' => $assignedTo > 0 ? $assignedTo : null, 'contact_id' => $contactId];
        if ($id === null) {
            $data['status']     = 'open';
            $data['created_by'] = $userId;
            $id                 = (int) $model->insert($data);
        } else {
            $model->update($id, $data);
        }

        return ['ok' => true, 'status' => 200, 'message' => 'Saved.', 'data' => ['id' => $id]];
    }

    /**
     * @return array{ok: bool, status: int, message: string}
     */
    public function setDone(int $id, bool $done): array
    {
        $model = model(ContactTaskModel::class);
        if ($model->find($id) === null) {
            return ['ok' => false, 'status' => 404, 'message' => 'Task not found.'];
        }
        $model->update($id, ['status' => $done ? 'done' : 'open', 'done_at' => $done ? date('Y-m-d H:i:s') : null]);

        return ['ok' => true, 'status' => 200, 'message' => $done ? 'Task marked done.' : 'Task reopened.'];
    }

    public function delete(int $id): bool
    {
        $model = model(ContactTaskModel::class);
        if ($model->find($id) === null) {
            return false;
        }
        $model->delete($id);

        return true;
    }

    /**
     * Active users for the "assigned to" list.
     *
     * @return list<array{id: int, name: string}>
     */
    public function assignees(): array
    {
        $rows = model(UserModel::class)->select('id, name')->where('status', 'active')->orderBy('name', 'ASC')->findAll(200);

        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name']], is_array($rows) ? $rows : []);
    }
}
