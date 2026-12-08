<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\Services;

/** WordPress site: post and page counts through the REST API with an Application Password. */
class BigDaddyWordPressConnector extends BigDaddyBaseConnector
{
    public function key(): string
    {
        return 'wordpress';
    }

    public function definition(): array
    {
        return [
            'label'  => 'WordPress',
            'help'   => 'In WordPress go to Users > Profile, scroll to Application Passwords, type a name and click Add New Application Password. Copy the password shown once. The site address must start with https://.',
            'needed' => ['site_url', 'username', 'application_password'],
            'fields' => [
                ['name' => 'site_url', 'label' => 'Site address', 'secret' => false, 'help' => 'Example: https://www.example.com (https only, no path).', 'pattern' => '#^https://[A-Za-z0-9.-]+(:\d{2,5})?/?$#'],
                ['name' => 'username', 'label' => 'WordPress username', 'secret' => false, 'help' => 'The user who created the application password.'],
                ['name' => 'application_password', 'label' => 'Application password', 'secret' => true, 'help' => 'The 24 character password from Users > Profile > Application Passwords.'],
            ],
        ];
    }

    public function summary(int $days): array
    {
        $site = rtrim($this->value('site_url'), '/');
        if (! $this->hostIsPublic($site)) {
            return $this->fail(422, 'The site address is not a public https address.');
        }
        $auth = [$this->value('username'), $this->value('application_password')];

        $posts = $this->countOf($site . '/wp-json/wp/v2/posts', ['per_page' => 1], $auth);
        if ($posts['status'] !== 200) {
            return $this->explain($posts['status']);
        }
        $pages = $this->countOf($site . '/wp-json/wp/v2/pages', ['per_page' => 1], $auth);
        if ($pages['status'] !== 200) {
            return $this->explain($pages['status']);
        }
        $recent = $this->countOf($site . '/wp-json/wp/v2/posts', ['per_page' => 1, 'after' => gmdate('Y-m-d\TH:i:s', time() - $days * 86400)], $auth);
        if ($recent['status'] !== 200) {
            return $this->explain($recent['status']);
        }

        return $this->ok('WordPress connected. ' . $posts['total'] . ' posts, ' . $pages['total'] . ' pages.', [
            ['Posts', $posts['total'], 'int'],
            ['Pages', $pages['total'], 'int'],
            ['New posts in ' . $days . ' days', $recent['total'], 'int'],
        ]);
    }

    public function reports(): array
    {
        return ['posts' => 'Latest posts', 'pages' => 'Latest pages'];
    }

    public function report(string $key, int $days): array
    {
        if ($key !== 'posts' && $key !== 'pages') {
            return $this->fail(404, 'Unknown report.');
        }
        $site = rtrim($this->value('site_url'), '/');
        if (! $this->hostIsPublic($site)) {
            return $this->fail(422, 'The site address is not a public https address.');
        }
        try {
            [$status, $body] = $this->call('GET', $site . '/wp-json/wp/v2/' . $key, [
                'query' => ['per_page' => 50, 'orderby' => 'date', 'order' => 'desc', 'status' => 'any', '_fields' => 'id,title,status,date,link'],
                'auth'  => [$this->value('username'), $this->value('application_password')],
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'BigDaddy wordpress report failed: {class}', ['class' => get_class($e)]);

            return $this->fail(502, 'Could not reach the WordPress site.');
        }
        if ($status !== 200) {
            return $this->explain($status);
        }
        $rows = [];
        foreach ($body as $item) {
            $title = trim(strip_tags((string) ($item['title']['rendered'] ?? '')));
            $rows[] = [
                $title,
                (string) ($item['status'] ?? ''),
                substr((string) ($item['date'] ?? ''), 0, 10),
                (string) ($item['link'] ?? ''),
            ];
        }

        return $this->table(['Title', 'Status', 'Date', 'Link'], $rows);
    }

    /** One call. Returns status and the X-WP-Total header. */
    private function countOf(string $url, array $query, array $auth): array
    {
        $client   = Services::curlrequest(['timeout' => 30, 'http_errors' => false, 'allow_redirects' => false], null, null, false);
        $response = $client->request('GET', $url, [
            'headers' => ['Accept' => 'application/json'],
            'query'   => $query,
            'auth'    => $auth,
        ]);
        $status = $response->getStatusCode();
        if ($status >= 400) {
            log_message('error', 'BigDaddy wordpress HTTP {code}', ['code' => $status]);
        }

        return ['status' => $status, 'total' => (int) $response->getHeaderLine('X-WP-Total')];
    }

    /** https only, and the host must not resolve to a private, loopback or link-local address. */
    private function hostIsPublic(string $site): bool
    {
        if (strpos($site, 'https://') !== 0) {
            return false;
        }
        $host = (string) parse_url($site, PHP_URL_HOST);
        if ($host === '') {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $ips = [$host];
        } else {
            $ips = gethostbynamel($host);
        }
        if (! is_array($ips) || $ips === []) {
            return false;
        }
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }
}
