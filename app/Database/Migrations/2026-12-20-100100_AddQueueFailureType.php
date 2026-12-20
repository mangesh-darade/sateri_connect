<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * message_queue.failure_type: "permanent" for errors that can never succeed (never retried),
 * "retryable" for errors that ran out of attempts. NULL for rows that did not fail.
 */
class AddQueueFailureType extends Migration
{
    public function up(): void
    {
        $this->db->resetDataCache();
        if (! $this->db->tableExists('message_queue') || $this->db->fieldExists('failure_type', 'message_queue')) {
            return;
        }
        $this->forge->addColumn('message_queue', [
            'failure_type' => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => true, 'after' => 'error_message'],
        ]);
    }

    public function down(): void
    {
        $this->db->resetDataCache();
        if ($this->db->tableExists('message_queue') && $this->db->fieldExists('failure_type', 'message_queue')) {
            $this->forge->dropColumn('message_queue', 'failure_type');
        }
    }
}
