<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

/**
 * Approval steps and budget changes of an ad campaign. Rows are only added, never changed.
 * `data` is JSON (for example the budget before and after).
 */
class AdCampaignHistoryModel extends Model
{
    use SelfHealingSchema;

    public const EVENTS = ['submitted', 'approved', 'rejected', 'budget', 'launched', 'paused', 'ended'];

    protected $table            = 'ad_campaign_history';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['campaign_id', 'event', 'user_id', 'note', 'data'];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $updatedField  = '';

    protected $validationRules = [
        'campaign_id' => 'required|is_natural_no_zero',
        'event'       => 'required|in_list[submitted,approved,rejected,budget,launched,paused,ended]',
        'note'        => 'permit_empty|max_length[500]',
    ];

    /** Mirrors migration 2026-12-22-130000_AdsApprovalsBudgetsLeads for SelfHealingSchema. */
    protected array $schemaColumns = [
        'id'          => 'bigint unsigned NOT NULL AUTO_INCREMENT',
        'campaign_id' => 'bigint unsigned NOT NULL',
        'event'       => 'varchar(20) COLLATE utf8mb4_general_ci NOT NULL',
        'user_id'     => 'int unsigned DEFAULT NULL',
        'note'        => 'varchar(500) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'data'        => 'text COLLATE utf8mb4_general_ci',
        'created_at'  => 'datetime DEFAULT NULL',
    ];

    protected array $schemaIndexes = [
        'PRIMARY'                          => 'PRIMARY KEY (`id`)',
        'idx_ad_campaign_history_campaign' => 'KEY `idx_ad_campaign_history_campaign` (`campaign_id`)',
    ];
}
