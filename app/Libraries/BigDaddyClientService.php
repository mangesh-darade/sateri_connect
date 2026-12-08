<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * BigDaddy client list (platform level): one entry per agency client.
 * Kept as one JSON list in the master platform setting bd_clients.
 * Methods return ['ok' => bool, 'status' => int, 'message' => string, 'data'? => array].
 */
class BigDaddyClientService
{
    private const KEY = 'bd_clients';

    private const MAX = 100;

    /** @return list<array{id: string, name: string}> */
    public function all(): array
    {
        $list = json_decode((new MasterTenantRepository())->getPlatformSetting(self::KEY), true);

        return is_array($list) ? $list : [];
    }

    public function find(string $id): ?array
    {
        foreach ($this->all() as $row) {
            if ($row['id'] === $id) {
                return $row;
            }
        }

        return null;
    }

    public function rename(string $id, string $name): array
    {
        $name = trim($name);
        if ($name === '' || strlen($name) > 100) {
            return ['ok' => false, 'status' => 422, 'message' => 'Client name is required (up to 100 characters).'];
        }
        $list  = $this->all();
        $index = null;
        foreach ($list as $i => $row) {
            if ($row['id'] === $id) {
                $index = $i;
            } elseif (strtolower($row['name']) === strtolower($name)) {
                return ['ok' => false, 'status' => 422, 'message' => 'Another client already has this name.'];
            }
        }
        if ($index === null) {
            return ['ok' => false, 'status' => 404, 'message' => 'Client not found.'];
        }
        $old = $list[$index]['name'];
        $list[$index]['name'] = $name;
        (new MasterTenantRepository())->setPlatformSetting(self::KEY, (string) json_encode($list));
        (new BigDaddyWebsiteService())->renameClient($old, $name);

        return ['ok' => true, 'status' => 200, 'message' => 'Client renamed.'];
    }

    /** Whether the client link lets the client add and edit its own websites (off unless the admin turns it on). */
    public function portalEdit(string $id): bool
    {
        return $id !== '' && (new MasterTenantRepository())->getPlatformSetting('bd_' . $id . '_portal_edit') === '1';
    }

    public function setPortalEdit(string $id, bool $on): void
    {
        if ($id !== '') {
            (new MasterTenantRepository())->setPlatformSetting('bd_' . $id . '_portal_edit', $on ? '1' : '');
        }
    }

    /** Alert limits of one client (id '' = default setup): max_spend and min_sessions, 0 = no limit. */
    public function limits(string $id): array
    {
        $raw    = json_decode((new MasterTenantRepository())->getPlatformSetting($this->limitsKey($id)), true);
        $limits = ['max_spend' => 0.0, 'min_sessions' => 0];
        if (is_array($raw)) {
            $limits['max_spend']    = max(0.0, (float) ($raw['max_spend'] ?? 0));
            $limits['min_sessions'] = max(0, (int) ($raw['min_sessions'] ?? 0));
        }

        return $limits;
    }

    public function saveLimits(string $id, float $maxSpend, int $minSessions): void
    {
        $maxSpend    = min(max($maxSpend, 0.0), 100000000.0);
        $minSessions = min(max($minSessions, 0), 1000000000);
        (new MasterTenantRepository())->setPlatformSetting($this->limitsKey($id), (string) json_encode(['max_spend' => $maxSpend, 'min_sessions' => $minSessions]));
    }

    /** Secret link code for the read only client report ('' when no link is on). */
    public function shareToken(string $id): string
    {
        return (new MasterTenantRepository())->getPlatformSecret($this->shareKey($id));
    }

    public function makeShareToken(string $id): string
    {
        $token = bin2hex(random_bytes(20));
        (new MasterTenantRepository())->setPlatformSetting($this->shareKey($id), $token, true);

        return $token;
    }

    public function revokeShareToken(string $id): void
    {
        (new MasterTenantRepository())->setPlatformSetting($this->shareKey($id), '');
    }

    /** Client id for a link code. Returns null when no client has it. '' is the default setup. */
    public function idForShareToken(string $token): ?string
    {
        if (preg_match('/^[a-f0-9]{40}$/', $token) !== 1) {
            return null;
        }
        $ids = [''];
        foreach ($this->all() as $row) {
            $ids[] = $row['id'];
        }
        foreach ($ids as $id) {
            $saved = $this->shareToken($id);
            if ($saved !== '' && hash_equals($saved, $token)) {
                return $id;
            }
        }

        return null;
    }

    private function shareKey(string $id): string
    {
        return 'bd_' . ($id === '' ? 'default' : $id) . '_share_token';
    }

    private function limitsKey(string $id): string
    {
        return 'bd_' . ($id === '' ? 'default' : $id) . '_alert_limits';
    }

    public function add(string $name): array
    {
        $name = trim($name);
        if ($name === '' || strlen($name) > 100) {
            return ['ok' => false, 'status' => 422, 'message' => 'Client name is required (up to 100 characters).'];
        }

        $list = $this->all();
        if (count($list) >= self::MAX) {
            return ['ok' => false, 'status' => 422, 'message' => 'The client list is full.'];
        }
        foreach ($list as $row) {
            if (strtolower($row['name']) === strtolower($name)) {
                return ['ok' => false, 'status' => 422, 'message' => 'This client already exists.'];
            }
        }
        $id     = 'c' . bin2hex(random_bytes(4));
        $list[] = ['id' => $id, 'name' => $name];
        (new MasterTenantRepository())->setPlatformSetting(self::KEY, (string) json_encode($list));

        return ['ok' => true, 'status' => 200, 'message' => 'Client added.', 'data' => ['id' => $id]];
    }

    /** Remove the client and blank every setting saved for it, so tokens do not stay behind. */
    public function remove(string $id): array
    {
        $repo = new MasterTenantRepository();
        $kept = [];
        $gone = false;
        foreach ($this->all() as $row) {
            if ($row['id'] === $id) {
                $gone = true;
                continue;
            }
            $kept[] = $row;
        }
        if (! $gone) {
            return ['ok' => false, 'status' => 404, 'message' => 'Client not found.'];
        }

        $service = new BigDaddyService($repo, $id);
        foreach ($service->modules() as $module => $def) {
            foreach ($def['fields'] ?? [] as $field) {
                if (! $service->isShared($module, $field['name'])) {
                    $repo->setPlatformSetting($service->settingKeyFor($module, $field['name']), '');
                }
            }
        }
        $repo->setPlatformSetting($this->limitsKey($id), '');
        $repo->setPlatformSetting($this->shareKey($id), '');
        $repo->setPlatformSetting('bd_' . $id . '_portal_edit', '');
        $repo->setPlatformSetting(self::KEY, (string) json_encode($kept));

        return ['ok' => true, 'status' => 200, 'message' => 'Client removed.'];
    }
}
