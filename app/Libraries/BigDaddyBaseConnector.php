<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\Services;

/**
 * Base for one BigDaddy tool connector (platform level).
 * A connector class only describes its connection form (definition) and reads numbers (summary).
 * Saving, encryption, the Test button and the live overview are handled by BigDaddyService.
 */
abstract class BigDaddyBaseConnector
{
    public function __construct(protected BigDaddyService $service)
    {
    }

    /** Connection key, the same key as in BigDaddyService::CONNECTORS. */
    abstract public function key(): string;

    /**
     * ['label' => string, 'help' => string, 'needed' => [field names that must be filled],
     *  'needs_google' => bool (optional), 'fields' => [['name', 'label', 'secret', 'textarea', 'help', 'max', 'pattern']]]
     */
    abstract public function definition(): array;

    /**
     * Numbers for the last $days days. Return $this->ok() or $this->fail(). Never throw for a provider error.
     */
    abstract public function summary(int $days): array;

    /** A saved field of this connector (secrets are returned decrypted). */
    /** Report names for the tool page: key => label. Empty when the tool has no reports. */
    public function reports(): array
    {
        return [];
    }

    /**
     * One report table for the last $days days (7, 14, 30 or 90). Return $this->table() or $this->fail().
     * Rows are lists of plain strings (numbers already formatted), the same length as the columns.
     */
    public function report(string $key, int $days): array
    {
        return $this->fail(404, 'Unknown report.');
    }

    protected function table(array $columns, array $rows): array
    {
        return ['ok' => true, 'status' => 200, 'message' => count($rows) . ' rows.', 'data' => ['columns' => $columns, 'rows' => $rows]];
    }

    protected function value(string $field): string
    {
        return $this->service->value($this->key(), $field);
    }

    /** $tiles: [[label, value, 'int'|'money'|'text'], ...] */
    protected function ok(string $message, array $tiles): array
    {
        return [
            'ok'      => true,
            'status'  => 200,
            'message' => $message,
            'data'    => ['tiles' => BigDaddyService::tiles($tiles)],
        ];
    }

    protected function fail(int $status, string $message): array
    {
        return ['ok' => false, 'status' => $status, 'message' => $message];
    }

    /** Short message for an HTTP status from a provider. Raw provider text is never shown. */
    protected function explain(int $status): array
    {
        if ($status === 401 || $status === 403) {
            return $this->fail(403, 'Access denied. Check the key, token or permissions.');
        }
        if ($status === 404 || $status === 400 || $status === 422) {
            return $this->fail(422, 'Not found. Check the ID, address or version.');
        }
        if ($status === 429) {
            return $this->fail(429, 'The service is rate limiting. Try again in a minute.');
        }

        return $this->fail(502, 'The service returned an error (HTTP ' . $status . ').');
    }

    /**
     * One HTTPS call. Returns [status, decoded JSON array (empty if not JSON)].
     * $options: headers, query, json, form_params, auth (as in CodeIgniter curlrequest).
     */
    protected function call(string $method, string $url, array $options = []): array
    {
        $client   = Services::curlrequest(['timeout' => 30, 'http_errors' => false, 'allow_redirects' => false], null, null, false);
        $options += ['headers' => []];
        $options['headers'] += ['Accept' => 'application/json'];
        $response = $client->request($method, $url, $options);
        $status   = $response->getStatusCode();
        $decoded  = json_decode((string) $response->getBody(), true);
        if ($status >= 400) {
            log_message('error', 'BigDaddy {key} HTTP {code}', ['key' => $this->key(), 'code' => $status]);
        }

        return [$status, is_array($decoded) ? $decoded : []];
    }
}
