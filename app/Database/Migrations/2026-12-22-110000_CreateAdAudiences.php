<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Ads > Audience manager: saved audiences (AdAudienceModel) and the link from a campaign to one.
 * `spec` is what the screen edits (locations with their Meta keys, age, interests...);
 * `targeting` is the Meta targeting JSON built from it on save.
 */
class CreateAdAudiences extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('ad_audiences')) {
            $this->forge->addField([
                'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'name'             => ['type' => 'VARCHAR', 'constraint' => 150],
                'audience_type'    => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'saved'],
                'special_category' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
                'spec'             => ['type' => 'MEDIUMTEXT', 'null' => true],
                'targeting'        => ['type' => 'MEDIUMTEXT', 'null' => true],
                'meta_audience_id' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
                'status'           => ['type' => 'VARCHAR', 'constraint' => 12, 'default' => 'active'],
                'created_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'updated_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_at'       => ['type' => 'DATETIME', 'null' => true],
                'updated_at'       => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('status', false, false, 'idx_ad_audiences_status');
            $this->forge->createTable('ad_audiences', true, ['ENGINE' => 'InnoDB']);
        }

        if ($this->db->tableExists('ad_campaigns') && ! $this->db->fieldExists('audience_id', 'ad_campaigns')) {
            $this->forge->addColumn('ad_campaigns', [
                'audience_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'after' => 'audience'],
            ]);
            $this->db->query('ALTER TABLE ad_campaigns ADD KEY idx_ad_campaigns_audience (audience_id)');
        }
    }

    public function down(): void
    {
        if ($this->db->tableExists('ad_campaigns') && $this->db->fieldExists('audience_id', 'ad_campaigns')) {
            $this->forge->dropColumn('ad_campaigns', 'audience_id');
        }
        $this->forge->dropTable('ad_audiences', true);
    }
}
