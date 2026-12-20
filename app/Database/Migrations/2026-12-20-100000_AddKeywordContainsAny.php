<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Keywords: new match type "contains_any" (the old substring match). "contains" now means whole word.
 */
class AddKeywordContainsAny extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('keywords') || $this->db->DBDriver !== 'MySQLi') {
            return;
        }
        $this->db->query("ALTER TABLE `keywords` MODIFY `match_type` ENUM('exact','contains','contains_any','starts_with') NOT NULL DEFAULT 'exact'");
    }

    public function down(): void
    {
        if (! $this->db->tableExists('keywords') || $this->db->DBDriver !== 'MySQLi') {
            return;
        }
        $this->db->query("UPDATE `keywords` SET `match_type` = 'contains' WHERE `match_type` = 'contains_any'");
        $this->db->query("ALTER TABLE `keywords` MODIFY `match_type` ENUM('exact','contains','starts_with') NOT NULL DEFAULT 'exact'");
    }
}
