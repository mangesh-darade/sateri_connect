<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Smart form public page design (classic, minimal, dark, gradient) and page settings
 * (subtitle, button text, colour).
 */
class AddSmartFormDesign extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('smart_forms') && ! $this->db->fieldExists('design', 'smart_forms')) {
            $this->forge->addColumn('smart_forms', [
                'design' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'classic'],
            ]);
        }
        if ($this->db->tableExists('smart_forms') && ! $this->db->fieldExists('settings', 'smart_forms')) {
            $this->forge->addColumn('smart_forms', [
                'settings' => ['type' => 'TEXT', 'null' => true],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->fieldExists('settings', 'smart_forms')) {
            $this->forge->dropColumn('smart_forms', 'settings');
        }
        if ($this->db->fieldExists('design', 'smart_forms')) {
            $this->forge->dropColumn('smart_forms', 'design');
        }
    }
}
