<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

/**
 * When an ad rule fired: one row per rule, Meta campaign and day, so an alert goes out once a day.
 */
class AdRuleHitModel extends Model
{
    use SelfHealingSchema;

    protected $table            = 'ad_rule_hits';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['rule_id', 'meta_campaign_id', 'hit_date', 'value', 'message'];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $updatedField  = '';

    protected $validationRules = [
        'rule_id'          => 'required|is_natural_no_zero',
        'meta_campaign_id' => 'required|max_length[40]',
        'hit_date'         => 'required|valid_date[Y-m-d]',
    ];

    /** Mirrors migration 2026-12-23-100000_CreateAdRules for SelfHealingSchema. */
    protected array $schemaColumns = [
        'id'               => 'bigint unsigned NOT NULL AUTO_INCREMENT',
        'rule_id'          => 'int unsigned NOT NULL',
        'meta_campaign_id' => 'varchar(40) COLLATE utf8mb4_general_ci NOT NULL',
        'hit_date'         => 'date NOT NULL',
        'value'            => 'decimal(14,2) DEFAULT NULL',
        'message'          => 'varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'created_at'       => 'datetime DEFAULT NULL',
    ];

    protected array $schemaIndexes = [
        'PRIMARY'               => 'PRIMARY KEY (`id`)',
        'uniq_ad_rule_hits_day' => 'UNIQUE KEY `uniq_ad_rule_hits_day` (`rule_id`,`meta_campaign_id`,`hit_date`)',
        'idx_ad_rule_hits_date' => 'KEY `idx_ad_rule_hits_date` (`hit_date`)',
    ];
}
