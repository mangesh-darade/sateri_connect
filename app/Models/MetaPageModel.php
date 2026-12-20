<?php

declare(strict_types=1);

namespace App\Models;

use App\Libraries\EncryptionService;
use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

/**
 * Facebook Pages connected by this client. Tokens are stored encrypted.
 */
class MetaPageModel extends Model
{
    use SelfHealingSchema;

    protected $table            = 'meta_pages';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'page_id', 'name', 'access_token', 'instagram_account_id', 'status', 'subscribed_at',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'page_id' => 'required|max_length[64]',
        'status'  => 'permit_empty|in_list[active,disabled]',
    ];

    /** Mirrors migration 2026-12-20-100300_CreateMetaPages for SelfHealingSchema. */
    protected array $schemaColumns = [
        'id'                   => 'int unsigned NOT NULL AUTO_INCREMENT',
        'page_id'              => 'varchar(64) COLLATE utf8mb4_general_ci NOT NULL',
        'name'                 => 'varchar(191) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'access_token'         => 'text COLLATE utf8mb4_general_ci',
        'instagram_account_id' => 'varchar(64) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'status'               => 'varchar(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT \'active\'',
        'subscribed_at'        => 'datetime DEFAULT NULL',
        'created_at'           => 'datetime DEFAULT NULL',
        'updated_at'           => 'datetime DEFAULT NULL',
    ];

    protected array $schemaIndexes = [
        'PRIMARY'          => 'PRIMARY KEY (`id`)',
        'meta_pages_page_id' => 'UNIQUE KEY `meta_pages_page_id` (`page_id`)',
    ];

    /** @return array<string, mixed>|null the row with the token already decrypted */
    public function findByPageId(string $pageId): ?array
    {
        $row = $this->where('page_id', trim($pageId))->first();
        if (! is_array($row)) {
            return null;
        }
        $row['access_token'] = (new EncryptionService())->decryptIfNeeded((string) ($row['access_token'] ?? ''));

        return $row;
    }

    /** Adds the Page or updates its name, token and Instagram account. */
    public function savePage(string $pageId, string $name, string $token, ?string $instagramId = null): void
    {
        $pageId = trim($pageId);
        $data   = [
            'page_id'      => $pageId,
            'access_token' => $token !== '' ? (new EncryptionService())->encryptIfNeeded($token) : null,
            'status'       => 'active',
        ];
        if ($name !== '') {
            $data['name'] = mb_substr($name, 0, 191);
        }
        if ($instagramId !== null && $instagramId !== '') {
            $data['instagram_account_id'] = $instagramId;
        }

        $existing = $this->where('page_id', $pageId)->first();
        if (is_array($existing)) {
            $this->update((int) $existing['id'], $data);
        } else {
            $this->insert($data);
        }
    }

    public function markSubscribed(string $pageId): void
    {
        $this->where('page_id', trim($pageId))->set(['subscribed_at' => date('Y-m-d H:i:s')])->update();
    }

    /** @return list<array<string, mixed>> without tokens */
    public function listPages(): array
    {
        $rows = $this->select('id, page_id, name, instagram_account_id, status, subscribed_at, created_at')->orderBy('id', 'ASC')->findAll();

        return is_array($rows) ? $rows : [];
    }
}
