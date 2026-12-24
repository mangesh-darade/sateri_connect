<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

/**
 * Ad sets of an advanced campaign (Ads > Campaign builder). Money is in minor units (paise).
 * `placements` and `promoted` are JSON.
 */
class AdSetModel extends Model
{
    use SelfHealingSchema;

    protected $table            = 'ad_sets';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'campaign_id', 'name', 'audience_id', 'destination', 'optimization_goal', 'budget_type', 'daily_budget_minor',
        'lifetime_budget_minor', 'bid_strategy', 'bid_amount_minor', 'starts_at', 'ends_at', 'placements', 'promoted', 'sort_order', 'meta_adset_id', 'last_error',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';

    protected $validationRules = [
        'campaign_id'        => 'required|is_natural_no_zero',
        'name'               => 'required|max_length[150]',
        'daily_budget_minor' => 'permit_empty|is_natural',
    ];

    /** Mirrors migrations 2026-12-22-120000_CreateAdSets and 2026-12-22-130000 for SelfHealingSchema. */
    protected array $schemaColumns = [
        'id'                 => 'bigint unsigned NOT NULL AUTO_INCREMENT',
        'campaign_id'        => 'bigint unsigned NOT NULL',
        'name'               => 'varchar(150) COLLATE utf8mb4_general_ci NOT NULL',
        'audience_id'        => 'int unsigned DEFAULT NULL',
        'destination'        => 'varchar(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT \'website\'',
        'optimization_goal'  => 'varchar(40) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'budget_type'           => 'varchar(10) COLLATE utf8mb4_general_ci NOT NULL DEFAULT \'daily\'',
        'daily_budget_minor' => 'bigint unsigned NOT NULL DEFAULT \'0\'',
        'lifetime_budget_minor' => 'bigint unsigned NOT NULL DEFAULT \'0\'',
        'bid_strategy'          => 'varchar(30) COLLATE utf8mb4_general_ci NOT NULL DEFAULT \'LOWEST_COST_WITHOUT_CAP\'',
        'bid_amount_minor'      => 'bigint unsigned DEFAULT NULL',
        'starts_at'          => 'datetime DEFAULT NULL',
        'ends_at'            => 'datetime DEFAULT NULL',
        'placements'         => 'text COLLATE utf8mb4_general_ci',
        'promoted'           => 'text COLLATE utf8mb4_general_ci',
        'sort_order'         => 'smallint unsigned NOT NULL DEFAULT \'0\'',
        'meta_adset_id'      => 'varchar(40) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'last_error'         => 'varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'created_at'         => 'datetime DEFAULT NULL',
        'updated_at'         => 'datetime DEFAULT NULL',
    ];

    protected array $schemaIndexes = [
        'PRIMARY'              => 'PRIMARY KEY (`id`)',
        'idx_ad_sets_campaign' => 'KEY `idx_ad_sets_campaign` (`campaign_id`)',
    ];
}
