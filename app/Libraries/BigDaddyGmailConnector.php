<?php

declare(strict_types=1);

namespace App\Libraries;

/** Gmail: unread, inbox total and recent mail count for one Workspace mailbox. */
class BigDaddyGmailConnector extends BigDaddyBaseConnector
{
    private const API = 'https://gmail.googleapis.com/gmail/v1/users/me';

    public function key(): string
    {
        return 'gmail';
    }

    public function definition(): array
    {
        return [
            'label'        => 'Gmail',
            'help'         => 'Needs domain-wide delegation. A Workspace admin must authorize the service account client ID for the gmail.readonly scope (Admin console, Security, API controls, Domain-wide delegation), and the mailbox must be a Workspace user. Turn on the Gmail API in Google Cloud.',
            'needed'       => ['mailbox'],
            'needs_google' => true,
            'fields'       => [
                ['name' => 'mailbox', 'label' => 'Mailbox', 'secret' => false, 'max' => 120, 'help' => 'The Workspace email address to read, for example info@example.com.'],
            ],
        ];
    }

    public function summary(int $days): array
    {
        $mailbox = $this->value('mailbox');
        if (filter_var($mailbox, FILTER_VALIDATE_EMAIL) === false) {
            return $this->fail(422, 'Enter a valid mailbox email address.');
        }

        $token = $this->service->googleToken('https://www.googleapis.com/auth/gmail.readonly', $mailbox);
        if (! $token['ok']) {
            return $token;
        }
        $headers = ['headers' => ['Authorization' => 'Bearer ' . $token['data']['token']]];

        [$status, $body] = $this->call('GET', self::API . '/labels/INBOX', $headers);
        if ($status !== 200) {
            return $this->explain($status);
        }
        $unread = (int) ($body['messagesUnread'] ?? 0);
        $total  = (int) ($body['messagesTotal'] ?? 0);

        [$status, $body] = $this->call('GET', self::API . '/messages?q=' . rawurlencode('newer_than:' . $days . 'd') . '&maxResults=1', $headers);
        if ($status !== 200) {
            return $this->explain($status);
        }
        $recent = (int) ($body['resultSizeEstimate'] ?? 0);

        return $this->ok(
            'Gmail connected. Unread: ' . $unread . '.',
            [['Unread', $unread, 'int'], ['Inbox total', $total, 'int'], ['Received in last ' . $days . ' days', $recent, 'int']]
        );
    }

    public function reports(): array
    {
        return ['inbox' => 'Recent inbox messages', 'labels' => 'Labels with counts'];
    }

    public function report(string $key, int $days): array
    {
        if ($key !== 'inbox' && $key !== 'labels') {
            return $this->fail(404, 'Unknown report.');
        }
        $mailbox = $this->value('mailbox');
        if (filter_var($mailbox, FILTER_VALIDATE_EMAIL) === false) {
            return $this->fail(422, 'Enter a valid mailbox email address.');
        }
        $token = $this->service->googleToken('https://www.googleapis.com/auth/gmail.readonly', $mailbox);
        if (! $token['ok']) {
            return $token;
        }
        $headers = ['headers' => ['Authorization' => 'Bearer ' . $token['data']['token']]];

        if ($key === 'labels') {
            return $this->labelsReport($headers);
        }

        $url = self::API . '/messages?labelIds=INBOX&maxResults=10&q=' . rawurlencode('newer_than:' . $days . 'd');
        [$status, $body] = $this->call('GET', $url, $headers);
        if ($status !== 200) {
            return $this->explain($status);
        }
        $rows = [];
        foreach ($body['messages'] ?? [] as $message) {
            $detail = self::API . '/messages/' . rawurlencode((string) $message['id']) . '?format=metadata&metadataHeaders=From&metadataHeaders=Subject&metadataHeaders=Date';
            [$status, $item] = $this->call('GET', $detail, $headers);
            if ($status !== 200) {
                return $this->explain($status);
            }
            $values = ['From' => '', 'Subject' => '', 'Date' => ''];
            foreach ($item['payload']['headers'] ?? [] as $header) {
                if (isset($values[$header['name'] ?? ''])) {
                    $values[$header['name']] = (string) ($header['value'] ?? '');
                }
            }
            $rows[] = [$values['From'], $values['Subject'], $values['Date']];
        }

        return $this->table(['From', 'Subject', 'Date'], $rows);
    }

    private function labelsReport(array $headers): array
    {
        [$status, $body] = $this->call('GET', self::API . '/labels', $headers);
        if ($status !== 200) {
            return $this->explain($status);
        }
        $rows = [];
        foreach (array_slice($body['labels'] ?? [], 0, 10) as $label) {
            [$status, $item] = $this->call('GET', self::API . '/labels/' . rawurlencode((string) $label['id']), $headers);
            if ($status !== 200) {
                return $this->explain($status);
            }
            $rows[] = [
                (string) ($item['name'] ?? ''),
                number_format((int) ($item['messagesTotal'] ?? 0)),
                number_format((int) ($item['messagesUnread'] ?? 0)),
            ];
        }

        return $this->table(['Label', 'Messages', 'Unread'], $rows);
    }
}
