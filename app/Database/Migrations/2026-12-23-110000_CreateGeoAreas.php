<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * States, districts and tahsils (sub-districts) for the ad audience area pickers.
 * Rows are loaded on first use from app/Database/Seeds/data/geo_areas_<country>.csv
 * (Local Government Directory, Government of India). Undo: drop table geo_areas.
 */
class CreateGeoAreas extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('geo_areas')) {
            return;
        }

        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'country_code' => ['type' => 'CHAR', 'constraint' => 2],
            'level'        => ['type' => 'VARCHAR', 'constraint' => 10],
            'code'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'parent_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'name'         => ['type' => 'VARCHAR', 'constraint' => 120],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['country_code', 'level', 'code'], 'uniq_geo_areas_code');
        $this->forge->addKey(['country_code', 'level', 'parent_id'], false, false, 'idx_geo_areas_parent');
        $this->forge->createTable('geo_areas', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('geo_areas', true);
    }
}
