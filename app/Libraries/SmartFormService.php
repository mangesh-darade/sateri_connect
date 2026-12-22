<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\ContactModel;
use App\Models\SmartFormModel;
use App\Models\SmartFormResponseModel;
use RuntimeException;

/**
 * Shareable lead forms: save the definition, and turn a public submit into a contact.
 */
class SmartFormService
{
    public const DESIGNS = ['classic' => 'Classic', 'minimal' => 'Minimal', 'dark' => 'Dark', 'gradient' => 'Gradient'];

    /**
     * Contact custom fields the app fills itself. A public visitor must not write them.
     */
    public static function customKey(string $key): string
    {
        return $key === 'source' || str_starts_with($key, 'elintom_') || str_starts_with($key, 'fb_') ? 'form_' . $key : $key;
    }

    public static function publicUrl(string $slug): string
    {
        $url    = site_url('f/' . rawurlencode($slug));
        $tenant = strtolower(trim((string) (\App\Libraries\TenantContext::get() ?? '')));
        if ($tenant !== '' && $tenant !== 'localhost') {
            $url .= '?t=' . rawurlencode($tenant);
        }

        return $url;
    }

    public static function recaptchaSiteKey(): string
    {
        try {
            return trim((string) service('settingsService')->get('recaptcha_site_key', ''));
        } catch (\Throwable) {
            return '';
        }
    }

    public static function recaptchaReady(): bool
    {
        return self::recaptchaSiteKey() !== '' && self::recaptchaSecret() !== '';
    }

    public static function assertRecaptcha(string $token, string $ip): void
    {
        if (! self::recaptchaReady()) {
            throw new RuntimeException('This form is not accepting responses yet.');
        }
        $token = trim($token);
        if ($token === '') {
            throw new RuntimeException('Please confirm you are not a robot.');
        }

        try {
            $client = \Config\Services::curlrequest([
                'timeout'     => 8,
                'http_errors' => false,
            ], null, null, false);
            $response = $client->post('https://www.google.com/recaptcha/api/siteverify', [
                'form_params' => [
                    'secret'   => self::recaptchaSecret(),
                    'response' => $token,
                    'remoteip' => $ip,
                ],
            ]);
            $decoded = json_decode((string) $response->getBody(), true);
        } catch (\Throwable) {
            throw new RuntimeException('Could not verify the captcha. Try again.');
        }

        if (! is_array($decoded) || empty($decoded['success'])) {
            throw new RuntimeException('Please confirm you are not a robot.');
        }
    }

    private static function recaptchaSecret(): string
    {
        try {
            return trim((string) service('settingsService')->get('recaptcha_secret_key', ''));
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array{key:string,label:string,type:string,required:bool,options?:list<array{key:string,value:string}>}>
     */
    public static function normalizeFields(array $rows): array
    {
        $out     = [];
        $seen    = [];
        $hasMobile = false;

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $type = strtolower(trim((string) ($row['type'] ?? 'text')));
            if (! in_array($type, ['name', 'mobile', 'email', 'text', 'select', 'textarea', 'number', 'url'], true)) {
                $type = 'text';
            }
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') {
                $label = match ($type) {
                    'name'   => 'Name',
                    'mobile' => 'Mobile',
                    'email'  => 'Email',
                    'select' => 'Dropdown',
                    default  => 'Field',
                };
            }
            $key       = strtolower(trim((string) ($row['key'] ?? '')));
            $fromLabel = $key === '';
            if ($fromLabel) {
                $key = strtolower($label);
            }
            $key = preg_replace('/[^a-z0-9_]+/', '_', $key) ?? '';
            $key = trim($key, '_');
            if ($type === 'name') {
                $key = 'name';
            } elseif ($type === 'mobile') {
                $key = 'mobile';
            } elseif ($type === 'email') {
                $key = 'email';
            }
            if ($key === '') {
                $key = 'field_' . (count($out) + 1);
            }
            // name / mobile / email keys belong only to those field types.
            if (in_array($key, ['name', 'mobile', 'email'], true) && $type !== $key) {
                $key .= '_text';
            }
            if ($fromLabel && isset($seen[$key]) && ! in_array($type, ['name', 'mobile', 'email'], true)) {
                $key .= '_' . (count($out) + 1);
            }
            $key = self::customKey($key);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            if ($type === 'mobile') {
                $hasMobile = true;
            }
            $field = [
                'key'      => $key,
                'label'    => mb_substr($label, 0, 80),
                'type'     => $type,
                'required' => $type === 'mobile' || ! empty($row['required']),
            ];
            $placeholder = mb_substr(trim((string) ($row['placeholder'] ?? '')), 0, 120);
            if ($placeholder !== '') {
                $field['placeholder'] = $placeholder;
            }
            if (($row['width'] ?? '') === 'half') {
                $field['width'] = 'half';
            }
            if ($type === 'select') {
                $field['options'] = self::normalizeOptions($row['options'] ?? []);
            }
            $out[] = $field;
            if (count($out) >= 20) {
                break;
            }
        }

        if (! $hasMobile) {
            array_unshift($out, [
                'key'      => 'mobile',
                'label'    => 'Mobile',
                'type'     => 'mobile',
                'required' => true,
            ]);
        }

        return $out;
    }

    /**
     * Dropdown options as key (saved) and value (shown). Accepts a list of {key, value} or plain
     * strings, or the JSON the builder posts.
     *
     * @return list<array{key:string,value:string}>
     */
    public static function normalizeOptions(mixed $options): array
    {
        if (! is_array($options)) {
            $options = json_decode((string) $options, true);
        }
        if (! is_array($options)) {
            return [];
        }

        $out = [];
        foreach ($options as $option) {
            if (is_scalar($option)) {
                $option = ['key' => $option, 'value' => $option];
            }
            if (! is_array($option)) {
                continue;
            }
            $key   = is_scalar($option['key'] ?? null) ? mb_substr(trim((string) $option['key']), 0, 100) : '';
            $value = is_scalar($option['value'] ?? null) ? mb_substr(trim((string) $option['value']), 0, 100) : '';
            if ($key === '') {
                $key = $value;
            }
            if ($value === '') {
                $value = $key;
            }
            if ($key !== '' && ! isset($out[$key])) {
                $out[$key] = ['key' => $key, 'value' => $value];
            }
            if (count($out) >= 100) {
                break;
            }
        }

        return array_values($out);
    }

    /**
     * Page text and colour of the public form. Empty values are left out.
     *
     * @return array{subtitle?:string,button_text?:string,color?:string,css?:string}
     */
    public static function normalizeSettings(mixed $settings): array
    {
        if (! is_array($settings)) {
            $settings = json_decode((string) $settings, true);
        }
        if (! is_array($settings)) {
            return [];
        }

        $out = [];
        foreach (['subtitle' => 255, 'button_text' => 40] as $key => $max) {
            $value = is_scalar($settings[$key] ?? null) ? mb_substr(trim((string) $settings[$key]), 0, $max) : '';
            if ($value !== '') {
                $out[$key] = $value;
            }
        }
        $color = is_scalar($settings['color'] ?? null) ? trim((string) $settings['color']) : '';
        if (preg_match('/^#[0-9a-fA-F]{6}$/D', $color) === 1) {
            $out['color'] = $color;
        }
        // "<" is removed so the CSS can never close its <style> tag on the public page.
        $css = is_scalar($settings['css'] ?? null) ? trim(mb_substr(str_replace('<', '', (string) $settings['css']), 0, 10000)) : '';
        if ($css !== '') {
            $out['css'] = $css;
        }

        return $out;
    }

    /**
     * A ready-made form the admin can start from. Null when the name is unknown.
     *
     * @return array<string, mixed>|null
     */
    public static function template(string $name): ?array
    {
        if ($name !== 'demo_booking') {
            return null;
        }

        $same    = static fn (array $values): array => self::normalizeOptions($values);
        $field   = static fn (string $key, string $label, string $type, bool $required, string $placeholder = '', array $options = [], string $width = 'half'): array
            => ['key' => $key, 'label' => $label, 'type' => $type, 'required' => $required, 'placeholder' => $placeholder, 'options' => $options, 'width' => $width];

        return [
            'name'            => 'Confirm Your Inventory Software Demo',
            'status'          => 'active',
            'design'          => 'minimal',
            'success_message' => 'Demo booking confirmed. We will contact you shortly.',
            'settings'        => [
                'subtitle'    => 'Provide details about your storefront channels to custom-configure your demo environment.',
                'button_text' => 'Confirm Demo Booking',
                'color'       => '#1A5E66',
            ],
            'fields'          => self::normalizeFields([
                $field('demo_slot', 'Demo date and time', 'text', true, 'Pick a date and time', [], 'full'),
                $field('name', 'Full Name', 'name', true, 'John Doe'),
                $field('business_name', 'Business Name', 'text', true, 'Company Ltd'),
                $field('email', 'Work Email', 'email', true, 'name@company.com'),
                $field('mobile', 'WhatsApp / Mobile', 'mobile', true),
                $field('country', 'Country', 'select', true, '', $same(['UAE', 'India', 'Other'])),
                $field('business_type', 'Business Type', 'select', true, '', $same(['Retail', 'Pharmacy', 'Restaurant', 'Wellness', 'Ecommerce', 'Specialty Retail', 'Other'])),
                $field('current_system', 'Current System', 'select', true, '', self::normalizeOptions([
                    ['key' => 'Excel/manual', 'value' => 'Excel / manual'], 'POS', 'Shopify', 'WooCommerce', 'Amazon', 'ERP', ['key' => 'other', 'value' => 'Other'],
                ])),
                $field('stores', 'Number of Stores', 'number', false, 'Optional'),
                $field('source', 'How did you hear about us?', 'select', false, '', $same(['Google Search', 'Google Ads', 'Facebook', 'Instagram', 'YouTube', 'LinkedIn', 'WhatsApp', 'Referral', 'Other']), 'full'),
                $field('volume', 'Monthly Transaction Volume', 'number', false, 'Optional'),
                $field('website', 'Website', 'url', false, 'Optional'),
                $field('integrations', 'Integrations / Architecture Questions', 'textarea', false, 'Tell us about your inventory count, central kitchen setup, or POS brands...', [], 'full'),
            ]),
        ];
    }

    /**
     * The form definition used by export and the API (no responses).
     *
     * @return array<string, mixed>
     */
    public function definition(array $form): array
    {
        return [
            'type'            => 'smart_form',
            'name'            => (string) ($form['name'] ?? ''),
            'slug'            => (string) ($form['slug'] ?? ''),
            'status'          => (string) ($form['status'] ?? 'active'),
            'design'          => (string) ($form['design'] ?? 'classic'),
            'success_message' => (string) ($form['success_message'] ?? ''),
            'settings'        => self::normalizeSettings($form['settings'] ?? []),
            'fields'          => model(SmartFormModel::class)->fieldsOf($form),
        ];
    }

    /**
     * One exported form, or a file of many. Nothing is saved when any of them is invalid.
     *
     * @return list<int> the new form ids
     */
    public function importFile(string $json): array
    {
        $data = json_decode($json, true);
        if (! is_array($data) || ($data['type'] ?? '') !== 'smart_forms') {
            return [$this->import($json)];
        }
        $forms = is_array($data['forms'] ?? null) ? $data['forms'] : [];
        if ($forms === [] || count($forms) > 100) {
            throw new RuntimeException('This is not a smart form export file.');
        }

        $db  = db_connect();
        $ids = [];
        $db->transBegin();
        try {
            foreach ($forms as $form) {
                $ids[] = $this->import((string) json_encode($form));
            }
        } catch (RuntimeException $e) {
            $db->transRollback();
            throw $e;
        }
        $db->transCommit();

        return $ids;
    }

    /**
     * Create a new form from an exported file. It starts paused so it can be checked first.
     */
    public function import(string $json): int
    {
        $data = json_decode($json, true);
        if (! is_array($data) || ($data['type'] ?? '') !== 'smart_form' || ! is_array($data['fields'] ?? null)) {
            throw new RuntimeException('This is not a smart form export file.');
        }
        foreach (['name', 'slug', 'design', 'success_message'] as $key) {
            if (isset($data[$key]) && ! is_string($data[$key])) {
                throw new RuntimeException('This is not a smart form export file.');
            }
        }
        foreach ($data['fields'] as $field) {
            if (! is_array($field)) {
                continue;
            }
            foreach (['key', 'label', 'type', 'placeholder', 'width'] as $key) {
                if (isset($field[$key]) && ! is_string($field[$key])) {
                    throw new RuntimeException('This is not a smart form export file.');
                }
            }
        }
        $data['status'] = 'paused';

        return $this->save($data);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function save(array $input, ?int $id = null): int
    {
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120) {
            throw new RuntimeException('Form name is required (max 120 characters).');
        }

        $fields = self::normalizeFields(is_array($input['fields'] ?? null) ? $input['fields'] : []);
        foreach ($fields as $field) {
            if ($field['type'] === 'select' && $field['options'] === []) {
                throw new RuntimeException('Add at least one value for the dropdown "' . $field['label'] . '".');
            }
        }
        // The fields column is TEXT (64 KB).
        if (strlen((string) json_encode($fields, JSON_UNESCAPED_UNICODE)) > 60000) {
            throw new RuntimeException('The dropdown values are too long. Use fewer or shorter values.');
        }
        $design = (string) ($input['design'] ?? 'classic');
        if (! isset(self::DESIGNS[$design])) {
            $design = 'classic';
        }
        $slug   = $this->uniqueSlug((string) ($input['slug'] ?? ''), $name, $id);
        $status = (string) ($input['status'] ?? 'active') === 'paused' ? 'paused' : 'active';
        $message = trim((string) ($input['success_message'] ?? ''));
        if ($message === '') {
            $message = 'Thank you. We have received your details.';
        }

        $data = [
            'name'            => $name,
            'slug'            => $slug,
            'status'          => $status,
            'design'          => $design,
            'success_message' => mb_substr($message, 0, 255),
            'fields'          => json_encode($fields, JSON_UNESCAPED_UNICODE),
        ];
        // Left as saved when the caller does not send settings.
        if (array_key_exists('settings', $input)) {
            $data['settings'] = json_encode((object) self::normalizeSettings($input['settings']), JSON_UNESCAPED_UNICODE);
        }

        $model = model(SmartFormModel::class);
        if ($id === null || $id <= 0) {
            $data['created_by'] = (int) (session()->get('user_id') ?? 0) ?: null;
            $newId = $model->insert($data);
            if (! $newId) {
                throw new RuntimeException('Could not save the form.');
            }

            return (int) $newId;
        }

        if ($model->find($id) === null) {
            throw new RuntimeException('Form not found.');
        }
        $model->update($id, $data);

        return $id;
    }

    /**
     * @param array<string, mixed> $post
     *
     * @return array{contact_id:int,created:bool}
     */
    public function submit(array $form, array $post): array
    {
        if ((string) ($form['status'] ?? '') !== 'active') {
            throw new RuntimeException('This form is not accepting responses.');
        }

        SmartFormService::assertRecaptcha(
            (string) ($post['g-recaptcha-response'] ?? ''),
            (string) (service('request')->getIPAddress() ?? '')
        );

        $fields  = model(SmartFormModel::class)->fieldsOf($form);
        $answers = [];
        $name    = '';
        $mobile  = '';
        $email   = '';
        $countryName = '';
        $custom  = [];

        foreach ($fields as $field) {
            $key   = (string) ($field['key'] ?? '');
            $type  = (string) ($field['type'] ?? 'text');
            $value = trim((string) ($post['f'][$key] ?? $post[$key] ?? ''));
            if ($value === '' && ! empty($field['required'])) {
                throw new RuntimeException(($field['label'] ?? 'A field') . ' is required.');
            }
            if ($type === 'email' && $value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                throw new RuntimeException('Enter a valid email address.');
            }
            if ($type === 'select' && $value !== '' && ! in_array($value, array_column(self::normalizeOptions($field['options'] ?? []), 'key'), true)) {
                throw new RuntimeException('Choose a value from the list for ' . ($field['label'] ?? $key) . '.');
            }
            if ($type === 'number' && $value !== '' && ! is_numeric($value)) {
                throw new RuntimeException(($field['label'] ?? $key) . ' must be a number.');
            }
            if ($type === 'url' && $value !== '' && (filter_var($value, FILTER_VALIDATE_URL) === false || preg_match('#^https?://#i', $value) !== 1)) {
                throw new RuntimeException('Enter a full web address for ' . ($field['label'] ?? $key) . ', starting with http.');
            }
            if ($type === 'mobile') {
                $dial = preg_replace('/\D+/', '', (string) ($post['country_code'] ?? '')) ?? '';
                $checked = validate_phone_with_country($value, $dial !== '' ? $dial : '');
                if (! ($checked['valid'] ?? false)) {
                    throw new RuntimeException((string) ($checked['error'] ?? 'Enter a valid mobile number with country code.'));
                }
                $mobile = (string) $checked['phone'];
                $value  = $mobile;
                $countryName = (string) (($checked['country']['name'] ?? '') ?: '');
            } elseif ($type === 'name') {
                $name = mb_substr($value, 0, 150);
                $value = $name;
            } elseif ($type === 'email') {
                $email = mb_substr($value, 0, 191);
                $value = $email;
            } elseif ($value !== '') {
                $custom[self::customKey($key)] = mb_substr($value, 0, $type === 'textarea' ? 2000 : 500);
            }
            if ($value !== '') {
                $answers[$key] = $value;
            }
        }

        if ($mobile === '') {
            throw new RuntimeException('Mobile is required.');
        }

        $contacts = model(ContactModel::class);
        $existing = $contacts->findByMobile($mobile, true);
        $created  = false;

        if (is_array($existing)) {
            // Anyone who knows a mobile number can submit it, so a saved contact is never changed:
            // only its empty values are filled, and a deleted contact stays deleted.
            $contactId = (int) $existing['id'];
            $update    = self::fillEmpty($existing, [
                'name'    => $name,
                'email'   => $email,
                'country' => $countryName,
            ], $custom);
            if ($update !== [] && empty($existing['deleted_at'])) {
                $contacts->update($contactId, $update);
            }
        } else {
            $contactId = (int) $contacts->insert([
                'channel'       => 'whatsapp',
                'name'          => $name !== '' ? $name : $mobile,
                'mobile'        => $mobile,
                'email'         => $email !== '' ? $email : null,
                'country'       => $countryName !== '' ? $countryName : null,
                'status'        => 'active',
                'custom_fields' => $custom,
            ]);
            if ($contactId <= 0) {
                throw new RuntimeException('Could not save this contact.');
            }
            $created = true;
        }

        model(SmartFormResponseModel::class)->insert([
            'form_id'    => (int) ($form['id'] ?? 0),
            'contact_id' => $contactId,
            'payload'    => json_encode($answers, JSON_UNESCAPED_UNICODE),
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        // A deleted contact keeps the response only: no message and no workflow.
        if (is_array($existing) && ! empty($existing['deleted_at'])) {
            return ['contact_id' => $contactId, 'created' => false];
        }

        $contact = $contacts->find($contactId) ?: [];
        // Opt-in only for a new contact: a form cannot prove who owns a number already saved.
        if ($created && is_array($contact) && $contact !== []) {
            service('whatsAppConsent')->optInIfMissing($contact, 'smart_form');
            $refreshed = $contacts->find($contactId);
            if (is_array($refreshed)) {
                $contact = $refreshed;
            }
        }
        try {
            service('automationEngine')->processTrigger('form_response', [
                'contact_id' => $contactId,
                'contact'    => $contact,
                'form_id'    => (int) ($form['id'] ?? 0),
                'form_name'  => (string) ($form['name'] ?? ''),
                'source'     => 'smart_form',
                'fields'     => $answers,
            ]);
            if ($created) {
                service('automationEngine')->processTrigger('contact_created', [
                    'contact_id' => $contactId,
                    'contact'    => $contact,
                    'source'     => 'smart_form',
                ]);
            }
        } catch (\Throwable $e) {
            log_message('error', 'Smart form automation error: {msg}', ['msg' => $e->getMessage()]);
        }

        return ['contact_id' => $contactId, 'created' => $created];
    }

    /**
     * The changes a public submit may make to a saved contact: empty values only.
     *
     * @param array<string, mixed>  $existing
     * @param array<string, string> $values   name, email, country from the form
     * @param array<string, string> $custom   other answers from the form
     *
     * @return array<string, mixed>
     */
    public static function fillEmpty(array $existing, array $values, array $custom): array
    {
        $update = [];
        foreach ($values as $key => $value) {
            $saved = trim((string) ($existing[$key] ?? ''));
            // A contact saved without a name carries its mobile number as the name.
            if ($key === 'name' && $saved === (string) ($existing['mobile'] ?? '')) {
                $saved = '';
            }
            if ($value !== '' && $saved === '') {
                $update[$key] = $value;
            }
        }

        $current = $existing['custom_fields'] ?? [];
        if (is_string($current)) {
            $current = json_decode($current, true);
        }
        $current = is_array($current) ? $current : [];
        $added   = false;
        foreach ($custom as $key => $value) {
            if (! isset($current[$key]) || $current[$key] === '') {
                $current[$key] = $value;
                $added         = true;
            }
        }
        if ($added) {
            $update['custom_fields'] = $current;
        }

        return $update;
    }

    private function uniqueSlug(string $requested, string $name, ?int $ignoreId): string
    {
        $base = strtolower(trim($requested !== '' ? $requested : $name));
        $base = preg_replace('/[^a-z0-9]+/', '-', $base) ?? '';
        $base = trim($base, '-');
        if ($base === '') {
            $base = 'form';
        }
        $base = mb_substr($base, 0, 70);

        $model = model(SmartFormModel::class);
        $slug  = $base;
        $n     = 2;
        while (true) {
            $found = $model->where('slug', $slug)->first();
            if ($found === null || ($ignoreId !== null && (int) ($found['id'] ?? 0) === $ignoreId)) {
                return $slug;
            }
            $slug = $base . '-' . $n;
            $n++;
            if ($n > 50) {
                return $base . '-' . bin2hex(random_bytes(3));
            }
        }
    }
}
