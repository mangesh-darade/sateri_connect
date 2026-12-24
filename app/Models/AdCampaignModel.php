<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

/**
 * Click-to-WhatsApp ad campaigns. Money columns are minor units (paise).
 */
class AdCampaignModel extends Model
{
    use SelfHealingSchema;

    /** pending = waiting for approval, approved = approved and not launched yet. */
    public const STATUSES = ['draft', 'pending', 'approved', 'paused', 'active', 'ended', 'rejected', 'error'];

    protected $table            = 'ad_campaigns';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'name',
        'objective',
        'builder',
        'website_url',
        'brief',
        'audience',
        'audience_id',
        'special_category',
        'daily_budget_minor',
        'currency',
        'starts_at',
        'ends_at',
        'status',
        'is_mock',
        'ad_account_id',
        'meta_campaign_id',
        'meta_adset_id',
        'meta_ad_id',
        'source_target_id',
        'created_by',
        'submitted_by',
        'submitted_at',
        'approved_by',
        'approved_at',
        'last_error',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';

    protected $validationRules = [
        'name'               => 'required|max_length[150]',
        'objective'          => 'permit_empty|in_list[messages,traffic,awareness,engagement,leads,sales]',
        'builder'            => 'permit_empty|in_list[simple,advanced]',
        'daily_budget_minor' => 'permit_empty|is_natural',
        'status'             => 'permit_empty|in_list[draft,pending,approved,paused,active,ended,rejected,error]',
    ];
}
