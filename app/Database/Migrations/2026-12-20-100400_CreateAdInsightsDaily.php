<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * ad_insights_daily: daily spend, impressions, clicks and Meta-reported leads per ad (Marketing API Insights).
 * Filled by `php spark ads:insights-sync`; read by the "Lead cost" report.
 */
class CreateAdInsightsDaily extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'insight_date'  => ['type' => 'DATE'],
            'ad_account_id' => ['type' => 'VARCHAR', 'constraint' => 40],
            'campaign_id'   => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'campaign_name' => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
            'adset_id'      => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'adset_name'    => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
            'ad_id'         => ['type' => 'VARCHAR', 'constraint' => 40],
            'ad_name'       => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
            'currency'      => ['type' => 'VARCHAR', 'constraint' => 3, 'default' => 'INR'],
            // money in minor units (paise / fils), like the other ads tables
            'spend_minor'   => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'impressions'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'clicks'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'leads'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['insight_date', 'ad_id'], 'ad_insights_date_ad');
        $this->forge->addKey('campaign_id');
        $this->forge->addKey('insight_date');
        $this->forge->createTable('ad_insights_daily', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('ad_insights_daily', true);
    }
}
