<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Follow-up tasks (ContactTaskModel): what to do, for which contact, by when and who does it.
 * Also adds the permissions tasks.view and tasks.manage.
 * UNDO: down() below.
 */
class CreateContactTasks extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('contact_tasks')) {
            $this->forge->addField([
                'id'          => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'contact_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'title'       => ['type' => 'VARCHAR', 'constraint' => 191],
                'due_at'      => ['type' => 'DATETIME', 'null' => true],
                'assigned_to' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'status'      => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'open'],
                'done_at'     => ['type' => 'DATETIME', 'null' => true],
                'created_by'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_at'  => ['type' => 'DATETIME', 'null' => true],
                'updated_at'  => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['status', 'due_at'], false, false, 'idx_contact_tasks_status_due');
            $this->forge->addKey(['assigned_to', 'status'], false, false, 'idx_contact_tasks_assignee');
            $this->forge->addKey('contact_id', false, false, 'idx_contact_tasks_contact');
            $this->forge->createTable('contact_tasks', true, ['ENGINE' => 'InnoDB']);
        }

        if ($this->db->tableExists('permissions')) {
            $now = date('Y-m-d H:i:s');
            $list = [
                ['name' => 'View Tasks', 'slug' => 'tasks.view', 'description' => 'View follow-up tasks'],
                ['name' => 'Manage Tasks', 'slug' => 'tasks.manage', 'description' => 'Add, edit, complete and delete follow-up tasks'],
            ];
            foreach ($list as $p) {
                if ($this->db->table('permissions')->where('slug', $p['slug'])->countAllResults() === 0) {
                    $this->db->table('permissions')->insert($p + ['module' => 'tasks', 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('contact_tasks', true);
        if ($this->db->tableExists('permissions')) {
            $this->db->table('permissions')->whereIn('slug', ['tasks.view', 'tasks.manage'])->delete();
        }
    }
}
