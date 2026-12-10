<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Numbers read back from Facebook, Instagram and YouTube for published social posts (SocialPostMetricModel).
 * One row per post target per capture; `social:insights` adds a row every few hours.
 * UNDO: down() below.
 */
class CreateSocialPostMetrics extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('social_post_metrics')) {
            return;
        }

        $this->forge->addField([
            'id'           => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'target_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'captured_at'  => ['type' => 'DATETIME'],
            'views'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'likes'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'comments'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'shares'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'reach'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['target_id', 'captured_at'], false, false, 'idx_social_metrics_target_time');
        $this->forge->addKey('captured_at', false, false, 'idx_social_metrics_captured');
        $this->forge->createTable('social_post_metrics', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('social_post_metrics', true);
    }
}
