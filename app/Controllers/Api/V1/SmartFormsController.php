<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Libraries\SmartFormService;
use App\Models\SmartFormModel;
use App\Models\SmartFormResponseModel;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;

/**
 * Smart (lead) forms: GET /api/v1/forms lists them, POST creates one, GET /{id} reads one and
 * GET /{id}/responses lists the submitted answers. Forms are never deleted through the API.
 */
class SmartFormsController extends BaseV1Controller
{
    public function index(): ResponseInterface
    {
        $rows = db_connect()->table('smart_forms f')
            ->select('f.*')
            ->select('(SELECT COUNT(*) FROM smart_form_responses r WHERE r.form_id = f.id) AS response_count', false)
            ->orderBy('f.id', 'DESC')
            ->limit(200)
            ->get()
            ->getResultArray();
        $list = [];
        foreach ($rows as $row) {
            $list[] = [
                'id'        => (int) $row['id'],
                'name'      => (string) $row['name'],
                'status'    => (string) $row['status'],
                'design'    => (string) ($row['design'] ?? 'classic'),
                'url'       => SmartFormService::publicUrl((string) $row['slug']),
                'responses' => (int) $row['response_count'],
            ];
        }

        return $this->respondSuccess(['forms' => $list, 'total' => count($list)], 'Forms loaded.');
    }

    public function show(string $id): ResponseInterface
    {
        $form = model(SmartFormModel::class)->find((int) $id);
        if (! is_array($form)) {
            return $this->respondError('Form not found.', 404);
        }

        return $this->respondSuccess($this->formData($form), 'Form loaded.');
    }

    public function create(): ResponseInterface
    {
        $in = $this->getJsonPayload();
        foreach (['name', 'slug', 'status', 'design', 'success_message'] as $key) {
            if (isset($in[$key]) && ! is_string($in[$key])) {
                return $this->respondError($key . ' must be text.', 422);
            }
        }
        if (! is_array($in['fields'] ?? null)) {
            return $this->respondError('fields must be a list.', 422);
        }
        foreach ($in['fields'] as $field) {
            foreach (['key', 'label', 'type', 'placeholder', 'width'] as $key) {
                if (isset($field[$key]) && ! is_string($field[$key])) {
                    return $this->respondError('Field ' . $key . ' must be text.', 422);
                }
            }
        }
        if (($in['status'] ?? '') !== 'active') {
            $in['status'] = 'paused';
        }

        $service = new SmartFormService();
        try {
            $id = $service->save($in);
        } catch (DatabaseException $e) {
            log_message('error', 'Smart form API create failed: {msg}', ['msg' => $e->getMessage()]);

            return $this->respondError('Could not save the form.', 500);
        } catch (RuntimeException $e) {
            return $this->respondError($e->getMessage(), 422);
        }
        log_activity('create', 'smart_forms', 'Smart form created via API', ['form_id' => $id]);

        return $this->respondSuccess($this->formData(model(SmartFormModel::class)->find($id)), 'Form created.');
    }

    public function responses(string $id): ResponseInterface
    {
        if (! is_array(model(SmartFormModel::class)->find((int) $id))) {
            return $this->respondError('Form not found.', 404);
        }

        $page    = max(1, (int) $this->request->getGet('page'));
        $perPage = min(100, max(1, (int) ($this->request->getGet('per_page') ?: 50)));
        $model   = model(SmartFormResponseModel::class);
        $total   = $model->where('form_id', (int) $id)->countAllResults();
        $rows    = $model->where('form_id', (int) $id)->orderBy('id', 'DESC')->findAll($perPage, ($page - 1) * $perPage);
        $list    = [];
        foreach ($rows as $row) {
            $list[] = [
                'id'         => (int) $row['id'],
                'contact_id' => (int) ($row['contact_id'] ?? 0),
                'answers'    => json_decode((string) ($row['payload'] ?? ''), true) ?: [],
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }

        return $this->respondSuccess(['responses' => $list, 'total' => $total, 'page' => $page, 'per_page' => $perPage], 'Responses loaded.');
    }

    /**
     * @param array<string, mixed> $form
     *
     * @return array<string, mixed>
     */
    private function formData(array $form): array
    {
        return ['id' => (int) $form['id']]
            + (new SmartFormService())->definition($form)
            + ['url' => SmartFormService::publicUrl((string) $form['slug'])];
    }
}
