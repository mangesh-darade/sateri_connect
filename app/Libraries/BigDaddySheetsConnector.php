<?php

declare(strict_types=1);

namespace App\Libraries;

/** Google Sheets: spreadsheet title and number of rows in a range. */
class BigDaddySheetsConnector extends BigDaddyBaseConnector
{
    private const API = 'https://sheets.googleapis.com/v4/spreadsheets/';

    public function key(): string
    {
        return 'sheets';
    }

    public function definition(): array
    {
        return [
            'label'        => 'Google Sheets',
            'help'         => 'Open the sheet, click Share and add the service account email as Viewer. Turn on the Google Sheets API in Google Cloud.',
            'needed'       => ['spreadsheet_id', 'range'],
            'needs_google' => true,
            'fields'       => [
                ['name' => 'spreadsheet_id', 'label' => 'Spreadsheet ID', 'secret' => false, 'max' => 100, 'pattern' => '/^[A-Za-z0-9_-]+$/', 'help' => 'The long text in the sheet address between /d/ and /edit.'],
                ['name' => 'range', 'label' => 'Range', 'secret' => false, 'max' => 100, 'pattern' => "/^[A-Za-z0-9!:\$'_ -]{1,100}$/", 'help' => 'For example Sheet1!A:A. Rows with data in this range are counted.'],
            ],
        ];
    }

    public function summary(int $days): array
    {
        $token = $this->service->googleToken('https://www.googleapis.com/auth/spreadsheets.readonly');
        if (! $token['ok']) {
            return $token;
        }
        $headers = ['headers' => ['Authorization' => 'Bearer ' . $token['data']['token']]];
        $id      = rawurlencode($this->value('spreadsheet_id'));

        [$status, $body] = $this->call('GET', self::API . $id . '?fields=properties.title', $headers);
        if ($status !== 200) {
            return $this->explain($status);
        }
        $title = (string) ($body['properties']['title'] ?? '');

        [$status, $body] = $this->call('GET', self::API . $id . '/values/' . rawurlencode($this->value('range')), $headers);
        if ($status !== 200) {
            return $this->explain($status);
        }
        $rows = count($body['values'] ?? []);

        return $this->ok(
            'Sheets connected. Rows in range: ' . $rows . '.',
            [['Sheet title', $title, 'text'], ['Rows in range', $rows, 'int']]
        );
    }

    public function reports(): array
    {
        return ['rows' => 'First rows of the range', 'tabs' => 'Sheet tabs'];
    }

    public function report(string $key, int $days): array
    {
        if ($key !== 'rows' && $key !== 'tabs') {
            return $this->fail(404, 'Unknown report.');
        }
        $token = $this->service->googleToken('https://www.googleapis.com/auth/spreadsheets.readonly');
        if (! $token['ok']) {
            return $token;
        }
        $headers = ['headers' => ['Authorization' => 'Bearer ' . $token['data']['token']]];
        $id      = rawurlencode($this->value('spreadsheet_id'));

        if ($key === 'tabs') {
            [$status, $body] = $this->call('GET', self::API . $id . '?fields=' . rawurlencode('sheets.properties(title,gridProperties)'), $headers);
            if ($status !== 200) {
                return $this->explain($status);
            }
            $rows = [];
            foreach ($body['sheets'] ?? [] as $sheet) {
                $rows[] = [
                    (string) ($sheet['properties']['title'] ?? ''),
                    number_format((int) ($sheet['properties']['gridProperties']['rowCount'] ?? 0)),
                    number_format((int) ($sheet['properties']['gridProperties']['columnCount'] ?? 0)),
                ];
            }

            return $this->table(['Tab', 'Rows', 'Columns'], $rows);
        }

        [$status, $body] = $this->call('GET', self::API . $id . '/values/' . rawurlencode($this->value('range')), $headers);
        if ($status !== 200) {
            return $this->explain($status);
        }
        $values = array_slice($body['values'] ?? [], 0, 30);
        $width  = 1;
        foreach ($values as $line) {
            $width = max($width, count($line));
        }
        $width   = min($width, 26);
        $columns = [];
        for ($i = 0; $i < $width; $i++) {
            $columns[] = 'Column ' . chr(65 + $i);
        }
        $rows = [];
        foreach ($values as $line) {
            $row = [];
            for ($i = 0; $i < $width; $i++) {
                $row[] = (string) ($line[$i] ?? '');
            }
            $rows[] = $row;
        }

        return $this->table($columns, $rows);
    }
}
