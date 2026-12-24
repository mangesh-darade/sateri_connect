<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Which list a workflow belongs to: WhatsApp Workflows or Email Workflows. Old rows stay "whatsapp".
 */
class AddAutomationChannel extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('automations') || $this->db->fieldExists('channel', 'automations')) {
            return;
        }
        $this->forge->addColumn('automations', [
            'channel' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false, 'default' => 'whatsapp', 'after' => 'name'],
        ]);
        $this->db->query('ALTER TABLE ' . $this->db->prefixTable('automations') . ' ADD KEY `channel` (`channel`)');
    }

    public function down(): void
    {
        if (! $this->db->fieldExists('channel', 'automations')) {
            return;
        }
        $this->db->query('ALTER TABLE ' . $this->db->prefixTable('automations') . ' DROP KEY `channel`');
        $this->forge->dropColumn('automations', 'channel');
    }
}
