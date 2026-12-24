<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Ads Phase 4:
 * - ad_sets: lifetime budget and bid strategy (bid cap / cost cap amount).
 * - ad_campaigns: who submitted the campaign for approval and when it was approved.
 * - ad_campaign_history: approval steps and budget changes of a campaign (append only).
 * - ad_leads: one row per Facebook / Instagram lead form lead, with the ad it came from.
 */
class AdsApprovalsBudgetsLeads extends Migration
{
    private const SET_COLUMNS = [
        'budget_type'           => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'daily', 'after' => 'optimization_goal'],
        'lifetime_budget_minor' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0, 'after' => 'daily_budget_minor'],
        'bid_strategy'          => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'LOWEST_COST_WITHOUT_CAP', 'after' => 'lifetime_budget_minor'],
        'bid_amount_minor'      => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true, 'after' => 'bid_strategy'],
    ];

    private const CAMPAIGN_COLUMNS = [
        'submitted_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'after' => 'created_by'],
        'submitted_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'submitted_by'],
        'approved_at'  => ['type' => 'DATETIME', 'null' => true, 'after' => 'approved_by'],
    ];

    public function up(): void
    {
        foreach (['ad_sets' => self::SET_COLUMNS, 'ad_campaigns' => self::CAMPAIGN_COLUMNS] as $table => $columns) {
            if (! $this->db->tableExists($table)) {
                continue;
            }
            foreach ($columns as $name => $def) {
                if (! $this->db->fieldExists($name, $table)) {
                    $this->forge->addColumn($table, [$name => $def]);
                }
            }
        }

        if (! $this->db->tableExists('ad_campaign_history')) {
            $this->forge->addField([
                'id'          => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'campaign_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'event'       => ['type' => 'VARCHAR', 'constraint' => 20],
                'user_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'note'        => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'data'        => ['type' => 'TEXT', 'null' => true],
                'created_at'  => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('campaign_id', false, false, 'idx_ad_campaign_history_campaign');
            $this->forge->createTable('ad_campaign_history', true, ['ENGINE' => 'InnoDB']);
        }

        if (! $this->db->tableExists('ad_leads')) {
            $this->forge->addField([
                'id'               => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'leadgen_id'       => ['type' => 'VARCHAR', 'constraint' => 40],
                'form_id'          => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
                'form_name'        => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
                'meta_ad_id'       => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
                'meta_campaign_id' => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
                'campaign_name'    => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
                'ad_name'          => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
                'page_id'          => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
                'platform'         => ['type' => 'VARCHAR', 'constraint' => 12, 'null' => true],
                'campaign_id'      => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'contact_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'is_new_contact'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'created_at'       => ['type' => 'DATETIME', 'null' => true],
                'updated_at'       => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('leadgen_id', 'uniq_ad_leads_leadgen');
            $this->forge->addKey('campaign_id', false, false, 'idx_ad_leads_campaign');
            $this->forge->addKey('created_at', false, false, 'idx_ad_leads_created');
            $this->forge->addKey('contact_id', false, false, 'idx_ad_leads_contact');
            $this->forge->createTable('ad_leads', true, ['ENGINE' => 'InnoDB']);
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('ad_leads', true);
        $this->forge->dropTable('ad_campaign_history', true);
        foreach (['ad_sets' => self::SET_COLUMNS, 'ad_campaigns' => self::CAMPAIGN_COLUMNS] as $table => $columns) {
            if (! $this->db->tableExists($table)) {
                continue;
            }
            foreach (array_keys($columns) as $name) {
                if ($this->db->fieldExists($name, $table)) {
                    $this->forge->dropColumn($table, $name);
                }
            }
        }
    }
}
