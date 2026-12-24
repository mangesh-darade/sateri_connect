<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

/**
 * Lead history: one row per Facebook / Instagram instant form lead (Meta leadgen id is unique),
 * with the Meta ad it came from, the matching local campaign and the contact it was saved to.
 */
class AdLeadModel extends Model
{
    use SelfHealingSchema;

    protected $table            = 'ad_leads';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'leadgen_id', 'form_id', 'form_name', 'meta_ad_id', 'meta_campaign_id', 'campaign_name', 'ad_name',
        'page_id', 'platform', 'campaign_id', 'contact_id', 'is_new_contact',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';

    protected $validationRules = [
        'leadgen_id' => 'required|max_length[40]',
    ];

    /** Mirrors migration 2026-12-22-130000_AdsApprovalsBudgetsLeads for SelfHealingSchema. */
    protected array $schemaColumns = [
        'id'               => 'bigint unsigned NOT NULL AUTO_INCREMENT',
        'leadgen_id'       => 'varchar(40) COLLATE utf8mb4_general_ci NOT NULL',
        'form_id'          => 'varchar(64) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'form_name'        => 'varchar(191) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'meta_ad_id'       => 'varchar(64) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'meta_campaign_id' => 'varchar(64) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'campaign_name'    => 'varchar(191) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'ad_name'          => 'varchar(191) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'page_id'          => 'varchar(64) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'platform'         => 'varchar(12) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'campaign_id'      => 'bigint unsigned DEFAULT NULL',
        'contact_id'       => 'int unsigned DEFAULT NULL',
        'is_new_contact'   => 'tinyint(1) NOT NULL DEFAULT \'0\'',
        'created_at'       => 'datetime DEFAULT NULL',
        'updated_at'       => 'datetime DEFAULT NULL',
    ];

    protected array $schemaIndexes = [
        'PRIMARY'               => 'PRIMARY KEY (`id`)',
        'uniq_ad_leads_leadgen' => 'UNIQUE KEY `uniq_ad_leads_leadgen` (`leadgen_id`)',
        'idx_ad_leads_campaign' => 'KEY `idx_ad_leads_campaign` (`campaign_id`)',
        'idx_ad_leads_created'  => 'KEY `idx_ad_leads_created` (`created_at`)',
        'idx_ad_leads_contact'  => 'KEY `idx_ad_leads_contact` (`contact_id`)',
    ];
}
