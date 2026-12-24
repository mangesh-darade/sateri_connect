<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

/**
 * Saved ad audiences (Ads > Audience manager). `spec` and `targeting` are JSON.
 */
class AdAudienceModel extends Model
{
    use SelfHealingSchema;

    public const TYPES    = ['saved', 'advantage'];
    public const STATUSES = ['active', 'archived'];

    protected $table            = 'ad_audiences';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'name', 'audience_type', 'special_category', 'spec', 'targeting',
        'meta_audience_id', 'status', 'created_by', 'updated_by',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';

    protected $validationRules = [
        'name'          => 'required|max_length[150]',
        'audience_type' => 'permit_empty|in_list[saved,advantage]',
        'status'        => 'permit_empty|in_list[active,archived]',
    ];

    /** Mirrors migration 2026-12-22-110000_CreateAdAudiences for SelfHealingSchema. */
    protected array $schemaColumns = [
        'id'               => 'int unsigned NOT NULL AUTO_INCREMENT',
        'name'             => 'varchar(150) COLLATE utf8mb4_general_ci NOT NULL',
        'audience_type'    => 'varchar(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT \'saved\'',
        'special_category' => 'varchar(40) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'spec'             => 'mediumtext COLLATE utf8mb4_general_ci',
        'targeting'        => 'mediumtext COLLATE utf8mb4_general_ci',
        'meta_audience_id' => 'varchar(40) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'status'           => 'varchar(12) COLLATE utf8mb4_general_ci NOT NULL DEFAULT \'active\'',
        'created_by'       => 'int unsigned DEFAULT NULL',
        'updated_by'       => 'int unsigned DEFAULT NULL',
        'created_at'       => 'datetime DEFAULT NULL',
        'updated_at'       => 'datetime DEFAULT NULL',
    ];

    protected array $schemaIndexes = [
        'PRIMARY'                 => 'PRIMARY KEY (`id`)',
        'idx_ad_audiences_status' => 'KEY `idx_ad_audiences_status` (`status`)',
    ];
}
