<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Social post approval: who approved and when, the reject reason, and the social.approve permission.
 * UNDO: down() below.
 */
class AddSocialPostApproval extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('social_posts')) {
            $add = [];
            if (! $this->db->fieldExists('approved_at', 'social_posts')) {
                $add['approved_at'] = ['type' => 'DATETIME', 'null' => true, 'after' => 'approved_by'];
            }
            if (! $this->db->fieldExists('rejected_reason', 'social_posts')) {
                $add['rejected_reason'] = ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'after' => 'approved_at'];
            }
            if ($add !== []) {
                $this->forge->addColumn('social_posts', $add);
            }
        }

        if ($this->db->tableExists('permissions')) {
            $exists = $this->db->table('permissions')->where('slug', 'social.approve')->countAllResults() > 0;
            if (! $exists) {
                $now = date('Y-m-d H:i:s');
                $this->db->table('permissions')->insert([
                    'name'        => 'Approve Social Posts',
                    'slug'        => 'social.approve',
                    'module'      => 'social',
                    'description' => 'Approve or reject social posts waiting for approval',
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        foreach (['rejected_reason', 'approved_at'] as $col) {
            if ($this->db->tableExists('social_posts') && $this->db->fieldExists($col, 'social_posts')) {
                $this->forge->dropColumn('social_posts', $col);
            }
        }
        if ($this->db->tableExists('permissions')) {
            $this->db->table('permissions')->where('slug', 'social.approve')->delete();
        }
    }
}
