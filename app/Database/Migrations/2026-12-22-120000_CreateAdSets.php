<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Ads > Campaign builder: a campaign can hold several ad sets, each with several ads.
 * - ad_campaigns.builder: 'simple' (AI wizard, one ad set and one ad, as before) or 'advanced'.
 * - ad_sets: audience, destination, budget, schedule and placements of one Meta ad set.
 * - ad_creatives gets ad_set_id and the ad fields, so a row with ad_set_id is one ad of the builder
 *   (rows without ad_set_id stay the wizard's text variants).
 */
class CreateAdSets extends Migration
{
    private const CREATIVE_COLUMNS = [
        'ad_set_id'        => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true, 'after' => 'campaign_id'],
        'name'             => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true, 'after' => 'ad_set_id'],
        'ad_format'        => ['type' => 'VARCHAR', 'constraint' => 12, 'null' => true, 'after' => 'name'],
        'description'      => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true, 'after' => 'primary_text'],
        'link_url'         => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true, 'after' => 'description'],
        'image_file'       => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true, 'after' => 'post_external_id'],
        'image_hash'       => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true, 'after' => 'image_file'],
        'meta_creative_id' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true, 'after' => 'image_hash'],
        'meta_ad_id'       => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true, 'after' => 'meta_creative_id'],
    ];

    public function up(): void
    {
        if (! $this->db->tableExists('ad_sets')) {
            $this->forge->addField([
                'id'                 => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'campaign_id'        => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'name'               => ['type' => 'VARCHAR', 'constraint' => 150],
                'audience_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'destination'        => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'website'],
                'optimization_goal'  => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
                'daily_budget_minor' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
                'starts_at'          => ['type' => 'DATETIME', 'null' => true],
                'ends_at'            => ['type' => 'DATETIME', 'null' => true],
                'placements'         => ['type' => 'TEXT', 'null' => true],
                'promoted'           => ['type' => 'TEXT', 'null' => true],
                'sort_order'         => ['type' => 'SMALLINT', 'constraint' => 5, 'unsigned' => true, 'default' => 0],
                'meta_adset_id'      => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
                'last_error'         => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at'         => ['type' => 'DATETIME', 'null' => true],
                'updated_at'         => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('campaign_id', false, false, 'idx_ad_sets_campaign');
            $this->forge->createTable('ad_sets', true, ['ENGINE' => 'InnoDB']);
        }

        if ($this->db->tableExists('ad_campaigns') && ! $this->db->fieldExists('builder', 'ad_campaigns')) {
            $this->forge->addColumn('ad_campaigns', [
                'builder' => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'simple', 'after' => 'objective'],
            ]);
        }

        if ($this->db->tableExists('ad_creatives')) {
            foreach (self::CREATIVE_COLUMNS as $name => $def) {
                if (! $this->db->fieldExists($name, 'ad_creatives')) {
                    $this->forge->addColumn('ad_creatives', [$name => $def]);
                }
            }
            $key = $this->db->query("SHOW INDEX FROM ad_creatives WHERE Key_name = 'idx_ad_creatives_ad_set'")->getResultArray();
            if ($key === []) {
                $this->db->query('ALTER TABLE ad_creatives ADD KEY idx_ad_creatives_ad_set (ad_set_id)');
            }
        }
    }

    public function down(): void
    {
        if ($this->db->tableExists('ad_creatives')) {
            $this->db->query('ALTER TABLE ad_creatives DROP KEY idx_ad_creatives_ad_set');
            foreach (array_keys(self::CREATIVE_COLUMNS) as $name) {
                if ($this->db->fieldExists($name, 'ad_creatives')) {
                    $this->forge->dropColumn('ad_creatives', $name);
                }
            }
        }
        if ($this->db->tableExists('ad_campaigns') && $this->db->fieldExists('builder', 'ad_campaigns')) {
            $this->forge->dropColumn('ad_campaigns', 'builder');
        }
        $this->forge->dropTable('ad_sets', true);
    }
}
