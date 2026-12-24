<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

/**
 * Automated ad rules (Ads > Rules). A rule only sends an alert; it never pauses or changes an ad.
 */
class AdRuleModel extends Model
{
    use SelfHealingSchema;

    protected $table            = 'ad_rules';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'name', 'metric', 'operator', 'threshold', 'period_days', 'meta_campaign_id', 'status',
        'last_checked_at', 'last_triggered_at', 'created_by',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';

    protected $validationRules = [
        'name'   => 'required|max_length[120]',
        'metric' => 'required|max_length[20]',
    ];

    /** Mirrors migration 2026-12-23-100000_CreateAdRules for SelfHealingSchema. */
    protected array $schemaColumns = [
        'id'                => 'int unsigned NOT NULL AUTO_INCREMENT',
        'name'              => 'varchar(120) COLLATE utf8mb4_general_ci NOT NULL',
        'metric'            => 'varchar(20) COLLATE utf8mb4_general_ci NOT NULL',
        'operator'          => 'varchar(2) COLLATE utf8mb4_general_ci NOT NULL DEFAULT \'gt\'',
        'threshold'         => 'decimal(12,2) NOT NULL DEFAULT \'0.00\'',
        'period_days'       => 'tinyint unsigned NOT NULL DEFAULT \'7\'',
        'meta_campaign_id'  => 'varchar(40) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'status'            => 'varchar(10) COLLATE utf8mb4_general_ci NOT NULL DEFAULT \'active\'',
        'last_checked_at'   => 'datetime DEFAULT NULL',
        'last_triggered_at' => 'datetime DEFAULT NULL',
        'created_by'        => 'int unsigned DEFAULT NULL',
        'created_at'        => 'datetime DEFAULT NULL',
        'updated_at'        => 'datetime DEFAULT NULL',
    ];

    protected array $schemaIndexes = [
        'PRIMARY'             => 'PRIMARY KEY (`id`)',
        'idx_ad_rules_status' => 'KEY `idx_ad_rules_status` (`status`)',
    ];
}
