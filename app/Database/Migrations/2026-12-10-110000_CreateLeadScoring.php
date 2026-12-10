<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Lead scoring: a score on each contact (0 to 100) and the log of what moved it (LeadScoreEventModel).
 * UNDO: down() below.
 */
class CreateLeadScoring extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('contacts')) {
            $add = [];
            if (! $this->db->fieldExists('lead_score', 'contacts')) {
                $add['lead_score'] = ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0];
            }
            if (! $this->db->fieldExists('lead_scored_at', 'contacts')) {
                $add['lead_scored_at'] = ['type' => 'DATETIME', 'null' => true];
            }
            if ($add !== []) {
                $this->forge->addColumn('contacts', $add);
            }
        }

        if ($this->db->tableExists('lead_score_events')) {
            return;
        }

        $this->forge->addField([
            'id'         => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'contact_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'event'      => ['type' => 'VARCHAR', 'constraint' => 30],
            'points'     => ['type' => 'SMALLINT', 'constraint' => 6, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['contact_id', 'created_at'], false, false, 'idx_lead_score_contact_time');
        $this->forge->createTable('lead_score_events', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('lead_score_events', true);
        foreach (['lead_scored_at', 'lead_score'] as $col) {
            if ($this->db->tableExists('contacts') && $this->db->fieldExists($col, 'contacts')) {
                $this->forge->dropColumn('contacts', $col);
            }
        }
    }
}
