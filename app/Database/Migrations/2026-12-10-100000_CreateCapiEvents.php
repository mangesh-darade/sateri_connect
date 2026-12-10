<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Meta Conversions API: the click id of a Click-to-WhatsApp ad on the conversation, and the queue of
 * business events (Lead, Purchase) waiting to be sent to Meta (CapiEventModel).
 * UNDO: down() below.
 */
class CreateCapiEvents extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('conversations') && ! $this->db->fieldExists('ctwa_clid', 'conversations')) {
            $this->forge->addColumn('conversations', [
                'ctwa_clid' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'after' => 'ctwa_referral'],
            ]);
        }

        if ($this->db->tableExists('capi_events')) {
            return;
        }

        $this->forge->addField([
            'id'              => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'event_id'        => ['type' => 'VARCHAR', 'constraint' => 80],
            'event_name'      => ['type' => 'VARCHAR', 'constraint' => 30],
            'contact_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'ctwa_clid'       => ['type' => 'VARCHAR', 'constraint' => 255],
            'event_time'      => ['type' => 'DATETIME'],
            'value'           => ['type' => 'DECIMAL', 'constraint' => '12,2', 'null' => true],
            'currency'        => ['type' => 'VARCHAR', 'constraint' => 3, 'null' => true],
            'status'          => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'pending'],
            'attempts'        => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
            'next_attempt_at' => ['type' => 'DATETIME', 'null' => true],
            'last_error'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'sent_at'         => ['type' => 'DATETIME', 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('event_id', 'uniq_capi_events_event');
        $this->forge->addKey(['status', 'next_attempt_at'], false, false, 'idx_capi_events_due');
        $this->forge->createTable('capi_events', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('capi_events', true);
        if ($this->db->tableExists('conversations') && $this->db->fieldExists('ctwa_clid', 'conversations')) {
            $this->forge->dropColumn('conversations', 'ctwa_clid');
        }
    }
}
