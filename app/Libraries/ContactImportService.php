<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\ContactModel;
use App\Models\TagModel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Exception as ReaderException;
use RuntimeException;

/**
 * Multi-step contact CSV/XLSX import: parse → map → commit.
 */
class ContactImportService
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const MAX_ROWS  = 20000;
    /** Most new contacts of one import that start "New contact" automations. */
    public const CONTACT_CREATED_TRIGGER_LIMIT = 500;
    public const MAX_ZIP_BYTES = 25 * 1024 * 1024;
    public const MAX_BATCH_FILES = 50;

    private const ALLOWED_EXTENSIONS = ['csv', 'xlsx'];

    /**
     * Core / special destinations that are not custom_fields keys.
     *
     * @return list<string>
     */
    public static function fixedDestinations(): array
    {
        return ['name', 'mobile', 'country_code', 'email', 'country', 'notes', 'tags', 'skip'];
    }

    /**
     * @return list<array{value:string,label:string}>
     */
    public function destinations(): array
    {
        $out = [
            ['value' => 'skip', 'label' => '— Skip column —'],
            ['value' => 'name', 'label' => 'Name'],
            ['value' => 'mobile', 'label' => 'Mobile / Phone'],
            ['value' => 'country_code', 'label' => 'Country Code (e.g. 91, +91)'],
            ['value' => 'email', 'label' => 'Email'],
            ['value' => 'country', 'label' => 'Country'],
            ['value' => 'notes', 'label' => 'Notes'],
            ['value' => 'tags', 'label' => 'Customer groups / labels (comma-separated)'],
        ];

        foreach (ContactAttributes::knownKeys() as $key) {
            if (in_array($key, self::fixedDestinations(), true) || $key === 'status' || $key === 'birthday' || $key === 'phone') {
                continue;
            }
            $out[] = ['value' => 'custom:' . $key, 'label' => 'Custom: ' . $key];
        }

        return $out;
    }

    /**
     * Suggest a destination for a spreadsheet header.
     */
    public function suggestDestination(string $header): string
    {
        $h = strtolower(trim($header));
        $h = preg_replace('/[\s\-]+/', '_', $h) ?? $h;

        $aliases = [
            'name'              => 'name',
            'full_name'         => 'name',
            'fullname'          => 'name',
            'mobile'            => 'mobile',
            'phone'             => 'mobile',
            'mobile_no'         => 'mobile',
            'phone_number'      => 'mobile',
            'country_code'      => 'country_code',
            'dial_code'         => 'country_code',
            'country_dial_code' => 'country_code',
            'email'             => 'email',
            'email_address'     => 'email',
            'country'           => 'country',
            'notes'             => 'notes',
            'note'              => 'notes',
            'tags'              => 'tags',
            'tag'               => 'tags',
            'group'             => 'tags',
            'groups'            => 'tags',
            'phonenumber'       => 'mobile',
            'customername'      => 'name',
            'customer_name'     => 'name',
            'createdat'         => 'skip',
            'updatedat'         => 'skip',
            'created_at'        => 'skip',
            'updated_at'        => 'skip',
            'label'             => 'tags',
            'labels'            => 'tags',
            'customer_group'    => 'tags',
            'customer_groups'   => 'tags',
        ];

        if (isset($aliases[$h])) {
            return $aliases[$h];
        }

        foreach (ContactAttributes::coreKeys() as $core) {
            if ($core === $h) {
                return $core;
            }
        }

        // Unknown headers become new custom fields.
        return 'new:' . $this->sanitizeCustomKey($header);
    }

    public function sanitizeCustomKey(string $header): string
    {
        $key = strtolower(trim($header));
        $key = preg_replace('/[^a-z0-9_]+/', '_', $key) ?? $key;
        $key = trim($key, '_');
        if ($key === '' || preg_match('/^\d/', $key)) {
            $key = 'field_' . ($key !== '' ? $key : 'custom');
        }
        if (in_array($key, self::fixedDestinations(), true) || in_array($key, ContactAttributes::coreKeys(), true)) {
            $key = 'custom_' . $key;
        }

        return $key;
    }

    /**
     * Detect allowed spreadsheet format from original filename.
     *
     * @throws RuntimeException
     */
    public function detectFormat(string $originalName): string
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            throw new RuntimeException('Please upload a CSV or XLSX file.');
        }

        return $ext;
    }

    /**
     * Store upload and return preview payload for the mapping UI.
     *
     * @return array{
     *     token: string,
     *     filename: string,
     *     format: string,
     *     headers: list<string>,
     *     sample_rows: list<list<string>>,
     *     suggested_mapping: array<string,string>,
     *     destinations: list<array{value:string,label:string}>,
     *     row_count: int,
     *     truncated: bool,
     *     warning: ?string
     * }
     */
    public function parseUpload(string $tempPath, string $originalName = 'import.csv'): array
    {
        if (! is_file($tempPath) || ! is_readable($tempPath)) {
            throw new RuntimeException('Unable to read uploaded file.');
        }
        if (filesize($tempPath) > self::MAX_BYTES) {
            throw new RuntimeException('File exceeds 5MB limit.');
        }

        $format = $this->detectFormat($originalName);
        $parsed = $format === 'xlsx'
            ? $this->readXlsx($tempPath)
            : $this->readCsv($tempPath);

        $headers    = $parsed['headers'];
        $dataRows   = $parsed['rows'];
        $totalRows  = count($dataRows);
        $truncated = $totalRows > self::MAX_ROWS;
        if ($truncated) {
            $dataRows = array_slice($dataRows, 0, self::MAX_ROWS);
        }

        if ($headers === []) {
            throw new RuntimeException('File has no header row.');
        }
        if ($dataRows === []) {
            throw new RuntimeException('File has headers but no data rows.');
        }

        $dir = WRITEPATH . 'uploads/imports';
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException('Unable to create import staging directory.');
        }

        $token    = bin2hex(random_bytes(16));
        $destPath = $dir . DIRECTORY_SEPARATOR . $token . '.csv';
        if (! $this->writeStagedCsv($destPath, $headers, $dataRows)) {
            throw new RuntimeException('Unable to stage uploaded file.');
        }

        $suggested = [];
        foreach ($headers as $h) {
            $suggested[$h] = $this->suggestDestination($h);
        }

        $sampleRows = array_slice($dataRows, 0, 5);
        $warning    = $truncated
            ? 'Only the first ' . self::MAX_ROWS . ' of ' . $totalRows . ' rows will be imported.'
            : null;

        return [
            'token'             => $token,
            'filename'          => $originalName,
            'format'            => $format,
            'headers'           => $headers,
            'sample_rows'       => $sampleRows,
            'suggested_mapping' => $suggested,
            'destinations'      => $this->destinations(),
            'row_count'         => count($dataRows),
            'truncated'         => $truncated,
            'warning'           => $warning,
        ];
    }

    /**
     * @param array<string, string> $mapping header => destination
     *
     * @return array{imported:int,skipped:int,updated:int,errors:list<string>,custom_fields_created:list<string>,truncated:bool}
     */
    public function commit(string $token, array $mapping, ?int $tagId, bool $skipDuplicates, ?string $optInSource = null, ?string $defaultCountryCode = '91', ?string $sourceLabel = null): array
    {
        $consent = $optInSource !== null && $optInSource !== '' ? service('whatsAppConsent') : null;
        $token = preg_replace('/[^a-f0-9]/', '', strtolower($token)) ?? '';
        if (strlen($token) !== 32) {
            throw new RuntimeException('Invalid import session. Upload the file again.');
        }

        $path = WRITEPATH . 'uploads/imports' . DIRECTORY_SEPARATOR . $token . '.csv';
        if (! is_file($path)) {
            throw new RuntimeException('Import file expired. Upload the file again.');
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to read staged import file.');
        }

        $header = fgetcsv($handle, 0, ',', '"', '\\');
        if ($header === false) {
            fclose($handle);
            throw new RuntimeException('Staged import file is empty.');
        }

        $headers = [];
        foreach ($header as $i => $h) {
            $label = trim((string) $h);
            $headers[] = $label !== '' ? $label : ('Column_' . ($i + 1));
        }

        $resolved = $this->resolveMapping($headers, $mapping);
        if ($resolved['mobile'] === null) {
            fclose($handle);
            throw new RuntimeException('Map at least one column to Mobile / Phone.');
        }

        $model    = model(ContactModel::class);
        $tagModel = model(TagModel::class);
        $model->skipElintOmPush = true; // one HTTP push per row would crawl; ElintOm sync sends them in batches
        $tagCache = [];
        $newIds   = [];
        $imported = 0;
        $skipped  = 0;
        $updated  = 0;
        $errors   = [];
        $rowNum   = 0;
        $truncated = false;
        $createdCustom = [];

        // New columns become real attributes (Contacts > Attributes) so the values show up and can be used in filters.
        $attrService = service('contactAttributes');
        foreach (array_unique($resolved['new_custom_keys']) as $newKey) {
            try {
                if ($attrService->tableReady() && $attrService->definition($newKey) === null) {
                    $attrService->saveDefinition(['attr_key' => $newKey, 'label' => ucwords(str_replace('_', ' ', $newKey)), 'type' => 'text']);
                    $createdCustom[] = $newKey;
                }
            } catch (\Throwable $e) {
                // The values are still saved on the contacts; only the attribute definition could not be created.
                $errors[] = 'Attribute "' . $newKey . '" not created: ' . $e->getMessage();
            }
        }

        while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            if ($this->rowIsEmpty($row)) {
                continue;
            }
            $rowNum++;
            if ($rowNum > self::MAX_ROWS) {
                $truncated = true;
                $skipped++;
                break;
            }

            $values = $this->rowValues($headers, $row, $resolved);
            $rawMobile = (string) ($values['mobile'] ?? '');
            $rowCountryCode = (string) ($values['country_code'] ?? $defaultCountryCode ?? '91');
            $validated = validate_phone_with_country($rawMobile, $rowCountryCode);
            if (! $validated['valid'] && $rowCountryCode !== '') {
                // The chosen default does not fit (e.g. +91 chosen but the number is 9715…): try the number's own country code.
                $auto = validate_phone_with_country($rawMobile, '');
                if ($auto['valid']) {
                    $validated = $auto;
                }
            }
            // A row without a usable mobile is still imported when it has a valid email or at least a name, so no
            // person in the file is lost: the raw values go to notes and the problem is reported below.
            $noMobile  = false;
            $extKey    = null;
            $rawNote   = null;
            $emailIn   = trim((string) ($values['email'] ?? ''));
            $emailOk   = $emailIn !== '' && filter_var($emailIn, FILTER_VALIDATE_EMAIL) !== false;
            if (! $validated['valid']) {
                if ($rawMobile === '' && ! $emailOk && trim((string) ($values['name'] ?? '')) === '') {
                    $skipped++;
                    if (count($errors) < 20) {
                        $errors[] = 'Row ' . $rowNum . ': no mobile, email or name';
                    }
                    continue;
                }
                $noMobile = true;
                if (count($errors) < 20) {
                    $errors[] = 'Row ' . $rowNum . ' (' . ($rawMobile !== '' ? $rawMobile : 'empty') . '): ' . ($validated['error'] ?? 'invalid mobile') . ' — imported without a mobile';
                }
                if (! $emailOk) {
                    $extKey = 'import:' . substr(md5(strtolower((string) ($values['name'] ?? '') . '|' . $rawMobile . '|' . $emailIn)), 0, 24);
                    $rawNote = 'Imported without a valid mobile/email. Raw mobile: "' . $rawMobile . '", raw email: "' . $emailIn . '".';
                } elseif ($rawMobile !== '') {
                    $rawNote = 'Original mobile in file: "' . $rawMobile . '" (not a valid number).';
                }
            }
            $mobile = $noMobile ? '' : $validated['phone'];

            $name = (string) ($values['name'] ?? '');
            if ($name !== '' && (
                str_starts_with($name, '=')
                || str_starts_with($name, '+')
                || str_starts_with($name, '-')
                || str_starts_with($name, '@')
            )) {
                $name = "'" . $name;
            }

            if ($mobile !== '') {
                $existing = $model->findByMobile($mobile);
            } elseif ($extKey !== null) {
                $existing = $model->where('external_id', $extKey)->first();
            } else {
                $existing = $model->where('email', $emailIn)->where('mobile', null)->first();
            }
            $restore = false;
            if ($existing === null) {
                // Same person deleted earlier: bring that contact back instead of creating a second one.
                if ($mobile !== '') {
                    $existing = $model->findByMobile($mobile, true);
                } elseif ($extKey !== null) {
                    $existing = $model->withDeleted()->where('external_id', $extKey)->first();
                } else {
                    $existing = $model->withDeleted()->where('email', $emailIn)->where('mobile', null)->first();
                }
                $restore = $existing !== null;
            }
            if ($existing !== null && $skipDuplicates && ! $restore) {
                // The contact itself is left as it is, but it still joins the group(s) of this file.
                $dupId = (int) $existing['id'];
                if ($tagId !== null && $tagId > 0) {
                    $tagModel->attachContact($tagId, $dupId);
                }
                foreach ($values['tag_names'] as $tagName) {
                    if (! isset($tagCache[$tagName])) {
                        $tag = $tagModel->findOrCreateByName($tagName);
                        $tagCache[$tagName] = is_array($tag) ? (int) ($tag['id'] ?? 0) : 0;
                    }
                    if ($tagCache[$tagName] > 0) {
                        $tagModel->attachContact($tagCache[$tagName], $dupId);
                    }
                }
                // Values the contact does not have yet (a new column, a missing email or name) are still filled in.
                $prevCf = $existing['custom_fields'] ?? [];
                if (is_string($prevCf)) {
                    $prevCf = json_decode($prevCf, true);
                }
                $prevCf = is_array($prevCf) ? $prevCf : [];
                $add    = [];
                foreach ((array) ($values['custom_fields'] ?? []) as $cfKey => $cfValue) {
                    $cfValue = trim((string) $cfValue);
                    if ($cfValue !== '' && trim((string) ($prevCf[$cfKey] ?? '')) === '') {
                        $add[$cfKey] = $cfValue;
                    }
                }
                $upd = [];
                if ($add !== []) {
                    $upd['custom_fields'] = array_merge($prevCf, $add);
                }
                $fileEmail = $this->validEmailOrNull($values['email'] ?? null);
                if ($fileEmail !== null && trim((string) ($existing['email'] ?? '')) === '') {
                    $upd['email'] = $fileEmail;
                }
                $curName = trim((string) ($existing['name'] ?? ''));
                $fileName = trim((string) ($values['name'] ?? ''));
                if ($fileName !== '' && ($curName === '' || $curName === (string) ($existing['mobile'] ?? ''))) {
                    $upd['name'] = $fileName;
                }
                if ($upd !== []) {
                    $model->skipValidation(true)->update($dupId, $upd);
                    $model->skipValidation(false);
                    $updated++;
                } else {
                    $skipped++;
                }
                continue;
            }

            $customFields = is_array($values['custom_fields'] ?? null) ? $values['custom_fields'] : [];
            $fileSource   = trim((string) ($customFields['source'] ?? ''));
            if ($customFields !== []) {
                $attrSvc = service('contactAttributes');
                foreach ($customFields as $cfKey => $cfValue) {
                    if ($attrSvc->definition((string) $cfKey) === null || trim((string) $cfValue) === '') {
                        continue;
                    }
                    $check = $attrSvc->normalizeValue((string) $cfKey, (string) $cfValue);
                    if ($check['ok']) {
                        $customFields[$cfKey] = $check['value'];
                    } else {
                        unset($customFields[$cfKey]);
                        $errors[] = $mobile . ': ' . $attrSvc->label((string) $cfKey) . ' "' . $cfValue . '" skipped — ' . $check['error'];
                    }
                }
            }
            if ($restore) {
                db_connect()->table('contacts')->where('id', (int) $existing['id'])->update(['deleted_at' => null, 'archived_at' => null]);
            }
            if ($existing !== null) {
                $prev = $existing['custom_fields'] ?? [];
                if (is_string($prev)) {
                    $decoded = json_decode($prev, true);
                    $prev    = is_array($decoded) ? $decoded : [];
                }
                if (! is_array($prev)) {
                    $prev = [];
                }
                $customFields = array_merge($prev, $customFields);
            }

            // Shown in the Contacts "All sources" filter.
            if ($sourceLabel !== null && $fileSource !== '') {
                // The file has its own source: keep that name, marked as coming from the platform ("External Platform - Facebook").
                $customFields['source'] = str_starts_with($fileSource, $sourceLabel) ? $fileSource : $sourceLabel . ' - ' . $fileSource;
            } elseif (trim((string) ($customFields['source'] ?? '')) === '') {
                // No source in the file or on the contact.
                $customFields['source'] = $sourceLabel ?? 'External Platform';
            }

            $payload = [
                'channel'       => $existing['channel'] ?? 'whatsapp',
                'external_id'   => $existing['external_id'] ?? $extKey,
                'name'          => $name !== '' ? $name : ($existing['name'] ?? null),
                'mobile'        => $mobile !== '' ? $mobile : ($existing['mobile'] ?? null),
                // Never write an invalid email (older contacts hold values like "NA" that would fail validation).
                'email'         => $this->validEmailOrNull($noMobile ? ($emailOk ? $emailIn : ($existing['email'] ?? null)) : ($values['email'] ?? ($existing['email'] ?? null))),
                'country'       => $values['country'] ?? ($noMobile ? ($existing['country'] ?? null) : ($validated['country']['name'] ?? ($existing['country'] ?? null))),
                'notes'         => trim((string) ($values['notes'] ?? ($existing['notes'] ?? '')) . ($rawNote !== null && ! str_contains((string) ($existing['notes'] ?? ''), $rawNote) ? ' ' . $rawNote : '')) ?: null,
                'status'        => $existing['status'] ?? 'active',
                'custom_fields' => $customFields !== [] ? $customFields : ($existing['custom_fields'] ?? null),
            ];

            if ($existing !== null) {
                $ok = $model->update((int) $existing['id'], $payload);
                $contactId = (int) $existing['id'];
                if ($ok) {
                    $updated++;
                } else {
                    $skipped++;
                    $errors[] = $mobile . ': ' . implode(', ', $model->errors());
                    continue;
                }
            } else {
                $contactId = (int) $model->insert($payload);
                if ($contactId > 0) {
                    $imported++;
                    if (! $noMobile) {
                        $newIds[] = $contactId;
                    }
                } else {
                    $skipped++;
                    $errors[] = $mobile . ': ' . implode(', ', $model->errors());
                    continue;
                }
            }

            // Opt-in only on a new insert. An existing customer is left as they are.
            if ($consent !== null && $existing === null && ! $noMobile) {
                $consent->optIn($contactId, $optInSource, null, false);
            }

            if ($tagId !== null && $tagId > 0) {
                $tagModel->attachContact($tagId, $contactId);
            }

            foreach ($values['tag_names'] as $tagName) {
                if (! isset($tagCache[$tagName])) {
                    $tag = $tagModel->findOrCreateByName($tagName);
                    $tagCache[$tagName] = is_array($tag) ? (int) ($tag['id'] ?? 0) : 0;
                }
                if ($tagCache[$tagName] > 0) {
                    $tagModel->attachContact($tagCache[$tagName], $contactId);
                }
            }
        }

        fclose($handle);
        @unlink($path);
        $model->skipElintOmPush = false;

        // New contacts start their "New contact" automations once, in this request (no HTTP calls).
        // Capped, so a huge file cannot start thousands of flows at once.
        if ($newIds !== []) {
            $engine = service('automationEngine');
            foreach (array_slice($newIds, 0, self::CONTACT_CREATED_TRIGGER_LIMIT) as $newId) {
                try {
                    $engine->processTrigger('contact_created', ['contact_id' => $newId, 'source' => 'import', 'channel' => 'whatsapp']);
                } catch (\Throwable $e) {
                    log_message('error', 'contact_created trigger for imported contact {id} failed: {msg}', ['id' => $newId, 'msg' => $e->getMessage()]);
                }
            }
        }

        // Only when the tenant enabled automatic opt-in requests (once per contact).
        $consentRequested = 0;
        $consentNote      = '';
        if ($consent === null && $newIds !== []) {
            $consentService   = service('whatsAppConsent');
            $consentRequested = $consentService->requestConsentForContacts($model->whereIn('id', $newIds)->findAll());
            $consentNote      = $consentService->lastConsentError();
        }

        return [
            'consent_requested'     => $consentRequested,
            'consent_note'          => $consentNote,
            'imported'              => $imported,
            'updated'               => $updated,
            'skipped'               => $skipped,
            'errors'                => array_slice($errors, 0, 10),
            'custom_fields_created' => array_values(array_unique($createdCustom)),
            'truncated'             => $truncated,
        ];
    }

    /**
     * Read a CSV / XLSX upload into headers + rows (shared by contact and chat imports).
     *
     * @return array{headers:list<string>,rows:list<list<string>>}
     *
     * @throws RuntimeException
     */
    /**
     * File name -> customer group name: "Replied To (1).csv" => "Replied To", "Opened - 6a06...b4d1.csv" => "Opened".
     */
    public function groupNameFromFile(string $filename): string
    {
        $n = pathinfo($filename, PATHINFO_FILENAME);
        $n = preg_replace('/\s*\(\d+\)\s*$/', '', $n) ?? $n;
        $n = preg_replace('/\s+-\s+[a-f0-9]{24}\s*$/i', '', $n) ?? $n;
        $n = trim(preg_replace('/\s+/', ' ', $n) ?? $n);

        return mb_substr($n !== '' ? $n : 'Imported file', 0, 100);
    }

    /**
     * Unpack a ZIP into a private folder and list the CSV/XLSX files in it. Only the base name of each entry is
     * used (no path traversal), hidden / __MACOSX entries and other file types are reported in "ignored".
     *
     * @return array{dir: string, files: list<array{path: string, name: string}>, ignored: list<array{name: string, reason: string}>}
     */
    public function extractZip(string $zipPath): array
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new RuntimeException('ZIP support is not available on this server (PHP zip extension).');
        }
        if (filesize($zipPath) > self::MAX_ZIP_BYTES) {
            throw new RuntimeException('ZIP exceeds ' . (self::MAX_ZIP_BYTES / 1024 / 1024) . ' MB.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Could not open the ZIP file.');
        }

        $dir = WRITEPATH . 'uploads/imports/zip_' . bin2hex(random_bytes(8));
        if (! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            $zip->close();
            throw new RuntimeException('Unable to create import staging directory.');
        }

        $files   = [];
        $ignored = [];
        $total   = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string) $zip->getNameIndex($i);
            if ($entry === '' || str_ends_with($entry, '/')) {
                continue;
            }
            $base = basename(str_replace('\\', '/', $entry));
            if ($base === '' || $base[0] === '.' || str_contains($entry, '__MACOSX')) {
                continue;
            }
            $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
            if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                $ignored[] = ['name' => $base, 'reason' => 'Not a CSV or XLSX file'];
                continue;
            }
            if (count($files) >= self::MAX_BATCH_FILES) {
                $ignored[] = ['name' => $base, 'reason' => 'More than ' . self::MAX_BATCH_FILES . ' files in the ZIP'];
                continue;
            }
            $stat = $zip->statIndex($i);
            $size = (int) ($stat['size'] ?? 0);
            $total += $size;
            if ($size > self::MAX_BYTES || $total > self::MAX_ZIP_BYTES * 4) {
                $ignored[] = ['name' => $base, 'reason' => 'File is larger than 5 MB'];
                continue;
            }
            $dest = $dir . DIRECTORY_SEPARATOR . count($files) . '_' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $base);
            $in   = $zip->getStream($entry);
            $out  = $in !== false ? fopen($dest, 'wb') : false;
            if ($in === false || $out === false) {
                $ignored[] = ['name' => $base, 'reason' => 'Could not be read from the ZIP'];
                continue;
            }
            stream_copy_to_stream($in, $out);
            fclose($in);
            fclose($out);
            $files[] = ['path' => $dest, 'name' => $base];
        }
        $zip->close();

        return ['dir' => $dir, 'files' => $files, 'ignored' => $ignored];
    }

    /** Remove a folder made by extractZip(). */
    public function cleanupDir(string $dir): void
    {
        $root = realpath(WRITEPATH . 'uploads/imports');
        $real = $dir !== '' ? realpath($dir) : false;
        if ($root === false || $real === false || ! str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
            return;
        }
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }

    protected function validEmailOrNull(?string $email): ?string
    {
        $email = trim((string) $email);

        return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    public function readSpreadsheet(string $path, string $originalName, int $maxRows = self::MAX_ROWS): array
    {
        return $this->detectFormat($originalName) === 'xlsx'
            ? $this->readXlsx($path, $maxRows)
            : $this->readCsv($path, $maxRows);
    }

    /**
     * @return array{headers:list<string>,rows:list<list<string>>}
     */
    protected function readCsv(string $path, int $maxRows = self::MAX_ROWS): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to open uploaded CSV.');
        }

        // Strip UTF-8 BOM if present.
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $header = fgetcsv($handle, 0, ',', '"', '\\');
        if ($header === false || $header === [null] || $header === []) {
            fclose($handle);
            throw new RuntimeException('CSV is empty.');
        }

        $headers = $this->normalizeHeaders($header);
        $rows    = [];
        while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            if ($this->rowIsEmpty($row)) {
                continue;
            }
            $rows[] = $this->normalizeRow($row, count($headers));
            // Read a few rows past the limit so the preview can warn, then stop on huge files.
            if (count($rows) > $maxRows + 50) {
                break;
            }
        }
        fclose($handle);

        return ['headers' => $headers, 'rows' => $rows];
    }

    /**
     * @return array{headers:list<string>,rows:list<list<string>>}
     */
    protected function readXlsx(string $path, int $maxRows = self::MAX_ROWS): array
    {
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($path);
        } catch (ReaderException $e) {
            throw new RuntimeException('Unable to read XLSX file. ' . $e->getMessage());
        } catch (\Throwable $e) {
            throw new RuntimeException('Unable to read XLSX file. Make sure it is a valid Excel workbook.');
        }

        $sheet = $spreadsheet->getActiveSheet();
        $matrix = $sheet->toArray(null, true, true, false);
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        if ($matrix === []) {
            throw new RuntimeException('XLSX is empty.');
        }

        $headerRow = array_shift($matrix);
        if (! is_array($headerRow) || $this->rowIsEmpty($headerRow)) {
            throw new RuntimeException('XLSX has no header row.');
        }

        $headers = $this->normalizeHeaders($headerRow);
        $rows    = [];
        foreach ($matrix as $row) {
            if (! is_array($row) || $this->rowIsEmpty($row)) {
                continue;
            }
            $rows[] = $this->normalizeRow($row, count($headers));
            if (count($rows) > $maxRows + 50) {
                break;
            }
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    /**
     * @param list<mixed> $header
     *
     * @return list<string>
     */
    protected function normalizeHeaders(array $header): array
    {
        $headers = [];
        foreach ($header as $i => $h) {
            $label = trim((string) $h);
            $headers[] = $label !== '' ? $label : ('Column_' . ($i + 1));
        }

        return $headers;
    }

    /**
     * @param list<mixed> $row
     *
     * @return list<string>
     */
    protected function normalizeRow(array $row, int $columnCount): array
    {
        $out = [];
        for ($i = 0; $i < $columnCount; $i++) {
            $cell = $row[$i] ?? '';
            if (is_float($cell) || is_int($cell)) {
                // Avoid scientific notation for phone-like numbers.
                if (is_float($cell) && floor($cell) === $cell) {
                    $out[] = sprintf('%.0f', $cell);
                } else {
                    $out[] = (string) $cell;
                }
            } else {
                $out[] = trim((string) $cell);
            }
        }

        return $out;
    }

    /**
     * @param list<string>       $headers
     * @param list<list<string>> $rows
     */
    protected function writeStagedCsv(string $path, array $headers, array $rows): bool
    {
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            return false;
        }

        if (fputcsv($handle, $headers, ',', '"', '\\') === false) {
            fclose($handle);

            return false;
        }

        foreach ($rows as $row) {
            if (fputcsv($handle, $row, ',', '"', '\\') === false) {
                fclose($handle);

                return false;
            }
        }

        fclose($handle);

        return true;
    }

    /**
     * @param list<string>          $headers
     * @param array<string, string> $mapping
     *
     * @return array{
     *     mobile:?int,
     *     name:?int,
     *     email:?int,
     *     country:?int,
     *     notes:?int,
     *     tags:?int,
     *     custom: array<int,string>,
     *     new_custom_keys: list<string>
     * }
     */
    protected function resolveMapping(array $headers, array $mapping): array
    {
        $resolved = [
            'mobile'          => null,
            'name'            => null,
            'country_code'    => null,
            'email'           => null,
            'country'         => null,
            'notes'           => null,
            'tags'            => null,
            'custom'          => [],
            'new_custom_keys' => [],
        ];

        foreach ($headers as $index => $header) {
            $dest = (string) ($mapping[$header] ?? $this->suggestDestination($header));
            if ($dest === '' || $dest === 'skip') {
                continue;
            }

            if (in_array($dest, ['name', 'mobile', 'country_code', 'email', 'country', 'notes', 'tags'], true)) {
                if ($resolved[$dest] === null) {
                    $resolved[$dest] = $index;
                }
                continue;
            }

            if (str_starts_with($dest, 'custom:')) {
                $key = $this->sanitizeCustomKey(substr($dest, 7));
                $resolved['custom'][$index] = $key;
                continue;
            }

            if (str_starts_with($dest, 'new:')) {
                $key = $this->sanitizeCustomKey(substr($dest, 4));
                $resolved['custom'][$index] = $key;
                $resolved['new_custom_keys'][] = $key;
                continue;
            }

            // Treat bare unknown destinations as new custom keys.
            $key = $this->sanitizeCustomKey($dest);
            $resolved['custom'][$index] = $key;
            $resolved['new_custom_keys'][] = $key;
        }

        return $resolved;
    }

    /**
     * @param list<string> $headers
     * @param list<mixed>  $row
     * @param array<string, mixed> $resolved
     *
     * @return array{name?:string,mobile?:string,email?:?string,country?:?string,notes?:?string,custom_fields:array<string,string>,tag_names:list<string>}
     */
    protected function rowValues(array $headers, array $row, array $resolved): array
    {
        $get = static function (?int $idx) use ($row): string {
            if ($idx === null) {
                return '';
            }

            return trim((string) ($row[$idx] ?? ''));
        };

        $custom = [];
        foreach ($resolved['custom'] as $idx => $key) {
            $val = trim((string) ($row[$idx] ?? ''));
            if ($val !== '') {
                $custom[$key] = $val;
            }
        }

        $tagNames = [];
        $tagsRaw  = $get($resolved['tags']);
        if ($tagsRaw !== '') {
            foreach (preg_split('/[,;|]/', $tagsRaw) ?: [] as $part) {
                $part = trim((string) $part);
                if ($part !== '') {
                    $tagNames[] = $part;
                }
            }
        }

        return [
            'name'          => $get($resolved['name']),
            'mobile'        => $get($resolved['mobile']),
            'country_code'  => ($v = $get($resolved['country_code'])) !== '' ? $v : null,
            'email'         => ($v = $get($resolved['email'])) !== '' ? $v : null,
            'country'       => ($v = $get($resolved['country'])) !== '' ? $v : null,
            'notes'         => ($v = $get($resolved['notes'])) !== '' ? $v : null,
            'custom_fields' => $custom,
            'tag_names'     => $tagNames,
        ];
    }

    /**
     * @param list<mixed> $row
     */
    protected function rowIsEmpty(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }
}
