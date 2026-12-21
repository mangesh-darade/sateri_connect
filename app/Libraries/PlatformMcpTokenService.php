<?php

declare(strict_types=1);

namespace App\Libraries;

use Throwable;

/**
 * Platform MCP tokens and their call log, in the master DB (`platform_mcp_tokens`, `platform_mcp_log`).
 * A token belongs to one platform admin and reaches only that admin's clients (all of them, or the ones picked
 * when it was made). Only the SHA-256 hash is kept; the plain token is shown once.
 */
class PlatformMcpTokenService
{
    public const MAX_PER_ADMIN = 20;

    /** Log rows older than this many days are removed when new rows are written. */
    public const LOG_DAYS = 90;

    private static bool $ready = false;

    protected function db()
    {
        return MasterTenantRepository::masterConnection();
    }

    public function ensureTables(): void
    {
        if (self::$ready || ! MasterTenantRepository::masterConfigured()) {
            return;
        }

        $db = $this->db();
        $db->query(
            'CREATE TABLE IF NOT EXISTS `platform_mcp_tokens` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `platform_admin_id` INT UNSIGNED NOT NULL,
                `name` VARCHAR(60) NOT NULL,
                `token_hash` CHAR(64) NOT NULL,
                `mode` VARCHAR(10) NOT NULL DEFAULT \'read\',
                `client_keys` TEXT NULL,
                `expires_at` DATETIME NULL,
                `last_used_at` DATETIME NULL,
                `calls` INT UNSIGNED NOT NULL DEFAULT 0,
                `revoked_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_pmt_hash` (`token_hash`),
                KEY `idx_pmt_admin` (`platform_admin_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $db->query(
            'CREATE TABLE IF NOT EXISTS `platform_mcp_log` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `token_id` INT UNSIGNED NOT NULL,
                `platform_admin_id` INT UNSIGNED NOT NULL,
                `tenant_key` VARCHAR(64) NOT NULL DEFAULT \'\',
                `tool` VARCHAR(64) NOT NULL,
                `status_code` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                `ip_address` VARCHAR(45) NOT NULL DEFAULT \'\',
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_pml_admin` (`platform_admin_id`, `created_at`),
                KEY `idx_pml_created` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $db->query(
            'CREATE TABLE IF NOT EXISTS `platform_mcp_rate` (
                `token_id` INT UNSIGNED NOT NULL,
                `window_start` INT UNSIGNED NOT NULL,
                `hits` INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`token_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        self::$ready = true;
    }

    /**
     * Count one call of a token in the current window of $window seconds, in one atomic SQL statement.
     * Returns ['allowed' => bool, 'retry_after' => seconds until the window ends]. Fails open if the DB is unavailable.
     *
     * @return array{allowed: bool, retry_after: int}
     */
    public function hitRate(int $tokenId, int $max, int $window = 60): array
    {
        $window = max(1, $window);
        $now    = time();
        $start  = $now - ($now % $window);

        try {
            $this->ensureTables();
            $db = $this->db();
            $db->query(
                'INSERT INTO `platform_mcp_rate` (`token_id`, `window_start`, `hits`) VALUES (?, ?, LAST_INSERT_ID(1))
                 ON DUPLICATE KEY UPDATE
                    `hits` = LAST_INSERT_ID(IF(`window_start` < ?, 1, `hits` + 1)),
                    `window_start` = IF(`window_start` < ?, ?, `window_start`)',
                [$tokenId, $start, $start, $start, $start]
            );
            $hits = (int) $db->insertID();
        } catch (Throwable $e) {
            log_message('error', 'PlatformMcpTokenService::hitRate failed: {msg}', ['msg' => $e->getMessage()]);

            return ['allowed' => true, 'retry_after' => 0];
        }

        return ['allowed' => $hits <= $max, 'retry_after' => max(1, $start + $window - $now)];
    }

    /**
     * Tokens of one admin, newest first (no hashes).
     *
     * @return list<array<string, mixed>>
     */
    public function listForAdmin(int $adminId): array
    {
        try {
            $this->ensureTables();
            $rows = $this->db()->table('platform_mcp_tokens')
                ->select('id, name, mode, client_keys, expires_at, last_used_at, calls, revoked_at, created_at')
                ->where('platform_admin_id', $adminId)
                ->orderBy('id', 'DESC')
                ->get()
                ->getResultArray();
        } catch (Throwable $e) {
            log_message('error', 'PlatformMcpTokenService::listForAdmin failed: {msg}', ['msg' => $e->getMessage()]);

            return [];
        }

        foreach ($rows as $i => $row) {
            $rows[$i]['client_keys'] = $this->decodeKeys($row['client_keys']);
        }

        return $rows;
    }

    /**
     * Make a read or write (read and update) token. $clientKeys empty = every client of the admin. Returns the plain token (shown once) or ''.
     *
     * @param list<string> $clientKeys
     */
    public function make(int $adminId, string $name, array $clientKeys, int $days, string $mode = 'read'): string
    {
        $name = trim($name);
        if ($adminId < 1 || $name === '' || strlen($name) > 60) {
            return '';
        }

        try {
            $this->ensureTables();
            $active = $this->db()->table('platform_mcp_tokens')
                ->where('platform_admin_id', $adminId)
                ->where('revoked_at', null)
                ->groupStart()
                    ->where('expires_at', null)
                    ->orWhere('expires_at >', date('Y-m-d H:i:s'))
                ->groupEnd()
                ->countAllResults();
            if ($active >= self::MAX_PER_ADMIN) {
                return '';
            }

            $token = 'pm_' . bin2hex(random_bytes(24));
            $this->db()->table('platform_mcp_tokens')->insert([
                'platform_admin_id' => $adminId,
                'name'              => $name,
                'token_hash'        => hash('sha256', $token),
                'mode'              => $mode === 'write' ? 'write' : 'read',
                'client_keys'       => $clientKeys === [] ? null : (string) json_encode(array_values($clientKeys)),
                'expires_at'        => $days > 0 ? date('Y-m-d H:i:s', time() + $days * 86400) : null,
                'calls'             => 0,
                'created_at'        => date('Y-m-d H:i:s'),
            ]);

            return $token;
        } catch (Throwable $e) {
            log_message('error', 'PlatformMcpTokenService::make failed: {msg}', ['msg' => $e->getMessage()]);

            return '';
        }
    }

    /** Revoke one token of this admin. */
    public function revoke(int $adminId, int $tokenId): bool
    {
        try {
            $this->ensureTables();
            $this->db()->table('platform_mcp_tokens')
                ->where('id', $tokenId)
                ->where('platform_admin_id', $adminId)
                ->where('revoked_at', null)
                ->update(['revoked_at' => date('Y-m-d H:i:s')]);

            return $this->db()->affectedRows() > 0;
        } catch (Throwable $e) {
            log_message('error', 'PlatformMcpTokenService::revoke failed: {msg}', ['msg' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * The token row for a plain token: not revoked, not expired, and its admin still active. Counts the call.
     *
     * @return array<string, mixed>|null
     */
    public function use(string $token): ?array
    {
        if (! str_starts_with($token, 'pm_')) {
            return null;
        }

        try {
            $this->ensureTables();
            $row = $this->db()->table('platform_mcp_tokens')
                ->where('token_hash', hash('sha256', $token))
                ->where('revoked_at', null)
                ->get()
                ->getRowArray();
            if (! is_array($row)) {
                return null;
            }
            if ($row['expires_at'] !== null && strtotime((string) $row['expires_at']) < time()) {
                return null;
            }
            $admin = $this->db()->table('platform_admins')
                ->select('status')
                ->where('id', (int) $row['platform_admin_id'])
                ->get()
                ->getRowArray();
            if (! is_array($admin) || strtolower((string) $admin['status']) !== 'active') {
                return null;
            }

            $this->db()->table('platform_mcp_tokens')
                ->set('calls', 'calls + 1', false)
                ->set('last_used_at', date('Y-m-d H:i:s'))
                ->where('id', (int) $row['id'])
                ->update();
        } catch (Throwable $e) {
            log_message('error', 'PlatformMcpTokenService::use failed: {msg}', ['msg' => $e->getMessage()]);

            return null;
        }

        $row['client_keys'] = $this->decodeKeys($row['client_keys']);

        return $row;
    }

    /**
     * Active clients this token may reach: the admin's own clients, narrowed to the token's list when it has one.
     *
     * @param array<string, mixed> $token
     *
     * @return list<array{key: string, name: string}>
     */
    public function clientsFor(array $token): array
    {
        $allowed = (array) $token['client_keys'];
        $out     = [];
        if ((int) $token['platform_admin_id'] < 1) {
            return $out; // listActiveTenants(0) would return every client
        }
        foreach ((new MasterTenantRepository())->listActiveTenants((int) $token['platform_admin_id']) as $tenant) {
            $key = strtolower((string) ($tenant['key'] ?? ''));
            if ($key === '' || ($allowed !== [] && ! in_array($key, $allowed, true))) {
                continue;
            }
            $out[] = ['key' => $key, 'name' => (string) ($tenant['name'] ?? $key)];
        }

        return $out;
    }

    /** Write one call to the log; never breaks the call. */
    public function log(array $token, string $tenantKey, string $tool, int $statusCode, string $ip): void
    {
        try {
            $this->ensureTables();
            $this->db()->table('platform_mcp_log')->insert([
                'token_id'          => (int) $token['id'],
                'platform_admin_id' => (int) $token['platform_admin_id'],
                'tenant_key'        => mb_substr($tenantKey, 0, 64),
                'tool'              => mb_substr($tool, 0, 64),
                'status_code'       => $statusCode,
                'ip_address'        => mb_substr($ip, 0, 45),
                'created_at'        => date('Y-m-d H:i:s'),
            ]);
            if (random_int(1, 100) === 1) {
                $this->db()->table('platform_mcp_log')
                    ->where('created_at <', date('Y-m-d H:i:s', time() - self::LOG_DAYS * 86400))
                    ->delete();
            }
        } catch (Throwable $e) {
            log_message('error', 'PlatformMcpTokenService::log failed: {msg}', ['msg' => $e->getMessage()]);
        }
    }

    /**
     * Latest calls of one admin, with the token name.
     *
     * @return list<array<string, mixed>>
     */
    public function recentLog(int $adminId, int $limit = 50): array
    {
        try {
            $this->ensureTables();

            return $this->db()->table('platform_mcp_log l')
                ->select('l.tenant_key, l.tool, l.status_code, l.created_at, t.name AS token_name')
                ->join('platform_mcp_tokens t', 't.id = l.token_id', 'left')
                ->where('l.platform_admin_id', $adminId)
                ->orderBy('l.id', 'DESC')
                ->limit($limit)
                ->get()
                ->getResultArray();
        } catch (Throwable $e) {
            log_message('error', 'PlatformMcpTokenService::recentLog failed: {msg}', ['msg' => $e->getMessage()]);

            return [];
        }
    }

    /** @return list<string> */
    private function decodeKeys(mixed $value): array
    {
        $list = json_decode((string) $value, true);

        return is_array($list) ? array_values(array_map('strval', $list)) : [];
    }
}
