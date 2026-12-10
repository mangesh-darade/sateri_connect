<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Call results sent back by the AI voice agent (VoiceCallModel): who was called, how it ended and a short summary.
 * UNDO: down() below.
 */
class CreateVoiceCalls extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('voice_calls')) {
            return;
        }

        $this->forge->addField([
            'id'            => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'call_id'       => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'contact_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'phone'         => ['type' => 'VARCHAR', 'constraint' => 30],
            'status'        => ['type' => 'VARCHAR', 'constraint' => 15, 'default' => 'other'],
            'outcome'       => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'other'],
            'duration_sec'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'summary'       => ['type' => 'VARCHAR', 'constraint' => 1000, 'null' => true],
            'recording_url' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'called_at'     => ['type' => 'DATETIME'],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('call_id', 'uniq_voice_calls_call');
        $this->forge->addKey(['contact_id', 'called_at'], false, false, 'idx_voice_calls_contact_time');
        $this->forge->createTable('voice_calls', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('voice_calls', true);
    }
}
