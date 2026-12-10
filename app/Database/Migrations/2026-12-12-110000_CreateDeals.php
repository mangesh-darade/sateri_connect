<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Sales pipeline (DealModel): a deal has a title, an optional contact, a value, a stage and an owner.
 * Also adds the permissions pipeline.view and pipeline.manage.
 * UNDO: down() below.
 */
class CreateDeals extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('deals')) {
            $this->forge->addField([
                'id'          => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'contact_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'title'       => ['type' => 'VARCHAR', 'constraint' => 191],
                'value'       => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
                'stage'       => ['type' => 'VARCHAR', 'constraint' => 12, 'default' => 'new'],
                'assigned_to' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_by'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_at'  => ['type' => 'DATETIME', 'null' => true],
                'updated_at'  => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['stage', 'updated_at'], false, false, 'idx_deals_stage_updated');
            $this->forge->addKey('contact_id', false, false, 'idx_deals_contact');
            $this->forge->createTable('deals', true, ['ENGINE' => 'InnoDB']);
        }

        if ($this->db->tableExists('permissions')) {
            $now  = date('Y-m-d H:i:s');
            $list = [
                ['name' => 'View Pipeline', 'slug' => 'pipeline.view', 'description' => 'View the sales pipeline'],
                ['name' => 'Manage Pipeline', 'slug' => 'pipeline.manage', 'description' => 'Add, edit, move and delete deals'],
            ];
            foreach ($list as $p) {
                if ($this->db->table('permissions')->where('slug', $p['slug'])->countAllResults() === 0) {
                    $this->db->table('permissions')->insert($p + ['module' => 'pipeline', 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('deals', true);
        if ($this->db->tableExists('permissions')) {
            $this->db->table('permissions')->whereIn('slug', ['pipeline.view', 'pipeline.manage'])->delete();
        }
    }
}
