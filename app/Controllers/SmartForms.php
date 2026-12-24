<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\ContactExportService;
use App\Libraries\DataTablesQuery;
use App\Libraries\SmartFormService;
use App\Models\SmartFormModel;
use App\Models\SmartFormResponseModel;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;
use Throwable;

/**
 * Admin smart forms, plus the public share page.
 */
class SmartForms extends BaseController
{
    public function index(): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('contacts.view')) {
            return $denied;
        }

        return $this->render('smart_forms/index', [
            'pageTitle'       => 'Smart Forms',
            'hasForms'        => db_connect()->table('smart_forms')->countAllResults() > 0,
            'captchaSiteKey'  => SmartFormService::recaptchaSiteKey(),
            'captchaReady'    => SmartFormService::recaptchaReady(),
        ]);
    }

    /**
     * Server-side DataTables feed for the smart form list.
     */
    public function data(): ResponseInterface
    {
        if ($denied = $this->requirePermission('contacts.view')) {
            return $denied;
        }

        return $this->response->setJSON(DataTablesQuery::respond($this->request, [
            'builder'  => static fn () => db_connect()->table('smart_forms f')
                ->select('f.id, f.name, f.slug, f.status')
                ->select('(SELECT COUNT(*) FROM smart_form_responses r WHERE r.form_id = f.id) AS response_count', false),
            'columns'  => [
                1 => 'f.name',
                2 => 'f.status',
                3 => '(SELECT COUNT(*) FROM smart_form_responses r2 WHERE r2.form_id = f.id)',
            ],
            'search'   => ['f.name', 'f.slug', 'f.status'],
            'order'    => [1, 'asc'],
            'tiebreak' => 'f.id',
            'map'      => static fn (array $r): array => [
                'id'        => (int) $r['id'],
                'name'      => (string) $r['name'],
                'slug'      => (string) $r['slug'],
                'url'       => SmartFormService::publicUrl((string) $r['slug']),
                'status'    => (string) $r['status'],
                'responses' => (int) ($r['response_count'] ?? 0),
                'edit_url'  => site_url('smart-forms/' . (int) $r['id'] . '/edit'),
                'export_url' => site_url('smart-forms/' . (int) $r['id'] . '/export'),
                'csv_url'   => site_url('smart-forms/' . (int) $r['id'] . '/responses-export'),
                'embed'     => '<iframe src="' . SmartFormService::publicUrl((string) $r['slug']) . '" width="100%" height="640" style="border:0"></iframe>',
            ],
        ]));
    }

    public function create(): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('contacts.create')) {
            return $denied;
        }

        $template = SmartFormService::template((string) $this->request->getGet('template'));

        return $this->render('smart_forms/form', [
            'pageTitle' => 'New form',
            'form'      => $template,
            'fields'    => $template['fields'] ?? SmartFormService::normalizeFields([]),
            'responses' => [],
        ]);
    }

    public function saveCaptcha(): ResponseInterface
    {
        // Changing these keys can switch off the robot check of every public form.
        if ($denied = $this->requirePermission('settings.edit')) {
            return $denied;
        }

        $site = trim((string) $this->request->getPost('recaptcha_site_key'));
        $secret = trim((string) $this->request->getPost('recaptcha_secret_key'));
        if ($site === '' || ($secret === '' && ! SmartFormService::recaptchaReady())) {
            return redirect()->to('/smart-forms')->with('error', 'Paste both the reCAPTCHA site key and secret key.');
        }

        $settings = service('settingsService');
        $settings->set('recaptcha_site_key', $site, 'smart_forms', false);
        if ($secret !== '') {
            $settings->set('recaptcha_secret_key', $secret, 'smart_forms');
        }
        $this->logActivity('update', 'smart_forms', 'Google reCAPTCHA keys saved');

        return redirect()->to('/smart-forms')->with('success', 'reCAPTCHA saved. The I’m not a robot checkbox is on every form.');
    }

    public function export(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('contacts.export')) {
            return $denied;
        }

        $form = model(SmartFormModel::class)->find($id);
        if (! is_array($form)) {
            return redirect()->to('/smart-forms')->with('error', 'Form not found.');
        }

        $this->logActivity('export', 'smart_forms', 'Smart form exported', ['form_id' => $id]);
        $json = (string) json_encode((new SmartFormService())->definition($form), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        return $this->response->download('form-' . $form['slug'] . '.json', $json);
    }

    public function exportMany(): ResponseInterface
    {
        if ($denied = $this->requirePermission('contacts.export')) {
            return $denied;
        }

        $ids   = $this->idList((string) $this->request->getGet('ids'));
        $forms = $ids === [] ? [] : model(SmartFormModel::class)->whereIn('id', $ids)->orderBy('id', 'ASC')->findAll();
        if ($forms === []) {
            return redirect()->to('/smart-forms')->with('error', 'Select at least one form.');
        }

        $service = new SmartFormService();
        $list    = [];
        foreach ($forms as $form) {
            $list[] = $service->definition($form);
        }
        $this->logActivity('export', 'smart_forms', 'Smart forms exported', ['count' => count($list)]);
        $json = (string) json_encode(['type' => 'smart_forms', 'forms' => $list], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        return $this->response->download('smart-forms.json', $json);
    }

    public function deleteMany(): ResponseInterface
    {
        if ($denied = $this->requirePermission('contacts.delete')) {
            return $denied;
        }

        $ids = $this->idList((string) $this->request->getPost('ids'));
        if ($ids === []) {
            return redirect()->to('/smart-forms')->with('error', 'Select at least one form.');
        }

        $db = db_connect();
        $db->transStart();
        model(SmartFormResponseModel::class)->whereIn('form_id', $ids)->delete();
        model(SmartFormModel::class)->whereIn('id', $ids)->delete();
        $db->transComplete();
        if (! $db->transStatus()) {
            return redirect()->to('/smart-forms')->with('error', 'Could not delete. Try again.');
        }
        $this->logActivity('delete', 'smart_forms', 'Smart forms deleted', ['form_ids' => $ids]);

        return redirect()->to('/smart-forms')->with('success', 'Deleted.');
    }

    /**
     * @return list<int> at most 100 ids from "1,2,3"
     */
    private function idList(string $ids): array
    {
        $out = array_filter(array_map('intval', explode(',', $ids)), static fn (int $id): bool => $id > 0);

        return array_slice(array_values(array_unique($out)), 0, 100);
    }

    public function exportResponses(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('contacts.export')) {
            return $denied;
        }

        $form = model(SmartFormModel::class)->find($id);
        if (! is_array($form)) {
            return redirect()->to('/smart-forms')->with('error', 'Form not found.');
        }

        $fields = model(SmartFormModel::class)->fieldsOf($form);
        $rows   = model(SmartFormResponseModel::class)->where('form_id', $id)->orderBy('id', 'DESC')->findAll(10000);
        $header = ['When', 'Contact ID'];
        foreach ($fields as $field) {
            $header[] = (string) ($field['label'] ?? $field['key'] ?? '');
        }

        $out = fopen('php://temp', 'r+');
        fputcsv($out, array_map([ContactExportService::class, 'safeCell'], $header), ',', '"', '');
        foreach ($rows as $row) {
            $answers = json_decode((string) ($row['payload'] ?? ''), true);
            $line    = [(string) ($row['created_at'] ?? ''), (string) ($row['contact_id'] ?? '')];
            foreach ($fields as $field) {
                $line[] = (string) ($answers[$field['key'] ?? ''] ?? '');
            }
            fputcsv($out, array_map([ContactExportService::class, 'safeCell'], $line), ',', '"', '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        $this->logActivity('export', 'smart_forms', 'Smart form responses exported', ['form_id' => $id, 'rows' => count($rows)]);

        return $this->response->download('responses-' . $form['slug'] . '.csv', $csv);
    }

    public function import(): ResponseInterface
    {
        if ($denied = $this->requirePermission('contacts.import')) {
            return $denied;
        }
        if ($denied = $this->requirePermission('contacts.create')) {
            return $denied;
        }

        $file = $this->request->getFile('form_file');
        if ($file === null || ! $file->isValid() || $file->getSize() > 1048576 || strtolower($file->getClientExtension()) !== 'json') {
            return redirect()->to('/smart-forms')->with('error', 'Choose a form export file (.json, up to 1 MB).');
        }

        try {
            $ids = (new SmartFormService())->importFile((string) file_get_contents($file->getTempName()));
            $this->logActivity('import', 'smart_forms', 'Smart forms imported', ['form_ids' => $ids]);
            if (count($ids) > 1) {
                return redirect()->to('/smart-forms')->with('success', count($ids) . ' forms imported as paused.');
            }
            $id = $ids[0];

            return redirect()->to('/smart-forms/' . $id . '/edit')->with('success', 'Form imported as paused. Check it, then set it to Active.');
        } catch (DatabaseException $e) {
            log_message('error', 'Smart form import failed: {msg}', ['msg' => $e->getMessage()]);

            return redirect()->to('/smart-forms')->with('error', 'Could not import the file. Try again.');
        } catch (RuntimeException $e) {
            return redirect()->to('/smart-forms')->with('error', $e->getMessage());
        }
    }

    public function store(): ResponseInterface
    {
        if ($denied = $this->requirePermission('contacts.create')) {
            return $denied;
        }

        try {
            $id = (new SmartFormService())->save($this->formInput());
            $this->logActivity('create', 'smart_forms', 'Smart form created', ['form_id' => $id]);

            return redirect()->to('/smart-forms/' . $id . '/edit')->with('success', 'Form created. Share the link below.');
        } catch (RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function edit(int $id): string|ResponseInterface
    {
        if ($denied = $this->requirePermission('contacts.view')) {
            return $denied;
        }

        $form = model(SmartFormModel::class)->find($id);
        if (! is_array($form)) {
            return redirect()->to('/smart-forms')->with('error', 'Form not found.');
        }

        $responses = model(SmartFormResponseModel::class)
            ->where('form_id', $id)
            ->orderBy('id', 'DESC')
            ->findAll(20);

        $bookings = model(SmartFormResponseModel::class)
            ->where('form_id', $id)
            ->where('slot_at >=', date('Y-m-d 00:00:00'))
            ->orderBy('slot_at', 'ASC')
            ->findAll(200);

        return $this->render('smart_forms/form', [
            'pageTitle' => 'Edit form',
            'form'      => $form,
            'fields'    => model(SmartFormModel::class)->fieldsOf($form),
            'responses' => $responses,
            'bookings'  => $bookings,
        ]);
    }

    public function update(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('contacts.edit')) {
            return $denied;
        }

        try {
            (new SmartFormService())->save($this->formInput(), $id);
            $this->logActivity('update', 'smart_forms', 'Smart form updated', ['form_id' => $id]);

            return redirect()->to('/smart-forms/' . $id . '/edit')->with('success', 'Form saved.');
        } catch (RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function delete(int $id): ResponseInterface
    {
        if ($denied = $this->requirePermission('contacts.delete')) {
            return $denied;
        }

        model(SmartFormModel::class)->delete($id);
        model(SmartFormResponseModel::class)->where('form_id', $id)->delete();
        $this->logActivity('delete', 'smart_forms', 'Smart form deleted', ['form_id' => $id]);

        return redirect()->to('/smart-forms')->with('success', 'Form deleted.');
    }

    public function cancelBooking(int $id, int $responseId): ResponseInterface
    {
        if ($denied = $this->requirePermission('contacts.edit')) {
            return $denied;
        }

        $form = model(SmartFormModel::class)->find($id);
        if (! is_array($form)) {
            return redirect()->to('/smart-forms')->with('error', 'Form not found.');
        }

        $result = (new SmartFormService())->cancelBooking($form, $responseId);
        if ($result['ok']) {
            $this->logActivity('update', 'smart_forms', 'Smart form booking cancelled', ['form_id' => $id, 'response_id' => $responseId]);
        }

        return redirect()->to('/smart-forms/' . $id . '/edit')->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function showPublic(string $slug): string
    {
        $this->connectPublicTenant();
        $form = model(SmartFormModel::class)->findBySlug($slug);
        if ($form === null) {
            return $this->publicPage(null, 'This form does not exist.', false);
        }

        return $this->publicPage($form, '', false);
    }

    public function submitPublic(string $slug): ResponseInterface|string
    {
        $this->connectPublicTenant();
        $form = model(SmartFormModel::class)->findBySlug($slug);
        if ($form === null) {
            return $this->publicPage(null, 'This form does not exist.', false);
        }

        try {
            $result = (new SmartFormService())->submit($form, $this->request->getPost() ?? []);
            $this->logActivity('create', 'smart_forms', 'Smart form response received', [
                'form_id'    => (int) $form['id'],
                'contact_id' => $result['contact_id'],
            ]);

            return $this->publicPage($form, (string) ($form['success_message'] ?? 'Thank you.'), true);
        } catch (RuntimeException $e) {
            return $this->publicPage($form, $e->getMessage(), false);
        } catch (Throwable $e) {
            log_message('error', 'Smart form submit failed: {msg}', ['msg' => $e->getMessage()]);

            return $this->publicPage($form, 'Could not submit the form. Try again.', false);
        }
    }

    private function connectPublicTenant(): void
    {
        $key = strtolower(trim((string) ($this->request->getGet('t') ?: $this->request->getPost('t'))));
        if ($key !== '') {
            \App\Libraries\TenantResolver::ensureFromPublicKey($key);

            return;
        }

        \App\Libraries\TenantResolver::ensureFromSession();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function countryOptions(): array
    {
        try {
            $rows = function_exists('countries_list') ? countries_list() : [];
        } catch (Throwable) {
            $rows = [];
        }

        return $rows !== [] ? $rows : [[
            'name' => 'India', 'iso2' => 'IN', 'dial_code' => '91', 'min_digits' => 10, 'max_digits' => 10,
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    private function formInput(): array
    {
        $labels = (array) $this->request->getPost('field_label');
        $types  = (array) $this->request->getPost('field_type');
        $keys   = (array) $this->request->getPost('field_key');
        $req    = (array) $this->request->getPost('field_required');
        $options = (array) $this->request->getPost('field_options');
        $placeholders = (array) $this->request->getPost('field_placeholder');
        $widths = (array) $this->request->getPost('field_width');
        $days = (array) $this->request->getPost('field_days');
        $fields = [];
        foreach ($labels as $i => $label) {
            $fields[] = [
                'label'    => $label,
                'type'     => $types[$i] ?? 'text',
                'key'      => $keys[$i] ?? '',
                'required' => (string) ($req[$i] ?? '') === '1',
                'options'  => $options[$i] ?? '',
                'placeholder' => $placeholders[$i] ?? '',
                'width'    => $widths[$i] ?? '',
                'days'     => $days[$i] ?? [],
            ];
        }

        return [
            'name'            => $this->request->getPost('name'),
            'slug'            => $this->request->getPost('slug'),
            'status'          => $this->request->getPost('status'),
            'design'          => $this->request->getPost('design'),
            'success_message' => $this->request->getPost('success_message'),
            'fields'          => $fields,
            'settings'        => [
                'subtitle'    => $this->request->getPost('subtitle'),
                'button_text' => $this->request->getPost('button_text'),
                'color'       => $this->request->getPost('use_color') ? $this->request->getPost('color') : '',
                'css'         => $this->request->getPost('custom_css'),
            ],
        ];
    }

    /**
     * @param array<string, mixed>|null $form
     */
    private function publicPage(?array $form, string $notice, bool $done): string
    {
        // secureheaders is off for these pages so any website can frame them; keep the other protections.
        $this->response->setHeader('X-Content-Type-Options', 'nosniff');
        $this->response->setHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        return view('smart_forms/public', [
            'title'  => (string) ($form['name'] ?? 'Form'),
            'form'   => $form,
            'fields' => is_array($form) ? model(SmartFormModel::class)->fieldsOf($form) : [],
            'taken'  => is_array($form) ? (new SmartFormService())->takenSlots((int) $form['id']) : [],
            'notice'    => $notice,
            'done'      => $done,
            'tenant'     => strtolower(trim((string) ($this->request->getGet('t') ?: $this->request->getPost('t')))),
            'countries'  => $this->countryOptions(),
            'captchaKey' => SmartFormService::recaptchaSiteKey(),
            'captchaReady' => SmartFormService::recaptchaReady(),
        ]);
    }
}
