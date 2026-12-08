<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Soft delete for templates. A deleted template keeps its row, but its name can be used again:
 * the unique keys now include `deleted_key` (0 for live rows, set to the row id when deleted).
 * Undo: down() below.
 */
class AddSoftDeleteToTemplates extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('templates')) {
            return;
        }

        if (! $this->db->fieldExists('deleted_at', 'templates')) {
            $this->db->query('ALTER TABLE `templates` ADD `deleted_at` DATETIME NULL DEFAULT NULL');
        }
        if (! $this->db->fieldExists('deleted_key', 'templates')) {
            $this->db->query('ALTER TABLE `templates` ADD `deleted_key` INT UNSIGNED NOT NULL DEFAULT 0');
        }

        $this->dropIndex('templates_waba_meta_unique');
        $this->dropIndex('templates_waba_name_lang_unique');
        $this->db->query('ALTER TABLE `templates` ADD UNIQUE KEY `templates_waba_meta_unique` (`waba_id`, `meta_id`, `deleted_key`)');
        $this->db->query('ALTER TABLE `templates` ADD UNIQUE KEY `templates_waba_name_lang_unique` (`waba_id`, `name`, `language`, `deleted_key`)');
    }

    public function down(): void
    {
        if (! $this->db->tableExists('templates')) {
            return;
        }

        // Deleted rows must go first, or the old unique keys could collide.
        if ($this->db->fieldExists('deleted_at', 'templates')) {
            $this->db->query('DELETE FROM `templates` WHERE `deleted_at` IS NOT NULL');
        }

        $this->dropIndex('templates_waba_meta_unique');
        $this->dropIndex('templates_waba_name_lang_unique');
        $this->db->query('ALTER TABLE `templates` ADD UNIQUE KEY `templates_waba_meta_unique` (`waba_id`, `meta_id`)');
        $this->db->query('ALTER TABLE `templates` ADD UNIQUE KEY `templates_waba_name_lang_unique` (`waba_id`, `name`, `language`)');

        if ($this->db->fieldExists('deleted_key', 'templates')) {
            $this->db->query('ALTER TABLE `templates` DROP COLUMN `deleted_key`');
        }
        if ($this->db->fieldExists('deleted_at', 'templates')) {
            $this->db->query('ALTER TABLE `templates` DROP COLUMN `deleted_at`');
        }
    }

    protected function dropIndex(string $name): void
    {
        $exists = $this->db->query(
            'SELECT 1 FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?
             LIMIT 1',
            ['templates', $name]
        )->getRowArray();
        if ($exists !== null) {
            $this->db->query("ALTER TABLE `templates` DROP INDEX `{$name}`");
        }
    }
}
