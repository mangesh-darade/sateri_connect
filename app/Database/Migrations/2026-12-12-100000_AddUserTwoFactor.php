<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Two-factor login (authenticator app): per user the encrypted secret, when it was turned on,
 * the hashed recovery codes and the last used time step (so a code works only once).
 * UNDO: down() below.
 */
class AddUserTwoFactor extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('users')) {
            return;
        }
        $add = [];
        if (! $this->db->fieldExists('totp_secret', 'users')) {
            $add['totp_secret'] = ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true];
        }
        if (! $this->db->fieldExists('totp_enabled_at', 'users')) {
            $add['totp_enabled_at'] = ['type' => 'DATETIME', 'null' => true];
        }
        if (! $this->db->fieldExists('totp_recovery', 'users')) {
            $add['totp_recovery'] = ['type' => 'TEXT', 'null' => true];
        }
        if (! $this->db->fieldExists('totp_last_step', 'users')) {
            $add['totp_last_step'] = ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0];
        }
        if ($add !== []) {
            $this->forge->addColumn('users', $add);
        }
    }

    public function down(): void
    {
        foreach (['totp_last_step', 'totp_recovery', 'totp_enabled_at', 'totp_secret'] as $col) {
            if ($this->db->tableExists('users') && $this->db->fieldExists($col, 'users')) {
                $this->forge->dropColumn('users', $col);
            }
        }
    }
}
