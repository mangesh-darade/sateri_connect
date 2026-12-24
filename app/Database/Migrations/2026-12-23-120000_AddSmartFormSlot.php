<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Booked time of a smart form "Date & time" field. The unique key keeps one slot to one response.
 */
class AddSmartFormSlot extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('smart_form_responses') || $this->db->fieldExists('slot_at', 'smart_form_responses')) {
            return;
        }
        $this->forge->addColumn('smart_form_responses', [
            'slot_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'payload'],
        ]);
        $this->db->query('ALTER TABLE ' . $this->db->prefixTable('smart_form_responses') . ' ADD UNIQUE KEY `form_slot` (`form_id`, `slot_at`)');
    }

    public function down(): void
    {
        if (! $this->db->fieldExists('slot_at', 'smart_form_responses')) {
            return;
        }
        $this->db->query('ALTER TABLE ' . $this->db->prefixTable('smart_form_responses') . ' DROP KEY `form_slot`');
        $this->forge->dropColumn('smart_form_responses', 'slot_at');
    }
}
