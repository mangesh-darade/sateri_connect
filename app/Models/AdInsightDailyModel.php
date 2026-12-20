<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

/**
 * One row per ad per day from Meta Insights. Unique (insight_date, ad_id).
 */
class AdInsightDailyModel extends Model
{
    use SelfHealingSchema;

    protected $table            = 'ad_insights_daily';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'insight_date', 'ad_account_id', 'campaign_id', 'campaign_name', 'adset_id', 'adset_name',
        'ad_id', 'ad_name', 'currency', 'spend_minor', 'impressions', 'clicks', 'leads',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';

    /** Mirrors migration 2026-12-20-100400_CreateAdInsightsDaily for SelfHealingSchema. */
    protected array $schemaColumns = [
        'id'            => 'int unsigned NOT NULL AUTO_INCREMENT',
        'insight_date'  => 'date NOT NULL',
        'ad_account_id' => 'varchar(40) COLLATE utf8mb4_general_ci NOT NULL',
        'campaign_id'   => 'varchar(40) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'campaign_name' => 'varchar(191) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'adset_id'      => 'varchar(40) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'adset_name'    => 'varchar(191) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'ad_id'         => 'varchar(40) COLLATE utf8mb4_general_ci NOT NULL',
        'ad_name'       => 'varchar(191) COLLATE utf8mb4_general_ci DEFAULT NULL',
        'currency'      => 'varchar(3) COLLATE utf8mb4_general_ci NOT NULL DEFAULT \'INR\'',
        'spend_minor'   => 'bigint unsigned NOT NULL DEFAULT \'0\'',
        'impressions'   => 'int unsigned NOT NULL DEFAULT \'0\'',
        'clicks'        => 'int unsigned NOT NULL DEFAULT \'0\'',
        'leads'         => 'int unsigned NOT NULL DEFAULT \'0\'',
        'created_at'    => 'datetime DEFAULT NULL',
        'updated_at'    => 'datetime DEFAULT NULL',
    ];

    protected array $schemaIndexes = [
        'PRIMARY'            => 'PRIMARY KEY (`id`)',
        'ad_insights_date_ad' => 'UNIQUE KEY `ad_insights_date_ad` (`insight_date`,`ad_id`)',
        'campaign_id'        => 'KEY `campaign_id` (`campaign_id`)',
        'insight_date'       => 'KEY `insight_date` (`insight_date`)',
    ];

    /**
     * Adds or updates the row of this ad and day.
     *
     * @param array<string, mixed> $row
     */
    public function upsertDay(array $row): void
    {
        $existing = $this->where('insight_date', $row['insight_date'])->where('ad_id', $row['ad_id'])->first();
        if (is_array($existing)) {
            $this->update((int) $existing['id'], $row);
        } else {
            $this->insert($row);
        }
    }
}
