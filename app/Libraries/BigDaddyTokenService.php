<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * BigDaddy AI tokens (platform level). Each AI tool gets its own named token, so one can be revoked alone and each
 * one's last use and call count can be seen. Only the SHA-256 hash is kept. Stored as one JSON list in the master
 * platform setting bd_tokens. The single token of the first version (bd_mcp_token_hash) is moved into the list as
 * "Original token" the first time the list is read.
 */
class BigDaddyTokenService
{
    private const KEY = 'bd_tokens';

    private const MAX = 50;

    /** @return list<array{id: string, name: string, hash: string, source: string, created: string, last_used: string, calls: int, expires: int}> */
    public function all(): array
    {
        $repo = new MasterTenantRepository();
        $list = json_decode($repo->getPlatformSetting(self::KEY), true);
        $list = is_array($list) ? $list : [];

        $legacy = $repo->getPlatformSetting('bd_mcp_token_hash');
        $known  = false;
        foreach ($list as $row) {
            if ($row['hash'] === $legacy) {
                $known = true;
            }
        }
        if ($legacy !== '' && ! $known) {
            $list[] = ['id' => 't' . bin2hex(random_bytes(4)), 'name' => 'Original token', 'hash' => $legacy, 'source' => 'manual', 'created' => date('Y-m-d H:i:s'), 'last_used' => '', 'calls' => 0, 'expires' => 0];
            $this->save($list);
        }
        if ($legacy !== '') {
            $repo->setPlatformSetting('bd_mcp_token_hash', '');
        }

        return $list;
    }

    /** Make a token. Returns the plain token (shown once) or '' when the list is full. */
    public function make(string $name, string $source = 'manual', int $ttl = 0): string
    {
        $name = trim($name);
        $list = $this->all();
        if ($name === '' || strlen($name) > 60 || count($list) >= self::MAX) {
            return '';
        }
        $token  = 'bd_' . bin2hex(random_bytes(24));
        $list[] = ['id' => 't' . bin2hex(random_bytes(4)), 'name' => $name, 'hash' => hash('sha256', $token), 'source' => $source, 'created' => date('Y-m-d H:i:s'), 'last_used' => '', 'calls' => 0, 'expires' => $ttl > 0 ? time() + $ttl : 0];
        $this->save($list);

        return $token;
    }

    public function revoke(string $id): bool
    {
        $list = $this->all();
        $kept = [];
        foreach ($list as $row) {
            if ($row['id'] !== $id) {
                $kept[] = $row;
            }
        }
        if (count($kept) === count($list)) {
            return false;
        }
        $this->save($kept);

        return true;
    }

    /** The saved entry for a plain token, or null when it is unknown or expired. Counts the call. */
    public function use(string $token): ?array
    {
        if ($token === '') {
            return null;
        }
        $hash = hash('sha256', $token);
        $list = $this->all();
        foreach ($list as $i => $row) {
            if (! hash_equals($row['hash'], $hash)) {
                continue;
            }
            if ($row['expires'] > 0 && $row['expires'] < time()) {
                return null;
            }
            $list[$i]['calls']     = $row['calls'] + 1;
            $list[$i]['last_used'] = date('Y-m-d H:i:s');
            $this->save($list);

            return $row;
        }

        return null;
    }

    private function save(array $list): void
    {
        (new MasterTenantRepository())->setPlatformSetting(self::KEY, (string) json_encode(array_values($list)));
    }
}
