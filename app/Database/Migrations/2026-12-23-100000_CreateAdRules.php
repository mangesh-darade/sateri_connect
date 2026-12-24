<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Ads Phase 5: automated rules that only notify (never pause or change an ad).
 * - ad_rules: metric, comparison, threshold, look-back days and which campaign the rule watches.
 * - ad_rule_hits: one row per rule, Meta campaign and day it fired, so the alert is sent once a day.
 */
class CreateAdRules extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('ad_rules')) {
            $this->forge->addField([
                'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'name'              => ['type' => 'VARCHAR', 'constraint' => 120],
                'metric'            => ['type' => 'VARCHAR', 'constraint' => 20],
                'operator'          => ['type' => 'VARCHAR', 'constraint' => 2, 'default' => 'gt'],
                'threshold'         => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
                'period_days'       => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 7],
                'meta_campaign_id'  => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
                'status'            => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'active'],
                'last_checked_at'   => ['type' => 'DATETIME', 'null' => true],
                'last_triggered_at' => ['type' => 'DATETIME', 'null' => true],
                'created_by'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_at'        => ['type' => 'DATETIME', 'null' => true],
                'updated_at'        => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('status', false, false, 'idx_ad_rules_status');
            $this->forge->createTable('ad_rules', true, ['ENGINE' => 'InnoDB']);
        }

        if (! $this->db->tableExists('ad_rule_hits')) {
            $this->forge->addField([
                'id'               => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'rule_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'meta_campaign_id' => ['type' => 'VARCHAR', 'constraint' => 40],
                'hit_date'         => ['type' => 'DATE'],
                'value'            => ['type' => 'DECIMAL', 'constraint' => '14,2', 'null' => true],
                'message'          => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at'       => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['rule_id', 'meta_campaign_id', 'hit_date'], 'uniq_ad_rule_hits_day');
            $this->forge->addKey('hit_date', false, false, 'idx_ad_rule_hits_date');
            $this->forge->createTable('ad_rule_hits', true, ['ENGINE' => 'InnoDB']);
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('ad_rule_hits', true);
        $this->forge->dropTable('ad_rules', true);
    }
}
