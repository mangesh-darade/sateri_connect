<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * API usage log: what was done (MCP tool name), on which record, and the real caller IP behind the proxy.
 */
class AddApiRequestLogsActor extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('api_request_logs')) {
            return;
        }
        $add = [];
        if (! $this->db->fieldExists('action', 'api_request_logs')) {
            $add['action'] = ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true, 'after' => 'endpoint'];
        }
        if (! $this->db->fieldExists('target', 'api_request_logs')) {
            $add['target'] = ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true, 'after' => 'action'];
        }
        if (! $this->db->fieldExists('detail', 'api_request_logs')) {
            $add['detail'] = ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true, 'after' => 'target'];
        }
        if (! $this->db->fieldExists('changes', 'api_request_logs')) {
            $add['changes'] = ['type' => 'TEXT', 'null' => true, 'after' => 'detail'];
        }
        if (! $this->db->fieldExists('request_id', 'api_request_logs')) {
            $add['request_id'] = ['type' => 'CHAR', 'constraint' => 16, 'null' => true, 'after' => 'detail'];
        }
        if (! $this->db->fieldExists('client_ip', 'api_request_logs')) {
            $add['client_ip'] = ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true, 'after' => 'ip_address'];
        }
        if ($add !== []) {
            $this->forge->addColumn('api_request_logs', $add);
        }
    }

    public function down(): void
    {
        foreach (['action', 'target', 'detail', 'changes', 'request_id', 'client_ip'] as $column) {
            if ($this->db->tableExists('api_request_logs') && $this->db->fieldExists($column, 'api_request_logs')) {
                $this->forge->dropColumn('api_request_logs', $column);
            }
        }
    }
}
